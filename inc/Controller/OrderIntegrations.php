<?php
/**
 * OrderIntegrations.php
 *
 * WooCommerce order event listener and API fire engine.
 *
 * @package AnyApi
 */


namespace Anyapi\Controller;

if ( ! defined( 'ABSPATH' ) ) exit;

class OrderIntegrations {

  // Option keys
  const INTEGRATION_KEY = 'anyapi_wc_orderapi';
  const APIKEY_KEY      = 'anyapi_wc_apikey';

  // Slack Web API endpoint
  const SLACK_POST_MESSAGE = 'https://slack.com/api/chat.postMessage';

  // WC status → trigger slug mapping
  const STATUS_TRIGGER_MAP = array(
    'pending'    => array( 'watch_orders', 'watch_new_orders', 'watch_pending_order' ),
    'processing' => array( 'watch_orders', 'watch_processing_order' ),
    'on-hold'    => array( 'watch_orders', 'watch_on_hold_order' ),
    'completed'  => array( 'watch_orders', 'watch_completed_order' ),
    'cancelled'  => array( 'watch_orders', 'watch_cancelled_order' ),
    'refunded'   => array( 'watch_orders', 'watch_refunded_order' ),
    'failed'     => array( 'watch_orders', 'watch_failed_order' ),
  );

  // =========================================================================
  // Init — register WC hooks
  // =========================================================================

  public function init(): void {

    // Hook all WC status transitions
    foreach ( array_keys( self::STATUS_TRIGGER_MAP ) as $status ) {
      add_action(
        'woocommerce_order_status_' . $status,
        array( $this, 'handleOrderStatus' ),
        10,
        2
      );
    }

    // Listen for throttled-fire events dispatched by Admin::throttledFire()
    // via WP Cron. Bypasses canFire() — the retry already passed plan-gate
    // scheduling; we just execute the deferred HTTP call directly.
    add_action( 'anyapi_fire_integration', array( $this, 'handleThrottledFire' ), 10, 2 );

    // Single Cron retry for transient HTTP failures (429/502/503/504, WP_Error).
    // Distinct from anyapi_fire_integration so a cap-deferred fire still gets
    // its own retry chance, while a transient-failure retry never reschedules.
    add_action( 'anyapi_retry_integration', array( $this, 'handleRetryFire' ), 10, 2 );

  }

  // =========================================================================
  // handleOrderStatus
  // Called by WC on every order status change.
  // =========================================================================

  public function handleOrderStatus( int $order_id, $order = null ): void {

    // Defensive: some WC versions or hooks may not pass the order object.
    // Always ensure we have a valid WC_Order instance.
    if ( ! $order instanceof \WC_Order ) {
      $order = wc_get_order( $order_id );
    }
    if ( ! $order instanceof \WC_Order ) {
      return;
    }

    $status = $order->get_status(); // e.g. 'processing' (no 'wc-' prefix)

    if ( ! isset( self::STATUS_TRIGGER_MAP[ $status ] ) ) {
      return;
    }

    $fired_triggers = self::STATUS_TRIGGER_MAP[ $status ];
    $integrations   = get_option( self::INTEGRATION_KEY, array() );

    // Debug log — L1: hook fired
    \Anyapi\AnyapiDebug::log( 'trigger', 'Status change detected', array(
      'order_id'   => $order_id,
      'new_status' => $status,
    ) );

    if ( empty( $integrations ) ) {
      return;
    }

    // ── Loop integrations & fire matching ones ─────────────────────────────
    foreach ( $integrations as $integration ) {

      // Debug log — L2: integration loop start
      \Anyapi\AnyapiDebug::log( 'trigger', 'Checking integration', array(
        'integration_id'   => $integration['id'] ?? '',
        'integration_name' => $integration['name'] ?? '',
        'trigger'          => $integration['trigger'] ?? '',
        'status'           => $integration['status'] ?? '',
      ) );

      // Skip inactive integrations
      if ( ( $integration['status'] ?? 'active' ) !== 'active' ) {
        // Debug log — L3: skip reason
        \Anyapi\AnyapiDebug::log( 'trigger', 'Skipped: status inactive', array(
          'integration_id' => $integration['id'] ?? '',
        ) );
        continue;
      }

      $trigger        = $integration['trigger'] ?? '';
      $integration_id = (string) ( $integration['id'] ?? '' );

      // Check trigger matches this status event
      if ( ! in_array( $trigger, $fired_triggers, true ) ) {
        // Debug log — L3: skip reason
        \Anyapi\AnyapiDebug::log( 'trigger', 'Skipped: trigger mismatch (expected one of: ' . implode( ', ', $fired_triggers ) . ', got: ' . $trigger . ')', array(
          'integration_id' => $integration['id'] ?? '',
        ) );
        continue;
      }

      // Lite+ extends starter triggers via anyapi_allowed_triggers filter; no filter = starter only.
      $starter_triggers = array(
        'watch_orders',
        'watch_new_orders',
        'watch_processing_order',
      );
      $allowed_triggers = apply_filters( 'anyapi_allowed_triggers', $starter_triggers );

      // null = all allowed (backward compat); array = whitelist
      if ( is_array( $allowed_triggers ) && empty( $allowed_triggers ) ) {
        $allowed_triggers = $starter_triggers; // Safety fallback
      }

      // Check trigger against allowed list (null = all triggers allowed)
      if ( $allowed_triggers !== null && ! in_array( $trigger, (array) $allowed_triggers, true ) ) {
        // Debug log — L3: skip reason
        \Anyapi\AnyapiDebug::log( 'trigger', 'Skipped: trigger not in Starter whitelist', array(
          'integration_id' => $integration['id'] ?? '',
        ) );
        continue;
      }

      // Deferred: PlanHelper::canFire() checks cap and schedules Cron retry if exceeded.
      if ( ! \Anyapi\PlanHelper::canFire( $trigger, $order_id, $integration_id ) ) {
        // Debug log — L3: skip reason
        \Anyapi\AnyapiDebug::log( 'trigger', 'Skipped: monthly limit reached', array(
          'integration_id' => $integration['id'] ?? '',
        ) );
        continue;
      }

      // Debug log — L4: fire decision
      \Anyapi\AnyapiDebug::log( 'trigger', 'Firing integration', array(
        'integration_id' => $integration['id'] ?? '',
        'order_id'       => $order_id,
      ) );

      $this->fireIntegration( $order, $integration );
    }

  }

  // =========================================================================
  // handleThrottledFire — WP Cron retry entry point (anyapi_fire_integration)
  // =========================================================================

  /**
   * Called by WP Cron after a 30-second delay when the monthly cap was exceeded.
   * Resolves the order and delegates directly to fireIntegration(), skipping
   * canFire() so the deferred call is not blocked a second time.
   *
   * @param int    $order_id    WooCommerce order ID
   * @param array  $integration Integration record array (full record, not just ID)
   */
  public function handleThrottledFire( int $order_id, array $integration ): void {
    $order = wc_get_order( $order_id );
    if ( ! $order instanceof \WC_Order ) {
      return;
    }
    $this->fireIntegration( $order, $integration );
  }

  // =========================================================================
  // handleRetryFire — WP Cron retry entry point (anyapi_retry_integration)
  // =========================================================================

  /**
   * Called by WP Cron after a transient HTTP failure (429/502/503/504 or
   * WP_Error). Delegates to fireIntegration() with the retry marker set so
   * a second transient failure is logged as final, not rescheduled.
   *
   * @param int    $order_id    WooCommerce order ID
   * @param array  $integration Integration record array (full record, not just ID)
   */
  public function handleRetryFire( int $order_id, array $integration ): void {
    $order = wc_get_order( $order_id );
    if ( ! $order instanceof \WC_Order ) {
      return;
    }
    $this->fireIntegration( $order, $integration, true );
  }

  // =========================================================================
  // requestFollowingRedirects — manual 3xx follower with RFC 7231 method rewriting
  // =========================================================================

  /**
   * wp_remote_request() with redirection > 0 would reuse the original method on
   * 3xx, breaking endpoints (e.g. Google Apps Script) that redirect POST to a
   * GET-only URL. We disable WP's auto-follow and rewrite methods ourselves.
   */
  private function requestFollowingRedirects( string $url, array $args, int $max_hops = 3 ): array {

    $current_url    = $url;
    $current_args   = $args;
    $current_method = $args['method'] ?? 'GET';
    $hop_count      = 0;

    while ( true ) {

      $current_args['redirection'] = 0;
      $current_args['method']      = $current_method;

      $response = wp_remote_request( $current_url, $current_args );

      if ( is_wp_error( $response ) ) {
        return array(
          'response'     => $response,
          'final_url'    => $current_url,
          'final_method' => $current_method,
          'hops'         => $hop_count,
        );
      }

      $code = wp_remote_retrieve_response_code( $response );

      if ( ! in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
        return array(
          'response'     => $response,
          'final_url'    => $current_url,
          'final_method' => $current_method,
          'hops'         => $hop_count,
        );
      }

      $location = wp_remote_retrieve_header( $response, 'location' );
      if ( empty( $location ) ) {
        return array(
          'response'     => $response,
          'final_url'    => $current_url,
          'final_method' => $current_method,
          'hops'         => $hop_count,
        );
      }

      if ( $hop_count >= $max_hops ) {
        return array(
          'response'     => $response,
          'final_url'    => $current_url,
          'final_method' => $current_method,
          'hops'         => $hop_count,
        );
      }

      $next_url    = \WP_Http::make_absolute_url( $location, $current_url );
      $next_method = $current_method;
      $next_args   = $current_args;

      if ( in_array( $code, array( 301, 302, 303 ), true ) ) {
        $next_method = 'GET';
        unset( $next_args['body'] );
        foreach ( array_keys( $next_args['headers'] ?? array() ) as $header_key ) {
          if ( strtolower( $header_key ) === 'content-type' ) {
            unset( $next_args['headers'][ $header_key ] );
          }
        }
      }

      \Anyapi\AnyapiDebug::log( 'fire', 'Redirect followed', array(
        'from_url'    => OrderIntegrationHandler::maskUrlForLog( $current_url ),
        'to_url'      => OrderIntegrationHandler::maskUrlForLog( $next_url ),
        'status_code' => $code,
        'from_method' => $current_method,
        'to_method'   => $next_method,
      ) );

      $current_url    = $next_url;
      $current_method = $next_method;
      $current_args   = $next_args;
      $hop_count++;

    }
  }

  // =========================================================================
  // fireIntegration — build payload and send HTTP request
  // =========================================================================

  private function fireIntegration( \WC_Order $order, array $integration, bool $is_retry = false ): void {

    // Over-limit integrations of a limited type do not fire; the set is re-read here, not taken from the record.
    $gate_type = $integration['destination_type'] ?? 'url';
    if ( in_array( $gate_type, OrderIntegrationHandler::limitedTypes(), true )
      && in_array( (int) ( $integration['id'] ?? 0 ), OrderIntegrationHandler::destinationRoster( $gate_type )['over'], true ) ) {
      \Anyapi\AnyapiDebug::log( 'trigger', 'Skipped: ' . $gate_type . ' integration over plan limit', array(
        'integration_id' => $integration['id'] ?? '',
      ) );
      return;
    }

    $order_id = $order->get_id();

    // ── Resolve API key credentials ───────────────────────────────────────
    // Read api_key_id (ak_xxx reference), not old api_key raw string.
    // migrateRecord() in Handler ensures api_key_id exists on all records.
    $api_key_ref = $integration['api_key_id'] ?? $integration['api_key'] ?? '';
    $auth_header = $this->resolveAuth( $api_key_ref );

    // Debug log
    \Anyapi\AnyapiDebug::log( 'fire', 'Auth resolved', array(
      'integration_id' => $integration['id'] ?? '',
      'api_key_ref'    => $api_key_ref,
      'auth_type'      => ! empty( $auth_header ) ? 'set' : 'none',
    ) );

    // ── Build payload ─────────────────────────────────────────────────────
    $filter_mode = $integration['filter_mode'] ?? 'basic';
    $raw_payload = trim( (string) ( $integration['payload'] ?? '' ) );
    $order_data  = $order->get_data();

    if ( $filter_mode === 'basic' ) {
      // Basic mode: empty payload sends full order data; static JSON sent as-is.
      $decoded = json_decode( $raw_payload, true );
      if ( '' === $raw_payload || empty( $decoded ) ) {
        $payload_json = wp_json_encode( self::basicPayloadData( $order_data ) );
      } else {
        $payload_json = $raw_payload;
      }
    } else {
      // advanced / expert keep {{variable}} interpolation support.
      $payload_json = $this->interpolatePayload(
        '' !== $raw_payload ? $raw_payload : '{}',
        $order
      );
    }

    // Debug log
    \Anyapi\AnyapiDebug::log( 'fire', 'Payload built (pre-filter)', array(
      'integration_id'  => $integration['id'] ?? '',
      'filter_mode'     => $filter_mode,
      'payload_length'  => strlen( $payload_json ),
      'payload_preview' => mb_substr( $payload_json, 0, 300 ),
    ) );

    // ── Apply JSON filter (filter_mode) ───────────────────────────────────
    $filtered_payload = apply_filters(
      'anyapi_apply_json_filter',
      $payload_json,
      $filter_mode,
      $integration['selected_fields']   ?? array(),
      $integration['field_order']       ?? array(),
      $integration['raw_json_override'] ?? '',
      $order_data
    );

    // Debug log
    \Anyapi\AnyapiDebug::log( 'fire', 'Payload after filter', array(
      'integration_id'  => $integration['id'] ?? '',
      'filter_mode'     => $filter_mode,
      'payload_length'  => strlen( $filtered_payload ),
      'payload_preview' => mb_substr( $filtered_payload, 0, 300 ),
    ) );

    // ── Expert-mode payload integrity ─────────────────────────────────────
    // raw_json_override is the source of truth for expert mode. If the Lite
    // filter didn't apply it (callback absent, or plan check failed at fire
    // time), filtered_payload silently falls back to payload_json — abort
    // instead of sending a degraded payload.
    $expert_override = trim( (string) ( $integration['raw_json_override'] ?? '' ) );

    if ( 'expert' === $filter_mode && '' !== $expert_override ) {

      if ( $filtered_payload !== $payload_json ) {
        $filtered_payload = $this->interpolatePayload( $filtered_payload, $order );
      } else {
        \Anyapi\AnyapiDebug::log( 'filter', 'Expert override not applied; aborting fire', array(
          'integration_id' => $integration['id'] ?? '',
          'filter_mode'    => $filter_mode,
        ) );

        $this->writeLog( array(
          'order_id'  => $order_id,
          'http_code' => 0,
          'status'    => 'error',
          'trigger'   => $integration['trigger'],
          'method'    => $integration['http_method'] ?? 'POST',
          'api_url'   => OrderIntegrationHandler::maskSlackWebhook( (string) ( $integration['api_url'] ?? '' ) ),
          'payload'   => $filtered_payload,
          'response'  => 'Expert override not applied — fire aborted',
          'latency'   => null,
        ) );

        return;
      }
    }

    // ── Email destination ───────────────────────────────────────────────────
    // Returns before the HTTP send block below, so the retry logic never applies to email.
    $destination_type = $integration['destination_type'] ?? 'url';
    if ( 'email' === $destination_type ) {
      $to      = $this->interpolateOrderId( $integration['email_to'] ?? '', $order_id );
      $subject = $this->interpolateOrderId( $integration['email_subject'] ?? '', $order_id );
      $body = trim( (string) ( $integration['email_preamble'] ?? '' ) );
      $body = $this->interpolateEmailBody( $body, $order_id );

      $start   = microtime( true );
      $sent    = wp_mail( $to, $subject, $body );
      $latency = (int) round( ( microtime( true ) - $start ) * 1000 );

      $this->writeLog( array(
        'order_id'  => $order_id,
        'http_code' => $sent ? 200 : 0,
        'status'    => $sent ? 'success' : 'error',
        'trigger'   => $integration['trigger'],
        'method'    => 'EMAIL',
        'api_url'   => 'mailto:' . $to,
        'payload'   => $body,
        'response'  => $sent ? 'Email sent' : 'wp_mail failed',
        'latency'   => $latency,
      ) );
      return;
    }

    // ── Spreadsheet destination ─────────────────────────────────────────────
    // Returns before the HTTP send block; only transient statuses get the single Cron retry.
    if ( 'sheets' === $destination_type ) {
      $start  = microtime( true );
      $sheets = ( new GoogleSheets() )->appendOrder( $order );

      if ( $sheets['retry'] && ! $is_retry ) {
        \Anyapi\AnyapiDebug::log( 'fire', 'Transient failure — scheduling retry', array(
          'integration_id' => $integration['id'] ?? '',
          'http_code'      => $sheets['http_code'],
          'status'         => $sheets['status'],
          'delay_seconds'  => 60,
        ) );
        wp_schedule_single_event( time() + 60, 'anyapi_retry_integration', array( $order_id, $integration ) );
        return;
      }

      $this->writeLog( array(
        'order_id'  => $order_id,
        'http_code' => $sheets['http_code'],
        'status'    => $sheets['status'],
        'trigger'   => $integration['trigger'],
        'method'    => 'POST',
        'api_url'   => $sheets['url'],
        'payload'   => $sheets['payload'],
        'response'  => $sheets['response'],
        'latency'   => (int) round( ( microtime( true ) - $start ) * 1000 ),
      ) );
      return;
    }

    // ── Slack destination ───────────────────────────────────────────────────
    // A channel id posts through the Web API and returns here; a webhook falls through to the HTTP block below.
    if ( 'slack' === $destination_type ) {
      $slack_channel_id = (string) ( $integration['slack_channel_id'] ?? '' );

      if ( '' !== $slack_channel_id ) {
        $token = (string) get_option( \Anyapi\Controller\SlackConnect::OPT_TOKEN, '' );
        $body  = wp_json_encode( array(
          'channel' => $slack_channel_id,
          'text'    => $this->buildSlackMessage( $order, $integration ),
        ) );

        if ( '' === $token ) {
          $this->writeLog( array(
            'order_id'  => $order_id,
            'http_code' => 0,
            'status'    => 'error',
            'trigger'   => $integration['trigger'],
            'method'    => 'POST',
            'api_url'   => self::SLACK_POST_MESSAGE,
            'payload'   => $body,
            'response'  => 'Slack is not connected.',
            'latency'   => null,
          ) );
          return;
        }

        $start    = microtime( true );
        $response = wp_remote_post( self::SLACK_POST_MESSAGE, array(
          'headers' => array(
            'Authorization' => 'Bearer ' . $token,
            'Content-Type'  => 'application/json; charset=utf-8',
          ),
          'body'    => $body,
          'timeout' => 15,
        ) );
        $latency = (int) round( ( microtime( true ) - $start ) * 1000 );

        if ( is_wp_error( $response ) ) {
          \Anyapi\AnyapiDebug::log( 'fire', 'Slack Web API error (WP_Error)', array(
            'integration_id' => $integration['id'] ?? '',
            'http_code'      => 0,
            'ok'             => false,
            'error'          => $response->get_error_message(),
          ) );

          // No answer at all is the most transient failure; one Cron retry, logged by the retry itself.
          if ( ! $is_retry ) {
            $delay = 60;

            \Anyapi\AnyapiDebug::log( 'fire', 'Transient failure — scheduling retry', array(
              'integration_id' => $integration['id'] ?? '',
              'http_code'      => 0,
              'error'          => $response->get_error_message(),
              'delay_seconds'  => $delay,
            ) );

            wp_schedule_single_event( time() + $delay, 'anyapi_retry_integration', array( $order_id, $integration ) );
            return;
          }

          $this->writeLog( array(
            'order_id'  => $order_id,
            'http_code' => 0,
            'status'    => 'error',
            'trigger'   => $integration['trigger'],
            'method'    => 'POST',
            'api_url'   => self::SLACK_POST_MESSAGE,
            'payload'   => $body,
            'response'  => $response->get_error_message() . ' (retried after connection error)',
            'latency'   => null,
          ) );
          return;
        }

        $resp_body = wp_remote_retrieve_body( $response );
        $parsed    = json_decode( $resp_body, true );
        $ok        = is_array( $parsed ) && true === ( $parsed['ok'] ?? false );

        \Anyapi\AnyapiDebug::log( 'fire', 'Slack Web API response', array(
          'integration_id' => $integration['id'] ?? '',
          'http_code'      => wp_remote_retrieve_response_code( $response ),
          'ok'             => $ok,
          'error'          => is_array( $parsed ) ? (string) ( $parsed['error'] ?? '' ) : '',
        ) );

        $resp_code   = (int) wp_remote_retrieve_response_code( $response );
        $retry_note  = '';
        $slack_error = '';

        if ( ! $ok ) {
          $slack_error = is_array( $parsed ) ? (string) ( $parsed['error'] ?? '' ) : '';
          $error_class = $this->classifySlackError( $slack_error );

          if ( 'transient' === $error_class && ! $is_retry ) {
            $delay       = 60;
            $retry_after = wp_remote_retrieve_header( $response, 'retry-after' );
            if ( is_numeric( $retry_after ) ) {
              $delay = min( 300, max( 1, (int) $retry_after ) );
            }

            \Anyapi\AnyapiDebug::log( 'fire', 'Transient failure — scheduling retry', array(
              'integration_id' => $integration['id'] ?? '',
              'http_code'      => $resp_code,
              'error'          => $slack_error,
              'delay_seconds'  => $delay,
            ) );

            wp_schedule_single_event( time() + $delay, 'anyapi_retry_integration', array( $order_id, $integration ) );
            return;
          }

          if ( 'channel' === $error_class ) {
            // Re-read the stored record: on a Cron retry the integration is a snapshot from scheduling time.
            $stored = get_option( OrderIntegrationHandler::OPTION_KEY, array() );
            $rec_id = $integration['id'] ?? '';

            if ( '' !== $rec_id && isset( $stored[ $rec_id ] ) ) {
              $stored[ $rec_id ]['slack_channel_error']    = $slack_error;
              $stored[ $rec_id ]['slack_channel_error_at'] = current_time( 'mysql' );
              update_option( OrderIntegrationHandler::OPTION_KEY, $stored );
            }
          }

          // Only a recognised connection-level error clears the site-wide connection; never a fallback.
          if ( 'connection' === $error_class ) {
            \Anyapi\Controller\SlackConnect::invalidateConnection( $slack_error );
          }
        }

        if ( $is_retry ) {
          $retry_note = sprintf( ' (retried after %s)', $resp_code );
        }

        $this->writeLog( array(
          'order_id'  => $order_id,
          'http_code' => wp_remote_retrieve_response_code( $response ),
          'status'    => $ok ? 'success' : 'error',
          'trigger'   => $integration['trigger'],
          'method'    => 'POST',
          'api_url'   => self::SLACK_POST_MESSAGE,
          'payload'   => $body,
          'response'  => $resp_body . $retry_note,
          'latency'   => $latency,
        ) );
        return;
      }

      // A cleared channel with no webhook would otherwise return silently below; log it. Nothing to retry until a channel is chosen.
      if ( '' === (string) ( $integration['slack_webhook'] ?? '' ) && '' !== (string) ( $integration['slack_channel_error'] ?? '' ) ) {
        $this->writeLog( array(
          'order_id'  => $order_id,
          'http_code' => 0,
          'status'    => 'error',
          'trigger'   => $integration['trigger'],
          'method'    => 'POST',
          'api_url'   => self::SLACK_POST_MESSAGE,
          'payload'   => wp_json_encode( array( 'text' => $this->buildSlackMessage( $order, $integration ) ) ),
          'response'  => 'No Slack channel is set for this integration.',
          'latency'   => null,
        ) );
        return;
      }

      $integration['api_url']    = (string) ( $integration['slack_webhook'] ?? '' );
      $integration['http_method'] = 'POST';
      $integration['headers']     = array();
      $auth_header                = array();
      $filtered_payload           = wp_json_encode( array( 'text' => $this->buildSlackMessage( $order, $integration ) ) );
    }

    // ── HTTP request ──────────────────────────────────────────────────────
    $api_url     = $integration['api_url']     ?? '';
    $http_method = $integration['http_method'] ?? 'POST';   // Default POST
    $custom_hdrs = $integration['headers']     ?? array();  // [{key,value},...]

    if ( empty( $api_url ) ) {
      return;
    }

    // Build custom header map from stored array
    $extra_headers = array();
    foreach ( $custom_hdrs as $h ) {
      if ( ! empty( $h['key'] ) ) {
        $extra_headers[ $h['key'] ] = $h['value'] ?? '';
      }
    }

    $start_time = microtime( true );

    // Validate method — only POST / PUT / PATCH allowed
    $allowed_methods = array( 'POST', 'PUT', 'PATCH' );
    if ( ! in_array( strtoupper( $http_method ), $allowed_methods, true ) ) {
      $http_method = 'POST';
    }

    $args = array(
      'method'  => strtoupper( $http_method ),
      'headers' => array_merge(
        array( 'Content-Type' => 'application/json' ),
        $auth_header,
        $extra_headers    // custom headers come last — can override auth if misconfigured
      ),
      'body'    => $filtered_payload,
      'timeout' => 15,
    );

    $result       = $this->requestFollowingRedirects( $api_url, $args );
    $response     = $result['response'];
    $final_url    = $result['final_url'];
    $final_method = $result['final_method'];

    $latency_ms = (int) round( ( microtime( true ) - $start_time ) * 1000 );
    $log_url    = OrderIntegrationHandler::maskSlackWebhook( $final_url );

    $is_error_response = is_wp_error( $response );
    $resp_code          = $is_error_response ? 0 : wp_remote_retrieve_response_code( $response );
    $is_transient       = $is_error_response || in_array( $resp_code, array( 429, 502, 503, 504 ), true );

    // Debug log
    if ( $is_error_response ) {
      \Anyapi\AnyapiDebug::log( 'fire', 'HTTP error (WP_Error)', array(
        'integration_id' => $integration['id'] ?? '',
        'url'            => OrderIntegrationHandler::maskUrlForLog( $final_url ),
        'error_message'  => $response->get_error_message(),
      ) );
    } else {
      $resp_body = wp_remote_retrieve_body( $response );
      \Anyapi\AnyapiDebug::log( 'fire', 'HTTP response', array(
        'integration_id' => $integration['id'] ?? '',
        'url'            => OrderIntegrationHandler::maskUrlForLog( $final_url ),
        'method'         => $final_method,
        'response_code'  => $resp_code,
        'response_body'  => mb_substr( $resp_body, 0, 500 ),
      ) );
    }

    // Transient failure on the first attempt: schedule one Cron retry instead
    // of logging now. WP Cron is not a precise timer — the retry fires on the
    // next tick at/after the delay, not exactly at it.
    if ( $is_transient && ! $is_retry ) {
      $delay = 60;
      if ( ! $is_error_response ) {
        $retry_after = wp_remote_retrieve_header( $response, 'retry-after' );
        if ( is_numeric( $retry_after ) ) {
          $delay = min( 300, max( 1, (int) $retry_after ) );
        }
      }

      \Anyapi\AnyapiDebug::log( 'fire', 'Transient failure — scheduling retry', array(
        'integration_id' => $integration['id'] ?? '',
        'http_code'      => $resp_code,
        'delay_seconds'  => $delay,
      ) );

      wp_schedule_single_event( time() + $delay, 'anyapi_retry_integration', array( $order_id, $integration ) );
      return;
    }

    // ── Log result ────────────────────────────────────────────────────────
    // Log the final method/URL after redirects, not the originally configured
    // ones, so the log reflects what actually happened over the wire.
    $retry_note = $is_retry ? sprintf( ' (retried after %s)', $is_error_response ? 'connection error' : $resp_code ) : '';

    if ( $is_error_response ) {
      $this->writeLog( array(
        'order_id'  => $order_id,
        'http_code' => 0,
        'status'    => 'error',
        'trigger'   => $integration['trigger'],
        'method'    => $final_method,
        'api_url'   => $log_url,
        'payload'   => $filtered_payload,
        'response'  => $response->get_error_message() . $retry_note,
        'latency'   => null,
      ) );
      return;
    }

    $status = ( $resp_code >= 200 && $resp_code < 300 ) ? 'success' : 'error';

    $this->writeLog( array(
      'order_id'  => $order_id,
      'http_code' => $resp_code,
      'status'    => $status,
      'trigger'   => $integration['trigger'],
      'method'    => $final_method,
      'api_url'   => $log_url,
      'payload'   => $filtered_payload,
      'response'  => wp_remote_retrieve_body( $response ) . $retry_note,
      'latency'   => $latency_ms,
    ) );

  }

  // =========================================================================
  // Classify a Slack Web API error string
  // =========================================================================

  // Returns 'connection', 'channel' or 'transient'. Anything unlisted is transient on purpose: see the comment.
  private function classifySlackError( string $error ): string {

    // Token is dead for the whole site. invalid_auth and account_inactive are measured; token_revoked is inferred, not measured.
    $connection = array( 'invalid_auth', 'token_revoked', 'account_inactive' );

    // Destination channel is gone. channel_not_found and is_archived are both measured.
    $channel = array( 'channel_not_found', 'is_archived' );

    if ( in_array( $error, $connection, true ) ) {
      return 'connection';
    }

    if ( in_array( $error, $channel, true ) ) {
      return 'channel';
    }

    // Default is transient, including the named server-side errors (inferred, not measured). The two mistakes
    // are not symmetric: a permanent error read as transient costs one retry, while a transient error read as
    // permanent stops a working integration for a user who did nothing wrong. Do not invert this.
    return 'transient';
  }

  // =========================================================================
  // Resolve auth header from api_key reference or raw token
  // =========================================================================

  /**
   * $api_key_ref can be:
   *   - an API Key ID ('ak_xxx')  → look up stored key
   *   - a raw Bearer token string → send as-is
   */
  private function resolveAuth( string $api_key_ref ): array {

    if ( empty( $api_key_ref ) ) {
      return array();
    }

    $stored_keys = get_option( self::APIKEY_KEY, array() );

    // Look up by ID
    if ( str_starts_with( $api_key_ref, 'ak_' ) && isset( $stored_keys[ $api_key_ref ] ) ) {
      $key = $stored_keys[ $api_key_ref ];

      if ( ( $key['status'] ?? 'active' ) !== 'active' ) {
        return array();  // Key deactivated
      }

      if ( $key['type'] === 'basic' ) {
        $credentials = base64_encode( $key['username'] . ':' . $key['password'] );
        return array( 'Authorization' => 'Basic ' . $credentials );
      }

      if ( $key['type'] === 'bearer' ) {
        return array( 'Authorization' => 'Bearer ' . $key['key'] );
      }
    }

    // Fallback: treat as raw Bearer token
    return array( 'Authorization' => 'Bearer ' . $api_key_ref );
  }

  /**
   * Order data for the Basic payload, with each item group as a list of item data.
   * Order items do not serialize to JSON on their own, so each one is read through get_data().
   *
   * @param array $order_data Result of WC_Order::get_data(); not modified.
   * @return array
   */
  private static function basicPayloadData( array $order_data ): array {
    foreach ( array( 'line_items', 'tax_lines', 'shipping_lines', 'fee_lines', 'coupon_lines' ) as $group ) {
      if ( isset( $order_data[ $group ] ) && is_array( $order_data[ $group ] ) ) {
        $order_data[ $group ] = array_values( array_map(
          static fn( $item ) => $item instanceof \WC_Order_Item ? $item->get_data() : $item,
          $order_data[ $group ]
        ) );
      }
    }
    return $order_data;
  }

  // =========================================================================
  // Interpolate {{variable}} placeholders in payload template
  // =========================================================================

  private function interpolatePayload( string $template, \WC_Order $order ): string {

    if ( empty( $template ) ) {
      return '';
    }

    $order_data = $order->get_data();
    $replacements = $this->buildReplacements( $order, $order_data );

    $result = $template;
    foreach ( $replacements as $placeholder => $value ) {
      $result = str_replace( '{{' . $placeholder . '}}', $value, $result );
    }

    return $result;
  }

  /**
   * Build flat replacement map from a WC_Order.
   * Keys match {{variable}} placeholders users put in payload templates.
   */
  private function buildReplacements( \WC_Order $order, array $data ): array {

    $billing  = $data['billing']  ?? array();
    $shipping = $data['shipping'] ?? array();

    return array(
      // Order
      'order_id'          => (string) $order->get_id(),
      'order_number'      => $order->get_order_number(),
      'order_status'      => $order->get_status(),
      'order_date'        => $order->get_date_created()?->date( 'Y-m-d H:i:s' ) ?? '',
      'order_total'       => $order->get_total(),
      'order_subtotal'    => $order->get_subtotal(),
      'order_currency'    => $order->get_currency(),
      'payment_method'    => $order->get_payment_method(),
      'payment_title'     => $order->get_payment_method_title(),

      // Billing
      'billing_first_name'  => $billing['first_name'] ?? '',
      'billing_last_name'   => $billing['last_name']  ?? '',
      'billing_email'       => $billing['email']      ?? '',
      'billing_phone'       => $billing['phone']      ?? '',
      'billing_address_1'   => $billing['address_1']  ?? '',
      'billing_address_2'   => $billing['address_2']  ?? '',
      'billing_city'        => $billing['city']       ?? '',
      'billing_state'       => $billing['state']      ?? '',
      'billing_postcode'    => $billing['postcode']   ?? '',
      'billing_country'     => $billing['country']    ?? '',
      'billing_company'     => $billing['company']    ?? '',

      // Shipping
      'shipping_first_name' => $shipping['first_name'] ?? '',
      'shipping_last_name'  => $shipping['last_name']  ?? '',
      'shipping_address_1'  => $shipping['address_1']  ?? '',
      'shipping_address_2'  => $shipping['address_2']  ?? '',
      'shipping_city'       => $shipping['city']       ?? '',
      'shipping_state'      => $shipping['state']      ?? '',
      'shipping_postcode'   => $shipping['postcode']   ?? '',
      'shipping_country'    => $shipping['country']    ?? '',

      // Customer
      'customer_id'         => (string) $order->get_customer_id(),
      'customer_note'       => $order->get_customer_note(),

      // Items (JSON-encoded summary)
      'items_json'          => $this->buildItemsJson( $order ),
      'items_count'         => (string) $order->get_item_count(),

      // Site
      'site_url'            => get_site_url(),
      'site_name'           => get_bloginfo( 'name' ),
    );
  }

  /**
   * Build a JSON array of line items for {{items_json}}.
   */
  private function buildItemsJson( \WC_Order $order ): string {
    $items = array();
    foreach ( $order->get_items() as $item ) {
      $items[] = array(
        'product_id' => $item->get_product_id(),
        'name'       => $item->get_name(),
        'quantity'   => $item->get_quantity(),
        'subtotal'   => $item->get_subtotal(),
        'total'      => $item->get_total(),
        'sku'        => $item->get_product()?->get_sku() ?? '',
      );
    }
    return wp_json_encode( $items );
  }

  // =========================================================================
  // Slack destination helpers
  // =========================================================================

  /**
   * Build the Slack message text: the preset order card, or the stored custom text on plans that allow it.
   */
  private function buildSlackMessage( \WC_Order $order, array $integration ): string {
    // Slack mrkdwn treats & < > as control characters.
    $esc = static fn( $text ) => str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), (string) $text );

    $custom = trim( (string) ( $integration['slack_message'] ?? '' ) );
    if ( '' !== $custom && ! empty( \Anyapi\PlanDefaults::limits()['slack_custom_body'] ) ) {
      return $this->interpolateEmailBody( $custom, $order->get_id(), $esc );
    }

    $max   = 5;
    $parts = array();
    $count = 0;
    foreach ( $order->get_items() as $item ) {
      $count++;
      if ( $count <= $max ) {
        $parts[] = sprintf( '%s × %s', $esc( $item->get_quantity() ), $esc( $item->get_name() ) );
      }
    }
    $items_line = implode( ' · ', $parts );
    if ( $count > $max ) {
      $items_line .= sprintf( ' +%d more items', $count - $max );
    }

    return sprintf(
      "New order *#%s* — %s %s\n%s\nTotal: %s %s · Status: %s",
      $esc( $order->get_order_number() ),
      $esc( $order->get_billing_first_name() ),
      $esc( $order->get_billing_last_name() ),
      $items_line,
      $esc( $order->get_total() ),
      $esc( $order->get_currency() ),
      $esc( $order->get_status() )
    );
  }

  // =========================================================================
  // Email destination helpers
  // =========================================================================

  /**
   * Targeted single-token replace for email To/Subject fields.
   * Deliberately does not call interpolatePayload() — the full {{}} engine
   * stays Lite+/Expert-only.
   */
  private function interpolateOrderId( string $text, int $order_id ): string {
    return str_replace( '{{order_id}}', (string) $order_id, $text );
  }

  /**
   * Interpolate the email body against an allow-listed token map.
   * Starter ships order_summary + order_id only. Lite extends the map via
   * the anyapi_email_tokens filter — the full payload engine stays out of
   * the email path by design.
   * An optional escaper is applied to token values only, never to the body.
   */
  private function interpolateEmailBody( string $body, int $order_id, ?callable $escape = null ): string {
    if ( '' === $body ) {
      return $body;
    }

    $tokens = array(
      'order_id' => (string) $order_id,
    );

    // Only build the summary when the token is actually used.
    if ( false !== strpos( $body, '{{order_summary}}' ) ) {
      $tokens['order_summary'] = $this->buildOrderSummary( $order_id );
    }

    $tokens = apply_filters( 'anyapi_email_tokens', $tokens, $order_id, $body );

    // Slack passes an escaper; the email path passes none and stays plain text.
    foreach ( $tokens as $key => $value ) {
      $replacement = ( null === $escape ) ? (string) $value : (string) $escape( (string) $value );
      $body        = str_replace( '{{' . $key . '}}', $replacement, $body );
    }

    return $body;
  }

  /**
   * Build a plain-text order summary from the live order object.
   * Reads wc_get_order() directly rather than the payload, so the summary does not depend on its format.
   */
  private function buildOrderSummary( int $order_id ): string {
    $order = wc_get_order( $order_id );
    if ( ! $order ) {
      return '';
    }

    $w_unit = get_option( 'woocommerce_weight_unit', '' );
    $lines  = array();
    $lines[] = sprintf( 'Order #%s — %s', $order->get_order_number(), $order->get_status() );
    $lines[] = 'Date: ' . $order->get_date_created()?->date( 'Y-m-d H:i' );
    $lines[] = sprintf(
      'Customer: %s %s <%s>',
      $order->get_billing_first_name(),
      $order->get_billing_last_name(),
      $order->get_billing_email()
    );
    $lines[] = 'Items:';
    foreach ( $order->get_items() as $item ) {
      $product = $item->get_product();
      $name    = $item->get_name();
      $qty     = $item->get_quantity();
      $total   = $order->get_formatted_line_subtotal( $item ); // includes currency
      $lines[] = sprintf( '  - %s × %s — %s', $name, $qty, wp_strip_all_tags( $total ) );

      $weight = ( $product && '' !== $product->get_weight() )
        ? $product->get_weight() . ' ' . $w_unit
        : '—';
      // wc_format_dimensions() already appends the dimension unit.
      $dims = ( $product ) ? wc_format_dimensions( $product->get_dimensions( false ) ) : '';
      if ( '' === $dims || 'N/A' === $dims ) {
        $dims = '—';
      }
      $lines[] = sprintf( '      Weight: %s  |  Dimensions: %s', $weight, $dims );
    }
    $lines[] = 'Total: ' . wp_strip_all_tags( $order->get_formatted_order_total() );

    $summary = implode( "\n", $lines );

    // WooCommerce formatted totals/dimensions return HTML entities; decode for plain-text email.
    return html_entity_decode( $summary, ENT_QUOTES, 'UTF-8' );
  }

  // =========================================================================
  // Write to DB log table
  // =========================================================================

  private function writeLog( array $entry ): void {

    global $wpdb;
    $table = $wpdb->prefix . 'anyapi_log_anyapi';

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
    $wpdb->insert(
      $table,
      array(
        'order_id'  => intval( $entry['order_id'] ),
        'http_code' => intval( $entry['http_code'] ),
        'status'    => sanitize_text_field( $entry['status'] ),
        'trigger'   => sanitize_text_field( $entry['trigger'] ),
        'method'    => sanitize_text_field( $entry['method'] ?? 'POST' ),
        'api_url'   => esc_url_raw( $entry['api_url'] ),
        'payload'   => $entry['payload'],
        // Not sanitize_text_field()'d — raw JSON/HTML is needed for debugging; escape on output instead.
        'response'  => mb_substr( (string) ( $entry['response'] ?? '' ), 0, 2000 ),
        'latency'   => isset( $entry['latency'] ) ? intval( $entry['latency'] ) : null,
      ),
      array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d' )
    );

    // Invalidate log count cache
    wp_cache_delete( 'anyapi_log_count', 'anyapi_log_cache' );

    // Keep log count in sync (used by review banner)
    $count = get_option( 'anyapi_log_count', 0 );
    update_option( 'anyapi_log_count', intval( $count ) + 1 );

  }

}