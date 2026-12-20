=== Oberdorfer IDX (MLS PIN) ===
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.3
Requires Plugins: ot-core
Stable tag: 0.1.0
License: GPL-2.0-or-later

The team's own IDX: MLS PIN listings over the RESO Web API, shown in the site's design.

== Description ==

Built under the Custom IDX Development and Pilot Collaboration Agreement (Jeremy Anderson Tech LLC, REWAP Brokerage LLC and The Oberdorfer Team, fully signed December 11, 2026). It uses MLS PIN Broker Data Access, applied for by REWAP's broker of record.

* Copies listings from MLS PIN's RESO Web API (Server Core 2.0.0, Data Dictionary 1.7) every 15 minutes, asking only for what changed, and removes listings that leave an allowed status. A daily check removes anything MLS PIN no longer serves.
* Requests and stores only the fields on an allow list, so fields MLS PIN prohibits on IDX sites never reach the site.
* Honors the broker opt-out (IDXParticipationYN), the seller's internet opt-out and the seller's address opt-out.
* Shows active and under-agreement listings, and sold ones only if the team chooses a window.
* Search page at /homes/ with filters, listing pages at /homes/town/address-mls-NUMBER/, the Buy page's search section and the home page's Featured homes (through ot-core's Listings (IDX) switch).
* Every listing screen shows the listing office and agent, MLS PIN's notice, when the data was last updated, and the firm's name, address, phone and market area.
* "Request a showing" on a listing becomes a lead in Oberdorfer Leads, with the MLS number attached.
* Listings are kept from the public until the feed is live, the disclaimer is entered, REWAP has approved and the last sync is under three days old. Administrators can preview at any time.
* Sample mode: made-up, RESO-shaped listings for building and testing before access arrives, shown only to administrators.

Compliance checklist: docs/idx-compliance.md in the project repository.

== Setup ==

1. Upload and activate (ot-core must be active).
2. Settings > MLS PIN feed: paste the service root URL and the credentials MLS PIN issues (or put the secret in wp-config.php: OT_MLS_TOKEN or OT_MLS_CLIENT_SECRET), then press Check connection.
3. Set the mode to Live and press Sync now. The first copy finishes over a few runs.
4. Paste MLS PIN's disclaimer word for word, and tick REWAP's approval once REWAP has reviewed the site.
5. Settings > Listings (IDX): switch listings on. Purge the caches.
6. On Cloudways, call wp-cron.php from the server cron every 5 minutes so syncs run on time even without visits.

== Changelog ==

= 0.1.0 =
* First version: RESO Web API client (bearer token or OAuth client credentials), replication with checkpoints, photos ($expand or Media resource), daily reconciliation, sample data, search and listing pages, sitemap, lead hand-off, launch gate, settings screen and sync log. Tested on a local WordPress against a mock RESO server; not yet run against MLS PIN.
