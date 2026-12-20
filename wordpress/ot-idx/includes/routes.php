<?php
/**
 * URLs and pages:
 *   /homes/                                     search (filters in the query string)
 *   /homes/worcester/12-example-st-mls-73100000/ one listing, found by its MLS number
 *
 * The pages are drawn inside the theme's header and footer template parts, so they share the
 * site's navigation, fonts and styles. While the visitor may not see listing data (feed off, not
 * yet approved, or stale) both URLs answer 404 and are kept out of search.
 */

defined( 'ABSPATH' ) || exit;

function ot_mls_rewrite_rules() {
	$b = preg_quote( ot_mls_base(), '#' );
	add_rewrite_rule( '^' . $b . '/?$', 'index.php?ot_idx=search', 'top' );
	add_rewrite_rule( '^' . $b . '/[^/]+/[^/]*-mls-([A-Za-z0-9]+)/?$', 'index.php?ot_idx=listing&ot_idx_id=$matches[1]', 'top' );
}
add_action( 'init', 'ot_mls_rewrite_rules' );

add_filter( 'query_vars', function ( $v ) {
	$v[] = 'ot_idx';
	$v[] = 'ot_idx_id';
	return $v;
} );

/** The listing being viewed (cached per request), or null. */
function ot_mls_current() {
	static $row = false;
	if ( false === $row ) {
		$row = 'listing' === get_query_var( 'ot_idx' ) ? ot_mls_get_listing( (string) get_query_var( 'ot_idx_id' ) ) : null;
	}
	return $row;
}

/** Is this request one of our pages, and may it be shown? */
function ot_mls_route() {
	$v = get_query_var( 'ot_idx' );
	if ( ! in_array( $v, array( 'search', 'listing' ), true ) ) {
		return '';
	}
	if ( ! ot_mls_can_view() || ( 'listing' === $v && ! ot_mls_current() ) ) {
		return '404';
	}
	return $v;
}

add_action( 'parse_query', function ( $q ) {
	if ( ! $q->is_main_query() || ! $q->get( 'ot_idx' ) ) {
		return;
	}
	// Not the blog, not the front page: a page of its own.
	$q->is_home     = false;
	$q->is_front_page = false;
	$q->is_page     = false;
	$q->is_singular = false;
	$q->is_archive  = false;
} );

/** No posts query for our pages. */
add_filter( 'posts_pre_query', function ( $posts, $q ) {
	return $q->is_main_query() && $q->get( 'ot_idx' ) ? array() : $posts;
}, 10, 2 );

add_action( 'template_redirect', function () {
	$r = ot_mls_route();
	if ( ! $r ) {
		return;
	}
	global $wp_query;
	if ( '404' === $r ) {
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		return;
	}
	$wp_query->is_404 = false;
	status_header( 200 );
	// A listing reached by an old slug (the address changed, or is now withheld) moves to its URL.
	if ( 'listing' === $r ) {
		$want = ot_mls_current()['url'];
		$path = wp_parse_url( $want, PHP_URL_PATH );
		if ( $path && untrailingslashit( wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ) ) !== untrailingslashit( $path ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			wp_safe_redirect( $want, 301 );
			exit;
		}
	}
	if ( ot_mls_preview() ) {
		nocache_headers(); // admin-only views must never be cached for the public
	}
}, 5 );

add_filter( 'template_include', function ( $t ) {
	$r = ot_mls_route();
	return in_array( $r, array( 'search', 'listing' ), true ) ? OT_MLS_DIR . '/includes/template.php' : $t;
}, 99 );

/* --------------------------------------------------------------------- head */

/** Title, description and canonical URL for our pages. */
function ot_mls_head_meta() {
	$r = ot_mls_route();
	if ( 'listing' === $r ) {
		$row  = ot_mls_current();
		$what = array_filter( array(
			$row['beds'] ? $row['beds'] . ' bed' : '',
			(float) $row['baths'] ? rtrim( rtrim( number_format( (float) $row['baths'], 1 ), '0' ), '.' ) . ' bath' : '',
			$row['living_area'] ? ot_num( $row['living_area'] ) . ' sq ft' : '',
			strtolower( OT_MLS_KINDS[ $row['kind'] ] ?? '' ),
		) );
		$status = OT_MLS_STATUS_LABEL[ $row['status'] ][0] ?? '';
		$title  = ( $row['show_address'] ? $row['address'] . ', ' : 'Home in ' ) . $row['city'] . ', MA';
		$desc   = $status . ': ' . implode( ', ', $what ) . ' in ' . $row['city'] . ', MA' . ( $row['price'] ? ', ' . ot_money( $row['price'] ) : '' ) . '. MLS ' . $row['listing_id'] . '. ' . wp_strip_all_tags( ot_mls_courtesy( $row ) ) . '.';
		return array( 'title' => $title, 'desc' => $desc, 'url' => $row['url'] );
	}
	if ( 'search' === $r ) {
		$f    = ot_mls_filters( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification
		$town = $f['town'] && function_exists( 'ot_town_by_slug' ) ? ot_town_by_slug( $f['town'] ) : null;
		$title = $town ? 'Homes for sale in ' . $town['title'] . ', MA' : 'Homes for sale in Massachusetts';
		$desc  = $town
			? 'Search homes for sale in ' . $town['title'] . ', Massachusetts, from MLS PIN, with The Oberdorfer Team at REWAP Brokerage. Filter by price, beds and home type.'
			: 'Search Massachusetts homes for sale from MLS PIN with The Oberdorfer Team at REWAP Brokerage. Filter by town, price, beds and home type.';
		return array( 'title' => $title, 'desc' => $desc, 'url' => $town ? ot_mls_search_url( array( 'town' => $town['slug'] ) ) : ot_mls_search_url() );
	}
	return null;
}

add_filter( 'pre_get_document_title', function ( $t ) {
	$m = ot_mls_head_meta();
	return $m ? $m['title'] . ' | The Oberdorfer Team' : $t;
}, 99 );

/** Filtered or paged searches, and anything only an administrator can see, stay out of search. */
function ot_mls_noindex() {
	$filtered = array_diff_key( array_filter( (array) $_GET ), array( 'town' => 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification
	return ot_mls_preview() || (bool) $filtered;
}

add_filter( 'wp_robots', function ( $robots ) {
	if ( ot_mls_route() && ot_mls_noindex() ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
		unset( $robots['index'] );
	}
	return $robots;
}, 30 );

/*
 * Description and canonical. With JAT Search Intel active, it prints the head tags and asks us
 * through its filters (otherwise it would describe a virtual page as the front page); without it,
 * we print them ourselves.
 */
add_filter( 'jat_search_intel_meta_description', function ( $d ) {
	$m = ot_mls_head_meta();
	return $m ? $m['desc'] : $d;
}, 20 );
add_filter( 'jat_search_intel_canonical', function ( $c ) {
	$m = ot_mls_head_meta();
	return $m ? ( ot_mls_noindex() ? '' : $m['url'] ) : $c;
}, 20 );
add_action( 'wp_head', function () {
	$m = ot_mls_head_meta();
	if ( ! $m || defined( 'JAT_SEARCH_INTEL_VERSION' ) ) {
		return;
	}
	echo '<meta name="description" content="' . esc_attr( $m['desc'] ) . '">' . "\n";
	if ( ! ot_mls_noindex() ) {
		echo '<link rel="canonical" href="' . esc_url( $m['url'] ) . '">' . "\n";
	}
}, 1 );
