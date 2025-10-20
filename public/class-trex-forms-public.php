<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Trex_Forms_Public {

    public function __construct() {
        add_shortcode( 'trex_forms', array( $this, 'shortcode_handler' ) );
    }

    private function enqueue_frontend_assets( $with_select2 = false ) {
        wp_enqueue_style( 'trex_forms_public_css', TREX_FORMS_PLUGIN_URL . 'assets/css/trex-forms-public.css', array(), TREX_FORMS_VERSION );
        wp_enqueue_script( 'trex_forms_public_js', TREX_FORMS_PLUGIN_URL . 'assets/js/trex-forms-public.js', array( 'jquery' ), TREX_FORMS_VERSION, true );

        if ( $with_select2 ) {
            wp_enqueue_style( 'trex_select2_css', 'https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css', array(), '4.0.13' );
            // Bootstrap 5 theme for Select2
            wp_enqueue_style( 'trex_select2_bootstrap5', 'https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css', array( 'trex_select2_css' ), '1.3.0' );

            wp_enqueue_script( 'trex_select2_js', 'https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/js/select2.min.js', array( 'jquery' ), '4.0.13', true );
        }
    }

    public function shortcode_handler( $atts ) {
        global $wpdb;

        $atts    = shortcode_atts( array( 'id' => 0 ), $atts, 'trex_forms' );
        $form_id = (int) $atts['id'];

        if ( ! $form_id ) {
            return '<div class="trex-form"><div class="trex-error-message" role="alert">' . esc_html__( 'Form not found.', 'trex-forms' ) . '</div></div>';
        }

        $form = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM `' . Trex_Forms::$forms_table . '` WHERE id = %d', $form_id ) );
        if ( ! $form ) {
            return '<div class="trex-form"><div class="trex-error-message" role="alert">' . esc_html__( 'Form not found.', 'trex-forms' ) . '</div></div>';
        }

        $fields   = json_decode( $form->fields, true );
        $settings = json_decode( $form->settings, true );

        if ( ! is_array( $fields ) ) {
            return '<div class="trex-form"><div class="trex-error-message" role="alert">' . esc_html__( 'Form is not configured properly.', 'trex-forms' ) . '</div></div>';
        }

        $needs_select2 = false;
        foreach ( $fields as $f ) {
            if ( isset( $f['type'] ) && $f['type'] === 'select_search' ) { $needs_select2 = true; break; }
        }
        $this->enqueue_frontend_assets( $needs_select2 );

        $errors        = array();  // global error messages
        $field_errors  = array();  // per-field errors
        $submitted_map = array();  // sanitized submitted data

        $captcha_enabled = ! empty( $settings['enable_captcha'] );
        $captcha_type    = $settings['captcha_type'] ?? 'v2_checkbox';

        if ( $_SERVER['REQUEST_METHOD'] === 'POST' && isset( $_POST['trex_form_id'] ) && (int) $_POST['trex_form_id'] === $form_id ) {
            if ( ! isset( $_POST['trex_forms_nonce'] ) || ! wp_verify_nonce( $_POST['trex_forms_nonce'], 'trex_form_submit_' . $form_id ) ) {
                $errors[] = __( 'Security check failed. Please try again.', 'trex-forms' );
            } else {
                foreach ( $fields as $field ) {
                    $fname       = $field['name'];
                    $ftype       = $field['type'];
                    $is_required = ! empty( $field['required'] );

                    $raw_value = ( $ftype === 'file' ) ? ( $_FILES[ $fname ] ?? null ) : ( $_POST[ $fname ] ?? null );

                    // Required validation
                    if ( $is_required ) {
                        $empty = false;
                        if ( $ftype === 'file' ) {
                            $empty = empty( $raw_value['name'] );
                        } else {
                            $empty = ( $raw_value === null || $raw_value === '' || ( is_array( $raw_value ) && count( $raw_value ) === 0 ) );
                        }
                        if ( $empty ) {
                            $field_errors[ $fname ] = sprintf( __( '%s is required.', 'trex-forms' ), $field['label'] );
                            continue; // go next field
                        }
                    }

                    // Sanitize & Type checks
                    $value = null;
                    if ( in_array( $ftype, array( 'text','textarea','phone','consent' ), true ) ) {
                        $value = ( $ftype === 'consent' ) ? ( $raw_value ? '1' : '' ) : sanitize_text_field( wp_unslash( $raw_value ) );
                    } elseif ( 'email' === $ftype ) {
                        $val = sanitize_email( wp_unslash( $raw_value ) );
                        if ( $val && ! is_email( $val ) ) {
                            $field_errors[ $fname ] = sprintf( __( '%s must be a valid email address.', 'trex-forms' ), $field['label'] );
                        }
                        $value = $val;
                    } elseif ( in_array( $ftype, array( 'select','select_search','radio' ), true ) ) {
                        $value = sanitize_text_field( wp_unslash( $raw_value ) );
                    } elseif ( 'checkbox' === $ftype ) {
                        if ( is_array( $raw_value ) ) {
                            $vals = array();
                            foreach ( $raw_value as $rv ) {
                                $vals[] = sanitize_text_field( wp_unslash( $rv ) );
                            }
                            $value = $vals;
                        } else {
                            $value = sanitize_text_field( wp_unslash( $raw_value ) );
                        }
                    } elseif ( 'file' === $ftype ) {
                        if ( $raw_value && ! isset( $raw_value['error'] ) ) {
                            $upload_overrides = array(
                                'test_form' => false,
                                'mimes'     => array(
                                    'jpg|jpeg|jpe' => 'image/jpeg',
                                    'png'         => 'image/png',
                                    'gif'         => 'image/gif',
                                    'pdf'         => 'application/pdf',
                                    'doc|docx'    => 'application/msword',
                                ),
                            );
                            $movefile = wp_handle_upload( $raw_value, $upload_overrides );
                            if ( $movefile && empty( $movefile['error'] ) ) {
                                $value = $movefile['url'];
                            } else {
                                $field_errors[ $fname ] = sprintf( __( 'File upload failed: %s', 'trex-forms' ), esc_html( $movefile['error'] ?? __( 'unknown error', 'trex-forms' ) ) );
                            }
                        }
                    }

                    $submitted_map[ $fname ] = $value;
                }

                // reCAPTCHA verification
                if ( $captcha_enabled && empty( $errors ) && empty( $field_errors ) ) {
                    $site_key   = $settings['recaptcha_site_key'] ?? '';
                    $secret_key = $settings['recaptcha_secret_key'] ?? '';
                    if ( empty( $site_key ) || empty( $secret_key ) ) {
                        $errors[] = __( 'Captcha misconfiguration: missing site key or secret key.', 'trex-forms' );
                    } else {
                        if ( $captcha_type === 'v2_checkbox' ) {
                            $recaptcha_response = $_POST['g-recaptcha-response'] ?? '';
                            if ( empty( $recaptcha_response ) ) {
                                $errors[] = __( 'Captcha verification failed: missing response.', 'trex-forms' );
                            } else {
                                $verify = wp_remote_post( 'https://www.google.com/recaptcha/api/siteverify', array(
                                    'body' => array(
                                        'secret'   => $secret_key,
                                        'response' => $recaptcha_response,
                                        'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
                                    ),
                                ) );
                                if ( is_wp_error( $verify ) ) {
                                    $errors[] = __( 'Captcha verification failed (network error).', 'trex-forms' );
                                } else {
                                    $result = json_decode( wp_remote_retrieve_body( $verify ), true );
                                    if ( empty( $result['success'] ) ) {
                                        $errors[] = __( 'Captcha verification failed. Please try again.', 'trex-forms' );
                                    }
                                }
                            }
                        } else {
                            // v3
                            $token     = $_POST['trex_recaptcha_v3_token'] ?? '';
                            $threshold = isset( $settings['recaptcha_v3_threshold'] ) ? floatval( $settings['recaptcha_v3_threshold'] ) : 0.5;
                            if ( empty( $token ) ) {
                                $errors[] = __( 'Captcha verification failed: missing token.', 'trex-forms' );
                            } else {
                                $verify = wp_remote_post( 'https://www.google.com/recaptcha/api/siteverify', array(
                                    'body' => array(
                                        'secret'   => $secret_key,
                                        'response' => $token,
                                        'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
                                    ),
                                ) );
                                if ( is_wp_error( $verify ) ) {
                                    $errors[] = __( 'Captcha verification failed (network error).', 'trex-forms' );
                                } else {
                                    $result = json_decode( wp_remote_retrieve_body( $verify ), true );
                                    if ( empty( $result['success'] ) ) {
                                        $errors[] = __( 'Captcha verification failed. Please try again.', 'trex-forms' );
                                    } else {
                                        // Check score
                                        if ( isset( $result['score'] ) && $result['score'] < $threshold ) {
                                            $errors[] = __( 'Captcha score too low. Please try again.', 'trex-forms' );
                                        }
                                    }
                                }
                            }
                        }
                    }
                }

                if ( empty( $errors ) && empty( $field_errors ) ) {
                    $fields_json = wp_json_encode( $submitted_map );
                    $wpdb->insert(
                        Trex_Forms::$entries_table,
                        array(
                            'form_id'      => $form_id,
                            'submitted_at' => current_time( 'mysql' ),
                            'fields'       => $fields_json,
                        ),
                        array( '%d', '%s', '%s' )
                    );

                    // Notifications
                    $emails = isset( $settings['notification_emails'] ) ? $settings['notification_emails'] : '';
                    if ( $emails ) {
                        $to = array();
                        foreach ( explode( ',', $emails ) as $e ) {
                            $email = sanitize_email( trim( $e ) );
                            if ( $email ) $to[] = $email;
                        }
                        if ( ! empty( $to ) ) {
                            $subject = sprintf( __( 'New form submission: %s', 'trex-forms' ), $form->name );
                            $message_lines = array();
                            foreach ( $fields as $field ) {
                                $fname = $field['name'];
                                $label = $field['label'];
                                $val   = $submitted_map[ $fname ] ?? '';
                                if ( is_array( $val ) ) $val = implode( ', ', $val );
                                $message_lines[] = $label . ': ' . $val;
                            }
                            $message = implode( "\r\n", $message_lines );
                            wp_mail( $to, $subject, $message );
                        }
                    }

                    // Success UI
                    return '<div class="trex-form"><div class="trex-success-message" role="status" aria-live="polite">' . esc_html__( 'Thank you! Your submission has been received.', 'trex-forms' ) . '</div></div>';
                }
            }
        }

        // Build form UI
        $out  = '<div class="trex-form">';
        if ( ! empty( $errors ) ) {
            $out .= '<div class="trex-error-message" role="alert" aria-live="assertive">';
            foreach ( $errors as $err ) { $out .= '<p>' . esc_html( $err ) . '</p>'; }
            $out .= '</div>';
        }

        $out .= '<form method="post" action="" enctype="multipart/form-data" ' . ( $captcha_enabled && $captcha_type === 'v3' ? 'data-trex-recaptcha-v3="1" data-sitekey="' . esc_attr( $settings['recaptcha_site_key'] ?? '' ) . '"' : '' ) . '>';
        $out .= '<input type="hidden" name="trex_form_id" value="' . $form_id . '" />';
        $out .= wp_nonce_field( 'trex_form_submit_' . $form_id, 'trex_forms_nonce', true, false );

        foreach ( $fields as $field ) {
            $fname    = $field['name'];
            $ftype    = $field['type'];
            $label    = esc_html( $field['label'] );
            $required = ! empty( $field['required'] );

            $err_msg  = $field_errors[ $fname ] ?? '';
            $err_cls  = $err_msg ? ' trex-has-error' : '';

            $out .= '<div class="trex-form-field' . $err_cls . '">';

            if ( in_array( $ftype, array( 'text', 'email', 'phone', 'textarea' ), true ) ) {
                $type_attr = ( 'phone' === $ftype ) ? 'tel' : $ftype;

                if ( 'textarea' === $ftype ) {
                    $val = isset( $_POST[ $fname ] ) ? esc_textarea( wp_unslash( $_POST[ $fname ] ) ) : '';
                    $out .= '<label for="trex-' . $form_id . '-' . $fname . '">' . $label . ( $required ? ' *' : '' ) . '</label>';
                    $out .= '<textarea id="trex-' . $form_id . '-' . $fname . '" name="' . esc_attr( $fname ) . '" ' . ( $required ? 'required' : '' ) . '>' . $val . '</textarea>';
                } else {
                    $val = isset( $_POST[ $fname ] ) ? esc_attr( wp_unslash( $_POST[ $fname ] ) ) : '';
                    $out .= '<label for="trex-' . $form_id . '-' . $fname . '">' . $label . ( $required ? ' *' : '' ) . '</label>';
                    $out .= '<input type="' . esc_attr( $type_attr ) . '" id="trex-' . $form_id . '-' . $fname . '" name="' . esc_attr( $fname ) . '" value="' . $val . '" ' . ( $required ? 'required' : '' ) . ' />';
                }
            } elseif ( 'radio' === $ftype ) {
                $options = $field['options'] ?? array();
                $out .= '<span class="trex-fieldset-label">' . $label . ( $required ? ' *' : '' ) . '</span>';
                foreach ( $options as $opt ) {
                    $opt_val   = esc_attr( $opt );
                    $opt_label = esc_html( $opt );
                    $checked   = ( isset( $_POST[ $fname ] ) && $_POST[ $fname ] === $opt_val ) ? 'checked' : '';
                    $out .= '<label class="trex-inline"><input type="radio" name="' . esc_attr( $fname ) . '" value="' . $opt_val . '" ' . $checked . ' ' . ( $required ? 'required' : '' ) . '> ' . $opt_label . '</label>';
                }
            } elseif ( 'checkbox' === $ftype ) {
                $options = $field['options'] ?? array();
                if ( ! empty( $options ) ) {
                    $out .= '<span class="trex-fieldset-label">' . $label . ( $required ? ' *' : '' ) . '</span>';
                    $posted_vals = $_POST[ $fname ] ?? array();
                    if ( ! is_array( $posted_vals ) ) $posted_vals = array( $posted_vals );
                    foreach ( $options as $opt ) {
                        $opt_val   = esc_attr( $opt );
                        $opt_label = esc_html( $opt );
                        $checked   = in_array( $opt_val, $posted_vals, true ) ? 'checked' : '';
                        $out .= '<label class="trex-inline"><input type="checkbox" name="' . esc_attr( $fname ) . '[]" value="' . $opt_val . '" ' . $checked . '> ' . $opt_label . '</label>';
                    }
                } else {
                    $checked = isset( $_POST[ $fname ] ) && $_POST[ $fname ] ? 'checked' : '';
                    $out .= '<label><input type="checkbox" name="' . esc_attr( $fname ) . '" ' . $checked . ' ' . ( $required ? 'required' : '' ) . '> ' . $label . ( $required ? ' *' : '' ) . '</label>';
                }
            } elseif ( in_array( $ftype, array( 'select', 'select_search' ), true ) ) {
                $options       = $field['options'] ?? array();
                $is_searchable = ( 'select_search' === $ftype );
                $select_cls    = $is_searchable ? ' class="trex-select2"' : '';
                $out .= '<label for="trex-' . $form_id . '-' . $fname . '">' . $label . ( $required ? ' *' : '' ) . '</label>';
                $out .= '<select id="trex-' . $form_id . '-' . $fname . '" name="' . esc_attr( $fname ) . '"' . $select_cls . ' data-placeholder="' . esc_attr__( '-- Select --', 'trex-forms' ) . '" ' . ( $required ? 'required' : '' ) . '>';
                $out .= '<option value="">' . esc_html__( '-- Select --', 'trex-forms' ) . '</option>';
                $posted_val = $_POST[ $fname ] ?? '';
                foreach ( $options as $opt ) {
                    $opt_val   = esc_attr( $opt );
                    $opt_label = esc_html( $opt );
                    $selected  = ( $posted_val === $opt_val ) ? 'selected' : '';
                    $out .= '<option value="' . $opt_val . '" ' . $selected . '>' . $opt_label . '</option>';
                }
                $out .= '</select>';
            } elseif ( 'file' === $ftype ) {
                $out .= '<label for="trex-' . $form_id . '-' . $fname . '">' . $label . ( $required ? ' *' : '' ) . '</label>';
                $out .= '<input type="file" id="trex-' . $form_id . '-' . $fname . '" name="' . esc_attr( $fname ) . '" ' . ( $required ? 'required' : '' ) . ' />';
            } elseif ( 'consent' === $ftype ) {
                $checked = isset( $_POST[ $fname ] ) ? 'checked' : '';
                $out .= '<label class="trex-inline"><input type="checkbox" name="' . esc_attr( $fname ) . '" ' . $checked . ' ' . ( $required ? 'required' : '' ) . '> ' . $label . ( $required ? ' *' : '' ) . '</label>';
            }

            // Per-field error help
            if ( $err_msg ) {
                $out .= '<div class="trex-field-error-text" role="alert">' . esc_html( $err_msg ) . '</div>';
            }

            $out .= '</div>'; // .trex-form-field
        }

        // Captcha widget or v3 token holder
        if ( $captcha_enabled ) {
            $site_key = esc_attr( $settings['recaptcha_site_key'] ?? '' );

            if ( $captcha_type === 'v2_checkbox' && ! empty( $site_key ) ) {
                $out .= '<div class="trex-form-field">';
                $out .= '<div class="g-recaptcha" data-sitekey="' . $site_key . '"></div>';
                $out .= '</div>';
                $out .= '<script src="https://www.google.com/recaptcha/api.js" async defer></script>';
            } elseif ( $captcha_type === 'v3' && ! empty( $site_key ) ) {
                // v3 needs a hidden token field
                $out .= '<input type="hidden" name="trex_recaptcha_v3_token" value="" />';
                // Load v3 API once per page (render=sitekey)
                $out .= '<script src="https://www.google.com/recaptcha/api.js?render=' . $site_key . '" async defer></script>';
                // JS glue handled in trex-forms-public.js
            }
        }

        $out .= '<div class="trex-form-actions"><button type="submit" class="trex-submit-btn">' . esc_html__( 'Submit', 'trex-forms' ) . '</button></div>';
        $out .= '</form>';
        $out .= '<script>(function(){document.dispatchEvent(new CustomEvent("trex_forms_rendered"));})();</script>';
        $out .= '</div>';

        return $out;
    }
}