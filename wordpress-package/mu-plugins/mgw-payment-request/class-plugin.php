<?php
/**
 * Off-catalog payment requests paid through existing EPX order-pay page.
 *
 * @package MGW_Payment_Request
 */
defined( 'ABSPATH' ) || exit;

class MGW_Payment_Request {

	const META_FLAG        = '_mgw_payment_request';
	const META_WHY         = '_mgw_payment_why';
	const META_EMAILED     = '_mgw_evidence_email_sent';
	const META_LAST4       = '_mgw_epx_last4';
	const META_FFL         = '_mgw_ffl_requires_verification';
	const META_CARD_FEE    = '_mgw_card_processing_fee';
	const META_INVOICE_PDF = '_mgw_official_invoice_path';
	const META_PRE_FEE     = '_mgw_pre_fee_total';

	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 60 );
		add_action( 'admin_post_mgw_pr_create', array( __CLASS__, 'handle_create' ) );
		add_action( 'admin_post_mgw_pr_download_pdf', array( __CLASS__, 'handle_download_pdf' ) );
		add_action( 'admin_post_mgw_pr_download_invoice', array( __CLASS__, 'handle_download_invoice' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_metabox' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
		add_action( 'wp', array( __CLASS__, 'bridge_pay_nonce_for_epx' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_pay_assets' ) );
		add_action( 'woocommerce_pay_order_before_payment', array( __CLASS__, 'pay_page_notices' ) );
		add_action( 'woocommerce_pay_order_before_payment', array( __CLASS__, 'pay_page_billing_fields' ), 15 );
		add_action( 'woocommerce_before_pay_action', array( __CLASS__, 'save_pay_page_billing' ) );
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'on_payment_complete' ), 20, 1 );
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'filter_pay_gateways' ) );
		add_filter( 'woocommerce_order_email_verification_required', array( __CLASS__, 'skip_email_verify' ), 10, 3 );
		add_filter( 'woocommerce_email_attachments', array( __CLASS__, 'attach_official_invoice_pdf' ), 20, 3 );
	}

	/**
	 * EPX validate_fields() historically required the cart-checkout nonce.
	 * The order-pay form posts woocommerce-pay-nonce instead, which made every
	 * pay-link charge fail with "Security verification failed."
	 */
	public static function bridge_pay_nonce_for_epx() {
		if ( empty( $_POST['woocommerce_pay'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		if ( ! empty( $_POST['woocommerce-process-checkout-nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		$pay_nonce = isset( $_POST['woocommerce-pay-nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce-pay-nonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $pay_nonce || ! wp_verify_nonce( $pay_nonce, 'woocommerce-pay' ) ) {
			return;
		}
		$_POST['woocommerce-process-checkout-nonce'] = wp_create_nonce( 'woocommerce-process_checkout' );
	}

	public static function enqueue_pay_assets() {
		if ( ! function_exists( 'is_checkout_pay_page' ) || ! is_checkout_pay_page() ) {
			return;
		}
		$css = MGW_PAYMENT_REQUEST_DIR . '/assets/pay.css';
		$js  = MGW_PAYMENT_REQUEST_DIR . '/assets/pay.js';
		if ( ! is_readable( $css ) || ! is_readable( $js ) ) {
			return;
		}
		$base = WPMU_PLUGIN_URL . '/mgw-payment-request/assets';
		wp_enqueue_style( 'mgw-pr-pay', $base . '/pay.css', array(), (string) filemtime( $css ) );
		wp_enqueue_script( 'mgw-pr-pay', $base . '/pay.js', array(), (string) filemtime( $js ), true );
	}

	public static function admin_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Create payment request', 'mgw-pr' ),
			__( 'Create payment request', 'mgw-pr' ),
			'manage_woocommerce',
			'mgw-payment-request',
			array( __CLASS__, 'render_admin_page' )
		);
	}

	public static function add_metabox() {
		$order = self::current_admin_order();
		if ( ! $order instanceof WC_Order || '1' !== $order->get_meta( self::META_FLAG, true ) ) {
			return;
		}
		$screens = array( 'shop_order', 'woocommerce_page_wc-orders' );
		foreach ( $screens as $screen ) {
			add_meta_box(
				'mgw-payment-request',
				__( 'Payment request', 'mgw-pr' ),
				array( __CLASS__, 'render_metabox' ),
				$screen,
				'side',
				'high'
			);
		}
	}

	/**
	 * @return WC_Order|null
	 */
	private static function current_admin_order() {
		if ( isset( $_GET['id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$order = wc_get_order( absint( $_GET['id'] ) );
			if ( $order instanceof WC_Order ) {
				return $order;
			}
		}
		if ( isset( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$order = wc_get_order( absint( $_GET['post'] ) );
			if ( $order instanceof WC_Order ) {
				return $order;
			}
		}
		return null;
	}

	/**
	 * @param WP_Post|WC_Order $post_or_order
	 */
	public static function render_metabox( $post_or_order ) {
		$order = self::order_from_metabox( $post_or_order );
		if ( ! $order instanceof WC_Order || '1' !== $order->get_meta( self::META_FLAG, true ) ) {
			return;
		}

		$why = $order->get_meta( self::META_WHY, true );
		$url = $order->get_checkout_payment_url();
		$pdf = wp_nonce_url(
			admin_url( 'admin-post.php?action=mgw_pr_download_pdf&order_id=' . $order->get_id() ),
			'mgw_pr_download_' . $order->get_id()
		);
		echo '<p><strong>' . esc_html__( 'Why / source', 'mgw-pr' ) . '</strong><br />' . esc_html( (string) $why ) . '</p>';
		if ( $order->needs_payment() ) {
			echo '<p><strong>' . esc_html__( 'Pay URL', 'mgw-pr' ) . '</strong><br /><input type="text" readonly class="widefat" value="' . esc_attr( $url ) . '" onclick="this.select();" /></p>';
		}
		$inv = wp_nonce_url(
			admin_url( 'admin-post.php?action=mgw_pr_download_invoice&order_id=' . $order->get_id() ),
			'mgw_pr_invoice_' . $order->get_id()
		);
		$fee = (float) $order->get_meta( self::META_CARD_FEE, true );
		if ( $fee > 0 ) {
			echo '<p><strong>' . esc_html__( 'Card processing fee', 'mgw-pr' ) . '</strong><br />' . wp_kses_post( wc_price( $fee ) ) . '</p>';
		}
		echo '<p><a class="button button-primary" href="' . esc_url( $inv ) . '">' . esc_html__( 'Download official invoice', 'mgw-pr' ) . '</a></p>';
		echo '<p><a class="button" href="' . esc_url( $pdf ) . '">' . esc_html__( 'Download evidence PDF', 'mgw-pr' ) . '</a></p>';
	}

	/**
	 * @param mixed $post_or_order
	 * @return WC_Order|null
	 */
	private static function order_from_metabox( $post_or_order ) {
		if ( $post_or_order instanceof WC_Order ) {
			return $post_or_order;
		}
		if ( isset( $post_or_order->ID ) ) {
			return wc_get_order( $post_or_order->ID );
		}
		return null;
	}

	public static function render_admin_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to create payment requests.', 'mgw-pr' ) );
		}

		$created = isset( $_GET['created'] ) ? absint( $_GET['created'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$mailed  = isset( $_GET['mailed'] ) ? sanitize_key( wp_unslash( $_GET['mailed'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$error   = isset( $_GET['mgw_pr_error'] ) ? sanitize_text_field( wp_unslash( $_GET['mgw_pr_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $created ) {
			$order = wc_get_order( $created );
			if ( $order instanceof WC_Order ) {
				$url = $order->get_checkout_payment_url();
				echo '<div class="notice notice-success"><p>';
				echo esc_html( sprintf( __( 'Payment request #%d created.', 'mgw-pr' ), $created ) );
				echo '</p>';
				if ( '1' === $mailed ) {
					echo '<p>' . esc_html__( 'Invoice email sent to the customer with the pay link.', 'mgw-pr' ) . '</p>';
				} elseif ( '0' === $mailed ) {
					echo '<p>' . esc_html__( 'The invoice email did not send. Copy the pay URL below and send it to the customer yourself.', 'mgw-pr' ) . '</p>';
				}
				echo '<p><strong>' . esc_html__( 'Pay URL', 'mgw-pr' ) . '</strong><br />';
				echo '<input type="text" readonly class="large-text" value="' . esc_attr( $url ) . '" onclick="this.select();" /></p>';
				echo '<p><a class="button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open pay page', 'mgw-pr' ) . '</a> ';
				echo '<a class="button" href="' . esc_url( $order->get_edit_order_url() ) . '">' . esc_html__( 'View order', 'mgw-pr' ) . '</a></p></div>';
			}
		}
		if ( $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
		}

		$action = admin_url( 'admin-post.php' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Create payment request', 'mgw-pr' ); ?></h1>
			<p><?php esc_html_e( 'Payment collection only. Enter the customer (so you can send the pay link), the item, and totals. The customer enters their own billing address on the pay page for the card. FFL copies, Master FFL emails, and USPS labels stay in your existing workflow.', 'mgw-pr' ); ?></p>
			<form method="post" action="<?php echo esc_url( $action ); ?>">
				<input type="hidden" name="action" value="mgw_pr_create" />
				<?php wp_nonce_field( 'mgw_pr_create' ); ?>

				<h2><?php esc_html_e( 'Why / source (required)', 'mgw-pr' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="mgw_why"><?php esc_html_e( 'Why this sale exists', 'mgw-pr' ); ?></label></th>
						<td>
							<textarea name="mgw_why" id="mgw_why" class="large-text" rows="3" required placeholder="<?php esc_attr_e( 'Gunbroker #12345678 — or Special order 9mm for Jane Doe', 'mgw-pr' ); ?>"></textarea>
							<p class="description"><?php esc_html_e( 'Shown to the customer on the pay page and printed on the chargeback evidence PDF. Example: Gunbroker #12345678.', 'mgw-pr' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Customer', 'mgw-pr' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Used to email the pay link. The customer will enter or confirm billing details when they pay.', 'mgw-pr' ); ?></p>
				<table class="form-table">
					<tr>
						<th><label for="mgw_first"><?php esc_html_e( 'First name', 'mgw-pr' ); ?></label></th>
						<td><input type="text" class="regular-text" name="mgw_first" id="mgw_first" required /></td>
					</tr>
					<tr>
						<th><label for="mgw_last"><?php esc_html_e( 'Last name', 'mgw-pr' ); ?></label></th>
						<td><input type="text" class="regular-text" name="mgw_last" id="mgw_last" required /></td>
					</tr>
					<tr>
						<th><label for="mgw_email"><?php esc_html_e( 'Email', 'mgw-pr' ); ?></label></th>
						<td><input type="email" class="regular-text" name="mgw_email" id="mgw_email" required /></td>
					</tr>
					<tr>
						<th><label for="mgw_phone"><?php esc_html_e( 'Phone', 'mgw-pr' ); ?></label></th>
						<td><input type="text" class="regular-text" name="mgw_phone" id="mgw_phone" /></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Items and totals', 'mgw-pr' ); ?></h2>
				<table class="widefat striped" style="max-width:900px;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Description', 'mgw-pr' ); ?></th>
							<th style="width:80px;"><?php esc_html_e( 'Qty', 'mgw-pr' ); ?></th>
							<th style="width:120px;"><?php esc_html_e( 'Unit price', 'mgw-pr' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php for ( $i = 0; $i < 3; $i++ ) : ?>
							<tr>
								<td><input type="text" class="large-text" name="mgw_item_name[]" <?php echo 0 === $i ? 'required' : ''; ?> /></td>
								<td><input type="number" min="1" step="1" name="mgw_item_qty[]" value="<?php echo 0 === $i ? '1' : ''; ?>" /></td>
								<td><input type="number" min="0" step="0.01" name="mgw_item_price[]" <?php echo 0 === $i ? 'required' : ''; ?> /></td>
							</tr>
						<?php endfor; ?>
					</tbody>
				</table>
				<table class="form-table">
					<tr>
						<th><label for="mgw_shipping"><?php esc_html_e( 'Shipping amount', 'mgw-pr' ); ?></label></th>
						<td>
							<input type="number" min="0" step="0.01" name="mgw_shipping" id="mgw_shipping" value="0.00" />
							<p class="description"><?php esc_html_e( 'Dollar amount to charge. You still buy the label in USPS yourself.', 'mgw-pr' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="mgw_tax"><?php esc_html_e( 'Tax', 'mgw-pr' ); ?></label></th>
						<td><input type="number" min="0" step="0.01" name="mgw_tax" id="mgw_tax" value="0.00" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Card processing fee', 'mgw-pr' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="mgw_add_card_fee" value="1" checked />
								<?php esc_html_e( 'Add 4% credit card processing gross-up (3.8461% of the charged total) as “Credit card processing fee” so you net the invoice amount after EPX fees.', 'mgw-pr' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Email customer', 'mgw-pr' ); ?></th>
						<td><label><input type="checkbox" name="mgw_email_customer" value="1" checked /> <?php esc_html_e( 'Send WooCommerce invoice email with the pay link and official PDF.', 'mgw-pr' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button( __( 'Create payment request', 'mgw-pr' ) ); ?>
			</form>
		</div>
		<?php
	}

	public static function handle_create() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'mgw-pr' ) );
		}
		check_admin_referer( 'mgw_pr_create' );

		try {
			$data = self::data_from_admin_post();
			$result = self::create_payment_request( $data );
		} catch ( Exception $e ) {
			wp_safe_redirect(
				add_query_arg(
					'mgw_pr_error',
					$e->getMessage(),
					admin_url( 'admin.php?page=mgw-payment-request' )
				)
			);
			exit;
		}

		$mailed = 'skip';
		if ( ! empty( $data['email_customer'] ) ) {
			$mailed = ! empty( $result['email_sent'] ) ? '1' : '0';
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'created' => $result['order_id'],
					'mailed'  => $mailed,
				),
				admin_url( 'admin.php?page=mgw-payment-request' )
			)
		);
		exit;
	}

	/**
	 * @return array
	 */
	private static function data_from_admin_post() {
		$why   = isset( $_POST['mgw_why'] ) ? sanitize_textarea_field( wp_unslash( $_POST['mgw_why'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$email = isset( $_POST['mgw_email'] ) ? sanitize_email( wp_unslash( $_POST['mgw_email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$first = isset( $_POST['mgw_first'] ) ? sanitize_text_field( wp_unslash( $_POST['mgw_first'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$last  = isset( $_POST['mgw_last'] ) ? sanitize_text_field( wp_unslash( $_POST['mgw_last'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$names  = isset( $_POST['mgw_item_name'] ) ? (array) wp_unslash( $_POST['mgw_item_name'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$qtys   = isset( $_POST['mgw_item_qty'] ) ? (array) wp_unslash( $_POST['mgw_item_qty'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$prices = isset( $_POST['mgw_item_price'] ) ? (array) wp_unslash( $_POST['mgw_item_price'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$lines  = array();
		foreach ( $names as $i => $name ) {
			$name = sanitize_text_field( (string) $name );
			if ( '' === $name ) {
				continue;
			}
			$qty   = isset( $qtys[ $i ] ) ? max( 1, absint( $qtys[ $i ] ) ) : 1;
			$price = isset( $prices[ $i ] ) ? (float) wc_format_decimal( $prices[ $i ] ) : 0;
			$lines[] = array(
				'name'  => $name,
				'qty'   => $qty,
				'price' => $price,
			);
		}
		return array(
			'why'            => $why,
			'email'          => $email,
			'first_name'     => $first,
			'last_name'      => $last,
			'phone'          => isset( $_POST['mgw_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['mgw_phone'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'items'          => $lines,
			'shipping'       => isset( $_POST['mgw_shipping'] ) ? (float) wc_format_decimal( wp_unslash( $_POST['mgw_shipping'] ) ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'tax'            => isset( $_POST['mgw_tax'] ) ? (float) wc_format_decimal( wp_unslash( $_POST['mgw_tax'] ) ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'email_customer' => ! empty( $_POST['mgw_email_customer'] ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'add_card_fee'   => ! empty( $_POST['mgw_add_card_fee'] ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
		);
	}

	/**
	 * Boolean from REST/admin payload. Missing key uses $default (true for card fee).
	 *
	 * @param array        $data Payload.
	 * @param string|array $keys Key or keys to check.
	 * @param bool         $default Default when none of the keys are present.
	 * @return bool
	 */
	private static function payload_bool( $data, $keys, $default = true ) {
		foreach ( (array) $keys as $key ) {
			if ( ! array_key_exists( $key, $data ) || null === $data[ $key ] ) {
				continue;
			}
			$v = $data[ $key ];
			if ( is_bool( $v ) ) {
				return $v;
			}
			if ( is_numeric( $v ) ) {
				return (bool) (int) $v;
			}
			$s = strtolower( trim( (string) $v ) );
			if ( in_array( $s, array( '0', 'false', 'no', 'off', '' ), true ) ) {
				return false;
			}
			return true;
		}
		return (bool) $default;
	}

	/**
	 * Shared create engine for admin form + REST.
	 *
	 * @param array $data Normalized request payload.
	 * @return array{order:WC_Order,order_id:int,order_number:string,pay_url:string,email_sent:bool,pre_fee:float,card_fee:float,total:float,invoice_pdf_path:string,invoice_pdf_base64:string}
	 */
	public static function create_payment_request( array $data ) {
		$why   = isset( $data['why'] ) ? trim( (string) $data['why'] ) : '';
		$email = isset( $data['email'] ) ? sanitize_email( (string) $data['email'] ) : '';
		$first = isset( $data['first_name'] ) ? sanitize_text_field( (string) $data['first_name'] ) : '';
		$last  = isset( $data['last_name'] ) ? sanitize_text_field( (string) $data['last_name'] ) : '';
		if ( '' === $why || ! is_email( $email ) || '' === $first || '' === $last ) {
			throw new Exception( __( 'Name, email, and why/source are required.', 'mgw-pr' ) );
		}

		$lines = array();
		foreach ( (array) ( $data['items'] ?? array() ) as $line ) {
			$name = sanitize_text_field( (string) ( $line['name'] ?? '' ) );
			if ( '' === $name ) {
				continue;
			}
			$qty   = max( 1, absint( $line['qty'] ?? 1 ) );
			$price = (float) wc_format_decimal( $line['price'] ?? 0 );
			$lines[] = array(
				'name'  => $name,
				'qty'   => $qty,
				'price' => $price,
			);
		}
		if ( empty( $lines ) ) {
			throw new Exception( __( 'Add at least one item with a description and price.', 'mgw-pr' ) );
		}

		$shipping = (float) wc_format_decimal( $data['shipping'] ?? 0 );
		$tax      = (float) wc_format_decimal( $data['tax'] ?? 0 );
		$phone    = sanitize_text_field( (string) ( $data['phone'] ?? '' ) );

		$order = wc_create_order(
			array(
				'status'      => 'pending',
				'customer_id' => 0,
				'created_via' => 'mgw_payment_request',
			)
		);
		if ( is_wp_error( $order ) ) {
			throw new Exception( $order->get_error_message() );
		}

		$items_total = 0.0;
		foreach ( $lines as $line ) {
			$item = new WC_Order_Item_Product();
			$item->set_name( $line['name'] );
			$item->set_quantity( $line['qty'] );
			$subtotal = round( $line['qty'] * $line['price'], 2 );
			$items_total += $subtotal;
			$item->set_subtotal( $subtotal );
			$item->set_total( $subtotal );
			$order->add_item( $item );
		}

		if ( $shipping > 0 ) {
			$ship_item = new WC_Order_Item_Shipping();
			$ship_item->set_method_title( __( 'Shipping', 'mgw-pr' ) );
			$ship_item->set_method_id( 'flat_rate' );
			$ship_item->set_total( $shipping );
			$order->add_item( $ship_item );
		}

		if ( $tax > 0 ) {
			$fee = new WC_Order_Item_Fee();
			$fee->set_name( __( 'Sales tax', 'mgw-pr' ) );
			$fee->set_amount( $tax );
			$fee->set_total( $tax );
			$fee->set_tax_status( 'none' );
			$order->add_item( $fee );
		}

		$pre_fee      = round( $items_total + max( 0, $shipping ) + max( 0, $tax ), 2 );
		$add_card_fee = self::payload_bool( $data, array( 'add_card_fee', 'addCardFee' ), true );
		$card_fee     = $add_card_fee ? MGW_Payment_Request_Invoice_PDF::card_fee_amount( $pre_fee ) : 0.0;
		if ( $card_fee > 0 ) {
			$fee = new WC_Order_Item_Fee();
			$fee->set_name( MGW_Payment_Request_Invoice_PDF::FEE_LABEL );
			$fee->set_amount( $card_fee );
			$fee->set_total( $card_fee );
			$fee->set_tax_status( 'none' );
			$order->add_item( $fee );
		}

		$order->set_currency( 'USD' );
		$order->set_billing_first_name( $first );
		$order->set_billing_last_name( $last );
		$order->set_billing_email( $email );
		$order->set_billing_phone( $phone );
		$order->set_billing_country( 'US' );

		$order->set_customer_note( $why );
		$order->update_meta_data( self::META_FLAG, '1' );
		$order->update_meta_data( self::META_WHY, $why );
		$order->update_meta_data( self::META_CARD_FEE, wc_format_decimal( $card_fee, 2 ) );
		$order->update_meta_data( self::META_PRE_FEE, wc_format_decimal( $pre_fee, 2 ) );

		if ( isset( WC()->payment_gateways ) ) {
			$gateways = WC()->payment_gateways()->payment_gateways();
			if ( isset( $gateways['epx'] ) ) {
				$order->set_payment_method( $gateways['epx'] );
			}
		}

		$order->calculate_totals( false );
		$order->save();

		$pdf_path = self::store_official_invoice_pdf( $order, false );
		$pdf_b64  = '';
		if ( $pdf_path && is_readable( $pdf_path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$pdf_b64 = base64_encode( (string) file_get_contents( $pdf_path ) );
		}

		$order->add_order_note(
			sprintf(
				/* translators: 1: why/source 2: card fee amount */
				__( 'Payment request created. Source: %1$s. Card fee: %2$s.', 'mgw-pr' ),
				$why,
				wc_price( $card_fee )
			)
		);

		$email_sent = false;
		if ( ! empty( $data['email_customer'] ) && $order->get_billing_email() ) {
			$mail_failed = false;
			$on_fail     = static function () use ( &$mail_failed ) {
				$mail_failed = true;
			};
			add_action( 'wp_mail_failed', $on_fail );
			WC()->mailer()->customer_invoice( $order );
			remove_action( 'wp_mail_failed', $on_fail );
			$email_sent = ! $mail_failed;
		}

		return array(
			'order'              => $order,
			'order_id'           => $order->get_id(),
			'order_number'       => $order->get_order_number(),
			'pay_url'            => $order->get_checkout_payment_url(),
			'email_sent'         => $email_sent,
			'pre_fee'            => $pre_fee,
			'card_fee'           => $card_fee,
			'total'              => (float) $order->get_total(),
			'invoice_pdf_path'   => $pdf_path ? $pdf_path : '',
			'invoice_pdf_base64' => $pdf_b64,
			'why'                => $why,
			'customer'           => array(
				'first_name' => $first,
				'last_name'  => $last,
				'email'      => $email,
				'phone'      => $phone,
			),
			'items'              => $lines,
			'shipping'           => $shipping,
			'tax'                => $tax,
		);
	}

	/**
	 * @param WC_Order $order
	 * @param bool     $paid
	 * @return string Absolute path or empty.
	 */
	public static function store_official_invoice_pdf( WC_Order $order, $paid = false ) {
		$pdf_bin = MGW_Payment_Request_Invoice_PDF::from_order(
			$order,
			array(
				'paid' => (bool) $paid,
			)
		);
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return '';
		}
		$dir = trailingslashit( $upload['basedir'] ) . 'mgw-invoices';
		if ( ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		$suffix = $paid ? 'paid' : 'due';
		$path   = trailingslashit( $dir ) . 'invoice-' . $order->get_id() . '-' . $suffix . '.pdf';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === file_put_contents( $path, $pdf_bin ) ) {
			return '';
		}
		$order->update_meta_data( self::META_INVOICE_PDF, $path );
		$order->save();
		return $path;
	}

	/**
	 * Attach official invoice PDF to customer invoice emails for payment requests.
	 *
	 * @param array    $attachments
	 * @param string   $email_id
	 * @param WC_Order $order
	 * @return array
	 */
	public static function attach_official_invoice_pdf( $attachments, $email_id, $order ) {
		if ( 'customer_invoice' !== $email_id || ! $order instanceof WC_Order ) {
			return $attachments;
		}
		if ( '1' !== $order->get_meta( self::META_FLAG, true ) ) {
			return $attachments;
		}
		$path = (string) $order->get_meta( self::META_INVOICE_PDF, true );
		if ( ! $path || ! is_readable( $path ) ) {
			$path = self::store_official_invoice_pdf( $order, $order->is_paid() );
		}
		if ( $path && is_readable( $path ) ) {
			$attachments[] = $path;
		}
		return $attachments;
	}

	public static function register_rest_routes() {
		register_rest_route(
			'mgw/v1',
			'/payment-requests',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_create_payment_request' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
			)
		);
		register_rest_route(
			'mgw/v1',
			'/payment-requests/(?P<id>\\d+)/invoice-pdf',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_get_invoice_pdf' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
			)
		);
	}

	/**
	 * @return bool|WP_Error
	 */
	public static function rest_permission() {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		$hdr = isset( $_SERVER['HTTP_X_MGW_LEDGER_KEY'] ) ? (string) wp_unslash( $_SERVER['HTTP_X_MGW_LEDGER_KEY'] ) : '';
		$expected = '';
		if ( defined( 'MGW_LEDGER_PR_SECRET' ) && MGW_LEDGER_PR_SECRET ) {
			$expected = (string) MGW_LEDGER_PR_SECRET;
		} else {
			$expected = (string) get_option( 'mgw_ledger_pr_secret', '' );
		}
		if ( $expected && $hdr && hash_equals( $expected, $hdr ) ) {
			return true;
		}
		return new WP_Error(
			'mgw_pr_forbidden',
			__( 'WooCommerce manager credentials or Ledger API key are required.', 'mgw-pr' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_create_payment_request( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		$data = array(
			'why'            => $params['why'] ?? '',
			'email'          => $params['email'] ?? '',
			'first_name'     => $params['first_name'] ?? ( $params['firstName'] ?? '' ),
			'last_name'      => $params['last_name'] ?? ( $params['lastName'] ?? '' ),
			'phone'          => $params['phone'] ?? '',
			'items'          => $params['items'] ?? array(),
			'shipping'       => $params['shipping'] ?? 0,
			'tax'            => $params['tax'] ?? 0,
			'email_customer' => self::payload_bool( $params, array( 'email_customer', 'emailCustomer' ), true ),
			'add_card_fee'   => self::payload_bool( $params, array( 'add_card_fee', 'addCardFee' ), true ),
		);
		try {
			$result = self::create_payment_request( $data );
		} catch ( Exception $e ) {
			return new WP_Error( 'mgw_pr_create_failed', $e->getMessage(), array( 'status' => 400 ) );
		}
		return rest_ensure_response(
			array(
				'ok'                 => true,
				'order_id'           => $result['order_id'],
				'order_number'       => $result['order_number'],
				'pay_url'            => $result['pay_url'],
				'email_sent'         => $result['email_sent'],
				'pre_fee'            => $result['pre_fee'],
				'card_fee'           => $result['card_fee'],
				'total'              => $result['total'],
				'why'                => $result['why'],
				'customer'           => $result['customer'],
				'items'              => $result['items'],
				'shipping'           => $result['shipping'],
				'tax'                => $result['tax'],
				'invoice_pdf_base64' => $result['invoice_pdf_base64'],
				'edit_url'           => $result['order']->get_edit_order_url(),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_get_invoice_pdf( WP_REST_Request $request ) {
		$order = wc_get_order( absint( $request['id'] ) );
		if ( ! $order instanceof WC_Order || '1' !== $order->get_meta( self::META_FLAG, true ) ) {
			return new WP_Error( 'mgw_pr_not_found', __( 'Payment request not found.', 'mgw-pr' ), array( 'status' => 404 ) );
		}
		$paid = $order->is_paid() || in_array( $order->get_status(), array( 'processing', 'completed' ), true );
		$path = self::store_official_invoice_pdf( $order, $paid );
		if ( ! $path || ! is_readable( $path ) ) {
			return new WP_Error( 'mgw_pr_pdf', __( 'Could not build invoice PDF.', 'mgw-pr' ), array( 'status' => 500 ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$bin = (string) file_get_contents( $path );
		return rest_ensure_response(
			array(
				'ok'                 => true,
				'order_id'           => $order->get_id(),
				'paid'               => (bool) $paid,
				'invoice_pdf_base64' => base64_encode( $bin ),
			)
		);
	}

	public static function handle_download_invoice() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'mgw-pr' ) );
		}
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'mgw_pr_invoice_' . $order_id );
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || '1' !== $order->get_meta( self::META_FLAG, true ) ) {
			wp_die( esc_html__( 'Order not found.', 'mgw-pr' ) );
		}
		$paid = $order->is_paid() || in_array( $order->get_status(), array( 'processing', 'completed' ), true );
		$pdf  = MGW_Payment_Request_Invoice_PDF::from_order( $order, array( 'paid' => $paid ) );
		$name = 'mgw-invoice-' . $order->get_order_number() . ( $paid ? '-paid' : '' ) . '.pdf';
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	public static function pay_page_notices() {
		$order = self::current_pay_order();
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$why = $order->get_meta( self::META_WHY, true );
		if ( $why ) {
			echo '<div class="woocommerce-info mgw-pr-why"><strong>' . esc_html__( 'This payment', 'mgw-pr' ) . ':</strong> ' . esc_html( (string) $why ) . '</div>';
		}
	}

	/**
	 * Customer enters billing on the order-pay page (AVS / card).
	 */
	public static function pay_page_billing_fields() {
		$order = self::current_pay_order();
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$fields = self::pay_billing_fields();
		echo '<div class="woocommerce-billing-fields mgw-pr-billing" style="margin:1.5em 0 2em;">';
		echo '<style>.mgw-pr-billing #billing_country_field{display:none!important;}</style>';
		echo '<h3>' . esc_html__( 'Billing details', 'woocommerce' ) . '</h3>';
		echo '<p>' . esc_html__( 'Enter the billing name and address for the card you are using. This is not the shipping address.', 'mgw-pr' ) . '</p>';
		echo '<input type="hidden" name="billing_country" id="billing_country" value="US" />';
		echo '<div class="woocommerce-billing-fields__field-wrapper">';
		foreach ( $fields as $key => $field ) {
			woocommerce_form_field( $key, $field, self::pay_billing_value( $order, $key ) );
		}
		echo '</div></div>';
	}

	/**
	 * Save customer billing onto the order before EPX charges the card.
	 *
	 * @param WC_Order $order
	 */
	public static function save_pay_page_billing( $order ) {
		if ( ! $order instanceof WC_Order || '1' !== $order->get_meta( self::META_FLAG, true ) ) {
			return;
		}

		$map = array(
			'billing_first_name' => 'set_billing_first_name',
			'billing_last_name'  => 'set_billing_last_name',
			'billing_address_1'  => 'set_billing_address_1',
			'billing_address_2'  => 'set_billing_address_2',
			'billing_city'       => 'set_billing_city',
			'billing_state'      => 'set_billing_state',
			'billing_postcode'   => 'set_billing_postcode',
			'billing_phone'      => 'set_billing_phone',
			'billing_email'      => 'set_billing_email',
		);

		$fields = self::pay_billing_fields();
		$ok     = true;
		foreach ( $fields as $key => $field ) {
			$raw   = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$value = 'billing_email' === $key ? sanitize_email( $raw ) : sanitize_text_field( $raw );
			if ( ! empty( $field['required'] ) && '' === $value ) {
				$label = isset( $field['label'] ) ? $field['label'] : $key;
				/* translators: %s: field label */
				wc_add_notice( sprintf( __( '%s is a required field.', 'woocommerce' ), $label ), 'error' );
				$ok = false;
				continue;
			}
			if ( 'billing_email' === $key && $value && ! is_email( $value ) ) {
				wc_add_notice( __( 'Please enter a valid email address.', 'woocommerce' ), 'error' );
				$ok = false;
				continue;
			}
			if ( isset( $map[ $key ] ) ) {
				$order->{$map[ $key ]}( $value );
			}
		}
		$order->set_billing_country( 'US' );
		$order->save();

		if ( ! $ok ) {
			return;
		}
	}

	/**
	 * @return WC_Order|null
	 */
	private static function current_pay_order() {
		global $wp;
		$order_id = isset( $wp->query_vars['order-pay'] ) ? absint( $wp->query_vars['order-pay'] ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! $order instanceof WC_Order || '1' !== $order->get_meta( self::META_FLAG, true ) ) {
			return null;
		}
		return $order;
	}

	/**
	 * @return array<string,array>
	 */
	private static function pay_billing_fields() {
		$fields = array();
		if ( function_exists( 'WC' ) && WC()->countries ) {
			$fields = WC()->countries->get_address_fields( 'US', 'billing_' );
		}
		unset( $fields['billing_company'], $fields['billing_country'] );
		if ( isset( $fields['billing_state'] ) ) {
			$fields['billing_state']['country'] = 'US';
		}
		if ( empty( $fields ) ) {
			$fields = array(
				'billing_first_name' => array(
					'label'    => __( 'First name', 'woocommerce' ),
					'required' => true,
					'class'    => array( 'form-row-first' ),
				),
				'billing_last_name'  => array(
					'label'    => __( 'Last name', 'woocommerce' ),
					'required' => true,
					'class'    => array( 'form-row-last' ),
				),
				'billing_address_1'  => array(
					'label'    => __( 'Street address', 'woocommerce' ),
					'required' => true,
					'class'    => array( 'form-row-wide' ),
				),
				'billing_address_2'  => array(
					'label'    => __( 'Apartment, suite, etc.', 'woocommerce' ),
					'required' => false,
					'class'    => array( 'form-row-wide' ),
				),
				'billing_city'       => array(
					'label'    => __( 'City', 'woocommerce' ),
					'required' => true,
					'class'    => array( 'form-row-wide' ),
				),
				'billing_state'      => array(
					'label'    => __( 'State', 'woocommerce' ),
					'required' => true,
					'class'    => array( 'form-row-wide' ),
					'type'     => 'state',
					'country'  => 'US',
				),
				'billing_postcode'   => array(
					'label'    => __( 'ZIP Code', 'woocommerce' ),
					'required' => true,
					'class'    => array( 'form-row-wide' ),
				),
				'billing_phone'      => array(
					'label'    => __( 'Phone', 'woocommerce' ),
					'required' => false,
					'class'    => array( 'form-row-wide' ),
				),
				'billing_email'      => array(
					'label'    => __( 'Email address', 'woocommerce' ),
					'required' => true,
					'class'    => array( 'form-row-wide' ),
				),
			);
		}
		return $fields;
	}

	/**
	 * @param WC_Order $order
	 * @param string   $key
	 * @return string
	 */
	private static function pay_billing_value( WC_Order $order, $key ) {
		if ( isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return 'billing_email' === $key ? sanitize_email( $raw ) : sanitize_text_field( $raw );
		}
		if ( 'billing_country' === $key ) {
			return 'US';
		}
		$getters = array(
			'billing_first_name' => 'get_billing_first_name',
			'billing_last_name'  => 'get_billing_last_name',
			'billing_address_1'  => 'get_billing_address_1',
			'billing_address_2'  => 'get_billing_address_2',
			'billing_city'       => 'get_billing_city',
			'billing_state'      => 'get_billing_state',
			'billing_postcode'   => 'get_billing_postcode',
			'billing_phone'      => 'get_billing_phone',
			'billing_email'      => 'get_billing_email',
		);
		if ( isset( $getters[ $key ] ) ) {
			return (string) $order->{$getters[ $key ]}();
		}
		return '';
	}

	/**
	 * @param array $gateways
	 * @return array
	 */
	public static function filter_pay_gateways( $gateways ) {
		if ( ! function_exists( 'is_checkout_pay_page' ) || ! is_checkout_pay_page() ) {
			return $gateways;
		}
		global $wp;
		$order_id = isset( $wp->query_vars['order-pay'] ) ? absint( $wp->query_vars['order-pay'] ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! $order instanceof WC_Order || '1' !== $order->get_meta( self::META_FLAG, true ) ) {
			return $gateways;
		}
		if ( isset( $gateways['epx'] ) ) {
			return array( 'epx' => $gateways['epx'] );
		}
		return $gateways;
	}

	/**
	 * Secret pay-link key is enough; skip extra email gate after the 10-minute grace period.
	 *
	 * @param bool     $required
	 * @param WC_Order $order
	 * @param string   $context
	 * @return bool
	 */
	public static function skip_email_verify( $required, $order, $context ) {
		unset( $context );
		if ( $order instanceof WC_Order && '1' === $order->get_meta( self::META_FLAG, true ) ) {
			return false;
		}
		return $required;
	}

	/**
	 * @param int $order_id
	 */
	public static function on_payment_complete( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || '1' !== $order->get_meta( self::META_FLAG, true ) ) {
			return;
		}
		self::store_official_invoice_pdf( $order, true );
		if ( '1' === $order->get_meta( self::META_EMAILED, true ) ) {
			return;
		}

		$pdf_bin = self::build_pdf_bytes( $order );
		$dir     = trailingslashit( get_temp_dir() );
		$path    = $dir . 'mgw-evidence-' . $order->get_id() . '-' . wp_generate_password( 8, false, false ) . '.pdf';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === file_put_contents( $path, $pdf_bin ) ) {
			$order->add_order_note( __( 'Payment request paid, but evidence PDF could not be written for email.', 'mgw-pr' ) );
			return;
		}

		$to      = self::store_email();
		$subject = sprintf(
			/* translators: %s: order number */
			__( '[%1$s] Payment received #%2$s — evidence attached', 'mgw-pr' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			$order->get_order_number()
		);
		$body  = "A payment request was paid.\n\n";
		$body .= 'Order: #' . $order->get_order_number() . "\n";
		$body .= 'Customer: ' . $order->get_formatted_billing_full_name() . ' <' . $order->get_billing_email() . ">\n";
		$body .= 'Why: ' . $order->get_meta( self::META_WHY, true ) . "\n";
		$body .= 'Total: ' . wp_strip_all_tags( $order->get_formatted_order_total() ) . "\n\n";
		$body .= "The attached PDF is the chargeback evidence pack (who / what / why).\n";
		$body .= 'Reprint from the order screen: Download evidence PDF.' . "\n";

		$sent = wp_mail( $to, $subject, $body, array( 'Content-Type: text/plain; charset=UTF-8' ), array( $path ) );
		if ( file_exists( $path ) ) {
			wp_delete_file( $path );
		}

		if ( $sent ) {
			$order->update_meta_data( self::META_EMAILED, '1' );
			$order->add_order_note( __( 'Evidence PDF emailed to the store.', 'mgw-pr' ) );
			$order->save();
		} else {
			$order->add_order_note( __( 'Payment request paid, but sending the evidence PDF email failed. Download it from this order.', 'mgw-pr' ) );
		}
	}

	public static function handle_download_pdf() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'mgw-pr' ) );
		}
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'mgw_pr_download_' . $order_id );
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || '1' !== $order->get_meta( self::META_FLAG, true ) ) {
			wp_die( esc_html__( 'Order not found.', 'mgw-pr' ) );
		}

		$pdf  = self::build_pdf_bytes( $order );
		$name = 'mgw-evidence-order-' . $order->get_order_number() . '.pdf';
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * @param WC_Order $order
	 * @return string
	 */
	public static function build_pdf_bytes( WC_Order $order ) {
		$txn   = $order->get_transaction_id();
		$last4 = (string) $order->get_meta( self::META_LAST4, true );
		if ( class_exists( 'EPX_Database' ) ) {
			$row = EPX_Database::get_transaction_by_order_id( $order->get_id() );
			if ( $row ) {
				if ( ! empty( $row->transaction_id ) ) {
					$txn = $row->transaction_id;
				}
				if ( ! empty( $row->card_last4 ) ) {
					$last4 = $row->card_last4;
					$order->update_meta_data( self::META_LAST4, $last4 );
					$order->save();
				}
			}
		}

		$paid    = $order->get_date_paid();
		$created = $order->get_date_created();

		$lines   = array();
		$lines[] = 'MODULAR GUNWORKS LLC — Payment evidence';
		$lines[] = 'Huntsville, Alabama';
		$lines[] = ' ';
		$lines[] = 'Order #' . $order->get_order_number();
		$lines[] = 'Status: ' . wc_get_order_status_name( $order->get_status() );
		$lines[] = 'Created: ' . ( $created ? $created->date_i18n( 'Y-m-d H:i:s T' ) : '' );
		$lines[] = 'Paid: ' . ( $paid ? $paid->date_i18n( 'Y-m-d H:i:s T' ) : '(not paid yet)' );
		$lines[] = ' ';
		$lines[] = 'WHY / SOURCE';
		$lines[] = (string) $order->get_meta( self::META_WHY, true );
		$lines[] = ' ';
		$lines[] = 'WHO (customer / billing for the card — entered by customer at payment)';
		$lines[] = $order->get_formatted_billing_full_name();
		$lines[] = 'Email: ' . $order->get_billing_email();
		$lines[] = 'Phone: ' . $order->get_billing_phone();
		$lines[] = trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() );
		$lines[] = trim( $order->get_billing_city() . ', ' . $order->get_billing_state() . ' ' . $order->get_billing_postcode() );
		$lines[] = ' ';
		$lines[] = 'SHIP-TO / FFL';
		$lines[] = 'Not collected on this payment request. Shipping labels and receiving FFL details are handled outside WooCommerce (Gunbroker invoice / Master FFL / USPS).';
		$lines[] = ' ';
		$lines[] = 'WHAT (items)';
		foreach ( $order->get_items() as $item ) {
			$lines[] = $item->get_name() . '  x' . $item->get_quantity() . '  ' . wp_strip_all_tags( $order->get_formatted_line_subtotal( $item ) );
		}
		$lines[] = 'Shipping: ' . wp_strip_all_tags( wc_price( $order->get_shipping_total(), array( 'currency' => $order->get_currency() ) ) );
		foreach ( $order->get_fees() as $fee ) {
			$lines[] = $fee->get_name() . ': ' . wp_strip_all_tags( $order->get_formatted_line_subtotal( $fee ) );
		}
		$lines[] = 'TOTAL: ' . wp_strip_all_tags( $order->get_formatted_order_total() );
		$lines[] = ' ';
		$lines[] = 'PAYMENT';
		$lines[] = 'Processor: EPX (Electronic Payments Exchange / North)';
		$lines[] = 'Method: ' . $order->get_payment_method_title();
		$lines[] = 'EPX transaction ID: ' . ( $txn ? $txn : '(none yet)' );
		$lines[] = 'Card last 4: ' . ( $last4 ? $last4 : '(none yet)' );
		$lines[] = 'Amount: ' . wp_strip_all_tags( $order->get_formatted_order_total() ) . ' ' . $order->get_currency();
		$lines[] = ' ';
		$lines[] = 'This document is generated from WooCommerce order data for dispute / chargeback representment.';
		$lines[] = 'Full card numbers are not stored.';

		return MGW_Payment_Request_PDF::from_lines( $lines );
	}

	/**
	 * @return string
	 */
	private static function store_email() {
		if ( function_exists( 'WC' ) && WC()->mailer() ) {
			$emails = WC()->mailer()->get_emails();
			if ( isset( $emails['WC_Email_New_Order'] ) && is_object( $emails['WC_Email_New_Order'] ) ) {
				$r = $emails['WC_Email_New_Order']->get_recipient();
				if ( $r ) {
					return $r;
				}
			}
		}
		$from = get_option( 'woocommerce_email_from_address' );
		return $from ? $from : get_option( 'admin_email' );
	}
}
