<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Manufacturer / industry Facebook pages to watch for reshares.
 * Meta does not allow reading other Pages' feeds without Page Public Content Access (App Review).
 * Workflow: paste a public post URL → we draft MGW commentary → you approve → Facebook link-share.
 */
class MGW_Social_Reshare {

    public static function default_pages() {
        return [
            [
                'name' => 'Firearms News',
                'url' => 'https://www.facebook.com/FirearmsNewsMag',
                'slug' => 'FirearmsNewsMag',
            ],
            [
                'name' => 'FN America',
                'url' => 'https://www.facebook.com/fnamerica',
                'slug' => 'fnamerica',
            ],
            [
                'name' => 'Military Arms Channel',
                'url' => 'https://www.facebook.com/militaryarms',
                'slug' => 'militaryarms',
            ],
            [
                'name' => 'Primary Arms',
                'url' => 'https://www.facebook.com/primaryarmsllc',
                'slug' => 'primaryarmsllc',
            ],
            [
                'name' => 'Daniel Defense',
                'url' => 'https://www.facebook.com/DanielDefense',
                'slug' => 'DanielDefense',
            ],
        ];
    }

    public static function get_pages() {
        $saved = get_option('mgw_social_watch_pages', null);
        if (is_array($saved) && !empty($saved)) {
            return $saved;
        }
        return self::default_pages();
    }

    public static function save_pages(array $pages) {
        update_option('mgw_social_watch_pages', array_values($pages), false);
    }

    /**
     * Create a draft queue item as a readable photo/text post (not a naked URL dump).
     * Prefer manufacturer article URLs. Facebook share URLs are rejected — Meta blocks previews.
     */
    public static function queue_post_url($post_url, $source_name = '', $scheduled_at = null) {
        $post_url = esc_url_raw(trim($post_url));
        if ($post_url === '') {
            return new WP_Error('mgw_reshare', 'Post URL is required.');
        }
        if (preg_match('#^https?://([a-z0-9-]+\.)?facebook\.com/#i', $post_url)) {
            return new WP_Error(
                'mgw_reshare',
                'Facebook post links cannot be shared with a preview. Paste the manufacturer article/blog URL instead (from their site or our RSS inbox), so the feed post has real content people can read.'
            );
        }

        $source_name = sanitize_text_field($source_name);
        if ($source_name === '') {
            $source_name = self::guess_source_from_url($post_url);
        }

        $meta = self::fetch_article_meta($post_url);
        $title = $meta['title'] !== '' ? $meta['title'] : 'Industry update';
        $summary = $meta['summary'];
        $image = $meta['image'];
        if ($image === '') {
            $image = set_url_scheme(MGW_SOCIAL_URL . 'assets/visuals/brands.jpg', 'https');
        }

        $caption = self::build_commentary($source_name, $title, $summary, $post_url);
        $tz = mgw_social_timezone();
        if ($scheduled_at) {
            $dt = DateTime::createFromFormat('Y-m-d H:i:s', $scheduled_at, new DateTimeZone('UTC'));
        } else {
            $dt = new DateTime('now', $tz);
            if ((int) $dt->format('G') >= 12) {
                $dt->modify('+1 day');
            }
            $dt->setTime(12, 0, 0);
            $dt->setTimezone(new DateTimeZone('UTC'));
        }

        global $wpdb;
        $table = MGW_Social_Database::queue_table();
        $now = current_time('mysql');
        $wpdb->insert($table, [
            'source' => 'reshare',
            'source_ref' => $post_url,
            'caption' => $caption,
            'image_url' => $image,
            'platforms' => 'facebook,instagram',
            'scheduled_at' => $dt->format('Y-m-d H:i:s'),
            'status' => 'draft',
            'is_locked' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $wpdb->insert_id;
    }

    public static function guess_source_from_url($url) {
        foreach (self::get_pages() as $p) {
            if (!empty($p['slug']) && stripos($url, $p['slug']) !== false) {
                return $p['name'];
            }
            if (!empty($p['url']) && stripos($url, parse_url($p['url'], PHP_URL_HOST) . parse_url($p['url'], PHP_URL_PATH)) !== false) {
                return $p['name'];
            }
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        $host = preg_replace('/^www\./', '', $host);
        return $host !== '' ? $host : 'Manufacturer';
    }

    /**
     * Readable feed copy: people should understand the news without clicking.
     */
    public static function build_commentary($source_name, $title = '', $summary = '', $article_url = '') {
        $source_name = $source_name ?: 'the industry';
        $title = trim(wp_strip_all_tags((string) $title));
        // Drop site name suffixes like "… | FN® Firearms"
        if (strpos($title, '|') !== false) {
            $title = trim(explode('|', $title, 2)[0]);
        }
        if ($title === strtoupper($title) && strlen($title) > 8) {
            $title = ucwords(strtolower($title));
        }
        $summary = trim(wp_strip_all_tags((string) $summary));
        if ($title !== '' && stripos($summary, $title) === 0) {
            $summary = trim(substr($summary, strlen($title)));
            $summary = ltrim($summary, " \t:-–—");
        }
        if (strlen($summary) > 240) {
            $summary = rtrim(substr($summary, 0, 237)) . '…';
        }

        $lines = [];
        if ($title !== '') {
            $lines[] = "From {$source_name}: {$title}";
        } else {
            $lines[] = "Worth knowing from {$source_name}.";
        }
        if ($summary !== '') {
            $lines[] = $summary;
        }
        $lines[] = "If you want this brand (or something close) through Modular Gunworks in Huntsville, message us. We work the best discount we can get, without the big-box markup.";
        $lines[] = "Message us | Shop modulargunworks.com | Call/text\n#ModularGunworks #HuntsvilleAL #NorthAlabama";
        if ($article_url !== '' && !preg_match('#facebook\.com/#i', $article_url)) {
            $lines[] = "Read more: " . $article_url;
        }
        $caption = implode("\n\n", $lines);
        if (class_exists('MGW_Social_Content_Engine')) {
            return MGW_Social_Content_Engine::polish_caption($caption);
        }
        return $caption;
    }

    /**
     * Pull title/summary/image from an article page for stand-alone captions.
     */
    public static function fetch_article_meta($url) {
        $out = ['title' => '', 'summary' => '', 'image' => ''];
        $resp = wp_remote_get($url, [
            'timeout' => 20,
            'redirection' => 3,
            'headers' => ['User-Agent' => 'ModularGunworksSocial/1.5.2'],
        ]);
        if (is_wp_error($resp)) {
            return $out;
        }
        $html = (string) wp_remote_retrieve_body($resp);
        if ($html === '') {
            return $out;
        }
        if (preg_match('/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)
            || preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:title["\']/i', $html, $m)) {
            $out['title'] = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
        } elseif (preg_match('/<title[^>]*>([^<]+)<\/title>/i', $html, $m)) {
            $out['title'] = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5);
        }
        if (preg_match('/<meta[^>]+property=["\']og:description["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)
            || preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
            $out['summary'] = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
        }
        if (preg_match('/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)
            || preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:image["\']/i', $html, $m)) {
            $out['image'] = esc_url_raw(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5));
        }
        return $out;
    }
}
