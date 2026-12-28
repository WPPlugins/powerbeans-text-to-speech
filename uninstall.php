<?php
/**
 * Removes the plugin's data when it is deleted from the Plugins screen.
 *
 * @package Powerbeans
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'powerbeans_connection' );
delete_option( 'powerbeans_push_key' );
delete_option( 'powerbeans_player' );
delete_option( 'powerbeans_backfill' );
delete_option( 'powerbeans_auto_create' );
delete_option( 'powerbeans_auto_regenerate' );
delete_option( 'powerbeans_audio_count' );
delete_transient( 'powerbeans_account' );
delete_metadata( 'user', 0, 'powerbeans_review_dismissed', '', true );
delete_post_meta_by_key( '_powerbeans_sync' );
delete_post_meta_by_key( '_powerbeans_sync_attempts' );
wp_unschedule_hook( 'powerbeans_sync_post' );
wp_unschedule_hook( 'powerbeans_backfill' );
