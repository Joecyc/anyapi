<?php
/**
 * PlanDefaults.php
 *
 * Fallbacks for plan keys an older Lite plan table does not define. Always loaded, unlike the PlanHelper stub.
 *
 * @package AnyApi
 */

namespace Anyapi;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PlanDefaults {

	// ── Fallback values ──────────────────────────────────────────────────

	/** Free-plan values applied to the limits that are enforced; a missing email cap stays unlimited. */
	const ENFORCED = array(
		'sheets_destinations' => 1,
		'slack_destinations'  => 1,
		'email_custom_body'   => false,
		'slack_custom_body'   => false,
	);

	/** Display-only fallbacks for the starter row; also applied to rows no screen renders (plus, agency). */
	const FREE_DISPLAY = array(
		'email_destinations'  => 1,
		'sheets_destinations' => 1,
		'slack_destinations'  => 1,
		'email_custom_body'   => false,
		'slack_custom_body'   => false,
	);

	/** Display-only fallbacks for the lite row of the upgrade comparison. */
	const LITE_DISPLAY = array(
		'email_destinations'  => 3,
		'sheets_destinations' => 3,
		'slack_destinations'  => 3,
		'email_custom_body'   => true,
		'slack_custom_body'   => true,
	);

	// ── Readers ──────────────────────────────────────────────────────────

	/**
	 * Current plan limits with missing enforced keys filled; values the active PlanHelper defines always win.
	 */
	public static function limits(): array {
		return array_merge( self::ENFORCED, PlanHelper::currentLimits() );
	}

	/**
	 * All plan rows for the upgrade comparison: lite fills from LITE_DISPLAY, starter from FREE_DISPLAY; plus and agency are unrendered.
	 */
	public static function plansForDisplay(): array {
		$plans = PlanHelper::allPlans();
		foreach ( $plans as $name => $row ) {
			$plans[ $name ] = array_merge( 'lite' === $name ? self::LITE_DISPLAY : self::FREE_DISPLAY, $row );
		}
		return $plans;
	}
}
