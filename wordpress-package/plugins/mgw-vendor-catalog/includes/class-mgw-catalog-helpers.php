<?php
/**
 * Shared catalog helpers: categories, NFA, attributes, images, retail price.
 */
defined('ABSPATH') || exit;

class MGW_Catalog_Helpers {

    public static function top_to_slug($top) {
        $map = [
            'Ammunition' => 'ammunition',
            'Magazines' => 'magazines',
            'Firearms' => 'firearms',
            'Gun Parts' => 'gun-parts',
            'Gear' => 'gear',
            'Optics' => 'optics',
            'Reloading' => 'reloading',
            'Outdoors' => 'outdoors',
            'Clothing & Footwear' => 'gear',
            'Knives' => 'gear',
        ];
        return $map[$top] ?? strtolower(str_replace(' ', '-', (string) $top));
    }

    public static function sub_to_slug($top, $sub) {
        if (!$sub || !is_string($sub)) {
            return null;
        }
        $sub = trim($sub);
        $full_sub = $sub;
        if (strpos($sub, '|') !== false) {
            $sub = trim(explode('|', $sub)[0]);
        }
        $u = strtoupper($sub);
        if ($top === 'Ammunition') {
            if (strpos($u, 'RIMFIRE') !== false) {
                return 'rimfire';
            }
            if (strpos($u, 'HANDGUN') !== false) {
                return 'handgun';
            }
            if (strpos($u, 'RIFLE') !== false) {
                return 'rifle';
            }
            if (strpos($u, 'SHOTGUN') !== false) {
                return 'shotgun';
            }
        }
        if ($top === 'Magazines') {
            if (strpos($u, 'HANDGUN') !== false) {
                return 'handgun-magazines';
            }
            if (strpos($u, 'RIFLE') !== false) {
                return 'rifle-magazines';
            }
            if (strpos($u, 'SHOTGUN') !== false) {
                return 'shotgun-magazines';
            }
        }
        if ($top === 'Firearms') {
            if (strpos($u, 'HANDGUN') !== false) {
                return 'handguns';
            }
            if (strpos($u, 'SHORT BARREL') !== false && strpos($u, 'SHOTGUN') !== false) {
                return 'short-barreled-shotguns';
            }
            if (strpos($u, 'SHORT BARREL') !== false && strpos($u, 'RIFLE') !== false) {
                return 'short-barreled-rifles';
            }
            if (strpos($u, 'SUPPRESS') !== false || strpos($u, 'SILENCER') !== false) {
                return 'suppressors';
            }
            if (strpos($u, 'RIFLE') !== false) {
                return 'rifles';
            }
            if (strpos($u, 'SHOTGUN') !== false) {
                return 'shotguns';
            }
            if (strpos($u, 'LOWER') !== false) {
                return 'lowers';
            }
            if (strpos($u, 'USED') !== false) {
                return 'used-guns';
            }
            if (strpos($u, 'NFA') !== false) {
                return 'suppressors';
            }
        }
        if ($top === 'Gun Parts') {
            $segments = array_filter(array_map('trim', explode('|', $full_sub)));
            if (empty($segments)) {
                return null;
            }
            $candidate = end($segments);
            if (stripos($candidate, 'CSSI Exclusive') !== false) {
                return null;
            }
            $slug = sanitize_title($candidate);
            return $slug ?: null;
        }
        return null;
    }

    /**
     * @return array{parent_slug:string,sub_slug:?string,top:string}
     */
    public static function resolve_category($vendor, $category_key) {
        $category_key = is_string($category_key) ? trim($category_key) : '';
        $mapping = self::load_category_mapping($vendor);
        $map = ($category_key !== '' && isset($mapping[$category_key])) ? $mapping[$category_key] : null;

        if (!$map && $vendor === 'lipseys') {
            $map = self::lipseys_category_fallback($category_key);
        }

        if (!$map) {
            return [
                'top' => 'New Arrivals',
                'parent_slug' => 'new-arrivals',
                'sub_slug' => null,
            ];
        }
        $top = $map['top'] ?? 'New Arrivals';
        return [
            'top' => $top,
            'parent_slug' => self::top_to_slug($top),
            'sub_slug' => self::sub_to_slug($top, $map['sub'] ?? ''),
        ];
    }

    public static function load_category_mapping($vendor) {
        static $cache = [];
        $vendor = sanitize_key((string) $vendor);
        if (isset($cache[$vendor])) {
            return $cache[$vendor];
        }
        $path = '';
        if ($vendor === 'chattanooga') {
            $path = WP_PLUGIN_DIR . '/mgw-chattanooga-sync/includes/category-mapping.json';
        } elseif ($vendor === 'lipseys') {
            $base = defined('MGW_VENDOR_CATALOG_PATH') ? MGW_VENDOR_CATALOG_PATH : (WP_PLUGIN_DIR . '/mgw-vendor-catalog/');
            $path = $base . 'includes/category-mapping-lipseys.json';
        }
        $mapping = [];
        if ($path && is_readable($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);
            if (is_array($decoded)) {
                $mapping = $decoded;
            }
        }
        $cache[$vendor] = $mapping;
        return $mapping;
    }

    public static function lipseys_category_fallback($category_key) {
        $u = strtoupper((string) $category_key);
        if ($u === '') {
            return null;
        }
        if (strpos($u, 'HANDGUN') !== false || strpos($u, 'PISTOL') !== false) {
            return ['top' => 'Firearms', 'sub' => 'Handguns'];
        }
        // NFA subtypes before generic RIFLE/SHOTGUN — Lipsey uses "NFA - Short Barrel Rifle".
        if (strpos($u, 'SHORT BARREL') !== false && strpos($u, 'RIFLE') !== false) {
            return ['top' => 'Firearms', 'sub' => 'Short Barreled Rifles'];
        }
        if (strpos($u, 'SHORT BARREL') !== false && strpos($u, 'SHOTGUN') !== false) {
            return ['top' => 'Firearms', 'sub' => 'Short Barreled Shotguns'];
        }
        // Silencer *accessories* are parts — never dump into Firearms > Suppressors.
        if (strpos($u, 'ACCESSORY') !== false && (strpos($u, 'SILENCER') !== false || strpos($u, 'SUPPRESS') !== false)) {
            return ['top' => 'Gun Parts', 'sub' => 'Suppressors Accessories'];
        }
        if (strpos($u, 'NFA') !== false || strpos($u, 'SUPPRESS') !== false || strpos($u, 'SILENCER') !== false) {
            return ['top' => 'Firearms', 'sub' => 'Suppressors'];
        }
        if (strpos($u, 'RIFLE') !== false) {
            return ['top' => 'Firearms', 'sub' => 'Rifles'];
        }
        if (strpos($u, 'SHOTGUN') !== false) {
            return ['top' => 'Firearms', 'sub' => 'Shotguns'];
        }
        if (strpos($u, 'AMMO') !== false || strpos($u, 'AMMUNITION') !== false) {
            return ['top' => 'Ammunition', 'sub' => 'Ammunition'];
        }
        if (strpos($u, 'MAGAZINE') !== false || $u === 'MAG') {
            return ['top' => 'Magazines', 'sub' => 'Magazines'];
        }
        if (strpos($u, 'OPTIC') !== false || strpos($u, 'SCOPE') !== false) {
            return ['top' => 'Optics', 'sub' => 'Optics'];
        }
        if (strpos($u, 'RELOAD') !== false) {
            return ['top' => 'Reloading', 'sub' => 'Reloading'];
        }
        return ['top' => 'Gear', 'sub' => $category_key];
    }

    public static function assign_product_categories($product_id, $parent_slug, $sub_slug) {
        $product_id = (int) $product_id;
        $parent_term = get_term_by('slug', $parent_slug, 'product_cat');
        $term_ids = [];
        if ($parent_term) {
            $term_ids[] = (int) $parent_term->term_id;
            if ($sub_slug) {
                $child_term = self::get_or_create_subcategory($parent_term, $sub_slug);
                if ($child_term) {
                    $term_ids[] = (int) $child_term->term_id;
                }
            }
        }
        if (!empty($term_ids)) {
            wp_set_object_terms($product_id, $term_ids, 'product_cat');
        }
    }

    public static function get_or_create_subcategory($parent_term, $sub_slug, $sub_display_name = null) {
        if (!$parent_term || !$sub_slug) {
            return null;
        }
        $parent_id = (int) $parent_term->term_id;
        // Prefer a child of this parent — never reparent another tree's term (e.g. Firearms > Suppressors).
        $children = get_terms([
            'taxonomy' => 'product_cat',
            'hide_empty' => false,
            'parent' => $parent_id,
            'slug' => $sub_slug,
        ]);
        if (!is_wp_error($children) && !empty($children)) {
            return $children[0];
        }
        $existing = get_term_by('slug', $sub_slug, 'product_cat');
        if ($existing && (int) $existing->parent === $parent_id) {
            return $existing;
        }
        $name = $sub_display_name ?? ucfirst(str_replace('-', ' ', $sub_slug));
        $insert_slug = $sub_slug;
        if ($existing && (int) $existing->parent !== $parent_id) {
            // Slug already used under another parent; create a distinct child slug.
            $insert_slug = $parent_term->slug . '-' . $sub_slug;
            $again = get_terms([
                'taxonomy' => 'product_cat',
                'hide_empty' => false,
                'parent' => $parent_id,
                'slug' => $insert_slug,
            ]);
            if (!is_wp_error($again) && !empty($again)) {
                return $again[0];
            }
        }
        $t = wp_insert_term($name, 'product_cat', ['slug' => $insert_slug, 'parent' => $parent_id]);
        if (is_wp_error($t)) {
            if ($t->get_error_code() === 'term_exists') {
                $tid = (int) $t->get_error_data();
                return $tid ? get_term($tid, 'product_cat') : null;
            }
            return null;
        }
        return get_term($t['term_id'], 'product_cat');
    }

    /**
     * MAP that equals dealer cost is not retail (common Chattanooga feed bug).
     */
    public static function is_valid_map($map, $dealer_cost = 0) {
        $map_val = is_numeric($map) ? (float) $map : 0;
        $dealer = is_numeric($dealer_cost) ? (float) $dealer_cost : 0;
        if ($map_val <= 0) {
            return false;
        }
        if ($dealer > 0 && abs($map_val - $dealer) < 0.02) {
            return false;
        }
        return true;
    }

    /**
     * @return float Valid MAP or 0
     */
    public static function sanitize_map_price($map, $dealer_cost = 0) {
        return self::is_valid_map($map, $dealer_cost) ? (float) $map : 0.0;
    }

    /**
     * Shelf price from one dealer: MSRP when it is at or above that dealer's valid MAP, else MAP.
     *
     * @return float|null
     */
    public static function listing_price($msrp, $map, $dealer_cost = 0) {
        $resolved = self::resolve_retail_from_offer([
            'msrp' => $msrp,
            'map_price' => $map,
            'dealer_cost' => $dealer_cost,
        ]);
        return $resolved['price'];
    }

    /**
     * Shelf price for the chosen dealer only. Never dealer cost.
     *
     * @param array $offer
     * @return array{price:?float,msrp:float,map:float,source:?array}
     */
    public static function resolve_retail_from_offer($offer) {
        if (!is_array($offer)) {
            return [
                'price' => null,
                'msrp' => 0.0,
                'map' => 0.0,
                'source' => null,
            ];
        }
        $msrp = is_numeric($offer['msrp'] ?? null) ? (float) $offer['msrp'] : 0.0;
        $dealer = is_numeric($offer['dealer_cost'] ?? null) ? (float) $offer['dealer_cost'] : 0.0;
        $map = self::sanitize_map_price($offer['map_price'] ?? 0, $dealer);
        $price = null;
        if ($msrp > 0 && ($map <= 0 || $msrp + 0.001 >= $map)) {
            $price = $msrp;
        } elseif ($map > 0) {
            $price = $map;
        }
        return [
            'price' => $price,
            'msrp' => $msrp > 0 ? $msrp : 0.0,
            'map' => $map,
            'source' => $offer,
        ];
    }

    /**
     * Highest MSRP, else highest valid MAP, across offers.
     * The storefront uses resolve_retail_from_offer() on the chosen dealer instead.
     *
     * @param array[] $offers
     * @return array{price:?float,msrp:float,map:float,source:?array}
     */
    public static function resolve_retail_from_offers(array $offers) {
        $best_msrp = 0.0;
        $msrp_source = null;
        $best_map = 0.0;
        $map_source = null;

        foreach ($offers as $o) {
            if (!is_array($o)) {
                continue;
            }
            $msrp = is_numeric($o['msrp'] ?? null) ? (float) $o['msrp'] : 0.0;
            $map = is_numeric($o['map_price'] ?? null) ? (float) $o['map_price'] : 0.0;
            $dealer = is_numeric($o['dealer_cost'] ?? null) ? (float) $o['dealer_cost'] : 0.0;
            if ($msrp > $best_msrp) {
                $best_msrp = $msrp;
                $msrp_source = $o;
            }
            if (self::is_valid_map($map, $dealer) && $map > $best_map) {
                $best_map = $map;
                $map_source = $o;
            }
        }

        if ($best_msrp > 0 && $msrp_source) {
            $dealer = is_numeric($msrp_source['dealer_cost'] ?? null) ? (float) $msrp_source['dealer_cost'] : 0.0;
            return [
                'price' => $best_msrp,
                'msrp' => $best_msrp,
                'map' => self::sanitize_map_price($msrp_source['map_price'] ?? 0, $dealer),
                'source' => $msrp_source,
            ];
        }
        if ($best_map > 0 && $map_source) {
            return [
                'price' => $best_map,
                'msrp' => 0.0,
                'map' => $best_map,
                'source' => $map_source,
            ];
        }
        return [
            'price' => null,
            'msrp' => 0.0,
            'map' => 0.0,
            'source' => null,
        ];
    }

    public static function is_valid_image_url($url) {
        $url = is_string($url) ? trim($url) : '';
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $scheme = wp_parse_url($url, PHP_URL_SCHEME);
        return in_array($scheme, ['http', 'https'], true);
    }

    public static function is_nfa_vendor_category($cat_key) {
        if (!is_string($cat_key) || $cat_key === '') {
            return false;
        }
        $ck = $cat_key;
        // Accessories and sights are not NFA firearms.
        if (stripos($ck, 'Accessory-Silencer') === 0 || stripos($ck, 'Accessory-Suppress') === 0) {
            return false;
        }
        if (strcasecmp($ck, 'Suppressor Cleaners') === 0) {
            return false;
        }
        if (stripos($ck, 'Suppressors Accessories') === 0) {
            return false;
        }
        if (stripos($ck, 'Suppressor Height Sights') !== false) {
            return false;
        }
        if (stripos($ck, 'Short Barreled Rifle') !== false || stripos($ck, 'Short Barreled Rifles') !== false) {
            return true;
        }
        if (stripos($ck, 'Short Barreled Shotgun') !== false) {
            return true;
        }
        if (preg_match('/\bNFA\b/i', $ck)) {
            return true;
        }
        if (strcasecmp($ck, 'Suppressors') === 0) {
            return true;
        }
        if (stripos($ck, 'Suppressors|') === 0) {
            return true;
        }
        // "Suppressors and Parts" tree can include non-firearm parts; only treat exact suppressor firearm aisle as NFA.
        if (stripos($ck, 'Suppressors and Parts') === 0) {
            return false;
        }
        return false;
    }

    public static function nfa_hold_enabled() {
        if (defined('MGW_NFA_HOLD_ENABLED')) {
            return (bool) MGW_NFA_HOLD_ENABLED;
        }
        return false;
    }

    public static function apply_nfa_product_flags($product, $cat_key) {
        if (!$product || !is_a($product, 'WC_Product')) {
            return;
        }
        if (!self::is_nfa_vendor_category($cat_key)) {
            $product->delete_meta_data('_mgw_nfa_item');
            return;
        }
        $product->update_meta_data('_mgw_nfa_item', '1');
        $product->delete_meta_data('_mgw_nfa_hold');
        $term = get_term_by('slug', 'firearms', 'product_shipping_class');
        if ($term && !is_wp_error($term) && method_exists($product, 'set_shipping_class_id')) {
            $product->set_shipping_class_id((int) $term->term_id);
        }
    }

    public static function apply_filter_attributes($product, array $offer, $parent_slug) {
        if (!$product || !is_a($product, 'WC_Product')) {
            return;
        }
        $name = $product->get_name();
        $extra = MGW_Vendor_Offers::decode_extra($offer);

        if ($parent_slug === 'ammunition') {
            self::set_ammo_attributes($product, $name);
        } elseif ($parent_slug === 'magazines') {
            self::set_magazine_attributes($product, $name);
        }

        $brand = trim((string) ($offer['brand'] ?? ''));
        if ($brand !== '') {
            self::set_product_brand_attribute($product, $brand);
        }

        $caliber = trim((string) ($extra['caliber'] ?? ''));
        if ($caliber === '' && in_array($parent_slug, ['firearms', 'guns', 'handguns', 'rifles', 'shotguns'], true)) {
            $caliber = self::extract_caliber($name);
        }
        if ($caliber !== '') {
            self::set_product_attribute_term($product, 'pa_caliber', $caliber);
        }

        foreach (['bullet_type' => 'pa_bullet_type', 'gauge' => 'pa_gauge', 'velocity' => 'pa_velocity', 'shot_size' => 'pa_shot_size', 'casing' => 'pa_casing', 'product_line' => 'pa_product_line', 'style' => 'pa_style'] as $key => $tax) {
            $val = trim((string) ($extra[$key] ?? ''));
            if ($val !== '') {
                self::set_product_attribute_term($product, $tax, $val);
            }
        }

        $grain = trim((string) ($extra['grain'] ?? ''));
        if ($grain !== '') {
            $grain_compact = str_replace(' ', '', $grain);
            $grain_attr = preg_match('/gr$/i', $grain_compact) ? $grain_compact : $grain_compact . 'gr';
            self::set_product_attribute_term($product, 'pa_grain_weight', $grain_attr);
        }

        $cap = trim((string) ($extra['capacity'] ?? ''));
        if ($cap !== '' && !preg_match('/rd/i', $cap)) {
            $cap = $cap . ' rd';
        }
        if ($cap !== '') {
            self::set_product_attribute_term($product, 'pa_capacity', $cap);
        }

        $rounds_raw = $extra['round_count'] ?? '';
        if (is_string($rounds_raw)) {
            $rounds_raw = preg_replace('/[^\d.]/', '', $rounds_raw);
        }
        $rounds = is_numeric($rounds_raw) ? (int) $rounds_raw : 0;
        if ($rounds > 0) {
            self::set_product_attribute_term($product, 'pa_rounds', (string) $rounds);
            $product->update_meta_data('_round_count', $rounds);
            $price = (float) $product->get_price();
            if ($price > 0) {
                $product->update_meta_data('_price_per_round', round($price / $rounds, 4));
            }
        }

        $product->save();
    }

    public static function extract_caliber($name) {
        $patterns = [
            '.22 LR', '.22 Magnum', '.38 Special', '.357 Magnum', '.40 S&W', '.45 ACP',
            '9mm', '10mm', '.223', '.224', '.243', '.270', '.308', '.30-06', '.300 Win Mag',
            '.300 BLK', '.300 Blackout', '5.56', '5.56 NATO', '7.62x39', '7.62x54', '12 Gauge', '20 Gauge',
            '410', '.45-70', '6.5 Creedmoor', '6mm ARC', '7.62 NATO',
        ];
        if (!$name) {
            return '';
        }
        $u = strtoupper($name);
        foreach ($patterns as $p) {
            if (stripos($u, $p) !== false) {
                return $p;
            }
        }
        return '';
    }

    public static function extract_bullet_type($name) {
        $map = [
            'FMJ' => ['FMJ', 'Full Metal Jacket'],
            'JHP' => ['JHP', 'Jacketed Hollow Point'],
            'HP' => ['Hollow Point', ' HP'],
            'Soft Point' => ['Soft Point', 'SP'],
            'BTHP' => ['BTHP', 'Boat Tail'],
            'Round Nose' => ['Round Nose', 'LRN'],
            'Buckshot' => ['Buck', 'Buckshot'],
            'Slug' => ['Slug'],
        ];
        if (!$name) {
            return '';
        }
        $u = strtoupper($name);
        foreach ($map as $type => $patterns) {
            foreach ($patterns as $p) {
                if (stripos($u, $p) !== false) {
                    return $type;
                }
            }
        }
        return '';
    }

    public static function extract_grain_weight($name) {
        if (!preg_match('/(\d+)\s*(?:gr|grain)/i', $name ?? '', $m)) {
            return '';
        }
        return $m[1] . 'gr';
    }

    public static function extract_capacity($name) {
        if (!preg_match('/(\d+)\s*(?:rd|rds|round|rounds|capacity|\/)/i', $name ?? '', $m)) {
            return '';
        }
        return $m[1] . ' rd';
    }

    public static function extract_round_count($name) {
        if (!$name) {
            return 0;
        }
        if (preg_match('/(\d+)\s*(?:rd|rds|round|rounds)\s*(?:\/|$)/i', $name, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/(\d+)\s*RD\b/i', $name, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/(\d+)\s*\/\s*(?:ct|rd|box)/i', $name, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/\b(\d+)\s*\/\s*ct\b/i', $name, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/\((\d+)\s*round/i', $name, $m)) {
            return (int) $m[1];
        }
        return 0;
    }

    public static function extract_steel_case($name) {
        if (!$name) {
            return '';
        }
        if (preg_match('/steel\s*(?:case|cased|cased)?/i', $name)) {
            return 'Yes';
        }
        return '';
    }

    public static function extract_subsonic($name) {
        if (!$name) {
            return '';
        }
        if (preg_match('/subsonic/i', $name)) {
            return 'Yes';
        }
        return '';
    }

    public static function set_ammo_attributes($product, $name) {
        $caliber = self::extract_caliber($name);
        $bullet = self::extract_bullet_type($name);
        $grain = self::extract_grain_weight($name);
        $steel = self::extract_steel_case($name);
        $subsonic = self::extract_subsonic($name);
        $rounds = self::extract_round_count($name);
        foreach (['caliber' => $caliber, 'bullet_type' => $bullet, 'grain_weight' => $grain, 'steel_case' => $steel, 'subsonic' => $subsonic] as $slug => $val) {
            if ($val) {
                self::set_product_attribute_term($product, 'pa_' . $slug, $val);
            }
        }
        if ($rounds > 0) {
            $product->update_meta_data('_round_count', $rounds);
            $price = (float) $product->get_price();
            if ($price > 0) {
                $product->update_meta_data('_price_per_round', round($price / $rounds, 4));
            }
        }
    }

    public static function set_magazine_attributes($product, $name) {
        $caliber = self::extract_caliber($name);
        $capacity = self::extract_capacity($name);
        if ($caliber) {
            self::set_product_attribute_term($product, 'pa_caliber', $caliber);
        }
        if ($capacity) {
            self::set_product_attribute_term($product, 'pa_capacity', $capacity);
        }
    }

    public static function set_product_attribute_term($product, $attr_name, $value) {
        if (!$value || !$product || !is_a($product, 'WC_Product')) {
            return;
        }
        $slug = sanitize_title($value);
        if (!$slug) {
            return;
        }
        if (!taxonomy_exists($attr_name)) {
            $nice = ucwords(str_replace(['pa_', '_'], ['', ' '], $attr_name));
            wc_create_attribute(['name' => $nice, 'slug' => str_replace('pa_', '', $attr_name), 'has_archives' => false]);
            register_taxonomy($attr_name, 'product', [
                'labels' => ['name' => $nice],
                'hierarchical' => false,
                'show_ui' => false,
                'query_var' => true,
                'rewrite' => false,
            ]);
        }
        $term = get_term_by('slug', $slug, $attr_name);
        if (!$term) {
            wp_insert_term($value, $attr_name, ['slug' => $slug]);
            $term = get_term_by('slug', $slug, $attr_name);
        }
        if ($term && !is_wp_error($term)) {
            wp_set_object_terms($product->get_id(), [(int) $term->term_id], $attr_name);
        }
    }

    public static function set_product_brand_attribute($product, $brand) {
        if (!$brand || !$product || !is_a($product, 'WC_Product')) {
            return;
        }
        $attr_name = 'pa_brand';
        if (!taxonomy_exists($attr_name)) {
            wc_create_attribute(['name' => 'Brand', 'slug' => 'brand', 'has_archives' => true]);
            register_taxonomy($attr_name, 'product', [
                'labels' => ['name' => 'Brand'],
                'hierarchical' => false,
                'show_ui' => false,
                'query_var' => true,
                'rewrite' => false,
            ]);
        }
        $slug = sanitize_title($brand);
        if (!$slug) {
            return;
        }
        $term = get_term_by('slug', $slug, $attr_name);
        if (!$term) {
            wp_insert_term($brand, $attr_name, ['slug' => $slug]);
            $term = get_term_by('slug', $slug, $attr_name);
        }
        if ($term && !is_wp_error($term)) {
            wp_set_object_terms($product->get_id(), [(int) $term->term_id], $attr_name);
        }
    }

    public static function maybe_set_featured_image($product_id, $image_url, $sku = '') {
        $product_id = (int) $product_id;
        if ($product_id <= 0 || !self::is_valid_image_url($image_url)) {
            return;
        }
        if (get_post_thumbnail_id($product_id)) {
            return;
        }
        try {
            self::set_product_image($product_id, trim($image_url));
        } catch (Throwable $e) {
            $sku = is_string($sku) ? trim($sku) : '';
            error_log(sprintf('[MGW Vendor Catalog] Failed to sideload image for SKU %s (%d): %s', $sku, $product_id, $e->getMessage()));
        }
    }

    public static function set_product_image($product_id, $image_url) {
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $product_id = (int) $product_id;
        $image_url = trim((string) $image_url);
        $max_tries = 3;
        $timeout = 90;
        $last_error = '';

        for ($attempt = 1; $attempt <= $max_tries; $attempt++) {
            $tmp = download_url($image_url, $timeout);
            if (is_wp_error($tmp)) {
                $last_error = 'download_url failed: ' . $tmp->get_error_message();
                if ($attempt < $max_tries) {
                    sleep(min(2 * $attempt, 5));
                }
                continue;
            }
            $filesize = @filesize($tmp);
            if ($filesize === false || $filesize < 100) {
                @unlink($tmp);
                $last_error = 'downloaded image empty or too small';
                if ($attempt < $max_tries) {
                    sleep(min(2 * $attempt, 5));
                }
                continue;
            }
            $file_array = [
                'name' => basename((string) parse_url($image_url, PHP_URL_PATH)) ?: 'product.jpg',
                'tmp_name' => $tmp,
            ];
            $attach_id = media_handle_sideload($file_array, $product_id);
            if (is_wp_error($attach_id)) {
                @unlink($tmp);
                $last_error = 'media_handle_sideload failed: ' . $attach_id->get_error_message();
                if ($attempt < $max_tries) {
                    sleep(min(2 * $attempt, 5));
                }
                continue;
            }
            set_post_thumbnail($product_id, (int) $attach_id);
            return;
        }

        throw new Exception($last_error !== '' ? $last_error : 'set_product_image failed');
    }
}
