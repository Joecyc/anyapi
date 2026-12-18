<?php
/**
 * upgrade-modal.php — Shared upgrade modal partial.
 *
 * Markup only; title, body and plan columns are filled by order-api.js
 * from the anyapiUpgrade case table.
 *
 * @package AnyApi
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$anyapi_modal_plans = \Anyapi\PlanHelper::allPlans();
$anyapi_modal_url   = \Anyapi\PlanHelper::currentLimits()['upgrade_url'];
?>
  <!-- ======================================================================
       Upgrade Modal
  ====================================================================== -->
  <div id="anyapi-upgrade-modal" class="upgrade-modal" role="dialog" aria-modal="true"
       aria-labelledby="modal-title" style="display:none;">
    <div class="upgrade-modal__backdrop"></div>
    <div class="upgrade-modal__box">
      <button class="upgrade-modal__close" type="button" aria-label="<?php esc_attr_e( 'Close', 'anyapi' ); ?>">×</button>
      <div class="upgrade-modal__icon">🚀</div>
      <h2 class="upgrade-modal__title" id="modal-title" data-default-title="<?php esc_attr_e( 'Available on Lite', 'anyapi' ); ?>"><?php esc_html_e( 'Available on Lite', 'anyapi' ); ?></h2>
      <p class="upgrade-modal__body" id="modal-body"></p>
      <div class="upgrade-modal__primary" id="modal-primary-action" hidden>
        <a href="#" class="oi-btn oi-btn--primary oi-btn--hero" id="modal-primary-link"></a>
      </div>
      <div class="upgrade-modal__plans">
        <div class="modal-plan modal-plan--current">
          <div class="modal-plan__badge"><?php esc_html_e( 'Current', 'anyapi' ); ?></div>
          <div class="modal-plan__name"><?php echo esc_html( $anyapi_modal_plans['starter']['label'] ); ?></div>
          <div class="modal-plan__price">$0</div>
          <ul class="modal-plan__keys"></ul>
          <div class="modal-plan__rest"></div>
        </div>
        <div class="modal-plan modal-plan--highlight">
          <div class="modal-plan__badge"><?php esc_html_e( 'Lite', 'anyapi' ); ?></div>
          <div class="modal-plan__name"><?php echo esc_html( $anyapi_modal_plans['lite']['label'] ); ?></div>
          <div class="modal-plan__price">$79<span>/yr</span></div>
          <ul class="modal-plan__keys"></ul>
          <div class="modal-plan__rest"></div>
        </div>
      </div>
      <a href="<?php echo esc_url( $anyapi_modal_url ); ?>" class="upgrade-modal__cta" target="_blank" rel="noopener">
        <?php esc_html_e( 'See Lite pricing →', 'anyapi' ); ?>
      </a>
    </div>
  </div>
