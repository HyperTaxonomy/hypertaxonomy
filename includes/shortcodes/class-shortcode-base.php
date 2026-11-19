<?php
/**
 * Base class for HyperTaxonomy shortcodes
 *
 * Provides common functionality for all HyperTaxonomy shortcodes including:
 * - Redirect term handling
 * - Term filtering (min_count, exclude_redirects, etc.)
 * - Placeholder processing
 * - HTML processing for redirect styling
 *
 * @package HyperTaxonomy
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Build cache key for post count based on shortcode attributes.
 *
 * Creates a deterministic, order-independent cache key from groups, includes,
 * and excludes. Format: htax_total_{ig…}{it…}{eg…}{et…}_{taxonomy}
 *
 * @since 1.0.0
 * @param string $include_groups Comma-separated group IDs to include.
 * @param string $include_terms  Comma-separated term IDs to include.
 * @param string $exclude_groups Comma-separated group IDs to exclude.
 * @param string $exclude_terms  Comma-separated term IDs to exclude.
 * @param string $taxonomy       Taxonomy name.
 * @return string Cache key.
 */
function htax_build_count_cache_key( $include_groups, $include_terms, $exclude_groups, $exclude_terms, $taxonomy ) {
    // Slugs allowed: group attrs resolve against the Term Groups taxonomy, term attrs
    // against the content taxonomy — matching the resolution in resolve_term_ids().
    $groups      = htax_parse_term_ids( $include_groups, HTAX_GROUP_TAXONOMY );
    $includes    = htax_parse_term_ids( $include_terms, $taxonomy );
    $excl_groups = htax_parse_term_ids( $exclude_groups, HTAX_GROUP_TAXONOMY );
    $excludes    = htax_parse_term_ids( $exclude_terms, $taxonomy );

    sort( $groups, SORT_NUMERIC );
    sort( $includes, SORT_NUMERIC );
    sort( $excl_groups, SORT_NUMERIC );
    sort( $excludes, SORT_NUMERIC );

    $key_parts = array();
    if ( ! empty( $groups ) ) {
        $key_parts[] = 'ig' . implode( '_ig', $groups );
    }
    if ( ! empty( $includes ) ) {
        $key_parts[] = 'it' . implode( '_it', $includes );
    }
    if ( ! empty( $excl_groups ) ) {
        $key_parts[] = 'eg' . implode( '_eg', $excl_groups );
    }
    if ( ! empty( $excludes ) ) {
        $key_parts[] = 'et' . implode( '_et', $excludes );
    }

    return 'htax_total_' . implode( '_', $key_parts ) . '_' . $taxonomy;
}

/**
 * Expand shortcode attributes to a final deduplicated array of term IDs.
 *
 * Applies 4-step inclusion/exclusion logic: include groups → exclude groups →
 * include individual terms → exclude individual terms.
 *
 * @since 1.0.0
 * @param string $include_groups Comma-separated group IDs to include.
 * @param string $include_terms  Comma-separated term IDs to include.
 * @param string $exclude_groups Comma-separated group IDs to exclude.
 * @param string $exclude_terms  Comma-separated term IDs to exclude.
 * @param string $taxonomy       Taxonomy name.
 * @return int[] Deduplicated array of final term IDs.
 */
function htax_expand_shortcode_terms( $include_groups, $include_terms, $exclude_groups, $exclude_terms, $taxonomy ) {
    return htax_resolve_term_selection( (string) $taxonomy, (string) $include_groups, (string) $exclude_groups, (string) $include_terms, (string) $exclude_terms )['include_ids'];
}

/**
 * Get DISTINCT post count for shortcode term/group attributes.
 *
 * Counts unique posts that have ANY of the resolved terms. Uses an
 * order-independent cache key for a higher cache-hit rate.
 *
 * @since 1.0.0
 * @param string $include_groups Comma-separated group IDs to include.
 * @param string $include_terms  Comma-separated term IDs to include.
 * @param string $exclude_groups Comma-separated group IDs to exclude.
 * @param string $exclude_terms  Comma-separated term IDs to exclude.
 * @param string $taxonomy       Taxonomy name.
 * @return int Total count of distinct matching posts.
 */
function htax_get_distinct_post_count_for_shortcode( $include_groups, $include_terms, $exclude_groups, $exclude_terms, $taxonomy ) {
    $cache_key = htax_build_count_cache_key( $include_groups, $include_terms, $exclude_groups, $exclude_terms, $taxonomy );

    $cached = htax_get_transient( $cache_key );
    if ( false !== $cached ) {
        return (int) $cached;
    }

    $term_ids = htax_expand_shortcode_terms( $include_groups, $include_terms, $exclude_groups, $exclude_terms, $taxonomy );

    if ( empty( $term_ids ) ) {
        htax_set_transient( $cache_key, 0, HOUR_IN_SECONDS );
        return 0;
    }

    $search_index = htax_get_search_index();
    $count        = count( $search_index->get_posts_with_term_ids( $term_ids ) );

    htax_set_transient( $cache_key, $count, HOUR_IN_SECONDS );

    return $count;
}

abstract class HyperTaxonomy_Shortcode_Base {

    protected $redirect_terms = array();
    protected $htax_atts      = array();
    protected $term_anchors   = array();
    protected $term_depths    = array();

    /**
     * Get default attributes common to all shortcodes
     *
     * @since 1.0.0
     */
    protected function get_default_atts() {
        return array(
            // Template parameters
            'prepend' => '', // Content before each term
            'append' => '', // Content after each term
            'show_icons' => '', // Marker before each term: '' = the taxonomy's Icon Display setting; 'always' = icon or placeholder; 'when_available' = icon only; 'never' = nothing; 'emoji' = 🏷️ (flat) or 📁 (hierarchical); other text = that emoji or text

            // Redirect parameters
            'exclude_redirects' => '0',
            'hide_empty_redirects' => '1',
            'redirect_div_class' => '',
            'italicize_redirects' => 'true',
            'custom_title_for_redirects' => '',
            'custom_title_zero_for_redirects' => '',
            'custom_title_plural_for_redirects' => '',
            'redirect_link_behavior' => 'original', // 'original', 'target', 'anchor', 'none'

            // Filtering parameters
            'min_count' => '0', // Minimum post count to include term

            // Header parameters
            'header' => '', // Optional header text, can use {group_names} placeholder
            'group_name_delimiter' => ', ', // Delimiter for concatenating group names in {group_names} placeholder
            'header_link_behavior' => 'none', // 'none', 'link', or 'toggle' (toggle only for term-list)

            // Styling parameters
            'class'     => '', // Space-separated CSS class names for custom styling
            'div_class' => '', // Additional CSS class for container div
            'div_id'    => '', // CSS ID for container div
        );
    }

    /**
     * Enqueue shortcode styles (called when shortcode is rendered)
     *
     * Checks if styles are disabled in settings and enqueues the stylesheet if needed.
     * Only enqueues once per page load.
     *
     * @since 1.0.0
     */
    protected function enqueue_styles() {
        // Check if styles should be disabled
        if ( ! empty( htax_get_setting( 'disable_shortcode_styles' ) ) ) {
            return;
        }

        // Only enqueue once
        if ( ! wp_style_is( 'htax-shortcodes', 'enqueued' ) && ! wp_style_is( 'htax-shortcodes', 'done' ) ) {
            wp_enqueue_style(
                'htax-shortcodes',
                HTAX_PLUGIN_URL . 'assets/css/htax-shortcodes.css',
                array(),
                HTAX_VERSION
            );
        }
    }

    /**
     * Resolve the final include/exclude term ID sets from shortcode attributes.
     *
     * Implements the standard 4-step filter order:
     *   1. Include groups (hierarchy-expanded)
     *   2. Exclude groups (removes from included set)
     *   3. Include individual terms (overrides group exclusions)
     *   4. Exclude individual terms (final override)
     *
     * @since 1.0.0
     *
     * @param array  $atts     Shortcode attributes. Reads: include_groups, exclude_groups,
     *                         include_terms, exclude_terms.
     * @param string $taxonomy Taxonomy slug.
     * @return array {
     *     @type int[]  $include_ids              Final set of term IDs to include. Empty = no include filter.
     *     @type int[]  $exclude_ids              Final set of term IDs to exclude.
     *     @type bool   $include_groups_specified Whether include_groups was provided.
     *     @type bool   $include_terms_specified  Whether include_terms was provided.
     * }
     */
    protected function resolve_term_ids( array $atts, string $taxonomy ): array {
        return htax_resolve_term_selection(
            $taxonomy,
            (string) ( $atts['include_groups'] ?? '' ),
            (string) ( $atts['exclude_groups'] ?? '' ),
            (string) ( $atts['include_terms'] ?? '' ),
            (string) ( $atts['exclude_terms'] ?? '' )
        );
    }

    /**
     * Load redirect terms for a taxonomy
     *
     * @since 1.0.0
     * @param string $taxonomy Taxonomy slug.
     */
    protected function load_redirect_terms( $taxonomy ) {
        global $wpdb;

        // A page can hold many shortcodes for the same taxonomy.
        $loaded = &htax_request_cache( 'shortcode_redirect_terms' );
        if ( isset( $loaded[ $taxonomy ] ) ) {
            $this->redirect_terms = $loaded[ $taxonomy ] + $this->redirect_terms;
            return;
        }

        // With Redirects off, the taxonomy's terms are shown as ordinary terms.
        if ( ! htax_taxonomy_has_feature( $taxonomy, 'redirects' ) ) {
            $loaded[ $taxonomy ] = array();
            return;
        }

        $results = $wpdb->get_results( $wpdb->prepare(
            "SELECT tr.source_term_id as term_id, tr.target_term_id as redirect_to, t.slug
             FROM {$wpdb->prefix}htax_term_relationships tr
             INNER JOIN {$wpdb->terms} t ON tr.source_term_id = t.term_id
             WHERE tr.relationship_type = 'redirect'
             AND tr.source_taxonomy = %s",
            $taxonomy
        ) );

        if ( htax_handle_db_error( 'load_redirect_terms', array() ) !== false ) {
            return;
        }

        $loaded[ $taxonomy ] = array();
        foreach ( $results as $row ) {
            $loaded[ $taxonomy ][ $row->term_id ] = array(
                'target_id' => $row->redirect_to,
                'slug' => $row->slug,
            );
        }
        $this->redirect_terms = $loaded[ $taxonomy ] + $this->redirect_terms;
    }

    /**
     * Check if a term is a redirect term
     *
     * @since 1.0.0
     *
     * @param WP_Term $term Term object to check.
     * @return bool True if term is a redirect, false otherwise
     */
    protected function is_term_redirect( $term ) {
        return isset( $this->redirect_terms[ $term->term_id ] );
    }

    /**
     * Get redirect target information for a term
     *
     * Returns an array with target_id and target_term if the term is a redirect and the target exists.
     *
     * @since 1.0.0
     *
     * @param WP_Term $term Term object to get redirect target for.
     * @return array|false Array with 'target_id' and 'target_term' keys, or false if not a redirect or target not found
     */
    protected function get_redirect_target( $term ) {
        if ( ! $this->is_term_redirect( $term ) ) {
            return false;
        }

        $target_id   = $this->redirect_terms[ $term->term_id ]['target_id'];
        $target_term = htax_get_valid_term( $target_id );

        if ( $target_term ) {
            return array(
                'target_id' => $target_id,
                'target_term' => $target_term,
            );
        }

        return false;
    }

    /**
     * Build redirect link attributes based on redirect link behavior setting
     *
     * Returns link tag type ('a' or 'span'), href, and data attributes for redirect terms.
     *
     * @since 1.0.0
     *
     * @param WP_Term $term    Term object to build link for.
     * @param array   $classes Array of CSS classes (passed by reference, may be modified).
     * @return array Array with 'link_tag', 'link_href', and 'link_attrs' keys
     */
    protected function build_redirect_link_attributes( $term, &$classes ) {
        $result = array(
            'link_tag' => 'a',
            'link_href' => get_term_link( $term ),
            'link_attrs' => '',
        );

        $redirect_target = $this->get_redirect_target( $term );
        if ( ! $redirect_target ) {
            return $result;
        }

        $behavior    = $this->htax_atts['redirect_link_behavior'];
        $target_term = $redirect_target['target_term'];
        $target_id   = $redirect_target['target_id'];

        switch ( $behavior ) {
            case 'target':
                $result['link_href'] = get_term_link( $target_term );
                break;

            case 'anchor':
                if ( isset( $this->term_anchors[ $target_id ] ) ) {
                    $result['link_href'] = '#' . $this->term_anchors[ $target_id ];
                } else {
                    $result['link_href'] = get_term_link( $target_term );
                }
                break;

            case 'none':
                $result['link_tag']  = 'span';
                $result['link_href'] = '';
                $classes[]           = 'htax-redirect-nolink';
                break;

            case 'original':
            default:
                // Keep original term link
                break;
        }

        $result['link_attrs'] .= ' data-htax-redirect="1"';
        $result['link_attrs'] .= ' data-htax-redirect-target-id="' . esc_attr( $target_id ) . '"';
        $result['link_attrs'] .= ' data-htax-redirect-behavior="' . esc_attr( $behavior ) . '"';

        return $result;
    }

    /**
     * Sanitize and parse class parameter into array of CSS class names
     *
     * Takes a space-separated string of CSS class names and returns a sanitized array.
     * Each class is sanitized using WordPress sanitize_html_class() function.
     *
     * @since 1.0.0
     *
     * @param string $class_string Space-separated CSS class names.
     * @return array Array of sanitized CSS class names
     */
    protected function sanitize_class_parameter( $class_string ) {
        if ( empty( $class_string ) ) {
            return array();
        }

        $classes   = explode( ' ', $class_string );
        $sanitized = array();

        foreach ( $classes as $class ) {
            $class = trim( $class );
            if ( ! empty( $class ) ) {
                $sanitized_class = sanitize_html_class( $class );
                if ( ! empty( $sanitized_class ) ) {
                    $sanitized[] = $sanitized_class;
                }
            }
        }

        return $sanitized;
    }

    /**
     * Build container CSS classes array
     *
     * Builds an array of CSS classes for shortcode containers, including base class,
     * optional column class, custom div_class, and class parameter classes.
     *
     * @since 1.0.0
     *
     * @param string $base_class      Base CSS class name (e.g., 'htax-term-list').
     * @param bool   $include_columns Whether to include column classes (default: true).
     * @return array Array of CSS class names
     */
    protected function build_container_classes( $base_class, $include_columns = true ) {
        $classes = array( $base_class );

        if ( $include_columns && isset( $this->htax_atts['columns'] ) ) {
            $columns = intval( $this->htax_atts['columns'] );
            if ( $columns > 1 && $columns <= 4 ) {
                $classes[] = 'htax-columns-' . $columns;
            }
        }

        if ( ! empty( $this->htax_atts['div_class'] ) ) {
            $classes[] = $this->htax_atts['div_class'];
        }

        // Add class parameter classes (space-separated custom CSS classes)
        if ( ! empty( $this->htax_atts['class'] ) ) {
            $custom_classes = $this->sanitize_class_parameter( $this->htax_atts['class'] );
            $classes        = array_merge( $classes, $custom_classes );
        }

        return $classes;
    }

    /**
     * Build the id attribute string for a container element.
     *
     * Returns a space-prefixed ` id="..."` string when div_id is set, or an
     * empty string when it is not — suitable for direct concatenation into HTML.
     *
     * @since 1.0.0
     *
     * @return string ` id="..."` or empty string.
     */
    protected function build_container_id_attr() {
        if ( empty( $this->htax_atts['div_id'] ) ) {
            return '';
        }
        return ' id="' . esc_attr( $this->htax_atts['div_id'] ) . '"';
    }

    /**
     * Generate anchor from term slug
     *
     * @since 1.0.0
     * @param WP_Term $term Term object.
     */
    protected function generate_term_anchor( $term ) {
        return 'htax-' . sanitize_title( $term->slug );
    }

    /**
     * Check if term should be excluded based on filter criteria
     *
     * @since 1.0.0
     * @param WP_Term $term Term object.
     */
    protected function should_exclude_term( $term ) {
        // Always exclude hidden terms from frontend term lists
        if ( htax_is_term_hidden( $term->term_id ) ) {
            return true;
        }

        $is_redirect = isset( $this->redirect_terms[ $term->term_id ] );

        // Exclude all redirects if requested
        if ( '1' === $this->htax_atts['exclude_redirects'] && $is_redirect ) {
            return true;
        }

        // Exclude empty redirects if requested
        if ( '1' === $this->htax_atts['hide_empty_redirects'] && $is_redirect && 0 === (int) $term->count ) {
            return true;
        }

        // Check minimum count
        $min_count = intval( $this->htax_atts['min_count'] );
        if ( $min_count > 0 && $term->count < $min_count ) {
            return true;
        }

        return false;
    }

    /**
     * Filter terms array based on exclusion criteria
     *
     * @since 1.0.0
     *
     * @param array $terms Array of term objects.
     * @return array Filtered array of terms
     */
    protected function filter_terms( $terms ) {
        if ( empty( $terms ) ) {
            return $terms;
        }

        return array_filter( $terms, function ( $term ) {
            return ! $this->should_exclude_term( $term );
        } );
    }

    /**
     * Process header placeholders
     *
     * Processes placeholders in header text that need information about all displayed terms.
     * Supports: {term_count}, {total_count}, {group_names}
     *
     * @since 1.0.0
     *
     * @param string $header_text Header text with placeholders.
     * @param array  $terms       Array of term objects that will be displayed.
     * @param string $taxonomy    Taxonomy name.
     * @return string Processed header text with placeholders replaced
     */
    protected function process_header_placeholders( $header_text, $terms, $taxonomy ) {
        if ( empty( $header_text ) ) {
            return '';
        }

        // Calculate values only if the placeholder is present (for performance)
        $replacements = array();

        // {term_count} - Simple count of terms being displayed
        if ( strpos( $header_text, '{term_count}' ) !== false ) {
            $replacements['{term_count}'] = count( $terms );
        }

        // {total_count} - DISTINCT post count based on shortcode attributes
        // Uses order-independent cache key for better cache hit rate
        if ( strpos( $header_text, '{total_count}' ) !== false ) {
            $replacements['{total_count}'] = htax_get_distinct_post_count_for_shortcode(
                $this->htax_atts['include_groups'] ?? '',
                $this->htax_atts['include_terms'] ?? '',
                $this->htax_atts['exclude_groups'] ?? '',
                $this->htax_atts['exclude_terms'] ?? '',
                $taxonomy
            );
        }

        // {group_names} - Comma-separated list of group names (plain text or links)
        if ( strpos( $header_text, '{group_names}' ) !== false && ! empty( $this->htax_atts['include_groups'] ) ) {
            $group_ids   = htax_parse_term_ids( $this->htax_atts['include_groups'], HTAX_GROUP_TAXONOMY );
            $group_items = array();
            $use_links   = ( isset( $this->htax_atts['header_link_behavior'] ) &&
                           'link' === $this->htax_atts['header_link_behavior'] );

            foreach ( $group_ids as $group_id ) {
                $group = htax_get_valid_term( $group_id );
                if ( $group && ! htax_is_term_hidden( $group_id ) ) {
                    if ( $use_links ) {
                        // Generate link to group archive
                        $url = get_term_link( $group, HTAX_GROUP_TAXONOMY );
                        if ( ! is_wp_error( $url ) ) {
                            $group_items[] = '<span dir="auto"><a href="' . esc_url( $url ) . '">' . esc_html( $group->name ) . '</a></span>';
                        } else {
                            // Fallback to plain text if link generation fails
                            $group_items[] = '<span dir="auto">' . esc_html( $group->name ) . '</span>';
                        }
                    } else {
                        // Plain text (default and 'toggle' mode)
                        $group_items[] = '<span dir="auto">' . esc_html( $group->name ) . '</span>';
                    }
                }
            }
            // Each name is its own bidi run (dir="auto"), so names keep their order in
            // right-to-left text whatever their script.
            $delimiter                     = esc_html( $this->htax_atts['group_name_delimiter'] ?? ', ' );
            $replacements['{group_names}'] = implode( $delimiter, $group_items );
        }

        // Apply replacements
        return strtr( $header_text, $replacements );
    }

    /**
     * Process placeholders in text
     *
     * @since 1.0.0
     * @param string  $text  Template text with placeholders.
     * @param WP_Term $term  Term object.
     * @param int     $depth Nesting depth, 0 at the top level.
     */
    protected function process_placeholders( $text, $term, $depth = 0 ) {
        $is_redirect = isset( $this->redirect_terms[ $term->term_id ] );

        // Values that cost a lookup (links, icons, descriptions) are computed only when the
        // template uses them, since this runs for every term shown.
        $uses = static function ( string $placeholder ) use ( $text ): bool {
            return false !== strpos( $text, $placeholder );
        };

        $replacements = array(
            '{id}'                     => $term->term_id,
            '{name}'                   => esc_html( $term->name ),
            '{url}'                    => '',
            '{slug}'                   => esc_html( $term->slug ),
            '{description}'            => $uses( '{description}' ) ? wp_kses_post( $term->description ) : '',
            '{count}'                  => $term->count,
            '{depth_level}'            => $depth,
            '{is_redirect}'            => $is_redirect ? '1' : '0',
            '{target}'                 => '',
            '{redirect_target_link}'   => '',
            '{redirect_target_anchor}' => '',
            '{icon_src}'               => $uses( '{icon_src}' ) ? esc_url( (string) htax_get_term_icon_url( $term, 'small' ) ) : '',
            '{icon_src_medium}'        => $uses( '{icon_src_medium}' ) ? esc_url( (string) htax_get_term_icon_url( $term, 'medium' ) ) : '',
            '{icon_src_large}'         => $uses( '{icon_src_large}' ) ? esc_url( (string) htax_get_term_icon_url( $term, 'large' ) ) : '',
        );

        if ( $uses( '{url}' ) ) {
            $term_url              = get_term_link( $term );
            $replacements['{url}'] = ! is_wp_error( $term_url ) ? esc_url( $term_url ) : '';
        }

        // Icon dimensions are taxonomy-configured, not per-attachment — free from settings cache.
        if ( $uses( '{icon_width' ) || $uses( '{icon_height' ) ) {
            foreach ( array(
                'small' => '',
                'medium' => '_medium',
                'large' => '_large',
            ) as $size => $suffix ) {
                $dimensions                                     = HyperTaxonomy_Term_Icons::get_icon_dimensions( $term->taxonomy, $size );
                $replacements[ '{icon_width' . $suffix . '}' ]  = $dimensions['width'];
                $replacements[ '{icon_height' . $suffix . '}' ] = $dimensions['height'];
            }
        } else {
            foreach ( array( '', '_medium', '_large' ) as $suffix ) {
                $replacements[ '{icon_width' . $suffix . '}' ]  = '';
                $replacements[ '{icon_height' . $suffix . '}' ] = '';
            }
        }

        if ( $is_redirect && ( $uses( '{target}' ) || $uses( '{redirect_target_' ) ) ) {
            $target_id   = $this->redirect_terms[ $term->term_id ]['target_id'];
            $target_term = get_term( $target_id, $term->taxonomy );

            if ( $target_term && ! is_wp_error( $target_term ) ) {
                $replacements['{target}']                 = esc_html( $target_term->name );
                $replacements['{redirect_target_link}']   = get_term_link( $target_term );
                $replacements['{redirect_target_anchor}'] = $this->generate_term_anchor( $target_term );
            }
        }

        $text = strtr( $text, $replacements );

        // Process conditional logic
        $pattern     = '/\{is_redirect\?([^:}]*):([^}]*)\}/';
        $replacement = $is_redirect ? '$1' : '$2';
        $text        = preg_replace( $pattern, $replacement, $text );

        return wp_kses_post( $text );
    }

    /**
     * Build CSS class array for a term item, including redirect-specific classes.
     *
     * @since 1.0.0
     *
     * @param object $term       Term object.
     * @param string $base_class The shortcode-specific base CSS class (e.g. 'htax-cloud-term').
     * @return array CSS class names.
     */
    protected function build_term_item_classes( $term, string $base_class ): array {
        $classes = array( $base_class );
        if ( $this->is_term_redirect( $term ) ) {
            $classes[] = 'htax-redirect-term';
            if ( ! empty( $this->htax_atts['redirect_div_class'] ) ) {
                $classes[] = $this->htax_atts['redirect_div_class'];
            }
        }
        return $classes;
    }

    /**
     * Build inline CSS styles array for a term item.
     *
     * @since 1.0.0
     *
     * @param object $term         Term object.
     * @param array  $extra_styles Additional styles to include first (e.g. font-size for clouds).
     * @return array CSS declarations.
     */
    protected function build_term_item_styles( $term, array $extra_styles = array() ): array {
        return $extra_styles;
    }

    /**
     * Return the escaped term name, wrapped in <em> if the term is a redirect and
     * italicize_redirects is enabled. Use this instead of bare esc_html($term->name)
     * so that only the name is italicised, not surrounding prepend/append/count content.
     *
     * @since 1.0.0
     * @param WP_Term $term Term object.
     */
    protected function build_term_name_html( $term ): string {
        $name = esc_html( $term->name );
        if ( $this->is_term_redirect( $term ) && 'true' === $this->htax_atts['italicize_redirects'] ) {
            return '<em>' . $name . '</em>';
        }
        return $name;
    }

    /**
     * Wrap $html in a font-style:normal span when the current term's name is italicised,
     * so append/count content rendered inside the link element cannot inherit italic from
     * any source (outer container, theme CSS, or browser rendering context after <em>).
     * Returns $html unchanged when italicize_redirects is off or the term is not a redirect.
     *
     * @since 1.0.0
     *
     * @param object $term Term object.
     * @param string $html HTML string to conditionally wrap.
     * @return string
     */
    protected function no_italic( $term, string $html ): string {
        if ( '' === $html ) {
            return '';
        }
        if ( $this->is_term_redirect( $term ) && 'true' === $this->htax_atts['italicize_redirects'] ) {
            return '<span style="font-style:normal">' . $html . '</span>';
        }
        return $html;
    }

    /**
     * Get title attribute for redirect term
     *
     * @since 1.0.0
     * @param WP_Term $term Term object.
     */
    protected function get_redirect_title( $term ) {
        if ( ! isset( $this->redirect_terms[ $term->term_id ] ) ) {
            return '';
        }

        $count = $term->count;

        if ( 0 === $count && ! empty( $this->htax_atts['custom_title_zero_for_redirects'] ) ) {
            return $this->htax_atts['custom_title_zero_for_redirects'];
        } elseif ( 1 === $count && ! empty( $this->htax_atts['custom_title_for_redirects'] ) ) {
            return str_replace( '{count}', $count, $this->htax_atts['custom_title_for_redirects'] );
        } elseif ( $count > 1 && ! empty( $this->htax_atts['custom_title_plural_for_redirects'] ) ) {
            return str_replace( '{count}', $count, $this->htax_atts['custom_title_plural_for_redirects'] );
        }

        return '';
    }

    /**
     * Load the icon attachments of the terms about to be shown, at once, when their marker
     * is an icon or the prepend or append template shows icon URLs.
     *
     * @since 1.0.0
     *
     * @param WP_Term[] $terms  Terms to be shown.
     * @param string    $marker Their marker setting (show_icons).
     */
    protected function prime_term_icons( array $terms, string $marker ): void {
        $templates = ( $this->htax_atts['prepend'] ?? '' ) . ( $this->htax_atts['append'] ?? '' );
        if ( htax_is_icon_marker( $marker ) || false !== strpos( $templates, '{icon_src' ) ) {
            htax_prime_term_icons( $terms );
        }
    }

    /**
     * The marker before a term's name, as the show_icons attribute sets it.
     *
     * @since 1.0.0
     * @param WP_Term $term Term object.
     * @return string HTML, or ''.
     */
    protected function term_marker_html( WP_Term $term ): string {
        return htax_get_term_marker_html( $term, (string) ( $this->htax_atts['show_icons'] ?? '' ) );
    }

    /**
     * Abstract method that each shortcode must implement
     *
     * @since 1.0.0
     * @param array|string $atts Shortcode attributes.
     */
    abstract public function shortcode_handler( $atts );
}
