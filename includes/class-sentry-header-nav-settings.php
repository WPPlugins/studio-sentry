<?php
/**
 * CS Header Nav — Settings Page
 *
 * Adds a WP Admin settings page under Settings → Header Nav
 * with tabbed controls for every hardcoded element in the plugin.
 *
 * Include from main plugin file:
 *   require_once plugin_dir_path(__FILE__) . 'class-sentry-header-nav-settings.php';
 *   $settings = new Sentry_Header_Nav_Settings();
 *
 * Retrieve in render_header():
 *   $opts = Sentry_Header_Nav_Settings::get();
 *   $logo = $opts['logo_image'];
 *
 * @package Sentry_Header_Nav
 * @version 1.3.0
 */

if (!defined('ABSPATH')) exit;

class Sentry_Header_Nav_Settings {

    /** Option key in wp_options */
    const OPTION_KEY = 'sentry_header_nav_settings';

    /** All default values — single source of truth */
    private static $defaults = [

        // ── Announcement Bar ──────────────────────────
        'announcement_enabled'         => true,
        'announcement_messages'        => [
            ['text' => 'Registration is open', 'highlight' => 'for the new season'],
            ['text' => 'New students welcome:', 'highlight' => 'all ages and levels'],
            ['text' => 'Free Trial Class —', 'highlight' => 'Call to Schedule'],
        ],
        'announcement_speed'           => 30,       // seconds for one full loop
        'announcement_height'          => 30,       // px
        'announcement_bg'              => '#f1f1f1',
        'announcement_text_color'      => '#7C3AED',
        'announcement_highlight_color' => '#333333',
        'announcement_border_color'    => '#c5c5c5',
        'announcement_font_size'       => '0.6',    // rem
        'announcement_letter_spacing'  => '0.07',   // rem
        'announcement_text_transform'  => 'uppercase',
        'announcement_z_index'         => 1000,

        // ── Logo ──────────────────────────────────────
        'logo_image'                   => '',        // attachment URL (media uploader)
        'logo_alt'                     => '',
        'logo_height_desktop'          => 110,       // px
        'logo_height_mobile'           => 80,        // px (0 = work it out from the width)
        'logo_width_desktop'           => 0,         // px, optional (0 = work it out from the height) (1.9.0)
        'logo_width_mobile'            => 0,         // px, optional (1.9.0)
        'logo_offset'                  => 5,         // px vertical offset (top)
        'logo_url'                     => '',        // empty = home_url()

        // ── Header ────────────────────────────────────
        'header_bg'                    => '#F5F5F5',
        'header_height_desktop'        => 100,       // px
        'header_height_mobile'         => 80,        // px
        'header_max_width'             => 1280,      // px
        'header_padding'               => '0 1.25rem',
        'header_sticky'                => true,
        'header_shadow'                => '0 2px 20px rgba(0,0,0,0.08)',
        'header_z_index'               => 999,

        // ── Desktop Navigation ────────────────────────
        'nav_font_size'                => '0.8',     // rem
        'nav_font_weight'              => '500',
        'nav_letter_spacing'           => '0.04',    // em
        'nav_text_transform'           => 'uppercase',
        'nav_text_color'               => '#333333',
        'nav_hover_color'              => '#7C3AED',
        'nav_item_gap'                 => 28,        // px gap between top-level items
        'dropdown_bg'                  => '#ffffff',
        'dropdown_text_color'          => '#333333',
        'dropdown_hover_bg'            => '#f9f9f9',
        'dropdown_border_color'        => '#7C3AED', // top accent border
        'dropdown_shadow'              => '0 12px 28px rgba(0,0,0,0.10)',
        'dropdown_min_width'           => 220,       // px

        // ── CTA Button ────────────────────────────────
        'cta_text'                     => 'Register Now',
        'cta_url'                      => '/registration',
        'follow_site_colors'           => true,      // button and highlights use the site's main colour (Pages › Brand / theme)
        'cta_bg'                       => '#7C3AED',
        'cta_text_color'               => '#ffffff',
        'cta_hover_bg'                 => '#6D28D9',
        'cta_font_size'                => '0.8',     // rem
        'cta_font_weight'              => '500',
        'cta_padding'                  => '10px 40px',
        'cta_border_radius'            => 5,         // px
        'cta_letter_spacing'           => '0.08',    // em
        'cta_text_transform'           => 'uppercase',
        'cta_show_desktop'             => true,
        'cta_show_mobile'              => true,

        // ── Secondary CTA (e.g. Parent Portal) ────────
        'cta2_enabled'                 => false,
        'cta2_text'                    => 'Parent Portal',
        'cta2_url'                     => '',
        'cta2_new_tab'                 => true,
        'cta2_style'                   => 'outline',   // outline | solid

        // ── Shrink on scroll ──────────────────────────
        'header_shrink'                => true,
        'header_shrink_height'         => 50,        // px header height once scrolled
        'logo_shrink_height'           => 44,        // px logo height once scrolled

        // ── Mobile Overlay ────────────────────────────
        'mobile_width'                 => 100,       // % of viewport
        'mobile_bg'                    => '#F5F5F5',
        'mobile_text_color'            => '#333333',
        'mobile_text_size'             => '1.05',    // rem
        'mobile_text_weight'           => '500',
        'mobile_accent_color'          => '#7C3AED',
        'mobile_submenu_bg'            => '#eeeeee',
        'mobile_submenu_text_color'    => '#555555',
        'mobile_item_border_color'     => '#e0e0e0',
        'mobile_slide_speed'           => '0.35',    // seconds
        'mobile_breakpoint'            => 1024,      // px — desktop kicks in at this width

        // ── Hamburger ─────────────────────────────────
        'hamburger_color'              => '#333333',
        'hamburger_active_color'       => '#333333',
        'hamburger_size'               => 22,        // px width of the bars
        'hamburger_bar_height'         => 2,         // px

        // ── Typography (Global) ───────────────────────
        'font_family'                  => 'Libre Franklin',
        'font_url'                     => '',   // 2.0.0: Libre Franklin is bundled; a URL here is only for a font the studio adds
    ];

    /** Tabs config */
    private $tabs = [
        'announcement' => 'Announcement Bar',
        'header'       => 'Header & Logo',
        'navigation'   => 'Navigation',
        'cta'          => 'CTA Button',
        'mobile'       => 'Mobile Menu',
        'typography'   => 'Typography',
    ];


    /* ═══════════════════════════════════════════════════
       CONSTRUCTOR
       ═══════════════════════════════════════════════════ */

    public function __construct() {
        add_action('admin_menu', [$this, 'add_settings_page']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('admin_init', [$this, 'register_settings']);
    }


    /* ═══════════════════════════════════════════════════
       PUBLIC: GET SETTINGS (static — call from anywhere)
       ═══════════════════════════════════════════════════ */

    /**
     * Retrieve all settings merged with defaults.
     * Usage: $opts = Sentry_Header_Nav_Settings::get();
     *        $opts = Sentry_Header_Nav_Settings::get('logo_image');
     */
    public static function get($key = null) {
        $saved = get_option(self::OPTION_KEY, []);
        $opts  = wp_parse_args($saved, self::$defaults);

        // Ensure announcement_messages is always an array
        if (!is_array($opts['announcement_messages'])) {
            $opts['announcement_messages'] = self::$defaults['announcement_messages'];
        }

        if ($key !== null) {
            return isset($opts[$key]) ? $opts[$key] : null;
        }
        return $opts;
    }

    /** Return raw defaults (useful for reset) */
    public static function defaults() {
        return self::$defaults;
    }


    /* ═══════════════════════════════════════════════════
       ADMIN PAGE REGISTRATION
       ═══════════════════════════════════════════════════ */

    public function add_settings_page() {
        add_submenu_page(
            'sentry-scheduler',           // Parent: Studio Sentry top-level menu
            'Header Nav Settings',         // Page title
            'Header Nav',                  // Menu title
            'manage_options',              // Capability
            'sentry-header-nav-settings',  // Slug
            [$this, 'render_settings_page']
        );
    }

    public function register_settings() {
        register_setting(self::OPTION_KEY, self::OPTION_KEY, [
            'type'              => 'array',
            'sanitize_callback' => [$this, 'sanitize_settings'],
        ]);
    }


    /* ═══════════════════════════════════════════════════
       ADMIN ASSETS
       ═══════════════════════════════════════════════════ */

    public function enqueue_admin_assets($hook) {
        // Submenu of Studio Sentry, so the hook is '<parent>_page_sentry-header-nav-settings'
        if (substr($hook, -strlen('_page_sentry-header-nav-settings')) !== '_page_sentry-header-nav-settings') return;

        // WordPress color picker
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');

        // WordPress media uploader
        wp_enqueue_media();

        // Our admin CSS + JS (inline)
        add_action('admin_footer', [$this, 'render_admin_scripts']);
    }


    /* ═══════════════════════════════════════════════════
       SANITIZE
       ═══════════════════════════════════════════════════ */

    public function sanitize_settings($input) {
        $clean = [];
        $defs  = self::$defaults;

        // Booleans — checkboxes
        $booleans = [
            'announcement_enabled', 'header_sticky', 'header_shrink',
            'cta_show_desktop', 'cta_show_mobile', 'cta2_enabled', 'cta2_new_tab', 'follow_site_colors',
        ];

        // Integers
        $integers = [
            'announcement_speed', 'announcement_height', 'announcement_z_index',
            'logo_height_desktop', 'logo_height_mobile', 'logo_width_desktop', 'logo_width_mobile', 'logo_offset',
            'header_height_desktop', 'header_height_mobile', 'header_max_width', 'header_z_index',
            'header_shrink_height', 'logo_shrink_height',
            'nav_item_gap', 'dropdown_min_width',
            'cta_border_radius',
            'mobile_width', 'mobile_breakpoint',
            'hamburger_size', 'hamburger_bar_height',
        ];

        // 2.5.2: a form that arrives damaged changes nothing: no form at all, a list where one value belongs, a tick box or
        // number that is not one, or an announcement that is not two texts.
        $types = array_fill_keys(array_keys($defs), 'textarea');
        foreach ($booleans as $key) $types[$key] = 'bool';
        foreach ($integers as $key) $types[$key] = 'int';
        foreach (['logo_url', 'logo_image', 'cta_url', 'cta2_url', 'font_url'] as $key) $types[$key] = 'url';
        $types['announcement_messages'] = ['list' => ['fields' => ['text' => 'text', 'highlight' => 'text']], 'max' => 100];
        $read = is_array($input) && $input ? Sentry_Guard::clean($input, ['fields' => $types]) : null;
        if (!$read || Sentry_Guard::bad()) {
            if (function_exists('add_settings_error')) add_settings_error(self::OPTION_KEY, 'sentry_damaged', 'Nothing was saved, because part of the form could not be read. Please try again.');
            return get_option(self::OPTION_KEY, []);
        }
        $input = $read;   // the fields of this form only

        foreach ($booleans as $key) {
            $clean[$key] = !empty($input[$key]);
        }

        foreach ($integers as $key) {
            $clean[$key] = isset($input[$key]) ? absint($input[$key]) : $defs[$key];
        }

        // Clamp mobile width 30-100
        $clean['mobile_width'] = max(30, min(100, $clean['mobile_width']));

        // Colors (hex or rgba)
        $colors = [
            'announcement_bg', 'announcement_text_color', 'announcement_highlight_color', 'announcement_border_color',
            'header_bg',
            'nav_text_color', 'nav_hover_color',
            'dropdown_bg', 'dropdown_text_color', 'dropdown_hover_bg', 'dropdown_border_color',
            'cta_bg', 'cta_text_color', 'cta_hover_bg',
            'mobile_bg', 'mobile_text_color', 'mobile_accent_color',
            'mobile_submenu_bg', 'mobile_submenu_text_color', 'mobile_item_border_color',
            'hamburger_color', 'hamburger_active_color',
        ];
        foreach ($colors as $key) {
            $clean[$key] = isset($input[$key]) ? self::clean_color($input[$key], $defs[$key]) : $defs[$key];
        }

        // Plain text (2.4.1: every value below is checked by its type; anything else keeps the default)
        foreach (['logo_alt', 'cta_text', 'cta2_text'] as $key) {
            $clean[$key] = isset($input[$key]) ? sanitize_text_field($input[$key]) : $defs[$key];
        }
        // Addresses: a full URL or a path on this site
        foreach (['logo_url', 'logo_image', 'cta_url', 'cta2_url', 'font_url'] as $key) {
            $clean[$key] = isset($input[$key]) ? esc_url_raw(trim((string) $input[$key])) : $defs[$key];
        }
        // Spacing: one to four lengths, such as "10px 40px" or "0 1.25rem"
        foreach (['header_padding', 'cta_padding'] as $key) {
            $v = isset($input[$key]) ? trim((string) $input[$key]) : '';
            $clean[$key] = preg_match('/^(?:-?(?:\d+|\d*\.\d+)(?:px|rem|em|%|vw|vh)?)(?:\s+-?(?:\d+|\d*\.\d+)(?:px|rem|em|%|vw|vh)?){0,3}$/', $v) ? $v : $defs[$key];
        }
        // Shadows: "none", or offsets in px/rem/em and a colour (hex or rgb/rgba)
        foreach (['header_shadow', 'dropdown_shadow'] as $key) {
            $v = isset($input[$key]) ? trim((string) $input[$key]) : '';
            $clean[$key] = self::clean_shadow($v) ?? $defs[$key];
        }
        $clean['cta2_style'] = in_array($input['cta2_style'] ?? '', ['outline', 'solid'], true) ? $input['cta2_style'] : $defs['cta2_style'];
        foreach (['announcement_text_transform', 'nav_text_transform', 'cta_text_transform'] as $key) {
            $clean[$key] = in_array($input[$key] ?? '', ['none', 'uppercase', 'lowercase', 'capitalize'], true) ? $input[$key] : $defs[$key];
        }
        // A font family name: letters, digits, spaces and hyphens
        $ff = isset($input['font_family']) ? trim((string) $input['font_family']) : '';
        $clean['font_family'] = preg_match('/^[A-Za-z0-9][A-Za-z0-9 \-]{0,60}$/', $ff) ? $ff : $defs['font_family'];

        // Numeric strings (rem, em, seconds)
        $numerics = [
            'announcement_font_size', 'announcement_letter_spacing',
            'nav_font_size', 'nav_font_weight', 'nav_letter_spacing',
            'cta_font_size', 'cta_font_weight', 'cta_letter_spacing',
            'mobile_text_size', 'mobile_text_weight', 'mobile_slide_speed',
        ];
        foreach ($numerics as $key) {
            $v = isset($input[$key]) ? trim((string) $input[$key]) : '';
            $clean[$key] = preg_match('/^-?(?:\d+|\d*\.\d+)$/', $v) ? $v : $defs[$key];   // 2.4.1: a number only
        }
        foreach (['nav_font_weight', 'cta_font_weight', 'mobile_text_weight'] as $key) {
            $w = (int) $clean[$key];
            if ($w < 100 || $w > 900) $clean[$key] = $defs[$key];
        }

        // Announcement messages (repeatable)
        $clean['announcement_messages'] = [];
        if (!empty($input['announcement_messages']) && is_array($input['announcement_messages'])) {
            foreach ($input['announcement_messages'] as $msg) {
                $text      = isset($msg['text']) ? sanitize_text_field($msg['text']) : '';
                $highlight = isset($msg['highlight']) ? sanitize_text_field($msg['highlight']) : '';
                if ($text !== '' || $highlight !== '') {
                    $clean['announcement_messages'][] = [
                        'text'      => $text,
                        'highlight' => $highlight,
                    ];
                }
            }
        }
        if (empty($clean['announcement_messages'])) {
            $clean['announcement_messages'] = $defs['announcement_messages'];
        }

        return $clean;
    }


    /** 2.4.1: a CSS colour: #hex (3, 4, 6 or 8 digits), rgb()/rgba() or "transparent"; otherwise $default. */
    public static function clean_color($v, $default) {
        $v = trim((string) $v);
        if (strtolower($v) === 'transparent' || preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $v)) return $v;
        if (preg_match('/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(?:,\s*(0|1|0?\.\d+|1\.0+)\s*)?\)$/', $v, $m)
            && max((int) $m[1], (int) $m[2], (int) $m[3]) <= 255) return $v;
        return $default;
    }

    /** 2.4.1: a CSS box-shadow of up to three shadows, each offsets/blur/spread (px, rem, em) and a colour; null when not one. */
    public static function clean_shadow($v) {
        if ($v === 'none') return $v;
        $len   = '-?(?:\d+|\d*\.\d+)(?:px|rem|em)?';
        $color = '(?:#[0-9a-fA-F]{3,8}|rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(?:,\s*(?:0|1|0?\.\d+)\s*)?\))';
        $one   = '(?:inset\s+)?' . $len . '(?:\s+' . $len . '){1,3}(?:\s+' . $color . ')?';
        return preg_match('/^' . $one . '(?:\s*,\s*' . $one . '){0,2}$/', $v) ? $v : null;
    }

    /* ═══════════════════════════════════════════════════
       RENDER: MAIN SETTINGS PAGE
       ═══════════════════════════════════════════════════ */

    /**
     * "This logo: 1000 × 432 pixels" for the logo chosen in the Media Library (1.9.0).
     * Warns when it is under twice the desktop display height.
     */
    public static function logo_dims_html($url) {
        if (!$url) return '';
        $id = attachment_url_to_postid($url);
        $m  = $id ? wp_get_attachment_metadata($id) : [];
        $w  = (int) ($m['width'] ?? 0);
        $h  = (int) ($m['height'] ?? 0);
        if (!$w || !$h) return '';
        $o    = self::get();
        $show = (int) $o['logo_height_desktop'] ?: ((int) $o['logo_width_desktop'] ? (int) round($o['logo_width_desktop'] * $h / $w) : 110);
        $small = $h < 2 * $show;
        return 'This logo: ' . $w . ' &times; ' . $h . ' pixels' . ($small
            ? '. <strong>Smaller than ' . (2 * $show) . ' pixels tall</strong>, so it may look soft on phones.'
            : ' &#10003;');
    }

    public function render_settings_page() {
        if (!current_user_can('manage_options')) return;

        $opts       = self::get();
        $active_tab = isset($_GET['tab']) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'announcement'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only value from the address bar (filter, tab or message); nothing is changed
        if (!array_key_exists($active_tab, $this->tabs)) $active_tab = 'announcement';

        ?>
        <div class="wrap sentry-hn-settings-wrap">
            <h1>Header</h1>
            <p class="sentry-hn-subtitle">Manage your site header — announcement bar, logo, navigation, CTA button, mobile menu, and typography. Changes apply site-wide wherever the <code>[sentry_header]</code> shortcode renders.</p>

            <!-- Tabs -->
            <nav class="nav-tab-wrapper sentry-hn-tabs">
                <?php foreach ($this->tabs as $slug => $label): ?>
                    <a href="?page=sentry-header-nav-settings&tab=<?php echo esc_attr($slug); ?>"
                       class="nav-tab <?php echo $active_tab === $slug ? 'nav-tab-active' : ''; ?>">
                        <?php echo esc_html($label); ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <form method="post" action="options.php" class="sentry-hn-form">
                <?php
                settings_fields(self::OPTION_KEY);

                // Output ALL hidden fields for non-active tabs so they aren't wiped on save
                $this->render_hidden_fields($opts, $active_tab);

                // Render active tab
                $method = 'render_tab_' . $active_tab;
                if (method_exists($this, $method)) {
                    echo '<div class="sentry-hn-tab-content">';
                    $this->$method($opts);
                    echo '</div>';
                }
                ?>
                <div class="sentry-hn-actions">
                    <?php submit_button('Save Settings', 'primary', 'submit', false); ?>
                    <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=sentry-header-nav-settings&tab=' . $active_tab . '&reset=1' ), 'sentry_header_reset' ) ); ?>"
                       class="button sentry-hn-reset"
                       data-sentry-confirm="Reset all settings on this tab to defaults?">
                        Reset Tab to Defaults
                    </a>
                </div>
            </form>
        </div>
        <?php
    }


    /* ═══════════════════════════════════════════════════
       RENDER: HIDDEN FIELDS (preserve non-active tabs)
       ═══════════════════════════════════════════════════ */

    private function render_hidden_fields($opts, $active_tab) {
        $tab_fields = $this->get_tab_field_keys();
        $name       = self::OPTION_KEY;

        foreach ($tab_fields as $tab => $keys) {
            if ($tab === $active_tab) continue;
            foreach ($keys as $key) {
                if ($key === 'announcement_messages') {
                    // Serialize messages as hidden fields
                    if (!empty($opts['announcement_messages'])) {
                        foreach ($opts['announcement_messages'] as $i => $msg) {
                            echo '<input type="hidden" name="' . esc_attr($name) . '[announcement_messages][' . esc_attr($i) . '][text]" value="' . esc_attr($msg['text']) . '">';
                            echo '<input type="hidden" name="' . esc_attr($name) . '[announcement_messages][' . esc_attr($i) . '][highlight]" value="' . esc_attr($msg['highlight']) . '">';
                        }
                    }
                    continue;
                }
                $val = isset($opts[$key]) ? $opts[$key] : '';
                if (is_bool($val) || $val === 0 || $val === '0' || $val === 1 || $val === '1') {
                    echo '<input type="hidden" name="' . esc_attr($name) . '[' . esc_attr($key) . ']" value="' . ($val ? '1' : '0') . '">';
                } else {
                    echo '<input type="hidden" name="' . esc_attr($name) . '[' . esc_attr($key) . ']" value="' . esc_attr($val) . '">';
                }
            }
        }
    }

    /** Map every setting key to its tab */
    private function get_tab_field_keys() {
        return [
            'announcement' => [
                'announcement_enabled', 'announcement_messages', 'announcement_speed',
                'announcement_height', 'announcement_bg', 'announcement_text_color',
                'announcement_highlight_color', 'announcement_border_color',
                'announcement_font_size', 'announcement_letter_spacing', 'announcement_text_transform', 'announcement_z_index',
            ],
            'header' => [
                'logo_image', 'logo_alt', 'logo_height_desktop', 'logo_height_mobile', 'logo_width_desktop', 'logo_width_mobile', 'logo_offset', 'logo_url',
                'header_bg', 'header_height_desktop', 'header_height_mobile',
                'header_max_width', 'header_padding', 'header_sticky', 'header_shadow', 'header_z_index',
                'header_shrink', 'header_shrink_height', 'logo_shrink_height',
            ],
            'navigation' => [
                'nav_font_size', 'nav_font_weight', 'nav_letter_spacing', 'nav_text_transform',
                'nav_text_color', 'nav_hover_color', 'nav_item_gap',
                'dropdown_bg', 'dropdown_text_color', 'dropdown_hover_bg',
                'dropdown_border_color', 'dropdown_shadow', 'dropdown_min_width',
            ],
            'cta' => [
                'cta_text', 'cta_url', 'cta_bg', 'cta_text_color', 'cta_hover_bg',
                'cta_font_size', 'cta_font_weight', 'cta_padding', 'cta_border_radius',
                'cta_letter_spacing', 'cta_text_transform', 'cta_show_desktop', 'cta_show_mobile',
                'cta2_enabled', 'cta2_text', 'cta2_url', 'cta2_new_tab', 'cta2_style', 'follow_site_colors',
            ],
            'mobile' => [
                'mobile_width', 'mobile_bg', 'mobile_text_color', 'mobile_text_size', 'mobile_text_weight',
                'mobile_accent_color', 'mobile_submenu_bg', 'mobile_submenu_text_color',
                'mobile_item_border_color', 'mobile_slide_speed', 'mobile_breakpoint',
                'hamburger_color', 'hamburger_active_color', 'hamburger_size', 'hamburger_bar_height',
            ],
            'typography' => [
                'font_family', 'font_url',
            ],
        ];
    }


    /* ═══════════════════════════════════════════════════
       TAB: ANNOUNCEMENT BAR
       ═══════════════════════════════════════════════════ */

    private function render_tab_announcement($opts) {
        $n = self::OPTION_KEY;
        ?>
        <h2>Announcement Bar</h2>
        <p class="description">The scrolling marquee bar at the very top of the site. Add, remove, or reorder messages below.</p>

        <table class="form-table">
            <tr>
                <th>Enable</th>
                <td>
                    <label>
                        <input type="hidden" name="<?php echo esc_attr($n); ?>[announcement_enabled]" value="0">
                        <input type="checkbox" name="<?php echo esc_attr($n); ?>[announcement_enabled]" value="1"
                            <?php checked($opts['announcement_enabled']); ?>>
                        Show the announcement bar
                    </label>
                </td>
            </tr>
        </table>

        <!-- Repeatable messages -->
        <h3>Messages</h3>
        <p class="description">Each message has <strong>text</strong> (magenta by default) and an optional <strong>highlight</strong> (dark by default). Leave highlight empty for a single-color message.</p>

        <div id="sentry-hn-messages">
            <?php
            $msgs = $opts['announcement_messages'];
            if (empty($msgs)) $msgs = [['text' => '', 'highlight' => '']];
            foreach ($msgs as $i => $msg):
            ?>
            <div class="sentry-hn-message-row" data-index="<?php echo esc_attr($i); ?>">
                <span class="sentry-hn-drag-handle" title="Drag to reorder">☰</span>
                <label>
                    <span class="sentry-hn-field-label">Text</span>
                    <input type="text" name="<?php echo esc_attr($n); ?>[announcement_messages][<?php echo esc_attr($i); ?>][text]"
                           value="<?php echo esc_attr($msg['text']); ?>" class="regular-text">
                </label>
                <label>
                    <span class="sentry-hn-field-label">Highlight</span>
                    <input type="text" name="<?php echo esc_attr($n); ?>[announcement_messages][<?php echo esc_attr($i); ?>][highlight]"
                           value="<?php echo esc_attr($msg['highlight']); ?>" class="regular-text">
                </label>
                <button type="button" class="button sentry-hn-remove-msg" title="Remove this message">✕</button>
            </div>
            <?php endforeach; ?>
        </div>
        <p><button type="button" class="button" id="sentry-hn-add-msg">+ Add Message</button></p>

        <table class="form-table">
            <tr>
                <th>Scroll Speed</th>
                <td>
                    <input type="number" name="<?php echo esc_attr($n); ?>[announcement_speed]"
                           value="<?php echo esc_attr($opts['announcement_speed']); ?>"
                           min="5" max="120" step="1" class="small-text"> seconds per loop
                    <p class="description">Lower = faster scroll. Default: 30</p>
                </td>
            </tr>
            <tr>
                <th>Bar Height</th>
                <td>
                    <input type="number" name="<?php echo esc_attr($n); ?>[announcement_height]"
                           value="<?php echo esc_attr($opts['announcement_height']); ?>"
                           min="20" max="60" step="1" class="small-text"> px
                </td>
            </tr>
            <tr>
                <th>Font Size</th>
                <td>
                    <input type="number" name="<?php echo esc_attr($n); ?>[announcement_font_size]"
                           value="<?php echo esc_attr($opts['announcement_font_size']); ?>"
                           min="0.4" max="1.2" step="0.05" class="small-text"> rem
                </td>
            </tr>
            <tr>
                <th>Letter Spacing</th>
                <td>
                    <input type="number" name="<?php echo esc_attr($n); ?>[announcement_letter_spacing]"
                           value="<?php echo esc_attr($opts['announcement_letter_spacing']); ?>"
                           min="0" max="0.3" step="0.01" class="small-text"> rem
                </td>
            </tr>
            <tr>
                <th>Text Transform</th>
                <td><?php $this->render_text_transform_select($n . '[announcement_text_transform]', $opts['announcement_text_transform']); ?></td>
            </tr>
            <tr>
                <th>Z-Index</th>
                <td>
                    <input type="number" name="<?php echo esc_attr($n); ?>[announcement_z_index]" value="<?php echo esc_attr($opts['announcement_z_index']); ?>" min="1" max="9999" class="small-text">
                    <p class="description">Stacking order. Must be higher than the header z-index (<?php echo esc_html($opts['header_z_index']); ?>) to stay visible on scroll, or lower to tuck behind it.</p>
                </td>
            </tr>
        </table>

        <h3>Colors</h3>
        <table class="form-table">
            <tr>
                <th>Background</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[announcement_bg]" value="<?php echo esc_attr($opts['announcement_bg']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Text Color</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[announcement_text_color]" value="<?php echo esc_attr($opts['announcement_text_color']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Highlight Color</th>
                <td>
                    <input type="text" name="<?php echo esc_attr($n); ?>[announcement_highlight_color]" value="<?php echo esc_attr($opts['announcement_highlight_color']); ?>" class="sentry-hn-color">
                    <p class="description">The <code>&lt;span&gt;</code> text inside each message</p>
                </td>
            </tr>
            <tr>
                <th>Bottom Border</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[announcement_border_color]" value="<?php echo esc_attr($opts['announcement_border_color']); ?>" class="sentry-hn-color"></td>
            </tr>
        </table>
        <?php
    }


    /* ═══════════════════════════════════════════════════
       TAB: HEADER & LOGO
       ═══════════════════════════════════════════════════ */

    private function render_tab_header($opts) {
        $n = self::OPTION_KEY;
        ?>
        <h2>Logo</h2>
        <table class="form-table">
            <tr>
                <th>Logo Image</th>
                <td>
                    <div class="sentry-hn-media-field">
                        <input type="hidden" name="<?php echo esc_attr($n); ?>[logo_image]" id="sentry-hn-logo-url"
                               value="<?php echo esc_attr($opts['logo_image']); ?>">
                        <div id="sentry-hn-logo-preview" class="sentry-hn-logo-preview">
                            <?php if ($opts['logo_image']): ?>
                                <img src="<?php echo esc_url($opts['logo_image']); ?>" alt="Logo preview">
                            <?php endif; ?>
                        </div>
                        <button type="button" class="button" id="sentry-hn-logo-upload">Choose Image</button>
                        <button type="button" class="button sentry-hn-logo-remove" <?php echo $opts['logo_image'] ? '' : 'style="display:none"'; ?>>Remove</button>
                    </div>
                    <p class="description">Select from the Media Library. Leave empty to use a text-based site title.</p>
                </td>
            </tr>
            <tr>
                <th>Alt Text</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[logo_alt]" value="<?php echo esc_attr($opts['logo_alt']); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th>Logo Size</th>
                <td>
                    <?php $lz = function ($v) { return (int) $v > 0 ? (int) $v : ''; }; ?>
                    <div class="sentry-hn-size-grid">
                        <span>Desktop</span>
                        <label>Height <input type="number" name="<?php echo esc_attr($n); ?>[logo_height_desktop]" value="<?php echo esc_attr($lz($opts['logo_height_desktop'])); ?>" min="20" max="300" class="small-text" placeholder="auto"> px</label>
                        <label>Width <input type="number" name="<?php echo esc_attr($n); ?>[logo_width_desktop]" value="<?php echo esc_attr($lz($opts['logo_width_desktop'])); ?>" min="20" max="800" class="small-text" placeholder="auto"> px</label>
                        <span>Mobile</span>
                        <label>Height <input type="number" name="<?php echo esc_attr($n); ?>[logo_height_mobile]" value="<?php echo esc_attr($lz($opts['logo_height_mobile'])); ?>" min="20" max="200" class="small-text" placeholder="auto"> px</label>
                        <label>Width <input type="number" name="<?php echo esc_attr($n); ?>[logo_width_mobile]" value="<?php echo esc_attr($lz($opts['logo_width_mobile'])); ?>" min="20" max="500" class="small-text" placeholder="auto"> px</label>
                    </div>
                    <div class="sentry-hn-help">
                        <p><strong>Fill in the height or the width, whichever is easier.</strong> Leave the other box empty and Studio Sentry works it out from the shape of your logo, so it never looks stretched or squashed. If you fill in both, the logo is fitted inside that box and still keeps its shape.</p>
                        <p><strong>For the best results:</strong> a PNG with a see-through (transparent) background, or a WebP. Use JPG only if the logo sits on a plain white block.<br>
                        <?php $ex = (int) $opts['logo_height_desktop'] ?: 110; ?>
                        Smallest: twice the size it shows at (shown <?php echo (int) $ex; ?>&nbsp;px tall, as now, it should be at least <?php echo (int) (2 * $ex); ?>&nbsp;px tall), so it stays sharp on phones and high-resolution screens.<br>
                        Best: about 600&nbsp;&times;&nbsp;260&nbsp;px for a wide logo, or 400&nbsp;&times;&nbsp;400&nbsp;px for a square one.<br>
                        Largest: 1200&nbsp;px on the longest side and under 300&nbsp;KB. Bigger files only make the page slower.</p>
                        <p class="sentry-hn-logo-dims" id="sentry-hn-logo-dims"><?php echo wp_kses_post( self::logo_dims_html($opts['logo_image']) ); ?></p>
                    </div>
                </td>
            </tr>
            <tr>
                <th>Logo Vertical Offset</th>
                <td>
                    <input type="number" name="<?php echo esc_attr($n); ?>[logo_offset]" value="<?php echo esc_attr($opts['logo_offset']); ?>" min="0" max="40" class="small-text"> px
                    <p class="description">Pushes the logo down from its natural position. Use this to let the logo overflow below the header as a design accent. 0 = flush with header.</p>
                </td>
            </tr>
            <tr>
                <th>Logo Link URL</th>
                <td>
                    <input type="text" name="<?php echo esc_attr($n); ?>[logo_url]" value="<?php echo esc_attr($opts['logo_url']); ?>" class="regular-text" placeholder="Leave empty for homepage">
                </td>
            </tr>
        </table>

        <h2>Sticky Header</h2>
        <table class="form-table">
            <tr>
                <th>Enable Sticky</th>
                <td>
                    <label>
                        <input type="hidden" name="<?php echo esc_attr($n); ?>[header_sticky]" value="0">
                        <input type="checkbox" name="<?php echo esc_attr($n); ?>[header_sticky]" value="1"
                            <?php checked($opts['header_sticky']); ?>>
                        Header sticks to the top on scroll
                    </label>
                </td>
            </tr>
            <tr>
                <th>Shrink on Scroll</th>
                <td>
                    <label>
                        <input type="hidden" name="<?php echo esc_attr($n); ?>[header_shrink]" value="0">
                        <input type="checkbox" name="<?php echo esc_attr($n); ?>[header_shrink]" value="1"
                            <?php checked($opts['header_shrink']); ?>>
                        Header gets thinner and the logo smaller once the visitor scrolls down
                    </label>
                    <p class="description" style="margin-top:8px">
                        Header height when scrolled:
                        <input type="number" name="<?php echo esc_attr($n); ?>[header_shrink_height]" value="<?php echo esc_attr($opts['header_shrink_height']); ?>" min="40" max="120" class="small-text"> px
                        &nbsp;&nbsp; Logo height when scrolled:
                        <input type="number" name="<?php echo esc_attr($n); ?>[logo_shrink_height]" value="<?php echo esc_attr($opts['logo_shrink_height']); ?>" min="24" max="100" class="small-text"> px
                    </p>
                </td>
            </tr>
            <tr>
                <th>Background Color</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[header_bg]" value="<?php echo esc_attr($opts['header_bg']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Height (Desktop)</th>
                <td><input type="number" name="<?php echo esc_attr($n); ?>[header_height_desktop]" value="<?php echo esc_attr($opts['header_height_desktop']); ?>" min="50" max="200" class="small-text"> px</td>
            </tr>
            <tr>
                <th>Height (Mobile)</th>
                <td><input type="number" name="<?php echo esc_attr($n); ?>[header_height_mobile]" value="<?php echo esc_attr($opts['header_height_mobile']); ?>" min="40" max="150" class="small-text"> px</td>
            </tr>
            <tr>
                <th>Max Content Width</th>
                <td><input type="number" name="<?php echo esc_attr($n); ?>[header_max_width]" value="<?php echo esc_attr($opts['header_max_width']); ?>" min="960" max="1920" step="10" class="small-text"> px</td>
            </tr>
            <tr>
                <th>Inner Padding</th>
                <td>
                    <input type="text" name="<?php echo esc_attr($n); ?>[header_padding]" value="<?php echo esc_attr($opts['header_padding']); ?>" class="regular-text" placeholder="0 1.25rem">
                    <p class="description">CSS padding shorthand (e.g. <code>0 1.25rem</code> or <code>0 20px</code>)</p>
                </td>
            </tr>
            <tr>
                <th>Scroll Shadow</th>
                <td>
                    <input type="text" name="<?php echo esc_attr($n); ?>[header_shadow]" value="<?php echo esc_attr($opts['header_shadow']); ?>" class="regular-text" placeholder="0 2px 20px rgba(0,0,0,0.08)">
                    <p class="description">CSS box-shadow applied when the page is scrolled. Leave empty for no shadow.</p>
                </td>
            </tr>
            <tr>
                <th>Z-Index</th>
                <td><input type="number" name="<?php echo esc_attr($n); ?>[header_z_index]" value="<?php echo esc_attr($opts['header_z_index']); ?>" min="1" max="9999" class="small-text"></td>
            </tr>
        </table>
        <?php
    }


    /* ═══════════════════════════════════════════════════
       TAB: NAVIGATION
       ═══════════════════════════════════════════════════ */

    private function render_tab_navigation($opts) {
        $n = self::OPTION_KEY;
        ?>
        <h2>Desktop Navigation</h2>
        <table class="form-table">
            <tr>
                <th>Font Size</th>
                <td><input type="number" name="<?php echo esc_attr($n); ?>[nav_font_size]" value="<?php echo esc_attr($opts['nav_font_size']); ?>" min="0.5" max="1.4" step="0.05" class="small-text"> rem</td>
            </tr>
            <tr>
                <th>Font Weight</th>
                <td><?php $this->render_font_weight_select($n . '[nav_font_weight]', $opts['nav_font_weight']); ?></td>
            </tr>
            <tr>
                <th>Letter Spacing</th>
                <td><input type="number" name="<?php echo esc_attr($n); ?>[nav_letter_spacing]" value="<?php echo esc_attr($opts['nav_letter_spacing']); ?>" min="0" max="0.2" step="0.01" class="small-text"> em</td>
            </tr>
            <tr>
                <th>Text Transform</th>
                <td><?php $this->render_text_transform_select($n . '[nav_text_transform]', $opts['nav_text_transform']); ?></td>
            </tr>
            <tr>
                <th>Text Color</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[nav_text_color]" value="<?php echo esc_attr($opts['nav_text_color']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Hover Color</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[nav_hover_color]" value="<?php echo esc_attr($opts['nav_hover_color']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Item Spacing</th>
                <td><input type="number" name="<?php echo esc_attr($n); ?>[nav_item_gap]" value="<?php echo esc_attr($opts['nav_item_gap']); ?>" min="10" max="60" class="small-text"> px</td>
            </tr>
        </table>

        <h2>Dropdown Menus</h2>
        <table class="form-table">
            <tr>
                <th>Background</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[dropdown_bg]" value="<?php echo esc_attr($opts['dropdown_bg']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Text Color</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[dropdown_text_color]" value="<?php echo esc_attr($opts['dropdown_text_color']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Hover Background</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[dropdown_hover_bg]" value="<?php echo esc_attr($opts['dropdown_hover_bg']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Top Border Color</th>
                <td>
                    <input type="text" name="<?php echo esc_attr($n); ?>[dropdown_border_color]" value="<?php echo esc_attr($opts['dropdown_border_color']); ?>" class="sentry-hn-color">
                    <p class="description">Accent line at the top of each dropdown panel</p>
                </td>
            </tr>
            <tr>
                <th>Box Shadow</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[dropdown_shadow]" value="<?php echo esc_attr($opts['dropdown_shadow']); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th>Min Width</th>
                <td><input type="number" name="<?php echo esc_attr($n); ?>[dropdown_min_width]" value="<?php echo esc_attr($opts['dropdown_min_width']); ?>" min="120" max="400" class="small-text"> px</td>
            </tr>
        </table>
        <?php
    }


    /* ═══════════════════════════════════════════════════
       TAB: CTA BUTTON
       ═══════════════════════════════════════════════════ */

    private function render_tab_cta($opts) {
        $n = self::OPTION_KEY;
        ?>
        <h2>Call-to-Action Button</h2>
        <p class="description">The primary action button in the header (desktop) and at the bottom of the mobile menu overlay.</p>

        <table class="form-table">
            <tr>
                <th>Button Text</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[cta_text]" value="<?php echo esc_attr($opts['cta_text']); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th>Button URL</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[cta_url]" value="<?php echo esc_attr($opts['cta_url']); ?>" class="regular-text" placeholder="/registration"></td>
            </tr>
            <tr>
                <th>Show on Desktop</th>
                <td><label><input type="hidden" name="<?php echo esc_attr($n); ?>[cta_show_desktop]" value="0"><input type="checkbox" name="<?php echo esc_attr($n); ?>[cta_show_desktop]" value="1" <?php checked($opts['cta_show_desktop']); ?>> Visible in header</label></td>
            </tr>
            <tr>
                <th>Show on Mobile</th>
                <td><label><input type="hidden" name="<?php echo esc_attr($n); ?>[cta_show_mobile]" value="0"><input type="checkbox" name="<?php echo esc_attr($n); ?>[cta_show_mobile]" value="1" <?php checked($opts['cta_show_mobile']); ?>> Visible at bottom of mobile menu</label></td>
            </tr>
        </table>

        <h3>Secondary Button</h3>
        <p class="description">An optional second button shown next to the main one (for example, a Parent Portal link). It uses the same size and colors as the main button and follows the same Show on Desktop / Mobile settings.</p>
        <table class="form-table">
            <tr>
                <th>Show Secondary Button</th>
                <td><label><input type="hidden" name="<?php echo esc_attr($n); ?>[cta2_enabled]" value="0"><input type="checkbox" name="<?php echo esc_attr($n); ?>[cta2_enabled]" value="1" <?php checked($opts['cta2_enabled']); ?>> Enabled</label></td>
            </tr>
            <tr>
                <th>Button Text</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[cta2_text]" value="<?php echo esc_attr($opts['cta2_text']); ?>" class="regular-text"></td>
            </tr>
            <tr>
                <th>Button URL</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[cta2_url]" value="<?php echo esc_attr($opts['cta2_url']); ?>" class="regular-text" placeholder="https://"><p class="description">Leave blank to hide the button even when enabled.</p></td>
            </tr>
            <tr>
                <th>Open in New Tab</th>
                <td><label><input type="hidden" name="<?php echo esc_attr($n); ?>[cta2_new_tab]" value="0"><input type="checkbox" name="<?php echo esc_attr($n); ?>[cta2_new_tab]" value="1" <?php checked($opts['cta2_new_tab']); ?>> Opens in a new browser tab</label></td>
            </tr>
            <tr>
                <th>Style</th>
                <td>
                    <select name="<?php echo esc_attr($n); ?>[cta2_style]">
                        <option value="outline" <?php selected($opts['cta2_style'], 'outline'); ?>>Outline (border only)</option>
                        <option value="solid" <?php selected($opts['cta2_style'], 'solid'); ?>>Solid (same as main button)</option>
                    </select>
                </td>
            </tr>
        </table>

        <h3>Style</h3>
        <table class="form-table">
            <tr>
                <th>Site Colours</th>
                <td><label><input type="hidden" name="<?php echo esc_attr($n); ?>[follow_site_colors]" value="0"><input type="checkbox" name="<?php echo esc_attr($n); ?>[follow_site_colors]" value="1" <?php checked($opts['follow_site_colors']); ?>> Use the site's main colour</label>
                <p class="description">The button, its hover, the menu hover and the dropdown and mobile highlights follow the main colour set on Pages › Brand (or the theme). Untick to use the colours below instead.</p></td>
            </tr>
            <tr>
                <th>Background</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[cta_bg]" value="<?php echo esc_attr($opts['cta_bg']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Text Color</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[cta_text_color]" value="<?php echo esc_attr($opts['cta_text_color']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Hover Background</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[cta_hover_bg]" value="<?php echo esc_attr($opts['cta_hover_bg']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Font Size</th>
                <td><input type="number" name="<?php echo esc_attr($n); ?>[cta_font_size]" value="<?php echo esc_attr($opts['cta_font_size']); ?>" min="0.5" max="1.4" step="0.05" class="small-text"> rem</td>
            </tr>
            <tr>
                <th>Font Weight</th>
                <td><?php $this->render_font_weight_select($n . '[cta_font_weight]', $opts['cta_font_weight']); ?></td>
            </tr>
            <tr>
                <th>Padding</th>
                <td>
                    <input type="text" name="<?php echo esc_attr($n); ?>[cta_padding]" value="<?php echo esc_attr($opts['cta_padding']); ?>" class="regular-text" placeholder="10px 40px">
                    <p class="description">CSS padding shorthand</p>
                </td>
            </tr>
            <tr>
                <th>Border Radius</th>
                <td><input type="number" name="<?php echo esc_attr($n); ?>[cta_border_radius]" value="<?php echo esc_attr($opts['cta_border_radius']); ?>" min="0" max="50" class="small-text"> px</td>
            </tr>
            <tr>
                <th>Letter Spacing</th>
                <td><input type="number" name="<?php echo esc_attr($n); ?>[cta_letter_spacing]" value="<?php echo esc_attr($opts['cta_letter_spacing']); ?>" min="0" max="0.2" step="0.01" class="small-text"> em</td>
            </tr>
            <tr>
                <th>Text Transform</th>
                <td><?php $this->render_text_transform_select($n . '[cta_text_transform]', $opts['cta_text_transform']); ?></td>
            </tr>
        </table>
        <?php
    }


    /* ═══════════════════════════════════════════════════
       TAB: MOBILE MENU
       ═══════════════════════════════════════════════════ */

    private function render_tab_mobile($opts) {
        $n = self::OPTION_KEY;
        ?>
        <h2>Mobile Menu Overlay</h2>
        <p class="description">The slide-in panel that opens when the hamburger icon is tapped. Controls both the overlay panel and the hamburger toggle.</p>

        <table class="form-table">
            <tr>
                <th>Overlay Width</th>
                <td>
                    <input type="number" name="<?php echo esc_attr($n); ?>[mobile_width]" value="<?php echo esc_attr($opts['mobile_width']); ?>" min="30" max="100" class="small-text"> % of screen
                    <p class="description">100% = full screen. Lower values create a slide-in panel from the right with the page still visible behind it.</p>
                </td>
            </tr>
            <tr>
                <th>Desktop Breakpoint</th>
                <td>
                    <input type="number" name="<?php echo esc_attr($n); ?>[mobile_breakpoint]" value="<?php echo esc_attr($opts['mobile_breakpoint']); ?>" min="768" max="1440" step="1" class="small-text"> px
                    <p class="description">Mobile nav shows below this width; desktop nav shows at or above. Default: 1024</p>
                </td>
            </tr>
            <tr>
                <th>Slide Speed</th>
                <td><input type="number" name="<?php echo esc_attr($n); ?>[mobile_slide_speed]" value="<?php echo esc_attr($opts['mobile_slide_speed']); ?>" min="0.1" max="1" step="0.05" class="small-text"> seconds</td>
            </tr>
        </table>

        <h3>Colors</h3>
        <table class="form-table">
            <tr>
                <th>Background</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[mobile_bg]" value="<?php echo esc_attr($opts['mobile_bg']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Text Color</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[mobile_text_color]" value="<?php echo esc_attr($opts['mobile_text_color']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Accent Color</th>
                <td>
                    <input type="text" name="<?php echo esc_attr($n); ?>[mobile_accent_color]" value="<?php echo esc_attr($opts['mobile_accent_color']); ?>" class="sentry-hn-color">
                    <p class="description">Active states, expanded item borders</p>
                </td>
            </tr>
            <tr>
                <th>Sub-Menu Background</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[mobile_submenu_bg]" value="<?php echo esc_attr($opts['mobile_submenu_bg']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Sub-Menu Text Color</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[mobile_submenu_text_color]" value="<?php echo esc_attr($opts['mobile_submenu_text_color']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Item Border Color</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[mobile_item_border_color]" value="<?php echo esc_attr($opts['mobile_item_border_color']); ?>" class="sentry-hn-color"></td>
            </tr>
        </table>

        <h3>Typography</h3>
        <table class="form-table">
            <tr>
                <th>Font Size</th>
                <td><input type="number" name="<?php echo esc_attr($n); ?>[mobile_text_size]" value="<?php echo esc_attr($opts['mobile_text_size']); ?>" min="0.7" max="1.6" step="0.05" class="small-text"> rem</td>
            </tr>
            <tr>
                <th>Font Weight</th>
                <td><?php $this->render_font_weight_select($n . '[mobile_text_weight]', $opts['mobile_text_weight']); ?></td>
            </tr>
        </table>

        <h3>Hamburger Icon</h3>
        <table class="form-table">
            <tr>
                <th>Color</th>
                <td><input type="text" name="<?php echo esc_attr($n); ?>[hamburger_color]" value="<?php echo esc_attr($opts['hamburger_color']); ?>" class="sentry-hn-color"></td>
            </tr>
            <tr>
                <th>Active Color</th>
                <td>
                    <input type="text" name="<?php echo esc_attr($n); ?>[hamburger_active_color]" value="<?php echo esc_attr($opts['hamburger_active_color']); ?>" class="sentry-hn-color">
                    <p class="description">Color of the X when menu is open</p>
                </td>
            </tr>
            <tr>
                <th>Width</th>
                <td><input type="number" name="<?php echo esc_attr($n); ?>[hamburger_size]" value="<?php echo esc_attr($opts['hamburger_size']); ?>" min="16" max="36" class="small-text"> px</td>
            </tr>
            <tr>
                <th>Bar Thickness</th>
                <td><input type="number" name="<?php echo esc_attr($n); ?>[hamburger_bar_height]" value="<?php echo esc_attr($opts['hamburger_bar_height']); ?>" min="1" max="4" class="small-text"> px</td>
            </tr>
        </table>
        <?php
    }


    /* ═══════════════════════════════════════════════════
       TAB: TYPOGRAPHY
       ═══════════════════════════════════════════════════ */

    private function render_tab_typography($opts) {
        $n = self::OPTION_KEY;
        ?>
        <h2>Global Typography</h2>
        <p class="description">The font used across the entire header, nav, and mobile menu. Individual size/weight overrides are set in each component's tab.</p>

        <table class="form-table">
            <tr>
                <th>Font Family</th>
                <td>
                    <input type="text" name="<?php echo esc_attr($n); ?>[font_family]" value="<?php echo esc_attr($opts['font_family']); ?>" class="regular-text" placeholder="Libre Franklin">
                    <p class="description">Enter the exact Google Fonts family name</p>
                </td>
            </tr>
            <tr>
                <th>Google Fonts URL</th>
                <td>
                    <input type="url" name="<?php echo esc_attr($n); ?>[font_url]" value="<?php echo esc_attr($opts['font_url']); ?>" class="large-text" placeholder="https://fonts.googleapis.com/css2?family=...">
                    <p class="description">Full URL to load from Google Fonts. Include all weights you need (400, 500, 600, 700). A Google Fonts address is used only while <strong>Load fonts marked Google Fonts from Google on my website</strong> is ticked in Pages › Brand; otherwise the header uses the fallback font and no visitor's browser contacts Google. Addresses on other font hosts are not loaded.</p>
                </td>
            </tr>
        </table>

        <h3>Quick Reference — Component Sizes</h3>
        <p class="description">These values are set on each component's own tab. Shown here for a quick overview.</p>
        <table class="widefat striped sentry-hn-reference-table">
            <thead>
                <tr><th>Component</th><th>Size</th><th>Weight</th><th>Tab</th></tr>
            </thead>
            <tbody>
                <tr><td>Announcement Bar</td><td><?php echo esc_html($opts['announcement_font_size']); ?>rem</td><td>400</td><td>Announcement Bar</td></tr>
                <tr><td>Desktop Nav</td><td><?php echo esc_html($opts['nav_font_size']); ?>rem</td><td><?php echo esc_html($opts['nav_font_weight']); ?></td><td>Navigation</td></tr>
                <tr><td>CTA Button</td><td><?php echo esc_html($opts['cta_font_size']); ?>rem</td><td><?php echo esc_html($opts['cta_font_weight']); ?></td><td>CTA Button</td></tr>
                <tr><td>Mobile Nav</td><td><?php echo esc_html($opts['mobile_text_size']); ?>rem</td><td><?php echo esc_html($opts['mobile_text_weight']); ?></td><td>Mobile Menu</td></tr>
            </tbody>
        </table>
        <?php
    }


    /* ═══════════════════════════════════════════════════
       HELPERS: REUSABLE FORM FIELDS
       ═══════════════════════════════════════════════════ */

    private function render_text_transform_select($name, $value) {
        $options = ['none' => 'None', 'uppercase' => 'UPPERCASE', 'capitalize' => 'Capitalize', 'lowercase' => 'lowercase'];
        echo '<select name="' . esc_attr($name) . '">';
        foreach ($options as $val => $label) {
            echo '<option value="' . esc_attr($val) . '"' . selected($value, $val, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
    }

    private function render_font_weight_select($name, $value) {
        $weights = ['300' => '300 (Light)', '400' => '400 (Regular)', '500' => '500 (Medium)', '600' => '600 (Semi-Bold)', '700' => '700 (Bold)'];
        echo '<select name="' . esc_attr($name) . '">';
        foreach ($weights as $val => $label) {
            echo '<option value="' . esc_attr($val) . '"' . selected($value, $val, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
    }


    /* ═══════════════════════════════════════════════════
       ADMIN CSS + JS (inline, only on our settings page)
       ═══════════════════════════════════════════════════ */

    public function render_admin_scripts() {
        ?>
        

        <?php Sentry_Inline::start(); ?>
        jQuery(function($) {

            // ── Color pickers ──
            $('.sentry-hn-color').wpColorPicker();

            // ── Media uploader (logo) ──
            var mediaFrame;
            $('#sentry-hn-logo-upload').on('click', function(e) {
                e.preventDefault();
                if (mediaFrame) { mediaFrame.open(); return; }
                mediaFrame = wp.media({
                    title: 'Select Logo Image',
                    button: { text: 'Use This Image' },
                    multiple: false,
                    library: { type: 'image' }
                });
                mediaFrame.on('select', function() {
                    var attachment = mediaFrame.state().get('selection').first().toJSON();
                    $('#sentry-hn-logo-url').val(attachment.url);
                    $('#sentry-hn-logo-preview').html('<img src="' + attachment.url + '" alt="Logo preview">');
                    $('.sentry-hn-logo-remove').show();
                    if (attachment.width && attachment.height) {
                        var show = parseInt($('[name$="[logo_height_desktop]"]').val(), 10) || 110;
                        $('#sentry-hn-logo-dims').html('This logo: ' + attachment.width + ' &times; ' + attachment.height + ' pixels'
                            + (attachment.height < 2 * show ? '. <strong>Smaller than ' + (2 * show) + ' pixels tall</strong>, so it may look soft on phones.' : ' &#10003;'));
                    }
                });
                mediaFrame.open();
            });
            $('.sentry-hn-logo-remove').on('click', function(e) {
                e.preventDefault();
                $('#sentry-hn-logo-url').val('');
                $('#sentry-hn-logo-preview').html('');
                $('#sentry-hn-logo-dims').html('');
                $(this).hide();
            });

            // ── Repeatable announcement messages ──
            var $container = $('#sentry-hn-messages');
            var optName = '<?php echo esc_js(self::OPTION_KEY); ?>';

            function reindexMessages() {
                $container.find('.sentry-hn-message-row').each(function(i) {
                    $(this).attr('data-index', i);
                    $(this).find('input').each(function() {
                        var field = $(this).closest('label').find('.sentry-hn-field-label').text().trim().toLowerCase();
                        $(this).attr('name', optName + '[announcement_messages][' + i + '][' + field + ']');
                    });
                });
            }

            $('#sentry-hn-add-msg').on('click', function() {
                var idx = $container.find('.sentry-hn-message-row').length;
                var row = '<div class="sentry-hn-message-row" data-index="' + idx + '">' +
                    '<span class="sentry-hn-drag-handle" title="Drag to reorder">☰</span>' +
                    '<label><span class="sentry-hn-field-label">Text</span>' +
                    '<input type="text" name="' + optName + '[announcement_messages][' + idx + '][text]" value="" class="regular-text"></label>' +
                    '<label><span class="sentry-hn-field-label">Highlight</span>' +
                    '<input type="text" name="' + optName + '[announcement_messages][' + idx + '][highlight]" value="" class="regular-text"></label>' +
                    '<button type="button" class="button sentry-hn-remove-msg" title="Remove this message">✕</button>' +
                    '</div>';
                $container.append(row);
            });

            $container.on('click', '.sentry-hn-remove-msg', function() {
                if ($container.find('.sentry-hn-message-row').length <= 1) {
                    alert('You need at least one message.');
                    return;
                }
                $(this).closest('.sentry-hn-message-row').remove();
                reindexMessages();
            });

            // Simple drag-to-reorder via jQuery UI sortable (if available) or skip gracefully
            if ($.fn.sortable) {
                $container.sortable({
                    handle: '.sentry-hn-drag-handle',
                    axis: 'y',
                    update: reindexMessages
                });
            }
        });
        <?php Sentry_Inline::script( 'sentry-header-nav-settings-js2', [ 'jquery' ] ); ?>
        <?php
    }

} // end class Sentry_Header_Nav_Settings

/**
 * Handle tab reset via URL parameter.
 * Runs on admin_init so it processes before the page renders.
 */
add_action('admin_init', function() {
    if (
        !empty($_GET['page']) && sanitize_key(wp_unslash($_GET['page'])) === 'sentry-header-nav-settings' && // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- check_admin_referer( 'sentry_header_reset' ) runs as soon as this is the reset request
        !empty($_GET['reset']) && sanitize_key(wp_unslash($_GET['reset'])) === '1' && // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- check_admin_referer( 'sentry_header_reset' ) runs as soon as this is the reset request
        current_user_can('manage_options')
    ) {
        check_admin_referer( 'sentry_header_reset' );   // 2.0.0: the reset link carries a nonce
        $tab      = isset($_GET['tab']) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'announcement'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- check_admin_referer( 'sentry_header_reset' ) runs as soon as this is the reset request
        $current  = Sentry_Header_Nav_Settings::get();
        $defaults = Sentry_Header_Nav_Settings::defaults();

        // Map tab → keys (reuse the method via reflection or just duplicate the map)
        $tab_keys = [
            'announcement' => [
                'announcement_enabled', 'announcement_messages', 'announcement_speed',
                'announcement_height', 'announcement_bg', 'announcement_text_color',
                'announcement_highlight_color', 'announcement_border_color',
                'announcement_font_size', 'announcement_letter_spacing', 'announcement_text_transform', 'announcement_z_index',
            ],
            'header' => [
                'logo_image', 'logo_alt', 'logo_height_desktop', 'logo_height_mobile', 'logo_width_desktop', 'logo_width_mobile', 'logo_offset', 'logo_url',
                'header_bg', 'header_height_desktop', 'header_height_mobile',
                'header_max_width', 'header_padding', 'header_sticky', 'header_shadow', 'header_z_index',
                'header_shrink', 'header_shrink_height', 'logo_shrink_height',
            ],
            'navigation' => [
                'nav_font_size', 'nav_font_weight', 'nav_letter_spacing', 'nav_text_transform',
                'nav_text_color', 'nav_hover_color', 'nav_item_gap',
                'dropdown_bg', 'dropdown_text_color', 'dropdown_hover_bg',
                'dropdown_border_color', 'dropdown_shadow', 'dropdown_min_width',
            ],
            'cta' => [
                'cta_text', 'cta_url', 'cta_bg', 'cta_text_color', 'cta_hover_bg',
                'cta_font_size', 'cta_font_weight', 'cta_padding', 'cta_border_radius',
                'cta_letter_spacing', 'cta_text_transform', 'cta_show_desktop', 'cta_show_mobile',
                'cta2_enabled', 'cta2_text', 'cta2_url', 'cta2_new_tab', 'cta2_style', 'follow_site_colors',
            ],
            'mobile' => [
                'mobile_width', 'mobile_bg', 'mobile_text_color', 'mobile_text_size', 'mobile_text_weight',
                'mobile_accent_color', 'mobile_submenu_bg', 'mobile_submenu_text_color',
                'mobile_item_border_color', 'mobile_slide_speed', 'mobile_breakpoint',
                'hamburger_color', 'hamburger_active_color', 'hamburger_size', 'hamburger_bar_height',
            ],
            'typography' => ['font_family', 'font_url'],
        ];

        if (isset($tab_keys[$tab])) {
            foreach ($tab_keys[$tab] as $key) {
                $current[$key] = $defaults[$key];
            }
            update_option(Sentry_Header_Nav_Settings::OPTION_KEY, $current);
        }

        wp_safe_redirect(admin_url('admin.php?page=sentry-header-nav-settings&tab=' . $tab . '&reset_done=1'));
        exit;
    }
});