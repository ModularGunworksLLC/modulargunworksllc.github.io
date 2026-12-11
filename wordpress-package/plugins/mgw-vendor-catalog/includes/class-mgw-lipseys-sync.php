<?php
/**
 * Lipsey's API → vendor offers → Woo projector.
 */
defined('ABSPATH') || exit;

class MGW_Lipseys_Sync {

    const API_BASE = 'https://api.lipseys.com';
    const OPTION_EMAIL = 'mgw_lipseys_email';
    const OPTION_PASSWORD = 'mgw_lipseys_password';
    const OPTION_SCHEDULED_CATALOG = 'mgw_lipseys_scheduled_catalog';
    const OPTION_SCHEDULED_PRICING = 'mgw_lipseys_scheduled_pricing';
    const OPTION_LAST_SYNC = 'mgw_lipseys_last_sync';
    const OPTION_LAST_STATUS = 'mgw_lipseys_last_status';
    const OPTION_BATCH_OFFSET = 'mgw_lipseys_batch_offset';
    const OPTION_CACHE_FILE = 'mgw_lipseys_feed_cache_file';
    const TOKEN_TRANSIENT = 'mgw_lipseys_token';
    const ENV_FILE_PATHS = [
        '/opt/market-desk-v2/.env',
        '/opt/market-desk-v2/.next/standalone/.env',
        '/home/bitnami/modulargunworksllc.github.io/.env',
    ];

    /** @var self */
    private static $instance;

    public static function instance() {
        if (!self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('mgw_lipseys_catalog_cron', [$this, 'run_catalog_sync']);
        add_action('mgw_lipseys_pricing_cron', [$this, 'run_pricing_sync']);
        add_action('wp_ajax_mgw_lipseys_sync_now', [$this, 'ajax_sync_now']);
        add_action('wp_ajax_mgw_lipseys_pricing_now', [$this, 'ajax_pricing_now']);
    }

    public function add_menu() {
        add_options_page(
            __('Lipsey\'s Sync', 'mgw-vendor-catalog'),
            __('Lipsey\'s Sync', 'mgw-vendor-catalog'),
            'manage_woocommerce',
            'mgw-lipseys-sync',
            [$this, 'render_settings_page']
        );
    }

    public function register_settings() {
        register_setting('mgw_lipseys_sync', self::OPTION_EMAIL, [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_email',
        ]);
        register_setting('mgw_lipseys_sync', self::OPTION_PASSWORD, [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
        ]);
        register_setting('mgw_lipseys_sync', self::OPTION_SCHEDULED_CATALOG, [
            'type' => 'string',
            'sanitize_callback' => [$this, 'sanitize_scheduled_catalog'],
        ]);
        register_setting('mgw_lipseys_sync', self::OPTION_SCHEDULED_PRICING, [
            'type' => 'string',
            'sanitize_callback' => [$this, 'sanitize_scheduled_pricing'],
        ]);
    }

    public function sanitize_scheduled_catalog($value) {
        $on = ($value === '1' || $value === 1 || $value === true);
        if ($on) {
            if (!wp_next_scheduled('mgw_lipseys_catalog_cron')) {
                wp_schedule_event(time(), 'mgw_four_hours', 'mgw_lipseys_catalog_cron');
            }
        } else {
            wp_clear_scheduled_hook('mgw_lipseys_catalog_cron');
        }
        return $on ? '1' : '0';
    }

    public function sanitize_scheduled_pricing($value) {
        $on = ($value === '1' || $value === 1 || $value === true);
        if ($on) {
            if (!wp_next_scheduled('mgw_lipseys_pricing_cron')) {
                wp_schedule_event(time(), 'hourly', 'mgw_lipseys_pricing_cron');
            }
        } else {
            wp_clear_scheduled_hook('mgw_lipseys_pricing_cron');
        }
        return $on ? '1' : '0';
    }

    public function render_settings_page() {
        if (empty(get_option(self::OPTION_EMAIL, '')) || empty(get_option(self::OPTION_PASSWORD, ''))) {
            $this->load_from_env();
        }
        $email = defined('MGW_LIPSEYS_EMAIL') && MGW_LIPSEYS_EMAIL ? MGW_LIPSEYS_EMAIL : get_option(self::OPTION_EMAIL, '');
        $password = defined('MGW_LIPSEYS_PASSWORD') && MGW_LIPSEYS_PASSWORD ? MGW_LIPSEYS_PASSWORD : get_option(self::OPTION_PASSWORD, '');
        $catalog_on = get_option(self::OPTION_SCHEDULED_CATALOG, '0') === '1';
        $pricing_on = get_option(self::OPTION_SCHEDULED_PRICING, '0') === '1';
        $last_sync = get_option(self::OPTION_LAST_SYNC, '');
        $last_status = get_option(self::OPTION_LAST_STATUS, '');
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Lipsey\'s Product Sync', 'mgw-vendor-catalog'); ?></h1>
            <p class="description" style="max-width:720px;">
                <?php esc_html_e('CatalogFeed (every 4 hours) and PricingQuantityFeed (hourly) write Lipsey offers into the vendor table. The projector publishes one Woo product per UPC and picks the lowest in-stock dealer cost versus Chattanooga. Drop-ship flags are stored only; order APIs are Phase 2.', 'mgw-vendor-catalog'); ?>
            </p>
            <form method="post" action="options.php">
                <?php settings_fields('mgw_lipseys_sync'); ?>
                <table class="form-table">
                    <tr>
                        <th><label for="<?php echo esc_attr(self::OPTION_EMAIL); ?>"><?php esc_html_e('API email', 'mgw-vendor-catalog'); ?></label></th>
                        <td><input type="email" id="<?php echo esc_attr(self::OPTION_EMAIL); ?>" name="<?php echo esc_attr(self::OPTION_EMAIL); ?>" value="<?php echo esc_attr($email); ?>" class="regular-text" autocomplete="off" /></td>
                    </tr>
                    <tr>
                        <th><label for="<?php echo esc_attr(self::OPTION_PASSWORD); ?>"><?php esc_html_e('API password', 'mgw-vendor-catalog'); ?></label></th>
                        <td><input type="password" id="<?php echo esc_attr(self::OPTION_PASSWORD); ?>" name="<?php echo esc_attr(self::OPTION_PASSWORD); ?>" value="<?php echo esc_attr($password); ?>" class="regular-text" autocomplete="off" /></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Scheduled catalog', 'mgw-vendor-catalog'); ?></th>
                        <td>
                            <input type="hidden" name="<?php echo esc_attr(self::OPTION_SCHEDULED_CATALOG); ?>" value="0" />
                            <label>
                                <input type="checkbox" name="<?php echo esc_attr(self::OPTION_SCHEDULED_CATALOG); ?>" value="1" <?php checked($catalog_on); ?> />
                                <?php esc_html_e('WP-Cron CatalogFeed every 4 hours', 'mgw-vendor-catalog'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Scheduled pricing', 'mgw-vendor-catalog'); ?></th>
                        <td>
                            <input type="hidden" name="<?php echo esc_attr(self::OPTION_SCHEDULED_PRICING); ?>" value="0" />
                            <label>
                                <input type="checkbox" name="<?php echo esc_attr(self::OPTION_SCHEDULED_PRICING); ?>" value="1" <?php checked($pricing_on); ?> />
                                <?php esc_html_e('WP-Cron PricingQuantityFeed hourly', 'mgw-vendor-catalog'); ?>
                            </label>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
            <hr>
            <h2><?php esc_html_e('Sync now', 'mgw-vendor-catalog'); ?></h2>
            <p>
                <button type="button" id="mgw-lipseys-catalog-now" class="button button-primary"><?php esc_html_e('Sync catalog batch', 'mgw-vendor-catalog'); ?></button>
                <button type="button" id="mgw-lipseys-pricing-now" class="button"><?php esc_html_e('Sync pricing & qty', 'mgw-vendor-catalog'); ?></button>
                <span id="mgw-lipseys-status" style="margin-left:1rem;"></span>
            </p>
            <?php if ($last_sync) : ?>
            <p><?php echo esc_html(sprintf(__('Last sync: %s', 'mgw-vendor-catalog'), date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($last_sync)))); ?></p>
            <?php endif; ?>
            <?php if ($last_status) : ?>
            <pre style="background:#f5f5f5;padding:1rem;max-height:200px;overflow:auto;font-size:12px;"><?php echo esc_html($last_status); ?></pre>
            <?php endif; ?>
        </div>
        <script>
        (function($){
            function run(action, btn) {
                var $btn = $(btn);
                $btn.prop('disabled', true);
                $('#mgw-lipseys-status').text('<?php echo esc_js(__('Syncing...', 'mgw-vendor-catalog')); ?>');
                $.post(ajaxurl, { action: action, nonce: '<?php echo esc_js(wp_create_nonce('mgw_lipseys_sync')); ?>' })
                    .done(function(r) {
                        if (r.success) {
                            $('#mgw-lipseys-status').text(r.data.message || 'Done');
                            location.reload();
                        } else {
                            $('#mgw-lipseys-status').text('Error: ' + (r.data || 'Unknown'));
                            $btn.prop('disabled', false);
                        }
                    })
                    .fail(function() {
                        $('#mgw-lipseys-status').text('Request failed');
                        $btn.prop('disabled', false);
                    });
            }
            $('#mgw-lipseys-catalog-now').on('click', function(){ run('mgw_lipseys_sync_now', this); });
            $('#mgw-lipseys-pricing-now').on('click', function(){ run('mgw_lipseys_pricing_now', this); });
        })(jQuery);
        </script>
        <?php
    }

    public function ajax_sync_now() {
        check_ajax_referer('mgw_lipseys_sync', 'nonce');
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('Forbidden');
        }
        wp_send_json_success($this->run_catalog_sync());
    }

    public function ajax_pricing_now() {
        check_ajax_referer('mgw_lipseys_sync', 'nonce');
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('Forbidden');
        }
        wp_send_json_success($this->run_pricing_sync());
    }

    public function run_catalog_sync() {
        $log = [];
        $created = 0;
        $updated = 0;
        try {
            $items = $this->load_catalog_items($log);
            $offset = (int) get_option(self::OPTION_BATCH_OFFSET, 0);
            $batch_size = 50;
            $slice = array_slice($items, $offset, $batch_size);
            $map = $this->vendor_map();

            foreach ($slice as $item) {
                $row = $this->item_to_row($item);
                $offer = $this->row_to_offer($row, $map);
                if (!$offer) {
                    continue;
                }
                MGW_Vendor_Offers::upsert($offer);
                $proj = MGW_Product_Projector::project_offer($offer);
                $created += (int) ($proj['created'] ?? 0);
                $updated += (int) ($proj['updated'] ?? 0);
            }

            $next = $offset + count($slice);
            if ($next >= count($items)) {
                update_option(self::OPTION_BATCH_OFFSET, 0);
                $log[] = 'End of Lipsey catalog reached; offset reset.';
            } else {
                update_option(self::OPTION_BATCH_OFFSET, $next);
                $log[] = 'Batch offset now ' . $next . ' of ' . count($items) . '.';
            }
            $log[] = sprintf('Catalog batch done. Created %d, updated %d.', $created, $updated);
            $this->store_status($log);
            return ['message' => implode(' ', $log), 'created' => $created, 'updated' => $updated];
        } catch (Exception $e) {
            $this->store_status(['Error: ' . $e->getMessage()]);
            return ['message' => $e->getMessage(), 'created' => $created, 'updated' => $updated];
        }
    }

    public function run_pricing_sync() {
        $log = [];
        $updated = 0;
        $projected = [];
        try {
            $data = $this->api_get('/api/Integration/Items/PricingQuantityFeed');
            $items = $this->extract_items($data);
            $log[] = 'PricingQuantityFeed items: ' . count($items);
            $seen_skus = [];
            foreach ($items as $item) {
                $sku = $this->item_sku($item);
                if ($sku === '') {
                    continue;
                }
                $seen_skus[] = $sku;
                $existing = MGW_Vendor_Offers::get_by_vendor_sku('lipseys', $sku);
                $qty = (int) ($item['quantity'] ?? $item['Quantity'] ?? 0);
                $cost = MGW_Vendor_Offers::money($item['currentPrice'] ?? $item['price'] ?? 0);
                $map = MGW_Vendor_Offers::money($item['retailMap'] ?? $item['map'] ?? 0);
                $msrp = MGW_Vendor_Offers::money($item['msrp'] ?? 0);
                $upc = MGW_Vendor_Offers::normalize_upc((string) ($item['upc'] ?? $item['UPC'] ?? ''));
                $can_ds = MGW_Vendor_Offers::parse_bool($item['canDropship'] ?? $item['canDropShip'] ?? false);

                $offer = $existing ?: [
                    'vendor' => 'lipseys',
                    'vendor_sku' => $sku,
                    'name' => (string) ($item['description1'] ?? $item['description'] ?? $sku),
                    'brand' => (string) ($item['manufacturer'] ?? ''),
                    'image_url' => $this->resolve_image($item),
                    'category_key' => (string) ($item['type'] ?? $item['itemType'] ?? ''),
                    'description' => (string) ($item['description2'] ?? ''),
                ];
                $offer['upc'] = $upc !== '' ? $upc : ($existing['upc'] ?? '');
                $offer['dealer_cost'] = $cost;
                $offer['map_price'] = class_exists('MGW_Catalog_Helpers')
                    ? MGW_Catalog_Helpers::sanitize_map_price($map, $cost)
                    : $map;
                if ($msrp > 0) {
                    $offer['msrp'] = $msrp;
                } elseif (isset($existing['msrp'])) {
                    $offer['msrp'] = $existing['msrp'];
                }
                $offer['qty'] = $qty;
                $offer['can_dropship'] = $can_ds;
                $offer['vendor'] = 'lipseys';
                $offer['vendor_sku'] = $sku;
                MGW_Vendor_Offers::upsert($offer);
                $updated++;
                $key = $offer['upc'] !== '' ? 'u:' . $offer['upc'] : 's:' . $sku;
                $projected[$key] = $offer;
            }
            $proj_updated = 0;
            foreach ($projected as $offer) {
                $r = MGW_Product_Projector::project_offer($offer);
                $proj_updated += (int) ($r['updated'] ?? 0) + (int) ($r['created'] ?? 0);
            }
            $zeroed = MGW_Vendor_Offers::zero_qty_for_absent_skus('lipseys', $seen_skus);
            foreach ($zeroed as $row) {
                $fresh = MGW_Vendor_Offers::get_by_vendor_sku('lipseys', (string) ($row['vendor_sku'] ?? ''));
                if ($fresh) {
                    MGW_Product_Projector::project_offer($fresh);
                    $proj_updated++;
                }
            }
            $log[] = sprintf('Pricing rows upserted %d; products projected %d; absent SKUs zeroed %d.', $updated, $proj_updated, count($zeroed));
            $this->store_status($log);
            return ['message' => implode(' ', $log), 'updated' => $updated];
        } catch (Exception $e) {
            $this->store_status(['Error: ' . $e->getMessage()]);
            return ['message' => $e->getMessage(), 'updated' => $updated];
        }
    }

    private function load_catalog_items(array &$log) {
        $offset = (int) get_option(self::OPTION_BATCH_OFFSET, 0);
        $cached = get_option(self::OPTION_CACHE_FILE, '');
        if ($offset > 0 && $cached && is_readable($cached)) {
            $json = json_decode((string) file_get_contents($cached), true);
            if (is_array($json)) {
                $log[] = 'Continuing Lipsey catalog cache: ' . basename($cached);
                return $this->extract_items($json);
            }
            update_option(self::OPTION_BATCH_OFFSET, 0);
        }

        $data = $this->api_get('/api/Integration/Items/CatalogFeed');
        $dir = WP_CONTENT_DIR . '/uploads/mgw-lipseys-cache';
        if (!wp_mkdir_p($dir)) {
            throw new Exception('Could not create ' . $dir);
        }
        $path = $dir . '/catalog-feed-latest.json';
        file_put_contents($path, wp_json_encode($data));
        update_option(self::OPTION_CACHE_FILE, $path);
        $items = $this->extract_items($data);
        $log[] = 'Fetched CatalogFeed (' . count($items) . ' items).';
        return $items;
    }

    private function extract_items($data) {
        if (!is_array($data)) {
            return [];
        }
        if (isset($data['data']['items']) && is_array($data['data']['items'])) {
            return $data['data']['items'];
        }
        if (isset($data['data']) && is_array($data['data']) && isset($data['data'][0])) {
            return $data['data'];
        }
        if (isset($data['items']) && is_array($data['items'])) {
            return $data['items'];
        }
        return [];
    }

    private function item_to_row(array $item) {
        $row = [];
        foreach ($item as $k => $v) {
            if (is_bool($v)) {
                $row[$k] = $v ? '1' : '0';
            } elseif (is_scalar($v) || $v === null) {
                $row[$k] = (string) ($v ?? '');
            }
        }
        $img = $this->resolve_image($item);
        if ($img !== '') {
            $row['image_url'] = $img;
            $row['imageUrl'] = $img;
        }
        return $row;
    }

    private function resolve_image(array $item) {
        foreach (['imageUrl', 'imageURL', 'ImageUrl'] as $k) {
            if (!empty($item[$k]) && filter_var($item[$k], FILTER_VALIDATE_URL)) {
                return (string) $item[$k];
            }
        }
        $name = (string) ($item['imageName'] ?? $item['ImageName'] ?? '');
        $name = trim($name);
        if ($name === '') {
            return '';
        }
        if (filter_var($name, FILTER_VALIDATE_URL)) {
            return $name;
        }
        return 'https://www.lipseyscloud.com/images/' . ltrim($name, '/');
    }

    private function item_sku(array $item) {
        foreach (['itemNo', 'itemNumber', 'ItemNo', 'itemno'] as $k) {
            if (!empty($item[$k])) {
                return MGW_Vendor_Offers::sanitize_sku((string) $item[$k]);
            }
        }
        return '';
    }

    private function row_to_offer(array $row, array $map) {
        $n = class_exists('MGW_Normalizer') ? MGW_Normalizer::normalize($row, $map) : $row;
        $sku = MGW_Vendor_Offers::sanitize_sku((string) ($n['sku'] ?? $this->item_sku($row)));
        if ($sku === '') {
            return null;
        }
        $extra = [];
        foreach (['caliber', 'capacity', 'bullet_type', 'grain', 'round_count', 'gauge', 'style', 'product_line'] as $k) {
            if (!empty($n[$k])) {
                $extra[$k] = $n[$k];
            }
        }
        if (!empty($row['caliberGauge'])) {
            $extra['caliber'] = $row['caliberGauge'];
        }
        foreach (['manufacturerModelNumber', 'mfgItemNumber', 'manufacturerItemNumber', 'modelNumber', 'mfgNumber'] as $mk) {
            if (!empty($row[$mk])) {
                $extra['mfr_item'] = trim((string) $row[$mk]);
                break;
            }
        }
        // Lipsey itemNo is the distributor part number; keep as mfr_item fallback for portal search.
        if (empty($extra['mfr_item']) && $sku !== '') {
            $extra['mfr_item'] = $sku;
        }
        $extra['ffl_required'] = MGW_Vendor_Offers::parse_bool($row['fflRequired'] ?? $n['ffl_required'] ?? false);
        $extra['sot_required'] = MGW_Vendor_Offers::parse_bool($row['sotRequired'] ?? $n['sot_required'] ?? false);
        $extra['nfa'] = $extra['sot_required'];

        $cat = (string) ($n['category_key'] ?? $row['type'] ?? $row['itemType'] ?? '');
        if ($extra['sot_required'] && $cat === '') {
            $cat = 'NFA';
        }

        $dealer_cost = $n['price'] ?? 0;
        $map_price = $n['map'] ?? 0;
        if (class_exists('MGW_Catalog_Helpers')) {
            $map_price = MGW_Catalog_Helpers::sanitize_map_price($map_price, $dealer_cost);
        }

        return [
            'vendor' => 'lipseys',
            'vendor_sku' => $sku,
            'upc' => (string) ($n['upc'] ?? $row['upc'] ?? ''),
            'dealer_cost' => $dealer_cost,
            'map_price' => $map_price,
            'msrp' => $n['msrp'] ?? 0,
            'qty' => (int) ($n['stock'] ?? 0),
            'can_dropship' => MGW_Vendor_Offers::parse_bool($n['can_dropship'] ?? $row['canDropship'] ?? false),
            'name' => (string) ($n['name'] ?? $sku),
            'brand' => (string) ($n['brand'] ?? ''),
            'image_url' => (string) ($n['image_url'] ?? $row['image_url'] ?? ''),
            'category_key' => $cat,
            'description' => (string) ($n['description'] ?? ''),
            'extra' => $extra,
        ];
    }

    private function vendor_map() {
        $path = MGW_VENDOR_CATALOG_PATH . 'includes/lipseys-map.json';
        if (class_exists('MGW_Normalizer')) {
            $map = MGW_Normalizer::load_map($path);
            if (is_array($map)) {
                return $map;
            }
        }
        return ['columns' => []];
    }

    /**
     * Load LIPSEYS_EMAIL / LIPSEYS_PASSWORD from Market Desk .env if WP options are empty.
     */
    private function load_from_env() {
        foreach (self::ENV_FILE_PATHS as $path) {
            if (!is_readable($path)) {
                continue;
            }
            $email = $password = '';
            foreach (preg_split('/\r\n|\r|\n/', (string) file_get_contents($path)) as $line) {
                $line = trim($line);
                if ($line === '' || strpos($line, '#') === 0) {
                    continue;
                }
                if (preg_match('/^LIPSEYS_EMAIL=(.+)$/', $line, $m)) {
                    $email = trim($m[1], " \t\n\r\0\x0B\"'");
                }
                if (preg_match('/^LIPSEYS_PASSWORD=(.+)$/', $line, $m)) {
                    $password = trim($m[1], " \t\n\r\0\x0B\"'");
                }
            }
            if ($email && $password) {
                update_option(self::OPTION_EMAIL, $email, false);
                update_option(self::OPTION_PASSWORD, $password, false);
                return true;
            }
        }
        return false;
    }

    private function credentials() {
        $email = defined('MGW_LIPSEYS_EMAIL') && MGW_LIPSEYS_EMAIL ? MGW_LIPSEYS_EMAIL : get_option(self::OPTION_EMAIL, '');
        $password = defined('MGW_LIPSEYS_PASSWORD') && MGW_LIPSEYS_PASSWORD ? MGW_LIPSEYS_PASSWORD : get_option(self::OPTION_PASSWORD, '');
        if (trim((string) $email) === '' || (string) $password === '') {
            $this->load_from_env();
            $email = get_option(self::OPTION_EMAIL, '');
            $password = get_option(self::OPTION_PASSWORD, '');
        }
        return [trim((string) $email), (string) $password];
    }

    private function token() {
        $cached = get_transient(self::TOKEN_TRANSIENT);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        list($email, $password) = $this->credentials();
        if ($email === '' || $password === '') {
            throw new Exception('Lipsey API email and password are required (Settings → Lipsey\'s Sync).');
        }
        $resp = wp_remote_post(self::API_BASE . '/api/Integration/Authentication/Login', [
            'headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
            'body' => wp_json_encode(['Email' => $email, 'Password' => $password]),
            'timeout' => 60,
        ]);
        if (is_wp_error($resp)) {
            throw new Exception($resp->get_error_message());
        }
        $code = wp_remote_retrieve_response_code($resp);
        $body = json_decode(wp_remote_retrieve_body($resp), true);
        if ($code < 200 || $code >= 300 || !is_array($body)) {
            throw new Exception('Lipsey login HTTP ' . $code);
        }
        $token = (string) ($body['token'] ?? $body['Token'] ?? $body['data']['token'] ?? '');
        if ($token === '') {
            throw new Exception('Lipsey login returned no token. Check email/password and account access.');
        }
        set_transient(self::TOKEN_TRANSIENT, $token, 50 * MINUTE_IN_SECONDS);
        return $token;
    }

    private function api_get($endpoint) {
        $resp = wp_remote_get(self::API_BASE . $endpoint, [
            'headers' => [
                'Token' => $this->token(),
                'Accept' => 'application/json',
            ],
            'timeout' => 180,
        ]);
        if (is_wp_error($resp)) {
            throw new Exception($resp->get_error_message());
        }
        $code = wp_remote_retrieve_response_code($resp);
        $raw = wp_remote_retrieve_body($resp);
        if ($code < 200 || $code >= 300) {
            $snippet = strlen($raw) > 400 ? substr($raw, 0, 400) . '…' : $raw;
            throw new Exception('Lipsey API HTTP ' . $code . ': ' . $snippet);
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new Exception('Lipsey API returned non-JSON for ' . $endpoint);
        }
        if (isset($data['success']) && $data['success'] === false) {
            $errs = isset($data['errors']) ? implode('; ', (array) $data['errors']) : 'unknown';
            throw new Exception('Lipsey API error: ' . $errs);
        }
        return $data;
    }

    private function store_status(array $log) {
        update_option(self::OPTION_LAST_SYNC, current_time('mysql'));
        update_option(self::OPTION_LAST_STATUS, implode("\n", $log));
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::log(implode(' | ', $log));
        }
    }
}
