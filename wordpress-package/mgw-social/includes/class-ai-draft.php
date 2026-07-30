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
}