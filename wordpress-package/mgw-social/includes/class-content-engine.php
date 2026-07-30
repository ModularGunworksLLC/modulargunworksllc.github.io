<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Single generation pipeline: intent -> asset -> style -> AI caption -> queue.
 */
class MGW_Social_Content_Engine {

    public static function generate_week($week_start = null) {
        $tz = mgw_social_timezone();
        if ($week_start) {
            $start = DateTime::createFromFormat('Y-m-d', $week_start, $tz);
        } else {
            $start = new DateTime('now', $tz);
            if ((int) $start->format('N') !== 1) {
                $start->modify('next monday');
            }
            $start->setTime(0, 0, 0);
        }
        if (!$start) {
            return ['ok' => false, 'error' => 'Invalid week start date.', 'created' => 0];
        }

        MGW_Social_Style_Bank::seed_defaults_if_empty();
        MGW_Social_Visuals::reset_week();

        $slots = self::build_slots($start);
        $promos = MGW_Social_Lipsey_Sync::get_active_promos(20);
        $planned = [];
        $promo_idx = 0;
        $used_openers = self::recent_openers();

        foreach ($slots as $slot) {
            $promo = null;
            $preferred_image = '';
            if (!empty($slot['prefer_lipsey']) && !empty($promos)) {
                $promo = $promos[$promo_idx % count($promos)];
                $promo_idx++;
                $preferred_image = $promo['image_url'];
            }
            $pick = MGW_Social_Visuals::pick_for_slot($preferred_image, $slot['pillar'], $slot['key']);
            $planned[] = [
                'slot' => $slot,
                'promo' => $promo,
                'pick' => $pick,
            ];
        }

        $provider = mgw_social_get_setting('ai_provider', 'auto');
        $posts = [];
        $warning = '';

        if (in_array($provider, ['templates', 'free'], true)) {
            foreach ($planned as $row) {
                $posts[] = self::fallback_post($row);
            }
            $warning = 'Generated with template captions (set AI provider to auto/openai/gemini for better voice).';
        } else {
            $ai = self::call_ai_week($planned, $used_openers, $provider);
            if (is_wp_error($ai)) {
                foreach ($planned as $row) {
                    $posts[] = self::fallback_post($row);
                }
                $warning = $ai->get_error_message() . ' Used template captions instead.';
            } else {
                $posts = self::merge_ai_captions($ai['content'], $planned, $used_openers);
                if (empty($posts)) {
                    foreach ($planned as $row) {
                        $posts[] = self::fallback_post($row);
                    }
                    $warning = 'AI returned empty captions; used templates.';
                } else {
                    $warning = 'Generated with ' . $ai['provider'] . '.';
                }
            }
        }

        // Mix in up to 2 approved-ready repost candidates as extra drafts if available.
        $reposts = MGW_Social_Repost_Discover::queue_top_candidates(2, $start);
        foreach ($reposts as $rp) {
            $posts[] = $rp;
        }

        $created = self::insert_drafts($posts);
        self::remember_openers($posts);
        return ['ok' => true, 'created' => $created, 'error' => '', 'warning' => $warning];
    }

    private static function build_slots(DateTime $week_start) {
        $plan = [
            ['offset' => 0, 'hour' => 12, 'pillar' => 'education', 'prefer_lipsey' => false],
            ['offset' => 0, 'hour' => 19, 'pillar' => 'soft_catalog', 'prefer_lipsey' => false],
            ['offset' => 1, 'hour' => 12, 'pillar' => 'lipsey_promo', 'prefer_lipsey' => true],
            ['offset' => 1, 'hour' => 19, 'pillar' => 'education', 'prefer_lipsey' => false],
            ['offset' => 2, 'hour' => 12, 'pillar' => 'store_service', 'prefer_lipsey' => false],
            ['offset' => 2, 'hour' => 19, 'pillar' => 'soft_catalog', 'prefer_lipsey' => false],
            ['offset' => 3, 'hour' => 12, 'pillar' => 'lipsey_promo', 'prefer_lipsey' => true],
            ['offset' => 3, 'hour' => 19, 'pillar' => 'brand', 'prefer_lipsey' => false],
            ['offset' => 4, 'hour' => 12, 'pillar' => 'store_service', 'prefer_lipsey' => false],
            ['offset' => 4, 'hour' => 19, 'pillar' => 'community', 'prefer_lipsey' => false],
            ['offset' => 5, 'hour' => 12, 'pillar' => 'soft_catalog', 'prefer_lipsey' => false],
            ['offset' => 6, 'hour' => 12, 'pillar' => 'community', 'prefer_lipsey' => false],
        ];
        $slots = [];
        foreach ($plan as $i => $row) {
            $dt = clone $week_start;
            $dt->modify('+' . $row['offset'] . ' days');
            $dt->setTime($row['hour'], 0, 0);
            $slots[] = [
                'key' => 'slot_' . $i,
                'datetime' => $dt,
                'pillar' => $row['pillar'],
                'prefer_lipsey' => $row['prefer_lipsey'],
            ];
        }
        return $slots;
    }

    private static function call_ai_week(array $planned, array $used_openers, $provider = 'auto') {
        $brief = self::build_brief($planned, $used_openers);
        $chain = self::provider_chain($provider);
        $errors = [];
        foreach ($chain as $name) {
            if ($name === 'openai') {
                $res = self::call_openai($brief);
            } elseif ($name === 'gemini') {
                $res = self::call_gemini($brief);
            } elseif ($name === 'anthropic') {
                $res = self::call_anthropic($brief);
            } else {
                continue;
            }
            if (is_wp_error($res)) {
                $errors[] = strtoupper($name) . ': ' . $res->get_error_message();
                // #region agent log
                $log_path = WP_CONTENT_DIR . '/uploads/mgw-debug-bd9e96.ndjson';
                @file_put_contents($log_path, wp_json_encode([
                    'sessionId' => 'bd9e96',
                    'runId' => 'ai-quality',
                    'hypothesisId' => 'C4',
                    'location' => 'class-content-engine.php:call_ai_week',
                    'message' => 'provider_failed',
                    'data' => ['provider' => $name, 'error' => $res->get_error_message()],
                    'timestamp' => (int) round(microtime(true) * 1000),
                ]) . "\n", FILE_APPEND | LOCK_EX);
                // #endregion
                continue;
            }
            // #region agent log
            $log_path = WP_CONTENT_DIR . '/uploads/mgw-debug-bd9e96.ndjson';
            @file_put_contents($log_path, wp_json_encode([
                'sessionId' => 'bd9e96',
                'runId' => 'ai-quality',
                'hypothesisId' => 'C5',
                'location' => 'class-content-engine.php:call_ai_week',
                'message' => 'provider_ok',
                'data' => ['provider' => $name, 'content_len' => strlen((string) $res)],
                'timestamp' => (int) round(microtime(true) * 1000),
            ]) . "\n", FILE_APPEND | LOCK_EX);
            // #endregion
            return ['provider' => $name, 'content' => $res];
        }
        $msg = empty($errors) ? 'No AI providers configured.' : implode(' | ', $errors);
        return new WP_Error('mgw_ai_all_failed', $msg);
    }

    private static function provider_chain($provider) {
        $provider = sanitize_key((string) $provider);
        if ($provider === 'openai') {
            return ['openai', 'gemini', 'anthropic'];
        }
        if ($provider === 'gemini') {
            return ['gemini', 'openai', 'anthropic'];
        }
        if ($provider === 'anthropic') {
            return ['anthropic', 'gemini', 'openai'];
        }
        // auto / default — Gemini first (OpenAI often hits quota; Flash Lite was a fallback path).
        return ['gemini', 'openai', 'anthropic'];
    }

    private static function build_brief(array $planned, array $used_openers) {
        $voice = MGW_Social_Style_Bank::get_voice_card();
        $slot_lines = [];
        foreach ($planned as $row) {
            $slot = $row['slot'];
            $pick = $row['pick'];
            $promo = $row['promo'];
            $examples = MGW_Social_Style_Bank::get_examples_for_prompt($slot['pillar'], 3);
            $ex_txt = [];
            foreach ($examples as $ex) {
                $ex_txt[] = substr(preg_replace('/\s+/', ' ', (string) $ex['body']), 0, 180);
            }
            $asset = $pick['title'] !== '' ? $pick['title'] : ($promo['title'] ?? 'catalog item');
            $slot_lines[] = sprintf(
                "%s | CT=%s | pillar=%s | asset=%s | topic=%s | kind=%s | promo=%s | style_samples=%s",
                $slot['key'],
                $slot['datetime']->format('D H:i'),
                $slot['pillar'],
                $asset,
                $pick['topic'] ?? '',
                $pick['kind'] ?? '',
                $promo ? (($promo['manufacturer'] ?? '') . ' / ' . ($promo['title'] ?? '')) : 'none',
                implode(' || ', $ex_txt)
            );
        }
        return "Write Facebook/Instagram captions for Modular Gunworks LLC (Huntsville, AL FFL).\n"
            . $voice . "\n\n"
            . "QUALITY RULES:\n"
            . "- Match the Example tones above (shop-owner voice), not press releases or catalog blurbs.\n"
            . "- 2–4 short lines. One concrete hook + soft CTA. No hashtag spam (max 2).\n"
            . "- Do NOT start every post with 'Looking for…' / 'Need spare…' / 'There's something about…'.\n"
            . "- Do NOT write generic accessory filler. If the asset is dull, lean FFL/local/education/humor from the pillar.\n"
            . "- Never invent stock, price, or rebate amounts; for promos say to message for eligibility.\n"
            . "Do NOT reuse these openers: " . implode(' | ', array_slice($used_openers, 0, 20)) . "\n"
            . "Each caption must be about THAT slot's asset/promo only. Vary hook_type across the week.\n"
            . "Return ONLY JSON: {\"posts\":[{\"slot_key\":\"slot_0\",\"caption\":\"...\",\"hook_type\":\"local|promo|education|humor|ffl|brand\"}]}\n"
            . "One object per slot_key.\n\nSLOTS:\n" . implode("\n", $slot_lines);
    }

    private static function call_openai($brief) {
        $key = mgw_social_get_setting('openai_api_key', '');
        if ($key === '') {
            return new WP_Error('mgw_ai_key', 'OpenAI key missing.');
        }
        $resp = wp_remote_post('https://api.openai.com/v1/chat/completions', [
            'timeout' => 120,
            'headers' => [
                'Authorization' => 'Bearer ' . $key,
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode([
                'model' => mgw_social_get_setting('openai_model', 'gpt-4o-mini'),
                'temperature' => 0.85,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => 'You are a social copywriter for a local firearms retailer. Output JSON only.'],
                    ['role' => 'user', 'content' => $brief],
                ],
            ]),
        ]);
        if (is_wp_error($resp)) {
            return $resp;
        }
        $code = wp_remote_retrieve_response_code($resp);
        $body = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code < 200 || $code >= 300) {
            $msg = isset($body['error']['message']) ? $body['error']['message'] : ('HTTP ' . $code);
            return new WP_Error('mgw_openai', $msg);
        }
        if (empty($body['choices'][0]['message']['content'])) {
            return new WP_Error('mgw_openai', 'Empty OpenAI response.');
        }
        return $body['choices'][0]['message']['content'];
    }

    private static function call_gemini($brief) {
        $key = mgw_social_get_setting('gemini_api_key', '');
        if ($key === '') {
            return new WP_Error('mgw_ai_key', 'Gemini key missing.');
        }
        $model = mgw_social_get_setting('gemini_model', 'gemini-flash-lite-latest');
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($key);
        $resp = wp_remote_post($url, [
            'timeout' => 120,
            'headers' => ['Content-Type' => 'application/json'],
            'body' => wp_json_encode([
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => [
                            ['text' => "You are a social copywriter for a local firearms retailer. Output JSON only.\n\n" . $brief],
                        ],
                    ],
                ],
                'generationConfig' => [
                    'temperature' => 0.85,
                    'responseMimeType' => 'application/json',
                ],
            ]),
        ]);
        if (is_wp_error($resp)) {
            return $resp;
        }
        $code = wp_remote_retrieve_response_code($resp);
        $body = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code < 200 || $code >= 300) {
            $msg = isset($body['error']['message']) ? $body['error']['message'] : ('HTTP ' . $code);
            return new WP_Error('mgw_gemini', $msg);
        }
        $text = '';
        if (!empty($body['candidates'][0]['content']['parts'])) {
            foreach ($body['candidates'][0]['content']['parts'] as $part) {
                if (!empty($part['text'])) {
                    $text .= $part['text'];
                }
            }
        }
        $text = trim($text);
        if ($text === '') {
            return new WP_Error('mgw_gemini', 'Empty Gemini response.');
        }
        return $text;
    }

    private static function call_anthropic($brief) {
        $key = mgw_social_get_setting('anthropic_api_key', '');
        if ($key === '') {
            return new WP_Error('mgw_ai_key', 'Anthropic key missing.');
        }
        $resp = wp_remote_post('https://api.anthropic.com/v1/messages', [
            'timeout' => 120,
            'headers' => [
                'x-api-key' => $key,
                'anthropic-version' => '2023-06-01',
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode([
                'model' => mgw_social_get_setting('anthropic_model', 'claude-sonnet-4-20250514'),
                'max_tokens' => 4000,
                'messages' => [
                    ['role' => 'user', 'content' => "You are a social copywriter for a local firearms retailer. Output JSON only.\n\n" . $brief],
                ],
            ]),
        ]);
        if (is_wp_error($resp)) {
            return $resp;
        }
        $code = wp_remote_retrieve_response_code($resp);
        $body = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code < 200 || $code >= 300) {
            $msg = isset($body['error']['message']) ? $body['error']['message'] : ('HTTP ' . $code);
            return new WP_Error('mgw_anthropic', $msg);
        }
        if (empty($body['content'][0]['text'])) {
            return new WP_Error('mgw_anthropic', 'Empty Anthropic response.');
        }
        return $body['content'][0]['text'];
    }

    private static function merge_ai_captions($raw, array $planned, array $used_openers) {
        $raw = trim((string) $raw);
        if (preg_match('/\{.*\}/s', $raw, $m)) $raw = $m[0];
        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['posts'])) return [];

        $by_key = [];
        foreach ($planned as $row) {
            $by_key[$row['slot']['key']] = $row;
        }
        $seen = [];
        $out = [];
        foreach ($data['posts'] as $p) {
            $key = $p['slot_key'] ?? '';
            if ($key === '' || empty($by_key[$key])) continue;
            $caption = trim(wp_strip_all_tags((string) ($p['caption'] ?? '')));
            if ($caption === '') continue;
            $opener = self::opener_hash($caption);
            if (isset($seen[$opener]) || in_array($opener, $used_openers, true)) {
                // keep but note; still allow if unique within week fails lightly
            }
            $seen[$opener] = true;
            $row = $by_key[$key];
            $promo = $row['promo'];
            $out[] = [
                'source' => $promo ? 'lipsey' : 'ai',
                'source_ref' => $promo ? (string) $promo['external_id'] : '',
                'caption' => $caption,
                'image_url' => $row['pick']['url'],
                'platforms' => 'facebook,instagram',
                'scheduled_at' => self::to_utc_mysql($row['slot']['datetime']),
            ];
        }
        return $out;
    }

    private static function fallback_post(array $row) {
        $slot = $row['slot'];
        $pick = $row['pick'];
        $promo = $row['promo'];
        if ($promo) {
            $end = !empty($promo['end_date']) ? date_i18n('M j, Y', strtotime($promo['end_date'])) : 'soon';
            $caption = sprintf(
                "Manufacturer consumer promo via Modular Gunworks:\n\n%s — %s\nEnds %s.\n\nMessage us for details/eligibility. Huntsville, AL.\n#ConsumerPromo #ModularGunworks #HuntsvilleAL",
                $promo['manufacturer'] ?: 'Manufacturer',
                $promo['title'],
                $end
            );
            return [
                'source' => 'lipsey',
                'source_ref' => (string) $promo['external_id'],
                'caption' => $caption,
                'image_url' => $pick['url'],
                'platforms' => 'facebook,instagram',
                'scheduled_at' => self::to_utc_mysql($slot['datetime']),
            ];
        }
        $title = trim((string) ($pick['title'] ?? ''));
        $short = $title !== '' ? (strlen($title) > 110 ? rtrim(substr($title, 0, 107)) . '…' : $title) : 'this week’s gear';
        $pillar = $slot['pillar'];
        if ($pillar === 'store_service') {
            $caption = "Buying online and need an FFL transfer in North Alabama?\n\nWhether it’s something like {$short} or another model — licensed FFL in Huntsville. Message us or call/text.\n#FFLTransfer #HuntsvilleAL #ModularGunworks";
        } elseif ($pillar === 'education') {
            $caption = "Setup tip from Modular Gunworks:\n\nLooking at {$short}. If you need a mount check, bore sight, or straight answer in Huntsville — message us.\n#ModularGunworks #HuntsvilleAL";
        } elseif ($pillar === 'community') {
            $caption = "Huntsville / Madison / North Alabama — better discounts, straight answers.\n\nFeatured look: {$short}\n\nMessage us, shop the site, or call/text.\n#HuntsvilleAL #ModularGunworks";
        } else {
            $caption = "Same quality gear — without the big-box markup.\n\n{$short}\n\nMessage Modular Gunworks or shop the site. Huntsville, AL.\n#ModularGunworks #HuntsvilleAL";
        }
        return [
            'source' => 'ai',
            'source_ref' => '',
            'caption' => $caption,
            'image_url' => $pick['url'],
            'platforms' => 'facebook,instagram',
            'scheduled_at' => self::to_utc_mysql($slot['datetime']),
        ];
    }

    private static function to_utc_mysql(DateTime $local) {
        $utc = clone $local;
        $utc->setTimezone(new DateTimeZone('UTC'));
        return $utc->format('Y-m-d H:i:s');
    }

    private static function opener_hash($caption) {
        $line = strtok((string) $caption, "\n");
        return substr(hash('sha256', strtolower(trim($line))), 0, 16);
    }

    private static function recent_openers() {
        $list = get_option('mgw_social_recent_openers', []);
        return is_array($list) ? $list : [];
    }

    private static function remember_openers(array $posts) {
        $list = self::recent_openers();
        foreach ($posts as $p) {
            $list[] = self::opener_hash($p['caption'] ?? '');
        }
        $list = array_values(array_unique(array_filter($list)));
        update_option('mgw_social_recent_openers', array_slice($list, -40), false);
    }

    private static function insert_drafts(array $posts) {
        global $wpdb;
        $table = MGW_Social_Database::queue_table();
        $now = current_time('mysql');
        $created = 0;
        foreach ($posts as $p) {
            $platforms = isset($p['platforms']) ? $p['platforms'] : 'facebook,instagram';
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$table} WHERE scheduled_at = %s AND status IN ('draft','scheduled') LIMIT 1",
                $p['scheduled_at']
            ));
            $data = [
                'source' => $p['source'],
                'source_ref' => $p['source_ref'],
                'caption' => $p['caption'],
                'image_url' => $p['image_url'],
                'platforms' => $platforms,
                'status' => 'draft',
                'updated_at' => $now,
                'error_message' => '',
            ];
            if ($exists) {
                $wpdb->update($table, $data, ['id' => (int) $exists]);
            } else {
                $data['scheduled_at'] = $p['scheduled_at'];
                $data['created_at'] = $now;
                $wpdb->insert($table, $data);
            }
            $created++;
        }
        return $created;
    }
}
