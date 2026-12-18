<?php
/**
 * OrderIntegrationHandler.php
 *
 * AJAX handler for Order Integration CRUD.
 *
 * @package AnyApi
 */


namespace Anyapi\Controller;

if ( ! defined( 'ABSPATH' ) ) exit;

class OrderIntegrationHandler {

  const OPTION_KEY = 'anyapi_wc_orderapi';
  const NONCE_KEY  = 'anyapi_integration_nonce';

  const ALLOWED_METHODS = array( 'POST', 'PUT', 'PATCH' );

  // ── Register AJAX hooks ───────────────────────────────────────────────────

  public function init(): void {
    add_action( 'wp_ajax_anyapi_save_integration',   array( $this, 'ajaxSave' ) );
    add_action( 'wp_ajax_anyapi_load_integration',   array( $this, 'ajaxLoad' ) );
    add_action( 'wp_ajax_anyapi_delete_integration', array( $this, 'ajaxDelete' ) );
    add_action( 'wp_ajax_anyapi_list_integrations',  array( $this, 'ajaxList' ) );
    add_action( 'wp_ajax_anyapi_toggle_integration', array( $this, 'ajaxToggle' ) );
  }

  // =========================================================================
  // AJAX: Save (create or update)
  // =========================================================================

  public function ajaxSave(): void {

    check_ajax_referer( self::NONCE_KEY, 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
      wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
    }

    // ── Sanitize ─────────────────────────────────────────────────────────

    $integration_id    = intval( $_POST['integration_id'] ?? 0 );
    $name              = sanitize_text_field( wp_unslash( $_POST['name']      ?? '' ) );
    $api_url           = esc_url_raw( wp_unslash( $_POST['api_url']           ?? '' ) );
    $api_key_id        = sanitize_text_field( wp_unslash( $_POST['api_key_id'] ?? '' ) );
    $payload           = sanitize_textarea_field( wp_unslash( $_POST['payload']  ?? '' ) );
    $trigger           = sanitize_key( wp_unslash( $_POST['trigger']             ?? '' ) );

    // HTTP method
    $http_method       = strtoupper( sanitize_key( wp_unslash( $_POST['http_method'] ?? 'POST' ) ) );

    $filter_mode       = sanitize_key( wp_unslash( $_POST['filter_mode']         ?? 'basic' ) );
    $raw_selected      = sanitize_textarea_field( wp_unslash( $_POST['selected_fields'] ?? '[]' ) );
    $raw_field_order   = sanitize_textarea_field( wp_unslash( $_POST['field_order']     ?? '[]' ) );
    $raw_json_override = sanitize_textarea_field( wp_unslash( $_POST['raw_json_override'] ?? '' ) );

    // Custom headers  [{key, value}, ...]
    $raw_headers       = sanitize_textarea_field( wp_unslash( $_POST['headers'] ?? '[]' ) );

    $selected_fields   = $this->sanitizeFieldArray( json_decode( $raw_selected,    true ) ?? array() );
    $field_order       = $this->sanitizeFieldArray( json_decode( $raw_field_order, true ) ?? array() );
    $headers           = $this->sanitizeHeaders(    json_decode( $raw_headers,     true ) ?? array() );

    // Destination type
    $destination_type = sanitize_key( wp_unslash( $_POST['destination_type'] ?? 'url' ) );
    if ( ! in_array( $destination_type, array( 'url', 'email', 'sheets', 'slack' ), true ) ) {
      $destination_type = 'url';
    }
    $email_to       = sanitize_email( wp_unslash( $_POST['email_to'] ?? '' ) );
    $email_subject  = sanitize_text_field( wp_unslash( $_POST['email_subject'] ?? '' ) );
    $email_preamble = sanitize_textarea_field( wp_unslash( $_POST['email_preamble'] ?? '' ) );
    $slack_webhook  = esc_url_raw( trim( wp_unslash( $_POST['slack_webhook'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw() sanitizes; trim() runs first so trailing spaces are dropped, not encoded.
    $slack_channel_id   = sanitize_text_field( wp_unslash( $_POST['slack_channel_id'] ?? '' ) );
    $slack_channel_name = sanitize_text_field( wp_unslash( $_POST['slack_channel_name'] ?? '' ) );
    // The workspace travels with the channel: a channel id only means something inside the workspace that issued it.
    $slack_channel_team = '' !== $slack_channel_id
      ? (string) ( \Anyapi\Controller\SlackConnect::status()['team_id'] ?? '' )
      : '';
    $slack_message = $this->sanitizeSlackMessage( wp_unslash( $_POST['slack_message'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitizeSlackMessage(); tags kept for Slack mrkdwn.

    $created_via = sanitize_key( wp_unslash( $_POST['created_via'] ?? '' ) );
    $created_via = in_array( $created_via, array( 'template', 'manual' ), true ) ? $created_via : 'manual';

    // ── Plan data ─────────────────────────────────────────────────────────

    $limits = \Anyapi\PlanDefaults::limits();
    $is_new = ( $integration_id === 0 );

    // An edit that leaves the webhook field blank keeps the stored one: the stored webhook is never sent back to the browser.
    // On the channel path the blank is deliberate, so the stored webhook must not come back alongside the channel.
    $stored_record = $is_new ? null : ( get_option( self::OPTION_KEY, array() )[ $integration_id ] ?? null );
    if ( 'slack' === $destination_type && '' === $slack_webhook && '' === $slack_channel_id && is_array( $stored_record ) ) {
      $slack_webhook = esc_url_raw( (string) ( $stored_record['slack_webhook'] ?? '' ) );
    }

    // ── Validation ───────────────────────────────────────────────────────

    $errors = array();

    if ( 'email' === $destination_type ) {
      if ( empty( $email_to ) || ! filter_var( $email_to, FILTER_VALIDATE_EMAIL ) ) {
        $errors[] = __( 'A valid recipient email is required.', 'anyapi' );
      }
      if ( '' === trim( $email_subject ) ) {
        $errors[] = __( 'Email subject is required.', 'anyapi' );
      }
    } elseif ( 'slack' === $destination_type ) {
      // Keep in step with the webhook check in validateStep (src/js/order-api.js).
      if ( '' !== $slack_channel_id ) {
        // Slack is the authority on channel ids, so the id is not checked against the cached list.
        if ( '' === $slack_channel_name ) {
          $errors[] = __( 'Choose a Slack channel.', 'anyapi' );
        }
        $slack_webhook = '';
      } elseif ( '' === $slack_webhook ) {
        $errors[] = __( 'Enter the Slack webhook URL.', 'anyapi' );
      } elseif (
        ! filter_var( $slack_webhook, FILTER_VALIDATE_URL )
        || 'https' !== strtolower( (string) wp_parse_url( $slack_webhook, PHP_URL_SCHEME ) )
        || 'hooks.slack.com' !== strtolower( (string) wp_parse_url( $slack_webhook, PHP_URL_HOST ) )
      ) {
        $errors[] = __( 'That is not a Slack webhook URL. It should start with https://hooks.slack.com/', 'anyapi' );
      }
    } elseif ( 'url' === $destination_type ) {
      if ( empty( $api_url ) ) {
        $errors[] = __( 'API URL is required.', 'anyapi' );
      } elseif ( ! filter_var( $api_url, FILTER_VALIDATE_URL ) ) {
        $errors[] = __( 'Invalid API URL format.', 'anyapi' );
      } elseif ( strpos( $api_url, 'https://' ) !== 0 ) {
        $errors[] = __( 'API URL must use HTTPS.', 'anyapi' );
      }
    }

    // Payload is optional; validate JSON only when present.
    if ( '' !== trim( $payload ) && json_decode( $payload ) === null ) {
      $errors[] = __( 'Payload is not valid JSON.', 'anyapi' );
    }

    if ( empty( $trigger ) ) {
      $errors[] = __( 'Trigger is required.', 'anyapi' );
    }

    if ( ! in_array( $http_method, self::ALLOWED_METHODS, true ) ) {
      $http_method = 'POST';  // Fallback silently — not user-facing
    }

    if ( ! in_array( $filter_mode, array( 'basic', 'advanced', 'expert' ), true ) ) {
      $errors[] = __( 'Invalid filter mode.', 'anyapi' );
    }

    // Validate api_key_id: must be empty or a valid ak_xxx ID
    if ( ! empty( $api_key_id ) ) {
      if ( ! preg_match( '/^ak_[a-f0-9]+$/i', $api_key_id ) ) {
        $errors[] = __( 'Invalid API Key reference.', 'anyapi' );
      } else {
        // Verify the key actually exists
        $stored_keys = get_option( ApiKeyHandler::OPTION_KEY, array() );
        if ( ! isset( $stored_keys[ $api_key_id ] ) ) {
          $errors[] = __( 'Selected API Key not found. Please re-select.', 'anyapi' );
        }
      }
    }

    if ( ! empty( $errors ) ) {
      wp_send_json_error( array( 'message' => implode( ' ', $errors ) ), 422 );
    }

    // ── Trigger gate via filter hook ──────────────────────────────

    $starter_triggers = array( 'watch_orders', 'watch_new_orders', 'watch_processing_order' );
    $allowed_triggers = apply_filters( 'anyapi_allowed_triggers', $starter_triggers );

    // null = all allowed (Lite active); array = whitelist check
    if ( $allowed_triggers !== null && ! in_array( $trigger, (array) $allowed_triggers, true ) ) {
      wp_send_json_error( array(
        'message'     => __( 'This trigger is available on Lite plan and above.', 'anyapi' ),
        'gate'        => 'trigger',
        'upgrade_url' => $limits['upgrade_url'],
      ), 403 );
    }

    // ── JSON filter gate via filter hook ───────────────────────────

    $json_filter_enabled = apply_filters( 'anyapi_json_filter_enabled', false );
    if ( ! $json_filter_enabled && in_array( $filter_mode, array( 'advanced', 'expert' ), true ) ) {
      wp_send_json_error( array(
        'message'     => __( 'JSON Filter is available on Lite plan and above.', 'anyapi' ),
        'gate'        => 'json_filter',
        'upgrade_url' => $limits['upgrade_url'],
      ), 403 );
    }

    // ── Destination cap gate ────────────────────────────────────────

    // An edit that keeps its destination type cannot raise the count for that type, so only creates and type changes are checked.
    $type_unchanged = is_array( $stored_record )
      && ( $stored_record['destination_type'] ?? 'url' ) === $destination_type;

    $dest_limit = $limits[ $destination_type . '_destinations' ] ?? PHP_INT_MAX;
    if ( ! $type_unchanged && PHP_INT_MAX !== $dest_limit && self::countByDestination( $destination_type, $integration_id ) >= $dest_limit ) {
      // Free plan: upgrade modal; other plans: plain note.
      if ( 'starter' === \Anyapi\PlanHelper::currentPlan() ) {
        wp_send_json_error( array(
          'gate'        => $destination_type . '_destinations',
          'upgrade_url' => $limits['upgrade_url'],
        ), 403 );
      }
      wp_send_json_error( array(
        'message' => self::capNote( $destination_type, (int) $dest_limit ),
      ), 403 );
    }

    // ── Build & persist ───────────────────────────────────────────────────

    $integrations = get_option( self::OPTION_KEY, array() );
    $now          = current_time( 'mysql' );

    if ( ! $is_new && isset( $integrations[ $integration_id ] ) ) {

      // UPDATE — migrate old record first
      $record                        = $this->migrateRecord( $integrations[ $integration_id ] );
      $record['name']                = $name ?: ( $record['name'] ?? 'Integration #' . $integration_id );
      $record['api_url']             = $api_url;
      $record['api_key_id']          = $api_key_id;
      $record['payload']             = $payload;
      $record['trigger']             = $trigger;
      $record['http_method']         = $http_method;
      $record['headers']             = $headers;
      $record['filter_mode']         = $filter_mode;
      $record['selected_fields']     = $selected_fields;
      $record['field_order']         = $field_order;
      $record['raw_json_override']   = $raw_json_override;
      $record['destination_type']    = $destination_type;
      $record['email_to']            = $email_to;
      $record['email_subject']       = $email_subject;
      $record['email_preamble']      = $email_preamble;
      $record['slack_webhook']       = $slack_webhook;
      $record['slack_channel_id']    = $slack_channel_id;
      $record['slack_channel_name']  = $slack_channel_name;
      $record['slack_channel_team']  = $slack_channel_team;
      $record['slack_message']       = $slack_message;
      // A stored channel error is stale once the user saves a destination.
      unset( $record['slack_channel_error'], $record['slack_channel_error_at'] );
      // created_via is kept: it records how the integration was created, not how it was last edited.
      $record['updated_at']          = $now;

    } else {

      // CREATE
      $integration_id = $this->nextId( $integrations );
      $record = array(
        'id'                 => $integration_id,
        'name'               => $name ?: 'Integration #' . $integration_id,
        'api_url'            => $api_url,
        'api_key_id'         => $api_key_id,
        'payload'            => $payload,
        'trigger'            => $trigger,
        'http_method'        => $http_method,
        'headers'            => $headers,
        'filter_mode'        => $filter_mode,
        'selected_fields'    => $selected_fields,
        'field_order'        => $field_order,
        'raw_json_override'  => $raw_json_override,
        'destination_type'   => $destination_type,
        'email_to'           => $email_to,
        'email_subject'      => $email_subject,
        'email_preamble'     => $email_preamble,
        'slack_webhook'      => $slack_webhook,
        'slack_channel_id'   => $slack_channel_id,
        'slack_channel_name' => $slack_channel_name,
        'slack_channel_team' => $slack_channel_team,
        'slack_message'     => $slack_message,
        'created_via'        => $created_via,
        'status'             => 'active',
        'created_at'         => $now,
        'updated_at'         => $now,
      );
    }

    $integrations[ $integration_id ] = $record;
    update_option( self::OPTION_KEY, $integrations );

    wp_send_json_success( array(
      'message'        => $is_new
        ? __( 'Integration created.', 'anyapi' )
        : __( 'Integration updated.', 'anyapi' ),
      'integration_id' => $integration_id,
      'record'         => $this->safeRecord( $record ),
      'paused'         => \Anyapi\Views\SheetsPaused::refresh(),
    ) );
  }

  // =========================================================================
  // AJAX: Load single record (for edit form — returns full record)
  // =========================================================================

  public function ajaxLoad(): void {

    check_ajax_referer( self::NONCE_KEY, 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
      wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
    }

    $id           = intval( $_POST['integration_id'] ?? 0 );
    $integrations = get_option( self::OPTION_KEY, array() );

    if ( ! isset( $integrations[ $id ] ) ) {
      wp_send_json_error( array( 'message' => 'Integration not found.' ), 404 );
    }

    // Migrate old record schema before returning
    $record = $this->migrateRecord( $integrations[ $id ] );

    // Persist migration if record was updated
    if ( $record !== $integrations[ $id ] ) {
      $integrations[ $id ] = $record;
      update_option( self::OPTION_KEY, $integrations );
    }

    // The stored webhook is a credential and must not reach the browser; the wizard keys its edit-mode placeholder and validation bypass off the derived segments.
    $slack_parts          = self::slackWebhookParts( (string) ( $record['slack_webhook'] ?? '' ) );
    $record['slack_seg1'] = $slack_parts['seg1'];
    $record['slack_seg2'] = $slack_parts['seg2'];
    unset( $record['slack_webhook'] );

    wp_send_json_success( array( 'record' => $record ) );
  }

  // =========================================================================
  // AJAX: Delete
  // =========================================================================

  public function ajaxDelete(): void {

    check_ajax_referer( self::NONCE_KEY, 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
      wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
    }

    $id           = intval( $_POST['integration_id'] ?? 0 );
    $integrations = get_option( self::OPTION_KEY, array() );

    if ( ! isset( $integrations[ $id ] ) ) {
      wp_send_json_error( array( 'message' => 'Integration not found.' ), 404 );
    }

    unset( $integrations[ $id ] );
    update_option( self::OPTION_KEY, $integrations );

    wp_send_json_success( array(
      'message'        => __( 'Integration deleted.', 'anyapi' ),
      'integration_id' => $id,
      'paused'         => \Anyapi\Views\SheetsPaused::refresh(),
    ) );
  }

  // =========================================================================
  // AJAX: List all (safe subset — no payload / credentials)
  // =========================================================================

  public function ajaxList(): void {

    check_ajax_referer( self::NONCE_KEY, 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
      wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
    }

    $integrations = get_option( self::OPTION_KEY, array() );

    wp_send_json_success( array(
      'integrations' => array_map(
        fn( $r ) => $this->safeRecord( $this->migrateRecord( $r ) ),
        array_values( $integrations )
      ),
    ) );
  }

  // =========================================================================
  // AJAX: Toggle active / inactive
  // =========================================================================

  public function ajaxToggle(): void {

    check_ajax_referer( self::NONCE_KEY, 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
      wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
    }

    $id     = intval( $_POST['integration_id'] ?? 0 );
    $active = ( sanitize_text_field( wp_unslash( $_POST['active'] ?? '0' ) ) ) === '1';

    $integrations = get_option( self::OPTION_KEY, array() );

    if ( ! isset( $integrations[ $id ] ) ) {
      wp_send_json_error( array( 'message' => 'Integration not found.' ), 404 );
    }

    $integrations[ $id ]['status']     = $active ? 'active' : 'inactive';
    $integrations[ $id ]['updated_at'] = current_time( 'mysql' );
    update_option( self::OPTION_KEY, $integrations );

    wp_send_json_success( array(
      'message'        => $active
        ? __( 'Integration activated.', 'anyapi' )
        : __( 'Integration deactivated.', 'anyapi' ),
      'integration_id' => $id,
      'status'         => $integrations[ $id ]['status'],
      'paused'         => \Anyapi\Views\SheetsPaused::refresh(),
    ) );
  }

  // =========================================================================
  // JS data (wp_localize_script)
  // =========================================================================

  // Slug => icon, label and description; the one source for the list in PHP and JS.
  public static function triggerMap(): array {
    return array(
      'watch_orders'           => array( 'icon' => '🛒', 'label' => 'Watch Orders',  'desc' => 'Fires on the thank-you page after checkout' ),
      'watch_new_orders'       => array( 'icon' => '🆕', 'label' => 'New Order',     'desc' => 'Fires when a new order is created' ),
      'watch_pending_order'    => array( 'icon' => '⏳', 'label' => 'Pending',       'desc' => 'Order status → pending' ),
      'watch_processing_order' => array( 'icon' => '⚙️', 'label' => 'Processing',    'desc' => 'Order status → processing' ),
      'watch_on_hold_order'    => array( 'icon' => '🛑', 'label' => 'On Hold',       'desc' => 'Order status → on-hold' ),
      'watch_completed_order'  => array( 'icon' => '✅', 'label' => 'Completed',     'desc' => 'Order status → completed' ),
      'watch_cancelled_order'  => array( 'icon' => '❌', 'label' => 'Cancelled',     'desc' => 'Order status → cancelled' ),
      'watch_refunded_order'   => array( 'icon' => '💸', 'label' => 'Refunded',      'desc' => 'Order status → refunded' ),
      'watch_failed_order'     => array( 'icon' => '⚠️', 'label' => 'Failed',        'desc' => 'Order status → failed' ),
    );
  }

  public static function getJsData(): array {

    $plan   = \Anyapi\PlanHelper::currentPlan();
    $limits = \Anyapi\PlanHelper::currentLimits();
    $used   = \Anyapi\PlanHelper::usedCallsThisMonth();

    $call_limit = $limits['monthly_calls'] === PHP_INT_MAX ? -1 : $limits['monthly_calls'];

    // Pass safe API Key list so Step 1 can render a dropdown
    $raw_keys   = get_option( ApiKeyHandler::OPTION_KEY, array() );
    $key_list   = array_map(
      fn( $k ) => array(
        'id'     => $k['id'],
        'name'   => $k['name'],
        'type'   => $k['type'],
        'status' => $k['status'] ?? 'active',
      ),
      array_values( $raw_keys )
    );

    return array(
      'ajax_url'          => admin_url( 'admin-ajax.php' ),
      'nonce'             => wp_create_nonce( self::NONCE_KEY ),
      'plan'              => $plan,
      'plan_label'        => $limits['label'],
      'upgrade_url'       => $limits['upgrade_url'],
      'order_api_url'     => admin_url( 'admin.php?page=anyapi_orderapi' ),
      'limits'            => array(
        'monthly_calls'     => $call_limit,
        'json_filter'       => $limits['json_filter'],
        'all_triggers'      => $limits['all_triggers'],
        'allowed_triggers'  => $limits['allowed_triggers'],
      ),
      'usage'             => array(
        'calls_this_month'  => $used,
      ),
      'paused'            => \Anyapi\Views\SheetsPaused::state(),
      'api_keys'          => $key_list,    // for Step 1 dropdown
      'list'              => array(
        'sheet_title'     => GoogleSheets::SHEET_TITLE,
        'tab_title'       => GoogleSheets::TAB_TITLE,
        'columns'         => GoogleSheets::HEADERS,
        'sheet_url'       => (string) get_option( GoogleConnect::OPT_SHEET_URL, '' ),
        'trigger_labels'  => array_map( fn( $t ) => $t['icon'] . ' ' . $t['label'], self::triggerMap() ),
        'trigger_descs'   => array_map( fn( $t ) => $t['desc'], self::triggerMap() ),
      ),
      'i18n'              => array(
        'save_success'      => __( 'Integration saved successfully!', 'anyapi' ),
        'save_error'        => __( 'Failed to save. Please check your inputs.', 'anyapi' ),
        'delete_confirm'    => __( 'Delete this integration? This cannot be undone.', 'anyapi' ),
        'delete_success'    => __( 'Integration deleted.', 'anyapi' ),
        'toggle_success'    => __( 'Status updated.', 'anyapi' ),
        'toggle_title'      => __( 'Toggle active', 'anyapi' ),
        'trigger_locked'    => __( 'Lite reacts to the orders that need your attention — cancelled, refunded, failed and on-hold.', 'anyapi' ),
        'filter_locked'     => __( 'Basic sends the full order object. Advanced and Expert let you pick or rewrite the fields — both run on Lite.', 'anyapi' ),
        'upgrade_cta'       => __( 'Upgrade Now →', 'anyapi' ),
        'saving'            => __( 'Saving…', 'anyapi' ),
        'deleting'          => __( 'Deleting…', 'anyapi' ),
        'loading'           => __( 'Loading…', 'anyapi' ),
        'no_api_key'        => __( 'No authentication (public API)', 'anyapi' ),
        'email_to_required' => __( 'Recipient email is required.', 'anyapi' ),
        'email_to_invalid'  => __( 'Enter a valid email address.', 'anyapi' ),
        'email_subject_required' => __( 'Subject is required.', 'anyapi' ),
        'list_sheet_method'      => __( 'Spreadsheet append (no HTTP method, no auth)', 'anyapi' ),
        'list_sheet_label'       => __( 'Spreadsheet', 'anyapi' ),
        'list_columns_label'     => __( 'Columns', 'anyapi' ),
        'list_tab'               => __( 'tab', 'anyapi' ),
        'list_open'              => __( 'Open', 'anyapi' ),
        'list_filter_sheets'     => __( 'Fixed columns — the JSON filter does not apply.', 'anyapi' ),
        'slack_webhook_required' => __( 'Enter the Slack webhook URL.', 'anyapi' ),
        'slack_webhook_invalid'  => __( 'That is not a Slack webhook URL. It should start with https://hooks.slack.com/', 'anyapi' ),
        'list_slack_channel'     => __( 'Slack channel', 'anyapi' ),
        'list_slack_method'      => __( 'Slack webhook (POST, credential in the URL)', 'anyapi' ),
        'list_channel'           => __( 'Channel', 'anyapi' ),
        'list_message'           => __( 'Message', 'anyapi' ),
        'slack_msg_preset'       => __( 'Order summary card', 'anyapi' ),
        'slack_msg_custom'       => __( 'Custom message', 'anyapi' ),
        'slack_msg_sub'          => __( 'Order · Customer · Items · Total · Status', 'anyapi' ),
        /* translators: %s: first two path segments of the webhook, e.g. "services / T0123" */
        'slack_channel_sub'      => __( '%s · the channel this webhook posts to', 'anyapi' ),
        'list_filter_slack'      => __( 'The JSON filter does not apply to Slack — the message is what gets sent.', 'anyapi' ),
        'list_filter_email'      => __( 'The JSON filter does not apply to email — the message body is what gets sent.', 'anyapi' ),
        'slack_channel_required' => __( 'Choose a Slack channel.', 'anyapi' ),
        'slack_channels_failed'  => __( 'The channel list could not be loaded. Please try again in a minute.', 'anyapi' ),
        'slack_channel_label'    => __( 'Channel', 'anyapi' ),
        'slack_channels_empty'   => __( 'No channels loaded. Use the refresh button to load the list again.', 'anyapi' ),
      ),
    );
  }

  // =========================================================================
  // Helpers
  // =========================================================================

  /**
   * Migrate old record schema to v2 without data loss.
   *
   * v1 had:  api_key (raw string)
   * v2 uses: api_key_id (ak_xxx reference)
   *
   * If old api_key was already an ak_xxx ID → move it to api_key_id.
   * If old api_key was a raw token → discard (cannot recover mapping).
   */
  private function migrateRecord( array $r ): array {

    // api_key → api_key_id
    if ( isset( $r['api_key'] ) && ! isset( $r['api_key_id'] ) ) {
      $old_key = $r['api_key'];
      $r['api_key_id'] = preg_match( '/^ak_[a-f0-9]+$/i', $old_key ) ? $old_key : '';
      unset( $r['api_key'] );
    }

    // Backfill new fields with defaults
    $r['name']        ??= 'Integration #' . ( $r['id'] ?? '' );
    $r['http_method'] ??= 'POST';
    $r['headers']     ??= array();
    $r['updated_at']  ??= $r['created_at'] ?? current_time( 'mysql' );

    $r['destination_type'] ??= 'url';
    $r['email_to']         ??= '';
    $r['email_subject']    ??= '';
    $r['email_preamble']   ??= '';
    $r['slack_webhook']    ??= '';
    $r['slack_message']    ??= '';

    $r['created_via'] = in_array( $r['created_via'] ?? '', array( 'template', 'manual' ), true ) ? $r['created_via'] : 'manual';

    return $r;
  }

  /**
   * Return safe subset of a record for JS (no payload, no credentials).
   */
  private function safeRecord( array $r ): array {
    return array(
      'id'          => $r['id'],
      'name'        => $r['name']        ?? 'Integration #' . $r['id'],
      'api_url'     => $r['api_url'],
      'api_key_id'  => $r['api_key_id']  ?? '',  // [CHANGED from api_key]
      'destination_type' => $r['destination_type'] ?? 'url',
      'email_to'          => $r['email_to'] ?? '',
      'email_subject'     => $r['email_subject'] ?? '',
      'email_preamble'    => $r['email_preamble'] ?? '',
      'slack_seg1'        => self::slackWebhookParts( (string) ( $r['slack_webhook'] ?? '' ) )['seg1'],
      'slack_seg2'        => self::slackWebhookParts( (string) ( $r['slack_webhook'] ?? '' ) )['seg2'],
      'slack_channel_id'   => $r['slack_channel_id']   ?? '',
      'slack_channel_name' => $r['slack_channel_name'] ?? '',
      'slack_channel_error' => $r['slack_channel_error'] ?? '',
      'slack_message'     => $r['slack_message'] ?? '',
      'slack_custom'     => self::slackIsCustom( $r ),
      'trigger'     => $r['trigger'],
      'http_method' => $r['http_method'] ?? 'POST',
      'filter_mode' => $r['filter_mode'] ?? 'basic',
      'payload'           => $r['payload'] ?? '',
      'selected_fields'   => $r['selected_fields'] ?? array(),
      'field_order'       => $r['field_order'] ?? array(),
      'raw_json_override' => $r['raw_json_override'] ?? '',
      'created_via' => $r['created_via'] ?? 'manual',
      'status'      => $r['status'] ?? 'active',
      'created_at'  => $r['created_at'] ?? '',
      'updated_at'  => $r['updated_at'],
    );
  }

  /**
   * Sanitize field path strings.
   * Allows: a-z A-Z 0-9 _ .  (e.g. "billing.email")
   */
  private function sanitizeFieldArray( array $fields ): array {
    return array_values(
      array_filter(
        array_map(
          fn( $f ) => preg_replace( '/[^a-zA-Z0-9_.]/', '', (string) $f ),
          $fields
        ),
        fn( $f ) => ! empty( $f )
      )
    );
  }

  /**
   * Sanitize the Slack custom message without stripping tags: mrkdwn <url|text> is legitimate here, and output escaping protects the admin screens.
   */
  private function sanitizeSlackMessage( $value ): string {
    if ( ! is_string( $value ) ) {
      return '';
    }
    $value = wp_check_invalid_utf8( $value );
    $value = str_replace( array( "\r\n", "\r" ), "\n", $value );
    return (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value );
  }

  /**
   * Sanitize custom headers array.
   * Input:  [['key' => 'X-Foo', 'value' => 'bar'], ...]
   * Output: cleaned array, max 20 headers, key restricted to safe chars
   */
  private function sanitizeHeaders( array $headers ): array {
    $clean = array();
    foreach ( array_slice( $headers, 0, 20 ) as $h ) {
      if ( ! is_array( $h ) ) continue;
      $key   = sanitize_text_field( $h['key']   ?? '' );
      $value = sanitize_text_field( $h['value'] ?? '' );
      if ( empty( $key ) ) continue;
      // Header key: only RFC 7230-safe chars (no colon, no space)
      $key = preg_replace( '/[^A-Za-z0-9\-_]/', '', $key );
      if ( ! empty( $key ) ) {
        $clean[] = array( 'key' => $key, 'value' => $value );
      }
    }
    return $clean;
  }

  /**
   * Plain cap note for a paid plan: states the plan's number and how to free a slot, never an upgrade.
   */
  private static function capNote( string $destination_type, int $limit ): string {
    /* translators: appended as a separate sentence after the plan-limit note; "deactivated" matches the toggle's "Integration deactivated." */
    $tail = __( 'Deactivated and paused integrations count too.', 'anyapi' );
    if ( 1 === $limit ) {
      switch ( $destination_type ) {
        case 'email':
          /* translators: shown when the plan allows exactly one email integration and this site already has it */
          return __( 'Your plan includes one email integration, and this site already has it. Edit or remove it to send to a different recipient.', 'anyapi' ) . ' ' . $tail;
        case 'sheets':
          /* translators: shown when the plan allows exactly one spreadsheet integration and this site already has it */
          return __( 'Your plan includes one spreadsheet integration, and this site already has it. Edit or remove it to log to a different spreadsheet.', 'anyapi' ) . ' ' . $tail;
        case 'slack':
          /* translators: shown when the plan allows exactly one Slack integration and this site already has it */
          return __( 'Your plan includes one Slack integration, and this site already has it. Edit or remove it to post to a different channel.', 'anyapi' ) . ' ' . $tail;
      }
      return '';
    }
    $n = \Anyapi\Views\UpgradeModal::word( $limit );
    switch ( $destination_type ) {
      case 'email':
        /* translators: %s: number of email integrations the plan includes, spelled out; only used for two or more */
        $text = _n( 'Your plan includes %s email integrations, and this site already has that many. Edit or remove one to add another.', 'Your plan includes %s email integrations, and this site already has that many. Edit or remove one to add another.', $limit, 'anyapi' );
        break;
      case 'sheets':
        /* translators: %s: number of spreadsheet integrations the plan includes, spelled out; only used for two or more */
        $text = _n( 'Your plan includes %s spreadsheet integrations, and this site already has that many. Edit or remove one to add another.', 'Your plan includes %s spreadsheet integrations, and this site already has that many. Edit or remove one to add another.', $limit, 'anyapi' );
        break;
      case 'slack':
        /* translators: %s: number of Slack integrations the plan includes, spelled out; only used for two or more */
        $text = _n( 'Your plan includes %s Slack integrations, and this site already has that many. Edit or remove one to add another.', 'Your plan includes %s Slack integrations, and this site already has that many. Edit or remove one to add another.', $limit, 'anyapi' );
        break;
      default:
        return '';
    }
    return sprintf( $text, $n ) . ' ' . $tail;
  }

  /**
   * Count saved integrations of a destination type, optionally excluding one ID.
   */
  public static function countByDestination( string $destination_type, int $exclude_id = 0 ): int {
    $existing = get_option( self::OPTION_KEY, array() );
    $count    = 0;
    foreach ( $existing as $id => $record ) {
      if ( (int) $id === $exclude_id ) {
        continue; // exclude self on edit
      }
      if ( ( $record['destination_type'] ?? 'url' ) === $destination_type ) {
        $count++;
      }
    }
    return $count;
  }

  /**
   * Split a Slack webhook URL into host and its first two path segments; the secret remainder is dropped.
   */
  public static function slackWebhookParts( string $url ): array {
    $parts = wp_parse_url( $url );
    $segs  = array_values( array_filter( explode( '/', (string) ( $parts['path'] ?? '' ) ), 'strlen' ) );
    return array(
      'host' => strtolower( (string) ( $parts['host'] ?? '' ) ),
      'seg1' => $segs[0] ?? '',
      'seg2' => $segs[1] ?? '',
    );
  }

  /**
   * Whether a Slack record sends its own text: a stored message on a plan that allows writing one.
   */
  public static function slackIsCustom( array $r ): bool {
    return '' !== trim( (string) ( $r['slack_message'] ?? '' ) )
      && ! empty( \Anyapi\PlanDefaults::limits()['slack_custom_body'] );
  }

  /**
   * Replace everything after the second path segment of a Slack webhook with /***; other URLs pass through.
   */
  public static function maskSlackWebhook( string $url ): string {
    $p = self::slackWebhookParts( $url );
    if ( 'hooks.slack.com' !== $p['host'] ) {
      return $url;
    }
    return 'https://hooks.slack.com/' . implode( '/', array_filter( array( $p['seg1'], $p['seg2'] ), 'strlen' ) ) . '/***';
  }

  /**
   * Debug-log form of a URL: Slack webhook masked, and the value of any query parameter whose name ends in
   * token, key, secret, signature, sig, password, passwd, pass, pwd, auth or jwt replaced with [REDACTED].
   */
  public static function maskUrlForLog( string $url ): string {
    return (string) preg_replace(
      '~([?&][^=&#]*?(?:token|key|secret|signature|sig|password|passwd|pass|pwd|auth|jwt)=)[^&#]*~i',
      '$1[REDACTED]',
      self::maskSlackWebhook( $url )
    );
  }

  /**
   * Destination types that carry a plan limit (a "<type>_destinations" key); url has none.
   */
  public static function limitedTypes(): array {
    $limits = \Anyapi\PlanDefaults::limits();
    return array_values( array_filter(
      array( 'url', 'email', 'sheets', 'slack' ),
      fn( $type ) => array_key_exists( $type . '_destinations', $limits )
    ) );
  }

  /**
   * Active integrations of one destination type, split by the plan limit, in option array order.
   *
   * Returns array( 'running' => ids, 'over' => ids ): the first N active ones may fire
   * (N = the type's limit); the rest are over it. Derived on every call; nothing is stored.
   */
  public static function destinationRoster( string $type ): array {
    $roster = array( 'running' => array(), 'over' => array() );

    $allowed = \Anyapi\PlanDefaults::limits()[ $type . '_destinations' ] ?? PHP_INT_MAX;
    $integrations = get_option( self::OPTION_KEY, array() );
    if ( ! is_array( $integrations ) ) {
      return $roster;
    }

    foreach ( $integrations as $id => $record ) {
      if ( ( $record['destination_type'] ?? 'url' ) !== $type ) {
        continue;
      }
      if ( 'active' !== ( $record['status'] ?? 'active' ) ) {
        continue; // paused by the user: frees a slot
      }
      if ( PHP_INT_MAX === $allowed || count( $roster['running'] ) < $allowed ) {
        $roster['running'][] = (int) $id;
        continue;
      }
      $roster['over'][] = (int) $id;
    }
    return $roster;
  }

  /**
   * Next available integer ID.
   */
  private function nextId( array $integrations ): int {
    return empty( $integrations ) ? 1 : max( array_keys( $integrations ) ) + 1;
  }

}
