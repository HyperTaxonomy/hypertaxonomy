<?php
/**
 * Activation, Deactivation, and Installation Functions
 *
 * @package HyperTaxonomy
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Activation handler with multisite support.
 *
 * @since 1.0.0
 * @param bool $network_wide Whether the plugin is being activated network-wide.
 */
function htax_activate( $network_wide = false ) {
    if ( is_multisite() && $network_wide ) {
        // Network activation.
        htax_activate_network();
    } else {
        // Single site activation.
        htax_activate_single_site();
    }
}

/**
 * Network activation.
 *
 * @since 1.0.0
 */
function htax_activate_network() {
    foreach ( htax_get_network_site_ids() as $site_id ) {
        switch_to_blog( $site_id );
        htax_activate_single_site();
        restore_current_blog();
    }
}

/**
 * IDs of every site in the current network.
 *
 * By default get_sites() returns only 100 sites; 'number' => 0 lifts the limit.
 *
 * @since 1.0.0
 * @return int[]
 */
function htax_get_network_site_ids(): array {
    return array_map( 'intval', get_sites( array(
        'number'     => 0,
        'fields'     => 'ids',
        'network_id' => get_current_network_id(),
    ) ) );
}

/**
 * Single site activation.
 *
 * @since 1.0.0
 */
function htax_activate_single_site() {
    // Defaults come from htax_get_default_settings(), not the stored option. Creating it
    // empty makes the first save an update, which the update_option_htax_settings handlers see.
    add_option( 'htax_settings', array() );

    // Record the version and create the custom tables.
    HyperTaxonomy_Activator::activate();

    // Set up capabilities.
    if ( class_exists( 'HyperTaxonomy_Capabilities' ) ) {
        HyperTaxonomy_Capabilities::add_capabilities();
    }

    // Repair state that may have drifted while the plugin was inactive.
    htax_repair_visibility_cascade();
    htax_repair_orphaned_term_relationships();
    htax_repair_orphaned_sticky_meta();
    htax_repair_hierarchy_conflicts();
    htax_repair_group_counts();

    // Schedule search index build after repairs are complete.
    HyperTaxonomy_Activator::schedule_index_rebuild();

    // Register taxonomies before flushing rewrite rules to ensure group archives work.
    htax_register_group_taxonomy();

    // Flush rewrite rules.
    flush_rewrite_rules();
}

/**
 * Handle new site creation in multisite.
 *
 * @since 1.0.0
 * @param WP_Site $new_site Newly created site object.
 */
function htax_new_site_created( $new_site ) {
    if ( is_plugin_active_for_network( HTAX_PLUGIN_BASENAME ) ) {
        switch_to_blog( $new_site->blog_id );
        htax_activate_single_site();
        restore_current_blog();
    }
}

/**
 * Deactivation handler with multisite support.
 *
 * @since 1.0.0
 * @param bool $network_wide Whether the plugin is being deactivated network-wide.
 */
function htax_deactivate( $network_wide = false ) {
    if ( is_multisite() && $network_wide ) {
        // Network deactivation.
        htax_deactivate_network();
    } else {
        // Single site deactivation.
        htax_deactivate_single_site();
    }
}

/**
 * Network deactivation.
 *
 * @since 1.0.0
 */
function htax_deactivate_network() {
    foreach ( htax_get_network_site_ids() as $site_id ) {
        switch_to_blog( $site_id );
        htax_deactivate_single_site();
        restore_current_blog();
    }
}

/**
 * Single site deactivation.
 *
 * @since 1.0.0
 */
function htax_deactivate_single_site() {
    // Clear transients.
    htax_clear_all_caches();

    // Remove capabilities.
    if ( class_exists( 'HyperTaxonomy_Capabilities' ) ) {
        HyperTaxonomy_Capabilities::remove_capabilities();
    }

    // Unschedule pending background work, so it doesn't fire while the plugin is inactive.
    // Activation schedules a fresh index rebuild.
    wp_unschedule_hook( 'htax_rebuild_indexes' );
    wp_unschedule_hook( 'htax_process_reindex_batch' );
    wp_unschedule_hook( 'htax_async_rebuild_term_caches' );

    // Remove the group taxonomy's archive rewrite rules. Not flush_rewrite_rules(): the plugin's rules are still registered during this request, so flush_rewrite_rules() would rebuild them; dropping the stored rules makes WordPress rebuild them without this plugin on the next request.
    delete_option( 'rewrite_rules' );
}
