<?php
/**
 * Reading listings: search with filters, one listing, URLs.
 */

defined( 'ABSPATH' ) || exit;

/** Search filters from a request array (GET), cleaned. */
function ot_mls_filters( $in ) {
	$in  = (array) $in;
	$int = fn( $k, $max = PHP_INT_MAX ) => isset( $in[ $k ] ) && '' !== $in[ $k ] ? min( $max, max( 0, (int) preg_replace( '/[^0-9]/', '', (string) $in[ $k ] ) ) ) : 0;
	$town = sanitize_title( (string) ( $in['town'] ?? '' ) );
	return array(
		'town'   => $town,
		'min'    => $int( 'min' ),
		'max'    => $int( 'max' ),
		'beds'   => $int( 'beds', 10 ),
		'baths'  => $int( 'baths', 10 ),
		'kind'   => isset( OT_MLS_KINDS[ $in['kind'] ?? '' ] ) ? $in['kind'] : '',
		'status' => in_array( $in['status'] ?? '', array( 'active', 'uag', 'sold' ), true ) ? $in['status'] : '',
		'q'      => substr( sanitize_text_field( (string) ( $in['q'] ?? '' ) ), 0, 80 ),
		'sort'   => in_array( $in['sort'] ?? '', array( 'new', 'price_asc', 'price_desc' ), true ) ? $in['sort'] : 'new',
		'office' => substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $in['office'] ?? '' ) ), 0, 32 ),
		'agent'  => substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $in['agent'] ?? '' ) ), 0, 32 ),
		'page'   => max( 1, $int( 'pg', 500 ) ),
	);
}

/**
 * Search. Returns [ 'rows' => [...], 'total' => int, 'pages' => int, 'page' => int ].
 * Only the current source's rows; an empty result when the visitor may not see listing data.
 */
function ot_mls_search( $f, $per = 24 ) {
	global $wpdb;
	$empty = array( 'rows' => array(), 'total' => 0, 'pages' => 0, 'page' => 1 );
	if ( ! ot_mls_can_view() ) {
		return $empty;
	}
	$t     = ot_mls_table( 'listings' );
	$where = array( $wpdb->prepare( 'source = %s', ot_mls_source() ) );
	$where[] = $f['status'] ? $wpdb->prepare( 'status = %s', $f['status'] ) : "status IN ('active','uag')";
	if ( $f['town'] ) {
		$where[] = $wpdb->prepare( 'town_slug = %s', $f['town'] );
	}
	if ( $f['min'] ) {
		$where[] = $wpdb->prepare( 'list_price >= %d', $f['min'] );
	}
	if ( $f['max'] ) {
		$where[] = $wpdb->prepare( 'list_price <= %d', $f['max'] );
	}
	if ( $f['beds'] ) {
		$where[] = $wpdb->prepare( 'beds >= %d', $f['beds'] );
	}
	if ( $f['baths'] ) {
		$where[] = $wpdb->prepare( 'baths >= %d', $f['baths'] );
	}
	if ( $f['kind'] ) {
		$where[] = $wpdb->prepare( 'kind = %s', $f['kind'] );
	}
	if ( $f['office'] ) {
		$where[] = $wpdb->prepare( 'office_mls_id = %s', $f['office'] );
	}
	if ( $f['agent'] ) {
		$where[] = $wpdb->prepare( 'agent_mls_id = %s', $f['agent'] );
	}
	if ( $f['q'] ) {
		$like    = '%' . $wpdb->esc_like( $f['q'] ) . '%';
		// An address only matches where the seller lets the address be shown.
		$where[] = $wpdb->prepare( '( listing_id = %s OR city LIKE %s OR postal_code = %s OR ( show_address = 1 AND address LIKE %s ) )', $f['q'], $like, $f['q'], $like );
	}
	$order = array(
		'new'        => 'modified_ts DESC',
		'price_asc'  => 'list_price ASC',
		'price_desc' => 'list_price DESC',
	)[ $f['sort'] ];
	$w     = implode( ' AND ', $where );
	$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE $w" );
	$pages = (int) ceil( $total / $per );
	$page  = min( max( 1, (int) $f['page'] ), max( 1, $pages ) );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE $w ORDER BY $order, listing_key ASC LIMIT %d OFFSET %d", $per, ( $page - 1 ) * $per ), ARRAY_A );
	return array( 'rows' => array_map( 'ot_mls_hydrate', $rows ), 'total' => $total, 'pages' => $pages, 'page' => $page );
}

/**
 * One listing by MLS number (ListingId), or null. $for_visitor false skips the display gate, for
 * server-side lookups that show nothing (attaching an inquiry to its listing).
 */
function ot_mls_get_listing( $listing_id, $for_visitor = true ) {
	global $wpdb;
	if ( ( $for_visitor && ! ot_mls_can_view() ) || ! ot_mls_source() || '' === (string) $listing_id ) {
		return null;
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ot_mls_table( 'listings' ) . ' WHERE listing_id = %s AND source = %s LIMIT 1', $listing_id, ot_mls_source() ), ARRAY_A );
	return $row ? ot_mls_hydrate( $row ) : null;
}

/** A row with its decoded fields, display address and URL. */
function ot_mls_hydrate( $row ) {
	$row['data']    = json_decode( (string) $row['data'], true ) ?: array();
	$row['label']   = $row['show_address'] ? $row['address'] : 'Address withheld at the seller\'s request';
	$row['url']     = ot_mls_listing_url( $row );
	$row['price']   = 'sold' === $row['status'] && $row['close_price'] ? (int) $row['close_price'] : (int) $row['list_price'];
	return $row;
}

function ot_mls_photos( $key ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT url, caption FROM ' . ot_mls_table( 'media' ) . ' WHERE listing_key = %s ORDER BY sort ASC', $key ), ARRAY_A );
}

/** /homes/ with optional filters. */
function ot_mls_search_url( $args = array() ) {
	$url = home_url( '/' . ot_mls_base() . '/' );
	$args = array_filter( (array) $args, fn( $v ) => '' !== $v && 0 !== $v && null !== $v );
	return $args ? add_query_arg( array_map( 'rawurlencode', $args ), $url ) : $url;
}

/** /homes/worcester/12-example-st-mls-73100000/ (no street when the address is withheld). */
function ot_mls_listing_url( $row ) {
	$town = $row['town_slug'] ?: sanitize_title( $row['city'] ?: 'ma' );
	$town = str_replace( '/', '-', $town );
	$name = $row['show_address'] ? sanitize_title( $row['address'] ) : 'home';
	return home_url( '/' . ot_mls_base() . '/' . $town . '/' . ( $name ?: 'home' ) . '-mls-' . rawurlencode( $row['listing_id'] ) . '/' );
}

/** Counts by status for the current source (for the admin screen). */
function ot_mls_counts( $source = null ) {
	global $wpdb;
	$source = $source ?? ot_mls_source();
	$out    = array( 'active' => 0, 'uag' => 0, 'sold' => 0 );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) n FROM ' . ot_mls_table( 'listings' ) . ' WHERE source = %s GROUP BY status', (string) $source ), ARRAY_A ) as $r ) {
		$out[ $r['status'] ] = (int) $r['n'];
	}
	return $out;
}
