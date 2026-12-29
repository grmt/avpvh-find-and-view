=== AV-PvH Find and View ===
Contributors: grmt
Tags: search, meilisearch, scans, pdf, archive
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 8.4
Stable tag: 0.1.102
License: MIT
License URI: https://opensource.org/licenses/MIT

Search and view scanned documents, photos, PDFs, spreadsheets, and web pages and posts, powered by Meilisearch.

== Description ==

Indexes page scans, chat transcripts, posts and pages, PDFs attached to them and
XLSX spreadsheets in Meilisearch, and shows the results with a filter tree and a
lightbox that renders the PDF or scan side by side with its text.

Editors can correct a scan's text in the lightbox and re-run OCR on a page or a
cropped region (Document AI, Tesseract or a local Docker engine).

== Installation ==

1. Copy the plugin to `wp-content/plugins/avpvh-find-and-view/`, including `vendor/`.
2. Activate it and fill in the Meilisearch URL and keys under Settings → Find and View.
3. Index the content with `wp fav index`.
4. Optional, for Document AI OCR: mount a Google service-account key as the
   Docker secret `gcp_documentai_key` and enter the processor ID in the
   settings. `AVPVH_FAV_DOCAI_PROJECT_ID`, `AVPVH_FAV_DOCAI_PROCESSOR_ID` and
   `AVPVH_FAV_DOCAI_LOCATION` in `wp-config.php` override them.

To deploy with `deploy.sh`, copy `deploy.local.env.example` to
`deploy.local.env` and fill in the server login, path and sites.

== Changelog ==

= 0.1.102 =
* Search hits are shown as intended: a list of cards without numbers, each with its thumbnail beside the text (a smaller thumbnail on narrow screens). The theme numbered and indented the list, and put the thumbnail above the text.

= 0.1.101 =
* Search uses InstantSearch 5. Results look and work as before.

= 0.1.100 =
* The row range at the end of a spreadsheet part's title ("rows 1701-1800") is no longer taken for its year. The background job after the update corrects the year of existing spreadsheet parts.

= 0.1.99 =
* Year filter: "Jaar van – t/m" next to the search options shows only results from those years. A field counts once it holds four digits.
* "Nieuwste eerst" sorts results by year, newest first, and by date within a year. Results without a known year come last.
* Each document gets a `year`: for a page, the first year in its title ("Oudenburg 2008"); else the year of its date; else a year it already has (from another indexer); else the first year in its folder path (deepest folder first) or title. The background job after an update makes `year` filterable and sortable, puts the "sort" ranking rule first (a search without "Nieuwste eerst" is ranked as before), and fills in the year of existing documents, so no reindex is needed.
* Like word parts, the year options only appear while the indexes allow them.

= 0.1.98 =
* Fix: when another indexer replaced the media or content index's list of filterable fields without `parts`, every "Woorddelen" search failed, because Meilisearch rejects a filter on a field that is not in that list. The search page now checks that both indexes still filter on `parts` (the answer is cached for ten minutes). If not, it searches without word parts and the background settings job puts the field back.

= 0.1.97 =
* Fix: applying the index settings (after an update, and when reindexing scans) replaced the whole list of filterable fields. On a media index that another indexer also uses, that removed the fields that indexer filters on. The plugin now only adds the fields it needs, and sends nothing when they are already there.

= 0.1.96 =
* "Woorddelen" now finds word parts anywhere in a long text, not only in its first 450 or so characters. Each document also stores its text in short, overlapping pieces (the `parts` field), which the word-part filter checks too. The search proxy leaves this field out of the results it sends to the browser.
* The background job after an update now also makes `parts` filterable in the media index, when the site has one.
* Re-index to add the pieces to existing documents: the "Herindex scans" and "Herindex pagina's" buttons in the settings (or `wp fav index` for pages and posts). Until then, word parts work as before.

= 0.1.95 =
* Search: every word must match. Before, Meilisearch dropped words from the end of the query when that found more, so a second word hardly narrowed the results.
* Fix: with "Woorddelen" on, the search text is only used as a word-part filter. It was also sent as an ordinary whole-word query, which made a word-part search find fewer results instead of more.
* "Woorddelen" now works for pages and posts too, not only for documents. Note: Meilisearch checks word parts only in about the first 450 characters of a text.
* Fix: with "Exact" on, -word (leave this word out) works again.
* After an update, the plugin applies the index settings a new version needs by itself, in the background; no manual reindex is needed for that.

= 0.1.94 =
* Page cards in the page overview show the page's picture (its featured image, else the first image in its content), or else a miniature of the page with its title and first lines. Re-index the pages (`wp fav index`) to pick up the pictures.
* Page cards no longer take the theme's link colour and underline.

= 0.1.92 =
* The icon on a card without a picture (a page, a text-only collection) is sized to the card instead of to its text.
* Fix: the search field showed two clear buttons; the browser's own is hidden now, and the remaining one is grey and only shown while there is text.
* Fix: clearing the search with that button now returns to the galleries and page overview, as emptying the field by typing already did.
* Build: rebuilt with the updated dependencies (dompurify 3.5.1, marked 18.4, vite 8.4.1).

= 0.1.88 =
* New: an "Exact" option on the search page finds only the words as typed, without spelling variants ("kaart" no longer finds "kaars").
* The search field is larger and more prominent, gets the cursor when the page opens on a computer, and the folder filter is labelled as such.

= 0.1.87 =
* Fix: in a collection of many PDFs, such as email attachments, the viewer and the gallery page through each PDF's pages in order, documents in date order, instead of showing all page 1s first, then all page 2s.

= 0.1.86 =
* Requires WordPress 7.2, the current release, and is tested up to it.

= 0.1.85 =
* Release: roll out the 0.1.84 editor and search fixes to all configured sites.

= 0.1.84 =
* Fix: pressing Ctrl+B, Ctrl+I or Ctrl+Shift+X (or the B, I and S buttons) again in the text editor now undoes the formatting instead of adding it twice; bold and italic stay apart.
* Fix: in the word-part search, a loose AND, OR or NOT (at either end, or doubled) is ignored instead of becoming part of a search term.
* Fix: turning a selection into a table splits lines on both pipes and tabs.
* Fix: the tree admin page no longer drops request headers passed as a Headers object.
* Build: TypeScript 7, Oxlint and Oxfmt; unit tests for the TypeScript with Vitest.

= 0.1.67 =
* Fix image panning when zoomed in via mouse drag, wheel scroll and gestures.
