<?php
/**
 * Uninstall handler for HarisLab AI Moderation.
 *
 * Removes plugin options, transients, and custom log table.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'harislab_mod_settings' );
delete_option( 'harislab_api_key_encrypted' );
delete_option( 'harislab_api_key_hint' );
delete_option( 'harislab_mod_fallback_secret' );
delete_transient( 'harislab_mod_rate_limits' );

global $wpdb;
$table_name = $wpdb->prefix . 'harislab_moderation_logs';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$table_name}" );
