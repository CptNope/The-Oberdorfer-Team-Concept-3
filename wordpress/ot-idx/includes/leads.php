<?php
/**
 * Listing inquiries become leads in Oberdorfer Leads.
 *
 * The form on a listing page carries data-lead-type="idx:<MLS number>". Oberdorfer Leads asks us
 * (filter ot_leads_parse_context) what that means: a showing request, in the listing's town. After
 * the lead is saved we add an event with the MLS number, address and page, so the agent sees
 * which home it was about. Only a reference is stored, never a copy of the listing (the listing
 * data stays in its licensed layer: docs/idx-options.md).
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'ot_leads_parse_context', function ( $parsed, $kind, $detail ) {
	if ( 'idx' !== $kind ) {
		return $parsed;
	}
	$row   = ot_mls_get_listing( (string) $detail, false );
	$towns = $row && $row['town_slug'] ? array( $row['town_slug'] ) : array();
	return array( 'showing', 'MLS ' . $detail, $towns, 0, '' );
}, 10, 3 );

add_action( 'ot_lead_captured', function ( $lead_id, $form ) {
	if ( ! str_starts_with( (string) ( $form['context'] ?? '' ), 'idx:' ) || ! function_exists( 'ot_lead_event' ) ) {
		return;
	}
	$mls = substr( (string) $form['context'], 4 );
	$row = ot_mls_get_listing( $mls, false );
	ot_lead_event( $lead_id, 'idx_listing', array(
		'mls'     => $mls,
		'address' => $row ? ( $row['show_address'] ? $row['address'] . ', ' : '' ) . $row['city'] . ', MA' : '',
		'price'   => $row ? (int) $row['price'] : 0,
		'office'  => $row ? $row['office_name'] : '',
		'url'     => $row ? $row['url'] : '',
	), 'site' );
}, 10, 2 );
