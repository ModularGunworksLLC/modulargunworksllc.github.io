<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Sync organic industry photography from RSS + own Meta media into a local image pool.
 * Images are sideloaded to the Media Library so Facebook/Instagram can fetch stable HTTPS URLs.
 */
class MGW_Social_Industry_Visuals {

    public static function table() {
        return MGW_Social_Database::industry_visuals_table();
    }

    public static function default_feeds() {
        return [
            [
                'name' => 'The Firearm Blog',
                'url' => 'https://www.thefirearmblog.com/blog/feed/',
            ],
            [
                'name' => 'RECOIL',
                'url' => 'https://www.recoilweb.com/feed',
            ],
            [
                'name' => 'Outdoor Life',
                'url' => 'https://www.outdoorlife.com/feed/',
            ],
            [
                'name' => 'FN America',
                'url' => 'https://fnamerica.com/feed/',
            ],
        ];
    }

    /**
     * Daily sync: industry RSS + own Instagram/Facebook photos.
     *
     * @return array{ok:bool,added:int,skipped:int,errors:string[]}
     */
    public static function sync() {
        MGW_Social_Database::create_tables();

        $added = 0;
        $skipped = 0;
        $errors = [];

        foreach (self::default_feeds() as $feed) {
            $result = self::sync_feed($feed['name'], $feed['url'], 12);
            $added += $result['added'];
            $skipped += $result['skipped'];
            $errors = array_merge($errors, $result['errors']);
        }

        $own = self::sync_own_meta_media(20);
        $added += $own['added'];
        $skipped += $own['skipped'];
        $errors = array_merge($errors, $own['errors']);

        $pruned = self::prune_irrelevant();
        update_option('mgw_social_industry_synced_at', current_time('mysql'), false);

        return [
            'ok' => empty($errors) || $added > 0,
            'added' => $added,
            'skipped' => $skipped,
            'pruned' => $pruned,
            'errors' => array_slice($errors, 0, 8),
        ];
    }

    /**
     * Only return firearms-relevant pool images (skips fish, logos, editorial headers, etc.).
     */
    public static function pick_relevant($prefer_kinds = ['industry', 'own_ig', 'own_fb'], $pillar = '') {
        global $wpdb;
        $table = self::table();
        $kinds = array_map('sanitize_key', (array) $prefer_kinds);
        $kinds = array_filter($kinds);
        if (empty($kinds)) {
            $kinds = ['industry', 'own_ig', 'own_fb'];
        }

        $placeholders = implode(',', array_fill(0, count($kinds), '%s'));
        $sql = $wpdb->prepare(
            "SELECT * FROM {$table}
             WHERE is_active = 1 AND local_url <> '' AND kind IN ({$placeholders})
             ORDER BY RAND()
             LIMIT 80",
            $kinds
        );
        $rows = $wpdb->get_results($sql, ARRAY_A);
        if (empty($rows)) {
            return null;
        }

        foreach ($rows as $row) {
            $hay = trim(($row['title'] ?? '') . ' ' . ($row['source_name'] ?? '') . ' ' . ($row['local_url'] ?? ''));
            if (!self::is_firearms_relevant($hay, (string) ($row['kind'] ?? ''))) {
                continue;
            }
            // Soft pillar preference: education likes optics; community likes range/firearms wording.
            if ($pillar === 'education' && !preg_match('/optic|sight|scope|clean|parts|mount|reticle/i', $hay)) {
                // keep as candidate but deprioritize by continuing first pass — skip for now if not related
                if (!preg_match('/gun|pistol|rifle|firearm|holster|mag/i', $hay)) {
                    continue;
                }
            }
            $url = set_url_scheme((string) $row['local_url'], 'https');
            if ($url === '' || isset(MGW_Social_Visuals::used_map()[$url])) {
                continue;
            }
            MGW_Social_Visuals::mark_used($url);
            $credit = '';
            if (($row['kind'] ?? '') === 'industry' && !empty($row['source_name'])) {
                $credit = (string) $row['source_name'];
            }
            return [
                'url' => esc_url_raw($url),
                'credit' => $credit,
                'kind' => (string) $row['kind'],
                'title' => (string) ($row['title'] ?? ''),
                'source_url' => (string) ($row['source_url'] ?? ''),
            ];
        }
        return null;
    }

    /**
     * Pick an unused organic image from the pool.
     *
     * @return array{url:string,credit:string,kind:string}|null
     */
    public static function pick($prefer_kinds = ['industry', 'own_ig', 'own_fb']) {
        return self::pick_relevant($prefer_kinds, '');
    }

    /**
     * Deactivate pool rows that are not usable for MGW firearm social posts.
     */
    public static function prune_irrelevant() {
        global $wpdb;
        $table = self::table();
        $rows = $wpdb->get_results("SELECT id, kind, title, source_name, local_url FROM {$table} WHERE is_active = 1", ARRAY_A);
        $n = 0;
        foreach ((array) $rows as $row) {
            $hay = trim(($row['title'] ?? '') . ' ' . ($row['source_name'] ?? '') . ' ' . ($row['local_url'] ?? ''));
            if (self::is_firearms_relevant($hay, (string) ($row['kind'] ?? ''))) {
                continue;
            }
            $wpdb->update($table, ['is_active' => 0], ['id' => (int) $row['id']]);
            $n++;
        }
        return $n;
    }

    public static function is_firearms_relevant($text, $kind = 'industry') {
        $t = strtolower((string) $text);
        if ($t === '') {
            return $kind === 'own_ig'; // untitled own IG may still be usable
        }

        $deny = [
            'bluegill', 'sunfish', 'panfish', 'fishing', 'fish ', ' slab', 'trout', 'bass fishing',
            'front line friday', 'after-action review', 'ems • fire', 'law enforcement • ems',
            'recordbluegill', 'slab_queen',
            '/logo', 'gunworks llc', 'profile picture', 'cover photo',
            'american flag', 'flag render', '509seasonpromo', // promo banners belong in Lipsey slots only
            'rebate specials', 'summer 2026 rebate', // unless lipsey preferred path
            '306x205', // tiny recoil thumbs
            'emoji', 'wp-includes',
        ];
        foreach ($deny as $bad) {
            if (strpos($t, $bad) !== false) {
                return false;
            }
        }

        // Own FB uploads that are clearly the square brand mark.
        if ($kind === 'own_fb' && (strpos($t, 'modular') !== false && strpos($t, 'gunworks') !== false)) {
            return false;
        }

        $allow = [
            'rifle', 'pistol', 'handgun', 'shotgun', 'firearm', 'gun ', 'guns', 'carbine', 'ar-15', 'ar15',
            'optic', 'red dot', 'scope', 'sight', 'holosun', 'suppressor', 'silencer',
            'holster', 'kydex', 'magazine', 'pmag', 'ammo', 'ammunition',
            'muzzle', 'barrel', 'trigger', 'handguard', 'glock', 'sig ', 'beretta', 'fn ', 'daniel defense',
            'range', 'shooting', 'tactical', 'magpul', 'recoil', 'firearm blog', 'silencer saturday',
        ];
        foreach ($allow as $good) {
            if (strpos($t, $good) !== false) {
                return true;
            }
        }

        // Industry rows without firearms cues are rejected.
        if ($kind === 'industry') {
            return false;
        }
        // Own social: allow if not denied above.
        return $kind === 'own_ig';
    }

    public static function count_active() {
        global $wpdb;
        $table = self::table();
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE is_active = 1 AND local_url <> ''");
    }

    private static function sync_feed($source_name, $feed_url, $limit = 12) {
        $added = 0;
        $skipped = 0;
        $errors = [];

        $resp = wp_remote_get($feed_url, [
            'timeout' => 30,
            'headers' => [
                'User-Agent' => 'ModularGunworksSocial/1.2 (+https://www.modulargunworks.com)',
                'Accept' => 'application/rss+xml, application/xml, text/xml, */*',
            ],
        ]);
        if (is_wp_error($resp)) {
            return ['added' => 0, 'skipped' => 0, 'errors' => [$source_name . ': ' . $resp->get_error_message()]];
        }
        $code = wp_remote_retrieve_response_code($resp);
        $body = wp_remote_retrieve_body($resp);
        if ($code < 200 || $code >= 300 || $body === '') {
            return ['added' => 0, 'skipped' => 0, 'errors' => [$source_name . ': HTTP ' . $code]];
        }

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body);
        if (!$xml) {
            return ['added' => 0, 'skipped' => 0, 'errors' => [$source_name . ': invalid RSS XML']];
        }

        $items = [];
        if (isset($xml->channel->item)) {
            foreach ($xml->channel->item as $item) {
                $items[] = $item;
            }
        } elseif (isset($xml->entry)) {
            foreach ($xml->entry as $item) {
                $items[] = $item;
            }
        }

        $n = 0;
        foreach ($items as $item) {
            if ($n >= $limit) {
                break;
            }
            $n++;

            $title = self::xml_text($item->title ?? '');
            $link = self::item_link($item);
            if (!self::is_firearms_relevant($title . ' ' . $source_name, 'industry')) {
                $skipped++;
                continue;
            }
            $image = self::extract_item_image($item);
            if ($image === '' && $link !== '') {
                $image = self::og_image_from_url($link);
            }
            if ($image === '' || !self::is_usable_image_url($image)) {
                $skipped++;
                continue;
            }

            $result = self::upsert_visual([
                'kind' => 'industry',
                'source_name' => $source_name,
                'source_url' => $link,
                'title' => $title,
                'remote_url' => $image,
            ]);
            if ($result === 'added') {
                $added++;
            } elseif ($result === 'skipped') {
                $skipped++;
            } else {
                $errors[] = $source_name . ': ' . $result;
            }
        }

        return compact('added', 'skipped', 'errors');
    }

    private static function sync_own_meta_media($limit = 20) {
        $added = 0;
        $skipped = 0;
        $errors = [];

        $token = mgw_social_get_setting('meta_page_token', '');
        $ig_id = mgw_social_get_setting('meta_ig_user_id', '');
        $page_id = mgw_social_get_setting('meta_page_id', '');
        if ($token === '') {
            return ['added' => 0, 'skipped' => 0, 'errors' => []];
        }

        if ($ig_id !== '') {
            $url = add_query_arg([
                'fields' => 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp',
                'limit' => $limit,
                'access_token' => $token,
            ], 'https://graph.facebook.com/v21.0/' . rawurlencode($ig_id) . '/media');
            $data = self::graph_get($url);
            if (!empty($data['error']['message'])) {
                $errors[] = 'IG: ' . $data['error']['message'];
            }
            foreach ((array) ($data['data'] ?? []) as $m) {
                $remote = '';
                if (($m['media_type'] ?? '') === 'VIDEO') {
                    $remote = (string) ($m['thumbnail_url'] ?? '');
                } else {
                    $remote = (string) ($m['media_url'] ?? ($m['thumbnail_url'] ?? ''));
                }
                if ($remote === '') {
                    $skipped++;
                    continue;
                }
                $result = self::upsert_visual([
                    'kind' => 'own_ig',
                    'source_name' => 'Modular Gunworks Instagram',
                    'source_url' => (string) ($m['permalink'] ?? ''),
                    'title' => wp_strip_all_tags((string) ($m['caption'] ?? 'MGW Instagram')),
                    'remote_url' => $remote,
                    'external_id' => 'ig_' . (string) ($m['id'] ?? md5($remote)),
                ]);
                if ($result === 'added') {
                    $added++;
                } elseif ($result === 'skipped') {
                    $skipped++;
                } else {
                    $errors[] = 'IG save: ' . $result;
                }
            }
        }

        if ($page_id !== '') {
            $url = add_query_arg([
                'type' => 'uploaded',
                'fields' => 'id,images,source,name,created_time',
                'limit' => $limit,
                'access_token' => $token,
            ], 'https://graph.facebook.com/v21.0/' . rawurlencode($page_id) . '/photos');
            $data = self::graph_get($url);
            if (!empty($data['error']['message'])) {
                $errors[] = 'FB: ' . $data['error']['message'];
            }
            foreach ((array) ($data['data'] ?? []) as $m) {
                $remote = (string) ($m['source'] ?? '');
                if ($remote === '' && !empty($m['images']) && is_array($m['images'])) {
                    // Prefer largest.
                    usort($m['images'], function ($a, $b) {
                        return ((int) ($b['height'] ?? 0)) <=> ((int) ($a['height'] ?? 0));
                    });
                    $remote = (string) ($m['images'][0]['source'] ?? '');
                }
                if ($remote === '') {
                    $skipped++;
                    continue;
                }
                $result = self::upsert_visual([
                    'kind' => 'own_fb',
                    'source_name' => 'Modular Gunworks Facebook',
                    'source_url' => '',
                    'title' => (string) ($m['name'] ?? 'MGW Facebook'),
                    'remote_url' => $remote,
                    'external_id' => 'fb_' . (string) ($m['id'] ?? md5($remote)),
                ]);
                if ($result === 'added') {
                    $added++;
                } elseif ($result === 'skipped') {
                    $skipped++;
                } else {
                    $errors[] = 'FB save: ' . $result;
                }
            }
        }

        return compact('added', 'skipped', 'errors');
    }

    /**
     * @return string 'added'|'skipped'|error message
     */
    private static function upsert_visual(array $row) {
        global $wpdb;
        $table = self::table();

        $remote = esc_url_raw((string) $row['remote_url']);
        if ($remote === '') {
            return 'skipped';
        }

        $external_id = !empty($row['external_id'])
            ? sanitize_text_field((string) $row['external_id'])
            : substr(hash('sha256', $remote), 0, 40);

        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id, local_url FROM {$table} WHERE external_id = %s LIMIT 1",
            $external_id
        ), ARRAY_A);
        if ($existing && !empty($existing['local_url'])) {
            return 'skipped';
        }

        $local = self::sideload($remote, (string) ($row['title'] ?? 'Industry visual'));
        if (is_wp_error($local)) {
            return $local->get_error_message();
        }

        $now = current_time('mysql');
        $data = [
            'external_id' => $external_id,
            'kind' => sanitize_key((string) ($row['kind'] ?? 'industry')),
            'source_name' => sanitize_text_field((string) ($row['source_name'] ?? '')),
            'source_url' => esc_url_raw((string) ($row['source_url'] ?? '')),
            'title' => sanitize_text_field(substr((string) ($row['title'] ?? ''), 0, 240)),
            'remote_url' => $remote,
            'local_url' => set_url_scheme($local, 'https'),
            'is_active' => 1,
            'synced_at' => $now,
        ];

        if ($existing) {
            $wpdb->update($table, $data, ['id' => (int) $existing['id']]);
        } else {
            $data['created_at'] = $now;
            $wpdb->insert($table, $data);
        }
        return 'added';
    }

    private static function sideload($url, $title) {
        if (!function_exists('media_sideload_image')) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        // media_sideload_image returns HTML <img> by default; request URL.
        $result = media_sideload_image($url, 0, $title, 'src');
        if (is_wp_error($result)) {
            return $result;
        }
        return set_url_scheme((string) $result, 'https');
    }

    private static function graph_get($url) {
        $resp = wp_remote_get($url, ['timeout' => 30]);
        if (is_wp_error($resp)) {
            return ['error' => ['message' => $resp->get_error_message()]];
        }
        $body = json_decode(wp_remote_retrieve_body($resp), true);
        return is_array($body) ? $body : ['error' => ['message' => 'Bad Graph JSON']];
    }

    private static function extract_item_image($item) {
        $ns = $item->getNamespaces(true);

        if (isset($ns['media'])) {
            $media = $item->children($ns['media']);
            if (isset($media->content)) {
                foreach ($media->content as $content) {
                    $attrs = $content->attributes();
                    $url = isset($attrs['url']) ? (string) $attrs['url'] : '';
                    if (self::is_usable_image_url($url)) {
                        return $url;
                    }
                }
            }
            if (isset($media->thumbnail)) {
                $attrs = $media->thumbnail->attributes();
                $url = isset($attrs['url']) ? (string) $attrs['url'] : '';
                if (self::is_usable_image_url($url)) {
                    return $url;
                }
            }
        }

        if (isset($item->enclosure)) {
            $attrs = $item->enclosure->attributes();
            $url = isset($attrs['url']) ? (string) $attrs['url'] : '';
            $type = isset($attrs['type']) ? (string) $attrs['type'] : '';
            if (strpos($type, 'image/') === 0 && self::is_usable_image_url($url)) {
                return $url;
            }
        }

        $html = '';
        if (isset($ns['content']) && isset($item->children($ns['content'])->encoded)) {
            $html = (string) $item->children($ns['content'])->encoded;
        } elseif (isset($item->description)) {
            $html = (string) $item->description;
        }

        if ($html !== '' && preg_match_all('#https?://[^"\'\s>]+\.(?:jpg|jpeg|png|webp)#i', $html, $m)) {
            foreach ($m[0] as $cand) {
                $cand = html_entity_decode($cand, ENT_QUOTES | ENT_HTML5);
                if (self::is_usable_image_url($cand)) {
                    return $cand;
                }
            }
        }

        return '';
    }

    private static function og_image_from_url($page_url) {
        $resp = wp_remote_get($page_url, [
            'timeout' => 20,
            'headers' => [
                'User-Agent' => 'ModularGunworksSocial/1.2 (+https://www.modulargunworks.com)',
            ],
        ]);
        if (is_wp_error($resp)) {
            return '';
        }
        $html = wp_remote_retrieve_body($resp);
        if ($html === '') {
            return '';
        }
        if (preg_match('/property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)
            || preg_match('/content=["\']([^"\']+)["\'][^>]+property=["\']og:image["\']/i', $html, $m)
        ) {
            $url = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
            return self::is_usable_image_url($url) ? $url : '';
        }
        return '';
    }

    private static function is_usable_image_url($url) {
        $url = trim((string) $url);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return false;
        }
        $lower = strtolower($url);
        // Skip logos, emojis, tracking pixels, tiny icons.
        $deny = ['emoji', 'wp-includes', '/icons/', 'gravatar', '1x1', 'pixel', 'logo.svg', 'sprite'];
        foreach ($deny as $bad) {
            if (strpos($lower, $bad) !== false) {
                return false;
            }
        }
        if (preg_match('#\.(svg)(\?|$)#i', $url)) {
            return false;
        }
        // Prefer real photo extensions (allow CDN URLs without extension).
        return true;
    }

    private static function item_link($item) {
        if (isset($item->link)) {
            $link = $item->link;
            if (is_object($link) && isset($link[0]) === false) {
                $attrs = $link->attributes();
                if (isset($attrs['href'])) {
                    return esc_url_raw((string) $attrs['href']);
                }
            }
            $text = self::xml_text($link);
            if ($text !== '') {
                return esc_url_raw($text);
            }
        }
        return '';
    }

    private static function xml_text($node) {
        if (is_object($node)) {
            return trim(wp_strip_all_tags((string) $node));
        }
        return trim(wp_strip_all_tags((string) $node));
    }
}
