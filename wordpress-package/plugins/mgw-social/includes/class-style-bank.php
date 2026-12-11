<?php
if (!defined('ABSPATH')) { exit; }

class MGW_Social_Style_Bank {
    public static function table() { return MGW_Social_Database::style_examples_table(); }

    public static function default_feeds() {
        return [
            ['name' => 'The Firearm Blog', 'url' => 'https://www.thefirearmblog.com/blog/feed/'],
            ['name' => 'RECOIL', 'url' => 'https://www.recoilweb.com/feed'],
            ['name' => 'Outdoor Life', 'url' => 'https://www.outdoorlife.com/feed/'],
            ['name' => 'FN America', 'url' => 'https://fnamerica.com/feed/'],
        ];
    }

    public static function seed_defaults_if_empty() {
        global $wpdb;
        $table = self::table();
        if ((int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}") > 0) return 0;
        $samples = [
            ['hook' => 'local', 'body' => "Huntsville folks, tired of big-box runaround?\n\nI built Modular Gunworks to get closer to the source and pass better discounts your way. Message us with what you're hunting for."],
            ['hook' => 'promo', 'body' => "Manufacturer rebate worth a look through Modular Gunworks.\n\nMessage us for details/eligibility. We'll tell you straight. Huntsville, AL."],
            ['hook' => 'education', 'body' => "Quick tip: a solid optic mount beats guessing at the range.\n\nNeed a bore sight or mount check? Call/text or message us."],
            ['hook' => 'humor', 'body' => "Safe queens collect dust. Function-checked guns collect brass.\n\nIf you're wrenching on a setup, we can help with parts. Message Modular Gunworks."],
            ['hook' => 'ffl', 'body' => "Bought online and need an FFL transfer in North Alabama?\n\nLicensed FFL in Huntsville. We handle the paperwork. Message us or call/text."],
        ];
        $added = 0;
        foreach ($samples as $s) {
            if (self::add_example($s['body'], 'seed', 'Modular Gunworks', '', $s['hook'], true) > 0) $added++;
        }
        return $added;
    }

    public static function add_example($body, $source = 'paste', $author = '', $url = '', $hook_type = '', $is_gold = false) {
        global $wpdb;
        $body = trim(wp_strip_all_tags((string) $body));
        if (class_exists('MGW_Social_Content_Engine')) {
            $body = MGW_Social_Content_Engine::polish_caption($body);
        }
        if ($body === '' || strlen($body) < 20) return 0;
        $external_id = substr(hash('sha256', strtolower($body)), 0, 40);
        $table = self::table();
        if ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE external_id = %s", $external_id))) return 0;
        $now = current_time('mysql');
        $wpdb->insert($table, [
            'external_id' => $external_id,
            'source' => sanitize_key($source),
            'author' => sanitize_text_field($author),
            'url' => esc_url_raw($url),
            'body' => $body,
            'hook_type' => sanitize_key($hook_type),
            'tone_tags' => '',
            'is_gold' => $is_gold ? 1 : 0,
            'is_active' => 1,
            'synced_at' => $now,
            'created_at' => $now,
        ]);
        return (int) $wpdb->insert_id;
    }

    public static function sync_from_rss() {
        MGW_Social_Database::create_tables();
        $added = 0; $skipped = 0;
        foreach (self::default_feeds() as $feed) {
            $resp = wp_remote_get($feed['url'], ['timeout' => 25, 'headers' => ['User-Agent' => 'ModularGunworksSocial/1.5', 'Accept' => 'application/rss+xml, application/xml, text/xml, */*']]);
            if (is_wp_error($resp)) continue;
            $raw = wp_remote_retrieve_body($resp);
            if ($raw === '') continue;
            libxml_use_internal_errors(true);
            $xml = simplexml_load_string($raw);
            if (!$xml || !isset($xml->channel->item)) continue;
            $n = 0;
            foreach ($xml->channel->item as $item) {
                if ($n >= 10) break;
                $n++;
                $title = trim(wp_strip_all_tags((string) $item->title));
                $link = isset($item->link) ? esc_url_raw((string) $item->link) : '';
                $desc = '';
                if (isset($item->children('http://purl.org/rss/1.0/modules/content/')->encoded)) {
                    $desc = (string) $item->children('http://purl.org/rss/1.0/modules/content/')->encoded;
                } elseif (isset($item->description)) {
                    $desc = (string) $item->description;
                }
                $desc = preg_replace('/\s+/', ' ', trim(wp_strip_all_tags($desc)));
                if (strlen($desc) > 420) $desc = rtrim(substr($desc, 0, 417)) . '...';
                $text = trim($title . "\n\n" . $desc);
                if (!self::looks_firearms_related($text)) { $skipped++; continue; }
                if (self::add_example($text, 'rss', $feed['name'], $link, 'industry', false)) $added++; else $skipped++;
            }
        }
        self::rebuild_voice_card();
        update_option('mgw_social_style_synced_at', current_time('mysql'), false);
        return compact('added', 'skipped');
    }

    public static function sync_own_ig_captions($limit = 15) {
        $token = mgw_social_get_setting('meta_page_token', '');
        $ig_id = mgw_social_get_setting('meta_ig_user_id', '');
        if ($token === '' || $ig_id === '') return ['added' => 0];
        $url = add_query_arg(['fields' => 'id,caption,permalink', 'limit' => $limit, 'access_token' => $token], 'https://graph.facebook.com/v21.0/' . rawurlencode($ig_id) . '/media');
        $resp = wp_remote_get($url, ['timeout' => 30]);
        if (is_wp_error($resp)) return ['added' => 0];
        $data = json_decode(wp_remote_retrieve_body($resp), true);
        $added = 0;
        foreach ((array) ($data['data'] ?? []) as $m) {
            $cap = trim((string) ($m['caption'] ?? ''));
            if ($cap === '') continue;
            if (self::add_example($cap, 'own_ig', 'Modular Gunworks Instagram', (string) ($m['permalink'] ?? ''), 'own', true)) $added++;
        }
        if ($added) self::rebuild_voice_card();
        return compact('added');
    }

    public static function looks_firearms_related($text) {
        $t = strtolower((string) $text);
        foreach (['bluegill', 'fishing', 'recipe', 'stock market'] as $bad) {
            if (strpos($t, $bad) !== false) return false;
        }
        foreach (['rifle', 'pistol', 'firearm', 'gun', 'optic', 'holster', 'ammo', 'suppressor', 'shotgun', 'magpul', 'glock', 'ar-15', 'handgun', 'ffl', 'rebate'] as $good) {
            if (strpos($t, $good) !== false) return true;
        }
        return false;
    }

    public static function get_examples_for_prompt($pillar = '', $limit = 5) {
        global $wpdb;
        $table = self::table();
        $limit = max(1, min(12, (int) $limit));
        // Caption style must come from MGW voice examples — not TFB/FN press RSS dumps.
        $voice_sources = "source IN ('seed','paste','own_ig','own_fb','own')";
        $rows = $wpdb->get_results(
            "SELECT * FROM {$table} WHERE is_active = 1 AND {$voice_sources} ORDER BY is_gold DESC, id DESC LIMIT 80",
            ARRAY_A
        );
        if (empty($rows)) {
            self::seed_defaults_if_empty();
            $rows = $wpdb->get_results(
                "SELECT * FROM {$table} WHERE is_active = 1 AND {$voice_sources} ORDER BY is_gold DESC, id DESC LIMIT 80",
                ARRAY_A
            );
        }
        if (empty($rows)) {
            return [];
        }
        $gold = [];
        $rest = [];
        foreach ($rows as $row) {
            if (!empty($row['is_gold'])) {
                $gold[] = $row;
            } else {
                $rest[] = $row;
            }
        }
        shuffle($gold);
        shuffle($rest);
        return array_slice(array_merge($gold, $rest), 0, $limit);
    }

    public static function rebuild_voice_card() {
        // Only gold / owned MGW examples — RSS news makes the model sound like a wire feed.
        $examples = self::get_examples_for_prompt('', 8);
        $snippets = [];
        foreach ($examples as $ex) {
            $snippets[] = '- ' . substr(preg_replace('/\s+/', ' ', (string) $ex['body']), 0, 160);
        }
        $card = "Modular Gunworks LLC voice card:\n"
            . "- Local FFL in Huntsville / North Alabama; casual, direct, light humor; professional enough for firearms.\n"
            . "- Soft CTAs only: message us, call/text, shop the site. Never invent prices.\n"
            . "- Avoid brochure filler, 'Pictured:', 'In the industry feed', emoji spam, fake urgency.\n"
            . "- Write like a shop owner texting a regular, not a product catalog blurb or press release.\n"
            . "- Never use em dashes or en dashes in captions.\n"
            . "- Name the real asset in the slot, then add one local/useful angle (FFL, range tip, rebate help, North Alabama).\n"
            . "- Vary openers; do not reuse the same first line twice in one week.\n"
            . "- Soft-pedal veteran angle.\n"
            . "Example tones:\n" . implode("\n", array_slice($snippets, 0, 8));
        update_option('mgw_social_voice_card', $card, false);
        return $card;
    }

    public static function get_voice_card() {
        $card = get_option('mgw_social_voice_card', '');
        return $card !== '' ? $card : self::rebuild_voice_card();
    }

    public static function count_active() {
        global $wpdb;
        return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . self::table() . ' WHERE is_active = 1');
    }

    public static function list_examples($limit = 50) {
        global $wpdb;
        $limit = max(1, min(200, (int) $limit));
        return $wpdb->get_results('SELECT * FROM ' . self::table() . " ORDER BY is_gold DESC, id DESC LIMIT {$limit}", ARRAY_A);
    }

    public static function set_active($id, $active) {
        global $wpdb;
        $wpdb->update(self::table(), ['is_active' => $active ? 1 : 0], ['id' => (int) $id]);
    }

    public static function set_gold($id, $gold) {
        global $wpdb;
        $wpdb->update(self::table(), ['is_gold' => $gold ? 1 : 0], ['id' => (int) $id]);
    }
}
