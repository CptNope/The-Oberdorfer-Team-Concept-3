<?php
/**
 * Listings in the sitemap, so search engines find each home's page.
 *
 * Only when the feed is public: never sample data, never during a preview. Two routes:
 * WordPress's own sitemaps (a provider named "homes") and, with JAT Search Intel's sitemap, its
 * jat_search_intel_sitemap_extra_urls filter. MLS PIN's IDX rules allow search engines to index
 * IDX listings.
 */

defined( 'ABSPATH' ) || exit;

/** URLs for the sitemap: the search page, each town's search, and each listing. */
function ot_mls_sitemap_urls( $limit = 5000, $offset = 0 ) {
	global $wpdb;
	if ( ! ot_mls_public() ) {
		return array();
	}
	$out = array();
	if ( 0 === $offset ) {
		$out[] = array( 'loc' => ot_mls_search_url() );
		$towns = $wpdb->get_col( 'SELECT DISTINCT town_slug FROM ' . ot_mls_table( 'listings' ) . " WHERE source = 'live' AND town_slug <> '' AND status IN ('active','uag')" );
		foreach ( $towns as $t ) {
			$out[] = array( 'loc' => ot_mls_search_url( array( 'town' => $t ) ) );
		}
	}
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT listing_id, address, show_address, city, town_slug, modified_ts FROM ' . ot_mls_table( 'listings' ) . " WHERE source = 'live' ORDER BY listing_key LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A );
	foreach ( $rows as $r ) {
		$out[] = array( 'loc' => ot_mls_listing_url( $r ), 'lastmod' => $r['modified_ts'] ? gmdate( 'c', strtotime( $r['modified_ts'] . ' UTC' ) ) : '' );
	}
	return $out;
}

add_action( 'init', function () {
	if ( ! class_exists( 'WP_Sitemaps_Provider' ) || ! function_exists( 'wp_register_sitemap_provider' ) ) {
		return;
	}
	if ( ! class_exists( 'OT_MLS_Sitemap' ) ) {
		class OT_MLS_Sitemap extends WP_Sitemaps_Provider {
			public function __construct() {
				$this->name        = 'homes';
				$this->object_type = 'homes';
			}
			public function get_url_list( $page_num, $object_subtype = '' ) {
				$per = (int) wp_sitemaps_get_max_urls( $this->object_type );
				return ot_mls_sitemap_urls( $per, ( max( 1, (int) $page_num ) - 1 ) * $per );
			}
			public function get_max_num_pages( $object_subtype = '' ) {
				global $wpdb;
				if ( ! ot_mls_public() ) {
					return 0;
				}
				$n = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . ot_mls_table( 'listings' ) . " WHERE source = 'live'" );
				return (int) ceil( max( 1, $n ) / (int) wp_sitemaps_get_max_urls( $this->object_type ) );
			}
		}
	}
	wp_register_sitemap_provider( 'homes', new OT_MLS_Sitemap() );
} );

// Search Intel asks once per post type; the homes go in the pages sitemap, once.
add_filter( 'jat_search_intel_sitemap_extra_urls', function ( $urls, $post_type = '' ) {
	return 'page' === $post_type ? array_merge( (array) $urls, ot_mls_sitemap_urls() ) : $urls;
}, 10, 2 );
