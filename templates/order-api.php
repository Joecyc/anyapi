<?php
/**
 * order-api.php — Order API Integration wizard and list template.
 *
 * @package AnyApi
 */
if ( ! defined( 'ABSPATH' ) ) exit;

( new \Anyapi\Views\Dashboard() )->brandHeader();

$plan             = \Anyapi\PlanHelper::currentPlan();
$limits           = \Anyapi\PlanHelper::currentLimits();
$is_free          = ( $plan === 'starter' );
$json_locked      = ! $limits['json_filter'];
$upgrade_url      = esc_url( $limits['upgrade_url'] );

$allowed_triggers = $limits['allowed_triggers'];

// ── Stored API Keys (for select dropdown) ────────────────────────────────────
$stored_keys_raw  = get_option( 'anyapi_wc_apikey', array() );

// Migrate: normalise legacy format (numeric index, no id/type/status fields)
// New format: [ 'ak_xxx' => ['id'=>'ak_xxx','name'=>...,'type'=>...,'status'=>...] ]
// Old format: [ 0 => ['authType'=>'bearer','key'=>'...','name'=>'santi'] ]
$stored_keys = array();
foreach ( $stored_keys_raw as $k => $v ) {
  if ( ! is_array( $v ) ) continue;
  if ( ! isset( $v['id'] ) || strpos( (string) $v['id'], 'ak_' ) !== 0 ) {
    // Legacy record — assign a stable id based on key index
    $v['id']     = 'ak_legacy_' . $k;
    $v['type']   = $v['type']   ?? ( isset($v['authType']) ? ( $v['authType'] === 'bearer' ? 'bearer' : 'basic' ) : 'bearer' );
    $v['name']   = $v['name']   ?? ( 'Key #' . $k );
    $v['status'] = $v['status'] ?? 'active';
  }
  $stored_keys[ $v['id'] ] = $v;
}

$active_keys = array_filter( $stored_keys, fn( $k ) => ( $k['status'] ?? 'active' ) === 'active' );

// ── Existing integrations (for list table) ────────────────────────────────────
$integrations_raw = get_option( 'anyapi_wc_orderapi', array() );

// ── Over-limit integrations per type (derived; also records what the notices last showed) ──
$paused      = \Anyapi\Views\SheetsPaused::refresh();
$paused_ids  = $paused['ids'];
$paused_copy = $paused['copy'];

// ── All supported triggers ────────────────────────────────────────────────────
$all_triggers = \Anyapi\Controller\OrderIntegrationHandler::triggerMap();

// ── Spreadsheet destination (read once, not per row) ──────────────────────────
$sheet_url     = (string) get_option( \Anyapi\Controller\GoogleConnect::OPT_SHEET_URL, '' );
$sheet_title   = \Anyapi\Controller\GoogleSheets::SHEET_TITLE;
$sheet_tab     = \Anyapi\Controller\GoogleSheets::TAB_TITLE;
$sheet_columns = \Anyapi\Controller\GoogleSheets::HEADERS;

// Trigger label lookup for list table
$trigger_labels = array_map( fn( $t ) => $t['icon'] . ' ' . $t['label'], $all_triggers );
?>

<div id="anyapi-order-page" class="wrap" data-plan="<?php echo esc_attr( $plan ); ?>">

  <?php require __DIR__ . '/partials/upgrade-modal.php'; ?>

  <!-- ======================================================================
       Integration List
  ====================================================================== -->
  <div class="order-page-header">
    <div>
      <h1 class="order-page-title">🔗 <?php esc_html_e( 'Order Integrations', 'anyapi' ); ?></h1>
      <p class="order-page-desc"><?php esc_html_e( 'Connect WooCommerce orders to any REST API.', 'anyapi' ); ?></p>
    </div>
    <div class="order-page-header-actions">
      <a href="<?php echo esc_url( admin_url( 'admin.php?page=anyapi_templates' ) ); ?>" class="oi-btn oi-btn--ghost" style="margin-right:8px;">🧩 <?php esc_html_e( 'Start from a template', 'anyapi' ); ?> →</a>
      <button id="new-integration-btn" class="oi-btn oi-btn--primary" type="button">
        + <?php esc_html_e( 'New Integration', 'anyapi' ); ?>
      </button>
    </div>
  </div>

  <!-- Page-level notices: paused and resumed integrations, one per type -->
  <div id="oi-notices">
    <?php foreach ( $paused['notices'] as $paused_notice_key => $paused_notice ) : ?>
    <div class="oi-notice oi-notice--paused">
      <p class="oi-notice__text"><?php echo esc_html( $paused_notice ); ?></p>
      <?php if ( 'slack_connection' !== $paused_notice_key ) : ?>
      <a class="oi-notice__link" href="<?php echo esc_url( $paused_copy['link_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $paused_copy['link_label'] ); ?></a>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php foreach ( $paused['resumed'] as $resumed_notice ) : ?>
    <div class="oi-notice oi-notice--resumed">
      <p class="oi-notice__text"><?php echo esc_html( $resumed_notice ); ?></p>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Integration table (shown when list is non-empty) -->
  <div id="integration-list-wrap" class="<?php echo empty( $integrations_raw ) ? 'is-hidden' : ''; ?>">
    <table class="oi-table">
      <thead>
        <tr>
          <th><?php esc_html_e( 'Name', 'anyapi' ); ?></th>
          <th><?php esc_html_e( 'Trigger', 'anyapi' ); ?></th>
          <th><?php esc_html_e( 'Key', 'anyapi' ); ?></th>
          <th><?php esc_html_e( 'Endpoint', 'anyapi' ); ?></th>
          <th><?php esc_html_e( 'Filter', 'anyapi' ); ?></th>
          <th><?php esc_html_e( 'Status', 'anyapi' ); ?></th>
          <th><?php esc_html_e( 'Actions', 'anyapi' ); ?></th>
        </tr>
      </thead>
      <tbody id="integration-tbody">
        <?php foreach ( $integrations_raw as $rec ) :
          $trigger_slug   = $rec['trigger'] ?? '';
          $trigger_label  = $trigger_labels[ $trigger_slug ] ?? esc_html( $trigger_slug ?: '—' );
          $trigger_desc   = $all_triggers[ $trigger_slug ]['desc'] ?? '';
          $api_url_short  = strlen( $rec['api_url'] ?? '' ) > 40
                            ? substr( $rec['api_url'], 0, 40 ) . '…'
                            : ( $rec['api_url'] ?? '—' );
          $is_active      = ( ( $rec['status'] ?? 'active' ) === 'active' );
          $name_display   = $rec['name'] ?? 'Integration #' . $rec['id'];
          $is_email       = ( ( $rec['destination_type'] ?? 'url' ) === 'email' );
          $is_sheets      = ( ( $rec['destination_type'] ?? 'url' ) === 'sheets' );
          $is_slack       = ( ( $rec['destination_type'] ?? 'url' ) === 'slack' );
          $slack_parts    = \Anyapi\Controller\OrderIntegrationHandler::slackWebhookParts( (string) ( $rec['slack_webhook'] ?? '' ) );
          $slack_segs     = implode( ' / ', array_filter( array( $slack_parts['seg1'], $slack_parts['seg2'] ), 'strlen' ) );
          $slack_channel  = 'hooks.slack.com' . ( '' !== $slack_segs ? ' · ' . $slack_segs : '' );
          $is_paused      = in_array( (int) $rec['id'], $paused_ids, true );
          $paused_row     = $paused_copy['type'][ $rec['destination_type'] ?? 'url' ] ?? array();
          $paused_reason  = $paused['reasons'][ (int) $rec['id'] ] ?? null;
          $paused_badge   = $paused_reason['badge']    ?? ( $paused_copy['badge'] ?? '' );
          $paused_why     = $paused_reason['why_body'] ?? ( $paused_row['why_body'] ?? '' );
          $paused_run     = $paused_reason['run_body'] ?? ( $paused_row['run_body'] ?? '' );
          $filter_mode    = $rec['filter_mode'] ?? 'basic';
          // Migrate: api_key_id may still be stored as api_key
          $key_id         = $rec['api_key_id'] ?? $rec['api_key'] ?? '';
          $key_name       = '';
          $key_type       = '';
          if ( str_starts_with( $key_id, 'ak_' ) && isset( $stored_keys[ $key_id ] ) ) {
            $key_name = $stored_keys[ $key_id ]['name'] ?? $key_id;
            $key_type = $stored_keys[ $key_id ]['type'] ?? '';
          }
        ?>
        <tr data-id="<?php echo esc_attr( $rec['id'] ); ?>"
            class="oi-row <?php echo $is_active ? '' : 'is-inactive'; ?><?php echo $is_paused ? ' is-paused' : ''; ?>">
          <td class="oi-col-name">
            <strong><?php echo esc_html( $name_display ); ?></strong>
            <?php if ( ( $rec['created_via'] ?? 'manual' ) === 'template' ) : ?>
            <span class="oi-source-badge">🧩 <?php esc_html_e( 'Template', 'anyapi' ); ?></span>
            <?php endif; ?>
            <?php if ( $is_paused ) : ?>
            <span class="oi-paused-badge"><?php echo esc_html( $paused_badge ); ?></span>
            <?php endif; ?>
          </td>
          <td><?php echo esc_html( $trigger_label ); ?></td>
          <td>
            <?php if ( $key_name ) : ?>
            <span class="oi-key-badge">🔑 <?php echo esc_html( $key_name ); ?></span>
            <?php else : ?>
            —
            <?php endif; ?>
          </td>
          <?php if ( $is_email ) : ?>
          <td class="oi-col-url">✉️ <?php echo esc_html( $rec['email_to'] ?? '' ); ?></td>
          <?php elseif ( $is_sheets ) : ?>
          <td class="oi-col-url">📊 <?php if ( '' !== $sheet_url ) : ?><a href="<?php echo esc_url( $sheet_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $sheet_title ); ?> ↗</a><?php else : ?><?php echo esc_html( $sheet_title ); ?><?php endif; ?></td>
          <?php elseif ( $is_slack ) : ?>
          <td class="oi-col-url">💬 <?php esc_html_e( 'Slack channel', 'anyapi' ); ?></td>
          <?php else : ?>
          <td class="oi-col-url">
            <code title="<?php echo esc_attr( $rec['api_url'] ?? '' ); ?>">
              <?php echo esc_html( $api_url_short ); ?>
            </code>
          </td>
          <?php endif; ?>
          <td><?php echo esc_html( ( $is_email || $is_sheets || $is_slack ) ? '—' : ucfirst( $filter_mode ) ); ?></td>
          <td>
            <label class="oi-toggle" title="<?php esc_attr_e( 'Toggle active', 'anyapi' ); ?>">
              <input type="checkbox" class="oi-toggle__input js-toggle-integration"
                     data-id="<?php echo esc_attr( $rec['id'] ); ?>"
                     <?php checked( $is_active ); ?>>
              <span class="oi-toggle__track"></span>
            </label>
          </td>
          <td class="oi-col-actions">
            <button type="button" class="oi-btn oi-btn--sm oi-btn--ghost js-edit-integration"
                    data-id="<?php echo esc_attr( $rec['id'] ); ?>">✏️</button>
            <button type="button" class="oi-btn oi-btn--sm oi-btn--danger-ghost js-delete-integration"
                    data-id="<?php echo esc_attr( $rec['id'] ); ?>">
              🗑
            </button>
            <button type="button" class="oi-expand-btn js-expand-row"
                    data-id="<?php echo esc_attr( $rec['id'] ); ?>" aria-expanded="false">▶</button>
          </td>
        </tr>
        <tr class="oi-detail-row" id="oi-detail-<?php echo esc_attr( $rec['id'] ); ?>">
          <td class="oi-detail-cell" colspan="7">
            <div class="oi-detail-grid">
              <?php if ( $is_paused ) : ?>
              <div class="oi-detail-item oi-detail-full oi-detail-paused">
                <span class="oi-detail-item__label"><?php echo esc_html( $paused_copy['why_title'] ); ?></span>
                <span class="oi-detail-item__value"><?php echo esc_html( $paused_why ); ?></span>
              </div>
              <div class="oi-detail-item oi-detail-full oi-detail-paused">
                <span class="oi-detail-item__label"><?php echo esc_html( $paused_copy['run_title'] ); ?></span>
                <span class="oi-detail-item__value"><?php echo esc_html( $paused_run ); ?></span>
              </div>
              <?php endif; ?>
              <div class="oi-detail-item">
                <span class="oi-detail-item__label"><?php esc_html_e( 'Trigger', 'anyapi' ); ?></span>
                <span class="oi-detail-item__value"><?php echo esc_html( $trigger_label ); ?><?php echo $trigger_desc ? ' — ' . esc_html( $trigger_desc ) : ''; ?></span>
              </div>
              <div class="oi-detail-item">
                <span class="oi-detail-item__label"><?php esc_html_e( 'Method / Authentication', 'anyapi' ); ?></span>
                <span class="oi-detail-item__value">
                  <?php if ( $is_email ) : ?>
                    ✉️ <?php esc_html_e( 'Email delivery (no HTTP method, no auth)', 'anyapi' ); ?>
                  <?php elseif ( $is_sheets ) : ?>
                    📊 <?php esc_html_e( 'Spreadsheet append (no HTTP method, no auth)', 'anyapi' ); ?>
                  <?php elseif ( $is_slack ) : ?>
                    💬 <?php esc_html_e( 'Slack webhook (POST, credential in the URL)', 'anyapi' ); ?>
                  <?php else : ?>
                    <span class="oi-method-inline"><?php echo esc_html( $rec['http_method'] ?? 'POST' ); ?></span>
                    <?php echo $key_name
                      ? esc_html( $key_name ) . ' (' . esc_html( $key_type ) . ')'
                      : esc_html__( 'No authentication', 'anyapi' ); ?>
                  <?php endif; ?>
                </span>
              </div>
              <div class="oi-detail-item">
                <span class="oi-detail-item__label"><?php esc_html_e( 'Created', 'anyapi' ); ?></span>
                <span class="oi-detail-item__value"><?php echo esc_html( ! empty( $rec['created_at'] ) ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $rec['created_at'] ) ) : '—' ); ?></span>
              </div>
              <?php if ( $is_email ) : ?>
              <div class="oi-detail-item">
                <span class="oi-detail-item__label"><?php esc_html_e( 'Subject', 'anyapi' ); ?></span>
                <span class="oi-detail-item__value"><?php echo esc_html( $rec['email_subject'] ?? '' ); ?></span>
              </div>
              <div class="oi-detail-item">
                <span class="oi-detail-item__label"><?php esc_html_e( 'Intro', 'anyapi' ); ?></span>
                <span class="oi-detail-item__value"><?php echo esc_html( $rec['email_preamble'] ?? '' ); ?></span>
              </div>
              <?php elseif ( $is_sheets ) : ?>
              <div class="oi-detail-item">
                <span class="oi-detail-item__label"><?php esc_html_e( 'Spreadsheet', 'anyapi' ); ?></span>
                <span class="oi-detail-item__value"><?php echo esc_html( $sheet_title ); ?> · <?php esc_html_e( 'tab', 'anyapi' ); ?> "<?php echo esc_html( $sheet_tab ); ?>"<?php if ( '' !== $sheet_url ) : ?> · <a href="<?php echo esc_url( $sheet_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open', 'anyapi' ); ?> ↗</a><?php endif; ?></span>
              </div>
              <div class="oi-detail-item oi-detail-full">
                <span class="oi-detail-item__label"><?php esc_html_e( 'Columns', 'anyapi' ); ?></span>
                <span class="oi-detail-item__value"><?php echo esc_html( implode( ', ', $sheet_columns ) ); ?></span>
              </div>
              <?php elseif ( $is_slack ) : ?>
              <div class="oi-detail-item">
                <span class="oi-detail-item__label"><?php esc_html_e( 'Channel', 'anyapi' ); ?></span>
                <span class="oi-detail-item__value"><?php echo esc_html( $slack_channel ); ?></span>
              </div>
              <div class="oi-detail-item">
                <span class="oi-detail-item__label"><?php esc_html_e( 'Message', 'anyapi' ); ?></span>
                <span class="oi-detail-item__value"><?php echo \Anyapi\Controller\OrderIntegrationHandler::slackIsCustom( $rec ) ? esc_html__( 'Custom message', 'anyapi' ) : esc_html__( 'Order summary card', 'anyapi' ); ?></span>
              </div>
              <?php else : ?>
              <div class="oi-detail-item oi-detail-full">
                <span class="oi-detail-item__label"><?php esc_html_e( 'Full endpoint', 'anyapi' ); ?></span>
                <span class="oi-detail-item__value"><?php echo esc_html( $rec['api_url'] ?? '' ); ?></span>
              </div>
              <?php endif; ?>
              <div class="oi-detail-item oi-detail-full">
                <span class="oi-detail-item__label"><?php esc_html_e( 'Filter content', 'anyapi' ); ?></span>
                <?php if ( $is_sheets ) : ?>
                <span class="oi-detail-item__value"><?php esc_html_e( 'Fixed columns — the JSON filter does not apply.', 'anyapi' ); ?></span>
                <?php elseif ( $is_email ) : ?>
                <span class="oi-detail-item__value"><?php esc_html_e( 'The JSON filter does not apply to email — the message body is what gets sent.', 'anyapi' ); ?></span>
                <?php elseif ( $is_slack ) : ?>
                <span class="oi-detail-item__value"><?php esc_html_e( 'The JSON filter does not apply to Slack — the message is what gets sent.', 'anyapi' ); ?></span>
                <?php elseif ( 'basic' === $filter_mode ) : ?>
                  <?php if ( '' !== trim( $rec['payload'] ?? '' ) ) : ?>
                  <pre><?php echo esc_html( $rec['payload'] ); ?></pre>
                  <?php else : ?>
                  <span class="oi-detail-item__value"><?php esc_html_e( 'No custom payload — the full WooCommerce order data is sent.', 'anyapi' ); ?></span>
                  <?php endif; ?>
                <?php elseif ( 'advanced' === $filter_mode ) : ?>
                <div class="oi-field-list">
                  <?php foreach ( ( $rec['selected_fields'] ?? array() ) as $field ) : ?>
                  <span class="oi-field-chip"><?php echo esc_html( $field ); ?></span>
                  <?php endforeach; ?>
                </div>
                <?php elseif ( 'expert' === $filter_mode ) : ?>
                <pre><?php echo esc_html( $rec['raw_json_override'] ?? '' ); ?></pre>
                <?php endif; ?>
              </div>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <!-- Empty state (shown when list is empty) -->
  <div id="integration-empty" class="oi-empty <?php echo ! empty( $integrations_raw ) ? 'is-hidden' : ''; ?>">
    <div class="oi-empty__icon">🔗</div>
    <h3><?php esc_html_e( 'No integrations yet', 'anyapi' ); ?></h3>
    <p><?php esc_html_e( 'Create your first integration to start sending order data to any API.', 'anyapi' ); ?></p>
    <button class="oi-btn oi-btn--primary js-open-wizard" type="button">
      + <?php esc_html_e( 'Create First Integration', 'anyapi' ); ?>
    </button>
  </div>

  <?php require __DIR__ . '/partials/order-wizard.php'; ?>

</div><!-- /#anyapi-order-page -->