<?php
/**
 * Plugin Name:       Oberdorfer IDX (MLS PIN)
 * Plugin URI:        https://oberdorferteam.com/
 * Description:       The team's own IDX: copies MLS PIN listings over the RESO Web API (Broker Data Access), keeps them current, and shows home search and listing pages in the site's design, with MLS PIN's display rules built in. Listing inquiries become leads in Oberdorfer Leads. Compliance checklist: docs/idx-compliance.md.
 * Version:           0.1.0
 * Requires at least: 7.1
 * Requires PHP:      8.3
 * Requires Plugins:  ot-core
 * Author:            Jeremy Anderson Tech LLC, for The Oberdorfer Team
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ot-idx
 *
 * Layer rule (docs/wordpress-architecture.md): listing data lives in its own tables, never as
 * posts, and never in the theme. Only the fields on the allow list in includes/fields.php are ever
 * requested from MLS PIN or stored, so fields MLS PIN prohibits on IDX sites never reach the site.
 *
 * Display gate: nothing from the feed is shown to the public until the feed is live, the MLS PIN
 * disclaimer is entered, REWAP has approved the implementation (agreement, section 4) and the last
 * successful sync is less than three days old (MLS PIN Rules 10.3(c)). Administrators can preview
 * at any time; sample data is only ever shown to administrators.
 *
 * Functions use the ot_mls_ prefix: ot-core already owns ot_idx_* (the Listings (IDX) switch).
 */

defined( 'ABSPATH' ) || exit;

const OT_MLS_VERSION = '0.1.0';
const OT_MLS_DB      = 1; // bump when a table changes; ot_mls_install() runs dbDelta again

define( 'OT_MLS_DIR', __DIR__ );
define( 'OT_MLS_URL', plugins_url( '', __FILE__ ) );

foreach ( array( 'schema', 'settings', 'fields', 'client', 'store', 'sync', 'sample', 'query', 'render', 'routes', 'leads', 'sitemap' ) as $f ) {
	require_once OT_MLS_DIR . '/includes/' . $f . '.php';
}
if ( is_admin() ) {
	require_once OT_MLS_DIR . '/includes/admin.php';
}

register_activation_hook( __FILE__, 'ot_mls_activate' );
register_deactivation_hook( __FILE__, 'ot_mls_deactivate' );

function ot_mls_activate() {
	ot_mls_install();
	ot_mls_schedule();
	ot_mls_rewrite_rules();
	flush_rewrite_rules( false );
}

function ot_mls_deactivate() {
	wp_clear_scheduled_hook( 'ot_mls_sync' );
	wp_clear_scheduled_hook( 'ot_mls_daily' );
	flush_rewrite_rules( false );
}

/** Tables, schedules and rewrite rules are checked on every load, so upload-and-replace is enough. */
add_action( 'plugins_loaded', function () {
	if ( (int) get_option( 'ot_mls_db' ) !== OT_MLS_DB ) {
		ot_mls_install();
	}
	ot_mls_schedule();
} );

add_action( 'init', function () {
	if ( get_option( 'ot_mls_rewrite' ) !== OT_MLS_VERSION . '|' . ot_mls_base() ) {
		ot_mls_rewrite_rules();
		flush_rewrite_rules( false );
		update_option( 'ot_mls_rewrite', OT_MLS_VERSION . '|' . ot_mls_base(), false );
	}
}, 20 );
