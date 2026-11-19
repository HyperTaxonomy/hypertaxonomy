<?php
/**
 * Relationship Types Admin Page
 *
 * Admin UI for viewing built-in relationship types and managing user-defined types.
 * Registered as the "Term Relationship Types" submenu under the Terms top-level menu.
 *
 * @package HyperTaxonomy
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ============================================================================
// AJAX HANDLERS
// ============================================================================

/**
 * Count existing relationship rows that would become ineligible if taxonomy
 * constraints on a type definition are narrowed.
 *
 * Expects POST: htax_rt_slug, htax_rt_source_taxonomies[], htax_rt_target_taxonomies[], nonce.
 * Returns JSON: { count: N }
 *
 * @since 1.0.0
 */
function htax_ajax_count_ineligible_custom_relationships(): void {
    check_ajax_referer( 'htax_relationship_type_save', 'nonce' );

    if ( ! current_user_can( 'manage_hypertaxonomy_settings' ) ) {
        wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'hypertaxonomy' ) ), 403 );
    }

    global $wpdb;

    $slug = isset( $_POST['htax_rt_slug'] ) ? sanitize_key( wp_unslash( $_POST['htax_rt_slug'] ) ) : '';
    if ( ! $slug ) {
        wp_send_json_success( array( 'count' => 0 ) );
    }

    $new_source = isset( $_POST['htax_rt_source_taxonomies'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['htax_rt_source_taxonomies'] ) ) : array();
    $new_target = isset( $_POST['htax_rt_target_taxonomies'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['htax_rt_target_taxonomies'] ) ) : array();
    $core_type  = isset( $_POST['htax_rt_core_type'] ) ? sanitize_key( wp_unslash( $_POST['htax_rt_core_type'] ) ) : '';

    $table                                = $wpdb->prefix . 'htax_term_relationships';
    list( $invalid_sql, $invalid_values ) = htax_relationship_type_invalid_rows_sql( $new_source, $new_target, $core_type );

    $count = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM `{$table}` WHERE relationship_type = %s AND {$invalid_sql}",
        array_merge( array( $slug ), $invalid_values )
    ) );

    $message = $count > 0
        ? sprintf(
            /* translators: %d: number of relationship rows that will be deleted */
            _n(
                '%d existing relationship row uses this type but does not match the new taxonomy constraints. It will be deleted. Proceed?',
                '%d existing relationship rows use this type but do not match the new taxonomy constraints. They will be deleted. Proceed?',
                $count,
                'hypertaxonomy'
            ),
            $count
        )
        : '';

    wp_send_json_success(
        array(
            'count'   => $count,
            'message' => $message,
        )
    );
}

// ============================================================================
// FORM HANDLERS
// ============================================================================

/**
 * Handle save/delete form submissions for custom relationship types.
 *
 * Hooked to admin_post_htax_save_relationship_type and
 * admin_post_htax_remove_relationship_type.
 *
 * @since 1.0.0
 */
function htax_handle_save_relationship_type(): void {
    check_admin_referer( 'htax_relationship_type_save' );

    if ( ! current_user_can( 'manage_hypertaxonomy_settings' ) ) {
        wp_die( esc_html__( 'You do not have permission to manage relationship types.', 'hypertaxonomy' ) );
    }

    $slug          = isset( $_POST['htax_rt_slug'] ) ? sanitize_key( wp_unslash( $_POST['htax_rt_slug'] ) ) : '';
    $label         = isset( $_POST['htax_rt_label'] ) ? sanitize_text_field( wp_unslash( $_POST['htax_rt_label'] ) ) : '';
    $inverse_label = isset( $_POST['htax_rt_inverse_label'] ) ? sanitize_text_field( wp_unslash( $_POST['htax_rt_inverse_label'] ) ) : '';
    $description   = isset( $_POST['htax_rt_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['htax_rt_description'] ) ) : '';
    $is_new        = ! empty( $_POST['htax_rt_is_new'] );
    $core_type     = isset( $_POST['htax_rt_core_type'] ) ? sanitize_key( wp_unslash( $_POST['htax_rt_core_type'] ) ) : '';

    // Symmetric flag — only meaningful for non-inclusion-based types.
    // When set, the forward label doubles as the inverse label.
    $symmetric = ( 'includes' !== $core_type ) && ! empty( $_POST['htax_rt_symmetric'] );
    if ( $symmetric ) {
        $inverse_label = $label;
    }

    if ( empty( $slug ) || empty( $label ) || empty( $inverse_label ) ) {
        htax_add_admin_notice( __( 'Slug, label, and inverse label are required.', 'hypertaxonomy' ), 'error' );
        wp_safe_redirect( admin_url( 'admin.php?page=htax-term-relationships' ) );
        exit;
    }

    // Inclusion-based path: single shared taxonomy field → both source and target.
    if ( 'includes' === $core_type ) {
        $taxonomy          = isset( $_POST['htax_rt_taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['htax_rt_taxonomy'] ) ) : '';
        $source_taxonomies = $taxonomy ? array( $taxonomy ) : array();
        $target_taxonomies = $source_taxonomies;
    } else {
        $source_taxonomies = isset( $_POST['htax_rt_source_taxonomies'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['htax_rt_source_taxonomies'] ) ) : array();
        $target_taxonomies = isset( $_POST['htax_rt_target_taxonomies'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['htax_rt_target_taxonomies'] ) ) : array();
    }

    $args = array(
        'label'             => $label,
        'inverse_label'     => $inverse_label,
        'description'       => $description,
        'core_type'         => $core_type ?: null,
        'symmetric'         => $symmetric,
        'show_in_ui'        => ! empty( $_POST['htax_rt_show_in_ui'] ),
        'is_private'        => ! empty( $_POST['htax_rt_is_private'] ),
        'source_taxonomies' => $source_taxonomies,
        'target_taxonomies' => $target_taxonomies,
    );

    $result = htax_set_custom_relationship_type( $slug, $args, $is_new );

    if ( is_wp_error( $result ) ) {
        htax_add_admin_notice( $result->get_error_message(), 'error' );
    } else {
        htax_remove_invalid_term_relationships( $slug );
        htax_add_admin_notice( __( 'Relationship type saved.', 'hypertaxonomy' ), 'success' );
    }

    wp_safe_redirect( admin_url( 'admin.php?page=htax-term-relationships' ) );
    exit;
}
add_action( 'admin_post_htax_save_relationship_type', 'htax_handle_save_relationship_type' );

/**
 * Handle delete form submission for a custom relationship type.
 *
 * @since 1.0.0
 */
function htax_handle_remove_relationship_type(): void {
    check_admin_referer( 'htax_remove_relationship_type' );

    if ( ! current_user_can( 'manage_hypertaxonomy_settings' ) ) {
        wp_die( esc_html__( 'You do not have permission to manage relationship types.', 'hypertaxonomy' ) );
    }

    $slug = isset( $_GET['slug'] ) ? sanitize_key( wp_unslash( $_GET['slug'] ) ) : '';

    if ( ! $slug ) {
        wp_safe_redirect( admin_url( 'admin.php?page=htax-term-relationships' ) );
        exit;
    }

    $deleted = htax_remove_custom_relationship_type( $slug );

    if ( $deleted ) {
        htax_add_admin_notice( __( 'Relationship type deleted.', 'hypertaxonomy' ), 'success' );
    } else {
        htax_add_admin_notice( __( 'Could not delete that relationship type.', 'hypertaxonomy' ), 'error' );
    }

    wp_safe_redirect( admin_url( 'admin.php?page=htax-term-relationships' ) );
    exit;
}
add_action( 'admin_post_htax_remove_relationship_type', 'htax_handle_remove_relationship_type' );

/**
 * Handle "Make local" form submission for a remote relationship type.
 *
 * Clears source_site, transferring ownership to this site. Irreversible.
 *
 * @since 1.0.0
 */
function htax_handle_make_relationship_type_local(): void {
    check_admin_referer( 'htax_make_relationship_type_local' );

    if ( ! current_user_can( 'manage_hypertaxonomy_settings' ) ) {
        wp_die( esc_html__( 'You do not have permission to manage relationship types.', 'hypertaxonomy' ) );
    }

    $slug = isset( $_GET['slug'] ) ? sanitize_key( wp_unslash( $_GET['slug'] ) ) : '';

    if ( $slug && htax_make_relationship_type_local( $slug ) ) {
        htax_add_admin_notice( __( 'Relationship type is now locally owned. You can edit it from the local types list.', 'hypertaxonomy' ), 'success' );
    } else {
        htax_add_admin_notice( __( 'Could not make that relationship type local.', 'hypertaxonomy' ), 'error' );
    }

    wp_safe_redirect( admin_url( 'admin.php?page=htax-term-relationships' ) );
    exit;
}
add_action( 'admin_post_htax_make_relationship_type_local', 'htax_handle_make_relationship_type_local' );

/**
 * AJAX: save a custom relationship type (from the floating edit pane).
 *
 * @since 1.0.0
 */
function htax_ajax_save_relationship_type_pane(): void {
    check_ajax_referer( 'htax_relationship_type_save', 'nonce' );

    if ( ! current_user_can( 'manage_hypertaxonomy_settings' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'hypertaxonomy' ) ), 403 );
    }

    $slug          = isset( $_POST['htax_rt_slug'] ) ? sanitize_key( wp_unslash( $_POST['htax_rt_slug'] ) ) : '';
    $label         = isset( $_POST['htax_rt_label'] ) ? sanitize_text_field( wp_unslash( $_POST['htax_rt_label'] ) ) : '';
    $inverse_label = isset( $_POST['htax_rt_inverse_label'] ) ? sanitize_text_field( wp_unslash( $_POST['htax_rt_inverse_label'] ) ) : '';
    $description   = isset( $_POST['htax_rt_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['htax_rt_description'] ) ) : '';
    $core_type     = isset( $_POST['htax_rt_core_type'] ) ? sanitize_key( wp_unslash( $_POST['htax_rt_core_type'] ) ) : '';

    $symmetric = ( 'includes' !== $core_type ) && ! empty( $_POST['htax_rt_symmetric'] );
    if ( $symmetric ) {
        $inverse_label = $label;
    }

    if ( empty( $slug ) || empty( $label ) || ( empty( $inverse_label ) && ! $symmetric ) ) {
        wp_send_json_error( array( 'message' => __( 'Slug, label, and inverse label are required.', 'hypertaxonomy' ) ) );
    }

    if ( 'includes' === $core_type ) {
        $taxonomy          = isset( $_POST['htax_rt_taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['htax_rt_taxonomy'] ) ) : '';
        $source_taxonomies = $taxonomy ? array( $taxonomy ) : array();
        $target_taxonomies = $source_taxonomies;
    } else {
        $source_taxonomies = isset( $_POST['htax_rt_source_taxonomies'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['htax_rt_source_taxonomies'] ) ) : array();
        $target_taxonomies = isset( $_POST['htax_rt_target_taxonomies'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['htax_rt_target_taxonomies'] ) ) : array();
    }

    $result = htax_set_custom_relationship_type( $slug, array(
        'label'             => $label,
        'inverse_label'     => $inverse_label,
        'description'       => $description,
        'core_type'         => $core_type ?: null,
        'symmetric'         => $symmetric,
        'show_in_ui'        => ! empty( $_POST['htax_rt_show_in_ui'] ),
        'is_private'        => ! empty( $_POST['htax_rt_is_private'] ),
        'source_taxonomies' => $source_taxonomies,
        'target_taxonomies' => $target_taxonomies,
    ), ! empty( $_POST['htax_rt_is_new'] ) );

    if ( is_wp_error( $result ) ) {
        wp_send_json_error( array( 'message' => $result->get_error_message() ) );
    }

    htax_remove_invalid_term_relationships( $slug );
    wp_send_json_success();
}
add_action( 'wp_ajax_htax_save_relationship_type_pane', 'htax_ajax_save_relationship_type_pane' );

/**
 * AJAX: delete a custom relationship type (inline, without page reload).
 *
 * @since 1.0.0
 */
function htax_ajax_remove_relationship_type(): void {
    check_ajax_referer( 'htax_remove_relationship_type', 'nonce' );

    if ( ! current_user_can( 'manage_hypertaxonomy_settings' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'hypertaxonomy' ) ), 403 );
    }

    $slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';

    if ( ! $slug || ! htax_remove_custom_relationship_type( $slug ) ) {
        wp_send_json_error( array( 'message' => __( 'Could not delete that relationship type.', 'hypertaxonomy' ) ) );
    }

    wp_send_json_success();
}
add_action( 'wp_ajax_htax_remove_relationship_type_ajax', 'htax_ajax_remove_relationship_type' );

/**
 * AJAX: re-sync a remote relationship type from its source site.
 *
 * Fires the htax_sync_remote_relationship_types filter so TermConnect (or any
 * other plugin) can perform the actual fetch-and-update without a hard dependency
 * from HyperTaxonomy onto TermConnect.
 *
 * @since 1.0.0
 */
function htax_ajax_sync_remote_relationship_type(): void {
    check_ajax_referer( 'htax_sync_remote_rt', 'nonce' );

    if ( ! current_user_can( 'manage_hypertaxonomy_settings' ) ) {
        wp_send_json_error( array( 'message' => __( 'Permission denied.', 'hypertaxonomy' ) ), 403 );
    }

    $source_site = isset( $_POST['source_site'] ) ? esc_url_raw( wp_unslash( $_POST['source_site'] ) ) : '';

    if ( ! $source_site ) {
        wp_send_json_error( array( 'message' => __( 'No source site specified.', 'hypertaxonomy' ) ) );
    }

    $result = apply_filters( 'htax_sync_remote_relationship_types', array(
        'success' => false,
        'message' => __( 'No sync handler active — TermConnect may not be installed.', 'hypertaxonomy' ),
    ), $source_site );

    if ( ! empty( $result['success'] ) ) {
        wp_send_json_success( $result );
    } else {
        wp_send_json_error( $result );
    }
}
add_action( 'wp_ajax_htax_sync_remote_relationship_type', 'htax_ajax_sync_remote_relationship_type' );

// ============================================================================
// PAGE RENDERER
// ============================================================================

/**
 * Render the Term Relationships admin page.
 *
 * Replaces the stub in admin-menu.php once this file is loaded.
 *
 * @since 1.0.0
 */
function htax_render_term_relationships_page(): void {
    if ( ! current_user_can( 'manage_hypertaxonomy_settings' ) ) {
        wp_die( esc_html__( 'You do not have permission to access this page.', 'hypertaxonomy' ) );
    }

    $all_types    = htax_get_registered_relationship_types();
    $core_types   = array_filter( $all_types, fn( $t ) => ! empty( $t['is_core'] ) );
    $custom_types = array_filter( $all_types, fn( $t ) => empty( $t['is_core'] ) );
    $remote_types = array_filter( $custom_types, fn( $t ) => ! empty( $t['source_site'] ) );
    $local_types  = array_filter( $custom_types, fn( $t ) => empty( $t['source_site'] ) );

    // Build slug => label map for taxonomy options, excluding the internal Term Groups taxonomy.
    $taxonomy_options = array();
    foreach ( htax_get_enabled_taxonomies() as $tax_slug ) {
        if ( HTAX_GROUP_TAXONOMY === $tax_slug ) {
            continue;
        }
        $tax_obj                       = get_taxonomy( $tax_slug );
        $taxonomy_options[ $tax_slug ] = $tax_obj ? $tax_obj->label : $tax_slug;
    }

    $local_namespace = wp_parse_url( home_url(), PHP_URL_HOST ) ?: home_url();
    ?>
    <div class="wrap">
        <h1><?php esc_html_e( 'Term Relationship Types', 'hypertaxonomy' ); ?></h1>

        <?php htax_display_queued_notices(); ?>

        <h2><?php esc_html_e( 'Built-in Relationship Types', 'hypertaxonomy' ); ?></h2>
        <p class="description"><?php esc_html_e( 'These types are provided by HyperTaxonomy and cannot be modified or deleted.', 'hypertaxonomy' ); ?></p>

        <table class="wp-list-table widefat fixed striped" style="max-width:800px">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Slug', 'hypertaxonomy' ); ?></th>
                    <th><?php esc_html_e( 'Label', 'hypertaxonomy' ); ?></th>
                    <th><?php esc_html_e( 'Inverse label', 'hypertaxonomy' ); ?></th>
                    <th><?php esc_html_e( 'User-mappable', 'hypertaxonomy' ); ?></th>
                    <th><?php esc_html_e( 'Namespace', 'hypertaxonomy' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $core_types as $slug => $type ) : ?>
                <tr>
                    <td><code><?php echo esc_html( $slug ); ?></code></td>
                    <td><?php echo esc_html( $type['label'] ); ?></td>
                    <td><?php echo esc_html( $type['inverse_label'] ?: '—' ); ?></td>
                    <td><?php echo ! empty( $type['user_mappable'] ) ? esc_html__( 'Yes', 'hypertaxonomy' ) : esc_html__( 'No', 'hypertaxonomy' ); ?></td>
                    <td><code>hypertaxonomy.org</code></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ( ! empty( $remote_types ) ) : ?>
        <hr style="margin:30px 0">

        <h2><?php esc_html_e( 'Remote Relationship Types', 'hypertaxonomy' ); ?></h2>
        <p class="description"><?php esc_html_e( 'These types were synced from peer sites via TermConnect. They are read-only while delegated. Making a type local detaches it from its source — it will no longer be updated automatically.', 'hypertaxonomy' ); ?></p>

        <table class="wp-list-table widefat fixed striped" style="max-width:900px;margin-bottom:20px">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Slug', 'hypertaxonomy' ); ?></th>
                    <th><?php esc_html_e( 'Label', 'hypertaxonomy' ); ?></th>
                    <th><?php esc_html_e( 'Inverse label', 'hypertaxonomy' ); ?></th>
                    <th><?php esc_html_e( 'Namespace', 'hypertaxonomy' ); ?></th>
                    <th><?php esc_html_e( 'Actions', 'hypertaxonomy' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php
                foreach ( $remote_types as $slug => $type ) :
                    $desc = $type['description'] ?? '';
                    ?>
                <tr>
                    <td>
                        <code<?php echo $desc ? ' title="' . esc_attr( $desc ) . '"' : ''; ?>>
                            <?php echo esc_html( $slug ); ?>
                        </code>
                    </td>
                    <td><?php echo esc_html( $type['label'] ); ?></td>
                    <td><?php echo esc_html( $type['inverse_label'] ?: '—' ); ?></td>
                    <td>
                        <a href="<?php echo esc_url( $type['source_site'] ); ?>" target="_blank" rel="noopener">
                            <?php echo esc_html( wp_parse_url( $type['source_site'], PHP_URL_HOST ) ?: $type['source_site'] ); ?>
                        </a>
                    </td>
                    <td style="white-space:nowrap">
                        <button type="button" class="button-link htax-rt-sync-btn"
                                data-source-site="<?php echo esc_attr( $type['source_site'] ); ?>">
                            <?php esc_html_e( 'Sync', 'hypertaxonomy' ); ?>
                        </button>
                        &nbsp;|&nbsp;
                        <a href="
                        <?php
                        echo esc_url( wp_nonce_url( add_query_arg( array(
                            'action' => 'htax_make_relationship_type_local',
                            'slug' => $slug,
                        ), admin_url( 'admin-post.php' ) ), 'htax_make_relationship_type_local' ) );
                        ?>
                                    "
                           onclick="return confirm('<?php echo esc_js( __( 'Make this type local? This cannot be undone. The type definition will become editable and its namespace will change to this site. It will no longer be updated from the source.', 'hypertaxonomy' ) ); ?>')">
                            <?php esc_html_e( 'Make local', 'hypertaxonomy' ); ?>
                        </a>
                        &nbsp;|&nbsp;
                        <button type="button" class="button-link htax-rt-delete-btn"
                                data-slug="<?php echo esc_attr( $slug ); ?>">
                            <?php esc_html_e( 'Delete', 'hypertaxonomy' ); ?>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <hr style="margin:30px 0">

        <h2><?php esc_html_e( 'Local Relationship Types', 'hypertaxonomy' ); ?></h2>

        <?php if ( ! empty( $local_types ) ) : ?>
        <table class="wp-list-table widefat fixed striped" style="max-width:900px;margin-bottom:20px">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Slug', 'hypertaxonomy' ); ?></th>
                    <th><?php esc_html_e( 'Label', 'hypertaxonomy' ); ?></th>
                    <th><?php esc_html_e( 'Inverse label', 'hypertaxonomy' ); ?></th>
                    <th><?php esc_html_e( 'Kind', 'hypertaxonomy' ); ?></th>
                    <th style="width:9%"><?php esc_html_e( 'Private', 'hypertaxonomy' ); ?></th>
                    <th style="width:22%"><?php esc_html_e( 'Namespace', 'hypertaxonomy' ); ?></th>
                    <th><?php esc_html_e( 'Actions', 'hypertaxonomy' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php
                foreach ( $local_types as $slug => $type ) :
                    $bound_taxes    = array_merge( $type['source_taxonomies'] ?? array(), $type['target_taxonomies'] ?? array() );
                    $inactive_taxes = array_filter( array_unique( $bound_taxes ), fn( $t ) => ! taxonomy_exists( $t ) );
                    $row_title      = $inactive_taxes
                        ? sprintf(
                            /* translators: %s: comma-separated list of taxonomy slugs */
                            __( 'Inactive — taxonomy not registered: %s', 'hypertaxonomy' ),
                            implode( ', ', $inactive_taxes )
                          )
                        : '';
                    $type_json = wp_json_encode( array(
                        'slug'              => $slug,
                        'label'             => $type['label'],
                        'inverse_label'     => $type['inverse_label'],
                        'description'       => $type['description'] ?? '',
                        'core_type'         => $type['core_type'] ?? '',
                        'symmetric'         => ! empty( $type['symmetric'] ),
                        'show_in_ui'        => isset( $type['show_in_ui'] ) ? (bool) $type['show_in_ui'] : true,
                        'is_private'        => ! empty( $type['is_private'] ),
                        'source_taxonomies' => $type['source_taxonomies'] ?? array(),
                        'target_taxonomies' => $type['target_taxonomies'] ?? array(),
                    ) );
                    ?>
                <tr
                    <?php
                    if ( $inactive_taxes ) :
                        ?>
                    style="opacity:0.6" title="<?php echo esc_attr( $row_title ); ?>"<?php endif; ?>>
                    <td><code><?php echo esc_html( $slug ); ?></code></td>
                    <td><?php echo esc_html( $type['label'] ); ?></td>
                    <td><?php echo esc_html( $type['inverse_label'] ?: '—' ); ?></td>
                    <td><?php echo 'includes' === ( $type['core_type'] ?? null ) ? esc_html__( 'Inclusion-based', 'hypertaxonomy' ) : esc_html__( 'Custom', 'hypertaxonomy' ); ?></td>
                    <td><?php echo ! empty( $type['is_private'] ) ? esc_html__( 'Yes', 'hypertaxonomy' ) : '—'; ?></td>
                    <td><code><?php echo esc_html( $local_namespace ); ?></code></td>
                    <td style="white-space:nowrap">
                        <button type="button" class="button-link htax-rt-edit-btn"
                                data-type="<?php echo esc_attr( $type_json ); ?>">
                            <?php esc_html_e( 'Edit', 'hypertaxonomy' ); ?>
                        </button>
                        &nbsp;|&nbsp;
                        <button type="button" class="button-link htax-rt-delete-btn"
                                data-slug="<?php echo esc_attr( $slug ); ?>">
                            <?php esc_html_e( 'Delete', 'hypertaxonomy' ); ?>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else : ?>
        <p><?php esc_html_e( 'No local relationship types yet.', 'hypertaxonomy' ); ?></p>
        <?php endif; ?>

        <?php
        /**
         * Fires after all relationship type tables on the admin page.
         *
         * TermConnect hooks here to inject the "Discover from peer site" UI
         * for importing remote relationship type definitions. Only fires when
         * HyperTaxonomy is active (this page belongs to HT).
         *
         * @since 1.0.0
         */
        do_action( 'htax_relationship_types_admin_footer' );
        ?>

        <h3><?php esc_html_e( 'Add New Relationship Type', 'hypertaxonomy' ); ?></h3>
        <p>
            <button type="button" class="button button-primary htax-rt-new-btn" data-kind="inclusion">
                <?php esc_html_e( 'New Inclusion-based Relationship Type', 'hypertaxonomy' ); ?>
            </button>
            &nbsp;&nbsp;
            <button type="button" class="button htax-rt-new-btn" data-kind="custom">
                <?php esc_html_e( 'New Custom Relationship Type', 'hypertaxonomy' ); ?>
            </button>
        </p>
        <p class="description">
            <?php esc_html_e( 'Inclusion-based types participate in archive expansion — source and target must be from the same taxonomy, and groups on either side are expanded to their members in that taxonomy. Custom types store the relationship only; behavior is implemented externally.', 'hypertaxonomy' ); ?>
        </p>

        <!-- Floating edit pane (always rendered, shown on demand) -->
        <div id="htax-rt-pane-backdrop" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);z-index:9998"></div>
        <div id="htax-rt-pane" style="display:none;position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);background:#fff;z-index:9999;width:620px;max-height:85vh;overflow-y:auto;box-shadow:0 5px 20px rgba(0,0,0,0.3);border-radius:3px;padding:24px" role="dialog" aria-modal="true" aria-labelledby="htax-rt-pane-title">

            <h3 id="htax-rt-pane-title" style="margin-top:0"></h3>

            <p id="htax-rt-pane-slug-display-row">
                <strong><?php esc_html_e( 'Slug:', 'hypertaxonomy' ); ?></strong>
                <code id="htax-rt-pane-slug-display"></code>
                <input type="hidden" id="htax-rt-pane-slug" value="">
                <input type="hidden" id="htax-rt-pane-core-type" value="">
            </p>
            <div id="htax-rt-pane-slug-new-row" style="display:none;margin-bottom:12px">
                <label for="htax-rt-pane-slug-input"><strong><?php esc_html_e( 'Slug:', 'hypertaxonomy' ); ?></strong></label><br>
                <input type="text" id="htax-rt-pane-slug-input" class="regular-text" style="margin-top:4px"
                       pattern="[a-z0-9-]{1,80}"
                       placeholder="<?php esc_attr_e( 'e.g. wrote', 'hypertaxonomy' ); ?>">
                <br><span class="description"><?php esc_html_e( 'Lowercase letters, digits, hyphens. Cannot be changed after save.', 'hypertaxonomy' ); ?></span>
            </div>

            <table class="form-table" style="margin:0">
                <tr>
                    <th scope="row"><label for="htax-rt-pane-label"><?php esc_html_e( 'Label', 'hypertaxonomy' ); ?></label></th>
                    <td>
                        <input type="text" id="htax-rt-pane-label" class="regular-text">
                        <p class="description"><?php esc_html_e( 'Forward label, e.g. "Wrote".', 'hypertaxonomy' ); ?></p>
                    </td>
                </tr>
                <tr id="htax-rt-pane-symmetric-row">
                    <th scope="row"><?php esc_html_e( 'Symmetric', 'hypertaxonomy' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" id="htax-rt-pane-symmetric">
                            <?php esc_html_e( 'Symmetric relationship — source and target are interchangeable', 'hypertaxonomy' ); ?>
                        </label>
                    </td>
                </tr>
                <tr id="htax-rt-pane-inverse-row">
                    <th scope="row"><label for="htax-rt-pane-inverse-label"><?php esc_html_e( 'Inverse label', 'hypertaxonomy' ); ?></label></th>
                    <td>
                        <input type="text" id="htax-rt-pane-inverse-label" class="regular-text"
                               placeholder="<?php esc_attr_e( 'e.g. Written by', 'hypertaxonomy' ); ?>">
                    </td>
                </tr>
                <?php if ( ! empty( $taxonomy_options ) ) : ?>
                <tr id="htax-rt-pane-taxonomy-row" style="display:none">
                    <th scope="row"><label for="htax-rt-pane-taxonomy"><?php esc_html_e( 'Taxonomy', 'hypertaxonomy' ); ?></label></th>
                    <td>
                        <select id="htax-rt-pane-taxonomy">
                            <option value=""><?php esc_html_e( '— Select taxonomy —', 'hypertaxonomy' ); ?></option>
                            <?php foreach ( $taxonomy_options as $tax_slug => $tax_label ) : ?>
                            <option value="<?php echo esc_attr( $tax_slug ); ?>"><?php echo esc_html( $tax_label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php esc_html_e( 'Both source and target must be terms (or groups) from this taxonomy.', 'hypertaxonomy' ); ?></p>
                    </td>
                </tr>
                <tr id="htax-rt-pane-source-row">
                    <th scope="row"><?php esc_html_e( 'Source taxonomies', 'hypertaxonomy' ); ?></th>
                    <td id="htax-rt-pane-source-taxes">
                        <?php htax_render_taxonomy_checkboxes( 'htax_rt_source_taxonomies', array(), $taxonomy_options ); ?>
                        <p class="description"><?php esc_html_e( 'Leave all unchecked to allow any.', 'hypertaxonomy' ); ?></p>
                    </td>
                </tr>
                <tr id="htax-rt-pane-target-row">
                    <th scope="row"><?php esc_html_e( 'Target taxonomies', 'hypertaxonomy' ); ?></th>
                    <td id="htax-rt-pane-target-taxes">
                        <?php htax_render_taxonomy_checkboxes( 'htax_rt_target_taxonomies', array(), $taxonomy_options ); ?>
                        <p class="description"><?php esc_html_e( 'Leave all unchecked to allow any.', 'hypertaxonomy' ); ?></p>
                    </td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row"><label for="htax-rt-pane-description"><?php esc_html_e( 'Description', 'hypertaxonomy' ); ?></label></th>
                    <td>
                        <textarea id="htax-rt-pane-description" class="large-text" rows="3"></textarea>
                        <p class="description"><?php esc_html_e( 'Optional explanation of what this relationship type represents.', 'hypertaxonomy' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Show in UI', 'hypertaxonomy' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" id="htax-rt-pane-show-in-ui">
                            <?php esc_html_e( 'Show in term edit screen relationship selector', 'hypertaxonomy' ); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Private', 'hypertaxonomy' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" id="htax-rt-pane-is-private">
                            <?php esc_html_e( 'Exclude from peer sharing — this type and its relationships will not appear in REST responses to peer sites', 'hypertaxonomy' ); ?>
                        </label>
                    </td>
                </tr>
            </table>

            <p id="htax-rt-pane-error" style="color:#d63638;display:none;margin-top:12px"></p>

            <p style="margin-top:16px;padding-top:16px;border-top:1px solid #ddd">
                <button type="button" id="htax-rt-pane-save" class="button button-primary">
                    <?php esc_html_e( 'Update Relationship Type', 'hypertaxonomy' ); ?>
                </button>
                &nbsp;
                <button type="button" id="htax-rt-pane-cancel" class="button">
                    <?php esc_html_e( 'Cancel', 'hypertaxonomy' ); ?>
                </button>
            </p>
        </div>

        <?php
        htax_enqueue_page_script( 'relationship-types', 'htaxRelationshipTypes', array(
            'nonceSave' => wp_create_nonce( 'htax_relationship_type_save' ),
            'nonceRemove' => wp_create_nonce( 'htax_remove_relationship_type' ),
            'nonceSync' => wp_create_nonce( 'htax_sync_remote_rt' ),
            'editInclusionBasedRelationshipType' => __( 'Edit Inclusion-based Relationship Type', 'hypertaxonomy' ),
            'editCustomRelationshipType' => __( 'Edit Custom Relationship Type', 'hypertaxonomy' ),
            'updateRelationshipType' => __( 'Update Relationship Type', 'hypertaxonomy' ),
            'newInclusionBasedRelationshipType' => __( 'New Inclusion-based Relationship Type', 'hypertaxonomy' ),
            'newCustomRelationshipType' => __( 'New Custom Relationship Type', 'hypertaxonomy' ),
            'addRelationshipType' => __( 'Add Relationship Type', 'hypertaxonomy' ),
            'couldNotOpenEditor' => __( 'Could not open editor.', 'hypertaxonomy' ),
            'slugIsRequired' => __( 'Slug is required.', 'hypertaxonomy' ),
            'labelAndInverseLabelAre' => __( 'Label and inverse label are required.', 'hypertaxonomy' ),
            'saveFailed' => __( 'Save failed.', 'hypertaxonomy' ),
            'requestFailed' => __( 'Request failed.', 'hypertaxonomy' ),
            'syncing' => __( 'Syncing…', 'hypertaxonomy' ),
            'syncFailed' => __( 'Sync failed.', 'hypertaxonomy' ),
            'sync' => __( 'Sync', 'hypertaxonomy' ),
            'deleteThisRelationshipTypeAll' => __( 'Delete this relationship type? All existing relationship rows using this type will also be deleted.', 'hypertaxonomy' ),
            'deleteFailed' => __( 'Delete failed.', 'hypertaxonomy' ),
        ) );
        ?>

    </div>
    <?php
}

// ============================================================================
// HELPERS
// ============================================================================

/**
 * Render a set of taxonomy checkboxes for source/target taxonomy constraints.
 *
 * @since 1.0.0
 * @param string   $field_name   The form field name (array input).
 * @param string[] $selected     Currently selected taxonomy slugs.
 * @param array    $taxonomies   Available taxonomies as slug => label.
 */
function htax_render_taxonomy_checkboxes( string $field_name, array $selected, array $taxonomies ): void {
    foreach ( $taxonomies as $tax_slug => $tax_label ) {
        $checked = in_array( $tax_slug, $selected, true );
        printf(
            '<label style="display:inline-block;margin-right:12px"><input type="checkbox" name="%s[]" value="%s"%s> %s</label>',
            esc_attr( $field_name ),
            esc_attr( $tax_slug ),
            $checked ? ' checked' : '',
            esc_html( $tax_label )
        );
    }
}
