<?php
/**
 * SlackConnect.php
 *
 * Slack connection layer: starts the authorisation flow at AnyAPI remote,
 * claims the handoff code on return, and disconnects.
 * Remote requests run only after an explicit admin action.
 *
 * @package AnyApi
 */

namespace Anyapi\Controller;

if ( ! defined( 'ABSPATH' ) ) exit;

class SlackConnect {

  const REMOTE_BASE      = 'https://anyapiplugin.com/wp-json/anyapi/v1';
  const OPT_CONNECTION   = 'anyapi_slack_connection';
  const OPT_TOKEN        = 'anyapi_slack_token';
  const OPT_STATE        = 'anyapi_slack_state';
  const OPT_NOTICE       = 'anyapi_slack_notice';
  const STATE_TTL        = 1800;
  const NONCE_CONNECT    = 'anyapi_slack_connect';
  const NONCE_DISCONNECT = 'anyapi_slack_disconnect';
  const HTTP_TIMEOUT     = 20;
  const AUTH_TEST        = 'https://slack.com/api/auth.test';
  const AUTH_REVOKE      = 'https://slack.com/api/auth.revoke';
  const CONVERSATIONS    = 'https://slack.com/api/conversations.list';
  const OPT_CHANNEL      = 'anyapi_slack_default_channel';
  const TRANSIENT_LIST   = 'anyapi_slack_channels';
  const NONCE_REFRESH    = 'anyapi_slack_refresh_channels';
  const NONCE_CHANNEL    = 'anyapi_slack_save_channel';
  const CHANNEL_TTL      = 43200;
  const CHANNEL_PAGES    = 5;
  const CHANNEL_PAGE_LEN = 200;

  public function init(): void {
    add_action( 'admin_init', array( $this, 'handleAdminRequest' ) );
    add_action( 'wp_ajax_anyapi_slack_wizard_channels', array( $this, 'ajaxWizardChannels' ) );
  }

  // ── URL helpers ──────────────────────────────────────────────────────────

  public static function siteDomain(): string {
    $host = wp_parse_url( admin_url(), PHP_URL_HOST );
    return strtolower( rtrim( trim( (string) $host ), '.' ) );
  }

  public static function returnUrl(): string {
    return admin_url( 'admin.php?page=anyapi_settings' );
  }

  public static function isHttps(): bool {
    return 'https' === wp_parse_url( self::returnUrl(), PHP_URL_SCHEME );
  }

  // Local, nonced URL the button points at. Writes nothing.
  public static function connectActionUrl(): string {
    return wp_nonce_url(
      add_query_arg( 'anyapi_slack_action', 'connect', self::returnUrl() ),
      self::NONCE_CONNECT
    );
  }

  // Builds the remote URL for a nonce that the caller has already stored.
  private static function remoteConnectUrl( string $nonce, string $return_token ): string {
    return add_query_arg(
      array(
        'domain' => rawurlencode( self::siteDomain() ),
        'return' => rawurlencode( add_query_arg( 'anyapi_rt', $return_token, self::returnUrl() ) ),
        'state'  => rawurlencode( $nonce ),
      ),
      self::REMOTE_BASE . '/slack/connect'
    );
  }

  // ── Request dispatch ─────────────────────────────────────────────────────

  public function handleAdminRequest(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
      return;
    }

    // Guard: remote calls only follow an explicit admin action in the query string.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( isset( $_GET['anyapi_slack'] ) ) {
      $this->handleReturn();
      return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $action = isset( $_GET['anyapi_slack_action'] ) ? sanitize_text_field( wp_unslash( $_GET['anyapi_slack_action'] ) ) : '';
    if ( 'connect' === $action ) {
      $this->handleConnect();
    } elseif ( 'disconnect' === $action ) {
      $this->handleDisconnect();
    } elseif ( 'refresh_channels' === $action ) {
      $this->handleRefreshChannels();
    } elseif ( 'save_channel' === $action ) {
      $this->handleSaveChannel();
    }
  }

  // ── Connect ──────────────────────────────────────────────────────────────

  public function handleConnect(): void {
    check_admin_referer( self::NONCE_CONNECT );

    if ( ! self::isHttps() ) {
      $this->storeNotice( 'error', __( 'Your site must be served over HTTPS to connect Slack.', 'anyapi' ) );
      $this->finish( false );
    }

    $nonce        = bin2hex( random_bytes( 16 ) );
    $return_token = bin2hex( random_bytes( 16 ) );
    update_option(
      self::OPT_STATE,
      array(
        'nonce'        => $nonce,
        'domain'       => self::siteDomain(),
        'created'      => time(),
        'return_token' => $return_token,
      ),
      false
    );

    // The target host is the remote, so wp_safe_redirect() would reject it.
    wp_redirect( self::remoteConnectUrl( $nonce, $return_token ), 302 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
    exit;
  }

  // ── Return from authorisation ────────────────────────────────────────────

  public function handleReturn(): void {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $status = sanitize_text_field( wp_unslash( $_GET['anyapi_slack'] ?? '' ) );

    // A return is honoured only when it carries the token issued for the attempt in progress.
    $state = get_option( self::OPT_STATE );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $given = sanitize_text_field( wp_unslash( $_GET['anyapi_rt'] ?? '' ) );
    if (
      ! is_array( $state )
      || ! isset( $state['return_token'] )
      || ! is_string( $state['return_token'] )
      || '' === $state['return_token']
      || '' === $given
      || ! hash_equals( $state['return_token'], $given )
    ) {
      return;
    }

    if ( 'error' === $status ) {
      // phpcs:ignore WordPress.Security.NonceVerification.Recommended
      $reason  = sanitize_text_field( wp_unslash( $_GET['reason'] ?? '' ) );
      $message = 'access_denied' === $reason
        ? __( 'Slack access was not granted.', 'anyapi' )
        : __( 'Connecting to Slack did not complete. Please try again.', 'anyapi' );
      $this->storeNotice( 'error', $message );
      $this->finish( true );
    }

    if ( 'connected' !== $status ) {
      return;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $handoff = sanitize_text_field( wp_unslash( $_GET['handoff'] ?? '' ) );

    $stale = '' === $handoff
      || ! is_array( $state )
      || ! isset( $state['nonce'], $state['created'], $state['domain'] )
      || ( time() - (int) $state['created'] ) > self::STATE_TTL;

    if ( $stale ) {
      $this->storeNotice( 'error', __( 'The connection request expired. Please try again.', 'anyapi' ) );
      $this->finish( true );
    }

    if ( self::siteDomain() !== $state['domain'] ) {
      $this->storeNotice(
        'error',
        sprintf(
          /* translators: 1: the host currently in use, 2: the host the connection was started from. */
          __( 'This page is open at %1$s, but the connection was started at %2$s. Open the settings page at %2$s and connect again.', 'anyapi' ),
          self::siteDomain(),
          (string) $state['domain']
        )
      );
      $this->finish( true );
    }

    $response = $this->remotePost(
      '/slack/claim',
      array(
        'handoff' => $handoff,
        'domain'  => $state['domain'],
        'state'   => $state['nonce'],
      )
    );

    $body = self::decode( $response );

    // The broker's claim reports success by status code and body; the token and team id are the whole payload.
    $token   = isset( $body['token'] ) && is_string( $body['token'] ) ? $body['token'] : '';
    $teamId  = isset( $body['team_id'] ) && is_string( $body['team_id'] ) ? sanitize_text_field( $body['team_id'] ) : '';
    $claimed = 200 === self::statusOf( $response ) && ! empty( $body['success'] );

    if ( $claimed && ( '' === $token || '' === $teamId ) ) {
      $this->storeNotice( 'error', __( 'The connection response was not valid. Please try again.', 'anyapi' ) );
      $this->finish( true );
    }

    if ( $claimed ) {
      // The broker returns only the team id, and showing it would put an unreadable identifier on the card.
      // auth.test needs no scopes, so the name is fetched here instead of widening the consent screen.
      $teamName = '';
      $check    = self::slackCall( self::AUTH_TEST, $token );
      if ( $check['ok'] && isset( $check['data']['team'] ) && is_string( $check['data']['team'] ) ) {
        $teamName = sanitize_text_field( $check['data']['team'] );
      }
      // A failed lookup is tolerated: the connection has already succeeded and the name is display only.

      // A channel from another workspace is a stranger here. Records without a stored workspace are left alone on purpose:
      // they predate the field, and clearing unknowns would wipe working channels on a reconnect to the same workspace.
      // The status field is never touched; the pause is derived from the error and lifts once a channel is chosen.
      $integrations = get_option( OrderIntegrationHandler::OPTION_KEY, array() );
      $changed      = false;

      foreach ( is_array( $integrations ) ? $integrations : array() as $rid => $rec ) {
        if ( ! is_array( $rec ) || 'slack' !== ( $rec['destination_type'] ?? 'url' ) ) {
          continue;
        }
        $rec_team = (string) ( $rec['slack_channel_team'] ?? '' );
        if ( '' === $rec_team || $rec_team === $teamId ) {
          continue;
        }
        $integrations[ $rid ]['slack_channel_id']       = '';
        $integrations[ $rid ]['slack_channel_name']     = '';
        $integrations[ $rid ]['slack_channel_team']     = '';
        $integrations[ $rid ]['slack_channel_error']    = 'workspace_changed';
        $integrations[ $rid ]['slack_channel_error_at'] = current_time( 'mysql' );
        $changed = true;
      }

      if ( $changed ) {
        update_option( OrderIntegrationHandler::OPTION_KEY, $integrations );
      }

      // The bot token is stored as-is: it does not expire and needs no secret to use, so there is no connection secret.
      update_option(
        self::OPT_CONNECTION,
        array(
          'team_id'      => $teamId,
          'team_name'    => $teamName,
          'domain'       => $state['domain'],
          'connected_at' => gmdate( 'Y-m-d H:i:s' ),
        ),
        false
      );
      update_option( self::OPT_TOKEN, $token, false );

      // Fetched here because returning from consent is an explicit admin action and rendering the card is not,
      // so the picker is already filled on first view. A failure is tolerated: the connection has succeeded
      // and the card's empty-list line and refresh control cover it.
      $truncated = false;
      $this->refreshChannelCache( $token, $truncated );

      $this->storeNotice( 'success', __( 'Slack connected.', 'anyapi' ) );
      $this->finish( true );
    }

    $this->errorNotice( $response );
    $this->finish( true );
  }

  // ── Disconnect ───────────────────────────────────────────────────────────

  public function handleDisconnect(): void {
    check_admin_referer( self::NONCE_DISCONNECT );

    $token = (string) get_option( self::OPT_TOKEN, '' );

    if ( '' === $token ) {
      $this->clearConnection();
      $this->finish( false );
    }

    if ( self::revokeAndClear() ) {
      $this->storeNotice( 'success', __( 'Slack disconnected.', 'anyapi' ) );
    } else {
      $this->storeNotice(
        'error',
        __( 'Slack was disconnected here, but could not be reached to revoke access. You can remove AnyAPI from your Slack apps list.', 'anyapi' )
      );
    }

    $this->finish( false );
  }

  // Disconnecting and uninstalling do the same two things; uninstall has no object, so this is where both go.
  public static function revokeAndClear(): bool {
    $token = (string) get_option( self::OPT_TOKEN, '' );

    if ( '' === $token ) {
      self::clearLocalConnection();
      return true;
    }

    // There is no broker call here: the broker keeps nothing for a Slack connection, so only Slack is told.
    $result = self::slackCall( self::AUTH_REVOKE, $token );

    // Cleared whatever the revoke returned: a card still reading "connected" over a dead token is worse than
    // a key the user can see and remove themselves in their own Slack app list.
    self::clearLocalConnection();

    return (bool) $result['ok'];
  }

  // ── Default channel ──────────────────────────────────────────────────────

  // The requested scopes never ask the user for a channel, so after authorisation there is nowhere to post;
  // the default channel is what lets a one-click template have a destination.
  public function handleRefreshChannels(): void {
    check_admin_referer( self::NONCE_REFRESH );

    $token = (string) get_option( self::OPT_TOKEN, '' );
    if ( '' === $token ) {
      $this->finish( false );
    }

    delete_transient( self::TRANSIENT_LIST );
    $truncated = false;
    $channels  = $this->refreshChannelCache( $token, $truncated );

    if ( null === $channels ) {
      // A failed fetch leaves the connection alone: a rate limit is not a broken workspace.
      $this->storeNotice( 'error', __( 'The channel list could not be loaded. Please try again in a minute.', 'anyapi' ) );
      $this->finish( false );
    }

    $this->storeNotice(
      'success',
      sprintf(
        /* translators: %d: number of Slack channels found. */
        _n( '%d channel found.', '%d channels found.', count( $channels ), 'anyapi' ),
        count( $channels )
      )
    );
    $this->finish( false );
  }

  public function handleSaveChannel(): void {
    check_admin_referer( self::NONCE_CHANNEL );

    // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $id = isset( $_POST['anyapi_slack_channel'] ) ? sanitize_text_field( wp_unslash( $_POST['anyapi_slack_channel'] ) ) : '';

    // The name comes from the cached list, never from the request, so only a listed channel can be saved.
    foreach ( self::cachedChannels()['channels'] as $channel ) {
      if ( $channel['id'] === $id ) {
        // Both are kept: the id is what a message is posted to, the name is what the card can show
        // without printing a raw identifier.
        update_option(
          self::OPT_CHANNEL,
          array(
            'id'   => $channel['id'],
            'name' => $channel['name'],
          ),
          false
        );
        $this->storeNotice( 'success', __( 'Default channel saved.', 'anyapi' ) );
        $this->finish( false );
      }
    }

    $this->storeNotice( 'error', __( 'That channel is not in the list. Refresh the list and try again.', 'anyapi' ) );
    $this->finish( false );
  }

  // The wizard refreshes the list in place; the settings-page handler redirects and would discard a half-filled form.
  public function ajaxWizardChannels(): void {
    check_ajax_referer( OrderIntegrationHandler::NONCE_KEY, 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
      wp_send_json_error( array( 'message' => __( 'Permission denied.', 'anyapi' ) ), 403 );
    }

    $token = (string) get_option( self::OPT_TOKEN, '' );
    if ( '' === $token ) {
      wp_send_json_error( array( 'message' => __( 'Slack is not connected.', 'anyapi' ) ) );
    }

    delete_transient( self::TRANSIENT_LIST );
    $truncated = false;
    $channels  = $this->refreshChannelCache( $token, $truncated );

    if ( null === $channels ) {
      wp_send_json_error( array( 'message'=> __( 'The channel list could not be loaded. Please try again in a minute.', 'anyapi' ) ) );
    }

    wp_send_json_success( array( 'channels' => $channels, 'truncated' => $truncated ) );
  }

  // Fetches the list and caches it. Returns null on failure; an empty list is returned but not cached.
  private function refreshChannelCache( string $token, bool &$truncated ): ?array {
    $channels = $this->fetchChannels( $token, $truncated );

    if ( ! is_array( $channels ) ) {
      return null;
    }

    // Long cache: the endpoint allows about twenty calls a minute while channel lists change over days.
    // The refresh button covers someone who just created a channel; a failed fetch is never stored,
    // and an empty list is not worth keeping, so the next open asks again.
    if ( array() !== $channels ) {
      set_transient(
        self::TRANSIENT_LIST,
        array(
          'channels'  => $channels,
          'truncated' => $truncated,
        ),
        self::CHANNEL_TTL
      );
    }

    return $channels;
  }

  // Returns a list of array( 'id' => ..., 'name' => ... ), empty when the workspace has no public channels.
  // Returns null on any failure, and touches no option.
  private function fetchChannels( string $token, bool &$truncated ): ?array {
    $truncated = false;
    $channels  = array();
    $cursor    = '';

    for ( $page = 1; $page <= self::CHANNEL_PAGES; $page++ ) {
      $args = array(
        // Private channels need a scope the connection does not hold, and the bot would need inviting to each.
        'types'            => 'public_channel',
        // The API keeps archived channels by default, and each would be a send that fails later.
        'exclude_archived' => 'true',
        'limit'            => self::CHANNEL_PAGE_LEN,
      );
      if ( '' !== $cursor ) {
        $args['cursor'] = $cursor;
      }

      $result = self::slackCall( self::CONVERSATIONS, $token, $args );
      if ( ! $result['ok'] || ! isset( $result['data']['channels'] ) || ! is_array( $result['data']['channels'] ) ) {
        return null;
      }

      foreach ( $result['data']['channels'] as $channel ) {
        if ( is_array( $channel ) && ! empty( $channel['id'] ) && ! empty( $channel['name'] ) ) {
          $channels[] = array(
            'id'   => sanitize_text_field( (string) $channel['id'] ),
            'name' => sanitize_text_field( (string) $channel['name'] ),
          );
        }
      }

      $next   = $result['data']['response_metadata']['next_cursor'] ?? '';
      $cursor = is_string( $next ) ? $next : '';
      if ( '' === $cursor ) {
        return $channels;
      }
    }

    // Past the page cap a dropdown stops being the right tool; the answer there is search, not more fetching.
    $truncated = true;
    return $channels;
  }

  // Reads the cache only; the settings page never calls Slack on its own.
  public static function cachedChannels(): array {
    $cache = get_transient( self::TRANSIENT_LIST );
    if ( ! is_array( $cache ) || empty( $cache['channels'] ) || ! is_array( $cache['channels'] ) ) {
      return array( 'channels' => array(), 'truncated' => false );
    }
    return array(
      'channels'  => $cache['channels'],
      'truncated' => ! empty( $cache['truncated'] ),
    );
  }

  public static function defaultChannel(): array {
    $channel = get_option( self::OPT_CHANNEL );
    if ( is_array( $channel ) && ! empty( $channel['id'] ) && ! empty( $channel['name'] ) ) {
      return array( 'id' => (string) $channel['id'], 'name' => (string) $channel['name'] );
    }
    return array( 'id' => '', 'name' => '' );
  }

  // ── Notices ──────────────────────────────────────────────────────────────

  public function errorNotice( $response ): void {
    $code = self::statusOf( $response );
    $body = self::decode( $response );
    $err  = isset( $body['code'] ) ? (string) $body['code'] : '';
    $msg  = isset( $body['message'] ) ? (string) $body['message'] : '';

    if ( is_wp_error( $response ) || $code >= 500 ) {
      $message = __( 'Could not reach AnyAPI remote. Please try again.', 'anyapi' );
    } elseif ( 404 === $code && 'not_found' === $err ) {
      $message = __( 'The connection request is no longer valid. Please connect again.', 'anyapi' );
    } elseif ( 403 === $code && 'forbidden' === $err && 'Domain or nonce mismatch.' === $msg ) {
      $message = __( 'The connection could not be verified. Please connect again.', 'anyapi' );
    } elseif ( 403 === $code && 'forbidden' === $err ) {
      $message = __( 'The request was refused.', 'anyapi' );
    } elseif ( 429 === $code ) {
      $message = __( 'Too many requests. Please wait a few minutes and try again.', 'anyapi' );
    } else {
      $message = __( 'Connecting to Slack did not complete. Please try again.', 'anyapi' );
    }

    $this->storeNotice( 'error', $message );
  }

  public function storeNotice( string $type, string $message ): void {
    update_option(
      self::OPT_NOTICE,
      array(
        'type'    => $type,
        'message' => $message,
      ),
      false
    );
  }

  // ── Internals ────────────────────────────────────────────────────────────

  private function remotePost( string $path, array $body ) {
    return wp_remote_post(
      self::REMOTE_BASE . $path,
      array(
        'timeout' => self::HTTP_TIMEOUT,
        'headers' => array(
          'user-agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url(),
        ),
        'body'    => $body,
      )
    );
  }

  // Calls a Slack Web API method with the bot token. Returns array( 'ok' => bool, 'data' => array ); the token never leaves.
  private static function slackCall( string $url, string $token, array $args = array() ): array {
    $response = wp_remote_post(
      $url,
      array(
        'timeout' => self::HTTP_TIMEOUT,
        'headers' => array( 'Authorization' => 'Bearer ' . $token ),
        'body'    => $args,
      )
    );

    if ( is_wp_error( $response ) ) {
      return array( 'ok' => false, 'data' => array() );
    }

    // Slack reports failure in the body, so the status code proves nothing; only ok === true is success.
    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    $data = is_array( $data ) ? $data : array();

    return array(
      'ok'   => true === ( $data['ok'] ?? false ),
      'data' => $data,
    );
  }

  private static function statusOf( $response ): int {
    return is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
  }

  private static function decode( $response ): array {
    if ( is_wp_error( $response ) ) {
      return array();
    }
    $data = json_decode( wp_remote_retrieve_body( $response ), true );
    return is_array( $data ) ? $data : array();
  }

  private function clearConnection(): void {
    self::clearLocalConnection();
  }

  // The token is already rejected by Slack, so there is nothing to revoke: this clears the local side only.
  public static function invalidateConnection( string $error ): void {
    self::clearLocalConnection();

    update_option(
      self::OPT_NOTICE,
      array(
        'type'    => 'error',
        'message' => __( 'Your Slack workspace is no longer connected. Please reconnect Slack.', 'anyapi' ),
      ),
      false
    );
  }

  private static function clearLocalConnection(): void {
    delete_option( self::OPT_CONNECTION );
    delete_option( self::OPT_TOKEN );
    // A channel id means something only inside the workspace that issued it; keeping it would let a later
    // connection to another workspace inherit a destination that does not exist there.
    delete_option( self::OPT_CHANNEL );
    delete_transient( self::TRANSIENT_LIST );
  }

  // Redirect to a clean URL so the handoff code leaves the address bar and history.
  private function finish( bool $clear_state ): void {
    if ( $clear_state ) {
      delete_option( self::OPT_STATE );
    }
    wp_safe_redirect( self::returnUrl() . '#anyapi-slack-connection' );
    exit;
  }

  // ── Status accessor ──────────────────────────────────────────────────────

  public static function status(): array {
    $connection = get_option( self::OPT_CONNECTION );
    $connected  = is_array( $connection ) && ! empty( $connection['team_id'] ) && ! empty( get_option( self::OPT_TOKEN ) );

    return array(
      'connected' => $connected,
      'team_id'   => $connected ? (string) $connection['team_id'] : '',
      'team_name' => $connected && isset( $connection['team_name'] ) ? (string) $connection['team_name'] : '',
      'domain'    => $connected && isset( $connection['domain'] ) ? (string) $connection['domain'] : '',
    );
  }

  // ── Settings card ────────────────────────────────────────────────────────

  public static function renderCard(): void {
    $notice     = get_option( self::OPT_NOTICE );
    $status     = self::status();
    $connection = get_option( self::OPT_CONNECTION );
    ?>
      <div class="st-card anyapi-connect-card" id="anyapi-slack-connection">
        <div class="st-card__header">
          <h3 class="st-card__title"><?php esc_html_e( 'Slack connection', 'anyapi' ); ?></h3>
        </div>
        <div class="st-card__body">
          <?php
          if ( is_array( $notice ) && ! empty( $notice['message'] ) ) {
            $type = 'success' === ( $notice['type'] ?? '' ) ? 'success' : 'error';
            ?>
            <p class="st-setting-row__desc anyapi-connect-notice anyapi-connect-notice--<?php echo esc_attr( $type ); ?>">
              <?php echo esc_html( $notice['message'] ); ?>
            </p>
            <?php
            delete_option( self::OPT_NOTICE );
          }

          if ( $status['connected'] ) {
            $date           = is_array( $connection ) && ! empty( $connection['connected_at'] ) ? $connection['connected_at'] : '';
            $disconnect_url = wp_nonce_url(
              add_query_arg( 'anyapi_slack_action', 'disconnect', self::returnUrl() ),
              self::NONCE_DISCONNECT
            );
            // The name lookup can fail at connect time, and the card must never show an empty space in its place.
            $workspace = '' !== $status['team_name'] ? $status['team_name'] : $status['team_id'];
            ?>
            <p class="st-setting-row__desc">
              <strong class="anyapi-slack-account">
                <?php
                /* translators: %s: the Slack workspace name. */
                echo esc_html( sprintf( __( 'Connected to %s', 'anyapi' ), $workspace ) );
                ?>
              </strong>
              <?php if ( '' !== $date ) : ?>
                <br>
                <?php
                // Stored as UTC; wp_date() converts to the site timezone and format.
                $date_local = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $date . ' UTC' ) );
                /* translators: %s: connection date and time in the site's timezone. */
                echo esc_html( sprintf( __( 'since %s', 'anyapi' ), $date_local ) );
                ?>
              <?php endif; ?>
            </p>
            <?php
            $default = self::defaultChannel();
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $changing = isset( $_GET['anyapi_slack_change'] );

            if ( '' !== $default['id'] && ! $changing ) {
              ?>
              <p class="st-setting-row__desc">
                <?php
                /* translators: %s: the default Slack channel name. */
                echo esc_html( sprintf( __( 'Default channel: #%s', 'anyapi' ), $default['name'] ) );
                ?>
                <a href="<?php echo esc_url( add_query_arg( 'anyapi_slack_change', '1', self::returnUrl() ) . '#anyapi-slack-connection' ); ?>">
                  <?php esc_html_e( 'Change', 'anyapi' ); ?>
                </a>
              </p>
              <?php
            } else {
              $cache       = self::cachedChannels();
              $refresh_url = wp_nonce_url(
                add_query_arg( 'anyapi_slack_action', 'refresh_channels', self::returnUrl() ),
                self::NONCE_REFRESH
              );
              ?>
              <p class="st-setting-row__desc">
                <strong><?php esc_html_e( 'One more thing — pick a default channel', 'anyapi' ); ?></strong><br>
                <?php esc_html_e( 'AnyAPI uses this channel for one-click templates. You can still choose a different channel for each integration.', 'anyapi' ); ?>
              </p>
              <?php if ( array() === $cache['channels'] ) : ?>
                <p class="st-setting-row__desc">
                  <?php esc_html_e( 'The channel list could not be loaded. Refresh to try again.', 'anyapi' ); ?>
                </p>
              <?php else : ?>
                <form method="post" action="<?php echo esc_url( add_query_arg( 'anyapi_slack_action', 'save_channel', self::returnUrl() ) ); ?>">
                  <?php wp_nonce_field( self::NONCE_CHANNEL ); ?>
                  <?php // Empty first option so an unsaved default never looks chosen; required blocks saving it. ?>
                  <select name="anyapi_slack_channel" required>
                    <option value=""><?php esc_html_e( 'Choose a channel…', 'anyapi' ); ?></option>
                    <?php foreach ( $cache['channels'] as $channel ) : ?>
                      <option value="<?php echo esc_attr( $channel['id'] ); ?>" <?php selected( $default['id'], $channel['id'] ); ?>>
                        <?php echo esc_html( '#' . $channel['name'] ); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <button type="submit" class="st-btn st-btn--primary st-btn--sm">
                    <?php esc_html_e( 'Save', 'anyapi' ); ?>
                  </button>
                </form>
                <?php if ( $cache['truncated'] ) : ?>
                  <p class="st-setting-row__desc"><small>
                    <?php esc_html_e( 'This workspace has more channels than can be listed here, so the list is truncated.', 'anyapi' ); ?>
                  </small></p>
                <?php endif; ?>
              <?php endif; ?>
              <a href="<?php echo esc_url( $refresh_url ); ?>" class="st-btn st-btn--secondary st-btn--sm">
                <?php esc_html_e( 'Refresh channels', 'anyapi' ); ?>
              </a>
              <?php
            }
            ?>
            <a href="<?php echo esc_url( $disconnect_url ); ?>" class="st-btn st-btn--secondary st-btn--sm">
              <?php esc_html_e( 'Disconnect', 'anyapi' ); ?>
            </a>
            <?php
          } elseif ( self::isHttps() ) {
            ?>
            <p class="st-setting-row__desc">
              <?php esc_html_e( 'Send order updates to Slack. Connect your Slack workspace to start.', 'anyapi' ); ?>
            </p>
            <a href="<?php echo esc_url( self::connectActionUrl() ); ?>" class="st-btn st-btn--primary st-btn--sm">
              <?php esc_html_e( 'Connect Slack', 'anyapi' ); ?>
            </a>
            <?php
          } else {
            ?>
            <p class="st-setting-row__desc">
              <?php esc_html_e( 'Your site must be served over HTTPS to connect Slack.', 'anyapi' ); ?>
            </p>
            <?php
          }
          ?>
        </div>
      </div>
    <?php
  }
}
