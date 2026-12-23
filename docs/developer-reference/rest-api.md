---
title: REST API
parent: Developer Reference
nav_order: 9
---

# REST API
{: .no_toc }

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## `X-HyperTaxonomy` response header

When the **HyperTaxonomy Presence Header** setting is on (the default), HyperTaxonomy adds an `X-HyperTaxonomy: {version}` header to every WordPress REST API response. Peer sites use it to detect HyperTaxonomy (e.g. via `HEAD /wp-json/`) without a dedicated discovery endpoint.

Can be disabled under **[Settings&nbsp;→ HyperTaxonomy&nbsp;→ Advanced](../user-guide/plugin-settings.html#advanced-tab)&nbsp;→ HyperTaxonomy Presence Header**. Disabling opts this site out of peer discovery entirely — remote TermConnect installs will not detect HyperTaxonomy and will not attempt scored requests or vocabulary sync.

## Term endpoint enrichment

HyperTaxonomy hooks `rest_prepare_{taxonomy}` for all public `show_in_rest` taxonomies. All HyperTaxonomy fields respect the standard WordPress REST `_fields` parameter — if a caller supplies `_fields`, only the requested fields are computed (unrequested fields are skipped, not just stripped). `htax_includes` and `htax_synonyms` can be disabled site-wide under **Settings&nbsp;→ HyperTaxonomy&nbsp;→ Advanced&nbsp;→ Term Inclusion Relationships**. `htax_relationships` is additionally disabled when either **Term Inclusion Relationships** or **Custom Term Relationships and Relationship Types** is off.

The following fields are available. All can be requested via `_fields`; availability on individual vs. peer collection responses is shown:

| Field | Individual | Peer collection | Notes |
|-------|-----------|-----------------|-------|
| `htax_is_hidden` | ✓ | ✓ | Only for viewers allowed to see hidden terms |
| `htax_icon` | ✓ | ✓ | Icons feature must be enabled |
| `htax_redirect` | ✓ | ✓ | Redirects must be enabled; absent when the target is hidden |
| `htax_includes` | ✓ | ✓ | Gated by Term Inclusion Relationships setting; hidden terms left out for everyone |
| `htax_synonyms` | ✓ | ✓ | Gated by Term Inclusion Relationships setting; hidden terms left out for everyone |
| `htax_locations` | ✓ | ✓ | Requires As the Crow Flies, with [**Share location data**](https://hypertaxonomy.org/as-the-crow-flies/user-guide/locations-settings.html#advanced) on |
| `htax_relationships` | ✓ | ✓ | Storage-only custom types only; gated by Custom Term Relationships and Relationship Types setting; hidden terms left out for everyone |

Collection endpoints (`GET /wp/v2/{taxonomy}?slug=…`) without the `X-HyperTaxonomy` header get none of these fields, and neither do individual requests sent with `_locale=user`, as the block editor sends them (the editor reads HyperTaxonomy data from its own endpoint).

These fields are also how TermConnect reads relationships from peer sites (see its [relationship delegation](https://hypertaxonomy.org/termconnect/user-guide/shared-vocabularies.html#relationship-delegation)), matching terms by slug and using each included term's `strength` and `synonym` flag. Tools that read term meta rather than REST (GraphQL plugins, page builders) get largely the same relationships as term IDs from the [computed term meta keys](term-meta.html); see [how the two compare](term-meta.html#how-the-keys-compare-with-the-rest-fields). With **Settings&nbsp;→ HyperTaxonomy&nbsp;→ Advanced&nbsp;→ Term Meta in REST** on, those keys are also in each term's `meta` object, in every term response, collections included, with or without the `X-HyperTaxonomy` header (see [In REST responses](term-meta.html#in-rest-responses)).

## Peer collection requests (`X-HyperTaxonomy` request header)

When a request includes the `X-HyperTaxonomy` header, HyperTaxonomy treats it as a peer site request. All fields in the table above are available on peer collection responses when requested in `_fields`. Callers should include only the fields they need.

TermConnect `_fields` per request type:
- **Vocabulary sync** — `id,slug,name,parent,description,link,htax_redirect` (identifiers come from TermConnect's own `tconn_links` field)
- **Relationship sync** — `id,slug,htax_includes,htax_relationships,htax_redirect`

**`htax_includes`** in peer responses: WP children (hierarchical) + all inclusion-based relationships (built-in `includes` and custom `core_type = 'includes'`), as term stubs. Each stub carries a `strength` — the relationship's explicit weight (hierarchy weight for WP descendants, container weight for inclusions) — so consumers can weight included terms exactly as HyperTaxonomy's own index does. Gated by the **Term Inclusion Relationships** setting.

**`htax_relationships`** in peer responses: effective outbound storage-only custom relationships (`core_type = null`, non-private). Format: `[{ relationship_type, target_term_id, target_slug, target_taxonomy }]`, the same entries as [`GET htax/v1/term/{id}/relationships`](#relationship-type-endpoints-htaxv1). Inclusion-based types excluded (they travel via `htax_includes`); related terms in taxonomies that are not publicly viewable are left out. Disabled if either **Term Inclusion Relationships** or **Custom Term Relationships and Relationship Types** is off — this prevents sync failures caused by relationship rows that reference type definitions the receiving site cannot register.

**`htax_locations`** in peer responses: Schema.org Place objects with address and optional geo coordinates. Same structure as individual response. Format: `[{ "@type": "schema:Place", "schema:name": "...", "schema:address": {...}, "schema:geo": {...} }]`. Left out while As the Crow Flies' **Share location data** setting is off.

## Scored post collection (`GET /wp/v2/posts`)

HyperTaxonomy extends the standard WordPress post collection endpoint with term-based scoring. This is the mechanism TermConnect uses to fetch relevance-ranked posts from peer sites running HyperTaxonomy (see its [Peer Fetch API](https://hypertaxonomy.org/termconnect/developer-reference/peer-fetch-api.html)).

**Query parameters** (all optional; none applied unless `htax_includes` is present):

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `htax_includes[{primary_id}]` | comma-separated int | — | Map of local primary term ID&nbsp;→ comma-separated list of IDs to include. Keys are primary terms; values are the IDs that count as a match for that primary term (the term and its inclusions). Multiple primary terms = multiple keys. |
| `htax_match` | `any` \| `all` | `any` | `any`: return posts matching at least one primary term. `all`: return only posts that match at least one ID in every primary group (AND mode). |
| `htax_term_weights[{term_id}]` | float | `1.0` | Per-term score weight, keyed by any term ID appearing in `htax_includes` (primary or included). The requester computes these from its own per-taxonomy relevance weights (e.g. direct, container) and sends them so the peer scores by the *requester's* weighting without knowing its relationship structure. Terms without an entry default to `1.0`. |
| `htax_expand` | `0` \| `1` | `0` | When `1`, the peer also matches the requested terms through its *own* relationship graph (not just direct assignments), surfacing more of its content; non-direct matches to a primary term are discounted by `0.6`. When `0`, only direct term assignments count. |

**Scoring formula:** for each post, take the best matched weight per requested term (with the expand discount applied to non-direct primary matches when `htax_expand=1`), sum those, and divide by the sum of the primary-term weights, clamped to 1.0. Results are ordered by score descending. The standard `tags=`/`categories=` params remain active and AND with the scored filter.

**Response fields on each post object** (available via `_fields`):

| Field | Type | Description |
|-------|------|-------------|
| `htax_score` | float \| null | Relevance score 0–1, or null if this post was not scored. |
| `htax_matched_term_slugs` | string[] \| null | Remote slugs of the primary terms that contributed to this post's score, or null if not scored. These are the slugs as they appear on the remote (peer) site. |
| `tconn_term_peers` | object \| null | Registered by TermConnect (when active). Per-term peer connection data for all terms on the returned posts; used by TermConnect for FOAF peer discovery without a separate term lookup round-trip. See [TermConnect's REST API](https://hypertaxonomy.org/termconnect/developer-reference/rest-api.html#post-endpoints). |
| `htax_term_strengths` | object \| null | **Opt-in — request explicitly via `_fields`.** Map of the post's directly-assigned term IDs&nbsp;→ association strength (0–1, how central each term is to the post, from the strength model selected in Settings&nbsp;→ Search; terms that model hasn't scored are omitted). Keyed by the term IDs the post already lists natively, so it adds the strength without duplicating term data. Hidden terms are left out for everyone. `null` unless requested (the per-post index lookup runs only when the field is named in `_fields`). |

**Example request** (two primary terms, any-match, per-term weights, peer expansion on):

```
GET /wp-json/wp/v2/posts
  ?htax_includes[42]=42,101,102
  &htax_includes[55]=55,201
  &htax_match=any
  &htax_term_weights[42]=1.0
  &htax_term_weights[55]=1.0
  &htax_term_weights[101]=0.7
  &htax_term_weights[201]=0.7
  &htax_expand=1
  &_fields=id,title,link,htax_score,htax_matched_term_slugs
  &per_page=20
  &orderby=score
```

`orderby=score` only takes effect when `htax_includes` is present; without it the value is accepted but ignored, and posts come in the default date order.

## Term Group filter for post collections (`htax_filter_groups`)

Post collection requests for any post type in the REST API (for example `GET /wp/v2/posts`) accept `htax_filter_groups`: comma-separated [Term Group](../user-guide/term-groups.html) IDs. Only posts with a term from one of the groups, or their subgroups, are returned, as with the [HT Term Group Filter](../user-guide/archive-controls.html#gutenberg-block-extensions) on Query Loop and Latest Posts blocks. The Query Loop block's editor preview sends it so the preview matches the page.

The parameter only applies for users who can `edit_posts`; for anyone else it is ignored.

```
GET /wp-json/wp/v2/posts?htax_filter_groups=12,15&per_page=5
```

## Relationship type endpoints (`htax/v1`)

Two read-only endpoints under the `htax/v1` namespace expose relationship type definitions and term relationships for peer syncing. Both are public (no authentication required). The namespace's other routes (`/suggested-tags`, `/term-meta`) serve the block editor and require the right to assign terms in the requested taxonomy (`/suggested-tags` also requires edit access to the post).

**`GET /wp-json/htax/v1/relationship-types`**

Returns locally-owned relationship type definitions. Remote-delegated and private types are always excluded. **Inclusion-based custom types** (`core_type = "includes"`) are excluded by default — they travel via `htax_includes` in the peer collection response. Pass `include_inclusion_based=1` to include them when the full type vocabulary is needed; it is ignored while the **Term Inclusion Relationships** setting is off. Each entry includes a `namespace` field:

| Field | Description |
|-------|-------------|
| `slug` | Type slug |
| `namespace` | `https://hypertaxonomy.org` for built-in types; `home_url()` for local custom types |
| `label` | Forward label |
| `inverse_label` | Reverse label (empty string if none) |
| `core_type` | `"includes"` for inclusion-based; `null` for plain custom |
| `show_in_ui` | Whether the type appears in term edit screens |
| `symmetric` | Whether the relationship is directionless |
| `source_taxonomies` | Allowed source taxonomies (empty = any) |
| `target_taxonomies` | Allowed target taxonomies (empty = any) |

Built-in types and locally created or promoted types are included. A remote-delegated type (`source_site` set) is available at its originating site's endpoint instead.

**`GET /wp-json/htax/v1/term/{id}/relationships`**

Returns effective (group-expanded) outbound custom relationships for a term. Built-in and private types are always excluded. Inclusion-based custom types are excluded by default — they already appear in `htax_includes` in the peer collection response. Pass `include_inclusion_based=1` to include them as named entries alongside storage-only types; it is ignored while **Term Inclusion Relationships** is off, so inclusion data never bypasses that setting. Returns an empty array if the term has no matching relationships, or a 404 if the term ID does not exist or its taxonomy is not publicly viewable (unless the caller can manage that taxonomy's terms). Related terms in taxonomies that are not publicly viewable are left out.

Each entry:

```json
{
  "relationship_type": "wrote",
  "target_term_id": 42,
  "target_slug": "django",
  "target_taxonomy": "post_tag"
}
```

**Privacy.** Mark a type private in **Terms&nbsp;→ Term Relationship Types&nbsp;→ Local Relationship Types&nbsp;→ Edit&nbsp;→ Private** to exclude it and all its relationship rows from both endpoints. Private types remain fully functional locally.

Both endpoints can be disabled entirely under **Settings&nbsp;→ HyperTaxonomy&nbsp;→ Advanced&nbsp;→ Custom Term Relationships and Relationship Types** — the routes are not registered when this is off.

## Hidden terms and REST

A hidden term's own record follows the viewer's permissions:
- **Collection** (`GET /wp/v2/{taxonomy}`): excluded via the `exclude` parameter; unauthorized users never see them in lists.
- **Individual** (`GET /wp/v2/{taxonomy}/{id}`): returns `404 Term not found` for unauthorized users.
- Authorized users (determined by `htax_can_see_hidden_terms()`) see hidden terms normally and receive an `htax_is_hidden: true` field.

Relationship data leaves hidden terms out **for everyone**, editors included: `htax_includes`, `htax_synonyms`, `htax_relationships`, `htax_redirect` (a redirect to a hidden term shows no target), `htax_term_strengths`, and the related terms returned by `GET htax/v1/term/{id}/relationships`. These fields describe the public vocabulary, so every viewer gets the same answer and responses can be cached and shared. Editors see hidden relationships in wp-admin. The [computed term meta keys](term-meta.html) follow the same rule.
