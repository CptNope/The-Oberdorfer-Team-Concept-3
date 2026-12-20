<?php
/**
 * Search and listing pages, built from the design system's components (search-bar, listing-card,
 * listing-grid, facts, spec-table, gallery, panel, pagination, alert) so they look like the rest
 * of the site. Every screen that shows listing data ends with ot_mls_compliance(): MLS PIN's
 * notice, when the data was last updated, and the firm's name, address, phone and market area.
 *
 * Listing data is shown as MLS PIN supplies it (Rules 10.3: an IDX display may not modify it):
 * escaped for HTML, never reworded.
 */

defined( 'ABSPATH' ) || exit;

/* --------------------------------------------------------------------- shared pieces */

function ot_mls_badge( $row ) {
	$s = OT_MLS_STATUS_LABEL[ $row['status'] ] ?? array( 'Listed', 'badge--source' );
	return '<span class="badge ' . $s[1] . '">' . esc_html( $s[0] ) . '</span>';
}

function ot_mls_price_html( $row ) {
	if ( ! $row['price'] ) {
		return '';
	}
	return 'sold' === $row['status'] && $row['close_price']
		? '<span class="label label--quiet">Sold for</span> ' . ot_money( $row['close_price'] )
		: ot_money( $row['list_price'] );
}

function ot_mls_specs( $row ) {
	$out = '';
	if ( $row['beds'] ) {
		$out .= '<span><b>' . (int) $row['beds'] . '</b> beds</span>';
	}
	if ( (float) $row['baths'] ) {
		$out .= '<span><b>' . esc_html( rtrim( rtrim( number_format( (float) $row['baths'], 1 ), '0' ), '.' ) ) . '</b> baths</span>';
	}
	if ( $row['living_area'] ) {
		$out .= '<span><b>' . ot_num( $row['living_area'] ) . '</b> sq ft</span>';
	}
	if ( ! $out ) {
		$out = '<span>' . esc_html( OT_MLS_KINDS[ $row['kind'] ] ?? '' ) . '</span>';
	}
	return $out;
}

/** "Listing courtesy of Office, Agent" (Listing Office and Listing Agent are mandatory on IDX). */
function ot_mls_courtesy( $row ) {
	$who = trim( $row['office_name'] . ( $row['agent_name'] ? ', ' . $row['agent_name'] : '' ), ', ' );
	return $who ? 'Listing courtesy of ' . esc_html( $who ) : '';
}

function ot_mls_card( $row ) {
	$alt   = $row['show_address'] ? 'Photo of ' . $row['address'] . ', ' . $row['city'] : 'Photo of a home in ' . $row['city'];
	$media = $row['photo_url']
		? '<img src="' . esc_url( $row['photo_url'] ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" decoding="async" referrerpolicy="no-referrer">'
		: '<div class="demo-illu" style="position:absolute;inset:0">' . ot_art( 'colonial', 'Photo to come' ) . '</div>';
	return '<article class="listing-card">
  <div class="listing-card__media">' . $media . ot_mls_badge( $row ) . '</div>
  <p class="listing-card__price tabular">' . ot_mls_price_html( $row ) . '</p>
  <h3 class="listing-card__address"><a href="' . esc_url( $row['url'] ) . '" style="text-decoration:none;color:inherit">' . esc_html( $row['label'] ) . ' · ' . esc_html( $row['city'] ) . ', MA</a></h3>
  <p class="listing-card__specs">' . ot_mls_specs( $row ) . '</p>
  <p class="listing-card__courtesy">' . ot_mls_courtesy( $row ) . ' · MLS ' . esc_html( $row['listing_id'] ) . '</p>
</article>';
}

/** Banners for administrators: sample data, or a preview the public cannot see yet. */
function ot_mls_banner() {
	if ( ! ot_mls_preview() ) {
		return '';
	}
	if ( 'sample' === ot_mls_source() ) {
		$t = '<strong>Sample data: not real listings.</strong> Only administrators can see this page. The homes, addresses and offices are made up for testing. Switch the feed to live in Settings &gt; MLS PIN feed once MLS PIN grants access.';
	} else {
		$t = '<strong>Preview: the public cannot see listings yet.</strong> Still to do before launch: ' . esc_html( implode( ' ', ot_mls_gate() ) );
	}
	return '<div class="alert alert--warning" role="status" style="margin-bottom:var(--space-6)"><div></div><p>' . $t . '</p><a class="body-s" href="' . esc_url( admin_url( 'options-general.php?page=ot-mls' ) ) . '">Settings</a></div>';
}

/**
 * The block every listing screen ends with: MLS PIN's notice (word for word, from the settings),
 * when the data was last updated, and the firm's name, address, phone and market area
 * (MLS PIN Rules 10.3(c): disclaimer on each screen; firm name, office address, phone and the
 * cities and towns of the market area displayed prominently).
 */
function ot_mls_compliance( $updated = '' ) {
	$o      = ot_mls_opts();
	$notice = trim( (string) $o['disclaimer'] );
	$last   = $updated ?: (string) get_option( 'ot_mls_last_ok', '' );
	$when   = $last ? wp_date( 'F j, Y \a\t g:i a', strtotime( $last . ' UTC' ) ) : '';
	$towns  = function_exists( 'ot_towns' ) ? ot_towns() : array();
	$area   = $towns
		? implode( ', ', array_map( fn( $c ) => '<a href="' . esc_url( $c['url'] ) . '">' . esc_html( $c['title'] ) . '</a>', $towns ) )
		: 'Massachusetts';
	$team   = defined( 'OBERDORFER_STREET' ) ? OBERDORFER_STREET . ', Worcester, MA 01603' : '652 Park Ave, Unit B, Worcester, MA 01603';
	$phone  = defined( 'OT_PHONE' ) ? OT_PHONE : '978-257-4938';
	$firm   = '<strong>' . esc_html( $o['firm_name'] ) . '</strong>, ' . esc_html( $o['firm_address'] ) . ( $o['firm_phone'] ? ', ' . esc_html( $o['firm_phone'] ) : '' ) . '.';
	$out    = '<aside class="idx-notice stack ot-stack-3" aria-label="About this listing information">';
	$out   .= '<p class="body-s">' . ( $notice ? nl2br( esc_html( $notice ) ) : '<span class="badge badge--verify">MLS PIN disclaimer to be entered</span>' ) . '</p>';
	if ( $when ) {
		$out .= '<p class="body-s">Listing information last updated ' . esc_html( $when ) . '.</p>';
	}
	$out .= '<p class="body-s">Brokerage: ' . $firm . ' The Oberdorfer Team: ' . esc_html( $team ) . ', <a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a>.</p>';
	$out .= '<p class="body-s">Market area: ' . $area . '.</p>';
	$out .= '<p class="body-s">How we use what you send us: <a href="' . esc_url( home_url( '/privacy/' ) ) . '">privacy policy</a>.</p>';
	return $out . '</aside>';
}

/* --------------------------------------------------------------------- search */

function ot_mls_options_html( $opts, $current ) {
	$h = '';
	foreach ( $opts as $v => $label ) {
		$h .= '<option value="' . esc_attr( $v ) . '"' . selected( (string) $current, (string) $v, false ) . '>' . esc_html( $label ) . '</option>';
	}
	return $h;
}

function ot_mls_search_form( $f ) {
	$prices = array( '' => 'Any' );
	foreach ( array( 200000, 300000, 400000, 500000, 600000, 700000, 800000, 1000000, 1500000, 2000000 ) as $p ) {
		$prices[ $p ] = ot_money( $p );
	}
	$towns = array( '' => 'All towns' );
	if ( function_exists( 'ot_towns' ) ) {
		foreach ( ot_towns() as $c ) {
			$towns[ $c['slug'] ] = $c['title'];
		}
	}
	$kinds  = array( '' => 'Any type' ) + OT_MLS_KINDS;
	$beds   = array( '' => 'Any', 1 => '1+', 2 => '2+', 3 => '3+', 4 => '4+', 5 => '5+' );
	$status = array( '' => 'For sale and under agreement', 'active' => 'For sale', 'uag' => 'Under agreement' );
	if ( (int) ot_mls_opt( 'sold_months' ) > 0 ) {
		$status['sold'] = 'Recently sold';
	}
	$sort = array( 'new' => 'Newest changes', 'price_asc' => 'Price, low to high', 'price_desc' => 'Price, high to low' );
	$more = $f['town'] || $f['min'] || $f['baths'] || $f['status'] || 'new' !== $f['sort'];
	return '<form class="stack ot-stack-4" role="search" action="' . esc_url( ot_mls_search_url() ) . '" method="get" aria-label="Search homes">
<div class="search-bar">
  <div class="field"><label class="field__label" for="idx-q">Town, ZIP or MLS number</label><input class="input" id="idx-q" name="q" value="' . esc_attr( $f['q'] ) . '" placeholder="For example, Worcester"></div>
  <div class="field"><label class="field__label" for="idx-kind">Home type</label><select class="select" id="idx-kind" name="kind">' . ot_mls_options_html( $kinds, $f['kind'] ) . '</select></div>
  <div class="field"><label class="field__label" for="idx-max">Max price</label><select class="select" id="idx-max" name="max">' . ot_mls_options_html( $prices, $f['max'] ?: '' ) . '</select></div>
  <div class="field"><label class="field__label" for="idx-beds">Beds</label><select class="select" id="idx-beds" name="beds">' . ot_mls_options_html( $beds, $f['beds'] ?: '' ) . '</select></div>
  <button class="btn" type="submit">Search</button>
</div>
<details class="idx-more"' . ( $more ? ' open' : '' ) . '><summary class="label">More filters</summary>
<div class="form__row" style="margin-top:var(--space-4)">
  <div class="field"><label class="field__label" for="idx-town">Town with a guide</label><select class="select" id="idx-town" name="town">' . ot_mls_options_html( $towns, $f['town'] ) . '</select></div>
  <div class="field"><label class="field__label" for="idx-min">Min price</label><select class="select" id="idx-min" name="min">' . ot_mls_options_html( $prices, $f['min'] ?: '' ) . '</select></div>
  <div class="field"><label class="field__label" for="idx-baths">Baths</label><select class="select" id="idx-baths" name="baths">' . ot_mls_options_html( array( '' => 'Any', 1 => '1+', 2 => '2+', 3 => '3+' ), $f['baths'] ?: '' ) . '</select></div>
  <div class="field"><label class="field__label" for="idx-status">Status</label><select class="select" id="idx-status" name="status">' . ot_mls_options_html( $status, $f['status'] ) . '</select></div>
  <div class="field"><label class="field__label" for="idx-sort">Sort</label><select class="select" id="idx-sort" name="sort">' . ot_mls_options_html( $sort, $f['sort'] ) . '</select></div>
</div></details>
</form>';
}

function ot_mls_pagination( $res, $f ) {
	if ( $res['pages'] < 2 ) {
		return '';
	}
	$link = function ( $p ) use ( $f ) {
		$args = array_filter( array_diff_key( $f, array( 'page' => 1 ) ), fn( $v ) => '' !== $v && 0 !== $v && 'new' !== $v );
		if ( $p > 1 ) {
			$args['pg'] = $p;
		}
		return ot_mls_search_url( $args );
	};
	$cur   = $res['page'];
	$items = '';
	$items .= $cur > 1
		? '<li><a class="pagination__step" href="' . esc_url( $link( $cur - 1 ) ) . '" rel="prev">Previous</a></li>'
		: '<li><span class="pagination__step" aria-disabled="true">Previous</span></li>';
	foreach ( array_unique( array( 1, max( 1, $cur - 1 ), $cur, min( $res['pages'], $cur + 1 ), $res['pages'] ) ) as $i => $p ) {
		$items .= $p === $cur
			? '<li><span aria-current="page">' . $p . '</span></li>'
			: '<li><a href="' . esc_url( $link( $p ) ) . '">' . $p . '</a></li>';
	}
	$items .= $cur < $res['pages']
		? '<li><a class="pagination__step" href="' . esc_url( $link( $cur + 1 ) ) . '" rel="next">Next</a></li>'
		: '<li><span class="pagination__step" aria-disabled="true">Next</span></li>';
	return '<nav class="pagination" aria-label="Search results pages"><ol>' . $items . '</ol></nav>';
}

/** The search screen's body: form, count, results, pages, notice. */
function ot_mls_render_search( $f, $per = 24, $form = true ) {
	$res   = ot_mls_search( $f, $per );
	$count = $res['total']
		? sprintf( '%s %s', ot_num( $res['total'] ), 1 === $res['total'] ? 'home' : 'homes' )
		: 'No homes match these filters. Try a wider price range or another town.';
	$grid  = $res['rows'] ? '<div class="listing-grid">' . implode( '', array_map( 'ot_mls_card', $res['rows'] ) ) . '</div>' : '';
	return '<div class="stack ot-stack-6">' . ot_mls_banner()
		. ( $form ? ot_mls_search_form( $f ) : '' )
		. '<p class="label" role="status">' . esc_html( $count ) . '</p>'
		. $grid . ot_mls_pagination( $res, $f )
		. ( $res['total'] ? ot_mls_compliance() : '' ) . '</div>';
}

/* --------------------------------------------------------------------- one listing */

/** Facts from the allowed fields, as MLS PIN gives them (lists joined with commas). */
function ot_mls_detail_rows( $row ) {
	$d    = $row['data'];
	$join = fn( $k ) => is_array( $d[ $k ] ?? null ) ? implode( ', ', array_filter( $d[ $k ], 'is_scalar' ) ) : (string) ( $d[ $k ] ?? '' );
	$rows = array(
		'Status'      => OT_MLS_STATUS_LABEL[ $row['status'] ][0] ?? '',
		'Home type'   => OT_MLS_KINDS[ $row['kind'] ] ?? '',
		'Style'       => $join( 'ArchitecturalStyle' ),
		'Stories'     => $join( 'StoriesTotal' ),
		'Lot'         => ! empty( $d['LotSizeAcres'] ) ? rtrim( rtrim( number_format( (float) $d['LotSizeAcres'], 2 ), '0' ), '.' ) . ' acres' : '',
		'Garage'      => ! empty( $d['GarageSpaces'] ) ? $join( 'GarageSpaces' ) . ' spaces' : '',
		'Parking'     => ! empty( $d['ParkingTotal'] ) ? $join( 'ParkingTotal' ) . ' spaces' : '',
		'Heating'     => $join( 'Heating' ),
		'Cooling'     => $join( 'Cooling' ),
		'Basement'    => $join( 'Basement' ),
		'Fireplaces'  => $join( 'FireplacesTotal' ),
		'Water'       => $join( 'WaterSource' ),
		'Sewer'       => $join( 'Sewer' ),
		'Association fee' => ! empty( $d['AssociationFee'] ) ? ot_money( $d['AssociationFee'] ) . ( ! empty( $d['AssociationFeeFrequency'] ) ? ' (' . $join( 'AssociationFeeFrequency' ) . ')' : '' ) : '',
		'Property tax'    => ! empty( $d['TaxAnnualAmount'] ) ? ot_money( $d['TaxAnnualAmount'] ) . ( ! empty( $d['TaxYear'] ) ? ' (' . $join( 'TaxYear' ) . ')' : '' ) : '',
		'County'      => $join( 'CountyOrParish' ),
		'MLS number'  => $row['listing_id'],
	);
	$html = '';
	foreach ( $rows as $k => $v ) {
		if ( '' !== trim( (string) $v ) ) {
			$html .= '<tr><th scope="row">' . esc_html( $k ) . '</th><td>' . esc_html( $v ) . '</td></tr>';
		}
	}
	return $html;
}

function ot_mls_gallery( $row ) {
	$photos = ot_mls_photos( $row['listing_key'] );
	if ( ! $photos ) {
		return '<div class="demo-illu demo-illu--light" style="aspect-ratio:16/6">' . ot_art( 'colonial', 'Photos to come' ) . '</div>';
	}
	$alt  = fn( $p, $i ) => $p['caption'] ?: ( $row['show_address'] ? 'Photo ' . ( $i + 1 ) . ' of ' . $row['address'] : 'Photo ' . ( $i + 1 ) . ' of this home' );
	$img  = fn( $p, $i, $lazy ) => '<img src="' . esc_url( $p['url'] ) . '" alt="' . esc_attr( $alt( $p, $i ) ) . '" loading="' . ( $lazy ? 'lazy' : 'eager' ) . '"' . ( $lazy ? '' : ' fetchpriority="high"' ) . ' decoding="async" referrerpolicy="no-referrer">';
	$n    = min( 3, count( $photos ) );
	$tiles = '';
	foreach ( array_slice( $photos, 0, 3 ) as $i => $p ) {
		$tiles .= '<div' . ( $n < 3 ? ' style="grid-row:auto"' : '' ) . '>' . $img( $p, $i, $i > 0 ) . '</div>';
	}
	$style = 1 === $n ? 'aspect-ratio:16/7.5;grid-template-columns:1fr;grid-template-rows:1fr' : ( 2 === $n ? 'aspect-ratio:16/7.5;grid-template-rows:1fr' : 'aspect-ratio:16/7.5' );
	$out   = '<div class="gallery" style="' . $style . '">' . $tiles . '</div>';
	if ( count( $photos ) > 3 ) {
		$more = '';
		foreach ( array_slice( $photos, 3, null, true ) as $i => $p ) {
			$more .= $img( $p, $i, true );
		}
		$out .= '<details class="listing-photos"><summary class="btn btn--secondary btn--small">All ' . count( $photos ) . ' photos</summary><div class="card-grid-3" style="margin-top:var(--space-5)">' . $more . '</div></details>';
	}
	return $out;
}

/** The listing page body. */
function ot_mls_render_listing( $row ) {
	$guide  = $row['town_slug'] && function_exists( 'ot_town_by_slug' ) ? ot_town_by_slug( $row['town_slug'] ) : null;
	$where  = esc_html( $row['city'] ) . ', MA' . ( $row['postal_code'] && $row['show_address'] ? ' ' . esc_html( $row['postal_code'] ) : '' );
	$trail  = array( array( 'Home', home_url( '/' ) ), array( 'Homes for sale', ot_mls_search_url() ) );
	if ( $guide ) {
		$trail[] = array( esc_html( $guide['title'] ), ot_mls_search_url( array( 'town' => $guide['slug'] ) ) );
	}
	$trail[] = array( esc_html( $row['label'] ), '' );

	$facts = '';
	foreach ( array( array( $row['beds'] ?: '', 'Bedrooms' ), array( (float) $row['baths'] ? rtrim( rtrim( number_format( (float) $row['baths'], 1 ), '0' ), '.' ) : '', 'Baths' ), array( $row['living_area'] ? ot_num( $row['living_area'] ) : '', 'Sq. ft.' ), array( $row['year_built'] ?: '', 'Built' ) ) as $f ) {
		if ( '' !== (string) $f[0] ) {
			$facts .= '<div><b>' . esc_html( $f[0] ) . '</b><span>' . $f[1] . '</span></div>';
		}
	}
	$remarks = trim( (string) ( $row['data']['PublicRemarks'] ?? '' ) );
	$links   = '';
	if ( $row['show_address'] ) {
		$links .= ot_link_arrow( 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $row['address'] . ', ' . $row['city'] . ', MA ' . $row['postal_code'] ), 'See it on a map' );
	}
	if ( $guide ) {
		$links .= ot_link_arrow( $guide['url'], 'Living in ' . esc_html( $guide['title'] ) );
	}
	$tour = (string) ( $row['data']['VirtualTourURLUnbranded'] ?? '' );
	if ( $tour && wp_http_validate_url( $tour ) ) {
		$links .= ot_link_arrow( $tour, 'Virtual tour' );
	}
	$form = ot_inquiry_form(
		'show',
		'sold' === $row['status'] ? 'Ask about this home' : 'Request a showing',
		'sold' === $row['status'] ? array() : array( 'This week, weekday', 'This week, weekend', 'Next week', 'Flexible' ),
		'sold' === $row['status'] ? 'Send' : 'Request a showing',
		'idx:' . $row['listing_id'],
		'h2',
		'Your request mentions MLS ' . esc_html( $row['listing_id'] ) . ' and goes to Brandon and Kaitlyn Oberdorfer. See our <a href="' . esc_url( home_url( '/privacy/' ) ) . '">privacy policy</a>.'
	);
	$phone = defined( 'OT_PHONE' ) ? OT_PHONE : '978-257-4938';

	return ot_mls_banner() . '<section class="section--tight"><div class="container stack ot-stack-5">'
		. ot_breadcrumbs_html( $trail )
		. '<div class="cluster ot-split-end"><div class="stack ot-stack-3">' . ot_mls_badge( $row )
		. '<h1 class="display-m">' . esc_html( $row['label'] ) . '</h1><p class="lead">' . $where . '</p></div>'
		. '<div class="stack ot-stack-2 ot-text-end"><p class="display-m tabular" style="font-size:var(--step-h1)">' . ot_mls_price_html( $row ) . '</p><p class="label label--quiet">MLS ' . esc_html( $row['listing_id'] ) . '</p><p><a class="btn btn--small" href="#request-showing">' . ( 'sold' === $row['status'] ? 'Ask about this home' : 'Request a showing' ) . '</a></p></div></div>'
		. ot_mls_gallery( $row )
		. '</div></section>'
		. '<section class="section ot-pt-6" id="details"><div class="container detail"><div class="stack ot-stack-7">'
		. ( $facts ? '<div class="facts">' . $facts . '</div>' : '' )
		. ( $remarks ? '<div class="prose"><h2 class="h3">About this home</h2><p>' . nl2br( esc_html( $remarks ) ) . '</p></div>' : '' )
		. '<div><h2 class="h3" style="margin-bottom:var(--space-4)">Details</h2><table class="spec-table"><tbody>' . ot_mls_detail_rows( $row ) . '</tbody></table></div>'
		. ( $links ? '<div class="cluster">' . $links . '</div>' : '' )
		. '<p class="body-s"><strong>' . ot_mls_courtesy( $row ) . '.</strong></p>'
		. ot_mls_compliance( $row['synced_at'] )
		. '</div><aside class="stack ot-stack-5"><div class="panel" id="request-showing">' . $form . '</div>'
		. '<div class="panel"><p class="h5">Brandon &amp; Kaitlyn Oberdorfer</p><p class="body-s">The Oberdorfer Team at REWAP Brokerage LLC</p><a class="body-s" href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a></div>'
		. '</aside></div></section>';
}

/* --------------------------------------------------------------------- shortcodes */

/**
 * [ot_idx_search per="12"] the search form and results (the Buy page's search section).
 * [ot_idx_featured limit="6"] newest listings from the office IDs in the settings (REWAP's own),
 * or the newest in the market area when none are set.
 * ot-core's Listings (IDX) screen uses these when its own shortcode boxes are empty.
 */
add_shortcode( 'ot_idx_search', function ( $atts ) {
	if ( ! ot_mls_can_view() ) {
		return '';
	}
	$a = shortcode_atts( array( 'per' => 12 ), $atts );
	return ot_mls_render_search( ot_mls_filters( $_GET ), max( 3, min( 48, (int) $a['per'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
} );

add_shortcode( 'ot_idx_featured', function ( $atts ) {
	if ( ! ot_mls_can_view() ) {
		return '';
	}
	$a       = shortcode_atts( array( 'limit' => 6 ), $atts );
	$offices = array_filter( array_map( 'trim', explode( ',', (string) ot_mls_opt( 'office_ids' ) ) ) );
	$rows    = array();
	foreach ( $offices ?: array( '' ) as $office ) {
		$res  = ot_mls_search( ot_mls_filters( array( 'office' => $office, 'status' => 'active' ) ), max( 1, (int) $a['limit'] ) );
		$rows = array_merge( $rows, $res['rows'] );
	}
	if ( ! $rows ) {
		return '';
	}
	$rows = array_slice( $rows, 0, max( 1, (int) $a['limit'] ) );
	return ot_mls_banner() . '<div class="listing-grid">' . implode( '', array_map( 'ot_mls_card', $rows ) ) . '</div>'
		. '<p class="body-s" style="margin-top:var(--space-5)">' . ot_link_arrow( ot_mls_search_url(), 'Search all homes' ) . '</p>' . ot_mls_compliance();
} );

/** ot-core's placeholders use these shortcodes when its own boxes are empty. */
foreach ( array( 'ot_idx_search_shortcode' => '[ot_idx_search]', 'ot_idx_featured_shortcode' => '[ot_idx_featured]' ) as $opt => $code ) {
	add_filter( 'option_' . $opt, fn( $v ) => '' === trim( (string) $v ) ? $code : $v );
	add_filter( 'default_option_' . $opt, fn() => $code );
}

add_action( 'wp_enqueue_scripts', function () {
	wp_register_style( 'ot-idx', OT_MLS_URL . '/assets/idx.css', array(), OT_MLS_VERSION );
	if ( get_query_var( 'ot_idx' ) || ot_mls_source() ) {
		wp_enqueue_style( 'ot-idx' );
	}
} );
