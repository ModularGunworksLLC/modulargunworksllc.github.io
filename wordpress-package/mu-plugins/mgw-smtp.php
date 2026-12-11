<?php
/**
 * Plugin Name: MGW SMTP
 * Description: Send WordPress and WooCommerce mail through authenticated SMTP. This host has no sendmail, so PHP mail() cannot deliver invoices.
 * Author: Modular Gunworks
 */
defined( 'ABSPATH' ) || exit;

add_action(
	'phpmailer_init',
	static function ( $phpmailer ) {
		if ( ! defined( 'MGW_SMTP_HOST' ) || ! MGW_SMTP_HOST ) {
			return;
		}

		$phpmailer->isSMTP();
		$phpmailer->Host       = MGW_SMTP_HOST;
		$phpmailer->Port       = defined( 'MGW_SMTP_PORT' ) ? (int) MGW_SMTP_PORT : 587;
		$phpmailer->SMTPAuth   = true;
		$phpmailer->Username   = defined( 'MGW_SMTP_USER' ) ? MGW_SMTP_USER : '';
		$phpmailer->Password   = defined( 'MGW_SMTP_PASS' ) ? MGW_SMTP_PASS : '';
		$phpmailer->SMTPSecure = defined( 'MGW_SMTP_SECURE' ) ? MGW_SMTP_SECURE : 'tls';
		$phpmailer->AuthType   = 'LOGIN';
		$phpmailer->Timeout    = 20;

		if ( defined( 'MGW_SMTP_FROM' ) && is_email( MGW_SMTP_FROM ) ) {
			$name = $phpmailer->FromName ? $phpmailer->FromName : get_bloginfo( 'name' );
			$phpmailer->setFrom( MGW_SMTP_FROM, $name, false );
		}

		if ( defined( 'MGW_SMTP_USER' ) && is_email( MGW_SMTP_USER ) ) {
			$phpmailer->Sender = MGW_SMTP_USER;
		}
	}
);
