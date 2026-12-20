<?php
/**
 * What we ask MLS PIN for, and how a RESO record becomes a row.
 *
 * Field names are RESO Data Dictionary names (MLS PIN serves Data Dictionary 1.7 over a Web API
 * Core 2.0.0 server). The client sends $select with this allow list only, so anything not on it,
 * including every field MLS PIN prohibits on IDX sites (Rules and Regulations, Attachment C), is
 * never requested or stored. ot_mls_denied_fields() lists the prohibited ones we know the RESO name
 * of, and a test checks the two lists never overlap. Fields the server does not offer are dropped
 * from $select after reading its $metadata (client.php).
 */

defined( 'ABSPATH' ) || exit;

/** The allow list. Mandatory IDX fields (Attachment C) are marked in the comments. */
function ot_mls_fields() {
	return array(
		// Identity and status: Listing Number, Status and Property Type are mandatory on IDX.
		'ListingKey', 'ListingId', 'StandardStatus', 'MlsStatus', 'PropertyType', 'PropertySubType',
		// Address: Street #, Street Name, Unit #, Town and State are mandatory.
		'StreetNumber', 'StreetDirPrefix', 'StreetName', 'StreetSuffix', 'StreetDirSuffix', 'UnitNumber',
		'City', 'StateOrProvince', 'PostalCode', 'CountyOrParish', 'Latitude', 'Longitude',
		// Price: List Price is mandatory.
		'ListPrice', 'ClosePrice', 'CloseDate',
		// Listing Office and Listing Agent are mandatory.
		'ListOfficeName', 'ListOfficeMlsId', 'ListAgentFullName', 'ListAgentMlsId',
		// Display permissions (seller and broker opt-outs).
		'IDXParticipationYN', 'InternetEntireListingDisplayYN', 'InternetAddressDisplayYN',
		// The home.
		'BedroomsTotal', 'BathroomsTotalInteger', 'BathroomsFull', 'BathroomsHalf', 'LivingArea',
		'LotSizeAcres', 'LotSizeSquareFeet', 'YearBuilt', 'StoriesTotal', 'ArchitecturalStyle',
		'GarageSpaces', 'ParkingTotal', 'Heating', 'Cooling', 'Basement', 'FireplacesTotal',
		'WaterSource', 'Sewer', 'AssociationFee', 'AssociationFeeFrequency', 'TaxAnnualAmount',
		'TaxYear', 'PublicRemarks', 'VirtualTourURLUnbranded',
		// Bookkeeping.
		'ModificationTimestamp', 'PhotosChangeTimestamp', 'PhotosCount',
	);
}

/**
 * Fields MLS PIN prohibits on IDX displays (Attachment C), by their RESO names where one exists:
 * Expiration Date, Firm Remarks, List Date Received, Showing (sub-agent, buyer agent, facilitator,
 * rental), Special Showing Instructions, Type of Listing Agreement. "Entry Only" and "Public Record"
 * are MLS PIN local fields with no standard name; they are not on the allow list either.
 */
function ot_mls_denied_fields() {
	return array( 'ExpirationDate', 'PrivateRemarks', 'PrivateOfficeRemarks', 'ListingContractDate', 'ShowingInstructions', 'ShowingContactName', 'ShowingContactPhone', 'ShowingContactType', 'ShowingRequirements', 'ListingAgreement', 'ListingTerms', 'BuyerAgencyCompensation', 'SubAgencyCompensation' );
}

/** RESO StandardStatus => our status. Anything else is removed from the site. */
const OT_MLS_STATUS = array(
	'Active'              => 'active',
	'ActiveUnderContract' => 'uag',
	'Pending'             => 'uag',
	'Closed'              => 'sold',
);

/** Our status => [label, badge class]. MLS PIN's own words: active, under agreement, sold. */
const OT_MLS_STATUS_LABEL = array(
	'active' => array( 'For sale', 'badge--source' ),
	'uag'    => array( 'Under agreement', 'badge--demo' ),
	'sold'   => array( 'Sold', 'badge--verify' ),
);

/** Home types visitors filter by: key => [label, test on PropertyType / PropertySubType]. */
const OT_MLS_KINDS = array(
	'single' => 'Single-family',
	'condo'  => 'Condominium',
	'multi'  => 'Multi-family',
	'land'   => 'Land',
	'rental' => 'Rental',
	'other'  => 'Other',
);

function ot_mls_kind( $type, $sub ) {
	$type = (string) $type;
	$sub  = (string) $sub;
	if ( 'ResidentialLease' === $type ) {
		return 'rental';
	}
	if ( 'ResidentialIncome' === $type || in_array( $sub, array( 'Duplex', 'Triplex', 'Quadruplex', 'MultiFamily' ), true ) ) {
		return 'multi';
	}
	if ( 'Land' === $type || in_array( $sub, array( 'UnimprovedLand' ), true ) ) {
		return 'land';
	}
	if ( in_array( $sub, array( 'Condominium', 'Townhouse', 'StockCooperative' ), true ) ) {
		return 'condo';
	}
	if ( 'Residential' === $type ) {
		return 'single';
	}
	return 'other';
}

/** "12 Elm St, Unit 3" from the address parts. */
function ot_mls_address( $r ) {
	$street = trim( preg_replace( '/\s+/', ' ', implode( ' ', array_filter( array(
		$r['StreetNumber'] ?? '', $r['StreetDirPrefix'] ?? '', $r['StreetName'] ?? '', $r['StreetSuffix'] ?? '', $r['StreetDirSuffix'] ?? '',
	), 'strlen' ) ) ) );
	$unit = trim( (string) ( $r['UnitNumber'] ?? '' ) );
	return $street . ( '' !== $unit ? ', Unit ' . $unit : '' );
}

/** City name => community guide slug, for the guides on this site. */
function ot_mls_town_map() {
	static $map = null;
	if ( null !== $map ) {
		return $map;
	}
	$map = array();
	if ( function_exists( 'ot_towns' ) ) {
		foreach ( ot_towns() as $c ) {
			$map[ strtolower( $c['title'] ) ] = $c['slug'];
		}
	}
	return $map;
}

function ot_mls_town_slug( $city ) {
	return ot_mls_town_map()[ strtolower( trim( (string) $city ) ) ] ?? '';
}

/**
 * Is this record allowed on the site at all? False for a broker opt-out (IDXParticipationYN),
 * a seller who withheld the whole listing from the internet, a status MLS PIN does not allow on
 * IDX, a sold listing older than the window, or a status the team switched off.
 */
function ot_mls_allowed( $r ) {
	if ( false === ( $r['IDXParticipationYN'] ?? null ) || false === ( $r['InternetEntireListingDisplayYN'] ?? null ) ) {
		return false;
	}
	$status = OT_MLS_STATUS[ $r['StandardStatus'] ?? '' ] ?? '';
	if ( ! $status ) {
		return false;
	}
	$months = (int) ot_mls_opt( 'sold_months' );
	if ( 'sold' === $status ) {
		if ( $months < 1 ) {
			return false;
		}
		$closed = strtotime( (string) ( $r['CloseDate'] ?? '' ) );
		if ( ! $closed || $closed < strtotime( '-' . $months . ' months' ) ) {
			return false;
		}
	} elseif ( ! in_array( $status, (array) ot_mls_opt( 'statuses' ), true ) ) {
		return false;
	}
	if ( ot_mls_opt( 'towns_only' ) && ! ot_mls_town_slug( $r['City'] ?? '' ) ) {
		return false;
	}
	return true;
}

/** A RESO record (already allowed) as a table row. */
function ot_mls_row( $r, $source = 'live' ) {
	$num  = fn( $k ) => isset( $r[ $k ] ) && is_numeric( $r[ $k ] ) ? $r[ $k ] : 0;
	$ts   = fn( $k ) => ! empty( $r[ $k ] ) ? gmdate( 'Y-m-d H:i:s', strtotime( (string) $r[ $k ] ) ) : null;
	$data = array_intersect_key( $r, array_flip( ot_mls_fields() ) );
	// "2.5 baths" when full and half baths are given, else the integer total.
	$baths = ( $num( 'BathroomsFull' ) || $num( 'BathroomsHalf' ) )
		? $num( 'BathroomsFull' ) + 0.5 * $num( 'BathroomsHalf' )
		: $num( 'BathroomsTotalInteger' );
	return array(
		'listing_key'       => substr( (string) $r['ListingKey'], 0, 64 ),
		'source'            => $source,
		'listing_id'        => substr( (string) ( $r['ListingId'] ?? '' ), 0, 32 ),
		'status'            => OT_MLS_STATUS[ $r['StandardStatus'] ] ?? '',
		'property_type'     => substr( (string) ( $r['PropertyType'] ?? '' ), 0, 60 ),
		'property_sub_type' => substr( (string) ( $r['PropertySubType'] ?? '' ), 0, 60 ),
		'kind'              => ot_mls_kind( $r['PropertyType'] ?? '', $r['PropertySubType'] ?? '' ),
		'list_price'        => (int) round( (float) $num( 'ListPrice' ) ),
		'close_price'       => (int) round( (float) $num( 'ClosePrice' ) ),
		'close_date'        => ! empty( $r['CloseDate'] ) ? substr( (string) $r['CloseDate'], 0, 10 ) : null,
		'beds'              => (int) $num( 'BedroomsTotal' ),
		'baths'             => (float) $baths,
		'living_area'       => (int) round( (float) $num( 'LivingArea' ) ),
		'year_built'        => (int) $num( 'YearBuilt' ),
		'address'           => substr( ot_mls_address( $r ), 0, 190 ),
		'show_address'      => false === ( $r['InternetAddressDisplayYN'] ?? null ) ? 0 : 1,
		'city'              => substr( (string) ( $r['City'] ?? '' ), 0, 80 ),
		'town_slug'         => ot_mls_town_slug( $r['City'] ?? '' ),
		'postal_code'       => substr( (string) ( $r['PostalCode'] ?? '' ), 0, 10 ),
		'lat'               => is_numeric( $r['Latitude'] ?? null ) ? (float) $r['Latitude'] : null,
		'lng'               => is_numeric( $r['Longitude'] ?? null ) ? (float) $r['Longitude'] : null,
		'office_name'       => substr( (string) ( $r['ListOfficeName'] ?? '' ), 0, 190 ),
		'office_mls_id'     => substr( (string) ( $r['ListOfficeMlsId'] ?? '' ), 0, 32 ),
		'agent_name'        => substr( (string) ( $r['ListAgentFullName'] ?? '' ), 0, 190 ),
		'agent_mls_id'      => substr( (string) ( $r['ListAgentMlsId'] ?? '' ), 0, 32 ),
		'photos_count'      => (int) $num( 'PhotosCount' ),
		'photos_ts'         => $ts( 'PhotosChangeTimestamp' ),
		'modified_ts'       => $ts( 'ModificationTimestamp' ),
		'synced_at'         => ot_mls_now(),
		'data'              => wp_json_encode( $data ),
	);
}
