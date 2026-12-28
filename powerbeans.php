<?php
/**
 * Plugin Name:       Powerbeans – Text to Speech Audio Player for Publishers
 * Description:       Text to speech for news sites. Add AI audio to your posts with a player. Reach people who'd rather listen, boost engagement, and earn new ad revenue.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Powerbeans
 * Author URI:        https://powerbeans.ai
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       powerbeans-text-to-speech
 *
 * @package Powerbeans
 */

defined( 'ABSPATH' ) || exit;

define( 'POWERBEANS_VERSION', '0.1.0' );
define( 'POWERBEANS_FILE', __FILE__ );

/*
 * The dashboard that runs the connect flow. Override in wp-config.php to test
 * against a local dashboard, e.g. define( 'POWERBEANS_DASHBOARD_URL', 'http://localhost:3005' );
 * The engine and CDN hosts are not set here: the dashboard returns them when
 * the site connects.
 */
if ( ! defined( 'POWERBEANS_DASHBOARD_URL' ) ) {
	define( 'POWERBEANS_DASHBOARD_URL', 'https://dashboard.powerbeans.ai' );
}

require_once __DIR__ . '/includes/class-powerbeans-connection.php';
require_once __DIR__ . '/includes/class-powerbeans-api.php';
require_once __DIR__ . '/includes/class-powerbeans-connect.php';
require_once __DIR__ . '/includes/class-powerbeans-account.php';
require_once __DIR__ . '/includes/class-powerbeans-settings.php';
require_once __DIR__ . '/includes/class-powerbeans-sync.php';
require_once __DIR__ . '/includes/class-powerbeans-player.php';
require_once __DIR__ . '/includes/class-powerbeans-posts-list.php';
require_once __DIR__ . '/includes/class-powerbeans-backfill.php';
require_once __DIR__ . '/includes/class-powerbeans-editor.php';

Powerbeans_Connect::init();
Powerbeans_Settings::init();
Powerbeans_Sync::init();
Powerbeans_Player::init();
Powerbeans_Posts_List::init();
Powerbeans_Backfill::init();
Powerbeans_Editor::init();
