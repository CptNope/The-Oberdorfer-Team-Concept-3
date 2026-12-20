<?php
/**
 * Writing listings and photos to the tables.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Save one RESO record: insert or update it when it is allowed on the site, delete it when it is
 * not (a status change, an opt-out). Returns 'saved', 'removed' or 'skipped'.
 */
function ot_mls_save_record( $r, $source = 'live', $media = null ) {
	global $wpdb;
	if ( empty( $r['ListingKey'] ) ) {
		return 'skipped';
	}
	if ( ! ot_mls_allowed( $r ) ) {
		return ot_mls_delete( (string) $r['ListingKey'] ) ? 'removed' : 'skipped';
	}
	$row = ot_mls_row( $r, $source );
	$old = $wpdb->get_row( $wpdb->prepare( 'SELECT photos_ts, photos_count FROM ' . ot_mls_table( 'listings' ) . ' WHERE listing_key = %s', $row['listing_key'] ), ARRAY_A );
	$wpdb->replace( ot_mls_table( 'listings' ), $row );
	// Photos: replaced when given (sample data, $expand), else left for ot_mls_sync_media().
	if ( is_array( $media ) ) {
		ot_mls_save_media( $row['listing_key'], $media );
	} elseif ( $old && $old['photos_ts'] !== $row['photos_ts'] ) {
		ot_mls_mark_media_stale( $row['listing_key'] );
	} elseif ( ! $old && $row['photos_count'] ) {
		ot_mls_mark_media_stale( $row['listing_key'] );
	}
	return 'saved';
}

function ot_mls_delete( $key ) {
	global $wpdb;
	$n = (int) $wpdb->delete( ot_mls_table( 'listings' ), array( 'listing_key' => $key ) );
	$wpdb->delete( ot_mls_table( 'media' ), array( 'listing_key' => $key ) );
	return $n > 0;
}

/** Replace a listing's photos. $media: RESO Media records (MediaURL, Order, ShortDescription, MediaCategory). */
function ot_mls_save_media( $key, $media ) {
	global $wpdb;
	$t = ot_mls_table( 'media' );
	$wpdb->delete( $t, array( 'listing_key' => $key ) );
	$photos = array_values( array_filter( (array) $media, function ( $m ) {
		$cat = strtolower( (string) ( $m['MediaCategory'] ?? 'photo' ) );
		// HTTPS only (a page on https must not load http images). No DNS lookup per photo.
		$url = (string) ( $m['MediaURL'] ?? '' );
		return '' !== $url && in_array( $cat, array( 'photo', 'image', '' ), true )
			&& str_starts_with( $url, 'https://' ) && false !== filter_var( $url, FILTER_VALIDATE_URL )
			&& esc_url_raw( $url, array( 'https' ) ) === $url;
	} ) );
	usort( $photos, fn( $a, $b ) => (int) ( $a['Order'] ?? 0 ) <=> (int) ( $b['Order'] ?? 0 ) );
	foreach ( $photos as $i => $m ) {
		$wpdb->insert( $t, array(
			'listing_key' => $key,
			'sort'        => $i,
			'url'         => substr( (string) $m['MediaURL'], 0, 500 ),
			'caption'     => substr( sanitize_text_field( (string) ( $m['ShortDescription'] ?? '' ) ), 0, 255 ),
		) );
	}
	$wpdb->update( ot_mls_table( 'listings' ), array( 'photo_url' => $photos ? substr( (string) $photos[0]['MediaURL'], 0, 500 ) : '' ), array( 'listing_key' => $key ) );
	$stale = (array) get_option( 'ot_mls_media_stale', array() );
	if ( isset( $stale[ $key ] ) ) {
		unset( $stale[ $key ] );
		update_option( 'ot_mls_media_stale', $stale, false );
	}
}

/** Remember that a listing's photos changed; ot_mls_sync_media() fetches them on the next run. */
function ot_mls_mark_media_stale( $key ) {
	$stale         = (array) get_option( 'ot_mls_media_stale', array() );
	$stale[ $key ] = 1;
	update_option( 'ot_mls_media_stale', $stale, false );
}

/** Delete every row from one source ('live' or 'sample'). */
function ot_mls_purge( $source ) {
	global $wpdb;
	$l = ot_mls_table( 'listings' );
	$m = ot_mls_table( 'media' );
	$wpdb->query( $wpdb->prepare( "DELETE FROM $m WHERE listing_key IN (SELECT listing_key FROM $l WHERE source = %s)", $source ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM $l WHERE source = %s", $source ) );
	if ( 'live' === $source ) {
		delete_option( 'ot_mls_cursor' );
		delete_option( 'ot_mls_last_ok' );
		delete_option( 'ot_mls_media_stale' );
	}
}

/** Write a line to the sync log; returns its id. */
function ot_mls_log( $kind, $fields = array(), $id = 0 ) {
	global $wpdb;
	$t = ot_mls_table( 'log' );
	if ( $id ) {
		$wpdb->update( $t, $fields, array( 'id' => $id ) );
		return $id;
	}
	$wpdb->insert( $t, array_merge( array( 'started_at' => ot_mls_now(), 'kind' => $kind ), $fields ) );
	return (int) $wpdb->insert_id;
}
