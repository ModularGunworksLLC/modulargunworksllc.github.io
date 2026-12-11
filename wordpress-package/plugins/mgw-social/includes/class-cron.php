<?php
if (!defined('ABSPATH')) {
    exit;
}

class MGW_Social_Cron {

    const HOOK_LIPSEY = 'mgw_social_sync_lipsey';
    const HOOK_INDUSTRY = 'mgw_social_sync_industry';
    const HOOK_STYLE = 'mgw_social_sync_style';
    const HOOK_REPOST = 'mgw_social_sync_repost';
    const HOOK_DRAFT = 'mgw_social_draft_week';
    const HOOK_PUBLISH = 'mgw_social_publish_due';

    public static function schedule_events() {
        if (!wp_next_scheduled(self::HOOK_LIPSEY)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::HOOK_LIPSEY);
        }
        if (!wp_next_scheduled(self::HOOK_INDUSTRY)) {
            wp_schedule_event(time() + 90 * MINUTE_IN_SECONDS, 'daily', self::HOOK_INDUSTRY);
        }
        if (!wp_next_scheduled(self::HOOK_STYLE)) {
            wp_schedule_event(time() + 2 * HOUR_IN_SECONDS, 'daily', self::HOOK_STYLE);
        }
        if (!wp_next_scheduled(self::HOOK_REPOST)) {
            wp_schedule_event(time() + 3 * HOUR_IN_SECONDS, 'daily', self::HOOK_REPOST);
        }
        if (!wp_next_scheduled(self::HOOK_DRAFT)) {
            wp_schedule_event(time() + 2 * HOUR_IN_SECONDS, 'daily', self::HOOK_DRAFT);
        }
        if (!wp_next_scheduled(self::HOOK_PUBLISH)) {
            wp_schedule_event(time() + 5 * MINUTE_IN_SECONDS, 'mgw_social_every_fifteen', self::HOOK_PUBLISH);
        }
    }

    public static function clear_events() {
        wp_clear_scheduled_hook(self::HOOK_LIPSEY);
        wp_clear_scheduled_hook(self::HOOK_INDUSTRY);
        wp_clear_scheduled_hook(self::HOOK_STYLE);
        wp_clear_scheduled_hook(self::HOOK_REPOST);
        wp_clear_scheduled_hook(self::HOOK_DRAFT);
        wp_clear_scheduled_hook(self::HOOK_PUBLISH);
    }

    public static function register_hooks() {
        add_filter('cron_schedules', [__CLASS__, 'add_schedules']);
        add_action(self::HOOK_LIPSEY, [__CLASS__, 'run_lipsey']);
        add_action(self::HOOK_INDUSTRY, [__CLASS__, 'run_industry']);
        add_action(self::HOOK_STYLE, [__CLASS__, 'run_style']);
        add_action(self::HOOK_REPOST, [__CLASS__, 'run_repost']);
        add_action(self::HOOK_DRAFT, [__CLASS__, 'run_draft_if_sunday']);
        add_action(self::HOOK_PUBLISH, [__CLASS__, 'run_publish']);

        if (!wp_next_scheduled(self::HOOK_PUBLISH)) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, 'mgw_social_every_fifteen', self::HOOK_PUBLISH);
        }
        if (!wp_next_scheduled(self::HOOK_INDUSTRY)) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, 'daily', self::HOOK_INDUSTRY);
        }
        if (!wp_next_scheduled(self::HOOK_STYLE)) {
            wp_schedule_event(time() + 2 * MINUTE_IN_SECONDS, 'daily', self::HOOK_STYLE);
        }
        if (!wp_next_scheduled(self::HOOK_REPOST)) {
            wp_schedule_event(time() + 3 * MINUTE_IN_SECONDS, 'daily', self::HOOK_REPOST);
        }
    }

    public static function add_schedules($schedules) {
        $schedules['mgw_social_every_fifteen'] = [
            'interval' => 15 * MINUTE_IN_SECONDS,
            'display' => 'Every 15 Minutes (MGW Social)',
        ];
        return $schedules;
    }

    public static function run_lipsey() {
        MGW_Social_Lipsey_Sync::sync();
    }

    public static function run_industry() {
        MGW_Social_Industry_Visuals::sync();
    }

    public static function run_style() {
        MGW_Social_Style_Bank::sync_from_rss();
        MGW_Social_Style_Bank::sync_own_ig_captions();
    }

    public static function run_repost() {
        MGW_Social_Repost_Discover::sync();
    }

    public static function run_draft_if_sunday() {
        $tz = mgw_social_timezone();
        $now = new DateTime('now', $tz);
        if ((int) $now->format('N') !== 7 || (int) $now->format('G') < 17) {
            return;
        }
        $flag_key = 'mgw_social_drafted_' . $now->format('oW');
        if (get_option($flag_key)) {
            return;
        }
        $result = MGW_Social_Content_Engine::generate_next_week();
        if (!empty($result['ok'])) {
            update_option($flag_key, 1, false);
        }
    }

    public static function run_publish() {
        MGW_Social_Meta_Publish::publish_due();
    }
}