<?php
/**
 * GoogleConnect.php
 *
 * Google connection layer: starts the consent flow at AnyAPI remote,
 * claims the handoff code on return, and disconnects.
 * Remote requests run only after an explicit admin action.
 *
 * @package AnyApi
 */

namespace Anyapi\Controller;

if ( ! defined( 'ABSPATH' ) ) exit;

class GoogleConnect {

  const REMOTE_BASE      = 'https://anyapiplugin.com/wp-json/anyapi/v1';
  const OPT_CONNECTION   = 'anyapi_google_connection';
  const OPT_SECRET       = 'anyapi_google_secret';
  const OPT_STATE        = 'anyapi_google_state';
  const OPT_NOTICE       = 'anyapi_google_notice';
  const STATE_TTL        = 1800;
  const NONCE_DISCONNECT = 'anyapi_google_disconnect';
  const HTTP_TIMEOUT     = 20;
  const NONCE_CONNECT    = 'anyapi_google_connect';
  const OPT_SHEET_ID     = 'anyapi_google_sheet_id';
  const OPT_SHEET_URL    = 'anyapi_google_sheet_url';
  const OPT_SHEET_GONE   = 'anyapi_google_sheet_gone';
  const OPT_SHEET_PREV   = 'anyapi_google_sheet_prev';
  const OPT_SHEET_NAME   = 'anyapi_google_sheet_name';
  const OPT_SHEET_OWNER  = 'anyapi_google_sheet_owner';
  const OPT_SHEET_TRIED  = 'anyapi_google_sheet_meta_tried';
  const DRIVE_FILES      = 'https://www.googleapis.com/drive/v3/files/';
  const META_TIMEOUT     = 10;
  const META_INTERVAL    = 86400;
  const PREV_LIMIT       = 5;
  const GONE_FILE        = 'file_unreachable';
  const GONE_GRANT       = 'grant_revoked';
  const NONCE_NEW_SHEET  = 'anyapi_google_new_sheet';
  const TOKEN_PREFIX     = 'anyapi_google_token_';
  const BACKOFF_KEY      = 'anyapi_google_backoff';
  const BACKOFF_TTL      = 300;

  public function init(): void {
    add_action( 'admin_init', array( $this, 'handleAdminRequest' ) );
  }

  // ── URL helpers ──────────────────────────────────────────────────────────

  public static function siteDomain(): string {
    $host = wp_parse_url( admin_url(), PHP_URL_HOST );
    return strtolower( rtrim( trim( (string) $host ), '.' ) );
  }

  public static function returnUrl(): string {
    return admin_url( 'admin.php?page=anyapi_settings' );
  }

  public static function isHttps(): bool {
    return 'https' === wp_parse_url( self::returnUrl(), PHP_URL_SCHEME );
  }

  // Local, nonced URL the button points at. Writes nothing.
  public static function connectActionUrl(): string {
    return wp_nonce_url(
      add_query_arg( 'anyapi_google_action', 'connect', self::returnUrl() ),
      self::NONCE_CONNECT
    );
  }

  // Builds the remote URL for a nonce that the caller has already stored.
  private static function remoteConnectUrl( string $nonce, string $return_token ): string {
    return add_query_arg(
      array(
        'domain' => rawurlencode( self::siteDomain() ),
        'return' => rawurlencode( add_query_arg( 'anyapi_rt', $return_token, self::returnUrl() ) ),
        'state'  => rawurlencode( $nonce ),
      ),
      self::REMOTE_BASE . '/google/connect'
    );
  }

  // ── Request dispatch ─────────────────────────────────────────────────────

  public function handleAdminRequest(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
      return;
    }

    // Guard: remote calls only follow an explicit admin action in the query string.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( isset( $_GET['anyapi_google'] ) ) {
      $this->handleReturn();
      return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $action = isset( $_GET['anyapi_google_action'] ) ? sanitize_text_field( wp_unslash( $_GET['anyapi_google_action'] ) ) : '';
    if ( 'connect' === $action ) {
      $this->handleConnect();
    } elseif ( 'disconnect' === $action ) {
      $this->handleDisconnect();
    } elseif ( 'new_sheet' === $action ) {
      $this->handleNewSheet();
    }
  }

  // ── Connect ──────────────────────────────────────────────────────────────

  public function handleConnect(): void {
    check_admin_referer( self::NONCE_CONNECT );

    if ( ! self::isHttps() ) {
      $this->storeNotice( 'error', __( 'Your site must be served over HTTPS to connect a Google account.', 'anyapi' ) );
      $this->finish( false );
    }

    $nonce        = bin2hex( random_bytes( 16 ) );
    $return_token = bin2hex( random_bytes( 16 ) );
    update_option(
      self::OPT_STATE,
      array(
        'nonce'        => $nonce,
        'domain'       => self::siteDomain(),
        'created'      => time(),
        'return_token' => $return_token,
      ),
      false
    );

    // The target host is the remote, so wp_safe_redirect() would reject it.
    wp_redirect( self::remoteConnectUrl( $nonce, $return_token ), 302 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
    exit;
  }

  // ── Return from consent ──────────────────────────────────────────────────

  public function handleReturn(): void {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $status = sanitize_text_field( wp_unslash( $_GET['anyapi_google'] ?? '' ) );

    // A return is honoured only when it carries the token issued for the attempt in progress.
    $state = get_option( self::OPT_STATE );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $given = sanitize_text_field( wp_unslash( $_GET['anyapi_rt'] ?? '' ) );
    if (
      ! is_array( $state )
      || ! isset( $state['return_token'] )
      || ! is_string( $state['return_token'] )
      || '' === $state['return_token']
      || '' === $given
      || ! hash_equals( $state['return_token'], $given )
    ) {
      return;
    }

    if ( 'error' === $status ) {
      // phpcs:ignore WordPress.Security.NonceVerification.Recommended
      $reason  = sanitize_text_field( wp_unslash( $_GET['reason'] ?? '' ) );
      $message = 'access_denied' === $reason
        ? __( 'Google access was not granted.', 'anyapi' )
        : __( 'Connecting to Google did not complete. Please try again.', 'anyapi' );
      $this->storeNotice( 'error', $message );
      $this->finish( true );
    }

    if ( 'connected' !== $status ) {
      return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $handoff = sanitize_text_field( wp_unslash( $_GET['handoff'] ?? '' ) );

    $stale = '' === $handoff
      || ! is_array( $state )
      || ! isset( $state['nonce'], $state['created'], $state['domain'] )
      || ( time() - (int) $state['created'] ) > self::STATE_TTL;

    if ( $stale ) {
      $this->storeNotice( 'error', __( 'The connection request expired. Please try again.', 'anyapi' ) );
      $this->finish( true );
    }

    if ( self::siteDomain() !== $state['domain'] ) {
      $this->storeNotice(
        'error',
        sprintf(
          /* translators: 1: the host currently in use, 2: the host the connection was started from. */
          __( 'This page is open at %1$s, but the connection was started at %2$s. Open the settings page at %2$s and connect again.', 'anyapi' ),
          self::siteDomain(),
          (string) $state['domain']
        )
      );
      $this->finish( true );
    }

    $response = $this->remotePost(
      '/google/claim',
      array(
        'handoff' => $handoff,
        'domain'  => $state['domain'],
        'state'   => $state['nonce'],
      )
    );

    $body = $this->decode( $response );

    $secret    = isset( $body['connection_secret'] ) ? (string) $body['connection_secret'] : '';
    $secret_ok = 64 === strlen( $secret ) && ctype_xdigit( $secret );
    $claimed   = 200 === $this->statusOf( $response ) && ! empty( $body['success'] ) && ! empty( $body['connection_id'] );

    if ( $claimed && ! $secret_ok ) {
      $this->storeNotice( 'error', __( 'The connection response was not valid. Please try again.', 'anyapi' ) );
      $this->finish( true );
    }

    if ( $claimed && $secret_ok ) {
      update_option(
        self::OPT_CONNECTION,
        array(
          'connection_id' => sanitize_text_field( (string) $body['connection_id'] ),
          'domain'        => $state['domain'],
          'google_email'  => sanitize_email( (string) ( $body['google_email'] ?? '' ) ),
          'connected_at'  => gmdate( 'Y-m-d H:i:s' ),
        ),
        false
      );
      update_option( self::OPT_SECRET, $secret, false );
      delete_option( self::OPT_SHEET_GONE );
      $this->storeNotice( 'success', __( 'Google account connected.', 'anyapi' ) );
      $this->finish( true );
    }

    $this->errorNotice( $response );
    $this->finish( true );
  }

  // ── Disconnect ───────────────────────────────────────────────────────────

  public function handleDisconnect(): void {
    check_admin_referer( self::NONCE_DISCONNECT );

    $connection = get_option( self::OPT_CONNECTION );
    $secret     = get_option( self::OPT_SECRET );

    if ( ! is_array( $connection ) || empty( $connection['connection_id'] ) || empty( $secret ) ) {
      $this->clearConnection();
      $this->finish( false );
    }

    $response = $this->remotePost(
      '/google/disconnect',
      array(
        'connection_id'     => $connection['connection_id'],
        'connection_secret' => $secret,
        'domain'            => isset( $connection['domain'] ) ? $connection['domain'] : self::siteDomain(),
      )
    );

    $code = $this->statusOf( $response );
    $body = $this->decode( $response );

    // 401/404 mean the connection is already gone server-side.
    if ( ( 200 === $code && ! empty( $body['success'] ) ) || 401 === $code || 404 === $code ) {
      $this->clearConnection();
      $this->storeNotice( 'success', __( 'Google account disconnected.', 'anyapi' ) );
    } else {
      $this->errorNotice( $response );
    }

    $this->finish( false );
  }

  // ── New spreadsheet ──────────────────────────────────────────────────────

  // Leaves the connection alone; the next order creates the spreadsheet.
  public function handleNewSheet(): void {
    check_admin_referer( self::NONCE_NEW_SHEET );

    self::stashCurrentSheet();
    delete_option( self::OPT_SHEET_GONE );
    $this->storeNotice( 'success', __( 'Your next order will be written to a new spreadsheet.', 'anyapi' ) );
    $this->finish( false );
  }

  // ── Notices ──────────────────────────────────────────────────────────────

  public function errorNotice( $response ): void {
    $code = $this->statusOf( $response );
    $body = $this->decode( $response );
    $err  = isset( $body['code'] ) ? (string) $body['code'] : '';
    $msg  = isset( $body['message'] ) ? (string) $body['message'] : '';

    if ( is_wp_error( $response ) || $code >= 500 ) {
      $message = __( 'Could not reach AnyAPI remote. Please try again.', 'anyapi' );
    } elseif ( ( 401 === $code && 'reauth_required' === $err ) || ( 404 === $code && 'not_found' === $err ) ) {
      $message = __( 'The Google connection is no longer valid. Please connect again.', 'anyapi' );
    } elseif ( 403 === $code && 'forbidden' === $err && 'Domain mismatch.' === $msg ) {
      $message = __( "This site's address does not match the address the connection was created with.", 'anyapi' );
    } elseif ( 403 === $code && 'forbidden' === $err && 'Domain or nonce mismatch.' === $msg ) {
      $message = __( 'The connection could not be verified. Please connect again.', 'anyapi' );
    } elseif ( 403 === $code && 'forbidden' === $err ) {
      $message = __( 'The request was refused.', 'anyapi' );
    } elseif ( 429 === $code ) {
      $message = __( 'Too many requests. Please wait a few minutes and try again.', 'anyapi' );
    } else {
      $message = __( 'Connecting to Google did not complete. Please try again.', 'anyapi' );
    }

    $this->storeNotice( 'error', $message );
  }

  public function storeNotice( string $type, string $message ): void {
    update_option(
      self::OPT_NOTICE,
      array(
        'type'    => $type,
        'message' => $message,
      ),
      false
    );
  }

  // ── Access token ─────────────────────────────────────────────────────────

  // Returns a cached or freshly brokered access token, or a WP_Error.
  public function getAccessToken() {
    $connection = get_option( self::OPT_CONNECTION );
    $secret     = get_option( self::OPT_SECRET );

    if ( ! is_array( $connection ) || empty( $connection['connection_id'] ) || empty( $secret ) ) {
      return new \WP_Error( 'not_connected', 'No Google connection.' );
    }

    $cache_key = self::TOKEN_PREFIX . md5( (string) $connection['connection_id'] );
    $cached    = get_transient( $cache_key );
    if ( is_string( $cached ) && '' !== $cached ) {
      return $cached;
    }

    // Rejected requests still consume the remote's quota, so honour the backoff.
    if ( get_transient( self::BACKOFF_KEY ) ) {
      return new \WP_Error( 'rate_limited', 'Token requests are backing off.' );
    }

    // Domain must be the value saved at connect time, never re-derived.
    $domain = isset( $connection['domain'] ) ? (string) $connection['domain'] : '';

    $response = $this->remotePost(
      '/google/token',
      array(
        'connection_id'     => $connection['connection_id'],
        'connection_secret' => $secret,
        'domain'            => $domain,
      )
    );

    $code = $this->statusOf( $response );
    $body = $this->decode( $response );

    if ( 200 === $code && ! empty( $body['success'] ) && ! empty( $body['access_token'] ) ) {
      $expires = isset( $body['expires_in'] ) && (int) $body['expires_in'] > 0 ? (int) $body['expires_in'] : 3600;
      // Expire early so a token is never handed out in its final seconds.
      $ttl = max( 60, $expires - 120 );
      set_transient( $cache_key, (string) $body['access_token'], $ttl );
      // Never log the response body: it carries the access token.
      \Anyapi\AnyapiDebug::log( 'google', 'Token exchange succeeded', array(
        'url'         => self::REMOTE_BASE . '/google/token',
        'http_code'   => $code,
        'cached_secs' => $ttl,
      ) );
      return (string) $body['access_token'];
    }

    // Log only the response; the request body carries the connection secret.
    \Anyapi\AnyapiDebug::log( 'google', 'Token exchange failed', is_wp_error( $response )
      ? array(
        'url'           => self::REMOTE_BASE . '/google/token',
        'http_code'     => 0,
        'error_code'    => $response->get_error_code(),
        'error_message' => $response->get_error_message(),
      )
      : array(
        'url'       => self::REMOTE_BASE . '/google/token',
        'http_code' => $code,
        'body'      => mb_substr( wp_remote_retrieve_body( $response ), 0, 500 ),
      )
    );

    $err = isset( $body['code'] ) ? (string) $body['code'] : '';
    $msg = isset( $body['message'] ) ? (string) $body['message'] : '';

    // 401 reauth_required and 404 not_found both mean the connection is dead (revoked rows read as 404).
    if ( ( 401 === $code && 'reauth_required' === $err ) || ( 404 === $code && 'not_found' === $err ) ) {
      delete_transient( $cache_key );
      $this->clearConnection();
      // clearConnection() removed the flag; record the definite revoked signal afterwards.
      update_option( self::OPT_SHEET_GONE, array( 'reason' => self::GONE_GRANT ), false );
      return new \WP_Error( 'reauth_required', 'The Google connection is no longer valid.' );
    }

    if ( 403 === $code && 'forbidden' === $err && 'Domain mismatch.' === $msg ) {
      $this->storeNotice(
        'error',
        sprintf(
          /* translators: %s: the site address that was sent. */
          __( 'The connection was refused for the site address %s. It does not match the address the connection was created with.', 'anyapi' ),
          $domain
        )
      );
      return new \WP_Error( 'domain_mismatch', 'Domain mismatch for ' . $domain );
    }

    if ( 429 === $code ) {
      set_transient( self::BACKOFF_KEY, 1, self::BACKOFF_TTL );
    }

    $this->errorNotice( $response );
    return new \WP_Error( 'token_failed', 'Token request failed (HTTP ' . $code . ').' );
  }

  public function dropCachedToken(): void {
    $connection = get_option( self::OPT_CONNECTION );
    if ( is_array( $connection ) && ! empty( $connection['connection_id'] ) ) {
      delete_transient( self::TOKEN_PREFIX . md5( (string) $connection['connection_id'] ) );
    }
  }

  // ── Internals ────────────────────────────────────────────────────────────

  private function remotePost( string $path, array $body ) {
    return wp_remote_post(
      self::REMOTE_BASE . $path,
      array(
        'timeout' => self::HTTP_TIMEOUT,
        'headers' => array(
          'user-agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url(),
        ),
        'body'    => $body,
      )
    );
  }

  private function statusOf( $response ): int {
    return is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
  }

  private function decode( $response ): array {
    if ( is_wp_error( $response ) ) {
      return array();
    }
    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    return is_array( $data ) ? $data : array();
  }

  private function clearConnection(): void {
    // Disconnect revokes the grant and drive.file is per-file, so the id cannot survive.
    // The URL is kept aside because the file is still in the user's Drive.
    // Stashed first: the entry records the account from the connection removed below.
    self::stashCurrentSheet();
    delete_option( self::OPT_CONNECTION );
    delete_option( self::OPT_SECRET );
    delete_option( self::OPT_SHEET_GONE );
  }

  // Move the current spreadsheet aside as the newest entry; the list is capped and ids never repeat.
  public static function stashCurrentSheet(): void {
    $id  = (string) get_option( self::OPT_SHEET_ID, '' );
    $url = (string) get_option( self::OPT_SHEET_URL, '' );
    if ( '' !== $url ) {
      $name       = (string) get_option( self::OPT_SHEET_NAME, '' );
      $connection = get_option( self::OPT_CONNECTION );
      $email      = (string) get_option( self::OPT_SHEET_OWNER, '' );
      if ( '' === $email && is_array( $connection ) && isset( $connection['google_email'] ) ) {
        $email = (string) $connection['google_email'];
      }
      $entries    = array_values(
        array_filter(
          self::previousSheets(),
          static function ( $entry ) use ( $id ) {
            return '' === $id || $entry['id'] !== $id;
          }
        )
      );
      array_unshift(
        $entries,
        array(
          'id'    => $id,
          'url'   => $url,
          'name'  => $name,
          'email' => $email,
          'time'  => time(),
        )
      );
      update_option( self::OPT_SHEET_PREV, array_slice( $entries, 0, self::PREV_LIMIT ), false );
    }
    delete_option( self::OPT_SHEET_ID );
    delete_option( self::OPT_SHEET_URL );
    delete_option( self::OPT_SHEET_NAME );
    delete_option( self::OPT_SHEET_OWNER );
    delete_option( self::OPT_SHEET_TRIED );
  }

  // Returns array( 'name', 'email' ) for a spreadsheet, or an empty array on any failure.
  public function fetchSheetMeta( string $sheet_id ): array {
    try {
      $token = $this->getAccessToken();
      if ( is_wp_error( $token ) ) {
        return array();
      }
      $response = wp_remote_get(
        add_query_arg( 'fields', 'name,owners(emailAddress)', self::DRIVE_FILES . rawurlencode( $sheet_id ) ),
        array(
          'timeout' => self::META_TIMEOUT,
          'headers' => array( 'Authorization' => 'Bearer ' . $token ),
        )
      );
      if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
        return array();
      }
      $body = json_decode( wp_remote_retrieve_body( $response ), true );
      if ( ! is_array( $body ) ) {
        return array();
      }
      return array(
        'name'  => sanitize_text_field( (string) ( $body['name'] ?? '' ) ),
        'email' => sanitize_email( (string) ( $body['owners'][0]['emailAddress'] ?? '' ) ),
      );
    } catch ( \Throwable $e ) {
      return array();
    }
  }

  // First outbound API call made while rendering a page. Guarded: connected, id stored, a label missing,
  // no failure flag, and at most one attempt per day (recorded before the call, whatever the outcome).
  private static function fillSheetMeta(): void {
    $sheet_id = (string) get_option( self::OPT_SHEET_ID, '' );
    if ( '' === $sheet_id || ! self::status()['connected'] || get_option( self::OPT_SHEET_GONE ) ) {
      return;
    }
    if ( '' !== (string) get_option( self::OPT_SHEET_NAME, '' ) && '' !== (string) get_option( self::OPT_SHEET_OWNER, '' ) ) {
      return;
    }
    if ( ( time() - (int) get_option( self::OPT_SHEET_TRIED, 0 ) ) < self::META_INTERVAL ) {
      return;
    }
    update_option( self::OPT_SHEET_TRIED, time(), false );

    $meta = ( new self() )->fetchSheetMeta( $sheet_id );
    // A revoked grant clears the connection and stashes the sheet; storing now would resurrect stale values.
    if ( empty( $meta ) || $sheet_id !== (string) get_option( self::OPT_SHEET_ID, '' ) ) {
      return;
    }
    if ( '' !== $meta['name'] && '' === (string) get_option( self::OPT_SHEET_NAME, '' ) ) {
      update_option( self::OPT_SHEET_NAME, $meta['name'], false );
    }
    if ( '' !== $meta['email'] ) {
      update_option( self::OPT_SHEET_OWNER, $meta['email'], false );
    }
  }

  // Short tail of a spreadsheet id, used to tell unnamed links apart.
  private static function idTail( string $sheet_id ): string {
    return '' === $sheet_id ? '' : ' …' . substr( $sheet_id, -6 );
  }

  // Newest first. A legacy single array( id, url ) value reads as one entry with no email or time.
  public static function previousSheets(): array {
    $stored = get_option( self::OPT_SHEET_PREV );
    if ( ! is_array( $stored ) ) {
      return array();
    }
    if ( isset( $stored['url'] ) ) {
      $stored = array( $stored );
    }
    $entries = array();
    foreach ( $stored as $entry ) {
      if ( ! is_array( $entry ) || empty( $entry['url'] ) ) {
        continue;
      }
      $entries[] = array(
        'id'    => isset( $entry['id'] ) ? (string) $entry['id'] : '',
        'url'   => (string) $entry['url'],
        'name'  => isset( $entry['name'] ) ? (string) $entry['name'] : '',
        'email' => isset( $entry['email'] ) ? (string) $entry['email'] : '',
        'time'  => isset( $entry['time'] ) ? (int) $entry['time'] : 0,
      );
    }
    return $entries;
  }

  // Redirect to a clean URL so the handoff code leaves the address bar and history.
  private function finish( bool $clear_state ): void {
    if ( $clear_state ) {
      delete_option( self::OPT_STATE );
    }
    wp_safe_redirect( self::returnUrl() );
    exit;
  }

  // ── Status accessor ──────────────────────────────────────────────────────

  public static function status(): array {
    $connection = get_option( self::OPT_CONNECTION );
    $connected  = is_array( $connection ) && ! empty( $connection['connection_id'] ) && ! empty( get_option( self::OPT_SECRET ) );

    return array(
      'connected'     => $connected,
      'google_email'  => $connected && isset( $connection['google_email'] ) ? (string) $connection['google_email'] : '',
      'domain'        => $connected && isset( $connection['domain'] ) ? (string) $connection['domain'] : '',
      'connection_id' => $connected ? (string) $connection['connection_id'] : '',
    );
  }

  // ── Settings card ────────────────────────────────────────────────────────

  public static function renderCard(): void {
    // Before any read below, so a fill (or a revoked-grant teardown it triggers) shows immediately.
    self::fillSheetMeta();
    $notice     = get_option( self::OPT_NOTICE );
    $status     = self::status();
    $connection = get_option( self::OPT_CONNECTION );
    ?>
      <div class="st-card anyapi-connect-card" id="anyapi-google-connection">
        <div class="st-card__header">
          <h3 class="st-card__title"><?php esc_html_e( 'Google Connection', 'anyapi' ); ?></h3>
        </div>
        <div class="st-card__body">
          <?php
          if ( is_array( $notice ) && ! empty( $notice['message'] ) ) {
            $type = 'success' === ( $notice['type'] ?? '' ) ? 'success' : 'error';
            ?>
            <p class="st-setting-row__desc anyapi-connect-notice anyapi-connect-notice--<?php echo esc_attr( $type ); ?>">
              <?php echo esc_html( $notice['message'] ); ?>
            </p>
            <?php
            delete_option( self::OPT_NOTICE );
          }

          $gone          = get_option( self::OPT_SHEET_GONE );
          $failing       = is_array( $gone );
          $grant_revoked = $failing && self::GONE_GRANT === ( $gone['reason'] ?? self::GONE_FILE );

          if ( $failing ) {
            ?>
            <p class="st-setting-row__desc anyapi-connect-notice anyapi-connect-notice--error">
              <strong><?php echo $grant_revoked ? esc_html__( 'AnyAPI is no longer authorised', 'anyapi' ) : esc_html__( "AnyAPI can't open your spreadsheet", 'anyapi' ); ?></strong>
              <?php
              echo esc_html(
                $grant_revoked
                  ? __( "The connection to Google was removed, so orders aren't being logged. Connect again to restore it.", 'anyapi' )
                  : __( "New orders aren't being written to it. The file itself is untouched and still in your Google Drive — only AnyAPI lost access to it.", 'anyapi' )
              );
              ?>
            </p>
            <?php
            if ( ! $grant_revoked && $status['connected'] ) {
              $new_sheet_url = wp_nonce_url(
                add_query_arg( 'anyapi_google_action', 'new_sheet', self::returnUrl() ),
                self::NONCE_NEW_SHEET
              );
              ?>
              <p class="st-setting-row__desc">
                <a href="<?php echo esc_url( $new_sheet_url ); ?>" class="st-btn st-btn--primary st-btn--sm">
                  <?php esc_html_e( 'Start a new spreadsheet', 'anyapi' ); ?>
                </a>
              </p>
              <?php
            }
          }

          if ( $status['connected'] ) {
            $date  = is_array( $connection ) && ! empty( $connection['connected_at'] ) ? $connection['connected_at'] : '';
            $disconnect_url = wp_nonce_url(
              add_query_arg( 'anyapi_google_action', 'disconnect', self::returnUrl() ),
              self::NONCE_DISCONNECT
            );
            $sheet_url  = (string) get_option( self::OPT_SHEET_URL, '' );
            $sheet_name = (string) get_option( self::OPT_SHEET_NAME, '' );
            $sheet_id   = (string) get_option( self::OPT_SHEET_ID, '' );
            $owner      = (string) get_option( self::OPT_SHEET_OWNER, '' );
            // The connection record's email is normally empty under drive.file; the sheet owner is the fallback.
            $account    = '' !== $status['google_email'] ? $status['google_email'] : $owner;
            ?>
            <p class="st-setting-row__desc">
              <strong class="anyapi-google-account"><?php esc_html_e( 'Connected', 'anyapi' ); ?></strong>
              <?php echo '' !== $account ? esc_html( ' · ' . $account ) : ''; ?>
              <?php if ( '' !== $date ) : ?>
                <br>
                <?php
                // Stored as UTC; wp_date() converts to the site timezone and format.
                $date_local = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $date . ' UTC' ) );
                /* translators: %s: connection date and time in the site's timezone. */
                echo esc_html( sprintf( __( 'since %s', 'anyapi' ), $date_local ) );
                ?>
              <?php endif; ?>
            </p>
            <?php if ( '' !== $sheet_url ) : ?>
              <p class="st-setting-row__desc">
                <span class="anyapi-google-label"><?php esc_html_e( 'Current spreadsheet', 'anyapi' ); ?></span><br>
                <a href="<?php echo esc_url( $sheet_url ); ?>" target="_blank" rel="noopener noreferrer">
                  <?php echo '' !== $sheet_name ? esc_html( $sheet_name ) : esc_html( __( 'Open spreadsheet', 'anyapi' ) . self::idTail( $sheet_id ) ); ?>
                </a>
                <?php if ( $failing && ! $grant_revoked ) : ?>
                  <br><span class="anyapi-google-state--error"><?php esc_html_e( "can't be written to", 'anyapi' ); ?></span>
                <?php endif; ?>
              </p>
            <?php endif; ?>
            <?php self::renderPreviousSheets( $failing ); ?>
            <a href="<?php echo esc_url( $disconnect_url ); ?>" class="st-btn st-btn--secondary st-btn--sm">
              <?php esc_html_e( 'Disconnect', 'anyapi' ); ?>
            </a>
            <?php
          } elseif ( self::isHttps() ) {
            ?>
            <p class="st-setting-row__desc">
              <?php esc_html_e( 'Log every order to a Google spreadsheet. Connect your Google account to start.', 'anyapi' ); ?>
            </p>
            <a href="<?php echo esc_url( self::connectActionUrl() ); ?>" class="st-btn st-btn--primary st-btn--sm">
              <?php esc_html_e( 'Connect Google', 'anyapi' ); ?>
            </a>
            <?php
            self::renderPreviousSheets( $failing );
          } else {
            ?>
            <p class="st-setting-row__desc">
              <?php esc_html_e( 'Your site must be served over HTTPS to connect a Google account.', 'anyapi' ); ?>
            </p>
            <?php
            self::renderPreviousSheets( $failing );
          }
          ?>
        </div>
      </div>
    <?php
  }

  // Collapsible list of earlier spreadsheets; open by default only while a failure is showing.
  private static function renderPreviousSheets( bool $open ): void {
    $entries = self::previousSheets();
    if ( empty( $entries ) ) {
      return;
    }
    $needs_hint = false;
    $status     = self::status();
    $account    = '';
    if ( $status['connected'] ) {
      $account = '' !== $status['google_email'] ? $status['google_email'] : (string) get_option( self::OPT_SHEET_OWNER, '' );
    }
    ?>
    <details class="anyapi-google-prev"<?php echo $open ? ' open' : ''; ?>>
      <summary>
        <?php
        /* translators: %d: number of earlier spreadsheets. */
        echo esc_html( sprintf( __( 'Earlier spreadsheets (%d)', 'anyapi' ), count( $entries ) ) );
        ?>
      </summary>
      <ul class="anyapi-google-prev__list">
        <?php foreach ( $entries as $entry ) : ?>
          <?php
          // A known email that differs from the connected account also makes the link likely to fail.
          $needs_hint = $needs_hint || '' === $entry['email'] || 0 !== strcasecmp( $entry['email'], $account );
          ?>
          <li>
            <a href="<?php echo esc_url( $entry['url'] ); ?>" target="_blank" rel="noopener noreferrer">
              <?php echo '' !== $entry['name'] ? esc_html( $entry['name'] ) : esc_html( __( 'Open previous spreadsheet', 'anyapi' ) . self::idTail( $entry['id'] ) ); ?>
            </a>
            <?php
            $meta = array();
            if ( $entry['time'] > 0 ) {
              /* translators: %s: the date the spreadsheet stopped being written to. */
              $meta[] = sprintf( __( 'in use until %s', 'anyapi' ), wp_date( get_option( 'date_format' ), $entry['time'] ) );
            }
            if ( '' !== $entry['email'] && 0 !== strcasecmp( $entry['email'], $account ) ) {
              $meta[] = $entry['email'];
            }
            if ( ! empty( $meta ) ) :
              ?>
              <br><span class="anyapi-google-prev__meta"><?php echo esc_html( implode( ' · ', $meta ) ); ?></span>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ( $needs_hint ) : ?>
        <p class="anyapi-google-prev__meta">
          <?php esc_html_e( "Links open in Google Docs. If one doesn't open, your browser is probably signed in to a different Google account.", 'anyapi' ); ?>
        </p>
      <?php endif; ?>
    </details>
    <?php
  }
}
