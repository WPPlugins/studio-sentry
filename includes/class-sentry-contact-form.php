<?php
/**
 * Contact form: public shortcode, REST processing, admin CRUD.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sentry_Contact_Form {

    /**
     * Register shortcode and hooks.
     */
    public static function init() {
        add_shortcode( 'sentry_contact', [ __CLASS__, 'render_shortcode' ] );
    }

    /**
     * Register REST API routes.
     */
    public static function register_routes() {
        // Open on purpose: visitors who are not signed in send the contact form (limited per address, hidden trap field, Turnstile when set up)
        register_rest_route( 'sentry/v1', '/contact', [
            'methods'             => 'POST',
            'callback'            => [ __CLASS__, 'handle_submission' ],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route( 'sentry/v1', '/admin/contact/(?P<id>\d+)/read', [
            'methods'             => 'PUT',
            'callback'            => [ __CLASS__, 'mark_read' ],
            'permission_callback' => function () { return current_user_can( 'manage_options' ); },
        ]);

        register_rest_route( 'sentry/v1', '/admin/contact/(?P<id>\d+)', [
            'methods'             => 'DELETE',
            'callback'            => [ __CLASS__, 'delete_submission' ],
            'permission_callback' => function () { return current_user_can( 'manage_options' ); },
        ]);
    }

    /**
     * Create the contact submissions table. Called from Sentry_Activator::create_tables().
     */
    public static function create_table() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();

        $sql = $wpdb->prepare( "CREATE TABLE %i (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(200) NOT NULL,
            email VARCHAR(200) NOT NULL,
            phone VARCHAR(50) DEFAULT '',
            subject VARCHAR(300) DEFAULT '',
            message TEXT NOT NULL,
            is_read TINYINT(1) DEFAULT 0,
            ip_address VARCHAR(45) DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            KEY idx_is_read (is_read),
            KEY idx_created_at (created_at),
            PRIMARY KEY  (id)
        ) ", $wpdb->sentry_contact_submissions ) . $charset . ';';

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }

    /**
     * Render the [sentry_contact] shortcode.
     */
    public static function render_shortcode( $atts ) {
        $atts = shortcode_atts( [
            'success_message' => 'Thank you! Your message has been sent. We\'ll get back to you soon.',
        ], $atts );

        // 1.15.0: no nonce. Pages are cached for visitors (SiteGround), so a nonce printed in the page
        // goes stale after a day and would block real messages. Bots are stopped instead by the hidden
        // field, a minimum time on the page and a limit per address (see handle_submission()).
        Sentry_Turnstile::enqueue();   // 1.16.0 (nothing is loaded while it is off)
        $success  = esc_attr( $atts['success_message'] );

        ob_start();
        ?>
        <div id="sentry-contact-form-wrap">
            <form id="sentry-contact-form" novalidate>

                <div style="margin-bottom:1rem;">
                    <label for="sentry-cf-name" style="display:block;font-weight:600;margin-bottom:4px;font-size:0.9rem;">Name <span style="color:#7C3AED;">*</span></label>
                    <input type="text" id="sentry-cf-name" name="name" required
                           style="width:100%;padding:10px 12px;border:1.5px solid #C6C6C6;border-radius:5px;font-family:Lexend,sans-serif;font-size:0.95rem;">
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1rem;">
                    <div>
                        <label for="sentry-cf-email" style="display:block;font-weight:600;margin-bottom:4px;font-size:0.9rem;">Email <span style="color:#7C3AED;">*</span></label>
                        <input type="email" id="sentry-cf-email" name="email" required
                               style="width:100%;padding:10px 12px;border:1.5px solid #C6C6C6;border-radius:5px;font-family:Lexend,sans-serif;font-size:0.95rem;">
                    </div>
                    <div>
                        <label for="sentry-cf-phone" style="display:block;font-weight:600;margin-bottom:4px;font-size:0.9rem;">Phone</label>
                        <input type="tel" id="sentry-cf-phone" name="phone"
                               style="width:100%;padding:10px 12px;border:1.5px solid #C6C6C6;border-radius:5px;font-family:Lexend,sans-serif;font-size:0.95rem;">
                    </div>
                </div>

                <div style="margin-bottom:1rem;">
                    <label for="sentry-cf-subject" style="display:block;font-weight:600;margin-bottom:4px;font-size:0.9rem;">Subject</label>
                    <input type="text" id="sentry-cf-subject" name="subject"
                           style="width:100%;padding:10px 12px;border:1.5px solid #C6C6C6;border-radius:5px;font-family:Lexend,sans-serif;font-size:0.95rem;">
                </div>

                <div style="margin-bottom:1.25rem;">
                    <label for="sentry-cf-message" style="display:block;font-weight:600;margin-bottom:4px;font-size:0.9rem;">Message <span style="color:#7C3AED;">*</span></label>
                    <textarea id="sentry-cf-message" name="message" rows="5" required
                              style="width:100%;padding:10px 12px;border:1.5px solid #C6C6C6;border-radius:5px;font-family:Lexend,sans-serif;font-size:0.95rem;resize:vertical;"></textarea>
                </div>

                <!-- Honeypot -->
                <div style="position:absolute;left:-9999px;" aria-hidden="true">
                    <input type="text" name="website" tabindex="-1" autocomplete="off">
                </div>

                <div id="sentry-cf-captcha" style="margin-bottom:1rem;"></div>

                <div id="sentry-cf-error" style="display:none;color:#c0392b;font-size:0.9rem;margin-bottom:1rem;"></div>

                <button type="submit" id="sentry-cf-submit"
                        style="background:#7C3AED;color:#fff;border:none;padding:10px 40px;border-radius:5px;font-size:0.8rem;font-weight:500;text-transform:uppercase;letter-spacing:0.08em;cursor:pointer;font-family:Lexend,sans-serif;">
                    Send Message
                </button>
            </form>

            <div id="sentry-cf-success" style="display:none;text-align:center;padding:40px 20px;">
                <div style="font-size:2rem;margin-bottom:12px;">✓</div>
                <p style="font-size:1.1rem;color:#333;"><?php echo esc_html( $atts['success_message'] ); ?></p>
                <p id="sentry-cf-away" style="display:none;margin-top:12px;color:#1d3557;font-weight:600;"></p>
            </div>
        </div>

        <?php Sentry_Inline::start(); ?>
            #sentry-contact-form input:focus,
            #sentry-contact-form textarea:focus { border-color: #7C3AED; outline: none; }
            #sentry-cf-submit:hover { background: #6D28D9; }
            #sentry-cf-submit:disabled { background: #999; cursor: wait; }
            /* 1.22.1: the fields are width 100% plus padding; without border-box they ran 10px past the screen. */
            #sentry-contact-form input, #sentry-contact-form textarea { box-sizing: border-box; max-width: 100%; }
            #sentry-cf-submit { min-height: 44px; }
            @media (max-width: 600px) {
                #sentry-contact-form div[style*="grid-template-columns"] {
                    grid-template-columns: 1fr !important;
                }
                /* 16px or more stops iPhones zooming the page when a field is tapped. */
                #sentry-contact-form input, #sentry-contact-form textarea { font-size: 16px !important; }
                #sentry-cf-submit { width: 100%; }
            }
        <?php Sentry_Inline::style( 'sentry-contact-form-css1' ); ?>

        <?php Sentry_Inline::start(); ?>
        (function(){
            var form = document.getElementById('sentry-contact-form');
            if (!form) return;
            var shownAt = Date.now();
            // 1.16.0: Turnstile (turnstile.js loads in the footer, after this inline script)
            var captcha = null;
            function needCaptcha() { return !!(window.SentryTurnstile && window.SentryTurnstile.enabled); }
            function mountCaptcha() {
                if (captcha || !needCaptcha()) return;
                captcha = window.SentryTurnstile.mount(document.getElementById('sentry-cf-captcha'));
            }
            if (document.readyState === 'complete') mountCaptcha(); else window.addEventListener('load', mountCaptcha);

            form.addEventListener('submit', function(e) {
                e.preventDefault();
                var btn   = document.getElementById('sentry-cf-submit');
                var errEl = document.getElementById('sentry-cf-error');
                errEl.style.display = 'none';

                var name    = form.querySelector('[name="name"]').value.trim();
                var email   = form.querySelector('[name="email"]').value.trim();
                var message = form.querySelector('[name="message"]').value.trim();
                var honey   = form.querySelector('[name="website"]').value;

                if (honey) return; // bot trap

                if (!name || !email || !message) {
                    errEl.textContent = 'Please fill in all required fields.';
                    errEl.style.display = 'block';
                    return;
                }

                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                    errEl.textContent = 'Please enter a valid email address.';
                    errEl.style.display = 'block';
                    return;
                }

                mountCaptcha();
                if (needCaptcha() && !(captcha && captcha.token())) {
                    errEl.textContent = 'Please complete the security check above the button.';
                    errEl.style.display = 'block';
                    return;
                }

                btn.disabled = true;
                btn.textContent = 'Sending...';

                fetch(<?php echo wp_json_encode( esc_url_raw( rest_url( 'sentry/v1/contact' ) ) ); ?>, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        name:    name,
                        email:   email,
                        phone:   form.querySelector('[name="phone"]').value.trim(),
                        subject: form.querySelector('[name="subject"]').value.trim(),
                        message: message,
                        website: honey,
                        elapsed: Date.now() - shownAt,
                        turnstile_token: captcha ? captcha.token() : ''
                    })
                })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.success || data.id) {
                        form.style.display = 'none';
                        document.getElementById('sentry-cf-success').style.display = 'block';
                        if (data.away) {
                            var aw = document.getElementById('sentry-cf-away');
                            aw.textContent = data.away;
                            aw.style.display = 'block';
                        }
                    } else {
                        errEl.textContent = data.message || 'Something went wrong. Please try again.';
                        errEl.style.display = 'block';
                        if (captcha) captcha.reset();   // a token works once
                        btn.disabled = false;
                        btn.textContent = 'Send Message';
                    }
                })
                .catch(function() {
                    errEl.textContent = 'Connection error. Please try again.';
                    errEl.style.display = 'block';
                    if (captcha) captcha.reset();
                    btn.disabled = false;
                    btn.textContent = 'Send Message';
                });
            });
        })();
        <?php Sentry_Inline::script( 'sentry-contact-form-js2', [] ); ?>
        <?php
        return ob_get_clean();
    }

    /**
     * REST: handle form submission.
     */
    public static function handle_submission( \WP_REST_Request $request ) {
        $params = Sentry_Guard::clean( (array) $request->get_json_params(), [ 'fields' => [
            'name' => 'text', 'email' => 'email', 'phone' => 'text', 'subject' => 'text', 'message' => 'textarea', 'website' => 'text', 'elapsed' => 'int', 'turnstile_token' => 'text',
        ] ] );

        $bad = Sentry_Guard::request_error();

        // Bots: the hidden "website" box filled in, or the form sent without the page's script
        // (no "elapsed") or within 3 seconds of the page opening. They are told it worked.
        $elapsed = isset( $params['elapsed'] ) ? (int) $params['elapsed'] : 0;
        if ( ! empty( $params['website'] ) || $elapsed < 3000 ) {
            return new \WP_REST_Response( [ 'success' => true ], 200 );
        }

        if ( $bad ) return new \WP_REST_Response( [ 'success' => false, 'message' => $bad->get_error_message() ], 400 );

        $ok = Sentry_Guard::limit( 'contact', 5, HOUR_IN_SECONDS, 'Too many messages. Please try again later.' );
        if ( is_wp_error( $ok ) ) {
            return new \WP_REST_Response( [ 'success' => false, 'message' => $ok->get_error_message() ], 429 );
        }

        // 1.16.0: Cloudflare Turnstile, when the studio has switched it on
        $ok = Sentry_Turnstile::check( $params['turnstile_token'] ?? '' );
        if ( is_wp_error( $ok ) ) {
            $err  = $ok->get_error_data();
            $code = is_array( $err ) && ! empty( $err['status'] ) ? (int) $err['status'] : 403;
            return new \WP_REST_Response( [ 'success' => false, 'message' => $ok->get_error_message() ], $code );
        }

        $name    = sanitize_text_field( $params['name'] ?? '' );
        $email   = sanitize_email( $params['email'] ?? '' );
        $phone   = sanitize_text_field( $params['phone'] ?? '' );
        $subject = sanitize_text_field( $params['subject'] ?? '' );
        $message = sanitize_textarea_field( $params['message'] ?? '' );

        // Keep what is stored and emailed to a sensible size
        $name    = mb_substr( $name, 0, 100 );
        $phone   = mb_substr( $phone, 0, 40 );
        $subject = mb_substr( $subject, 0, 150 );
        $message = mb_substr( $message, 0, 5000 );

        if ( empty( $name ) || empty( $email ) || empty( $message ) ) {
            return new \WP_REST_Response( [ 'success' => false, 'message' => 'Name, email, and message are required.' ], 400 );
        }

        if ( ! is_email( $email ) ) {
            return new \WP_REST_Response( [ 'success' => false, 'message' => 'Please provide a valid email address.' ], 400 );
        }

        // Rate limit: max 3 submissions per IP per hour
        global $wpdb;
        $table = $wpdb->sentry_contact_submissions;
        $ip    = Sentry_Guard::client_ip();

        $recent_count = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE ip_address = %s AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            $wpdb->sentry_contact_submissions, $ip
        ) );

        if ( $recent_count >= 3 ) {
            return new \WP_REST_Response( [ 'success' => false, 'message' => 'Too many messages. Please try again later.' ], 429 );
        }

        // Insert submission
        $wpdb->insert( $table, [
            'name'       => $name,
            'email'      => $email,
            'phone'      => $phone,
            'subject'    => $subject,
            'message'    => $message,
            'ip_address' => $ip,
        ], [ '%s', '%s', '%s', '%s', '%s', '%s' ] );

        $id = $wpdb->insert_id;

        if ( ! $id ) {
            return new \WP_REST_Response( [ 'success' => false, 'message' => 'Something went wrong. Please try again.' ], 500 );
        }

        // Send notification email to admin
        self::send_admin_notification( $id, $name, $email, $phone, $subject, $message );

        // 1.20.0: the studio is away (Studio Sentry Pro's Away Message) — it emails the visitor and adds 'away' to the reply
        $resp = apply_filters( 'sentry_contact_form_response', [ 'success' => true, 'id' => $id ], $name, $email, $subject );

        return new \WP_REST_Response( $resp, 200 );
    }

    /**
     * Send email notification to the site admin.
     */
    private static function send_admin_notification( $id, $name, $email, $phone, $subject, $message ) {
        $admin_email = Sentry_Email::get_notification_recipient();
        $site_name   = get_bloginfo( 'name' );
        $subject_line = ! empty( $subject )
            ? "New Contact Form: {$subject}"
            : "New Contact Form Message from {$name}";

        $body  = "<h2 style='margin:0 0 16px;color:#333;'>New Contact Form Submission</h2>";
        $body .= "<table style='width:100%;border-collapse:collapse;'>";
        $body .= "<tr><td style='padding:8px 12px;font-weight:600;width:100px;vertical-align:top;'>Name</td><td style='padding:8px 12px;'>" . esc_html( $name ) . "</td></tr>";
        $body .= "<tr><td style='padding:8px 12px;font-weight:600;vertical-align:top;'>Email</td><td style='padding:8px 12px;'><a href='mailto:" . esc_attr( $email ) . "'>" . esc_html( $email ) . "</a></td></tr>";
        if ( ! empty( $phone ) ) {
            $body .= "<tr><td style='padding:8px 12px;font-weight:600;vertical-align:top;'>Phone</td><td style='padding:8px 12px;'><a href='tel:" . esc_attr( $phone ) . "'>" . esc_html( $phone ) . "</a></td></tr>";
        }
        if ( ! empty( $subject ) ) {
            $body .= "<tr><td style='padding:8px 12px;font-weight:600;vertical-align:top;'>Subject</td><td style='padding:8px 12px;'>" . esc_html( $subject ) . "</td></tr>";
        }
        $body .= "<tr><td style='padding:8px 12px;font-weight:600;vertical-align:top;'>Message</td><td style='padding:8px 12px;'>" . nl2br( esc_html( $message ) ) . "</td></tr>";
        $body .= "</table>";
        $body .= "<p style='margin-top:20px;font-size:0.85rem;color:#888;'>View in admin: " . admin_url( 'admin.php?page=sentry-contact' ) . "</p>";

        // Use the plugin's branded email wrapper if available
        if ( class_exists( 'Sentry_Email' ) && method_exists( 'Sentry_Email', 'send_raw' ) ) {
            Sentry_Email::send_raw( $admin_email, $subject_line, $body, 'contact_form', $id, 'contact' );
        } else {
            $headers = [ 'Content-Type: text/html; charset=UTF-8' ];
            wp_mail( $admin_email, $subject_line, $body, $headers );
        }
    }

    /**
     * REST: mark a submission as read.
     */
    public static function mark_read( \WP_REST_Request $request ) {
        global $wpdb;
        $table = $wpdb->sentry_contact_submissions;
        $id    = (int) $request->get_param( 'id' );

        $wpdb->update( $table, [ 'is_read' => 1 ], [ 'id' => $id ], [ '%d' ], [ '%d' ] );
        return new \WP_REST_Response( [ 'success' => true ], 200 );
    }

    /**
     * REST: delete a submission.
     */
    public static function delete_submission( \WP_REST_Request $request ) {
        global $wpdb;
        $table = $wpdb->sentry_contact_submissions;
        $id    = (int) $request->get_param( 'id' );

        $wpdb->delete( $table, [ 'id' => $id ], [ '%d' ] );
        return new \WP_REST_Response( [ 'success' => true ], 200 );
    }

    /**
     * Get unread count for dashboard widget.
     */
    public static function get_unread_count() {
        global $wpdb;
        $table = $wpdb->sentry_contact_submissions;
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE is_read = 0", $wpdb->sentry_contact_submissions ) );
    }

    /**
     * Get recent submissions.
     */
    public static function get_recent( $limit = 5 ) {
        global $wpdb;
        $table = $wpdb->sentry_contact_submissions;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM %i ORDER BY created_at DESC LIMIT %d",
            $wpdb->sentry_contact_submissions, $limit
        ) );
    }

}
