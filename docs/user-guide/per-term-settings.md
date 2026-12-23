---
title: Per-Term Settings
parent: User Guide
nav_order: 4
---

# Per-Term Settings
{: .no_toc }

Settings that apply to individual terms independently of their [relationships](term-relationships.html) — group membership, visibility, icons, descriptions, sticky posts, and archive overrides — and the term list columns that show several of them at a glance.

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## Term List Columns

On a taxonomy's term list (for example **Posts&nbsp;→ Tags**), HyperTaxonomy adds up to four columns, each shown when its feature is enabled for the taxonomy in [Settings&nbsp;→ HyperTaxonomy&nbsp;→ Features](plugin-settings.html#features-tab):

| Column | Shows | Feature |
|--------|-------|---------|
| **Groups** | The term's [groups](#group-membership), each linked to its edit screen; — when it belongs to none | Group Assignment |
| **Redirect** | For a [redirecting](term-relationships.html#redirects) term, ↪ and its target in italics, linked to the target's edit screen ({% include dashicon.html name="update" %} instead of ↪ for an auto-redirect left by [converting terms](merge-convert.html#convert-terms)); for a redirect target, ←&nbsp;and the number of terms that redirect to it; otherwise — | Redirects |
| **Icon** | The term's [icon](#term-icons), or a faded image placeholder when it has none | Icons |
| **Visibility** | A faded eye icon ({% include dashicon.html name="visibility" faded=true %}) for a visible term (the default) and a crossed-out eye icon ({% include dashicon.html name="hidden" %}) for a [hidden](#term-visibility) one, the same icons as for [hidden groups](term-groups.html) | Visibility |

The **Icon** and **Visibility** columns are off by default; turn them on in **Screen Options** (top right of the term list screen).

**Sortable columns:** The **Redirect**, **Icon**, **Visibility**, and **Groups** columns in the term list table are sortable. The first three default to descending on first click — putting terms *with* that attribute first — so you can immediately see all redirect terms, all terms with icons, or all hidden terms without relying on the filter dropdowns. The **Groups** column defaults to ascending (ungrouped terms first, then alphabetically by group name).

![The Tags list filtered to one group, with HyperTaxonomy's Groups, Redirect, Icon and Visibility columns circled; two tags redirect to Cougar](../assets/images/screenshots/tags-list-columns.png)

**Filter dropdowns:** The term list table provides filter dropdowns above the table. The **Redirect** dropdown offers: *All Terms*, *Non-Redirects* (terms that are not redirect sources — includes redirect targets), *Redirects*, *Auto-redirects*, and *Targets* (redirect targets only). The **Icon** dropdown offers: *All Icons*, *With Icons*, and *No Icons*. The **Visibility** dropdown offers: *All Visibility*, *Visible*, and *Hidden*. The **Groups** dropdown is a searchable checklist (with a native browser ×&nbsp;to clear the search) that also appears in the **Assign to Term Groups** bulk action modal. Filter dropdowns for columns that are hidden via Screen Options are automatically hidden as well.

---

## The Term Edit Screen

HyperTaxonomy's fields sit on the term edit screen with the standard ones: the **Term Groups** checklist, the **Term Relationships** section (see [Term Relationships](term-relationships.html)), and the per-term settings described below.

Term edit screens are protected against simultaneous editing: if another admin already has a term open, a blocking overlay appears with their name and **Go Back** / **Take Over** options. A lock is released when its holder leaves the screen, and otherwise expires after 150 seconds without a heartbeat (a closed laptop, a lost connection). Turn this off with **Concurrent Edit Locking** in [Settings&nbsp;→ HyperTaxonomy&nbsp;→ Advanced](plugin-settings.html#advanced-tab).

If you navigate away from a term edit screen with unsaved changes, the browser shows a confirmation prompt before leaving the page.

---

## Group Membership

Assign a term to one or more [Term Groups](term-groups.html). Needs **Group Assignment** enabled for the taxonomy in [Settings&nbsp;→ HyperTaxonomy&nbsp;→ Features](plugin-settings.html#features-tab). A group's members can also be managed from the group's own edit screen; see [Term Groups&nbsp;→ Group Members](term-groups.html#group-members).

- **Term edit screen** — Use the **Term Groups** checklist to assign the term to one or more groups. It sits directly above the [Term Relationships](term-relationships.html) section.
- **Quick Edit** — Click Quick Edit on any term row to update group assignments inline via a scrollable checklist, without leaving the list.
- **Bulk actions** — Select multiple terms and choose **Assign to Term Groups…** to open a group selector modal. The checklist uses three states (Gmail-style): a filled dash `−` means the group is currently assigned to *some but not all* selected terms (no change on save); `✓` means add this group to all selected terms; `☐` means remove this group from all selected terms. Click a checkbox to cycle through the states. The **Apply** button activates only when at least one group has been changed from its initial state. Existing group memberships not mentioned in the modal are always preserved.

---

## Term Visibility

Terms are visible by default. Mark individual terms as **hidden** to use them for internal organization without public exposure.

**What hidden terms do:**

- Their archive URLs return 404 to unauthorized users (prevents term discovery)
- Excluded from the term list, term index, term cloud and term groups shortcodes and blocks for **all users** (these are public navigation surfaces). This goes for hidden term groups too: the term groups tree lists their visible terms under the parent group, and `{group_names}` in a header leaves their names out
- Excluded from archive filter panels for **all users**
- In the search widget, offered as options (pills, checkboxes, autocomplete suggestions) only to users who can see hidden terms, so editors can search with them while visitors never see them
- Left out of the related terms HyperTaxonomy shares with other tools for **all users**: the relationship fields in the REST API (included terms, synonyms, relationships, redirect targets) and the [term meta](../developer-reference/term-meta.html) that GraphQL plugins and page builders read. WP-SKOS, when active, leaves them out of its vocabularies the same way
- Don't match in PowerSearch, search widget or post list results for unauthorized users (a search for the hidden term finds nothing, while posts carrying it are still found through their other terms); users who can see hidden terms can search by them
- Stay in the search index like any other term, kept up to date on the same events: each index row records whether a hidden term is involved, and hiding or unhiding a term only updates that flag, so searches switch over immediately without a reindex
- For unauthorized users, treated as if the term did not exist in Query Loop blocks, Latest Posts blocks, the REST API, and all other frontend post queries: filtering by a hidden term finds nothing, but posts that carry a hidden term still appear through their other terms (and in lists that don't filter by term)
- Excluded from REST API and XML sitemaps for unauthorized users (exception: under "Visible to all users", sitemaps include hidden terms because sitemaps are not per-user)
- HyperTaxonomy inclusion relationships do not surface posts from hidden terms in other terms' archives for unauthorized users
- A hidden category's posts don't appear in its visible parent's archive for unauthorized users, unless they're also in the parent or in another of its visible subcategories
- A term that redirects to a hidden term is hidden too; see [Redirects and child terms](#redirects-and-child-terms) below
- Inclusion relationships and redirects continue working normally for users with permission
- Under **Hidden from all users**, an Administrator gets the same 404 on the term's archive as a visitor, and can't preview it

Editing a post doesn't remove hidden terms the user can't see, which can happen under the "Hidden from all users" option or with a custom role: the post keeps those terms. Only someone who can see a hidden term can remove it from a post.

**Visibility setting** ([Settings&nbsp;→ HyperTaxonomy&nbsp;→ Display](plugin-settings.html#display-tab)&nbsp;→ Hidden Terms):

| Setting | Who can see hidden terms |
|---------|-------------------------|
| Visible only to users who can edit posts (default) | Users with the `edit_posts` capability (Contributors, Authors, Editors and Administrators) |
| Visible to all users | Everyone (useful for testing only) |
| Hidden from all users | No one on the front end, not even Administrators |

This setting controls the front end, except in the places marked **all users** above, which hide hidden terms from everyone whatever it says. In wp-admin, including the post editor, users with the `manage_term_visibility` or `manage_term_relationships` capability (Editors and Administrators by default) can always see hidden terms, whichever option is selected.

### Redirects and child terms

When a term is hidden, HyperTaxonomy also marks as hidden:

- all its descendants (child terms, their children, and so on)
- every term that [redirects](term-relationships.html#redirects) to it, along with that term's descendants. A redirect would otherwise reveal the hidden term's address, and often its name.

The same happens later on: a term moved under a hidden parent, created under one, or set to redirect to a hidden term is marked hidden at save time, with its descendants. No confirmation is asked, since hiding more terms is always safe; a notice says how many other terms were marked. Redirects count in every taxonomy where **Redirects** is on, including across taxonomies (a category redirecting to a hidden tag), even where **Visibility** is off; see [Turning Visibility off](#turning-visibility-off).

**Making terms visible again.** A term stays hidden while a term above it, or the term it redirects to, is hidden: its checkbox is disabled, with a message saying why. Make that term visible first, or remove the redirect. Removing or changing a redirect doesn't make the term visible by itself.

When you make a term visible (on the term edit screen, in Quick Edit, or with the **Make Visible** bulk action) and some of its child terms or redirects are still marked as hidden, you're asked: **"N child terms and redirects are also marked as hidden. Make them visible too?"** Yes makes them visible too; No leaves them hidden. With **Make Visible**, you can also select a term together with the terms it blocks, such as a parent and its children, in any order.

### Turning Visibility off

**Visibility** is turned on per taxonomy: Settings&nbsp;→ HyperTaxonomy&nbsp;→ Features&nbsp;→ [taxonomy]&nbsp;→ Visibility. While it's off, hidden marks in that taxonomy are kept but have no effect, as with Redirects, Group Assignment and Term Relationships: the taxonomy's terms are public, and the visibility controls are gone. Turning it on again hides the same terms, along with any child terms and redirects marked since. A term that redirects to a term hidden this way is marked too, but stays public until Visibility is on for its own taxonomy; meanwhile it shows its own archive to visitors instead of redirecting them to the hidden term.

**Setting visibility:**
- **Term edit screen** — In the **Visibility** row, check or uncheck **Hide this term from public view**.
- **Quick Edit** — Click Quick Edit on any term row to toggle the "Hidden from public display" checkbox inline, without leaving the list.
- **Bulk actions** — Select multiple terms and choose **Make Hidden** or **Make Visible** from the Bulk Actions dropdown.

While a term has to stay hidden (see [Redirects and child terms](#redirects-and-child-terms)), its checkbox is disabled, and **Make Visible** skips it.

The term list's **Visibility** column shows each term's state: see [Term List Columns](#term-list-columns).

---

## Term Icons

Upload a custom icon image for any term to display alongside it in shortcodes, search widgets, and theme templates.

**Setup:**

1. Configure icon dimensions in **Settings&nbsp;→ HyperTaxonomy&nbsp;→ Icons** for each taxonomy (width, height, border-radius style)
2. Edit any term (tag, category, or custom taxonomy term)
3. Click **Upload Icon** in the Term Icon field
4. Select or upload an image (see size rules below)
5. Save the term

**Locking icons:** Uncheck **Icon Uploads** for the taxonomy in **Settings&nbsp;→ HyperTaxonomy&nbsp;→ Icons** to stop users changing icons on the term edit screen and with the **Remove Icon** bulk action. Icons already set keep showing everywhere; the edit screen shows the current icon without the Upload, Replace and Remove buttons, and the term list doesn't offer **Remove Icon**.

**Image size rules:**
- **Exact dimensions** — accepted immediately.
- **Larger than configured dimensions** — a crop dialog opens. Drag the fixed-size selection rectangle to choose which region to use, then click **Crop & use**. The crop cannot be resized — only repositioned. Cancelling leaves the previous icon unchanged.
- **Smaller than configured dimensions** — rejected with an error message. Images smaller than the required size are not shown in the media library picker at all. Upload a larger source image.
- **SVG** — accepted at any size. If WordPress can read the SVG's natural dimensions (from `width`/`height` attributes or `viewBox`) and the proportions differ from the configured slot, a warning is shown — you can proceed or cancel. SVGs with unknown dimensions are accepted silently.

**Automatic file naming:** Icons are named after the term slug (e.g., `php.png` for a "PHP" tag). On name collision, the taxonomy is appended (`php-category.png`). Icons are automatically renamed when you change a term's slug or convert it to a different taxonomy. An image that your content already uses (see below) keeps its name, so posts that show it don't break.

**Removing icons:** Removing or replacing an icon on the term edit screen only unlinks the image; it stays in the media library. The **Remove Icon** bulk action, **Delete All Icons for This Taxonomy** (Settings&nbsp;→ HyperTaxonomy&nbsp;→ Icons), and deleting a term also delete the image from the media library, unless something else uses it: another term's icon, a post's featured image, an image in a post's content (inserted from the media library, linked by its URL, or in a gallery), or the site icon or logo. A cropped icon is a separate image that HyperTaxonomy made, so the original you cropped from always stays.

**Icon sizes:** Three sizes are generated from your configured dimensions. The configured dimensions are the large (full) size; WordPress generates the smaller variants automatically after upload or crop. Medium and small size percentages default to 50% and 25% but can be configured independently per taxonomy in **Settings&nbsp;→ HyperTaxonomy&nbsp;→ Icons**. Changing the percentages regenerates the medium and small files from the existing uploaded icons without requiring re-upload:
- Large (configured dimensions) — for archive headers
- Medium (default 50% of large) — for lists
- Small (default 25% of large) — for pills and inline display

**Changing dimensions:** Changing icon dimensions in Settings clears the taxonomy's icon assignments rather than stretching or re-cropping images. The image files stay in the media library, so you can assign them again. SVG icons scale to any size, so they stay assigned.

**Bulk actions:** Select multiple terms on the term list screen and choose **Remove Icon** to clear icons from all selected terms at once. The action is offered to users with the `manage_term_icons` capability, while **Icon Uploads** is on for the taxonomy.

---

## Archive Descriptions

Enable **Show Description** on any term to display its description as formatted HTML below the archive title. This allows rich, styled introductory text on term archive pages.

[![A tag archive whose heading lists the tags it includes, with the tag's icon, its description, and a pinned post](../assets/images/screenshots/term-archive.png){: .screenshot-small}](../assets/images/screenshots/term-archive.png)

To enable: Edit a term, expand **More options**, and check **Show Description**. The term's description field (standard WordPress) is then rendered as HTML on the archive page — above any sticky posts, if present. It takes the place of the theme's own description: in a block theme, the template's **Term Description** block. Requires **Archive Customization** enabled for the taxonomy (Settings&nbsp;→ HyperTaxonomy&nbsp;→ Features) and **Archive Description** enabled on the Display tab; with both on, a term without **Show Description** shows no description on its archive.

The description field appears in the **More options** collapsible on both the Add New Term and Edit Term screens. Its helper text explains that the description can also be used for autocomplete suggestions and PowerSearch relevance matching, which depends on **Match term descriptions** in the Search tab (off by default).

---

## Sticky Posts

Pin specific posts to appear at the top of a term's archive page, regardless of date or relevance order.

This is separate from WordPress's own sticky posts. WordPress's **Stick to the top of the blog** option works only for posts, and pins them only on the blog's posts page, not on tag or category archives. HyperTaxonomy's sticky posts are set per term: a post can be pinned at the top of one term's archive and appear in its normal position everywhere else. The two settings don't affect each other.

HyperTaxonomy's sticky posts work with any enabled taxonomy (tags, categories, or custom taxonomies) and any indexed post type (posts, pages, or custom post types).

**How it works:**
- Sticky posts are pinned at the top of page 1 and excluded from subsequent pages
- At most the term's **Maximum sticky posts** (or the global setting) are pinned; any further sticky posts appear in their normal position. Pagination accounts for the pinned posts, so no regular post is skipped
- The post must actually be assigned to that term to be sticky in its archive
- Posts are pinned in the term's archive and in REST API post lists filtered by that one term (such as `/wp-json/wp/v2/posts?tags=12`). Search results, post lists and other plugins' queries keep their own order
- Enable per taxonomy: Settings&nbsp;→ HyperTaxonomy&nbsp;→ Features&nbsp;→ Archive Customization. **Sticky Posts** on the Display tab must also be on

**To make a post sticky for specific terms:**
1. Edit the post in the block editor
2. Enable **[Sticky Pushpins](editing-posts.html#sticky-pushpins)** in the ··· menu&nbsp;→ HyperTaxonomy group (if not already on)
3. Click the 📌 pushpin next to each term where this post should appear at the top — it turns filled when active
4. Update the post

**Maximum sticky posts per term:** Configurable per term in the term edit screen (Archive Settings&nbsp;→ **Maximum sticky posts**). Leave blank to use the global setting (Settings&nbsp;→ HyperTaxonomy&nbsp;→ Display, default 10). The number pinned never exceeds the archive's posts per page.

---

## Archive Settings

Per-term archive overrides available on any enabled taxonomy's term edit screen (the **Archive Settings** section, shown when Archive Customization is enabled for that taxonomy):

| Setting | What it does |
|---------|-------------|
| **Posts per page** | Override the global WordPress posts-per-page for this term's archive. Leave blank to use the WordPress default. |
| **Maximum sticky posts** | Maximum number of sticky posts shown at the top of this term's archive. Leave blank to use the global maximum from Settings&nbsp;→ HyperTaxonomy&nbsp;→ Display. |
| **Sort order** | Default sort order for this term's archive. Click **+** to add criteria and drag them to change their order. Fields are date, last modified, title, author, comments, latest comment, latest activity, relevance, and ID. Leave empty to use the site default. Can be overridden at runtime via the `?htax_orderby=` URL parameter (e.g. from a [`[htax_sort_order_options action="navigate"]`](archive-controls.html#htax_sort_order_options) picker on the archive page). |

These settings apply to any enabled taxonomy (tags, categories, or custom taxonomies) — not just built-in ones.

