---
title: Locations & Proximity Search
parent: Developer Reference
nav_order: 12
---

# Locations & Proximity Search
{: .no_toc }

Requires the [As the Crow Flies](https://wordpress.org/plugins/as-the-crow-flies/) plugin.

HyperTaxonomy ships a built-in integration with the As the Crow Flies plugin. As the Crow Flies attaches physical locations to taxonomy terms and provides radius-based proximity search. The integration is defined in `includes/integrations/class-atcf-integration.php` and turns on automatically whenever As the Crow Flies is active, with no configuration.

Locations of a hidden term are left out for viewers who can't see it: As the Crow Flies skips locations whose term doesn't resolve, and `get_term()` doesn't resolve a hidden term for them.

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## Detection

The integration class checks `class_exists( 'ATCF_Distance' )` on `plugins_loaded`. Hooks that depend on As the Crow Flies are registered only while it is active. The `[htax_distance_field]` shortcode is registered unconditionally so the tag is recognized in page content at all times; if the plugin is inactive when the shortcode renders, site administrators see a notice and other users see nothing. A submitted distance field is dropped from the query, at any level of field groups, when As the Crow Flies is inactive or its `taxonomy` has no locations enabled; the rest of the form's conditions apply as usual.

## [htax_distance_field] Shortcode

Registered by `HyperTaxonomy_ATCF_Integration::register_distance_shortcode()` (handler `render_distance_shortcode()`). When the form is submitted, the integration hooks `htax_pre_search_fields` to intercept the field before the SQL query runs and replace it with a resolved list of matching term IDs.

**Location resolution order:**
1. JS-provided coordinates (`_atcf_lat` / `_atcf_lng` POST/GET params, populated by the geolocation button JS)
2. When the visitor typed a postal code: its centroid (`ATCF_Distance::get_term_ids_within_radius()`) — a typed place always wins over the sources below
3. Otherwise `atcf_get_visitor_location()`: CDN location headers, IP geolocation, then the As the Crow Flies fallback location

The search widget JS injects `_atcf_lat` / `_atcf_lng` hidden fields into the form on init and populates them when the user activates the crosshair geolocation icon. The icon sits inside the postal code input (right edge); clicking it requests browser geolocation, reverse-geocodes the result to a postal code or city name via `window.atcfGeo.reverseGeocode`, populates the input with that label, and turns gray. If the user subsequently edits the input, the icon reactivates and the stored coordinates are cleared. All icon lifecycle logic is handled by `window.atcfGeo.initGeoBtn` (exposed by As the Crow Flies' `frontend.js`); the HyperTaxonomy search widget only provides the `onSuccess`/`onReset` callbacks that write to the hidden fields.

The `_atcf_lat` / `_atcf_lng` fields are read by `near:me` PowerSearch queries, so a page that has both a search widget and a PowerSearch block can share the resolved coordinates automatically.

`htax_allowed_field_types` is also hooked to add `'distance'` to the accepted field type list.

Full attribute reference: see [[htax_distance_field]](../user-guide/search-widget.html#htax_distance_field--location-based-distance-filter) in the User Guide.

The `expand` attribute (`all` / `none` / comma-separated `container,hierarchy,redirect`) is available on all search widget field types — `[htax_pills_field]`, `[htax_checklist_field]`, `[htax_hidden_field]`, and `[htax_distance_field]`. It controls which `relationship_type` values are included in the `wp_htax_search_terms` lookup for that field. Normalization is handled by `HyperTaxonomy_Search_Widget::normalize_expand_types()` at query time; `[htax_distance_field]` passes the raw value through unchanged when resolving term IDs.

## Location Data in REST Responses (`htax_locations`)

While As the Crow Flies' [**Share location data**](https://hypertaxonomy.org/as-the-crow-flies/user-guide/locations-settings.html#advanced) setting is on, term REST responses include an `htax_locations` field for terms with locations. It is available on both individual term responses and peer collection responses (when `htax_locations` is requested in `_fields`). The field is computed by `ATCF_REST_API::format_term_locations( int $term_id )`, which is owned by As the Crow Flies and caches results per term ID for the lifetime of the request.

```json
"htax_locations": [
  {
    "@type": "schema:Place",
    "schema:name": "Main Office",
    "schema:address": {
      "@type": "schema:PostalAddress",
      "schema:streetAddress": "123 Main St",
      "schema:addressLocality": "San Francisco",
      "schema:addressRegion": "CA",
      "schema:postalCode": "94103",
      "schema:addressCountry": "US"
    },
    "schema:geo": {
      "@type": "schema:GeoCoordinates",
      "schema:latitude": 37.7749,
      "schema:longitude": -122.4194
    }
  }
]
```

Fields within each entry are sparse — only keys with non-empty values are included. `schema:geo` is absent when lat/lng are not set. This data is exposed for peer sites and linked-data consumers; cross-site term matching by location is handled separately via normalized-address URIs (see [Normalized-Address URIs for Cross-Site Term Matching](#normalized-address-uris-for-cross-site-term-matching) below).

## PowerSearch Proximity Operator (near:)

`htax_parse_search_query()` recognizes proximity operators in PowerSearch queries and in the search widget's text field:

| Syntax | Reference point |
|---|---|
| `near:taxonomy:slug[/r]` | All As the Crow Flies locations of the named term, plus its WordPress descendants and HyperTaxonomy inclusions; the taxonomy must be location-enabled |
| `near:X[/r]` | X checked against the configured country's postal format (uppercase). Match&nbsp;→ postal centroid; no match&nbsp;→ slug lookup across all location-enabled taxonomies |
| `near:me[/r]` | User location — see `get_user_location()` below |
| `-near:...` | Negation — excludes posts whose terms are in range |

Location-enabled taxonomies are the public taxonomies enabled in As the Crow Flies settings. `near:X` with an ambiguous value (e.g. `near:ny`) tries the postal format first, then falls back to slug lookup — `near:ny` finds and ORs all terms with slug `ny` across the location-enabled taxonomies. The radius `r` is in the site's As the Crow Flies distance unit (`atcf_distance_units`, miles or km), and defaults to 10.

**Country context** — the `near_country` attribute on `[htax_power_search]` (default `'US'`) or the [HT PowerSearch block](../user-guide/powersearch.html#ht-powersearch-block) controls which country's postal format is used for disambiguation and centroid lookup. Example: `[htax_power_search near_country="CA"]` makes `near:H3H2A9` look up a Canadian centroid.

A post passes `near:` when at least one of its terms in a location-enabled taxonomy has a location in range; posts whose location is unknown (no such terms, or none with a location) do not pass.

Multiple positive `near:` clauses are unioned regardless of the search's AND/OR mode; unresolvable clauses are ignored. `-near:` clauses always remove in-range posts. When As the Crow Flies is inactive, `near:` clauses are ignored, and so is a `near:taxonomy:slug` whose taxonomy has no locations enabled, without a notice; they never reach FULLTEXT.

**Location-only searches** — a PowerSearch query with no search words, only `near:` tokens, returns every indexed, published post with a location in range (a `near:` whose location is unknown is ignored, as in any search, leaving every post). Relevance is the distance score from the `htax_search_proximity_relevance` filter, so the default order (`relevance:desc,date:desc`) is nearest first, then newest first among equal distances. A configured `orderby` (shortcode/block attribute, form setting, or `htax_orderby`) replaces that default as for any search. Text score thresholds (`min_score` etc.) don't apply.

## Proximity search scoring

`htax_search_proximity_relevance` (filter)

```php
add_filter( 'htax_search_proximity_relevance', function( string $sql, array $proximity, string $post_column ): string {
    // Return an SQL expression scoring the post for a location-only search ('0' = none).
    return $sql;
}, 10, 3 );
```

The As the Crow Flies integration returns `1 / (1 + d)` per post, `d` being the distance in km from the nearest reference point to the nearest location among the post's in-range terms (a correlated `MAX(CASE term_taxonomy_id …)` subquery over `term_relationships`). Same SQL rules as `htax_search_proximity_where`: no `%` characters.

## Proximity search condition

`htax_search_proximity_where` (filter)

Fired by PowerSearch (`perform_indexed_text_search()`) when the query contains `near:` tokens. The search widget's text field doesn't take `near:` (its forms use `[htax_distance_field]`), so it doesn't fire this filter. The returned SQL condition is added to the query's WHERE clause, before ORDER BY / LIMIT, so pagination and result totals reflect it. The As the Crow Flies integration builds the location condition through this filter; other callbacks can add conditions of their own.

```php
add_filter( 'htax_search_proximity_where', function( string $where, array $proximity, string $post_column ): string {
    // $where       — condition from earlier callbacks ('' = none); keep it (AND yours onto it)
    // $proximity   — parsed near: clauses from htax_parse_search_query()
    // $post_column — SQL expression for the post ID column, e.g. 'pt.post_id'
    // Return a condition without a leading AND, or '' for no constraint. The SQL is
    // passed through $wpdb->prepare() later, so it must contain no % characters —
    // interpolate integers and esc_sql() strings.
    return $where;
}, 10, 3 );
```

Each `$proximity` element:
```php
[
    'negated'       => bool,
    'location_type' => 'me' | 'term' | 'postal_code',
    'taxonomy'      => string|null,   // set for location_type='term'
    'term_slug'     => string|null,   // set for location_type='term'
    'postal_code'   => string|null,   // set for location_type='postal_code'; may be slug — resolution deferred
    'country'       => string,        // ISO 3166-1 from near_country (default 'US')
    'radius'        => float,         // in the ATCF distance unit (atcf_distance_units)
]
```

**Note on `postal_code` / slug disambiguation:** `location_type='postal_code'` is set whenever the value has no colon and is not `me`. The actual resolution (postal format check&nbsp;→ centroid vs. slug lookup) happens in `resolve_reference_points()`, not at parse time, so the raw value is preserved as-is.

## Current visitor's location

`HyperTaxonomy_ATCF_Integration::get_user_location()`

Public static helper that resolves the current user's location for use in `near:me` queries or custom filters:

```php
$loc = HyperTaxonomy_ATCF_Integration::get_user_location();
// Returns ['lat' => float, 'lng' => float, 'source' => 'browser'|'cdn'|'ip'|'fallback'] or null
```

It returns `atcf_get_visitor_location()` from As the Crow Flies — the single location chain its own shortcodes and blocks use too: browser coordinates sent with the request (`_atcf_lat` / `_atcf_lng`), CDN location headers, IP geolocation, then that plugin's **Fallback location** setting. The search widget and PowerSearch scripts get the browser coordinates when a query contains `near:me` (`assets/js/htax-geo.js`: `HTAX_Geo.wantsLocation( text )`, and `HTAX_Geo.get()`, which delegates to As the Crow Flies' `atcfGeo.getBrowserLocation()` — the current position, otherwise the last one the browser gave, remembered for 7 days). In POST mode the coordinates are added to the form, so they travel in the results-page token and every page uses the same location.

When a `near:` clause can't be resolved, or `near:me` falls back to the fallback location, the integration records a visitor-facing message with `htax_add_search_notice()` (see [Search Ranking & Notices&nbsp;→ Search Notices](search-ranking.html#search-notices)).

## Terms within range of points

`HyperTaxonomy_ATCF_Integration::get_in_range_term_ids( $ref_points, $radius_km, $taxonomy = '' )`

Public static helper that returns term IDs in `$taxonomy` whose As the Crow Flies locations are within `$radius_km` of any of the given `[[lat, lng], ...]` reference points. Useful for building custom pre-query distance filters:

```php
$ref = [[45.52, -122.68]]; // Portland OR
$term_ids = HyperTaxonomy_ATCF_Integration::get_in_range_term_ids( $ref, 16.09, 'post_tag' ); // ~10 miles
```

## As the Crow Flies functions HyperTaxonomy uses

The integration calls these As the Crow Flies functions, which are documented with the rest of that plugin's API in its [PHP API](https://hypertaxonomy.org/as-the-crow-flies/developer-reference/php-api.html):

- `ATCF_Distance::get_term_ids_within_radius()` and `ATCF_Distance::get_locations_within_radius()` — the distance searches behind `near:` and the distance field.
- `atcf_get_visitor_location()` — the visitor's location for `near:me`.
- `ATCF_Distance::get_centroid()` and `ATCF_Distance::postal_code_format()` — resolving and validating postal codes in `near:` tokens.
- `ATCF_Locations::get_by_term_id()` — a term's locations for the `htax_term_locations` filter, mapped to that filter's keys.
- `ATCF_Locations::get_aggregated()` — a term's locations across its archive scope, with HyperTaxonomy's hidden terms excluded and its inclusions added.
- `ATCF_REST_API::format_term_locations()` — the `htax_locations` REST field. HyperTaxonomy calls it behind a `method_exists()` check, since As the Crow Flies may be inactive.

## Normalized-Address URIs for Cross-Site Term Matching

Cross-site matching of peer/FOAF terms by physical location works through **shared-identifier (URI) matching** — the same mechanism TermConnect uses for knowledge-base identifiers (Wikidata, GeoNames, LCSH) and TermConnect Social handles.

As the Crow Flies exposes a **normalized address** per location (country + postal code + normalized address line + secondary key, such as `unit 200` for a suite) via `ATCF_Locations::get_normalized_addresses()`. HyperTaxonomy's As the Crow Flies integration bridges this into TermConnect by contributing a **normalized-address URI** — e.g. `urn:atcf:place:US:62704:123%20main%20street`, or `urn:atcf:place:US:62704:123%20main%20street:unit%20200` when there is a suite — to the term's `_tconn_uris` index through TermConnect's `tconn_index_extra_uris` filter. Different suites of one building therefore get different URIs and don't match, while one suite gets the same URI however it was written (“Suite 200” or “#200”, at the end of line 1 or on line 2).

Because the URI is derived from the normalized address rather than the term slug or label, the same place matches across sites even when the terms have different slugs and labels. As the Crow Flies itself stays unaware of TermConnect; HyperTaxonomy — which integrates with both — does the bridging.

A normalized-address URI lets anyone who knows an address ask a site whether it has a term there, so As the Crow Flies gives the addresses only while its [**Share location data**](https://hypertaxonomy.org/as-the-crow-flies/user-guide/locations-settings.html#advanced) setting is on, the same setting that puts `htax_locations` in REST responses, and only for taxonomies it is enabled for. When that setting changes (`atcf_location_sharing_changed`), or As the Crow Flies is activated or deactivated, all terms with locations are refreshed in the background (cron event `htax_refresh_term_locations`, 200 terms per run): their URI indexes are rebuilt, and `htax_term_locations_changed` fires for each, so plugins caching published locations, such as WP-SKOS, clear them. When the taxonomies As the Crow Flies is enabled for change, the terms with locations in the taxonomies turned on or off are refreshed the same way.

TermConnect looks up shared URIs across all of a peer's taxonomies, so a tag on one site can match a Location term on another. Terms at the same address are related but not necessarily the same thing (a building, an organization in it, an event held there), so HyperTaxonomy counts an address match at half the weight of a slug or Wikidata match in peer post ranking, through TermConnect's `tconn_identifier_match_weight` filter.

## JavaScript Event

As the Crow Flies' admin term list script fires a jQuery event when it adds its location filter to the screen, passing the filter's container:

```javascript
jQuery( document ).on( 'atcf:termFilterInserted', function( e, $container ) {
    // $container — jQuery object for ATCF's filter elements
} );
```

HyperTaxonomy listens for it to move the filter into its own filter row. `[htax_distance_field]` doesn't fire any event.
