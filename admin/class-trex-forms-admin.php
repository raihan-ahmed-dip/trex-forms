<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin class for Trex Forms.
 * Handles the administration pages: form list, form builder, entries list, and related functionality.
 */
class Trex_Forms_Admin {

    public function __construct() {
        // Register admin menu pages
        add_action( 'admin_menu', array( $this, 'register_menu_pages' ) );
        // Enqueue admin scripts and styles only on plugin pages
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
    }

    /**
     * Register Trex Forms admin menu and subpages.
     */
    public function register_menu_pages() {
        $capability = 'manage_options'; // Only allow administrators by default

        // Main menu page (list of forms)
        $hook = add_menu_page(
            __( 'Trex Forms', 'trex-forms' ),
            __( 'Trex Forms', 'trex-forms' ),
            $capability,
            'trex-forms',
            array( $this, 'render_forms_list_page' ),
            'dashicons-feedback',
            26
        );
        // Subpage: Add New Form (uses same rendering function for create/edit form)
        add_submenu_page(
            'trex-forms',
            __( 'Add New Form', 'trex-forms' ),
            __( 'Add New Form', 'trex-forms' ),
            $capability,
            'trex-forms-new',
            array( $this, 'render_form_builder_page' )
        );
        // Subpage: Entries
        add_submenu_page(
            'trex-forms',
            __( 'Entries', 'trex-forms' ),
            __( 'Entries', 'trex-forms' ),
            $capability,
            'trex-forms-entries',
            array( $this, 'render_entries_page' )
        );
    }

    /**
     * Enqueue scripts and styles for admin pages (only for our plugin's pages).
     */
    public function enqueue_admin_assets( $hook_suffix ) {
        // Load our admin JS and CSS only on Trex Forms pages
        if ( strpos( $hook_suffix, 'trex-forms' ) !== false ) {
            wp_enqueue_style( 'trex_forms_admin_css', TREX_FORMS_PLUGIN_URL . 'assets/css/trex-forms-admin.css', array(), TREX_FORMS_VERSION );
            wp_enqueue_script( 'trex_forms_admin_js', TREX_FORMS_PLUGIN_URL . 'assets/js/trex-forms-admin.js', array( 'jquery' ), TREX_FORMS_VERSION, true );
        }
    }

    /**
     * Render the All Forms list page.
     */
    public function render_forms_list_page() {
        global $wpdb;
        // Handle deletion of a form if requested (with nonce check)
        if ( isset( $_GET['action'] ) && $_GET['action'] === 'delete' && ! empty( $_GET['form_id'] ) ) {
            $form_id = absint( $_GET['form_id'] );
            if ( $form_id && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( $_GET['_wpnonce'], 'trex_delete_form_' . $form_id ) ) {
                // Delete form and its entries
                $wpdb->delete( Trex_Forms::$forms_table, array( 'id' => $form_id ) );
                $wpdb->delete( Trex_Forms::$entries_table, array( 'form_id' => $form_id ) );
                echo '<div class="notice notice-success"><p>' . esc_html__( 'Form deleted.', 'trex-forms' ) . '</p></div>';
            }
        }

        // Fetch all forms
        $forms = $wpdb->get_results( "SELECT * FROM " . Trex_Forms::$forms_table . " ORDER BY id DESC" );
        echo '<div class="wrap"><h1>' . esc_html__( 'Forms', 'trex-forms' ) . ' <a href="' . admin_url( 'admin.php?page=trex-forms-new' ) . '" class="page-title-action">' . esc_html__( 'Add New', 'trex-forms' ) . '</a></h1>';
        if ( empty( $forms ) ) {
            echo '<p>' . esc_html__( 'No forms found. Click "Add New" to create a form.', 'trex-forms' ) . '</p></div>';
            return;
        }
        echo '<table class="widefat striped">';
        echo '<thead><tr><th>' . esc_html__( 'Form Name', 'trex-forms' ) . '</th><th>' . esc_html__( 'Shortcode', 'trex-forms' ) . '</th><th>' . esc_html__( 'Entries', 'trex-forms' ) . '</th><th>' . esc_html__( 'Actions', 'trex-forms' ) . '</th></tr></thead><tbody>';
        foreach ( $forms as $form ) {
            $form_id = intval( $form->id );
            $name = esc_html( $form->name );
            // Count entries for this form
            $entry_count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `" . Trex_Forms::$entries_table . "` WHERE form_id = %d", $form_id ) );
            $shortcode = '[trex_forms id="' . $form_id . '"]';
            echo '<tr>';
            echo '<td>' . $name . '</td>';
            echo '<td><code>' . esc_html( $shortcode ) . '</code></td>';
            echo '<td>' . intval( $entry_count ) . '</td>';
            echo '<td>';
            // Action links
            $edit_url = admin_url( 'admin.php?page=trex-forms-new&form_id=' . $form_id );
            $entries_url = admin_url( 'admin.php?page=trex-forms-entries&form_id=' . $form_id );
            $delete_url = wp_nonce_url( admin_url( 'admin.php?page=trex-forms&action=delete&form_id=' . $form_id ), 'trex_delete_form_' . $form_id );
            echo '<a href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'trex-forms' ) . '</a> | ';
            echo '<a href="' . esc_url( $entries_url ) . '">' . esc_html__( 'View Entries', 'trex-forms' ) . '</a> | ';
            echo '<a href="' . esc_url( $delete_url ) . '" onclick="return confirm(\'' . esc_js( __( 'Are you sure you want to delete this form and all its entries?', 'trex-forms' ) ) . '\');">' . esc_html__( 'Delete', 'trex-forms' ) . '</a>';
            echo '</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }

    /**
     * Render the Add New / Edit Form page (Form Builder interface).
     */
    public function render_form_builder_page() {
        global $wpdb;
        $is_edit = false;
        $form_id = 0;
        $form_data = null;
        if ( isset( $_GET['form_id'] ) ) {
            $form_id = absint( $_GET['form_id'] );
            if ( $form_id ) {
                // Load existing form data for editing
                $form_data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `" . Trex_Forms::$forms_table . "` WHERE id = %d", $form_id ) );
                if ( $form_data ) {
                    $is_edit = true;
                }
            }
        }

        // If form is being saved
        if ( isset( $_POST['trex_form_builder_nonce'] ) && wp_verify_nonce( $_POST['trex_form_builder_nonce'], 'trex_save_form' ) ) {
            // Capability check
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( __( 'Unauthorized', 'trex-forms' ) );
            }
            // Gather form data from POST
            $form_name = sanitize_text_field( $_POST['trex_form_name'] );
            $notification_emails = sanitize_text_field( $_POST['trex_notification_emails'] );
            $enable_captcha = isset( $_POST['trex_enable_captcha'] ) ? 1 : 0;
            $site_key = sanitize_text_field( $_POST['trex_recaptcha_site_key'] ?? '' );
            $secret_key = sanitize_text_field( $_POST['trex_recaptcha_secret_key'] ?? '' );
            // Prepare fields definitions array
            $fields = array();
            if ( isset( $_POST['field_label'] ) && is_array( $_POST['field_label'] ) ) {
                $labels       = $_POST['field_label'];
                $types        = $_POST['field_type'];
                $required_arr = $_POST['field_required'] ?? array();
                $options_arr  = $_POST['field_options'] ?? array();
                for ( $i = 0; $i < count( $labels ); $i++ ) {
                    $label = sanitize_text_field( wp_unslash( $labels[$i] ) );
                    $type = sanitize_text_field( $types[$i] );
                    if ( empty( $label ) || empty( $type ) ) {
                        continue; // skip if no label or type
                    }
                    $field = array();
                    $field['label'] = $label;
                    $field['type'] = $type;
                    $field['required'] = ! empty( $required_arr[$i] ) ? 1 : 0;
                    // Generate a field name (unique key) if not editing existing form or new field
                    if ( $is_edit && ! empty( $form_data ) ) {
                        // If editing, try to reuse existing field names when possible by matching labels
                        // (For simplicity, we'll ignore complex matching and just generate new names for all fields)
                    }
                    $field['name'] = 'field' . ( $i + 1 );
                    // Handle options for select, radio, checkbox group
                    $options_text = isset( $options_arr[$i] ) ? sanitize_text_field( wp_unslash( $options_arr[$i] ) ) : '';
                    if ( ! empty( $options_text ) && in_array( $type, array( 'select', 'select_search', 'radio', 'checkbox' ), true ) ) {
                        // Expect options separated by commas
                        $opts = array_map( 'trim', explode( ',', $options_text ) );
                        $opts = array_filter( $opts );
                        $field['options'] = array_values( $opts );
                    }
                    $fields[] = $field;
                }
            }
            // Prepare settings array
            $settings = array(
                'notification_emails' => $notification_emails,
                'enable_captcha'      => $enable_captcha,
                'recaptcha_site_key'  => $site_key,
                'recaptcha_secret_key'=> $secret_key
            );
            // JSON encode fields and settings
            $fields_json = wp_json_encode( $fields );
            $settings_json = wp_json_encode( $settings );

            if ( $is_edit && $form_data ) {
                // Update existing form
                $wpdb->update(
                    Trex_Forms::$forms_table,
                    array( 'name' => $form_name, 'fields' => $fields_json, 'settings' => $settings_json, 'updated_at' => current_time( 'mysql' ) ),
                    array( 'id' => $form_id ),
                    array( '%s', '%s', '%s', '%s' ),
                    array( '%d' )
                );
                echo '<div class="notice notice-success"><p>' . esc_html__( 'Form updated.', 'trex-forms' ) . '</p></div>';
            } else {
                // Insert new form
                $wpdb->insert(
                    Trex_Forms::$forms_table,
                    array( 'name' => $form_name, 'fields' => $fields_json, 'settings' => $settings_json, 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ),
                    array( '%s', '%s', '%s', '%s', '%s' )
                );
                $form_id = $wpdb->insert_id;
                $is_edit = true;
                // Reload form data
                $form_data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `" . Trex_Forms::$forms_table . "` WHERE id = %d", $form_id ) );
                echo '<div class="notice notice-success"><p>' . esc_html__( 'Form created.', 'trex-forms' ) . '</p></div>';
            }
        }

        // If editing, decode existing fields and settings for display
        $form_name_val = $form_data ? esc_attr( $form_data->name ) : '';
        $settings = $form_data ? json_decode( $form_data->settings, true ) : array();
        $fields = $form_data ? json_decode( $form_data->fields, true ) : array();

        echo '<div class="wrap"><h1>' . esc_html( $is_edit ? __( 'Edit Form', 'trex-forms' ) : __( 'Add New Form', 'trex-forms' ) ) . '</h1>';
        echo '<form method="post" action="">';
        wp_nonce_field( 'trex_save_form', 'trex_form_builder_nonce' );
        echo '<table class="form-table"><tr><th><label for="trex_form_name">' . esc_html__( 'Form Name', 'trex-forms' ) . '</label></th><td>';
        echo '<input name="trex_form_name" id="trex_form_name" type="text" class="regular-text" value="' . $form_name_val . '" required />';
        echo '</td></tr>';
        echo '<tr><th><label for="trex_notification_emails">' . esc_html__( 'Notification Emails', 'trex-forms' ) . '</label></th><td>';
        echo '<input name="trex_notification_emails" id="trex_notification_emails" type="text" class="regular-text" value="' . esc_attr( $settings['notification_emails'] ?? '' ) . '" />';
        echo '<p class="description">' . esc_html__( 'Comma-separated list of email addresses to notify on form submission.', 'trex-forms' ) . '</p>';
        echo '</td></tr>';
        echo '<tr><th>' . esc_html__( 'Fields', 'trex-forms' ) . '</th><td>';
        // Fields table header
        echo '<table id="trex-form-fields-table"><tr><th>' . esc_html__( 'Label', 'trex-forms' ) . '</th><th>' . esc_html__( 'Type', 'trex-forms' ) . '</th><th>' . esc_html__( 'Options (for select/radio/checkbox)', 'trex-forms' ) . '</th><th>' . esc_html__( 'Required', 'trex-forms' ) . '</th><th></th></tr>';
        // Existing fields rows
        $index = 0;
        if ( ! empty( $fields ) ) {
            foreach ( $fields as $field ) {
                $index++;
                $label_val = esc_attr( $field['label'] );
                $type_val = esc_attr( $field['type'] );
                $opts_val = '';
                if ( ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
                    $opts_val = esc_attr( implode( ',', $field['options'] ) );
                }
                $req_checked = ! empty( $field['required'] ) ? 'checked' : '';
                echo '<tr class="trex-field-row"><td><input type="text" name="field_label[]" value="' . $label_val . '" /></td>';
                echo '<td><select name="field_type[]">';
                $types = array( 'text','email','phone','textarea','checkbox','radio','select','select_search','file','consent' );
                foreach ( $types as $t ) {
                    $sel = ( $t === $type_val ) ? 'selected' : '';
                    echo '<option value="' . esc_attr( $t ) . '" ' . $sel . '>' . esc_html( $t ) . '</option>';
                }
                echo '</select></td>';
                echo '<td><input type="text" name="field_options[]" value="' . $opts_val . '" /></td>';
                echo '<td><input type="checkbox" name="field_required[' . ( $index - 1 ) . ']" ' . $req_checked . ' /></td>';
                echo '<td><button type="button" class="button trex-remove-field">' . esc_html__( 'Remove', 'trex-forms' ) . '</button></td></tr>';
            }
        }
        // Blank template row (hidden) for JS to clone
        echo '<tr class="trex-field-row template" style="display:none;"><td><input type="text" name="field_label[]" /></td>';
        echo '<td><select name="field_type[]">';
        $types = array( 'text','email','phone','textarea','checkbox','radio','select','select_search','file','consent' );
        foreach ( $types as $t ) {
            echo '<option value="' . esc_attr( $t ) . '">' . esc_html( $t ) . '</option>';
        }
        echo '</select></td>';
        echo '<td><input type="text" name="field_options[]" /></td>';
        echo '<td><input type="checkbox" name="field_required[' . $index . ']" /></td>';
        echo '<td><button type="button" class="button trex-remove-field">' . esc_html__( 'Remove', 'trex-forms' ) . '</button></td></tr>';
        echo '</table>';
        echo '<p><button type="button" id="trex-add-field" class="button">' . esc_html__( 'Add Field', 'trex-forms' ) . '</button></p>';
        echo '</td></tr>';
        echo '<tr><th>' . esc_html__( 'reCAPTCHA', 'trex-forms' ) . '</th><td>';
        $captcha_enabled = ! empty( $settings['enable_captcha'] );
        echo '<label><input type="checkbox" name="trex_enable_captcha" ' . ( $captcha_enabled ? 'checked' : '' ) . ' /> ' . esc_html__( 'Enable Google reCAPTCHA for this form', 'trex-forms' ) . '</label><br />';
        // Show key fields if enabled
        echo '<div id="trex-recaptcha-keys" ' . ( $captcha_enabled ? '' : 'style="display:none;"' ) . '>';
        echo '<p>' . esc_html__( 'Site Key and Secret Key (get these from Google reCAPTCHA admin):', 'trex-forms' ) . '</p>';
        $site_key_val = esc_attr( $settings['recaptcha_site_key'] ?? '' );
        $secret_key_val = esc_attr( $settings['recaptcha_secret_key'] ?? '' );
        echo '<p>' . esc_html__( 'Site Key:', 'trex-forms' ) . ' <input type="text" name="trex_recaptcha_site_key" value="' . $site_key_val . '" /></p>';
        echo '<p>' . esc_html__( 'Secret Key:', 'trex-forms' ) . ' <input type="text" name="trex_recaptcha_secret_key" value="' . $secret_key_val . '" /></p>';
        echo '</div>';
        echo '</td></tr>';
        echo '</table>';
        submit_button( $is_edit ? __( 'Update Form', 'trex-forms' ) : __( 'Create Form', 'trex-forms' ) );
        echo '</form></div>';
    }

    /**
     * Render the Entries page (list entries for a selected form).
     */
    public function render_entries_page() {
        global $wpdb;
        echo '<div class="wrap"><h1>' . esc_html__( 'Form Entries', 'trex-forms' ) . '</h1>';
        // Determine selected form
        $selected_form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;
        // Form selection dropdown
        $forms = $wpdb->get_results( "SELECT id, name FROM `" . Trex_Forms::$forms_table . "` ORDER BY name" );
        if ( empty( $forms ) ) {
            echo '<p>' . esc_html__( 'No forms available.', 'trex-forms' ) . '</p></div>';
            return;
        }
        echo '<form method="get" action=""><input type="hidden" name="page" value="trex-forms-entries" />';
        echo '<p><label>' . esc_html__( 'Select Form:', 'trex-forms' ) . ' <select name="form_id" onchange="this.form.submit();">';
        echo '<option value="">' . esc_html__( '-- Choose --', 'trex-forms' ) . '</option>';
        foreach ( $forms as $f ) {
            $fid = intval( $f->id );
            $fname = esc_html( $f->name );
            $sel = ( $fid === $selected_form_id ) ? 'selected' : '';
            echo '<option value="' . $fid . '" ' . $sel . '>' . $fname . '</option>';
        }
        echo '</select></label></p>';
        echo '</form>';

        if ( $selected_form_id ) {
            // Search filter
            $search_query = '';
            if ( isset( $_GET['s'] ) ) {
                $search_query = sanitize_text_field( $_GET['s'] );
            }
            // Fetch entries for this form (with optional search)
            if ( $search_query !== '' ) {
                $like = '%' . $wpdb->esc_like( $search_query ) . '%';
                $entries = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `" . Trex_Forms::$entries_table . "` WHERE form_id = %d AND fields LIKE %s ORDER BY submitted_at DESC", $selected_form_id, $like ) );
            } else {
                $entries = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `" . Trex_Forms::$entries_table . "` WHERE form_id = %d ORDER BY submitted_at DESC", $selected_form_id ) );
            }
            // Get form definition to interpret fields (for header or data labels)
            $form = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `" . Trex_Forms::$forms_table . "` WHERE id = %d", $selected_form_id ) );
            $field_defs = $form ? json_decode( $form->fields, true ) : array();
            // Search form
            echo '<form method="get" style="margin-top:20px;">';
            echo '<input type="hidden" name="page" value="trex-forms-entries" /><input type="hidden" name="form_id" value="' . $selected_form_id . '" />';
            echo '<p><input type="text" name="s" value="' . esc_attr( $search_query ) . '" placeholder="' . esc_attr__( 'Search entries', 'trex-forms' ) . '" /> ';
            echo '<input type="submit" class="button" value="' . esc_attr__( 'Search', 'trex-forms' ) . '" /></p>';
            echo '</form>';
            // Export CSV button
            if ( $entries ) {
                $export_url = wp_nonce_url( admin_url( 'admin.php?page=trex-forms-entries&form_id=' . $selected_form_id . '&trex_export=1' . ( $search_query ? '&s=' . urlencode( $search_query ) : '' ) ), 'trex_export_csv' );
                echo '<p><a href="' . esc_url( $export_url ) . '" class="button button-secondary">' . esc_html__( 'Export CSV', 'trex-forms' ) . '</a></p>';
            }
            // Handle export download if requested
            if ( isset( $_GET['trex_export'] ) && wp_verify_nonce( $_GET['_wpnonce'] ?? '', 'trex_export_csv' ) ) {
                if ( $entries ) {
                    header( 'Content-Type: text/csv; charset=utf-8' );
                    header( 'Content-Disposition: attachment; filename=form' . $selected_form_id . '-entries.csv' );
                    $output = fopen( 'php://output', 'w' );
                    // CSV header (field labels)
                    $headers = array();
                    foreach ( $field_defs as $def ) {
                        $headers[] = $def['label'];
                    }
                    fputcsv( $output, $headers );
                    // Rows
                    foreach ( $entries as $entry ) {
                        $data = json_decode( $entry->fields, true );
                        $row = array();
                        if ( is_array( $data ) ) {
                            // If data is stored as key => value
                            foreach ( $field_defs as $def ) {
                                $key = $def['name'];
                                $value = '';
                                if ( isset( $data[$key] ) ) {
                                    $val = $data[$key];
                                    if ( is_array( $val ) ) {
                                        $value = implode( '; ', $val );
                                    } else {
                                        $value = $val;
                                    }
                                }
                                $row[] = $value;
                            }
                        } else {
                            $row[] = maybe_serialize( $data ); // if somehow data not array
                        }
                        fputcsv( $output, $row );
                    }
                    fclose( $output );
                    exit;
                }
            }
            // Display entries table
            if ( $entries ) {
                echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Entry ID', 'trex-forms' ) . '</th><th>' . esc_html__( 'Submitted', 'trex-forms' ) . '</th><th>' . esc_html__( 'Data', 'trex-forms' ) . '</th></tr></thead><tbody>';
                foreach ( $entries as $entry ) {
                    $entry_id = $entry->id;
                    $submitted = esc_html( $entry->submitted_at );
                    $fields_data = json_decode( $entry->fields, true );
                    $data_display = '';
                    if ( is_array( $fields_data ) ) {
                        foreach ( $fields_data as $fname => $fvalue ) {
                            // Find label by field name
                            $label = $fname;
                            foreach ( $field_defs as $def ) {
                                if ( $def['name'] === $fname ) {
                                    $label = $def['label'];
                                    break;
                                }
                            }
                            $val_display = '';
                            if ( is_array( $fvalue ) ) {
                                // multiple values (e.g. checkboxes)
                                $val_display = implode( ', ', array_map( 'esc_html', $fvalue ) );
                            } else {
                                // if it's a URL (for file), make it a link
                                if ( is_string( $fvalue ) && preg_match( '/^https?:\\/\\//', $fvalue ) ) {
                                    $val_display = '<a href="' . esc_url( $fvalue ) . '" target="_blank">' . esc_html( basename( $fvalue ) ) . '</a>';
                                } else {
                                    $val_display = esc_html( $fvalue );
                                }
                            }
                            $data_display .= '<strong>' . esc_html( $label ) . ':</strong> ' . $val_display + '<br />';
                        }
                    } else {
                        $data_display = esc_html( $entry->fields );
                    }
                    echo '<tr><td>' . intval( $entry_id ) . '</td><td>' . $submitted . '</td><td>' . $data_display . '</td></tr>';
                }
                echo '</tbody></table>';
            } else {
                echo '<p>' . esc_html__( 'No entries found for this form.', 'trex-forms' ) . '</p>';
            }
        }
        echo '</div>';
    }
}