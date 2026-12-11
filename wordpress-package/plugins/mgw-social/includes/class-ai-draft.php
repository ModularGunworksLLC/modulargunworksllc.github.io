<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Back-compat wrapper — generation lives in MGW_Social_Content_Engine.
 */
class MGW_Social_AI_Draft {
    public static function generate_week($week_start = null) {
        return MGW_Social_Content_Engine::generate_week($week_start);
    }

    public static function generate_next_week() {
        return MGW_Social_Content_Engine::generate_next_week();
    }

    public static function regenerate_week_drafts($week_start) {
        return MGW_Social_Content_Engine::regenerate_week_drafts($week_start);
    }
}