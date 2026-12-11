<?php
/**
 * Plugin Name: MGW Department Filters Switch
 * Description: Turns new shop filters on when wp-content/mgw-department-filters.enabled exists. Delete that file to revert to the old widgets. No Apache restart.
 *
 * @package MGW
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MGW_DEPARTMENT_FILTERS' ) ) {
	$mgw_filters_flag = WP_CONTENT_DIR . '/mgw-department-filters.enabled';
	define( 'MGW_DEPARTMENT_FILTERS', is_readable( $mgw_filters_flag ) );
}
