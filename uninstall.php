<?php
/**
 * Uninstall script for Trex Forms.
 * This will run when the plugin is deleted.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}
global $wpdb;
$forms_table   = $wpdb->prefix . 'trex_forms';
$entries_table = $wpdb->prefix . 'trex_form_entries';
// Delete custom tables
$wpdb->query( "DROP TABLE IF EXISTS $forms_table" );
$wpdb->query( "DROP TABLE IF EXISTS $entries_table" );
// Optionally, delete options or other stored data if any (none in this plugin).