<?php
/**
 * Title: Property search (IDX placeholder)
 * Slug: oberdorfer/idx-search-results
 * Categories: oberdorfer
 * Inserter: yes
 * Description: The #search section of the Buy page. Hidden while listings are switched off (ot-core: Settings > Listings (IDX)). With the Oberdorfer IDX plugin (ot-idx) active the placeholder shows its search and results ([ot_idx_search]); without it, the "IDX to be decided" placeholder. The demonstration search and listings of the prototype are not part of the WordPress build.
 */
echo oberdorfer_group( // phpcs:ignore WordPress.Security.EscapeOutput
	oberdorfer_group(
		oberdorfer_h( 'Property search', 2, 'visually-hidden' )
		. "<!-- wp:ot/listings-placeholder {\"heading\":\"Property search\"} /-->\n\n"
		. oberdorfer_p( 'Listings come from MLS PIN through the team\'s own IDX search, with the listing brokerage and the time of the last update shown with every listing.', 'form-note ot-mt-7' ),
		'container'
	),
	'section--tight ot-idx', 'section', 'search', 'Property search'
);
