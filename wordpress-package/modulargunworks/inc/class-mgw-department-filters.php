<?php
/**
 * Department-specific shop filter rail (gated by MGW_DEPARTMENT_FILTERS).
 *
 * @package ModularGunworks
 */

defined( 'ABSPATH' ) || exit;

/**
 * Per-aisle facet renderer using product_cat + pa_* terms (no WC attribute lookup table).
 */
class MGW_Department_Filters {

	/** @var array<string, array<int>> */
	private static $term_count_cache = array();

	/**
	 * @return bool
	 */
	public static function enabled() {
		if ( defined( 'MGW_DEPARTMENT_FILTERS' ) && MGW_DEPARTMENT_FILTERS ) {
			return true;
		}
		if ( isset( $_GET['mgw_preview'] ) && '1' === (string) wp_unslash( $_GET['mgw_preview'] ) ) {
			return true;
		}
		if ( isset( $_COOKIE['mgw_dept_preview'] ) && '1' === (string) wp_unslash( $_COOKIE['mgw_dept_preview'] ) ) {
			return true;
		}
		return false;
	}

	/**
	 * @return bool
	 */
	public static function should_render() {
		if ( ! self::enabled() || ! class_exists( 'WooCommerce' ) ) {
			return false;
		}
		if ( is_product() ) {
			return false;
		}
		return function_exists( 'modulargunworks_is_wc_product_listing' ) && modulargunworks_is_wc_product_listing();
	}

	/**
	 * @return string
	 */
	public static function get_aisle_slug() {
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return 'shop';
		}
		if ( function_exists( 'is_product_category' ) && is_product_category() ) {
			$term = get_queried_object();
			if ( $term && isset( $term->slug ) ) {
				$slug = (string) $term->slug;
				if ( in_array( $slug, array( 'suppressors', 'short-barreled-rifles', 'short-barreled-shotguns' ), true ) ) {
					return 'nfa';
				}
				$top = self::get_top_category_slug( (int) $term->term_id );
				return $top ? $top : $slug;
			}
		}
		if ( function_exists( 'is_tax' ) && is_tax( 'pa_brand' ) ) {
			return 'brand';
		}
		return 'shop';
	}

	/**
	 * @param int $term_id
	 * @return string
	 */
	private static function get_top_category_slug( $term_id ) {
		$term = get_term( $term_id, 'product_cat' );
		while ( $term && ! is_wp_error( $term ) && (int) $term->parent > 0 ) {
			$term = get_term( (int) $term->parent, 'product_cat' );
		}
		if ( $term && ! is_wp_error( $term ) ) {
			return (string) $term->slug;
		}
		return '';
	}

	/**
	 * @return array<int>
	 */
	private static function get_context_category_term_ids() {
		$ids = array();
		if ( function_exists( 'is_product_category' ) && is_product_category() ) {
			$term = get_queried_object();
			if ( $term && isset( $term->term_id ) ) {
				$ids[] = (int) $term->term_id;
				$children = get_term_children( (int) $term->term_id, 'product_cat' );
				if ( is_array( $children ) ) {
					$ids = array_merge( $ids, array_map( 'intval', $children ) );
				}
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Facet keys for current aisle.
	 *
	 * @return array<int, string>
	 */
	public static function get_facets_for_aisle() {
		$aisle = self::get_aisle_slug();
		$map   = array(
			'shop'       => array( 'instock', 'category_top', 'brand', 'price' ),
			'ammunition' => array( 'instock', 'type_children', 'caliber_chips', 'caliber', 'brand', 'grain', 'bullet_type', 'price' ),
			'firearms'   => array( 'instock', 'type_children', 'caliber', 'brand', 'price' ),
			'nfa'        => array( 'instock', 'type_nfa', 'caliber', 'brand', 'price' ),
			'magazines'  => array( 'instock', 'type_children', 'caliber', 'capacity', 'brand', 'price' ),
			'optics'     => array( 'instock', 'type_children', 'brand', 'price' ),
			'gun-parts'  => array( 'instock', 'type_children', 'brand', 'price' ),
			'gear'       => array( 'instock', 'type_children', 'brand', 'price' ),
			'reloading'  => array( 'instock', 'type_children', 'brand', 'price' ),
			'outdoors'   => array( 'instock', 'type_children', 'brand', 'price' ),
			'brand'      => array( 'instock', 'category_top', 'price' ),
		);
		if ( isset( $map[ $aisle ] ) ) {
			return $map[ $aisle ];
		}
		return $map['shop'];
	}

	/**
	 * @return void
	 */
	public static function render() {
		if ( ! self::should_render() ) {
			return;
		}

		$facets = self::get_facets_for_aisle();
		echo '<div class="mgw-shop-filters mgw-dept-filters" id="mgw-dept-filters">';

		foreach ( $facets as $facet ) {
			switch ( $facet ) {
				case 'instock':
					self::render_instock();
					break;
				case 'category_top':
					self::render_category_top();
					break;
				case 'type_children':
					self::render_type_children();
					break;
				case 'type_nfa':
					self::render_type_nfa();
					break;
				case 'caliber_chips':
					self::render_caliber_chips();
					break;
				case 'caliber':
					self::render_attribute_facet( 'caliber', __( 'Caliber', 'modulargunworks' ), true );
					break;
				case 'brand':
					self::render_attribute_facet( 'brand', __( 'Brand', 'modulargunworks' ), true );
					break;
				case 'grain':
					self::render_attribute_facet( 'grain_weight', __( 'Grain', 'modulargunworks' ), false );
					break;
				case 'bullet_type':
					self::render_attribute_facet( 'bullet_type', __( 'Bullet Type', 'modulargunworks' ), false );
					break;
				case 'capacity':
					self::render_attribute_facet( 'capacity', __( 'Capacity', 'modulargunworks' ), false );
					break;
				case 'price':
					self::render_price();
					break;
			}
		}

		echo '</div>';
	}

	/**
	 * @return void
	 */
	private static function render_instock() {
		$active = self::is_instock_only();
		$url_on = esc_url( self::build_url( array( 'mgw_instock' => '1' ), array( 'mgw_instock' ) ) );
		$url_off = esc_url( self::build_url( array(), array( 'mgw_instock' ) ) );
		echo '<div class="filter-stock-top">';
		echo '<label class="filter-label">';
		echo '<input type="checkbox" class="mgw-instock-toggle" data-url-on="' . $url_on . '" data-url-off="' . $url_off . '" ' . checked( $active, true, false ) . ' />';
		echo esc_html__( 'In stock only', 'modulargunworks' );
		echo '</label></div>';
	}

	/**
	 * @return bool
	 */
	public static function is_instock_only() {
		return isset( $_GET['mgw_instock'] ) && '1' === (string) wp_unslash( $_GET['mgw_instock'] );
	}

	/**
	 * @return void
	 */
	private static function render_category_top() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'parent'     => 0,
				'hide_empty' => true,
				'exclude'    => array( get_option( 'default_product_cat' ) ),
			)
		);
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return;
		}
		$items = array();
		foreach ( $terms as $term ) {
			if ( in_array( $term->slug, array( 'brands', 'uncategorized' ), true ) ) {
				continue;
			}
			$count = self::count_products_in_categories( array( (int) $term->term_id ) );
			if ( $count <= 0 ) {
				continue;
			}
			$items[] = array(
				'label' => $term->name,
				'url'   => get_term_link( $term ),
				'count' => $count,
			);
		}
		self::render_link_list( __( 'Category', 'modulargunworks' ), $items, 'category-top' );
	}

	/**
	 * @return void
	 */
	private static function render_type_children() {
		$parent_id = 0;
		if ( function_exists( 'is_product_category' ) && is_product_category() ) {
			$term = get_queried_object();
			if ( $term ) {
				$parent_id = (int) $term->term_id;
			}
		}
		if ( $parent_id <= 0 ) {
			return;
		}
		$children = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'parent'     => $parent_id,
				'hide_empty' => false,
			)
		);
		if ( empty( $children ) || is_wp_error( $children ) ) {
			return;
		}
		$items = array();
		foreach ( $children as $child ) {
			$count = self::count_products_in_categories( array( (int) $child->term_id ) );
			if ( $count <= 0 ) {
				continue;
			}
			$child_url = get_term_link( $child );
			$items[] = array(
				'label' => $child->name,
				'url'   => $child_url,
				'count' => $count,
			);
		}
		if ( empty( $items ) ) {
			return;
		}
		self::render_link_list( __( 'Type', 'modulargunworks' ), $items, 'type-children' );
	}

	/**
	 * @return void
	 */
	private static function render_type_nfa() {
		$firearms = get_term_by( 'slug', 'firearms', 'product_cat' );
		if ( ! $firearms ) {
			return;
		}
		$slugs = array( 'suppressors', 'short-barreled-rifles', 'short-barreled-shotguns' );
		$items = array();
		foreach ( $slugs as $slug ) {
			$term = get_term_by( 'slug', $slug, 'product_cat' );
			if ( ! $term ) {
				continue;
			}
			$count = self::count_products_in_categories( array( (int) $term->term_id ) );
			if ( $count <= 0 ) {
				continue;
			}
			$term_url = get_term_link( $term );
			$items[] = array(
				'label' => $term->name,
				'url'   => $term_url,
				'count' => $count,
			);
		}
		if ( empty( $items ) ) {
			return;
		}
		self::render_link_list( __( 'NFA type', 'modulargunworks' ), $items, 'type-nfa' );
	}

	/**
	 * @return void
	 */
	private static function render_caliber_chips() {
		$chips = array(
			'9mm'     => '9mm',
			'556'     => '5.56',
			'223'     => '.223',
			'308'     => '.308',
			'45-acp'  => '.45 ACP',
			'12-gauge' => '12 Gauge',
		);
		echo '<div class="mgw-caliber-chips">';
		echo '<span class="mgw-caliber-chips-label">' . esc_html__( 'Popular calibers', 'modulargunworks' ) . '</span>';
		echo '<div class="mgw-caliber-chips-row">';
		foreach ( $chips as $slug => $label ) {
			$url = esc_url( self::build_url( array( 'filter_caliber' => $slug ) ) );
			$cur = self::is_filter_active( 'filter_caliber', $slug );
			echo '<a class="mgw-caliber-chip' . ( $cur ? ' is-active' : '' ) . '" href="' . $url . '">' . esc_html( $label ) . '</a>';
		}
		echo '</div></div>';
	}

	/**
	 * @param string $attribute_name Without pa_ prefix.
	 * @param string $title
	 * @param bool   $searchable
	 * @return void
	 */
	private static function render_attribute_facet( $attribute_name, $title, $searchable ) {
		$taxonomy = wc_attribute_taxonomy_name( $attribute_name );
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return;
		}
		$filter_key = 'filter_' . $attribute_name;
		$terms      = self::get_terms_with_counts( $taxonomy, 60, $attribute_name );
		if ( empty( $terms ) ) {
			return;
		}
		$id = 'mgw-facet-' . sanitize_title( $attribute_name );
		echo '<button type="button" class="filter-toggle" data-target="' . esc_attr( $id ) . '" aria-expanded="false">';
		echo esc_html( $title );
		echo '<i class="fas fa-chevron-down" aria-hidden="true"></i></button>';
		echo '<div class="filter-content" id="' . esc_attr( $id ) . '">';
		if ( $searchable ) {
			echo '<input type="search" class="filter-search-within" placeholder="' . esc_attr__( 'Search…', 'modulargunworks' ) . '" aria-label="' . esc_attr( $title ) . '" />';
		}
		echo '<div class="filter-checklist">';
		foreach ( $terms as $row ) {
			$slug   = (string) $row['slug'];
			$active = self::is_filter_active( $filter_key, $slug );
			$url    = $active
				? esc_url( self::build_url( array(), array( $filter_key ) ) )
				: esc_url( self::build_url( array( $filter_key => $slug ) ) );
			echo '<a class="filter-option' . ( $active ? ' current' : '' ) . '" href="' . $url . '">';
			echo '<span>' . esc_html( $row['name'] ) . '</span>';
			echo ' <span class="count">(' . (int) $row['count'] . ')</span>';
			echo '</a>';
		}
		echo '</div></div>';
	}

	/**
	 * @return void
	 */
	private static function render_price() {
		$min = isset( $_GET['min_price'] ) ? wc_clean( wp_unslash( $_GET['min_price'] ) ) : '';
		$max = isset( $_GET['max_price'] ) ? wc_clean( wp_unslash( $_GET['max_price'] ) ) : '';
		$id  = 'mgw-facet-price';
		echo '<button type="button" class="filter-toggle" data-target="' . esc_attr( $id ) . '" aria-expanded="false">';
		echo esc_html__( 'Price', 'modulargunworks' );
		echo '<i class="fas fa-chevron-down" aria-hidden="true"></i></button>';
		echo '<div class="filter-content" id="' . esc_attr( $id ) . '">';
		echo '<form class="mgw-filter-form" method="get" action="' . esc_url( self::get_base_url() ) . '">';
		self::render_hidden_preserve( array( 'min_price', 'max_price' ) );
		echo '<div class="price-filter-inputs">';
		echo '<input type="number" name="min_price" id="price-min" placeholder="' . esc_attr__( 'Min', 'modulargunworks' ) . '" value="' . esc_attr( $min ) . '" min="0" step="1" />';
		echo '<span> - </span>';
		echo '<input type="number" name="max_price" id="price-max" placeholder="' . esc_attr__( 'Max', 'modulargunworks' ) . '" value="' . esc_attr( $max ) . '" min="0" step="1" />';
		echo '</div>';
		echo '<button type="submit" class="filter-apply-btn">' . esc_html__( 'Apply', 'modulargunworks' ) . '</button>';
		echo '</form></div>';
	}

	/**
	 * @param string       $title
	 * @param array        $items
	 * @param string       $id_suffix
	 * @return void
	 */
	private static function render_link_list( $title, $items, $id_suffix ) {
		if ( empty( $items ) ) {
			return;
		}
		$id = 'mgw-facet-' . $id_suffix;
		echo '<button type="button" class="filter-toggle" data-target="' . esc_attr( $id ) . '" aria-expanded="false">';
		echo esc_html( $title );
		echo '<i class="fas fa-chevron-down" aria-hidden="true"></i></button>';
		echo '<div class="filter-content" id="' . esc_attr( $id ) . '"><div class="filter-checklist">';
		foreach ( $items as $item ) {
			$extra = ( false !== strpos( (string) $item['url'], 'silencershop.com' ) ) ? ' target="_blank" rel="noopener"' : '';
			echo '<a class="filter-option" href="' . esc_url( $item['url'] ) . '"' . $extra . '>';
			echo '<span>' . esc_html( $item['label'] ) . '</span>';
			echo ' <span class="count">(' . (int) $item['count'] . ')</span>';
			echo '</a>';
		}
		echo '</div></div>';
	}

	const CACHE_GROUP = 'mgw_facets';
	const CACHE_TTL   = 900;

	/**
	 * @return int
	 */
	public static function get_cache_version() {
		$ver = wp_cache_get( 'ver', self::CACHE_GROUP );
		if ( false === $ver ) {
			$ver = 1;
			wp_cache_set( 'ver', $ver, self::CACHE_GROUP, 0 );
		}
		return (int) $ver;
	}

	/**
	 * Bump the facet cache generation when products change.
	 *
	 * @return void
	 */
	public static function bust_cache() {
		$ver = self::get_cache_version() + 1;
		wp_cache_set( 'ver', $ver, self::CACHE_GROUP, 0 );
	}

	/**
	 * @param string $taxonomy
	 * @param int    $limit
	 * @return array<int, array{name:string,slug:string,count:int}>
	 */
	private static function get_terms_with_counts( $taxonomy, $limit = 50, $except_attribute_name = '' ) {
		global $wpdb;
		$cat_ids = self::get_context_category_term_ids();
		$instock = self::is_instock_only();
		$chosen  = self::get_chosen_attribute_slugs_except( $except_attribute_name );

		$cache_key = 'terms_' . self::get_cache_version() . '_' . md5(
			wp_json_encode(
				array(
					'tax'     => (string) $taxonomy,
					'limit'   => (int) $limit,
					'cats'    => $cat_ids,
					'instock' => $instock ? 1 : 0,
					'chosen'  => $chosen,
				)
			)
		);
		$cached = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$join_cat = '';
		if ( ! empty( $cat_ids ) ) {
			$in = implode( ',', array_map( 'intval', $cat_ids ) );
			$join_cat = " INNER JOIN {$wpdb->term_relationships} tr_cat ON tr_cat.object_id = p.ID
				INNER JOIN {$wpdb->term_taxonomy} tt_cat ON tr_cat.term_taxonomy_id = tt_cat.term_taxonomy_id
				AND tt_cat.taxonomy = 'product_cat' AND tt_cat.term_id IN ($in) ";
		}

		$stock_sql = '';
		if ( $instock ) {
			$stock_sql = " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm_s WHERE pm_s.post_id = p.ID AND pm_s.meta_key = '_stock_status' AND pm_s.meta_value = 'instock') ";
		}

		foreach ( $chosen as $tax => $slugs ) {
			if ( empty( $slugs ) ) {
				continue;
			}
			$esc = array_map( 'esc_sql', $slugs );
			$in_slugs = "'" . implode( "','", $esc ) . "'";
			$join_cat .= " AND EXISTS (
				SELECT 1 FROM {$wpdb->term_relationships} tr_f
				INNER JOIN {$wpdb->term_taxonomy} tt_f ON tr_f.term_taxonomy_id = tt_f.term_taxonomy_id
				INNER JOIN {$wpdb->terms} t_f ON t_f.term_id = tt_f.term_id
				WHERE tr_f.object_id = p.ID AND tt_f.taxonomy = '" . esc_sql( $tax ) . "'
				AND t_f.slug IN ($in_slugs)
			) ";
		}

		$sql = "
			SELECT t.term_id, t.name, t.slug, COUNT(DISTINCT p.ID) AS cnt
			FROM {$wpdb->posts} p
			{$join_cat}
			INNER JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
			INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id AND tt.taxonomy = %s
			INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
			WHERE p.post_type = 'product' AND p.post_status = 'publish'
			{$stock_sql}
			GROUP BY t.term_id, t.name, t.slug
			HAVING cnt > 0
			ORDER BY cnt DESC
			LIMIT %d
		";

		$prepared = $wpdb->prepare( $sql, $taxonomy, $limit );
		$rows     = $wpdb->get_results( $prepared, ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'name'  => (string) $row['name'],
				'slug'  => (string) $row['slug'],
				'count' => (int) $row['cnt'],
			);
		}
		wp_cache_set( $cache_key, $out, self::CACHE_GROUP, self::CACHE_TTL );
		return $out;
	}

	/**
	 * @param array<int> $term_ids
	 * @return int
	 */
	private static function count_products_in_categories( array $term_ids ) {
		global $wpdb;
		if ( empty( $term_ids ) ) {
			return 0;
		}
		$instock   = self::is_instock_only();
		$in        = implode( ',', array_map( 'intval', $term_ids ) );
		$cache_key = 'catcnt_' . self::get_cache_version() . '_' . md5( $in . '|' . ( $instock ? '1' : '0' ) );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		$stock_sql = '';
		if ( self::is_instock_only() ) {
			$stock_sql = " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm_s WHERE pm_s.post_id = p.ID AND pm_s.meta_key = '_stock_status' AND pm_s.meta_value = 'instock') ";
		}
		$sql = "
			SELECT COUNT(DISTINCT p.ID)
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
			INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
			WHERE p.post_type = 'product' AND p.post_status = 'publish'
			AND tt.taxonomy = 'product_cat' AND tt.term_id IN ($in)
			{$stock_sql}
		";
		$count = (int) $wpdb->get_var( $sql );
		wp_cache_set( $cache_key, $count, self::CACHE_GROUP, self::CACHE_TTL );
		return $count;
	}

	/**
	 * @param string $except_attribute_name Attribute name without pa_ to skip when building chosen from other facets.
	 * @return array<string, array<int, string>>
	 */
	private static function get_chosen_attribute_slugs_except( $except_attribute_name ) {
		$chosen = array();
		if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
			return $chosen;
		}
		foreach ( wc_get_attribute_taxonomies() as $attr ) {
			$name = (string) $attr->attribute_name;
			if ( $name === $except_attribute_name ) {
				continue;
			}
			$key = 'filter_' . $name;
			if ( empty( $_GET[ $key ] ) ) {
				continue;
			}
			$raw = wc_clean( wp_unslash( $_GET[ $key ] ) );
			$parts = array_filter( array_map( 'trim', explode( ',', (string) $raw ) ) );
			if ( ! empty( $parts ) ) {
				$chosen[ wc_attribute_taxonomy_name( $name ) ] = $parts;
			}
		}
		return $chosen;
	}

	/**
	 * @param string $filter_key
	 * @param string $slug
	 * @return bool
	 */
	private static function is_filter_active( $filter_key, $slug ) {
		if ( empty( $_GET[ $filter_key ] ) ) {
			return false;
		}
		$raw = wc_clean( wp_unslash( $_GET[ $filter_key ] ) );
		$parts = array_map( 'strtolower', array_filter( array_map( 'trim', explode( ',', (string) $raw ) ) ) );
		return in_array( strtolower( $slug ), $parts, true );
	}

	/**
	 * @return string
	 */
	private static function get_base_url() {
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return (string) get_permalink( wc_get_page_id( 'shop' ) );
		}
		if ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) {
			$link = get_term_link( get_queried_object() );
			if ( ! is_wp_error( $link ) ) {
				return (string) $link;
			}
		}
		return home_url( '/shop/' );
	}

	/**
	 * @param array<string, string> $add
	 * @param array<int, string>    $remove
	 * @return string
	 */
	public static function build_url( $add = array(), $remove = array() ) {
		$base = self::get_base_url();
		$args = array();
		if ( isset( $_GET ) && is_array( $_GET ) ) {
			foreach ( wp_unslash( $_GET ) as $k => $v ) {
				if ( ! is_string( $k ) || $k === '' ) {
					continue;
				}
				if ( in_array( $k, $remove, true ) ) {
					continue;
				}
				if ( is_string( $v ) ) {
					$args[ $k ] = wc_clean( $v );
				}
			}
		}
		foreach ( $add as $k => $v ) {
			$args[ $k ] = $v;
		}
		return remove_query_arg( array_keys( $args ), $base ) === $base
			? add_query_arg( $args, $base )
			: add_query_arg( $args, $base );
	}

	/**
	 * @param array<int, string> $skip
	 * @return void
	 */
	private static function render_hidden_preserve( $skip ) {
		if ( ! isset( $_GET ) || ! is_array( $_GET ) ) {
			return;
		}
		foreach ( wp_unslash( $_GET ) as $k => $v ) {
			if ( ! is_string( $k ) || in_array( $k, $skip, true ) ) {
				continue;
			}
			if ( is_string( $v ) && '' !== $v ) {
				echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( wc_clean( $v ) ) . '" />';
			}
		}
	}

	/**
	 * @return string
	 */
	public static function get_clear_all_url() {
		return esc_url( self::get_base_url() );
	}
}
