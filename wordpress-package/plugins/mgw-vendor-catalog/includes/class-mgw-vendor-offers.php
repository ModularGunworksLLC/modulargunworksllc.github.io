<?php
/**
 * Vendor offer rows: one (vendor, vendor_sku) per distributor listing.
 */
defined('ABSPATH') || exit;

class MGW_Vendor_Offers {

    const TABLE = 'mgw_vendor_offers';
    const DB_VERSION = '1.0.0';
    const DB_VERSION_OPTION = 'mgw_vendor_offers_db_version';

    public static function table_name() {
        global $wpdb;
        return $wpdb->prefix . self::TABLE;
    }

    public static function maybe_install() {
        if (get_option(self::DB_VERSION_OPTION, '') === self::DB_VERSION) {
            $exists = self::table_exists();
            if ($exists) {
                return;
            }
        }
        self::install();
    }

    private static function table_exists() {
        global $wpdb;
        $table = self::table_name();
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        return $found === $table;
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table = self::table_name();
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            vendor varchar(32) NOT NULL,
            vendor_sku varchar(64) NOT NULL,
            upc varchar(32) NOT NULL DEFAULT '',
            dealer_cost decimal(12,4) NOT NULL DEFAULT 0,
            map_price decimal(12,4) NOT NULL DEFAULT 0,
            msrp decimal(12,4) NOT NULL DEFAULT 0,
            qty int(11) NOT NULL DEFAULT 0,
            can_dropship tinyint(1) NOT NULL DEFAULT 0,
            drop_ship_price decimal(12,4) DEFAULT NULL,
            name text NOT NULL,
            brand varchar(191) NOT NULL DEFAULT '',
            image_url text NOT NULL,
            category_key varchar(191) NOT NULL DEFAULT '',
            description longtext NOT NULL,
            extra longtext NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY vendor_sku (vendor, vendor_sku),
            KEY upc (upc),
            KEY qty_cost (qty, dealer_cost)
        ) {$charset};";

        dbDelta($sql);
        update_option(self::DB_VERSION_OPTION, self::DB_VERSION);
    }

    /**
     * @param array $offer Keys: vendor, vendor_sku, upc, dealer_cost, map_price, msrp, qty,
     *                     can_dropship, drop_ship_price, name, brand, image_url, category_key,
     *                     description, extra (array|string)
     * @return bool
     */
    public static function upsert(array $offer) {
        global $wpdb;

        $vendor = sanitize_key((string) ($offer['vendor'] ?? ''));
        $vendor_sku = self::sanitize_sku((string) ($offer['vendor_sku'] ?? ''));
        if ($vendor === '' || $vendor_sku === '') {
            return false;
        }

        $extra = $offer['extra'] ?? null;
        if (is_array($extra)) {
            $extra = wp_json_encode($extra);
        } elseif ($extra !== null && !is_string($extra)) {
            $extra = wp_json_encode($extra);
        }

        $drop_ship_price = $offer['drop_ship_price'] ?? null;
        if ($drop_ship_price === '' || $drop_ship_price === null) {
            $drop_ship_price = null;
        } else {
            $drop_ship_price = (float) $drop_ship_price;
        }

        $dealer_cost = self::money($offer['dealer_cost'] ?? 0);
        $map_price = self::money($offer['map_price'] ?? 0);
        if (class_exists('MGW_Catalog_Helpers')) {
            $map_price = MGW_Catalog_Helpers::sanitize_map_price($map_price, $dealer_cost);
        } elseif ($dealer_cost > 0 && abs($map_price - $dealer_cost) < 0.02) {
            $map_price = 0.0;
        }

        $row = [
            'vendor'          => $vendor,
            'vendor_sku'      => $vendor_sku,
            'upc'             => self::normalize_upc((string) ($offer['upc'] ?? '')),
            'dealer_cost'     => $dealer_cost,
            'map_price'       => $map_price,
            'msrp'            => self::money($offer['msrp'] ?? 0),
            'qty'             => (int) ($offer['qty'] ?? 0),
            'can_dropship'    => !empty($offer['can_dropship']) ? 1 : 0,
            'drop_ship_price' => $drop_ship_price,
            'name'            => (string) ($offer['name'] ?? ''),
            'brand'           => sanitize_text_field((string) ($offer['brand'] ?? '')),
            'image_url'       => esc_url_raw((string) ($offer['image_url'] ?? '')),
            'category_key'    => sanitize_text_field((string) ($offer['category_key'] ?? '')),
            'description'     => (string) ($offer['description'] ?? ''),
            'extra'           => $extra,
            'updated_at'      => current_time('mysql'),
        ];

        $formats = [
            '%s', '%s', '%s', '%f', '%f', '%f', '%d', '%d',
            $drop_ship_price === null ? '%s' : '%f',
            '%s', '%s', '%s', '%s', '%s', '%s', '%s',
        ];
        if ($drop_ship_price === null) {
            $row['drop_ship_price'] = null;
        }

        $existing_id = $wpdb->get_var($wpdb->prepare(
            'SELECT id FROM ' . self::table_name() . ' WHERE vendor = %s AND vendor_sku = %s',
            $vendor,
            $vendor_sku
        ));

        if ($existing_id) {
            $update = $row;
            unset($update['vendor'], $update['vendor_sku']);
            $wpdb->update(
                self::table_name(),
                $update,
                ['id' => (int) $existing_id],
                null,
                ['%d']
            );
            return true;
        }

        $wpdb->insert(self::table_name(), $row, $formats);
        return (bool) $wpdb->insert_id;
    }

    /**
     * @return array[] Associative rows
     */
    public static function get_by_upc($upc) {
        global $wpdb;
        $upc = self::normalize_upc((string) $upc);
        if ($upc === '') {
            return [];
        }
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM ' . self::table_name() . ' WHERE upc = %s ORDER BY vendor ASC, vendor_sku ASC',
                $upc
            ),
            ARRAY_A
        );
        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array|null
     */
    public static function get_by_vendor_sku($vendor, $vendor_sku) {
        global $wpdb;
        $vendor = sanitize_key((string) $vendor);
        $vendor_sku = self::sanitize_sku((string) $vendor_sku);
        if ($vendor === '' || $vendor_sku === '') {
            return null;
        }
        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM ' . self::table_name() . ' WHERE vendor = %s AND vendor_sku = %s',
                $vendor,
                $vendor_sku
            ),
            ARRAY_A
        );
        return is_array($row) ? $row : null;
    }

    /**
     * Offers that cannot merge on UPC: this vendor SKU only.
     *
     * @return array[]
     */
    public static function get_vendor_only($vendor, $vendor_sku) {
        $row = self::get_by_vendor_sku($vendor, $vendor_sku);
        return $row ? [$row] : [];
    }

    /**
     * Pick the in-stock offer with the lowest dealer cost.
     * Tie: keep $current_vendor/$current_sku if still in the cheapest in-stock set.
     *
     * @param array[]    $offers
     * @param string     $current_vendor
     * @param string     $current_sku
     * @return array|null
     */
    public static function pick_winner(array $offers, $current_vendor = '', $current_sku = '') {
        if (empty($offers)) {
            return null;
        }

        $in_stock = array_values(array_filter($offers, static function ($o) {
            return (int) ($o['qty'] ?? 0) > 0 && (float) ($o['dealer_cost'] ?? 0) > 0;
        }));

        $pool = !empty($in_stock) ? $in_stock : $offers;
        $min = null;
        foreach ($pool as $o) {
            $cost = (float) ($o['dealer_cost'] ?? 0);
            if ($min === null || $cost < $min) {
                $min = $cost;
            }
        }
        $cheapest = array_values(array_filter($pool, static function ($o) use ($min) {
            return abs((float) ($o['dealer_cost'] ?? 0) - (float) $min) < 0.0001;
        }));

        if ($current_vendor !== '' && $current_sku !== '') {
            foreach ($cheapest as $o) {
                if (($o['vendor'] ?? '') === $current_vendor && ($o['vendor_sku'] ?? '') === $current_sku) {
                    return $o;
                }
            }
        }

        usort($cheapest, static function ($a, $b) {
            $v = strcmp((string) ($a['vendor'] ?? ''), (string) ($b['vendor'] ?? ''));
            if ($v !== 0) {
                return $v;
            }
            return strcmp((string) ($a['vendor_sku'] ?? ''), (string) ($b['vendor_sku'] ?? ''));
        });

        return $cheapest[0] ?? null;
    }

    public static function normalize_upc($upc) {
        $upc = preg_replace('/\D+/', '', (string) $upc);
        return is_string($upc) ? $upc : '';
    }

    public static function sanitize_sku($sku) {
        $sku = trim((string) $sku);
        $sku = preg_replace('/\s+/', '', $sku);
        return substr($sku, 0, 64);
    }

    public static function money($value) {
        if ($value === '' || $value === null) {
            return 0.0;
        }
        if (is_string($value)) {
            $value = preg_replace('/[^\d.\-]/', '', $value);
        }
        return is_numeric($value) ? round((float) $value, 4) : 0.0;
    }

    public static function decode_extra($row) {
        if (!is_array($row)) {
            return [];
        }
        $extra = $row['extra'] ?? '';
        if (is_array($extra)) {
            return $extra;
        }
        if (!is_string($extra) || $extra === '') {
            return [];
        }
        $decoded = json_decode($extra, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Set qty to 0 for this vendor's SKUs that were absent from a completed feed.
     * Refuses to run when the seen list is empty or smaller than half the stored rows.
     *
     * @param string   $vendor
     * @param string[] $seen_skus
     * @return array[] Rows that were zeroed: vendor_sku, upc
     */
    public static function zero_qty_for_absent_skus($vendor, array $seen_skus) {
        global $wpdb;
        $vendor = sanitize_key((string) $vendor);
        $seen = [];
        foreach ($seen_skus as $sku) {
            $sku = self::sanitize_sku($sku);
            if ($sku !== '') {
                $seen[$sku] = true;
            }
        }
        if ($vendor === '' || empty($seen)) {
            return [];
        }
        $table = self::table_name();
        $stored = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE vendor = %s",
            $vendor
        ));
        if ($stored > 0 && count($seen) < (int) floor($stored * 0.5)) {
            return [];
        }

        $tmp = $wpdb->prefix . 'mgw_seen_sku_tmp';
        $wpdb->query("DROP TEMPORARY TABLE IF EXISTS {$tmp}");
        $created = $wpdb->query("CREATE TEMPORARY TABLE {$tmp} (vendor_sku varchar(64) NOT NULL PRIMARY KEY)");
        if ($created === false) {
            return [];
        }
        $chunk = [];
        $flush = static function () use (&$chunk, $wpdb, $tmp) {
            if (empty($chunk)) {
                return;
            }
            $placeholders = implode(',', array_fill(0, count($chunk), '(%s)'));
            $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$tmp} (vendor_sku) VALUES {$placeholders}", $chunk));
            $chunk = [];
        };
        foreach (array_keys($seen) as $sku) {
            $chunk[] = $sku;
            if (count($chunk) >= 400) {
                $flush();
            }
        }
        $flush();

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT o.vendor_sku, o.upc FROM {$table} o
             LEFT JOIN {$tmp} s ON s.vendor_sku = o.vendor_sku
             WHERE o.vendor = %s AND s.vendor_sku IS NULL AND o.qty <> 0",
            $vendor
        ), ARRAY_A);
        if (!empty($rows)) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$table} o
                 LEFT JOIN {$tmp} s ON s.vendor_sku = o.vendor_sku
                 SET o.qty = 0, o.updated_at = %s
                 WHERE o.vendor = %s AND s.vendor_sku IS NULL AND o.qty <> 0",
                current_time('mysql'),
                $vendor
            ));
        }
        $wpdb->query("DROP TEMPORARY TABLE IF EXISTS {$tmp}");
        return is_array($rows) ? $rows : [];
    }

    public static function parse_bool($value) {
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value === 1;
        }
        $v = strtolower(trim((string) $value));
        return in_array($v, ['1', 'true', 'yes', 'y'], true);
    }
}
