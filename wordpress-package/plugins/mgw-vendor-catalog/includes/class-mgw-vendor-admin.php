<?php
/**
 * Product metabox + freeze fulfill vendor/SKU onto order line items.
 */
defined('ABSPATH') || exit;

class MGW_Vendor_Admin {

    /** @var self */
    private static $instance;

    public static function instance() {
        if (!self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('add_meta_boxes', [$this, 'add_meta_boxes']);
        add_action('save_post_product', [$this, 'save_product_meta'], 20, 2);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'freeze_line_item'], 20, 4);
        add_action('woocommerce_after_order_itemmeta', [$this, 'render_order_item_fulfill'], 10, 3);
        add_filter('woocommerce_hidden_order_itemmeta', [$this, 'hidden_order_itemmeta']);
        add_action('pre_get_posts', [$this, 'admin_product_search_meta']);
    }

    /**
     * Let WP admin product search match UPC, vendor SKU, and manufacturer item.
     */
    public function admin_product_search_meta($query) {
        if (!is_admin() || !$query->is_main_query()) {
            return;
        }
        $post_type = $query->get('post_type');
        if ($post_type !== 'product' && !(is_array($post_type) && in_array('product', $post_type, true))) {
            return;
        }
        $s = $query->get('s');
        if (!is_string($s) || trim($s) === '') {
            return;
        }
        $term = trim($s);
        add_filter('posts_join', [$this, 'admin_search_join'], 10, 2);
        add_filter('posts_where', [$this, 'admin_search_where'], 10, 2);
        add_filter('posts_distinct', [$this, 'admin_search_distinct'], 10, 2);
        $this->admin_search_term = $term;
    }

    /** @var string */
    private $admin_search_term = '';

    public function admin_search_join($join, $query) {
        global $wpdb;
        if ($this->admin_search_term === '') {
            return $join;
        }
        if (strpos($join, 'mgw_id_search') === false) {
            $join .= " LEFT JOIN {$wpdb->postmeta} AS mgw_id_search ON ({$wpdb->posts}.ID = mgw_id_search.post_id AND mgw_id_search.meta_key IN ('_mgw_upc','_mgw_fulfill_sku','_mgw_mfr_item')) ";
        }
        return $join;
    }

    public function admin_search_where($where, $query) {
        global $wpdb;
        if ($this->admin_search_term === '') {
            return $where;
        }
        $like = '%' . $wpdb->esc_like($this->admin_search_term) . '%';
        $where .= $wpdb->prepare(
            " OR (mgw_id_search.meta_value LIKE %s)",
            $like
        );
        return $where;
    }

    public function admin_search_distinct($distinct, $query) {
        if ($this->admin_search_term === '') {
            return $distinct;
        }
        return 'DISTINCT';
    }

    public function add_meta_boxes() {
        add_meta_box(
            'mgw_vendor_offers',
            __('Vendor offers (cost routing)', 'mgw-vendor-catalog'),
            [$this, 'render_product_box'],
            'product',
            'normal',
            'high'
        );
    }

    public function render_product_box($post) {
        $product = wc_get_product($post->ID);
        if (!$product) {
            return;
        }
        wp_nonce_field('mgw_vendor_offers_save', 'mgw_vendor_offers_nonce');

        $upc = (string) $product->get_meta('_mgw_upc');
        if ($upc === '' && method_exists($product, 'get_global_unique_id')) {
            $upc = (string) $product->get_global_unique_id();
        }
        $offers = $upc !== '' ? MGW_Vendor_Offers::get_by_upc($upc) : [];
        if (empty($offers)) {
            $fulfill_sku = (string) $product->get_meta('_mgw_fulfill_sku');
            $fulfill_vendor = (string) $product->get_meta('_mgw_fulfill_vendor');
            if ($fulfill_vendor && $fulfill_sku) {
                $row = MGW_Vendor_Offers::get_by_vendor_sku($fulfill_vendor, $fulfill_sku);
                if ($row) {
                    $offers = [$row];
                }
            }
        }

        $winner_vendor = (string) $product->get_meta('_mgw_fulfill_vendor');
        $winner_sku = (string) $product->get_meta('_mgw_fulfill_sku');
        $dealer_cost = (string) $product->get_meta('_mgw_dealer_cost');
        $can_ds = (string) $product->get_meta('_mgw_can_dropship');

        echo '<p><strong>' . esc_html__('Fulfill with', 'mgw-vendor-catalog') . ':</strong> ';
        echo esc_html($winner_vendor !== '' ? $winner_vendor . ' / ' . $winner_sku : '—');
        echo ' &nbsp; <strong>' . esc_html__('Dealer cost', 'mgw-vendor-catalog') . ':</strong> ';
        echo $dealer_cost !== '' ? wp_kses_post(wc_price((float) $dealer_cost)) : '—';
        if ($can_ds === '1') {
            echo ' &nbsp; <span style="background:#e6f4ea;padding:2px 6px;border-radius:3px;">' . esc_html__('Drop-ship eligible', 'mgw-vendor-catalog') . '</span>';
        }
        echo '</p>';

        echo '<p class="description">' . esc_html__('Lipsey\'s supplies every UPC it lists, including when its quantity is zero. Chattanooga supplies a UPC only when Lipsey\'s does not list it.', 'mgw-vendor-catalog') . '</p>';

        if (empty($offers)) {
            echo '<p>' . esc_html__('No vendor offer rows yet. Run Chattanooga or Lipsey’s sync.', 'mgw-vendor-catalog') . '</p>';
            return;
        }

        echo '<table class="widefat striped"><thead><tr>';
        echo '<th>' . esc_html__('Vendor', 'mgw-vendor-catalog') . '</th>';
        echo '<th>' . esc_html__('Vendor SKU', 'mgw-vendor-catalog') . '</th>';
        echo '<th>' . esc_html__('Dealer cost', 'mgw-vendor-catalog') . '</th>';
        echo '<th>' . esc_html__('Qty', 'mgw-vendor-catalog') . '</th>';
        echo '<th>' . esc_html__('MSRP / MAP', 'mgw-vendor-catalog') . '</th>';
        echo '<th>' . esc_html__('Drop ship', 'mgw-vendor-catalog') . '</th>';
        echo '<th>' . esc_html__('Winner', 'mgw-vendor-catalog') . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($offers as $o) {
            $is_winner = ((string) ($o['vendor'] ?? '') === $winner_vendor && (string) ($o['vendor_sku'] ?? '') === $winner_sku);
            echo '<tr>';
            echo '<td>' . esc_html((string) ($o['vendor'] ?? '')) . '</td>';
            echo '<td><code>' . esc_html((string) ($o['vendor_sku'] ?? '')) . '</code></td>';
            echo '<td>' . wp_kses_post(wc_price((float) ($o['dealer_cost'] ?? 0))) . '</td>';
            echo '<td>' . esc_html((string) (int) ($o['qty'] ?? 0)) . '</td>';
            echo '<td>' . esc_html((string) ($o['msrp'] ?? '')) . ' / ' . esc_html((string) ($o['map_price'] ?? '')) . '</td>';
            echo '<td>' . (!empty($o['can_dropship']) ? esc_html__('Yes', 'mgw-vendor-catalog') : esc_html__('No', 'mgw-vendor-catalog')) . '</td>';
            echo '<td>' . ($is_winner ? '<strong>' . esc_html__('Yes', 'mgw-vendor-catalog') . '</strong>' : '') . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
        echo '<p class="description">' . esc_html__('Shelf price is the supplying dealer\'s MSRP when that MSRP is at or above its MAP. Otherwise the shelf price is that dealer\'s MAP. Dealer cost is never the shelf price.', 'mgw-vendor-catalog') . '</p>';
    }

    /** @var bool */
    private static $saving = false;

    public function save_product_meta($post_id, $post) {
        if (self::$saving) {
            return;
        }
        if (!isset($_POST['mgw_vendor_offers_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mgw_vendor_offers_nonce'])), 'mgw_vendor_offers_save')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        delete_post_meta($post_id, '_mgw_fulfill_lock');
        $product = wc_get_product($post_id);
        if ($product && class_exists('MGW_Product_Projector')) {
            $upc = (string) $product->get_meta('_mgw_upc');
            $vendor = (string) $product->get_meta('_mgw_fulfill_vendor');
            $sku = (string) $product->get_meta('_mgw_fulfill_sku');
            self::$saving = true;
            try {
                MGW_Product_Projector::project_offer([
                    'upc' => $upc,
                    'vendor' => $vendor,
                    'vendor_sku' => $sku,
                ]);
            } finally {
                self::$saving = false;
            }
        }
    }

    /**
     * Freeze routing on the line so later cost/vendor flips do not change the PO target.
     */
    public function freeze_line_item($item, $cart_item_key, $values, $order) {
        $product = $item->get_product();
        if (!$product) {
            return;
        }
        $vendor = (string) $product->get_meta('_mgw_fulfill_vendor');
        $sku = (string) $product->get_meta('_mgw_fulfill_sku');
        $cost = (string) $product->get_meta('_mgw_dealer_cost');
        $ds = (string) $product->get_meta('_mgw_can_dropship');
        if ($vendor !== '') {
            $item->add_meta_data('_mgw_fulfill_vendor', $vendor, true);
        }
        if ($sku !== '') {
            $item->add_meta_data('_mgw_fulfill_sku', $sku, true);
        }
        if ($cost !== '') {
            $item->add_meta_data('_mgw_dealer_cost', $cost, true);
        }
        $item->add_meta_data('_mgw_can_dropship', $ds === '1' ? '1' : '0', true);
    }

    public function hidden_order_itemmeta($hidden) {
        $hidden[] = '_mgw_fulfill_vendor';
        $hidden[] = '_mgw_fulfill_sku';
        $hidden[] = '_mgw_dealer_cost';
        $hidden[] = '_mgw_can_dropship';
        return $hidden;
    }

    public function render_order_item_fulfill($item_id, $item, $product) {
        if (!is_a($item, 'WC_Order_Item_Product')) {
            return;
        }
        $vendor = (string) $item->get_meta('_mgw_fulfill_vendor');
        $sku = (string) $item->get_meta('_mgw_fulfill_sku');
        if ($vendor === '' && $sku === '') {
            return;
        }
        $cost = (string) $item->get_meta('_mgw_dealer_cost');
        $ds = (string) $item->get_meta('_mgw_can_dropship');
        echo '<div class="mgw-fulfill-meta" style="margin-top:6px;padding:6px 8px;background:#f6f7f7;">';
        echo '<strong>' . esc_html__('Fulfill with', 'mgw-vendor-catalog') . ':</strong> ';
        echo esc_html($vendor . ' / ' . $sku);
        if ($cost !== '') {
            echo '<br /><strong>' . esc_html__('Dealer cost', 'mgw-vendor-catalog') . ':</strong> ' . wp_kses_post(wc_price((float) $cost));
        }
        if ($ds === '1') {
            echo '<br />' . esc_html__('Drop-ship eligible (manual PO)', 'mgw-vendor-catalog');
        }
        echo '</div>';
    }
}
