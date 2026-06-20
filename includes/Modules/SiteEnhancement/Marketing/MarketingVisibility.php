<?php

namespace WPXERO\ExtenderX\Modules\SiteEnhancement\Marketing;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shared visibility / targeting helpers for marketing modules.
 *
 * Consuming classes must expose:
 *   - array $settings  Parsed settings (with defaults merged).
 *   - bool  $is_pro    Whether the advanced bundle is licensed.
 *
 * All checks are Pro-only: the consuming module should call
 * {@see passes_targeting()} only when $is_pro is true.
 *
 * @since 1.0.0
 */
trait MarketingVisibility {

    /**
     * Combined schedule + device + role + page targeting check.
     */
    protected function passes_targeting(): bool {
        return $this->passes_schedule()
            && $this->passes_device_visibility()
            && $this->passes_role_visibility()
            && $this->passes_post_type()
            && !$this->is_excluded_page();
    }

    protected function passes_post_type(): bool {
        $allowed = $this->settings['show_on_post_types'] ?? [];
        if (empty($allowed) || !is_array($allowed)) {
            return true;
        }
        $current = get_post_type();
        return $current && in_array($current, $allowed, true);
    }

    protected function passes_schedule(): bool {
        if (empty($this->settings['schedule_enabled'])) {
            return true;
        }
        $now   = current_time('timestamp');
        $start = !empty($this->settings['start_date']) ? strtotime((string) $this->settings['start_date']) : false;
        $end   = !empty($this->settings['end_date']) ? strtotime((string) $this->settings['end_date']) : false;
        if ($start && $now < $start) {
            return false;
        }
        if ($end && $now > $end) {
            return false;
        }
        return true;
    }

    protected function passes_device_visibility(): bool {
        $show_mobile  = $this->settings['show_on_mobile'] ?? true;
        $show_tablet  = $this->settings['show_on_tablet'] ?? true;
        $show_desktop = $this->settings['show_on_desktop'] ?? true;
        if (function_exists('wp_is_mobile') && wp_is_mobile()) {
            return (bool) ($show_mobile || $show_tablet);
        }
        return (bool) $show_desktop;
    }

    protected function passes_role_visibility(): bool {
        $roles = $this->settings['visible_to_roles'] ?? [];
        if (empty($roles) || !is_array($roles)) {
            return true;
        }
        if (!is_user_logged_in()) {
            return in_array('logged_out', $roles, true);
        }
        $current_user = wp_get_current_user();
        foreach ($current_user->roles as $role) {
            if (in_array($role, $roles, true)) {
                return true;
            }
        }
        return false;
    }

    protected function is_excluded_page(): bool {
        $current_id = get_queried_object_id();

        $exclude_page_ids = $this->settings['exclude_page_ids'] ?? [];
        if (is_array($exclude_page_ids) && !empty($exclude_page_ids)
            && in_array((string) $current_id, array_map('strval', $exclude_page_ids), true)) {
            return true;
        }

        $exclude_post_ids = $this->settings['exclude_post_ids'] ?? [];
        if (is_array($exclude_post_ids) && !empty($exclude_post_ids)
            && in_array((string) $current_id, array_map('strval', $exclude_post_ids), true)) {
            return true;
        }

        $exclude_url_patterns = $this->settings['exclude_url_patterns'] ?? [];
        if (is_array($exclude_url_patterns) && !empty($exclude_url_patterns)) {
            $current_url = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
            foreach ($exclude_url_patterns as $pattern) {
                $pattern = trim((string) $pattern);
                if ($pattern === '') {
                    continue;
                }
                $regex = str_replace(['*', '/'], ['.*', '\/'], $pattern);
                if (preg_match('/^' . $regex . '$/i', $current_url)) {
                    return true;
                }
            }
        }

        return false;
    }
}
