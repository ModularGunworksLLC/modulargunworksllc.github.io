<?php
/**
 * Day Storage staging helpers - gated off the public site until go-live.
 *
 * Visibility: administrators only, unless MGW_DAY_STORAGE_PUBLIC is true.
 * Do not link from front-page or Services until live flip is approved.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether Day Storage pages may be viewed by the public.
 */
function modulargunworks_day_storage_is_public() {
	if ( defined( 'MGW_DAY_STORAGE_PUBLIC' ) && MGW_DAY_STORAGE_PUBLIC ) {
		return true;
	}
	$env = getenv( 'MGW_DAY_STORAGE_PUBLIC' );
	return is_string( $env ) && in_array( strtolower( trim( $env ) ), array( '1', 'true', 'yes', 'on' ), true );
}

/**
 * True when current request uses a Day Storage template.
 */
function modulargunworks_is_day_storage_template() {
	if ( ! is_page() ) {
		return false;
	}
	$slug = get_page_template_slug();
	$templates = array(
		'page-day-storage.php',
		'page-day-storage-agreement.php',
		'page-day-storage-status.php',
		'page-day-storage-staging-hub.php',
	);
	return in_array( $slug, $templates, true );
}

/**
 * Block anonymous access while staging (admins can preview).
 */
function modulargunworks_day_storage_gate_access() {
	if ( ! modulargunworks_is_day_storage_template() ) {
		return;
	}
	if ( modulargunworks_day_storage_is_public() ) {
		return;
	}
	if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
		return;
	}
	status_header( 404 );
	nocache_headers();
	wp_die(
		esc_html__( 'Day Storage is in private staging. Sign in as an administrator to preview.', 'modulargunworks' ),
		esc_html__( 'Not found', 'modulargunworks' ),
		array( 'response' => 404 )
	);
}
add_action( 'template_redirect', 'modulargunworks_day_storage_gate_access', 1 );

/**
 * Public status page URL for a token (customer-facing).
 */
function modulargunworks_day_storage_status_url( $token ) {
	$token = is_string( $token ) ? trim( $token ) : '';
	$base  = home_url( '/day-storage-status/' );
	if ( '' === $token ) {
		return $base;
	}
	return add_query_arg( 'token', rawurlencode( $token ), $base );
}

/**
 * Ledger public status API base (optional override).
 */
function modulargunworks_day_storage_status_api_base() {
	if ( defined( 'MGW_LEDGER_STATUS_URL' ) && is_string( MGW_LEDGER_STATUS_URL ) && '' !== trim( MGW_LEDGER_STATUS_URL ) ) {
		return rtrim( trim( MGW_LEDGER_STATUS_URL ), '/' );
	}
	$intake = modulargunworks_ledger_intake_url();
	if ( '' === $intake ) {
		return '';
	}
	// Intake is typically .../api/public/service-request → status sibling.
	return preg_replace( '#/api/public/service-request/?$#', '/api/public/day-storage-status', $intake );
}

/**
 * Handle staging Day Storage request form (admin-post).
 */
function modulargunworks_handle_day_storage_request() {
	if ( ! isset( $_POST['mgw_day_storage_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mgw_day_storage_nonce'] ) ), 'mgw_day_storage_request' ) ) {
		wp_die( esc_html__( 'Invalid request.', 'modulargunworks' ), 403 );
	}

	$acks = array(
		'ack_agreement',
		'ack_key',
		'ack_4473',
		'ack_nfa',
		'ack_confirm_decline',
		'ack_id',
	);
	foreach ( $acks as $ack ) {
		if ( empty( $_POST[ $ack ] ) ) {
			wp_safe_redirect( add_query_arg( 'day_storage_error', 'acks', wp_get_referer() ?: home_url( '/day-storage/' ) ) );
			exit;
		}
	}

	$name    = isset( $_POST['your-name'] ) ? sanitize_text_field( wp_unslash( $_POST['your-name'] ) ) : '';
	$email   = isset( $_POST['your-email'] ) ? sanitize_email( wp_unslash( $_POST['your-email'] ) ) : '';
	$phone   = isset( $_POST['your-phone'] ) ? sanitize_text_field( wp_unslash( $_POST['your-phone'] ) ) : '';
	$message = isset( $_POST['your-message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['your-message'] ) ) : '';
	$count   = isset( $_POST['day-storage-firearm-count'] ) ? absint( wp_unslash( $_POST['day-storage-firearm-count'] ) ) : 1;
	if ( $count < 1 ) {
		$count = 1;
	}
	$pref_date = isset( $_POST['preferred-date'] ) ? sanitize_text_field( wp_unslash( $_POST['preferred-date'] ) ) : '';
	$pref_time = isset( $_POST['preferred-window'] ) ? sanitize_text_field( wp_unslash( $_POST['preferred-window'] ) ) : '';

	$extra = array();
	if ( $pref_date ) {
		$extra[] = 'Preferred date: ' . $pref_date;
	}
	if ( $pref_time ) {
		$extra[] = 'Preferred window: ' . $pref_time;
	}
	$extra[] = 'Waivers: agreement, key retention, 4473/cut-lock notice, no NFA, confirm/decline, photo ID - acknowledged.';
	if ( $extra ) {
		$message = trim( $message . "\n\n" . implode( "\n", $extra ) );
	}

	if ( '' === $name || ( '' === $email && '' === $phone ) ) {
		wp_safe_redirect( add_query_arg( 'day_storage_error', 'contact', wp_get_referer() ?: home_url( '/day-storage/' ) ) );
		exit;
	}

	$intake_url   = modulargunworks_ledger_intake_url();
	$intake_token = modulargunworks_ledger_intake_token();
	if ( '' === $intake_url || '' === $intake_token || ! modulargunworks_ledger_intake_enabled() ) {
		wp_safe_redirect( add_query_arg( 'day_storage_error', 'intake', wp_get_referer() ?: home_url( '/day-storage/' ) ) );
		exit;
	}

	$payload = array(
		'name'                     => $name,
		'email'                    => $email,
		'phone'                    => $phone,
		'serviceCode'              => 'svc_day_storage',
		'serviceLabel'             => 'Day Storage',
		'message'                  => $message,
		'source'                   => 'wordpress_day_storage_staging',
		'sourceUrl'                => home_url( '/day-storage/' ),
		'fflTransferFirearmCount'  => $count,
	);
	$idempotency_key = hash(
		'sha256',
		wp_json_encode(
			array(
				'name'    => strtolower( $name ),
				'email'   => strtolower( $email ),
				'phone'   => preg_replace( '/[^0-9]/', '', $phone ),
				'service' => 'svc_day_storage',
				'message' => strtolower( $message ),
				'ts'      => gmdate( 'Y-m-d\TH' ),
			)
		)
	);

	$response = wp_remote_post(
		$intake_url,
		array(
			'timeout' => 15,
			'headers' => array(
				'Content-Type'      => 'application/json',
				'X-Intake-Token'    => $intake_token,
				'X-Idempotency-Key' => $idempotency_key,
			),
			'body'    => wp_json_encode( $payload ),
		)
	);

	if ( is_wp_error( $response ) ) {
		error_log( '[MGW day-storage] intake failed: ' . $response->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		wp_safe_redirect( add_query_arg( 'day_storage_error', 'send', wp_get_referer() ?: home_url( '/day-storage/' ) ) );
		exit;
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	if ( $code < 200 || $code >= 300 ) {
		error_log( '[MGW day-storage] intake non-2xx: ' . $code ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		wp_safe_redirect( add_query_arg( 'day_storage_error', 'send', wp_get_referer() ?: home_url( '/day-storage/' ) ) );
		exit;
	}

	$token = is_array( $body ) && ! empty( $body['statusToken'] ) ? (string) $body['statusToken'] : '';
	$args  = array( 'day_storage' => 'ok' );
	if ( $token ) {
		$args['token'] = $token;
	}
	wp_safe_redirect( add_query_arg( $args, home_url( '/day-storage/' ) ) );
	exit;
}
add_action( 'admin_post_nopriv_mgw_day_storage_request', 'modulargunworks_handle_day_storage_request' );
add_action( 'admin_post_mgw_day_storage_request', 'modulargunworks_handle_day_storage_request' );
