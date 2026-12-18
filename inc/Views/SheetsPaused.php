<?php
/**
 * SheetsPaused.php
 *
 * Over-limit integrations per destination type: list copy and the resume notice state.
 *
 * @package AnyApi
 */

namespace Anyapi\Views;

use Anyapi\Controller\OrderIntegrationHandler;

if ( ! defined( 'ABSPATH' ) ) exit;

class SheetsPaused {

	// Display state only: paused ids last shown, keyed by destination type. The firing path never reads it.
	const SEEN_OPTION = 'anyapi_sheets_paused_seen';

	// ── State ────────────────────────────────────────────────────────────

	// Current over-limit ids and list copy; no side effects.
	public static function state(): array {
		$ids     = array();
		$types   = array();
		$copy    = array();
		$notices = array();
		$link    = array();
		$reasons = array();

		foreach ( OrderIntegrationHandler::limitedTypes() as $type ) {
			$roster = OrderIntegrationHandler::destinationRoster( $type );
			if ( empty( $roster['over'] ) ) {
				continue;
			}
			foreach ( $roster['over'] as $id ) {
				$ids[]        = $id;
				$types[ $id ] = $type;
			}
			$copy[ $type ]    = self::typeCopy( $type, $roster );
			$notices[ $type ] = $copy[ $type ]['notice'];
		}

		// Precedence per id: no connection beats a channel error, and either beats the quota copy,
		// because these say the destination itself cannot be reached.
		$connected    = \Anyapi\Controller\SlackConnect::status()['connected'];
		$disconnected = 0;
		$records      = get_option( OrderIntegrationHandler::OPTION_KEY, array() );

		foreach ( is_array( $records ) ? $records : array() as $rid => $rec ) {
			if ( ! is_array( $rec ) || 'slack' !== ( $rec['destination_type'] ?? 'url' ) ) {
				continue;
			}
			$id = (int) ( $rec['id'] ?? $rid );

			if ( ! $connected && '' !== (string) ( $rec['slack_channel_id'] ?? '' ) ) {
				$reasons[ $id ] = array(
					'badge'    => __( '⏸ Paused — Slack not connected', 'anyapi' ),
					'why_body' => __( 'Your Slack workspace is no longer connected, so this integration has nothing to post to.', 'anyapi' ),
					'run_body' => __( 'Reconnect Slack in Settings and this integration resumes automatically — its channel is remembered.', 'anyapi' ),
				);
				$disconnected++;
			} elseif ( 'workspace_changed' === (string) ( $rec['slack_channel_error'] ?? '' ) ) {
				$reasons[ $id ] = array(
					'badge'    => __( '⏸ Paused — channel not in this workspace', 'anyapi' ),
					'why_body' => __( 'This integration posted to a channel in a different Slack workspace, and this site is now connected to another one.', 'anyapi' ),
					'run_body' => __( 'Edit this integration and choose a channel in the connected workspace to resume.', 'anyapi' ),
				);
			} elseif ( '' !== (string) ( $rec['slack_channel_error'] ?? '' ) ) {
				$reasons[ $id ] = array(
					'badge'    => __( '⏸ Paused — channel unavailable', 'anyapi' ),
					'why_body' => __( 'Slack could not post to this channel. It may have been archived or deleted.', 'anyapi' ),
					'run_body' => __( 'Edit this integration and choose another channel to resume.', 'anyapi' ),
				);
			} else {
				continue;
			}

			if ( ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
			$types[ $id ] = 'slack';
		}

		if ( $disconnected > 0 ) {
			$notices['slack_connection'] = sprintf(
				/* translators: %d: number of Slack integrations that are not posting */
				_n(
					'Slack is no longer connected, so %d Slack integration is not posting.',
					'Slack is no longer connected, so %d Slack integrations are not posting.',
					$disconnected,
					'anyapi'
				),
				$disconnected
			);
		}

		if ( ! empty( $ids ) ) {
			$limits = \Anyapi\PlanHelper::currentLimits();
			$link   = array(
				'badge'      => __( '⏸ Paused — over your plan\'s limit', 'anyapi' ),
				'why_title'  => __( 'Why this isn\'t running', 'anyapi' ),
				'run_title'  => __( 'To run this one instead', 'anyapi' ),
				'link_label' => __( 'See plans →', 'anyapi' ),
				'link_url'   => $limits['upgrade_url'],
			);
		}

		return array(
			'ids'     => $ids,
			'types'   => $types,
			'copy'    => array_merge( $link, array( 'type' => $copy ) ),
			'notices' => $notices,
			'reasons' => $reasons,
			'resumed' => array(),
		);
	}

	// Same as state(), plus the resume notices; stores the current ids when the set changed.
	public static function refresh(): array {
		$state        = self::state();
		$integrations = get_option( OrderIntegrationHandler::OPTION_KEY, array() );
		$seen         = self::readSeen();

		$current = array();
		foreach ( OrderIntegrationHandler::limitedTypes() as $type ) {
			$current[ $type ] = OrderIntegrationHandler::destinationRoster( $type )['over'];
		}

		foreach ( $current as $type => $over ) {
			$resumed = 0;
			foreach ( array_diff( $seen[ $type ] ?? array(), $over ) as $id ) {
				$record = $integrations[ $id ] ?? null;
				// A deleted, other-type or user-paused integration did not resume.
				if ( is_array( $record )
					&& $type === ( $record['destination_type'] ?? 'url' )
					&& 'active' === ( $record['status'] ?? 'active' ) ) {
					$resumed++;
				}
			}
			if ( $resumed > 0 ) {
				$state['resumed'][ $type ] = self::resumedText( $type, $resumed );
			}
		}

		if ( $seen !== $current ) {
			update_option( self::SEEN_OPTION, $current, false );
		}

		return $state;
	}

	// Stored paused ids per type; a legacy flat list is read as the spreadsheet ids.
	private static function readSeen(): array {
		$raw = get_option( self::SEEN_OPTION, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		if ( $raw === array_values( $raw ) ) {
			$raw = array( 'sheets' => $raw );
		}

		$seen = array();
		foreach ( OrderIntegrationHandler::limitedTypes() as $type ) {
			$list          = $raw[ $type ] ?? array();
			$seen[ $type ] = is_array( $list ) ? array_map( 'intval', array_values( $list ) ) : array();
		}
		return $seen;
	}

	// ── Copy ─────────────────────────────────────────────────────────────

	// Destination noun by type, plural by count; an unknown type falls back to the spreadsheet noun.
	private static function thing( string $type, int $n ): string {
		switch ( $type ) {
			case 'email':
				return _n( 'email integration', 'email integrations', $n, 'anyapi' );
			case 'slack':
				return _n( 'Slack integration', 'Slack integrations', $n, 'anyapi' );
			case 'sheets':
			default:
				return _n( 'spreadsheet integration', 'spreadsheet integrations', $n, 'anyapi' );
		}
	}

	private static function resumedText( string $type, int $n ): string {
		return sprintf(
			/* translators: 1: number of integrations that resumed, 2: "email integration(s)", "spreadsheet integration(s)" or "Slack integration(s)" */
			_n( '%1$d %2$s has resumed.', '%1$d %2$s have resumed.', $n, 'anyapi' ),
			$n,
			self::thing( $type, $n )
		);
	}

	private static function typeCopy( string $type, array $roster ): array {
		$limits  = \Anyapi\PlanDefaults::limits();
		$allowed = (int) $limits[ $type . '_destinations' ];
		$paused  = count( $roster['over'] );
		$total   = $allowed + $paused;

		$allowed_word = UpgradeModal::word( $allowed );
		$total_word   = UpgradeModal::word( $total );
		$paused_word  = UpgradeModal::word( $paused );

		$plan_line = sprintf(
			/* translators: 1: integrations the plan includes, 2: integrations on this site, both spelled out; 3: "email integration(s)", "spreadsheet integration(s)" or "Slack integration(s)" */
			__( 'Your plan includes %1$s %3$s and this site has %2$s.', 'anyapi' ),
			$allowed_word,
			$total_word,
			self::thing( $type, $allowed )
		);

		if ( 1 === $allowed ) {
			$records = get_option( OrderIntegrationHandler::OPTION_KEY, array() );
			$run_id  = $roster['running'][0] ?? 0;
			$name    = (string) ( $records[ $run_id ]['name'] ?? '' );
			if ( '' === $name ) {
				$name = 'Integration #' . $run_id;
			}
			$survivor = sprintf(
				/* translators: %s: name of the integration that is still running */
				__( '"%s" is the one still running;', 'anyapi' ),
				$name
			);
		} else {
			$survivor = sprintf(
				/* translators: %s: number of integrations still running, spelled out */
				__( 'The %s oldest are running;', 'anyapi' ),
				$allowed_word
			);
		}

		$paused_line = sprintf(
			/* translators: %s: number of paused integrations, spelled out */
			_n(
				'the newest %s is paused. Nothing has been deleted — it resumes automatically if you move back to Lite.',
				'the %s newest are paused. Nothing has been deleted — they resume automatically if you move back to Lite.',
				$paused,
				'anyapi'
			),
			$paused_word
		);

		$notice = sprintf(
			/* translators: 1: number of paused integrations, 2: "email integration(s)", "spreadsheet integration(s)" or "Slack integration(s)", 3: integrations the plan includes (spelled out), 4: integrations on this site (spelled out) */
			_n(
				'%1$d %2$s is paused. Your plan includes %3$s, and this site has %4$s. Nothing has been deleted — it resumes if you move back to Lite.',
				'%1$d %2$s are paused. Your plan includes %3$s, and this site has %4$s. Nothing has been deleted — they resume if you move back to Lite.',
				$paused,
				'anyapi'
			),
			$paused,
			self::thing( $type, $paused ),
			$allowed_word,
			$total_word
		);

		return array(
			'why_body' => $plan_line . ' ' . $survivor . ' ' . $paused_line,
			'run_body' => sprintf(
				/* translators: %s: "email integration", "spreadsheet integration" or "Slack integration" */
				__( 'Pause or delete another %s, and this one starts again on the next order.', 'anyapi' ),
				self::thing( $type, 1 )
			),
			'notice'   => $notice,
		);
	}
}
