<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Pick images for social posts and return metadata so captions can match the visual.
 *
 * Priority (non-Lipsey):
 * 1) Real WooCommerce product photos (MGW sells these — topic is clear)
 * 2) Filtered industry / own photos that are clearly firearms-related
 * 3) Plugin stock last
 */
class MGW_Social_Visuals {

    /** @var array<string, true> */
    private static $used = [];

    public static function reset_week() {
        self::$used = [];
    }

    /** @return array<string, true> */
    public static function used_map() {
        return self::$used;
    }

    public static function mark_used($url) {
        $url = set_url_scheme((string) $url, 'https');
        if ($url !== '') {
            self::$used[$url] = true;
        }
    }

    /**
     * @return array{url:string,credit:string,kind:string,title:string,product_id:int,topic:string}
     */
    public static function pick_for_slot($preferred, $pillar, $slot_key = '') {
        $preferred = is_string($preferred) ? trim($preferred) : '';
        if ($preferred !== '' && preg_match('#^https?://#i', $preferred)) {
            $url = set_url_scheme(esc_url_raw($preferred), 'https');
            self::mark_used($url);
            return [
                'url' => $url,
                'credit' => '',
                'kind' => 'preferred',
                'title' => '',
                'product_id' => 0,
                'topic' => $pillar,
            ];
        }

        // Product-first: caption can name the exact item.
        $product = self::pick_product_meta($pillar);
        if ($product) {
            return $product;
        }

        if (class_exists('MGW_Social_Industry_Visuals')) {
            $kinds = ['industry', 'own_ig', 'own_fb'];
            $pick = MGW_Social_Industry_Visuals::pick_relevant($kinds, $pillar);
            if ($pick && !empty($pick['url'])) {
                return [
                    'url' => $pick['url'],
                    'credit' => (string) ($pick['credit'] ?? ''),
                    'kind' => (string) ($pick['kind'] ?? 'industry'),
                    'title' => (string) ($pick['title'] ?? ''),
                    'product_id' => 0,
                    'topic' => self::topic_from_text(($pick['title'] ?? '') . ' ' . $pillar),
                ];
            }
        }

        $url = self::pillar_stock_url($pillar, $slot_key);
        return [
            'url' => $url,
            'credit' => '',
            'kind' => 'stock',
            'title' => '',
            'product_id' => 0,
            'topic' => $pillar,
        ];
    }

    public static function ensure_image_url($preferred, $pillar, $slot_key = '') {
        $pick = self::pick_for_slot($preferred, $pillar, $slot_key);
        return $pick['url'];
    }

    /**
     * @return array|null
     */
    private static function pick_product_meta($pillar) {
        if (!taxonomy_exists('product_cat')) {
            return null;
        }

        $cats = self::pillar_categories($pillar);
        shuffle($cats);

        foreach ($cats as $slug) {
            $row = self::query_product_row($slug, $pillar);
            if ($row) {
                return $row;
            }
        }

        return self::query_product_row('', $pillar);
    }

    /**
     * @return array|null
     */
    private static function query_product_row($category_slug, $pillar = '') {
        global $wpdb;

        $tax_join = '';
        $tax_where = '';
        if ($category_slug !== '') {
            $term = get_term_by('slug', $category_slug, 'product_cat');
            if (!$term || is_wp_error($term)) {
                return null;
            }
            $tax_join = "
                INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
                INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
            ";
            $tax_where = $wpdb->prepare(' AND tt.taxonomy = %s AND tt.term_id = %d ', 'product_cat', (int) $term->term_id);
        }

        $sql = "
            SELECT p.ID, p.post_title, pm.meta_value AS thumb_id
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_thumbnail_id'
            {$tax_join}
            WHERE p.post_type = 'product'
              AND p.post_status = 'publish'
              AND pm.meta_value <> ''
              {$tax_where}
            ORDER BY RAND()
            LIMIT 50
        ";

        $rows = $wpdb->get_results($sql, ARRAY_A);
        if (empty($rows)) {
            return null;
        }

        foreach ($rows as $row) {
            $url = wp_get_attachment_url((int) $row['thumb_id']);
            if (!$url) {
                continue;
            }
            $url = set_url_scheme($url, 'https');
            if (isset(self::$used[$url])) {
                continue;
            }
            $title = html_entity_decode(wp_strip_all_tags((string) $row['post_title']), ENT_QUOTES | ENT_HTML5);
            // Skip junk / non-visual titles.
            if ($title === '' || strlen($title) < 4) {
                continue;
            }
            $topic = self::topic_from_text($title . ' ' . $category_slug);
            // FFL-transfer posts must show an actual firearm, not mounts/optics/parts.
            if ($pillar === 'store_service' && !in_array($topic, ['handgun', 'rifle'], true)) {
                if (!preg_match('/\b(rifle|pistol|handgun|shotgun|revolver|carbine|firearm)\b/i', $title)) {
                    continue;
                }
                $topic = self::topic_from_text($title);
            }
            self::mark_used($url);
            return [
                'url' => esc_url_raw($url),
                'credit' => '',
                'kind' => 'product',
                'title' => $title,
                'product_id' => (int) $row['ID'],
                'topic' => $topic,
            ];
        }

        return null;
    }

    public static function topic_from_text($text) {
        $t = strtolower((string) $text);
        $map = [
            'optic' => ['optic', 'sight', 'red dot', 'scope', 'holosun', 'aimpoint', 'eotech', 'vortex', 'leupold'],
            'handgun' => ['handgun', 'pistol', 'glock', '1911', 'revolver', 'fn 509', 'fn 502', 'sig sauer p'],
            'rifle' => ['rifle', 'carbine', 'ar-15', 'ar15', 'ak-', 'shotgun', 'firearm'],
            'mag' => ['magazine', 'pmag', 'magpul mag'],
            'ammo' => ['ammunition', 'ammo', 'cartridge', '9mm', '5.56', '.223'],
            'holster' => ['holster', 'kydex', 'owb', 'iwb'],
            'parts' => ['trigger', 'handguard', 'barrel', 'muzzle', 'grip', 'stock', 'parts'],
            'gear' => ['sling', 'light', 'bipod', 'gear', 'case'],
            'range' => ['range', 'muzzle blast', 'shooting', 'training'],
        ];
        foreach ($map as $topic => $needles) {
            foreach ($needles as $n) {
                if (strpos($t, $n) !== false) {
                    return $topic;
                }
            }
        }
        return 'gear';
    }

    private static function pillar_categories($pillar) {
        $map = [
            'education' => ['optics', 'gun-parts', 'gun-cleaning-kits', 'reloading', 'gear'],
            'soft_catalog' => ['new-arrivals', 'handguns', 'rifles', 'firearms', 'optics', 'magazines'],
            'store_service' => ['handguns', 'rifles', 'firearms', 'shotguns'],
            'brand' => ['optics', 'handguns', 'rifles', 'firearms', 'gear'],
            'community' => ['firearms', 'handguns', 'rifles', 'optics', 'gear'],
            'lipsey_promo' => ['new-arrivals', 'firearms', 'handguns', 'rifles'],
        ];
        return isset($map[$pillar]) ? $map[$pillar] : ['firearms', 'optics', 'gear', 'new-arrivals'];
    }

    private static function pillar_stock_url($pillar, $slot_key = '') {
        $map = [
            'education' => ['optics.jpg', 'gear.jpg', 'reloading.jpg'],
            'soft_catalog' => ['guns.jpg', 'gun-parts.jpg', 'magazines.jpg', 'ammunition.jpg'],
            'store_service' => ['guns.jpg', 'brands.jpg', 'gear.jpg'],
            'brand' => ['brands.jpg', 'guns.jpg', 'optics.jpg'],
            'community' => ['guns.jpg', 'outdoors.jpg', 'gear.jpg'],
            'lipsey_promo' => ['sale.jpg', 'guns.jpg', 'brands.jpg'],
        ];
        $files = isset($map[$pillar]) ? $map[$pillar] : ['guns.jpg', 'gear.jpg'];
        $idx = 0;
        if ($slot_key !== '' && preg_match('/(\d+)/', (string) $slot_key, $m)) {
            $idx = ((int) $m[1]) % count($files);
        }
        $file = $files[$idx];
        if (!file_exists(MGW_SOCIAL_DIR . 'assets/visuals/' . $file)) {
            $file = 'guns.jpg';
        }
        $url = set_url_scheme(MGW_SOCIAL_URL . 'assets/visuals/' . rawurlencode($file), 'https');
        self::mark_used($url);
        return $url;
    }
}
