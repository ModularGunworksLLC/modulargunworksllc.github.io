<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Sync active consumer promotions from Lipsey's public site/CMS.
 */
class MGW_Social_Lipsey_Sync {

    const CMS_BASE = 'https://lipseycms.lipseyscloud.com';
    const SITE_JS = 'https://www.lipseys.com/assets/index-CGFx7h_j.js';

    /**
     * Run a full sync. Returns array with counts / errors.
     */
    public static function sync() {
        $token = self::resolve_api_token();
        if (is_wp_error($token)) {
            return [
                'ok' => false,
                'error' => $token->get_error_message(),
                'upserted' => 0,
            ];
        }

        $promos = self::fetch_consumer_promotions($token);
        if (is_wp_error($promos)) {
            return [
                'ok' => false,
                'error' => $promos->get_error_message(),
                'upserted' => 0,
            ];
        }

        $upserted = self::upsert_promos($promos);
        update_option('mgw_social_lipsey_last_sync', current_time('mysql'));

        return [
            'ok' => true,
            'upserted' => $upserted,
            'fetched' => count($promos),
            'error' => '',
        ];
    }

    /**
     * Discover public Strapi token from Lipsey frontend, or use settings override.
     */
    public static function resolve_api_token() {
        $override = mgw_social_get_setting('lipsey_cms_token', '');
        if ($override !== '') {
            return $override;
        }

        $cached = get_transient('mgw_social_lipsey_token');
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        // Discover current main bundle URL from the public page, then extract strapiKey.
        $page = wp_remote_get('https://www.lipseys.com/consumerpromotions', [
            'timeout' => 30,
            'user-agent' => 'ModularGunworks-SocialBot/1.0',
        ]);
        if (is_wp_error($page)) {
            return $page;
        }

        $html = wp_remote_retrieve_body($page);
        $js_url = self::SITE_JS;
        if (preg_match('#src="(/assets/index-[^"]+\.js)"#', $html, $m)) {
            $js_url = 'https://www.lipseys.com' . $m[1];
        }

        $js_resp = wp_remote_get($js_url, [
            'timeout' => 45,
            'user-agent' => 'ModularGunworks-SocialBot/1.0',
        ]);
        if (is_wp_error($js_resp)) {
            return $js_resp;
        }

        $js = wp_remote_retrieve_body($js_resp);
        if (!preg_match('/strapiKey\s*=\s*"([a-f0-9]+)"/', $js, $km)) {
            return new WP_Error('mgw_lipsey_token', 'Could not discover Lipsey CMS token from public site. Set a token override in Social → Settings.');
        }

        $token = $km[1];
        set_transient('mgw_social_lipsey_token', $token, DAY_IN_SECONDS);
        return $token;
    }

    /**
     * @param string $token
     * @return array|WP_Error
     */
    public static function fetch_consumer_promotions($token) {
        $now = gmdate('Y-m-d\TH:i:s.000\Z');
        $query = [
            'filters[PromotionType][$eq]' => 'Consumer',
            'filters[StartDate][$lte]' => $now,
            'filters[EndDate][$gt]' => $now,
            'populate[0]' => 'Manufacturer',
            'populate[1]' => 'Image',
            'populate[2]' => 'Documents.Document',
            'populate[3]' => 'ItemList',
            'sort[0]' => 'Manufacturer.Name:asc',
            'sort[1]' => 'Title:asc',
            'pagination[pageSize]' => 100,
        ];

        $url = add_query_arg($query, self::CMS_BASE . '/api/promotions');
        $resp = wp_remote_get($url, [
            'timeout' => 45,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Accept' => 'application/json',
            ],
            'user-agent' => 'ModularGunworks-SocialBot/1.0',
        ]);

        if (is_wp_error($resp)) {
            return $resp;
        }

        $code = wp_remote_retrieve_response_code($resp);
        $body = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code < 200 || $code >= 300 || !is_array($body)) {
            return new WP_Error('mgw_lipsey_api', 'Lipsey CMS returned HTTP ' . $code);
        }

        $rows = isset($body['data']) && is_array($body['data']) ? $body['data'] : [];
        $normalized = [];
        foreach ($rows as $row) {
            $n = self::normalize_promo($row);
            if ($n) {
                $normalized[] = $n;
            }
        }
        return $normalized;
    }

    /**
     * Normalize Strapi v4/v5 document shapes.
     */
    private static function normalize_promo($row) {
        if (!is_array($row)) {
            return null;
        }

        // Strapi v5 often flattens attributes onto the document.
        $attrs = isset($row['attributes']) && is_array($row['attributes']) ? $row['attributes'] : $row;

        $external_id = '';
        if (!empty($row['documentId'])) {
            $external_id = (string) $row['documentId'];
        } elseif (!empty($row['id'])) {
            $external_id = (string) $row['id'];
        } elseif (!empty($attrs['documentId'])) {
            $external_id = (string) $attrs['documentId'];
        }

        $title = isset($attrs['Title']) ? (string) $attrs['Title'] : (isset($attrs['title']) ? (string) $attrs['title'] : '');
        if ($title === '' || $external_id === '') {
            return null;
        }

        $manufacturer = self::nested_name($attrs, 'Manufacturer');
        $image_url = self::nested_media_url($attrs, 'Image');
        $docs = self::nested_documents($attrs);

        $start = isset($attrs['StartDate']) ? $attrs['StartDate'] : (isset($attrs['startDate']) ? $attrs['startDate'] : null);
        $end = isset($attrs['EndDate']) ? $attrs['EndDate'] : (isset($attrs['endDate']) ? $attrs['endDate'] : null);

        $summary = '';
        foreach (['Description', 'description', 'Summary', 'summary', 'Details', 'details'] as $k) {
            if (!empty($attrs[$k]) && is_string($attrs[$k])) {
                $summary = wp_strip_all_tags($attrs[$k]);
                break;
            }
        }

        return [
            'external_id' => $external_id,
            'title' => $title,
            'manufacturer' => $manufacturer,
            'start_date' => self::to_mysql_datetime($start),
            'end_date' => self::to_mysql_datetime($end),
            'image_url' => $image_url,
            'document_urls' => wp_json_encode($docs),
            'summary' => $summary,
            'raw_json' => wp_json_encode($row),
            'content_hash' => hash('sha256', $external_id . '|' . $title . '|' . $end),
        ];
    }

    private static function nested_name($attrs, $key) {
        if (empty($attrs[$key])) {
            return '';
        }
        $node = $attrs[$key];
        if (isset($node['data']['attributes']['Name'])) {
            return (string) $node['data']['attributes']['Name'];
        }
        if (isset($node['data']['attributes']['name'])) {
            return (string) $node['data']['attributes']['name'];
        }
        if (isset($node['Name'])) {
            return (string) $node['Name'];
        }
        if (isset($node['name'])) {
            return (string) $node['name'];
        }
        return '';
    }

    private static function nested_media_url($attrs, $key) {
        if (empty($attrs[$key])) {
            return '';
        }
        $node = $attrs[$key];
        $candidates = [];
        if (isset($node['data']['attributes']['url'])) {
            $candidates[] = $node['data']['attributes']['url'];
        }
        if (isset($node['url'])) {
            $candidates[] = $node['url'];
        }
        if (isset($node['data']['attributes']['formats']['medium']['url'])) {
            $candidates[] = $node['data']['attributes']['formats']['medium']['url'];
        }
        foreach ($candidates as $url) {
            if (!is_string($url) || $url === '') {
                continue;
            }
            if (strpos($url, 'http') === 0) {
                return $url;
            }
            return rtrim(self::CMS_BASE, '/') . $url;
        }
        return '';
    }

    private static function nested_documents($attrs) {
        $docs = [];
        if (empty($attrs['Documents'])) {
            return $docs;
        }
        $list = $attrs['Documents'];
        if (isset($list['data']) && is_array($list['data'])) {
            $list = $list['data'];
        }
        if (!is_array($list)) {
            return $docs;
        }
        foreach ($list as $item) {
            $url = '';
            if (isset($item['Document']['url'])) {
                $url = $item['Document']['url'];
            } elseif (isset($item['attributes']['Document']['data']['attributes']['url'])) {
                $url = $item['attributes']['Document']['data']['attributes']['url'];
            } elseif (isset($item['url'])) {
                $url = $item['url'];
            }
            if ($url && strpos($url, 'http') !== 0) {
                $url = rtrim(self::CMS_BASE, '/') . $url;
            }
            if ($url) {
                $docs[] = $url;
            }
        }
        return $docs;
    }

    private static function to_mysql_datetime($value) {
        if (!$value) {
            return null;
        }
        $ts = strtotime((string) $value);
        if (!$ts) {
            return null;
        }
        return gmdate('Y-m-d H:i:s', $ts);
    }

    /**
     * @param array $promos
     */
    public static function upsert_promos(array $promos) {
        global $wpdb;
        $table = MGW_Social_Database::promos_table();
        $seen = [];
        $count = 0;
        $now = current_time('mysql');

        foreach ($promos as $p) {
            $seen[] = $p['external_id'];
            $existing = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$table} WHERE external_id = %s",
                $p['external_id']
            ));

            $data = [
                'external_id' => $p['external_id'],
                'title' => $p['title'],
                'manufacturer' => $p['manufacturer'],
                'start_date' => $p['start_date'],
                'end_date' => $p['end_date'],
                'image_url' => $p['image_url'],
                'document_urls' => $p['document_urls'],
                'summary' => $p['summary'],
                'raw_json' => $p['raw_json'],
                'content_hash' => $p['content_hash'],
                'is_active' => 1,
                'synced_at' => $now,
            ];

            if ($existing) {
                $wpdb->update($table, $data, ['id' => (int) $existing]);
            } else {
                $wpdb->insert($table, $data);
            }
            $count++;
        }

        // Mark missing promos inactive.
        if (!empty($seen)) {
            $placeholders = implode(',', array_fill(0, count($seen), '%s'));
            $wpdb->query($wpdb->prepare(
                "UPDATE {$table} SET is_active = 0 WHERE external_id NOT IN ({$placeholders})",
                ...$seen
            ));
        } else {
            $wpdb->query("UPDATE {$table} SET is_active = 0");
        }

        return $count;
    }

    public static function get_active_promos($limit = 50) {
        global $wpdb;
        $table = MGW_Social_Database::promos_table();
        $limit = absint($limit);
        return $wpdb->get_results(
            "SELECT * FROM {$table} WHERE is_active = 1 ORDER BY manufacturer ASC, title ASC LIMIT {$limit}",
            ARRAY_A
        );
    }
}
