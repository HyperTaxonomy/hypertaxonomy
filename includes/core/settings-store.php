<?php
/**
 * HyperTaxonomy settings: the defaults, and the one way to read the htax_settings option.
 *
 * Every default lives here. Reads go through htax_get_settings() or htax_get_setting(), which
 * fill in the default for anything never saved, so no reader keeps a fallback of its own.
 *
 * @package HyperTaxonomy
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Default relevance weights for one kind of taxonomy.
 *
 * Each relationship kind has three weights: an explicitly selected term ('explicit', also baked
 * into the search index as the relationship's strength), a match on the term's name ('text')
 * and a match on its description ('description'). Hierarchical taxonomies also weight their
 * hierarchy. Tags use the flat weights and categories the hierarchical ones; other taxonomies
 * start from the same weights, with the text and description weights set on the Search tab's
 * custom taxonomy subtabs.
 *
 * @since 1.0.0
 * @param bool $hierarchical Whether the taxonomy is hierarchical.
 * @return array{use_description: bool, direct: array, container: array, redirect: array, hierarchy?: array}
 */
function htax_get_relevance_weight_defaults( bool $hierarchical ): array {
    if ( $hierarchical ) {
        return array(
            'use_description' => false,
            'direct'          => array(
                'explicit'    => 1.0,
                'text'        => 0.5,
                'description' => 0.35,
            ),
            'hierarchy'       => array(
                'explicit'    => 0.7,
                'text'        => 0.4,
                'description' => 0.3,
            ),
            'container'       => array(
                'explicit'    => 0.6,
                'text'        => 0.35,
                'description' => 0.25,
            ),
            'redirect'        => array(
                'explicit'    => 0.5,
                'text'        => 0.3,
                'description' => 0.2,
            ),
        );
    }
    return array(
        'use_description' => false,
        'direct'          => array(
            'explicit'    => 1.0,
            'text'        => 0.6,
            'description' => 0.4,
        ),
        'container'       => array(
            'explicit'    => 0.75,
            'text'        => 0.5,
            'description' => 0.35,
        ),
        'redirect'        => array(
            'explicit'    => 0.6,
            'text'        => 0.35,
            'description' => 0.25,
        ),
    );
}

/**
 * Default icon settings, for every taxonomy.
 *
 * @since 1.0.0
 * @return array{enabled: bool, display: string, width: int, height: int, medium_pct: int, small_pct: int, border_radius: array}
 */
function htax_get_default_icon_settings(): array {
    return array(
        'enabled'       => true,
        'display'       => 'when_available',
        'width'         => 96,
        'height'        => 96,
        'medium_pct'    => 50,
        'small_pct'     => 25,
        'border_radius' => array(
            'style'        => 'rounded',
            'top_left'     => 20,
            'top_right'    => 20,
            'bottom_left'  => 20,
            'bottom_right' => 20,
        ),
    );
}

/**
 * The default value of every setting.
 *
 * @since 1.0.0
 * @return array
 */
function htax_get_default_settings(): array {
    $all_features = array(
        'redirects'          => true,
        'term_relationships' => true,
        'group_assignment'   => true,
        'icons'              => true,
        'visibility'         => true,
        'search_enhancement' => true,
        'customize_archives' => true,
        'share_locations'    => false,
    );

    // The custom taxonomy subtabs hold the text and description weights for taxonomies other
    // than tags and categories, one set for flat and one for hierarchical taxonomies.
    $custom_text = array();
    foreach ( array(
        'flat'         => false,
        'hierarchical' => true,
    ) as $kind => $hierarchical ) {
        $weights              = htax_get_relevance_weight_defaults( $hierarchical );
        $custom_text[ $kind ] = array(
            'use_description' => $weights['use_description'],
            'description'     => array(),
        );
        unset( $weights['use_description'] );
        foreach ( $weights as $relationship => $values ) {
            $custom_text[ $kind ][ $relationship ]                = $values['text'];
            $custom_text[ $kind ]['description'][ $relationship ] = $values['description'];
        }
    }

    return array(
        // General.
        'enabled_taxonomies'             => array(
            'post_tag' => true,
            'category' => true,
        ),
        'taxonomy_features'              => array(
            'post_tag'          => $all_features,
            'category'          => $all_features,
            HTAX_GROUP_TAXONOMY => array(
                'redirects'          => false,
                'term_relationships' => false,
                'group_assignment'   => false,
                'icons'              => true,
                'visibility'         => false,
                'search_enhancement' => false,
                'customize_archives' => false,
                'share_locations'    => false,
            ),
        ),

        // Display. An empty template means the translated default (see
        // htax_get_contributing_terms_template()).
        'show_contributing_terms'        => true,
        'contributing_terms_template'    => '',
        'hidden_terms_visibility'        => 'post_editors',
        'show_archive_description'       => true,
        'show_sticky_posts'              => true,
        'disable_sticky_styles'          => false,
        'max_sticky_posts'               => 10,
        'expand_secondary_queries'       => false,

        // Icons, per taxonomy; htax_get_icon_settings() fills in the defaults.
        'icon_settings'                  => array(),

        // Search.
        'indexed_post_types'             => array( 'post', 'page' ),
        'always_enhance_search'          => false,
        'enhanced_search_orderby'        => HTAX_DEFAULT_ORDERBY,
        'always_load_search_assets'      => false,
        'default_match_mode'             => 'any',
        'search_expand_types'            => HTAX_RELATIONSHIP_EXPANSIONS,
        'rate_limit'                     => 30,
        'strength_model'                 => HTAX_DEFAULT_STRENGTH_MODEL,
        'relevance_multipliers'          => array(
            'title'                  => 1.0,
            'content'                => 0.8,
            'excerpt'                => 0.7,
            // Per taxonomy; htax_get_relevance_weights() fills in the defaults.
            'taxonomies'             => array(),
            'custom_taxonomies_text' => $custom_text,
        ),

        // Performance. 0 = never expires; cleared when the data changes.
        'cache_settings'                 => array(
            'search_cache_duration'       => 30 * MINUTE_IN_SECONDS,
            'autocomplete_cache_duration' => 5 * MINUTE_IN_SECONDS,
            'relationship_cache_duration' => 0,
            'sticky_cache_duration'       => 0,
            'shortcode_cache_duration'    => HOUR_IN_SECONDS,
        ),
        'max_depth'                      => -1,

        // Shortcodes.
        'disable_shortcode_styles'       => false,

        // Editing.
        'preload_editor_terms'           => true,
        'prevent_tag_creation'           => false,
        'content_tag_suggestions'        => true,
        'tag_suggestion_ignore_words'    => '',
        'edit_lock_enabled'              => true,

        // Advanced.
        'delete_on_uninstall'            => false,
        'menu_below_posts'               => false,
        'advertise_ht_presence'          => true,
        'rest_include_relationship_data' => true,
        'rest_peer_sync_enabled'         => true,
        'rest_expose_term_meta'          => false,
    );
}

/**
 * Fill in the defaults for anything a settings value doesn't have.
 *
 * Top-level settings missing from $saved get their default. Within taxonomy_features,
 * cache_settings and relevance_multipliers, missing keys are filled at every level, so a
 * feature or weight added in a later version has its default on sites that saved before.
 * Other arrays, such as enabled_taxonomies or the list of indexed post types, are kept as saved.
 *
 * @since 1.0.0
 * @param mixed $saved An htax_settings value.
 * @return array
 */
function htax_merge_settings_defaults( $saved ): array {
    $saved    = is_array( $saved ) ? $saved : array();
    $defaults = htax_get_default_settings();

    foreach ( $defaults as $key => $default ) {
        if ( ! array_key_exists( $key, $saved ) ) {
            $saved[ $key ] = $default;
        } elseif ( in_array( $key, array( 'taxonomy_features', 'cache_settings', 'relevance_multipliers' ), true ) && is_array( $saved[ $key ] ) ) {
            $saved[ $key ] = htax_fill_array_defaults( $saved[ $key ], $default );
        }
    }
    return $saved;
}

/**
 * Add to an array every key it lacks from a defaults array, at every level.
 *
 * @since 1.0.0
 * @param array $values   Values.
 * @param array $defaults Defaults.
 * @return array
 */
function htax_fill_array_defaults( array $values, array $defaults ): array {
    foreach ( $defaults as $key => $default ) {
        if ( ! array_key_exists( $key, $values ) ) {
            $values[ $key ] = $default;
        } elseif ( is_array( $default ) && is_array( $values[ $key ] ) ) {
            $values[ $key ] = htax_fill_array_defaults( $values[ $key ], $default );
        }
    }
    return $values;
}

/**
 * All settings, with the defaults filled in.
 *
 * Cached for the request; cleared when the option is saved (htax_clear_settings_request_caches()).
 *
 * @since 1.0.0
 * @return array
 */
function htax_get_settings(): array {
    $cache = &htax_request_cache( 'settings' );
    if ( ! isset( $cache['merged'] ) ) {
        $cache['merged'] = htax_merge_settings_defaults( get_option( 'htax_settings', array() ) );
    }
    return $cache['merged'];
}

/**
 * One setting, or its default when it was never saved.
 *
 * @since 1.0.0
 * @param string $key Settings key.
 * @return mixed Null only for a key that isn't a setting.
 */
function htax_get_setting( string $key ) {
    return htax_get_settings()[ $key ] ?? null;
}

/**
 * Clear the per-request copies of values read from htax_settings.
 *
 * Runs first when the option is added or updated, so handlers later in a settings-save
 * request (index sync, reindex queuing) read the new settings.
 *
 * @since 1.0.0
 */
function htax_clear_settings_request_caches(): void {
    htax_clear_request_cache( 'settings' );
    htax_delete_transient( 'htax_hidden_terms' ); // Depends on where Visibility is on.
}
add_action( 'add_option_htax_settings', 'htax_clear_settings_request_caches', 0, 0 );
add_action( 'update_option_htax_settings', 'htax_clear_settings_request_caches', 0, 0 );

/**
 * The text added to an archive's title to list the terms that contribute to it.
 *
 * @since 1.0.0
 * @return string Template with one %s for the comma-separated term names.
 */
function htax_get_contributing_terms_template(): string {
    $template = (string) htax_get_setting( 'contributing_terms_template' );
    return '' !== $template ? $template : htax_get_default_contributing_terms_template();
}

/**
 * The default text added to an archive's title to list the terms that contribute to it.
 *
 * Kept out of the stored settings so it follows the site's language.
 *
 * @since 1.0.0
 * @return string Template with one %s for the comma-separated term names.
 */
function htax_get_default_contributing_terms_template(): string {
    /* translators: %s: comma-separated list of term names */
    return __( ' (including: %s)', 'hypertaxonomy' );
}

/**
 * A taxonomy's icon settings, with the defaults for anything never saved.
 *
 * @since 1.0.0
 * @param string $taxonomy Taxonomy slug.
 * @return array{enabled: bool, display: string, width: int, height: int, medium_pct: int, small_pct: int, border_radius: array}
 */
function htax_get_icon_settings( string $taxonomy ): array {
    $saved    = htax_get_setting( 'icon_settings' )[ $taxonomy ] ?? array();
    $settings = htax_fill_array_defaults( is_array( $saved ) ? $saved : array(), htax_get_default_icon_settings() );

    $settings['enabled']    = ! empty( $settings['enabled'] );
    $settings['width']      = (int) $settings['width'];
    $settings['height']     = (int) $settings['height'];
    $settings['medium_pct'] = (int) $settings['medium_pct'];
    $settings['small_pct']  = (int) $settings['small_pct'];
    return $settings;
}

/**
 * A taxonomy's relevance weights, with the defaults for anything never saved.
 *
 * Tags and categories start from htax_get_relevance_weight_defaults(); other taxonomies also
 * take their text and description weights from the Search tab's custom taxonomy subtab for
 * their kind. A taxonomy's own saved weights override both.
 *
 * @since 1.0.0
 * @param string     $taxonomy Taxonomy slug.
 * @param array|null $settings Optional. An htax_settings value to read instead of the saved one,
 *                             to compare weights between old and new settings.
 * @return array{use_description: bool, direct: array, container: array, redirect: array, hierarchy?: array}
 *               Each relationship kind has 'explicit', 'text' and 'description' weights.
 */
function htax_get_relevance_weights( string $taxonomy, ?array $settings = null ): array {
    $settings     = null === $settings ? htax_get_settings() : htax_merge_settings_defaults( $settings );
    $multipliers  = $settings['relevance_multipliers'];
    $hierarchical = is_taxonomy_hierarchical( $taxonomy );
    $weights      = htax_get_relevance_weight_defaults( $hierarchical );

    if ( ! in_array( $taxonomy, array( 'post_tag', 'category' ), true ) ) {
        $template                   = $multipliers['custom_taxonomies_text'][ $hierarchical ? 'hierarchical' : 'flat' ];
        $weights['use_description'] = ! empty( $template['use_description'] );
        foreach ( array_keys( $weights ) as $relationship ) {
            if ( 'use_description' === $relationship ) {
                continue;
            }
            $weights[ $relationship ]['text']        = (float) $template[ $relationship ];
            $weights[ $relationship ]['description'] = (float) $template['description'][ $relationship ];
        }
    }

    $saved = $multipliers['taxonomies'][ $taxonomy ] ?? array();
    return array_replace_recursive( $weights, is_array( $saved ) ? $saved : array() );
}

/**
 * The taxonomies HyperTaxonomy is enabled for in the settings, Term Groups included.
 *
 * Reads only the settings, so the result doesn't depend on which taxonomies are registered yet.
 *
 * @since 1.0.0
 * @param array|null $settings Optional. An htax_settings value to read instead of the saved one.
 * @return string[] Taxonomy slugs.
 */
function htax_get_configured_taxonomies( ?array $settings = null ): array {
    if ( null === $settings ) {
        $cache = &htax_request_cache( 'settings' );
        if ( ! isset( $cache['configured'] ) ) {
            $cache['configured'] = htax_get_configured_taxonomies( htax_get_settings() );
        }
        return $cache['configured'];
    }

    $settings   = htax_merge_settings_defaults( $settings );
    $taxonomies = array_map( 'strval', array_keys( array_filter( (array) $settings['enabled_taxonomies'] ) ) );
    $taxonomies = array_values( array_diff( $taxonomies, array( HTAX_GROUP_TAXONOMY ) ) );

    $taxonomies[] = HTAX_GROUP_TAXONOMY; // Always enabled.
    return $taxonomies;
}

/**
 * Check whether HyperTaxonomy is enabled for a taxonomy.
 *
 * A taxonomy that isn't registered (its plugin is inactive, or it registers later) counts as
 * not enabled: its stored data is kept, and its features apply once it's registered.
 *
 * @since 1.0.0
 * @param string $taxonomy Taxonomy slug.
 * @return bool
 */
function htax_is_taxonomy_enabled( $taxonomy ) {
    return in_array( $taxonomy, htax_get_configured_taxonomies(), true )
        && ( HTAX_GROUP_TAXONOMY === $taxonomy || taxonomy_exists( $taxonomy ) );
}

/**
 * Get the registered taxonomies HyperTaxonomy is enabled for, Term Groups last.
 *
 * @since 1.0.0
 * @return string[] Taxonomy slugs.
 */
function htax_get_enabled_taxonomies() {
    return array_values( array_filter( htax_get_configured_taxonomies(), 'htax_is_taxonomy_enabled' ) );
}

/**
 * A taxonomy's feature flags, as saved, with the defaults for anything never saved.
 *
 * Doesn't check whether HyperTaxonomy is enabled for the taxonomy; to check whether a feature
 * is in effect, use htax_taxonomy_has_feature().
 *
 * @since 1.0.0
 * @param string     $taxonomy Taxonomy slug.
 * @param array|null $settings Optional. An htax_settings value to read instead of the saved one.
 * @return array<string, bool> Feature flags by feature key.
 */
function htax_get_taxonomy_features( $taxonomy, ?array $settings = null ): array {
    $settings = null === $settings ? htax_get_settings() : htax_merge_settings_defaults( $settings );
    $features = $settings['taxonomy_features'][ $taxonomy ] ?? array();
    return is_array( $features ) ? $features : array();
}

/**
 * Check whether a feature is in effect for a taxonomy: HyperTaxonomy is enabled for it and the
 * feature is on.
 *
 * @since 1.0.0
 * @param string $taxonomy Taxonomy slug.
 * @param string $feature  Feature key.
 * @return bool
 */
function htax_taxonomy_has_feature( $taxonomy, $feature ) {
    return htax_is_taxonomy_enabled( $taxonomy ) && ! empty( htax_get_taxonomy_features( $taxonomy )[ $feature ] );
}

/**
 * Get the taxonomies where a feature is in effect according to the settings: HyperTaxonomy is
 * enabled for them and the feature is on.
 *
 * Unlike htax_taxonomy_has_feature(), it doesn't require the taxonomies to be registered, so
 * the result can be used for data cached between requests.
 *
 * @since 1.0.0
 * @param string     $feature  Feature key.
 * @param array|null $settings Optional. An htax_settings value to read instead of the saved one.
 * @return string[] Taxonomy slugs.
 */
function htax_get_taxonomies_with_feature( string $feature, ?array $settings = null ): array {
    return array_values( array_filter(
        htax_get_configured_taxonomies( $settings ),
        static fn( $taxonomy ) => ! empty( htax_get_taxonomy_features( $taxonomy, $settings )[ $feature ] )
    ) );
}
