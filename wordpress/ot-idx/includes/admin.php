<?php
/**
 * Settings > MLS PIN feed: connection, what to show, launch checklist, actions and the sync log.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	add_options_page( 'MLS PIN feed', 'MLS PIN feed', 'manage_options', 'ot-mls', 'ot_mls_screen' );
} );

/** Save the settings form. Secret fields left empty keep their current value. */
add_action( 'admin_post_ot_mls_save', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( 'ot_mls_save' );
	$in  = wp_unslash( $_POST['ot_mls'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized field by field below
	$old = ot_mls_opts();
	$new = $old;
	$txt = fn( $k ) => sanitize_text_field( (string) ( $in[ $k ] ?? '' ) );
	$new['mode']        = in_array( $in['mode'] ?? '', array( 'off', 'sample', 'live' ), true ) ? $in['mode'] : 'off';
	$new['base_url']    = esc_url_raw( trim( (string) ( $in['base_url'] ?? '' ) ), array( 'https' ) );
	$new['auth']        = 'oauth' === ( $in['auth'] ?? '' ) ? 'oauth' : 'bearer';
	$new['token_url']   = esc_url_raw( trim( (string) ( $in['token_url'] ?? '' ) ), array( 'https' ) );
	$new['client_id']   = $txt( 'client_id' );
	$new['scope']       = $txt( 'scope' );
	foreach ( array( 'token', 'client_secret' ) as $k ) {
		if ( '' !== trim( (string) ( $in[ $k ] ?? '' ) ) ) {
			$new[ $k ] = trim( (string) $in[ $k ] );
		}
		if ( ! empty( $in[ $k . '_clear' ] ) ) {
			$new[ $k ] = '';
		}
	}
	$new['media']       = in_array( $in['media'] ?? '', array( 'expand', 'resource', 'none' ), true ) ? $in['media'] : 'expand';
	$new['statuses']    = array_values( array_intersect( (array) ( $in['statuses'] ?? array() ), array( 'active', 'uag' ) ) ) ?: array( 'active' );
	$new['sold_months'] = max( 0, min( 36, (int) ( $in['sold_months'] ?? 0 ) ) );
	$new['towns_only']  = empty( $in['towns_only'] ) ? 0 : 1;
	$new['per_run']     = max( 200, min( 10000, (int) ( $in['per_run'] ?? 2000 ) ) );
	$new['disclaimer']  = sanitize_textarea_field( (string) ( $in['disclaimer'] ?? '' ) );
	$new['firm_name']   = $txt( 'firm_name' ) ?: 'REWAP Brokerage LLC';
	$new['firm_address'] = $txt( 'firm_address' );
	$new['firm_phone']  = $txt( 'firm_phone' );
	$new['office_ids']  = preg_replace( '/[^A-Za-z0-9_,\- ]/', '', (string) ( $in['office_ids'] ?? '' ) );
	$new['base']        = sanitize_title( $txt( 'base' ) ) ?: 'homes';
	$approved           = ! empty( $in['approved'] );
	if ( $approved && ! $old['approved'] ) {
		$user = wp_get_current_user();
		$new['approved_on'] = wp_date( 'Y-m-d' );
		$new['approved_by'] = $txt( 'approved_by' ) ?: $user->display_name;
	} elseif ( $approved ) {
		$new['approved_by'] = $txt( 'approved_by' ) ?: $old['approved_by'];
	} else {
		$new['approved_on'] = '';
		$new['approved_by'] = '';
	}
	$new['approved'] = $approved ? 1 : 0;

	// Going live removes sample data; a different server starts the copy again.
	if ( 'live' === $new['mode'] && 'live' !== $old['mode'] ) {
		ot_mls_purge( 'sample' );
	}
	if ( $new['base_url'] !== $old['base_url'] ) {
		ot_mls_purge( 'live' );
		delete_transient( 'ot_mls_meta_property' );
		delete_transient( 'ot_mls_oauth' );
	}
	// Sold listings and statuses change what is allowed: the next run fetches everything again.
	if ( $new['sold_months'] !== $old['sold_months'] || $new['statuses'] !== $old['statuses'] || $new['towns_only'] !== $old['towns_only'] ) {
		delete_option( 'ot_mls_cursor' );
	}
	update_option( 'ot_mls', $new, false );
	ot_mls_schedule();
	wp_safe_redirect( add_query_arg( array( 'page' => 'ot-mls', 'msg' => 'saved' ), admin_url( 'options-general.php' ) ) );
	exit;
} );

/** The action buttons: check connection, sync now, load sample data, delete data. */
add_action( 'admin_post_ot_mls_action', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( 'ot_mls_action' );
	$do  = sanitize_key( $_POST['do'] ?? '' );
	$msg = '';
	switch ( $do ) {
		case 'check':
			$f = ot_mls_metadata_fields( 'Property', true );
			if ( is_wp_error( $f ) ) {
				$msg = 'Connection failed: ' . $f->get_error_message();
			} else {
				$missing = array_diff( ot_mls_fields(), $f );
				$denied  = array_intersect( ot_mls_denied_fields(), ot_mls_fields() );
				$msg     = 'Connected. The server offers ' . count( $f ) . ' Property fields.' . ( $missing ? ' Not offered, so not requested: ' . implode( ', ', $missing ) . '.' : ' Every field we use is offered.' ) . ( $denied ? ' Warning: prohibited fields on the allow list: ' . implode( ', ', $denied ) : '' );
			}
			break;
		case 'sync':
			$r   = ot_mls_sync_run( 25 );
			$msg = ( $r['ok'] ? 'Sync ran: ' : 'Sync failed: ' ) . $r['message'] . ( isset( $r['fetched'] ) ? sprintf( ' Fetched %d, saved %d, removed %d.', $r['fetched'], $r['saved'], $r['removed'] ) : '' );
			break;
		case 'sample':
			list( $saved, $skipped ) = ot_mls_load_sample();
			$msg = sprintf( 'Loaded %d sample listings (%d left out by the display rules, as real ones would be).', $saved, $skipped );
			break;
		case 'purge':
			ot_mls_purge( 'live' );
			ot_mls_purge( 'sample' );
			$msg = 'All listing data deleted. The next live sync starts a fresh copy.';
			break;
	}
	set_transient( 'ot_mls_notice_' . get_current_user_id(), $msg, 120 );
	wp_safe_redirect( add_query_arg( array( 'page' => 'ot-mls', 'msg' => 'action' ), admin_url( 'options-general.php' ) ) );
	exit;
} );

function ot_mls_screen() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	global $wpdb;
	$o      = ot_mls_opts();
	$f      = fn( $k ) => 'ot_mls[' . $k . ']';
	$gate   = ot_mls_gate();
	$counts = ot_mls_counts( ot_mls_source() ?: 'live' );
	$last   = (string) get_option( 'ot_mls_last_ok', '' );
	$cursor = (array) get_option( 'ot_mls_cursor', array() );

	echo '<div class="wrap"><h1>MLS PIN feed</h1>';
	if ( 'saved' === ( $_GET['msg'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="notice notice-success is-dismissible"><p>Saved.</p></div>';
	}
	$note = get_transient( 'ot_mls_notice_' . get_current_user_id() );
	if ( $note ) {
		delete_transient( 'ot_mls_notice_' . get_current_user_id() );
		echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $note ) . '</p></div>';
	}
	echo '<p>Listings come from MLS PIN over its RESO Web API under REWAP Brokerage\'s Broker Data Access agreement. They show on <a href="' . esc_url( ot_mls_search_url() ) . '">' . esc_html( wp_parse_url( ot_mls_search_url(), PHP_URL_PATH ) ) . '</a>, in the Buy page\'s search section and in the home page\'s Featured homes (Settings &gt; Listings (IDX) switches those sections on). Rules we follow: docs/idx-compliance.md.</p>';

	// Status and launch checklist.
	echo '<h2>Status</h2><table class="widefat striped" style="max-width:52rem"><tbody>';
	printf( '<tr><th style="width:14rem">Mode</th><td><strong>%s</strong></td></tr>', esc_html( array( 'off' => 'Off', 'sample' => 'Sample data (administrators only)', 'live' => 'Live (MLS PIN)' )[ $o['mode'] ] ?? 'Off' ) );
	printf( '<tr><th>Listings stored</th><td>%s for sale, %s under agreement, %s sold</td></tr>', ot_num( $counts['active'] ), ot_num( $counts['uag'] ), ot_num( $counts['sold'] ) );
	printf( '<tr><th>Last successful sync</th><td>%s</td></tr>', $last ? esc_html( wp_date( 'M j, Y g:i a', strtotime( $last . ' UTC' ) ) ) : 'Never' );
	printf( '<tr><th>Copy</th><td>%s</td></tr>', esc_html( 'changes' === ( $cursor['phase'] ?? '' ) ? 'Complete; asking for changes since ' . $cursor['ts'] . ' UTC' : ( ! empty( $cursor['ts'] ) ? 'First copy in progress (up to ' . $cursor['ts'] . ' UTC)' : 'Not started' ) ) );
	printf( '<tr><th>Next sync</th><td>%s</td></tr>', wp_next_scheduled( 'ot_mls_sync' ) ? esc_html( wp_date( 'M j, g:i a', wp_next_scheduled( 'ot_mls_sync' ) ) ) : 'Not scheduled (runs only when live)' );
	echo '<tr><th>Shown to the public</th><td>' . ( $gate ? '<strong>No.</strong> Still to do:<ul style="list-style:disc;margin-left:1.5em">' . implode( '', array_map( fn( $g ) => '<li>' . esc_html( $g ) . '</li>', $gate ) ) . '</ul>' : '<strong>Yes.</strong>' ) . '</td></tr>';
	echo '</tbody></table>';

	// Actions.
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:1rem 0;display:flex;gap:.5rem;flex-wrap:wrap">';
	wp_nonce_field( 'ot_mls_action' );
	echo '<input type="hidden" name="action" value="ot_mls_action">';
	echo '<button class="button" name="do" value="check">Check connection</button>';
	echo '<button class="button" name="do" value="sync"' . disabled( 'live' !== $o['mode'], true, false ) . '>Sync now</button>';
	echo '<button class="button" name="do" value="sample"' . disabled( 'sample' !== $o['mode'], true, false ) . '>Load sample data</button>';
	echo '<button class="button button-link-delete" name="do" value="purge" onclick="return confirm(\'Delete every stored listing? A live feed copies them again on the next sync.\')">Delete listing data</button>';
	echo '</form>';

	// Settings.
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'ot_mls_save' );
	echo '<input type="hidden" name="action" value="ot_mls_save"><table class="form-table" role="presentation"><tbody>';
	echo '<tr><th scope="row">Mode</th><td>';
	foreach ( array( 'off' => 'Off', 'sample' => 'Sample data: made-up listings for building and testing, shown only to administrators', 'live' => 'Live: copy listings from MLS PIN (going live deletes the sample data)' ) as $v => $l ) {
		printf( '<label style="display:block;margin-bottom:.3rem"><input type="radio" name="%s" value="%s"%s> %s</label>', esc_attr( $f( 'mode' ) ), esc_attr( $v ), checked( $o['mode'], $v, false ), esc_html( $l ) );
	}
	echo '</td></tr>';

	echo '<tr><th colspan="2"><h2 style="margin:0">Connection (from MLS PIN\'s approval)</h2></th></tr>';
	printf( '<tr><th scope="row"><label for="ot-mls-url">Service root URL</label></th><td><input class="regular-text code" id="ot-mls-url" name="%s" value="%s" placeholder="https://..."><p class="description">The RESO Web API address MLS PIN gives with the credentials (the part before /Property).</p></td></tr>', esc_attr( $f( 'base_url' ) ), esc_attr( $o['base_url'] ) );
	printf( '<tr><th scope="row">Authentication</th><td><label><input type="radio" name="%1$s" value="bearer"%2$s> Access token</label> &nbsp; <label><input type="radio" name="%1$s" value="oauth"%3$s> OAuth client credentials</label></td></tr>', esc_attr( $f( 'auth' ) ), checked( $o['auth'], 'bearer', false ), checked( $o['auth'], 'oauth', false ) );
	$secret = function ( $k, $label, $const ) use ( $o, $f ) {
		$set = defined( $const ) && constant( $const ) ? 'set in wp-config.php (' . $const . ')' : ( $o[ $k ] ? 'saved' : 'not set' );
		printf( '<tr><th scope="row"><label for="ot-mls-%1$s">%2$s</label></th><td><input type="password" autocomplete="new-password" class="regular-text code" id="ot-mls-%1$s" name="%3$s" value="" placeholder="Leave empty to keep"> <label><input type="checkbox" name="%4$s" value="1"> Clear</label><p class="description">Currently %5$s. Safer in wp-config.php: <code>define( \'%6$s\', \'...\' );</code></p></td></tr>', esc_attr( $k ), esc_html( $label ), esc_attr( $f( $k ) ), esc_attr( $f( $k . '_clear' ) ), esc_html( $set ), esc_html( $const ) );
	};
	$secret( 'token', 'Access token', 'OT_MLS_TOKEN' );
	printf( '<tr><th scope="row"><label for="ot-mls-tokenurl">Token URL (OAuth)</label></th><td><input class="regular-text code" id="ot-mls-tokenurl" name="%s" value="%s"></td></tr>', esc_attr( $f( 'token_url' ) ), esc_attr( $o['token_url'] ) );
	printf( '<tr><th scope="row"><label for="ot-mls-cid">Client ID (OAuth)</label></th><td><input class="regular-text code" id="ot-mls-cid" name="%s" value="%s"></td></tr>', esc_attr( $f( 'client_id' ) ), esc_attr( $o['client_id'] ) );
	$secret( 'client_secret', 'Client secret (OAuth)', 'OT_MLS_CLIENT_SECRET' );
	printf( '<tr><th scope="row"><label for="ot-mls-scope">Scope (OAuth)</label></th><td><input class="regular-text code" id="ot-mls-scope" name="%s" value="%s"><p class="description">Only if MLS PIN names one.</p></td></tr>', esc_attr( $f( 'scope' ) ), esc_attr( $o['scope'] ) );
	echo '<tr><th scope="row">Photos</th><td>';
	foreach ( array( 'expand' => 'With each listing ($expand=Media)', 'resource' => 'From the Media resource, for listings whose photos changed', 'none' => 'No photos' ) as $v => $l ) {
		printf( '<label style="display:block"><input type="radio" name="%s" value="%s"%s> %s</label>', esc_attr( $f( 'media' ) ), esc_attr( $v ), checked( $o['media'], $v, false ), esc_html( $l ) );
	}
	echo '<p class="description">Photos load from MLS PIN\'s servers; they are not copied to this site.</p></td></tr>';

	echo '<tr><th colspan="2"><h2 style="margin:0">What to show</h2></th></tr>';
	echo '<tr><th scope="row">Statuses</th><td>';
	foreach ( array( 'active' => 'For sale (Active)', 'uag' => 'Under agreement' ) as $v => $l ) {
		printf( '<label style="display:block"><input type="checkbox" name="%s[]" value="%s"%s> %s</label>', esc_attr( $f( 'statuses' ) ), esc_attr( $v ), checked( in_array( $v, (array) $o['statuses'], true ), true, false ), esc_html( $l ) );
	}
	echo '<p class="description">MLS PIN allows active, under agreement and sold listings on IDX sites; nothing else (no coming soon, expired or withdrawn).</p></td></tr>';
	printf( '<tr><th scope="row"><label for="ot-mls-sold">Sold listings</label></th><td><input type="number" min="0" max="36" class="small-text" id="ot-mls-sold" name="%s" value="%d"> months <p class="description">0 shows none. The team decides how far back.</p></td></tr>', esc_attr( $f( 'sold_months' ) ), (int) $o['sold_months'] );
	printf( '<tr><th scope="row">Area</th><td><label><input type="checkbox" name="%s" value="1"%s> Only towns with a guide on this site</label><p class="description">Off: every Massachusetts listing MLS PIN serves.</p></td></tr>', esc_attr( $f( 'towns_only' ) ), checked( (bool) $o['towns_only'], true, false ) );
	printf( '<tr><th scope="row"><label for="ot-mls-office">Featured homes: office IDs</label></th><td><input class="regular-text code" id="ot-mls-office" name="%s" value="%s"><p class="description">REWAP\'s MLS PIN office ID(s), comma-separated. The home page\'s Featured homes shows these offices\' listings; empty shows the newest listings.</p></td></tr>', esc_attr( $f( 'office_ids' ) ), esc_attr( $o['office_ids'] ) );
	printf( '<tr><th scope="row"><label for="ot-mls-base">Address of the search page</label></th><td>%s/<input class="small-text code" style="width:8rem" id="ot-mls-base" name="%s" value="%s">/</td></tr>', esc_html( untrailingslashit( home_url() ) ), esc_attr( $f( 'base' ) ), esc_attr( $o['base'] ) );
	printf( '<tr><th scope="row"><label for="ot-mls-run">Most records per sync run</label></th><td><input type="number" min="200" max="10000" step="100" class="small-text" style="width:6rem" id="ot-mls-run" name="%s" value="%d"></td></tr>', esc_attr( $f( 'per_run' ) ), (int) $o['per_run'] );

	echo '<tr><th colspan="2"><h2 style="margin:0">Required by MLS PIN and the agreement</h2></th></tr>';
	printf( '<tr><th scope="row"><label for="ot-mls-disc">MLS PIN disclaimer</label></th><td><textarea class="large-text" rows="5" id="ot-mls-disc" name="%s">%s</textarea><p class="description">Paste MLS PIN\'s notice word for word from its current Rules and Regulations (section 10.3) or the text MLS PIN sends with the approval. It appears on every page that shows listings. Listings stay hidden from the public until it is filled in.</p></td></tr>', esc_attr( $f( 'disclaimer' ) ), esc_textarea( $o['disclaimer'] ) );
	printf( '<tr><th scope="row"><label for="ot-mls-firm">Firm name</label></th><td><input class="regular-text" id="ot-mls-firm" name="%s" value="%s"></td></tr>', esc_attr( $f( 'firm_name' ) ), esc_attr( $o['firm_name'] ) );
	printf( '<tr><th scope="row"><label for="ot-mls-addr">Firm office address</label></th><td><input class="regular-text" id="ot-mls-addr" name="%s" value="%s"><p class="description">REWAP is Unit A; the team\'s Unit B address is shown separately.</p></td></tr>', esc_attr( $f( 'firm_address' ) ), esc_attr( $o['firm_address'] ) );
	printf( '<tr><th scope="row"><label for="ot-mls-phone">Firm phone</label></th><td><input class="regular-text" id="ot-mls-phone" name="%s" value="%s"><p class="description">Optional: REWAP\'s own number. The team line is always shown.</p></td></tr>', esc_attr( $f( 'firm_phone' ) ), esc_attr( $o['firm_phone'] ) );
	printf( '<tr><th scope="row">REWAP approval</th><td><label><input type="checkbox" name="%s" value="1"%s> REWAP has reviewed and approved the IDX for public launch</label> <input class="regular-text" name="%s" value="%s" placeholder="Approved by (name)"><p class="description">%s The agreement (section 4) requires this before listings go public.</p></td></tr>', esc_attr( $f( 'approved' ) ), checked( (bool) $o['approved'], true, false ), esc_attr( $f( 'approved_by' ) ), esc_attr( $o['approved_by'] ), $o['approved'] ? esc_html( 'Recorded ' . $o['approved_on'] . ' by ' . $o['approved_by'] . '.' ) : '' );
	echo '</tbody></table>';
	submit_button( 'Save settings' );
	echo '</form>';

	// Log.
	$log = $wpdb->get_results( 'SELECT * FROM ' . ot_mls_table( 'log' ) . ' ORDER BY id DESC LIMIT 20', ARRAY_A );
	echo '<h2>Recent runs</h2><table class="widefat striped" style="max-width:64rem"><thead><tr><th>Started (UTC)</th><th>Kind</th><th>Result</th><th>Fetched</th><th>Saved</th><th>Removed</th><th>Message</th></tr></thead><tbody>';
	foreach ( $log as $l ) {
		printf( '<tr><td>%s</td><td>%s</td><td>%s</td><td>%d</td><td>%d</td><td>%d</td><td>%s</td></tr>', esc_html( $l['started_at'] ), esc_html( $l['kind'] ), $l['ok'] ? 'OK' : '<strong>Failed</strong>', (int) $l['fetched'], (int) $l['saved'], (int) $l['removed'], esc_html( (string) $l['message'] ) );
	}
	if ( ! $log ) {
		echo '<tr><td colspan="7">No runs yet.</td></tr>';
	}
	echo '</tbody></table></div>';
}

/** A reminder in the admin bar while sample data is on, so it is never forgotten. */
add_action( 'admin_bar_menu', function ( $bar ) {
	if ( current_user_can( 'manage_options' ) && 'sample' === ot_mls_source() ) {
		$bar->add_node( array( 'id' => 'ot-mls-sample', 'title' => 'IDX: sample data', 'href' => admin_url( 'options-general.php?page=ot-mls' ) ) );
	}
}, 91 );
