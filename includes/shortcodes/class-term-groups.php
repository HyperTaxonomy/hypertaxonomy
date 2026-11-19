<?php
/**
 * HyperTaxonomy Term Groups Shortcode
 *
 * Displays terms organized by groups in a collapsible tree structure.
 * Similar to a directory/file browser with groups as folders and terms as files.
 * Uses native HTML5 <details>/<summary> for collapsible sections (no JavaScript required).
 *
 * @package HyperTaxonomy
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class HyperTaxonomy_Term_Groups extends HyperTaxonomy_Shortcode_Base {
    /**
     * All groups indexed by parent ID, loaded on first use.
     *
     * @var array|null
     */
    private $groups_by_parent = null;


    private $processed_terms   = array();
    private $group_terms_cache = array();

    /**
     * Every term the tree can show, from one get_terms() call, in display order and keyed by
     * term ID. Each group's list is taken from it.
     *
     * @var WP_Term[]
     */
    private $tree_terms = array();

    /**
     * Register the [htax_term_groups] shortcode.
     *
     * @since 1.0.0
     */
    public function __construct() {
        add_shortcode( 'htax_term_groups', array( $this, 'shortcode_handler' ) );
    }

    /**
     * Default shortcode attributes, with the taxonomies and groups to show.
     *
     * @since 1.0.0
     * @return array
     */
    protected function get_default_atts() {
        return array_merge( parent::get_default_atts(), array(
            // Display parameters
            'taxonomies' => 'post_tag', // Comma-separated list of taxonomies to display
            'hide_empty' => '0',

            // Group parameters
            'include_groups' => '', // Root-level groups (comma-separated IDs, empty = all root groups)
            'exclude_groups' => '', // Groups to exclude

            // Tree structure parameters
            'collapsible' => 'true', // 'false', 'true' (expanded), or 'collapsed'
            'auto_collapse' => 'false', // Auto-collapse siblings when expanding a group
            'show_empty_groups' => 'true', // Show groups even if they have no terms

            // Display options
            'show_group_count' => 'true', // Show term count for each group
            'show_term_count' => 'true', // Show post count for each term
            'show_group_icons' => 'emoji', // Marker before each group's name; same values as show_icons (the group taxonomy's settings apply). Default 📁

        ) );
    }

    /**
     * Main shortcode handler
     *
     * @since 1.0.0
     * @param array|string $atts Shortcode attributes.
     */
    public function shortcode_handler( $atts ) {
        $transient_batch = new HyperTaxonomy_Transient_Batch();

        // One instance serves every use of this shortcode on a page, and each starts fresh.
        $this->processed_terms   = array();
        $this->group_terms_cache = array();
        $this->groups_by_parent  = null; // Depends on this use's exclude_groups.
        $this->tree_terms        = array();

        // Enqueue styles
        $this->enqueue_styles();

        // Check if Term Groups taxonomy is registered
        if ( ! taxonomy_exists( HTAX_GROUP_TAXONOMY ) ) {
            return '<div class="htax-error">' .
                   esc_html__( 'The Term Groups taxonomy is not registered.', 'hypertaxonomy' ) .
                   '</div>';
        }

        // Extract attributes
        $this->htax_atts = shortcode_atts( $this->get_default_atts(), $atts );

        // Parse taxonomies
        $taxonomies = array_map( 'trim', explode( ',', $this->htax_atts['taxonomies'] ) );
        $taxonomies = array_filter( $taxonomies );

        if ( empty( $taxonomies ) ) {
            return '<div class="htax-error">' .
                   esc_html__( 'No valid taxonomies specified.', 'hypertaxonomy' ) .
                   '</div>';
        }

        // Load redirect terms for all taxonomies
        foreach ( $taxonomies as $taxonomy ) {
            $this->load_redirect_terms( $taxonomy );
        }

        // Get root groups
        $root_groups = $this->get_root_groups();

        if ( empty( $root_groups ) ) {
            return '';
        }

        $this->load_tree_terms( $root_groups, $taxonomies );

        // Render the tree
        return $this->render_tree( $root_groups, $taxonomies );
    }

    /**
     * Load the terms of every group in the tree at once: their member lists, term objects and
     * meta, then one get_terms() call for all of them (which also primes their expanded counts),
     * instead of one round of queries per group.
     *
     * @since 1.0.0
     *
     * @param WP_Term[] $root_groups Root groups.
     * @param string[]  $taxonomies  Taxonomies to show.
     */
    private function load_tree_terms( array $root_groups, array $taxonomies ): void {
        $group_ids = array();
        $pending   = $root_groups;
        while ( $pending ) {
            $group = array_shift( $pending );
            if ( isset( $group_ids[ $group->term_id ] ) ) {
                continue;
            }
            $group_ids[ $group->term_id ] = true;
            $pending                      = array_merge( $pending, $this->get_child_groups( $group->term_id ) );
        }

        $term_ids = array();
        foreach ( $taxonomies as $taxonomy ) {
            $term_ids += htax_get_terms_in_groups( array_keys( $group_ids ), $taxonomy );
        }
        if ( empty( $term_ids ) ) {
            return;
        }

        $terms = get_terms( array(
            'taxonomy'   => $taxonomies,
            'include'    => array_keys( $term_ids ),
            'hide_empty' => '1' === $this->htax_atts['hide_empty'],
            'orderby'    => 'name',
            'order'      => 'ASC',
        ) );
        if ( is_wp_error( $terms ) ) {
            return;
        }
        foreach ( $terms as $term ) {
            $this->tree_terms[ $term->term_id ] = $term;
        }
        $this->prime_term_icons( $terms, (string) $this->htax_atts['show_icons'] );
    }

    /**
     * The marker before a group's name, as show_group_icons sets it.
     *
     * @since 1.0.0
     * @param WP_Term $group Group term object.
     * @return string HTML, or ''.
     */
    private function group_marker_html( $group ) {
        return htax_get_term_marker_html( $group, (string) $this->htax_atts['show_group_icons'] );
    }

    /**
     * Get root-level groups to display
     *
     * @since 1.0.0
     */
    private function get_root_groups() {
        $args = array(
            'taxonomy' => HTAX_GROUP_TAXONOMY,
            'hide_empty' => false,
            'orderby' => 'name',
            'order' => 'ASC',
        );

        // Handle include_groups parameter
        if ( ! empty( $this->htax_atts['include_groups'] ) ) {
            $include_ids     = htax_parse_term_ids( $this->htax_atts['include_groups'], HTAX_GROUP_TAXONOMY );
            $args['include'] = $include_ids;
        } else {
            // Get only root-level groups (parent = 0)
            $args['parent'] = 0;
        }

        // Handle exclude_groups parameter
        if ( ! empty( $this->htax_atts['exclude_groups'] ) ) {
            $exclude_ids     = htax_parse_term_ids( $this->htax_atts['exclude_groups'], HTAX_GROUP_TAXONOMY );
            $args['exclude'] = $exclude_ids;
        }

        $groups = get_terms( $args );

        if ( is_wp_error( $groups ) ) {
            htax_log_error( 'Failed to get groups for term_groups shortcode', $groups->get_error_message() );
            return array();
        }

        $groups = $this->remove_hidden_groups( $groups );

        $this->prime_term_icons( $groups, (string) $this->htax_atts['show_group_icons'] );

        return $groups;
    }

    /**
     * Leave out hidden groups, for every viewer, like hidden terms in all term lists.
     *
     * Visible terms of a hidden child group are then listed directly in its parent.
     *
     * @since 1.0.0
     * @param WP_Term[] $groups Groups.
     * @return WP_Term[] Groups that aren't hidden.
     */
    private function remove_hidden_groups( array $groups ): array {
        return array_values( array_filter( $groups, static function ( $group ) {
            return ! htax_is_term_hidden( $group->term_id );
        } ) );
    }

    /**
     * Get child groups for a parent group
     *
     * @since 1.0.0
     * @param int $parent_id Parent term ID.
     */
    private function get_child_groups( $parent_id ) {
        if ( null === $this->groups_by_parent ) {
            $args = array(
                'taxonomy' => HTAX_GROUP_TAXONOMY,
                'hide_empty' => false,
                'orderby' => 'name',
                'order' => 'ASC',
            );

            // Handle exclude_groups parameter
            if ( ! empty( $this->htax_atts['exclude_groups'] ) ) {
                $exclude_ids     = htax_parse_term_ids( $this->htax_atts['exclude_groups'], HTAX_GROUP_TAXONOMY );
                $args['exclude'] = $exclude_ids;
            }

            $groups = get_terms( $args );

            $this->groups_by_parent = array();
            if ( ! is_wp_error( $groups ) ) {
                $groups = $this->remove_hidden_groups( $groups );
                $this->prime_term_icons( $groups, (string) $this->htax_atts['show_group_icons'] );
                foreach ( $groups as $group ) {
                    $this->groups_by_parent[ (int) $group->parent ][] = $group;
                }
            }
        }

        return $this->groups_by_parent[ (int) $parent_id ] ?? array();
    }

    /**
     * Get terms for a specific group across specified taxonomies
     *
     * @since 1.0.0
     * @param int      $group_id   Group term ID.
     * @param string[] $taxonomies Taxonomy slugs.
     */
    private function get_group_terms( $group_id, $taxonomies ) {
        // Check cache
        $cache_key = $group_id . '_' . implode( '_', $taxonomies );
        if ( isset( $this->group_terms_cache[ $cache_key ] ) ) {
            return $this->group_terms_cache[ $cache_key ];
        }

        // Collect all term IDs from all taxonomies using the core function
        $all_term_ids = array();
        foreach ( $taxonomies as $taxonomy ) {
            // Use core function which handles hierarchy expansion automatically
            $term_objects = htax_get_terms_in_groups( array( $group_id ), $taxonomy );
            if ( ! empty( $term_objects ) ) {
                $all_term_ids = array_merge( $all_term_ids, array_keys( $term_objects ) );
            }
        }

        // Remove duplicates
        $all_term_ids = array_unique( $all_term_ids );

        if ( empty( $all_term_ids ) ) {
            $this->group_terms_cache[ $cache_key ] = array();
            return array();
        }

        // This group's terms from the tree's (always alphabetical), already loaded at once.
        $terms = array_values( array_intersect_key( $this->tree_terms, array_flip( $all_term_ids ) ) );

        // Filter terms
        $terms = $this->filter_terms( $terms );

        $this->group_terms_cache[ $cache_key ] = $terms;
        return $terms;
    }

    /**
     * Render the complete tree
     *
     * @since 1.0.0
     * @param WP_Term[] $root_groups Top-level group terms.
     * @param string[]  $taxonomies  Taxonomy slugs.
     */
    private function render_tree( $root_groups, $taxonomies ) {
        // Build container classes
        $classes = $this->build_container_classes( 'htax-term-groups', false );

        // Add auto-collapse class if enabled
        if ( 'true' === $this->htax_atts['auto_collapse'] ) {
            $classes[] = 'htax-auto-collapse';
        }

        // Start output
        $output = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $this->build_container_id_attr() . '>';

        // Determine initial state for root groups
        $is_root_open = ( 'true' === $this->htax_atts['collapsible'] );

        foreach ( $root_groups as $group ) {
            $output .= $this->render_group( $group, $taxonomies, 0, $is_root_open );
        }

        $output .= '</div>';

        // Enqueue JavaScript if auto_collapse is enabled
        if ( 'true' === $this->htax_atts['auto_collapse'] && 'true' === $this->htax_atts['collapsible'] ) {
            $this->enqueue_auto_collapse_script();
        }

        return $output;
    }

    /**
     * Render a single group with its terms and child groups
     *
     * @since 1.0.0
     * @param WP_Term  $group      Group term object.
     * @param string[] $taxonomies Taxonomy slugs.
     * @param int      $depth      Nesting depth, 0 at the top level.
     * @param bool     $is_open    Whether the section starts expanded.
     */
    private function render_group( $group, $taxonomies, $depth, $is_open = false ) {
        // Get terms for this group
        $terms = $this->get_group_terms( $group->term_id, $taxonomies );

        // Get child groups
        $child_groups = $this->get_child_groups( $group->term_id );

        // Check if we should show this group
        $has_content = ! empty( $terms ) || ! empty( $child_groups );
        if ( ! $has_content && 'true' !== $this->htax_atts['show_empty_groups'] ) {
            return '';
        }

        $output         = '';
        $is_collapsible = in_array( $this->htax_atts['collapsible'], array( 'true', 'collapsed' ), true );

        if ( $is_collapsible ) {
            // Use <details> for collapsible sections
            $output .= '<details class="htax-group htax-group-depth-' . $depth . '"';
            if ( $is_open ) {
                $output .= ' open';
            }
            $output .= '>';

            // Summary (group header)
            $output .= '<summary class="htax-group-header">';
            $output .= $this->group_marker_html( $group );
            $output .= '<span class="htax-group-name">' . esc_html( $group->name ) . '</span>';

            if ( 'true' === $this->htax_atts['show_group_count'] ) {
                $term_count = count( $terms );
                $output    .= ' <span class="htax-group-count">(' . $term_count . ')</span>';
            }

            $output .= '</summary>';

            // Group content
            $output .= '<div class="htax-group-content">';
        } else {
            // Non-collapsible display
            $output .= '<div class="htax-group htax-group-depth-' . $depth . '">';
            $output .= '<div class="htax-group-header">';
            $output .= $this->group_marker_html( $group );
            $output .= '<span class="htax-group-name">' . esc_html( $group->name ) . '</span>';

            if ( 'true' === $this->htax_atts['show_group_count'] ) {
                $term_count = count( $terms );
                $output    .= ' <span class="htax-group-count">(' . $term_count . ')</span>';
            }

            $output .= '</div>';
            $output .= '<div class="htax-group-content">';
        }

        // Render child groups first (folders before files)
        // When auto_collapse is enabled with collapsible=true, subgroups start collapsed
        $child_is_open = false;
        if ( 0 === $depth && 'true' === $this->htax_atts['collapsible'] && 'false' === $this->htax_atts['auto_collapse'] ) {
            // Root level with auto_collapse=false: children inherit open state
            $child_is_open = $is_open;
        }

        // A group's terms include those of its child groups, so a term shown in a child isn't
        // repeated in its parent. Sibling groups don't affect each other, so a term in two
        // groups shows in both. Each call leaves its subtree's terms in $processed_terms.
        $shown_in_subtree = array();
        foreach ( $child_groups as $child_group ) {
            $this->processed_terms = array();
            $output               .= $this->render_group( $child_group, $taxonomies, $depth + 1, $child_is_open );
            $shown_in_subtree     += $this->processed_terms;
        }

        // Render terms
        $terms_output = '';
        foreach ( $terms as $term ) {
            if ( ! isset( $shown_in_subtree[ $term->term_id ] ) ) {
                $shown_in_subtree[ $term->term_id ] = true;
                $terms_output                      .= $this->render_term( $term, $depth );
            }
        }
        $this->processed_terms = $shown_in_subtree;

        if ( '' !== $terms_output ) {
            $output .= '<div class="htax-group-terms">' . $terms_output . '</div>';
        }

        $output .= '</div>'; // Close htax-group-content

        if ( $is_collapsible ) {
            $output .= '</details>';
        } else {
            $output .= '</div>'; // Close htax-group
        }

        return $output;
    }

    /**
     * Render a single term
     *
     * @since 1.0.0
     * @param WP_Term $term  Term object.
     * @param int     $depth Nesting depth, 0 at the top level.
     */
    private function render_term( $term, $depth ) {
        $classes    = $this->build_term_item_classes( $term, 'htax-term-item' );
        $styles     = $this->build_term_item_styles( $term );
        $title_attr = $this->get_redirect_title( $term );

        // Determine link behavior for redirects
        $link_attrs_result = $this->build_redirect_link_attributes( $term, $classes );
        $link_tag          = $link_attrs_result['link_tag'];
        $link_href         = $link_attrs_result['link_href'];
        $link_attrs        = $link_attrs_result['link_attrs'];

        // Process prepend/append content
        $prepend_content = ! empty( $this->htax_atts['prepend'] )
            ? $this->process_placeholders( $this->htax_atts['prepend'], $term, $depth )
            : '';
        $append_content  = ! empty( $this->htax_atts['append'] )
            ? $this->process_placeholders( $this->htax_atts['append'], $term, $depth )
            : '';

        // Build output
        $output = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '"';
        if ( ! empty( $styles ) ) {
            $output .= ' style="' . esc_attr( implode( '; ', $styles ) ) . '"';
        }
        $output .= '>';

        // Add prepend content
        if ( ! empty( $prepend_content ) ) {
            $output .= $prepend_content;
        }

        $output .= $this->term_marker_html( $term );

        // Add the term link or span
        $output .= '<' . $link_tag;
        if ( 'a' === $link_tag ) {
            $output .= ' href="' . esc_url( $link_href ) . '"';
        }
        if ( ! empty( $title_attr ) ) {
            $output .= ' title="' . esc_attr( $title_attr ) . '"';
        }
        if ( ! empty( $link_attrs ) ) {
            $output .= $link_attrs;
        }
        $output .= ' class="htax-term-link">';
        $output .= $this->build_term_name_html( $term );

        if ( 'true' === $this->htax_atts['show_term_count'] ) {
            $output .= $this->no_italic( $term, ' <span class="htax-term-count">(' . $term->count . ')</span>' );
        }

        if ( ! empty( $append_content ) ) {
            $output .= $this->no_italic( $term, $append_content );
        }

        $output .= '</' . $link_tag . '>';
        $output .= '</div>';

        return $output;
    }

    /**
     * Enqueue auto-collapse JavaScript
     *
     * Adds inline script to handle auto-collapsing of sibling groups when one is expanded.
     * Only siblings at the same depth level are collapsed.
     *
     * @since 1.0.0
     */
    private function enqueue_auto_collapse_script() {
        static $enqueued = false;

        if ( $enqueued ) {
            return;
        }

        $script = "
        (function() {
            document.addEventListener('DOMContentLoaded', function() {
                // Find all auto-collapse containers
                var containers = document.querySelectorAll('.htax-term-groups.htax-auto-collapse');

                containers.forEach(function(container) {
                    // Add toggle event listener to all details elements
                    var allDetails = container.querySelectorAll('details.htax-group');

                    allDetails.forEach(function(details) {
                        details.addEventListener('toggle', function(e) {
                            // Only act when opening (not closing)
                            if (!this.open) {
                                return;
                            }

                            // Find parent container to determine siblings
                            var parent = this.parentElement;

                            // Get all sibling details at the same level
                            var siblings = Array.from(parent.children).filter(function(child) {
                                return child !== e.target &&
                                       child.tagName === 'DETAILS' &&
                                       child.classList.contains('htax-group');
                            });

                            // Close all siblings
                            siblings.forEach(function(sibling) {
                                sibling.removeAttribute('open');
                            });
                        });
                    });
                });
            });
        })();
        ";

        // 'htax-shortcodes' is registered as a stylesheet only, so attach the inline JS to a
        // real (src-less) script handle, which WordPress prints in the footer.
        if ( ! wp_script_is( 'htax-term-groups-collapse', 'registered' ) ) {
            wp_register_script( 'htax-term-groups-collapse', '', array(), HTAX_VERSION, true );
        }
        wp_enqueue_script( 'htax-term-groups-collapse' );
        wp_add_inline_script( 'htax-term-groups-collapse', $script );
        $enqueued = true;
    }
}

// Initialize class
new HyperTaxonomy_Term_Groups();
