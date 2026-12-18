<?php
/**
 * UpgradeModal.php
 *
 * Upgrade modal view: case table (title, lede, plan columns) built from the plan tables.
 *
 * @package AnyApi
 */

namespace Anyapi\Views;

if ( ! defined( 'ABSPATH' ) ) exit;

class UpgradeModal {

	// ── Case table ───────────────────────────────────────────────────────

	public static function context(): array {

		$plans   = \Anyapi\PlanDefaults::plansForDisplay();
		$starter = $plans['starter'];
		$lite    = $plans['lite'];

		$starter_triggers = count( \Anyapi\PlanHelper::STARTER_TRIGGERS );
		$total_triggers   = count( \Anyapi\Controller\OrderIntegrationHandler::triggerMap() );

		$realtime = __( 'real-time log', 'anyapi' );
		$full     = __( 'full log', 'anyapi' );
		$all_trig = __( 'all triggers', 'anyapi' );
		$json     = $lite['json_filter'] ? array( __( 'JSON filter', 'anyapi' ) ) : array();

		$starter_keys = self::keys( $starter['api_keys_limit'] );
		$lite_keys    = self::keys( $lite['api_keys_limit'] );
		$starter_trig = self::triggers( $starter_triggers );

		$cases = array(

			'api_keys' => array(
				'title'   => __( 'Add a second API key', 'anyapi' ),
				'lede'    => sprintf(
					/* translators: 1: number of API keys on Starter, 2: number of API keys on Lite, both spelled out */
					_n(
						'Starter includes %1$s API key. Lite gives you %2$s, so each service you connect can keep its own credentials.',
						'Starter includes %1$s API keys. Lite gives you %2$s, so each service you connect can keep its own credentials.',
						$starter['api_keys_limit'],
						'anyapi'
					),
					self::word( $starter['api_keys_limit'] ),
					self::word( $lite['api_keys_limit'] )
				),
				'current' => array(
					'headline' => array( $starter_keys ),
					'rest'     => self::rest( array( $starter_trig, self::calls( $starter['monthly_calls'] ), $realtime ) ),
				),
				'lite'    => array(
					'headline' => array( $lite_keys ),
					'rest'     => self::rest( array_merge( array( $all_trig, self::calls( $lite['monthly_calls'] ), $full ), $json ) ),
				),
			),

			'trigger' => array(
				'title'   => __( 'Use a different order status', 'anyapi' ),
				'lede'    => __( 'Lite reacts to the orders that need your attention — cancelled, refunded, failed and on-hold.', 'anyapi' ),
				'current' => array(
					'headline' => array( $starter_trig ),
					'rest'     => self::rest( array( $starter_keys, self::calls( $starter['monthly_calls'] ), $realtime ) ),
				),
				'lite'    => array(
					/* translators: %d: total number of triggers */
					'headline' => array( sprintf( __( 'All %d triggers', 'anyapi' ), $total_triggers ) ),
					'rest'     => self::rest( array_merge( array( $lite_keys, self::calls( $lite['monthly_calls'] ), $full ), $json ) ),
				),
			),

			'json_filter' => array(
				'title'   => __( 'Pick your own fields', 'anyapi' ),
				'lede'    => __( 'Basic sends the full order object. Advanced and Expert let you pick or rewrite the fields — both run on Lite.', 'anyapi' ),
				'current' => array(
					'headline' => array( __( 'Basic — full order sent', 'anyapi' ) ),
					'rest'     => self::rest( array( $starter_keys, $starter_trig, $realtime ) ),
				),
				'lite'    => array(
					'headline' => array( __( 'Advanced & Expert', 'anyapi' ) ),
					'rest'     => self::rest( array( $lite_keys, $all_trig, $full ) ),
				),
			),

			'email_destinations' => array(
				'title'   => __( 'Send to a second address', 'anyapi' ),
				'lede'    => sprintf(
					/* translators: %s: number of email destinations on Lite, spelled out */
					__( 'You already have an email integration running. Edit it to change the recipient, or move to Lite to send to %s.', 'anyapi' ),
					self::word( $lite['email_destinations'] )
				),
				'current' => array(
					'headline' => array( self::recipients( $starter['email_destinations'] ) ),
					'rest'     => self::rest( array( $starter_keys, $starter_trig, $realtime ) ),
				),
				'lite'    => array(
					'headline' => array( self::recipients( $lite['email_destinations'] ), __( 'Write your own message', 'anyapi' ) ),
					'rest'     => self::rest( array( $lite_keys, $all_trig, $full ) ),
				),
			),

			'sheets_destinations' => array(
				'title'   => __( 'Add a second spreadsheet', 'anyapi' ),
				'lede'    => sprintf(
					/* translators: %s: number of spreadsheet destinations on Lite, spelled out */
					__( 'Your plan logs orders to one spreadsheet, and it\'s already connected. Edit it, or move to Lite to run %s.', 'anyapi' ),
					self::word( $lite['sheets_destinations'] )
				),
				'current' => array(
					'headline' => array(
						sprintf(
							/* translators: %d: number of spreadsheets */
							_n( '%d spreadsheet', '%d spreadsheets', $starter['sheets_destinations'], 'anyapi' ),
							$starter['sheets_destinations']
						),
					),
					'rest'     => self::rest( array( $starter_keys, $starter_trig, $realtime ) ),
				),
				'lite'    => array(
					'headline' => array(
						sprintf(
							/* translators: %d: number of spreadsheets */
							_n( '%d spreadsheet', '%d spreadsheets', $lite['sheets_destinations'], 'anyapi' ),
							$lite['sheets_destinations']
						),
					),
					'rest'     => self::rest( array( $lite_keys, $all_trig, $full ) ),
				),
			),

			'slack_destinations' => array(
				'title'   => __( 'Add a second Slack channel', 'anyapi' ),
				'lede'    => sprintf(
					/* translators: 1: Slack channels on the free plan, e.g. "1 Slack channel"; 2: Slack channels on Lite, spelled out, e.g. "three channels" */
					__( 'The free plan includes %1$s. Edit your Slack integration, or move to Lite to post to %2$s.', 'anyapi' ),
					self::slackChannels( $starter['slack_destinations'] ),
					self::channelsWord( $lite['slack_destinations'] )
				),
				'current' => array(
					'headline' => array( self::slackChannels( $starter['slack_destinations'] ), self::recipients( $starter['email_destinations'] ) ),
					'rest'     => self::rest( array( $starter_keys, $starter_trig, $realtime ) ),
				),
				'lite'    => array(
					'headline' => array( self::slackChannels( $lite['slack_destinations'] ), self::recipients( $lite['email_destinations'] ), __( 'Write your own message', 'anyapi' ) ),
					'rest'     => self::rest( array( $lite_keys, $all_trig, $full ) ),
				),
			),
		);

		return array( 'cases' => $cases );
	}

	// ── Formatting helpers ───────────────────────────────────────────────

	private static function rest( array $parts ): string {
		$line = implode( ' · ', $parts );
		return mb_strtoupper( mb_substr( $line, 0, 1 ) ) . mb_substr( $line, 1 );
	}

	private static function keys( int $n ): string {
		if ( PHP_INT_MAX === $n ) {
			return __( 'Unlimited API keys', 'anyapi' );
		}
		/* translators: %d: number of API keys */
		return sprintf( _n( '%d API key', '%d API keys', $n, 'anyapi' ), $n );
	}

	private static function triggers( int $n ): string {
		/* translators: %d: number of triggers */
		return sprintf( _n( '%d trigger', '%d triggers', $n, 'anyapi' ), $n );
	}

	private static function recipients( int $n ): string {
		/* translators: %d: number of email recipients */
		return sprintf( _n( '%d recipient', '%d recipients', $n, 'anyapi' ), $n );
	}

	private static function slackChannels( int $n ): string {
		/* translators: %d: number of Slack channels */
		return sprintf( _n( '%d Slack channel', '%d Slack channels', $n, 'anyapi' ), $n );
	}

	private static function channelsWord( int $n ): string {
		/* translators: %s: number of channels, spelled out */
		return sprintf( _n( '%s channel', '%s channels', $n, 'anyapi' ), self::word( $n ) );
	}

	private static function calls( int $n ): string {
		if ( PHP_INT_MAX === $n ) {
			return __( 'unlimited calls', 'anyapi' );
		}
		/* translators: %s: formatted number of API calls per month */
		return sprintf( __( '%s calls/mo', 'anyapi' ), number_format_i18n( $n ) );
	}

	// Spell out small numbers for body copy; larger ones stay numeric.
	public static function word( int $n ): string {
		$words = array(
			1  => __( 'one', 'anyapi' ),
			2  => __( 'two', 'anyapi' ),
			3  => __( 'three', 'anyapi' ),
			4  => __( 'four', 'anyapi' ),
			5  => __( 'five', 'anyapi' ),
			6  => __( 'six', 'anyapi' ),
			7  => __( 'seven', 'anyapi' ),
			8  => __( 'eight', 'anyapi' ),
			9  => __( 'nine', 'anyapi' ),
			10 => __( 'ten', 'anyapi' ),
		);
		return $words[ $n ] ?? number_format_i18n( $n );
	}
}
