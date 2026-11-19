---
title: Term Lists & Clouds
parent: User Guide
nav_order: 7
---

# Term Lists & Clouds
{: .no_toc }

Four shortcodes, each with a matching block, for displaying terms on any page or in a widget.

**Default styles:** A minimal stylesheet is automatically included when shortcodes or blocks are rendered. Disable in Settings&nbsp;→ HyperTaxonomy&nbsp;→ Display (Frontend Styles) if providing custom styles. The stylesheet is at `assets/css/htax-shortcodes.css`.

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## Common Parameters

`[htax_term_list]`, `[htax_term_index]`, and `[htax_term_cloud]` share these parameters. `[htax_term_groups]` shares most of them; see [its section](#htax_term_groups) for the differences.

{: .note-title }
> Term and group attributes accept slugs or IDs
>
> `include_terms` / `exclude_terms` accept a comma-separated list of term IDs **or** slugs (resolved within the shortcode's `taxonomy`); `include_groups` / `exclude_groups` accept group IDs or slugs (resolved within the `htax_group` taxonomy). IDs and slugs may be mixed; a purely numeric token is treated as an ID.

**Content selection:**

| Parameter | Description | Default |
|-----------|-------------|---------|
| `taxonomy` | Taxonomy to display (`post_tag`, `category`, or custom slug) | `post_tag` |
| `hide_empty` | Hide terms with no posts | 0 |
| `include_groups` | Comma-separated Term Group IDs or slugs — only show terms from these groups | — |
| `exclude_groups` | Comma-separated Term Group IDs or slugs to exclude | — |
| `include_terms` | Comma-separated term IDs or slugs to include | — |
| `exclude_terms` | Comma-separated term IDs or slugs to exclude | — |
| `min_count` | Minimum post count | 0 |

Inclusion/exclusion uses a 4-step process distinct from term relationship processing: (1) expand included groups to member terms, (2) remove members of excluded groups, (3) add individually included terms (overrides step 2 exclusions), (4) remove individually excluded terms. Unlike [archive processing](term-relationships.html#exclusions), nothing removes the term itself or its ancestors: terms are displayed as specified.

**Template:**

| Parameter | Description | Default |
|-----------|-------------|---------|
| `header` | Header text; supports `{group_names}`, `{term_count}`, `{total_count}` | — |
| `header_link_behavior` | How group names appear in `{group_names}`: `none`, `link`, `toggle` | `none`, or `toggle` when `collapsible` is on |
| `group_name_delimiter` | Delimiter between group names in `{group_names}` | `, ` |
| `prepend` | Template prepended to each term | — |
| `append` | Template appended to each term | — |
| `show_icons` | The marker before each term's name (see [Term markers](#term-markers)) | The taxonomy's Icon Display setting |
| `class` | Additional CSS classes | — |

<a id="term-markers"></a>**Term markers:** every term display (list, index, cloud and Term Groups) can show one marker before each term's name, after any Prepend text: an icon, an emoji, or nothing. The `show_icons` attribute (in blocks, the **Marker** panel) sets it:

| Value | Marker |
|-------|--------|
| (not set) | Icon, with placeholders as the taxonomy's [Icon Display](plugin-settings.html#icons-tab) setting says |
| `always` | Icon, or a colored icon-shaped placeholder when the term has none |
| `when_available` | Icon, or nothing when the term has none |
| `never` | Nothing |
| `emoji` | 🏷️ for terms of flat taxonomies, such as tags; 📁 for hierarchical ones, such as categories, and for groups |
| Any other text | That emoji or text (HTML allowed), for every term |

Icons show only where the taxonomy's Term Icons feature is on, at its small size and with its corner style. An emoji is shown instead of icons, never as a fallback for a missing one.

**Append/prepend placeholders:**

| Placeholder | Value |
|-------------|-------|
| `{id}` | Term ID |
| `{name}` | Term name (HTML-escaped) |
| `{url}` | Term archive URL |
| `{slug}` | Term slug |
| `{description}` | Term description (HTML preserved) |
| `{count}` | Term post count |
| `{depth_level}` | Hierarchy depth level (0 = top level) |
| `{icon_src}` | Term icon URL at small size, empty string if none |
| `{icon_src_medium}` | Term icon URL at medium size, empty string if none |
| `{icon_src_large}` | Term icon URL at large size, empty string if none |
| `{icon_width}` | Icon width in pixels (small size) |
| `{icon_height}` | Icon height in pixels (small size) |
| `{icon_width_medium}` | Icon width in pixels (medium size) |
| `{icon_height_medium}` | Icon height in pixels (medium size) |
| `{icon_width_large}` | Icon width in pixels (large size) |
| `{icon_height_large}` | Icon height in pixels (large size) |
| `{is_redirect}` | `1` or `0` |
| `{target}` | Redirect target name |
| `{redirect_target_link}` | Redirect target URL |
| `{redirect_target_anchor}` | Redirect target anchor `id` |
| `{is_redirect?yes_text:no_text}` | Conditional output |

**Redirect display:**

| Parameter | Description | Default |
|-----------|-------------|---------|
| `exclude_redirects` | Exclude redirect terms entirely | 0 |
| `hide_empty_redirects` | Hide redirects with 0 posts | 1 |
| `italicize_redirects` | Italicize redirect terms | true |
| `redirect_link_behavior` | `original`, `target`, `anchor`, or `none` | original |

These apply only in taxonomies where **Redirects** is on. Elsewhere, redirect terms are listed as ordinary terms.
| `redirect_div_class` | Additional CSS class applied to redirect term elements | — |
| `custom_title_for_redirects` | Tooltip/title attribute for redirects with exactly 1 post | — |
| `custom_title_zero_for_redirects` | Tooltip/title attribute for redirects with 0 posts | — |
| `custom_title_plural_for_redirects` | Tooltip/title attribute for redirects with 2+ posts | — |

---

## [htax_term_list]

Hierarchical or flat term list with optional depth control, indentation, and collapsible sections.

[![A hierarchical list of categories with post counts: a parent category with its five subcategories indented below it](../assets/images/screenshots/term-list.png){: .screenshot-small}](../assets/images/screenshots/term-list.png)

**Additional parameters:**

| Parameter | Description | Default |
|-----------|-------------|---------|
| `orderby` | Sort by: `name`, `count`, `term_id`, `slug` | `name` |
| `order` | `ASC` or `DESC` | `ASC` |
| `max_depth` | Max hierarchy depth for hierarchical taxonomies such as categories (`-1` = use the **Max Term Hierarchy Depth** setting, which is unlimited by default; `0` = top level only; `1+` = that many levels of children). Flat taxonomies such as tags always render as a flat list. | `-1` |
| `font_size` | Base font size in pixels | 12 |
| `indent_style` | `padding`, `dash`, or `none` | `padding` |
| `indent_size` | Pixels for padding indent | 20 |
| `separator` | HTML inserted between terms in flat (non-hierarchical) mode | — |
| `generate_anchors` | Generate anchor `id` attributes for each term element | `true` |
| `collapsible` | `false`, `true` (starts expanded), or `collapsed` | `false` |
| `columns` | 1–4 columns (responsive on small screens). In hierarchical lists, each top-level term stays together with its children. | 1 |
| `div_class` | Additional CSS class for the container `<div>` | — |
| `div_id` | CSS `id` for the container `<div>` | — |

**Examples:**

```
[htax_term_list taxonomy="post_tag"]

[htax_term_list taxonomy="category" max_depth="2" orderby="count" order="DESC"]

[htax_term_list taxonomy="post_tag" include_groups="5,12"
    header="{group_names} — {term_count} terms, {total_count} posts"]

[htax_term_list taxonomy="post_tag" collapsible="true" header="Tags ({term_count})"]

[htax_term_list taxonomy="post_tag" include_groups="10" exclude_groups="15" exclude_terms="42"]

[htax_term_list append="{is_redirect? → {target}: ({count})}"]
```

## HT Term List Block

The **HT Term List** block is the block-editor equivalent of `[htax_term_list]`. Find it in the inserter under **HyperTaxonomy&nbsp;→ HT Term List**, or search for "hypertaxonomy".

The **Term Source** panel configures the taxonomy, hide-empty, include/exclude groups, and include/exclude terms. The **Display** panel covers sort order and direction, max depth, indent style, columns, collapsible behavior, header link behavior (`none`, `link`, `toggle`), minimum post count filter, and optional header text (supports `{term_count}`, `{total_count}`, and `{group_names}` placeholders). The **Marker** panel sets the [term marker](#term-markers), and the **Template** panel the Prepend and Append templates.

---

## [htax_term_index]

Alphabetical index with A–Z navigation. Terms are always sorted alphabetically.

[![An A–Z index of tags with letter navigation; a redirecting tag is shown in italics](../assets/images/screenshots/term-index.png){: .screenshot-small}](../assets/images/screenshots/term-index.png)

**Additional parameters:**

| Parameter | Description | Default |
|-----------|-------------|---------|
| `show_navigation` | Show A–Z navigation bar | `true` |
| `show_letter_headers` | Show letter section headers | `true` |
| `navigation_position` | `top`, `bottom`, or `both` | `top` |
| `show_count` | Show post count per term | `true` |
| `uppercase_letters` | Uppercase letter headers | `true` |
| `format` | Render terms as `ul` (unordered list), `ol` (ordered list), or `div` (inline with separator between items) | `ul` |
| `separator` | HTML separator between terms when `format="div"` | — |
| `div_class` | Additional CSS class for the container element | — |
| `div_id` | CSS `id` for the container element | — |
| `columns` | 1–4 columns | 1 |

**Examples:**

```
[htax_term_index taxonomy="post_tag"]

[htax_term_index taxonomy="category" columns="2" navigation_position="both"]

[htax_term_index include_groups="5,8" show_count="false"]
```

## HT Term Index Block

The **HT Term Index** block is the block-editor equivalent of `[htax_term_index]`. Find it in the inserter under **HyperTaxonomy&nbsp;→ HT Term Index**, or search for "hypertaxonomy".

The **Term Source** panel configures taxonomy and include/exclude filters. The **Display** panel controls A–Z navigation, letter headers, navigation position, columns, post count visibility, minimum post count filter, additional CSS class, and optional header text (supports `{term_count}`, `{total_count}`, and `{group_names}` placeholders). The **Marker** and **Template** panels work as in the HT Term List block. Letter case, list format, separator, and container class and ID are available through the shortcode only.

---

## [htax_term_cloud]

Tag cloud with font sizes proportional to post counts.

[![A tag cloud of animal tags in varying font sizes; a redirecting tag is shown in italics](../assets/images/screenshots/term-cloud.png){: .screenshot-small}](../assets/images/screenshots/term-cloud.png)

**Additional parameters:**

| Parameter | Description | Default |
|-----------|-------------|---------|
| `smallest` | Smallest font size | 12 |
| `largest` | Largest font size | 22 |
| `unit` | `pt`, `px`, `em`, or `rem` | `pt` |
| `max_results` | Maximum terms to show, keeping those with the most posts (`0` = all) | 0 |
| `separator` | Separator between terms | space |
| `div_class` | Additional CSS class for the container element | — |
| `div_id` | CSS `id` for the container element | — |

**Examples:**

```
[htax_term_cloud taxonomy="post_tag"]

[htax_term_cloud taxonomy="category" smallest="14" largest="28" unit="px"]

[htax_term_cloud include_groups="3,7" max_results="50"
    header="{group_names} — {total_count} posts total"]
```

## HT Term Cloud Block

The **HT Term Cloud** block is the block-editor equivalent of `[htax_term_cloud]`. Find it in the inserter under **HyperTaxonomy&nbsp;→ HT Term Cloud**, or search for "hypertaxonomy".

The **Term Source** panel configures taxonomy and include/exclude filters. The **Display** panel controls font size range, unit, maximum number of terms shown, minimum post count filter, and optional header text (supports `{term_count}`, `{total_count}`, and `{group_names}` placeholders).

---

## [htax_term_groups]

Collapsible tree structure showing [Term Groups](term-groups.html) with member terms nested inside. It's the only term display shortcode that can show several taxonomies at once.

[![A collapsible tree of nested Term Groups with group and post counts; one group is expanded to show its member tags with their icons](../assets/images/screenshots/term-groups.png){: .screenshot-small}](../assets/images/screenshots/term-groups.png)

**Note:** This shortcode uses `taxonomies` (plural) instead of `taxonomy`, and `include_groups` selects which root-level groups to display rather than filtering term membership.

**Common parameters:** the **Content selection**, **Template**, and **Redirect display** parameters apply, except `taxonomy`, `include_terms`, `exclude_terms`, `header`, `header_link_behavior`, and `group_name_delimiter`, which have no effect here. Use `include_groups` and `exclude_groups` to choose what the tree shows.

**Terms in several groups:** a term appears under every group it belongs to. A parent group's count includes its child groups' terms, but a term shown in a child group isn't repeated under its parent.

**Additional parameters:**

| Parameter | Description | Default |
|-----------|-------------|---------|
| `taxonomies` | Comma-separated taxonomy slugs | `post_tag` |
| `collapsible` | `false`, `true` (expanded), or `collapsed` | `true` |
| `auto_collapse` | Auto-collapse siblings when expanding a group | `false` |
| `show_empty_groups` | Show groups with no terms | `true` |
| `show_group_count` | Show term count per group | `true` |
| `show_term_count` | Show post count per term | `true` |
| `show_group_icons` | The marker before each group's name; the same values as `show_icons` (see [Term markers](#term-markers)). Icons follow the group taxonomy's settings and need *Enable Term Group icons* | `emoji` (📁) |
| `div_class` | Additional CSS class for the container element | — |
| `div_id` | CSS `id` for the container element | — |

**Examples:**

```
[htax_term_groups taxonomies="post_tag"]

[htax_term_groups taxonomies="post_tag,category" include_groups="1,5"]

[htax_term_groups taxonomies="post_tag" collapsible="collapsed" auto_collapse="true"]
```

## HT Term Groups Block

The **HT Term Groups** block is the block-editor equivalent of `[htax_term_groups]`. Find it in the inserter under **HyperTaxonomy&nbsp;→ HT Term Groups**, or search for "hypertaxonomy".

The **Term Source** panel accepts one or more taxonomy slugs (equivalent to the `taxonomies` attribute) and include/exclude group filters. The **Display** panel controls collapsible behavior, auto-collapse, empty group visibility, group/term count display and an additional CSS class. The **Marker** panel sets the **Group marker** (`show_group_icons`) and the **Term marker** (`show_icons`); see [Term markers](#term-markers).

![The HT Term Groups block in the editor: tags grouped under Animal Kingdom with a folder emoji before each group and each tag's icon before its name, and its Marker settings: Group marker set to Emoji with the emoji field empty and its suggestions, then Term marker set to Icon with Placeholders at Taxonomy default](../assets/images/screenshots/term-groups-block.png)
