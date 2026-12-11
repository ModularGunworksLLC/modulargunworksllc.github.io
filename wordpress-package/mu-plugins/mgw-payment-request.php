<?php
/**
 * Plugin Name: MGW Payment Request
 * Description: Create off-catalog payment requests (Gunbroker / special orders) that use the existing EPX pay page. Official branded invoice PDF + chargeback evidence when paid.
 * Version: 1.1.0
 * Author: Modular Gunworks
 */
defined( 'ABSPATH' ) || exit;

define( 'MGW_PAYMENT_REQUEST_DIR', __DIR__ . '/mgw-payment-request' );
define( 'MGW_PAYMENT_REQUEST_VERSION', '1.1.0' );

require_once MGW_PAYMENT_REQUEST_DIR . '/class-pdf.php';
require_once MGW_PAYMENT_REQUEST_DIR . '/class-invoice-pdf.php';
require_once MGW_PAYMENT_REQUEST_DIR . '/class-plugin.php';

add_action( 'plugins_loaded', array( 'MGW_Payment_Request', 'init' ), 20 );
