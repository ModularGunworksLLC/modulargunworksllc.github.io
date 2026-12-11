<?php
/**
 * Project winning vendor offer onto one WooCommerce simple product.
 */
defined('ABSPATH') || exit;

class MGW_Product_Projector {

    /**
     * Qty/price passes skip image downloads. Catalog passes still sideload a missing thumbnail.
     *
     * @var bool
     */
    public static $skip_featured_image = false;

    /**
     * Project from a just-upserted offer (UPC merge when UPC present).
     *
     * @param array $offer Offer row (same keys as table / upsert input)
     * @return array{created:int,updated:int,product_id:int,skipped:int,message:string}
     */
    public static function project_offer(array $offer) {
        $upc = MGW_Vendor_Offers::normalize_upc((string) ($offer['upc'] ?? ''));
        $vendor = sanitize_key((string) ($offer['vendor'] ?? ''));
        $vendor_sku = MGW_Vendor_Offers::sanitize_sku((string) ($offer['vendor_sku'] ?? ''));

        if ($upc !== '') {
            $offers = MGW_Vendor_Offers::get_by_upc($upc);
        } else {
            $offers = MGW_Vendor_Offers::get_vendor_only($vendor, $vendor_sku);
        }

        if (empty($offers) && !empty($offer['vendor_sku'])) {
            $offers = [$offer];
        }

        return self::project_offers($offers, $upc, $vendor, $vendor_sku);
    }

    /**
     * Re-project every offer sharing this UPC.
     */
    public static function project_upc($upc) {
        $upc = MGW_Vendor_Offers::normalize_upc((string) $upc);
        if ($upc === '') {
            return [
                'created' => 0,
                'updated' => 0,
                'product_id' => 0,
                'skipped' => 1,
                'message' => 'empty UPC',
            ];
        }
        return self::project_offers(MGW_Vendor_Offers::get_by_upc($upc), $upc, '', '');
    }

    /**
     * @param array[] $offers
     */
    public static function project_offers(array $offers, $upc = '', $hint_vendor = '', $hint_sku = '') {
        $empty = [
            'created' => 0,
            'updated' => 0,
            'product_id' => 0,
            'skipped' => 1,
            'message' => 'no offers',
        ];
        if (empty($offers)) {
            return $empty;
        }

        $product_id = self::find_product($upc, $hint_vendor, $hint_sku, $offers);
        $winner = self::choose_source_offer($offers);
        if (!$winner) {
            return $empty;
        }

        $cat_key = (string) ($winner['category_key'] ?? '');
        if (MGW_Catalog_Helpers::nfa_hold_enabled() && MGW_Catalog_Helpers::is_nfa_vendor_category($cat_key)) {
            if ($product_id) {
                $p = wc_get_product($product_id);
                if ($p) {
                    $p->set_status('draft');
                    $p->set_catalog_visibility('hidden');
                    $p->update_meta_data('_mgw_nfa_hold', '1');
                    $p->save();
                }
            }
            return [
                'created' => 0,
                'updated' => $product_id ? 1 : 0,
                'product_id' => (int) $product_id,
                'skipped' => $product_id ? 0 : 1,
                'message' => 'nfa hold',
            ];
        }

        $retail = MGW_Catalog_Helpers::resolve_retail_from_offer($winner);
        $list_price = $retail['price'];
        $dealer_cost = is_numeric($winner['dealer_cost'] ?? null) ? (float) $winner['dealer_cost'] : 0.0;
        // Never publish dealer cost as the storefront price.
        if ($list_price !== null && $dealer_cost > 0 && abs((float) $list_price - $dealer_cost) < 0.02) {
            $list_price = null;
        }

        $image_url = (string) ($winner['image_url'] ?? '');
        if (!MGW_Catalog_Helpers::is_valid_image_url($image_url)) {
            foreach ($offers as $o) {
                if (MGW_Catalog_Helpers::is_valid_image_url((string) ($o['image_url'] ?? ''))) {
                    $image_url = (string) $o['image_url'];
                    break;
                }
            }
        }
        $sellable = ($list_price !== null && $list_price > 0 && MGW_Catalog_Helpers::is_valid_image_url($image_url));
        $qty = (int) ($winner['qty'] ?? 0);

        $is_new = false;
        if ($product_id) {
            $product = wc_get_product($product_id);
        } else {
            $product = new WC_Product_Simple();
            $is_new = true;
        }
        if (!$product || !is_a($product, 'WC_Product')) {
            return $empty;
        }

        $woo_sku = self::canonical_sku($upc, $winner);
        $existing_sku_id = wc_get_product_id_by_sku($woo_sku);
        if ($existing_sku_id && (int) $product->get_id() !== (int) $existing_sku_id) {
            $other = wc_get_product($existing_sku_id);
            if ($other) {
                $product = $other;
                $is_new = false;
            }
        } elseif (!$existing_sku_id || (int) $product->get_id() === (int) $existing_sku_id) {
            try {
                $product->set_sku($woo_sku);
            } catch (Throwable $t) {
                // Keep existing SKU if Woo rejects the change.
            }
        }

        if ($is_new || !$product->get_name()) {
            $name = trim((string) ($winner['name'] ?? ''));
            $product->set_name($name !== '' ? $name : 'No Name');
        }
        $desc = (string) ($winner['description'] ?? '');
        if ($is_new && trim($desc) !== '') {
            $product->set_short_description(wp_kses_post($desc));
        }

        // Only store feed UPC — never invent one.
        if ($upc !== '') {
            $product->update_meta_data('_mgw_upc', $upc);
        } else {
            $product->delete_meta_data('_mgw_upc');
        }
        $product->update_meta_data('_mgw_fulfill_vendor', (string) ($winner['vendor'] ?? ''));
        $product->update_meta_data('_mgw_fulfill_sku', (string) ($winner['vendor_sku'] ?? ''));
        $product->update_meta_data('_mgw_dealer_cost', (string) ($winner['dealer_cost'] ?? ''));
        $product->update_meta_data('_mgw_can_dropship', !empty($winner['can_dropship']) ? '1' : '0');
        $product->update_meta_data('_mgw_offers', wp_json_encode(self::summarize_offers($offers, $winner)));
        $product->update_meta_data('_msrp', $retail['msrp'] > 0 ? (string) $retail['msrp'] : '');
        $product->update_meta_data('_map', $retail['map'] > 0 ? (string) $retail['map'] : '');
        $product->update_meta_data('_category_key', $cat_key);
        if (!empty($winner['brand'])) {
            $product->update_meta_data('_manufacturer', (string) $winner['brand']);
        }

        $mfr_item = self::resolve_mfr_item($offers, $winner);
        if ($mfr_item !== '') {
            $product->update_meta_data('_mgw_mfr_item', $mfr_item);
        } else {
            $product->delete_meta_data('_mgw_mfr_item');
        }
        if (MGW_Catalog_Helpers::is_valid_image_url($image_url)) {
            $product->update_meta_data('_chattanooga_image_url', $image_url);
            $product->update_meta_data('_mgw_image_url', $image_url);
        }
        if (($winner['vendor'] ?? '') === 'chattanooga') {
            $product->update_meta_data('_chattanooga_dealer_price', (string) ($winner['dealer_cost'] ?? ''));
        }

        $product->set_manage_stock(true);
        $product->set_stock_quantity($qty);
        $product->set_stock_status($qty > 0 ? 'instock' : 'outofstock');

        if ($sellable) {
            $product->set_regular_price((string) $list_price);
            $product->set_sale_price('');
            $product->set_price((string) $list_price);
            $product->set_status('publish');
            $product->set_catalog_visibility('visible');
            $product->delete_meta_data('_mgw_nfa_hold');
        } else {
            $product->set_regular_price('');
            $product->set_sale_price('');
            $product->set_price('');
            $product->set_status('draft');
            $product->set_catalog_visibility('hidden');
        }

        MGW_Catalog_Helpers::apply_nfa_product_flags($product, $cat_key);

        $extra = MGW_Vendor_Offers::decode_extra($winner);
        if (!empty($extra['sot_required']) || !empty($extra['nfa'])) {
            $product->update_meta_data('_mgw_nfa_item', '1');
        }

        if ($upc !== '' && method_exists($product, 'set_global_unique_id')) {
            try {
                $product->set_global_unique_id($upc);
            } catch (Throwable $t) {
                $product->delete_meta_data('_global_unique_id');
                $product->update_meta_data('_mgw_gtin_conflict', $upc);
                $product->update_meta_data('_mgw_gtin_conflict_message', substr($t->getMessage(), 0, 255));
            }
        }

        $before_id = (int) $product->get_id();
        try {
            $product->save();
        } catch (Throwable $t) {
            $msg = (string) $t->getMessage();
            if (stripos($msg, 'GTIN') !== false) {
                if (method_exists($product, 'set_global_unique_id')) {
                    try {
                        $product->set_global_unique_id('');
                    } catch (Throwable $ignore) {
                        // no-op
                    }
                }
                $product->delete_meta_data('_global_unique_id');
                try {
                    $product->save();
                } catch (Throwable $retry) {
                    return [
                        'created' => 0,
                        'updated' => 0,
                        'product_id' => $before_id,
                        'skipped' => 1,
                        'message' => $retry->getMessage(),
                    ];
                }
            } else {
                throw $t;
            }
        }

        $pid = (int) $product->get_id();
        if ($pid && $sellable && !self::$skip_featured_image) {
            MGW_Catalog_Helpers::maybe_set_featured_image($pid, $image_url, (string) ($winner['vendor_sku'] ?? ''));
        }
        if ($pid) {
            self::retire_other_listings($pid, $upc, $offers);
        }

        $cats = MGW_Catalog_Helpers::resolve_category((string) ($winner['vendor'] ?? ''), $cat_key);
        MGW_Catalog_Helpers::assign_product_categories($pid, $cats['parent_slug'], $cats['sub_slug']);

        $product = wc_get_product($pid);
        if ($product && $sellable) {
            MGW_Catalog_Helpers::apply_filter_attributes($product, $winner, $cats['parent_slug']);
        }

        return [
            'created' => (!$before_id && $pid) ? 1 : 0,
            'updated' => ($before_id && $pid) ? 1 : 0,
            'product_id' => $pid,
            'skipped' => $pid ? 0 : 1,
            'message' => $sellable ? 'projected' : 'hidden (no retail price or image)',
        ];
    }

    /**
     * Manufacturer item / model number from offer extras (feed only).
     *
     * @param array[] $offers
     */
    public static function resolve_mfr_item(array $offers, array $winner = []) {
        $candidates = array_merge([$winner], $offers);
        foreach ($candidates as $o) {
            if (!is_array($o)) {
                continue;
            }
            $extra = MGW_Vendor_Offers::decode_extra($o);
            foreach (['mfr_item', 'manufacturer_item', 'mfg_item', 'manufacturerItemNumber'] as $k) {
                $v = trim((string) ($extra[$k] ?? ''));
                if ($v !== '') {
                    return $v;
                }
            }
        }
        return '';
    }

    /**
     * Re-project published products whose storefront price equals dealer cost.
     *
     * @return array{scanned:int,fixed:int,drafted:int,skipped:int}
     */
    public static function repair_dealer_priced_products($limit = 0) {
        global $wpdb;
        $limit = max(0, (int) $limit);
        $sql = "
            SELECT p.ID
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} price ON price.post_id = p.ID AND price.meta_key = '_price'
            INNER JOIN {$wpdb->postmeta} dealer ON dealer.post_id = p.ID AND dealer.meta_key = '_mgw_dealer_cost'
            WHERE p.post_type = 'product'
              AND p.post_status = 'publish'
              AND dealer.meta_value+0 > 0
              AND ABS(price.meta_value+0 - dealer.meta_value+0) < 0.02
            ORDER BY p.ID ASC
        ";
        if ($limit > 0) {
            $sql .= $wpdb->prepare(' LIMIT %d', $limit);
        }
        $ids = $wpdb->get_col($sql);
        $stats = ['scanned' => 0, 'fixed' => 0, 'drafted' => 0, 'skipped' => 0];
        foreach ($ids as $id) {
            $stats['scanned']++;
            $upc = MGW_Vendor_Offers::normalize_upc((string) get_post_meta($id, '_mgw_upc', true));
            $vendor = sanitize_key((string) get_post_meta($id, '_mgw_fulfill_vendor', true));
            $sku = MGW_Vendor_Offers::sanitize_sku((string) get_post_meta($id, '_mgw_fulfill_sku', true));
            if ($upc !== '') {
                $result = self::project_upc($upc);
            } elseif ($vendor !== '' && $sku !== '') {
                $offer = MGW_Vendor_Offers::get_by_vendor_sku($vendor, $sku);
                if (!$offer) {
                    $stats['skipped']++;
                    continue;
                }
                $result = self::project_offer($offer);
            } else {
                $stats['skipped']++;
                continue;
            }
            $product = wc_get_product((int) ($result['product_id'] ?? $id));
            if (!$product) {
                $stats['skipped']++;
                continue;
            }
            $price = (float) $product->get_price();
            $dealer = (float) $product->get_meta('_mgw_dealer_cost');
            if ($product->get_status() === 'publish' && $price > 0 && ($dealer <= 0 || abs($price - $dealer) >= 0.02)) {
                $stats['fixed']++;
            } elseif ($product->get_status() !== 'publish') {
                $stats['drafted']++;
            } else {
                $stats['skipped']++;
            }
        }
        return $stats;
    }

    /**
     * Lipsey's owns every UPC it lists, even at quantity 0.
     * Chattanooga owns a UPC only when Lipsey's has no offer for it.
     *
     * @param array[] $offers
     * @return array|null
     */
    public static function choose_source_offer(array $offers) {
        $lipsey = [];
        $chattanooga = [];
        $other = [];
        foreach ($offers as $offer) {
            if (!is_array($offer)) {
                continue;
            }
            $vendor = (string) ($offer['vendor'] ?? '');
            if ($vendor === 'lipseys') {
                $lipsey[] = $offer;
            } elseif ($vendor === 'chattanooga') {
                $chattanooga[] = $offer;
            } else {
                $other[] = $offer;
            }
        }
        if (!empty($lipsey)) {
            return MGW_Vendor_Offers::pick_winner($lipsey);
        }
        if (!empty($chattanooga)) {
            return MGW_Vendor_Offers::pick_winner($chattanooga);
        }
        return MGW_Vendor_Offers::pick_winner($other);
    }

    /**
     * Draft every other product that shares this UPC or a vendor SKU.
     *
     * @param array[] $offers
     * @return int
     */
    public static function retire_other_listings($canonical_id, $upc, array $offers) {
        $canonical_id = (int) $canonical_id;
        if ($canonical_id <= 0) {
            return 0;
        }
        $ids = [];
        $upc = MGW_Vendor_Offers::normalize_upc((string) $upc);
        if ($upc !== '') {
            $ids = array_merge($ids, self::ids_for_meta('_mgw_upc', $upc));
            $ids = array_merge($ids, self::ids_for_meta('_global_unique_id', $upc));
            $ids = array_merge($ids, self::ids_for_sku('MGW-' . $upc));
        }
        foreach ($offers as $offer) {
            if (!is_array($offer)) {
                continue;
            }
            $sku = MGW_Vendor_Offers::sanitize_sku((string) ($offer['vendor_sku'] ?? ''));
            if ($sku !== '') {
                $ids = array_merge($ids, self::ids_for_sku($sku));
            }
        }
        $drafted = 0;
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            if ($id <= 0 || $id === $canonical_id) {
                continue;
            }
            if (get_post_status($id) !== 'publish') {
                continue;
            }
            $product = wc_get_product($id);
            if (!$product) {
                continue;
            }
            $product->set_status('draft');
            $product->set_catalog_visibility('hidden');
            $product->save();
            $drafted++;
        }
        return $drafted;
    }

    /**
     * @return int[]
     */
    private static function ids_for_sku($sku) {
        return self::ids_for_meta('_sku', (string) $sku);
    }

    /**
     * @return int[]
     */
    private static function ids_for_meta($key, $value) {
        global $wpdb;
        $value = (string) $value;
        if ($value === '') {
            return [];
        }
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT pm.post_id FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'product'
             WHERE pm.meta_key = %s AND pm.meta_value = %s",
            (string) $key,
            $value
        ));
        return array_map('intval', is_array($ids) ? $ids : []);
    }

    public static function canonical_sku($upc, array $winner) {
        $upc = MGW_Vendor_Offers::normalize_upc((string) $upc);
        if ($upc !== '') {
            return 'MGW-' . $upc;
        }
        $vendor = sanitize_key((string) ($winner['vendor'] ?? 'vendor'));
        $sku = MGW_Vendor_Offers::sanitize_sku((string) ($winner['vendor_sku'] ?? ''));
        return strtoupper(substr($vendor, 0, 3)) . '-' . $sku;
    }

    /**
     * @param array[] $offers
     */
    public static function find_product($upc, $hint_vendor, $hint_sku, array $offers = []) {
        $upc = MGW_Vendor_Offers::normalize_upc((string) $upc);
        if ($upc !== '') {
            $id = wc_get_product_id_by_sku('MGW-' . $upc);
            if ($id) {
                return (int) $id;
            }
            $id = self::find_by_meta('_mgw_upc', $upc);
            if ($id) {
                return (int) $id;
            }
            $id = self::find_by_meta('_global_unique_id', $upc);
            if ($id) {
                return (int) $id;
            }
        }

        $skus = [];
        if ($hint_sku !== '') {
            $skus[] = $hint_sku;
        }
        foreach ($offers as $o) {
            if (!empty($o['vendor_sku'])) {
                $skus[] = (string) $o['vendor_sku'];
            }
        }
        foreach (array_unique($skus) as $sku) {
            $id = wc_get_product_id_by_sku($sku);
            if ($id) {
                return (int) $id;
            }
        }

        return 0;
    }

    private static function find_by_meta($key, $value) {
        $q = new WP_Query([
            'post_type' => 'product',
            'post_status' => 'any',
            'fields' => 'ids',
            'posts_per_page' => 1,
            'meta_key' => $key,
            'meta_value' => $value,
            'no_found_rows' => true,
        ]);
        if (!empty($q->posts[0])) {
            return (int) $q->posts[0];
        }
        return 0;
    }

    /**
     * @param array[] $offers
     */
    public static function summarize_offers(array $offers, array $winner) {
        $out = [];
        foreach ($offers as $o) {
            $out[] = [
                'vendor' => (string) ($o['vendor'] ?? ''),
                'vendor_sku' => (string) ($o['vendor_sku'] ?? ''),
                'dealer_cost' => (float) ($o['dealer_cost'] ?? 0),
                'qty' => (int) ($o['qty'] ?? 0),
                'msrp' => (float) ($o['msrp'] ?? 0),
                'map' => (float) ($o['map_price'] ?? 0),
                'can_dropship' => !empty($o['can_dropship']),
                'winner' => (($o['vendor'] ?? '') === ($winner['vendor'] ?? '') && ($o['vendor_sku'] ?? '') === ($winner['vendor_sku'] ?? '')),
            ];
        }
        return $out;
    }
}
