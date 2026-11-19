---
title: Archive & Results Controls
parent: User Guide
nav_order: 9
---

# Archive & Results Controls
{: .no_toc }

Sort and filter controls for archives, post lists and search results, and the HyperTaxonomy filter added to the Query Loop and Latest Posts blocks. For theme code that renders these controls from PHP or listens to their JavaScript events, see [Sort & Filter Controls](../developer-reference/sort-filter-controls.html).

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## [htax_sort_order_options]

A standalone pill-based sort order selector. Users can add, remove, reorder, and toggle the direction of sort criteria. Primarily used on archive pages (where changing the sort order navigates to a new URL) or inside `[htax_search_form]` (where it submits the form with the updated order).

| Parameter | Description | Default |
|-----------|-------------|---------|
| `fields` | Comma-separated field slugs to offer, in display order. Valid: `date`, `modified`, `title`, `author`, `comment_count`, `last_comment`, `last_activity`, `ID`, `relevance` | `date,modified,title,author,comment_count` |
| `state` | Initial state: `expanded` or `collapsed` | `expanded` |
| `action` | What happens when sort changes: `navigate` (rewrites URL with `?htax_orderby=…`), `submit` (submits ancestor `<form>`), or empty (fires `htax:sort-change` event only) | `navigate` |
| `default` | Initial value, e.g. `date:desc,title:asc`. For `action="navigate"`, auto-populated from `?htax_orderby=` in the current URL when empty | — |
| `input_name` | `name` attribute on the hidden value input | `htax_orderby` |
| `text_collapsed` | Toggle button label when collapsed | `Sort` |
| `text_expanded` | Toggle button label when expanded | `Sort` |
| `class` | Additional CSS classes on the root element | — |

Fields already in `default` appear as active pills on first load; remaining fields are available to add. When all fields have been added the `+` button is hidden.

**Archive use (navigate mode):**
```
[htax_sort_order_options fields="date,modified,title" action="navigate"]
```
Place anywhere on an archive template. Changing the sort order appends `?htax_orderby=field:dir,…` to the URL and navigates. The archive query automatically applies the sort. All the fields above work on archives. `relevance` ranks posts by how central this archive's term is to them.

**Inside a search form (submit mode):**
```
[htax_search_form ajax="" orderby="relevance:desc,date:desc"]
    [htax_pills_field ...]
    [htax_sort_order_options fields="relevance,date,title" action="submit" state="collapsed"]
    [htax_search_submit text="Search"]
[/htax_search_form]
```

---

## HT Sort Order Options Block

The **HT Sort Order Options** Gutenberg block is the block-editor equivalent of `[htax_sort_order_options action="navigate"]`. It is designed for FSE (Full Site Editing) archive and search templates where you want to give visitors a sort control without a shortcode.

![The HT Sort Order Options block in the editor: the block's preview pane open from the inserter, the sort control as visitors see it, with the default sort as pills and the other offered fields in the open picker, below the context notice, and its Sort Fields and Display settings](../assets/images/screenshots/sort-order-options-block.png)

Find it in the block inserter under **HyperTaxonomy&nbsp;→ HT Sort Order Options**, or search for "hypertaxonomy".

**When it renders:** The block only produces output on HyperTaxonomy-enabled taxonomy archives (category, tag, or custom taxonomy) and on WordPress search results pages — the two contexts where the `?htax_orderby=` URL parameter is consumed. On any other page type the block renders nothing.

**Inspector panels:**

*Sort Fields* — Check or uncheck each field to include in the picker. Available fields: Date, Modified, Title, Author, Comments, Latest Comment, Latest Activity, Relevance, ID. Display order follows the canonical field order regardless of the order you check them.

*Display* — Set the initial state (expanded or collapsed), a default sort value (e.g. `date:desc`), custom button labels for the collapsed and expanded states, and an additional CSS class.

**Action mode:** Always `navigate`. Changing the sort order rewrites the current URL with `?htax_orderby=…` and navigates. For `submit` mode (search forms) or event mode (AJAX post lists) use the `[htax_sort_order_options]` shortcode directly.

**In the editor:** the block shows the sort control as visitors see it: the default sort as pills, and the other offered fields in an open picker, as after clicking **+**.

**Context notice:** When editing in the block editor on a regular post or page (not an FSE archive/search template), the block canvas shows an info notice reminding you that it will only render in the appropriate context. No notice is shown when editing a valid FSE template.

---

## Filter Options Panel

A collapsible filter panel that lets visitors narrow results by taxonomy terms, date range, or author. Works on term archives, post list shortcodes, and search result containers.

### [htax_filter_options] — Full Form

Wrap child filter shortcodes inside `[htax_filter_options]` to create a filter panel:

```
[htax_filter_options action="navigate" state="collapsed" label="Filter"]
    [htax_filter_terms taxonomy="post_tag" label="Tags" match="any" primary="true"
        include_group_options="3"]
    [htax_filter_terms taxonomy="category" label="Categories" match="any"]
    [htax_filter_date_published label="Date" type="range"]
    [htax_filter_author label="Author"]
[/htax_filter_options]
```

**`[htax_filter_options]` parameters:**

| Parameter | Description | Default |
|-----------|-------------|---------|
| `action` | What happens when a filter changes: `navigate` (rewrites URL with `?htax_filter[…]`), `submit` (submits ancestor `<form>`), or empty (fires `htax:filter-change` event for AJAX targets) | `navigate` |
| `state` | Initial state: `expanded` or `collapsed` | `expanded` |
| `label` | Toggle button label | `"Filter"` |
| `text_collapsed` | Button label when collapsed (defaults to `label`) | — |
| `text_expanded` | Button label when expanded (defaults to `label`) | — |
| `class` | Additional CSS classes on the root element | — |

#### [htax_filter_terms]

Adds a term-based filter group. One `[htax_filter_terms]` per taxonomy per panel.

| Parameter | Description | Default |
|-----------|-------------|---------|
| `taxonomy` | Taxonomy slug (required) | — |
| `label` | Group label | taxonomy label |
| `type` | Display style: `pills` or `checklist` | auto (pills for flat, checklist for hierarchical) |
| `match` | Filter logic: `any` (OR), `all` (AND), `none` (NOT IN) | `any` |
| `primary` | `true` to mark as the primary filter | `false` (first `[htax_filter_terms]` is implicit primary) |
| `include_group_options` | Group IDs; limits option pool to terms from those groups | — |
| `exclude_group_options` | Group IDs; removes their terms from the option pool | — |
| `include_term_options` | Term IDs to force into the pool | — |
| `exclude_term_options` | Term IDs to force out of the pool | — |
| `include_groups` | Group IDs to pre-select in the initial state | — |
| `exclude_groups` | Group IDs to pre-select as excluded | — |
| `include_terms` | Term IDs to pre-select | — |
| `exclude_terms` | Term IDs to pre-select as excluded | — |

**Primary filter rules:**
- At most one `[htax_filter_terms]` may have `primary="true"`. If none is marked, the first one is treated as primary.
- With the inline `filters=` form on `[htax_post_list]`, the primary filter's initial selection also includes the list's `filter_terms`, and those terms are forced into the option pool even if the pool definition does not cover them.
- `primary="true"` is invalid with `match="none"` (silently demoted to non-primary).
- An empty selection is a no-op — removing all selected terms shows all posts. The exception is an AJAX search form with nothing entered: removing the last selection empties the results area.

**Archive term exclusion:** On a term archive page, the archive's own term is automatically excluded from the option pool for any `[htax_filter_terms]` whose `taxonomy` matches the archive's taxonomy. No explicit `exclude_term_options` needed.

#### [htax_filter_date_published] and [htax_filter_date_modified]

| Parameter | Description | Default |
|-----------|-------------|---------|
| `label` | Group label | `"Date"` / `"Modified"` |
| `type` | `range` (from/to date pickers) or `single` (exact date) | `range` |

Empty date fields = no-op (no restriction applied).

#### [htax_filter_author]

| Parameter | Description | Default |
|-----------|-------------|---------|
| `label` | Group label | `"Author"` |

The options are every author with a published post of the post type being listed: the list's `post_type` for the inline `filters=` form on `[htax_post_list]`, and every indexed post type otherwise. Empty selection = no-op.

### Inline Filter Panel (simplified form)

Instead of a full `[htax_filter_options]` shortcode, use the `filters` and `filter_options` attributes directly on `[htax_post_list]` or `[htax_search_results]`:

```
[htax_post_list include_groups="3"
    filters="date_published,author,post_tag,category"
    filter_options=",,group:2,group:5"]
```

| `filters` keyword | Equivalent to |
|-------------------|---------------|
| `date_published` | `[htax_filter_date_published type="range"]` |
| `date_modified` | `[htax_filter_date_modified type="range"]` |
| `author` | `[htax_filter_author]` |
| any taxonomy slug | `[htax_filter_terms taxonomy="…"]` |

`filter_options` is a comma-separated list of per-position values aligned by index to `filters`:

| `filter_options` value | Effect |
|-----------------------|--------|
| *(empty)* | All defaults for that filter |
| `single` | Date filters: single date picker |
| `group:N` | Term filters: pool = terms from group N |

**Simplified form conventions:** The first taxonomy slug in `filters` is implicitly `primary="true"`. All filters use `match="any"`. For `match="all"`, `match="none"`, or complex pool definitions, use the full `[htax_filter_options]` shortcode.

### Action modes

| Mode | Use case | How it works |
|------|----------|-------------|
| `navigate` | Archive pages | Rewrites URL with `?htax_filter[taxonomy]=ids&htax_filter[date_from]=…` and navigates. A term filter with `match="all"` or `match="none"` adds `htax_filter_match[taxonomy]=all` or `none`. The archive query reads and applies these params automatically. |
| `submit` | Forms | Submits the ancestor `<form>`, forwarding filter state as POST fields. |
| *(empty)* | AJAX result shortcodes | Fires `htax:filter-change` event. Result shortcodes (`[htax_post_list]`, `[htax_search_results]`) listen and re-query immediately. |

`[htax_filter_options]` defaults to `navigate`, so next to a `[htax_post_list]` or `[htax_search_results]`, set `action=""`. The `filters=` inline form always uses the event (AJAX) mode.

### Examples

```
[htax_filter_options action="navigate"]
    [htax_filter_terms taxonomy="post_tag" label="Tags" primary="true" include_group_options="3"]
    [htax_filter_date_published label="Date"]
[/htax_filter_options]

[htax_post_list include_groups="5"
    filters="post_tag,date_published"
    filter_options="group:3,"]

[htax_power_search ajax="results"]
[htax_search_results id="results"
    filters="category,author"
    filter_options="group:7,"]
```

---

## Gutenberg Block Extensions

HyperTaxonomy extends two native WordPress blocks — **Query Loop** and **Latest Posts** — with an **HT Term Group Filter** panel that restricts the block to posts in one or more [Term Groups](term-groups.html). No new blocks are added to the inserter; the panel appears in the settings of every existing block of either type. The filter works the same way in both; see [How the HT Term Group Filter works](#how-the-ht-term-group-filter-works).

### Query Loop — HT Term Group Filter

Select a Query Loop block, open its settings in the sidebar, and scroll to **HT Term Group Filter**.

![A Query Loop block in the editor showing only posts from the selected Big Cats group, with the HT Term Group Filter panel circled in its settings](../assets/images/screenshots/query-loop-group-filter.png)

**In the editor:** the block's preview shows the filtered posts, as on the published page.

**Combining with the block's own filters:** the group filter stacks on top of Query Loop's taxonomy, author and keyword filters; a post must satisfy both. Query Loop's taxonomy filters pick terms one by one, per taxonomy, while the group filter selects a whole group across every enabled taxonomy.

**If HyperTaxonomy is deactivated:** the filter has no effect on the published page while the plugin is inactive, and comes back when it's reactivated. The block keeps a copy of the groups in its query settings, so this holds even if the post is re-saved in the meantime.

### Latest Posts — HT Term Group Filter

![The settings of a Latest Posts block with the HT Term Group Filter panel circled and the Big Cats group selected](../assets/images/screenshots/latest-posts-group-filter.png){: .screenshot-right}

Select a Latest Posts block, open its settings in the sidebar, and find **HT Term Group Filter** at the top.

**In the editor:** the block's preview shows its posts without the group filter, because WordPress builds that preview from the block's own settings only. The filter applies on the published page.

**Combining with the block's own filters:** the group filter stacks on top of Latest Posts' category and author filters; a post must satisfy both. Latest Posts can't otherwise filter by tags or by a set of terms, which the group filter adds.

**If HyperTaxonomy is deactivated:** the filter has no effect on the published page while the plugin is inactive. The selected groups stay stored in the block and apply again when it's reactivated — unless the post is re-saved in the block editor in the meantime: WordPress then strips the `htax_filter_groups` attribute (it is no longer in any registered block schema), and the filter is lost.

### How the HT Term Group Filter works

**Choosing groups:** type two or more characters to search for groups by name, or browse the preloaded list. Select one or more groups. The block then shows only posts that carry at least one term belonging to any of the selected groups (OR logic — selecting groups A and B includes posts from A, posts from B, or posts from both). The filter applies across every HyperTaxonomy-enabled taxonomy with **Group Assignment** on that is registered for the block's post types — no taxonomy selector is needed. If the selected groups have no members there (or only [hidden](per-term-settings.html#term-visibility) ones the visitor can't see), the block shows no posts, as the groups' archives do.

**Subgroup expansion:** group hierarchy is respected. If you select a parent group, posts tagged with terms in any of its child or descendant groups are also included.

**Multiple taxonomy support:** if a post type has two HyperTaxonomy-enabled taxonomies (e.g. both `post_tag` and `category`), a post qualifies if it has a matching term in *either* taxonomy. This is intentional: Term Groups can span taxonomies.

**Filtering by a set of terms (no coding required):** to filter a block by a set of terms, put them in a group and select that group in the HT Term Group Filter panel; terms added to the group later are picked up automatically. No template changes or code are needed.

**Example use case:** you have a "Featured" group containing a curated set of tags. Add a Query Loop or Latest Posts block to your home page template, select the "Featured" group in its HT Term Group Filter panel, and the block will only show posts tagged with Featured terms.
