<?php
/**
 * Plugin Name: MGW Localhost Filter Preview
 * Description: Keep WordPress from stripping :8080 on the loopback shop-filter preview.
 * Author: Modular Gunworks
 *
 * @package MGW
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$mgw_preview_query = isset( $_GET['mgw_preview'] ) && '1' === (string) wp_unslash( $_GET['mgw_preview'] );
if ( $mgw_preview_query ) {
	if ( ! headers_sent() ) {
		$cookie_path = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
		setcookie( 'mgw_dept_preview', '1', time() + DAY_IN_SECONDS, $cookie_path, '', is_ssl(), true );
	}
	$_COOKIE['mgw_dept_preview'] = '1';
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	if ( ! defined( 'MGW_DEPARTMENT_FILTERS' ) ) {
		define( 'MGW_DEPARTMENT_FILTERS', true );
	}
	nocache_headers();
}

if ( ! defined( 'MGW_DEPARTMENT_FILTERS' ) || ! MGW_DEPARTMENT_FILTERS ) {
	return;
}

$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( (string) $_SERVER['HTTP_HOST'] ) : '';
if ( ! preg_match( '/^(127\.0\.0\.1|localhost)(:8080)?$/', $host ) ) {
	return;
}

add_filter(
	'redirect_canonical',
	static function ( $redirect_url, $requested_url ) {
		if ( $requested_url && false !== strpos( $requested_url, '127.0.0.1:8080' ) ) {
			return false;
		}
		if ( $requested_url && false !== strpos( $requested_url, 'localhost:8080' ) ) {
			return false;
		}
		return $redirect_url;
	},
	1,
	2
);
