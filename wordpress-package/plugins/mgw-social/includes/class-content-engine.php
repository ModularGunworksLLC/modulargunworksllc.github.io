<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Single generation pipeline: intent -> asset -> style -> AI caption -> queue.
 */
class MGW_Social_Content_Engine {

    /**
     * Back-compat: generate the next empty week.
     */
    public static function generate_week($week_start = null) {
        if ($week_start) {
            return self::generate_for_week($week_start, 'create');
        }
        return self::generate_next_week();
    }

    /**
     * Create drafts for the next Monday–Sunday window that has no draft/scheduled posts.
     */
    public static function generate_next_week() {
        $start = self::find_next_empty_week();
        if (!$start) {
            return [
                'ok' => false,
                'error' => 'Could not find an empty week to generate (checked 12 weeks ahead).',
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
                'week_start' => '',
                'warning' => '',
            ];
        }
        return self::generate_for_week($start->format('Y-m-d'), 'create');
    }

    /**
     * Replace only draft posts for the given week. Leaves scheduled/published/failed alone.
     */
    public static function regenerate_week_drafts($week_start) {
        $monday = self::parse_week_start($week_start);
        if (!$monday) {
            return [
                'ok' => false,
                'error' => 'Invalid week start date.',
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
                'week_start' => '',
                'warning' => '',
            ];
        }
        self::delete_week_drafts($monday);
        return self::generate_for_week($monday->format('Y-m-d'), 'regenerate');
    }

    /**
     * Replace unlocked drafts for one calendar day only (A/B). Leaves locked + scheduled.
     *
     * @param string $day_ymd Y-m-d America/Chicago
     */
    public static function regenerate_day($day_ymd) {
        $day_ymd = sanitize_text_field((string) $day_ymd);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day_ymd)) {
            return [
                'ok' => false,
                'error' => 'Invalid day.',
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
                'week_start' => '',
                'day' => '',
                'warning' => '',
            ];
        }
        $monday = self::parse_week_start($day_ymd);
        if (!$monday) {
            return [
                'ok' => false,
                'error' => 'Invalid day.',
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
                'week_start' => '',
                'day' => $day_ymd,
                'warning' => '',
            ];
        }

        MGW_Social_Queue::delete_unlocked_drafts_for_day($day_ymd);

        $slots = array_values(array_filter(
            self::build_slots($monday),
            static function ($slot) use ($day_ymd) {
                return ($slot['pair_day'] ?? '') === $day_ymd;
            }
        ));
        if (empty($slots)) {
            $slots = self::adhoc_day_slots($day_ymd);
        }

        $result = self::generate_from_slots($slots, 'regenerate');
        $result['week_start'] = $monday->format('Y-m-d');
        $result['day'] = $day_ymd;
        return $result;
    }

    /**
     * Core generator for a specific Monday week start.
     *
     * @param string $week_start Y-m-d Monday in America/Chicago
     * @param string $mode create|regenerate
     */
    public static function generate_for_week($week_start, $mode = 'create') {
        $start = self::parse_week_start($week_start);
        if (!$start) {
            return [
                'ok' => false,
                'error' => 'Invalid week start date.',
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
                'week_start' => '',
                'warning' => '',
            ];
        }

        if ($mode === 'create' && self::week_has_active_posts($start)) {
            return [
                'ok' => false,
                'error' => sprintf(
                    'Week of %s already has draft or scheduled posts. Use “Regenerate this week’s drafts” or navigate to an empty week.',
                    $start->format('M j, Y')
                ),
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
                'week_start' => $start->format('Y-m-d'),
                'warning' => '',
            ];
        }

        $slots = self::build_slots($start);
        $result = self::generate_from_slots($slots, $mode);
        $result['week_start'] = $start->format('Y-m-d');
        return $result;
    }

    /**
     * Shared pipeline: slots → planned assets → captions → insert.
     *
     * @param array[] $slots
     * @param string  $mode create|regenerate
     */
    private static function generate_from_slots(array $slots, $mode = 'create') {
        MGW_Social_Style_Bank::seed_defaults_if_empty();
        MGW_Social_Visuals::reset_week();

        $promos = MGW_Social_Lipsey_Sync::get_active_promos(20);
        $planned = [];
        $promo_idx = 0;
        $repost_posts = [];

        foreach ($slots as $slot) {
            if (!empty($slot['prefer_repost'])) {
                $rp = self::build_repost_slot($slot);
                if ($rp) {
                    $repost_posts[] = $rp;
                    continue;
                }
                $slot['pillar'] = 'soft_catalog';
                $slot['style'] = 'owner_take';
                $slot['prefer_lipsey'] = false;
            }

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

        $materialized = self::materialize_planned($planned);
        $posts = $materialized['posts'];
        foreach ($repost_posts as $rp) {
            $posts[] = $rp;
        }

        $counts = self::insert_drafts($posts, $mode);
        self::remember_openers($posts);

        return [
            'ok' => true,
            'created' => $counts['created'],
            'updated' => $counts['updated'],
            'skipped' => $counts['skipped'],
            'week_start' => '',
            'error' => '',
            'warning' => $materialized['warning'],
        ];
    }

    /**
     * Turn planned slots into queue-ready post arrays (AI or templates).
     * Used by week/day generation and the one-off Composer.
     *
     * @param array[] $planned
     * @return array{posts:array,warning:string}
     */
    public static function materialize_planned(array $planned) {
        $used_openers = self::recent_openers();
        $provider = mgw_social_get_setting('ai_provider', 'auto');
        $posts = [];
        $warning = '';

        if (empty($planned)) {
            return ['posts' => [], 'warning' => ''];
        }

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
                if (empty($posts) && !empty($planned)) {
                    foreach ($planned as $row) {
                        $posts[] = self::fallback_post($row);
                    }
                    $warning = 'AI returned empty captions; used templates.';
                } else {
                    $warning = 'Generated with ' . $ai['provider'] . '.';
                }
            }
        }

        return ['posts' => $posts, 'warning' => $warning];
    }

    /**
     * Default A/B slots when regenerating a day that is not in the weekly plan.
     */
    private static function adhoc_day_slots($day_ymd) {
        $tz = mgw_social_timezone();
        $base = DateTime::createFromFormat('Y-m-d', $day_ymd, $tz);
        if (!$base) {
            return [];
        }
        $configs = [
            'A' => ['minute' => 0, 'pillar' => 'soft_catalog', 'style' => 'product_spotlight'],
            'B' => ['minute' => 5, 'pillar' => 'community', 'style' => 'local_chat'],
        ];
        $slots = [];
        $i = 0;
        foreach ($configs as $opt => $cfg) {
            $dt = clone $base;
            $dt->setTime(12, $cfg['minute'], 0);
            $slots[] = [
                'key' => 'day_' . $day_ymd . '_' . $i,
                'datetime' => $dt,
                'pillar' => $cfg['pillar'],
                'style' => $cfg['style'],
                'option' => $opt,
                'pair_day' => $day_ymd,
                'prefer_lipsey' => false,
                'prefer_repost' => false,
            ];
            $i++;
        }
        return $slots;
    }

    public static function parse_week_start($week_start) {
        $tz = mgw_social_timezone();
        if ($week_start instanceof DateTime) {
            $start = clone $week_start;
            $start->setTimezone($tz);
        } else {
            $start = DateTime::createFromFormat('Y-m-d', (string) $week_start, $tz);
        }
        if (!$start) {
            return null;
        }
        $start->setTime(0, 0, 0);
        // Normalize to Monday.
        $n = (int) $start->format('N');
        if ($n !== 1) {
            $start->modify('-' . ($n - 1) . ' days');
        }
        return $start;
    }

    public static function current_week_monday() {
        $tz = mgw_social_timezone();
        $start = new DateTime('now', $tz);
        $start->setTime(0, 0, 0);
        $n = (int) $start->format('N');
        if ($n !== 1) {
            $start->modify('-' . ($n - 1) . ' days');
        }
        return $start;
    }

    /**
     * UTC bounds [start, end) for a local Monday week.
     */
    public static function week_bounds_utc(DateTime $monday_local) {
        $start = clone $monday_local;
        $start->setTimezone(mgw_social_timezone());
        $start->setTime(0, 0, 0);
        $end = clone $start;
        $end->modify('+7 days');
        $start_utc = clone $start;
        $start_utc->setTimezone(new DateTimeZone('UTC'));
        $end_utc = clone $end;
        $end_utc->setTimezone(new DateTimeZone('UTC'));
        return [
            'start' => $start_utc->format('Y-m-d H:i:s'),
            'end' => $end_utc->format('Y-m-d H:i:s'),
            'monday' => $start,
        ];
    }

    public static function week_has_active_posts(DateTime $monday) {
        global $wpdb;
        $table = MGW_Social_Database::queue_table();
        $bounds = self::week_bounds_utc($monday);
        $n = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table}
             WHERE status IN ('draft','scheduled')
               AND scheduled_at >= %s AND scheduled_at < %s",
            $bounds['start'],
            $bounds['end']
        ));
        return $n > 0;
    }

    public static function find_next_empty_week() {
        $monday = self::current_week_monday();
        // Prefer upcoming week if today is past Monday morning planning window.
        $now = new DateTime('now', mgw_social_timezone());
        if ((int) $now->format('N') >= 5) {
            $monday->modify('+7 days');
        }
        for ($i = 0; $i < 12; $i++) {
            $candidate = clone $monday;
            $candidate->modify('+' . ($i * 7) . ' days');
            if (!self::week_has_active_posts($candidate)) {
                return $candidate;
            }
        }
        return null;
    }

    public static function delete_week_drafts(DateTime $monday) {
        // Locked drafts are kept so regenerate does not wipe polished work.
        return MGW_Social_Queue::delete_unlocked_drafts_for_week($monday);
    }

    public static function posts_per_week() {
        $n = (int) mgw_social_get_setting('posts_per_week', 4);
        return max(3, min(5, $n ?: 4));
    }

    private static function build_slots(DateTime $week_start) {
        $count = self::posts_per_week();
        $iso_week = (int) $week_start->format('W');
        $use_repost = ($iso_week % 2) === 0;

        // Base posting days. Each day gets two style options (A/B) so you can pick.
        $plan = [
            [
                'offset' => 1,
                'hour' => 12,
                'a' => ['pillar' => ($iso_week % 2 ? 'education' : 'store_service'), 'style' => 'helpful_tip', 'prefer_lipsey' => false, 'prefer_repost' => false],
                'b' => ['pillar' => 'community', 'style' => 'local_chat', 'prefer_lipsey' => false, 'prefer_repost' => false],
            ],
            [
                'offset' => 2,
                'hour' => 19,
                'a' => ['pillar' => 'soft_catalog', 'style' => 'product_spotlight', 'prefer_lipsey' => false, 'prefer_repost' => false],
                'b' => ['pillar' => 'soft_catalog', 'style' => 'owner_take', 'prefer_lipsey' => false, 'prefer_repost' => false],
            ],
            [
                'offset' => 4,
                'hour' => 12,
                'a' => ['pillar' => ($iso_week % 2 ? 'community' : 'brand'), 'style' => 'local_chat', 'prefer_lipsey' => false, 'prefer_repost' => false],
                'b' => ['pillar' => 'soft_catalog', 'style' => 'scene_story', 'prefer_lipsey' => false, 'prefer_repost' => false],
            ],
        ];

        if ($count >= 4) {
            $plan[] = [
                'offset' => 5,
                'hour' => 12,
                'a' => [
                    'pillar' => $use_repost ? 'community' : 'lipsey_promo',
                    'style' => $use_repost ? 'news_take' : 'promo_plain',
                    'prefer_lipsey' => !$use_repost,
                    'prefer_repost' => $use_repost,
                ],
                'b' => ['pillar' => 'brand', 'style' => 'question_hook', 'prefer_lipsey' => false, 'prefer_repost' => false],
            ];
        }

        if ($count >= 5) {
            array_splice($plan, 2, 0, [[
                'offset' => 3,
                'hour' => 12,
                'a' => ['pillar' => 'soft_catalog', 'style' => 'product_spotlight', 'prefer_lipsey' => false, 'prefer_repost' => false],
                'b' => ['pillar' => 'education', 'style' => 'helpful_tip', 'prefer_lipsey' => false, 'prefer_repost' => false],
            ]]);
        }

        $slots = [];
        $i = 0;
        foreach ($plan as $day) {
            foreach (['A' => $day['a'], 'B' => $day['b']] as $opt => $cfg) {
                $dt = clone $week_start;
                $dt->modify('+' . $day['offset'] . ' days');
                // Stagger minutes so both options can exist without colliding.
                $dt->setTime($day['hour'], $opt === 'A' ? 0 : 5, 0);
                $day_key = $dt->format('Y-m-d');
                $slots[] = [
                    'key' => 'slot_' . $i,
                    'datetime' => $dt,
                    'pillar' => $cfg['pillar'],
                    'style' => $cfg['style'],
                    'option' => $opt,
                    'pair_day' => $day_key,
                    'prefer_lipsey' => !empty($cfg['prefer_lipsey']),
                    'prefer_repost' => !empty($cfg['prefer_repost']),
                ];
                $i++;
            }
        }
        return $slots;
    }

    public static function style_brief($style) {
        $map = [
            'product_spotlight' => 'PRODUCT SPOTLIGHT: Lead with the specific product. One clear use/benefit. Soft CTA. Do not open with a generic shop slogan.',
            'owner_take' => 'OWNER TAKE: Sound like the shop owner sharing a short opinion or preference about the gear. First person OK ("We like...", "Around here...").',
            'helpful_tip' => 'HELPFUL TIP: Lead with a useful tip (transfer, setup, safety, shopping advice). Product can support the tip, not dominate.',
            'local_chat' => 'LOCAL CHAT: Huntsville / North Alabama angle. Neighborly, specific to this area. Avoid repeating the same "local shop, clear answers" line.',
            'scene_story' => 'SCENE STORY: Paint a quick real-world moment (range day, hunting prep, truck gun, weekend project). Product fits the scene.',
            'question_hook' => 'QUESTION HOOK: Start with a real question a customer might ask. Answer briefly, then soft CTA.',
            'promo_plain' => 'PROMO PLAIN: Manufacturer consumer promo in plain English. Eligibility via message. No hype.',
            'news_take' => 'NEWS TAKE: Short take on the linked industry item in MGW voice. Add why a local buyer might care.',
        ];
        return $map[$style] ?? 'Write a natural caption that does not sound like a catalog template.';
    }

    public static function parse_choice_ref($source_ref) {
        if (preg_match('/^choice:(\d{4}-\d{2}-\d{2}):([AB])(?:\|(.*))?$/', (string) $source_ref, $m)) {
            return [
                'day' => $m[1],
                'option' => $m[2],
                'extra' => $m[3] ?? '',
            ];
        }
        return null;
    }

    public static function choice_ref($day, $option, $extra = '') {
        $ref = 'choice:' . $day . ':' . strtoupper($option);
        if ($extra !== '') {
            $ref .= '|' . $extra;
        }
        return $ref;
    }

    private static function build_repost_slot(array $slot) {
        global $wpdb;
        $table = MGW_Social_Repost_Discover::table();
        $row = $wpdb->get_row(
            "SELECT * FROM {$table} WHERE status = 'new' ORDER BY id DESC LIMIT 1",
            ARRAY_A
        );
        if (!$row) {
            return null;
        }
        $caption = MGW_Social_Repost_Discover::build_commentary(
            $row['source_name'],
            $row['title'],
            $row['summary'] ?? '',
            $row['url']
        );
        $caption = self::polish_caption($caption);
        $image = !empty($row['image_url'])
            ? $row['image_url']
            : set_url_scheme(MGW_SOCIAL_URL . 'assets/visuals/brands.jpg', 'https');
        $wpdb->update($table, ['status' => 'queued'], ['id' => (int) $row['id']]);
        $extra = 'url:' . $row['url'];
        return [
            'source' => 'reshare',
            'source_ref' => self::choice_ref($slot['pair_day'] ?? $slot['datetime']->format('Y-m-d'), $slot['option'] ?? 'A', $extra),
            'caption' => $caption,
            'image_url' => $image,
            'platforms' => 'facebook,instagram',
            'scheduled_at' => self::to_utc_mysql($slot['datetime']),
            '_option' => $slot['option'] ?? 'A',
            '_style' => $slot['style'] ?? 'news_take',
        ];
    }

    private static function call_ai_week(array $planned, array $used_openers, $provider = 'auto') {
        if (empty($planned)) {
            return ['provider' => 'none', 'content' => '{"posts":[]}'];
        }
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
                continue;
            }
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
            $style = $slot['style'] ?? 'product_spotlight';
            $topic = !empty($row['topic_override'])
                ? $row['topic_override']
                : ($pick['topic'] ?? '');
            $slot_lines[] = sprintf(
                "%s | option=%s | CT=%s | pillar=%s | angle=%s | asset=%s | topic=%s | kind=%s | promo=%s | direction=%s | style_samples=%s",
                $slot['key'],
                $slot['option'] ?? 'A',
                $slot['datetime']->format('D H:i'),
                $slot['pillar'],
                $style,
                $asset,
                $topic,
                $pick['kind'] ?? '',
                $promo ? (($promo['manufacturer'] ?? '') . ' / ' . ($promo['title'] ?? '')) : 'none',
                self::style_brief($style),
                implode(' || ', $ex_txt)
            );
        }
        return "Write Facebook/Instagram captions for Modular Gunworks LLC, a local Huntsville, AL FFL and retail shop.\n"
            . "Voice: slightly polished marketing, still human. Confident local brand. Not a hype-bot, not corporate press.\n"
            . $voice . "\n\n"
            . "QUALITY RULES:\n"
            . "- 2-4 short lines. One concrete hook + soft CTA (visit, message for transfer help, learn more).\n"
            . "- Max 2 hashtags. No emoji walls.\n"
            . "- NEVER use em dashes, en dashes, or double hyphens (—, –, --). Use a period, comma, or rewrite the sentence instead.\n"
            . "- Do not use spaced hyphen as a dramatic pause (bad: \"Huntsville - local shop\"). Write normally.\n"
            . "- If a slot includes a custom topic, write about THAT topic (still in MGW voice).\n"
            . "- Ban cheese AND ban boring templates: Don't miss out, Looking for..., Same quality gear, New from the catalog, Featured look, local shop clear answers.\n"
            . "- Never invent stock, prices, or rebate amounts. Never use buy-now / price language.\n"
            . "- Firearms new-arrival storytelling is OK when the asset is a firearm. Keep it non-transactional and professional.\n"
            . "- IMPORTANT: Options A and B for the same calendar day MUST feel different (different opener, structure, and angle). Follow each slot's direction.\n"
            . "- Across the week, do not reuse the same first line or the same sentence skeleton with a different product name.\n"
            . "Do NOT reuse these openers: " . implode(' | ', array_slice($used_openers, 0, 20)) . "\n"
            . "Return ONLY JSON: {\"posts\":[{\"slot_key\":\"slot_0\",\"caption\":\"...\",\"hook_type\":\"local|promo|education|humor|ffl|brand|story|question\"}]}\n"
            . "One object per slot_key.\n\nSLOTS:\n" . implode("\n", $slot_lines);
    }

    private static function system_prompt() {
        return 'You are a social copywriter for Modular Gunworks, a local Huntsville AL firearms retailer and FFL. '
            . 'Write polished but human captions. Never use em dashes or en dashes. '
            . 'Stay Meta-safe: no prices, no buy-now, no inventing stock. Output JSON only.';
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
                'temperature' => 0.9,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    ['role' => 'system', 'content' => self::system_prompt()],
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
                            ['text' => self::system_prompt() . "\n\n" . $brief],
                        ],
                    ],
                ],
                'generationConfig' => [
                    'temperature' => 0.9,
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
                'max_tokens' => 6000,
                'messages' => [
                    ['role' => 'user', 'content' => self::system_prompt() . "\n\n" . $brief],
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
        if (preg_match('/\{.*\}/s', $raw, $m)) {
            $raw = $m[0];
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['posts'])) {
            return [];
        }

        $by_key = [];
        foreach ($planned as $row) {
            $by_key[$row['slot']['key']] = $row;
        }
        $seen = [];
        $out = [];
        foreach ($data['posts'] as $p) {
            $key = $p['slot_key'] ?? '';
            if ($key === '' || empty($by_key[$key])) {
                continue;
            }
            $caption = self::polish_caption(trim(wp_strip_all_tags((string) ($p['caption'] ?? ''))));
            if ($caption === '') {
                continue;
            }
            $opener = self::opener_hash($caption);
            // If AI reused an opener, fall back for this slot so A/B stay distinct.
            if (isset($seen[$opener]) || in_array($opener, $used_openers, true)) {
                $out[] = self::fallback_post($by_key[$key]);
                $seen[self::opener_hash($out[count($out) - 1]['caption'] ?? '')] = true;
                continue;
            }
            $seen[$opener] = true;
            $row = $by_key[$key];
            $promo = $row['promo'];
            $slot = $row['slot'];
            $extra = $promo ? ('lipsey:' . $promo['external_id']) : '';
            $out[] = [
                'source' => $promo ? 'lipsey' : 'ai',
                'source_ref' => self::choice_ref($slot['pair_day'] ?? $slot['datetime']->format('Y-m-d'), $slot['option'] ?? 'A', $extra),
                'caption' => $caption,
                'image_url' => $row['pick']['url'],
                'platforms' => 'facebook,instagram',
                'scheduled_at' => self::to_utc_mysql($slot['datetime']),
                '_option' => $slot['option'] ?? 'A',
                '_style' => $slot['style'] ?? '',
            ];
        }
        return $out;
    }

    /**
     * Light cleanup so captions stay human and Meta-safer.
     */
    public static function polish_caption($caption) {
        $caption = trim(preg_replace("/[ \t]+/", ' ', (string) $caption));
        $caption = preg_replace("/\n{3,}/", "\n\n", $caption);

        $banned_starts = [
            '/^looking for\b/i',
            '/^need spare\b/i',
            '/^there\'s something about\b/i',
            '/^don\'t miss out\b/i',
            '/^act now\b/i',
            '/^limited time\b/i',
            '/^dm (us )?to buy\b/i',
        ];
        $lines = preg_split("/\r\n|\r|\n/", $caption);
        if (!empty($lines[0])) {
            foreach ($banned_starts as $re) {
                if (preg_match($re, trim($lines[0]))) {
                    array_shift($lines);
                    $caption = trim(implode("\n", $lines));
                    break;
                }
            }
        }

        $caption = self::strip_ai_dashes($caption);

        // Strip transactional phrases.
        $caption = preg_replace('/\b(buy now|dm to buy|in stock\s*[-:]\s*buy now|add to cart)\b/iu', '', $caption);
        $caption = preg_replace('/\$\s?\d[\d,]*(?:\.\d{2})?/', '', $caption);

        // Keep at most 2 hashtags (last ones win if over).
        if (preg_match_all('/#\w+/u', $caption, $m)) {
            $tags = $m[0];
            if (count($tags) > 2) {
                $keep = array_slice($tags, -2);
                $caption = preg_replace('/#\w+/u', '', $caption);
                $caption = trim(preg_replace("/[ \t]+/", ' ', $caption));
                $caption = rtrim($caption) . "\n" . implode(' ', $keep);
            }
        }

        // Drop empty / punctuation-only lines left after cleanup.
        $clean_lines = [];
        foreach (preg_split("/\r\n|\r|\n/", $caption) as $line) {
            $line = trim(preg_replace('/[ \t]+/', ' ', $line));
            $bare = trim(preg_replace('/[[:punct:]\s]+/u', '', $line));
            if ($bare === '' && strpos($line, '#') === false) {
                continue;
            }
            $clean_lines[] = $line;
        }
        $caption = trim(implode("\n", $clean_lines));
        $caption = preg_replace("/\n{3,}/", "\n\n", $caption);
        return $caption;
    }

    /**
     * Remove em dashes / en dashes / AI-style dash pauses. Keep normal hyphens in product names.
     */
    public static function strip_ai_dashes($caption) {
        $caption = (string) $caption;

        // Number ranges: 3–5 or 3—5 -> 3-5
        $caption = preg_replace('/(\d)\s*[–—]\s*(\d)/u', '$1-$2', $caption);

        // Em dash / en dash as a pause -> comma
        $caption = preg_replace('/\s*[—–]\s*/u', ', ', $caption);

        // Double hyphen pause: "gear -- without"
        $caption = preg_replace('/\s+--\s+/u', ', ', $caption);

        // Fancy separators AI likes
        $caption = str_replace(['·', '•'], '|', $caption);
        $caption = preg_replace('/\s*\|\s*/u', ' | ', $caption);

        // Collapse leftover comma glitches from replacements
        $caption = preg_replace('/\s*,\s*,+/u', ', ', $caption);
        $caption = preg_replace('/([.!?]),\s*/u', '$1 ', $caption);
        $caption = preg_replace('/[ \t]+/u', ' ', $caption);
        $caption = preg_replace('/ +\n/u', "\n", $caption);

        return $caption;
    }

    private static function fallback_post(array $row) {
        $slot = $row['slot'];
        $pick = $row['pick'];
        $promo = $row['promo'];
        $style = $slot['style'] ?? 'product_spotlight';
        $option = $slot['option'] ?? 'A';
        $day = $slot['pair_day'] ?? $slot['datetime']->format('Y-m-d');

        if ($promo) {
            $end = !empty($promo['end_date']) ? date_i18n('M j, Y', strtotime($promo['end_date'])) : 'soon';
            if ($style === 'question_hook') {
                $caption = sprintf(
                    "Curious if that %s promo actually applies to what you want?\n\n%s\nEnds %s. Message Modular Gunworks and we'll check eligibility.\n#ModularGunworks #HuntsvilleAL",
                    $promo['manufacturer'] ?: 'manufacturer',
                    $promo['title'],
                    $end
                );
            } else {
                $caption = sprintf(
                    "Manufacturer consumer promo available through Modular Gunworks.\n\n%s: %s\nEnds %s.\n\nMessage us for details and eligibility. Huntsville, AL.\n#ModularGunworks #HuntsvilleAL",
                    $promo['manufacturer'] ?: 'Manufacturer',
                    $promo['title'],
                    $end
                );
            }
            return [
                'source' => 'lipsey',
                'source_ref' => self::choice_ref($day, $option, 'lipsey:' . $promo['external_id']),
                'caption' => self::polish_caption($caption),
                'image_url' => $pick['url'],
                'platforms' => 'facebook,instagram',
                'scheduled_at' => self::to_utc_mysql($slot['datetime']),
                '_option' => $option,
                '_style' => $style,
            ];
        }

        $title = trim((string) ($pick['title'] ?? ''));
        if (!empty($row['topic_override'])) {
            $topic = trim(wp_strip_all_tags((string) $row['topic_override']));
            $caption = $topic !== ''
                ? $topic . "\n\nMessage Modular Gunworks in Huntsville if you want help with this.\n#ModularGunworks #HuntsvilleAL"
                : '';
            if ($caption !== '') {
                return [
                    'source' => $promo ? 'lipsey' : 'ai',
                    'source_ref' => self::choice_ref($day, $option, $promo ? ('lipsey:' . $promo['external_id']) : ''),
                    'caption' => self::polish_caption($caption),
                    'image_url' => $pick['url'],
                    'platforms' => 'facebook,instagram',
                    'scheduled_at' => self::to_utc_mysql($slot['datetime']),
                    '_option' => $option,
                    '_style' => $style,
                ];
            }
        }
        $short = $title !== '' ? (strlen($title) > 110 ? rtrim(substr($title, 0, 107)) . '...' : $title) : "this week's gear";

        switch ($style) {
            case 'helpful_tip':
                $caption = $option === 'B'
                    ? "Before you order another part you'll never use, double-check the fitment.\n\nLooking at {$short}? Message Modular Gunworks and we'll help you avoid the guesswork.\n#ModularGunworks #HuntsvilleAL"
                    : "Quick tip from Modular Gunworks: match the tool to the job before you buy parts twice.\n\nIf you're looking at {$short}, message us and we'll help you sort the setup.\n#ModularGunworks #HuntsvilleAL";
                break;
            case 'local_chat':
                $caption = $option === 'B'
                    ? "Huntsville and Madison folks: if you want a straight answer on gear, start here.\n\n{$short}\n\nMessage us or shop the site.\n#HuntsvilleAL #ModularGunworks"
                    : "North Alabama shooters, what's on the bench this week?\n\nWe've been getting questions about gear like {$short}. Stop by the site or message us.\n#HuntsvilleAL #ModularGunworks";
                break;
            case 'owner_take':
                $caption = "We keep coming back to practical gear that just works.\n\n{$short}\n\nIf that fits what you're building, message Modular Gunworks.\n#ModularGunworks #HuntsvilleAL";
                break;
            case 'scene_story':
                $caption = "Range bag packed, one less thing to second-guess.\n\n{$short}\n\nBrowse the site or message us with questions.\n#ModularGunworks #HuntsvilleAL";
                break;
            case 'question_hook':
                $caption = "Trying to decide if {$short} is the right move for your setup?\n\nMessage us. Happy to talk it through before you commit.\n#ModularGunworks #HuntsvilleAL";
                break;
            case 'store_service':
            default:
                if (($slot['pillar'] ?? '') === 'store_service') {
                    $caption = "Need an FFL transfer in North Alabama?\n\nLicensed FFL in Huntsville. Whether it's {$short} or another model, message us or call/text.\n#FFLTransfer #HuntsvilleAL";
                } else {
                    $caption = "Worth a look from the Modular Gunworks catalog:\n\n{$short}\n\nMessage us if you want help narrowing it down.\n#ModularGunworks #HuntsvilleAL";
                }
                break;
        }

        return [
            'source' => 'ai',
            'source_ref' => self::choice_ref($day, $option),
            'caption' => self::polish_caption($caption),
            'image_url' => $pick['url'],
            'platforms' => 'facebook,instagram',
            'scheduled_at' => self::to_utc_mysql($slot['datetime']),
            '_option' => $option,
            '_style' => $style,
        ];
    }

    /**
     * When one choice is approved, reject the other option for that day.
     */
    public static function reject_sibling_choice($post_id) {
        global $wpdb;
        $table = MGW_Social_Database::queue_table();
        $row = $wpdb->get_row($wpdb->prepare("SELECT id, source_ref FROM {$table} WHERE id=%d", (int) $post_id), ARRAY_A);
        if (!$row) {
            return 0;
        }
        $parsed = self::parse_choice_ref($row['source_ref'] ?? '');
        if (!$parsed) {
            return 0;
        }
        $other = $parsed['option'] === 'A' ? 'B' : 'A';
        $prefix = 'choice:' . $parsed['day'] . ':' . $other;
        return (int) $wpdb->query($wpdb->prepare(
            "UPDATE {$table}
             SET status = 'rejected', updated_at = %s
             WHERE status = 'draft'
               AND id <> %d
               AND source_ref LIKE %s",
            current_time('mysql'),
            (int) $post_id,
            $wpdb->esc_like($prefix) . '%'
        ));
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

    /**
     * @param string $mode create|regenerate
     * @return array{created:int,updated:int,skipped:int}
     */
    private static function insert_drafts(array $posts, $mode = 'create') {
        global $wpdb;
        $table = MGW_Social_Database::queue_table();
        $now = current_time('mysql');
        $created = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($posts as $p) {
            $platforms = isset($p['platforms']) ? $p['platforms'] : 'facebook,instagram';
            $caption = self::polish_caption($p['caption'] ?? '');

            $scheduled_row = $wpdb->get_row($wpdb->prepare(
                "SELECT id, status, is_locked FROM {$table} WHERE scheduled_at = %s AND status IN ('draft','scheduled') LIMIT 1",
                $p['scheduled_at']
            ), ARRAY_A);

            if ($scheduled_row && $scheduled_row['status'] === 'scheduled') {
                $skipped++;
                continue;
            }
            if ($scheduled_row && !empty($scheduled_row['is_locked'])) {
                $skipped++;
                continue;
            }

            $data = [
                'source' => $p['source'],
                'source_ref' => $p['source_ref'],
                'caption' => $caption,
                'image_url' => $p['image_url'],
                'platforms' => $platforms,
                'status' => 'draft',
                'updated_at' => $now,
                'error_message' => '',
            ];

            if ($scheduled_row && $scheduled_row['status'] === 'draft') {
                $wpdb->update($table, $data, ['id' => (int) $scheduled_row['id']]);
                $updated++;
            } else {
                $data['scheduled_at'] = $p['scheduled_at'];
                $data['created_at'] = $now;
                $data['is_locked'] = 0;
                $wpdb->insert($table, $data);
                $created++;
            }
        }

        return compact('created', 'updated', 'skipped');
    }
}
