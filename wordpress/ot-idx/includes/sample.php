<?php
/**
 * Sample data, for building and testing before MLS PIN access arrives.
 *
 * The records are RESO-shaped, so they go through exactly the same code as the real feed
 * (ot_mls_save_record). They are obviously not real: every street is an "Example" street, the
 * office is "Sample Realty (test data)", there are no photos, and every page that shows them
 * carries a "Sample data" banner. Sample listings are only ever shown to administrators, are never
 * in the sitemap and are marked noindex. Switching the feed to live deletes them.
 */

defined( 'ABSPATH' ) || exit;

/** RESO-shaped sample records. Towns are the site's own guides, so town links can be tested. */
function ot_mls_sample_records( $n = 60 ) {
	mt_srand( 20261220 );
	$towns = array_map( fn( $c ) => $c['title'], function_exists( 'ot_towns' ) ? array_values( ot_towns() ) : array() );
	if ( ! $towns ) {
		$towns = array( 'Worcester', 'Shrewsbury', 'Grafton', 'Westborough', 'Holden', 'Auburn' );
	}
	$streets = array( 'Example Street', 'Example Avenue', 'Sample Road', 'Test Lane', 'Placeholder Drive', 'Demo Court' );
	$types   = array(
		array( 'Residential', 'SingleFamilyResidence', 'Colonial' ),
		array( 'Residential', 'SingleFamilyResidence', 'Cape' ),
		array( 'Residential', 'Condominium', 'Garden' ),
		array( 'ResidentialIncome', 'Triplex', '3 Family' ),
		array( 'Residential', 'SingleFamilyResidence', 'Ranch' ),
		array( 'Land', 'UnimprovedLand', '' ),
	);
	$statuses = array( 'Active', 'Active', 'Active', 'ActiveUnderContract', 'Pending', 'Closed' );
	$out      = array();
	for ( $i = 1; $i <= $n; $i++ ) {
		$t      = $types[ mt_rand( 0, count( $types ) - 1 ) ];
		$status = $statuses[ mt_rand( 0, count( $statuses ) - 1 ) ];
		$land   = 'Land' === $t[0];
		$beds   = $land ? null : ( 'Triplex' === $t[1] ? mt_rand( 6, 9 ) : mt_rand( 1, 5 ) );
		$price  = ( 'Triplex' === $t[1] ? mt_rand( 60, 95 ) : ( $land ? mt_rand( 8, 30 ) : mt_rand( 28, 110 ) ) ) * 10000;
		$mod    = gmdate( 'Y-m-d\TH:i:s\Z', time() - mt_rand( 600, 40 * DAY_IN_SECONDS ) );
		$out[]  = array(
			'ListingKey'                     => 'SAMPLE-' . str_pad( (string) $i, 4, '0', STR_PAD_LEFT ),
			'ListingId'                      => 'S' . ( 90000000 + $i ),
			'StandardStatus'                 => $status,
			'MlsStatus'                      => $status,
			'PropertyType'                   => $t[0],
			'PropertySubType'                => $t[1],
			'StreetNumber'                   => (string) mt_rand( 1, 400 ),
			'StreetName'                     => $streets[ mt_rand( 0, count( $streets ) - 1 ) ],
			'UnitNumber'                     => 'Condominium' === $t[1] ? (string) mt_rand( 1, 24 ) : null,
			'City'                           => $towns[ mt_rand( 0, count( $towns ) - 1 ) ],
			'StateOrProvince'                => 'MA',
			'PostalCode'                     => '00000',
			'ListPrice'                      => $price,
			'ClosePrice'                     => 'Closed' === $status ? $price - mt_rand( 0, 3 ) * 5000 : null,
			'CloseDate'                      => 'Closed' === $status ? gmdate( 'Y-m-d', time() - mt_rand( 5, 150 ) * DAY_IN_SECONDS ) : null,
			'ListOfficeName'                 => 'Sample Realty (test data)',
			'ListOfficeMlsId'                => 'SAMPLE-OFFICE',
			'ListAgentFullName'              => 'Test Agent ' . chr( 64 + ( $i % 6 ) + 1 ),
			'ListAgentMlsId'                 => 'SAMPLE-AGENT-' . ( ( $i % 6 ) + 1 ),
			'IDXParticipationYN'             => 0 !== $i % 17, // a few opted out, to test the filter
			'InternetEntireListingDisplayYN' => true,
			'InternetAddressDisplayYN'       => 0 !== $i % 11, // a few withhold the address
			'BedroomsTotal'                  => $beds,
			'BathroomsFull'                  => $land ? null : max( 1, (int) floor( ( $beds ?? 1 ) / 2 ) ),
			'BathroomsHalf'                  => $land ? null : mt_rand( 0, 1 ),
			'LivingArea'                     => $land ? null : mt_rand( 7, 32 ) * 100,
			'LotSizeAcres'                   => mt_rand( 5, 200 ) / 100,
			'YearBuilt'                      => $land ? null : mt_rand( 1880, 2024 ),
			'ArchitecturalStyle'             => $t[2] ? array( $t[2] ) : array(),
			'Heating'                        => $land ? array() : array( 'Forced Air', 'Natural Gas' ),
			'PublicRemarks'                  => 'Sample listing for testing the site. This is not a real home and is not for sale.',
			'ModificationTimestamp'          => $mod,
			'PhotosCount'                    => 0,
		);
	}
	return $out;
}

/** Replace all sample rows with fresh ones. Returns [ saved, removed ]. */
function ot_mls_load_sample() {
	ot_mls_purge( 'sample' );
	$saved = 0;
	$removed = 0;
	foreach ( ot_mls_sample_records() as $r ) {
		$res = ot_mls_save_record( $r, 'sample', array() );
		$saved   += 'saved' === $res ? 1 : 0;
		$removed += 'saved' === $res ? 0 : 1;
	}
	return array( $saved, $removed );
}
