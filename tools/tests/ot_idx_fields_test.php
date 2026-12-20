<?php
/**
 * Checks for ot-idx's record rules, without WordPress: php tools/tests/ot_idx_fields_test.php
 * (exits 1 on a failure). The full plugin was also tested on a local WordPress against a mock
 * RESO server; see wordpress/ot-idx/readme.txt.
 */

define( 'ABSPATH', __DIR__ );
$GLOBALS['opts'] = array( 'sold_months' => 0, 'statuses' => array( 'active', 'uag' ), 'towns_only' => 0 );
function ot_mls_opt( $k ) { return $GLOBALS['opts'][ $k ] ?? null; }
function ot_mls_now() { return '2026-12-20 12:00:00'; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function ot_towns() { return array( array( 'title' => 'Worcester', 'slug' => 'worcester' ) ); }
require dirname( __DIR__, 2 ) . '/wordpress/ot-idx/includes/fields.php';

$fail = 0;
function check( $ok, $what ) {
	global $fail;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	$fail += $ok ? 0 : 1;
}

check( ! array_intersect( ot_mls_fields(), ot_mls_denied_fields() ), 'no prohibited field is on the allow list' );
foreach ( array( 'ListingId', 'StandardStatus', 'PropertyType', 'StreetNumber', 'StreetName', 'UnitNumber', 'City', 'StateOrProvince', 'ListPrice', 'ListOfficeName', 'ListAgentFullName' ) as $f ) {
	check( in_array( $f, ot_mls_fields(), true ), "mandatory IDX field requested: $f" );
}

$base = array( 'ListingKey' => 'K1', 'ListingId' => '7300', 'StandardStatus' => 'Active', 'City' => 'Worcester', 'PropertyType' => 'Residential', 'PropertySubType' => 'SingleFamilyResidence' );
check( ot_mls_allowed( $base ), 'active listing allowed' );
check( ! ot_mls_allowed( array( 'IDXParticipationYN' => false ) + $base ), 'broker opt-out (IDXParticipationYN false) excluded' );
check( ! ot_mls_allowed( array( 'InternetEntireListingDisplayYN' => false ) + $base ), 'seller internet opt-out excluded' );
check( ! ot_mls_allowed( array( 'StandardStatus' => 'Expired' ) + $base ), 'expired excluded' );
check( ! ot_mls_allowed( array( 'StandardStatus' => 'ComingSoon' ) + $base ), 'coming soon excluded (not allowed on IDX)' );
check( ot_mls_allowed( array( 'StandardStatus' => 'Pending' ) + $base ), 'pending shown as under agreement' );
check( ! ot_mls_allowed( array( 'StandardStatus' => 'Closed', 'CloseDate' => date( 'Y-m-d' ) ) + $base ), 'sold hidden when the window is 0' );
$GLOBALS['opts']['sold_months'] = 6;
check( ot_mls_allowed( array( 'StandardStatus' => 'Closed', 'CloseDate' => date( 'Y-m-d', strtotime( '-1 month' ) ) ) + $base ), 'recent sale shown with a 6-month window' );
check( ! ot_mls_allowed( array( 'StandardStatus' => 'Closed', 'CloseDate' => date( 'Y-m-d', strtotime( '-8 months' ) ) ) + $base ), 'old sale hidden' );
$GLOBALS['opts']['towns_only'] = 1;
check( ! ot_mls_allowed( array( 'City' => 'Springfield' ) + $base ), 'towns-only setting drops towns without a guide' );

$row = ot_mls_row( $base + array( 'StreetNumber' => '12', 'StreetName' => 'Elm', 'StreetSuffix' => 'St', 'UnitNumber' => '3', 'BathroomsFull' => 2, 'BathroomsHalf' => 1, 'InternetAddressDisplayYN' => false, 'PrivateRemarks' => 'secret' ) );
check( '12 Elm St, Unit 3' === $row['address'], 'address built from parts' );
check( 0 === $row['show_address'], 'seller address opt-out recorded' );
check( 2.5 === (float) $row['baths'], 'full plus half baths' );
check( 'worcester' === $row['town_slug'], 'city matched to its guide' );
check( ! str_contains( $row['data'], 'secret' ), 'fields off the allow list are not stored' );
check( 'condo' === ot_mls_kind( 'Residential', 'Condominium' ) && 'multi' === ot_mls_kind( 'ResidentialIncome', 'Triplex' ) && 'rental' === ot_mls_kind( 'ResidentialLease', '' ), 'home types' );

exit( $fail ? 1 : 0 );
