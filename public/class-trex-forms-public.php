<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Public-facing class for Trex Forms.
 * Handles the form shortcode display and submission processing.
 */
class Trex_Forms_Public {

    public function __construct() {
        // Register shortcode here (method is non-static)
        add_shortcode( 'trex_forms', array( $this, 'shortcode_handler' ) );
    }

    /**
     * Enqueue front-end assets. Conditionally load Select2 when needed.
     *
     * @param bool $with_select2 Whether to enqueue Select2.
     */
    private function enqueue_frontend_assets( $with_select2 = false ) {
        wp_enqueue_style( 'trex_forms_public_css', TREX_FORMS_PLUGIN_URL . 'assets/css/trex-forms-public.css', array(), TREX_FORMS_VERSION );
        wp_enqueue_script( 'trex_forms_public_js', TREX_FORMS_PLUGIN_URL . 'assets/js/trex-forms-public.js', array( 'jquery' ), TREX_FORMS_VERSION, true );

        if ( $with_select2 ) {
            // Stable Select2 v4.0.13
            wp_enqueue_style(
                'trex_select2_css',
                'https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css',
                array(),
                '4.0.13'
            );
            wp_enqueue_script(
                'trex_select2_js',
                'https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/js/select2.min.js',
                array( 'jquery' ),
                '4.0.13',
                true
            );
        }
    }

    /**
     * Shortcode handler to render the form.
     *
     * @param array $atts Shortcode attributes (expects 'id').
     */
    public function shortcode_handler( $atts ) {
        global $wpdb;

        $atts    = shortcode_atts( array( 'id' => 0 ), $atts, 'trex_forms' );
        $form_id = (int) $atts['id'];

        if ( ! $form_id ) {
            return '<p>' . esc_html__( 'Form not found.', 'trex-forms' ) . '</p>';
        }

        $form = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM `' . Trex_Forms::$forms_table . '` WHERE id = %d', $form_id ) );
        if ( ! $form ) {
            return '<p>' . esc_html__( 'Form not found.', 'trex-forms' ) . '</p>';
        }

        $fields   = json_decode( $form->fields, true );
        $settings = json_decode( $form->settings, true );

        if ( ! is_array( $fields ) ) {
            return '<p>' . esc_html__( 'Form is not configured properly.', 'trex-forms' ) . '</p>';
        }

        // Detect searchable selects
        $needs_select2 = false;
        foreach ( $fields as $f ) {
            if ( isset( $f['type'] ) && $f['type'] === 'select_search' ) {
                $needs_select2 = true;
                break;
            }
        }
        $this->enqueue_frontend_assets( $needs_select2 );

        $errors  = array();
        $success = false;

        if ( $_SERVER['REQUEST_METHOD'] === 'POST' && isset( $_POST['trex_form_id'] ) && (int) $_POST['trex_form_id'] === $form_id ) {
            if ( ! isset( $_POST['trex_forms_nonce'] ) || ! wp_verify_nonce( $_POST['trex_forms_nonce'], 'trex_form_submit_' . $form_id ) ) {
                $errors[] = __( 'Security check failed. Please try again.', 'trex-forms' );
            } else {
                $submitted = array();

                foreach ( $fields as $field ) {
                    $fname       = $field['name'];
                    $ftype       = $field['type'];
                    $is_required = ! empty( $field['required'] );
                    $raw_value   = ( $ftype === 'file' ) ? ( $_FILES[ $fname ] ?? null ) : ( $_POST[ $fname ] ?? null );

                    if ( $is_required ) {
                        if ( $ftype === 'file' ) {
                            if ( empty( $raw_value['name'] ) ) {
                                $errors[] = sprintf( __( '%s is required.', 'trex-forms' ), $field['label'] );
                                continue;
                            }
                        } else {
                            if ( $raw_value === null || $raw_value === '' || ( is_array( $raw_value ) && count( $raw_value ) === 0 ) ) {
                                $errors[] = sprintf( __( '%s is required.', 'trex-forms' ), $field['label'] );
                                continue;
                            }
                        }
                    }

                    $value = null;
                    if ( in_array( $ftype, array( 'text', 'textarea', 'phone', 'consent' ), true ) ) {
                        $value = ( 'consent' === $ftype ) ? ( $raw_value ? '1' : '' ) : sanitize_text_field( wp_unslash( $raw_value ) );
                    } elseif ( 'email' === $ftype ) {
                        $val = sanitize_email( wp_unslash( $raw_value ) );
                        if ( $val && ! is_email( $val ) ) {
                            $errors[] = sprintf( __( '%s must be a valid email address.', 'trex-forms' ), $field['label'] );
                        }
                        $value = $val;
                    } elseif ( in_array( $ftype, array( 'select', 'select_search', 'radio' ), true ) ) {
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
                            $file = $raw_value;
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
                            $movefile = wp_handle_upload( $file, $upload_overrides );
                            if ( $movefile && empty( $movefile['error'] ) ) {
                                $value = $movefile['url'];
                            } else {
                                $errors[] = sprintf( __( 'File upload for %s failed: %s', 'trex-forms' ), $field['label'], esc_html( $movefile['error'] ?? __( 'unknown error', 'trex-forms' ) ) );
                            }
                        }
                    }

                    $submitted[ $fname ] = $value;
                }

                // reCAPTCHA verification (v2 checkbox)
                if ( empty( $errors ) && ! empty( $settings['enable_captcha'] ) ) {
                    $recaptcha_secret   = $settings['recaptcha_secret_key'] ?? '';
                    $recaptcha_response = $_POST['g-recaptcha-response'] ?? '';
                    if ( $recaptcha_secret && $recaptcha_response ) {
                        $verify = wp_remote_post( 'https://www.google.com/recaptcha/api/siteverify', array(
                            'body' => array(
                                'secret'   => $recaptcha_secret,
                                'response' => $recaptcha_response,
                                'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
                            ),
                        ) );
                        if ( is_wp_error( $verify ) ) {
                            $errors[] = __( 'Captcha verification failed (unable to contact server).', 'trex-forms' );
                        } else {
                            $response_body = wp_remote_retrieve_body( $verify );
                            $result        = json_decode( $response_body, true );
                            if ( empty( $result['success'] ) ) {
                                $errors[] = __( 'Captcha verification failed. Please try again.', 'trex-forms' );
                            }
                        }
                    } else {
                        $errors[] = __( 'Captcha verification failed (missing response).', 'trex-forms' );
                    }
                }

                if ( empty( $errors ) ) {
                    $fields_json = wp_json_encode( $submitted );
                    $wpdb->insert(
                        Trex_Forms::$entries_table,
                        array(
                            'form_id'      => $form_id,
                            'submitted_at' => current_time( 'mysql' ),
                            'fields'       => $fields_json,
                        ),
                        array( '%d', '%s', '%s' )
                    );

                    $emails = isset( $settings['notification_emails'] ) ? $settings['notification_emails'] : '';
                    if ( $emails ) {
                        $to = array();
                        foreach ( explode( ',', $emails ) as $e ) {
                            $email = sanitize_email( trim( $e ) );
                            if ( $email ) {
                                $to[] = $email;
                            }
                        }
                        if ( ! empty( $to ) ) {
                            $subject = sprintf( __( 'New form submission: %s', 'trex-forms' ), $form->name );
                            $message_lines = array();
                            foreach ( $fields as $field ) {
                                $fname = $field['name'];
                                $label = $field['label'];
                                $val   = $submitted[ $fname ] ?? '';
                                if ( is_array( $val ) ) {
                                    $val = implode( ', ', $val );
                                }
                                $message_lines[] = $label . ': ' . $val;
                            }
                            $message = implode( "\r\n", $message_lines );
                            wp_mail( $to, $subject, $message );
                        }
                    }

                    $success = true;
                }
            }
        }

        $output = '';
        if ( $success ) {
            $output .= '<div class="trex-success-message">' . esc_html__( 'Thank you! Your submission has been received.', 'trex-forms' ) . '</div>';
            return $output;
        }

        if ( ! empty( $errors ) ) {
            $output .= '<div class="trex-error-message">';
            foreach ( $errors as $err ) {
                $output .= '<p>' . esc_html( $err ) . '</p>';
            }
            $output .= '</div>';
        }

        $output .= '<form class="trex-form" method="post" action="" enctype="multipart/form-data">';
        $output .= '<input type="hidden" name="trex_form_id" value="' . $form_id . '" />';
        $output .= wp_nonce_field( 'trex_form_submit_' . $form_id, 'trex_forms_nonce', true, false );

        foreach ( $fields as $field ) {
            $fname    = $field['name'];
            $ftype    = $field['type'];
            $label    = esc_html( $field['label'] );
            $required = ! empty( $field['required'] );

            if ( in_array( $ftype, array( 'text', 'email', 'phone', 'textarea' ), true ) ) {
                $type_attr = ( 'phone' === $ftype ) ? 'tel' : $ftype;

                if ( 'textarea' === $ftype ) {
                    $val = isset( $_POST[ $fname ] ) ? esc_textarea( wp_unslash( $_POST[ $fname ] ) ) : '';
                    $output .= '<p><label for="trex-' . $form_id . '-' . $fname . '">' . $label . ( $required ? ' *' : '' ) . '</label><br />';
                    $output .= '<textarea id="trex-' . $form_id . '-' . $fname . '" name="' . esc_attr( $fname ) . '" ' . ( $required ? 'required' : '' ) . '>' . $val . '</textarea></p>';
                } else {
                    $val = isset( $_POST[ $fname ] ) ? esc_attr( wp_unslash( $_POST[ $fname ] ) ) : '';
                    $output .= '<p><label for="trex-' . $form_id . '-' . $fname . '">' . $label . ( $required ? ' *' : '' ) . '</label><br />';
                    $output .= '<input type="' . esc_attr( $type_attr ) . '" id="trex-' . $form_id . '-' . $fname . '" name="' . esc_attr( $fname ) . '" value="' . $val . '" ' . ( $required ? 'required' : '' ) . ' /></p>';
                }
            } elseif ( in_array( $ftype, array( 'radio', 'checkbox', 'select', 'select_search' ), true ) ) {
                $options = $field['options'] ?? array();

                if ( 'radio' === $ftype ) {
                    $output .= '<p><strong>' . $label . ( $required ? ' *' : '' ) . '</strong><br />';
                    foreach ( $options as $opt ) {
                        $opt_val   = esc_attr( $opt );
                        $opt_label = esc_html( $opt );
                        $checked   = ( isset( $_POST[ $fname ] ) && $_POST[ $fname ] === $opt_val ) ? 'checked' : '';
                        $output   .= '<label><input type="radio" name="' . esc_attr( $fname ) . '" value="' . $opt_val . '" ' . $checked . ' ' . ( $required ? 'required' : '' ) . ' /> ' . $opt_label . '</label><br />';
                    }
                    $output .= '</p>';
                } elseif ( 'checkbox' === $ftype ) {
                    if ( ! empty( $options ) ) {
                        $output .= '<p><strong>' . $label . ( $required ? ' *' : '' ) . '</strong><br />';
                        $posted_vals = $_POST[ $fname ] ?? array();
                        if ( ! is_array( $posted_vals ) ) {
                            $posted_vals = array( $posted_vals );
                        }
                        foreach ( $options as $opt ) {
                            $opt_val   = esc_attr( $opt );
                            $opt_label = esc_html( $opt );
                            $checked   = in_array( $opt_val, $posted_vals, true ) ? 'checked' : '';
                            $output   .= '<label><input type="checkbox" name="' . esc_attr( $fname ) . '[]" value="' . $opt_val . '" ' . $checked . ' /> ' . $opt_label . '</label><br />';
                        }
                        $output .= '</p>';
                    } else {
                        $checked = isset( $_POST[ $fname ] ) && $_POST[ $fname ] ? 'checked' : '';
                        $output .= '<p><label><input type="checkbox" name="' . esc_attr( $fname ) . '" ' . $checked . ' /> ' . $label . ( $required ? ' *' : '' ) . '</label></p>';
                    }
                } elseif ( in_array( $ftype, array( 'select', 'select_search' ), true ) ) {
                    $is_searchable = ( 'select_search' === $ftype );
                    $select_cls    = $is_searchable ? ' class="trex-select2"' : '';
                    $output       .= '<p><label for="trex-' . $form_id . '-' . $fname . '">' . $label . ( $required ? ' *' : '' ) . '</label><br />';
                    $output       .= '<select id="trex-' . $form_id . '-' . $fname . '" name="' . esc_attr( $fname ) . '"' . $select_cls . ' data-placeholder="' . esc_attr__( '-- Select --', 'trex-forms' ) . '" ' . ( $required ? 'required' : '' ) . '>';
                    $output       .= '<option value="">' . esc_html__( '-- Select --', 'trex-forms' ) . '</option>';
                    $posted_val    = $_POST[ $fname ] ?? '';
                    foreach ( $options as $opt ) {
                        $opt_val   = esc_attr( $opt );
                        $opt_label = esc_html( $opt );
                        $selected  = ( $posted_val === $opt_val ) ? 'selected' : '';
                        $output   .= '<option value="' . $opt_val . '" ' . $selected . '>' . $opt_label . '</option>';
                    }
                    $output .= '</select></p>';
                }
            } elseif ( 'file' === $ftype ) {
                $output .= '<p><label for="trex-' . $form_id . '-' . $fname . '">' . $label . ( $required ? ' *' : '' ) . '</label><br />';
                $output .= '<input type="file" id="trex-' . $form_id . '-' . $fname . '" name="' . esc_attr( $fname ) . '" ' . ( $required ? 'required' : '' ) . ' /></p>';
            } elseif ( 'consent' === $ftype ) {
                $checked = isset( $_POST[ $fname ] ) ? 'checked' : '';
                $output .= '<p><label><input type="checkbox" name="' . esc_attr( $fname ) . '" ' . $checked . ' ' . ( $required ? 'required' : '' ) . ' /> ' . $label . ( $required ? ' *' : '' ) . '</label></p>';
            }
        }

        if ( ! empty( $settings['enable_captcha'] ) && ! empty( $settings['recaptcha_site_key'] ) ) {
            $site_key = esc_attr( $settings['recaptcha_site_key'] );
            $output  .= '<div class="g-recaptcha" data-sitekey="' . $site_key . '"></div>';
            $output  .= '<script src="https://www.google.com/recaptcha/api.js" async defer></script>';
        }

        $output .= '<p><button type="submit" class="trex-submit-btn">' . esc_html__( 'Submit', 'trex-forms' ) . '</button></p>';
        $output .= '</form>';

        // Notify JS that form HTML is now present (for Select2 init, etc.)
        $output .= '<script>(function(){document.dispatchEvent(new CustomEvent("trex_forms_rendered"));})();</script>';

        return $output;
    }
}