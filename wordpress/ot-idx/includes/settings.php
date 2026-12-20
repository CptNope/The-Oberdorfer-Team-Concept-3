<?php
/**
 * Settings (option ot_mls) and the display gate.
 *
 * Secrets can live in wp-config.php instead of the database, and the constant wins:
 *   define( 'OT_MLS_TOKEN', '...' );          // a long-lived bearer token, if MLS PIN issues one
 *   define( 'OT_MLS_CLIENT_SECRET', '...' );  // OAuth client secret, if MLS PIN uses client credentials
 */

defined( 'ABSPATH' ) || exit;

function ot_mls_defaults() {
	return array(
		'mode'           => 'off',      // off | sample | live
		'base_url'       => '',         // the RESO Web API service root MLS PIN gives us
		'auth'           => 'bearer',   // bearer | oauth
		'token'          => '',
		'token_url'      => '',
		'client_id'      => '',
		'client_secret'  => '',
		'scope'          => '',
		'media'          => 'expand',   // expand (Property?$expand=Media) | resource (Media?$filter=) | none
		'statuses'       => array( 'active', 'uag' ),
		'sold_months'    => 0,          // 0: no sold listings; MLS PIN allows sold, the team decides
		'towns_only'     => 0,          // 1: keep only listings in towns that have a guide on the site
		'per_run'        => 2000,       // most records one sync run may fetch
		'disclaimer'     => '',         // MLS PIN's notice, word for word from its Rules (10.3)
		'approved'       => 0,          // REWAP approved the implementation (agreement, section 4)
		'approved_by'    => '',
		'approved_on'    => '',
		'firm_name'      => 'REWAP Brokerage LLC',
		'firm_address'   => '652 Park Ave, Unit A, Worcester, MA 01603',
		'firm_phone'     => '',         // REWAP's own number, if it should be shown beside the team line
		'office_ids'     => '',         // REWAP's MLS PIN office ID(s), comma-separated: the home page's featured homes
		'base'           => 'homes',
	);
}

/** All settings, with defaults filled in. get_option() caches, so this is cheap to call. */
function ot_mls_opts() {
	return wp_parse_args( (array) get_option( 'ot_mls', array() ), ot_mls_defaults() );
}

function ot_mls_opt( $k ) {
	return ot_mls_opts()[ $k ] ?? null;
}

function ot_mls_secret( $which ) {
	$const = 'token' === $which ? 'OT_MLS_TOKEN' : 'OT_MLS_CLIENT_SECRET';
	if ( defined( $const ) && constant( $const ) ) {
		return (string) constant( $const );
	}
	return (string) ot_mls_opt( $which );
}

/** The URL base for search and listing pages, without slashes ("homes"). */
function ot_mls_base() {
	$b = trim( (string) ot_mls_opt( 'base' ), '/' );
	return $b ? sanitize_title( $b ) : 'homes';
}

/** Which source the site reads: 'live', 'sample' or '' (off). */
function ot_mls_source() {
	$m = ot_mls_opt( 'mode' );
	return in_array( $m, array( 'live', 'sample' ), true ) ? $m : '';
}

/** Can the current visitor see listing data? (Administrators can always preview.) */
function ot_mls_can_view() {
	if ( ! ot_mls_source() ) {
		return false;
	}
	if ( current_user_can( 'manage_options' ) ) {
		return true;
	}
	return ot_mls_public();
}

/**
 * Is the feed shown to the public? Every check on the launch list must pass; ot_mls_gate() says
 * which ones do not.
 */
function ot_mls_public() {
	return 'live' === ot_mls_source() && ! ot_mls_gate();
}

/** The launch checks that still fail, as readable sentences (empty when ready). */
function ot_mls_gate() {
	$o   = ot_mls_opts();
	$out = array();
	if ( 'live' !== $o['mode'] ) {
		$out[] = 'The feed is not set to live (it is ' . ( $o['mode'] ?: 'off' ) . ').';
	}
	if ( '' === trim( (string) $o['disclaimer'] ) ) {
		$out[] = 'MLS PIN\'s required disclaimer has not been entered.';
	}
	if ( ! $o['approved'] ) {
		$out[] = 'REWAP has not yet approved the IDX for public launch.';
	}
	$last = (string) get_option( 'ot_mls_last_ok', '' );
	if ( ! $last || strtotime( $last . ' UTC' ) < time() - 3 * DAY_IN_SECONDS ) {
		$out[] = 'No successful sync in the last three days (MLS PIN requires data updated at least every three days).';
	}
	return $out;
}

/** True while the visitor is an administrator looking at data the public cannot see. */
function ot_mls_preview() {
	return ot_mls_source() && current_user_can( 'manage_options' ) && ! ot_mls_public();
}
