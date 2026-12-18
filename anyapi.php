<?php
/**
 *
 * @package           AnyApi
 * @author            JC
 * @license           GPL-2.0-or-later
 * 
 * Plugin Name:       AnyAPI
 * Plugin URI:        https://www.anyapiplugin.com
 * Description:       No-Code WooCommerce REST API Integration. Connect Orders to any APIs with Automations, JSON Filter, API logs, and Easy Setup in Minutes.
 * Version:           2.1.0
 * Author:            JC
 * Author URI:        https://www.anyapiplugin.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       anyapi
 * Requires PHP:      8.0
 *
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'add_action' ) ) { exit; }

define( 'ANYAPI_RELEASE_DATE', '2026-12-18' );
define( 'ANYAPI_VERSION', '2.1.0' );
define( 'ANYAPI_ASSETS', '2.0.73' );

if ( file_exists( dirname( __FILE__ ) . '/vendor/autoload.php' ) ) {
  require_once dirname( __FILE__ ) . '/vendor/autoload.php';
}

if ( ! function_exists( 'anyapi_utm_url' ) ) {
  // Append Starter UTM params to an anyapiplugin.com URL.
  // Base is trailing-slashed because the marketing site's rewrite rules loop on slash-less paths.
  function anyapi_utm_url( string $base, string $medium, string $campaign ): string {
    return add_query_arg( array(
      'utm_source'   => 'starter',
      'utm_medium'   => $medium,
      'utm_campaign' => $campaign,
    ), trailingslashit( $base ) );
  }
}

function anyapi_activate() {
  Anyapi\Admin::activate();
}
register_activation_hook( __FILE__, 'anyapi_activate' );
function anyapi_deactivate() {
  Anyapi\Admin::deactivate();
}
register_deactivation_hook( __FILE__, 'anyapi_deactivate' );

if ( class_exists( 'Anyapi\\Admin' ) ) {
  // Must run after plugins_loaded so WooCommerce hooks are available.
  add_action( 'plugins_loaded', array( 'Anyapi\\Admin', 'registerServices' ) );
}