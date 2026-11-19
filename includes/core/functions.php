<?php
/**
 * Core Utility Functions
 *
 * @package HyperTaxonomy
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Health check for HyperTaxonomy: what it needs that may be missing on a working site.
 *
 * WordPress itself (PHP version, term meta table) is checked before the plugin loads, in
 * htax_check_compatibility().
 *
 * @since 1.0.0
 *
 * @return string[] Problems found, translated; empty when there are none.
 */
function htax_health_check() {
    $issues = array();

    if ( ! taxonomy_exists( HTAX_GROUP_TAXONOMY ) ) {
        $issues[] = __( 'The Term Groups taxonomy is not registered.', 'hypertaxonomy' );
    }

    $missing = HyperTaxonomy_Activator::get_missing_tables();
    if ( $missing ) {
        /* translators: %s: comma-separated database table names */
        $issues[] = sprintf( __( 'Missing database tables: %s', 'hypertaxonomy' ), implode( ', ', $missing ) );
    }

    return $issues;
}

/**
 * Load text domain for translations
 *
 * @since 1.0.0
 */
function htax_load_textdomain() {
    load_plugin_textdomain( 'hypertaxonomy', false, dirname( HTAX_PLUGIN_BASENAME ) . '/languages' );
}

/**
 * Add settings link on plugin page
 *
 * @since 1.0.0
 * @param string[] $links The plugin's action links.
 */
function htax_add_settings_link( $links ) {
    $settings_link = '<a href="' . esc_url( admin_url( 'options-general.php?page=hypertaxonomy' ) ) . '">' . esc_html__( 'Settings', 'hypertaxonomy' ) . '</a>';
    array_unshift( $links, $settings_link );
    return $links;
}

/**
 * Add additional links in plugin meta row
 *
 * @since 1.0.0
 * @param string[] $links The row's meta links.
 * @param string   $file  Plugin basename of the row.
 */
function htax_add_plugin_meta_links( $links, $file ) {
    if ( HTAX_PLUGIN_BASENAME === $file ) {
        $row_meta = array(
            'docs' => '<a href="https://wordpress.org/plugins/hypertaxonomy/#description" target="_blank">' . __( 'Documentation', 'hypertaxonomy' ) . '</a>',
            'support' => '<a href="https://wordpress.org/support/plugin/hypertaxonomy/" target="_blank">' . __( 'Support', 'hypertaxonomy' ) . '</a>',
        );
        return array_merge( $links, $row_meta );
    }
    return $links;
}

/**
 * Check version and run upgrades if needed
 *
 * @since 1.0.0
 */
function htax_check_version() {
    $installed_version = get_option( 'htax_version', '0' );
    if ( version_compare( $installed_version, HTAX_VERSION, '<' ) ) {
        // Database changes run in HyperTaxonomy_Upgrader (htax_db_version). Here, only
        // HyperTaxonomy's own caches are cleared, as a new version may store them differently.
        htax_log_debug( 'Plugin upgraded', array(
            'old_version' => $installed_version,
            'new_version' => HTAX_VERSION,
        ) );
        htax_clear_all_caches();
        update_option( 'htax_version', HTAX_VERSION );
    }
}

/**
 * Get post types that should be included in the HyperTaxonomy search index
 *
 * Configurable via Settings → Search → General → Indexed Post Types; posts and pages by
 * default, matching WordPress's own search.
 *
 * @since 1.0
 * @return string[] Array of post type slugs.
 */
function htax_get_indexed_post_types() {
    return (array) htax_get_setting( 'indexed_post_types' );
}

/**
 * Get all available public taxonomies that can be used with HyperTaxonomy
 *
 * @since 1.0.0
 */
function htax_get_available_taxonomies() {
    $taxonomies = get_taxonomies( array(
        'public' => true,
        'show_ui' => true,
    ), 'objects' );

    // Filter out nav_menu, link_category, post_format, etc.
    $excluded = array( 'nav_menu', 'link_category', 'post_format' );
    foreach ( $excluded as $slug ) {
        unset( $taxonomies[ $slug ] );
    }

    // Sort taxonomies: post_tag first, then category, then rest alphabetically
    $sorted = array();

    // Add post_tag first
    if ( isset( $taxonomies['post_tag'] ) ) {
        $sorted['post_tag'] = $taxonomies['post_tag'];
        unset( $taxonomies['post_tag'] );
    }

    // Add category second
    if ( isset( $taxonomies['category'] ) ) {
        $sorted['category'] = $taxonomies['category'];
        unset( $taxonomies['category'] );
    }

    // Add remaining taxonomies alphabetically
    $sorted = array_merge( $sorted, $taxonomies );

    return $sorted;
}

/**
 * Get taxonomy object with metadata
 *
 * @since 1.0.0
 * @param string $taxonomy Taxonomy slug.
 */
function htax_get_taxonomy_info( $taxonomy ) {
    $tax_obj = get_taxonomy( $taxonomy );
    if ( ! $tax_obj ) {
        return null;
    }

    return array(
        'slug' => $taxonomy,
        'label' => $tax_obj->label,
        'singular_label' => $tax_obj->labels->singular_name,
        'hierarchical' => $tax_obj->hierarchical,
        'object_types' => $tax_obj->object_type,
        'public' => $tax_obj->public,
        'show_ui' => $tax_obj->show_ui,
    );
}

// ============================================================================
// TEXT UTILITIES
// ============================================================================

/**
 * Display debug information on archive pages
 *
 * @since 1.0.0
 */
function htax_debug_info() {
    if ( ! isset( $_GET['htax_debug'] ) || ! current_user_can( 'manage_options' ) ) {
        return;
    }

    if ( is_tag() || is_category() || is_tax() ) {
        $term_id = get_queried_object_id();
        $term    = get_queried_object();
        if ( ! $term || ! isset( $term->taxonomy ) ) {
            return;
        }
        $taxonomy = $term->taxonomy;
        // Pass WP_Term object to avoid redundant get_term() call
        $included_terms = htax_get_included_terms( $term );

        echo '<div style="background: #fff; border: 1px solid #ccc; padding: 20px; margin: 20px; font-family: monospace;">';
        echo '<h3>HyperTaxonomy Debug Info</h3>';
        $tax_obj   = get_taxonomy( $taxonomy );
        $tax_label = $tax_obj ? $tax_obj->labels->singular_name : ucfirst( str_replace( '_', ' ', $taxonomy ) );
        echo '<p><strong>Current ' . esc_html( $tax_label ) . ':</strong> ' . esc_html( $term->name ) . ' (ID: ' . esc_html( $term_id ) . ')</p>';
        echo '<p><strong>Included IDs:</strong> ' . ( empty( $included_terms ) ? 'None' : esc_html( implode( ', ', array_keys( $included_terms ) ) ) ) . '</p>';

        if ( ! empty( $included_terms ) ) {
            echo '<p><strong>Included Names:</strong> ';
            $included_names = array();
            foreach ( $included_terms as $included_term ) {
                $included_names[] = $included_term->name;
            }
            echo esc_html( implode( ', ', $included_names ) );
            echo '</p>';
        }

        global $wp_query;

        if ( isset( $wp_query->query_vars['tax_query'] ) && is_array( $wp_query->query_vars['tax_query'] ) ) {
            echo '<p><strong>Tax Query:</strong><pre>' . esc_html( print_r( $wp_query->query_vars['tax_query'], true ) ) . '</pre></p>';
        }

        echo '<p><strong>Posts found:</strong> ' . esc_html( $wp_query->found_posts ) . '</p>';

        $contributing = htax_get_contributing_terms_for_current_page();
        echo '<p><strong>Contributing terms on current page:</strong> ' . ( empty( $contributing ) ? 'None' : esc_html( implode( ', ', $contributing ) ) ) . '</p>';

        // Show sticky posts
        $sticky_posts    = htax_get_sticky_posts_for_term( $term_id );
        $sticky_post_ids = ! empty( $sticky_posts ) ? wp_list_pluck( $sticky_posts, 'ID' ) : array();
        echo '<p><strong>Sticky post IDs:</strong> ' . ( empty( $sticky_post_ids ) ? 'None' : esc_html( implode( ', ', $sticky_post_ids ) ) ) . '</p>';

        echo '</div>';
    }
}

// ============================================================================
// META KEY HELPERS
// ============================================================================

/**
 * Get the current taxonomy from the screen object or request parameter.
 * Returns false if unavailable or not a valid htax taxonomy.
 *
 * @since 1.0.0
 *
 * @return string|false Taxonomy slug, or false.
 */
function htax_get_current_taxonomy() {
    $current_screen = get_current_screen();
    if ( $current_screen && isset( $current_screen->taxonomy ) ) {
        $taxonomy = $current_screen->taxonomy;
    } elseif ( isset( $_REQUEST['taxonomy'] ) ) {
        $taxonomy = sanitize_key( wp_unslash( $_REQUEST['taxonomy'] ) );
    } else {
        return false;
    }
    return htax_is_taxonomy_enabled( $taxonomy ) ? $taxonomy : false;
}

/**
 * Convert term search text to the form WordPress stores term names in.
 *
 * WordPress stores &, <, and > in term names as entities, but leaves quotes as typed. So
 * "R&D" has to be searched as "R&amp;D", while "O'Brien" has to stay as it is. Entities the
 * user typed are decoded first, so "R&amp;D" works too.
 *
 * @since 1.0.0
 *
 * @param string $search Search text.
 * @return string Search text in stored form.
 */
function htax_encode_term_search( $search ) {
    return htmlspecialchars( html_entity_decode( $search, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), ENT_NOQUOTES, 'UTF-8' );
}

/**
 * Check whether a tag with this exact name exists, using the same comparison as
 * wp_insert_term()'s duplicate check.
 *
 * term_exists() isn't enough here, because it also matches by slug. "OBrien" and "O'Brien"
 * share a slug, but wp_insert_term() would create the first as a new tag if the second exists.
 *
 * @since 1.0.0
 *
 * @param string $name Tag name as entered, without slashes.
 * @return bool True if a tag with this name exists.
 */
function htax_is_existing_tag_name( $name ) {
    $clean_name = wp_unslash( sanitize_term_field( 'name', wp_slash( $name ), 0, 'post_tag', 'db' ) );

    $matches = get_terms(
        array(
            'taxonomy'               => 'post_tag',
            'name'                   => $clean_name,
            'hide_empty'             => false,
            'update_term_meta_cache' => false,
        )
    );
    if ( is_wp_error( $matches ) ) {
        return false;
    }

    // The name query doesn't distinguish accented characters.
    foreach ( $matches as $match ) {
        if ( strtolower( $clean_name ) === strtolower( $match->name ) ) {
            return true;
        }
    }
    return false;
}

/**
 * Refuse the block editor's request to create a tag when the "prevent tag creation"
 * setting is on.
 *
 * The block editor creates a typed or pasted tag through a REST request as soon as it's
 * entered. Only requests sent from the post editing screens are refused, so other REST
 * clients keep working. The block editor also sends this request for an existing tag it
 * hasn't loaded yet, and uses the "already exists" reply, so those requests pass through.
 * Tags typed into the Classic Editor are handled by htax_remove_new_tags_from_post_request().
 * Registered here (not in settings.php) because settings.php only loads inside is_admin(),
 * but REST API requests are not admin.
 *
 * @since 1.0.0
 *
 * @param mixed           $response Response to replace the requested one, usually null.
 * @param array           $handler  Route handler.
 * @param WP_REST_Request $request  The request.
 * @return mixed $response unchanged, or WP_Error to refuse the request.
 */
function htax_maybe_prevent_tag_creation( $response, $handler, $request ) {
    if ( 'POST' !== $request->get_method() || '/wp/v2/tags' !== $request->get_route() ) {
        return $response;
    }

    if ( empty( htax_get_setting( 'prevent_tag_creation' ) ) ) {
        return $response;
    }

    $referer = wp_get_referer();
    $screen  = $referer ? basename( (string) wp_parse_url( $referer, PHP_URL_PATH ) ) : '';
    if ( ! in_array( $screen, array( 'post.php', 'post-new.php' ), true ) ) {
        return $response;
    }

    if ( htax_is_existing_tag_name( (string) $request->get_param( 'name' ) ) ) {
        return $response;
    }

    return new WP_Error(
        'tag_creation_disabled',
        __( 'Creating new tags is disabled. Please select from existing tags.', 'hypertaxonomy' ),
        array( 'status' => 403 )
    );
}
