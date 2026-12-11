<?php
/**
 * Plugin Name: MGW Social
 * Description: AI social posts for Modular Gunworks — style bank, Lipsey promos, manufacturer reposts, weekly approval, Facebook/Instagram.
 * Version: 1.7.0
 * Author: Modular Gunworks
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: mgw-social
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MGW_SOCIAL_VERSION', '1.7.0');
define('MGW_SOCIAL_FILE', __FILE__);
define('MGW_SOCIAL_DIR', plugin_dir_path(__FILE__));
define('MGW_SOCIAL_URL', set_url_scheme(plugin_dir_url(__FILE__), 'https'));

require_once MGW_SOCIAL_DIR . 'includes/class-database.php';
require_once MGW_SOCIAL_DIR . 'includes/class-queue.php';
require_once MGW_SOCIAL_DIR . 'includes/class-lipsey-sync.php';
require_once MGW_SOCIAL_DIR . 'includes/class-industry-visuals.php';
require_once MGW_SOCIAL_DIR . 'includes/class-visuals.php';
require_once MGW_SOCIAL_DIR . 'includes/class-style-bank.php';
require_once MGW_SOCIAL_DIR . 'includes/class-repost-discover.php';
require_once MGW_SOCIAL_DIR . 'includes/class-content-engine.php';
require_once MGW_SOCIAL_DIR . 'includes/class-ai-draft.php';
require_once MGW_SOCIAL_DIR . 'includes/class-reshare.php';
require_once MGW_SOCIAL_DIR . 'includes/class-composer.php';
require_once MGW_SOCIAL_DIR . 'includes/class-meta-publish.php';
require_once MGW_SOCIAL_DIR . 'includes/class-cron.php';

if (is_admin()) {
    require_once MGW_SOCIAL_DIR . 'admin/class-admin.php';
}

function mgw_social_activate() {
    MGW_Social_Database::create_tables();
    MGW_Social_Cron::schedule_events();
    update_option('mgw_social_version', MGW_SOCIAL_VERSION);
    // Prefer auto failover when any AI key exists; otherwise templates.
    $opts = get_option('mgw_social_settings', []);
    $changed = false;
    if (empty($opts['ai_provider'])) {
        $has_ai = !empty($opts['openai_api_key']) || !empty($opts['gemini_api_key']) || !empty($opts['anthropic_api_key']);
        $opts['ai_provider'] = $has_ai ? 'auto' : 'templates';
        $changed = true;
    }
    if (empty($opts['posts_per_week'])) {
        $opts['posts_per_week'] = '4';
        $changed = true;
    }
    if ($changed) {
        update_option('mgw_social_settings', $opts);
    }
}
register_activation_hook(__FILE__, 'mgw_social_activate');

function mgw_social_deactivate() {
    MGW_Social_Cron::clear_events();
}
register_deactivation_hook(__FILE__, 'mgw_social_deactivate');

function mgw_social_init() {
    if (get_option('mgw_social_version') !== MGW_SOCIAL_VERSION) {
        MGW_Social_Database::create_tables();
        MGW_Social_Cron::schedule_events();
        update_option('mgw_social_version', MGW_SOCIAL_VERSION);
    }
    MGW_Social_Cron::register_hooks();
    if (is_admin()) {
        MGW_Social_Admin::init();
    }
}
add_action('plugins_loaded', 'mgw_social_init');

function mgw_social_get_setting($key, $default = '') {
    $constants = [
        'openai_api_key' => 'MGW_SOCIAL_OPENAI_API_KEY',
        'gemini_api_key' => 'MGW_SOCIAL_GEMINI_API_KEY',
        'anthropic_api_key' => 'MGW_SOCIAL_ANTHROPIC_API_KEY',
        'meta_page_id' => 'MGW_SOCIAL_META_PAGE_ID',
        'meta_ig_user_id' => 'MGW_SOCIAL_META_IG_USER_ID',
        'meta_page_token' => 'MGW_SOCIAL_META_PAGE_TOKEN',
        'ai_provider' => 'MGW_SOCIAL_AI_PROVIDER',
    ];
    if (isset($constants[$key]) && defined($constants[$key]) && constant($constants[$key]) !== '') {
        return constant($constants[$key]);
    }
    $opts = get_option('mgw_social_settings', []);
    return isset($opts[$key]) ? $opts[$key] : $default;
}

function mgw_social_timezone() {
    return new DateTimeZone('America/Chicago');
}