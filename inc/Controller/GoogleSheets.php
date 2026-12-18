<?php
/**
 * GoogleSheets.php
 *
 * Spreadsheet destination: creates one spreadsheet, appends an order row,
 * and writes the appended row number back to the order.
 *
 * @package AnyApi
 */

namespace Anyapi\Controller;

if ( ! defined( 'ABSPATH' ) ) exit;

class GoogleSheets {

  const API_BASE  = 'https://sheets.googleapis.com/v4/spreadsheets';
  const TAB_TITLE = 'Orders';
  const SHEET_TITLE = 'AnyAPI Orders';
  const ROW_META  = '_anyapi_sheet_row';
  // Keyed by spreadsheet id, not integration id: integration ids are reissued by nextId(), Google's never are.
  const ROWS_META = '_anyapi_sheet_rows';
  const LOCK_OPT  = 'anyapi_google_sheet_lock';
  const LOCK_TTL  = 120;
  const TIMEOUT   = 20;
  const ROW_UNKNOWN_META = '_anyapi_sheet_row_unknown';
  const GONE_REASONS     = array( 'notFound', 'appNotAuthorizedToFile', 'insufficientFilePermissions' );
  const HEADERS   = array( 'Received', 'Order', 'Date', 'Customer', 'Email', 'Total', 'Currency', 'Status' );

  // Returns array( status, http_code, response, url, payload, retry ).
  // status: success | error. retry: true when the caller may schedule its single retry.
  public function appendOrder( \WC_Order $order ): array {
    $google = new GoogleConnect();
    // Taken beside the Received value so the stored write time matches the cell.
    $written_at = time();
    $row        = $this->buildRow( $order );
    $result = array(
      'status'    => 'error',
      'http_code' => 0,
      'response'  => '',
      'url'       => self::API_BASE,
      'payload'   => wp_json_encode( array( 'values' => array( $row ) ) ),
      'retry'     => false,
    );

    // One row per order per spreadsheet; later status changes must not append again.
    // Legacy flat metas carry no spreadsheet id, so they count as written to any sheet.
    $sheet_id = (string) get_option( GoogleConnect::OPT_SHEET_ID, '' );
    $written  = $order->get_meta( self::ROWS_META );
    $legacy   = '' !== (string) $order->get_meta( self::ROW_META ) || '' !== (string) $order->get_meta( self::ROW_UNKNOWN_META );
    if ( $legacy || ( '' !== $sheet_id && is_array( $written ) && isset( $written[ $sheet_id ] ) ) ) {
      $result['status']   = 'success';
      $result['response'] = 'Order already recorded';
      return $result;
    }

    $token = $google->getAccessToken();
    if ( is_wp_error( $token ) ) {
      $result['response'] = $token->get_error_message();
      return $result;
    }

    if ( '' === $sheet_id ) {
      $created = $this->createSpreadsheet( $token );
      if ( is_wp_error( $created ) ) {
        $result['response'] = $created->get_error_message();
        $result['retry']    = 'sheet_busy' === $created->get_error_code();
        // Describe the create call that failed, not the append that never ran.
        $failed = $created->get_error_data();
        if ( is_array( $failed ) ) {
          $result['http_code'] = $failed['http_code'];
          $result['url']       = $failed['url'];
          $result['payload']   = $failed['payload'];
        }
        return $result;
      }
      $sheet_id = $created;
    }

    $result['url'] = add_query_arg(
      array(
        'valueInputOption' => 'RAW',
        'insertDataOption' => 'INSERT_ROWS',
      ),
      self::API_BASE . '/' . rawurlencode( $sheet_id ) . '/values/' . rawurlencode( self::TAB_TITLE . '!A1' ) . ':append'
    );

    $response = $this->postAppend( $result['url'], $token, $result['payload'] );

    // A 401 means nothing was appended, so one retry with a fresh token cannot duplicate a row.
    if ( ! is_wp_error( $response ) && 401 === (int) wp_remote_retrieve_response_code( $response ) ) {
      $google->dropCachedToken();
      $fresh = $google->getAccessToken();
      if ( is_wp_error( $fresh ) ) {
        $result['http_code'] = 401;
        $result['response']  = mb_substr( wp_remote_retrieve_body( $response ), 0, 500 ) . ' | ' . $fresh->get_error_message();
        // The persistent card block covers a revoked grant, so skip the one-shot notice.
        if ( ! get_option( GoogleConnect::OPT_SHEET_GONE ) ) {
          $google->storeNotice( 'error', __( 'An order could not be written to the spreadsheet.', 'anyapi' ) );
        }
        return $result;
      }
      $response = $this->postAppend( $result['url'], $fresh, $result['payload'] );
    }

    if ( is_wp_error( $response ) ) {
      $result['response'] = $response->get_error_message();
      return $result;
    }

    $code = (int) wp_remote_retrieve_response_code( $response );
    $body = json_decode( wp_remote_retrieve_body( $response ), true );
    $result['http_code'] = $code;
    $result['response']  = mb_substr( wp_remote_retrieve_body( $response ), 0, 500 );

    if ( 200 === $code ) {
      delete_option( GoogleConnect::OPT_SHEET_GONE );
      $range = is_array( $body ) ? (string) ( $body['updates']['updatedRange'] ?? '' ) : '';
      // Row number comes from the append response, e.g. "Orders!A5:H5".
      if ( preg_match( '/!?[A-Z]+(\d+)(?::[A-Z]+\d+)?$/', $range, $m ) ) {
        $this->recordRow( $order, $sheet_id, (int) $m[1], $written_at );
        $result['status'] = 'success';
      } else {
        $this->recordRow( $order, $sheet_id, 0, $written_at );
        $result['response'] = 'Row was appended but the response had no row number: ' . $result['response'];
      }
      return $result;
    }

    if ( in_array( $code, array( 401, 403, 404 ), true ) ) {
      $gone = in_array( $code, array( 403, 404 ), true ) && $this->isFileGone( $body );
      if ( $gone ) {
        update_option(
          GoogleConnect::OPT_SHEET_GONE,
          array(
            'reason'    => GoogleConnect::GONE_FILE,
            'http_code' => $code,
            'status'    => (string) ( $body['error']['status'] ?? '' ),
          ),
          false
        );
      }
      if ( ! $gone ) {
        $google->storeNotice( 'error', __( 'An order could not be written to the spreadsheet.', 'anyapi' ) );
      }
      return $result;
    }

    $result['retry'] = in_array( $code, array( 429, 503 ), true );
    return $result;
  }

  // Row 0 means the row was written but its number could not be read.
  private function recordRow( \WC_Order $order, string $sheet_id, int $row, int $written_at ): void {
    $rows = $order->get_meta( self::ROWS_META );
    $rows = is_array( $rows ) ? $rows : array();
    $rows[ $sheet_id ] = array(
      'row'        => $row,
      'written_at' => $written_at,
    );
    $order->update_meta_data( self::ROWS_META, $rows );
    $order->save();
  }

  private function postAppend( string $url, string $token, string $payload ) {
    return wp_remote_post(
      $url,
      array(
        'timeout' => self::TIMEOUT,
        'headers' => array(
          'Authorization' => 'Bearer ' . $token,
          'Content-Type'  => 'application/json',
        ),
        'body'    => $payload,
      )
    );
  }

  // Only a recognised reason counts; anything else stays a neutral failure.
  private function isFileGone( $body ): bool {
    if ( ! is_array( $body ) || ! isset( $body['error'] ) || ! is_array( $body['error'] ) ) {
      return false;
    }
    $error = $body['error'];
    if ( in_array( $error['status'] ?? '', array( 'NOT_FOUND', 'PERMISSION_DENIED' ), true ) ) {
      return true;
    }
    foreach ( (array) ( $error['errors'] ?? array() ) as $item ) {
      if ( is_array( $item ) && in_array( $item['reason'] ?? '', self::GONE_REASONS, true ) ) {
        return true;
      }
    }
    return false;
  }

  private function buildRow( \WC_Order $order ): array {
    $created = $order->get_date_created();

    return array(
      current_time( 'mysql' ),
      $order->get_id(),
      $created ? $created->date( 'Y-m-d H:i:s' ) : '',
      trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
      $order->get_billing_email(),
      (float) $order->get_total(),
      $order->get_currency(),
      $order->get_status(),
    );
  }

  // Creates the spreadsheet with its header row in one call. Returns the ID or a WP_Error.
  private function createSpreadsheet( string $token ) {
    // add_option is atomic: only one request creates, the rest retry later.
    if ( ! add_option( self::LOCK_OPT, time(), '', false ) ) {
      $held = (int) get_option( self::LOCK_OPT, 0 );
      if ( ( time() - $held ) < self::LOCK_TTL ) {
        return new \WP_Error( 'sheet_busy', 'Spreadsheet is being created by another request.' );
      }
      update_option( self::LOCK_OPT, time(), false );
    }

    $cells = array();
    foreach ( self::HEADERS as $label ) {
      $cells[] = array( 'userEnteredValue' => array( 'stringValue' => $label ) );
    }

    // Titles use site time via wp_date(); stored timestamps stay UTC.
    $title = self::SHEET_TITLE . ' - ' . wp_date( 'Y-m-d H:i' );

    $create_body = wp_json_encode(
      array(
        'properties' => array( 'title' => $title ),
        'sheets'     => array(
          array(
            'properties' => array( 'title' => self::TAB_TITLE ),
            'data'       => array(
              array(
                'startRow'    => 0,
                'startColumn' => 0,
                'rowData'     => array( array( 'values' => $cells ) ),
              ),
            ),
          ),
        ),
      )
    );

    $response = wp_remote_post(
      self::API_BASE,
      array(
        'timeout' => self::TIMEOUT,
        'headers' => array(
          'Authorization' => 'Bearer ' . $token,
          'Content-Type'  => 'application/json',
        ),
        'body'    => $create_body,
      )
    );

    $code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
    $body = is_wp_error( $response ) ? array() : json_decode( wp_remote_retrieve_body( $response ), true );
    $id   = is_array( $body ) ? (string) ( $body['spreadsheetId'] ?? '' ) : '';

    if ( 200 !== $code || '' === $id ) {
      delete_option( self::LOCK_OPT );
      return new \WP_Error(
        'sheet_create_failed',
        is_wp_error( $response ) ? $response->get_error_message() : 'Spreadsheet creation failed (HTTP ' . $code . '): ' . mb_substr( wp_remote_retrieve_body( $response ), 0, 500 ),
        array(
          'http_code' => $code,
          'url'       => self::API_BASE,
          'payload'   => $create_body,
        )
      );
    }

    update_option( GoogleConnect::OPT_SHEET_ID, sanitize_text_field( $id ), false );
    update_option( GoogleConnect::OPT_SHEET_URL, esc_url_raw( (string) ( $body['spreadsheetUrl'] ?? '' ) ), false );
    update_option( GoogleConnect::OPT_SHEET_NAME, sanitize_text_field( $title ), false );
    delete_option( self::LOCK_OPT );

    \Anyapi\AnyapiDebug::log( 'google', 'Spreadsheet created', array(
      'url'       => self::API_BASE,
      'http_code' => $code,
      'body'      => mb_substr( wp_remote_retrieve_body( $response ), 0, 500 ),
    ) );

    // Cosmetic label: a failed lookup must not fail the order.
    $meta = ( new GoogleConnect() )->fetchSheetMeta( $id );
    if ( ! empty( $meta['email'] ) ) {
      update_option( GoogleConnect::OPT_SHEET_OWNER, $meta['email'], false );
    }
    return $id;
  }
}
