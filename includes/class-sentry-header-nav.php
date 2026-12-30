<?php
/**
 * Sentry Header Nav — feature module of Studio Sentry.
 * Renders site header from WordPress menu with optional [sentry_header] shortcode.
 * Settings lived in a sub-page under the Studio Sentry admin menu.
 */

if (!defined('ABSPATH')) exit;

require_once plugin_dir_path(__FILE__) . 'class-sentry-header-nav-settings.php';

class Sentry_Header_Nav {

    public function __construct() {
        new Sentry_Header_Nav_Settings();
        add_shortcode('sentry_header', [$this, 'render_header']);
        add_action('after_setup_theme', [$this, 'register_menus']);
    }

    public function register_menus() {
        register_nav_menus([
            'sentry-main-menu' => 'Studio Sentry Main Menu'
        ]);
    }

    /**
     * CSS for the logo size (1.9.0). Height and width are both optional: give one and the
     * other follows the logo's own shape; give both and the logo is fitted inside that box
     * without stretching; give neither and $fallback_h is used as the height.
     */
    public static function logo_size_css($h, $w, $fallback_h) {
        $h = (int) $h; $w = (int) $w;
        if ($h && $w) return "height: {$h}px; width: {$w}px; object-fit: contain;";
        if ($w)       return "width: {$w}px; height: auto;";
        $h = $h ?: (int) $fallback_h;
        return "height: {$h}px; width: auto;";
    }

    private function build_menu_tree($menu_items) {
        $tree = [];
        $children = [];

        foreach ($menu_items as $item) {
            $node = [
                'id'     => $item->ID,
                'title'  => $item->title,
                'url'    => $item->url,
                'classes' => implode(' ', array_filter($item->classes)),
                'children' => []
            ];

            if ($item->menu_item_parent == 0) {
                $tree[$item->ID] = $node;
            } else {
                $children[$item->menu_item_parent][] = $node;
            }
        }

        foreach ($children as $parent_id => $kids) {
            if (isset($tree[$parent_id])) {
                $tree[$parent_id]['children'] = $kids;
            }
        }

        return $tree;
    }

    public function render_header() {
        $opts = Sentry_Header_Nav_Settings::get();

        // Follow the site's main colour (Pages › Brand, the theme or Site Editor styles); the saved colours are the fallback.
        if (!empty($opts['follow_site_colors'])) {
            foreach (['cta_bg' => 'primary', 'cta_hover_bg' => 'primary-dark', 'nav_hover_color' => 'primary',
                      'dropdown_border_color' => 'primary', 'mobile_accent_color' => 'primary'] as $k => $slug) {
                $opts[$k] = 'var(--wp--preset--color--' . $slug . ', ' . $opts[$k] . ')';
            }
        }

        // Get menu items
        $menu_location = 'sentry-main-menu';
        $locations = get_nav_menu_locations();
        $menu_items = [];

        if (isset($locations[$menu_location])) {
            $menu = wp_get_nav_menu_object($locations[$menu_location]);
            if ($menu) {
                $menu_items = wp_get_nav_menu_items($menu->term_id);
            }
        }

        if (empty($menu_items)) {
            $menu = wp_get_nav_menu_object('Main');
            if ($menu) {
                $menu_items = wp_get_nav_menu_items($menu->term_id);
            }
        }

        // Studio Sentry 1.9.0: no menu set for this header yet, so use the one the Studio Sentry
        // theme's setup made ("Primary Menu"), else any menu assigned to a theme location.
        if (empty($menu_items)) {
            $menu = wp_get_nav_menu_object('Primary Menu');
            if (!$menu) {
                foreach ($locations as $loc_menu_id) {
                    if ($loc_menu_id && ($menu = wp_get_nav_menu_object($loc_menu_id))) break;
                }
            }
            if ($menu) {
                $menu_items = wp_get_nav_menu_items($menu->term_id);
            }
        }

        $tree = $this->build_menu_tree($menu_items ?: []);

        // Settings shortcuts
        $prefix = 'cs';
        $bp = intval($opts['mobile_breakpoint']);
        $bp_max = $bp - 1;
        $logo_url = !empty($opts['logo_image']) ? $opts['logo_image'] : '';
        if (!$logo_url && get_theme_mod('custom_logo')) {
            $logo_url = (string) wp_get_attachment_image_url((int) get_theme_mod('custom_logo'), 'medium');
        }
        $logo_alt = $opts['logo_alt'] !== '' ? $opts['logo_alt'] : get_bloginfo('name');
        $logo_link = !empty($opts['logo_url']) ? $opts['logo_url'] : home_url('/');

        ob_start();
        ?>
        <?php // 1.13.0 (from Center Stage 1.10.6): no extra font request when the theme already serves the font (Lexend or Inter)
        $sentry_font_url = (function_exists('sentry_theme_serves_fonts') && sentry_theme_serves_fonts() && preg_match('/family=(Lexend|Inter)[:&]/i', (string) $opts['font_url']) && !preg_match('/family=(?!Lexend|Inter)/i', (string) $opts['font_url'])) ? '' : $opts['font_url'];
        // 2.0.0: a font the plugin bundles (Libre Franklin, Lexend) loads from the plugin, never from Google, including old saved Google URLs.
        if ((string) $sentry_font_url !== '' || (string) $opts['font_url'] === '') {
            $sentry_local_font = sentry_bundled_font_css($sentry_font_url, $opts['font_family']);
            if ($sentry_local_font !== null) $sentry_font_url = $sentry_local_font;
        }
        // 2.4.9: a Google Fonts address loads only while the studio allows Google Fonts (Pages › Brand). Turning that
        // off stops it at once, including an address saved in the header earlier (WordPress.org review, guideline 7).
        if ($sentry_font_url && preg_match('#^(https?:)?//fonts\.(googleapis|gstatic)\.com/#i', (string) $sentry_font_url)
            && !(class_exists('Sentry_Brand') && Sentry_Brand::google_ok())) {
            $sentry_font_url = '';
        }
        // 2.4.10: apart from Google Fonts (above), a header font loads only from this site (the plugin's bundled
        // fonts). Another font host needs an add-on that allows it with the sentry_allow_font_host filter.
        if ($sentry_font_url && !preg_match('#^(https?:)?//fonts\.(googleapis|gstatic)\.com/#i', (string) $sentry_font_url)) {
            $sentry_font_host = strtolower((string) wp_parse_url((string) $sentry_font_url, PHP_URL_HOST));
            $sentry_own_hosts = array_map('strtolower', array_filter([(string) wp_parse_url(home_url(), PHP_URL_HOST), (string) wp_parse_url(plugins_url(), PHP_URL_HOST), (string) wp_parse_url(content_url(), PHP_URL_HOST)]));
            if ($sentry_font_host !== '' && !in_array($sentry_font_host, $sentry_own_hosts, true)
                && !apply_filters('sentry_allow_font_host', false, $sentry_font_host)) {
                $sentry_font_url = '';
            }
        }
        // 2.4.1: through the style queue (in the head with a block theme, which renders the header first)
        if ($sentry_font_url) wp_enqueue_style('sentry-header-font', $sentry_font_url, [], null); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- a font stylesheet; its address carries its own version
        ?>
        <?php Sentry_Inline::start(); ?>
        /* Announcement Bar */
        <?php if ($opts['announcement_enabled']): ?>
        .sentry-announcement-bar {
          height: <?php echo intval($opts['announcement_height']); ?>px;
          background: <?php echo esc_attr($opts['announcement_bg']); ?>;
          border-bottom: 1px solid <?php echo esc_attr($opts['announcement_border_color']); ?>;
          overflow: hidden;
          position: relative;
          z-index: 1000;
        }
        .sentry-announcement-track {
          display: flex;
          animation: sentry-marquee <?php echo intval($opts['announcement_speed']); ?>s linear infinite;
          white-space: nowrap;
          height: 100%;
          align-items: center;
        }
        .sentry-announcement-item {
          padding: 0 3rem;
          font-family: '<?php echo esc_attr($opts['font_family']); ?>', sans-serif;
          font-size: max(0.75rem, <?php echo esc_attr($opts['announcement_font_size']); ?>rem); /* 1.22.1: never under 12px */
          font-weight: 400;
          letter-spacing: <?php echo esc_attr($opts['announcement_letter_spacing']); ?>rem;
          text-transform: <?php echo esc_attr($opts['announcement_text_transform']); ?>;
          color: <?php echo esc_attr($opts['announcement_text_color']); ?>;
          flex-shrink: 0;
        }
        .sentry-announcement-item span {
          color: <?php echo esc_attr($opts['announcement_highlight_color']); ?>;
        }
        @keyframes sentry-marquee {
          0% { transform: translateX(0); }
          100% { transform: translateX(-50%); }
        }
        <?php endif; ?>

        /* Sticky Header */
        .sentry-site-header {
          position: <?php echo $opts['header_sticky'] ? 'sticky' : 'relative'; ?>;
          top: 0;
          z-index: <?php echo intval($opts['header_z_index']); ?>;
          background: <?php echo esc_attr($opts['header_bg']); ?>;
          border-bottom: 1px solid #E0DADE;
          transition: box-shadow 0.25s ease;
        }
        .sentry-site-header.scrolled {
          position: fixed;
          width: 100%;
          box-shadow: <?php echo esc_attr($opts['header_shadow']); ?>;
        }
        /* Logged in: sit below the WordPress toolbar (32px, 46px on small screens; it scrolls away below 601px) */
        .admin-bar .sentry-site-header { top: 32px; }
        @media screen and (max-width: 782px) { .admin-bar .sentry-site-header { top: 46px; } }
        @media screen and (max-width: 600px) { .admin-bar .sentry-site-header { top: 0; } }
        .sentry-header-inner {
          max-width: <?php echo intval($opts['header_max_width']); ?>px;
          margin: 0 auto;
          padding: <?php echo esc_attr($opts['header_padding']); ?>;
          display: flex;
          align-items: center;
          justify-content: space-between;
          height: <?php echo intval($opts['header_height_desktop']); ?>px;
          position: relative;
          transition: height 0.25s ease;
        }

        /* Logo */
        .sentry-header-logo { display: block; text-decoration: none; flex-shrink: 0; z-index: 10; }
        .sentry-header-logo img {
          <?php echo esc_html(self::logo_size_css($opts['logo_height_desktop'], $opts['logo_width_desktop'], 110)); ?>
          display: block; position: relative; top: 5px;
          transition: height 0.25s ease, top 0.25s ease;
        }
        <?php if (!empty($opts['header_shrink'])): ?>
        /* Shrink on scroll */
        .sentry-site-header.scrolled .sentry-header-inner { height: <?php echo intval($opts['header_shrink_height']); ?>px; }
        .sentry-site-header.scrolled .sentry-header-logo img { height: <?php echo intval($opts['logo_shrink_height']); ?>px; width: auto; top: 0; }
        .sentry-site-header.scrolled .sentry-btn-register { padding: 5px 14px; font-size: 0.64rem; }
        <?php endif; ?>

        /* Desktop Navigation */
        .sentry-main-nav { display: none; }
        @media (min-width: <?php echo (int) $bp; ?>px) {
          .sentry-main-nav { display: flex; }
          .sentry-main-nav ul { display: flex; list-style: none; gap: 0; margin: 0; padding: 0; }
          .sentry-main-nav > ul > li { position: relative; }
          .sentry-main-nav > ul > li > a {
            display: flex; align-items: center; gap: 4px;
            padding: 0.75rem clamp(0.45rem, 1vw, 1rem);   /* 1.18.1: tighter on smaller screens */
            white-space: nowrap;
            font-family: '<?php echo esc_attr($opts['font_family']); ?>', sans-serif;
            font-size: <?php echo esc_attr($opts['nav_font_size']); ?>rem;
            font-weight: <?php echo esc_attr($opts['nav_font_weight']); ?>;
            letter-spacing: <?php echo esc_attr($opts['nav_letter_spacing']); ?>em;
            text-transform: <?php echo esc_attr($opts['nav_text_transform']); ?>;
            color: <?php echo esc_attr($opts['nav_text_color']); ?>;
            text-decoration: none; transition: color 0.25s ease;
          }
          .sentry-main-nav > ul > li > a:hover { color: <?php echo esc_attr($opts['nav_hover_color']); ?>; }
          .sentry-nav-arrow {
            display: inline-block; width: 0; height: 0;
            border-left: 4px solid transparent; border-right: 4px solid transparent;
            border-top: 4px solid currentColor; margin-left: 2px; opacity: 0.5;
          }
          /* Dropdown */
          .sentry-nav-dropdown {
            position: absolute; top: 100%; left: 0;
            min-width: <?php echo intval($opts['dropdown_min_width']); ?>px;
            background: <?php echo esc_attr($opts['dropdown_bg']); ?>;
            border-top: 2px solid <?php echo esc_attr($opts['dropdown_border_color']); ?>;
            box-shadow: <?php echo esc_attr($opts['dropdown_shadow']); ?>;
            opacity: 0; visibility: hidden; transform: translateY(8px);
            transition: all 0.2s ease; z-index: 100;
          }
          .sentry-main-nav > ul > li:hover .sentry-nav-dropdown { opacity: 1; visibility: visible; transform: translateY(0); }
          .sentry-nav-dropdown a {
            display: block; padding: 0.65rem 1.25rem;
            font-family: '<?php echo esc_attr($opts['font_family']); ?>', sans-serif;
            font-size: <?php echo esc_attr($opts['nav_font_size']); ?>rem; font-weight: 400;
            color: <?php echo esc_attr($opts['dropdown_text_color']); ?>;
            text-decoration: none; border-bottom: 1px solid #f5f5f5; transition: all 0.15s ease;
          }
          .sentry-nav-dropdown a:hover {
            background: <?php echo esc_attr($opts['dropdown_hover_bg']); ?>;
            color: <?php echo esc_attr($opts['nav_hover_color']); ?>; padding-left: 1.5rem;
          }
          .sentry-nav-dropdown a:last-child { border-bottom: none; }
        }
        .sentry-main-nav .sentry-mobile-register { display: none; }

        /* CTA Button */
        .sentry-header-cta { display: none; }
        <?php if ($opts['cta_show_desktop']): ?>
        @media (min-width: <?php echo (int) $bp; ?>px) { .sentry-header-cta { display: flex; align-items: center; gap: 0.5rem; } }
        <?php endif; ?>
        /* Secondary CTA (outline variant) */
        .sentry-btn-register.sentry-btn-secondary {
          background: transparent;
          color: <?php echo esc_attr($opts['cta_bg']); ?>;
          box-shadow: inset 0 0 0 1.5px <?php echo esc_attr($opts['cta_bg']); ?>;
        }
        .sentry-btn-register.sentry-btn-secondary:hover {
          background: <?php echo esc_attr($opts['cta_bg']); ?>;
          color: <?php echo esc_attr($opts['cta_text_color']); ?>;
        }
        /* Registration Closed state — same footprint, muted, not clickable */
        .sentry-btn-register.sentry-btn-closed, .sentry-btn-register.sentry-btn-closed:hover,
        .sentry-mobile-cta.sentry-btn-closed, .sentry-mobile-cta.sentry-btn-closed:hover {
          background: #E6E1E4; color: #7A6F76; cursor: default; box-shadow: none; pointer-events: none;
        }
        .sentry-btn-register {
          display: inline-block;
          padding: <?php echo esc_attr($opts['cta_padding']); ?>;
          font-family: '<?php echo esc_attr($opts['font_family']); ?>', sans-serif;
          font-size: <?php echo esc_attr($opts['cta_font_size']); ?>rem;
          font-weight: <?php echo esc_attr($opts['cta_font_weight']); ?>;
          letter-spacing: <?php echo esc_attr($opts['cta_letter_spacing']); ?>em;
          text-transform: <?php echo esc_attr($opts['cta_text_transform']); ?>;
          color: <?php echo esc_attr($opts['cta_text_color']); ?>;
          background: <?php echo esc_attr($opts['cta_bg']); ?>;
          border: none; border-radius: <?php echo intval($opts['cta_border_radius']); ?>px;
          line-height: 1.3rem; text-decoration: none; transition: background 0.25s ease, padding 0.25s ease, font-size 0.25s ease;
          white-space: nowrap;   /* 1.18.1 */
        }
        .sentry-btn-register:hover { background: <?php echo esc_attr($opts['cta_hover_bg']); ?>; }

        /* Mobile Toggle */
        .sentry-mobile-toggle {
          display: flex; flex-direction: column;
          gap: <?php $bar_h = intval($opts['hamburger_bar_height']); $gap = (intval($opts['hamburger_size']) - 3 * $bar_h) / 2; echo esc_html(max($gap, 3)); ?>px;
          background: none; border: none; cursor: pointer; padding: 8px; z-index: 1001;
        }
        @media (min-width: <?php echo (int) $bp; ?>px) { .sentry-mobile-toggle { display: none; } }
        .sentry-mobile-toggle span {
          display: block; width: <?php echo intval($opts['hamburger_size']); ?>px;
          height: <?php echo (int) $bar_h; ?>px;
          background: <?php echo esc_attr($opts['hamburger_color']); ?>;
          transition: all 0.3s ease;
        }
        .sentry-mobile-toggle.active span { background: <?php echo esc_attr($opts['hamburger_active_color']); ?>; }
        <?php $offset = $bar_h + $gap; ?>
        .sentry-mobile-toggle.active span:nth-child(1) { transform: rotate(45deg) translate(<?php echo esc_html(round($offset * 0.707)); ?>px, <?php echo esc_html(round($offset * 0.707)); ?>px); }
        .sentry-mobile-toggle.active span:nth-child(2) { opacity: 0; }
        .sentry-mobile-toggle.active span:nth-child(3) { transform: rotate(-45deg) translate(<?php echo esc_html(round($offset * 0.707)); ?>px, -<?php echo esc_html(round($offset * 0.707)); ?>px); }

        /* Mobile Nav Overlay */
        .sentry-mobile-nav {
          position: fixed; top: 0; right: 0;
          box-sizing: border-box; /* 1.22.1: the side padding pushed a 100% wide menu off the left edge */
          width: <?php echo intval($opts['mobile_width']); ?>%;
          max-width: 100vw;
          height: 100vh;
          background: <?php echo esc_attr($opts['mobile_bg']); ?>;
          z-index: 998;
          padding: <?php echo intval($opts['header_height_desktop']) + 10; ?>px 1.25rem 2rem;
          overflow-y: auto;
          transform: translateX(100%);
          transition: transform <?php echo esc_attr($opts['mobile_slide_speed']); ?>s ease;
        }
        .sentry-mobile-nav.open { transform: translateX(0); }
        @media (min-width: <?php echo (int) $bp; ?>px) { .sentry-mobile-nav { display: none !important; } }
        .sentry-mobile-nav ul { list-style: none; padding: 0; margin: 0; }
        .sentry-mobile-nav > ul > li { border-bottom: 1px solid <?php echo esc_attr($opts['mobile_item_border_color']); ?>; }
        .sentry-mobile-nav-link {
          display: flex; align-items: center; justify-content: space-between;
          padding: 1rem 0;
          font-family: '<?php echo esc_attr($opts['font_family']); ?>', sans-serif;
          font-size: <?php echo esc_attr($opts['mobile_text_size']); ?>rem;
          font-weight: <?php echo esc_attr($opts['mobile_text_weight']); ?>;
          color: <?php echo esc_attr($opts['mobile_text_color']); ?>;
          cursor: pointer; text-transform: uppercase; letter-spacing: 0.04em;
        }
        .sentry-mobile-nav-arrow {
          display: inline-block; width: 0; height: 0;
          border-left: 5px solid transparent; border-right: 5px solid transparent;
          border-top: 5px solid #888; transition: transform 0.2s ease;
        }
        .sentry-mobile-nav > ul > li.expanded .sentry-mobile-nav-arrow { transform: rotate(180deg); }
        .sentry-mobile-sub { display: none; padding: 0 0 0.5rem 1rem; background: <?php echo esc_attr($opts['mobile_submenu_bg']); ?>; }
        .sentry-mobile-nav > ul > li.expanded .sentry-mobile-sub { display: block; }
        .sentry-mobile-sub a {
          display: block; padding: 0.6rem 0.75rem;
          font-family: '<?php echo esc_attr($opts['font_family']); ?>', sans-serif;
          font-size: 0.9rem; font-weight: 400;
          color: <?php echo esc_attr($opts['mobile_submenu_text_color']); ?>;
          text-decoration: none;
        }
        .sentry-mobile-sub a:hover { color: <?php echo esc_attr($opts['mobile_accent_color']); ?>; }
        <?php if ($opts['cta_show_mobile']): ?>
        .sentry-mobile-cta {
          display: block; margin-top: 1.5rem; padding: 14px 40px; text-align: center;
          font-family: '<?php echo esc_attr($opts['font_family']); ?>', sans-serif;
          font-size: 0.9rem; font-weight: 600; letter-spacing: 0.06em; text-transform: uppercase;
          color: <?php echo esc_attr($opts['cta_text_color']); ?>;
          background: <?php echo esc_attr($opts['cta_bg']); ?>;
          border-radius: <?php echo intval($opts['cta_border_radius']); ?>px;
          text-decoration: none;
        }
        .sentry-mobile-cta:hover { background: <?php echo esc_attr($opts['cta_hover_bg']); ?>; }
        .sentry-mobile-cta.sentry-mobile-cta-secondary {
          margin-top: 0.75rem; background: transparent;
          color: <?php echo esc_attr($opts['cta_bg']); ?>;
          box-shadow: inset 0 0 0 1.5px <?php echo esc_attr($opts['cta_bg']); ?>;
        }
        .sentry-mobile-cta.sentry-mobile-cta-secondary:hover { background: <?php echo esc_attr($opts['cta_bg']); ?>; color: <?php echo esc_attr($opts['cta_text_color']); ?>; }
        <?php endif; ?>

        /* Mobile responsive */
        @media (max-width: <?php echo (int) $bp_max; ?>px) {
          .sentry-header-inner { height: <?php echo intval($opts['header_height_mobile']); ?>px; }
          .sentry-header-logo img { <?php echo esc_html(self::logo_size_css($opts['logo_height_mobile'], $opts['logo_width_mobile'], 80)); ?> top: 0; }
          .sentry-mobile-nav { padding-top: <?php echo intval($opts['header_height_mobile']) + 10; ?>px; }
        }
        /* 1.18.1: above the breakpoint, if the logo, the whole menu and the buttons do not fit on one line (a long
           menu, long labels, a large font), the header shows the menu button instead of running off the screen.
           The script below adds html.sentry-nav-compact after measuring. */
        @media (min-width: <?php echo (int) $bp; ?>px) {
          html.sentry-nav-compact .sentry-main-nav { display: none; }
          html.sentry-nav-compact .sentry-mobile-toggle { display: flex; }
          html.sentry-nav-compact .sentry-header-cta { margin-left: auto; margin-right: 0.75rem; }
          html.sentry-nav-compact .sentry-mobile-nav { display: block !important; }
        }
        <?php Sentry_Inline::style( 'sentry-header-nav-css1' ); ?>

        <?php do_action( 'sentry_header_notices' );   // 2.0.0: Studio Sentry Pro's Away Message notice ?>
        <?php if ($opts['announcement_enabled'] && !empty($opts['announcement_messages'])): ?>
        <!-- Announcement Bar -->
        <div class="sentry-announcement-bar">
          <div class="sentry-announcement-track">
            <?php
            // Output messages twice for seamless loop
            for ($loop = 0; $loop < 2; $loop++):
              foreach ($opts['announcement_messages'] as $msg):
                $text = (string) ($msg['text'] ?? '');
                $hl   = (string) ($msg['highlight'] ?? '');
            ?>
            <div class="sentry-announcement-item"><?php echo esc_html($text); ?><?php if ($hl): ?> <span><?php echo esc_html($hl); ?></span><?php endif; ?></div>
            <?php endforeach; endfor; ?>
          </div>
        </div>
        <?php endif; ?>

        <!-- Site Header -->
        <header class="sentry-site-header" id="csSiteHeader">
          <div class="sentry-header-inner">
            <a href="<?php echo esc_url($logo_link); ?>" class="sentry-header-logo">
              <?php if ($logo_url): ?>
              <img src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($logo_alt); ?>">
              <?php else: ?>
              <span class="sentry-header-sitename"><?php echo esc_html(get_bloginfo('name')); ?></span>
              <?php endif; ?>
            </a>

            <nav class="sentry-main-nav">
              <ul>
                <?php foreach ($tree as $item): ?>
                  <li class="<?php echo esc_attr($item['classes']); ?>">
                    <a href="<?php echo esc_url($item['url']); ?>">
                      <?php echo esc_html($item['title']); ?>
                      <?php if (!empty($item['children'])): ?>
                        <span class="sentry-nav-arrow"></span>
                      <?php endif; ?>
                    </a>
                    <?php if (!empty($item['children'])): ?>
                      <div class="sentry-nav-dropdown">
                        <?php foreach ($item['children'] as $child): ?>
                          <a href="<?php echo esc_url($child['url']); ?>"><?php echo esc_html($child['title']); ?></a>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>
                  </li>
                <?php endforeach; ?>
              </ul>
            </nav>

            <?php
            // Season-mode override for CTA (Studio Manager / Studio Sentry integration)
            $sentry_cta_text = $opts['cta_text'];
            $sentry_cta_url  = $opts['cta_url'];
            $sentry_cta_show = !empty($opts['cta_show_desktop']);
            $sentry_cta_closed = false;
            if (class_exists('Sentry_Settings') && method_exists('Sentry_Settings', 'get_season_mode')) {
                $sentry_mode = Sentry_Settings::get_season_mode();
                if ($sentry_mode === 'closed') {
                    $sentry_cta_text = 'Registration Closed'; // shown as a non-link, muted button
                    $sentry_cta_closed = true;
                } // registration mode keeps default 'Register Now'
                // 2.4.1: another plugin's season mode can name the button (Studio Sentry Pro: "Pre-Register Now")
                $sentry_cta_text = (string) apply_filters('sentry_nav_register_button', $sentry_cta_text, $sentry_mode);
            }
            ?>
            <?php
            // Secondary CTA (e.g. Parent Portal) — independent of season mode
            $sentry_cta2_show = !empty($opts['cta2_enabled']) && !empty($opts['cta2_url']) && !empty($opts['cta_show_desktop']);
            $sentry_cta2_cls  = 'sentry-btn-register' . (($opts['cta2_style'] ?? 'outline') === 'outline' ? ' sentry-btn-secondary' : '');
            ?>
            <?php if ($sentry_cta_show || $sentry_cta2_show): ?>
            <div class="sentry-header-cta">
              <?php if ($sentry_cta2_show): ?>
              <a href="<?php echo esc_url($opts['cta2_url']); ?>" class="<?php echo esc_attr($sentry_cta2_cls); ?>"<?php if (!empty($opts['cta2_new_tab'])): ?> target="_blank" rel="noopener"<?php endif; ?>><?php echo esc_html($opts['cta2_text']); ?></a>
              <?php endif; ?>
              <?php if ($sentry_cta_show && $sentry_cta_closed): ?>
              <span class="sentry-btn-register sentry-btn-closed" aria-disabled="true"><?php echo esc_html($sentry_cta_text); ?></span>
              <?php elseif ($sentry_cta_show): ?>
              <a href="<?php echo esc_url($sentry_cta_url); ?>" class="sentry-btn-register"><?php echo esc_html($sentry_cta_text); ?></a>
              <?php endif; ?>
            </div>
            <?php endif; ?>

            <button class="sentry-mobile-toggle" id="csMobileToggle" aria-label="Menu">
              <span></span><span></span><span></span>
            </button>
          </div>
        </header>

        <!-- Mobile Nav Overlay -->
        <nav class="sentry-mobile-nav" id="csMobileNav">
          <ul>
            <?php foreach ($tree as $item):
              if (strpos($item['classes'], 'sentry-mobile-register') !== false) continue;
            ?>
              <li>
                <?php if (!empty($item['children'])): ?>
                  <div class="sentry-mobile-nav-link" data-toggle="sub">
                    <?php echo esc_html($item['title']); ?>
                    <span class="sentry-mobile-nav-arrow"></span>
                  </div>
                  <ul class="sentry-mobile-sub">
                    <?php foreach ($item['children'] as $child): ?>
                      <a href="<?php echo esc_url($child['url']); ?>"><?php echo esc_html($child['title']); ?></a>
                    <?php endforeach; ?>
                  </ul>
                <?php else: ?>
                  <a class="sentry-mobile-nav-link" href="<?php echo esc_url($item['url']); ?>" style="text-decoration:none;">
                    <?php echo esc_html($item['title']); ?>
                  </a>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
          <?php
          // Mobile CTA uses same state-resolved values as desktop
          $sentry_mobile_show = !empty($opts['cta_show_mobile']);
          $sentry_m_closed = false;
          if (class_exists('Sentry_Settings') && method_exists('Sentry_Settings', 'get_season_mode')) {
              $sentry_m_mode = Sentry_Settings::get_season_mode();
              if ($sentry_m_mode === 'closed') { $sentry_m_closed = true; }
          }
          if ($sentry_mobile_show):
              $sentry_m_text = $opts['cta_text'];
              if (isset($sentry_m_mode)) { $sentry_m_text = (string) apply_filters('sentry_nav_register_button', $sentry_m_text, $sentry_m_mode); }   // 2.4.1
              if ($sentry_m_closed) { $sentry_m_text = 'Registration Closed'; }
          ?>
          <?php if ($sentry_m_closed): ?>
          <span class="sentry-mobile-cta sentry-btn-closed" aria-disabled="true"><?php echo esc_html($sentry_m_text); ?></span>
          <?php else: ?>
          <a href="<?php echo esc_url($opts['cta_url']); ?>" class="sentry-mobile-cta"><?php echo esc_html($sentry_m_text); ?></a>
          <?php endif; ?>
          <?php endif; ?>
          <?php if (!empty($opts['cta2_enabled']) && !empty($opts['cta2_url']) && !empty($opts['cta_show_mobile'])): ?>
          <a href="<?php echo esc_url($opts['cta2_url']); ?>" class="sentry-mobile-cta sentry-mobile-cta-secondary"<?php echo !empty($opts['cta2_new_tab']) ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html($opts['cta2_text']); ?></a>
          <?php endif; ?>
        </nav>

        <?php Sentry_Inline::start(); ?>
        (function() {
          <?php if ($opts['header_sticky']): ?>
          window.addEventListener('scroll', function() {
            var h = document.getElementById('csSiteHeader');
            if (h) h.classList.toggle('scrolled', window.scrollY > 10);
          }, { passive: true });
          <?php endif; ?>

          var toggle = document.getElementById('csMobileToggle');
          var nav = document.getElementById('csMobileNav');
          if (toggle && nav) {
            // 1.13.0 (from Center Stage 1.10.8): start the menu below wherever the header really ends. The fixed
            // padding assumed the header sits at the top of the screen, but the announcement bar (and the WordPress
            // toolbar when logged in, see the .admin-bar offsets) push it down, so the first item was hidden.
            var fitNav = function() {
              var h = document.getElementById('csSiteHeader');
              if (!h || !nav.classList.contains('open')) return;
              var bottom = Math.max(0, Math.round(h.getBoundingClientRect().bottom));
              if (bottom > 0) nav.style.paddingTop = (bottom + 10) + 'px';
            };
            toggle.addEventListener('click', function() {
              toggle.classList.toggle('active');
              nav.classList.toggle('open');
              document.body.style.overflow = nav.classList.contains('open') ? 'hidden' : '';
              fitNav();
            });
            window.addEventListener('resize', fitNav, { passive: true });
            window.addEventListener('scroll', fitNav, { passive: true });
          }

          // 1.18.1: does the full menu fit? Measured with the menu shown; if the header's row is wider than the
          // header, switch to the menu button (html.sentry-nav-compact). Checked again on resize and once the
          // fonts have loaded, since a different font changes the width.
          var hdr = document.getElementById('csSiteHeader');
          var inner = hdr ? hdr.querySelector('.sentry-header-inner') : null;
          var root = document.documentElement, BP = <?php echo (int) $bp; ?>, queued = false;
          var fitMenu = function() {
            queued = false;
            if (!inner) return;
            root.classList.remove('sentry-nav-compact');
            if (window.innerWidth < BP) return;
            if (inner.scrollWidth > inner.clientWidth + 1) {
              root.classList.add('sentry-nav-compact');
            } else if (nav && nav.classList.contains('open')) {
              // the full menu is back, so close the slide-out menu
              nav.classList.remove('open');
              if (toggle) toggle.classList.remove('active');
              document.body.style.overflow = '';
            }
          };
          fitMenu();
          window.addEventListener('resize', function() { if (!queued) { queued = true; window.requestAnimationFrame(fitMenu); } }, { passive: true });
          window.addEventListener('load', fitMenu);
          if (document.fonts && document.fonts.ready) document.fonts.ready.then(fitMenu);

          document.querySelectorAll('.sentry-mobile-nav-link[data-toggle]').forEach(function(link) {
            link.addEventListener('click', function() {
              link.parentElement.classList.toggle('expanded');
            });
          });
        })();
        <?php Sentry_Inline::script( 'sentry-header-nav-js2', [] ); ?>
        <?php
        return ob_get_clean();
    }
}
