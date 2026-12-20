# IDX compliance checklist (MLS PIN)

**Status:** working checklist, 2026-12-20. **Applies to:** the `ot-idx` plugin (Oberdorfer IDX) on oberdorferteam.com, under REWAP Brokerage LLC's MLS PIN Broker Data Access.

**Sources:**
- MLS PIN, *Brokerage Informal Summary* of the Rules and Regulations (dated 2026-06-25), linked from [MLS PIN Data Services](https://mlspin.com/resources/data-services).
- The Data Services page itself, for prices and requirements.

The informal summary says the full Rules and Regulations control. Before launch, REWAP and the developer check every row below against the full Rules and against the Broker Data Access Agreement MLS PIN sends. They also confirm anything marked **Confirm**.

## Data access

| Requirement | Source | How `ot-idx` meets it | State |
|---|---|---|---|
| Broker Data Access Agreement and Application, signed by the broker of record. $100 a month for the main office and branches | Data Services page | Requested from MLS PIN Data Services on 2026-12-11 (Missy Caissie, dataservices@mlspin.com). REWAP's broker of record signs | Waiting on MLS PIN. **Confirm** who REWAP's broker of record is (Hong Tran signed our agreement as Manager) |
| Who pays the monthly fee is agreed before the application is submitted | Our agreement, section 6 | Not a code item | Open |
| Data used only for the IDX display, supporting licensed buying, selling and leasing | Summary 10.3(c) item 8 | Listings are stored in their own tables, used only by the search and listing pages. Leads keep a reference (MLS number, address, link), never a copy | Built |
| Offering the software to other brokerages needs Vendor Data Access ($525 a month) | Data Services page; our 2026-12-11 email to MLS PIN | No other site uses the feed. Any later sale waits for a vendor agreement | Policy |

## What may be shown

| Requirement | Source | How `ot-idx` meets it | State |
|---|---|---|---|
| Honor broker opt-outs: leave out any listing whose `IDXParticipationYN` is false | Summary item 1 | `ot_mls_allowed()` drops it. A change to false deletes it on the next sync | Built, tested |
| Only active, under agreement and sold listings | Summary item 2 | RESO `Active` shows as "For sale"; `ActiveUnderContract` and `Pending` show as "Under agreement"; `Closed` shows as "Sold" only when the team sets a sold window (default: none). Everything else (Coming Soon, Expired, Withdrawn, Canceled, Hold) is removed | Built, tested. **Confirm** how MLS PIN's local statuses map to `StandardStatus` |
| Required fields shown: Property Type, Status, Active Status Flag, Listing Number, Street #, Street Name, Unit # (SF, CC, CI, RN, MH), Town, State, List Price, Listing Office, Listing Agent | Summary, Attachment C | All are on the allow list and on the listing page. Cards show status, price, address, town, office, agent and MLS number | Built. **Confirm** the "Active Status Flag" field name |
| Prohibited fields never shown: Entry Only, Expiration Date, Firm Remarks, List Date Received, Public Record, all Showing fields, Special Showing Instructions, Type of Listing Agreement | Summary, Attachment C | Only fields on the allow list are requested (`$select`) or stored. The prohibited ones we know the RESO names of are on a deny list, and a test checks the two lists never overlap (`tools/tests/ot_idx_fields_test.php`) | Built, tested |
| Listing data not modified | Summary item 4 | Fields are escaped for HTML, never reworded. The only text we write is labels, plus "Address withheld at the seller's request" when the seller opts out of showing the address | Built |
| Seller withheld the address, or the whole listing, from the internet | RESO `InternetAddressDisplayYN`, `InternetEntireListingDisplayYN` | The address is hidden on cards, pages, URLs, titles and search, or the listing is not stored at all | Built. **Confirm** MLS PIN populates these |
| Each listing's status shown | Summary item 12 | A status badge on every card and listing page | Built |

## On every screen with listing data

| Requirement | Source | How `ot-idx` meets it | State |
|---|---|---|---|
| MLS PIN's notice (third-party sources, compiled by MLS PIN, personal non-commercial use, no warranty), word for word or substantially similar, shown prominently | Summary item 5 | `ot_mls_compliance()` prints the notice under every result list, every listing page and the Featured homes. The wording is pasted into Settings > MLS PIN feed. Listings stay hidden from the public until it is filled in | Built. **To do:** paste the exact wording from the full Rules (section 10.3) or from MLS PIN's approval |
| Firm name, office address, phone, and the cities and towns of the market area, displayed prominently | Summary item 9 | The same block: REWAP Brokerage LLC, 652 Park Ave, Unit A; the team at Unit B with 978-257-4938; and the market area as the list of towns that have a guide on the site, each linked | Built. **Confirm** with REWAP whether its own phone number should appear too (setting: Firm phone) |
| Privacy policy displayed prominently: how user information is used, and when it is shared | Summary item 11 | The footer link on every page, plus a link in the block above | Built. **To do before launch:** add the IDX to the privacy policy (listing photos load from MLS PIN's photo servers; showing requests become leads) |
| Listing Office and Listing Agent shown | Attachment C | "Listing courtesy of Office, Agent" on every card and listing page | Built |

## Freshness and control

| Requirement | Source | How `ot-idx` meets it | State |
|---|---|---|---|
| Data updated at least every 3 days | Summary item 6 | Syncs every 15 minutes. A daily check removes listings MLS PIN no longer serves. If the last successful sync is over 3 days old, the public stops seeing listings until one succeeds | Built, tested with a mock server |
| Listings posted indefinitely (blog-style) updated or removed within 3 days of a change | Summary item 12 | Not used: pages are drawn from the live copy, which follows every change | n/a |
| Only branch offices with active MLS PIN subscribers display the data | Summary item 7 | One office, one site | n/a |
| Show an active listing only if ready, willing and able to show it | Summary item 10 | Every listing page has "Request a showing", which goes to Brandon and Kaitlyn | Built |
| No MLS PIN logos or service marks in advertising | Summary, other notes (11.0) | None used; MLS PIN is named only in text | Built |
| Search engines may index IDX pages | Common IDX rule; MLS PIN's own rules do not forbid it | Listing pages and town searches are in the sitemap once public. Filtered or paged searches, and anything only an administrator sees, are noindex | Built. **Confirm** in the full Rules |

## Our agreement

| Requirement | Source | State |
|---|---|---|
| REWAP reviews and approves the IDX before public launch | Agreement, section 4 | Settings > MLS PIN feed has an approval box (name and date recorded). Listings stay hidden until it is ticked |
| Public case studies and marketing need the participating businesses' approval and must respect MLS data rules | Agreement, section 5 | Not a code item |
| API credentials, source code and leads kept confidential | Agreement, section 9 | Secrets can live in wp-config.php (`OT_MLS_TOKEN`, `OT_MLS_CLIENT_SECRET`) instead of the database, never in the repository. The developer chose (2026-12-20) to keep the plugin's source in this public repository |

## Launch steps

1. MLS PIN approves the access and issues the credentials.
2. Enter them in Settings > MLS PIN feed and press Check connection. It reports any field MLS PIN does not offer.
3. Switch to Live, press Sync now, and let the first copy finish (it takes a few runs).
4. Paste MLS PIN's notice. Update the privacy policy (`tools/data/privacy-policy.json`) and the accessibility statement (new content type: listing search).
5. REWAP reviews the preview and ticks the approval box.
6. Turn on Settings > Listings (IDX). Then purge the caches (Breeze, then Cloudflare).
