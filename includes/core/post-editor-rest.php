<?php
/**
 * Editor REST endpoints (htax/v1)
 *
 * Standalone endpoints that serve the block editor. Both require edit_posts
 * capability and are not intended for public or peer-site consumption.
 *
 * GET htax/v1/suggested-tags  — content-based tag suggestions for the post editor
 * GET htax/v1/term-meta       — badge metadata (redirect, hidden, inc/cont counts) for term pills
 *
 * @package HyperTaxonomy
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'rest_api_init', 'htax_register_term_meta_route' );

// htax_register_tag_suggestions_rest_route is hooked in includes/hooks/filters.php.

// ============================================================================
// SUGGESTED TAGS
// ============================================================================

/**
 * Register the content-based tag suggestions REST endpoint.
 *
 * @since 1.0.0
 */
function htax_register_tag_suggestions_rest_route(): void {
    register_rest_route( 'htax/v1', '/suggested-tags', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'htax_rest_suggested_tags',
        // Suggestions are built from the post's text and list the taxonomy's terms, so
        // require edit access to that post and the right to assign that taxonomy's terms.
        'permission_callback' => function ( WP_REST_Request $request ) {
            $taxonomy = get_taxonomy( sanitize_key( (string) $request['taxonomy'] ) );
            return current_user_can( 'edit_post', absint( $request['post_id'] ) )
                && $taxonomy
                && current_user_can( $taxonomy->cap->assign_terms );
        },
        'args' => array(
            'post_id'  => array(
                'required' => true,
                'sanitize_callback' => 'absint',
            ),
            'taxonomy' => array(
                'default' => 'post_tag',
                'sanitize_callback' => 'sanitize_key',
                'validate_callback' => 'taxonomy_exists',
            ),
            'per_page' => array(
                'default' => 10,
                'sanitize_callback' => 'absint',
            ),
        ),
    ) );
}

/**
 * Return tags not assigned to the post, ranked by how often their name
 * appears, as whole words, in the post's title, excerpt, and body.
 *
 * Ignore words (comma-separated, from settings) are stripped from the post
 * text before matching. Tags with zero matches are not returned. Response
 * format mirrors /wp/v2/tags so Gutenberg can consume it directly.
 *
 * @since 1.0.0
 * @param WP_REST_Request $request REST request.
 * @return WP_REST_Response|WP_Error
 */
function htax_rest_suggested_tags( WP_REST_Request $request ) {
    global $wpdb;

    if ( empty( htax_get_setting( 'content_tag_suggestions' ) ) ) {
        return rest_ensure_response( array() );
    }

    $post_id  = $request['post_id'];
    $taxonomy = $request['taxonomy'];
    $per_page = min( 50, max( 1, (int) $request['per_page'] ) );

    // Fetch stored post text; fall back to live post if not yet indexed.
    $row = $wpdb->get_row( $wpdb->prepare(
        "SELECT title, body, excerpt FROM {$wpdb->prefix}htax_post_text WHERE post_id = %d",
        $post_id
    ), ARRAY_A );

    if ( ! $row ) {
        $post = get_post( $post_id );
        if ( ! $post ) {
            return new WP_Error( 'invalid_post', __( 'Post not found.', 'hypertaxonomy' ), array( 'status' => 404 ) );
        }
        $row = array(
            'title'   => $post->post_title,
            'body'    => htax_extract_post_body( $post->post_content ),
            'excerpt' => $post->post_excerpt,
        );
    }

    // Ignore words and tag names match whole words only, in any case and any script: "Lion"
    // doesn't match "million".
    $words = array_filter( array_map( 'trim', explode( ',', (string) htax_get_setting( 'tag_suggestion_ignore_words' ) ) ) );

    $apply_ignore = static function ( string $text ) use ( $words ): string {
        foreach ( $words as $word ) {
            $text = (string) preg_replace( htax_whole_word_pattern( $word ), ' ', $text );
        }
        return $text;
    };

    $title_text   = $apply_ignore( (string) $row['title'] );
    $excerpt_text = $apply_ignore( (string) $row['excerpt'] );
    $body_text    = $apply_ignore( (string) $row['body'] );

    if ( trim( $title_text . $excerpt_text . $body_text ) === '' ) {
        return rest_ensure_response( array() );
    }

    $assigned = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
    if ( is_wp_error( $assigned ) ) {
        $assigned = array();
    }

    $terms = get_terms( array(
        'taxonomy'   => $taxonomy,
        'hide_empty' => false,
        'exclude'    => $assigned,
        'number'     => 0,
    ) );

    if ( is_wp_error( $terms ) || empty( $terms ) ) {
        return rest_ensure_response( array() );
    }

    $scored = array();
    foreach ( $terms as $term ) {
        $pattern       = htax_whole_word_pattern( $term->name );
        $title_count   = (int) preg_match_all( $pattern, $title_text );
        $excerpt_count = (int) preg_match_all( $pattern, $excerpt_text );
        $body_count    = (int) preg_match_all( $pattern, $body_text );

        if ( $title_count > 0 ) {
            $group = 0;
            $count = $title_count;
        } elseif ( $excerpt_count > 0 ) {
            $group = 1;
            $count = $excerpt_count;
        } elseif ( $body_count > 0 ) {
            $group = 2;
            $count = $body_count;
        } else {
            continue;
        }

        $scored[] = array(
            'term' => $term,
            'group' => $group,
            'count' => $count,
        );
    }

    if ( empty( $scored ) ) {
        return rest_ensure_response( array() );
    }

    usort( $scored, function ( $a, $b ) {
        if ( $a['group'] !== $b['group'] ) {
            return $a['group'] - $b['group'];
        }
        return $b['count'] - $a['count'];
    } );
    $scored = array_slice( $scored, 0, $per_page );

    $controller  = new WP_REST_Terms_Controller( $taxonomy );
    $context_req = new WP_REST_Request( 'GET' );
    $context_req->set_param( 'context', 'view' );
    $data = array();
    foreach ( $scored as $item ) {
        $prepared = $controller->prepare_item_for_response( $item['term'], $context_req );
        $data[]   = $controller->prepare_response_for_collection( $prepared );
    }

    return rest_ensure_response( $data );
}

/**
 * A case-insensitive regular expression matching a phrase as whole words: not preceded
 * or followed by a letter or digit of any script.
 *
 * @since 1.0.0
 * @param string $phrase Phrase.
 * @return string Pattern.
 */
function htax_whole_word_pattern( string $phrase ): string {
    return '/(?<![\p{L}\p{N}])' . preg_quote( $phrase, '/' ) . '(?![\p{L}\p{N}])/iu';
}

// ============================================================================
// TERM META (editor badge data)
// ============================================================================

/**
 * Register GET htax/v1/term-meta.
 *
 * @since 1.0.0
 */
function htax_register_term_meta_route(): void {
    register_rest_route( 'htax/v1', '/term-meta', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'htax_rest_term_meta',
        // Badge data is for the post editor's term boxes, so require the same right core
        // requires to show them: assigning that taxonomy's terms.
        'permission_callback' => function ( WP_REST_Request $request ) {
            $taxonomy = get_taxonomy( sanitize_key( (string) $request['taxonomy'] ) );
            return $taxonomy && current_user_can( $taxonomy->cap->assign_terms );
        },
        'args' => array(
            'taxonomy' => array(
                'required'          => true,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_key',
                'validate_callback' => 'taxonomy_exists',
            ),
            'ids' => array(
                'required'          => true,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
        ),
    ) );
}

/**
 * Return badge metadata for the requested term IDs.
 *
 * Only terms with something to show are included (see htax_get_editor_term_badges()).
 *
 * @since 1.0.0
 * @param WP_REST_Request $request REST request.
 * @return WP_REST_Response
 */
function htax_rest_term_meta( WP_REST_Request $request ): WP_REST_Response {
    $taxonomy = $request->get_param( 'taxonomy' );
    $ids      = array_values( array_filter( array_map( 'absint', explode( ',', $request->get_param( 'ids' ) ) ) ) );

    if ( empty( $ids ) ) {
        return rest_ensure_response( array( 'terms' => array() ) );
    }

    $terms = get_terms( array(
        'taxonomy'   => $taxonomy,
        'include'    => $ids,
        'hide_empty' => false,
        'number'     => 50,
    ) );

    if ( is_wp_error( $terms ) ) {
        return rest_ensure_response( array( 'terms' => array() ) );
    }

    return rest_ensure_response( array( 'terms' => array_values( htax_get_editor_term_badges( $terms, $taxonomy ) ) ) );
}

/**
 * The post-editor features a taxonomy supports, which decide what its badges show.
 *
 * @since 1.0.0
 * @param string $taxonomy Taxonomy slug.
 * @return array{relationships:bool,redirects:bool,visibility:bool,sticky:bool}
 */
function htax_editor_badge_features( string $taxonomy ): array {
    return array(
        'relationships' => htax_taxonomy_has_feature( $taxonomy, 'term_relationships' ),
        'redirects'     => htax_taxonomy_has_feature( $taxonomy, 'redirects' ),
        'visibility'    => htax_taxonomy_has_feature( $taxonomy, 'visibility' ),
        // Archive customization brings sticky pins, which the editor's JS finds by term
        // name, so every term needs an entry, even one with no other badge.
        'sticky'        => htax_taxonomy_has_feature( $taxonomy, 'customize_archives' ),
    );
}

/**
 * Badge data for the post editor: inclusion and container counts and names, redirect and
 * hidden flags. The editor's JS reads these entries, whether localized with the page
 * (htaxTermMeta) or fetched later from htax/v1/term-meta.
 *
 * Terms with nothing to show are left out, unless the taxonomy supports sticky pins.
 *
 * @since 1.0.0
 * @param WP_Term[] $terms    Terms, all in $taxonomy.
 * @param string    $taxonomy Taxonomy slug.
 * @return array[] Entries keyed by term ID.
 */
function htax_get_editor_term_badges( array $terms, string $taxonomy ): array {
    $features = htax_editor_badge_features( $taxonomy );
    if ( ! in_array( true, $features, true ) ) {
        return array();
    }

    $redirect_set    = $features['redirects'] ? array_flip( htax_get_all_redirect_term_ids() ) : array();
    $hidden_set      = $features['visibility'] ? array_flip( htax_get_all_hidden_term_ids() ) : array();
    $is_hierarchical = is_taxonomy_hierarchical( $taxonomy );

    $result = array();
    foreach ( $terms as $term ) {
        $tid        = (int) $term->term_id;
        $is_redir   = isset( $redirect_set[ $tid ] );
        $is_hidden  = isset( $hidden_set[ $tid ] );
        $included   = array();
        $containers = array();

        if ( $features['relationships'] ) {
            // Both read the per-term caches, computing them on a miss.
            $included   = htax_get_included_terms( $tid );
            $containers = htax_get_container_terms( $tid );
        }

        if ( ! $included && ! $containers && ! $is_redir && ! $is_hidden && ! $features['sticky'] ) {
            continue;
        }

        $redir_target_name = '';
        if ( $is_redir ) {
            $redir_target = htax_get_redirect_target( $tid );
            if ( $redir_target instanceof WP_Term ) {
                $redir_target_name = $redir_target->name;
            }
        }

        $result[ $tid ] = array(
            'id'                   => $tid,
            'name'                 => $term->name,
            'slug'                 => $term->slug,
            'taxonomy'             => $taxonomy,
            'is_redirect'          => $is_redir,
            'is_hidden'            => $is_hidden,
            'is_hierarchical'      => $is_hierarchical,
            'inclusion_count'      => count( $included ),
            'container_count'      => count( $containers ),
            'included_names'       => array_values( wp_list_pluck( $included, 'name' ) ),
            'container_names'      => array_values( wp_list_pluck( $containers, 'name' ) ),
            'redirect_target_name' => $redir_target_name,
        );
    }

    return $result;
}
