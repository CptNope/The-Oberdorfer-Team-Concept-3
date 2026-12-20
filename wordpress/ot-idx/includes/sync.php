<?php
/**
 * Keeping the copy current (replication).
 *
 * Every 15 minutes (WP-Cron; on Cloudways also call wp-cron.php from the server cron, see
 * docs/leads-setup.md) ot_mls_sync_run():
 *   1. First run: pages through every listing in an allowed status, oldest change first.
 *   2. Later runs: asks only for records changed since the last one seen (ModificationTimestamp),
 *      whatever their status, so a listing that sold, expired or was withdrawn is removed.
 *   3. Fetches photos for listings whose photos changed.
 * Daily, ot_mls_daily_run() compares the full list of listing keys with ours and removes any that
 * MLS PIN no longer serves (deleted records do not always show up as changes), drops sold
 * listings older than the window and trims the log.
 *
 * MLS PIN requires IDX data to be updated at least every three days; ot_mls_gate() hides the feed
 * from the public if the last successful run is older than that.
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'cron_schedules', function ( $s ) {
	$s['ot_mls_15min'] = array( 'interval' => 15 * MINUTE_IN_SECONDS, 'display' => 'Every 15 minutes (MLS PIN sync)' );
	return $s;
} );

function ot_mls_schedule() {
	if ( 'live' !== ot_mls_source() ) {
		wp_clear_scheduled_hook( 'ot_mls_sync' );
		wp_clear_scheduled_hook( 'ot_mls_daily' );
		return;
	}
	if ( ! wp_next_scheduled( 'ot_mls_sync' ) ) {
		wp_schedule_event( time() + 60, 'ot_mls_15min', 'ot_mls_sync' );
	}
	if ( ! wp_next_scheduled( 'ot_mls_daily' ) ) {
		wp_schedule_event( strtotime( 'tomorrow 07:15 UTC' ), 'daily', 'ot_mls_daily' );
	}
}

add_action( 'ot_mls_sync', 'ot_mls_sync_run' );
add_action( 'ot_mls_daily', 'ot_mls_daily_run' );

/** The OData filter for "statuses we show". */
function ot_mls_status_filter() {
	$parts = array();
	$want  = (array) ot_mls_opt( 'statuses' );
	foreach ( OT_MLS_STATUS as $reso => $ours ) {
		if ( 'sold' !== $ours && in_array( $ours, $want, true ) ) {
			$parts[] = "StandardStatus eq '" . $reso . "'";
		}
	}
	$months = (int) ot_mls_opt( 'sold_months' );
	if ( $months > 0 ) {
		$parts[] = "(StandardStatus eq 'Closed' and CloseDate ge " . gmdate( 'Y-m-d', strtotime( '-' . $months . ' months' ) ) . ')';
	}
	return $parts ? '(' . implode( ' or ', $parts ) . ')' : "StandardStatus eq 'Active'";
}

/**
 * One sync run. Returns [ 'ok' => bool, 'fetched', 'saved', 'removed', 'message' ].
 * $budget: seconds to spend before stopping (the next run continues where this one stopped).
 */
function ot_mls_sync_run( $budget = 50 ) {
	if ( 'live' !== ot_mls_source() ) {
		return array( 'ok' => false, 'message' => 'The feed is not live.' );
	}
	if ( get_transient( 'ot_mls_lock' ) ) {
		return array( 'ok' => false, 'message' => 'Another sync is running.' );
	}
	set_transient( 'ot_mls_lock', 1, 5 * MINUTE_IN_SECONDS );
	$start  = microtime( true );
	$log    = ot_mls_log( 'sync' );
	$cursor = (array) get_option( 'ot_mls_cursor', array() ); // [ 'phase' => initial|changes, 'ts' => mysql UTC ]
	$phase  = $cursor['phase'] ?? 'initial';
	$since  = $cursor['ts'] ?? '';
	$stats  = array( 'fetched' => 0, 'saved' => 0, 'removed' => 0 );
	$error  = '';
	$done   = false;

	$filter = 'initial' === $phase ? ot_mls_status_filter() : '';
	if ( $since ) {
		$filter .= ( $filter ? ' and ' : '' ) . 'ModificationTimestamp ge ' . ot_mls_odata_time( $since );
	}
	$query = array(
		'$select'  => ot_mls_select(),
		'$orderby' => 'ModificationTimestamp asc',
		'$top'     => 200,
	);
	if ( $filter ) {
		$query['$filter'] = $filter;
	}
	if ( 'expand' === ot_mls_opt( 'media' ) ) {
		$query['$expand'] = 'Media($select=MediaURL,Order,ShortDescription,MediaCategory;$orderby=Order)';
	}

	$next = 'Property';
	$max  = $since;
	while ( $next ) {
		$page = ot_mls_get( $next, 'Property' === $next ? $query : array() );
		if ( is_wp_error( $page ) ) {
			$error = $page->get_error_message();
			break;
		}
		foreach ( (array) ( $page['value'] ?? array() ) as $r ) {
			$stats['fetched']++;
			$media = isset( $r['Media'] ) ? (array) $r['Media'] : null;
			unset( $r['Media'] );
			$res = ot_mls_save_record( $r, 'live', $media );
			if ( 'saved' === $res ) {
				$stats['saved']++;
			} elseif ( 'removed' === $res ) {
				$stats['removed']++;
			}
			$ts = ! empty( $r['ModificationTimestamp'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( (string) $r['ModificationTimestamp'] ) ) : '';
			if ( $ts && $ts > $max ) {
				$max = $ts;
			}
		}
		// Checkpoint after every page, so a timeout loses at most one page of work.
		update_option( 'ot_mls_cursor', array( 'phase' => $phase, 'ts' => $max ), false );
		$next = (string) ( $page['@odata.nextLink'] ?? '' );
		if ( ! $next ) {
			$done = true;
			break;
		}
		if ( microtime( true ) - $start > $budget || $stats['fetched'] >= (int) ot_mls_opt( 'per_run' ) ) {
			break;
		}
	}

	if ( $done && 'initial' === $phase ) {
		// The first copy is complete; from now on only changes are asked for.
		update_option( 'ot_mls_cursor', array( 'phase' => 'changes', 'ts' => $max ?: ot_mls_now() ), false );
	}
	if ( ! $error && 'resource' === ot_mls_opt( 'media' ) ) {
		$m = ot_mls_sync_media( max( 5, $budget - ( microtime( true ) - $start ) ) );
		if ( is_wp_error( $m ) ) {
			$error = $m->get_error_message();
		}
	} elseif ( ! $error && 'expand' === ot_mls_opt( 'media' ) ) {
		delete_option( 'ot_mls_media_stale' ); // $expand delivered the photos with each record
	}
	if ( ! $error ) {
		update_option( 'ot_mls_last_ok', ot_mls_now(), false );
	}
	$msg = $error ?: ( $done ? ( 'initial' === $phase ? 'First copy complete.' : 'Up to date.' ) : 'Stopped at the time limit; the next run continues.' );
	ot_mls_log( 'sync', array_merge( $stats, array( 'finished_at' => ot_mls_now(), 'ok' => $error ? 0 : 1, 'message' => $msg ) ), $log );
	delete_transient( 'ot_mls_lock' );
	return array_merge( $stats, array( 'ok' => ! $error, 'message' => $msg ) );
}

/** Photos for listings marked stale, from the Media resource (when $expand is not used). */
function ot_mls_sync_media( $budget = 20 ) {
	$stale = array_keys( (array) get_option( 'ot_mls_media_stale', array() ) );
	$start = microtime( true );
	foreach ( $stale as $key ) {
		$res = ot_mls_get( 'Media', array(
			'$filter'  => "ResourceName eq 'Property' and ResourceRecordKey eq '" . str_replace( "'", "''", $key ) . "'",
			'$select'  => 'MediaURL,Order,ShortDescription,MediaCategory',
			'$orderby' => 'Order asc',
			'$top'     => 100,
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		ot_mls_save_media( $key, (array) ( $res['value'] ?? array() ) );
		if ( microtime( true ) - $start > $budget ) {
			break;
		}
	}
	return true;
}

/** Daily: remove listings MLS PIN no longer serves, sold listings past the window, old log lines. */
function ot_mls_daily_run() {
	global $wpdb;
	if ( 'live' !== ot_mls_source() ) {
		return;
	}
	$log  = ot_mls_log( 'reconcile' );
	$keys = array();
	$next = 'Property';
	$q    = array( '$select' => 'ListingKey', '$filter' => ot_mls_status_filter(), '$top' => 1000 );
	while ( $next ) {
		$page = ot_mls_get( $next, 'Property' === $next ? $q : array() );
		if ( is_wp_error( $page ) ) {
			ot_mls_log( 'reconcile', array( 'finished_at' => ot_mls_now(), 'ok' => 0, 'message' => $page->get_error_message() ), $log );
			return;
		}
		foreach ( (array) ( $page['value'] ?? array() ) as $r ) {
			$keys[ (string) $r['ListingKey'] ] = 1;
		}
		$next = (string) ( $page['@odata.nextLink'] ?? '' );
	}
	$removed = 0;
	// Only trust the full list if it is plausible: an empty answer is more likely an outage.
	if ( $keys ) {
		$ours = $wpdb->get_col( "SELECT listing_key FROM " . ot_mls_table( 'listings' ) . " WHERE source = 'live'" );
		foreach ( $ours as $k ) {
			if ( ! isset( $keys[ $k ] ) && ot_mls_delete( $k ) ) {
				$removed++;
			}
		}
	}
	$months = (int) ot_mls_opt( 'sold_months' );
	$cut    = $months > 0 ? gmdate( 'Y-m-d', strtotime( '-' . $months . ' months' ) ) : '9999-12-31';
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT listing_key FROM ' . ot_mls_table( 'listings' ) . " WHERE status = 'sold' AND ( close_date IS NULL OR close_date < %s )", $cut ) ) as $k ) {
		$removed += (int) ot_mls_delete( $k );
	}
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ot_mls_table( 'log' ) . ' WHERE started_at < %s', gmdate( 'Y-m-d H:i:s', strtotime( '-60 days' ) ) ) );
	ot_mls_log( 'reconcile', array( 'finished_at' => ot_mls_now(), 'ok' => 1, 'fetched' => count( $keys ), 'removed' => $removed, 'message' => 'Compared ' . count( $keys ) . ' listing keys.' ), $log );
}
