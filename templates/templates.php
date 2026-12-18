<?php
/**
 * templates.php — Integration Templates catalogue and prefill preview.
 *
 * @package AnyApi
 */
if ( ! defined( 'ABSPATH' ) ) exit;

( new \Anyapi\Views\Dashboard() )->brandHeader();

$ctx       = \Anyapi\Views\Templates::context();
$plan      = \Anyapi\PlanHelper::currentPlan();
$templates = $ctx['templates'];
$usage     = $ctx['usage'];
?>

<div id="anyapi-templates-page" class="wrap">

	<?php require __DIR__ . '/partials/upgrade-modal.php'; ?>

	<!-- ======================================================================
	     Page Header
	====================================================================== -->
	<div class="tpl-page-header">
		<div>
			<h1 class="tpl-page-title">🧩 <?php esc_html_e( 'Integration Templates', 'anyapi' ); ?></h1>
			<p class="tpl-page-desc"><?php esc_html_e( 'Start in one click. Skip manual setup — pick a template and the wizard opens prefilled.', 'anyapi' ); ?></p>
		</div>
		<div class="tpl-tier-note">
			<?php
			printf(
				/* translators: %s: plan label */
				esc_html__( 'Current plan: %s. All templates included.', 'anyapi' ),
				'<strong>' . esc_html( ucfirst( $plan ) ) . '</strong>'
			);
			?>
		</div>
	</div>

	<!-- ======================================================================
	     Template Grid
	====================================================================== -->
	<div class="tpl-grid">
		<?php foreach ( $templates as $t ) : ?>
		<div class="tpl-card<?php echo ! empty( $t['locked'] ) ? ' is-locked' : ''; ?>"
		     data-tpl="<?php echo esc_attr( $t['id'] ); ?>"
		     <?php if ( ! empty( $t['locked'] ) ) : ?>
		     data-lock-message="<?php echo esc_attr( $t['lock_message'] ?? '' ); ?>"
		     <?php endif; ?>>
			<?php if ( ! empty( $t['locked'] ) ) : ?>
			<span class="tpl-lock-corner">⏳</span>
			<?php endif; ?>
			<div class="tpl-icon"><?php echo esc_html( $t['icon'] ); ?></div>
			<div class="tpl-badges">
				<?php if ( empty( $t['locked'] ) ) : ?>
				<span class="tpl-badge tpl-badge--starter">✓ <?php esc_html_e( 'Included', 'anyapi' ); ?></span>
				<?php if ( ! empty( $usage[ $t['id'] ]['text'] ) ) : ?>
				<span class="tpl-badge tpl-badge--quiet<?php echo ! empty( $usage[ $t['id'] ]['over'] ) ? ' tpl-badge--over' : ''; ?>"><?php echo esc_html( $usage[ $t['id'] ]['text'] ); ?></span>
				<?php endif; ?>
				<?php else : ?>
				<span class="tpl-badge tpl-badge--lite"><?php esc_html_e( 'Soon', 'anyapi' ); ?></span>
				<?php endif; ?>
			</div>
			<h3 class="tpl-name"><?php echo esc_html( $t['name'] ); ?></h3>
			<p class="tpl-desc"><?php echo esc_html( $t['desc'] ); ?></p>
			<?php if ( empty( $t['locked'] ) ) : ?>
			<button class="oi-btn oi-btn--primary oi-btn--block js-tpl-cta" type="button">
				<?php esc_html_e( 'Use template →', 'anyapi' ); ?>
			</button>
			<?php else : ?>
			<button class="oi-btn oi-btn--lite oi-btn--block js-tpl-cta" type="button">
				<?php esc_html_e( 'Coming soon', 'anyapi' ); ?>
			</button>
			<?php endif; ?>
		</div>
		<?php endforeach; ?>
	</div>

	<?php require __DIR__ . '/partials/order-wizard.php'; ?>

</div><!-- /#anyapi-templates-page -->
