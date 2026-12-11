<?php
/**
 * Plugin Name: MGW Privacy Policy Redirect
 * Description: Send leftover /privacy-policy and page_id=3 traffic to the official /privacy/ page.
 */
defined('ABSPATH') || exit;

add_action(
	'template_redirect',
	static function () {
		$path = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
		$page_id = isset($_GET['page_id']) ? (int) $_GET['page_id'] : 0;
		if ('privacy-policy' === $path || 3 === $page_id) {
			wp_safe_redirect(home_url('/privacy/'), 301);
			exit;
		}
	}
);
