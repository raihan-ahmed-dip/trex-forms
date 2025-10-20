<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Admin class for Trex Forms.
 */
class Trex_Forms_Admin {

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'register_menu_pages' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
    }

    public function register_menu_pages() {
        $capability = 'manage_options';

        add_menu_page(
            __( 'Trex Forms', 'trex-forms' ),
            __( 'Trex Forms', 'trex-forms' ),
            $capability,
            'trex-forms',
            array( $this, 'render_forms_list_page' ),
            'dashicons-feedback',
            26
        );

        add_submenu_page(
            'trex-forms',
            __( 'Add New Form', 'trex-forms' ),
            __( 'Add New Form', 'trex-forms' ),
            $capability,
            'trex-forms-new',
            array( $this, 'render_form_builder_page' )
        );

        add_submenu_page(
            'trex-forms',
            __( 'Entries', 'trex-forms' ),
            __( 'Entries', 'trex-forms' ),
            $capability,
            'trex-forms-entries',
            array( $this, 'render_entries_page' )
        );
    }

    public function enqueue_admin_assets( $hook_suffix ) {
        if ( strpos( $hook_suffix, 'trex-forms' ) !== false ) {
            wp_enqueue_style( 'trex_forms_admin_css', TREX_FORMS_PLUGIN_URL . 'assets/css/trex-forms-admin.css', array(), TREX_FORMS_VERSION );
            wp_enqueue_script( 'trex_forms_admin_js', TREX_FORMS_PLUGIN_URL . 'assets/js/trex-forms-admin.js', array( 'jquery' ), TREX_FORMS_VERSION, true );
        }
    }

    public function render_forms_list_page() {
        global $wpdb;

        if ( isset( $_GET['action'] ) && $_GET['action'] === 'delete' && ! empty( $_GET['form_id'] ) ) {
            $form_id = absint( $_GET['form_id'] );
            if ( $form_id && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( $_GET['_wpnonce'], 'trex_delete_form_' . $form_id ) ) {
                $wpdb->delete( Trex_Forms::$forms_table, array( 'id' => $form_id ) );
                $wpdb->delete( Trex_Forms::$entries_table, array( 'form_id' => $form_id ) );
                echo '<div class="notice notice-success"><p>' . esc_html__( 'Form deleted.', 'trex-forms' ) . '</p></div>';
            }
        }

        $forms = $wpdb->get_results( "SELECT * FROM " . Trex_Forms::$forms_table . " ORDER BY id DESC" );

        echo '<div class="wrap"><h1>' . esc_html__( 'Forms', 'trex-forms' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=trex-forms-new' ) ) . '" class="page-title-action">' . esc_html__( 'Add New', 'trex-forms' ) . '</a></h1>';

        if ( empty( $forms ) ) {
            echo '<p>' . esc_html__( 'No forms found. Click "Add New" to create a form.', 'trex-forms' ) . '</p></div>';
            return;
        }

        echo '<table class="widefat striped">';
        echo '<thead><tr><th>' . esc_html__( 'Form Name', 'trex-forms' ) . '</th><th>' . esc_html__( 'Shortcode', 'trex-forms' ) . '</th><th>' . esc_html__( 'Entries', 'trex-forms' ) . '</th><th>' . esc_html__( 'Actions', 'trex-forms' ) . '</th></tr></thead><tbody>';
        foreach ( $forms as $form ) {
            $form_id     = (int) $form->id;
            $name        = esc_html( $form->name );
            $entry_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `" . Trex_Forms::$entries_table . "` WHERE form_id = %d", $form_id ) );
            $shortcode   = '[trex_forms id="' . $form_id . '"]';

            $edit_url    = admin_url( 'admin.php?page=trex-forms-new&form_id=' . $form_id );
            $entries_url = admin_url( 'admin.php?page=trex-forms-entries&form_id=' . $form_id );
            $delete_url  = wp_nonce_url( admin_url( 'admin.php?page=trex-forms&action=delete&form_id=' . $form_id ), 'trex_delete_form_' . $form_id );

            echo '<tr>';
            echo '<td>' . $name . '</td>';
            echo '<td><code>' . esc_html( $shortcode ) . '</code></td>';
            echo '<td>' . $entry_count . '</td>';
            echo '<td><a href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'trex-forms' ) . '</a> | ';
            echo '<a href="' . esc_url( $entries_url ) . '">' . esc_html__( 'View Entries', 'trex-forms' ) . '</a> | ';
            echo '<a href="' . esc_url( $delete_url ) . '" onclick="return confirm(\'' . esc_js( __( 'Are you sure you want to delete this form and all its entries?', 'trex-forms' ) ) . '\');">' . esc_html__( 'Delete', 'trex-forms' ) . '</a></td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }

    public function render_form_builder_page() {
        global $wpdb;
        $is_edit   = false;
        $form_id   = 0;
        $form_data = null;

        if ( isset( $_GET['form_id'] ) ) {
            $form_id = absint( $_GET['form_id'] );
            if ( $form_id ) {
                $form_data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `" . Trex_Forms::$forms_table . "` WHERE id = %d", $form_id ) );
                if ( $form_data ) {
                    $is_edit = true;
                }
            }
        }

        if ( isset( $_POST['trex_form_builder_nonce'] ) && wp_verify_nonce( $_POST['trex_form_builder_nonce'], 'trex_save_form' ) ) {
            if ( ! current_user_can( 'manage_options' ) ) {
                wp_die( __( 'Unauthorized', 'trex-forms' ) );
            }

            $form_name            = sanitize_text_field( $_POST['trex_form_name'] );
            $notification_emails  = sanitize_text_field( $_POST['trex_notification_emails'] );

            // Captcha settings
            $enable_captcha = isset( $_POST['trex_enable_captcha'] ) ? 1 : 0;
            $captcha_type   = isset( $_POST['trex_captcha_type'] ) ? sanitize_text_field( $_POST['trex_captcha_type'] ) : 'v2_checkbox';
            $site_key       = sanitize_text_field( $_POST['trex_recaptcha_site_key'] ?? '' );
            $secret_key     = sanitize_text_field( $_POST['trex_recaptcha_secret_key'] ?? '' );
            $v3_threshold   = isset( $_POST['trex_recaptcha_v3_threshold'] ) ? floatval( $_POST['trex_recaptcha_v3_threshold'] ) : 0.5;
            if ( $v3_threshold < 0 ) $v3_threshold = 0;
            if ( $v3_threshold > 1 ) $v3_threshold = 1;

            // Fields
            $fields = array();
            if ( isset( $_POST['field_label'] ) && is_array( $_POST['field_label'] ) ) {
                $labels       = $_POST['field_label'];
                $types        = $_POST['field_type'];
                $required_arr = $_POST['field_required'] ?? array();
                $options_arr  = $_POST['field_options'] ?? array();

                for ( $i = 0; $i < count( $labels ); $i++ ) {
                    $label = sanitize_text_field( wp_unslash( $labels[ $i ] ) );
                    $type  = sanitize_text_field( $types[ $i ] );

                    if ( empty( $label ) || empty( $type ) ) continue;

                    $field              = array();
                    $field['label']     = $label;
                    $field['type']      = $type;
                    $field['required']  = ! empty( $required_arr[ $i ] ) ? 1 : 0;
                    $field['name']      = 'field' . ( $i + 1 );

                    // Options only for certain types
                    if ( in_array( $type, array( 'select','select_search','radio','checkbox' ), true ) ) {
                        $options_text = isset( $options_arr[ $i ] ) ? wp_unslash( $options_arr[ $i ] ) : '';
                        $lines = preg_split( '/\r\n|\r|\n/', $options_text );
                        $opts  = array();
                        foreach ( $lines as $line ) {
                            $line = trim( sanitize_text_field( $line ) );
                            if ( $line !== '' ) $opts[] = $line;
                        }
                        if ( ! empty( $opts ) ) $field['options'] = array_values( $opts );
                    }

                    $fields[] = $field;
                }
            }

            $settings = array(
                'notification_emails'   => $notification_emails,
                'enable_captcha'        => $enable_captcha,
                'captcha_type'          => $captcha_type, // 'v2_checkbox' or 'v3'
                'recaptcha_site_key'    => $site_key,
                'recaptcha_secret_key'  => $secret_key,
                'recaptcha_v3_threshold'=> $v3_threshold,
            );

            $fields_json   = wp_json_encode( $fields );
            $settings_json = wp_json_encode( $settings );

            if ( $is_edit && $form_data ) {
                $wpdb->update(
                    Trex_Forms::$forms_table,
                    array(
                        'name'       => $form_name,
                        'fields'     => $fields_json,
                        'settings'   => $settings_json,
                        'updated_at' => current_time( 'mysql' ),
                    ),
                    array( 'id' => $form_id ),
                    array( '%s', '%s', '%s', '%s' ),
                    array( '%d' )
                );
                echo '<div class="notice notice-success"><p>' . esc_html__( 'Form updated.', 'trex-forms' ) . '</p></div>';
            } else {
                $wpdb->insert(
                    Trex_Forms::$forms_table,
                    array(
                        'name'       => $form_name,
                        'fields'     => $fields_json,
                        'settings'   => $settings_json,
                        'created_at' => current_time( 'mysql' ),
                        'updated_at' => current_time( 'mysql' ),
                    ),
                    array( '%s', '%s', '%s', '%s', '%s' )
                );
                $form_id   = $wpdb->insert_id;
                $is_edit   = true;
                $form_data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `" . Trex_Forms::$forms_table . "` WHERE id = %d", $form_id ) );
                echo '<div class="notice notice-success"><p>' . esc_html__( 'Form created.', 'trex-forms' ) . '</p></div>';
            }
        }

        $form_name_val = $form_data ? esc_attr( $form_data->name ) : '';
        $settings      = $form_data ? json_decode( $form_data->settings, true ) : array();
        $fields        = $form_data ? json_decode( $form_data->fields, true ) : array();

        echo '<div class="wrap"><h1>' . esc_html( $is_edit ? __( 'Edit Form', 'trex-forms' ) : __( 'Add New Form', 'trex-forms' ) ) . '</h1>';
        echo '<form method="post" action="">';
        wp_nonce_field( 'trex_save_form', 'trex_form_builder_nonce' );

        echo '<table class="form-table trex-admin-table">';
        echo '<tr><th><label for="trex_form_name">' . esc_html__( 'Form Name', 'trex-forms' ) . '</label></th><td>';
        echo '<input name="trex_form_name" id="trex_form_name" type="text" class="regular-text" value="' . $form_name_val . '" required />';
        echo '</td></tr>';

        echo '<tr><th><label for="trex_notification_emails">' . esc_html__( 'Notification Emails', 'trex-forms' ) . '</label></th><td>';
        echo '<input name="trex_notification_emails" id="trex_notification_emails" type="text" class="regular-text" value="' . esc_attr( $settings['notification_emails'] ?? '' ) . '" />';
        echo '<p class="description">' . esc_html__( 'Comma-separated email addresses to notify on submission.', 'trex-forms' ) . '</p>';
        echo '</td></tr>';

        // Fields builder
        echo '<tr><th>' . esc_html__( 'Fields', 'trex-forms' ) . '</th><td>';

        echo '<table id="trex-form-fields-table" class="trex-builder-table">';
        echo '<tr><th>' . esc_html__( 'Label', 'trex-forms' ) . '</th><th>' . esc_html__( 'Type', 'trex-forms' ) . '</th><th>' . esc_html__( 'Options (one per line)', 'trex-forms' ) . '</th><th>' . esc_html__( 'Required', 'trex-forms' ) . '</th><th></th></tr>';

        $index = 0;
        if ( ! empty( $fields ) ) {
            foreach ( $fields as $field ) {
                $index++;
                $label_val   = esc_attr( $field['label'] );
                $type_val    = esc_attr( $field['type'] );
                $opts_val    = '';
                if ( ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
                    $opts_val = esc_textarea( implode( "\n", $field['options'] ) );
                }
                $req_checked = ! empty( $field['required'] ) ? 'checked' : '';

                echo '<tr class="trex-field-row">';
                echo '<td><input type="text" name="field_label[]" value="' . $label_val . '" /></td>';

                echo '<td><select name="field_type[]" class="trex-field-type-select">';
                $types = array( 'text','email','phone','textarea','checkbox','radio','select','select_search','file','consent' );
                foreach ( $types as $t ) {
                    $sel = ( $t === $type_val ) ? 'selected' : '';
                    echo '<option value="' . esc_attr( $t ) . '" ' . $sel . '>' . esc_html( ucfirst( str_replace('_',' ', $t) ) ) . '</option>';
                }
                echo '</select></td>';

                $hide_opts = in_array( $type_val, array( 'select','select_search','radio','checkbox' ), true ) ? '' : ' style="display:none;"';
                echo '<td><textarea name="field_options[]" class="trex-field-options-textarea"' . $hide_opts . ' rows="3" placeholder="' . esc_attr__( "One option per line", 'trex-forms' ) . '">' . $opts_val . '</textarea></td>';

                echo '<td class="trex-required-cell"><input type="checkbox" name="field_required[' . ( $index - 1 ) . ']" ' . $req_checked . ' /></td>';
                echo '<td><button type="button" class="button trex-remove-field">' . esc_html__( 'Remove', 'trex-forms' ) . '</button></td>';
                echo '</tr>';
            }
        }

        // Template row
        echo '<tr class="trex-field-row template" style="display:none;">';
        echo '<td><input type="text" name="field_label[]" /></td>';
        echo '<td><select name="field_type[]" class="trex-field-type-select">';
        $types = array( 'text','email','phone','textarea','checkbox','radio','select','select_search','file','consent' );
        foreach ( $types as $t ) {
            echo '<option value="' . esc_attr( $t ) . '">' . esc_html( ucfirst( str_replace('_',' ', $t) ) ) . '</option>';
        }
        echo '</select></td>';
        echo '<td><textarea name="field_options[]" class="trex-field-options-textarea" style="display:none;" rows="3" placeholder="' . esc_attr__( "One option per line", 'trex-forms' ) . '"></textarea></td>';
        echo '<td class="trex-required-cell"><input type="checkbox" name="field_required[]"/></td>';
        echo '<td><button type="button" class="button trex-remove-field">' . esc_html__( 'Remove', 'trex-forms' ) . '</button></td>';
        echo '</tr>';

        echo '</table>';
        echo '<p><button type="button" id="trex-add-field" class="button button-primary">' . esc_html__( 'Add Field', 'trex-forms' ) . '</button></p>';
        echo '</td></tr>';

        // Captcha
        echo '<tr><th>' . esc_html__( 'reCAPTCHA', 'trex-forms' ) . '</th><td>';
        $captcha_enabled = ! empty( $settings['enable_captcha'] );
        $captcha_type    = $settings['captcha_type'] ?? 'v2_checkbox';
        echo '<label><input type="checkbox" name="trex_enable_captcha" ' . ( $captcha_enabled ? 'checked' : '' ) . ' /> ' . esc_html__( 'Enable Google reCAPTCHA for this form', 'trex-forms' ) . '</label><br />';

        echo '<div id="trex-recaptcha-settings" ' . ( $captcha_enabled ? '' : 'style="display:none;"' ) . '>';
        echo '<p><label>' . esc_html__( 'Type:', 'trex-forms' ) . ' ';
        echo '<select name="trex_captcha_type" id="trex_captcha_type">';
        echo '<option value="v2_checkbox" ' . selected( $captcha_type, 'v2_checkbox', false ) . '>' . esc_html__( 'reCAPTCHA v2 (I\'m not a robot)', 'trex-forms' ) . '</option>';
        echo '<option value="v3" ' . selected( $captcha_type, 'v3', false ) . '>' . esc_html__( 'reCAPTCHA v3 (Score-based)', 'trex-forms' ) . '</option>';
        echo '</select></label></p>';

        $site_key_val   = esc_attr( $settings['recaptcha_site_key'] ?? '' );
        $secret_key_val = esc_attr( $settings['recaptcha_secret_key'] ?? '' );
        $v3_threshold   = isset( $settings['recaptcha_v3_threshold'] ) ? floatval( $settings['recaptcha_v3_threshold'] ) : 0.5;

        echo '<p>' . esc_html__( 'Site Key:', 'trex-forms' ) . ' <input type="text" name="trex_recaptcha_site_key" value="' . $site_key_val . '" class="regular-text" /></p>';
        echo '<p>' . esc_html__( 'Secret Key:', 'trex-forms' ) . ' <input type="text" name="trex_recaptcha_secret_key" value="' . $secret_key_val . '" class="regular-text" /></p>';

        echo '<p id="trex-v3-threshold" ' . ( $captcha_type === 'v3' ? '' : 'style="display:none;"' ) . '>';
        echo esc_html__( 'v3 Score Threshold (0–1, default 0.5):', 'trex-forms' ) . ' ';
        echo '<input type="number" step="0.01" min="0" max="1" name="trex_recaptcha_v3_threshold" value="' . esc_attr( $v3_threshold ) . '" style="width:120px" />';
        echo '</p>';

        echo '</div>';
        echo '</td></tr>';

        echo '</table>';
        submit_button( $is_edit ? __( 'Update Form', 'trex-forms' ) : __( 'Create Form', 'trex-forms' ) );
        echo '</form></div>';
    }

    public function render_entries_page() {
        global $wpdb;
        echo '<div class="wrap"><h1>' . esc_html__( 'Form Entries', 'trex-forms' ) . '</h1>';

        $selected_form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;

        $forms = $wpdb->get_results( "SELECT id, name FROM `" . Trex_Forms::$forms_table . "` ORDER BY name" );
        if ( empty( $forms ) ) {
            echo '<p>' . esc_html__( 'No forms available.', 'trex-forms' ) . '</p></div>';
            return;
        }

        echo '<form method="get" action=""><input type="hidden" name="page" value="trex-forms-entries" />';
        echo '<p><label>' . esc_html__( 'Select Form:', 'trex-forms' ) . ' <select name="form_id" onchange="this.form.submit();">';
        echo '<option value="">' . esc_html__( '-- Choose --', 'trex-forms' ) . '</option>';
        foreach ( $forms as $f ) {
            $fid = (int) $f->id;
            $fname = esc_html( $f->name );
            $sel = ( $fid === $selected_form_id ) ? 'selected' : '';
            echo '<option value="' . $fid . '" ' . $sel . '>' . $fname . '</option>';
        }
        echo '</select></label></p>';
        echo '</form>';

        if ( $selected_form_id ) {
            $search_query = '';
            if ( isset( $_GET['s'] ) ) {
                $search_query = sanitize_text_field( $_GET['s'] );
            }

            if ( $search_query !== '' ) {
                $like    = '%' . $wpdb->esc_like( $search_query ) . '%';
                $entries = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `" . Trex_Forms::$entries_table . "` WHERE form_id = %d AND fields LIKE %s ORDER BY submitted_at DESC", $selected_form_id, $like ) );
            } else {
                $entries = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `" . Trex_Forms::$entries_table . "` WHERE form_id = %d ORDER BY submitted_at DESC", $selected_form_id ) );
            }

            $form       = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `" . Trex_Forms::$forms_table . "` WHERE id = %d", $selected_form_id ) );
            $field_defs = $form ? json_decode( $form->fields, true ) : array();

            echo '<form method="get" style="margin-top:20px;">';
            echo '<input type="hidden" name="page" value="trex-forms-entries" /><input type="hidden" name="form_id" value="' . $selected_form_id . '" />';
            echo '<p><input type="text" name="s" value="' . esc_attr( $search_query ) . '" placeholder="' . esc_attr__( 'Search entries', 'trex-forms' ) . '" /> ';
            echo '<input type="submit" class="button" value="' . esc_attr__( 'Search', 'trex-forms' ) . '" /></p>';
            echo '</form>';

            if ( $entries ) {
                $export_url = wp_nonce_url( admin_url( 'admin.php?page=trex-forms-entries&form_id=' . $selected_form_id . '&trex_export=1' . ( $search_query ? '&s=' . urlencode( $search_query ) : '' ) ), 'trex_export_csv' );
                echo '<p><a href="' . esc_url( $export_url ) . '" class="button button-secondary">' . esc_html__( 'Export CSV', 'trex-forms' ) . '</a></p>';
            }

            if ( isset( $_GET['trex_export'] ) && wp_verify_nonce( $_GET['_wpnonce'] ?? '', 'trex_export_csv' ) ) {
                if ( $entries ) {
                    header( 'Content-Type: text/csv; charset=utf-8' );
                    header( 'Content-Disposition: attachment; filename=form' . $selected_form_id . '-entries.csv' );
                    $output = fopen( 'php://output', 'w' );

                    $headers = array();
                    foreach ( $field_defs as $def ) {
                        $headers[] = $def['label'];
                    }
                    fputcsv( $output, $headers );

                    foreach ( $entries as $entry ) {
                        $data = json_decode( $entry->fields, true );
                        $row  = array();
                        if ( is_array( $data ) ) {
                            foreach ( $field_defs as $def ) {
                                $key   = $def['name'];
                                $value = '';
                                if ( isset( $data[ $key ] ) ) {
                                    $val = $data[ $key ];
                                    $value = is_array( $val ) ? implode( '; ', $val ) : $val;
                                }
                                $row[] = $value;
                            }
                        } else {
                            $row[] = maybe_serialize( $data );
                        }
                        fputcsv( $output, $row );
                    }
                    fclose( $output );
                    exit;
                }
            }

            if ( $entries ) {
                echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Entry ID', 'trex-forms' ) . '</th><th>' . esc_html__( 'Submitted', 'trex-forms' ) . '</th><th>' . esc_html__( 'Data', 'trex-forms' ) . '</th></tr></thead><tbody>';
                foreach ( $entries as $entry ) {
                    $entry_id   = (int) $entry->id;
                    $submitted  = esc_html( $entry->submitted_at );
                    $fields_data = json_decode( $entry->fields, true );
                    $data_display = '';

                    if ( is_array( $fields_data ) ) {
                        foreach ( $fields_data as $fname => $fvalue ) {
                            $label = $fname;
                            foreach ( $field_defs as $def ) {
                                if ( $def['name'] === $fname ) {
                                    $label = $def['label'];
                                    break;
                                }
                            }
                            if ( is_array( $fvalue ) ) {
                                $val_display = implode( ', ', array_map( 'esc_html', $fvalue ) );
                            } else {
                                if ( is_string( $fvalue ) && preg_match( '/^https?:\\/\\//', $fvalue ) ) {
                                    $val_display = '<a href="' . esc_url( $fvalue ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( basename( $fvalue ) ) . '</a>';
                                } else {
                                    $val_display = esc_html( $fvalue );
                                }
                            }
                            $data_display .= '<strong>' . esc_html( $label ) . ':</strong> ' . $val_display . '<br />';
                        }
                    } else {
                        $data_display = esc_html( $entry->fields );
                    }

                    echo '<tr><td>' . $entry_id . '</td><td>' . $submitted . '</td><td>' . $data_display . '</td></tr>';
                }
                echo '</tbody></table>';
            } else {
                echo '<p>' . esc_html__( 'No entries found for this form.', 'trex-forms' ) . '</p>';
            }
        }
        echo '</div>';
    }
}