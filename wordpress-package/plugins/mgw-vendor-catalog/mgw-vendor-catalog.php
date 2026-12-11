<?php
/**
 * Plugin Name: MGW Vendor Catalog
 * Description: Lipsey's and Chattanooga offers. Lipsey's supplies every UPC it lists. Chattanooga supplies the rest.
 * Version: 1.0.0
 * Author: Modular Gunworks
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * WC requires at least: 6.0
 */

defined('ABSPATH') || exit;

if (!defined('MGW_VENDOR_CATALOG_VERSION')) {
    define('MGW_VENDOR_CATALOG_VERSION', '1.0.0');
}
if (!defined('MGW_VENDOR_CATALOG_PATH')) {
    define('MGW_VENDOR_CATALOG_PATH', plugin_dir_path(__FILE__));
}
if (!defined('MGW_VENDOR_CATALOG_URL')) {
    define('MGW_VENDOR_CATALOG_URL', plugin_dir_url(__FILE__));
}

require_once MGW_VENDOR_CATALOG_PATH . 'includes/class-mgw-vendor-offers.php';
require_once MGW_VENDOR_CATALOG_PATH . 'includes/class-mgw-catalog-helpers.php';
require_once MGW_VENDOR_CATALOG_PATH . 'includes/class-mgw-product-projector.php';
require_once MGW_VENDOR_CATALOG_PATH . 'includes/class-mgw-vendor-admin.php';
require_once MGW_VENDOR_CATALOG_PATH . 'includes/class-mgw-lipseys-sync.php';

/**
 * Load Chattanooga normalizer when that plugin is present (map files live there).
 */
function mgw_vendor_catalog_load_normalizer() {
    if (class_exists('MGW_Normalizer')) {
        return;
    }
    $path = WP_PLUGIN_DIR . '/mgw-chattanooga-sync/includes/class-mgw-normalizer.php';
    if (is_readable($path)) {
        require_once $path;
    }
}

function mgw_vendor_catalog_init() {
    if (!class_exists('WooCommerce')) {
        return;
    }
    mgw_vendor_catalog_load_normalizer();
    MGW_Vendor_Offers::maybe_install();
    MGW_Vendor_Admin::instance();
    MGW_Lipseys_Sync::instance();
}
add_action('plugins_loaded', 'mgw_vendor_catalog_init', 15);

function mgw_vendor_catalog_activate() {
    MGW_Vendor_Offers::maybe_install();
    if (get_option('mgw_lipseys_scheduled_catalog', '0') === '1' && !wp_next_scheduled('mgw_lipseys_catalog_cron')) {
        wp_schedule_event(time(), 'mgw_four_hours', 'mgw_lipseys_catalog_cron');
    }
    if (get_option('mgw_lipseys_scheduled_pricing', '0') === '1' && !wp_next_scheduled('mgw_lipseys_pricing_cron')) {
        wp_schedule_event(time(), 'hourly', 'mgw_lipseys_pricing_cron');
    }
}
register_activation_hook(__FILE__, 'mgw_vendor_catalog_activate');

function mgw_vendor_catalog_deactivate() {
    wp_clear_scheduled_hook('mgw_lipseys_catalog_cron');
    wp_clear_scheduled_hook('mgw_lipseys_pricing_cron');
}
register_deactivation_hook(__FILE__, 'mgw_vendor_catalog_deactivate');

function mgw_vendor_catalog_cron_intervals($schedules) {
    if (!isset($schedules['mgw_four_hours'])) {
        $schedules['mgw_four_hours'] = [
            'interval' => 4 * HOUR_IN_SECONDS,
            'display'  => __('Every 4 Hours', 'mgw-vendor-catalog'),
        ];
    }
    return $schedules;
}
add_filter('cron_schedules', 'mgw_vendor_catalog_cron_intervals');
