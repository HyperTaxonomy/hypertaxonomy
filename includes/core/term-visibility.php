<?php
/**
 * Term Visibility Functions
 *
 * Handles term visibility logic, including hidden terms and user permissions.
 *
 * @package HyperTaxonomy
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Check whether a term is marked as hidden, even where that has no effect.
 *
 * The mark is kept, but ignored, while Visibility is off for the term's taxonomy. Use this to
 * read or copy the mark; use htax_is_term_hidden() to decide what to show.
 *
 * @since 1.0.0
 * @param int $term_id Term ID.
 * @return bool
 */
function htax_is_term_marked_hidden( $term_id ): bool {
    return (bool) get_term_meta( $term_id, '_htax_is_hidden', true );
}

/**
 * Check if a term is hidden: marked as hidden, in a taxonomy where Visibility is on
 *
 * @since 1.0.0
 * @param int $term_id Term ID to check.
 * @return bool True if term is hidden, false otherwise.
 */
function htax_is_term_hidden( $term_id ) {
    return htax_is_term_marked_hidden( $term_id )
        && in_array( (int) $term_id, array_map( 'intval', htax_get_all_hidden_term_ids() ), true );
}

/**
 * Leave hidden terms out of a list of term IDs, for every viewer.
 *
 * Used for relationship data (included terms, synonyms, related terms, redirect targets),
 * which describes the public vocabulary: a hidden term is left out for everyone, editors
 * included. Results are then the same for all viewers, so they can be cached and shared, and
 * they don't depend on the request method. A hidden term's own record follows the viewer's
 * permissions instead; see htax_filter_rest_prepare_term().
 *
 * @since 1.0.0
 * @param int[] $term_ids Term IDs.
 * @return int[] The IDs that aren't hidden, in their original order.
 */
function htax_remove_hidden_term_ids( array $term_ids ): array {
    $hidden = htax_get_all_hidden_term_ids();
    if ( empty( $hidden ) || empty( $term_ids ) ) {
        return array_values( array_map( 'intval', $term_ids ) );
    }
    $hidden_set = array_flip( $hidden );
    $out        = array();
    foreach ( $term_ids as $id ) {
        $id = (int) $id;
        if ( ! isset( $hidden_set[ $id ] ) ) {
            $out[] = $id;
        }
    }
    return $out;
}

/**
 * Check whether the current request comes from wp-admin rather than the front end.
 *
 * AJAX and REST requests serve both, so they're judged by the page that sent them. One with
 * no referring page, such as an API client, isn't a front-end visitor and counts as admin.
 *
 * @since 1.0.0
 *
 * @return bool True for wp-admin screens, requests sent from them, and API clients.
 */
function htax_is_admin_request() {
    if ( ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
        return is_admin();
    }

    $referer = wp_get_raw_referer();
    if ( ! $referer ) {
        return true;
    }

    $referer_path = (string) wp_parse_url( $referer, PHP_URL_PATH );
    $admin_path   = (string) wp_parse_url( admin_url(), PHP_URL_PATH );
    return 0 === strpos( $referer_path, $admin_path );
}

/**
 * Check whether the request is someone working in wp-admin, where post terms are never hidden.
 *
 * Checking is_admin() alone isn't enough: it's also true for AJAX requests that visitors send from the
 * front end, such as a theme's "load more". Those without a referring page count as admin
 * requests, so an AJAX request also needs a user who can edit posts.
 *
 * @since 1.0.0
 *
 * @return bool True for wp-admin screens, and for AJAX requests sent from them by an editor of posts.
 */
function htax_is_admin_screen_request(): bool {
    return is_admin() && ( ! wp_doing_ajax() || ( htax_is_admin_request() && current_user_can( 'edit_posts' ) ) );
}

/**
 * Check if current user can see hidden terms
 *
 * On the front end, the site-wide hidden_terms_visibility setting alone decides, so "Hidden
 * from all users" hides terms from administrators too. In wp-admin, the
 * manage_term_visibility and manage_term_relationships capabilities also grant access: those
 * who manage hidden terms can always work with them there, and those who edit relationships
 * see every term their changes affect, hidden or not.
 *
 * @since 1.0.0
 * @param string $taxonomy Optional. Taxonomy slug (reserved for filter hooks).
 * @return bool True if user can see hidden terms, false otherwise.
 */
function htax_can_see_hidden_terms( $taxonomy = '' ) {
    if ( htax_is_admin_request()
         && ( current_user_can( 'manage_term_visibility' ) || current_user_can( 'manage_term_relationships' ) ) ) {
        return true;
    }

    $visibility = htax_get_setting( 'hidden_terms_visibility' );

    switch ( $visibility ) {
        case 'all':
            return true;
        case 'post_editors':
            return current_user_can( 'edit_posts' );
        case 'none':
        default:
            return false;
    }
}

/**
 * Get the term IDs to hide from the code currently asking for terms.
 *
 * Hidden terms don't exist for a viewer who can't see them, including for plugins that know
 * nothing about hidden terms. Applies only to front-end, REST and AJAX read requests: writes
 * need the real terms, as do wp-admin, cron and CLI.
 *
 * Some callers keep the real terms:
 * - HyperTaxonomy itself, which applies visibility on its own and builds caches shared
 *   between viewers.
 * - WordPress's term queries and object term cache, which write to what get_term() returns
 *   (a null there is a fatal error) and store full term lists shared between viewers:
 *   the per-post term cache, and the {taxonomy}_children option that holds each taxonomy's
 *   hierarchy. get_the_terms() results are filtered afterward by htax_filter_get_the_terms().
 * - Core functions that change data, which can run during a read request.
 * - The queried object and tax queries, so that hidden archives still 404 and posts carrying
 *   hidden terms are never excluded.
 * - Core functions walking a visible term's ancestors, which read each ancestor without checking:
 *   get_ancestors(), Walker_Category, and get_term_link() and get_term_parents_list() (fatal on a
 *   null ancestor). Asking those last two about the hidden term itself finds nothing.
 *
 * @since 1.0.0
 * @param WP_Term|null $term The term being looked up, when the caller is a single-term lookup.
 * @param int          $skip_frames Backtrace frames to skip before looking for the caller.
 * @return int[] Term IDs to hide; empty when nothing should be hidden.
 */
function htax_get_term_ids_hidden_from_caller( ?WP_Term $term = null, int $skip_frames = 1 ): array {
    if ( ! did_action( 'init' ) || wp_doing_cron() || ( is_admin() && ! wp_doing_ajax() ) ) {
        return array();
    }
    $method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
    if ( 'GET' !== $method && 'HEAD' !== $method ) {
        return array();
    }

    // Reads its list directly from the database, so this can't recurse into a term query.
    $hidden = htax_get_all_hidden_term_ids();
    if ( empty( $hidden ) || htax_can_see_hidden_terms() ) {
        return array();
    }

    $real_term_callers = array(
        'populate_terms',
        'get_object_term_cache',
        'update_object_term_cache',
        'get_the_terms',
        'is_object_in_term',
        '_get_term_hierarchy',
        'get_queried_object',
        'get_ancestors',
        'transform_query',
        'wp_insert_term',
        'wp_update_term',
        'wp_delete_term',
        'wp_insert_post',
        'wp_set_object_terms',
        'wp_remove_object_terms',
        'wp_delete_object_term_relationships',
        '_update_term_count_on_transition_post_status',
    );
    $core_dir          = wp_normalize_path( ABSPATH . WPINC );
    $plugin_dir        = wp_normalize_path( HTAX_PLUGIN_DIR );

    // Arguments are only needed for a single-term lookup, which reaches here only for a hidden term.
    foreach ( array_slice( debug_backtrace( $term ? 0 : DEBUG_BACKTRACE_IGNORE_ARGS, 16 ), $skip_frames ) as $frame ) {
        if ( in_array( $frame['function'], $real_term_callers, true ) ) {
            return array();
        }
        if ( 'Walker_Category' === ( $frame['class'] ?? '' ) ) {
            return array();
        }
        if ( $term && 'get_term_link' === $frame['function'] && ! htax_is_requested_term( $term, $frame['args'][0] ?? null ) ) {
            return array();
        }
        if ( $term && 'get_term_parents_list' === $frame['function'] ) {
            $ancestors = htax_request_cache( 'visible_term_ancestors' );
            if ( isset( $ancestors[ (int) $term->term_id ] ) ) {
                return array();
            }
        }
        // The first file outside WordPress core is the code asking.
        $file = isset( $frame['file'] ) ? wp_normalize_path( $frame['file'] ) : $core_dir;
        if ( 0 !== strpos( $file, $core_dir ) ) {
            return 0 === strpos( $file, $plugin_dir ) ? array() : $hidden;
        }
    }
    return $hidden;
}

/**
 * Note the ancestors of a visible term, which get_term_parents_list() is about to read unchecked.
 *
 * That function overwrites its own argument while looping, so a backtrace can't tell which term it
 * was asked about. It returns early for a term hidden from the viewer, so it only reaches
 * get_ancestors() for a term they can see.
 *
 * @since 1.0.0
 * @param int[]      $ancestors Ancestor IDs.
 * @param int|string $object_id Term ID.
 * @return int[] Ancestor IDs, unchanged.
 */
function htax_note_visible_term_ancestors( $ancestors, $object_id ) {
    $hidden = array_flip( array_map( 'intval', htax_get_all_hidden_term_ids() ) );
    if ( ! isset( $hidden[ (int) $object_id ] ) ) {
        $noted = &htax_request_cache( 'visible_term_ancestors' );
        foreach ( (array) $ancestors as $ancestor_id ) {
            if ( isset( $hidden[ (int) $ancestor_id ] ) ) {
                $noted[ (int) $ancestor_id ] = true;
            }
        }
    }
    return $ancestors;
}

/**
 * Check whether a term is the one get_term_link() was asked for, rather than one of its ancestors.
 *
 * @since 1.0.0
 * @param WP_Term $term  Term being looked up.
 * @param mixed   $asked get_term_link()'s first argument: a term object, ID or slug.
 * @return bool
 */
function htax_is_requested_term( WP_Term $term, $asked ): bool {
    if ( is_object( $asked ) ) {
        return (int) $asked->term_id === (int) $term->term_id;
    }
    return (string) $asked === (string) $term->term_id || (string) $asked === $term->slug;
}

/**
 * Make a hidden term not found when looked up by someone who can't see it.
 *
 * @since 1.0.0
 * @param WP_Term|mixed $term Term.
 * @return WP_Term|mixed|null The term, or null when hidden from this caller.
 */
function htax_hide_term_on_read( $term ) {
    static $hidden = null;

    if ( ! ( $term instanceof WP_Term ) || ! did_action( 'init' ) ) {
        return $term;
    }
    // A page makes thousands of lookups: rule out visible terms before anything costlier.
    if ( null === $hidden ) {
        $hidden = array_flip( array_map( 'intval', htax_get_all_hidden_term_ids() ) );
    }
    if ( isset( $hidden[ (int) $term->term_id ] ) && htax_get_term_ids_hidden_from_caller( $term ) ) {
        return null;
    }
    return $term;
}

/**
 * Apply the same rule to a list a public API function read from a cache shared between viewers.
 *
 * Those caches hold the real terms, so what comes out depends on who is asking: HyperTaxonomy's
 * own code gets the full list and applies visibility itself, as the search index needs, while
 * another plugin gets what the current viewer may see. Call this directly from the API function
 * that the other plugin called, so that the backtrace finds that plugin.
 *
 * @since 1.0.0
 * @param WP_Term[] $terms Terms indexed by term ID.
 * @return WP_Term[] Terms the code asking may see.
 */
function htax_remove_terms_hidden_from_caller( array $terms ): array {
    // Frame 2 is the API function; its file is whoever called it.
    $hidden = htax_get_term_ids_hidden_from_caller( null, 2 );
    return $hidden ? array_diff_key( $terms, array_flip( array_map( 'intval', $hidden ) ) ) : $terms;
}

/**
 * Leave hidden terms out of term queries for someone who can't see them.
 *
 * Covers everything built on WP_Term_Query: get_terms(), get_tags(), get_categories(),
 * wp_get_object_terms(), wp_count_terms(), get_term_by(), tag clouds and term list blocks.
 * Done in SQL because the term query cache is keyed on the SQL, so viewers don't share results.
 *
 * @since 1.0.0
 * @param array $clauses Term query clauses.
 * @return array Clauses.
 */
function htax_hide_terms_in_term_queries( $clauses ) {
    global $wpdb;
    $hidden = array_map( 'intval', htax_get_term_ids_hidden_from_caller() );
    if ( $hidden ) {
        $clauses['where'] .= $wpdb->prepare(
            ' AND t.term_id NOT IN (' . implode( ',', array_fill( 0, count( $hidden ), '%d' ) ) . ')',
            $hidden
        );
    }
    return $clauses;
}

/**
 * Keep hidden terms on a post when someone who can't see them saves it.
 *
 * Their editor never showed those terms, so a save that replaces the post's terms would
 * drop them without anyone having chosen to. Only applies to logged-in users: cron, CLI and
 * imports remove terms deliberately. Removing a hidden term takes a user who can see it.
 *
 * @since 1.0.0
 * @param int    $object_id  Object ID.
 * @param array  $terms      Terms passed to wp_set_object_terms().
 * @param array  $tt_ids     New term taxonomy IDs.
 * @param string $taxonomy   Taxonomy.
 * @param bool   $append     Whether terms were appended.
 * @param array  $old_tt_ids Previous term taxonomy IDs.
 * @return void
 */
function htax_keep_hidden_terms_on_save( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ): void {
    global $wpdb;

    if ( $append || wp_doing_cron() || ! is_user_logged_in() || htax_can_see_hidden_terms( $taxonomy ) ) {
        return;
    }
    $removed = array_values( array_diff( array_map( 'intval', (array) $old_tt_ids ), array_map( 'intval', (array) $tt_ids ) ) );
    if ( empty( $removed ) ) {
        return;
    }

    $placeholders = implode( ',', array_fill( 0, count( $removed ), '%d' ) );
    $term_ids     = array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
        "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id IN ($placeholders)",
        $removed
    ) ) );
    $keep         = array_values( array_intersect( $term_ids, array_map( 'intval', htax_get_all_hidden_term_ids() ) ) );
    if ( $keep ) {
        wp_add_object_terms( $object_id, $keep, $taxonomy );
    }
}

/**
 * Get all hidden term IDs from the database
 *
 * Returns every term that is marked as hidden in a taxonomy where Visibility is on,
 * regardless of the current user. Use htax_get_visible_term_ids() when you need to
 * apply permission checks per user.
 *
 * @since 1.0.0
 * @return int[] Array of term IDs, empty array on error or when none exist.
 */
function htax_get_all_hidden_term_ids() {
    $cached = htax_get_transient( 'htax_hidden_terms' );
    if ( false !== $cached ) {
        return $cached;
    }

    $taxonomies = htax_get_taxonomies_with_feature( 'visibility' );
    if ( ! $taxonomies ) {
        return array();
    }

    global $wpdb;
    $ids = $wpdb->get_col( $wpdb->prepare(
        "SELECT DISTINCT tm.term_id FROM {$wpdb->termmeta} tm
         INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
         WHERE tm.meta_key = '_htax_is_hidden'
         AND tm.meta_value = '1'
         AND tt.taxonomy IN (" . htax_sql_placeholders( count( $taxonomies ), 's' ) . ')',
        ...$taxonomies
    ) );

    if ( htax_handle_db_error( 'get_all_hidden_term_ids', array() ) !== false ) {
        return array();
    }

    $result = array_map( 'intval', $ids );
    htax_set_transient( 'htax_hidden_terms', $result, htax_get_cache_duration( 'relationship' ) );
    return $result;
}

/**
 * Get visible WP taxonomy descendants of a term for the current user.
 *
 * For authorized users, returns all descendants (identical to get_term_children).
 * For others, returns only descendants that are not marked hidden. Because hidden
 * is propagated to descendants at write time (htax_hide_term),
 * a simple flat exclude is sufficient — no ancestor-chain traversal needed.
 *
 * @since 1.0.0
 * @param int    $term_id  Parent term ID whose descendants to retrieve.
 * @param string $taxonomy Taxonomy slug.
 * @return int[] Visible descendant term IDs (flat list, cast to int).
 */
function htax_get_visible_wp_descendants( int $term_id, string $taxonomy ): array {
    $children = get_term_children( $term_id, $taxonomy );
    if ( is_wp_error( $children ) || empty( $children ) ) {
        return array();
    }

    if ( htax_can_see_hidden_terms( $taxonomy ) ) {
        return array_map( 'intval', $children );
    }

    $hidden_set = array_flip( htax_get_all_hidden_term_ids() );
    return array_values( array_filter(
        array_map( 'intval', $children ),
        function ( $id ) use ( $hidden_set ) {
            return ! isset( $hidden_set[ $id ] );
        }
    ) );
}

/**
 * Mark a term and all its WP descendants as hidden.
 *
 * Fires htax_term_visibility_changed for each newly marked term, which also hides the terms
 * that redirect to it (htax_cascade_hidden_to_redirects()). Marking every term keeps the
 * hidden state explicit, so that htax_get_all_hidden_term_ids() is always a complete set.
 *
 * Doesn't require Visibility to be on for the taxonomy: where it's off, the mark has no
 * effect until it's turned on.
 *
 * @since 1.0.0
 * @param int    $term_id  Term ID.
 * @param string $taxonomy Taxonomy slug.
 * @return void
 */
function htax_hide_term( int $term_id, string $taxonomy ): void {
    $term_ids = array( $term_id );
    if ( is_taxonomy_hierarchical( $taxonomy ) ) {
        $descendants = get_term_children( $term_id, $taxonomy );
        $term_ids    = is_wp_error( $descendants ) ? $term_ids : array_merge( $term_ids, array_map( 'intval', $descendants ) );
    }

    $marked = array();
    foreach ( $term_ids as $id ) {
        if ( ! htax_is_term_marked_hidden( $id ) && update_term_meta( $id, '_htax_is_hidden', '1' ) ) {
            $marked[] = $id;
        }
    }

    // Recorded for htax_get_terms_hidden_in_request().
    $hidden_in_request  = &htax_request_cache( 'hidden_in_request' );
    $hidden_in_request += array_fill_keys( $marked, true );

    foreach ( $marked as $id ) {
        do_action( 'htax_term_visibility_changed', $id, $taxonomy );
    }
}

/**
 * Get the terms marked as hidden so far in this request, including by a cascade.
 *
 * @since 1.0.0
 * @return int[] Term IDs.
 */
function htax_get_terms_hidden_in_request(): array {
    return array_keys( htax_request_cache( 'hidden_in_request' ) );
}

/**
 * Hide a redirecting term if its target is hidden, along with its descendants.
 *
 * A redirect would otherwise reveal the hidden term's address, and usually its name. Applies
 * where Redirects is on for the redirecting term's taxonomy; Visibility may be off there.
 *
 * Hooked to htax_redirect_changed before the search index handler, which reads the result.
 *
 * @since 1.0.0
 * @param int    $term_id   Redirecting term ID.
 * @param string $taxonomy  Its taxonomy.
 * @param int    $target_id Redirect target ID.
 * @return void
 */
function htax_hide_redirect_to_hidden_term( $term_id, $taxonomy, $target_id ): void {
    if ( htax_is_term_hidden( $target_id ) && in_array( $taxonomy, htax_get_taxonomies_with_feature( 'redirects' ), true ) ) {
        htax_hide_term( (int) $term_id, $taxonomy );
    }
}

/**
 * When a term is hidden, hide the terms that redirect to it.
 *
 * Hooked to htax_term_visibility_changed, so it covers every way of hiding a term and repeats
 * for each term it hides. Does nothing when a term is made visible.
 *
 * @since 1.0.0
 * @param int $term_id Term ID.
 * @return void
 */
function htax_cascade_hidden_to_redirects( $term_id ): void {
    if ( ! htax_is_term_hidden( $term_id ) ) {
        return;
    }
    foreach ( htax_get_ids_of_redirects_to( (int) $term_id ) as $source_id ) {
        $source = htax_get_valid_term( $source_id );
        if ( $source ) {
            htax_hide_redirect_to_hidden_term( $source_id, $source->taxonomy, $term_id );
        }
    }
}

/**
 * Find out why a term can't be made visible.
 *
 * A term stays hidden while a term above it, or the term it redirects to, is hidden.
 *
 * @since 1.0.0
 * @param int   $term_id          Term ID.
 * @param int[] $becoming_visible Optional. Hidden terms about to be made visible, which don't count.
 * @return string 'parent', 'redirect', or '' when the term can be made visible.
 */
function htax_get_unhide_blocker( int $term_id, array $becoming_visible = array() ): string {
    $term = htax_get_valid_term( $term_id );
    if ( ! $term ) {
        return '';
    }

    if ( $term->parent && is_taxonomy_hierarchical( $term->taxonomy ) ) {
        foreach ( get_ancestors( $term_id, $term->taxonomy, 'taxonomy' ) as $ancestor_id ) {
            if ( htax_is_term_marked_hidden( $ancestor_id ) && ! in_array( (int) $ancestor_id, $becoming_visible, true ) ) {
                return 'parent';
            }
        }
    }

    if ( in_array( $term->taxonomy, htax_get_taxonomies_with_feature( 'redirects' ), true ) ) {
        $target = htax_get_redirect_target( $term_id );
        if ( $target && ! in_array( (int) $target->term_id, $becoming_visible, true ) && htax_is_term_hidden( $target->term_id ) ) {
            return 'redirect';
        }
    }

    return '';
}

/**
 * Get the message explaining why a term can't be made visible.
 *
 * @since 1.0.0
 * @param string $blocker Result of htax_get_unhide_blocker().
 * @return string Message, or '' when nothing prevents it.
 */
function htax_get_unhide_blocker_message( string $blocker ): string {
    switch ( $blocker ) {
        case 'parent':
            return __( 'Cannot make visible: a parent term is hidden. Make the parent term visible first.', 'hypertaxonomy' );
        case 'redirect':
            return __( 'Cannot make visible: the term it redirects to is hidden. Make that term visible or remove the redirect first.', 'hypertaxonomy' );
        default:
            return '';
    }
}

/**
 * Get the hidden terms that would be made visible together with the given ones.
 *
 * Leaves out terms that have to stay hidden (see htax_get_unhide_blocker()). With
 * $with_dependents, adds the hidden descendants of the given terms and the hidden terms that
 * redirect to them, repeated for each term added.
 *
 * @since 1.0.0
 * @param int[] $term_ids        Terms to make visible; those not marked as hidden are ignored.
 * @param bool  $with_dependents Whether to include dependent terms.
 * @return int[] Term IDs.
 */
function htax_get_terms_to_make_visible( array $term_ids, bool $with_dependents ): array {
    $set   = array();
    $queue = array_map( 'intval', $term_ids );

    while ( $queue ) {
        $term_id = array_shift( $queue );
        $term    = isset( $set[ $term_id ] ) || ! htax_is_term_marked_hidden( $term_id ) ? false : htax_get_valid_term( $term_id );
        if ( ! $term ) {
            continue;
        }
        $set[ $term_id ] = $term_id;

        if ( $with_dependents ) {
            $descendants = is_taxonomy_hierarchical( $term->taxonomy ) ? get_term_children( $term_id, $term->taxonomy ) : array();
            $redirects   = htax_get_ids_of_redirects_to( $term_id, htax_get_taxonomies_with_feature( 'redirects' ) );
            $queue       = array_merge( $queue, is_wp_error( $descendants ) ? array() : array_map( 'intval', $descendants ), $redirects );
        }
    }

    // Taking out a term that stays hidden can leave others blocked by it, so repeat until none are.
    do {
        $blocked = array_filter( $set, static function ( $term_id ) use ( $set ) {
            return '' !== htax_get_unhide_blocker( $term_id, $set );
        } );
        $set     = array_diff_key( $set, $blocked );
    } while ( $blocked );

    return array_values( $set );
}

/**
 * Tell the user how many terms were hidden in this request besides the ones they chose to hide.
 *
 * @since 1.0.0
 * @param int[] $exclude Terms the user knows about: the one being hidden, and any hidden earlier in the request.
 * @return void
 */
function htax_add_also_hidden_notice( array $exclude ): void {
    $count = count( array_diff( htax_get_terms_hidden_in_request(), array_map( 'intval', $exclude ) ) );
    if ( $count ) {
        htax_add_admin_notice( htax_get_also_hidden_message( $count ), 'info' );
    }
}

/**
 * Get the message saying how many child terms and redirects were hidden along with a term.
 *
 * @since 1.0.0
 * @param int $count Number of terms.
 * @return string
 */
function htax_get_also_hidden_message( int $count ): string {
    return sprintf(
        /* translators: %d: number of terms */
        _n( '%d child term or redirect was also marked as hidden.', '%d child terms and redirects were also marked as hidden.', $count, 'hypertaxonomy' ),
        $count
    );
}

/**
 * Make hidden terms visible, optionally with the terms that were hidden because of them.
 *
 * Hiding a term hides its descendants and redirects, but making it visible doesn't reverse
 * that unless $with_dependents is set.
 *
 * @since 1.0.0
 * @param int[] $term_ids        Term IDs.
 * @param bool  $with_dependents Whether to include hidden descendants and redirects.
 * @return int[] IDs of the terms made visible.
 */
function htax_make_terms_visible( array $term_ids, bool $with_dependents = false ): array {
    $term_ids = htax_get_terms_to_make_visible( $term_ids, $with_dependents );
    foreach ( $term_ids as $term_id ) {
        delete_term_meta( $term_id, '_htax_is_hidden' );
    }
    foreach ( $term_ids as $term_id ) {
        do_action( 'htax_term_visibility_changed', $term_id, htax_get_valid_term( $term_id )->taxonomy );
    }
    return $term_ids;
}

/**
 * Propagate hidden flag when a term is moved under a hidden parent.
 *
 * Runs on edited_term at priority 21 (after htax_cleanup_hierarchy_conflicts at 20).
 * Uses the pre-edit parent cached at edit_term priority 5 to detect whether the
 * parent actually changed. When the new parent is hidden, cascades the hidden flag
 * to the term and all its descendants.
 *
 * @since 1.0.0
 * @param int    $term_id  Term ID that was edited.
 * @param int    $tt_id    Term taxonomy ID (key for the pre-edit data transient).
 * @param string $taxonomy Taxonomy slug.
 * @return void
 */
function htax_cascade_hidden_on_reparent( int $term_id, int $tt_id, string $taxonomy ): void {
    if ( ! is_taxonomy_hierarchical( $taxonomy ) ) {
        return;
    }

    $old_data   = htax_get_transient( 'htax_term_data_' . $tt_id );
    $old_parent = isset( $old_data['parent'] ) ? (int) $old_data['parent'] : 0;

    $term = get_term( $term_id, $taxonomy );
    if ( ! $term || is_wp_error( $term ) ) {
        return;
    }

    $new_parent = (int) $term->parent;

    // Only act when the parent actually changed to a hidden term.
    if ( $old_parent === $new_parent || ! $new_parent ) {
        return;
    }

    if ( htax_is_term_marked_hidden( $new_parent ) ) {
        htax_hide_term( $term_id, $taxonomy );
    }
}

/**
 * Propagate hidden flag when a new term is created under a hidden parent.
 *
 * Runs on created_term at priority 21. Unlike the reparent case there is no
 * before/after comparison — we simply check whether the new term's parent is
 * hidden and, if so, hide the term. The term has no descendants at creation
 * time so no further cascade is needed.
 *
 * @since 1.0.0
 * @param int    $term_id  Term ID that was created.
 * @param int    $tt_id    Term taxonomy ID (unused; present to match hook signature).
 * @param string $taxonomy Taxonomy slug.
 * @return void
 */
function htax_cascade_hidden_on_create( int $term_id, int $tt_id, string $taxonomy ): void {
    if ( ! is_taxonomy_hierarchical( $taxonomy ) ) {
        return;
    }

    $term = get_term( $term_id, $taxonomy );
    if ( ! $term || is_wp_error( $term ) || ! $term->parent ) {
        return;
    }

    if ( htax_is_term_marked_hidden( $term->parent ) ) {
        htax_hide_term( $term_id, $taxonomy );
    }
}

/**
 * Hide every descendant of a hidden term, and every term redirecting to one, that isn't hidden yet.
 *
 * Called on plugin activation to repair visibility state that may have drifted
 * while HT was inactive (e.g. hierarchy restructured via WP admin, WP-CLI, or
 * a third-party importer that does not fire HT's term hooks), and when Visibility
 * or Redirects is turned on or off.
 *
 * Safe to call multiple times: terms already marked as hidden are skipped.
 *
 * @since 1.0.0
 * @return void
 */
function htax_repair_visibility_cascade(): void {
    $hidden_ids = htax_get_all_hidden_term_ids();
    htax_prime_redirects_to( $hidden_ids );

    foreach ( $hidden_ids as $term_id ) {
        $term = htax_get_valid_term( $term_id );
        if ( $term ) {
            htax_hide_term( $term_id, $term->taxonomy );
            htax_cascade_hidden_to_redirects( $term_id );
        }
    }
}

/**
 * Bring hidden terms up to date when Visibility or Redirects is turned on or off for a taxonomy.
 *
 * A hidden mark has no effect while Visibility is off. Turning it on can therefore hide terms
 * whose children or redirects aren't marked yet, and either way the index has to follow.
 * Runs after the settings handlers that clear caches and queue reindexing.
 *
 * @since 1.0.0
 * @param mixed $old_value Previous htax_settings value.
 * @param mixed $new_value New htax_settings value.
 * @return void
 */
function htax_update_hidden_terms_on_feature_change( $old_value, $new_value ): void {
    $old_value = is_array( $old_value ) ? $old_value : array();
    $new_value = is_array( $new_value ) ? $new_value : array();

    $changed = static function ( string $feature ) use ( $old_value, $new_value ): bool {
        $old = htax_get_taxonomies_with_feature( $feature, $old_value );
        $new = htax_get_taxonomies_with_feature( $feature, $new_value );
        return array_diff( $old, $new ) || array_diff( $new, $old );
    };

    $visibility_changed = $changed( 'visibility' );
    if ( $visibility_changed || $changed( 'redirects' ) ) {
        htax_repair_visibility_cascade();
    }
    if ( $visibility_changed ) {
        htax_get_search_index()->refresh_hidden_flags();
    }
}

/**
 * Treat hidden terms as non-existent in frontend post queries for unprivileged users.
 *
 * Hooked to parse_tax_query, after WordPress has turned every taxonomy query var
 * (tag, cat, tag__in, taxonomy=term, tax_query, REST filters) into tax clauses. For
 * users who cannot see hidden terms, hidden terms are removed from every positive
 * clause (IN / AND), as if they did not exist:
 *
 * - A clause whose terms were all hidden matches nothing, as a query for a
 *   nonexistent term would; an AND clause requiring a hidden term matches nothing.
 * - include_children on a hierarchical clause is expanded to visible descendants
 *   only, so a visible parent doesn't reach posts through a hidden child.
 * - NOT IN / EXISTS / NOT EXISTS clauses are left unchanged.
 *
 * Posts are never excluded for carrying a hidden term: they remain discoverable
 * through their other terms and in unfiltered lists.
 *
 * @since 1.0.0
 * @param WP_Query $query The current query.
 * @return void
 */
function htax_hide_terms_in_tax_query( WP_Query $query ): void {
    if ( htax_is_admin_screen_request() || htax_can_see_hidden_terms() ) {
        return;
    }
    if ( ! ( $query->tax_query instanceof WP_Tax_Query ) || empty( $query->tax_query->queries ) ) {
        return;
    }

    $hidden_ids = htax_get_all_hidden_term_ids();
    if ( empty( $hidden_ids ) ) {
        return;
    }

    $query->tax_query->queries = htax_strip_hidden_terms_from_tax_clauses(
        $query->tax_query->queries,
        array_flip( array_map( 'intval', $hidden_ids ) )
    );
}

/**
 * Remove hidden terms from the positive clauses of a (nested) tax query array.
 *
 * See htax_hide_terms_in_tax_query() for the rules.
 *
 * @since 1.0.0
 * @param array $clauses    Tax query clauses (WP_Tax_Query::$queries format).
 * @param array $hidden_set Hidden term IDs as array keys.
 * @return array
 */
function htax_strip_hidden_terms_from_tax_clauses( array $clauses, array $hidden_set ): array {
    foreach ( $clauses as $key => $clause ) {
        if ( 'relation' === $key || ! is_array( $clause ) ) {
            continue;
        }
        if ( ! isset( $clause['taxonomy'] ) && ! isset( $clause['terms'] ) ) {
            $clauses[ $key ] = htax_strip_hidden_terms_from_tax_clauses( $clause, $hidden_set );
            continue;
        }

        $operator = strtoupper( $clause['operator'] ?? 'IN' );
        $taxonomy = (string) ( $clause['taxonomy'] ?? '' );
        if ( ! in_array( $operator, array( 'IN', 'AND' ), true ) || '' === $taxonomy || empty( $clause['terms'] ) ) {
            continue;
        }

        $field  = (string) ( $clause['field'] ?? 'term_id' );
        $tokens = is_array( $clause['terms'] ) ? $clause['terms'] : preg_split( '/[,\s]+/', (string) $clause['terms'] );
        $ids    = array();
        foreach ( $tokens as $token ) {
            if ( 'term_id' === $field || 'id' === $field ) {
                $term_id = (int) $token;
            } else {
                $term    = get_term_by( 'term_taxonomy_id' === $field ? 'term_taxonomy_id' : $field, $token, $taxonomy );
                $term_id = $term instanceof WP_Term ? (int) $term->term_id : 0;
            }
            if ( $term_id > 0 ) {
                $ids[] = $term_id;
            }
        }

        $visible = array_values( array_filter( $ids, function ( $id ) use ( $hidden_set ) {
            return ! isset( $hidden_set[ $id ] );
        } ) );
        $removed = count( $visible ) < count( $ids );

        $expand = ! empty( $clause['include_children'] ) && is_taxonomy_hierarchical( $taxonomy );
        if ( ! $removed && ! $expand ) {
            continue;
        }

        if ( $expand ) {
            $with_children = array();
            $has_hidden    = false;
            foreach ( $visible as $id ) {
                $with_children[] = $id;
                $children        = get_term_children( $id, $taxonomy );
                if ( ! is_wp_error( $children ) ) {
                    foreach ( $children as $child_id ) {
                        if ( isset( $hidden_set[ (int) $child_id ] ) ) {
                            $has_hidden = true;
                        } else {
                            $with_children[] = (int) $child_id;
                        }
                    }
                }
            }
            if ( ! $has_hidden && ! $removed ) {
                continue; // No hidden term involved — WordPress's own child expansion is identical.
            }
            $visible = array_values( array_unique( $with_children ) );
        }

        // An AND clause that required a hidden term, or a clause left with no terms,
        // matches nothing — just like a query for a term that doesn't exist.
        $matches_nothing = empty( $visible ) || ( 'AND' === $operator && $removed );

        $clauses[ $key ]['field']            = 'term_id';
        $clauses[ $key ]['terms']            = $matches_nothing ? array( 0 ) : $visible;
        $clauses[ $key ]['operator']         = $matches_nothing ? 'IN' : $operator;
        $clauses[ $key ]['include_children'] = false;
    }

    return $clauses;
}

/**
 * Return only the visible term IDs from an array, based on user permissions
 *
 * Removes term IDs that are hidden and that the current user doesn't have
 * permission to see. Used to sanitize user-submitted term IDs.
 *
 * @since 1.0.0
 * @param array $term_ids Array of term IDs to filter.
 * @return array Array of term IDs with hidden terms removed if user can't see them.
 */
function htax_get_visible_term_ids( $term_ids ) {
    if ( empty( $term_ids ) || ! is_array( $term_ids ) || htax_can_see_hidden_terms() ) {
        return $term_ids;
    }
    return htax_remove_hidden_term_ids( $term_ids );
}
