<?php
/**
 * Frontend Display Functions
 * Handles all public-facing output and styling
 *
 * @package HyperTaxonomy
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Filter terms to hide hidden ones from public display
 *
 * @since 1.0.0
 * @param string[] $term_links Term links.
 * @param string   $taxonomy   Taxonomy slug.
 */
function htax_filter_term_links( $term_links, $taxonomy = '' ) {
    // Only filter on frontend
    if ( htax_is_admin_screen_request() ) {
        return $term_links;
    }

    // Determine if user can see hidden terms
    $can_see_hidden = htax_can_see_hidden_terms( $taxonomy );

    // Allow themes to override (taxonomy may be empty if not passed by filter)
    if ( apply_filters( 'htax_show_hidden_terms', $can_see_hidden, $taxonomy ) ) {
        $can_see_hidden = true;
    }

    // Build a canonical href → term_id map for this taxonomy so the filter works
    // for pretty permalinks and custom taxonomies (not just ugly-permalink query vars).
    // get_terms() primes the term meta cache in one query, so get_term_meta() below is free.
    // Cache per taxonomy for the lifetime of the request (filter may be called once per post in a loop).
    static $taxonomy_maps = array();

    if ( ! isset( $taxonomy_maps[ $taxonomy ] ) ) {
        $terms = get_terms( array(
            'taxonomy' => $taxonomy,
            'hide_empty' => false,
        ) );
        if ( is_wp_error( $terms ) ) {
            return $term_links;
        }

        $link_to_id = array();
        $hidden_ids = array();
        foreach ( $terms as $term ) {
            $canonical = get_term_link( $term );
            if ( ! is_wp_error( $canonical ) ) {
                $link_to_id[ $canonical ] = $term->term_id;
            }
            if ( htax_is_term_hidden( $term->term_id ) ) {
                $hidden_ids[ $term->term_id ] = true;
            }
        }

        $taxonomy_maps[ $taxonomy ] = array( $link_to_id, $hidden_ids );
    }

    if ( empty( $taxonomy_maps[ $taxonomy ][0] ) ) {
        return $term_links;
    }

    [ $link_to_id, $hidden_ids ] = $taxonomy_maps[ $taxonomy ];

    $filtered_links = array();

    foreach ( $term_links as $term_link ) {
        $term_id = 0;

        // Extract href and look it up in the canonical map.
        if ( preg_match( '/href=["\']([^"\']+)["\']/', $term_link, $m ) ) {
            $term_id = $link_to_id[ $m[1] ] ?? 0;
        }

        if ( $term_id && isset( $hidden_ids[ $term_id ] ) ) {
            if ( $can_see_hidden ) {
                $term_link        = str_replace( '<a ', '<a class="htax-hidden-term" ', $term_link );
                $filtered_links[] = $term_link;
            }
            // Hidden and user can't see — omit.
        } else {
            $filtered_links[] = $term_link;
        }
    }

    return $filtered_links;
}

/**
 * Filter get_the_terms to mark hidden terms
 *
 * @since 1.0.0
 * @param WP_Term[] $terms    Term objects.
 * @param int       $post_id  Post ID.
 * @param string    $taxonomy Taxonomy slug.
 */
function htax_filter_get_the_terms( $terms, $post_id, $taxonomy ) {
    if ( ! $terms || is_wp_error( $terms ) || htax_is_admin_screen_request() ) {
        return $terms;
    }

    // Check if we should filter — evaluate capability first, then allow filter to override.
    $can_see = htax_can_see_hidden_terms( $taxonomy );
    if ( apply_filters( 'htax_show_hidden_terms', $can_see, $taxonomy ) ) {
        return $terms;
    }

    foreach ( $terms as $key => $term ) {
        if ( htax_is_term_hidden( $term->term_id ) ) {
            // Add property for themes to check
            $term->is_htax_hidden = true;

            // Optionally remove from array (controlled by filter)
            if ( apply_filters( 'htax_remove_hidden_terms_from_list', true, $term, $taxonomy ) ) {
                unset( $terms[ $key ] );
            }
        }
    }

    return array_values( $terms ); // Re-index array
}

/**
 * Filter tag cloud to exclude hidden terms
 *
 * @since 1.0.0
 * @param string|array $return Tag cloud markup, or the term array when 'format' is 'array'.
 * @param array        $args   wp_tag_cloud() arguments.
 */
function htax_filter_tag_cloud( $return, $args ) {
    // Parse the tag cloud HTML to remove hidden terms
    if ( empty( $return ) ) {
        return $return;
    }

    // Get all hidden term IDs for the taxonomy
    $hidden_term_ids = htax_get_all_hidden_term_ids();

    if ( empty( $hidden_term_ids ) ) {
        return $return;
    }

    // Remove hidden terms from the cloud.
    // WordPress adds class="... tag-link-{id} ..." to every tag cloud link — match by that.
    // The previous approach using tag_ID= / \/tag\/ patterns was wrong: tag_ID= never appears
    // in frontend links, and \/tag\/[^\/]*\/ matches every tag link (not just the hidden one).
    $id_alternation = implode( '|', array_map( 'intval', $hidden_term_ids ) );
    $pattern        = '/<a\b[^>]*\btag-link-(?:' . $id_alternation . ')\b[^>]*>.*?<\/a>/is';
    $return         = preg_replace( $pattern, '', $return );

    return $return;
}

/**
 * Output frontend styles for term icons and sticky posts
 *
 * @since 1.0.0
 */
function htax_frontend_styles() {
    if ( ! is_admin() ) {
        // Allow themes to disable plugin styles entirely
        if ( apply_filters( 'htax_disable_frontend_styles', false ) ) {
            return;
        }

        // Check if user has disabled styles in settings
        if ( ! empty( htax_get_setting( 'disable_sticky_styles' ) ) ) {
            return;
        }

        /*
         * Printed from wp_head at priority 999, after the theme's styles, as an inline
         * style on a source-less handle, so WordPress prints the style element. Tags are
         * stripped from the filtered CSS so it can't close the element early.
         */
        $css = wp_strip_all_tags( apply_filters( 'htax_frontend_styles', '
        .htax-redirect-term {
            font-style: italic !important;
            opacity: 0.8;
        }
        .wp-tag-cloud .htax-redirect-term,
        .tagcloud .htax-redirect-term,
        .widget_categories .htax-redirect-term,
        .widget_tag_cloud .htax-redirect-term,
        .entry-meta .htax-redirect-term,
        .post-meta .htax-redirect-term {
            font-style: italic !important;
        }

        /* Sticky post default styles - subtle and should work with most themes */
        .htax-sticky-post {
            position: relative;
            padding-top: 1.5em;
            border-top: 3px solid currentColor;
            opacity: 0.95;
        }

        .htax-sticky-post::before {
            content: "📌 ' . addcslashes( __( 'Pinned', 'hypertaxonomy' ), '"\\' ) . '";
            position: absolute;
            top: 0;
            inset-inline-start: 0;
            font-size: 0.85em;
            opacity: 0.7;
            font-weight: 600;
        }

        /* Separator line after the last sticky post, before the first regular post */
        .htax-sticky-post + article:not(.htax-sticky-post),
        .htax-sticky-post + .post:not(.htax-sticky-post),
        .htax-sticky-post + .hentry:not(.htax-sticky-post) {
            border-top: 3px solid currentColor;
            padding-top: 1.5em;
        }

        /* Archive description styles */
        .htax-archive-description {
            margin: 1.5em 0;
            padding: 1.5em;
            background: #f8f9fa;
            border-inline-start: 4px solid #0073aa;
            border-radius: 4px;
            font-size: 1.05em;
            line-height: 1.6;
        }

        .htax-archive-description p:first-child {
            margin-top: 0;
        }

        .htax-archive-description p:last-child {
            margin-bottom: 0;
        }

        .htax-archive-description ul,
        .htax-archive-description ol {
            margin: 1em 0;
            padding-inline-start: 2em;
        }

        .htax-archive-description blockquote {
            margin: 1em 0;
            padding: 0.5em 1em;
            border-inline-start: 3px solid #ccc;
            background: rgba(255, 255, 255, 0.5);
            font-style: italic;
        }

        .htax-archive-description code {
            background: #f4f4f4;
            padding: 2px 6px;
            border-radius: 3px;
            font-family: monospace;
        }

        .htax-archive-description h3 {
            margin-top: 1.2em;
            margin-bottom: 0.6em;
            font-size: 1.2em;
        }

        .htax-archive-description h4 {
            margin-top: 1em;
            margin-bottom: 0.5em;
            font-size: 1.1em;
        }

        /* Hidden terms — only added for users who CAN see hidden terms, as a visual indicator */
        .htax-hidden-term {
            color: #999 !important;
            opacity: 0.6;
        }

        /* Dark mode support */
        @media (prefers-color-scheme: dark) {
            .htax-archive-description {
                background: #2c3338;
                color: #f0f0f1;
                border-inline-start-color: #3582c4;
            }

            .htax-archive-description code {
                background: #1e1e1e;
                color: #f0f0f1;
            }

            .htax-archive-description blockquote {
                background: rgba(0, 0, 0, 0.3);
                border-inline-start-color: #666;
            }

            .htax-hidden-term {
                color: #666 !important;
            }
        }
        ' ) );

        wp_register_style( 'htax-frontend', false, array(), HTAX_VERSION );
        wp_add_inline_style( 'htax-frontend', $css );
        wp_print_styles( 'htax-frontend' );
    }
}

/**
 * Resolve a border_radius settings array to a CSS value string.
 *
 * Percentage values scale proportionally with the element's own dimensions,
 * so the visual corner weight is consistent regardless of icon size.
 *
 * @since 1.0.0
 *
 * @param array $border_radius The border_radius settings sub-array from htax_settings.
 * @return string CSS border-radius value, e.g. '7%' or '20% 20% 20% 20%'.
 */
function htax_resolve_border_radius_css( $border_radius ) {
    $style = isset( $border_radius['style'] ) ? $border_radius['style'] : 'rounded';

    switch ( $style ) {
        case 'square':
            return '0';
        case 'rounded':
            return '7%';
        case 'extra_rounded':
            return '15%';
        case 'circular':
            return '50%';
        case 'custom':
            $tl = $border_radius['top_left'] ?? 20;
            $tr = $border_radius['top_right'] ?? 20;
            $bl = $border_radius['bottom_left'] ?? 20;
            $br = $border_radius['bottom_right'] ?? 20;
            return $tl . '% ' . $tr . '% ' . $br . '% ' . $bl . '%';
        default:
            return '7%';
    }
}

/**
 * Print the CSS that gives each taxonomy's term icons its configured corner radius
 * (wp_head and admin_head).
 *
 * @since 1.0.0
 */
function htax_icon_border_radius_styles() {
    // Build CSS for each taxonomy with icons
    $css_rules = array();

    foreach ( htax_get_enabled_taxonomies() as $taxonomy ) {
        if ( ! htax_taxonomy_has_feature( $taxonomy, 'icons' ) ) {
            continue;
        }
        $css = htax_resolve_border_radius_css( htax_get_icon_settings( $taxonomy )['border_radius'] );

        if ( $css ) {
            $css_rules[ $taxonomy ] = $css;
        }
    }

    if ( empty( $css_rules ) ) {
        return;
    }

    ob_start();
    ?>
        /* HyperTaxonomy Dynamic Icon Border Radius - Per Taxonomy */
        <?php foreach ( $css_rules as $taxonomy => $css ) : ?>
        /* <?php echo esc_attr( $taxonomy ); ?> */
        .htax-icon-small[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"],
        .htax-pill-icon[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"],
        .htax-term-icon.htax-icon-small[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"],
        img.htax-icon-small[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"],
        img.htax-term-icon[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"],
        img.htax-autocomplete-icon[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"],
        .htax-term-link .htax-term-icon[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"] {
            border-radius: <?php echo esc_attr( $css ); ?> !important;
            border: 1px solid rgba(0,0,0,0.15);
        }

        .htax-icon-medium[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"],
        .htax-term-icon.htax-icon-medium[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"],
        img.htax-icon-medium[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"],
        .htax-archive-icon img[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"] {
            border-radius: <?php echo esc_attr( $css ); ?> !important;
            border: 1px solid rgba(0,0,0,0.15);
        }

        .htax-icon-large[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"],
        .htax-term-icon.htax-icon-large[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"],
        img.htax-icon-large[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"] {
            border-radius: <?php echo esc_attr( $css ); ?> !important;
            border: 1px solid rgba(0,0,0,0.15);
        }

        /* Placeholders - match small icon dimensions and shape */
            <?php $small_dims = HyperTaxonomy_Term_Icons::get_icon_dimensions( $taxonomy, 'small' ); ?>
        .htax-autocomplete-placeholder[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"],
        .htax-icon-placeholder[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"],
        .htax-term-link .htax-term-placeholder[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"],
        .htax-archive-icon .htax-icon-placeholder[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"] {
            display: inline-block !important;
            width: <?php echo intval( $small_dims['width'] ); ?>px !important;
            height: <?php echo intval( $small_dims['height'] ); ?>px !important;
            vertical-align: middle !important;
            border-radius: <?php echo esc_attr( $css ); ?> !important;
            border: 1px solid rgba(0,0,0,0.15);
        }

        /* Pill placeholders: stretch to fill pill height, derive width from aspect ratio */
        .htax-pill-placeholder[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"] {
            display: block !important;
            width: auto !important;
            aspect-ratio: <?php echo intval( $small_dims['width'] ); ?> / <?php echo intval( $small_dims['height'] ); ?> !important;
            box-sizing: border-box !important;
            border-radius: <?php echo esc_attr( $css ); ?> !important;
            border: 1px solid rgba(0,0,0,0.15);
        }

        /* Pill icon imgs: stretch to fill pill height, derive width from aspect ratio */
        .htax-pill-icon[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"] {
            width: auto !important;
            aspect-ratio: <?php echo intval( $small_dims['width'] ); ?> / <?php echo intval( $small_dims['height'] ); ?> !important;
        }

        /* Autocomplete icon imgs: explicit configured dimensions */
        .htax-autocomplete-icon[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"] {
            width: <?php echo intval( $small_dims['width'] ); ?>px !important;
            height: <?php echo intval( $small_dims['height'] ); ?>px !important;
        }

        /* Pill containers - match icon border radius on left and right sides */
        .htax-pill[data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"] {
            border-radius: <?php echo esc_attr( $css ); ?> !important;
        }
        <?php endforeach; ?>
    <?php
    htax_print_inline_style( 'htax-icon-border-radius', ob_get_clean() );
}

/**
 * How a term display shows icons for a taxonomy's terms.
 *
 * The taxonomy's Icon Display setting is the default; a display's own setting (a shortcode
 * or block attribute, a function argument) overrides it. Without the Term Icons feature
 * nothing shows.
 *
 * @since 1.0.0
 *
 * @param string $taxonomy Taxonomy slug.
 * @param string $override The display's own setting, or '' for the taxonomy's.
 * @return string 'always' (icon, or a placeholder in the term's color), 'when_available'
 *                (icon only), 'never', or another value the display defines (such as 'emoji').
 */
function htax_get_icon_display( string $taxonomy, string $override = '' ): string {
    if ( ! htax_taxonomy_has_feature( $taxonomy, 'icons' ) ) {
        return 'never';
    }
    return '' !== $override ? $override : htax_get_icon_settings( $taxonomy )['display'];
}

/**
 * A term's icon, or its placeholder, as a display mode asks.
 *
 * @since 1.0.0
 *
 * @param WP_Term $term    Term.
 * @param string  $display 'always', 'when_available' or 'never' (see htax_get_icon_display()).
 * @param string  $size    'small', 'medium' or 'large'.
 * @param array   $attr    Attributes for the icon <img> (see htax_get_term_icon_html()).
 * @return string The icon <img>; with 'always' and no icon, a placeholder <span>; or ''.
 */
function htax_get_term_icon_display_html( WP_Term $term, string $display, string $size = 'small', array $attr = array() ): string {
    if ( 'never' === $display ) {
        return '';
    }
    $html = htax_get_term_icon_html( $term, $size, $attr );
    if ( '' === $html && 'always' === $display && htax_taxonomy_has_feature( $term->taxonomy, 'icons' ) ) {
        $html = htax_get_placeholder_icon_html(
            HyperTaxonomy_Term_Icons::get_color_for_slug( $term->slug ),
            HyperTaxonomy_Term_Icons::get_icon_dimensions( $term->taxonomy, htax_get_icon_size_type( $size ) ),
            $term->taxonomy
        );
    }
    return $html;
}

/**
 * Whether a term display's marker setting asks for icons (rather than an emoji or nothing).
 *
 * @since 1.0.0
 * @param string $marker show_icons value: '', 'always', 'when_available', 'never', 'emoji' or other text.
 * @return bool
 */
function htax_is_icon_marker( string $marker ): bool {
    return in_array( $marker, array( '', 'always', 'when_available' ), true );
}

/**
 * The emoji a term display shows with show_icons="emoji": a folder for hierarchical
 * taxonomies and Term Groups (the roots of hierarchies), a tag for flat taxonomies.
 *
 * @since 1.0.0
 * @param string $taxonomy Taxonomy slug.
 * @return string
 */
function htax_get_default_term_emoji( string $taxonomy ): string {
    return ( HTAX_GROUP_TAXONOMY === $taxonomy || is_taxonomy_hierarchical( $taxonomy ) ) ? '📁' : '🏷️';
}

/**
 * The marker a term display shows before a term's name.
 *
 * @since 1.0.0
 *
 * @param WP_Term $term   Term.
 * @param string  $marker The display's show_icons setting: '' (the taxonomy's Icon Display
 *                        setting), 'always' (icon or placeholder), 'when_available' (icon only),
 *                        'never' (nothing), 'emoji' (the taxonomy type's default emoji), or any
 *                        other text (that emoji or text).
 * @return string HTML, or ''.
 */
function htax_get_term_marker_html( WP_Term $term, string $marker ): string {
    if ( htax_is_icon_marker( $marker ) || 'never' === $marker ) {
        return htax_get_term_icon_display_html( $term, htax_get_icon_display( $term->taxonomy, $marker ) );
    }
    $text = 'emoji' === $marker ? htax_get_default_term_emoji( $term->taxonomy ) : $marker;
    return '<span class="htax-term-emoji">' . wp_kses_post( $text ) . '</span>';
}

/**
 * Transform a term link into a styled pill with icon/placeholder
 *
 * Takes a standard WordPress term link and transforms it into a pill-styled link
 * with optional icon or colored placeholder. Automatically applies border-radius
 * styling based on taxonomy icon settings.
 *
 * @param string  $term_link  The original term link HTML (from the_tags(), etc.).
 * @param WP_Term $term       The term object.
 * @param string  $show_icons 'always' (placeholder when no icon), 'when_available' (icon only),
 *                            'never' (text only), or '' for the taxonomy's Icon Display setting.
 * @param bool    $is_hidden  Whether the term is marked as hidden.
 * @return string Modified link with pill class, data-taxonomy attribute, and icon/placeholder
 *
 * @since 1.0.0
 */
function htax_add_icon_to_term_link( $term_link, $term, $show_icons = '', $is_hidden = false ) {
    $icon_html = htax_get_term_icon_display_html(
        $term,
        htax_get_icon_display( $term->taxonomy, (string) $show_icons ),
        'small',
        array( 'class' => 'htax-pill-icon' )
    );

    // Extract link attributes and content
    if ( preg_match( '/<a([^>]*)>(.*?)<\/a>/s', $term_link, $matches ) ) {
        $attributes = $matches[1];
        $link_text  = $matches[2];

        $classes = 'htax-pill';
        if ( preg_match( '/class=(["\'])([^"\']*)\1/', $attributes, $class_matches ) ) {
            $classes   .= ' ' . $class_matches[2];
            $attributes = preg_replace( '/\s*class=["\'][^"\']*["\']/', '', $attributes, 1 );
        }
        if ( $is_hidden ) {
            $classes .= ' htax-hidden-term';
        }
        $attributes .= ' class="' . esc_attr( $classes ) . '" data-taxonomy="' . esc_attr( $term->taxonomy ) . '"';

        return sprintf(
            '<a%s>%s<span class="htax-pill-text">%s</span></a>',
            $attributes,
            $icon_html,
            $link_text
        );
    }

    // Couldn't parse, return original
    return $term_link;
}

/**
 * Add CSS classes to sticky posts for theme styling
 *
 * @since 1.0.0
 * @param string[] $classes Post CSS classes.
 * @param string[] $class   Classes passed to post_class().
 * @param int      $post_id Post ID.
 */
function htax_filter_post_class( $classes, $class, $post_id ) {
    global $wp_query;

    if ( ! is_archive() || ! ( is_tag() || is_category() || is_tax() ) ) {
        return $classes;
    }

    // Check if this post is sticky for current term
    $term_id  = get_queried_object_id();
    $queried  = get_queried_object();
    $taxonomy = isset( $queried->taxonomy ) ? $queried->taxonomy : '';

    if ( ! $taxonomy || ! htax_taxonomy_has_feature( $taxonomy, 'customize_archives' ) ) {
        return $classes;
    }

    $assignment_key = htax_get_sticky_assignment_key( $term_id );

    if ( get_post_meta( $post_id, $assignment_key, true ) ) {
        // Only on first page
        if ( ! is_paged() ) {
            // Only posts that were actually promoted (within max_sticky_posts) get the class.
            // htax_modify_archive_query_for_stickies stores the promoted list on the query.
            $promoted     = $wp_query->get( 'htax_sticky_posts' );
            $promoted_ids = ! empty( $promoted ) ? array_map( 'intval', wp_list_pluck( $promoted, 'ID' ) ) : array();
            if ( empty( $promoted_ids ) || ! in_array( (int) $post_id, $promoted_ids, true ) ) {
                return $classes;
            }
            $classes[] = 'htax-sticky-post';
            $classes[] = 'htax-sticky-' . $taxonomy;
            $classes[] = 'htax-sticky-term-' . $term_id;
        }
    }

    return $classes;
}

/**
 * A term's icon: its attachment and its URL and dimensions at the taxonomy's three icon sizes.
 *
 * Every icon display reads icons through this. Nothing is returned where the taxonomy's
 * Term Icons feature is off. Call htax_prime_term_icons() first when showing many terms.
 *
 * @since 1.0.0
 *
 * @param WP_Term|int $term Term object or ID.
 * @return array{attachment_id: int, small: array, medium: array, large: array}|null Each size
 *         is [ 'url' => string, 'width' => int, 'height' => int ]; null when there's no icon.
 */
function htax_get_term_icon( $term ): ?array {
    $term = $term instanceof WP_Term ? $term : get_term( (int) $term );
    if ( ! $term instanceof WP_Term || ! htax_taxonomy_has_feature( $term->taxonomy, 'icons' ) ) {
        return null;
    }

    $attachment_id = (int) get_term_meta( $term->term_id, '_htax_icon_id', true );
    if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) {
        return null;
    }

    $icon = array( 'attachment_id' => $attachment_id );
    foreach ( array( 'small', 'medium', 'large' ) as $size ) {
        // A size missing from the attachment falls back to the full image.
        $url = wp_get_attachment_image_url( $attachment_id, HyperTaxonomy_Term_Icons::get_size_name( $term->taxonomy, $size ) );
        if ( ! $url ) {
            return null;
        }
        $icon[ $size ] = array( 'url' => $url ) + HyperTaxonomy_Term_Icons::get_icon_dimensions( $term->taxonomy, $size );
    }
    return $icon;
}

/**
 * Get term icon URL
 *
 * @since 1.0.0
 *
 * @param WP_Term|int $term Term object or term ID.
 * @param string      $size 'small', 'medium' or 'large'.
 * @return string|false Icon URL or false if no icon.
 */
function htax_get_term_icon_url( $term, $size = 'small' ) {
    $icon = htax_get_term_icon( $term );
    return $icon ? $icon[ htax_get_icon_size_type( $size ) ]['url'] : false;
}

/**
 * Load the icon attachments of many terms at once (their posts and meta, two queries), so
 * rendering their icons one by one doesn't query each attachment. Reads the terms' icon meta,
 * which WordPress loads for all of them in one query.
 *
 * @since 1.0.0
 *
 * @param WP_Term[]|int[] $terms Terms, or term IDs, about to be shown with icons.
 */
function htax_prime_term_icons( array $terms ): void {
    $term_ids = array_filter( array_map( static function ( $term ) {
        return $term instanceof WP_Term ? (int) $term->term_id : (int) $term;
    }, $terms ) );
    update_termmeta_cache( $term_ids );

    $attachment_ids = array();
    foreach ( $term_ids as $term_id ) {
        $attachment_id = (int) get_term_meta( $term_id, '_htax_icon_id', true );
        if ( $attachment_id ) {
            $attachment_ids[ $attachment_id ] = true;
        }
    }
    if ( $attachment_ids ) {
        _prime_post_caches( array_keys( $attachment_ids ), false, true );
    }
}

/**
 * Map an icon size string to a size type key ('small', 'medium', or 'large').
 *
 * @since 1.0.0
 *
 * @param string $size 'small', 'medium' or 'large' (or a size name containing one, such as 'htax-icon-medium-post_tag').
 * @return string Size type: 'small', 'medium', or 'large'.
 */
function htax_get_icon_size_type( $size ) {
    if ( strpos( $size, 'medium' ) !== false ) {
        return 'medium';
    }
    if ( strpos( $size, 'large' ) !== false ) {
        return 'large';
    }
    return 'small';
}

/**
 * Build the HTML for a colored placeholder icon span.
 *
 * @since 1.0.0
 *
 * @param string $placeholder_color Hex color string.
 * @param array  $dimensions        Associative array with 'width' and 'height' keys (pixels).
 * @param string $taxonomy          Taxonomy slug for the data-taxonomy attribute.
 * @return string HTML span element.
 */
function htax_get_placeholder_icon_html( $placeholder_color, $dimensions, $taxonomy ) {
    return sprintf(
        '<span class="htax-pill-placeholder" style="background-color: %s; width: %dpx; height: %dpx; display: inline-block;" data-taxonomy="%s"></span>',
        esc_attr( $placeholder_color ),
        intval( $dimensions['width'] ),
        intval( $dimensions['height'] ),
        esc_attr( $taxonomy )
    );
}

/**
 * Get term icon HTML
 *
 * @since 1.0.0
 *
 * @param WP_Term|int $term Term object or term ID.
 * @param string      $size 'small', 'medium' or 'large'.
 * @param array       $attr 'class' replaces the default htax-term-icon class; 'alt' sets the alt text.
 * @return string Icon HTML or empty string if no icon.
 */
function htax_get_term_icon_html( $term, $size = 'small', $attr = array() ) {
    $term = $term instanceof WP_Term ? $term : get_term( (int) $term );
    $icon = $term instanceof WP_Term ? htax_get_term_icon( $term ) : null;
    if ( ! $icon ) {
        return '';
    }

    $sized = $icon[ htax_get_icon_size_type( $size ) ];
    return sprintf(
        '<img src="%s" class="%s" alt="%s" data-taxonomy="%s" width="%d" height="%d" />',
        esc_url( $sized['url'] ),
        esc_attr( $attr['class'] ?? 'htax-term-icon' ),
        esc_attr( $attr['alt'] ?? '' ),
        esc_attr( $term->taxonomy ),
        intval( $sized['width'] ),
        intval( $sized['height'] )
    );
}

/**
 * Get the current term archive icon as a responsive <img> tag.
 *
 * Resolves the queried term automatically. Returns an empty string on non-term
 * archives (date, author, search, post-type) and on any term that has no icon
 * set — so the call requires no conditional wrapper in the theme template.
 *
 * The <img> carries a srcset built from all three registered htax sizes for the
 * term's taxonomy (small, medium, large), letting the browser pick the most
 * appropriate one. The default `sizes` value matches the requested size width;
 * pass a custom `sizes` string via $attr when the theme layout demands it.
 *
 * @param string $size Icon size: 'small', 'medium', or 'large'. Default 'large'.
 * @param array  $attr Additional <img> attributes. Recognized keys:
 *                     'alt'   — overrides default (term name).
 *                     'class' — merged with 'htax-archive-icon'.
 *                     'sizes' — overrides the default sizes attribute.
 *                     Any other key is passed through as-is.
 * @return string <img> HTML, or empty string if no icon or not a term archive.
 *
 * @since 1.0.0
 */
function htax_get_the_archive_icon( $size = 'large', $attr = array() ) {
    $term = get_queried_object();
    $icon = $term instanceof WP_Term ? htax_get_term_icon( $term ) : null;
    if ( ! $icon ) {
        return '';
    }

    $primary = $icon[ htax_get_icon_size_type( $size ) ];

    // Build srcset from all three registered htax sizes.
    $srcset_parts = array();
    foreach ( array( 'small', 'medium', 'large' ) as $s ) {
        if ( $icon[ $s ]['width'] > 0 ) {
            $srcset_parts[] = esc_url( $icon[ $s ]['url'] ) . ' ' . $icon[ $s ]['width'] . 'w';
        }
    }

    $classes = isset( $attr['class'] ) ? $attr['class'] . ' htax-archive-icon' : 'htax-archive-icon';
    $alt     = isset( $attr['alt'] ) ? $attr['alt'] : $term->name;
    $sizes   = isset( $attr['sizes'] ) ? $attr['sizes'] : $primary['width'] . 'px';

    $img = sprintf(
        '<img src="%s" class="%s" alt="%s" data-taxonomy="%s" width="%d" height="%d"',
        esc_url( $primary['url'] ),
        esc_attr( $classes ),
        esc_attr( $alt ),
        esc_attr( $term->taxonomy ),
        intval( $primary['width'] ),
        intval( $primary['height'] )
    );

    if ( ! empty( $srcset_parts ) ) {
        $img .= sprintf( ' srcset="%s"', implode( ', ', $srcset_parts ) );
        $img .= sprintf( ' sizes="%s"', esc_attr( $sizes ) );
    }

    foreach ( $attr as $key => $val ) {
        if ( in_array( $key, array( 'class', 'alt', 'sizes' ), true ) ) {
            continue;
        }
        $img .= ' ' . esc_attr( $key ) . '="' . esc_attr( $val ) . '"';
    }

    $img .= ' />';

    return $img;
}

/**
 * Output the current term archive icon as a responsive <img> tag.
 *
 * Echo wrapper for htax_get_the_archive_icon(). See that function for full
 * parameter and return-value documentation.
 *
 * @param string $size Icon size shortcut. Default 'large'.
 * @param array  $attr Additional <img> attributes.
 *
 * @since 1.0.0
 */
function htax_the_archive_icon( $size = 'large', $attr = array() ) {
    echo wp_kses( htax_get_the_archive_icon( $size, $attr ), htax_allowed_form_html() );
}

/**
 * Get term as a styled pill with optional icon
 *
 * Returns a single term as a styled pill with optional icon or placeholder.
 * Uses htax-pill class for consistent styling with border-radius from settings.
 *
 * @param WP_Term|int $term Term object or term ID.
 * @param array       $args {
 *                          Optional. Array of arguments.
 *
 *     @type string $icon_size  'small', 'medium' or 'large'. Default 'small'.
 *     @type bool   $link       Whether to make it a link. Default true.
 *     @type string $class      CSS class(es) for the wrapper. Default 'htax-pill'.
 *     @type string $show_icons 'always' (placeholder when no icon), 'when_available', 'never',
 *                              or '' (default) for the taxonomy's Icon Display setting.
 * }
 * @return string HTML for term pill
 *
 * @since 1.0.0
 */
function htax_get_term_pill( $term, $args = array() ) {
    $defaults = array(
        'icon_size'  => 'small',
        'link'       => true,
        'class'      => 'htax-pill',
        'show_icons' => '',
    );

    $args = wp_parse_args( $args, $defaults );

    // Get term object if ID was passed
    $term_obj = is_object( $term ) ? $term : get_term( $term );
    if ( ! $term_obj || is_wp_error( $term_obj ) ) {
        return '';
    }

    $icon = htax_get_term_icon_display_html(
        $term_obj,
        htax_get_icon_display( $term_obj->taxonomy, (string) $args['show_icons'] ),
        $args['icon_size']
    );

    $url = $args['link'] ? get_term_link( $term_obj ) : '';
    $tag = $url && ! is_wp_error( $url ) ? 'a' : 'span';

    return sprintf(
        '<%1$s%2$s class="%3$s" data-taxonomy="%4$s">%5$s<span class="htax-pill-text">%6$s</span></%1$s>',
        $tag,
        'a' === $tag ? ' href="' . esc_url( $url ) . '"' : '',
        esc_attr( $args['class'] ),
        esc_attr( $term_obj->taxonomy ),
        $icon,
        esc_html( $term_obj->name )
    );
}

/**
 * Display post terms as styled pills
 *
 * Convenience function to display all terms of a taxonomy for a post as pills.
 * Similar to the_tags() but with pill styling and icons.
 *
 * @param int    $post_id  Post ID.
 * @param string $taxonomy Taxonomy name.
 * @param array  $args     {
 *                         Optional. Array of arguments.
 *
 *     @type string $before     HTML to output before the list. Default ''.
 *     @type string $after      HTML to output after the list. Default ''.
 *     @type string $separator  Separator between pills. Default ' '.
 *     @type string $show_icons 'always', 'when_available', 'never', or '' (default) for the
 *                              taxonomy's Icon Display setting.
 *     @type string $icon_size  'small', 'medium' or 'large'. Default 'small'.
 * }
 *
 * @since 1.0.0
 */
function htax_the_term_pills( $post_id, $taxonomy, $args = array() ) {
    $defaults = array(
        'before'     => '',
        'after'      => '',
        'separator'  => ' ',
        'show_icons' => '',
        'icon_size'  => 'small',
    );

    $args = wp_parse_args( $args, $defaults );

    $terms = get_the_terms( $post_id, $taxonomy );
    if ( ! $terms || is_wp_error( $terms ) ) {
        return;
    }
    htax_prime_term_icons( $terms );

    $term_pills = array();
    foreach ( $terms as $term ) {
        $term_pills[] = htax_get_term_pill( $term, array(
            'show_icons' => $args['show_icons'],
            'icon_size'  => $args['icon_size'],
        ) );
    }

    echo wp_kses( $args['before'] . implode( $args['separator'], $term_pills ) . $args['after'], htax_allowed_form_html() );
}


// ============================================================================
// ARCHIVE DISPLAY FUNCTIONS
// ============================================================================

/**
 * Add contributing terms to archive title
 *
 * Adds indicator of how many additional terms contribute to the current archive
 * via inclusions, synonyms, or redirects.
 *
 * @since 1.0.0
 * @param string $title Archive title.
 */
function htax_filter_title( $title ) {
    // Check if showing contributing terms is enabled
    if ( empty( htax_get_setting( 'show_contributing_terms' ) ) ) {
        return $title;
    }

    $taxonomy = htax_get_enabled_archive_taxonomy();
    if ( false === $taxonomy ) {
        return $title;
    }

    $contributing_terms = htax_get_contributing_terms_for_current_page();

    if ( ! empty( $contributing_terms ) ) {
        // A text replacement, not sprintf(): the template is edited in the settings, and a
        // second placeholder or a bare % in it would make sprintf() throw.
        $title .= str_replace( '%s', implode( ', ', array_map( 'esc_html', $contributing_terms ) ), esc_html( htax_get_contributing_terms_template() ) );
    }

    return $title;
}

/**
 * Whether HyperTaxonomy shows the current archive's description in place of the theme's:
 * Archive Description is on in the Display tab, and the archive's taxonomy has Archive
 * Customization on. The term's Show Description then decides whether anything shows.
 *
 * @since 1.0.0
 * @return bool
 */
function htax_handles_archive_description(): bool {
    if ( empty( htax_get_setting( 'show_archive_description' ) ) ) {
        return false;
    }
    $taxonomy = htax_get_enabled_archive_taxonomy();
    return false !== $taxonomy && htax_taxonomy_has_feature( $taxonomy, 'customize_archives' );
}

/**
 * The current archive's description block, once per request: the term's description and
 * what htax_archive_description_append adds. Empty when HyperTaxonomy doesn't handle the
 * description, the term doesn't have Show Description on, there is nothing to show, or the
 * block was already returned.
 *
 * Every place the description can show (the theme's Term Description block, the
 * archive_description action and the loop_start fallback) prints this, so it shows once.
 *
 * @since 1.0.0
 * @return string HTML.
 */
function htax_get_archive_description_html(): string {
    static $done = false;
    if ( $done || ! htax_handles_archive_description() ) {
        return '';
    }

    $term = get_queried_object();
    if ( ! $term instanceof WP_Term || '1' !== get_term_meta( $term->term_id, '_htax_show_description', true ) ) {
        return '';
    }

    $description = '';
    if ( ! empty( $term->description ) ) {
        $description = htax_process_term_description( $term->description, htax_get_allowed_description_html() );
    }

    /**
     * Filters HTML appended inside the archive description block (after the description).
     *
     * The value is printed through wp_kses() with htax_allowed_form_html(): forms, inputs,
     * buttons, links, images and lists are kept; scripts and other tags are stripped. Each
     * callback is still responsible for escaping what it adds.
     *
     * @since 1.0.0
     * @param string  $append HTML accumulated so far.
     * @param WP_Term $term   The archive's term.
     */
    $append = (string) apply_filters( 'htax_archive_description_append', '', $term );

    // Print the block when either part has content: with Show Description on, the
    // native description area is suppressed, so appended content (e.g. links added by
    // other plugins) has nowhere else to appear even when the term has no description.
    if ( '' === $description && '' === trim( $append ) ) {
        return '';
    }

    $done = true;
    return '<div class="archive-description htax-archive-description">'
        . wp_kses_post( $description )
        . wp_kses( $append, htax_allowed_form_html() )
        . '</div>';
}

/**
 * Get allowed HTML tags for term descriptions
 *
 * @since 1.0.0
 */
function htax_get_allowed_description_html() {
    $allowed_tags = array(
        'strong' => array(),
        'em' => array(),
        'b' => array(),
        'i' => array(),
        'a' => array(
            'href' => array(),
            'title' => array(),
            'target' => array(),
            'rel' => array(),
        ),
        'code' => array(),
        'pre' => array(),
        'br' => array(),
        'p' => array(
            'class' => array(),
            'id' => array(),
        ),
        'ul' => array(
            'class' => array(),
        ),
        'ol' => array(
            'class' => array(),
        ),
        'li' => array(),
        'blockquote' => array(
            'cite' => array(),
            'class' => array(),
        ),
        'h3' => array(
            'class' => array(),
            'id' => array(),
        ),
        'h4' => array(
            'class' => array(),
            'id' => array(),
        ),
        'span' => array(
            'class' => array(),
            'style' => array(),
        ),
    );

    /**
     * Filter the allowed HTML tags for term descriptions
     *
     * @param array $allowed_tags Array of allowed HTML tags and attributes
     */
    return apply_filters( 'htax_allowed_description_html', $allowed_tags );
}

/**
 * Sanitize and process a term description for display.
 *
 * Strips disallowed HTML, converts bare line breaks to <br>, and runs shortcodes.
 *
 * @since 1.0.0
 *
 * @param string $description Raw term description.
 * @param array  $allowed_html Allowed HTML tags (from htax_get_allowed_description_html()).
 * @return string Processed description HTML.
 */
function htax_process_term_description( $description, $allowed_html ) {
    $description = wp_kses( $description, $allowed_html );

    if ( ! preg_match( '/<(p|div|ul|ol|blockquote|h[1-6])[^>]*>/i', $description ) ) {
        $description = nl2br( $description );
    }

    return do_shortcode( $description );
}

/**
 * Show the archive description where the theme shows one.
 *
 * Block themes: in place of the template's Term Description block. Classic themes: the
 * native description (get_the_archive_description) is emptied, and the block is printed by
 * the archive_description action or, for themes without it, at the start of the main loop.
 *
 * @since 1.0.0
 */
function htax_integrate_description_display() {
    add_filter( 'render_block_core/term-description', 'htax_filter_term_description_block' );

    // Suppress native WordPress description when HT's block handles it, preventing
    // duplication. Runs at priority 5 so TC's see-also (priority 10) and suggest-form
    // (priority 20) hooks on get_the_archive_description bail via the global flag.
    add_filter( 'get_the_archive_description', 'htax_suppress_native_archive_description', 5 );

    add_action( 'archive_description', 'htax_print_archive_description', 5 );

    // Block themes render their template, loop included, before the page starts: printing
    // there would put the description above the document. They use the block filter above.
    if ( ! wp_is_block_theme() ) {
        add_action( 'loop_start', function ( $query ) {
            if ( $query->is_main_query() && ( is_tag() || is_category() || is_tax() ) ) {
                htax_print_archive_description();
            }
        }, 5 );
    }
}

/**
 * Print the archive description block (htax_get_archive_description_html()).
 *
 * @since 1.0.0
 */
function htax_print_archive_description(): void {
    echo wp_kses( htax_get_archive_description_html(), htax_allowed_description_block_html() );
}

/**
 * Allowed HTML for the printed description block: the description's tags, the appended
 * HTML's tags and the block's own div.
 *
 * @since 1.0.0
 * @return array
 */
function htax_allowed_description_block_html(): array {
    $allowed = wp_kses_allowed_html( 'post' );
    foreach ( array( htax_get_allowed_description_html(), htax_allowed_form_html(), array( 'div' => array( 'class' => true ) ) ) as $more ) {
        foreach ( $more as $tag => $attributes ) {
            $allowed[ $tag ] = array_merge( (array) ( $allowed[ $tag ] ?? array() ), (array) $attributes );
        }
    }
    return $allowed;
}

/**
 * Return empty string for get_the_archive_description when HT's own block handles it.
 *
 * Sets $htax_handling_archive_description so TC's hooks on this same filter can bail.
 *
 * @since 1.0.0
 * @param string $description Archive description.
 * @return string
 */
function htax_suppress_native_archive_description( string $description ): string {
    global $htax_handling_archive_description;
    if ( ! htax_handles_archive_description() ) {
        return $description;
    }
    // HT takes over description display for this taxonomy. When the per-term checkbox
    // is on, set the flag so TC's get_the_archive_description hooks bail (TC uses
    // htax_archive_description_append inside HT's block instead). Either way, strip
    // the raw description text from the native area — HT's block or nothing shows it.
    if ( '1' === get_term_meta( get_queried_object_id(), '_htax_show_description', true ) ) {
        $htax_handling_archive_description = true;
    }
    return '';
}

/**
 * Put HyperTaxonomy's description block in place of a block theme's Term Description block,
 * on archives where it handles the description (empty when the term doesn't show one).
 *
 * @since 1.0.0
 * @param string $block_content Rendered block content.
 * @return string
 */
function htax_filter_term_description_block( $block_content ) {
    if ( ! is_tag() && ! is_category() && ! is_tax() ) {
        return $block_content;
    }
    return htax_handles_archive_description() ? htax_get_archive_description_html() : $block_content;
}



// ==============================================================================
// TERM LINKS — SEE ALSO
// ==============================================================================

