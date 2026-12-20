<?php
/**
 * The listing tables. Created and updated with dbDelta; never dropped by the plugin (Tools >
 * Delete listing data in the settings screen empties them).
 *
 * ot_mls_listings  one row per listing: searchable columns plus `data`, the allowed RESO fields as
 *                  JSON. `source` is 'live' (MLS PIN) or 'sample' (test data, admins only).
 * ot_mls_media     the listing's photos: URL and order, as MLS PIN serves them.
 * ot_mls_log       sync runs: when, what changed, errors (kept 60 days).
 */

defined( 'ABSPATH' ) || exit;

function ot_mls_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'ot_mls_' . $name;
}

function ot_mls_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	$t = 'ot_mls_table';
	dbDelta( array(
		"CREATE TABLE {$t('listings')} (
  listing_key varchar(64) NOT NULL,
  source varchar(10) NOT NULL DEFAULT 'live',
  listing_id varchar(32) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT '',
  property_type varchar(60) NOT NULL DEFAULT '',
  property_sub_type varchar(60) NOT NULL DEFAULT '',
  kind varchar(20) NOT NULL DEFAULT '',
  list_price bigint(20) unsigned NOT NULL DEFAULT 0,
  close_price bigint(20) unsigned NOT NULL DEFAULT 0,
  close_date date NULL,
  beds smallint(5) unsigned NOT NULL DEFAULT 0,
  baths decimal(4,1) NOT NULL DEFAULT 0,
  living_area int(10) unsigned NOT NULL DEFAULT 0,
  year_built smallint(5) unsigned NOT NULL DEFAULT 0,
  address varchar(190) NOT NULL DEFAULT '',
  show_address tinyint(1) NOT NULL DEFAULT 1,
  city varchar(80) NOT NULL DEFAULT '',
  town_slug varchar(120) NOT NULL DEFAULT '',
  postal_code varchar(10) NOT NULL DEFAULT '',
  lat decimal(9,6) NULL,
  lng decimal(9,6) NULL,
  office_name varchar(190) NOT NULL DEFAULT '',
  office_mls_id varchar(32) NOT NULL DEFAULT '',
  agent_name varchar(190) NOT NULL DEFAULT '',
  agent_mls_id varchar(32) NOT NULL DEFAULT '',
  photos_count smallint(5) unsigned NOT NULL DEFAULT 0,
  photo_url varchar(500) NOT NULL DEFAULT '',
  photos_ts datetime NULL,
  modified_ts datetime NULL,
  synced_at datetime NOT NULL,
  data longtext NULL,
  PRIMARY KEY  (listing_key),
  KEY listing_id (listing_id),
  KEY search (source,status,town_slug,list_price),
  KEY kind (kind),
  KEY office (office_mls_id),
  KEY agent (agent_mls_id),
  KEY modified_ts (modified_ts)
) $c;",
		"CREATE TABLE {$t('media')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  listing_key varchar(64) NOT NULL,
  sort smallint(5) unsigned NOT NULL DEFAULT 0,
  url varchar(500) NOT NULL DEFAULT '',
  caption varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY listing (listing_key,sort)
) $c;",
		"CREATE TABLE {$t('log')} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  started_at datetime NOT NULL,
  finished_at datetime NULL,
  kind varchar(20) NOT NULL DEFAULT 'sync',
  ok tinyint(1) NOT NULL DEFAULT 0,
  fetched int(10) unsigned NOT NULL DEFAULT 0,
  saved int(10) unsigned NOT NULL DEFAULT 0,
  removed int(10) unsigned NOT NULL DEFAULT 0,
  message text NULL,
  PRIMARY KEY  (id),
  KEY started_at (started_at)
) $c;",
	) );
	update_option( 'ot_mls_db', OT_MLS_DB, false );
}

/** Current time in UTC, as MySQL wants it. MLS timestamps are UTC too. */
function ot_mls_now() {
	return gmdate( 'Y-m-d H:i:s' );
}
