<?php
/**
 * Dashboard.php
 *
 * Dashboard view: header, stats, log section, version card.
 *
 * @package AnyApi
 */

namespace Anyapi\Views;

use Anyapi\Admin;
use Anyapi\Anyapi;
use Anyapi\Controller\GoogleConnect;
use Anyapi\Controller\SlackConnect;
use Anyapi\PlanHelper;

class Dashboard {

  // ── Header ─────────────────────────────────────────────────────────────────

  public function dashboardHeader( $args ) {
    self::showBanner();
    self::brandHeader();
  }

  public function brandHeader() {
    ?>
    <div id="anyapi-dashboard-header">
      <div class="anyapi-header-left">
        <img id="anyapi-brand-logo" src="<?php echo esc_url( Anyapi::getImages( 'logo-light' ) ); ?>" alt="AnyAPI" class="anyapi-brand-logo">
        <span class="anyapi-logo-name-slot"></span>
      </div>
      <div class="anyapi-header-right">
        <button type="button" id="dark-mode-toggle" class="dark-mode-toggle"
                aria-label="<?php esc_attr_e( 'Toggle dark mode', 'anyapi' ); ?>">
          <div class="dm-track" aria-hidden="true">
            <span class="dm-track-icon dm-sun">☀️</span>
            <span class="dm-track-icon dm-moon">🌙</span>
          </div>
          <div class="dm-thumb" aria-hidden="true">
            <span class="dm-thumb-icon">☀️</span>
          </div>
        </button>
      </div>
    </div>
    <?php
  }

  // ── Review Banner ──────────────────────────────────────────────────────────

  public function showBanner() {

    if ( ! Admin::shouldShowBanner() ) return;

    // Banner stats now reflect recent success and first-success day, not cumulative log count
    $success_7d  = (int) Admin::getLog( 'recent_success' );
    $fsd         = Admin::getLog( 'first_success_days' );
    $active_days = ( $fsd === null ) ? 0 : (int) $fsd;
    ?>
    <div id="anyapi-review-banner" class="anyapi-review-banner">

      <svg class="banner-circuit" viewBox="0 0 280 160" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <rect x="20"  y="20"  width="8" height="8" rx="2" fill="white"/>
        <rect x="80"  y="60"  width="8" height="8" rx="2" fill="white"/>
        <rect x="160" y="20"  width="8" height="8" rx="2" fill="white"/>
        <rect x="220" y="80"  width="8" height="8" rx="2" fill="white"/>
        <rect x="140" y="120" width="8" height="8" rx="2" fill="white"/>
        <line x1="24"  y1="24"  x2="80"  y2="64"  stroke="white" stroke-width="1.5"/>
        <line x1="84"  y1="64"  x2="160" y2="24"  stroke="white" stroke-width="1.5"/>
        <line x1="164" y1="24"  x2="220" y2="84"  stroke="white" stroke-width="1.5"/>
        <line x1="220" y1="84"  x2="144" y2="120" stroke="white" stroke-width="1.5"/>
        <circle cx="28"  cy="28"  r="3" fill="white" opacity="0.6"/>
        <circle cx="164" cy="28"  r="3" fill="white" opacity="0.6"/>
        <circle cx="224" cy="88"  r="3" fill="white" opacity="0.6"/>
      </svg>

      <button class="banner-close" id="anyapi-review-close" type="button"
              aria-label="<?php esc_attr_e( 'Dismiss banner', 'anyapi' ); ?>">&times;</button>

      <div class="banner-body">
        <div class="banner-icon" aria-hidden="true">✨</div>
        <div class="banner-text">
          <div class="banner-title"><?php esc_html_e( 'Enjoying AnyAPI?', 'anyapi' ); ?></div>
          <div class="banner-sub">
            <?php printf(
              /* translators: %s: days active */
              esc_html__( "You've been automating WooCommerce orders for %s days now.", 'anyapi' ),
              '<strong style="color:#fff">' . esc_html( $active_days ) . '</strong>'
            ); ?>
          </div>
          <div class="banner-stat">
            <span class="banner-stat-dot"></span>
            <span><?php printf(
              /* translators: %s: successful automations count in the last 7 days */
              esc_html__( '%s successful automations in the last 7 days', 'anyapi' ),
              '<strong style="color:#4ade80">' . esc_html( number_format( $success_7d ) ) . '</strong>'
            ); ?></span>
          </div>
          <div class="banner-stars" aria-label="<?php esc_attr_e( '5 stars', 'anyapi' ); ?>">⭐⭐⭐⭐⭐</div>
        </div>
        <div class="banner-actions">
          <a href="https://wordpress.org/support/plugin/anyapi/reviews/#new-post"
             id="anyapi-review-yes" class="btn-review" target="_blank" rel="noopener">
            🌟 <?php esc_html_e( 'Leave a Review', 'anyapi' ); ?>
          </a>
          <button id="anyapi-review-dismiss" class="btn-later" type="button">
            <?php esc_html_e( 'Ask me later', 'anyapi' ); ?>
          </button>
        </div>
      </div>

    </div>
    <?php
  }

  // ── Dashboard Content ──────────────────────────────────────────────────────

  public function dashboardContent( $args ) {

    $integrations        = get_option( 'anyapi_wc_orderapi', array() );
    $has_no_integrations = empty( $integrations );
    // Keep the guide up until the first successful call (log counts are cached for 5 minutes).
    $show_onboarding     = $has_no_integrations || null === Admin::getLog( 'first_success_days' );

    $plan       = PlanHelper::currentPlan();
    $limits     = PlanHelper::currentLimits();
    $used_calls = PlanHelper::usedCallsThisMonth();

    $throttle_threshold = $limits['monthly_calls'];
    $has_threshold      = ( $throttle_threshold !== PHP_INT_MAX && $throttle_threshold > 0 );
    $throttle_pct       = $has_threshold ? round( ( $used_calls / $throttle_threshold ) * 100 ) : -1;

    $alert_state = 'none';
    if ( $plan === 'starter' && $has_threshold ) {
      if ( $throttle_pct >= 100 )     $alert_state = 'throttling';
      elseif ( $throttle_pct >= 80 )  $alert_state = 'approaching';
    }
    ?>
    <div id="anyapi-dashboard" class="wrap">

      <div class="anyapi-dash-topbar">
        <h1 class="wp-heading-inline"><?php esc_html_e( 'Dashboard', 'anyapi' ); ?></h1>
        <span id="anyapi-last-updated">
          <?php esc_html_e( 'Updated', 'anyapi' ); ?>
          <span id="update-time"><?php echo esc_html( wp_date( 'H:i' ) ); ?></span>
        </span>
      </div>

      <?php if ( $alert_state !== 'none' ) : ?>
      <div class="anyapi-usage-alert <?php echo esc_attr( 'is-' . $alert_state ); ?>">

        <div class="alert-icon-wrap" aria-hidden="true">
          <?php echo $alert_state === 'throttling' ? '🔄' : '⚡'; ?>
        </div>

        <div class="alert-body">
          <?php if ( $alert_state === 'throttling' ) : ?>
            <div class="alert-title">
              <?php esc_html_e( 'Calls Are Being Throttled', 'anyapi' ); ?>
              <span class="throttle-badge badge-throttle">THROTTLING</span>
            </div>
            <div class="alert-sub">
              <span class="cron-dot"></span>
              <?php esc_html_e( 'API calls still firing — queued & sent via WP Cron (~30s delay)', 'anyapi' ); ?>
            </div>
          <?php else : ?>
            <div class="alert-title">
              <?php esc_html_e( 'Approaching Throttle Threshold', 'anyapi' ); ?>
              <span class="throttle-badge badge-approach"><?php echo esc_html( $throttle_pct ); ?>%</span>
            </div>
            <div class="alert-sub">
              <?php esc_html_e( 'After 500 calls, new requests queue ~30s before firing', 'anyapi' ); ?>
            </div>
          <?php endif; ?>
        </div>

        <div class="alert-meter">
          <div class="meter-wrap">
            <div class="meter-bar">
              <div class="meter-fill" style="width:<?php echo esc_attr( min( 100, $throttle_pct ) ); ?>%"></div>
            </div>
            <span class="meter-label">
              <?php if ( $alert_state === 'throttling' ) :
                // translators: %s is the number of API calls this month
                printf( esc_html__( '%s calls · throttle active', 'anyapi' ), esc_html( number_format( $used_calls ) ) );
              else :
                // translators: %1$s is the used calls count, %2$s is the throttle threshold
                printf( esc_html__( '%1$s / %2$s throttle threshold', 'anyapi' ), esc_html( number_format( $used_calls ) ), esc_html( number_format( $throttle_threshold ) ) );
              endif; ?>
            </span>
          </div>
        </div>

        <a href="<?php echo esc_url( $limits['upgrade_url'] ); ?>" class="btn-upgrade-sm" target="_blank" rel="noopener">
          <?php echo $alert_state === 'throttling'
            ? esc_html__( 'Remove delay →', 'anyapi' )
            : esc_html__( 'Upgrade →', 'anyapi' ); ?>
        </a>

      </div>
      <?php endif; ?>

      <div class="anyapi-main-content">
        <?php self::versionCard(); ?>
        <?php if ( $show_onboarding ) : self::onboardingPanel(); endif; ?>
        <?php self::statusCard(); ?>
        <?php self::chartCard(); ?>
        <?php self::logSection( $has_no_integrations ); ?>
      </div>

    </div>
    <?php
  }

  // ── Onboarding Panel (zero integrations) ────────────────────────────────────

  public function onboardingPanel(): void {

    $template_url = admin_url( 'admin.php?page=anyapi_templates' );
    $manual_url   = admin_url( 'admin.php?page=anyapi_orderapi' );
    $settings_url = admin_url( 'admin.php?page=anyapi_settings' );
    $google_ok    = ! empty( GoogleConnect::status()['connected'] );
    $slack_ok     = ! empty( SlackConnect::status()['connected'] );
    $guide_url    = anyapi_utm_url( 'https://anyapiplugin.com/docs/woocommerce-api-integration-setup/', 'dashboard', 'onboarding' );

    $steps = array(
      array(
        'title' => __( 'Pick a template', 'anyapi' ),
        'desc'  => __( 'Start from a ready-made preset for a common use case, or build one manually.', 'anyapi' ),
      ),
      array(
        'title' => __( 'Choose where orders go', 'anyapi' ),
        'desc'  => __( 'Enter a webhook URL or email address, or pick a spreadsheet or Slack channel.', 'anyapi' ),
        'url'   => $settings_url,
        'link'  => __( 'Open Settings →', 'anyapi' ),
      ),
      array(
        'title' => __( 'Save & go live', 'anyapi' ),
        'desc'  => __( 'Your integration fires each time the order event you chose happens.', 'anyapi' ),
      ),
    );
    ?>
    <div id="anyapi-onboarding-bar" class="anyapi-onboarding-bar">
      <div class="aop-icon aop-icon--sm" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>
      </div>
      <span class="aop-bar-title"><?php esc_html_e( 'Set up your first integration', 'anyapi' ); ?></span>
      <button type="button" id="anyapi-onboarding-show" class="aop-toggle aop-toggle--show" aria-expanded="false" aria-controls="anyapi-onboarding">
        <?php esc_html_e( 'Show', 'anyapi' ); ?> <span aria-hidden="true">▾</span>
      </button>
    </div>

    <div id="anyapi-onboarding" class="anyapi-onboarding-panel">

      <div class="aop-header">
        <div class="aop-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>
        </div>
        <div class="aop-heading">
          <h2 class="aop-title"><?php esc_html_e( 'Set up your first integration', 'anyapi' ); ?></h2>
          <p class="aop-subcopy">
            <?php esc_html_e( 'Send WooCommerce order events to an API or webhook, a Google Sheet, a Slack channel, or an email inbox — no code required.', 'anyapi' ); ?>
          </p>
        </div>
        <button type="button" id="anyapi-onboarding-hide" class="aop-toggle aop-toggle--hide" aria-expanded="true" aria-controls="anyapi-onboarding">
          <?php esc_html_e( 'Hide', 'anyapi' ); ?> <span aria-hidden="true">▴</span>
        </button>
      </div>

      <div class="aop-dests">
        <div class="aop-dest">
          <svg class="aop-dest-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m16 18 6-6-6-6"/><path d="m8 6-6 6 6 6"/></svg>
          <div class="aop-dest-title"><?php esc_html_e( 'API / Webhook', 'anyapi' ); ?></div>
          <div class="aop-dest-note"><?php esc_html_e( 'Paste the endpoint URL', 'anyapi' ); ?></div>
        </div>
        <div class="aop-dest">
          <svg class="aop-dest-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M9 3v18"/></svg>
          <div class="aop-dest-title"><?php esc_html_e( 'Google Sheets', 'anyapi' ); ?></div>
          <?php if ( $google_ok ) : ?>
            <div class="aop-dest-note"><?php esc_html_e( 'Pick a spreadsheet in the wizard', 'anyapi' ); ?></div>
          <?php else : ?>
            <div class="aop-dest-note aop-dest-note--action"><?php esc_html_e( 'Connect Google in Settings first', 'anyapi' ); ?></div>
          <?php endif; ?>
        </div>
        <div class="aop-dest">
          <svg class="aop-dest-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
          <div class="aop-dest-title"><?php esc_html_e( 'Slack', 'anyapi' ); ?></div>
          <?php if ( $slack_ok ) : ?>
            <div class="aop-dest-note"><?php esc_html_e( 'Webhook URL or a connected channel', 'anyapi' ); ?></div>
          <?php else : ?>
            <div class="aop-dest-note">
              <?php esc_html_e( 'Webhook URL, or', 'anyapi' ); ?>
              <span class="aop-dest-note--action"><?php esc_html_e( 'connect Slack for channels', 'anyapi' ); ?></span>
            </div>
          <?php endif; ?>
        </div>
        <div class="aop-dest">
          <svg class="aop-dest-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg>
          <div class="aop-dest-title"><?php esc_html_e( 'Email', 'anyapi' ); ?></div>
          <div class="aop-dest-note"><?php esc_html_e( 'Enter a recipient address', 'anyapi' ); ?></div>
        </div>
      </div>

      <ol class="aop-steps">
        <?php foreach ( $steps as $i => $step ) : ?>
        <li class="aop-step">
          <div class="aop-step-badge" aria-hidden="true"><?php echo esc_html( $i + 1 ); ?></div>
          <div class="aop-step-body">
            <div class="aop-step-title"><?php echo esc_html( $step['title'] ); ?></div>
            <div class="aop-step-desc"><?php echo esc_html( $step['desc'] ); ?></div>
            <?php if ( isset( $step['url'] ) ) : ?>
              <a href="<?php echo esc_url( $step['url'] ); ?>" class="aop-step-link"><?php echo esc_html( $step['link'] ); ?></a>
            <?php endif; ?>
          </div>
        </li>
        <?php endforeach; ?>
      </ol>

      <div class="aop-actions">
        <a href="<?php echo esc_url( $template_url ); ?>" class="aop-btn-primary">
          <?php esc_html_e( 'Start from a template →', 'anyapi' ); ?>
        </a>
        <a href="<?php echo esc_url( $manual_url ); ?>" class="aop-btn-secondary">
          <?php esc_html_e( 'or build manually →', 'anyapi' ); ?>
        </a>
        <a href="<?php echo esc_url( $guide_url ); ?>" class="aop-btn-tertiary" target="_blank" rel="noopener">
          <?php esc_html_e( 'Read the quick-start guide →', 'anyapi' ); ?>
        </a>
      </div>

    </div>
    <?php
  }

  // ── Status Cards ───────────────────────────────────────────────────────────

  public function statusCard() {

    $todayCalls   = (int) Admin::getLog( 'todaycall' );
    $ytdCalls     = (int) Admin::getLog( 'ytdcall' );
    $callsChange  = $ytdCalls > 0 ? round( ( ( $todayCalls - $ytdCalls ) / $ytdCalls ) * 100, 1 ) : 0;
    $todaySuccess = Admin::getLog( 'rate' );
    $successRate  = $todayCalls > 0 ? round( ( $todaySuccess / $todayCalls ) * 100, 2 ) : 0;
    $noCallsToday = ( 0 === $todayCalls ); // Neutral state when there are no calls today

    // Test for null before casting: no timed call today is not the same as 0 ms.
    $latencyRaw = Admin::getLog( 'latency' );
    $noLatency  = ( null === $latencyRaw );
    $avgLatency = (int) round( (float) $latencyRaw );

    $integrations = get_option( 'anyapi_wc_orderapi', array() );
    $integrations = is_array( $integrations ) ? $integrations : array();
    $totalCount   = count( $integrations );
    $activeCount  = count( array_filter( $integrations, fn( $item ) => 'active' === ( $item['status'] ?? 'active' ) ) );
    ?>
    <div class="anyapi-grid">

      <div class="anyapi-card stat-card">
        <div class="stat-card-label"><?php esc_html_e( 'API Calls Today', 'anyapi' ); ?></div>
        <div class="stat-card-value"><?php echo esc_html( number_format( $todayCalls ) ); ?></div>
        <?php if ( 0 === $ytdCalls ) : ?>
          <div class="stat-chip chip-mute">
            <?php echo $noCallsToday
              ? esc_html__( 'No calls yet today', 'anyapi' )
              : esc_html__( 'No calls yesterday', 'anyapi' ); ?>
          </div>
        <?php else : ?>
          <div class="stat-chip <?php echo $callsChange >= 0 ? 'chip-up' : 'chip-down'; ?>">
            <?php echo $callsChange >= 0 ? '▲' : '▼'; ?>
            <?php echo esc_html( abs( $callsChange ) ); ?>%
            <?php esc_html_e( 'vs yesterday', 'anyapi' ); ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="anyapi-card stat-card">
        <div class="stat-card-label"><?php esc_html_e( 'Success Rate Today', 'anyapi' ); ?></div>
        <?php // Neutral state when there are no calls today ?>
        <div class="stat-card-value <?php echo $noCallsToday ? 'muted' : ( $successRate >= 90 ? 'success' : ( $successRate >= 70 ? 'warn' : 'danger' ) ); ?>">
          <?php echo $noCallsToday ? '—' : esc_html( $successRate ) . '%'; ?>
        </div>
        <div class="stat-chip <?php echo $noCallsToday ? 'chip-mute' : ( $successRate >= 90 ? 'chip-up' : 'chip-warn' ); ?>">
          <?php echo $noCallsToday
            ? esc_html__( 'No calls yet today', 'anyapi' )
            : ( $successRate >= 90
              ? '✓ ' . esc_html__( 'Healthy', 'anyapi' )
              : '⚠ ' . esc_html__( 'Check errors', 'anyapi' ) ); ?>
        </div>
      </div>

      <div class="anyapi-card stat-card">
        <div class="stat-card-label"><?php esc_html_e( 'Avg Latency Today', 'anyapi' ); ?></div>
        <?php if ( $noLatency ) : ?>
          <div class="stat-card-value muted">—</div>
          <div class="stat-chip chip-mute">
            <?php echo $noCallsToday
              ? esc_html__( 'No calls yet today', 'anyapi' )
              : esc_html__( 'No timed calls today', 'anyapi' ); ?>
          </div>
        <?php else : ?>
          <div class="stat-card-value"><?php echo esc_html( number_format( $avgLatency ) ); ?> ms</div>
          <div class="stat-chip <?php echo $avgLatency < 1800 ? 'chip-up' : 'chip-warn'; ?>">
            <?php echo $avgLatency < 1800
              ? '🚀 ' . esc_html__( 'Fast', 'anyapi' )
              : '🐢 ' . esc_html__( 'Slow', 'anyapi' ); ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="anyapi-card stat-card">
        <div class="stat-card-label"><?php esc_html_e( 'Active Integrations', 'anyapi' ); ?></div>
        <div class="stat-card-value"><?php echo esc_html( number_format( $activeCount ) ); ?></div>
        <?php if ( 0 === $totalCount ) : ?>
          <div class="stat-chip chip-mute"><?php esc_html_e( 'No integrations yet', 'anyapi' ); ?></div>
        <?php elseif ( $activeCount === $totalCount ) : ?>
          <div class="stat-chip chip-mute">
            <?php
            if ( 1 === $totalCount ) {
              esc_html_e( '1 saved', 'anyapi' );
            } else {
              // translators: %d is the number of saved integrations, all of them active
              echo esc_html( sprintf( __( 'All %d active', 'anyapi' ), $totalCount ) );
            }
            ?>
          </div>
        <?php else : ?>
          <div class="stat-chip <?php echo 0 === $activeCount ? 'chip-warn' : 'chip-mute'; ?>">
            <?php
            // translators: %d is the number of saved integrations
            echo esc_html( sprintf( __( 'of %d saved', 'anyapi' ), $totalCount ) );
            ?>
          </div>
        <?php endif; ?>
      </div>

    </div>
    <?php
  }

  // ── Chart Card ─────────────────────────────────────────────────────────────

  public function chartCard(): void {

    // ── Data ──────────────────────────────────────────────────────────────────
    $weekly = Admin::getWeeklyCallData( 7 );
    $is_starter = ( 'starter' === PlanHelper::currentPlan() );
    $dist       = Admin::getErrorDistribution( $is_starter ? 10 : null );

    $bar_count  = count( $weekly );
    $bar_vals   = array_values( $weekly );
    $bar_dates  = array_keys( $weekly );
    $bar_max    = max( array_merge( $bar_vals, array( 1 ) ) );
    $svg_w      = 420;
    $svg_h      = 148;
    $bar_gap    = 10;
    $bar_w      = ( $svg_w - ( $bar_gap * ( $bar_count + 1 ) ) ) / $bar_count;
    $val_area_h = 14;
    $lbl_area_h = 18;
    $bar_area_h = $svg_h - $val_area_h - $lbl_area_h;
    $bar_scale  = 0.82; // tallest bar = 82% height, never clips card edge

    $donut_r      = 44;
    $donut_cx     = 60;
    $donut_cy     = 60;
    $donut_stroke = 17;
    $donut_total  = max( $dist['total'], 1 );
    $donut_segments = array(
      array( 'key' => '2xx', 'color' => '#00c48c', 'label' => '2xx' ),
      array( 'key' => '4xx', 'color' => '#f59e0b', 'label' => '4xx' ),
      array( 'key' => '5xx', 'color' => '#ff6b6b', 'label' => '5xx' ),
      array( 'key' => 'other', 'color' => '#6b7280', 'label' => __( 'Other', 'anyapi' ) ),
    );
    $circ = 2 * M_PI * $donut_r;
    ?>

    <div class="anyapi-charts-row">

      <!-- ── Bar Chart: Calling Trends ── -->
      <div class="anyapi-chart-card">

        <div class="chart-header">
          <span class="chart-title"><?php esc_html_e( 'Calling Trends — Past 7 Days', 'anyapi' ); ?></span>
          <span class="chart-total"><?php printf(
            /* translators: %s = formatted number */
            esc_html__( '%s calls', 'anyapi' ),
            '<strong>' . esc_html( number_format( array_sum( $bar_vals ) ) ) . '</strong>'
          ); ?></span>
        </div>

        <?php if ( array_sum( $bar_vals ) === 0 ) : ?>
          <div class="chart-empty">
            <span>&#128202;</span>
            <span><?php esc_html_e( 'No API calls in the past 7 days.', 'anyapi' ); ?></span>
          </div>
        <?php else : ?>
          <div class="chart-bar-wrap" role="img" aria-label="<?php esc_attr_e( 'Bar chart: API calls past 7 days', 'anyapi' ); ?>">
            <svg class="chart-svg" viewBox="0 0 <?php echo esc_attr( $svg_w ); ?> <?php echo esc_attr( $svg_h ); ?>" preserveAspectRatio="xMidYMax meet">
              <defs>
                <linearGradient id="anyapi-bar-grad" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%"   stop-color="var(--anyapi-primary)" stop-opacity="1"/>
                  <stop offset="100%" stop-color="var(--anyapi-primary)" stop-opacity="0.4"/>
                </linearGradient>
                <linearGradient id="anyapi-bar-grad-today" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%"   stop-color="var(--anyapi-primary)" stop-opacity="1"/>
                  <stop offset="100%" stop-color="var(--anyapi-primary-hover)" stop-opacity="0.7"/>
                </linearGradient>
              </defs>
              <?php foreach ( $bar_vals as $i => $val ) :
                $x      = $bar_gap + $i * ( $bar_w + $bar_gap );
                $bar_h  = $bar_area_h * ( $val / $bar_max ) * $bar_scale;
                $y      = $val_area_h + ( $bar_area_h - $bar_h );
                $date   = $bar_dates[ $i ];
                $label  = gmdate( 'M j', strtotime( $date ) );
                $is_today = ( $date === gmdate( 'Y-m-d' ) );
              ?>
                <rect
                  x="<?php echo esc_html( round( $x, 1 ) ); ?>"
                  y="<?php echo esc_html( round( $y, 1 ) ); ?>"
                  width="<?php echo esc_html( round( $bar_w, 1 ) ); ?>"
                  height="<?php echo esc_html( round( $bar_h, 1 ) ); ?>"
                  rx="5" ry="5"
                  fill="<?php echo $is_today ? 'url(#anyapi-bar-grad-today)' : 'url(#anyapi-bar-grad)'; ?>"
                  class="chart-bar<?php echo $is_today ? ' chart-bar--today' : ''; ?>"
                  data-val="<?php echo esc_attr( $val ); ?>"
                  data-date="<?php echo esc_attr( $date ); ?>">
                  <title><?php echo esc_html( $label . ': ' . number_format( $val ) . ' calls' ); ?></title>
                </rect>
                <?php if ( $val > 0 ) : ?>
                <text
                  x="<?php echo esc_html( round( $x + $bar_w / 2, 1 ) ); ?>"
                  y="<?php echo esc_html( round( $y - 4, 1 ) ); ?>"
                  class="chart-bar-val"
                  text-anchor="middle">
                  <?php echo esc_html( $val >= 1000 ? round( $val / 1000, 1 ) . 'k' : $val ); ?>
                </text>
                <?php endif; ?>
                <text
                  x="<?php echo esc_html( round( $x + $bar_w / 2, 1 ) ); ?>"
                  y="<?php echo esc_attr( $svg_h - 3 ); ?>"
                  class="chart-bar-date<?php echo $is_today ? ' chart-bar-date--today' : ''; ?>"
                  text-anchor="middle">
                  <?php echo esc_html( $label ); ?>
                </text>
              <?php endforeach; ?>
            </svg>
          </div>
        <?php endif; ?>

      </div><!-- /bar chart -->

      <!-- ── Donut Chart: Error Distribution ── -->
      <div class="anyapi-chart-card">

        <div class="chart-header">
          <span class="chart-title"><?php esc_html_e( 'Error Type Distribution', 'anyapi' ); ?></span>
          <span class="chart-total"><?php
            if ( $is_starter ) {
              esc_html_e( 'Last 10 calls', 'anyapi' );
            } else {
              printf(
                // translators: %s is the total number of API calls recorded
                esc_html__( '%s total', 'anyapi' ),
                '<strong>' . esc_html( number_format( $dist['total'] ) ) . '</strong>'
              );
            } ?></span>
        </div>

        <?php if ( $dist['total'] === 0 ) : ?>
          <div class="chart-empty">
            <span>&#9989;</span>
            <span><?php esc_html_e( 'No calls recorded yet.', 'anyapi' ); ?></span>
          </div>
        <?php else : ?>
          <div class="chart-donut-wrap">

            <svg class="chart-donut-svg" viewBox="0 0 120 120"
                 role="img" aria-label="<?php esc_attr_e( 'Donut chart: error distribution', 'anyapi' ); ?>">
              <circle cx="<?php echo esc_attr( $donut_cx ); ?>" cy="<?php echo esc_attr( $donut_cy ); ?>"
                      r="<?php echo esc_attr( $donut_r ); ?>"
                      fill="none" stroke="var(--anyapi-border)"
                      stroke-width="<?php echo esc_attr( $donut_stroke ); ?>"/>
              <?php
                $offset = 0;
                // Start from 12 o'clock (rotate -90deg via transform)
                foreach ( $donut_segments as $seg ) :
                  $count = $dist[ $seg['key'] ];
                  if ( $count === 0 ) continue;
                  $pct  = $count / $donut_total;
                  $dash = $pct * $circ;
                  $gap  = $circ - $dash;
              ?>
              <circle cx="<?php echo esc_attr( $donut_cx ); ?>" cy="<?php echo esc_attr( $donut_cy ); ?>"
                      r="<?php echo esc_attr( $donut_r ); ?>"
                      fill="none"
                      stroke="<?php echo esc_attr( $seg['color'] ); ?>"
                      stroke-width="<?php echo esc_attr( $donut_stroke ); ?>"
                      stroke-dasharray="<?php echo esc_html( round( $dash, 2 ) . ' ' . round( $gap, 2 ) ); ?>"
                      stroke-dashoffset="<?php echo esc_html( round( $circ * ( 0.25 - $offset ), 2 ) ); ?>"
                      stroke-linecap="butt">
                <title><?php echo esc_html( $seg['label'] . ': ' . number_format( $count ) . ' (' . round( $pct * 100, 1 ) . '%)' ); ?></title>
              </circle>
              <?php
                  $offset += $pct;
                endforeach;
              ?>
              <?php
                $success_pct = $dist['total'] > 0 ? round( ( $dist['2xx'] / $dist['total'] ) * 100, 1 ) : 0;
              ?>
              <text x="<?php echo esc_attr( $donut_cx ); ?>" y="<?php echo esc_attr( $donut_cy - 4 ); ?>"
                    class="donut-centre-val" text-anchor="middle">
                <?php echo esc_html( $success_pct ); ?>%
              </text>
              <text x="<?php echo esc_attr( $donut_cx ); ?>" y="<?php echo esc_attr( $donut_cy + 9 ); ?>"
                    class="donut-centre-lbl" text-anchor="middle">
                <?php esc_html_e( 'success', 'anyapi' ); ?>
              </text>
            </svg>

            <div class="chart-donut-legend">
              <?php foreach ( $donut_segments as $seg ) :
                $count = $dist[ $seg['key'] ];
                $pct   = $dist['total'] > 0 ? round( ( $count / $dist['total'] ) * 100, 1 ) : 0;
              ?>
              <div class="donut-legend-row">
                <div class="donut-legend-dot" style="background:<?php echo esc_attr( $seg['color'] ); ?>;"></div>
                <div class="donut-legend-body">
                  <span class="donut-legend-label"><?php echo esc_html( $seg['label'] ); ?></span>
                  <span class="donut-legend-pct"><?php echo esc_html( $pct ); ?>%</span>
                  <span class="donut-legend-count">(<?php echo esc_html( number_format( $count ) ); ?>)</span>
                </div>
              </div>
              <?php endforeach; ?>
              <?php if ( $is_starter ) : ?>
                <a class="donut-legend-more" href="<?php echo esc_url( admin_url( 'admin.php?page=anyapi_settings#plan' ) ); ?>">
                  <?php esc_html_e( 'All-time breakdown with Lite →', 'anyapi' ); ?>
                </a>
              <?php endif; ?>
            </div>

          </div><!-- /chart-donut-wrap -->
        <?php endif; ?>

      </div><!-- /donut chart -->

    </div><!-- /anyapi-charts-row -->
    <?php
  }

  // ── Log Section ────────────────────────────────────────────────────────────

  public function logSection( bool $has_no_integrations = false ) {

    $plan        = PlanHelper::currentPlan();
    $upgrade_url = admin_url( 'admin.php?page=anyapi_settings#plan' );

    if ( $plan === 'starter' ) {

      // ── Starter: static 10 rows (read-only) ──────────────────────────────
      $recent_logs = Admin::getRecentLogs( 10 );
      ?>
      <div id="anyapi-logs-section" class="anyapi-card">

        <div class="al-log-header">
          <div class="al-log-header-left">
            <strong class="al-log-title"><?php esc_html_e( 'Real-Time API Log', 'anyapi' ); ?></strong>
            <span class="al-log-limit-note">
              <?php esc_html_e( 'Last 10 calls', 'anyapi' ); ?> &mdash;
              <a href="<?php echo esc_url( $upgrade_url ); ?>"><?php esc_html_e( 'Lite keeps every call', 'anyapi' ); ?></a>
            </span>
          </div>
          <div class="al-search-locked" tabindex="0" role="button"
               aria-label="<?php esc_attr_e( 'Search your full history with Lite', 'anyapi' ); ?>"
               onclick="this.closest('#anyapi-logs-section').querySelector('.al-search-prompt').style.display='flex';this.style.display='none';">
            <span class="al-placeholder-text"><?php esc_html_e( 'Search logs…', 'anyapi' ); ?></span>
            <span class="al-lock-chip">&#128274; Lite</span>
          </div>
        </div>

        <div class="al-search-prompt" style="display:none;">
          <span aria-hidden="true">&#128269;</span>
          <span>
            <?php esc_html_e( 'Find any order, URL or payload in seconds — with Lite', 'anyapi' ); ?>
            <a href="<?php echo esc_url( $upgrade_url ); ?>" class="al-prompt-link">$79/yr &rarr;</a>
          </span>
          <button type="button" class="al-prompt-close"
                  onclick="this.closest('.al-search-prompt').style.display='none';this.closest('#anyapi-logs-section').querySelector('.al-search-locked').style.display='';"
                  aria-label="<?php esc_attr_e( 'Close', 'anyapi' ); ?>">&times;</button>
        </div>

        <div class="al-table-wrap">
          <table id="anyapi-logs-table" class="anyapi-log-table al-table">
            <thead>
              <tr>
                <th><?php esc_html_e( 'Time', 'anyapi' ); ?></th>
                <th><?php esc_html_e( 'Method', 'anyapi' ); ?></th>
                <th><?php esc_html_e( 'Endpoint', 'anyapi' ); ?></th>
                <th class="al-th--response"><?php esc_html_e( 'Response', 'anyapi' ); ?></th>
                <th><?php esc_html_e( 'Status', 'anyapi' ); ?></th>
                <th><?php esc_html_e( 'Latency', 'anyapi' ); ?></th>
              </tr>
            </thead>
            <tbody>
              <?php if ( empty( $recent_logs ) ) : ?>
                <tr>
                  <td colspan="6" style="text-align:center;padding:32px;color:var(--anyapi-text-muted);">
                    <?php esc_html_e( 'No API logs yet. Trigger a WooCommerce order to see activity.', 'anyapi' ); ?>
                    <?php if ( $has_no_integrations ) : ?>
                      <br>
                      <?php
                      printf(
                        /* translators: %s: link to the Templates page */
                        esc_html__( "Don't have an integration yet? %s", 'anyapi' ),
                        '<a href="' . esc_url( admin_url( 'admin.php?page=anyapi_templates' ) ) . '">🧩 ' . esc_html__( 'Start from a template →', 'anyapi' ) . '</a>'
                      );
                      ?>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php else : ?>
                <?php foreach ( $recent_logs as $row ) :
                  $code      = (int) $row['http_code'];
                  $badge_cls = ( $code >= 200 && $code < 300 ) ? 'ok' : ( ( $code >= 400 && $code < 500 ) ? 'warn' : 'err' );
                  $latency   = ! empty( $row['latency'] ) ? number_format( (int) $row['latency'] ) . ' ms' : '—';
                  $method    = strtoupper( $row['method'] ?? 'POST' );
                  $ts_raw    = $row['timestamp'] ?? '';
                  $ts_short  = ( strlen( $ts_raw ) > 10 ) ? substr( $ts_raw, 11, 8 ) : $ts_raw;
                  $ep_full   = $row['api_url'] ?? '—';
                  $ep_path   = isset( $row['api_url'] ) ? wp_parse_url( $row['api_url'], PHP_URL_PATH ) : '';
                  $ep_host   = isset( $row['api_url'] ) ? wp_parse_url( $row['api_url'], PHP_URL_HOST ) : '';
                  $ep_display = ( $ep_path && '/' !== $ep_path ) ? $ep_path : ( $ep_host ?: $ep_full );
                  $response_full    = (string) ( $row['response'] ?? '' );
                  $response_preview = mb_substr( $response_full, 0, 120 );
                ?>
                <tr>
                  <td class="al-time"><?php echo esc_html( $ts_short ); ?></td>
                  <td><span class="al-method"><?php echo esc_html( $method ); ?></span></td>
                  <td class="al-ep" title="<?php echo esc_attr( $ep_full ); ?>"><?php echo esc_html( $ep_display ); ?></td>
                  <td class="al-td--response">
                    <?php if ( '' === $response_full ) : ?>
                      —
                    <?php elseif ( mb_strlen( $response_full ) <= 120 ) : ?>
                      <?php echo esc_html( $response_full ); ?>
                    <?php else : ?>
                      <details class="al-response-details">
                        <summary><?php echo esc_html( $response_preview ); ?>&hellip;</summary>
                        <pre class="al-response-full"><?php echo esc_html( $response_full ); ?></pre>
                      </details>
                    <?php endif; ?>
                  </td>
                  <td><span class="al-code <?php echo esc_attr( $badge_cls ); ?>"><?php echo esc_html( $code ?: '—' ); ?></span></td>
                  <td><?php echo esc_html( $latency ); ?></td>
                </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <div class="al-stats-locked">
          <div class="al-fake-stats" aria-hidden="true">
            <div class="al-fake-stat">
              <span class="al-fake-lbl"><?php esc_html_e( '2xx Success', 'anyapi' ); ?></span>
              <span class="al-fake-val" style="color:var(--anyapi-success);">80%</span>
            </div>
            <div class="al-fake-stat">
              <span class="al-fake-lbl"><?php esc_html_e( '4xx Client Error', 'anyapi' ); ?></span>
              <span class="al-fake-val" style="color:var(--anyapi-warn);">10%</span>
            </div>
            <div class="al-fake-stat">
              <span class="al-fake-lbl"><?php esc_html_e( '5xx Server Error', 'anyapi' ); ?></span>
              <span class="al-fake-val" style="color:var(--anyapi-danger);">10%</span>
            </div>
          </div>
          <div class="al-blur-overlay">
            <a href="<?php echo esc_url( $upgrade_url ); ?>" class="al-upgrade-btn">
              <?php esc_html_e( 'See how many calls succeed and which ones fail — with Lite', 'anyapi' ); ?>
            </a>
          </div>
        </div>

      </div>
      <?php
      return;
    }

    // ── Lite+: full AJAX log UI ────────────────────────────────────────────
    ?>
    <div id="anyapi-logs-section" class="anyapi-card">

      <div id="anyapi-logs-header">
        <h2><?php esc_html_e( 'Real-Time API Log', 'anyapi' ); ?></h2>
        <div class="logs-controls">
          <input type="text" id="anyapi-log-search"
                 placeholder="<?php esc_attr_e( 'Search endpoint, payload, order ID…', 'anyapi' ); ?>"
                 autocomplete="off">
          <select id="anyapi-status-filter" aria-label="<?php esc_attr_e( 'Filter by status', 'anyapi' ); ?>">
            <option value=""><?php esc_html_e( 'All Status', 'anyapi' ); ?></option>
            <option value="2xx"><?php esc_html_e( 'Success (2xx)', 'anyapi' ); ?></option>
            <option value="4xx"><?php esc_html_e( 'Client Error (4xx)', 'anyapi' ); ?></option>
            <option value="5xx"><?php esc_html_e( 'Server Error (5xx)', 'anyapi' ); ?></option>
          </select>
          <button id="anyapi-log-refresh" class="button" type="button"
                  aria-label="<?php esc_attr_e( 'Refresh logs', 'anyapi' ); ?>">
            <span class="refresh-icon" aria-hidden="true">🔄</span>
            <?php esc_html_e( 'Refresh', 'anyapi' ); ?>
          </button>
        </div>
      </div>

      <div class="table-container">
        <table id="anyapi-logs-table" class="anyapi-log-table">
          <thead>
            <tr>
              <th class="column-time"><?php esc_html_e( 'Time', 'anyapi' ); ?></th>
              <th class="column-method"><?php esc_html_e( 'Method', 'anyapi' ); ?></th>
              <th class="column-endpoint"><?php esc_html_e( 'Endpoint', 'anyapi' ); ?></th>
              <th class="column-status"><?php esc_html_e( 'Status', 'anyapi' ); ?></th>
              <th class="column-latency"><?php esc_html_e( 'Latency', 'anyapi' ); ?></th>
              <th class="column-response"><?php esc_html_e( 'Response', 'anyapi' ); ?></th>
            </tr>
          </thead>
          <tbody id="anyapi-logs-body">
            <tr><td colspan="6" class="loading"><?php esc_html_e( 'Loading logs…', 'anyapi' ); ?></td></tr>
          </tbody>
        </table>
      </div>

      <div id="anyapi-logs-footer">
        <div id="logs-pagination" class="tablenav-pages"></div>
        <div id="logs-info"></div>
      </div>

    </div>
    <?php
  }

  // ── Version Bar (full-width) ───────────────────────────────────────────────

  public function versionCard(): void {

    $currentVer = ANYAPI_VERSION;
    $latestVer  = Admin::getLatestVersion();
    $has_update = Admin::pluginVersionCheck( $currentVer );

    // Latest version — show nothing, keep dashboard clean
    if ( ! $has_update && $latestVer ) return;
    ?>

    <div class="anyapi-version-bar <?php echo $has_update ? 'anyapi-version-bar--update' : 'anyapi-version-bar--warn'; ?>">

      <?php if ( $has_update ) : ?>

        <!-- ── New version available ── -->
        <div class="avb-icon" aria-hidden="true">🔄</div>
        <div class="avb-body">
          <div class="avb-title">
            <?php
              printf(
                /* translators: %s = new version number e.g. 2.1.0 */
                esc_html__( 'AnyAPI %s is available', 'anyapi' ),
                '<strong>' . esc_html( $latestVer['version'] ) . '</strong>'
              );
            ?>
            <span class="avb-date"><?php echo esc_html( $latestVer['date'] ?? '' ); ?></span>
          </div>
          <?php if ( ! empty( $latestVer['changes'] ) ) : ?>
            <ul class="avb-changes">
              <?php foreach ( array_slice( $latestVer['changes'], 0, 3 ) as $change ) : ?>
                <li><?php echo esc_html( $change ); ?></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
        <div class="avb-actions">
          <a href="<?php echo esc_url( Admin::pluginUpdateUrl() ); ?>"
             class="button button-primary button-small">
            <?php
              /* translators: %s = version number */
              printf( esc_html__( 'Update to v%s', 'anyapi' ), esc_html( $latestVer['version'] ) );
            ?>
          </a>
          <a href="https://wordpress.org/plugins/anyapi/#developers"
             target="_blank" rel="noopener" class="avb-details-link">
            <?php esc_html_e( 'View changelog →', 'anyapi' ); ?>
          </a>
        </div>

      <?php else : ?>

        <!-- ── Version check failed / unreachable ── -->
        <div class="avb-icon" aria-hidden="true">⚠️</div>
        <div class="avb-body">
          <span class="avb-title">
            <?php esc_html_e( 'Could not check for updates. Verify your connection or', 'anyapi' ); ?>
            <a href="https://wordpress.org/plugins/anyapi/#developers" target="_blank" rel="noopener">
              <?php esc_html_e( 'view changelog →', 'anyapi' ); ?>
            </a>
          </span>
        </div>

      <?php endif; ?>

    </div>
    <?php
  }

  // ── Static Helpers (backward compat for settings-apikey.php) ──────────────

  public static function fields(): array {
    return array(
      'keyId'       => array(
        'id' => array(
          'title'       => 'Name',
          'placeholder' => 'ID of Automation (Webhook)',
          'tooltip'     => 'Unique name for identifying this Automation',
        ),
      ),
      'basicAuth'   => array(
        'basicKey'    => array( 'title' => 'Consumer Key',    'placeholder' => 'Username', 'tooltip' => 'Basic Auth Consumer Key' ),
        'basicSecret' => array( 'title' => 'Consumer Secret', 'placeholder' => 'Password', 'tooltip' => 'Basic Auth Consumer Secret' ),
      ),
      'bearerToken' => array(
        'bearerToken' => array( 'title' => 'Token', 'placeholder' => 'Token', 'tooltip' => 'Bearer Token for protected API' ),
      ),
    );
  }

  public static function getAuth( array $option, string $auth ): bool {
    return isset( $option['authType'] ) && $option['authType'] === $auth;
  }

}
