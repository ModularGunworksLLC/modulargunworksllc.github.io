<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * One-off planner posts — topic, Lipsey, blank, or URL.
 * Week generation stays in Content_Engine; day regenerate also lives there.
 */
class MGW_Social_Composer {

    /**
     * Topic presets for the Add post form.
     *
     * @return array<string,array{label:string,pillar:string,style:string,topic:string}>
     */
    public static function topic_presets() {
        return [
            'ffl_transfer' => [
                'label' => 'FFL transfer',
                'pillar' => 'store_service',
                'style' => 'helpful_tip',
                'topic' => 'FFL transfer help — how Modular Gunworks handles transfers for local buyers, what to bring, and that we keep the process clear.',
            ],
            'new_arrival' => [
                'label' => 'New arrival',
                'pillar' => 'soft_catalog',
                'style' => 'product_spotlight',
                'topic' => 'New arrival in the shop — spotlight one piece of gear customers have been asking about, soft CTA to message or stop by.',
            ],
            'local' => [
                'label' => 'Local / Huntsville',
                'pillar' => 'community',
                'style' => 'local_chat',
                'topic' => 'Local Huntsville / North Alabama angle — neighborly shop talk, range or hunting season context, invite folks in.',
            ],
            'education' => [
                'label' => 'Education / tip',
                'pillar' => 'education',
                'style' => 'helpful_tip',
                'topic' => 'A practical firearms tip for everyday owners (setup, safety habit, shopping advice, or transfer basics). Keep it useful, not preachy.',
            ],
            'promo' => [
                'label' => 'Promo / deal',
                'pillar' => 'lipsey_promo',
                'style' => 'promo_plain',
                'topic' => 'Manufacturer consumer promo in plain English — eligibility via message, no hype, point people to Modular Gunworks for details.',
            ],
        ];
    }

    /**
     * Create one draft from the Add post form.
     *
     * @param array $args {
     *   @type string $mode           blank|topic|preset|lipsey|url
     *   @type string $day            Y-m-d local
     *   @type string $scheduled_local datetime-local or empty (defaults noon)
     *   @type string $topic          freeform topic
     *   @type string $preset         preset key
     *   @type int    $promo_id       Lipsey promo row id
     *   @type string $url            article URL
     *   @type bool   $lock           lock after create
     *   @type bool   $needs_time     mark caption note if time was defaulted
     * }
     * @return array|WP_Error { id, warning, conflicts, scheduled_at }
     */
    public static function create(array $args) {
        $mode = sanitize_key($args['mode'] ?? 'topic');
        $day = sanitize_text_field($args['day'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            return new WP_Error('mgw_compose', 'Pick a day for this post.');
        }

        $scheduled_local = trim((string) ($args['scheduled_local'] ?? ''));
        $needs_time = false;
        if ($scheduled_local === '') {
            $scheduled_local = $day . 'T12:00';
            $needs_time = !empty($args['needs_time']) || true;
        }

        $utc = MGW_Social_Queue::local_datetime_to_utc($scheduled_local);
        if (!$utc) {
            return new WP_Error('mgw_compose', 'Invalid post time.');
        }

        // Nudge off exact collisions.
        try {
            $dt = new DateTime($utc, new DateTimeZone('UTC'));
            $dt->setTimezone(mgw_social_timezone());
            $free = MGW_Social_Queue::next_free_datetime(
                $dt->format('Y-m-d'),
                (int) $dt->format('G'),
                (int) $dt->format('i')
            );
            if ($free) {
                $utc_dt = clone $free;
                $utc_dt->setTimezone(new DateTimeZone('UTC'));
                $utc = $utc_dt->format('Y-m-d H:i:s');
            }
        } catch (Exception $e) {
            // keep $utc
        }

        switch ($mode) {
            case 'blank':
                $result = self::create_blank($day, $utc);
                break;
            case 'lipsey':
                $result = self::create_lipsey((int) ($args['promo_id'] ?? 0), $day, $utc);
                break;
            case 'url':
                $result = self::create_from_url((string) ($args['url'] ?? ''), $day, $utc);
                break;
            case 'preset':
                $result = self::create_from_preset((string) ($args['preset'] ?? ''), $day, $utc);
                break;
            case 'topic':
            default:
                $result = self::create_from_topic((string) ($args['topic'] ?? ''), $day, $utc, 'owner_take', 'soft_catalog');
                break;
        }

        if (is_wp_error($result)) {
            return $result;
        }

        $id = (int) $result['id'];
        if (!empty($args['lock'])) {
            MGW_Social_Queue::set_locked($id, true);
        }

        $conflicts = MGW_Social_Queue::conflicts_same_hour($result['scheduled_at'], $id);
        $warning = $result['warning'] ?? '';
        if ($needs_time) {
            $warning = trim($warning . ' Confirm the post time before approving.');
        }
        if ($conflicts) {
            $warning = trim($warning . ' Warning: another post is already in this hour.');
        }

        return [
            'id' => $id,
            'warning' => $warning,
            'conflicts' => $conflicts,
            'scheduled_at' => $result['scheduled_at'],
        ];
    }

    /**
     * Add a Lipsey promo to the planner (from Promos page or Add post).
     *
     * @return array|WP_Error
     */
    public static function add_lipsey_promo($promo_id, $day, $scheduled_local = '') {
        return self::create([
            'mode' => 'lipsey',
            'promo_id' => (int) $promo_id,
            'day' => $day,
            'scheduled_local' => $scheduled_local,
            'needs_time' => ($scheduled_local === ''),
        ]);
    }

    private static function create_blank($day, $utc) {
        MGW_Social_Visuals::reset_week();
        $pick = MGW_Social_Visuals::pick_for_slot('', 'brand', 'compose_blank_' . $day);
        $id = MGW_Social_Queue::insert_draft([
            'source' => 'ai',
            'source_ref' => MGW_Social_Content_Engine::choice_ref($day, 'A', 'manual'),
            'caption' => '',
            'image_url' => $pick['url'] ?? '',
            'scheduled_at' => $utc,
        ]);
        if (is_wp_error($id)) {
            return $id;
        }
        return ['id' => $id, 'scheduled_at' => $utc, 'warning' => 'Blank draft created — write the caption, then approve.'];
    }

    private static function create_from_topic($topic, $day, $utc, $style, $pillar) {
        $topic = trim(wp_strip_all_tags($topic));
        if ($topic === '') {
            return new WP_Error('mgw_compose', 'Enter a topic or pick a preset.');
        }

        $slot = self::make_slot($day, $utc, $pillar, $style, 'A');
        MGW_Social_Visuals::reset_week();
        $pick = MGW_Social_Visuals::pick_for_slot('', $pillar, $slot['key']);
        $planned = [[
            'slot' => $slot,
            'promo' => null,
            'pick' => $pick,
            'topic_override' => $topic,
        ]];

        $materialized = MGW_Social_Content_Engine::materialize_planned($planned);
        $posts = $materialized['posts'];
        if (empty($posts)) {
            return new WP_Error('mgw_compose', 'Could not draft a caption for that topic.');
        }
        $post = $posts[0];
        $post['scheduled_at'] = $utc;
        $post['source_ref'] = MGW_Social_Content_Engine::choice_ref($day, 'A', 'manual');
        $post['caption'] = MGW_Social_Content_Engine::polish_caption($post['caption'] ?? '');

        $id = MGW_Social_Queue::insert_draft($post);
        if (is_wp_error($id)) {
            return $id;
        }
        return [
            'id' => $id,
            'scheduled_at' => $utc,
            'warning' => $materialized['warning'] ?? '',
        ];
    }

    private static function create_from_preset($key, $day, $utc) {
        $presets = self::topic_presets();
        if ($key === '' || empty($presets[$key])) {
            return new WP_Error('mgw_compose', 'Unknown topic preset.');
        }
        $p = $presets[$key];
        return self::create_from_topic($p['topic'], $day, $utc, $p['style'], $p['pillar']);
    }

    private static function create_lipsey($promo_id, $day, $utc) {
        global $wpdb;
        if ($promo_id < 1) {
            return new WP_Error('mgw_compose', 'Pick a Lipsey promotion.');
        }
        $table = MGW_Social_Database::promos_table();
        $promo = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $promo_id), ARRAY_A);
        if (!$promo) {
            return new WP_Error('mgw_compose', 'Promotion not found. Sync Lipsey and try again.');
        }

        $slot = self::make_slot($day, $utc, 'lipsey_promo', 'promo_plain', 'A');
        MGW_Social_Visuals::reset_week();
        $image = !empty($promo['image_url']) ? $promo['image_url'] : '';
        $pick = MGW_Social_Visuals::pick_for_slot($image, 'lipsey_promo', $slot['key']);
        if ($image !== '') {
            $pick['url'] = $image;
        }

        $planned = [[
            'slot' => $slot,
            'promo' => $promo,
            'pick' => $pick,
            'topic_override' => sprintf(
                'Lipsey consumer promo: %s — %s. Explain plainly; eligibility via message to Modular Gunworks.',
                $promo['manufacturer'] ?? '',
                $promo['title'] ?? ''
            ),
        ]];

        $materialized = MGW_Social_Content_Engine::materialize_planned($planned);
        $posts = $materialized['posts'];
        if (empty($posts)) {
            return new WP_Error('mgw_compose', 'Could not draft the Lipsey promo caption.');
        }
        $post = $posts[0];
        $post['source'] = 'lipsey';
        $post['source_ref'] = MGW_Social_Content_Engine::choice_ref($day, 'A', 'lipsey:' . ($promo['external_id'] ?? $promo_id));
        $post['scheduled_at'] = $utc;
        if ($image !== '') {
            $post['image_url'] = $image;
        }
        $post['caption'] = MGW_Social_Content_Engine::polish_caption($post['caption'] ?? '');

        $id = MGW_Social_Queue::insert_draft($post);
        if (is_wp_error($id)) {
            return $id;
        }
        return [
            'id' => $id,
            'scheduled_at' => $utc,
            'warning' => $materialized['warning'] ?? '',
        ];
    }

    private static function create_from_url($url, $day, $utc) {
        $url = esc_url_raw(trim($url));
        if ($url === '') {
            return new WP_Error('mgw_compose', 'Paste an article URL.');
        }
        // Reuse reshare fetcher + commentary, then place on chosen day.
        $id = MGW_Social_Reshare::queue_post_url($url, '', $utc);
        if (is_wp_error($id)) {
            return $id;
        }
        $id = (int) $id;
        if ($id < 1) {
            return new WP_Error('mgw_compose', 'Draft from URL failed.');
        }
        MGW_Social_Queue::update($id, [
            'scheduled_at' => $utc,
            'source_ref' => MGW_Social_Content_Engine::choice_ref($day, 'A', 'url:' . $url),
        ]);
        $row = MGW_Social_Queue::get($id);
        if ($row && !empty($row['caption'])) {
            MGW_Social_Queue::update($id, [
                'caption' => MGW_Social_Content_Engine::polish_caption($row['caption']),
            ]);
        }
        return [
            'id' => $id,
            'scheduled_at' => $utc,
            'warning' => 'Drafted from URL — edit commentary, then approve.',
        ];
    }

    private static function make_slot($day, $utc, $pillar, $style, $option) {
        try {
            $dt = new DateTime($utc, new DateTimeZone('UTC'));
            $dt->setTimezone(mgw_social_timezone());
        } catch (Exception $e) {
            $dt = DateTime::createFromFormat('Y-m-d', $day, mgw_social_timezone());
            $dt->setTime(12, 0, 0);
        }
        return [
            'key' => 'compose_' . $day . '_' . strtolower($option),
            'datetime' => $dt,
            'pillar' => $pillar,
            'style' => $style,
            'option' => $option,
            'pair_day' => $day,
            'prefer_lipsey' => $pillar === 'lipsey_promo',
            'prefer_repost' => false,
        ];
    }
}
