<?php
/**
 * Email system: templates, sending, and logging.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Email {

    /** Reason the last wp_mail() failed, captured from the wp_mail_failed action. */
    private static $last_error = '';

    public static function init() {
        // Remember why a send failed so the Email Log shows the real reason, not just "false".
        add_action( 'wp_mail_failed', function ( $err ) {
            self::$last_error = is_wp_error( $err ) ? $err->get_error_message() : (string) $err;
        } );
    }

    /**
     * A call-to-action button that renders the same in Outlook for Windows (Word engine),
     * which ignores padding and border-radius on <a>. The padding lives on a table cell,
     * with a VML fallback for Outlook so the button keeps its shape and colour.
     */
    public static function button( $url, $text, $color = '#7C3AED' ) {
        $url  = esc_url( $url );
        $text = esc_html( $text );
        return "
            <table role='presentation' border='0' cellpadding='0' cellspacing='0' style='margin:0 auto;'>
                <tr>
                    <td align='center' bgcolor='{$color}' style='background:{$color}; border-radius:8px; mso-padding-alt:0;'>
                        <!--[if mso]>
                        <v:roundrect xmlns:v='urn:schemas-microsoft-com:vml' xmlns:w='urn:schemas-microsoft-com:office:word' href='{$url}' style='height:46px;v-text-anchor:middle;width:260px;' arcsize='18%' stroke='f' fillcolor='{$color}'>
                            <w:anchorlock/>
                            <center style='color:#ffffff;font-family:Arial,sans-serif;font-size:15px;font-weight:bold;'>{$text}</center>
                        </v:roundrect>
                        <![endif]-->
                        <!--[if !mso]><!-->
                        <a href='{$url}' style='display:inline-block; padding:14px 32px; color:#ffffff; font-family:\"Helvetica Neue\", Arial, sans-serif; font-size:15px; font-weight:700; line-height:18px; text-decoration:none; border-radius:8px; background:{$color}; mso-hide:all;'>{$text}</a>
                        <!--<![endif]-->
                    </td>
                </tr>
            </table>
        ";
    }

    /**
     * The headers of every email. Families see the sender, so it is the studio's own address or nothing: with no valid
     * studio email entered, From and Reply-To are left to WordPress (or the site's mail plugin), and the
     * administrator's address is not used (2.5.2).
     */
    private static function headers() {
        $headers = [ 'Content-Type: text/html; charset=UTF-8' ];
        $email   = Sentry_Settings::public_email();
        if ( $email !== '' ) {
            $headers[] = 'From: ' . Sentry_Settings::get_or( 'from_email_name', get_bloginfo( 'name' ) ) . " <{$email}>";
            $headers[] = "Reply-To: {$email}";
        }
        return $headers;
    }

    /**
     * Send an email and log it.
     *
     * @param string $to          Recipient email.
     * @param string $type        Email type enum value.
     * @param array  $data        Template data.
     * @param int    $related_id  Optional related record ID.
     * @param string $related_type Optional related record type.
     * @return bool
     */
    public static function send( $to, $type, $data = [], $related_id = null, $related_type = null ) {
        $subject = self::get_subject( $type, $data );
        $body    = self::render_template( $type, $data );

        if ( ! $subject || ! $body ) {
            self::log( $to, $type, $subject ?: '(no subject)', $related_id, $related_type, 'FAILED', 'Missing subject or body' );
            return false;
        }

        $headers = self::headers();

        // 2.4.3: who gets this email. Studio Sentry Platform uses it for the studio's choice of the emails that also go
        // to Guardian 2. $to is one address, or an array of both guardians' addresses (family_to()).
        $to = apply_filters( 'sentry_email_recipients', $to, $type, $data, $related_id, $related_type );
        if ( empty( $to ) ) return false;

        self::$last_error = '';
        $sent = wp_mail( $to, $subject, $body, $headers );

        self::log(
            $to,
            $type,
            $subject,
            $related_id,
            $related_type,
            $sent ? 'SENT' : 'FAILED',
            $sent ? null : ( self::$last_error ?: 'The mail service did not accept the message' )
        );

        return $sent;
    }

    /**
     * Resolve the studio-facing notification recipient.
     *
     * Returns the dedicated notification address if set, otherwise falls
     * back to the WordPress site admin email. (The studio_email setting is
     * the branding/from address and is intentionally NOT used here.)
     *
     * @return string
     */
    public static function get_notification_recipient() {
        $notify = trim( (string) Sentry_Settings::get( 'notification_email', '' ) );
        if ( $notify !== '' && is_email( $notify ) ) {
            return $notify;
        }
        return get_option( 'admin_email' );
    }

    /**
     * Send a pre-built HTML email through the branded layout and log it.
     *
     * Unlike send(), this does not run the template engine — the caller
     * supplies the finished subject and inner HTML. Used for studio
     * notifications and the contact form.
     *
     * @param string $to
     * @param string $subject
     * @param string $inner_html   Inner content (wrapped in branded layout).
     * @param string $log_type     Value stored in the email log.
     * @param int    $related_id
     * @param string $related_type
     * @return bool
     */
    public static function send_raw( $to, $subject, $inner_html, $log_type = 'studio_notification', $related_id = null, $related_type = null ) {
        if ( ! $to || ! $subject || ! $inner_html ) {
            self::log( $to ?: '(none)', $log_type, $subject ?: '(no subject)', $related_id, $related_type, 'FAILED', 'Missing recipient, subject, or body' );
            return false;
        }

        $studio_name    = Sentry_Settings::get_or( 'studio_name', get_bloginfo( 'name' ) );
        $studio_phone   = Sentry_Settings::get( 'studio_phone', '' );
        $studio_email   = Sentry_Settings::public_email();   // 2.5.2: never the WordPress administrator's address
        $studio_address = Sentry_Settings::get( 'studio_address', '' );
        $studio_url     = Sentry_Settings::get_or( 'studio_website', home_url() );

        $body = self::wrap_layout( $inner_html, $studio_name, $studio_address, $studio_phone, $studio_email, $studio_url );

        $headers = self::headers();

        // 2.4.3: as in send(); $data is empty here.
        $to = apply_filters( 'sentry_email_recipients', $to, $log_type, [], $related_id, $related_type );
        if ( empty( $to ) ) return false;

        self::$last_error = '';
        $sent = wp_mail( $to, $subject, $body, $headers );

        self::log(
            $to,
            $log_type,
            $subject,
            $related_id,
            $related_type,
            $sent ? 'SENT' : 'FAILED',
            $sent ? null : ( self::$last_error ?: 'The mail service did not accept the message' )
        );

        return $sent;
    }

    /**
     * Get email subject by type.
     */
    public static function get_subject( $type, $data ) {
        $studio  = Sentry_Settings::get_or( 'studio_name', get_bloginfo( 'name' ) );
        $season  = $data['season'] ?? Sentry_Settings::get_season_label();
        $student  = $data['dancer_name'] ?? '';

        $subjects = [
            'registration_pending'    => "Registration Received — {$studio}",
            'registration_confirmed'  => "You're In! Registration Confirmed — {$studio}",
            'registration_waitlisted' => "Waitlist Notification — {$studio}",
            'registration_cancelled'  => "Registration Cancelled — {$studio}",
        ];
        // 2.4.1: other plugins give the subjects of their own emails
        $subjects = (array) apply_filters( 'sentry_email_subjects', $subjects, $studio, $season );

        // 1.10.0: a subject saved with the email's wording wins.
        $tpl = Sentry_Email_Templates::get_template( $type );
        if ( ! empty( $tpl['subject'] ) ) {
            return wp_strip_all_tags( str_replace( '{class_list}', '', Sentry_Email_Templates::process_tags( $tpl['subject'], $data ) ) );
        }
        return $subjects[ $type ] ?? "Message from {$studio}";
    }

    /**
     * Render an email template using editable content from the database.
     */
    public static function render_template( $type, $data ) {
        $studio_name    = Sentry_Settings::get_or( 'studio_name', get_bloginfo( 'name' ) );
        $studio_phone   = Sentry_Settings::get( 'studio_phone', '' );
        $studio_email   = Sentry_Settings::public_email();   // 2.5.2: never the WordPress administrator's address
        $studio_address = Sentry_Settings::get( 'studio_address', '' );
        $studio_url     = Sentry_Settings::get_or( 'studio_website', home_url() );

        // Get editable template content
        $tpl = Sentry_Email_Templates::get_template( $type );

        if ( empty( $tpl['heading'] ) && empty( $tpl['body'] ) ) {
            return '';
        }

        // Determine heading color
        $heading_colors = (array) apply_filters( 'sentry_email_colors', [   // 2.4.1: other plugins add their emails' colours
            'registration_pending'    => '#7C3AED',
            'registration_confirmed'  => '#2E7D32',
            'registration_waitlisted' => '#E65100',
            'registration_cancelled'  => '#C62828',
        ] );
        $h_color = $heading_colors[ $type ] ?? '#7C3AED';

        // 2.5.0: names and other details typed on the website are text, never HTML (the lists in $data are escaped where they are drawn)
        $safe = array_map( function ( $v ) { return is_scalar( $v ) ? esc_html( (string) $v ) : $v; }, (array) $data );

        // Process heading
        $heading = str_replace( '{class_list}', '', Sentry_Email_Templates::process_tags( $tpl['heading'], $safe ) );

        // Process body into HTML
        $parent_name = $safe['parent_name'] ?? '';
        $body_html = Sentry_Email_Templates::body_to_html( $tpl['body'], $safe, $h_color );

        // Process closing
        $closing = trim( str_replace( '{class_list}', '', Sentry_Email_Templates::process_tags( $tpl['closing'], $safe ) ) );

        // Build inner content
        $inner = "<h2 style='color:{$h_color}; margin-bottom:8px;'>{$heading}</h2>";
        $inner .= "<p>Dear {$parent_name},</p>";
        $inner .= $body_html;

        // 2.0.0: other plugins add blocks to their own emails (Studio Sentry Pro: the pre-registration token).
        $inner = apply_filters( 'sentry_email_blocks', $inner, $type, $data, $studio_url );

        // Add closing
        if ( ! empty( $closing ) ) {
            $inner .= "<p style='font-size:14px; color:#888; margin-top:20px;'>{$closing}</p>";
        }

        return self::wrap_layout( $inner, $studio_name, $studio_address, $studio_phone, $studio_email, $studio_url );
    }

    /**
     * Format a list of classes for email display.
     */
    private static function format_class_list( $classes ) {
        if ( empty( $classes ) ) {
            return '';
        }

        $rows = '';
        foreach ( $classes as $class ) {
            $title = esc_html( $class['title'] ?? '' );
            $day   = esc_html( $class['day'] ?? '' );
            $time  = esc_html( $class['time'] ?? '' );
            $rows .= "
                <tr>
                    <td style='padding:8px 12px; border-bottom:1px solid #f0f0f0; font-weight:600;'>{$title}</td>
                    <td style='padding:8px 12px; border-bottom:1px solid #f0f0f0; color:#888;'>{$day}</td>
                    <td style='padding:8px 12px; border-bottom:1px solid #f0f0f0; color:#888;'>{$time}</td>
                </tr>
            ";
        }

        return "
            <table style='width:100%; border-collapse:collapse; margin:16px 0; background:#FAFAFA; border-radius:8px; overflow:hidden;'>
                <thead>
                    <tr style='background:#F0ECF0;'>
                        <th style='padding:8px 12px; text-align:left; font-size:12px; color:#555; text-transform:uppercase;'>Class</th>
                        <th style='padding:8px 12px; text-align:left; font-size:12px; color:#555; text-transform:uppercase;'>Day</th>
                        <th style='padding:8px 12px; text-align:left; font-size:12px; color:#555; text-transform:uppercase;'>Time</th>
                    </tr>
                </thead>
                <tbody>{$rows}</tbody>
            </table>
        ";
    }

    /**
     * Wrap email content in the branded layout.
     */
    private static function wrap_layout( $content, $name, $address, $phone, $email, $url ) {
        $logo_id  = (int) get_theme_mod( 'custom_logo' );
        $logo_url = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
        $header   = $logo_url
            ? "<img src='" . esc_url( $logo_url ) . "' alt='" . esc_attr( $name ) . "' style='display:block; max-width:200px; max-height:100px; height:auto;'>"
            : "<div style='font-size:22px; font-weight:700; color:#2D2D2D;'>" . esc_html( $name ) . "</div>";

        $name    = esc_html( $name );
        $address = wp_kses( $address, [ 'br' => [] ] );
        $tel     = preg_replace( '/[^0-9]/', '', $phone );
        $phone   = esc_html( $phone );
        $email   = esc_html( sanitize_email( $email ) );
        $url     = esc_url( $url );

        return "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        </head>
        <body style='margin:0; padding:0; background:#F7F5F6; font-family:\"Helvetica Neue\", Arial, sans-serif; color:#2D2D2D;'>
            <table role='presentation' width='100%' cellpadding='0' cellspacing='0' style='background:#F7F5F6;'>
                <tr>
                    <td align='center' style='padding:24px 16px;'>
                        <table role='presentation' width='600' cellpadding='0' cellspacing='0' style='max-width:600px; width:100%;'>
                            
                            <!-- Header -->
                            <tr>
                                <td align='center' style='padding:24px 0;'>
                                    {$header}
                                </td>
                            </tr>
                            
                            <!-- Body -->
                            <tr>
                                <td style='background:#ffffff; border-radius:12px; padding:32px 28px; box-shadow:0 1px 4px rgba(0,0,0,0.06);'>
                                    <div style='font-size:15px; line-height:1.6; color:#2D2D2D;'>
                                        {$content}
                                    </div>
                                </td>
                            </tr>
                            
                            <!-- Footer -->
                            <tr>
                                <td align='center' style='padding:24px 0; font-size:12px; color:#999; line-height:1.5;'>
                                    <p style='margin:0 0 4px;'><strong>{$name}</strong></p>
                                    " . ( $address !== '' ? "<p style='margin:0 0 4px;'>{$address}</p>" : '' ) . "
                                    <p style='margin:0;'>
                                        " . ( $phone !== '' ? "<a href='tel:{$tel}' style='color:#7C3AED; text-decoration:none;'>{$phone}</a>" : '' ) . ( $phone !== '' && $email !== '' ? ' · ' : '' ) . "
                                        " . ( $email !== '' ? "<a href='mailto:{$email}' style='color:#7C3AED; text-decoration:none;'>{$email}</a>" : '' ) . "
                                    </p>
                                    <p style='margin:12px 0 0;'>
                                        <a href='{$url}' style='color:#7C3AED; text-decoration:none;'>{$url}</a>
                                    </p>
                                </td>
                            </tr>
                            
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>
        ";
    }

    /**
     * Build the inner HTML for a studio-facing notification (new registration
     * or pre-registration). Plain, scannable summary with a link to the admin.
     *
     * @param array $info {
     *     @type string $kind          'Registration' or 'Pre-Registration'
     *     @type string $dancer_name
     *     @type string $parent_name
     *     @type string $email
     *     @type string $phone
     *     @type array  $classes       Optional list of ['title','day','time'].
     *     @type string $extra_note    Optional extra line (e.g. token, season).
     * }
     * @return string
     */
    public static function studio_notice_html( $info ) {
        $kind   = $info['kind'] ?? 'Registration';
        $student = esc_html( $info['dancer_name'] ?? '' );
        $parent = esc_html( $info['parent_name'] ?? '' );
        $email  = $info['email'] ?? '';
        $phone  = $info['phone'] ?? '';
        $note   = $info['extra_note'] ?? '';
        $admin_url = admin_url( 'admin.php?page=sentry-registrations' );

        $rows  = "<tr><td style='padding:8px 12px; font-weight:600; width:120px; vertical-align:top; border-bottom:1px solid #f0f0f0;'>Student</td><td style='padding:8px 12px; border-bottom:1px solid #f0f0f0;'>{$student}</td></tr>";
        $rows .= "<tr><td style='padding:8px 12px; font-weight:600; vertical-align:top; border-bottom:1px solid #f0f0f0;'>Parent</td><td style='padding:8px 12px; border-bottom:1px solid #f0f0f0;'>{$parent}</td></tr>";
        if ( $email ) {
            $rows .= "<tr><td style='padding:8px 12px; font-weight:600; vertical-align:top; border-bottom:1px solid #f0f0f0;'>Email</td><td style='padding:8px 12px; border-bottom:1px solid #f0f0f0;'><a href='mailto:" . esc_attr( $email ) . "' style='color:#7C3AED;'>" . esc_html( $email ) . "</a></td></tr>";
        }
        if ( $phone ) {
            $rows .= "<tr><td style='padding:8px 12px; font-weight:600; vertical-align:top; border-bottom:1px solid #f0f0f0;'>Phone</td><td style='padding:8px 12px; border-bottom:1px solid #f0f0f0;'><a href='tel:" . esc_attr( preg_replace( '/[^0-9]/', '', $phone ) ) . "' style='color:#7C3AED;'>" . esc_html( $phone ) . "</a></td></tr>";
        }

        $classes_block = '';
        if ( ! empty( $info['classes'] ) ) {
            $classes_block = self::format_class_list( $info['classes'] );
        }

        $note_block = $note ? "<p style='font-size:13px; color:#888; margin:12px 0 0;'>{$note}</p>" : '';
        $button = self::button( $admin_url, 'View in Studio Sentry →' );

        return "
            <h2 style='color:#7C3AED; margin-bottom:8px;'>New {$kind}</h2>
            <p style='margin:0 0 16px;'>A new {$kind} just came in through the website. Details below.</p>
            <table style='width:100%; border-collapse:collapse; background:#FAFAFA; border-radius:8px; overflow:hidden; margin:0 0 8px;'>
                {$rows}
            </table>
            {$classes_block}
            {$note_block}
            <table role='presentation' border='0' cellpadding='0' cellspacing='0' style='margin:24px 0 0;'>
                <tr><td align='left'>{$button}</td></tr>
            </table>
        ";
    }

    /**
     * Log an email send attempt.
     */
    /**
     * 2.4.0: who a family email goes to: Parent / Guardian 1's address, plus Guardian 2's when there is one and it
     * is different. A string for one address, an array for two (wp_mail() takes either).
     * @return string|string[]
     */
    public static function family_to( $primary, $second = '' ) {
        $primary = sanitize_email( (string) $primary );
        $second  = sanitize_email( (string) $second );
        if ( $second !== '' && is_email( $second ) && strcasecmp( $second, $primary ) !== 0 ) {
            return $primary !== '' ? [ $primary, $second ] : $second;
        }
        return $primary;
    }

    /** family_to() for emails about registrations (payments, tuition): Guardian 2's address from their contact. */
    public static function family_to_registrations( $primary, $registration_ids ) {
        global $wpdb;
        $ids = array_filter( array_map( 'intval', is_array( $registration_ids ) ? $registration_ids : explode( ',', (string) $registration_ids ) ) );
        if ( ! $ids ) return self::family_to( $primary );
        $second = (string) $wpdb->get_var( $wpdb->prepare( "SELECT co.parent2_email FROM %i r JOIN %i co ON co.id = r.contact_id WHERE r.id = %d", $wpdb->sentry_registrations, $wpdb->sentry_contacts, (int) reset( $ids ) ) );
        return self::family_to( $primary, $second );
    }

    private static function log( $to, $type, $subject, $related_id, $related_type, $status, $error = null ) {
        global $wpdb;
        $wpdb->insert( $wpdb->sentry_email_log, [
            'recipient_email' => is_array( $to ) ? implode( ', ', $to ) : $to,   // 2.4.0: both guardians
            'email_type'      => $type,
            'subject'         => $subject,
            'related_id'      => $related_id,
            'related_type'    => $related_type,
            'status'          => $status,
            'error_message'   => $error,
        ]);
    }
}
