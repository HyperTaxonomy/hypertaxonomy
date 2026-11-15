---
title: Roles & Permissions
parent: User Guide
nav_order: 13
---

# Roles & Permissions

HyperTaxonomy defines six custom capabilities. Activation adds them to the Administrator and Editor roles, and deactivation removes them. Check them with `current_user_can()` rather than hard-coding role checks.

| Capability | Default roles | Controls |
|------------|--------------|----------|
| `manage_hypertaxonomy_settings` | Administrator | The [Settings&nbsp;→ HyperTaxonomy](plugin-settings.html) page, including export, import, and Tag Groups migration, and the index rebuild |
| `manage_term_relationships` | Administrator, Editor | The Terms menu, [Term Groups](term-groups.html), and editing term [inclusions, containers, and groups](term-relationships.html). Also shows hidden terms in wp-admin, so relationship changes are never made without seeing the terms they affect |
| `manage_term_redirects` | Administrator, Editor | Set and remove [term redirects](term-relationships.html#redirects) |
| `manage_term_icons` | Administrator, Editor | Upload and remove [term icons](per-term-settings.html#term-icons) |
| `manage_term_visibility` | Administrator, Editor | [Mark terms hidden/visible](per-term-settings.html#term-visibility), a term's archive settings, and see hidden terms in wp-admin. On the front end, the **Hidden Terms** setting alone decides |
| `manage_term_sticky_posts` | Administrator, Editor | Pin posts to term archives |

These capabilities aren't derived from `manage_categories` or `manage_options`, so a role has only what it has been granted. If you remove one from Editor, editors lose that feature, and a custom role that should use these features needs them added. Term screens and Quick Edit show each field only to users who hold its capability, so the rest of the form saves as usual for users who don't.

The [Term Relationship Types](term-relationships.html#custom-relationship-types) page requires `manage_hypertaxonomy_settings`. Relationship types are defined for the whole site, not per taxonomy: a type can apply to every taxonomy, narrowing its taxonomies deletes relationships in all of them, and the types are shared with other sites (by [WP-SKOS](https://hypertaxonomy.org/wp-skos/) and [TermConnect](https://hypertaxonomy.org/termconnect/)). Adding relationships of a type to terms needs only `manage_term_relationships`.

[Merge Terms](merge-convert.html#merge-terms) and [Convert Terms](merge-convert.html#convert-terms) follow WordPress's own term permissions instead of a capability of their own. They offer the HyperTaxonomy-enabled taxonomies in which the user can add, delete and assign terms (for Categories and Tags, `manage_categories`, held by Editors and Administrators by default), and each operation checks again that the user may delete each term it removes or moves and edit a merge's target. A taxonomy's default term, such as Uncategorized, can't be merged away or converted. The **⧉&nbsp;Merge** links on the [Synonyms](term-relationships.html#the-synonyms-page) page appear under the same conditions. In code, `current_user_can( 'htax_restructure_terms' )` tells whether a user may use the two pages at all.

On those pages, some decisions need the capability of the feature they affect. Creating **redirect stubs** creates redirects, so it needs `manage_term_redirects`: for other users the setting is off and can't be changed, and terms are merged or converted without stubs. Choices that other plugins offer for their data on the terms can need their own capabilities, such as TermConnect's `manage_term_links` and `manage_term_delegation` and As the Crow Flies' `manage_term_locations`. Users without one see what happens to that data by default instead of a choice, and that is what happens. Merges and conversions still update what depends on the terms, such as other terms' relationships and redirects to them, whoever runs them.

**Example:**

```php
if ( current_user_can( 'manage_term_relationships' ) ) {
    // Show relationship editing UI
}
```

Capabilities can be granted to or removed from any role using a capabilities plugin or custom code. Role changes are stored permanently, so run this once, for example on your plugin's activation:

```php
// Grant icon management to Authors
register_activation_hook( __FILE__, function() {
    $role = get_role( 'author' );
    if ( $role ) {
        $role->add_cap( 'manage_term_icons' );
    }
} );
```

Deactivating HyperTaxonomy removes the capabilities from Administrator and Editor only. Activating it adds them back, which undoes any removal from those two roles. Uninstalling (deleting) HyperTaxonomy removes them from every role, including any you granted to other roles.
