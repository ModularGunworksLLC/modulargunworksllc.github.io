<?php
if (!defined('ABSPATH')) {
    exit;
}

class MGW_Social_Database {

    public static function promos_table() {
        global $wpdb;
        return $wpdb->prefix . 'mgw_lipsey_promos';
    }

    public static function queue_table() {
        global $wpdb;
        return $wpdb->prefix . 'mgw_post_queue';
    }

    public static function industry_visuals_table() {
        global $wpdb;
        return $wpdb->prefix . 'mgw_industry_visuals';
    }

    public static function style_examples_table() {
        global $wpdb;
        return $wpdb->prefix . 'mgw_style_examples';
    }

    public static function repost_candidates_table() {
        global $wpdb;
        return $wpdb->prefix . 'mgw_repost_candidates';
    }

    public static function create_tables() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $promos = self::promos_table();
        $queue = self::queue_table();
        $visuals = self::industry_visuals_table();
        $styles = self::style_examples_table();
        $reposts = self::repost_candidates_table();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta("CREATE TABLE {$promos} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            external_id varchar(191) NOT NULL DEFAULT '',
            title text NOT NULL,
            manufacturer varchar(255) NOT NULL DEFAULT '',
            start_date datetime DEFAULT NULL,
            end_date datetime DEFAULT NULL,
            image_url text,
            document_urls longtext,
            summary longtext,
            raw_json longtext,
            content_hash varchar(64) NOT NULL DEFAULT '',
            is_active tinyint(1) NOT NULL DEFAULT 1,
            synced_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY external_id (external_id),
            KEY is_active (is_active),
            KEY end_date (end_date)
        ) {$charset};");

        dbDelta("CREATE TABLE {$queue} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            source varchar(32) NOT NULL DEFAULT 'ai',
            source_ref varchar(191) NOT NULL DEFAULT '',
            caption longtext NOT NULL,
            image_url text,
            platforms varchar(64) NOT NULL DEFAULT 'facebook,instagram',
            scheduled_at datetime NOT NULL,
            status varchar(32) NOT NULL DEFAULT 'draft',
            is_locked tinyint(1) NOT NULL DEFAULT 0,
            meta_fb_post_id varchar(191) NOT NULL DEFAULT '',
            meta_ig_post_id varchar(191) NOT NULL DEFAULT '',
            permalink text,
            error_message text,
            created_at datetime DEFAULT NULL,
            updated_at datetime DEFAULT NULL,
            published_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY status_sched (status, scheduled_at),
            KEY source (source),
            KEY is_locked (is_locked)
        ) {$charset};");

        dbDelta("CREATE TABLE {$visuals} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            external_id varchar(191) NOT NULL DEFAULT '',
            kind varchar(32) NOT NULL DEFAULT 'industry',
            source_name varchar(191) NOT NULL DEFAULT '',
            source_url text,
            title text NOT NULL,
            remote_url text,
            local_url text,
            is_active tinyint(1) NOT NULL DEFAULT 1,
            synced_at datetime DEFAULT NULL,
            created_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY external_id (external_id),
            KEY kind_active (kind, is_active)
        ) {$charset};");

        dbDelta("CREATE TABLE {$styles} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            external_id varchar(191) NOT NULL DEFAULT '',
            source varchar(32) NOT NULL DEFAULT 'paste',
            author varchar(191) NOT NULL DEFAULT '',
            url text,
            body longtext NOT NULL,
            hook_type varchar(32) NOT NULL DEFAULT '',
            tone_tags varchar(191) NOT NULL DEFAULT '',
            is_gold tinyint(1) NOT NULL DEFAULT 0,
            is_active tinyint(1) NOT NULL DEFAULT 1,
            synced_at datetime DEFAULT NULL,
            created_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY external_id (external_id),
            KEY active_gold (is_active, is_gold)
        ) {$charset};");

        dbDelta("CREATE TABLE {$reposts} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            external_id varchar(191) NOT NULL DEFAULT '',
            source_name varchar(191) NOT NULL DEFAULT '',
            title text NOT NULL,
            url text NOT NULL,
            image_url text,
            summary text,
            status varchar(32) NOT NULL DEFAULT 'new',
            synced_at datetime DEFAULT NULL,
            created_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY external_id (external_id),
            KEY status (status)
        ) {$charset};");
    }
}