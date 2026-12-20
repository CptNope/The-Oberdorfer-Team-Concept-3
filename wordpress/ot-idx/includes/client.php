<?php
/**
 * A small RESO Web API (OData 4) client: authentication, requests, paging, $metadata.
 *
 * MLS PIN's exact service root, token URL and authentication style arrive with the approval, so
 * both common styles are supported: a bearer token (sent as is) or OAuth 2 client credentials
 * (exchanged for a token at the token URL, cached until it expires). Nothing here is MLS PIN
 * specific beyond the defaults; the settings screen's "Check connection" reads $metadata and
 * reports what the server offers.
 */

defined( 'ABSPATH' ) || exit;

/** The access token, or a WP_Error. */
function ot_mls_token( $force = false ) {
	if ( 'oauth' !== ot_mls_opt( 'auth' ) ) {
		$t = ot_mls_secret( 'token' );
		return $t ? $t : new WP_Error( 'ot_mls_auth', 'No access token is set (Settings > MLS PIN feed, or OT_MLS_TOKEN in wp-config.php).' );
	}
	$cached = get_transient( 'ot_mls_oauth' );
	if ( $cached && ! $force ) {
		return $cached;
	}
	$url = (string) ot_mls_opt( 'token_url' );
	if ( ! $url || ! ot_mls_opt( 'client_id' ) || ! ot_mls_secret( 'client_secret' ) ) {
		return new WP_Error( 'ot_mls_auth', 'The token URL, client ID and client secret are all needed for OAuth.' );
	}
	$body = array(
		'grant_type'    => 'client_credentials',
		'client_id'     => ot_mls_opt( 'client_id' ),
		'client_secret' => ot_mls_secret( 'client_secret' ),
	);
	if ( ot_mls_opt( 'scope' ) ) {
		$body['scope'] = ot_mls_opt( 'scope' );
	}
	$res = wp_remote_post( $url, array( 'timeout' => 20, 'body' => $body, 'headers' => array( 'Accept' => 'application/json' ) ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$j = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( 200 !== wp_remote_retrieve_response_code( $res ) || empty( $j['access_token'] ) ) {
		return new WP_Error( 'ot_mls_auth', 'The token request was refused (HTTP ' . wp_remote_retrieve_response_code( $res ) . ').' );
	}
	set_transient( 'ot_mls_oauth', $j['access_token'], max( 60, (int) ( $j['expires_in'] ?? 3600 ) - 120 ) );
	return $j['access_token'];
}

/**
 * GET a resource. $path is relative to the service root ("Property", "$metadata") or a full
 * @odata.nextLink. $query is an array of OData options. Returns the decoded JSON (or the raw body
 * for $metadata), or a WP_Error. Retries once after a refused token or a rate limit.
 */
function ot_mls_get( $path, $query = array(), $raw = false, $retry = true ) {
	$root = rtrim( (string) ot_mls_opt( 'base_url' ), '/' );
	if ( ! $root && ! str_starts_with( $path, 'http' ) ) {
		return new WP_Error( 'ot_mls_url', 'The service root URL is not set.' );
	}
	$url = str_starts_with( $path, 'http' ) ? $path : $root . '/' . ltrim( $path, '/' );
	if ( $query ) {
		// OData wants %20, not +, and literal $ in option names.
		$url .= ( str_contains( $url, '?' ) ? '&' : '?' ) . implode( '&', array_map(
			fn( $k, $v ) => $k . '=' . rawurlencode( (string) $v ),
			array_keys( $query ),
			$query
		) );
	}
	// Only ever send the token to the configured host.
	if ( wp_parse_url( $url, PHP_URL_HOST ) !== wp_parse_url( $root ?: $url, PHP_URL_HOST ) ) {
		return new WP_Error( 'ot_mls_host', 'Refused a link to another host: ' . esc_url_raw( $url ) );
	}
	$token = ot_mls_token();
	if ( is_wp_error( $token ) ) {
		return $token;
	}
	$res = wp_remote_get( $url, array(
		'timeout' => 45,
		'headers' => array(
			'Authorization' => 'Bearer ' . $token,
			'Accept'        => $raw ? 'application/xml' : 'application/json',
		),
	) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 401 === $code && $retry && 'oauth' === ot_mls_opt( 'auth' ) ) {
		delete_transient( 'ot_mls_oauth' );
		return ot_mls_get( $url, array(), $raw, false );
	}
	if ( ( 429 === $code || 503 === $code ) && $retry ) {
		$wait = min( 10, max( 1, (int) wp_remote_retrieve_header( $res, 'retry-after' ) ) );
		sleep( $wait );
		return ot_mls_get( $url, array(), $raw, false );
	}
	if ( $code < 200 || $code >= 300 ) {
		$msg = wp_remote_retrieve_body( $res );
		$j   = json_decode( $msg, true );
		$msg = $j['error']['message'] ?? substr( wp_strip_all_tags( $msg ), 0, 300 );
		return new WP_Error( 'ot_mls_http', 'MLS PIN answered HTTP ' . $code . ( $msg ? ': ' . $msg : '' ), array( 'status' => $code ) );
	}
	$body = wp_remote_retrieve_body( $res );
	if ( $raw ) {
		return $body;
	}
	$j = json_decode( $body, true );
	return is_array( $j ) ? $j : new WP_Error( 'ot_mls_json', 'The answer was not JSON.' );
}

/** Field names the server offers for an entity type, from $metadata (cached a day). */
function ot_mls_metadata_fields( $entity = 'Property', $force = false ) {
	$key    = 'ot_mls_meta_' . strtolower( $entity );
	$cached = get_transient( $key );
	if ( is_array( $cached ) && ! $force ) {
		return $cached;
	}
	$xml = ot_mls_get( '$metadata', array(), true );
	if ( is_wp_error( $xml ) ) {
		return $xml;
	}
	$fields = ot_mls_parse_metadata( $xml, $entity );
	if ( ! $fields ) {
		return new WP_Error( 'ot_mls_meta', 'The server\'s $metadata has no ' . $entity . ' entity type.' );
	}
	set_transient( $key, $fields, DAY_IN_SECONDS );
	return $fields;
}

/** Property names of one EntityType in an OData CSDL document. */
function ot_mls_parse_metadata( $xml, $entity ) {
	$prev = libxml_use_internal_errors( true );
	$doc  = simplexml_load_string( (string) $xml, 'SimpleXMLElement', LIBXML_NONET );
	libxml_use_internal_errors( $prev );
	if ( ! $doc ) {
		return array();
	}
	$out = array();
	foreach ( $doc->xpath( '//*[local-name()="EntityType"][@Name="' . preg_replace( '/[^A-Za-z]/', '', $entity ) . '"]/*[local-name()="Property"]' ) as $p ) {
		$out[] = (string) $p['Name'];
	}
	return $out;
}

/** The $select list: our allow list, minus fields the server does not have (when known). */
function ot_mls_select() {
	$offered = ot_mls_metadata_fields();
	$fields  = ot_mls_fields();
	if ( is_array( $offered ) && $offered ) {
		$fields = array_values( array_intersect( $fields, $offered ) );
	}
	return implode( ',', $fields );
}

/** An OData datetime literal (UTC). */
function ot_mls_odata_time( $mysql ) {
	return gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $mysql . ' UTC' ) );
}
