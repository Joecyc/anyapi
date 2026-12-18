<?php
/**
 * Trigger uninstall
 * 
 * @package AnyApi
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
  die;
}

// Only Slack data is removed; other options and the log table stay, as erasing them is a product decision.
// Multisite is not covered: this runs once for the network, and the plugin has no multisite handling.
// The plugin is not loaded during uninstall, so the class file is required directly.
require_once __DIR__ . '/inc/Controller/SlackConnect.php';

if ( class_exists( '\Anyapi\Controller\SlackConnect' ) ) {
  \Anyapi\Controller\SlackConnect::revokeAndClear();

  // Leftovers of a flow in progress and a message nobody will read.
  delete_option( \Anyapi\Controller\SlackConnect::OPT_STATE );
  delete_option( \Anyapi\Controller\SlackConnect::OPT_NOTICE );
}