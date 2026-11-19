<?php
/**
 * Native Block Extensions
 *
 * Integrates HyperTaxonomy features into core WordPress blocks such as
 * the Query Loop block. These integrations work by filtering WordPress core
 * hooks rather than replacing the blocks.
 *
 * @package HyperTaxonomy
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Inject a Term Group filter into the Latest Posts block's WP_Query.
 *
 * Called by the render_block_data filter, which runs only when the block really renders
 * (not when a pre_render_block filter renders it instead). When the block's
 * htax_filter_groups attribute is set, this registers a one-shot pre_get_posts action that
 * adds the filter (htax_add_group_filter()) to the block's query. The action removes itself
 * when it fires, and is removed once the block has rendered, so no other query is affected.
 *
 * @since 1.0.0
 *
 * @param array $parsed_block Parsed block data including attributes.
 * @return array Unchanged $parsed_block.
 */
function htax_latest_posts_group_filter( $parsed_block ) {
    if ( 'core/latest-posts' !== ( $parsed_block['blockName'] ?? '' ) || empty( $parsed_block['attrs']['htax_filter_groups'] ) ) {
        return $parsed_block;
    }
    $groups = $parsed_block['attrs']['htax_filter_groups'];

    // One-shot pre_get_posts: fires once when core/latest-posts calls get_posts(), adds the
    // filter, then removes itself. It is also removed once the block has rendered, in case
    // the block made no query.
    $callback = null;
    $cleanup  = null;
    $callback = function ( $query ) use ( $groups, &$callback ) {
        remove_action( 'pre_get_posts', $callback );
        $vars = htax_add_group_filter( $query->query_vars, $groups );
        foreach ( array( 'tax_query', 'post__in' ) as $key ) {
            if ( isset( $vars[ $key ] ) ) {
                $query->set( $key, $vars[ $key ] );
            }
        }
    };
    $cleanup  = function ( $content ) use ( &$callback, &$cleanup ) {
        remove_action( 'pre_get_posts', $callback );
        remove_filter( 'render_block_core/latest-posts', $cleanup );
        return $content;
    };
    add_action( 'pre_get_posts', $callback );
    add_filter( 'render_block_core/latest-posts', $cleanup );
    return $parsed_block;
}

/**
 * Inject a Term Group filter into the Query Loop block's WP_Query args.
 *
 * Called by the query_loop_block_query_vars filter (WordPress 6.1+). When the
 * block's htax_filter_groups attribute is set, this function resolves the group
 * IDs to term IDs across all HyperTaxonomy-enabled taxonomies associated with
 * the query's post type, then adds a tax_query clause that restricts results
 * to posts tagged with at least one of those terms.
 *
 * Multiple groups use OR logic: the union of term IDs from all selected groups
 * and their subgroups is computed, so a post needs a term from ANY group to
 * be included. Across multiple HT-enabled taxonomies, OR logic also applies —
 * a post qualifies if it has matching terms in any single taxonomy.
 *
 * @since 1.0.0
 *
 * @param array    $query_vars The WP_Query arguments being built for this block.
 * @param WP_Block $block      The block instance.
 * @param int      $page       Current pagination page.
 * @return array Modified query vars.
 */
function htax_query_loop_group_filter( $query_vars, $block, $page ) {
    // WordPress calls this for the blocks inside the Query Loop (post template, pagination),
    // which see the loop's settings only through the `query` context.
    // htax_query_loop_group_context() copies the attribute there.
    $groups = $block->context['query']['htax_filter_groups'] ?? ( $block->parsed_block['attrs']['htax_filter_groups'] ?? '' );
    return htax_add_group_filter( $query_vars, $groups );
}

/**
 * Pass a Query Loop's Term Group filter to its inner blocks.
 *
 * The htax_filter_groups attribute belongs to the core/query block, but the query is
 * built by the blocks inside it, which only see the loop's `query` context. Copying the
 * groups into the `query` attribute while the block renders makes them part of that
 * context; nothing is saved.
 *
 * @since 1.0.0
 *
 * @param array $parsed_block The block being rendered.
 * @return array The block, with the groups in its query when set.
 */
function htax_query_loop_group_context( $parsed_block ) {
    if ( 'core/query' !== ( $parsed_block['blockName'] ?? '' ) || empty( $parsed_block['attrs']['htax_filter_groups'] ) ) {
        return $parsed_block;
    }
    if ( ! isset( $parsed_block['attrs']['query'] ) || ! is_array( $parsed_block['attrs']['query'] ) ) {
        $parsed_block['attrs']['query'] = array();
    }
    $parsed_block['attrs']['query']['htax_filter_groups'] = $parsed_block['attrs']['htax_filter_groups'];
    return $parsed_block;
}

/**
 * Apply a Term Group filter to REST post collection requests from the block editor.
 *
 * The Query Loop block's editor preview fetches its posts through the REST API and
 * passes extra query keys along, including the htax_filter_groups that
 * HyperTaxonomy adds to its context. Honoring it here filters the preview the same
 * way as the published page. Limited to users who can edit posts, since only the
 * editor sends it.
 *
 * @since 1.0.0
 *
 * @param array           $args    WP_Query arguments for the request.
 * @param WP_REST_Request $request The REST request.
 * @return array Modified arguments.
 */
function htax_rest_posts_group_filter( $args, $request ) {
    if ( ! current_user_can( 'edit_posts' ) ) {
        return $args;
    }
    return htax_add_group_filter( $args, $request->get_param( 'htax_filter_groups' ) );
}

/**
 * Add a Term Group filter to WP_Query arguments: the one implementation behind the Query
 * Loop, Latest Posts and the Query Loop's editor preview.
 *
 * Keeps the posts that carry a member of any of the groups or their subgroups, in any
 * taxonomy of the queried post types (htax_build_group_tax_query()), and'ed with the
 * query's own tax_query. Groups without any member the viewer can see leave no posts,
 * as on their group archives.
 *
 * @since 1.0.0
 * @param array        $vars   WP_Query arguments.
 * @param string|int[] $groups Group IDs, as an array or a comma-separated string.
 * @return array The arguments, filtered when any group ID is given.
 */
function htax_add_group_filter( array $vars, $groups ): array {
    $group_ids = array_values( array_filter( array_map( 'intval', is_array( $groups ) ? $groups : explode( ',', (string) $groups ) ) ) );
    if ( ! $group_ids ) {
        return $vars;
    }

    $post_types = $vars['post_type'] ?? 'post';
    $tax_query  = htax_build_group_tax_query( $group_ids, 'any' === $post_types ? '' : $post_types );
    if ( count( $tax_query ) <= 1 ) {
        $vars['post__in'] = array( 0 );
        return $vars;
    }

    $vars['tax_query'] = empty( $vars['tax_query'] )
        ? $tax_query
        : array(
            'relation' => 'AND',
            $vars['tax_query'],
            $tax_query,
        );
    return $vars;
}

/**
 * Register htax_rest_posts_group_filter() for every post type in the REST API.
 *
 * @since 1.0.0
 */
function htax_register_rest_posts_group_filter() {
    foreach ( get_post_types( array( 'show_in_rest' => true ), 'names' ) as $post_type ) {
        add_filter( "rest_{$post_type}_query", 'htax_rest_posts_group_filter', 10, 2 );
    }
}
