<?php

namespace WPXERO\ExtenderX\Core;

use WPXERO\ExtenderX\Traits\Singleton;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Settings Cache Manager
 *
 * Centralized settings caching with module-based storage.
 * Each module category is stored as a separate wp_option for scalability:
 *   - extenderx_core           (autoload=yes, tiny — global enabled state)
 *   - extenderx_mod_appearance (autoload=no)
 *   - extenderx_mod_animations (autoload=no)
 *   - extenderx_mod_seasonal   (autoload=no)
 *   - extenderx_mod_site_modes (autoload=no)
 *   - extenderx_mod_ui         (autoload=no)
 *   - extenderx_mod_utilities  (autoload=no)
 *   - extenderx_mod_marketing  (autoload=no)
 *   - extenderx_mod_builders   (autoload=no)
 *
 * The REST API and React admin panel continue to work with the full
 * nested settings object — this class transparently splits/merges.
 *
 * @package WPXERO\ExtenderX\Core
 * @since 1.7.0
 */
class SettingsCache {
    use Singleton;

    /**
     * Module-category → option-key mapping.
     * These keys correspond to the second level inside 'global'.
     *
     * @var array<string, string>
     */
    private static $module_map = [
        'appearance'         => 'extenderx_mod_appearance',
        'animations'         => 'extenderx_mod_animations',
        'seasonal_effects'   => 'extenderx_mod_seasonal',
        'site_modes'         => 'extenderx_mod_site_modes',
        'ui_enhancements'    => 'extenderx_mod_ui',
        'utility_protection' => 'extenderx_mod_utilities',
        'marketing'          => 'extenderx_mod_marketing',
        'custom_code'        => 'extenderx_mod_custom_code',
    ];

    /** Core settings option (autoloaded — small) */
    const CORE_OPTION = 'extenderx_core';

    /** Builder support option */
    const BUILDERS_OPTION = 'extenderx_mod_builders';

    /** Legacy single option key (pre-1.7.0) */
    const LEGACY_OPTION = 'extenderx_settings';

    /** DB schema version option key */
    const MIGRATION_KEY = 'extenderx_settings_version';

    /** Current settings schema version */
    const SETTINGS_VERSION = 3;

    /**
     * Per-module lazy-loaded cache.
     *
     * @var array<string, array>
     */
    private static $module_cache = [];

    /**
     * Cached core settings.
     *
     * @var array|null
     */
    private static $core_cache = null;

    /**
     * Cached builder settings.
     *
     * @var array|null
     */
    private static $builders_cache = null;

    /**
     * Cache hit counter for debugging.
     *
     * @var int
     */
    private static $cache_hits = 0;

    /**
     * Constructor — hooks targeted cache invalidation.
     */
    public function __construct() {
        add_action('update_option_' . self::CORE_OPTION, [$this, 'clear_cache'], 10, 0);
        add_action('update_option_' . self::BUILDERS_OPTION, [$this, 'clear_cache'], 10, 0);

        foreach (self::$module_map as $option_key) {
            add_action("update_option_{$option_key}", [$this, 'clear_cache'], 10, 0);
        }
    }

    // ------------------------------------------------------------------
    //  Migration
    // ------------------------------------------------------------------

    /**
     * Run migration from legacy single-option storage if needed.
     *
     * @return void
     */
    public function maybe_migrate() {
        $version = (int) get_option(self::MIGRATION_KEY, 0);

        if ($version >= self::SETTINGS_VERSION) {
            return;
        }

        // v0/v1 → v2: split the legacy single option into per-module options.
        // Only runs for installs that have never been sharded. Re-running this
        // on an already-migrated site would wipe settings, so it is version-gated.
        if ($version < 2) {
            $this->migrate_from_legacy();
        }

        // v2 → v3: introduce the Custom Code module option.
        if ($version < 3) {
            $this->migrate_to_v3();
        }

        update_option(self::MIGRATION_KEY, self::SETTINGS_VERSION, true);
        $this->clear_cache();
    }

    /**
     * v2 → v3 migration: ensure the Custom Code module option exists.
     *
     * Snippets themselves live in the dedicated `extenderx_snippets` table
     * (see SnippetTable); this option only stores the module's master enabled
     * flag. Defaults to enabled so the header/footer injector is ready to use
     * once a snippet is added.
     *
     * @return void
     */
    private function migrate_to_v3() {
        if (get_option('extenderx_mod_custom_code', null) === null) {
            update_option('extenderx_mod_custom_code', ['enabled' => true], false);
        }
    }

    /**
     * Split legacy extenderx_settings into per-module options.
     *
     * @return void
     */
    private function migrate_from_legacy() {
        $legacy = get_option(self::LEGACY_OPTION, []);

        if (empty($legacy) || !is_array($legacy)) {
            // Fresh install — just write the core option.
            update_option(self::CORE_OPTION, ['enabled' => true], true);
            return;
        }

        $global = $legacy['global'] ?? [];

        // Core (autoload = yes)
        $core = ['enabled' => !empty($global['enabled'])];
        update_option(self::CORE_OPTION, $core, true);

        // Per-module (autoload = no)
        foreach (self::$module_map as $module => $option_key) {
            $module_data = $global[$module] ?? [];
            update_option($option_key, $module_data, false);
        }

        // Builder support (autoload = no)
        $builders = $legacy['builder_support'] ?? [];
        update_option(self::BUILDERS_OPTION, $builders, false);

        // Remove legacy blob
        delete_option(self::LEGACY_OPTION);
    }

    // ------------------------------------------------------------------
    //  Full-object API  (used by REST endpoints & admin panel)
    // ------------------------------------------------------------------

    /**
     * Assemble the full nested settings object from all module options.
     *
     * @return array
     */
    public function get_all_settings() {
        $global = $this->get_core_settings();

        foreach (self::$module_map as $module => $option_key) {
            $global[$module] = $this->get_module_settings($module);
        }

        return [
            'global'          => $global,
            'builder_support' => $this->get_builder_settings(),
        ];
    }

    /**
     * Save the full nested settings object by splitting into per-module options.
     *
     * @param array $settings Full settings array from the admin panel.
     * @return void
     */
    public function save_all_settings(array $settings) {
        $global = $settings['global'] ?? [];

        // Core
        $core = ['enabled' => !empty($global['enabled'])];
        update_option(self::CORE_OPTION, $core, true);

        // Per-module
        foreach (self::$module_map as $module => $option_key) {
            if (isset($global[$module])) {
                update_option($option_key, $global[$module], false);
            }
        }

        // Builder support
        if (isset($settings['builder_support'])) {
            update_option(self::BUILDERS_OPTION, $settings['builder_support'], false);
        }

        $this->clear_cache();
    }

    // ------------------------------------------------------------------
    //  Dot-notation path API  (used by modules on the frontend)
    // ------------------------------------------------------------------

    /**
     * Get a specific setting by dot-notation path.
     *
     * Examples:
     *   'global.enabled'
     *   'global.appearance.dark_mode.brightness'
     *   'builder_support.gutenberg.enabled'
     *
     * @param string $path    Dot notation path.
     * @param mixed  $default Default value if not found.
     * @return mixed
     */
    public function get_setting($path, $default = null) {
        $keys = explode('.', $path);

        if (empty($keys)) {
            return $default;
        }

        $first = $keys[0];

        // ── builder_support.* ──
        if ($first === 'builder_support') {
            $data = $this->get_builder_settings();
            return $this->traverse(array_slice($keys, 1), $data, $default);
        }

        // ── global.* ──
        if ($first === 'global') {
            $second = $keys[1] ?? null;

            // global.<module_category>.* → load only that module option
            if ($second && isset(self::$module_map[$second])) {
                $data = $this->get_module_settings($second);
                return $this->traverse(array_slice($keys, 2), $data, $default);
            }

            // global.enabled (or other core keys)
            $data = $this->get_core_settings();
            return $this->traverse(array_slice($keys, 1), $data, $default);
        }

        return $default;
    }

    // ------------------------------------------------------------------
    //  Internal data loaders (lazy, per-request cached)
    // ------------------------------------------------------------------

    /**
     * Get core settings (autoloaded, always fast).
     *
     * @return array
     */
    private function get_core_settings() {
        if (self::$core_cache === null) {
            self::$core_cache = get_option(self::CORE_OPTION, ['enabled' => true]);
        } else {
            self::$cache_hits++;
        }
        return self::$core_cache;
    }

    /**
     * Get settings for a specific module category (lazy-loaded).
     *
     * @param string $module Module category key.
     * @return array
     */
    private function get_module_settings($module) {
        if (!isset(self::$module_cache[$module])) {
            $option_key = self::$module_map[$module] ?? '';
            self::$module_cache[$module] = $option_key
                ? get_option($option_key, [])
                : [];
        } else {
            self::$cache_hits++;
        }
        return self::$module_cache[$module];
    }

    /**
     * Get builder support settings (lazy-loaded).
     *
     * @return array
     */
    private function get_builder_settings() {
        if (self::$builders_cache === null) {
            self::$builders_cache = get_option(self::BUILDERS_OPTION, []);
        } else {
            self::$cache_hits++;
        }
        return self::$builders_cache;
    }

    // ------------------------------------------------------------------
    //  Helpers
    // ------------------------------------------------------------------

    /**
     * Traverse an array by key sequence.
     *
     * @param array $keys    Remaining keys to traverse.
     * @param mixed $data    Current data node.
     * @param mixed $default Default value.
     * @return mixed
     */
    private function traverse(array $keys, $data, $default = null) {
        foreach ($keys as $key) {
            if (is_array($data) && array_key_exists($key, $data)) {
                $data = $data[$key];
            } else {
                return $default;
            }
        }
        return $data;
    }

    /**
     * Clear all in-memory caches.
     *
     * @return void
     */
    public function clear_cache() {
        self::$core_cache     = null;
        self::$builders_cache = null;
        self::$module_cache   = [];
        self::$cache_hits     = 0;
    }

    /**
     * Get cache statistics for debugging.
     *
     * @return array
     */
    public function get_cache_stats() {
        return [
            'is_cached'      => self::$core_cache !== null,
            'cache_hits'     => self::$cache_hits,
            'loaded_modules' => array_keys(self::$module_cache),
        ];
    }

    /**
     * Get the module-to-option mapping (used by Settings for defaults).
     *
     * @return array<string, string>
     */
    public static function get_module_map() {
        return self::$module_map;
    }
}
