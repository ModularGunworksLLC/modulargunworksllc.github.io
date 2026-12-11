<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Discover manufacturer/industry posts via RSS (Phase A) and queue Facebook link-share drafts.
 */
class MGW_Social_Repost_Discover {

    public static function table() {
        return MGW_Social_Database::repost_candidates_table();
    }

    public static function default_sources() {
        return [
            ['name' => 'FN America', 'feed' => 'https://fnamerica.com/feed/'],
            ['name' => 'The Firearm Blog', 'feed' => 'https://www.thefirearmblog.com/blog/feed/'],
            ['name' => 'RECOIL', 'feed' => 'https://www.recoilweb.com/feed'],
            ['name' => 'Primary Arms Blog', 'feed' => 'https://blog.primaryarms.com/feed/'],
        ];
    }

    public static function sync() {
        MGW_Social_Database::create_tables();
        $added = 0; $skipped = 0;
        foreach (self::default_sources() as $src) {
            $r = self::sync_feed($src['name'], $src['feed']);
            $added += $r['added'];
            $skipped += $r['skipped'];
        }
        update_option('mgw_social_repost_synced_at', current_time('mysql'), false);
        return compact('added', 'skipped');
    }

    private static function sync_feed($name, $feed_url) {
        $added = 0; $skipped = 0;
        $resp = wp_remote_get($feed_url, [
            'timeout' => 25,
            'headers' => ['User-Agent' => 'ModularGunworksSocial/1.5', 'Accept' => 'application/rss+xml, application/xml, text/xml, */*'],
        ]);
        if (is_wp_error($resp)) return ['added' => 0, 'skipped' => 0];
        $raw = wp_remote_retrieve_body($resp);
        libxml_use_internal_errors(true);
        $xml = @simplexml_load_string($raw);
        if (!$xml || !isset($xml->channel->item)) return ['added' => 0, 'skipped' => 0];
        global $wpdb;
        $table = self::table();
        $n = 0;
        foreach ($xml->channel->item as $item) {
            if ($n >= 12) break;
            $n++;
            $title = trim(wp_strip_all_tags((string) $item->title));
            $link = isset($item->link) ? esc_url_raw(trim((string) $item->link)) : '';
            if ($link === '' || $title === '') { $skipped++; continue; }
            if (!MGW_Social_Style_Bank::looks_firearms_related($title)) { $skipped++; continue; }
            $external_id = substr(hash('sha256', $link), 0, 40);
            if ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE external_id=%s", $external_id))) {
                $skipped++;
                continue;
            }
            $image = '';
            $html = '';
            if (isset($item->children('http://purl.org/rss/1.0/modules/content/')->encoded)) {
                $html = (string) $item->children('http://purl.org/rss/1.0/modules/content/')->encoded;
            } elseif (isset($item->description)) {
                $html = (string) $item->description;
            }
            if (preg_match('#https?://[^"\'\s>]+\.(?:jpg|jpeg|png|webp)#i', $html, $m)) {
                $image = esc_url_raw(html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5));
            }
            $summary = substr(preg_replace('/\s+/', ' ', trim(wp_strip_all_tags($html))), 0, 280);
            $now = current_time('mysql');
            $wpdb->insert($table, [
                'external_id' => $external_id,
                'source_name' => sanitize_text_field($name),
                'title' => sanitize_text_field($title),
                'url' => $link,
                'image_url' => $image,
                'summary' => $summary,
                'status' => 'new',
                'synced_at' => $now,
                'created_at' => $now,
            ]);
            $added++;
        }
        return compact('added', 'skipped');
    }

    public static function list_candidates($limit = 30) {
        global $wpdb;
        $limit = max(1, min(100, (int) $limit));
        $table = self::table();
        return $wpdb->get_results("SELECT * FROM {$table} WHERE status IN ('new','queued') ORDER BY id DESC LIMIT {$limit}", ARRAY_A);
    }

    /**
     * Create queue drafts for top N new candidates (Facebook link-share).
     */
    public static function queue_top_candidates($limit, DateTime $week_start) {
        global $wpdb;
        $table = self::table();
        $rows = $wpdb->get_results(
            "SELECT * FROM {$table} WHERE status = 'new' ORDER BY id DESC LIMIT " . (int) $limit,
            ARRAY_A
        );
        $out = [];
        $i = 0;
        foreach ((array) $rows as $row) {
            $dt = clone $week_start;
            // Place mid-week evenings to avoid colliding with first slots.
            $dt->modify('+' . (2 + $i) . ' days');
            $dt->setTime(19, 30, 0);
            $utc = clone $dt;
            $utc->setTimezone(new DateTimeZone('UTC'));
            $caption = self::build_commentary($row['source_name'], $row['title'], $row['summary'] ?? '', $row['url']);
            $image = !empty($row['image_url'])
                ? $row['image_url']
                : set_url_scheme(MGW_SOCIAL_URL . 'assets/visuals/brands.jpg', 'https');
            $out[] = [
                'source' => 'reshare',
                'source_ref' => $row['url'],
                'caption' => $caption,
                'image_url' => $image,
                'platforms' => 'facebook,instagram',
                'scheduled_at' => $utc->format('Y-m-d H:i:s'),
            ];
            $wpdb->update($table, ['status' => 'queued'], ['id' => (int) $row['id']]);
            $i++;
        }
        return $out;
    }

    public static function queue_candidate_id($id, $scheduled_at = null) {
        global $wpdb;
        $table = self::table();
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d", (int) $id), ARRAY_A);
        if (!$row) return new WP_Error('mgw_repost', 'Candidate not found.');
        $tz = mgw_social_timezone();
        if ($scheduled_at) {
            $dt = DateTime::createFromFormat('Y-m-d H:i:s', $scheduled_at, new DateTimeZone('UTC'));
        } else {
            $dt = new DateTime('now', $tz);
            if ((int) $dt->format('G') >= 12) $dt->modify('+1 day');
            $dt->setTime(12, 0, 0);
            $dt->setTimezone(new DateTimeZone('UTC'));
        }
        $caption = self::build_commentary($row['source_name'], $row['title'], $row['summary'] ?? '', $row['url']);
        $image = !empty($row['image_url'])
            ? $row['image_url']
            : set_url_scheme(MGW_SOCIAL_URL . 'assets/visuals/brands.jpg', 'https');
        $q = MGW_Social_Database::queue_table();
        $now = current_time('mysql');
        $wpdb->insert($q, [
            'source' => 'reshare',
            'source_ref' => $row['url'],
            'caption' => $caption,
            'image_url' => $image,
            'platforms' => 'facebook,instagram',
            'scheduled_at' => $dt->format('Y-m-d H:i:s'),
            'status' => 'draft',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $wpdb->update($table, ['status' => 'queued'], ['id' => (int) $row['id']]);
        return (int) $wpdb->insert_id;
    }

    public static function build_commentary($source_name, $title = '', $summary = '', $article_url = '') {
        return MGW_Social_Reshare::build_commentary($source_name, $title, $summary, $article_url);
    }
}
