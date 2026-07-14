<?php

namespace WPXERO\ExtenderX\Modules\SiteEnhancement\Animations;

use WPXERO\ExtenderX\Core\Utils;
use WPXERO\ExtenderX\Core\ProFeatures;

defined('ABSPATH') || exit;

/**
 * Conditional-load resolver for Motion & Animations.
 *
 * Centralizes the "should the animation runtime load on this request?"
 * decision so feature classes never enqueue unconditionally (the pre-1.9 stub
 * enqueued on every page). Combines:
 *   1. global master + module master + feature toggle,
 *   2. the per-page `_extenderx_disable_animations` meta,
 *   3. device gating.
 *
 * Pure read-only logic — no side effects, safe to call from enqueue hooks.
 *
 * @package WPXERO\ExtenderX\Modules\SiteEnhancement\Animations
 * @since 1.9.0
 */
class AssetResolver {

    /**
     * Whether animations are enabled at the global + module level.
     *
     * @return bool
     */
    public static function animations_enabled(): bool {
        // Gated only by the site-enhancement master + each feature's own toggle.
        return (bool) Utils::instance()->extenderx_get_setting('global.enabled');
    }

    /**
     * Whether the current (or given) page disables animations via post meta.
     *
     * @param int|null $post_id Optional post ID; defaults to the queried object.
     * @return bool
     */
    public static function page_disabled($post_id = null): bool {
        if ($post_id === null) {
            $post_id = (int) get_queried_object_id();
        }
        if (!$post_id) {
            return false;
        }
        return (bool) get_post_meta($post_id, PageControl::META_KEY, true);
    }

    /**
     * Device gate: when a feature is desktop-only or has mobile disabled, bail
     * on mobile requests.
     *
     * @param bool $mobile_enabled Whether the feature runs on mobile/tablet.
     * @return bool True if the current device passes.
     */
    public static function passes_device(bool $mobile_enabled): bool {
        if ($mobile_enabled) {
            return true;
        }
        return !(function_exists('wp_is_mobile') && wp_is_mobile());
    }

    /**
     * Whether the site-wide entrance reveal runtime should load on this request.
     *
     * Note: the per-block `entrance` block-editor extension self-enqueues via the
     * render_block path (only when a block actually carries the attribute); this
     * resolver governs the separate site-wide engine.
     *
     * @return bool
     */
    public static function should_load_entrance(): bool {
        if (is_admin() || !self::animations_enabled()) {
            return false;
        }

        $utils = Utils::instance();
        if (!(bool) $utils->extenderx_get_setting('global.animations.entrance_effects.enabled')) {
            return false;
        }

        if (self::page_disabled()) {
            return false;
        }

        $mobile_enabled = (bool) $utils->extenderx_get_setting(
            'global.animations.entrance_effects.mobile_enabled',
            true
        );

        if (!self::passes_device($mobile_enabled)) {
            return false;
        }

        return self::passes_conditions();
    }

    /**
     * Evaluate the Pro conditional rules for the entrance engine
     * (device / page-type / logged-in). `first_visit` is handled client-side.
     *
     * Free installs ignore conditions (always pass).
     *
     * @return bool
     */
    public static function passes_conditions(): bool {
        if (!ProFeatures::instance()->has_pro_license()) {
            return true;
        }

        $utils = Utils::instance();
        $get   = static function ($key, $default) use ($utils) {
            return $utils->extenderx_get_setting(
                'global.animations.entrance_effects.conditions.' . $key,
                $default
            );
        };

        // Device.
        $devices = $get('device', []);
        if (is_array($devices) && !empty($devices)) {
            $is_mobile = function_exists('wp_is_mobile') && wp_is_mobile();
            if ($is_mobile) {
                if (!in_array('mobile', $devices, true) && !in_array('tablet', $devices, true)) {
                    return false;
                }
            } elseif (!in_array('desktop', $devices, true)) {
                return false;
            }
        }

        // Logged-in state.
        $logged_in = $get('logged_in', null);
        if (true === $logged_in && !is_user_logged_in()) {
            return false;
        }
        if (false === $logged_in && is_user_logged_in()) {
            return false;
        }

        // Page type.
        $page_types = $get('page_type', []);
        if (is_array($page_types) && !empty($page_types) && !self::matches_page_type($page_types)) {
            return false;
        }

        return true;
    }

    /**
     * Whether the current request matches any of the given page-type tokens.
     *
     * @param string[] $types
     * @return bool
     */
    private static function matches_page_type(array $types): bool {
        $map = [
            'front_page' => is_front_page(),
            'home'       => is_home(),
            'single'     => is_single(),
            'page'       => is_page(),
            'archive'    => is_archive(),
            'search'     => is_search(),
            '404'        => is_404(),
        ];

        foreach ($types as $type) {
            if (!empty($map[$type])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the Pro scroll-linked runtime should load on this request.
     *
     * @return bool
     */
    public static function should_load_scroll(): bool {
        if (is_admin() || !self::animations_enabled()) {
            return false;
        }

        $utils = Utils::instance();
        if (!(bool) $utils->extenderx_get_setting('global.animations.scroll_effects.enabled')) {
            return false;
        }

        if (self::page_disabled()) {
            return false;
        }

        // Scroll-linked effects default to desktop-only; when that's on, skip
        // mobile. (`desktop_only` true → mobile_enabled false.)
        $desktop_only = (bool) $utils->extenderx_get_setting(
            'global.animations.scroll_effects.desktop_only',
            true
        );

        return self::passes_device(!$desktop_only);
    }
}
