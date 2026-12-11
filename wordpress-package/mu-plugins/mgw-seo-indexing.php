<?php
/**
 * Plugin Name: MGW SEO Indexing
 * Description: Canonicals, empty-archive noindex, and sitemap pruning so Google indexes real catalog pages instead of filters, empty brands, and leftover Woo/MailPoet URLs.
 * Version: 1.0.0
 *
 * @package MGW
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Query keys that create duplicate catalog URLs (sort, layered nav, Filter Everything).
 *
 * @return string[]
 */
function mgw_seo_faceted_query_keys() {
	return array(
		'orderby',
		'order',
		'min_price',
		'max_price',
		'rating_filter',
		'filter_stock_status',
		'filter_stock',
		'stock_status',
		'on_sale',
		'query_type',
	);
}

/**
 * @param string $key Lowercased query parameter name.
 * @return bool
 */
function mgw_seo_is_faceted_query_key( $key ) {
	static $exact = null;
	if ( null === $exact ) {
		$exact = array_fill_keys( mgw_seo_faceted_query_keys(), true );
	}
	if ( isset( $exact[ $key ] ) ) {
		return true;
	}
	if ( 0 === strpos( $key, 'filter_' ) ) {
		return true;
	}
	if ( 0 === strpos( $key, 'query_type_' ) ) {
		return true;
	}
	return false;
}

/**
 * True when the request is a filtered/sorted catalog view, not the clean archive.
 *
 * @return bool
 */
function mgw_seo_is_faceted_request() {
	if ( function_exists( 'flrt_is_filter_request' ) && flrt_is_filter_request() ) {
		return true;
	}
	if ( empty( $_GET ) || ! is_array( $_GET ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return false;
	}
	foreach ( array_keys( $_GET ) as $key ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( mgw_seo_is_faceted_query_key( strtolower( (string) $key ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * True when the main query rendered zero products/posts (empty brand/category/filter).
 *
 * @return bool
 */
function mgw_seo_is_empty_archive() {
	if ( is_admin() || is_singular() || is_front_page() ) {
		return false;
	}
	if ( ! is_archive() && ! ( function_exists( 'is_shop' ) && is_shop() ) ) {
		return false;
	}
	global $wp_query;
	if ( ! $wp_query instanceof WP_Query ) {
		return false;
	}
	return (int) $wp_query->found_posts === 0;
}

/**
 * WooCommerce product attribute archives (pa_brand, pa_caliber, …) are thin duplicates of shop/category grids.
 *
 * @return bool
 */
function mgw_seo_is_attribute_archive() {
	if ( ! is_tax() ) {
		return false;
	}
	$obj = get_queried_object();
	if ( ! $obj instanceof WP_Term || ! is_string( $obj->taxonomy ) ) {
		return false;
	}
	return 0 === strpos( $obj->taxonomy, 'pa_' );
}

/**
 * Pages Google should not index: empty archives, attribute archives, faceted URLs.
 *
 * @return bool
 */
function mgw_seo_should_noindex() {
	if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return false;
	}
	if ( mgw_seo_is_faceted_request() ) {
		return true;
	}
	if ( mgw_seo_is_attribute_archive() ) {
		return true;
	}
	if ( mgw_seo_is_empty_archive() ) {
		return true;
	}
	return false;
}

/**
 * Canonical URL with sort/filter query args stripped. Paginated clean archives keep /page/N/.
 *
 * @return string
 */
function mgw_seo_canonical_url() {
	$url = '';

	if ( is_front_page() ) {
		$url = home_url( '/' );
	} elseif ( function_exists( 'is_shop' ) && is_shop() && ! is_search() && ! is_product_taxonomy() ) {
		$url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' );
	} elseif ( is_product_taxonomy() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			$link = get_term_link( $term );
			if ( ! is_wp_error( $link ) ) {
				$url = $link;
			}
		}
	} elseif ( is_singular() ) {
		$canon = wp_get_canonical_url();
		$url   = is_string( $canon ) ? $canon : '';
	} elseif ( is_home() ) {
		$posts = (int) get_option( 'page_for_posts' );
		$url   = $posts > 0 ? get_permalink( $posts ) : home_url( '/' );
	}

	if ( ! is_string( $url ) || '' === $url ) {
		return '';
	}

	// Faceted/sorted views collapse onto the clean archive (page 1), not /page/2/?orderby=.
	if ( ! mgw_seo_is_faceted_request() && is_paged() ) {
		$paged = (int) get_query_var( 'paged' );
		if ( $paged >= 2 ) {
			$url = trailingslashit( $url ) . user_trailingslashit( 'page/' . $paged, 'paged' );
		}
	}

	return $url;
}

/**
 * One canonical tag sitewide. Core only emits it on singular queries, so shop/home/categories were missing it.
 */
function mgw_seo_output_canonical() {
	$url = mgw_seo_canonical_url();
	if ( '' === $url ) {
		return;
	}
	echo '<link rel="canonical" href="' . esc_url( $url ) . '" />' . "\n";
}

/**
 * Drop core singular canonical so we never emit two tags.
 */
function mgw_seo_replace_core_canonical() {
	remove_action( 'wp_head', 'rel_canonical' );
	add_action( 'wp_head', 'mgw_seo_output_canonical', 1 );
}
add_action( 'init', 'mgw_seo_replace_core_canonical' );

/**
 * @param array $robots Robots directives.
 * @return array
 */
function mgw_seo_robots( $robots ) {
	if ( mgw_seo_should_noindex() ) {
		return wp_robots_no_robots( $robots );
	}
	return $robots;
}
add_filter( 'wp_robots', 'mgw_seo_robots', 20 );

/**
 * Header signal for the same noindex cases (Google honors X-Robots-Tag).
 */
function mgw_seo_robots_header() {
	if ( headers_sent() || ! mgw_seo_should_noindex() ) {
		return;
	}
	header( 'X-Robots-Tag: noindex, follow', false );
}
add_action( 'template_redirect', 'mgw_seo_robots_header', 20 );

/**
 * Disable the users/author sitemap. Author archives already 301 home.
 *
 * @param WP_Sitemaps_Provider|false $provider Provider instance.
 * @param string                     $name     Provider name.
 * @return WP_Sitemaps_Provider|false
 */
function mgw_seo_disable_users_sitemap( $provider, $name ) {
	if ( 'users' === $name ) {
		return false;
	}
	return $provider;
}
add_filter( 'wp_sitemaps_add_provider', 'mgw_seo_disable_users_sitemap', 10, 2 );

/**
 * Drop MailPoet (captcha/subscribe) from the post-type sitemap.
 *
 * @param WP_Post_Type[] $post_types Post types.
 * @return WP_Post_Type[]
 */
function mgw_seo_sitemap_post_types( $post_types ) {
	unset( $post_types['mailpoet_page'] );
	return $post_types;
}
add_filter( 'wp_sitemaps_post_types', 'mgw_seo_sitemap_post_types' );

/**
 * Keep product categories (and product_brand). Drop attribute archives from the sitemap.
 *
 * @param WP_Taxonomy[] $taxonomies Taxonomies.
 * @return WP_Taxonomy[]
 */
function mgw_seo_sitemap_taxonomies( $taxonomies ) {
	foreach ( array_keys( $taxonomies ) as $name ) {
		if ( 0 === strpos( (string) $name, 'pa_' ) ) {
			unset( $taxonomies[ $name ] );
		}
	}
	return $taxonomies;
}
add_filter( 'wp_sitemaps_taxonomies', 'mgw_seo_sitemap_taxonomies' );

/**
 * Page IDs that must not appear in the page sitemap.
 *
 * @return int[]
 */
function mgw_seo_sitemap_excluded_page_ids() {
	$ids = array();
	foreach ( array( 'sample-page', 'cart', 'checkout', 'my-account' ) as $slug ) {
		$page = get_page_by_path( $slug );
		if ( $page instanceof WP_Post ) {
			$ids[] = (int) $page->ID;
		}
	}
	if ( function_exists( 'wc_get_page_id' ) ) {
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $wc_page ) {
			$pid = (int) wc_get_page_id( $wc_page );
			if ( $pid > 0 ) {
				$ids[] = $pid;
			}
		}
	}
	return array_values( array_unique( array_filter( $ids ) ) );
}

/**
 * @param array  $args      WP_Query args.
 * @param string $post_type Post type.
 * @return array
 */
function mgw_seo_sitemap_posts_query_args( $args, $post_type ) {
	if ( 'page' !== $post_type ) {
		return $args;
	}
	$exclude = mgw_seo_sitemap_excluded_page_ids();
	if ( empty( $exclude ) ) {
		return $args;
	}
	$existing = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
	$args['post__not_in'] = array_values( array_unique( array_merge( $existing, $exclude ) ) );
	return $args;
}
add_filter( 'wp_sitemaps_posts_query_args', 'mgw_seo_sitemap_posts_query_args', 10, 2 );

/**
 * Core main-query marks sitemap routes as 404 (no posts matched) before the sitemap renderer runs.
 * That leaves a 404 status on otherwise-valid XML. Clear it early for real sitemap requests.
 */
function mgw_seo_sitemap_clear_404() {
	$sitemap = sanitize_text_field( (string) get_query_var( 'sitemap' ) );
	$stylesheet = sanitize_text_field( (string) get_query_var( 'sitemap-stylesheet' ) );
	if ( '' === $sitemap && '' === $stylesheet ) {
		return;
	}
	global $wp_query;
	$wp_query->is_404 = false;
	status_header( 200 );
	nocache_headers();
}
add_action( 'template_redirect', 'mgw_seo_sitemap_clear_404', 0 );

/**
 * Disabled sitemap providers (users, removed taxonomies) must 404 instead of rendering the homepage.
 * Only force 404 for providers we intentionally removed — never for posts/taxonomies/index.
 */
function mgw_seo_404_disabled_sitemaps() {
	$sitemap = sanitize_text_field( (string) get_query_var( 'sitemap' ) );
	if ( '' === $sitemap || 'index' === $sitemap ) {
		return;
	}

	// Providers core still serves for this site.
	$allowed = array( 'posts', 'taxonomies', 'index' );
	if ( in_array( $sitemap, $allowed, true ) ) {
		return;
	}

	// e.g. users (disabled) or unknown/removed providers — avoid soft 200 homepage.
	global $wp_query;
	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();
}
add_action( 'template_redirect', 'mgw_seo_404_disabled_sitemaps', 11 );

