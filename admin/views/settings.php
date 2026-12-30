<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html( 'You do not have permission to use this screen.' ), 403 );   // the menu checks too; this view also handles its own form posts

// Handle form submission (non-AJAX fallback)
if ( isset( $_POST['sentry_settings_save'] ) && check_admin_referer( 'sentry_save_settings_action', 'sentry_settings_nonce' ) ) {
    $fields = [];
    foreach ( Sentry_Settings::posted_fields() as $field => $type ) $fields[ 'sentry_' . $field ] = $type; // includes the Turnstile secret key and Remove box
    $posted = [];
    foreach ( Sentry_Guard::posted( $fields ) as $field => $value ) $posted[ substr( $field, 7 ) ] = $value; // without "sentry_"
    $why    = Sentry_Guard::refused( $posted );
    $errors = $why !== '' ? [ $why ] : Sentry_Settings::check_form( $posted );
    $saved  = ! $errors;
    if ( $saved ) $errors = Sentry_Settings::save_form( $posted );
    if ( $saved ) echo '<div class="sentry-notice success">Settings saved.</div>';
    foreach ( $errors as $e ) echo '<div class="sentry-notice error">' . esc_html( $e ) . '</div>';
}

// Load current values
$s = function( $key, $default = '' ) { return Sentry_Settings::get( $key, $default ); };
$months = [ 1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December' ];
?>

<div class="wrap sentry-admin-wrap">
    <h1>Settings</h1>

    <?php
    // Other plugins add their own tabs through this filter and draw them on the sentry_settings_tab_{tab} action.
    $tabs = apply_filters( 'sentry_settings_tabs', [ 'studio' => 'Studio Settings', 'payments' => 'Payments' ] );
    $active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'studio';
    if ( ! isset( $tabs[ $active_tab ] ) ) {
        $active_tab = 'studio';
    }
    ?>

    <h2 class="nav-tab-wrapper" style="margin-bottom:20px;">
        <?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
        <a href="?page=sentry-settings&tab=<?php echo esc_attr( $tab_key ); ?>"
           class="nav-tab <?php echo $active_tab === $tab_key ? 'nav-tab-active' : ''; ?>">
            <?php echo esc_html( $tab_label ); ?>
        </a>
        <?php endforeach; ?>
    </h2>

    <?php do_action( 'sentry_settings_notices' );   // other plugins' messages for their own tabs ?>

    <?php if ( $active_tab === 'studio' ) : ?>
    <div class="sentry-notice info" style="font-size:14px; line-height:1.8;">
        <strong>⚙️ Studio Settings</strong><br>
        Control when registration opens and closes, set class limits, and update your studio's contact information. Changes take effect immediately on the website.
    </div>

    <form method="post" id="sentry-settings-form">
        <?php wp_nonce_field( 'sentry_save_settings_action', 'sentry_settings_nonce' ); ?>

        <!-- Registration Windows -->
        <div class="sentry-settings-form">
            <h2>Registration Windows</h2>
            <p style="font-size:13px; color:#666; margin:-8px 0 16px; line-height:1.6;">
                These dates control when the registration form is available on the website. Set to "Auto" to use the dates below, or use an override to manually open or close registration regardless of the dates.
            </p>

            <div class="sentry-form-row">
                <label>Season Mode Override</label>
                <select name="sentry_season_override">
                    <option value="auto" <?php selected( $s( 'season_override', 'auto' ), 'auto' ); ?>>Auto — use dates below</option>
                    <option value="registration" <?php selected( $s( 'season_override', 'auto' ), 'registration' ); ?>>Force Registration Open</option>
                    <?php do_action( 'sentry_settings_season_override_options', $s( 'season_override', 'auto' ) );   // 2.0.0: other plugins' modes (Studio Sentry Pro) ?>
                    <option value="closed" <?php selected( $s( 'season_override', 'auto' ), 'closed' ); ?>>Force Closed</option>
                </select>
            </div>
            <div class="sentry-form-row">
                <label></label>
                <div class="description">
                    <?php
                    $current_mode = Sentry_Settings::get_season_mode();
                    $override = $s( 'season_override', 'auto' );
                    $mode_label = ucfirst( $current_mode );
                    if ( $override !== 'auto' ) {
                        echo '<span style="color:#E65100;font-weight:600;">⚠ Override active — form is showing: ' . esc_html( $mode_label ) . '</span>';
                    } else {
                        echo 'Currently auto-detected as: <strong>' . esc_html( $mode_label ) . '</strong>';
                    }
                    ?>
                </div>
            </div>
            <?php
            // Full-date windows (1.6.0). If the date keys are empty the plugin still falls back to
            // the old month-based settings, so prefill the pickers with whatever is currently in effect.
            $reg_w = Sentry_Settings::get_window( 'registration' );
            $today = gmdate( 'Y-m-d', current_time( 'timestamp' ) );
            ?>
            <p class="description" style="margin:0 0 12px;">Each window is inclusive of both dates. Today is <strong><?php echo esc_html( Sentry_Settings::format_date( $today ) ); ?></strong>. Outside every window the website shows <strong>Registration Closed</strong>.</p>

            <div class="sentry-form-row">
                <label>Registration Opens</label>
                <input type="date" name="sentry_registration_open_date" value="<?php echo esc_attr( $s( 'registration_open_date', $reg_w['open'] ) ); ?>" style="width:190px;">
            </div>
            <div class="sentry-form-row">
                <label>Registration Closes</label>
                <input type="date" name="sentry_registration_close_date" value="<?php echo esc_attr( $s( 'registration_close_date', $reg_w['close'] ) ); ?>" style="width:190px;">
                <span class="description" style="margin-left:10px;">Last day registration is open.</span>
            </div>

            <?php do_action( 'sentry_settings_season_rows', $s );   // 2.0.0: other plugins' dates (Studio Sentry Pro) ?>

            <?php $start_m = (int) $s( 'season_start_month', 9 ); ?>
            <div class="sentry-form-row">
                <label>Season Starts In</label>
                <select name="sentry_season_start_month">
                    <?php foreach ( $months as $num => $mname ) : ?>
                        <option value="<?php echo (int) $num; ?>" <?php selected( $start_m ?: 9, $num ); ?>><?php echo esc_html( $mname ); ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="description" style="margin-left:10px;">The month classes start each season.</span>
            </div>
            <div class="sentry-form-row">
                <label>Season Name</label>
                <input type="text" name="sentry_season_name" value="<?php echo esc_attr( $s( 'season_name', '' ) ); ?>" placeholder="<?php echo esc_attr( Sentry_Settings::season_label_for( $reg_w['open'] ?: $today, $start_m ?: 9 ) ); ?>" style="width:190px;">
                <span class="description" style="margin-left:10px;">Shown in emails and on the website. Leave blank to use <strong><?php echo esc_html( Sentry_Settings::season_label_for( $reg_w['open'] ?: $today, $start_m ?: 9 ) ); ?></strong>, worked out from the dates above.</span>
            </div>
        </div>

        <!-- Class Settings -->
        <div class="sentry-settings-form">
            <h2>Class Settings</h2>
            <p style="font-size:13px; color:#666; margin:-8px 0 16px; line-height:1.6;">
                Set the maximum number of classes a family can select per registration, and how many places each class has (a class can have its own number in Classes).
            </p>

            <div class="sentry-form-row">
                <label>Max Classes per Registration</label>
                <input type="number" name="sentry_max_classes_per_reg" value="<?php echo esc_attr( $s( 'max_classes_per_reg', 5 ) ); ?>" min="1" max="20" style="width:80px;">
            </div>

            <div class="sentry-form-row">
                <label>Default Class Capacity</label>
                <span><input type="number" name="sentry_default_capacity" value="<?php echo esc_attr( $s( 'default_capacity', 14 ) ); ?>" min="1" max="200" style="width:80px;"> places in each class
                <?php global $wpdb; $own = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE capacity IS NOT NULL AND is_active = 1", $wpdb->sentry_classes ) ); ?>
                <br><small style="color:#666;">Every class uses this number unless it has its own <strong>Class Capacity</strong> (Studio Manager › Classes › Edit). Spots left on the website are always worked out automatically: capacity minus registrations, with cancellations giving the place back.<?php if ( $own ) echo ' ' . (int) $own . ' active class' . ( $own === 1 ? ' has its' : 'es have their' ) . ' own number.'; ?></small></span>
            </div>
        </div>

        <!-- Studio Info -->
        <div class="sentry-settings-form">
            <h2>Studio Information</h2>
            <p style="font-size:13px; color:#666; margin:-8px 0 16px; line-height:1.6;">
                This information appears in emails sent to parents, on the registration form, and in the website footer (Studio Sentry › Pages › Footer).
            </p>

            <div class="sentry-form-row">
                <label>Studio Name</label>
                <input type="text" name="sentry_studio_name" value="<?php echo esc_attr( $s( 'studio_name' ) ); ?>">
            </div>
            <?php $ap = Sentry_Settings::address_parts(); ?>
            <div class="sentry-form-row">
                <label>Address</label>
                <input type="text" name="sentry_studio_address1" value="<?php echo esc_attr( $ap['line1'] ); ?>" placeholder="Street address" autocomplete="address-line1">
            </div>
            <div class="sentry-form-row">
                <label>Address 2</label>
                <input type="text" name="sentry_studio_address2" value="<?php echo esc_attr( $ap['line2'] ); ?>" placeholder="Suite, unit or floor (optional)" autocomplete="address-line2">
            </div>
            <div class="sentry-form-row">
                <label>City, State, Zip</label>
                <span class="sentry-addr-csz">
                    <input type="text" name="sentry_studio_city" value="<?php echo esc_attr( $ap['city'] ); ?>" placeholder="City" autocomplete="address-level2" aria-label="City">
                    <input type="text" name="sentry_studio_state" value="<?php echo esc_attr( $ap['state'] ); ?>" placeholder="State" maxlength="20" autocomplete="address-level1" aria-label="State">
                    <input type="text" name="sentry_studio_zip" value="<?php echo esc_attr( $ap['zip'] ); ?>" placeholder="Zip" maxlength="12" autocomplete="postal-code" aria-label="Zip code">
                </span>
            </div>
            <div class="sentry-form-row">
                <label>Phone</label>
                <input type="text" name="sentry_studio_phone" value="<?php echo esc_attr( $s( 'studio_phone' ) ); ?>">
            </div>
            <div class="sentry-form-row">
                <label>Email</label>
                <input type="email" name="sentry_studio_email" value="<?php echo esc_attr( $s( 'studio_email' ) ); ?>">
            </div>
            <div class="sentry-form-row">
                <label>Website URL</label>
                <input type="url" name="sentry_studio_website" value="<?php echo esc_attr( $s( 'studio_website' ) ); ?>">
            </div>
            <div class="sentry-form-row">
                <label>Hours</label>
                <textarea name="sentry_studio_hours" rows="4" placeholder="One line each, e.g.&#10;Monday to Friday: 3:30 to 9:00 pm&#10;Saturday: 9:00 am to 2:00 pm"><?php echo esc_textarea( $s( 'studio_hours' ) ); ?></textarea>
                <p class="description" style="margin-top:-6px;">Optional. One line per day or group of days. Leave empty and hours are not shown anywhere.</p>
            </div>
            <h3 style="margin:22px 0 6px; font-size:14px;">Social media pages</h3>
            <p style="font-size:12px; color:#666; margin:0 0 10px;">Paste the full address of each page (for example https://www.facebook.com/yourstudio/). Only the ones filled in get an icon. Leave a box empty to hide that icon everywhere.</p>
            <?php foreach ( [ 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'x' => 'X (Twitter)' ] as $sk => $sl ) : ?>
            <div class="sentry-form-row">
                <label><?php echo esc_html( $sl ); ?></label>
                <input type="url" name="sentry_social_<?php echo esc_attr( $sk ); ?>" value="<?php echo esc_attr( $s( 'social_' . $sk ) ); ?>" placeholder="https://">
            </div>
            <?php endforeach; ?>

            <?php // 1.10.13: how the icons look, where they show, and the shortcode (1.10.16: light and dark sets, mouseover)
            $si = Sentry_Social::settings();
            $sel = function ( $k, $opts ) use ( $si ) {
                $h = '<select name="sentry_sicon_' . esc_attr( $k ) . '" data-sicon="' . esc_attr( $k ) . '">';
                foreach ( $opts as $v => $l ) $h .= '<option value="' . esc_attr( $v ) . '"' . selected( $si[ $k ], (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
                return $h . '</select>';
            };
            $col = function ( $k ) use ( $si ) { return '<input type="color" name="sentry_sicon_' . esc_attr( $k ) . '" data-sicon="' . esc_attr( $k ) . '" value="' . esc_attr( $si[ $k ] ) . '">'; };
            $set_rows = function ( $p ) use ( $sel, $col ) {
                ob_start(); ?>
                <div class="sentry-form-row sentry-sicon-custom"><label>Logo color</label><span><?php echo wp_kses( $col( $p . 'color' ), Sentry_Kses::allowed() ); ?> <small>the color of the Facebook, YouTube and Instagram logos themselves</small></span></div>
                <div class="sentry-form-row sentry-sicon-custom sentry-sicon-shaped"><label>Background</label><span><?php echo wp_kses( $sel( $p . 'fill', [ 'none' => 'None (see-through)', 'filled' => 'Filled with a color' ] ), Sentry_Kses::allowed() ); ?> <span class="sentry-sicon-if" data-if="<?php echo esc_attr( $p ); ?>fill=filled"><?php echo wp_kses( $col( $p . 'bg' ), Sentry_Kses::allowed() ); ?></span></span></div>
                <div class="sentry-form-row sentry-sicon-custom sentry-sicon-shaped"><label>Outline</label><span><?php echo wp_kses( $sel( $p . 'border', [ 'show' => 'Show an outline', 'hide' => 'No outline' ] ), Sentry_Kses::allowed() ); ?> <span class="sentry-sicon-if" data-if="<?php echo esc_attr( $p ); ?>border=show"><?php echo wp_kses( $col( $p . 'bcolor' ), Sentry_Kses::allowed() ); ?></span></span></div>
                <div class="sentry-form-row sentry-sicon-custom sentry-sicon-hov"><label>On mouseover</label><span class="sentry-sicon-hovset">
                    <label>Logo <?php echo wp_kses( $col( $p . 'hover' ), Sentry_Kses::allowed() ); ?></label>
                    <label class="sentry-sicon-if sentry-sicon-shaped-in" data-if="<?php echo esc_attr( $p ); ?>fill=filled">Background <?php echo wp_kses( $col( $p . 'hbg' ), Sentry_Kses::allowed() ); ?></label>
                    <label class="sentry-sicon-if sentry-sicon-shaped-in" data-if="<?php echo esc_attr( $p ); ?>border=show">Outline <?php echo wp_kses( $col( $p . 'hbd' ), Sentry_Kses::allowed() ); ?></label>
                </span></div>
                <?php return ob_get_clean();
            };
            ?>
            <h3 style="margin:26px 0 6px; font-size:14px;" id="sentry-social-look">How the icons look</h3>
            <p class="sentry-sicon-help">These settings change the icons everywhere they show. Choose the shape, size and mouseover effect once, then pick colors for <strong>light backgrounds</strong> and for <strong>dark backgrounds</strong>, so the icons stay easy to see on both. Watch the previews on the right, then click <strong>Save Settings</strong> at the bottom of the page.</p>
            <div class="sentry-sicon-grid">
                <div class="sentry-sicon-controls">
                    <h4 class="sentry-sicon-h">For all icons</h4>
                    <div class="sentry-form-row"><label>Shape</label><span><?php echo wp_kses( $sel( 'shape', [ 'circle' => 'Circle', 'rounded' => 'Rounded square', 'square' => 'Square', 'none' => 'None (just the logos)' ] ), Sentry_Kses::allowed() ); ?> <small>the shape of the background and outline; "None" shows the logos on their own, a little bigger</small></span></div>
                    <div class="sentry-form-row"><label>Size</label><span><?php echo wp_kses( $sel( 'size', [ '24' => 'Extra small (24 px)', '28' => 'Small (28 px)', '32' => 'Medium (32 px)', '40' => 'Large (40 px)', '48' => 'Extra large (48 px)', '56' => 'Huge (56 px)' ] ), Sentry_Kses::allowed() ); ?></span></div>
                    <div class="sentry-form-row"><label>Colors</label><span><?php echo wp_kses( $sel( 'colors', [ 'custom' => 'My colors (pick them below)', 'brand' => 'Each site\'s own colors (Facebook blue, YouTube red...)' ] ), Sentry_Kses::allowed() ); ?></span></div>
                    <div class="sentry-form-row"><label>Mouseover effect</label><span>
                        <?php echo wp_kses( $sel( 'hfx', [ 'colors' => 'Colors change', 'none' => 'Colors stay the same' ] ), Sentry_Kses::allowed() ); ?>
                        <?php echo wp_kses( $sel( 'hmove', [ 'none' => 'No movement', 'lift' => 'Lift up a little', 'grow' => 'Grow a little' ] ), Sentry_Kses::allowed() ); ?>
                        <small>what happens when the mouse is over an icon (or it is reached with the Tab key). With each site's own colors, "Colors change" makes the icon a little darker.</small>
                    </span></div>

                    <h4 class="sentry-sicon-h sentry-sicon-custom">On light backgrounds <small>(white or pale colors, like a light footer)</small></h4>
                    <?php echo wp_kses( $set_rows( '' ), Sentry_Kses::allowed() ); ?>

                    <h4 class="sentry-sicon-h sentry-sicon-custom">On dark backgrounds <small>(dark colors or photos; used by <code>[sentry_social on="dark"]</code> and by the footer if its background color is dark)</small></h4>
                    <?php echo wp_kses( $set_rows( 'd_' ), Sentry_Kses::allowed() ); ?>

                    <p class="sentry-sicon-help"><a href="#" id="sentry-sicon-reset">Go back to the standard look</a> (on light backgrounds, logos in your text color in a light outline that turn your main color on mouseover; on dark backgrounds, white logos that turn your second color; colors from <a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-brand' ) ); ?>">Pages › Brand</a>). Then click Save Settings.</p>
                </div>
                <div class="sentry-sicon-preview">
                    <div class="sentry-sicon-pv-h">Preview</div>
                    <?php Sentry_Social::css( true ); /* queues the icons' styles */ ?>
                    <div class="sentry-sicon-pv-l">On a light background</div>
                    <div class="sentry-sicon-pv-box" id="sentry-sicon-pv-light"><?php echo wp_kses( Sentry_Social::html( [], '', '', 'light' ) ?: '<em style="font-size:12px;color:#888;">Fill in at least one social media page above to see the icons.</em>', Sentry_Kses::allowed() ); ?></div>
                    <div class="sentry-sicon-pv-l">On a dark background</div>
                    <div class="sentry-sicon-pv-box is-dark" id="sentry-sicon-pv-dark"><?php echo wp_kses( Sentry_Social::html( [], '', '', 'dark' ), Sentry_Kses::allowed() ); ?></div>
                    <p class="sentry-sicon-help" style="margin-top:6px;">Point at an icon to try the mouseover effect.</p>
                </div>
            </div>

            <h3 style="margin:22px 0 6px; font-size:14px;">Where the icons show</h3>
            <ul class="sentry-sicon-where">
                <li><strong>Footer:</strong> on every page, in the footer column set to show them. Turn them on or off in <a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-footer' ) ); ?>">Studio Sentry › Pages › Footer</a>. If the footer's background color is dark, it uses the dark-background colors.</li>
                <li><strong>Anywhere else:</strong> add a <strong>Shortcode</strong> block to a page or post and paste
                    <button type="button" class="sentry-sicon-copy" data-copy="[sentry_social]" title="Copy">[sentry_social]</button> into it. On a dark section use
                    <button type="button" class="sentry-sicon-copy" data-copy='[sentry_social on="dark"]' title="Copy">[sentry_social on="dark"]</button> so it takes the dark-background colors.</li>
            </ul>
            <p class="sentry-sicon-help">The shortcode uses the look above. To make one spot different, add options inside the brackets (click to copy):
                <button type="button" class="sentry-sicon-copy" data-copy='[sentry_social size="48" align="left"]'>[sentry_social size="48" align="left"]</button>
                <button type="button" class="sentry-sicon-copy" data-copy='[sentry_social colors="brand"]'>[sentry_social colors="brand"]</button>
                <button type="button" class="sentry-sicon-copy" data-copy='[sentry_social only="facebook,instagram"]'>[sentry_social only="facebook,instagram"]</button>.
                Every option is listed under <a href="<?php echo esc_url( admin_url( 'admin.php?page=sentry-scheduler' ) ); ?>">Dashboard › Shortcodes and their options</a>.</p>

            <?php Sentry_Inline::start(); ?>
            .sentry-sicon-help { font-size:12.5px; color:#666; line-height:1.6; margin:0 0 12px; max-width:820px; }
            .sentry-sicon-grid { display:grid; grid-template-columns:minmax(0,1fr) 300px; gap:24px; align-items:start; }
            @media (max-width: 1100px) { .sentry-sicon-grid { grid-template-columns:1fr; } }
            .sentry-sicon-h { margin:18px 0 8px; padding-top:12px; border-top:1px solid #eee; font-size:13px; color:#1a1a1a; }
            .sentry-sicon-controls > .sentry-sicon-h:first-child { border-top:0; padding-top:0; margin-top:4px; }
            .sentry-sicon-h small { font-weight:400; color:#777; }
            .sentry-sicon-controls input[type=color] { width:44px; height:30px; padding:0 2px; border:1px solid #ccc; border-radius:4px; vertical-align:middle; cursor:pointer; }
            .sentry-sicon-controls small { color:#777; margin-left:6px; }
            .sentry-sicon-hovset { display:flex; flex-wrap:wrap; gap:8px 18px; align-items:center; }
            .sentry-sicon-hovset label { font-weight:400 !important; color:#555; display:inline-flex; align-items:center; gap:6px; }
            .sentry-sicon-preview { position:sticky; top:40px; border:1px solid #e5e5e5; border-radius:8px; padding:14px; background:#fafafa; }
            .sentry-sicon-pv-h { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.1em; color:#7C3AED; margin-bottom:10px; }
            .sentry-sicon-pv-l { font-size:11.5px; color:#666; margin:0 0 4px; }
            .sentry-sicon-pv-box { background:#fff; border:1px solid #eee; border-radius:6px; padding:18px 12px; margin-bottom:10px; min-height:30px; }
            .sentry-sicon-pv-box.is-dark { background:<?php echo esc_attr( ( class_exists( 'Sentry_Brand' ) ? sanitize_hex_color( Sentry_Brand::get()['dark'] ?? '' ) : '' ) ?: '#1A1A2E' ); ?>; border-color:transparent; }
            .sentry-sicon-where { margin:0 0 10px 18px; list-style:disc; font-size:13px; line-height:1.8; }
            .sentry-sicon-copy { font-family:Consolas,Monaco,monospace; font-size:12px; background:#fafafa; border:1px solid #ddd; border-radius:4px; padding:2px 8px; cursor:copy; color:#333; }
            .sentry-sicon-copy:hover, .sentry-sicon-copy:focus { border-color:#7C3AED; color:#7C3AED; }
            .sentry-sicon-copy.copied { background:#E8F5E9; border-color:#2E7D32; color:#2E7D32; }
            <?php Sentry_Inline::style( 'sentry-settings-css1' ); ?>
            <?php Sentry_Inline::start(); ?>
            (function () {
                var D = <?php echo wp_json_encode( Sentry_Social::defaults() ); ?>, B = <?php echo wp_json_encode( Sentry_Social::BRAND ); ?>;
                var f = function (k) { return document.querySelector('[data-sicon="' + k + '"]'); };
                var v = function (k) { var e = f(k); return e ? e.value : D[k]; };
                var show = function (el, on) { el.style.display = on ? '' : 'none'; };
                var keyOf = function (a) { var k = (a.textContent || '').toLowerCase(); return /facebook/.test(k) ? 'facebook' : /instagram/.test(k) ? 'instagram' : /youtube/.test(k) ? 'youtube' : /tiktok/.test(k) ? 'tiktok' : 'x'; };
                function setVars(w, on) {
                    var p = on === 'dark' ? 'd_' : '', bare = v('shape') === 'none', brand = v('colors') === 'brand', change = v('hfx') === 'colors';
                    var filled = !bare && v(p + 'fill') === 'filled', border = !bare && v(p + 'border') === 'show';
                    var c = v(p + 'color'), bg = filled ? v(p + 'bg') : 'transparent', bd = border ? v(p + 'bcolor') : 'transparent', st = w.style;
                    st.setProperty('--sentry-soc-s', parseInt(v('size'), 10) + 'px');
                    st.setProperty('--sentry-soc-r', { circle: '50%', rounded: '22%', square: '0', none: '0' }[v('shape')]);
                    st.setProperty('--sentry-soc-i', bare ? '.75' : '.5');
                    st.setProperty('--sentry-soc-c', c); st.setProperty('--sentry-soc-bg', bg); st.setProperty('--sentry-soc-bd', bd);
                    st.setProperty('--sentry-soc-hc', change ? v(p + 'hover') : c);
                    st.setProperty('--sentry-soc-hbg', change && filled ? v(p + 'hbg') : bg);
                    st.setProperty('--sentry-soc-hbd', change && border ? v(p + 'hbd') : bd);
                    st.setProperty('--sentry-soc-t', { none: 'none', lift: 'translateY(-3px)', grow: 'scale(1.12)' }[v('hmove')]);
                    w.classList.toggle('sentry-soc--brand', brand); w.classList.toggle('sentry-soc--dim', brand && change);
                    w.querySelectorAll('.sentry-soc-a').forEach(function (a) {
                        ['--sentry-soc-c', '--sentry-soc-bg', '--sentry-soc-bd', '--sentry-soc-hc', '--sentry-soc-hbg', '--sentry-soc-hbd'].forEach(function (x) { a.style.removeProperty(x); });
                        if (!brand) return;
                        var col = B[keyOf(a)], ink = '#FFFFFF';
                        if (on === 'dark' && col === '#000000') { col = '#FFFFFF'; ink = '#000000'; }
                        if (bare) { a.style.setProperty('--sentry-soc-c', col); a.style.setProperty('--sentry-soc-hc', col); return; }
                        [['--sentry-soc-c', ink], ['--sentry-soc-bg', col], ['--sentry-soc-bd', col], ['--sentry-soc-hc', ink], ['--sentry-soc-hbg', col], ['--sentry-soc-hbd', col]].forEach(function (x) { a.style.setProperty(x[0], x[1]); });
                    });
                }
                function apply() {
                    var brand = v('colors') === 'brand', bare = v('shape') === 'none', change = v('hfx') === 'colors';
                    document.querySelectorAll('.sentry-sicon-custom').forEach(function (e) { show(e, !brand); });
                    document.querySelectorAll('.sentry-sicon-shaped').forEach(function (e) { show(e, !brand && !bare); });
                    document.querySelectorAll('.sentry-sicon-hov').forEach(function (e) { show(e, !brand && change); });
                    document.querySelectorAll('.sentry-sicon-if').forEach(function (e) {
                        var c = e.getAttribute('data-if').split('='); show(e, !bare && v(c[0]) === c[1]);
                    });
                    var l = document.querySelector('#sentry-sicon-pv-light .sentry-soc'), d = document.querySelector('#sentry-sicon-pv-dark .sentry-soc');
                    if (l) setVars(l, 'light'); if (d) setVars(d, 'dark');
                }
                document.querySelectorAll('.sentry-sicon-preview .sentry-soc-a').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); }); });
                document.querySelectorAll('[data-sicon]').forEach(function (e) { e.addEventListener('input', apply); e.addEventListener('change', apply); });
                var rs = document.getElementById('sentry-sicon-reset');
                if (rs) rs.addEventListener('click', function (e) { e.preventDefault(); Object.keys(D).forEach(function (k) { var x = f(k); if (x) x.value = D[k]; }); apply(); });
                document.querySelectorAll('.sentry-sicon-copy').forEach(function (b) {
                    b.addEventListener('click', function () {
                        var t = b.getAttribute('data-copy'), o = b.textContent;
                        var done = function () { b.classList.add('copied'); b.textContent = 'Copied'; setTimeout(function () { b.textContent = o; b.classList.remove('copied'); }, 1200); };
                        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(t).then(done, function () {});
                        else { var ta = document.createElement('textarea'); ta.value = t; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); done(); } catch (x) {} ta.remove(); }
                    });
                });
                apply();
            })();
            <?php Sentry_Inline::script( 'sentry-settings-js2', [] ); ?>
        </div>

        <!-- Registration Form (2.1.0) -->
        <div class="sentry-settings-form">
            <h2><?php esc_html_e( 'Registration Form', 'studio-sentry' ); ?></h2>
            <p style="font-size:13px; color:#666; margin:-8px 0 16px; line-height:1.6;">
                <?php esc_html_e( 'The registration form starts by asking who is being registered. Parents registering a child fill in the form as before. Adults registering themselves skip the school and parent questions; they must be 18 or older. Every registration asks for an emergency contact.', 'studio-sentry' ); ?>
            </p>
            <div class="sentry-form-row">
                <label><?php esc_html_e( 'Adult students', 'studio-sentry' ); ?></label>
                <span>
                    <input type="hidden" name="sentry_allow_adult_signup" value="0">
                    <label style="font-weight:normal;"><input type="checkbox" name="sentry_allow_adult_signup" value="1" <?php checked( Sentry_Fields::adult_signup_allowed() ); ?>> <?php esc_html_e( 'Let adults register themselves', 'studio-sentry' ); ?></label>
                    <br><small style="color:#666;"><?php esc_html_e( 'When this is off, the form is for parents registering a child only.', 'studio-sentry' ); ?></small>
                </span>
            </div>
        </div>

        <!-- Registration Waiver (Studio Sentry 1.9.1) -->
        <div class="sentry-settings-form">
            <h2>Registration Waiver</h2>
            <p style="font-size:13px; color:#666; margin:-8px 0 16px; line-height:1.6;">
                Shown on the last step of the registration form, above the box where the parent types their name as a signature.
                Write <code>{studio}</code> for the studio name and <code>{website}</code> for the website address; they are filled in for you.
                Leave the text empty to use the standard wording shown in grey. The standard wording is a starting point, not legal advice: have it checked for your studio and state.
            </p>
            <div class="sentry-form-row">
                <label>Heading</label>
                <input type="text" name="sentry_waiver_title" value="<?php echo esc_attr( $s( 'waiver_title' ) ); ?>" placeholder="Acknowledgment &amp; Release">
            </div>
            <div class="sentry-form-row">
                <label>Waiver text</label>
                <textarea name="sentry_waiver_text" rows="9" placeholder="<?php echo esc_attr( Sentry_Settings::WAIVER_DEFAULT ); ?>"><?php echo esc_textarea( $s( 'waiver_text' ) ); ?></textarea>
            </div>
            <?php do_action( 'sentry_settings_waiver_after' ); // 2.3.0: Studio Sentry Pro adds waiver templates here ?>
        </div>

        <!-- Email Settings -->
        <div class="sentry-settings-form">
            <h2>Email Settings</h2>
            <p style="font-size:13px; color:#666; margin:-8px 0 16px; line-height:1.6;">
                Control the sender name on outgoing emails and where studio alerts go.
            </p>

            <div class="sentry-form-row">
                <label>From Name</label>
                <input type="text" name="sentry_from_email_name" value="<?php echo esc_attr( $s( 'from_email_name' ) ); ?>">
            </div>

            <div class="sentry-form-row">
                <label>Studio Notification Email</label>
                <input type="email" name="sentry_notification_email" value="<?php echo esc_attr( $s( 'notification_email' ) ); ?>" placeholder="e.g. office@yourstudio.com">
                <p style="font-size:12px; color:#888; margin:4px 0 0; line-height:1.5;">
                    Where to send alerts about new registrations, contact form messages, signed forms, payments and new problems found by the site health check. If left blank, they go to the WordPress admin email, except site health alerts, which are then not sent.
                </p>
            </div>

            <?php do_action( 'sentry_settings_email_rows', $s );   // 2.0.0: other plugins' email settings (Studio Sentry Pro) ?>

            <div class="sentry-form-row">
                <label>Timezone</label>
                <input type="text" name="sentry_timezone" value="<?php echo esc_attr( $s( 'timezone', 'America/New_York' ) ); ?>">
            </div>
        </div>

        <!-- Spam Protection (1.16.0) -->
        <div class="sentry-settings-form">
            <h2>Spam Protection</h2>
            <p style="font-size:13px; color:#666; margin:-8px 0 16px; line-height:1.6;">
                Cloudflare Turnstile adds a security check to the registration, contact and online document forms (and to forms other Studio Sentry plugins add).
                Most families see only a small box that ticks itself. It is free: in the Cloudflare dashboard open <em>Turnstile</em>, add a widget for this site's domain (Managed mode), then paste both keys here.
                While either box is empty the forms work without it.
            </p>
            <p style="font-size:13px; margin:0 0 14px;">
                <strong>Status:</strong>
                <?php if ( Sentry_Turnstile::enabled() ) : ?>
                    <span style="color:#2E7D32;">On</span>
                <?php else : ?>
                    <span style="color:#888;">Off</span>
                <?php endif; ?>
            </p>

            <div class="sentry-form-row">
                <label>Site Key</label>
                <input type="text" name="sentry_turnstile_site_key" value="<?php echo esc_attr( $s( 'turnstile_site_key', '' ) ); ?>" autocomplete="off" spellcheck="false" style="width:340px;">
            </div>

            <div class="sentry-form-row">
                <label>Secret Key</label>
                <input type="password" name="sentry_turnstile_secret_key" value="" autocomplete="new-password" spellcheck="false" style="width:340px;"
                       placeholder="<?php echo Sentry_Turnstile::has_secret() ? esc_attr__( 'Saved. Leave blank to keep it', 'studio-sentry' ) : ''; ?>">
                <p style="font-size:12px; color:#888; margin:4px 0 0; line-height:1.5;">
                    The secret key is never shown again after it is saved. Type a new one to replace it.
                </p>
            </div>

            <?php if ( $s( 'turnstile_site_key', '' ) !== '' || Sentry_Turnstile::has_secret() ) : ?>
            <div class="sentry-form-row">
                <label>Remove Keys</label>
                <label style="font-weight:normal;"><input type="checkbox" name="sentry_turnstile_remove" value="1"> Remove both keys and switch Turnstile off</label>
            </div>
            <?php endif; ?>
        </div>

        <p>
            <input type="submit" name="sentry_settings_save" class="sentry-btn sentry-btn-primary" value="Save Settings" style="padding:10px 32px; font-size:14px;">
        </p>
    </form>
    <?php endif; // end studio tab ?>

    <?php if ( $active_tab === 'payments' ) { include SENTRY_PATH . 'admin/views/settings-payments.php'; } ?>

    <?php if ( ! in_array( $active_tab, [ 'studio', 'payments' ], true ) ) { do_action( 'sentry_settings_tab_' . $active_tab ); } ?>

</div>
