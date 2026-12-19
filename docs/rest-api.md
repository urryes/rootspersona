# RootsPersona REST API (v1)

Base URL: `https://your-site.example/wp-json/rootspersona/v1`.
On sites without pretty permalinks use WordPress's `?rest_route=/rootspersona/v1/...` form.

These endpoints read data only. They do not import GEDCOM, change people, or replace the existing administrative AJAX actions.

## Access and privacy

Requests without authentication receive public data. Standard WordPress REST authentication applies: logged-in browser clients send their REST nonce; external clients can use WordPress Application Passwords over HTTPS. Never put credentials in a URL or in public JavaScript.

People must have a published WordPress page, satisfy RootsPersona's privacy rules for the current user, and not be locked by an unsatisfied WordPress page password. Members-only pages are omitted for guests. People without pages, drafts, excluded records and people outside the viewer's access are omitted. A hidden and a nonexistent person both return the same 404 error.

Filtering, totals and pagination count visible people only. Relations include visible IDs only; tree traversal never crosses a hidden person. Dates, places, facts, biographies and pictures respect their hiding settings. Restrictive overrides on the person's shortcode are also honoured; partial page layouts cannot unhide globally hidden data.

Responses, including route validation and not-found errors, use `Cache-Control: private, no-store, max-age=0` and `Vary: Cookie, Authorization`. Do not put personal responses in a shared cache. This applies to the new persons/tree routes, without changing the existing search/kinship response contracts.

## List people

`GET /persons?batch=1&page=1&per_page=20`

| Parameter | Default | Meaning |
|---|---|---|
| `batch` | `1` | Tree number, positive integer |
| `page` | `1` | Page number, 1–1,000,000 |
| `per_page` | `20` | Items per page, 1–100 |
| `q` | empty | Substring of the primary GEDCOM name or nickname, up to 100 characters |
| `surname` | empty | Exact primary surname, up to 100 characters |

Name filters are case-insensitive and treat ё/е alike. For phonetic search, alternate names, places and years use the existing `/search` endpoint instead. Results are ordered by primary surname, given name and person ID using the database collation.

The response contains `items`, `total`, `page`, `per_page`, `total_pages`. The same totals are in the `X-WP-Total` and `X-WP-TotalPages` headers. An empty or out-of-range page returns an empty `items` array; an unknown/empty tree returns zero visible results.

Each summary has `id`, `batch`, `name`, `given`, `surname`, `gender`, `url`, `birth` and `death`. Each date/place object has `date` (the site's formatted display date), `date_gedcom` (the original genealogical date), `date_iso` (ISO representation when the existing date converter can express an exact date) and `place`. Approximate/range dates keep their GEDCOM expression without inventing an exact ISO date. Empty or hidden values are empty strings. IDs must always be used together with their batch number.

## Person card

`GET /persons/1/I13`

The URL contains the tree number and the person's GEDCOM ID. IDs use letters, digits, `_` or `-`, up to 100 characters. The same `I13` in another tree is a different person.

The card includes the summary fields and:

- `facts`: event objects with `type`, `date`, `date_gedcom`, `date_iso`, `place`, `description` and `cause`;
- `biography`: plain text, with HTML tags removed;
- `photos`: distinct image URLs from that person's page shortcode(s);
- `relations`: `parents`, `children` and `spouses`, each an array of visible person IDs in the same batch.

This is a deliberate data representation, not a raw database export or a copy of rendered page HTML. It does not expose internal IDs, private placeholders, source records or media files that are not attached through the person's page.

## Tree fragment

`GET /tree?batch=1&root=I13&generations=3&direction=ancestors`

| Parameter | Default | Meaning |
|---|---|---|
| `batch` | `1` | Tree number |
| `root` | required | Visible person's GEDCOM ID |
| `generations` | `3` | Maximum number of parent/child steps from the root, 0–8 |
| `direction` | `ancestors` | `ancestors`, `descendants` or `both` |
| `include_spouses` | `false` | Add visible spouses as leaf nodes after traversing parents/children |
| `max_nodes` | `200` | Maximum returned nodes including root/spouses, 1–500 |

Response fields: `batch`, `root`, `direction`, `generations`, `nodes`, `edges`, `truncated`.

Nodes are person summaries with `distance`, the number of traversal steps from the root. Spouses added as leaves receive their partner's distance; their own ancestors/descendants are not expanded. With `both`, breadth-first traversal can reach siblings through a shared parent. A visited set prevents cycles and repeated nodes.

Edges have `type`, `source` and `target`. `parent_child` points from parent to child; `spouse` is an undirected pair emitted once. Only edges between returned visible nodes are included. Parent/child links follow the existing kinship graph; this initial response does not distinguish adoption/pedigree types.

`truncated` is true if the node budget prevented adding another visible node. It does not count hidden people and does not indicate that more generations exist beyond the requested depth. With zero generations and `include_spouses=false`, only the root is returned.

## Existing endpoints

- `GET /search?q=...` — suggestions over people and site posts.
- `GET /kinship?batch=1&a=I1&b=I2` — relationship calculation.
- `GET /kinship/people?batch=1&q=...` — calculator's person picker.
- `GET /index` — search index for authenticated users.

The picker also accepts batch 0 to search across trees. Each suggestion includes its batch. Search suggestions stay compact. Full results, highlights and archive sections are provided by the search results shortcode.

## Relationship queries in 5.0.0

Enable the relationship block in RootsPersona settings. These two POST routes are read-only and return private, non-cacheable results. Do not log request bodies containing family IDs. A visitor’s “This is me” selection lives in browser storage and does not confer access rights.

- POST /kinship/labels accepts batch, me and ids (one to twenty person IDs in the same tree). The response maps visible IDs to translated terms. Missing, inaccessible and unrelated people have no label.
- POST /kinship/filter accepts batch, root, relation and optional kind. Values for relation are family, blood, ancestors, descendants, siblings, cousins and spouses. The selected person is excluded. The family graph includes spouses. The blood option follows parent and child links as recorded, which may include adoption.
- Use side M or F for the first parent on a branch. Depth 0 means all generations. For ancestors and descendants, use depth 1–40 with exact true for a single generation. Pass q, rp_place, rp_from and rp_to as strings. Year limits are inclusive.
- The default kind people uses page numbers starting at 1 and returns up to 20 items plus total, page, pages and reference. Photo, document and story searches use kind photo, document or story, cursor 0 and the next cursor from the response. A null next ends the list. At most 96 candidates are examined per request. A long run of inaccessible records can hide later matches.
- Archive matches require person tags. Story matches require explicit subject or mention links. Setting transcripts to true includes existing transcriptions for queries of at least three characters. Items include up to three matched names with relationship labels.

Example request body for grandparents of a person in tree 1

~~~json
{"batch":1,"root":"I1","relation":"ancestors","depth":2,"exact":true,"kind":"people"}
~~~

The tree consistency report is restricted to administrators in Tools → RootsPersona. It has no public REST endpoint.

## Development checks

`dev/tests/rest-api.php` is a WP-CLI regression test for a dedicated local installation with database name `rp_book_validation` and the bundled 20-person demo family. It refuses other databases/environments, requires InnoDB tables, and rolls back its temporary changes. Do not run it against a real family site. Example from that installation:

```sh
wp eval-file wp-content/plugins/rootspersona/dev/tests/rest-api.php
```

The `dev/` tools are kept in git and are not included in WordPress.org releases.


## Core WordPress REST privacy

RootsPersona also applies the current viewer's persona visibility to core WordPress REST post/page collections and search (including totals), direct items, revisions, autosaves, comments and oEmbed. A restricted item returns the same neutral 404 as a missing item. Registered REST post-type bases are resolved from WordPress rather than assuming that all personas are pages. Requests to edit a persona remain available to administrators with the WordPress edit capability. An editor or subscriber cannot bypass genealogy privacy with context=edit.

Embedded responses are filtered too. Public child-page metadata uses a neutral ID link if the normal permalink would contain a hidden ancestor's slug. Viewer-dependent core responses carry private/no-store and Cookie/Authorization cache variation headers. An external cache must respect these headers; previously cached public responses need to be purged after deployment.

REST descriptions of attachments whose WordPress parent is a restricted persona are excluded. This does not make the underlying media file private. Unattached/shared media cannot safely be classified from post_parent alone. A fully private media feature requires protected storage for originals and all generated sizes, authorization on every download, and removal of the earlier public copies and caches. Names deliberately copied into public prose or third-party API responses remain outside this core REST filter.

Explicitly marked private Media Library items are also filtered independently of their parent. Their originals and known generated sizes are served through authenticated delivery from storage outside the public directory; see [private-media.md](private-media.md) for access modes, migration, backups and limits. Unmarked media and third-party copies are not made private automatically.
