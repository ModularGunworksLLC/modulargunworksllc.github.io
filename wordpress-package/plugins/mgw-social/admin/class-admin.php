<?php
if (!defined('ABSPATH')) {
    exit;
}

class MGW_Social_Admin {

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
        add_filter('ajax_query_attachments_args', [__CLASS__, 'media_library_query_args']);
        add_action('admin_post_mgw_social_save_settings', [__CLASS__, 'save_settings']);
        add_action('admin_post_mgw_social_sync_lipsey', [__CLASS__, 'action_sync_lipsey']);
        add_action('admin_post_mgw_social_sync_industry', [__CLASS__, 'action_sync_industry']);
        add_action('admin_post_mgw_social_generate_week', [__CLASS__, 'action_generate_week']);
        add_action('admin_post_mgw_social_regenerate_week', [__CLASS__, 'action_regenerate_week']);
        add_action('admin_post_mgw_social_regenerate_day', [__CLASS__, 'action_regenerate_day']);
        add_action('admin_post_mgw_social_compose_post', [__CLASS__, 'action_compose_post']);
        add_action('admin_post_mgw_social_add_lipsey_planner', [__CLASS__, 'action_add_lipsey_planner']);
        add_action('admin_post_mgw_social_queue_action', [__CLASS__, 'action_queue']);
        add_action('admin_post_mgw_social_test_meta', [__CLASS__, 'action_test_meta']);
        add_action('admin_post_mgw_social_publish_now', [__CLASS__, 'action_publish_now']);
        add_action('admin_post_mgw_social_queue_reshare', [__CLASS__, 'action_queue_reshare']);
        add_action('admin_post_mgw_social_save_watch_pages', [__CLASS__, 'action_save_watch_pages']);
        add_action('admin_post_mgw_social_sync_style', [__CLASS__, 'action_sync_style']);
        add_action('admin_post_mgw_social_save_style_example', [__CLASS__, 'action_save_style_example']);
        add_action('admin_post_mgw_social_style_toggle', [__CLASS__, 'action_style_toggle']);
        add_action('admin_post_mgw_social_sync_repost', [__CLASS__, 'action_sync_repost']);
        add_action('admin_post_mgw_social_queue_candidate', [__CLASS__, 'action_queue_candidate']);
    }

    public static function menu() {
        add_menu_page(
            'MGW Social Planner',
            'Social',
            'manage_options',
            'mgw-social',
            [__CLASS__, 'render_calendar'],
            'dashicons-share',
            58
        );
        add_submenu_page('mgw-social', 'Planner', 'Planner', 'manage_options', 'mgw-social', [__CLASS__, 'render_calendar']);
        add_submenu_page('mgw-social', 'Lipsey Promos', 'Lipsey Promos', 'manage_options', 'mgw-social-promos', [__CLASS__, 'render_promos']);
        add_submenu_page('mgw-social', 'Reshares', 'Reshares', 'manage_options', 'mgw-social-reshares', [__CLASS__, 'render_reshares']);
        add_submenu_page('mgw-social', 'Style Bank', 'Style Bank', 'manage_options', 'mgw-social-style', [__CLASS__, 'render_style']);
        add_submenu_page('mgw-social', 'Settings', 'Settings', 'manage_options', 'mgw-social-settings', [__CLASS__, 'render_settings']);
    }

    public static function assets($hook) {
        if (strpos($hook, 'mgw-social') === false) {
            return;
        }

        $base = set_url_scheme(MGW_SOCIAL_URL, 'https');

        wp_enqueue_style('mgw-social-admin', $base . 'admin/css/admin.css', [], MGW_SOCIAL_VERSION);

        // Media Library modal for Upload / Select image on Week Calendar.
        wp_enqueue_media();
        wp_enqueue_script(
            'mgw-social-admin',
            $base . 'admin/js/admin.js',
            ['jquery', 'media-editor', 'media-views'],
            MGW_SOCIAL_VERSION,
            true
        );
        wp_localize_script('mgw-social-admin', 'mgwSocialMedia', [
            'nonce' => wp_create_nonce('media-form'),
            'uploadUrl' => admin_url('async-upload.php'),
            'ajaxUrl' => admin_url('admin-ajax.php'),
        ]);
    }

    /**
     * Keep media modal queries bounded — huge product image libraries can render as blank.
     */
    public static function media_library_query_args($args) {
        if (!is_array($args)) {
            return $args;
        }
        if (empty($args['posts_per_page']) || (int) $args['posts_per_page'] > 60) {
            $args['posts_per_page'] = 40;
        }
        return $args;
    }

    public static function render_calendar() {
        if (!current_user_can('manage_options')) {
            return;
        }
        global $wpdb;
        $table = MGW_Social_Database::queue_table();
        $tz = mgw_social_timezone();
        $today = new DateTime('now', $tz);
        $today->setTime(0, 0, 0);

        $view = isset($_GET['view']) ? sanitize_key(wp_unslash($_GET['view'])) : 'week';
        if (!in_array($view, ['week', 'month'], true)) {
            $view = 'week';
        }

        // Anchor date for navigation (any day in the visible range).
        $anchor_param = isset($_GET['week']) ? sanitize_text_field(wp_unslash($_GET['week'])) : '';
        if ($anchor_param === '' && isset($_GET['month'])) {
            $anchor_param = sanitize_text_field(wp_unslash($_GET['month'])) . '-01';
        }
        $anchor = $anchor_param
            ? DateTime::createFromFormat('Y-m-d', $anchor_param, $tz)
            : clone $today;
        if (!$anchor) {
            $anchor = clone $today;
        }
        $anchor->setTime(0, 0, 0);

        // Facebook Planner uses Sunday–Saturday weeks.
        $week_sunday = clone $anchor;
        $dow = (int) $week_sunday->format('w'); // 0=Sun
        if ($dow !== 0) {
            $week_sunday->modify('-' . $dow . ' days');
        }
        $week_saturday = clone $week_sunday;
        $week_saturday->modify('+6 days');

        // Monday key kept for regenerate/approve-all (engine weeks are Mon–Sun).
        $week_monday = clone $week_sunday;
        $week_monday->modify('+1 day');

        $month_start = DateTime::createFromFormat('Y-m-d', $anchor->format('Y-m-01'), $tz);
        $month_start->setTime(0, 0, 0);
        $month_grid_start = clone $month_start;
        $m_dow = (int) $month_grid_start->format('w');
        if ($m_dow !== 0) {
            $month_grid_start->modify('-' . $m_dow . ' days');
        }
        $month_end = clone $month_start;
        $month_end->modify('last day of this month');
        $month_grid_end = clone $month_end;
        $me_dow = (int) $month_grid_end->format('w');
        if ($me_dow !== 6) {
            $month_grid_end->modify('+' . (6 - $me_dow) . ' days');
        }

        if ($view === 'month') {
            $range_start = clone $month_grid_start;
            $range_end = clone $month_grid_end;
            $range_end->modify('+1 day');
        } else {
            $range_start = clone $week_sunday;
            $range_end = clone $week_sunday;
            $range_end->modify('+7 days');
        }

        $start_utc = clone $range_start;
        $start_utc->setTimezone(new DateTimeZone('UTC'));
        $end_utc = clone $range_end;
        $end_utc->setTimezone(new DateTimeZone('UTC'));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table}
             WHERE status IN ('draft','scheduled','failed','published')
               AND scheduled_at >= %s AND scheduled_at < %s
             ORDER BY scheduled_at ASC",
            $start_utc->format('Y-m-d H:i:s'),
            $end_utc->format('Y-m-d H:i:s')
        ), ARRAY_A);

        $status_counts = ['draft' => 0, 'scheduled' => 0, 'published' => 0, 'failed' => 0];
        $by_day = [];
        $days = [];
        $cursor = clone $range_start;
        $end_cmp = clone $range_end;
        while ($cursor < $end_cmp) {
            $day_key = $cursor->format('Y-m-d');
            $days[$day_key] = [
                'key' => $day_key,
                'dow' => $cursor->format('D'),
                'daynum' => $cursor->format('j'),
                'label' => $cursor->format('D j'),
                'month_label' => $cursor->format('M'),
                'in_month' => $cursor->format('Y-m') === $month_start->format('Y-m'),
                'is_today' => $day_key === $today->format('Y-m-d'),
                'rows' => [],
            ];
            $cursor->modify('+1 day');
        }
        $by_day = $days;

        $posts_by_id = [];
        foreach ((array) $rows as $row) {
            $st = $row['status'];
            if (isset($status_counts[$st])) {
                $status_counts[$st]++;
            }
            $platforms = array_filter(array_map('trim', explode(',', strtolower((string) ($row['platforms'] ?? '')))));
            $row['_platforms'] = $platforms ?: ['facebook', 'instagram'];
            try {
                $dt = new DateTime($row['scheduled_at'], new DateTimeZone('UTC'));
                $dt->setTimezone($tz);
                $day_key = $dt->format('Y-m-d');
                $row['_local_time'] = $dt->format('g:i A');
                $row['_local_label'] = $dt->format('D M j, g:ia T');
            } catch (Exception $e) {
                $day_key = $week_sunday->format('Y-m-d');
                $row['_local_time'] = '';
                $row['_local_label'] = $row['scheduled_at'];
            }
            if (!isset($by_day[$day_key])) {
                continue;
            }
            $by_day[$day_key]['rows'][] = $row;
            $posts_by_id[(int) $row['id']] = $row;
        }

        $prev_week = clone $week_sunday;
        $prev_week->modify('-7 days');
        $next_week = clone $week_sunday;
        $next_week->modify('+7 days');
        $this_week_sunday = clone $today;
        $tw = (int) $this_week_sunday->format('w');
        if ($tw !== 0) {
            $this_week_sunday->modify('-' . $tw . ' days');
        }

        $prev_month = clone $month_start;
        $prev_month->modify('-1 month');
        $next_month = clone $month_start;
        $next_month->modify('+1 month');

        $rejected_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table}
             WHERE status = 'rejected'
               AND scheduled_at >= %s AND scheduled_at < %s",
            $start_utc->format('Y-m-d H:i:s'),
            $end_utc->format('Y-m-d H:i:s')
        ));

        $selected_id = isset($_GET['post_id']) ? absint($_GET['post_id']) : 0;
        $selected_post = null;
        if ($selected_id) {
            if (isset($posts_by_id[$selected_id])) {
                $selected_post = $posts_by_id[$selected_id];
            } else {
                // Open editor even if the post fell outside the visible range (e.g. after compose).
                $extra = MGW_Social_Queue::get($selected_id);
                if ($extra && in_array($extra['status'], ['draft', 'scheduled', 'failed', 'published'], true)) {
                    $platforms = array_filter(array_map('trim', explode(',', strtolower((string) ($extra['platforms'] ?? '')))));
                    $extra['_platforms'] = $platforms ?: ['facebook', 'instagram'];
                    try {
                        $dt = new DateTime($extra['scheduled_at'], new DateTimeZone('UTC'));
                        $dt->setTimezone($tz);
                        $extra['_local_time'] = $dt->format('g:i A');
                        $extra['_local_label'] = $dt->format('D M j, g:ia T');
                    } catch (Exception $e) {
                        $extra['_local_time'] = '';
                        $extra['_local_label'] = $extra['scheduled_at'];
                    }
                    $selected_post = $extra;
                }
            }
        }
        $open_editor = $selected_post !== null;
        $open_compose = isset($_GET['compose']) && $_GET['compose'] === '1';

        $hour_conflicts = MGW_Social_Queue::hour_conflict_map($rows);
        $topic_presets = MGW_Social_Composer::topic_presets();
        $lipsey_promos = MGW_Social_Lipsey_Sync::get_active_promos(40);
        $compose_default_day = $today->format('Y-m-d');
        if (!empty($_GET['compose_day']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_GET['compose_day'])) {
            $compose_default_day = sanitize_text_field(wp_unslash($_GET['compose_day']));
        }

        include MGW_SOCIAL_DIR . 'admin/views/calendar.php';
    }

    /**
     * Small platform badge markup for planner tiles.
     */
    public static function platform_icons(array $platforms) {
        $html = '';
        foreach ($platforms as $p) {
            $p = strtolower($p);
            if ($p === 'facebook' || $p === 'fb') {
                $html .= '<span class="mgw-plat mgw-plat-fb" title="Facebook" aria-label="Facebook">f</span>';
            } elseif ($p === 'instagram' || $p === 'ig') {
                $html .= '<span class="mgw-plat mgw-plat-ig" title="Instagram" aria-label="Instagram"></span>';
            }
        }
        return $html;
    }

    public static function choice_badge($source_ref) {
        $parsed = MGW_Social_Content_Engine::parse_choice_ref($source_ref);
        if (!$parsed) {
            return '';
        }
        return '<span class="mgw-choice-badge">Option ' . esc_html($parsed['option']) . '</span>';
    }

    public static function render_promos() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $promos = MGW_Social_Lipsey_Sync::get_active_promos(100);
        $last = get_option('mgw_social_lipsey_last_sync', '');
        include MGW_SOCIAL_DIR . 'admin/views/promotions.php';
    }

    public static function render_reshares() {
        if (!current_user_can('manage_options')) {
            return;
        }
        // Seed defaults once.
        if (get_option('mgw_social_watch_pages', null) === null) {
            MGW_Social_Reshare::save_pages(MGW_Social_Reshare::default_pages());
        }
        $candidates = MGW_Social_Repost_Discover::list_candidates(40);
        $repost_synced = get_option('mgw_social_repost_synced_at', '');
        include MGW_SOCIAL_DIR . 'admin/views/reshares.php';
    }


    public static function render_style() {
        if (!current_user_can('manage_options')) {
            return;
        }
        MGW_Social_Style_Bank::seed_defaults_if_empty();
        $examples = MGW_Social_Style_Bank::list_examples(60);
        $voice = MGW_Social_Style_Bank::get_voice_card();
        $count = MGW_Social_Style_Bank::count_active();
        include MGW_SOCIAL_DIR . 'admin/views/style-bank.php';
    }

    public static function render_settings() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $settings = get_option('mgw_social_settings', []);
        include MGW_SOCIAL_DIR . 'admin/views/settings.php';
    }

    public static function save_settings() {
        self::verify();
        $opts = get_option('mgw_social_settings', []);
        $fields = [
            'ai_provider',
            'openai_api_key',
            'openai_model',
            'gemini_api_key',
            'gemini_model',
            'anthropic_api_key',
            'anthropic_model',
            'meta_page_id',
            'meta_ig_user_id',
            'meta_page_token',
            'lipsey_cms_token',
            'posts_per_week',
        ];
        if (empty($_POST['ai_provider'])) {
            $has_ai = !empty($opts['openai_api_key']) || !empty($opts['gemini_api_key']) || !empty($opts['anthropic_api_key']);
            $opts['ai_provider'] = $has_ai ? 'auto' : 'templates';
        }
        foreach ($fields as $f) {
            if (isset($_POST[$f])) {
                $opts[$f] = sanitize_text_field(wp_unslash($_POST[$f]));
            }
        }
        if (isset($opts['posts_per_week'])) {
            $opts['posts_per_week'] = (string) max(3, min(5, (int) $opts['posts_per_week']));
        }
        // Allow multiline token paste.
        if (isset($_POST['meta_page_token'])) {
            $opts['meta_page_token'] = preg_replace('/\s+/', '', wp_unslash($_POST['meta_page_token']));
        }
        update_option('mgw_social_settings', $opts);
        self::redirect('mgw-social-settings', 'settings_saved');
    }

    public static function action_sync_lipsey() {
        self::verify();
        $result = MGW_Social_Lipsey_Sync::sync();
        $args = $result['ok']
            ? ['lipsey_ok' => 1, 'upserted' => (int) $result['upserted']]
            : ['lipsey_err' => rawurlencode($result['error'])];
        self::redirect('mgw-social-promos', null, $args);
    }

    public static function action_sync_industry() {
        self::verify();
        $result = MGW_Social_Industry_Visuals::sync();
        $msg = sprintf(
            'Industry visuals sync: %d added, %d skipped. Pool size: %d.',
            (int) $result['added'],
            (int) $result['skipped'],
            MGW_Social_Industry_Visuals::count_active()
        );
        if (!empty($result['errors'])) {
            $msg .= ' Notes: ' . implode('; ', $result['errors']);
        }
        $args = array_merge(
            self::planner_return_args_from_post(),
            ['mgw_msg' => rawurlencode($msg)]
        );
        self::redirect('mgw-social', null, $args);
    }

    public static function action_generate_week() {
        self::verify();
        $result = MGW_Social_Content_Engine::generate_next_week();
        $args = array_merge(self::planner_return_args_from_post(), self::generation_redirect_args($result));
        if (!empty($result['week_start'])) {
            // Show the Sunday of the generated Monday week.
            try {
                $mon = MGW_Social_Content_Engine::parse_week_start($result['week_start']);
                if ($mon) {
                    $sun = clone $mon;
                    $sun->modify('-1 day');
                    $args['week'] = $sun->format('Y-m-d');
                    $args['view'] = 'week';
                }
            } catch (Exception $e) {
                $args['week'] = $result['week_start'];
            }
        }
        self::redirect('mgw-social', null, $args);
    }

    public static function action_regenerate_week() {
        self::verify();
        $week = isset($_POST['week_start']) ? sanitize_text_field(wp_unslash($_POST['week_start'])) : '';
        $result = MGW_Social_Content_Engine::regenerate_week_drafts($week);
        $args = array_merge(self::planner_return_args_from_post(), self::generation_redirect_args($result));
        if (!empty($result['week_start'])) {
            $mon = MGW_Social_Content_Engine::parse_week_start($result['week_start']);
            if ($mon) {
                $sun = clone $mon;
                $sun->modify('-1 day');
                $args['week'] = $sun->format('Y-m-d');
            }
        } elseif ($week) {
            $mon = MGW_Social_Content_Engine::parse_week_start($week);
            if ($mon) {
                $sun = clone $mon;
                $sun->modify('-1 day');
                $args['week'] = $sun->format('Y-m-d');
            }
        }
        $args['view'] = 'week';
        self::redirect('mgw-social', null, $args);
    }

    public static function action_regenerate_day() {
        self::verify();
        $day = isset($_POST['day']) ? sanitize_text_field(wp_unslash($_POST['day'])) : '';
        $result = MGW_Social_Content_Engine::regenerate_day($day);
        $args = array_merge(self::planner_return_args_from_post(), self::generation_redirect_args($result));
        if ($day && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            try {
                $d = DateTime::createFromFormat('Y-m-d', $day, mgw_social_timezone());
                if ($d) {
                    $dow = (int) $d->format('w');
                    $sun = clone $d;
                    if ($dow !== 0) {
                        $sun->modify('-' . $dow . ' days');
                    }
                    $args['week'] = $sun->format('Y-m-d');
                    $args['view'] = 'week';
                }
            } catch (Exception $e) {
                // keep planner args
            }
        }
        self::redirect('mgw-social', null, $args);
    }

    public static function action_compose_post() {
        self::verify();
        $result = MGW_Social_Composer::create([
            'mode' => isset($_POST['compose_mode']) ? sanitize_key(wp_unslash($_POST['compose_mode'])) : 'topic',
            'day' => isset($_POST['compose_day']) ? sanitize_text_field(wp_unslash($_POST['compose_day'])) : '',
            'scheduled_local' => isset($_POST['scheduled_local']) ? sanitize_text_field(wp_unslash($_POST['scheduled_local'])) : '',
            'topic' => isset($_POST['compose_topic']) ? wp_unslash($_POST['compose_topic']) : '',
            'preset' => isset($_POST['compose_preset']) ? sanitize_key(wp_unslash($_POST['compose_preset'])) : '',
            'promo_id' => isset($_POST['promo_id']) ? absint($_POST['promo_id']) : 0,
            'url' => isset($_POST['compose_url']) ? esc_url_raw(wp_unslash($_POST['compose_url'])) : '',
            'lock' => !empty($_POST['compose_lock']),
            'needs_time' => empty($_POST['scheduled_local']),
        ]);
        $args = self::planner_return_args_from_post();
        if (is_wp_error($result)) {
            $args['gen_err'] = rawurlencode($result->get_error_message());
            $args['compose'] = '1';
            self::redirect('mgw-social', null, $args);
            return;
        }
        $args['post_id'] = (int) $result['id'];
        $args['view'] = 'week';
        if (!empty($result['scheduled_at'])) {
            try {
                $dt = new DateTime($result['scheduled_at'], new DateTimeZone('UTC'));
                $dt->setTimezone(mgw_social_timezone());
                $dow = (int) $dt->format('w');
                $sun = clone $dt;
                $sun->setTime(0, 0, 0);
                if ($dow !== 0) {
                    $sun->modify('-' . $dow . ' days');
                }
                $args['week'] = $sun->format('Y-m-d');
            } catch (Exception $e) {
                // keep
            }
        }
        if (!empty($result['warning'])) {
            $args['gen_warn'] = rawurlencode($result['warning']);
        }
        $args['mgw_msg'] = rawurlencode('Draft added — edit, then approve when ready.');
        self::redirect('mgw-social', null, $args);
    }

    public static function action_add_lipsey_planner() {
        self::verify();
        $promo_id = isset($_POST['promo_id']) ? absint($_POST['promo_id']) : 0;
        $day = isset($_POST['compose_day']) ? sanitize_text_field(wp_unslash($_POST['compose_day'])) : '';
        $scheduled_local = isset($_POST['scheduled_local']) ? sanitize_text_field(wp_unslash($_POST['scheduled_local'])) : '';
        if ($day === '') {
            $day = (new DateTime('now', mgw_social_timezone()))->format('Y-m-d');
        }
        $result = MGW_Social_Composer::add_lipsey_promo($promo_id, $day, $scheduled_local);
        if (is_wp_error($result)) {
            self::redirect('mgw-social-promos', null, ['lipsey_err' => rawurlencode($result->get_error_message())]);
            return;
        }
        $args = [
            'view' => 'week',
            'post_id' => (int) $result['id'],
            'mgw_msg' => rawurlencode('Lipsey promo added to planner as a draft.'),
        ];
        if (!empty($result['warning'])) {
            $args['gen_warn'] = rawurlencode($result['warning']);
        }
        if (!empty($result['scheduled_at'])) {
            try {
                $dt = new DateTime($result['scheduled_at'], new DateTimeZone('UTC'));
                $dt->setTimezone(mgw_social_timezone());
                $dow = (int) $dt->format('w');
                $sun = clone $dt;
                $sun->setTime(0, 0, 0);
                if ($dow !== 0) {
                    $sun->modify('-' . $dow . ' days');
                }
                $args['week'] = $sun->format('Y-m-d');
            } catch (Exception $e) {
                // keep
            }
        }
        self::redirect('mgw-social', null, $args);
    }

    private static function planner_return_args_from_post() {
        $view = isset($_POST['planner_view']) ? sanitize_key(wp_unslash($_POST['planner_view'])) : 'week';
        if (!in_array($view, ['week', 'month'], true)) {
            $view = 'week';
        }
        $args = ['view' => $view];
        if (!empty($_POST['planner_week'])) {
            $args['week'] = sanitize_text_field(wp_unslash($_POST['planner_week']));
        }
        if (!empty($_POST['planner_month'])) {
            $args['month'] = sanitize_text_field(wp_unslash($_POST['planner_month']));
        }
        return $args;
    }

    private static function generation_redirect_args(array $result) {
        $args = [
            'gen_created' => (int) ($result['created'] ?? 0),
            'gen_updated' => (int) ($result['updated'] ?? 0),
            'gen_skipped' => (int) ($result['skipped'] ?? 0),
        ];
        if (!empty($result['week_start'])) {
            $args['gen_week'] = $result['week_start'];
        }
        if (!empty($result['warning'])) {
            $args['gen_warn'] = rawurlencode($result['warning']);
        }
        if (empty($result['ok']) && !empty($result['error'])) {
            $args['gen_err'] = rawurlencode($result['error']);
        }
        return $args;
    }

    public static function action_queue() {
        self::verify();
        global $wpdb;
        $table = MGW_Social_Database::queue_table();
        $id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $do = isset($_POST['queue_action']) ? sanitize_key($_POST['queue_action']) : '';
        $week = isset($_POST['week_start']) ? sanitize_text_field(wp_unslash($_POST['week_start'])) : '';
        $redirect_extra = self::planner_return_args_from_post();

        if ($do === 'approve_all') {
            $monday = MGW_Social_Content_Engine::parse_week_start($week ?: MGW_Social_Content_Engine::current_week_monday()->format('Y-m-d'));
            if ($monday) {
                $bounds = MGW_Social_Content_Engine::week_bounds_utc($monday);
                // Approve every draft this week (A and B). Change times first if you want them staggered.
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$table}
                     SET status = 'scheduled', updated_at = %s
                     WHERE status = 'draft'
                       AND scheduled_at >= %s AND scheduled_at < %s",
                    current_time('mysql'),
                    $bounds['start'],
                    $bounds['end']
                ));
                $sun = clone $monday;
                $sun->modify('-1 day');
                $redirect_extra['week'] = $sun->format('Y-m-d');
                $redirect_extra['view'] = 'week';
            }
            self::redirect('mgw-social', 'approved_all', $redirect_extra);
            return;
        }

        if (!$id) {
            self::redirect('mgw-social', 'missing_id', $redirect_extra);
            return;
        }

        $data = ['updated_at' => current_time('mysql')];
        if (isset($_POST['caption'])) {
            $data['caption'] = MGW_Social_Content_Engine::polish_caption(wp_kses_post(wp_unslash($_POST['caption'])));
        }
        if (isset($_POST['image_url'])) {
            $data['image_url'] = esc_url_raw(wp_unslash($_POST['image_url']));
        }
        if (isset($_POST['scheduled_local']) && $_POST['scheduled_local'] !== '') {
            $utc = self::local_datetime_to_utc(sanitize_text_field(wp_unslash($_POST['scheduled_local'])));
            if ($utc) {
                $data['scheduled_at'] = $utc;
            }
        }

        if ($do === 'approve') {
            $data['status'] = 'scheduled';
            $wpdb->update($table, $data, ['id' => $id]);
            $redirect_extra['post_id'] = $id;
            $conflicts = MGW_Social_Queue::conflicts_same_hour($data['scheduled_at'] ?? (MGW_Social_Queue::get($id)['scheduled_at'] ?? ''), $id);
            if ($conflicts) {
                $redirect_extra['gen_warn'] = rawurlencode('Approved, but another post shares this hour — consider staggering times.');
            }
        } elseif ($do === 'reject') {
            $wpdb->update($table, ['status' => 'rejected', 'updated_at' => current_time('mysql')], ['id' => $id]);
            // Rejected posts leave the lineup; don't keep selecting them.
        } elseif ($do === 'save') {
            $wpdb->update($table, $data, ['id' => $id]);
            $redirect_extra['post_id'] = $id;
            $row_after = MGW_Social_Queue::get($id);
            if ($row_after) {
                $conflicts = MGW_Social_Queue::conflicts_same_hour($row_after['scheduled_at'], $id);
                if ($conflicts) {
                    $redirect_extra['gen_warn'] = rawurlencode('Saved. Warning: another post is already in this hour.');
                }
            }
        } elseif ($do === 'lock') {
            MGW_Social_Queue::set_locked($id, true);
            $redirect_extra['post_id'] = $id;
            self::redirect('mgw-social', 'locked', $redirect_extra);
            return;
        } elseif ($do === 'unlock') {
            MGW_Social_Queue::set_locked($id, false);
            $redirect_extra['post_id'] = $id;
            self::redirect('mgw-social', 'unlocked', $redirect_extra);
            return;
        } elseif ($do === 'duplicate') {
            $dup_local = isset($_POST['duplicate_local']) ? sanitize_text_field(wp_unslash($_POST['duplicate_local'])) : '';
            $dup_utc = $dup_local !== '' ? self::local_datetime_to_utc($dup_local) : null;
            $new_id = MGW_Social_Queue::duplicate($id, $dup_utc ?: null);
            if (is_wp_error($new_id)) {
                self::redirect('mgw-social', null, array_merge($redirect_extra, [
                    'post_id' => $id,
                    'gen_err' => rawurlencode($new_id->get_error_message()),
                ]));
                return;
            }
            $redirect_extra['post_id'] = (int) $new_id;
            self::redirect('mgw-social', 'duplicated', $redirect_extra);
            return;
        }

        self::redirect('mgw-social', 'queue_updated', $redirect_extra);
    }

    /**
     * Convert datetime-local value (America/Chicago) to UTC MySQL datetime.
     */
    public static function local_datetime_to_utc($local) {
        return MGW_Social_Queue::local_datetime_to_utc($local);
    }

    /**
     * UTC MySQL -> value for datetime-local input in Central time.
     */
    public static function utc_to_local_input($utc_mysql) {
        return MGW_Social_Queue::utc_to_local_input($utc_mysql);
    }

    public static function action_test_meta() {
        self::verify();
        $result = MGW_Social_Meta_Publish::test_connection();
        if (is_wp_error($result)) {
            self::redirect('mgw-social-settings', null, ['meta_err' => rawurlencode($result->get_error_message())]);
            return;
        }
        self::redirect('mgw-social-settings', null, ['meta_ok' => rawurlencode($result['name'] ?? $result['id'])]);
    }

    public static function action_publish_now() {
        self::verify();
        $results = MGW_Social_Meta_Publish::publish_due();
        $args = array_merge(self::planner_return_args_from_post(), ['pub_count' => count($results)]);
        self::redirect('mgw-social', null, $args);
    }

    public static function action_queue_reshare() {
        self::verify();
        $url = isset($_POST['post_url']) ? wp_unslash($_POST['post_url']) : '';
        $name = isset($_POST['source_name']) ? sanitize_text_field(wp_unslash($_POST['source_name'])) : '';
        $id = MGW_Social_Reshare::queue_post_url($url, $name);
        if (is_wp_error($id)) {
            self::redirect('mgw-social-reshares', null, ['reshare_err' => rawurlencode($id->get_error_message())]);
            return;
        }
        self::redirect('mgw-social-reshares', null, ['reshare_ok' => (int) $id]);
    }

    public static function action_save_watch_pages() {
        self::verify();
        $raw = isset($_POST['watch_pages']) ? wp_unslash($_POST['watch_pages']) : '';
        $lines = preg_split('/\r\n|\r|\n/', $raw);
        $pages = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line, 2));
            $name = $parts[0];
            $url = $parts[1] ?? '';
            if ($url === '' && preg_match('#https?://#', $name)) {
                $url = $name;
                $name = 'Manufacturer';
            }
            if ($url === '') {
                continue;
            }
            $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
            $slug = $path !== '' ? basename($path) : '';
            $pages[] = [
                'name' => sanitize_text_field($name),
                'url' => esc_url_raw($url),
                'slug' => sanitize_title($slug),
            ];
        }
        MGW_Social_Reshare::save_pages($pages);
        self::redirect('mgw-social-reshares', null, ['pages_saved' => 1]);
    }


    public static function action_sync_style() {
        self::verify();
        $rss = MGW_Social_Style_Bank::sync_from_rss();
        $ig = MGW_Social_Style_Bank::sync_own_ig_captions();
        MGW_Social_Style_Bank::rebuild_voice_card();
        $msg = sprintf('Style bank: %d RSS added, %d IG captions. Active examples: %d.', (int)$rss['added'], (int)$ig['added'], MGW_Social_Style_Bank::count_active());
        self::redirect('mgw-social-style', null, ['mgw_msg' => rawurlencode($msg)]);
    }

    public static function action_save_style_example() {
        self::verify();
        $body = isset($_POST['style_body']) ? wp_unslash($_POST['style_body']) : '';
        $hook = isset($_POST['hook_type']) ? sanitize_key(wp_unslash($_POST['hook_type'])) : '';
        $gold = !empty($_POST['is_gold']);
        $id = MGW_Social_Style_Bank::add_example($body, 'paste', 'Manual', '', $hook, $gold);
        if ($id) {
            MGW_Social_Style_Bank::rebuild_voice_card();
            self::redirect('mgw-social-style', null, ['mgw_msg' => rawurlencode('Saved style example #' . $id)]);
        }
        self::redirect('mgw-social-style', null, ['mgw_msg' => rawurlencode('Could not save example (too short or duplicate).')]);
    }

    public static function action_style_toggle() {
        self::verify();
        $id = isset($_POST['example_id']) ? absint($_POST['example_id']) : 0;
        $do = isset($_POST['style_action']) ? sanitize_key($_POST['style_action']) : '';
        if ($id && $do === 'deactivate') {
            MGW_Social_Style_Bank::set_active($id, false);
        } elseif ($id && $do === 'activate') {
            MGW_Social_Style_Bank::set_active($id, true);
        } elseif ($id && $do === 'gold') {
            MGW_Social_Style_Bank::set_gold($id, true);
        } elseif ($id && $do === 'ungold') {
            MGW_Social_Style_Bank::set_gold($id, false);
        }
        MGW_Social_Style_Bank::rebuild_voice_card();
        self::redirect('mgw-social-style', 'style_updated');
    }

    public static function action_sync_repost() {
        self::verify();
        $r = MGW_Social_Repost_Discover::sync();
        $msg = sprintf('Repost sync: %d added, %d skipped.', (int)$r['added'], (int)$r['skipped']);
        self::redirect('mgw-social-reshares', null, ['mgw_msg' => rawurlencode($msg)]);
    }

    public static function action_queue_candidate() {
        self::verify();
        $id = isset($_POST['candidate_id']) ? absint($_POST['candidate_id']) : 0;
        $qid = MGW_Social_Repost_Discover::queue_candidate_id($id);
        if (is_wp_error($qid)) {
            self::redirect('mgw-social-reshares', null, ['reshare_err' => rawurlencode($qid->get_error_message())]);
            return;
        }
        self::redirect('mgw-social-reshares', null, ['reshare_ok' => (int) $qid]);
    }

    private static function verify() {
        if (!current_user_can('manage_options')) {
            wp_die('Forbidden');
        }
        check_admin_referer('mgw_social_action');
    }

    private static function redirect($page, $msg = null, $extra = []) {
        $args = array_merge(['page' => $page], $extra);
        if ($msg) {
            $args['mgw_msg'] = $msg;
        }
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
        exit;
    }

    public static function format_local($utc_mysql) {
        if (!$utc_mysql) {
            return '';
        }
        try {
            $dt = new DateTime($utc_mysql, new DateTimeZone('UTC'));
            $dt->setTimezone(mgw_social_timezone());
            return $dt->format('D M j, g:ia T');
        } catch (Exception $e) {
            return $utc_mysql;
        }
    }
}
