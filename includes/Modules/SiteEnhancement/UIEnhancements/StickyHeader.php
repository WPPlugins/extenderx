<?php

namespace WPXERO\ExtenderX\Modules\SiteEnhancement\UIEnhancements;

use WPXERO\ExtenderX\Traits\Singleton;
use WPXERO\ExtenderX\Core\SettingsCache;
use WPXERO\ExtenderX\Core\ProFeatures;

if (!defined('ABSPATH')) {
    exit;
}

class StickyHeader {
    use Singleton;

    private const PRO_FEATURE_KEY = 'sticky_header_advanced';

    /**
     * Settings behind the dashboard's Style, Behavior and Visibility Pro
     * locks. Without a licence they fall back to their defaults here, so the
     * front end matches what the dashboard shows. Stored values are kept and
     * apply again once the licence is active.
     */
    private const PRO_KEYS = [
        // Style
        'bg_opacity',
        'shadow',
        'blur_background',
        // Behavior
        'hide_on_scroll_down',
        'shrink_on_scroll',
        'animation',
        'overlay_on_front_page',
        'overlay_text_color',
        // Visibility
        'show_on_mobile',
        'show_on_tablet',
        'show_on_desktop',
        'show_on_post_types',
        'page_filter_mode',
        'exclude_page_ids',
        'exclude_post_ids',
        'exclude_url_patterns',
        'visible_to_roles',
    ];

    private $settings = [];
    private $settings_cache;
    private $is_pro = false;
    private $default_settings = [
        'selector'              => 'auto',
        'custom_selector'       => '',
        'scroll_offset'         => 100,
        'bg_color'              => '#ffffff',
        'text_color'            => '#333333',
        'bg_opacity'            => 98,
        'shadow'                => 'medium',
        'animation'             => 'slide-down',
        'z_index'               => 9999,
        'hide_on_scroll_down'   => false,
        'shrink_on_scroll'      => false,
        'overlay_on_front_page' => false,
        'overlay_text_color'    => '#ffffff',
        'blur_background'       => true,
        'show_on_mobile'        => true,
        'show_on_tablet'        => true,
        'show_on_desktop'       => true,
        'show_on_post_types'    => [],
        'page_filter_mode'      => 'exclude',
        'exclude_page_ids'      => [],
        'exclude_post_ids'      => [],
        'exclude_url_patterns'  => [],
        'visible_to_roles'      => [],
    ];

    public function __construct() {
        $this->settings_cache = SettingsCache::instance();
        $this->is_pro         = ProFeatures::instance()->can_use_premium_feature(self::PRO_FEATURE_KEY);
        $this->load_settings();
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    private function load_settings() {
        $stored = $this->settings_cache->get_setting('global.ui_enhancements.sticky_header', []);
        $this->settings = wp_parse_args($stored, $this->default_settings);

        if (!$this->is_pro) {
            $this->settings = array_merge(
                $this->settings,
                array_intersect_key($this->default_settings, array_flip(self::PRO_KEYS))
            );
        }
    }

    private function should_apply_on_current_page() {
        if (!$this->check_device_visibility()) return false;
        if (!$this->check_user_role_visibility()) return false;

        $allowed_post_types = $this->settings['show_on_post_types'];
        if (!empty($allowed_post_types) && is_array($allowed_post_types)) {
            $current_post_type = get_post_type();
            if ($current_post_type && !in_array($current_post_type, $allowed_post_types, true)) {
                return false;
            }
        }

        // Page rules (include/exclude list; see Core\PageFilter).
        if (\WPXERO\ExtenderX\Core\PageFilter::blocks($this->settings)) {
            return false;
        }

        return true;
    }

    private function check_device_visibility() {
        $show_mobile  = $this->settings['show_on_mobile'] ?? true;
        $show_tablet  = $this->settings['show_on_tablet'] ?? true;
        $show_desktop = $this->settings['show_on_desktop'] ?? true;
        if (function_exists('wp_is_mobile') && wp_is_mobile()) return $show_mobile || $show_tablet;
        return $show_desktop;
    }

    private function check_user_role_visibility() {
        $roles = $this->settings['visible_to_roles'] ?? [];
        if (empty($roles) || !is_array($roles)) return true;
        if (!is_user_logged_in()) return in_array('logged_out', $roles, true);
        $current_user = wp_get_current_user();
        foreach ($current_user->roles as $role) {
            if (in_array($role, $roles, true)) return true;
        }
        return false;
    }

    public function enqueue_assets() {
        if (!$this->should_apply_on_current_page()) return;

        wp_enqueue_script('xero-sticky-header');
        wp_enqueue_style('xero-sticky-header');

        $inline_css = $this->generate_inline_css();
        if (!empty($inline_css)) {
            wp_add_inline_style('xero-sticky-header', $inline_css);
        }

        $selector = $this->settings['selector'] === 'custom' && !empty($this->settings['custom_selector'])
            ? sanitize_text_field($this->settings['custom_selector'])
            : 'header, .site-header, #masthead, .header';

        wp_localize_script('xero-sticky-header', 'extenderxStickyHeaderSettings', [
            'selector'          => $selector,
            'scrollOffset'      => intval($this->settings['scroll_offset']),
            'hideOnScrollDown'  => (bool)$this->settings['hide_on_scroll_down'],
            'shrinkOnScroll'    => (bool)$this->settings['shrink_on_scroll'],
            'animation'         => in_array($this->settings['animation'], ['slide-down', 'fade', 'none'], true)
                ? $this->settings['animation']
                : 'slide-down',
            'showOnMobile'      => (bool)$this->settings['show_on_mobile'],
            // Pro (reset by load_settings() without a licence): the header
            // sits over the content from page load, on the front page only.
            'overlay'           => !empty($this->settings['overlay_on_front_page']) && is_front_page(),
        ]);
    }

    private function generate_inline_css() {
        $bg_color   = sanitize_text_field($this->settings['bg_color']) ?: '#ffffff';
        $text_color = sanitize_text_field($this->settings['text_color']) ?: '#333333';
        $bg_opacity = intval($this->settings['bg_opacity']);
        $z_index    = intval($this->settings['z_index']);
        $blur       = (bool)$this->settings['blur_background'];
        $shrink     = (bool)$this->settings['shrink_on_scroll'];
        $show_mobile = (bool)$this->settings['show_on_mobile'];

        // Convert hex to rgba
        $r = hexdec(substr($bg_color, 1, 2));
        $g = hexdec(substr($bg_color, 3, 2));
        $b = hexdec(substr($bg_color, 5, 2));
        $alpha = $bg_opacity / 100;

        $r_t = hexdec(substr($text_color, 1, 2));
        $g_t = hexdec(substr($text_color, 3, 2));
        $b_t = hexdec(substr($text_color, 5, 2));

        $shadow_map = [
            'none'   => 'none',
            'light'  => '0 2px 10px rgba(0, 0, 0, 0.05)',
            'medium' => '0 2px 20px rgba(0, 0, 0, 0.1)',
            'heavy'  => '0 4px 30px rgba(0, 0, 0, 0.15)',
        ];
        $shadow = $shadow_map[$this->settings['shadow']] ?? $shadow_map['medium'];

        $css = ".xero-sticky-header {
            background: rgba({$r}, {$g}, {$b}, {$alpha}) !important;
            box-shadow: {$shadow} !important;
            z-index: {$z_index} !important;
            color: rgba({$r_t}, {$g_t}, {$b_t}, {$alpha}) !important;
        }";

        if ($blur) {
            $css .= ".xero-sticky-header { backdrop-filter: blur(10px) !important; -webkit-backdrop-filter: blur(10px) !important; }";
        }

        if ($shrink) {
            $css .= ".xero-sticky-header.xero-shrink { padding-top: 0 !important; padding-bottom: 0 !important; transition: padding 0.3s ease !important; }";
        }

        if (!$show_mobile) {
            $css .= "@media (max-width: 768px) { .xero-sticky-header { position: relative !important; } }";
        }

        // Overlay mode: while the header is still transparent over the hero
        // (overlay class, not yet .xero-sticky-header) use the "text colour
        // at top" so the logo and menu stay readable. Buttons keep their own
        // colours, and links inside the opened mobile menu (its own panel and
        // background) are left alone.
        if (!empty($this->settings['overlay_on_front_page'])) {
            $overlay_color = sanitize_hex_color((string) $this->settings['overlay_text_color']) ?: '#ffffff';
            $top           = '.xero-sticky-overlay:not(.xero-sticky-header)';
            $css .= "{$top}, {$top} a:not(.wp-block-button__link):not(.wp-element-button):not(.is-menu-open *), {$top} .wp-block-navigation__responsive-container-open { color: {$overlay_color} !important; }";
        }

        return $css;
    }
}
