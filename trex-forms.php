<?php
/**
 * Plugin Name: Trex Forms
 * Plugin URI: https://example.com/trex-forms
 * Description: A custom form builder plugin for WordPress that allows administrators to create forms with text, email, phone, checkbox, radio, select (searchable), file upload, consent, and captcha fields.
 * Version: 1.0.0
 * Author: Raihan Ahmed Dip
 * Author URI: https://example.com
 * Text Domain: trex-forms
 * Domain Path: /languages
 * License: GPLv2 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly to prevent direct file access.
}

// Define plugin version and paths
define( 'TREX_FORMS_VERSION', '1.0.0' );
define( 'TREX_FORMS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TREX_FORMS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Include core class and components
require_once TREX_FORMS_PLUGIN_DIR . 'includes/class-trex-forms.php';
require_once TREX_FORMS_PLUGIN_DIR . 'admin/class-trex-forms-admin.php';
require_once TREX_FORMS_PLUGIN_DIR . 'public/class-trex-forms-public.php';

// Initialize the plugin
$trex_forms_instance = Trex_Forms::get_instance();

// Activation and deactivation hooks
register_activation_hook( __FILE__, array( 'Trex_Forms', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Trex_Forms', 'deactivate' ) );

// If using uninstall.php for uninstall, no need for register_uninstall_hook here.
// Load text domain for translations
add_action( 'plugins_loaded', function() {
    load_plugin_textdomain( 'trex-forms', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
} );