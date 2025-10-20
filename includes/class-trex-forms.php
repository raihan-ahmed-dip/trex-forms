<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Core plugin class for Trex Forms.
 * Sets up the plugin's functionality, including defining database tables and coordinating admin/public classes.
 */
class Trex_Forms {
    public static $instance = null;
    public static $forms_table;
    public static $entries_table;

    /**
     * Singleton instance retriever.
     */
    public static function get_instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor: initialize properties and hooks.
     */
    private function __construct() {
        global $wpdb;
        // Define custom table names using WordPress table prefix
        self::$forms_table   = $wpdb->prefix . 'trex_forms';
        self::$entries_table = $wpdb->prefix . 'trex_form_entries';

        // Initialize admin and public functionality
        if ( is_admin() ) {
            // Only load admin functionality in admin dashboard
            new Trex_Forms_Admin();
        }
        // Always load public functionality (shortcodes, etc.)
        new Trex_Forms_Public();

        // Register shortcode(s)
        add_shortcode( 'trex_forms', array( 'Trex_Forms_Public', 'shortcode_handler' ) );
    }

    /**
     * Activation hook: create database tables for forms and entries.
     */
    public static function activate() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // Prepare SQL for forms table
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

        // Prepare SQL for entries table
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
     * Deactivation hook: Currently no action needed (data is preserved for future reactivations).
     */
    public static function deactivate() {
        // On deactivation, we do not delete data or tables (that is handled on uninstall if needed).
        // We could flush rewrite rules here if we had custom rewrite, but not applicable.
    }
}