<?php
/**
 * Term Groups Core Functions
 *
 * Core functionality for the built-in Term Groups taxonomy. Provides functions
 * for working with included_groups and container_groups metadata, which integrate
 * with the term inclusion/container system.
 *
 * @package HyperTaxonomy
 * @since 1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Resolve a term selection given as include/exclude groups and terms.
 *
 * Order: include groups → exclude groups → include terms → exclude terms. Individual
 * term includes override group exclusions; individual term excludes always win. Groups
 * stand for their member terms in the taxonomy (descendant groups included). Every list
 * is comma-separated IDs or slugs (group slugs against the Term Groups taxonomy).
 *
 * Shared by the term display shortcodes, post lists, filter panels and search fields.
 *
 * @since 1.0.0
 * @param string $taxonomy       Taxonomy of the terms.
 * @param string $include_groups Groups whose member terms to include.
 * @param string $exclude_groups Groups whose member terms to exclude.
 * @param string $include_terms  Terms to include.
 * @param string $exclude_terms  Terms to exclude.
 * @return array {
 *     @type int[] $include_ids              Terms selected; with no include list given, empty means no limit.
 *     @type int[] $exclude_ids              Terms excluded.
 *     @type bool  $include_groups_specified Whether an include group list was given.
 *     @type bool  $include_terms_specified  Whether an include term list was given.
 * }
 */
function htax_resolve_term_selection( string $taxonomy, string $include_groups, string $exclude_groups, string $include_terms, string $exclude_terms ): array {
    $include_ids = array();
    $exclude_ids = array();

    if ( '' !== $include_groups ) {
        $include_ids = array_keys( htax_get_terms_in_groups( htax_parse_term_ids( $include_groups, HTAX_GROUP_TAXONOMY ), $taxonomy ) );
    }
    if ( '' !== $exclude_groups ) {
        $exclude_ids = array_keys( htax_get_terms_in_groups( htax_parse_term_ids( $exclude_groups, HTAX_GROUP_TAXONOMY ), $taxonomy ) );
        $include_ids = array_diff( $include_ids, $exclude_ids );
    }
    if ( '' !== $include_terms ) {
        $include_ids = array_merge( $include_ids, htax_parse_term_ids( $include_terms, $taxonomy ) );
    }
    if ( '' !== $exclude_terms ) {
        $exclude_ids = array_merge( $exclude_ids, htax_parse_term_ids( $exclude_terms, $taxonomy ) );
    }

    return array(
        'include_ids'              => array_values( array_diff( array_unique( array_map( 'intval', $include_ids ) ), array_map( 'intval', $exclude_ids ) ) ),
        'exclude_ids'              => array_values( array_unique( array_map( 'intval', $exclude_ids ) ) ),
        'include_groups_specified' => '' !== $include_groups,
        'include_terms_specified'  => '' !== $include_terms,
    );
}

/**
 * Get all terms from specified groups
 *
 * Mimics how WordPress handles get_terms() with 'child_of' parameter
 * Automatically expands group hierarchy like categories do
 *
 * @since 1.0
 *
 * @param array  $group_ids Array of group term IDs.
 * @param string $taxonomy  Taxonomy to get terms from. Default 'post_tag'.
 * @return WP_Term[] Array of WP_Term objects indexed by term_id.
 */
function htax_get_terms_in_groups( $group_ids, $taxonomy = 'post_tag' ) {
    return htax_remove_terms_hidden_from_caller( htax_load_terms_in_groups( $group_ids, $taxonomy ) );
}

/**
 * Read the members of the given groups, including hidden terms, from the cache shared by viewers.
 *
 * @since 1.0.0
 * @param int[]  $group_ids Group term IDs.
 * @param string $taxonomy  Taxonomy of the members.
 * @return WP_Term[] Terms indexed by term ID.
 */
function htax_load_terms_in_groups( $group_ids, $taxonomy ) {
    // With Group Assignment off, the taxonomy's stored memberships are kept but ignored.
    if ( empty( $group_ids ) || ! htax_taxonomy_has_feature( (string) $taxonomy, 'group_assignment' ) ) {
        return array();
    }

    // Expand parent groups to their children using native WordPress API.
    $expanded_group_ids = htax_get_group_hierarchy( $group_ids );

    // Each group is cached separately for targeted invalidation, as a list of term IDs:
    // these rows load on every page, and a large group's term objects are far bigger.
    // Separate cached groups from uncached so we can batch-query the latter.
    $all_term_ids_found = array(); // Indexed by term_id to handle overlaps.
    $uncached_ids       = array();

    // One query for every group's cached member list.
    htax_prime_transients( array_map( static fn( $group_id ) => 'htax_grp_' . $group_id . '_' . $taxonomy, $expanded_group_ids ) );

    foreach ( $expanded_group_ids as $group_id ) {
        $cache_key = 'htax_grp_' . $group_id . '_' . $taxonomy;
        $cached    = htax_get_transient( $cache_key );

        if ( false !== $cached ) {
            $all_term_ids_found += array_flip( $cached );
        } else {
            $uncached_ids[] = $group_id;
        }
    }

    if ( empty( $uncached_ids ) ) {
        return htax_get_terms_by_ids( array_keys( $all_term_ids_found ), $taxonomy );
    }

    // Batch-fetch all relationship rows for uncached groups in one query,
    // then split results by group, cache individually, and merge.
    global $wpdb;

    $table_name   = $wpdb->prefix . 'htax_term_relationships';
    $placeholders = htax_sql_placeholders( count( $uncached_ids ) );

    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT source_term_id, target_term_id
         FROM {$table_name}
         WHERE target_term_id IN ($placeholders)
         AND target_taxonomy = %s
         AND source_taxonomy = %s
         AND relationship_type = 'member_of'",
        array_merge( $uncached_ids, array( HTAX_GROUP_TAXONOMY, $taxonomy ) )
    ) );

    // Group term IDs by their source group.
    $term_ids_by_group = array_fill_keys( $uncached_ids, array() );
    $all_term_ids      = array();

    if ( ! empty( $rows ) ) {
        foreach ( $rows as $row ) {
            $gid = (int) $row->target_term_id;
            $tid = (int) $row->source_term_id;
            if ( isset( $term_ids_by_group[ $gid ] ) ) {
                $term_ids_by_group[ $gid ][] = $tid;
            }
            $all_term_ids[] = $tid;
        }
    }

    // Batch-fetch all WP_Term objects needed across all uncached groups at once.
    $term_objects = array();

    if ( ! empty( $all_term_ids ) ) {
        $fetched = get_terms( array(
            'taxonomy'   => $taxonomy,
            'include'    => array_unique( $all_term_ids ),
            'hide_empty' => false,
        ) );

        if ( ! is_wp_error( $fetched ) ) {
            foreach ( $fetched as $term ) {
                $term_objects[ $term->term_id ] = $term;
            }
        }
    }

    // Build per-group result sets, cache each individually, then merge.
    foreach ( $uncached_ids as $group_id ) {
        $group_term_ids = array();

        foreach ( $term_ids_by_group[ $group_id ] as $term_id ) {
            if ( isset( $term_objects[ $term_id ] ) ) {
                $group_term_ids[] = $term_id;
            }
        }

        $cache_key = 'htax_grp_' . $group_id . '_' . $taxonomy;
        htax_set_transient( $cache_key, $group_term_ids, htax_get_cache_duration( 'relationship' ) );

        $all_term_ids_found += array_flip( $group_term_ids );
    }

    return htax_get_terms_by_ids( array_keys( $all_term_ids_found ), $taxonomy );
}

/**
 * Get term objects for a list of IDs, loading any that aren't in memory in one query.
 *
 * @since 1.0.0
 * @param int[]  $term_ids Term IDs.
 * @param string $taxonomy Taxonomy.
 * @return WP_Term[] Terms indexed by term ID, in the order given. Terms that no longer exist are left out.
 */
function htax_get_terms_by_ids( array $term_ids, string $taxonomy ): array {
    _prime_term_caches( $term_ids );

    $terms = array();
    foreach ( $term_ids as $term_id ) {
        $term = get_term( $term_id, $taxonomy );
        if ( $term instanceof WP_Term ) {
            $terms[ $term_id ] = $term;
        }
    }
    return $terms;
}

/**
 * Get terms from included groups for a term.
 *
 * Reads includes_group relationships from database and expands to terms.
 * Mimics WordPress behavior - returns empty array if feature disabled or no groups set.
 *
 * Returns an empty array when the term is a redirect unless $include_redirect_data is true.
 *
 * @since 1.0
 *
 * @param int    $term_id              Term ID.
 * @param string $taxonomy             Term's taxonomy.
 * @param bool   $include_redirect_data When true, return data even if the term is a redirect.
 * @return WP_Term[] Array of WP_Term objects from included groups, indexed by term_id.
 */
function htax_get_terms_from_included_groups( $term_id, $taxonomy, bool $include_redirect_data = false ) {
    // Check if feature is enabled
    if ( ! htax_taxonomy_has_feature( $taxonomy, 'term_relationships' ) ) {
        return array();
    }

    if ( ! $include_redirect_data && htax_is_redirect_in_effect( (int) $term_id, $taxonomy ) ) {
        return array();
    }

    // Get included group IDs from database
    $group_ids = htax_get_direct_rel_group_ids( $term_id, 'includes' );

    if ( empty( $group_ids ) ) {
        return array();
    }

    // Get terms from these groups (automatically expands hierarchy)
    return htax_get_terms_in_groups( $group_ids, $taxonomy );
}

/**
 * Validate and filter group relationships
 *
 * Validates that group relationships don't create invalid configurations:
 * - Hierarchy conflicts: For hierarchical taxonomies with included groups, can't include
 *   groups that contain ancestor or descendant terms
 *
 * Note: Self-relationships are automatically filtered in JOIN queries via exclusion list.
 *
 * @since 1.0
 *
 * @param int    $term_id           Term ID being validated.
 * @param array  $group_ids         Array of group IDs to validate.
 * @param string $taxonomy          Taxonomy name.
 * @param string $relationship_type Type of relationship: 'included' or 'container'. Default 'included'.
 * @return array {
 *     Validation result.
 *
 *     @type array $valid_groups   Group IDs that passed validation.
 *     @type array $invalid_groups Associative array of group_id => reason for invalid groups.
 * }
 */
function htax_validate_and_filter_group_relationships( $term_id, $group_ids, $taxonomy, $relationship_type = 'included' ) {
    $result = array(
        'valid_groups'   => array(),
        'invalid_groups' => array(), // Format: group_id => reason
    );

    if ( empty( $group_ids ) ) {
        return $result;
    }

    $group_ids = array_unique( array_map( 'intval', $group_ids ) );

    // Check if taxonomy is hierarchical
    $is_hierarchical = is_taxonomy_hierarchical( $taxonomy );

    foreach ( $group_ids as $group_id ) {
        $is_valid = true;
        $reason   = '';

        // Get all terms in this group (with parent expansion)
        $group_terms = htax_get_terms_in_groups( array( $group_id ), $taxonomy );

        // NOTE: Self-relationships are automatically filtered in JOIN queries via exclusion list.

        // CHECK 1: Hierarchy conflicts (only for hierarchical taxonomies and included groups)
        if ( $is_valid && $is_hierarchical && 'included' === $relationship_type ) {
            // Check if any group members have parent-child relationship with this term
            foreach ( $group_terms as $member_term ) {
                // Check if member is parent or child of this term
                if ( term_is_ancestor_of( $term_id, $member_term->term_id, $taxonomy ) ||
                     term_is_ancestor_of( $member_term->term_id, $term_id, $taxonomy ) ) {
                    $is_valid = false;
                    $reason   = 'hierarchy-conflict';
                    break;
                }
            }
        }

        if ( $is_valid ) {
            $result['valid_groups'][] = $group_id;
        } else {
            $result['invalid_groups'][ $group_id ] = $reason;
        }
    }

    return $result;
}
