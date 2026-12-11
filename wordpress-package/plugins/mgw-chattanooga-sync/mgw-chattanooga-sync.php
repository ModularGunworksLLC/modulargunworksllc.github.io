<?php
/**
 * Plugin Name: MGW Chattanooga Product Sync
 * Description: Sync products from Chattanooga Shooting Supply API into WooCommerce.
 * Version: 1.1.0
 * Author: Modular Gunworks
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 6.0
 */

defined('ABSPATH') || exit;

define('MGW_CHATTANOOGA_SYNC_VERSION', '1.1.0');
define('MGW_CHATTANOOGA_SYNC_PATH', plugin_dir_path(__FILE__));
define('MGW_CHATTANOOGA_SYNC_URL', plugin_dir_url(__FILE__));
define('MGW_CHATTANOOGA_OPTION_SCHEDULED_SYNC', 'mgw_chattanooga_scheduled_sync_enabled');

require_once MGW_CHATTANOOGA_SYNC_PATH . 'includes/class-mgw-normalizer.php';
require_once MGW_CHATTANOOGA_SYNC_PATH . 'includes/class-mgw-sync.php';

/**
 * Load shared offer table / projector if MGW Vendor Catalog is not active yet.
 */
function mgw_chattanooga_ensure_vendor_catalog() {
    if (class_exists('MGW_Vendor_Offers') && class_exists('MGW_Product_Projector')) {
        return;
    }
    $base = dirname(__DIR__) . '/mgw-vendor-catalog/includes/';
    $files = [
        'class-mgw-vendor-offers.php',
        'class-mgw-catalog-helpers.php',
        'class-mgw-product-projector.php',
    ];
    foreach ($files as $file) {
        $path = $base . $file;
        if (is_readable($path)) {
            require_once $path;
        }
    }
    if (class_exists('MGW_Vendor_Offers')) {
        if (!defined('MGW_VENDOR_CATALOG_PATH')) {
            define('MGW_VENDOR_CATALOG_PATH', trailingslashit(dirname(__DIR__) . '/mgw-vendor-catalog'));
        }
        MGW_Vendor_Offers::maybe_install();
    }
}
add_action('plugins_loaded', 'mgw_chattanooga_ensure_vendor_catalog', 14);

/**
 * Clear WP-Cron sync unless explicitly enabled (manual "Sync Now" always works).
 */
function mgw_chattanooga_sync_maybe_clear_disabled_cron() {
    if (!class_exists('WooCommerce')) {
        return;
    }
    if (get_option(MGW_CHATTANOOGA_OPTION_SCHEDULED_SYNC, '0') !== '1') {
        wp_clear_scheduled_hook('mgw_chattanooga_sync_cron');
    }
}
add_action('plugins_loaded', 'mgw_chattanooga_sync_maybe_clear_disabled_cron', 19);

/**
 * Init plugin
 */
function mgw_chattanooga_sync_init() {
    if (!class_exists('WooCommerce')) {
        return;
    }
    MGW_Chattanooga_Sync::instance();
}
add_action('plugins_loaded', 'mgw_chattanooga_sync_init', 20);

/**
 * Activation: do not schedule cron until "Enable scheduled sync" is checked in settings.
 */
function mgw_chattanooga_sync_activate() {
    wp_clear_scheduled_hook('mgw_chattanooga_sync_cron');
}
register_activation_hook(__FILE__, 'mgw_chattanooga_sync_activate');

/**
 * Deactivation: clear cron
 */
function mgw_chattanooga_sync_deactivate() {
    wp_clear_scheduled_hook('mgw_chattanooga_sync_cron');
}
register_deactivation_hook(__FILE__, 'mgw_chattanooga_sync_deactivate');

/**
 * Add cron interval
 */
function mgw_chattanooga_sync_cron_intervals($schedules) {
    $schedules['mgw_four_hours'] = [
        'interval' => 4 * HOUR_IN_SECONDS,
        'display'  => __('Every 4 Hours', 'mgw-chattanooga-sync'),
    ];
    return $schedules;
}
add_filter('cron_schedules', 'mgw_chattanooga_sync_cron_intervals');

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('mgw chattanooga-qty', function () {
        $result = MGW_Chattanooga_Sync::instance()->run_price_qty_sync();
        WP_CLI::success((string) ($result['message'] ?? 'done'));
    });
}
