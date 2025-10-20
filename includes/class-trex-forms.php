<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Core plugin class for Trex Forms.
 * Sets up DB tables and loads admin/public components.
 */
class Trex_Forms {
    public static $instance = null;
    public static $forms_table;
    public static $entries_table;

    /**
     * Singleton instance.
     */
    public static function get_instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor.
     */
    private function __construct() {
        global $wpdb;

        self::$forms_table   = $wpdb->prefix . 'trex_forms';
        self::$entries_table = $wpdb->prefix . 'trex_form_entries';

        // Admin only in dashboard
        if ( is_admin() ) {
            new Trex_Forms_Admin();
        }

        // Always load public (shortcode registered inside Trex_Forms_Public)
        new Trex_Forms_Public();

        // ❌ DO NOT register shortcode here anymore (prevents calling non-static method statically)
        // add_shortcode( 'trex_forms', array( 'Trex_Forms_Public', 'shortcode_handler' ) );
    }

    /**
     * Activation hook: create database tables.
     */
    public static function activate() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $forms_table = $wpdb->prefix . 'trex_forms';
        $forms_sql = "CREATE TABLE $forms_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(190) NOT NULL,
            fields LONGTEXT NOT NULL,
            settings LONGTEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id)
        ) $charset_collate;";

        $entries_table = $wpdb->prefix . 'trex_form_entries';
        $entries_sql = "CREATE TABLE $entries_table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            form_id BIGINT UNSIGNED NOT NULL,
            submitted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            fields LONGTEXT NOT NULL,
            PRIMARY KEY  (id),
            KEY form_id (form_id)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $forms_sql );
        dbDelta( $entries_sql );
    }

    /**
     * Deactivation hook.
     */
    public static function deactivate() {
        // Keep data; uninstall.php handles deletion.
    }
}