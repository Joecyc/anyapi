<?php
/**
 * Templates.php
 *
 * Integration Templates view: template catalogue, context, and JS presets.
 *
 * @package AnyApi
 */

namespace Anyapi\Views;

if ( ! defined( 'ABSPATH' ) ) exit;

class Templates {

	// ── Catalogue ────────────────────────────────────────────────────────

	public static function all(): array {

		$defaults = array(
			'email' => array(
				'id'      => 'email',
				'icon'    => '✉️',
				'tier'    => 'starter',
				'locked'  => false,
				'name'    => __( 'Email Order Notification', 'anyapi' ),
				'desc'    => __( 'Automatically email an order summary — items, weight, dimensions and total — to your courier or logistics company on every new order.', 'anyapi' ),
				'presets' => array(
					'default' => array(
						'name'        => __( 'Order Details to Courier', 'anyapi' ),
						'subject'     => __( 'New order #{{order_id}} — shipping details', 'anyapi' ),
						'preamble'    => __( 'Please arrange shipping for the following order:', 'anyapi' ) . "\n\n" . '{{order_summary}}',
						'trigger'     => 'watch_processing_order',
						'destination' => 'email',
					),
					'custom' => array(
						'name'        => __( 'Order Email', 'anyapi' ),
						'subject'     => __( 'New order #{{order_id}} — shipping details', 'anyapi' ),
						'preamble'    => '',
						'trigger'     => 'watch_processing_order',
						'destination' => 'email',
					),
				),
			),
			'sheets' => array(
				'id'           => 'sheets',
				'icon'         => '📊',
				'tier'         => 'lite',
				'locked'       => false,
				'name'         => __( 'Google Sheets Order Log', 'anyapi' ),
				'desc'         => __( 'Append every order as a row in a Google Sheet — perfect for reporting, reconciliation, and connecting third-party analytics tools.', 'anyapi' ),
				'presets'      => array(
					'default' => array(
						'name'        => __( 'Google Sheets Order Log', 'anyapi' ),
						'trigger'     => 'watch_processing_order',
						'destination' => 'sheets',
					),
				),
				'lock_message' => __( 'Google Sheets Order Log is coming soon. It will append every order as a row in a spreadsheet.', 'anyapi' ),
			),
			'slack' => array(
				'id'           => 'slack',
				'icon'         => '💬',
				'tier'         => 'lite',
				'locked'       => false,
				'name'         => __( 'Slack Order Notification', 'anyapi' ),
				'desc'         => __( 'Push new orders to a Slack channel in real time with a formatted summary card, so your team sees every sale instantly.', 'anyapi' ),
				'presets'      => array(
					'default' => array(
						'name'        => __( 'Slack Order Notification', 'anyapi' ),
						'trigger'     => 'watch_processing_order',
						'destination' => 'slack',
					),
				),
				'lock_message' => __( 'Slack Order Notification is coming soon. It will push new orders to a channel with a formatted summary card.', 'anyapi' ),
			),
			'courier-api' => array(
				'id'           => 'courier-api',
				'icon'         => '🚚',
				'tier'         => 'lite',
				'locked'       => true,
				'name'         => __( 'Courier / Logistics API', 'anyapi' ),
				'desc'         => __( "Send orders straight to your courier or logistics provider's REST API — a structured, automated handoff with no manual email step.", 'anyapi' ),
				'presets'      => array(),
				'lock_message' => __( "Courier / Logistics API is coming soon. It will send orders straight to your provider's REST API.", 'anyapi' ),
			),
		);

		$defaults = array_filter( $defaults, static function ( $t ) {
			return empty( $t['locked'] );
		} );

		return apply_filters( 'anyapi_templates', $defaults );
	}

	// ── Context (for template + JS localize) ────────────────────────────

	public static function context(): array {
		return array(
			'templates'     => self::all(),
			'usage'         => self::usageLabels(),
			'upgrade_url'   => \Anyapi\PlanHelper::currentLimits()['upgrade_url'],
			'order_api_url' => admin_url( 'admin.php?page=anyapi_orderapi' ),
		);
	}

	// ── Usage pills (plan limit per destination card) ────────────────────

	/**
	 * Usage per card id as array( 'text' => label, 'over' => bool ); unlimited or missing limits print usage alone and are never over.
	 */
	public static function usageLabels(): array {
		$limits = \Anyapi\PlanDefaults::limits();
		$labels = array();

		foreach ( array( 'email', 'sheets', 'slack' ) as $type ) {
			$used  = \Anyapi\Controller\OrderIntegrationHandler::countByDestination( $type );
			$limit = $limits[ $type . '_destinations' ] ?? null;

			if ( null === $limit || PHP_INT_MAX === $limit ) {
				$labels[ $type ] = array( 'text' => self::usageAlone( $type, $used ), 'over' => false );
				continue;
			}
			$labels[ $type ] = array(
				'text' => self::usageOfLimit( $type, $used, (int) $limit ),
				'over' => $used > (int) $limit,
			);
		}
		return $labels;
	}

	private static function usageAlone( string $type, int $used ): string {
		switch ( $type ) {
			case 'email':
				/* translators: %d: number of email recipients in use */
				return sprintf( _n( '%d recipient', '%d recipients', $used, 'anyapi' ), $used );
			case 'sheets':
				/* translators: %d: number of spreadsheets in use */
				return sprintf( _n( '%d spreadsheet', '%d spreadsheets', $used, 'anyapi' ), $used );
			default:
				/* translators: %d: number of Slack channels in use */
				return sprintf( _n( '%d channel', '%d channels', $used, 'anyapi' ), $used );
		}
	}

	// The noun agrees with the limit, not the count: "1 of 1 recipient", "1 of 3 recipients".
	private static function usageOfLimit( string $type, int $used, int $limit ): string {
		switch ( $type ) {
			case 'email':
				/* translators: 1: recipients in use, 2: recipient limit of the plan */
				return sprintf( _n( '%1$d of %2$d recipient', '%1$d of %2$d recipients', $limit, 'anyapi' ), $used, $limit );
			case 'sheets':
				/* translators: 1: spreadsheets in use, 2: spreadsheet limit of the plan */
				return sprintf( _n( '%1$d of %2$d spreadsheet', '%1$d of %2$d spreadsheets', $limit, 'anyapi' ), $used, $limit );
			default:
				/* translators: 1: Slack channels in use, 2: channel limit of the plan */
				return sprintf( _n( '%1$d of %2$d channel', '%1$d of %2$d channels', $limit, 'anyapi' ), $used, $limit );
		}
	}

	// ── JS presets (for order-api.js prefill) ────────────────────────────

	public static function getPresetsForJs(): array {
		$out = array();
		foreach ( self::all() as $id => $t ) {
			if ( empty( $t['locked'] ) && ! empty( $t['presets'] ) ) {
				$out[ $id ] = $t['presets'];
			}
		}
		return $out;
	}

}
