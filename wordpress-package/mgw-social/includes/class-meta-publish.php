<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Publish approved queue items to Facebook Page + Instagram via Meta Graph API.
 */
class MGW_Social_Meta_Publish {

    const GRAPH = 'https://graph.facebook.com/v21.0';

    /**
     * Publish due scheduled posts.
     */
    public static function publish_due() {
        global $wpdb;
        $table = MGW_Social_Database::queue_table();
        $now_utc = gmdate('Y-m-d H:i:s');

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE status = 'scheduled' AND scheduled_at <= %s ORDER BY scheduled_at ASC LIMIT 5",
            $now_utc
        ), ARRAY_A);

        $results = [];
        foreach ($rows as $row) {
            $results[] = self::publish_one($row);
        }
        return $results;
    }

    public static function publish_one(array $row) {
        global $wpdb;
        $table = MGW_Social_Database::queue_table();
        $token = mgw_social_get_setting('meta_page_token', '');
        $page_id = mgw_social_get_setting('meta_page_id', '');
        $ig_id = mgw_social_get_setting('meta_ig_user_id', '');

        if ($token === '' || $page_id === '') {
            $wpdb->update($table, [
                'status' => 'failed',
                'error_message' => 'Meta Page ID or access token missing in Social → Settings.',
                'updated_at' => current_time('mysql'),
            ], ['id' => (int) $row['id']]);
            return ['id' => $row['id'], 'ok' => false, 'error' => 'Missing Meta credentials'];
        }

        // Facebook Graph publishing must use a Page access token. Settings often store a User token.
        $fb_token = self::resolve_page_access_token($token, $page_id);
        $ig_token = $token;

        $platforms = array_map('trim', explode(',', (string) $row['platforms']));
        $fb_id = '';
        $ig_id_posted = '';
        $permalink = '';
        $errors = [];

        // Always give the feed something to look at — including industry reshares.
        if (empty($row['image_url'])) {
            $fallback = set_url_scheme(MGW_SOCIAL_URL . 'assets/visuals/brands.jpg', 'https');
            if (!file_exists(MGW_SOCIAL_DIR . 'assets/visuals/brands.jpg')) {
                $fallback = set_url_scheme(MGW_SOCIAL_URL . 'assets/visuals/guns.jpg', 'https');
            }
            $row['image_url'] = $fallback;
            $wpdb->update($table, [
                'image_url' => $row['image_url'],
                'updated_at' => current_time('mysql'),
            ], ['id' => (int) $row['id']]);
        }

        if (in_array('facebook', $platforms, true)) {
            // Prefer photo + readable caption. Never publish a naked facebook.com URL dump.
            $link = trim((string) ($row['source_ref'] ?? ''));
            $is_fb_link = $link !== '' && (bool) preg_match('#^https?://([a-z0-9-]+\.)?facebook\.com/#i', $link);
            $use_article_link = ($row['source'] ?? '') === 'reshare'
                && $link !== ''
                && !$is_fb_link
                && empty($row['image_url']);

            if ($use_article_link) {
                $fb = self::publish_facebook_link($page_id, $fb_token, $row['caption'], $link);
            } else {
                // Strip raw facebook.com URLs from caption if present (legacy drafts).
                $caption = (string) $row['caption'];
                if ($is_fb_link) {
                    $caption = trim(preg_replace('#\n*\s*https?://([a-z0-9-]+\.)?facebook\.com/[^\s]+#i', '', $caption));
                }
                $fb = self::publish_facebook($page_id, $fb_token, $caption, $row['image_url']);
            }
            if (is_wp_error($fb)) {
                $errors[] = 'FB: ' . $fb->get_error_message();
            } else {
                $fb_id = $fb['id'];
                $permalink = $fb['permalink'];
            }
        }

        if (in_array('instagram', $platforms, true)) {
            if ($ig_id === '') {
                $errors[] = 'IG: Instagram Business Account ID not set.';
            } elseif (empty($row['image_url'])) {
                $errors[] = 'IG: Instagram requires an image URL.';
            } else {
                $ig = self::publish_instagram($ig_id, $ig_token, $row['caption'], $row['image_url']);
                if (is_wp_error($ig)) {
                    $errors[] = 'IG: ' . $ig->get_error_message();
                } else {
                    $ig_id_posted = $ig['id'];
                    if ($permalink === '' && !empty($ig['permalink'])) {
                        $permalink = $ig['permalink'];
                    }
                }
            }
        }

        $ok = empty($errors) || $fb_id !== '' || $ig_id_posted !== '';
        $wpdb->update($table, [
            'status' => $ok ? 'published' : 'failed',
            'meta_fb_post_id' => $fb_id,
            'meta_ig_post_id' => $ig_id_posted,
            'permalink' => $permalink,
            'error_message' => implode(' | ', $errors),
            'published_at' => $ok ? current_time('mysql') : null,
            'updated_at' => current_time('mysql'),
        ], ['id' => (int) $row['id']]);

        return [
            'id' => $row['id'],
            'ok' => $ok,
            'error' => implode(' | ', $errors),
            'fb_id' => $fb_id,
            'ig_id' => $ig_id_posted,
        ];
    }

    /**
     * Exchange a User token for the Page token Meta requires for Page publish APIs.
     * Returns the input token unchanged when it is already a Page token (or lookup fails).
     */
    private static function resolve_page_access_token($token, $page_id) {
        $token = (string) $token;
        $page_id = (string) $page_id;
        if ($token === '' || $page_id === '') {
            return $token;
        }

        static $cache = [];
        $cache_key = md5($page_id . '|' . substr($token, 0, 12) . '|' . strlen($token));
        if (isset($cache[$cache_key])) {
            return $cache[$cache_key];
        }

        $url = add_query_arg([
            'fields' => 'id,access_token',
            'limit' => 50,
            'access_token' => $token,
        ], self::GRAPH . '/me/accounts');

        $resp = wp_remote_get($url, ['timeout' => 30]);
        $resolved = $token;
        $matched = false;
        if (!is_wp_error($resp)) {
            $data = json_decode(wp_remote_retrieve_body($resp), true);
            if (!empty($data['data']) && is_array($data['data'])) {
                foreach ($data['data'] as $page) {
                    if ((string) ($page['id'] ?? '') === $page_id && !empty($page['access_token'])) {
                        $resolved = (string) $page['access_token'];
                        $matched = true;
                        break;
                    }
                }
            }
        }

        // #region agent log
        $log_path = WP_CONTENT_DIR . '/uploads/mgw-debug-bd9e96.ndjson';
        @file_put_contents($log_path, wp_json_encode([
            'sessionId' => 'bd9e96',
            'runId' => 'post-fix',
            'hypothesisId' => 'B5',
            'location' => 'class-meta-publish.php:resolve_page_access_token',
            'message' => 'page_token_resolve',
            'data' => [
                'matched' => $matched,
                'changed' => $resolved !== $token,
                'page_token_len' => strlen($resolved),
                'http_error' => is_wp_error($resp) ? $resp->get_error_message() : null,
            ],
            'timestamp' => (int) round(microtime(true) * 1000),
        ]) . "\n", FILE_APPEND | LOCK_EX);
        // #endregion

        $cache[$cache_key] = $resolved;
        return $resolved;
    }

    private static function publish_facebook($page_id, $token, $caption, $image_url) {
        if ($image_url) {
            $url = self::GRAPH . '/' . rawurlencode($page_id) . '/photos';
            $body = [
                'url' => $image_url,
                'caption' => $caption,
                'access_token' => $token,
            ];
        } else {
            $url = self::GRAPH . '/' . rawurlencode($page_id) . '/feed';
            $body = [
                'message' => $caption,
                'access_token' => $token,
            ];
        }

        return self::graph_post($url, $body);
    }

    /**
     * Share a public post URL to the Page feed with MGW commentary.
     * Meta rejects facebook.com URLs as link attachments ("cannot be crawled"),
     * so those are posted as message text with the URL included.
     */
    private static function publish_facebook_link($page_id, $token, $caption, $link) {
        $link = esc_url_raw(trim((string) $link));
        $caption = trim((string) $caption);
        $is_fb = $link !== '' && (bool) preg_match('#^https?://([a-z0-9-]+\.)?facebook\.com/#i', $link);

        $url = self::GRAPH . '/' . rawurlencode($page_id) . '/feed';
        if ($link === '' || $is_fb) {
            $message = $caption;
            if ($link !== '' && strpos($message, $link) === false) {
                $message = rtrim($message) . "\n\n" . $link;
            }
            $body = [
                'message' => $message,
                'access_token' => $token,
            ];
            return self::graph_post($url, $body);
        }

        $body = [
            'message' => $caption,
            'link' => $link,
            'access_token' => $token,
        ];
        $result = self::graph_post($url, $body);
        if (!is_wp_error($result)) {
            return $result;
        }

        // Fallback: some non-FB hosts still reject link preview; post URL in message.
        $message = $caption;
        if (strpos($message, $link) === false) {
            $message = rtrim($message) . "\n\n" . $link;
        }
        return self::graph_post($url, [
            'message' => $message,
            'access_token' => $token,
        ]);
    }

    private static function graph_post($url, $body) {
        $resp = wp_remote_post($url, [
            'timeout' => 60,
            'body' => $body,
        ]);
        if (is_wp_error($resp)) {
            return $resp;
        }
        $code = wp_remote_retrieve_response_code($resp);
        $data = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code < 200 || $code >= 300 || empty($data['id'])) {
            $msg = isset($data['error']['message']) ? $data['error']['message'] : ('HTTP ' . $code);
            return new WP_Error('mgw_fb', $msg);
        }

        $post_id = $data['post_id'] ?? $data['id'];
        $permalink = 'https://www.facebook.com/' . $post_id;
        return ['id' => (string) $data['id'], 'permalink' => $permalink];
    }

    private static function publish_instagram($ig_user_id, $token, $caption, $image_url) {
        // 1) Create media container
        $create = wp_remote_post(self::GRAPH . '/' . rawurlencode($ig_user_id) . '/media', [
            'timeout' => 60,
            'body' => [
                'image_url' => $image_url,
                'caption' => $caption,
                'access_token' => $token,
            ],
        ]);
        if (is_wp_error($create)) {
            return $create;
        }
        $cbody = json_decode(wp_remote_retrieve_body($create), true);
        $ccode = wp_remote_retrieve_response_code($create);
        if ($ccode < 200 || $ccode >= 300 || empty($cbody['id'])) {
            $msg = isset($cbody['error']['message']) ? $cbody['error']['message'] : ('HTTP ' . $ccode);
            return new WP_Error('mgw_ig_create', $msg);
        }

        $creation_id = $cbody['id'];

        // 2) Publish container
        $pub = wp_remote_post(self::GRAPH . '/' . rawurlencode($ig_user_id) . '/media_publish', [
            'timeout' => 60,
            'body' => [
                'creation_id' => $creation_id,
                'access_token' => $token,
            ],
        ]);
        if (is_wp_error($pub)) {
            return $pub;
        }
        $pbody = json_decode(wp_remote_retrieve_body($pub), true);
        $pcode = wp_remote_retrieve_response_code($pub);
        if ($pcode < 200 || $pcode >= 300 || empty($pbody['id'])) {
            $msg = isset($pbody['error']['message']) ? $pbody['error']['message'] : ('HTTP ' . $pcode);
            return new WP_Error('mgw_ig_pub', $msg);
        }

        return ['id' => (string) $pbody['id'], 'permalink' => ''];
    }

    /**
     * Lightweight credential check.
     */
    public static function test_connection() {
        $token = mgw_social_get_setting('meta_page_token', '');
        $page_id = mgw_social_get_setting('meta_page_id', '');
        if ($token === '' || $page_id === '') {
            return new WP_Error('mgw_meta', 'Page ID and token are required.');
        }

        // Prefer the Page token for the check — same one used for FB publish.
        $page_token = self::resolve_page_access_token($token, $page_id);
        $url = add_query_arg([
            'fields' => 'id,name',
            'access_token' => $page_token,
        ], self::GRAPH . '/' . rawurlencode($page_id));
        $resp = wp_remote_get($url, ['timeout' => 30]);
        if (is_wp_error($resp)) {
            return $resp;
        }
        $data = json_decode(wp_remote_retrieve_body($resp), true);
        $code = wp_remote_retrieve_response_code($resp);
        if ($code < 200 || $code >= 300 || empty($data['id'])) {
            $msg = isset($data['error']['message']) ? $data['error']['message'] : ('HTTP ' . $code);
            return new WP_Error('mgw_meta', $msg);
        }
        return $data;
    }
}
