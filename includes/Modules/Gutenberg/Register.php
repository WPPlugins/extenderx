<?php

namespace WPXERO\ExtenderX\Modules\Gutenberg;

use WPXERO\ExtenderX\Core\SettingsCache;

defined('ABSPATH') || exit;

/**
 * Handles registration of Gutenberg extensions assets
 */
class Register {

    /**
     * Extension key mapping for settings lookup
     *
     * @var array
     */
    private $extension_key_map = [
        'entrance'    => 'entrance_effects',
        'floating'    => 'floating_effects',
        'tilt'        => 'tilt_effects',
        'tooltip'     => 'tooltip',
        'visibility'  => 'visibility_rules',
        'wrapperlink' => 'wrapper_link',
    ];

    /**
     * Cached builder settings (per-request).
     *
     * @var array|null
     */
    private $builder_settings = null;

    /**
     * Cached extension directories (per-request).
     *
     * @var array|null
     */
    private static $extension_dirs = null;

    /**
     * Get builder-support settings via SettingsCache (no raw get_option).
     *
     * @return array
     */
    private function get_builder_settings() {
        if ($this->builder_settings === null) {
            $cache = SettingsCache::instance();
            $this->builder_settings = $cache->get_setting('builder_support', []);
        }
        return $this->builder_settings;
    }

    /**
     * Check if Gutenberg support is enabled
     *
     * @return bool
     */
    private function is_gutenberg_enabled() {
        $settings = $this->get_builder_settings();
        return !empty($settings['gutenberg']['enabled']);
    }

    /**
     * Get Gutenberg settings for localization
     *
     * @return array
     */
    private function get_gutenberg_settings() {
        $settings = $this->get_builder_settings();
        return $settings['gutenberg'] ?? [
            'enabled'    => false,
            'extensions' => []
        ];
    }

    /**
     * Check if a specific extension is enabled
     *
     * @param string $extension_name Extension name
     * @return bool
     */
    private function is_extension_enabled($extension_name) {
        $settings = $this->get_builder_settings();
        $extension_key = $this->extension_key_map[$extension_name] ?? $extension_name;
        return !empty($settings['gutenberg']['extensions'][$extension_key]);
    }

    /**
     * Register and enqueue editor extensions
     *
     * @return void
     */
    public function add_extensions() {
        if (!$this->is_gutenberg_enabled()) {
            return;
        }

        $this->enqueue_editor_scripts();
    }

    /**
     * Enqueue editor scripts and styles
     *
     * @return void
     */
    private function enqueue_editor_scripts() {
        $script_path = XERO_EXTENDERX_DIR_PATH . 'dist/extensions/editor.js';
        $asset_path  = XERO_EXTENDERX_DIR_PATH . 'dist/extensions/editor.asset.php';

        if (!file_exists($asset_path) || !file_exists($script_path)) {
            return;
        }

        $args = require $asset_path;

        // Enqueue main extension script
        wp_enqueue_script(
            '@extenderx/extensions/editor',
            XERO_EXTENDERX_DIST_URL . 'extensions/editor.js',
            $args['dependencies'],
            $args['version'],
            true
        );

        // Localize script with settings
        wp_localize_script(
            '@extenderx/extensions/editor',
            'extenderxEditorSettings',
            [
                'gutenberg' => $this->get_gutenberg_settings()
            ]
        );

        // Enqueue editor styles
        wp_enqueue_style(
            '@extenderx/extensions/editor',
            XERO_EXTENDERX_DIST_URL . 'extensions/style-editor.css',
            [],
            $args['version']
        );
    }

    /**
     * Register frontend assets for extensions
     *
     * @return void
     */
    public function add_frontend_assets() {
        if (!$this->is_gutenberg_enabled()) {
            return;
        }

        $extensions = $this->get_extension_dirs();

        foreach ($extensions as $extension_dir) {
            $extension_name = basename($extension_dir);

            if (!$this->is_extension_enabled($extension_name)) {
                continue;
            }

            $this->register_extension_assets($extension_dir, $extension_name);
        }
    }

    /**
     * Get extension directories with static caching (avoids repeated glob() calls).
     *
     * @return array
     */
    private function get_extension_dirs() {
        if (self::$extension_dirs === null) {
            $extensions_dir = XERO_EXTENDERX_DIR_PATH . 'dist/extensions/';
            self::$extension_dirs = is_dir($extensions_dir)
                ? glob($extensions_dir . '*', GLOB_ONLYDIR)
                : [];

            if (!is_array(self::$extension_dirs)) {
                self::$extension_dirs = [];
            }
        }
        return self::$extension_dirs;
    }

    /**
     * Register assets for a single extension
     *
     * @param string $extension_dir  Extension directory path
     * @param string $extension_name Extension name
     * @return void
     */
    private function register_extension_assets($extension_dir, $extension_name) {
        $this->register_extension_script($extension_dir, $extension_name);
        $this->register_extension_style($extension_dir, $extension_name);
    }

    /**
     * Register extension script
     *
     * @param string $extension_dir  Extension directory path
     * @param string $extension_name Extension name
     * @return void
     */
    private function register_extension_script($extension_dir, $extension_name) {
        $script_path = $extension_dir . '/view.js';
        $asset_path  = $extension_dir . '/view.asset.php';

        if (!file_exists($script_path) || !file_exists($asset_path)) {
            return;
        }

        $args = require $asset_path;

        wp_register_script(
            "@extenderx/extensions/{$extension_name}/script",
            XERO_EXTENDERX_DIST_URL . "extensions/{$extension_name}/view.js",
            $args['dependencies'],
            $args['version'],
            true
        );
    }

    /**
     * Register extension style
     *
     * @param string $extension_dir  Extension directory path
     * @param string $extension_name Extension name
     * @return void
     */
    private function register_extension_style($extension_dir, $extension_name) {
        $style_path = $extension_dir . '/view.css';

        if (!file_exists($style_path)) {
            return;
        }

        wp_register_style(
            "@extenderx/extensions/{$extension_name}/style",
            XERO_EXTENDERX_DIST_URL . "extensions/{$extension_name}/view.css",
            [],
            XERO_EXTENDERX_VERSION
        );
    }
}
