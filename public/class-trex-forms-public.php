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
        // Enqueue public assets when shortcode is detected
        add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_assets' ) );
    }

    /**
     * Check if our form shortcode is present and enqueue needed assets.
     */
    public function maybe_enqueue_assets() {
        // We can enqueue assets when shortcode is found in post content, or always but only if shortcode exists on page.
        // Simpler approach: always enqueue on frontend, but only our minimal script and conditional loading of heavy libs like select2.
        // For optimization, one could scan post content for [trex_forms].
        wp_enqueue_style( 'trex_forms_public_css', TREX_FORMS_PLUGIN_URL . 'assets/css/trex-forms-public.css', array(), TREX_FORMS_VERSION );
        wp_enqueue_script( 'trex_forms_public_js', TREX_FORMS_PLUGIN_URL . 'assets/js/trex-forms-public.js', array( 'jquery' ), TREX_FORMS_VERSION, true );
        // Enqueue Select2 library for searchable dropdowns
        wp_enqueue_script( 'trex_select2', 'https://cdnjs.cloudflare.com/ajax/libs/select2/4.1.0-beta.1/js/select2.min.js', array('jquery'), '4.1.0', true );
        wp_enqueue_style( 'trex_select2_css', 'https://cdnjs.cloudflare.com/ajax/libs/select2/4.1.0-beta.1/css/select2.min.css', array(), '4.1.0' );
    }

    /**
     * Shortcode handler to render the form.
     *
     * @param array $atts Shortcode attributes (expects 'id').
     */
    public static function shortcode_handler( $atts ) {
        global $wpdb;
        $atts = shortcode_atts( array( 'id' => 0 ), $atts, 'trex_forms' );
        $form_id = intval( $atts['id'] );
        if ( ! $form_id ) {
            return '<p>' . esc_html__( 'Form not found.', 'trex-forms' ) . '</p>';
        }
        // Fetch form definition from database
        $form = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM `'. Trex_Forms::$forms_table .'` WHERE id = %d', $form_id ) );
        if ( ! $form ) {
            return '<p>' . esc_html__( 'Form not found.', 'trex-forms' ) . '</p>';
        }
        $fields = json_decode( $form->fields, true );
        $settings = json_decode( $form->settings, true );
        if ( ! $fields ) {
            return '<p>' . esc_html__( 'Form is not configured properly.', 'trex-forms' ) . '</p>';
        }

        $output = '';
        // Handle form submission
        $errors = array();
        $success = false;
        if ( $_SERVER['REQUEST_METHOD'] === 'POST' && isset( $_POST['trex_form_id'] ) && intval( $_POST['trex_form_id'] ) === $form_id ) {
            // Verify nonce
            if ( ! isset( $_POST['trex_forms_nonce'] ) || ! wp_verify_nonce( $_POST['trex_forms_nonce'], 'trex_form_submit_' . $form_id ) ) {
                $errors[] = __( 'Security check failed. Please try again.', 'trex-forms' );
            } else {
                // Validate required fields and specific types
                $submitted = array();
                foreach ( $fields as $field ) {
                    $fname = $field['name'];
                    $ftype = $field['type'];
                    $is_required = ! empty( $field['required'] );
                    $raw_value = null;
                    if ( $ftype === 'file' ) {
                        $raw_value = $_FILES[$fname] ?? null;
                    } else {
                        $raw_value = $_POST[$fname] ?? null;
                    }
                    // Check required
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
                    // If value present, do specific validation/sanitization
                    $value = null;
                    if ( $ftype === 'text' || $ftype === 'textarea' || $ftype === 'phone' || $ftype === 'consent' ) {
                        // consent checkbox (single): if not empty, set to '1' or 'on'
                        if ( $ftype === 'consent' ) {
                            $value = $raw_value ? '1' : ''; // it's required likely, so '1' if checked
                        } else {
                            $value = sanitize_text_field( wp_unslash( $raw_value ) );
                        }
                    } elseif ( $ftype === 'email' ) {
                        $val = sanitize_email( wp_unslash( $raw_value ) );
                        if ( $val && ! is_email( $val ) ) {
                            $errors[] = sprintf( __( '%s must be a valid email address.', 'trex-forms' ), $field['label'] );
                        }
                        $value = $val;
                    } elseif ( $ftype === 'select' || $ftype === 'select_search' || $ftype === 'radio' ) {
                        // Single selection fields
                        $val = sanitize_text_field( wp_unslash( $raw_value ) );
                        // Optionally, could check if in allowed options
                        $value = $val;
                    } elseif ( $ftype === 'checkbox' ) {
                        // Could be multiple values (array) or single if only one option
                        if ( is_array( $raw_value ) ) {
                            $vals = array();
                            foreach ( $raw_value as $rv ) {
                                $vals[] = sanitize_text_field( wp_unslash( $rv ) );
                            }
                            $value = $vals;
                        } else {
                            // single checkbox
                            $value = sanitize_text_field( wp_unslash( $raw_value ) );
                        }
                    } elseif ( $ftype === 'file' ) {
                        if ( $raw_value && ! isset( $raw_value['error'] ) ) {
                            $file = $raw_value;
                            // Use WordPress file handling
                            $upload_overrides = array( 'test_form' => false );
                            // Limit allowed mime types for security
                            $allowed_mimes = array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'pdf' => 'application/pdf', 'doc|docx' => 'application/msword' );
                            $upload_overrides['mimes'] = $allowed_mimes;
                            $movefile = wp_handle_upload( $file, $upload_overrides );
                            if ( $movefile && empty( $movefile['error'] ) ) {
                                $value = $movefile['url'];
                            } else {
                                $errors[] = sprintf( __( 'File upload for %s failed: %s', 'trex-forms' ), $field['label'], esc_html( $movefile['error'] ?? __( 'unknown error', 'trex-forms' ) ) );
                            }
                        }
                    }
                    $submitted[$fname] = $value;
                }
                // Check reCAPTCHA if enabled
                if ( ! $errors && ! empty( $settings['enable_captcha'] ) ) {
                    $recaptcha_secret = $settings['recaptcha_secret_key'] ?? '';
                    $recaptcha_response = $_POST['g-recaptcha-response'] ?? '';
                    if ( $recaptcha_secret && $recaptcha_response ) {
                        $verify = wp_remote_post( 'https://www.google.com/recaptcha/api/siteverify', array(
                            'body' => array(
                                'secret' => $recaptcha_secret,
                                'response' => $recaptcha_response,
                                'remoteip' => $_SERVER['REMOTE_ADDR']
                            )
                        ) );
                        if ( is_wp_error( $verify ) ) {
                            $errors[] = __( 'Captcha verification failed (unable to contact server).', 'trex-forms' );
                        } else {
                            $response_body = wp_remote_retrieve_body( $verify );
                            $result = json_decode( $response_body, true );
                            if ( empty( $result['success'] ) ) {
                                $errors[] = __( 'Captcha verification failed. Please try again.', 'trex-forms' );
                            }
                        }
                    } else {
                        $errors[] = __( 'Captcha verification failed (missing response).', 'trex-forms' );
                    }
                }
                // If no errors, save entry and send email
                if ( empty( $errors ) ) {
                    // Save to DB
                    $fields_json = wp_json_encode( $submitted );
                    $wpdb->insert( Trex_Forms::$entries_table, array(
                        'form_id' => $form_id,
                        'submitted_at' => current_time( 'mysql' ),
                        'fields' => $fields_json
                    ), array( '%d', '%s', '%s' ) );
                    // Send notification email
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
                            // Build message body with all fields
                            $message_lines = array();
                            foreach ( $fields as $field ) {
                                $fname = $field['name'];
                                $label = $field['label'];
                                $val = $submitted[$fname];
                                if ( is_array( $val ) ) {
                                    $val = implode( ', ', $val );
                                }
                                if ( $field['type'] === 'file' && $val ) {
                                    $val = $val; // could include link or path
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

        // Generate form HTML (or success message)
        if ( $success ) {
            $output .= '<div class="trex-success-message">' . esc_html__( 'Thank you! Your submission has been received.', 'trex-forms' ) . '</div>';
            return $output;
        }
        if ( $errors ) {
            $output .= '<div class="trex-error-message">';
            foreach ( $errors as $err ) {
                $output .= '<p>' . esc_html( $err ) . '</p>';
            }
            $output .= '</div>';
        }
        // Form HTML
        $output .= '<form class="trex-form" method="post" action="" enctype="multipart/form-data">';
        $output .= '<input type="hidden" name="trex_form_id" value="' . $form_id . '" />';
        // Nonce field
        $output .= wp_nonce_field( 'trex_form_submit_' . $form_id, 'trex_forms_nonce', true, false );
        foreach ( $fields as $field ) {
            $fname = $field['name'];
            $ftype = $field['type'];
            $label = esc_html( $field['label'] );
            $required = ! empty( $field['required'] );
            if ( $ftype === 'text' || $ftype === 'email' || $ftype === 'phone' || $ftype === 'textarea' ) {
                $type_attr = $ftype === 'phone' ? 'text' : $ftype;
                // If phone, use type="tel" for HTML5 maybe
                if ( $ftype === 'phone' ) {
                    $type_attr = 'tel';
                }
                if ( $ftype === 'textarea' ) {
                    $output .= '<p><label for="trex-' . $form_id . '-' . $fname . '">' . $label . ( $required ? ' *' : '' ) . '</label><br />';
                    $val = isset( $_POST[$fname] ) ? esc_textarea( wp_unslash( $_POST[$fname] ) ) : '';
                    $output .= '<textarea id="trex-' . $form_id . '-' . $fname . '" name="' . $fname . '" ' . ( $required ? 'required' : '' ) . '>' . $val . '</textarea></p>';
                } else {
                    $val = isset( $_POST[$fname] ) ? esc_attr( wp_unslash( $_POST[$fname] ) ) : '';
                    $output .= '<p><label for="trex-' . $form_id . '-' . $fname . '">' . $label . ( $required ? ' *' : '' ) . '</label><br />';
                    $output .= '<input type="' . $type_attr . '" id="trex-' . $form_id . '-' . $fname . '" name="' . $fname . '" value="' . $val . '" ' . ( $required ? 'required' : '' ) . ' /></p>';
                }
            } elseif ( $ftype === 'radio' || $ftype === 'checkbox' || $ftype === 'select' || $ftype === 'select_search' ) {
                $options = $field['options'] ?? array();
                if ( $ftype === 'radio' ) {
                    $output .= '<p><strong>' . $label . ( $required ? ' *' : '' ) . '</strong><br />';
                    foreach ( $options as $opt ) {
                        $opt_val = esc_attr( $opt );
                        $opt_label = esc_html( $opt );
                        $checked = ( isset( $_POST[$fname] ) && $_POST[$fname] === $opt_val ) ? 'checked' : '';
                        $output .= '<label><input type="radio" name="' . $fname . '" value="' . $opt_val . '" ' . $checked . ' ' . ( $required ? 'required' : '' ) . ' /> ' . $opt_label . '</label><br />';
                    }
                    $output .= '</p>';
                } elseif ( $ftype === 'checkbox' ) {
                    if ( ! empty( $options ) ) {
                        // Multiple checkboxes
                        $output .= '<p><strong>' . $label . ( $required ? ' *' : '' ) . '</strong><br />';
                        $posted_vals = $_POST[$fname] ?? array();
                        if ( ! is_array( $posted_vals ) ) {
                            $posted_vals = array( $posted_vals );
                        }
                        foreach ( $options as $opt ) {
                            $opt_val = esc_attr( $opt );
                            $opt_label = esc_html( $opt );
                            $checked = in_array( $opt_val, $posted_vals ) ? 'checked' : '';
                            $output .= '<label><input type="checkbox" name="' . $fname . '[]" value="' . $opt_val . '" ' . $checked . ' /> ' . $opt_label . '</label><br />';
                        }
                        $output .= '</p>';
                    } else {
                        // Single checkbox
                        $checked = isset( $_POST[$fname] ) && $_POST[$fname] ? 'checked' : '';
                        $output .= '<p><label><input type="checkbox" name="' . $fname . '" ' . $checked . ' /> ' . $label . ( $required ? ' *' : '' ) . '</label></p>';
                    }
                } elseif ( $ftype === 'select' || $ftype === 'select_search' ) {
                    // Select dropdown
                    $multiple = false;
                    $select_attr = '';
                    if ( $ftype === 'select_search' ) {
                        // Use a CSS class to target via JS for select2
                        $select_attr = ' class="trex-select2"';
                    }
                    $output .= '<p><label for="trex-' . $form_id . '-' . $fname . '">' . $label . ( $required ? ' *' : '' ) . '</label><br />';
                    $output .= '<select id="trex-' . $form_id . '-' . $fname . '" name="' . $fname . '"' . $select_attr . ' ' . ( $required ? 'required' : '' ) . '>';
                    $output .= '<option value="">' . esc_html__( '-- Select --', 'trex-forms' ) . '</option>';
                    $posted_val = $_POST[$fname] ?? '';
                    foreach ( $options as $opt ) {
                        $opt_val = esc_attr( $opt );
                        $opt_label = esc_html( $opt );
                        $selected = ( $posted_val === $opt_val ) ? 'selected' : '';
                        $output .= '<option value="' . $opt_val . '" ' . $selected . '>' . $opt_label . '</option>';
                    }
                    $output .= '</select></p>';
                }
            } elseif ( $ftype === 'file' ) {
                $output .= '<p><label for="trex-' . $form_id . '-' . $fname . '">' . $label . ( $required ? ' *' : '' ) . '</label><br />';
                $output .= '<input type="file" id="trex-' . $form_id . '-' . $fname . '" name="' . $fname . '" ' . ( $required ? 'required' : '' ) . ' /></p>';
            } elseif ( $ftype === 'consent' ) {
                // Consent checkbox (usually one option, always required by nature)
                $checked = isset( $_POST[$fname] ) ? 'checked' : '';
                $output .= '<p><label><input type="checkbox" name="' . $fname . '" ' . $checked . ' ' . ( $required ? 'required' : '' ) . ' /> ' . $label . ( $required ? ' *' : '' ) . '</label></p>';
            }
        }
        // If captcha enabled, output reCAPTCHA widget
        if ( ! empty( $settings['enable_captcha'] ) && ! empty( $settings['recaptcha_site_key'] ) ) {
            $site_key = esc_attr( $settings['recaptcha_site_key'] );
            $output .= '<div class="g-recaptcha" data-sitekey="' . $site_key . '"></div>';
            // include Google reCAPTCHA script
            $output .= '<script src="https://www.google.com/recaptcha/api.js" async defer></script>';
        }
        $output .= '<p><button type="submit" class="trex-submit-btn">' . esc_html__( 'Submit', 'trex-forms' ) . '</button></p>';
        $output .= '</form>';
        return $output;
    }
}