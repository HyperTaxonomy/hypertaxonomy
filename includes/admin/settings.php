<?php
/**
 * HyperTaxonomy Settings Page with Tabs
 *
 * @package HyperTaxonomy
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class HyperTaxonomy_Settings {

    /**
     * Singleton instance
     */
    private static $instance = null;

    /**
     * Get singleton instance
     *
     * @since 1.0.0
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Initialize the module (private constructor for singleton)
     *
     * @since 1.0.0
     */
    private function __construct() {
        add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_settings_scripts' ) );

        // Once new icon sizes are saved, regenerate the icons queued for it.
        add_action( 'update_option_htax_settings', array( $this, 'regenerate_pending_icon_sizes' ) );
    }

    /**
     * Get plugin options, with the defaults for anything never saved
     *
     * @since 1.0.0
     * @return array
     */
    public function get_options() {
        return htax_get_settings();
    }

    /**
     * Regenerate the icon sizes of the taxonomies whose icon dimensions changed.
     *
     * Runs on update_option_htax_settings, so the new dimensions are already saved.
     *
     * @since 1.0.0
     */
    public function regenerate_pending_icon_sizes() {
        $pending = htax_get_transient( 'htax_icon_regen_pending' );
        if ( is_array( $pending ) && ! empty( $pending ) ) {
            htax_delete_transient( 'htax_icon_regen_pending' );
            $icons = HyperTaxonomy_Term_Icons::get_instance();
            foreach ( array_unique( $pending ) as $taxonomy ) {
                $count = $icons->regenerate_thumbnail_sizes( $taxonomy );
                if ( $count > 0 ) {
                    add_settings_error(
                        'htax_settings',
                        'htax_icons_regenerated',
                        sprintf(
                            /* translators: 1: taxonomy slug, 2: count of icons regenerated */
                            __( 'Icon sizes regenerated for %1$s (%2$d icons updated).', 'hypertaxonomy' ),
                            $taxonomy,
                            $count
                        ),
                        'success'
                    );
                }
            }
        }
    }

    /**
     * Add settings page to WordPress admin
     *
     * @since 1.0.0
     */
    public function add_settings_page() {
        add_options_page(
            __( 'HyperTaxonomy Settings', 'hypertaxonomy' ),
            __( 'HyperTaxonomy', 'hypertaxonomy' ),
            'manage_hypertaxonomy_settings',
            'hypertaxonomy',
            array( $this, 'render_settings_page' )
        );
    }

    /**
     * Render settings page with tabs
     *
     * @since 1.0.0
     */
    public function render_settings_page() {
        // Get current tab
        $valid_tabs    = array( 'features', 'display', 'icons', 'search', 'cache', 'export-import', 'advanced' );
        $requested_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
        $active_tab    = in_array( $requested_tab, $valid_tabs, true ) ? $requested_tab : 'features';

        // Define tabs
        $tabs = array(
            'features'          => __( 'Features', 'hypertaxonomy' ),
            'display'           => __( 'Display', 'hypertaxonomy' ),
            'icons'             => __( 'Icons', 'hypertaxonomy' ),
            'search'            => __( 'Search', 'hypertaxonomy' ),
            'cache'             => __( 'Cache', 'hypertaxonomy' ),
            'export-import'     => __( 'Export / Import', 'hypertaxonomy' ),
            'advanced'          => __( 'Advanced', 'hypertaxonomy' ),
        );
        ?>
        <div class="wrap">
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
            
            <nav class="nav-tab-wrapper htax-nav-tab-wrapper">
                <?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
                    <a href="?page=hypertaxonomy&tab=<?php echo esc_attr( $tab_key ); ?>" 
                       class="nav-tab <?php echo $active_tab === $tab_key ? 'nav-tab-active' : ''; ?>">
                        <?php echo esc_html( $tab_label ); ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            
            <form method="post" action="options.php" class="htax-settings-form">
                <?php
                settings_fields( 'htax_settings_group' );

                // Hidden fields to track current tab and subtab for redirect after save
                echo '<input type="hidden" name="htax_current_tab" value="' . esc_attr( $active_tab ) . '" />';

                $general_subtab = isset( $_GET['general_subtab'] ) ? sanitize_key( wp_unslash( $_GET['general_subtab'] ) ) : '';
                $search_subtab  = isset( $_GET['search_subtab'] ) ? sanitize_key( wp_unslash( $_GET['search_subtab'] ) ) : '';
                $icons_subtab   = isset( $_GET['icons_subtab'] ) ? sanitize_key( wp_unslash( $_GET['icons_subtab'] ) ) : '';

                if ( $general_subtab ) {
                    echo '<input type="hidden" name="htax_current_subtab" value="general_subtab=' . esc_attr( $general_subtab ) . '" />';
                } elseif ( $search_subtab ) {
                    echo '<input type="hidden" name="htax_current_subtab" value="search_subtab=' . esc_attr( $search_subtab ) . '" />';
                } elseif ( $icons_subtab ) {
                    echo '<input type="hidden" name="htax_current_subtab" value="icons_subtab=' . esc_attr( $icons_subtab ) . '" />';
                }

                // Render tab content
                echo '<div class="htax-tab-content htax-tab-' . esc_attr( $active_tab ) . '">';

                $has_content = true; // Track if tab has saveable content
                switch ( $active_tab ) {
                    case 'features':
                        $this->render_features_tab();
                        break;
                    case 'display':
                        $this->render_display_tab();
                        break;
                    case 'search':
                        $has_content = $this->render_search_tab();
                        break;
                    case 'icons':
                        $has_content = $this->render_icons_tab();
                        break;
                    case 'cache':
                        $this->render_cache_tab();
                        break;
                    case 'export-import':
                        $has_content = false;
                        $this->render_export_import_tab();
                        break;
                    case 'advanced':
                        $this->render_advanced_tab();
                        break;
                }

                echo '</div>';

                // Only show Save button if there's content to save
                if ( $has_content ) {
                    submit_button();
                }
                ?>
            </form>
        </div>
        <?php
    }

    /**
     * Render General tab
     *
     * @since 1.0.0
     */
    private function render_features_tab() {
        $options              = $this->get_options();
        $available_taxonomies = htax_get_available_taxonomies();

        // Get current sub-tab - default to 'overview'
        $general_subtab = isset( $_GET['general_subtab'] ) ? sanitize_key( wp_unslash( $_GET['general_subtab'] ) ) : 'overview';

        // Build subtabs list - Overview first, then only enabled taxonomies
        $subtabs             = array();
        $subtabs['overview'] = __( 'General', 'hypertaxonomy' );

        // Add Term Groups first (always present as it's built-in and always enabled)
        $subtabs[ HTAX_GROUP_TAXONOMY ] = __( 'Term Groups', 'hypertaxonomy' );

        // Add Tags if it exists and is enabled
        if ( isset( $available_taxonomies['post_tag'] ) ) {
            $is_enabled = ! empty( $options['enabled_taxonomies']['post_tag'] );
            if ( $is_enabled ) {
                $subtabs['post_tag'] = __( 'Tags', 'hypertaxonomy' );
            }
        }

        // Add Categories if it exists and is enabled
        if ( isset( $available_taxonomies['category'] ) ) {
            $is_enabled = ! empty( $options['enabled_taxonomies']['category'] );
            if ( $is_enabled ) {
                $subtabs['category'] = __( 'Categories', 'hypertaxonomy' );
            }
        }

        // Add custom taxonomies individually if enabled
        foreach ( $available_taxonomies as $tax_slug => $tax_obj ) {
            if ( ! in_array( $tax_slug, array( 'post_tag', 'category', HTAX_GROUP_TAXONOMY ), true ) ) {
                $is_enabled = ! empty( $options['enabled_taxonomies'][ $tax_slug ] );
                if ( $is_enabled ) {
                    $subtabs[ $tax_slug ] = $tax_obj->label;
                }
            }
        }
        ?>
        <input type="hidden" name="htax_settings[_general_tab_present]" value="1" />

        <!-- Subtabs Navigation -->
        <ul class="htax-general-subtabs">
            <?php foreach ( $subtabs as $subtab_key => $subtab_label ) : ?>
            <li>
                <a href="?page=hypertaxonomy&tab=features&general_subtab=<?php echo esc_attr( $subtab_key ); ?>"
                   class="<?php echo $general_subtab === $subtab_key ? 'current' : ''; ?>">
                    <?php echo esc_html( $subtab_label ); ?>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>

        <!-- Subtab Content -->
        <?php
        // Validate that the requested subtab is valid and enabled
        if ( 'overview' === $general_subtab ) {
            $this->render_general_overview( $available_taxonomies );
        } elseif ( isset( $subtabs[ $general_subtab ] ) ) {
            // Subtab exists and taxonomy is enabled, render it
            $this->render_general_taxonomy_settings( $general_subtab, $available_taxonomies );
        } else {
            // Requested subtab doesn't exist or taxonomy is disabled, redirect to overview
            ?>
            <?php ob_start(); ?>
                window.location.href = '?page=hypertaxonomy&tab=features&general_subtab=overview';
            <?php htax_add_inline_script( 'settings', ob_get_clean() ); ?>
            <?php
        }
        ?>
        <?php
    }

    /**
     * Render General overview with taxonomy enable/disable checklist
     *
     * @since 1.0.0
     * @param array $available_taxonomies Taxonomies to offer, keyed by slug.
     */
    private function render_general_overview( $available_taxonomies ) {
        $options = $this->get_options();
        ?>
        <!-- Hidden field to indicate we're on the overview subtab -->
        <input type="hidden" name="htax_settings[_general_overview_present]" value="1" />

        <!-- Hidden fields to track which taxonomies are being edited in this overview -->
        <?php foreach ( $available_taxonomies as $tax_slug => $tax_obj ) : ?>
            <input type="hidden" name="htax_settings[_editing_taxonomies][]" value="<?php echo esc_attr( $tax_slug ); ?>" />
        <?php endforeach; ?>

        <h3><?php esc_html_e( 'Enable HyperTaxonomy Features', 'hypertaxonomy' ); ?></h3>
        <p><?php esc_html_e( 'Select which taxonomies should have HyperTaxonomy features enabled. Configure specific features for each taxonomy in their individual tabs.', 'hypertaxonomy' ); ?></p>

        <table class="form-table" role="presentation">
            <tbody>
                <?php
                // Term Groups is always enabled — the checkbox below is checked+disabled.
                ?>
                <tr>
                    <th scope="row">
                        <span><?php esc_html_e( 'Term Groups', 'hypertaxonomy' ); ?></span>
                    </th>
                    <td>
                        <label>
                            <input type="checkbox"
                                   name="htax_settings[enabled_taxonomies][group]"
                                   value="1"
                                   checked
                                   disabled />
                            <strong><?php esc_html_e( 'Required for HyperTaxonomy features to work in other taxonomies', 'hypertaxonomy' ); ?></strong>
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Used by: terms (from other taxonomies)', 'hypertaxonomy' ); ?>
                        </p>
                        <!-- Hidden field to ensure group is always enabled -->
                        <input type="hidden" name="htax_settings[enabled_taxonomies][group]" value="1" />
                    </td>
                </tr>

                <?php
                if ( isset( $available_taxonomies['post_tag'] ) ) {
                    $info = htax_get_taxonomy_info( 'post_tag' );
                    $this->render_taxonomy_enable_row(
                        'post_tag',
                        __( 'Tags', 'hypertaxonomy' ),
                        __( 'Enable HyperTaxonomy features for tags', 'hypertaxonomy' ),
                        ( $info && ! empty( $info['object_types'] ) )
                            /* translators: %s: comma-separated post types */
                            ? esc_html( sprintf( __( 'Used by: %s', 'hypertaxonomy' ), implode( ', ', $info['object_types'] ) ) )
                            : '',
                        $options
                    );
                }

                if ( isset( $available_taxonomies['category'] ) ) {
                    $info = htax_get_taxonomy_info( 'category' );
                    $this->render_taxonomy_enable_row(
                        'category',
                        __( 'Categories', 'hypertaxonomy' ),
                        __( 'Enable HyperTaxonomy features for categories', 'hypertaxonomy' ),
                        ( $info && ! empty( $info['object_types'] ) )
                            /* translators: %s: comma-separated post types */
                            ? esc_html( sprintf( __( 'Used by: %s', 'hypertaxonomy' ), implode( ', ', $info['object_types'] ) ) )
                            : '',
                        $options
                    );
                }

                // Custom taxonomies.
                foreach ( $available_taxonomies as $tax_slug => $tax_obj ) {
                    if ( in_array( $tax_slug, array( 'post_tag', 'category', HTAX_GROUP_TAXONOMY ), true ) ) {
                        continue;
                    }
                    $info        = htax_get_taxonomy_info( $tax_slug );
                    $description = '<code>' . esc_html( $tax_slug ) . '</code>';
                    if ( $info ) {
                        if ( ! empty( $info['object_types'] ) ) {
                            $description .= ' &bull; ' . esc_html__( 'Used by:', 'hypertaxonomy' ) . ' ' . esc_html( implode( ', ', $info['object_types'] ) );
                        }
                        if ( $info['hierarchical'] ) {
                            $description .= ' &bull; ' . esc_html__( 'Hierarchical', 'hypertaxonomy' );
                        }
                    }
                    $this->render_taxonomy_enable_row(
                        $tax_slug,
                        $tax_obj->label,
                        /* translators: %s: taxonomy name, lowercase */
                        sprintf( __( 'Enable HyperTaxonomy features for %s', 'hypertaxonomy' ), mb_strtolower( $tax_obj->label, 'UTF-8' ) ),
                        $description,
                        $options
                    );
                }
                ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * Render one taxonomy's row in the enabled taxonomies table.
     *
     * @since 1.0.0
     * @param string $taxonomy         Taxonomy slug.
     * @param string $label            Row heading.
     * @param string $checkbox_text    Checkbox label.
     * @param string $description_html Escaped HTML for the description line.
     * @param array  $options          Plugin settings.
     */
    private function render_taxonomy_enable_row( string $taxonomy, string $label, string $checkbox_text, string $description_html, array $options ): void {
        $field_id = 'htax_enable_' . $taxonomy;
        ?>
                <tr>
                    <th scope="row">
                        <label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $label ); ?></label>
                    </th>
                    <td>
                        <label>
                            <input type="checkbox"
                                   id="<?php echo esc_attr( $field_id ); ?>"
                                   class="htax-enable-taxonomy"
                                   name="htax_settings[enabled_taxonomies][<?php echo esc_attr( $taxonomy ); ?>]"
                                   value="1"
                                   data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"
                                   <?php checked( ! empty( $options['enabled_taxonomies'][ $taxonomy ] ) ); ?> />
                            <?php echo esc_html( $checkbox_text ); ?>
                        </label>
                        <p class="description">
                            <?php echo wp_kses( $description_html, array( 'code' => array() ) ); ?>
                        </p>
                    </td>
                </tr>
        <?php
    }

    /**
     * Render one per-taxonomy feature checkbox with its description.
     *
     * @since 1.0.0
     *
     * @param string $tax_slug    Taxonomy slug.
     * @param string $feature     Feature key in htax_settings[taxonomy_features][ $tax_slug ].
     * @param array  $features    The taxonomy's saved features.
     * @param string $label       Checkbox label, translated.
     * @param string $description Description below the label, translated.
     * @param array  $attrs       Extra input attributes, e.g. class or data-taxonomy.
     */
    private function render_feature_checkbox( $tax_slug, $feature, $features, $label, $description, $attrs = array() ) {
        ?>
                        <label style="display: block; margin-bottom: 8px;">
                            <input type="checkbox"
                                   name="htax_settings[taxonomy_features][<?php echo esc_attr( $tax_slug ); ?>][<?php echo esc_attr( $feature ); ?>]"
                                   value="1"
                                   <?php foreach ( $attrs as $attr => $value ) : ?>
                                        <?php echo esc_attr( $attr ); ?>="<?php echo esc_attr( $value ); ?>"
                                   <?php endforeach; ?>
                                   <?php checked( ! empty( $features[ $feature ] ) ); ?> />
                            <?php echo esc_html( $label ); ?>
                            <p class="description" style="margin-left: 24px; margin-top: 4px;">
                                <?php echo esc_html( $description ); ?>
                            </p>
                        </label>
        <?php
    }

    /**
     * Render general settings for a specific taxonomy (post_tag or category)
     *
     * @since 1.0.0
     * @param string $tax_slug             Taxonomy slug.
     * @param array  $available_taxonomies Taxonomies to offer, keyed by slug.
     */
    private function render_general_taxonomy_settings( $tax_slug, $available_taxonomies ) {
        $options = $this->get_options();

        // Handle the Term Groups taxonomy specially (it's not in available_taxonomies from htax_get_available_taxonomies)
        if ( HTAX_GROUP_TAXONOMY === $tax_slug ) {
            $tax_obj = get_taxonomy( HTAX_GROUP_TAXONOMY );
            if ( ! $tax_obj ) {
                return;
            }
        } else {
            if ( ! isset( $available_taxonomies[ $tax_slug ] ) ) {
                return;
            }
            $tax_obj = $available_taxonomies[ $tax_slug ];
        }

        $info = htax_get_taxonomy_info( $tax_slug );
        if ( ! $info ) {
            return;
        }

        $features = htax_get_taxonomy_features( $tax_slug );

        // Get rewrite slug
        $rewrite_slug = '';
        if ( isset( $tax_obj->rewrite ) && is_array( $tax_obj->rewrite ) && isset( $tax_obj->rewrite['slug'] ) ) {
            $rewrite_slug = $tax_obj->rewrite['slug'];
        }
        ?>

        <!-- Hidden field to track which taxonomy is being edited -->
        <input type="hidden" name="htax_settings[_editing_taxonomy]" value="<?php echo esc_attr( $tax_slug ); ?>" />

        <div class="htax-taxonomy-info" style="background: #f9f9f9; padding: 12px 15px; border-left: 4px solid #2271b1; margin-bottom: 20px;">
            <p style="margin: 0; font-size: 13px; color: #646970;">
                <strong><?php esc_html_e( 'Taxonomy:', 'hypertaxonomy' ); ?></strong>
                <code><?php echo esc_html( $tax_slug ); ?></code>
                <?php if ( $rewrite_slug ) : ?>
                    &nbsp;|&nbsp;
                    <strong><?php esc_html_e( 'URL slug:', 'hypertaxonomy' ); ?></strong>
                    <code><?php echo esc_html( $rewrite_slug ); ?></code>
                <?php endif; ?>
                &nbsp;|&nbsp;
                <strong><?php esc_html_e( 'Used by:', 'hypertaxonomy' ); ?></strong>
                <?php
                if ( empty( $info['object_types'] ) ) {
                    // Special case for Term Groups or other taxonomies with no object types
                    if ( HTAX_GROUP_TAXONOMY === $tax_slug ) {
                        esc_html_e( 'Terms (from other taxonomies)', 'hypertaxonomy' );
                    } else {
                        esc_html_e( 'None', 'hypertaxonomy' );
                    }
                } else {
                    echo esc_html( implode( ', ', $info['object_types'] ) );
                }
                ?>
                <?php if ( $info['hierarchical'] ) : ?>
                    &nbsp;|&nbsp;
                    <span class="dashicons dashicons-networking" style="vertical-align: middle; font-size: 16px; width: 16px; height: 16px;" title="<?php esc_attr_e( 'Hierarchical', 'hypertaxonomy' ); ?>"></span>
                    <strong><?php esc_html_e( 'Hierarchical', 'hypertaxonomy' ); ?></strong>
                <?php endif; ?>
            </p>
        </div>

        <?php if ( HTAX_GROUP_TAXONOMY === $tax_slug ) : ?>
            <!-- Term Groups specific settings -->
            <h3><?php esc_html_e( 'Term Groups Features', 'hypertaxonomy' ); ?></h3>
            <p class="description">
                <?php esc_html_e( 'Used by: terms (from other taxonomies)', 'hypertaxonomy' ); ?>
            </p>
            <p><?php esc_html_e( 'Term Groups is a hierarchical taxonomy provided by this plugin for organizing terms from other taxonomies. It is also used for group inclusion and for container groups functionality - for managing relationships between terms. As such, groups cannot participate in term relationships directly, even though technically groups themselves are also terms. Some other features are not applicable because groups do not apply directly to posts. However, groups do have archive pages, which may be redirected or serve as targets for other redirects, and may have custom icons.', 'hypertaxonomy' ); ?></p>

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row">
                        <?php esc_html_e( 'Features', 'hypertaxonomy' ); ?>
                    </th>
                    <td>
                        <?php
                        $this->render_feature_checkbox( HTAX_GROUP_TAXONOMY, 'icons', $features, __( 'Enable Term Group icons', 'hypertaxonomy' ), __( 'Allow setting custom icons for term groups (used in group archives and in displaying Term Groups if supported by your theme).', 'hypertaxonomy' ) );
                        $this->render_feature_checkbox( HTAX_GROUP_TAXONOMY, 'redirects', $features, __( 'Allow Term Group redirects', 'hypertaxonomy' ), __( 'Term Group archive pages can redirect to other term groups\' archives - this allows to consolidate content, reorganize group hierarchies or rename groups without invalidating the original URLs.', 'hypertaxonomy' ), array(
                            'class' => 'htax-enable-redirects',
                            'data-taxonomy' => HTAX_GROUP_TAXONOMY,
                        ) );
                        $this->render_feature_checkbox( HTAX_GROUP_TAXONOMY, 'visibility', $features, __( 'Enable Term Group visibility options', 'hypertaxonomy' ), __( 'Allow hiding individual groups and their subgroups from public view. Hidden group archives return 404 to unauthorized users and are excluded from REST API responses and sitemaps. Does not affect which posts appear in term archives that include the group — group expansion behavior is unchanged.', 'hypertaxonomy' ) );
                        $this->render_feature_checkbox( HTAX_GROUP_TAXONOMY, 'customize_archives', $features, __( 'Archive customization', 'hypertaxonomy' ), __( 'Per-group archive description display, sticky posts, posts per page, and sort order.', 'hypertaxonomy' ) );
                        ?>
                    </td>
                </tr>
            </table>

        <?php else : ?>
            <!-- Regular taxonomy settings (Tags, Categories, Custom) -->
            <h3><?php esc_html_e( 'Taxonomy Features', 'hypertaxonomy' ); ?></h3>

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row">
                        <?php esc_html_e( 'Features', 'hypertaxonomy' ); ?>
                    </th>
                    <td>
                        <?php
                        $plural = mb_strtolower( isset( $tax_obj->labels->name ) ? $tax_obj->labels->name : $tax_slug, 'UTF-8' );
                        $toggle = array( 'data-taxonomy' => $tax_slug );

                        $this->render_feature_checkbox(
                            $tax_slug, 'group_assignment', $features,
                            __( 'Enable Term Groups assignment', 'hypertaxonomy' ),
                            /* translators: %s: taxonomy name, plural, lowercase */
                            sprintf( __( 'Assign %s to hierarchical term groups for organizational purposes and for aggregating content into group archives.', 'hypertaxonomy' ), $plural ),
                            $toggle
                        );
                        $this->render_feature_checkbox(
                            $tax_slug, 'term_relationships', $features,
                            /* translators: %s: taxonomy name, plural, lowercase */
                            sprintf( __( 'Enable relationships for %s', 'hypertaxonomy' ), $plural ),
                            /* translators: %s: taxonomy name, plural, lowercase */
                            sprintf( __( 'Enable inclusion/container relationships, group-based relationships, and custom relationship types for %s. Allows them to include or be included by other terms and to participate in custom relationships.', 'hypertaxonomy' ), $plural )
                        );
                        $this->render_feature_checkbox(
                            $tax_slug, 'redirects', $features,
                            /* translators: %s: taxonomy name, plural, lowercase */
                            sprintf( __( 'Allow redirects for %s', 'hypertaxonomy' ), $plural ),
                            /* translators: %s: taxonomy name, plural, lowercase */
                            sprintf( __( 'Archive pages for %s can redirect to other terms\' archives - this allows consolidating content, renaming them or converting them to other taxonomy terms without invalidating the original URLs.', 'hypertaxonomy' ), $plural ),
                            array( 'class' => 'htax-enable-redirects' ) + $toggle
                        );
                        $this->render_feature_checkbox(
                            $tax_slug, 'icons', $features,
                            /* translators: %s: taxonomy name, plural, lowercase */
                            sprintf( __( 'Enable icons for %s', 'hypertaxonomy' ), $plural ),
                            /* translators: %s: taxonomy name, plural, lowercase */
                            sprintf( __( 'Allow setting custom icons for %s (used in search widgets, their archives and post meta, if supported by your theme).', 'hypertaxonomy' ), $plural )
                        );
                        $this->render_feature_checkbox(
                            $tax_slug, 'visibility', $features,
                            /* translators: %s: taxonomy name, plural, lowercase */
                            sprintf( __( 'Enable Term visibility options for %s', 'hypertaxonomy' ), $plural ),
                            /* translators: %s: taxonomy name, plural, lowercase */
                            sprintf( __( 'Allow hiding specific %s from post meta or show them only to users who can edit posts.', 'hypertaxonomy' ), $plural )
                        );
                        $this->render_feature_checkbox(
                            $tax_slug, 'customize_archives', $features,
                            /* translators: %s: taxonomy name, plural, lowercase */
                            sprintf( __( 'Enable archive customization for %s', 'hypertaxonomy' ), $plural ),
                            /* translators: %s: taxonomy name, plural, lowercase */
                            sprintf( __( 'Archive description display, sticky posts, posts per page, and sort order — configurable per term for %s.', 'hypertaxonomy' ), $plural )
                        );
                        $this->render_feature_checkbox(
                            $tax_slug, 'search_enhancement', $features,
                            /* translators: %s: taxonomy name, plural, lowercase */
                            sprintf( __( 'Use %s for search enhancement', 'hypertaxonomy' ), $plural ),
                            /* translators: %s: taxonomy name, plural, lowercase */
                            sprintf( __( 'Consider %s for relevance-scored search based on configurable weights for various scenarios.', 'hypertaxonomy' ), $plural )
                        );
                        if ( class_exists( 'ATCF_Admin' ) ) {
                            $this->render_feature_checkbox(
                                $tax_slug, 'share_locations', $features,
                                /* translators: %s: taxonomy name, plural, lowercase */
                                sprintf( __( 'Share list of locations for %s', 'hypertaxonomy' ), $plural ),
                                __( 'Include location data from As the Crow Flies in REST responses for this taxonomy — used by TermConnect peer site matching and proximity-enhanced search.', 'hypertaxonomy' )
                            );
                        }
                        ?>

                    </td>
                </tr>

            </table>
        <?php endif; ?>

        <?php
    }


    /**
     * Render Display tab
     *
     * @since 1.0.0
     */
    private function render_display_tab() {
        $options = $this->get_options();
        ?>
        <input type="hidden" name="htax_settings[_display_tab_present]" value="1" />
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e( 'Archive Titles', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" 
                               name="htax_settings[show_contributing_terms]" 
                               value="1" 
                               id="htax-show-contributing"
                               <?php checked( ! empty( $options['show_contributing_terms'] ) ); ?> />
                        <?php esc_html_e( 'Show contributing terms in archive titles', 'hypertaxonomy' ); ?>
                    </label>
                    
                    <div id="htax-template-field" style="margin-top: 10px; <?php echo empty( $options['show_contributing_terms'] ) ? 'display:none;' : ''; ?>">
                        <label>
                            <?php esc_html_e( 'Template:', 'hypertaxonomy' ); ?><br>
                            <input type="text" 
                                   name="htax_settings[contributing_terms_template]" 
                                   value="<?php echo esc_attr( htax_get_contributing_terms_template() ); ?>" 
                                   class="regular-text" />
                        </label>
                        <p class="description">
                            <?php /* translators: %s: shown as is; it is the placeholder to type in the template */ esc_html_e( 'Use %s where the comma-separated list of contributing terms should appear.', 'hypertaxonomy' ); ?>
                        </p>
                    </div>
                </td>
            </tr>
            
            <tr>
                <th scope="row"><?php esc_html_e( 'Archive Description', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="htax_settings[show_archive_description]"
                               value="1"
                               id="htax-show-archive-description"
                               <?php checked( ! empty( $options['show_archive_description'] ) ); ?> />
                        <?php esc_html_e( 'Show term description on archive pages', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'When disabled, no term descriptions are output regardless of per-term preferences; saved per-term data is preserved.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Sticky Posts', 'hypertaxonomy' ); ?></th>
                <td>
                    <?php $show_sticky = ! empty( $options['show_sticky_posts'] ); ?>
                    <label style="display:block;margin-bottom:10px;">
                        <input type="checkbox"
                               name="htax_settings[show_sticky_posts]"
                               value="1"
                               id="htax-show-sticky-posts"
                               <?php checked( $show_sticky ); ?> />
                        <?php esc_html_e( 'Show sticky posts on term archive pages', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description" style="margin-top:0;margin-bottom:12px;">
                        <?php esc_html_e( 'Global on/off gate for sticky post pinning. When disabled, no posts are pinned regardless of per-term or per-post sticky settings; saved data is preserved.', 'hypertaxonomy' ); ?>
                    </p>

                    <div id="htax-sticky-suboptions" style="<?php echo $show_sticky ? '' : 'display:none;'; ?>">
                        <label style="display:block;margin-bottom:12px;">
                            <input type="checkbox"
                                   name="htax_settings[disable_sticky_styles]"
                                   value="1"
                                   <?php checked( ! empty( $options['disable_sticky_styles'] ) ); ?> />
                            <?php esc_html_e( 'Disable default sticky post styles', 'hypertaxonomy' ); ?>
                        </label>
                        <p class="description" style="margin-top:0;margin-bottom:12px;">
                            <?php esc_html_e( 'Check this if your theme provides its own sticky post styling.', 'hypertaxonomy' ); ?>
                        </p>

                        <label style="display:block;margin-bottom:8px;">
                            <?php esc_html_e( 'Maximum sticky posts per archive (first page only)', 'hypertaxonomy' ); ?>
                            <input type="number"
                                   name="htax_settings[max_sticky_posts]"
                                   value="<?php echo esc_attr( (int) $options['max_sticky_posts'] ); ?>"
                                   min="1"
                                   max="100"
                                   style="width:80px;margin-left:8px;" />
                        </label>
                        <p class="description">
                            <?php esc_html_e( 'Maximum number of sticky posts to display on the first page of term archives. Automatically adjusted down if posts-per-page is lower.', 'hypertaxonomy' ); ?>
                        </p>
                    </div>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Hidden Terms', 'hypertaxonomy' ); ?></th>
                <td>
                    <fieldset>
                        <legend><?php esc_html_e( 'Hidden terms visibility:', 'hypertaxonomy' ); ?></legend>

                        <label>
                            <input type="radio"
                                   name="htax_settings[hidden_terms_visibility]"
                                   value="none"
                                   <?php checked( $options['hidden_terms_visibility'], 'none' ); ?> />
                            <?php esc_html_e( 'Hidden from all users', 'hypertaxonomy' ); ?>
                        </label><br>

                        <label>
                            <input type="radio"
                                   name="htax_settings[hidden_terms_visibility]"
                                   value="post_editors"
                                   <?php checked( $options['hidden_terms_visibility'], 'post_editors' ); ?> />
                            <?php esc_html_e( 'Visible only to users who can edit posts', 'hypertaxonomy' ); ?>
                        </label><br>

                        <label>
                            <input type="radio"
                                   name="htax_settings[hidden_terms_visibility]"
                                   value="all"
                                   <?php checked( $options['hidden_terms_visibility'], 'all' ); ?> />
                            <?php esc_html_e( 'Visible to all users', 'hypertaxonomy' ); ?>
                        </label>
                    </fieldset>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Max Term Hierarchy Depth', 'hypertaxonomy' ); ?></th>
                <td>
                    <input type="number"
                           name="htax_settings[max_depth]"
                           value="<?php echo esc_attr( (int) $options['max_depth'] ); ?>"
                           min="-1" max="99" step="1" style="width: 80px;" />
                    <p class="description">
                        <?php esc_html_e( 'Default maximum nesting depth for the [htax_term_list] shortcode, the Term List block, and the search widget\'s hierarchical taxonomy checklists. Each can override this with its own max_depth attribute/setting. -1 = unlimited; 0 = top level only; 1-99 = limit to that many levels.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Frontend Styles', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="htax_settings[disable_shortcode_styles]"
                               value="1"
                               <?php checked( ! empty( $options['disable_shortcode_styles'] ) ); ?> />
                        <?php esc_html_e( 'Disable default frontend styles', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Check this to provide your own CSS for shortcodes and blocks. Stylesheet is at assets/css/htax-shortcodes.css.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>


        </table>
        <?php ob_start(); ?>
        (function() {
            var stickyCheck   = document.getElementById('htax-show-sticky-posts');
            var stickyOptions = document.getElementById('htax-sticky-suboptions');
            if ( stickyCheck && stickyOptions ) {
                stickyCheck.addEventListener('change', function() {
                    stickyOptions.style.display = stickyCheck.checked ? '' : 'none';
                });
            }
        })();
        <?php htax_add_inline_script( 'settings', ob_get_clean() ); ?>
        <?php
    }

    /**
     * Render Icons tab
     *
     * @since 1.0.0
     *
     * @return bool True if there's content to save, false if empty state
     */
    private function render_icons_tab() {
        $options = $this->get_options();

        // Get taxonomies with icons feature enabled, using already-loaded $options
        // so defaults (e.g. group icons=true) are applied even before a first save.
        $enabled_taxonomies = htax_get_enabled_taxonomies();
        $icon_taxonomies    = array();
        foreach ( $enabled_taxonomies as $tax ) {
            $tax_features = htax_get_taxonomy_features( $tax );
            if ( ! empty( $tax_features['icons'] ) ) {
                $icon_taxonomies[] = $tax;
            }
        }

        // Sort: post_tag first, then category, then others
        $sorted_taxonomies = array();
        if ( in_array( 'post_tag', $icon_taxonomies, true ) ) {
            $sorted_taxonomies[] = 'post_tag';
        }
        if ( in_array( 'category', $icon_taxonomies, true ) ) {
            $sorted_taxonomies[] = 'category';
        }
        foreach ( $icon_taxonomies as $tax ) {
            if ( ! in_array( $tax, $sorted_taxonomies, true ) ) {
                $sorted_taxonomies[] = $tax;
            }
        }

        // Get current sub-tab (default to 'general')
        $icons_subtab = isset( $_GET['icons_subtab'] ) ? sanitize_key( wp_unslash( $_GET['icons_subtab'] ) ) : 'general';

        ?>
        <input type="hidden" name="htax_settings[_icons_tab_present]" value="1" />

        <?php if ( empty( $sorted_taxonomies ) ) : ?>
            <div class="notice notice-info inline">
                <p>
                    <strong><?php esc_html_e( 'No taxonomies with icons feature enabled.', 'hypertaxonomy' ); ?></strong>
                </p>
                <p>
                    <?php
                    printf(
                        /* translators: %s: link to Features tab */
                        esc_html__( 'To configure icon settings, first enable the "Icons" feature for a taxonomy in the %s.', 'hypertaxonomy' ),
                        '<a href="?page=hypertaxonomy&tab=features">' . esc_html__( 'Features', 'hypertaxonomy' ) . '</a>'
                    );
                    ?>
                </p>
            </div>
            <?php
            return false; // No content to save
            ?>
        <?php else : ?>
        <ul class="htax-icons-subtabs">
            <!-- General subtab first -->
            <li>
                <a href="?page=hypertaxonomy&tab=icons&icons_subtab=general"
                   class="<?php echo 'general' === $icons_subtab ? 'current' : ''; ?>">
                    <?php esc_html_e( 'General', 'hypertaxonomy' ); ?>
                </a>
            </li>
            <?php
            foreach ( $sorted_taxonomies as $taxonomy ) :
                $tax_obj = get_taxonomy( $taxonomy );
                if ( ! $tax_obj ) {
                    continue;
                }
                ?>
            <li>
                <a href="?page=hypertaxonomy&tab=icons&icons_subtab=<?php echo esc_attr( $taxonomy ); ?>"
                   class="<?php echo $icons_subtab === $taxonomy ? 'current' : ''; ?>">
                    <?php echo esc_html( $tax_obj->labels->name ); ?>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>

        <?php if ( 'general' === $icons_subtab ) : ?>
            <!-- General subtab content -->
            <h3><?php esc_html_e( 'Theme Integration', 'hypertaxonomy' ); ?></h3>
            <p><?php esc_html_e( 'To display term icons in your theme, you need to add code to your theme files. Below are code examples you can copy and paste into your theme.', 'hypertaxonomy' ); ?></p>

            <h4><?php esc_html_e( 'Display Terms as Styled Pills', 'hypertaxonomy' ); ?></h4>
            <p><?php esc_html_e( 'Add this code to your single.php, archive.php, or wherever you want to display terms as styled pills with icons:', 'hypertaxonomy' ); ?></p>
            <pre style="background: #f5f5f5; padding: 15px; border: 1px solid #ddd; overflow-x: auto; font-size: 13px; line-height: 1.5;"><code>&lt;?php
// Display tags as pills
if ( function_exists( 'htax_the_term_pills' ) ) {
    htax_the_term_pills( get_the_ID(), 'post_tag', array(
        'before' => '&lt;div class="post-tags"&gt;',
        'after' => '&lt;/div&gt;',
        'separator' => ' ',
        'show_icons' => '', // '' follows Icon Display; or 'always', 'when_available', 'never'
    ) );
}

// Display categories as pills
if ( function_exists( 'htax_the_term_pills' ) ) {
    htax_the_term_pills( get_the_ID(), 'category', array(
        'before' => '&lt;div class="post-categories"&gt;',
        'after' => '&lt;/div&gt;',
        'separator' => ' ',
    ) );
}
?&gt;</code></pre>

            <h4><?php esc_html_e( 'Display Icons in Term Archives', 'hypertaxonomy' ); ?></h4>
            <p><?php esc_html_e( 'Add this code to your taxonomy.php or archive.php to display the icon for the current term:', 'hypertaxonomy' ); ?></p>
            <pre style="background: #f5f5f5; padding: 15px; border: 1px solid #ddd; overflow-x: auto; font-size: 13px; line-height: 1.5;"><code>&lt;?php
// Display icon for current term archive (large size by default)
if ( function_exists( 'htax_the_archive_icon' ) ) {
    echo '&lt;div class="archive-header-icon"&gt;';
    htax_the_archive_icon( 'large', array( 'class' => 'term-archive-icon' ) );
    echo '&lt;/div&gt;';
}
?&gt;</code></pre>

            <h4><?php esc_html_e( 'Available Functions', 'hypertaxonomy' ); ?></h4>
            <ul style="list-style-type: disc; margin-left: 2em;">
                <li><code>htax_the_term_pills( $post_id, $taxonomy, $args )</code> - <?php esc_html_e( 'Output all post terms as styled pills with icons', 'hypertaxonomy' ); ?></li>
                <li><code>htax_get_term_pill( $term, $args )</code> - <?php esc_html_e( 'Get HTML for a single term as a styled pill', 'hypertaxonomy' ); ?></li>
                <li><code>htax_the_archive_icon( $size, $attr )</code> - <?php esc_html_e( 'Output the icon for the current term archive page', 'hypertaxonomy' ); ?></li>
                <li><code>htax_get_the_archive_icon( $size, $attr )</code> - <?php esc_html_e( 'Get the icon HTML for the current term archive page', 'hypertaxonomy' ); ?></li>
                <li><code>htax_get_term_icon_html( $term, $size, $attr )</code> - <?php esc_html_e( 'Get the icon HTML for any specific term', 'hypertaxonomy' ); ?></li>
                <li><code>htax_add_icon_to_term_link( $term_link, $term, $show_icons )</code> - <?php esc_html_e( 'Transform an existing term link into a styled pill', 'hypertaxonomy' ); ?></li>
            </ul>

            <h4><?php esc_html_e( 'Styling Pills', 'hypertaxonomy' ); ?></h4>
            <p><?php esc_html_e( 'Pills automatically inherit border-radius from your icon settings. The border-radius applies to both the icon and the pill container, creating a cohesive visual style. Icons and placeholders have a 1px border that matches their shape.', 'hypertaxonomy' ); ?></p>

            <?php
        elseif ( in_array( $icons_subtab, $sorted_taxonomies, true ) ) :
            // Per-taxonomy icon settings
            $taxonomy = $icons_subtab;
            $tax_obj  = get_taxonomy( $taxonomy );
            if ( ! $tax_obj ) {
                echo '<p>' . esc_html__( 'Invalid taxonomy.', 'hypertaxonomy' ) . '</p>';
                return;
            }

            $icon_settings = htax_get_icon_settings( $taxonomy );
            $enabled       = $icon_settings['enabled'];
            $display       = $icon_settings['display'];
            $width         = $icon_settings['width'];
            $height        = $icon_settings['height'];
            $small_pct     = $icon_settings['small_pct'];
            $medium_pct    = $icon_settings['medium_pct'];
            $border_radius = $icon_settings['border_radius'];
            ?>

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e( 'Icon Uploads', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="htax_settings[icon_settings][<?php echo esc_attr( $icons_subtab ); ?>][enabled]"
                               value="1"
                               <?php checked( $enabled ); ?> />
                        <?php esc_html_e( 'Enable icon uploads', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php
                        printf(
                            /* translators: %s: taxonomy name, plural and lowercase */
                            esc_html__( 'Let users upload, replace and remove icons on the edit screens of %s. When this is off, icons already set still show.', 'hypertaxonomy' ),
                            esc_html( mb_strtolower( $tax_obj->labels->name, 'UTF-8' ) )
                        );
                        ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Icon Dimensions', 'hypertaxonomy' ); ?></th>
                <td>
                    <div style="margin-bottom: 20px;">
                        <label for="htax-icon-width-<?php echo esc_attr( $taxonomy ); ?>" style="display: inline-block; width: 100px;">
                            <?php esc_html_e( 'Width (px):', 'hypertaxonomy' ); ?>
                        </label>
                        <input type="number"
                               id="htax-icon-width-<?php echo esc_attr( $taxonomy ); ?>"
                               name="htax_settings[icon_settings][<?php echo esc_attr( $icons_subtab ); ?>][width]"
                               value="<?php echo esc_attr( $width ); ?>"
                               min="16"
                               max="512"
                               style="width: 80px;" />
                        <span style="margin-left: 20px; color: #666;">
                            <?php esc_html_e( 'Min: 16px, Max: 512px', 'hypertaxonomy' ); ?>
                        </span>
                    </div>

                    <div style="margin-bottom: 15px;">
                        <label for="htax-icon-height-<?php echo esc_attr( $taxonomy ); ?>" style="display: inline-block; width: 100px;">
                            <?php esc_html_e( 'Height (px):', 'hypertaxonomy' ); ?>
                        </label>
                        <input type="number"
                               id="htax-icon-height-<?php echo esc_attr( $taxonomy ); ?>"
                               name="htax_settings[icon_settings][<?php echo esc_attr( $icons_subtab ); ?>][height]"
                               value="<?php echo esc_attr( $height ); ?>"
                               min="16"
                               max="512"
                               style="width: 80px;" />
                        <span style="margin-left: 20px; color: #666;">
                            <?php esc_html_e( 'Min: 16px, Max: 512px', 'hypertaxonomy' ); ?>
                        </span>
                    </div>

                    <div style="margin-bottom: 15px;">
                        <label for="htax-icon-medium-pct-<?php echo esc_attr( $taxonomy ); ?>" style="display: inline-block; width: 150px;">
                            <?php esc_html_e( 'Medium size (%):', 'hypertaxonomy' ); ?>
                        </label>
                        <input type="number"
                               id="htax-icon-medium-pct-<?php echo esc_attr( $taxonomy ); ?>"
                               name="htax_settings[icon_settings][<?php echo esc_attr( $icons_subtab ); ?>][medium_pct]"
                               value="<?php echo esc_attr( $medium_pct ); ?>"
                               min="1"
                               max="99"
                               style="width: 60px;" />
                        <span style="margin-left: 8px; color: #666;"><?php esc_html_e( '% of full size — for lists', 'hypertaxonomy' ); ?></span>
                    </div>

                    <div style="margin-bottom: 20px;">
                        <label for="htax-icon-small-pct-<?php echo esc_attr( $taxonomy ); ?>" style="display: inline-block; width: 150px;">
                            <?php esc_html_e( 'Small size (%):', 'hypertaxonomy' ); ?>
                        </label>
                        <input type="number"
                               id="htax-icon-small-pct-<?php echo esc_attr( $taxonomy ); ?>"
                               name="htax_settings[icon_settings][<?php echo esc_attr( $icons_subtab ); ?>][small_pct]"
                               value="<?php echo esc_attr( $small_pct ); ?>"
                               min="1"
                               max="99"
                               style="width: 60px;" />
                        <span style="margin-left: 8px; color: #666;"><?php esc_html_e( '% of full size — for pills and inline display', 'hypertaxonomy' ); ?></span>
                    </div>

                    <div style="background: #fff3cd; border-left: 4px solid #ffb900; padding: 12px; margin-top: 15px;">
                        <p style="margin: 0; font-weight: 600; color: #856404;">
                            ⚠ <?php esc_html_e( 'Warning:', 'hypertaxonomy' ); ?>
                        </p>
                        <p style="margin: 8px 0 0 0; color: #856404;">
                            <?php esc_html_e( 'Changing icon dimensions will clear all previously assigned icons for this taxonomy, except SVG icons, which scale to any size. Image files will be preserved in the media library, but you will need to re-assign them to terms. Changing medium or small percentages will regenerate those sizes from the existing uploaded icons.', 'hypertaxonomy' ); ?>
                        </p>
                    </div>

                    <p class="description" style="margin-top: 15px;">
                        <?php esc_html_e( 'Upload icons at exactly the full size dimensions shown above (larger images would be cropped). Medium and small sizes are generated automatically at the configured percentages.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Corner Style', 'hypertaxonomy' ); ?></th>
                <td>
                    <fieldset>
                        <legend class="screen-reader-text">
                            <span><?php esc_html_e( 'Icon corner style', 'hypertaxonomy' ); ?></span>
                        </legend>

                        <?php
                        $corner_styles = array(
                            'square'        => __( 'Square (sharp corners)', 'hypertaxonomy' ),
                            'rounded'       => __( 'Rounded (7% radius)', 'hypertaxonomy' ),
                            'extra_rounded' => __( 'Extra Rounded (15% radius)', 'hypertaxonomy' ),
                            'circular'      => __( 'Circular (50% radius)', 'hypertaxonomy' ),
                            'custom'        => __( 'Custom (specify each corner)', 'hypertaxonomy' ),
                        );
                        foreach ( $corner_styles as $style_value => $style_label ) :
                            $style_mb = 'custom' === $style_value ? '12px' : '8px';
                            ?>
                        <label style="display: block; margin-bottom: <?php echo esc_attr( $style_mb ); ?>;">
                            <input type="radio"
                                   name="htax_settings[icon_settings][<?php echo esc_attr( $icons_subtab ); ?>][border_radius][style]"
                                   value="<?php echo esc_attr( $style_value ); ?>"
                                   class="htax-border-style"
                                   <?php checked( $border_radius['style'], $style_value ); ?> />
                            <?php echo esc_html( $style_label ); ?>
                        </label>
                        <?php endforeach; ?>

                        <div id="htax-custom-corners" style="margin-left: 24px; <?php echo 'custom' !== $border_radius['style'] ? 'display:none;' : ''; ?>">
                            <?php
                            $corner_fields = array(
                                'top_left'     => array(
                                    'label' => __( 'Top Left:', 'hypertaxonomy' ),
                                    'id' => 'tl',
                                ),
                                'top_right'    => array(
                                    'label' => __( 'Top Right:', 'hypertaxonomy' ),
                                    'id' => 'tr',
                                ),
                                'bottom_left'  => array(
                                    'label' => __( 'Bottom Left:', 'hypertaxonomy' ),
                                    'id' => 'bl',
                                ),
                                'bottom_right' => array(
                                    'label' => __( 'Bottom Right:', 'hypertaxonomy' ),
                                    'id' => 'br',
                                ),
                            );
                            ?>
                            <table class="htax-corners-table">
                                <?php foreach ( $corner_fields as $corner_key => $corner ) : ?>
                                <tr>
                                    <td style="padding: 8px 12px 8px 0;">
                                        <label for="htax-corner-<?php echo esc_attr( $corner['id'] ); ?>">
                                            <?php echo esc_html( $corner['label'] ); ?>
                                        </label>
                                    </td>
                                    <td style="padding: 8px 0;">
                                        <input type="range"
                                               id="htax-corner-<?php echo esc_attr( $corner['id'] ); ?>"
                                               name="htax_settings[icon_settings][<?php echo esc_attr( $icons_subtab ); ?>][border_radius][<?php echo esc_attr( $corner_key ); ?>]"
                                               min="0"
                                               max="100"
                                               value="<?php echo esc_attr( $border_radius[ $corner_key ] ); ?>"
                                               class="htax-corner-slider"
                                               style="width: 200px; vertical-align: middle;" />
                                        <span class="htax-corner-value" style="margin-left: 12px; min-width: 40px; display: inline-block;">
                                            <?php echo esc_html( $border_radius[ $corner_key ] ); ?>%
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </table>
                            <p class="description" style="margin-top: 8px;">
                                <?php esc_html_e( '0% = sharp corner, 100% = fully rounded (quarter circle)', 'hypertaxonomy' ); ?>
                            </p>
                        </div>

                        <?php
                        // Calculate preview sizes based on actual configured dimensions
                        // Small: 0.5x, Medium: 1x (actual), Large: 2x
                        // Preserves aspect ratio - no artificial minimums/maximums

                        $small_width   = (int) round( $width * $small_pct / 100 );
                        $small_height  = (int) round( $height * $small_pct / 100 );
                        $medium_width  = (int) round( $width * $medium_pct / 100 );
                        $medium_height = (int) round( $height * $medium_pct / 100 );
                        $preview_br    = htax_resolve_border_radius_css( $border_radius );
                        ?>
                        <div id="htax-icon-preview-box" style="margin-top: 20px; padding: 20px; background: #f5f5f5; border-radius: 4px; display: inline-block;">
                            <p style="margin: 0 0 12px 0; font-weight: 600;">
                                <?php esc_html_e( 'Preview:', 'hypertaxonomy' ); ?>
                            </p>
                            <div style="display: flex; gap: 20px; align-items: center;">
                                <div>
                                    <div class="htax-preview-icon htax-preview-small" style="width: <?php echo esc_attr( $small_width ); ?>px; height: <?php echo esc_attr( $small_height ); ?>px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: <?php echo esc_attr( $preview_br ); ?>;"></div>
                                    <p style="margin: 8px 0 0 0; font-size: 11px; color: #666;"><?php /* translators: %1$d: width in pixels, %2$d: height in pixels */ printf( esc_html__( 'Small (%1$d×%2$d)', 'hypertaxonomy' ), absint( $small_width ), absint( $small_height ) ); ?></p>
                                </div>
                                <div>
                                    <div class="htax-preview-icon htax-preview-medium" style="width: <?php echo esc_attr( $medium_width ); ?>px; height: <?php echo esc_attr( $medium_height ); ?>px; background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); border-radius: <?php echo esc_attr( $preview_br ); ?>;"></div>
                                    <p style="margin: 8px 0 0 0; font-size: 11px; color: #666;"><?php /* translators: %1$d: width in pixels, %2$d: height in pixels */ printf( esc_html__( 'Medium (%1$d×%2$d)', 'hypertaxonomy' ), absint( $medium_width ), absint( $medium_height ) ); ?></p>
                                </div>
                                <div>
                                    <div class="htax-preview-icon htax-preview-large" style="width: <?php echo esc_attr( $width ); ?>px; height: <?php echo esc_attr( $height ); ?>px; background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%); border-radius: <?php echo esc_attr( $preview_br ); ?>;"></div>
                                    <p style="margin: 8px 0 0 0; font-size: 11px; color: #666;"><?php /* translators: %1$d: width in pixels, %2$d: height in pixels */ printf( esc_html__( 'Full (%1$d×%2$d)', 'hypertaxonomy' ), absint( $width ), absint( $height ) ); ?></p>
                                </div>
                            </div>
                        </div>
                    </fieldset>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Icon Display', 'hypertaxonomy' ); ?></th>
                <td>
                    <fieldset>
                        <legend class="screen-reader-text">
                            <span><?php esc_html_e( 'When to display icons', 'hypertaxonomy' ); ?></span>
                        </legend>

                        <label style="display: block; margin-bottom: 8px;">
                            <input type="radio"
                                   name="htax_settings[icon_settings][<?php echo esc_attr( $icons_subtab ); ?>][display]"
                                   value="always"
                                   <?php checked( $display, 'always' ); ?> />
                            <?php esc_html_e( 'Always show placeholders', 'hypertaxonomy' ); ?>
                        </label>

                        <label style="display: block; margin-bottom: 8px;">
                            <input type="radio"
                                   name="htax_settings[icon_settings][<?php echo esc_attr( $icons_subtab ); ?>][display]"
                                   value="when_available"
                                   <?php checked( $display, 'when_available' ); ?> />
                            <?php esc_html_e( 'Only when icon exists', 'hypertaxonomy' ); ?>
                        </label>

                        <label style="display: block; margin-bottom: 12px;">
                            <input type="radio"
                                   name="htax_settings[icon_settings][<?php echo esc_attr( $icons_subtab ); ?>][display]"
                                   value="never"
                                   <?php checked( $display, 'never' ); ?> />
                            <?php esc_html_e( 'Never show icons', 'hypertaxonomy' ); ?>
                        </label>
                    </fieldset>

                    <p class="description">
                        <?php esc_html_e( 'Term lists, the search widget and other term displays follow this unless they set their own, for example:', 'hypertaxonomy' ); ?>
                        <br><code>show_icons="always"</code>
                    </p>

                    <div style="margin-top: 15px;">
                        <strong><?php esc_html_e( 'Color Preview:', 'hypertaxonomy' ); ?></strong>
                        <div style="display: flex; gap: 8px; margin-top: 10px; align-items: center;">
                            <?php
                            $colors = array( '#e53935', '#1e88e5', '#43a047', '#fdd835', '#6d4c41' );
                            foreach ( $colors as $color ) :
                                ?>
                                <div class="htax-placeholder-preview" style="width: <?php echo esc_attr( $small_width ); ?>px; height: <?php echo esc_attr( $small_height ); ?>px; background: <?php echo esc_attr( $color ); ?>; border-radius: <?php echo esc_attr( $preview_br ); ?>;"></div>
                            <?php endforeach; ?>
                            <span style="line-height: <?php echo esc_attr( $small_height ); ?>px; margin-left: 5px;">
                                <?php
                                $more = max( 0, HyperTaxonomy_Term_Icons::get_palette_size() - count( $colors ) );
                                printf(
                                    /* translators: %d: number of additional placeholder colors */
                                    esc_html( _n( '+ %d more color', '+ %d more colors', $more, 'hypertaxonomy' ) ),
                                    (int) $more
                                );
                                ?>
                            </span>
                        </div>
                    </div>
                </td>
            </tr>

            <tr>
                <th scope="row">
                    <?php esc_html_e( 'Delete All Icons', 'hypertaxonomy' ); ?>
                </th>
                <td>
                    <button type="button"
                            class="button button-secondary htax-delete-all-icons"
                            data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"
                            data-taxonomy-label="<?php echo esc_attr( $tax_obj->labels->name ); ?>">
                        <?php esc_html_e( 'Delete All Icons for This Taxonomy', 'hypertaxonomy' ); ?>
                    </button>
                    <p class="description">
                        <?php esc_html_e( 'Unassign all icons for this taxonomy and permanently delete their images from the media library. Images that another term or your content uses (featured images, images in posts, the site icon or logo) are kept. This action cannot be undone.', 'hypertaxonomy' ); ?>
                    </p>
                    <div class="htax-delete-icons-status" style="margin-top: 10px;"></div>
                </td>
            </tr>
        </table>

        <?php else : // Requested subtab doesn't have icons enabled or doesn't exist ?>
            <?php ob_start(); ?>
                // Redirect to first available taxonomy with icons or back to general tab
                <?php if ( ! empty( $sorted_taxonomies ) ) : ?>
                window.location.href = '?page=hypertaxonomy&tab=icons&icons_subtab=<?php echo esc_js( $sorted_taxonomies[0] ); ?>';
                <?php else : ?>
                window.location.href = '?page=hypertaxonomy&tab=features';
                <?php endif; ?>
            <?php htax_add_inline_script( 'settings', ob_get_clean() ); ?>
        <?php endif; // End of icon settings conditional ?>

        <?php
        return 'general' !== $icons_subtab; // General subtab is informational only — no save needed
    }

    /**
     * Render Performance tab
     *
     * @since 1.0.0
     */
    private function render_search_tab() {
        $options = $this->get_options();

        // Get current sub-tab
        $search_subtab = isset( $_GET['search_subtab'] ) ? sanitize_key( wp_unslash( $_GET['search_subtab'] ) ) : 'general';

        // Get taxonomies with search enhancement enabled
        $search_taxonomies = htax_get_enabled_taxonomies_with_search();

        // Check if we have custom taxonomies with search enhancement
        $has_custom_flat_search         = false;
        $has_custom_hierarchical_search = false;
        foreach ( $search_taxonomies as $taxonomy ) {
            if ( ! in_array( $taxonomy, array( 'post_tag', 'category' ), true ) ) {
                if ( is_taxonomy_hierarchical( $taxonomy ) ) {
                    $has_custom_hierarchical_search = true;
                } else {
                    $has_custom_flat_search = true;
                }
            }
        }
        ?>
        <input type="hidden" name="htax_settings[_search_tab_present]" value="1" />

        <?php if ( empty( $search_taxonomies ) ) : ?>
            <div class="notice notice-info inline">
                <p>
                    <strong><?php esc_html_e( 'No taxonomies with search enhancement enabled.', 'hypertaxonomy' ); ?></strong>
                </p>
                <p>
                    <?php
                    printf(
                        /* translators: %s: link to Features tab */
                        esc_html__( 'To configure search settings, first enable the "Search enhancement" feature for a taxonomy in the %s.', 'hypertaxonomy' ),
                        '<a href="?page=hypertaxonomy&tab=features">' . esc_html__( 'Features', 'hypertaxonomy' ) . '</a>'
                    );
                    ?>
                </p>
            </div>
            <?php
            return false; // No content to save
            ?>
        <?php else : ?>
        <ul class="htax-search-subtabs">
            <li>
                <a href="?page=hypertaxonomy&tab=search&search_subtab=general"
                   class="<?php echo 'general' === $search_subtab ? 'current' : ''; ?>">
                    <?php esc_html_e( 'General', 'hypertaxonomy' ); ?>
                </a>
            </li>
            <?php
            foreach ( $search_taxonomies as $taxonomy ) :
                $tax_obj = get_taxonomy( $taxonomy );
                if ( ! $tax_obj ) {
                    continue;
                }
                ?>
            <li>
                <a href="?page=hypertaxonomy&tab=search&search_subtab=<?php echo esc_attr( $taxonomy ); ?>"
                   class="<?php echo $search_subtab === $taxonomy ? 'current' : ''; ?>">
                    <?php echo esc_html( $tax_obj->labels->name ); ?>
                </a>
            </li>
            <?php endforeach; ?>
            <?php if ( $has_custom_flat_search ) : ?>
            <li>
                <a href="?page=hypertaxonomy&tab=search&search_subtab=custom_flat"
                   class="<?php echo 'custom_flat' === $search_subtab ? 'current' : ''; ?>">
                    <?php esc_html_e( 'Custom (Flat)', 'hypertaxonomy' ); ?>
                </a>
            </li>
            <?php endif; ?>
            <?php if ( $has_custom_hierarchical_search ) : ?>
            <li>
                <a href="?page=hypertaxonomy&tab=search&search_subtab=custom_hierarchical"
                   class="<?php echo 'custom_hierarchical' === $search_subtab ? 'current' : ''; ?>">
                    <?php esc_html_e( 'Custom (Hierarchical)', 'hypertaxonomy' ); ?>
                </a>
            </li>
            <?php endif; ?>
        </ul>
        <?php endif; ?>

        <?php if ( 'general' === $search_subtab ) : ?>

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e( 'Indexed Post Types', 'hypertaxonomy' ); ?></th>
                <td>
                    <?php
                    $indexed    = htax_get_indexed_post_types();
                    $post_types = get_post_types( array( 'public' => true ), 'objects' );
                    $skip_types = array( 'attachment' );
                    foreach ( $post_types as $pt_slug => $pt_obj ) :
                        if ( in_array( $pt_slug, $skip_types, true ) ) {
                            continue;
                        }
                        ?>
                        <label style="display: block; margin-bottom: 4px;">
                            <input type="checkbox"
                                   name="htax_settings[indexed_post_types][]"
                                   value="<?php echo esc_attr( $pt_slug ); ?>"
                                   <?php checked( in_array( $pt_slug, $indexed, true ) ); ?> />
                            <?php echo esc_html( $pt_obj->labels->singular_name ); ?>
                        </label>
                    <?php endforeach; ?>
                    <p class="description">
                        <?php esc_html_e( 'Post types to include in the HyperTaxonomy search index and term archive features. Defaults to Posts and Pages, matching WordPress native search behavior.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Site Search Integration', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="htax_settings[always_enhance_search]"
                               value="1"
                               <?php checked( ! empty( $options['always_enhance_search'] ) ); ?> />
                        <?php esc_html_e( 'Use PowerSearch for WordPress site search', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Replaces WordPress\'s default search (/?s=…) with the PowerSearch engine on all site searches. Applies relevance scoring, term relationship expansion, and field operators automatically. Disable if using Relevanssi, SearchWP, or another dedicated search plugin for the /?s= role.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Default Match Mode', 'hypertaxonomy' ); ?></th>
                <td>
                    <?php $default_match = htax_get_default_match_mode(); ?>
                    <label style="margin-right: 16px;">
                        <input type="radio"
                               name="htax_settings[default_match_mode]"
                               value="any"
                               <?php checked( $default_match, 'any' ); ?> />
                        <?php esc_html_e( 'Any (OR) — posts matching at least one term are returned; more matches rank higher', 'hypertaxonomy' ); ?>
                    </label><br>
                    <label>
                        <input type="radio"
                               name="htax_settings[default_match_mode]"
                               value="all"
                               <?php checked( $default_match, 'all' ); ?> />
                        <?php esc_html_e( 'All (AND) — posts must contain every search term; consistent with native WordPress search behavior', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Applies to native WordPress search, and to the PowerSearch shortcode and the search widget\'s text field when they have no match= attribute. In All mode the + operator is redundant (every term is already required); only - exclusions and quoted phrases add behavior beyond a plain search.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Term Relationship Expansion', 'hypertaxonomy' ); ?></th>
                <td>
                    <?php
                    $expand_types = htax_get_default_expand_types();
                    ?>
                    <label style="display: block; margin-bottom: 4px;">
                        <input type="checkbox"
                               name="htax_settings[search_expand_types][]"
                               value="container"
                               <?php checked( in_array( 'container', $expand_types, true ) ); ?> />
                        <?php esc_html_e( 'Container (posts tagged with included terms)', 'hypertaxonomy' ); ?>
                    </label>
                    <label style="display: block; margin-bottom: 4px;">
                        <input type="checkbox"
                               name="htax_settings[search_expand_types][]"
                               value="hierarchy"
                               <?php checked( in_array( 'hierarchy', $expand_types, true ) ); ?> />
                        <?php esc_html_e( 'Hierarchy (posts tagged with child terms)', 'hypertaxonomy' ); ?>
                    </label>
                    <label style="display: block; margin-bottom: 4px;">
                        <input type="checkbox"
                               name="htax_settings[search_expand_types][]"
                               value="redirect_target"
                               <?php checked( in_array( 'redirect_target', $expand_types, true ) ); ?> />
                        <?php esc_html_e( 'Redirects (posts tagged with redirecting terms)', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Which relationship types are included when expanding a search term beyond its direct posts. Direct matches are always included. These defaults apply to PowerSearch and search widgets; individual field shortcodes can override with the expand= attribute.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Search Result Order', 'hypertaxonomy' ); ?></th>
                <td>
                    <input type="text"
                           name="htax_settings[enhanced_search_orderby]"
                           value="<?php echo esc_attr( $options['enhanced_search_orderby'] ); ?>"
                           class="regular-text"
                           placeholder="<?php echo esc_attr( HTAX_DEFAULT_ORDERBY ); ?>" />
                    <p class="description">
                        <?php esc_html_e( 'Default sort order for enhanced search: relevance:desc,date:desc', 'hypertaxonomy' ); ?><br/>
                        <?php esc_html_e( 'Valid fields: relevance, date, modified, title, author, comment_count, last_comment, last_activity, ID', 'hypertaxonomy' ); ?><br/>
                        <?php esc_html_e( 'Valid orders: asc, desc (defaults to desc if omitted)', 'hypertaxonomy' ); ?><br/>
                        <?php esc_html_e( 'Examples: "date:desc,title:asc", "comment_count:desc", "modified:desc"', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>


            <tr>
                <th scope="row"><?php esc_html_e( 'Content Relevance Weights', 'hypertaxonomy' ); ?></th>
                <td>
                    <table class="htax-relevance-table">
                        <tr>
                            <td><?php esc_html_e( 'Title match:', 'hypertaxonomy' ); ?></td>
                            <td>
                                <input type="number"
                                       name="htax_settings[relevance_multipliers][title]"
                                       value="<?php echo esc_attr( $options['relevance_multipliers']['title'] ); ?>"
                                       min="0" max="1" step="0.05" style="width: 60px;" />
                            </td>
                        </tr>
                        <tr>
                            <td><?php esc_html_e( 'Content match:', 'hypertaxonomy' ); ?></td>
                            <td>
                                <input type="number"
                                       name="htax_settings[relevance_multipliers][content]"
                                       value="<?php echo esc_attr( $options['relevance_multipliers']['content'] ); ?>"
                                       min="0" max="1" step="0.05" style="width: 60px;" />
                            </td>
                        </tr>
                        <tr>
                            <td><?php esc_html_e( 'Excerpt match:', 'hypertaxonomy' ); ?></td>
                            <td>
                                <input type="number"
                                       name="htax_settings[relevance_multipliers][excerpt]"
                                       value="<?php echo esc_attr( $options['relevance_multipliers']['excerpt'] ); ?>"
                                       min="0" max="1" step="0.05" style="width: 60px;" />
                            </td>
                        </tr>
                    </table>
                    <p class="description">
                        <?php esc_html_e( 'These weights multiply keyword matches in each post field when PowerSearch, site search, or a post list with keywords ranks results by relevance. Weight values range from 0 to 1.0. Higher values give more importance to matches in that field.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>
            
            <tr>
                <th scope="row"><?php esc_html_e( 'Rate Limiting', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <?php esc_html_e( 'Requests per minute:', 'hypertaxonomy' ); ?>
                        <input type="number" 
                               name="htax_settings[rate_limit]" 
                               value="<?php echo esc_attr( $options['rate_limit'] ); ?>" 
                               min="10" max="100" style="width: 60px;" />
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Limit PowerSearch and search widget requests per minute, for each logged-in user and each visitor IP address (10–100).', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>
            
            <tr>
                <th scope="row"><?php esc_html_e( 'Third-Party Query Expansion', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="htax_settings[expand_secondary_queries]"
                               value="1"
                               <?php checked( ! empty( $options['expand_secondary_queries'] ) ); ?> />
                        <?php esc_html_e( 'Expand secondary queries from third-party plugins', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'When enabled, single-term taxonomy queries issued by facet plugins, WooCommerce layered navigation, page builders, and other third-party plugins are automatically expanded to include HyperTaxonomy inclusions. Also adjusts term counts shown in facet widgets to reflect the expanded post set. Disable if a specific plugin conflicts.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <?php
            // Strength model selection, coverage, and maintenance. The coverage and
            // maintenance rows render one panel per model; JS shows the panel of the
            // model chosen in the dropdown. Models that are no longer registered but
            // still have stored scores are listed as inactive so their scores can be
            // cleared; choosing one is never saved (see sanitize_settings()).
            $strength_models = htax_get_strength_models();
            foreach ( htax_get_stored_strength_models() as $stored_key ) {
                if ( ! isset( $strength_models[ $stored_key ] ) ) {
                    $strength_models[ $stored_key ] = array(
                        'label'       => $stored_key,
                        'description' => '',
                        'inactive'    => true,
                    );
                }
            }
            $selected_model    = htax_get_strength_model();
            $saved_model       = (string) $options['strength_model'];
            $external_coverage = array();
            foreach ( $strength_models as $model_key => $model_args ) {
                if ( HTAX_DEFAULT_STRENGTH_MODEL === $model_key ) {
                    continue;
                }
                $by_taxonomy                     = htax_get_strength_model_coverage( $model_key );
                $external_coverage[ $model_key ] = array(
                    'by_taxonomy' => $by_taxonomy,
                    'scored'      => (int) array_sum( wp_list_pluck( $by_taxonomy, 'scored' ) ),
                    'total'       => (int) array_sum( wp_list_pluck( $by_taxonomy, 'total' ) ),
                );
            }
            $panel_style = function ( $model_key ) use ( $selected_model ) {
                return $model_key === $selected_model ? '' : 'display:none;';
            };
    ?>
            <tr>
                <th scope="row"><label for="htax-strength-model"><?php esc_html_e( 'Strength Model', 'hypertaxonomy' ); ?></label></th>
                <td>
                    <select name="htax_settings[strength_model]" id="htax-strength-model" <?php disabled( count( $strength_models ) < 2 ); ?>>
                        <?php
                        foreach ( $strength_models as $model_key => $model_args ) :
                            $label = $model_args['label'];
                            if ( ! empty( $model_args['inactive'] ) ) {
                                $label = sprintf(
                                    /* translators: %s: strength model key */
                                    __( '%s — inactive, stored scores only', 'hypertaxonomy' ),
                                    $label
                                );
                            } elseif ( isset( $external_coverage[ $model_key ] ) ) {
                                $cov   = $external_coverage[ $model_key ];
                                $label = sprintf(
                                    /* translators: 1: strength model name, 2: percentage of post-term pairs scored */
                                    __( '%1$s — %2$d%% scored', 'hypertaxonomy' ),
                                    $label,
                                    $cov['total'] > 0 ? (int) floor( $cov['scored'] / $cov['total'] * 100 ) : 0
                                );
                            }
                            ?>
                            <option value="<?php echo esc_attr( $model_key ); ?>" <?php selected( $selected_model, $model_key ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php // Set to 1 by JS when the dropdown changes; an untouched dropdown never changes the saved selection. ?>
                    <input type="hidden" name="htax_settings[strength_model_changed]" id="htax-strength-model-changed" value="0" />
                    <?php if ( $saved_model !== $selected_model ) : ?>
                        <p class="description" style="color:#996800;">
                            <?php
                            echo esc_html( sprintf(
                                /* translators: %s: strength model key */
                                __( 'The selected model "%s" is inactive (its plugin may be deactivated), so the built-in model is in use. It takes effect again when its plugin is reactivated.', 'hypertaxonomy' ),
                                $saved_model
                            ) );
                            ?>
                        </p>
                    <?php endif; ?>
                    <p class="description">
                        <?php esc_html_e( 'Which model\'s term strengths (how central each term is to a post) rank term-based search results and related posts. Other plugins can provide models. A provider\'s model can only be selected once it has scored every post–term pair; while it is selected, pairs it hasn\'t scored yet don\'t contribute to term-based ranking. Relevance weights apply to every model.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Index Coverage', 'hypertaxonomy' ); ?></th>
                <td>
                    <div class="htax-strength-model-panel" data-model="<?php echo esc_attr( HTAX_DEFAULT_STRENGTH_MODEL ); ?>" style="<?php echo esc_attr( $panel_style( HTAX_DEFAULT_STRENGTH_MODEL ) ); ?>">
                    <?php
                    global $wpdb;
                    $indexed_types     = htax_get_indexed_post_types();
                    $type_placeholders = implode( ',', array_fill( 0, count( $indexed_types ), '%s' ) );
                    $eligible          = (int) $wpdb->get_var( $wpdb->prepare(
                        "SELECT COUNT(*) FROM {$wpdb->posts}
                         WHERE post_status = 'publish' AND post_type IN ({$type_placeholders})",
                        ...$indexed_types
                    ) );
                    $indexed           = (int) $wpdb->get_var(
                        "SELECT COUNT(*) FROM {$wpdb->prefix}htax_post_text
                         WHERE post_status = 'publish'"
                    );
                    $term_rows         = (int) $wpdb->get_var( $wpdb->prepare(
                        "SELECT COUNT(*) FROM {$wpdb->prefix}htax_search_terms WHERE model = %s",
                        HTAX_DEFAULT_STRENGTH_MODEL
                    ) );
                    // Directly assigned post–term pairs per taxonomy — the same measure the
                    // external models' panels report coverage against.
                    $pairs_by_taxonomy = $wpdb->get_results( $wpdb->prepare(
                        "SELECT taxonomy, COUNT(*) AS pairs FROM {$wpdb->prefix}htax_search_terms
                         WHERE model = %s AND relationship_type = 'direct'
                         GROUP BY taxonomy ORDER BY taxonomy",
                        HTAX_DEFAULT_STRENGTH_MODEL
                    ) );
                    $total_pairs       = (int) array_sum( wp_list_pluck( (array) $pairs_by_taxonomy, 'pairs' ) );
                    $missing           = max( 0, $eligible - $indexed );
                    $pct               = $eligible > 0 ? (int) floor( $indexed / $eligible * 100 ) : 100;
                    $color             = 0 === $missing ? '#46b450' : ( $missing < 10 ? '#ffb900' : '#d63638' );
                    ?>
                    <span style="color:<?php echo esc_attr( $color ); ?>; font-weight:600;">
                        <?php echo esc_html( number_format_i18n( $indexed ) ); ?> / <?php echo esc_html( number_format_i18n( $eligible ) ); ?>
                        <?php /* translators: %d: percentage of posts indexed */ echo esc_html( sprintf( __( 'posts indexed (%d%%)', 'hypertaxonomy' ), $pct ) ); ?>
                    </span>
                    <br><span style="font-weight:600;">
                        <?php
                        echo esc_html( sprintf(
                            /* translators: 1: number of post-term pairs, 2: number of rows in the term relationship index */
                            _n( '%1$s post–term pair (%2$s index rows)', '%1$s post–term pairs (%2$s index rows)', $total_pairs, 'hypertaxonomy' ),
                            number_format_i18n( $total_pairs ),
                            number_format_i18n( $term_rows )
                        ) );
                        ?>
                    </span>
                    <?php
                    foreach ( (array) $pairs_by_taxonomy as $pairs_row ) :
                        $pairs_tax_obj = get_taxonomy( $pairs_row->taxonomy );
                        ?>
                        <br><span style="color:#666;font-size:12px;">
                            <?php
                            echo esc_html( sprintf(
                                /* translators: 1: taxonomy name, 2: number of post-term pairs */
                                __( '%1$s: %2$s', 'hypertaxonomy' ),
                                $pairs_tax_obj ? $pairs_tax_obj->labels->name : $pairs_row->taxonomy,
                                number_format_i18n( (int) $pairs_row->pairs )
                            ) );
                            ?>
                        </span>
                    <?php endforeach; ?>
                    <?php if ( $missing > 0 ) : ?>
                        <br><span style="color:#d63638;">
                            <?php
                            echo esc_html( sprintf(
                                /* translators: %d: number of posts */
                                _n( '%d post is missing from the index — rebuild to include it.', '%d posts are missing from the index — rebuild to include them.', $missing, 'hypertaxonomy' ),
                                $missing
                            ) );
                            ?>
                        </span>
                    <?php endif; ?>
                    </div>

                    <?php
                    foreach ( $external_coverage as $model_key => $cov ) :
                        $unscored  = max( 0, $cov['total'] - $cov['scored'] );
                        $model_pct = $cov['total'] > 0 ? (int) floor( $cov['scored'] / $cov['total'] * 100 ) : 0;
                        $color     = 0 === $unscored && $cov['total'] > 0 ? '#46b450' : '#d63638';
                        ?>
                        <div class="htax-strength-model-panel" data-model="<?php echo esc_attr( $model_key ); ?>" style="<?php echo esc_attr( $panel_style( $model_key ) ); ?>">
                            <span style="color:<?php echo esc_attr( $color ); ?>; font-weight:600;">
                                <?php
                                echo esc_html( sprintf(
                                    /* translators: 1: scored post-term pairs, 2: total post-term pairs, 3: percentage */
                                    __( '%1$s / %2$s post–term pairs scored (%3$d%%)', 'hypertaxonomy' ),
                                    number_format_i18n( $cov['scored'] ),
                                    number_format_i18n( $cov['total'] ),
                                    $model_pct
                                ) );
                                ?>
                            </span>
                            <?php
                            foreach ( $cov['by_taxonomy'] as $cov_taxonomy => $counts ) :
                                $cov_tax_obj = get_taxonomy( $cov_taxonomy );
                                ?>
                                <br><span style="color:#666;font-size:12px;">
                                    <?php
                                    echo esc_html( sprintf(
                                        /* translators: 1: taxonomy name, 2: scored pairs, 3: total pairs */
                                        __( '%1$s: %2$s / %3$s', 'hypertaxonomy' ),
                                        $cov_tax_obj ? $cov_tax_obj->labels->name : $cov_taxonomy,
                                        number_format_i18n( $counts['scored'] ),
                                        number_format_i18n( $counts['total'] )
                                    ) );
                                    ?>
                                </span>
                            <?php endforeach; ?>
                            <?php if ( $unscored > 0 ) : ?>
                                <br><span style="color:#d63638;">
                                    <?php
                                    echo esc_html( sprintf(
                                        /* translators: %s: number of unscored post-term pairs */
                                        _n( '%s post–term pair is not scored yet.', '%s post–term pairs are not scored yet.', $unscored, 'hypertaxonomy' ),
                                        number_format_i18n( $unscored )
                                    ) );
                                    ?>
                                    <?php if ( ! empty( $strength_models[ $model_key ]['inactive'] ) ) : ?>
                                        <?php esc_html_e( 'This model is inactive and can\'t be selected.', 'hypertaxonomy' ); ?>
                                    <?php elseif ( $model_key !== $selected_model ) : ?>
                                        <?php esc_html_e( 'This model can be selected once every pair is scored.', 'hypertaxonomy' ); ?>
                                    <?php else : ?>
                                        <?php esc_html_e( 'Unscored pairs don\'t contribute to term-based ranking until the provider scores them.', 'hypertaxonomy' ); ?>
                                    <?php endif; ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Index Rebuild', 'hypertaxonomy' ); ?></th>
                <td>
                    <div class="htax-strength-model-panel" data-model="<?php echo esc_attr( HTAX_DEFAULT_STRENGTH_MODEL ); ?>" style="<?php echo esc_attr( $panel_style( HTAX_DEFAULT_STRENGTH_MODEL ) ); ?>">
                        <button type="button" class="button" id="htax-rebuild-index">
                            <?php esc_html_e( 'Rebuild Search Index', 'hypertaxonomy' ); ?>
                        </button>
                        <div id="htax-rebuild-progress" style="display:none;max-width:500px;margin-top:8px;">
                            <div style="background:#e0e0e0;border-radius:4px;height:20px;overflow:hidden">
                                <div id="htax-rebuild-bar" style="background:#2271b1;height:100%;width:0%;transition:width .3s" aria-valuenow="0"></div>
                            </div>
                            <p id="htax-rebuild-label" style="margin:4px 0 0 0;font-size:12px;color:#666">0%</p>
                        </div>
                        <p class="description">
                            <?php esc_html_e( 'Rebuild the search index if results seem incorrect.', 'hypertaxonomy' ); ?>
                        </p>
                    </div>

                    <?php foreach ( $external_coverage as $model_key => $cov ) : ?>
                        <div class="htax-strength-model-panel" data-model="<?php echo esc_attr( $model_key ); ?>" style="<?php echo esc_attr( $panel_style( $model_key ) ); ?>">
                            <button type="button" class="button htax-clear-strength-model" data-model="<?php echo esc_attr( $model_key ); ?>">
                                <?php esc_html_e( 'Clear Scores', 'hypertaxonomy' ); ?>
                            </button>
                            <span class="htax-clear-strength-model-status" style="margin-left:8px;"></span>
                            <p class="description">
                                <?php
                                echo esc_html( sprintf(
                                    /* translators: %s: strength model name */
                                    __( 'Scores for "%s" are produced by the plugin that provides this model, so HyperTaxonomy can\'t rebuild them — to rescore posts, use that plugin\'s own tools. Clear Scores removes every score stored for this model; if it is the selected strength model, the selection switches back to the built-in model.', 'hypertaxonomy' ),
                                    $strength_models[ $model_key ]['label']
                                ) );
                                ?>
                            </p>
                        </div>
                    <?php endforeach; ?>
                </td>
            </tr>
        </table>

            <?php
        elseif ( in_array( $search_subtab, $search_taxonomies, true ) ) :
            // Per-taxonomy relevance weights sub-tab
            $taxonomy = $search_subtab;
            $tax_obj  = get_taxonomy( $taxonomy );
            if ( ! $tax_obj ) {
                echo '<p>' . esc_html__( 'Invalid taxonomy.', 'hypertaxonomy' ) . '</p>';
                return;
            }
            ?>

        <table class="form-table" role="presentation">
            <?php
            if ( htax_taxonomy_has_feature( $taxonomy, 'redirects' ) && htax_taxonomy_has_feature( $taxonomy, 'search_enhancement' ) ) :
                ?>

            <tr>
                <th scope="row"><?php esc_html_e( 'Relevance Weights', 'hypertaxonomy' ); ?></th>
                <td>
                    <p class="description" style="margin-top: 0;">
                        <?php
                        printf(
                            /* translators: %s: taxonomy name, plural and lowercase */
                            esc_html__( 'Configure how much weight to give to %s matches in search results.', 'hypertaxonomy' ),
                            esc_html( mb_strtolower( $tax_obj->labels->name, 'UTF-8' ) )
                        );
                        ?>
                    </p>
                    <?php
                    $is_hierarchical        = is_taxonomy_hierarchical( $taxonomy );
                    $has_term_relationships = htax_taxonomy_has_feature( $taxonomy, 'term_relationships' );
                    $has_term_groups        = htax_taxonomy_has_feature( $taxonomy, 'group_assignment' );
                    $has_redirects          = htax_taxonomy_has_feature( $taxonomy, 'redirects' );
                    $is_core_taxonomy       = in_array( $taxonomy, array( 'post_tag', 'category' ), true );
                    $show_text_column       = $is_core_taxonomy; // Only show name/description weight columns for core taxonomies

                    $tax_weights       = htax_get_relevance_weights( $taxonomy );
                    $use_description   = $tax_weights['use_description'];
                    $direct_weights    = $tax_weights['direct'];
                    $hierarchy_weights = $tax_weights['hierarchy'] ?? array();
                    $container_weights = $tax_weights['container'];
                    $redirect_weights  = $tax_weights['redirect'];
                    ?>
                    <p>
                        <label>
                            <input type="checkbox"
                                   id="htax-use-desc-<?php echo esc_attr( $taxonomy ); ?>"
                                   name="htax_settings[relevance_multipliers][taxonomies][<?php echo esc_attr( $taxonomy ); ?>][use_description]"
                                   value="1"
                                   <?php checked( $use_description ); ?> />
                            <?php esc_html_e( 'Match term descriptions in PowerSearch', 'hypertaxonomy' ); ?>
                        </label>
                    </p>
                    <table class="htax-relevance-table" style="border-collapse: collapse;">
                        <thead>
                            <tr>
                                <th style="text-align: left; padding: 8px; border-bottom: 2px solid #ddd;"><?php esc_html_e( 'Match Type', 'hypertaxonomy' ); ?></th>
                                <th style="text-align: left; padding: 8px; border-bottom: 2px solid #ddd;"><?php esc_html_e( 'Explicit Selection', 'hypertaxonomy' ); ?></th>
                                <?php if ( $show_text_column ) : ?>
                                <th style="text-align: left; padding: 8px; border-bottom: 2px solid #ddd;"><?php esc_html_e( 'Name Match', 'hypertaxonomy' ); ?></th>
                                <th class="htax-desc-col" style="text-align: left; padding: 8px; border-bottom: 2px solid #ddd;<?php echo $use_description ? '' : ' display:none;'; ?>"><?php esc_html_e( 'Description Match', 'hypertaxonomy' ); ?></th>
                                <?php endif; ?>
                                <th style="text-align: left; padding: 8px; border-bottom: 2px solid #ddd;"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- Direct assignment -->
                            <tr>
                                <td style="padding: 8px; font-weight: 600;"><?php esc_html_e( 'Direct assignment', 'hypertaxonomy' ); ?></td>
                                <td style="padding: 8px;">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][taxonomies][<?php echo esc_attr( $taxonomy ); ?>][direct][explicit]"
                                           value="<?php echo esc_attr( $direct_weights['explicit'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <?php if ( $show_text_column ) : ?>
                                <td style="padding: 8px;">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][taxonomies][<?php echo esc_attr( $taxonomy ); ?>][direct][text]"
                                           value="<?php echo esc_attr( $direct_weights['text'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td class="htax-desc-col" style="padding: 8px;<?php echo $use_description ? '' : ' display:none;'; ?>">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][taxonomies][<?php echo esc_attr( $taxonomy ); ?>][direct][description]"
                                           value="<?php echo esc_attr( $direct_weights['description'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <?php endif; ?>
                                <td style="padding: 8px;" class="description">
                                    <?php esc_html_e( 'Term directly assigned to post', 'hypertaxonomy' ); ?>
                                </td>
                            </tr>

                            <!-- Hierarchy tier (hierarchical taxonomies only) -->
                            <?php if ( $is_hierarchical ) : ?>
                            <tr>
                                <td style="padding: 8px; font-weight: 600;"><?php esc_html_e( 'Child term', 'hypertaxonomy' ); ?></td>
                                <td style="padding: 8px;">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][taxonomies][<?php echo esc_attr( $taxonomy ); ?>][hierarchy][explicit]"
                                           value="<?php echo esc_attr( $hierarchy_weights['explicit'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <?php if ( $show_text_column ) : ?>
                                <td style="padding: 8px;">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][taxonomies][<?php echo esc_attr( $taxonomy ); ?>][hierarchy][text]"
                                           value="<?php echo esc_attr( $hierarchy_weights['text'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td class="htax-desc-col" style="padding: 8px;<?php echo $use_description ? '' : ' display:none;'; ?>">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][taxonomies][<?php echo esc_attr( $taxonomy ); ?>][hierarchy][description]"
                                           value="<?php echo esc_attr( $hierarchy_weights['description'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <?php endif; ?>
                                <td style="padding: 8px;" class="description">
                                    <?php esc_html_e( 'Child term via WordPress hierarchy', 'hypertaxonomy' ); ?>
                                </td>
                            </tr>
                            <?php endif; ?>

                            <!-- Container tier -->
                            <tr>
                                <td style="padding: 8px; font-weight: 600;"><?php esc_html_e( 'Non-transitive inclusion', 'hypertaxonomy' ); ?></td>
                                <td style="padding: 8px;">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][taxonomies][<?php echo esc_attr( $taxonomy ); ?>][container][explicit]"
                                           value="<?php echo esc_attr( $container_weights['explicit'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;"
                                           <?php echo $has_term_relationships ? '' : 'disabled'; ?> />
                                    <?php if ( ! $has_term_relationships ) : ?>
                                        <span style="color: #dc3232; margin-left: 5px;">✗</span>
                                    <?php endif; ?>
                                </td>
                                <?php if ( $show_text_column ) : ?>
                                <td style="padding: 8px;">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][taxonomies][<?php echo esc_attr( $taxonomy ); ?>][container][text]"
                                           value="<?php echo esc_attr( $container_weights['text'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;"
                                           <?php echo $has_term_relationships ? '' : 'disabled'; ?> />
                                    <?php if ( ! $has_term_relationships ) : ?>
                                        <span style="color: #dc3232; margin-left: 5px;">✗</span>
                                    <?php endif; ?>
                                </td>
                                <td class="htax-desc-col" style="padding: 8px;<?php echo $use_description ? '' : ' display:none;'; ?>">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][taxonomies][<?php echo esc_attr( $taxonomy ); ?>][container][description]"
                                           value="<?php echo esc_attr( $container_weights['description'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;"
                                           <?php echo $has_term_relationships ? '' : 'disabled'; ?> />
                                    <?php if ( ! $has_term_relationships ) : ?>
                                        <span style="color: #dc3232; margin-left: 5px;">✗</span>
                                    <?php endif; ?>
                                </td>
                                <?php endif; ?>
                                <td style="padding: 8px;" class="description">
                                    <?php
                                    esc_html_e( 'Term that the selected or text-matched term includes', 'hypertaxonomy' );
                                    if ( ! $has_term_relationships ) {
                                        echo ' <em style="color: #dc3232;">' . esc_html__( '(Enable Inclusion/Container relationships to use)', 'hypertaxonomy' ) . '</em>';
                                    }
                                    ?>
                                </td>
                            </tr>

                            <!-- Redirect tier (if redirects enabled) -->
                            <?php if ( $has_redirects ) : ?>
                            <tr>
                                <td style="padding: 8px; font-weight: 600;"><?php esc_html_e( 'Redirect target', 'hypertaxonomy' ); ?></td>
                                <td style="padding: 8px;">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][taxonomies][<?php echo esc_attr( $taxonomy ); ?>][redirect][explicit]"
                                           value="<?php echo esc_attr( $redirect_weights['explicit'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <?php if ( $show_text_column ) : ?>
                                <td style="padding: 8px;">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][taxonomies][<?php echo esc_attr( $taxonomy ); ?>][redirect][text]"
                                           value="<?php echo esc_attr( $redirect_weights['text'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td class="htax-desc-col" style="padding: 8px;<?php echo $use_description ? '' : ' display:none;'; ?>">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][taxonomies][<?php echo esc_attr( $taxonomy ); ?>][redirect][description]"
                                           value="<?php echo esc_attr( $redirect_weights['description'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <?php endif; ?>
                                <td style="padding: 8px;" class="description">
                                    <?php esc_html_e( 'Term that redirects to the selected or text-matched term', 'hypertaxonomy' ); ?>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    <p class="description" style="margin-top: 12px;">
                        <strong><?php esc_html_e( 'Explicit Selection:', 'hypertaxonomy' ); ?></strong> <?php esc_html_e( 'The user selects the term in a search widget.', 'hypertaxonomy' ); ?><br>
                        <?php if ( $show_text_column ) : ?>
                        <strong><?php esc_html_e( 'Name Match:', 'hypertaxonomy' ); ?></strong> <?php esc_html_e( 'Search text matches the term name.', 'hypertaxonomy' ); ?><br>
                        <strong><?php esc_html_e( 'Description Match:', 'hypertaxonomy' ); ?></strong> <?php esc_html_e( 'Search text matches the term description (only when "Match term descriptions" is checked above).', 'hypertaxonomy' ); ?><br>
                        <?php else : ?>
                        <em><?php esc_html_e( 'Note: Name match and description match weights for custom taxonomies are configured in the "Custom (Flat)" and "Custom (Hierarchical)" tabs.', 'hypertaxonomy' ); ?></em><br>
                        <?php endif; ?>
                        <?php esc_html_e( 'Weight values range from 0 to 1.0. Higher values give more relevance. Use lower weights for indirect relationships. Setting a weight to 0 will effectively exclude that relationship type from search results (score of 0).', 'hypertaxonomy' ); ?><br>
                        <strong><?php esc_html_e( 'Note:', 'hypertaxonomy' ); ?></strong> <?php esc_html_e( 'Explicit weights for child-term, inclusion, and redirect-target matches (used for taxonomy-filter searches) are stored in the search index; when you save a change, the affected posts are reindexed automatically in the background. Text weights (used for keyword searches) apply immediately.', 'hypertaxonomy' ); ?><br>
                        <strong><?php esc_html_e( 'Text Search Matching:', 'hypertaxonomy' ); ?></strong> <?php esc_html_e( 'Posts are indexed with all their associated terms (direct assignments, hierarchy, inclusions, redirects). When a user searches for text, MySQL\'s FULLTEXT engine matches against all indexed term names and automatically scores higher when the search term appears in multiple places. Our tier weights then multiply these base scores to calculate final relevance.', 'hypertaxonomy' ); ?>
                    </p>
                    <?php if ( $show_text_column ) : ?>
                        <?php ob_start(); ?>
                    (function() {
                        var cb = document.getElementById('htax-use-desc-<?php echo esc_js( $taxonomy ); ?>');
                        if ( ! cb ) { return; }
                        cb.addEventListener('change', function() {
                            var cols = document.querySelectorAll('.htax-relevance-table .htax-desc-col');
                            for (var i = 0; i < cols.length; i++) {
                                cols[i].style.display = this.checked ? '' : 'none';
                            }
                        });
                    })();
                        <?php htax_add_inline_script( 'settings', ob_get_clean() ); ?>
                    <?php endif; ?>
                    <button type="button"
                            class="button htax-reset-weights"
                            data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"
                            data-hierarchical="<?php echo $is_hierarchical ? 'true' : 'false'; ?>"
                            data-inclusion="<?php echo $has_term_relationships ? 'true' : 'false'; ?>"
                            data-tag-groups="<?php echo $has_term_groups ? 'true' : 'false'; ?>"
                            data-show-text="<?php echo $show_text_column ? 'true' : 'false'; ?>"
                            data-defaults="<?php echo esc_attr( wp_json_encode( htax_get_relevance_weights( $taxonomy, array( 'relevance_multipliers' => array( 'custom_taxonomies_text' => $options['relevance_multipliers']['custom_taxonomies_text'] ) ) ) ) ); ?>"
                            style="margin-top: 12px;">
                        <?php esc_html_e( 'Reset to Default Values', 'hypertaxonomy' ); ?>
                    </button>

                </td>
            </tr>
            <?php endif; ?>
        </table>

            <?php
        elseif ( 'custom_flat' === $search_subtab ) :
            // Custom flat taxonomies text match weights
            $cft                      = $options['relevance_multipliers']['custom_taxonomies_text']['flat'];
            $custom_flat_use_desc     = ! empty( $cft['use_description'] );
            $custom_flat_weights      = array_intersect_key( $cft, array_flip( array( 'direct', 'container', 'redirect' ) ) );
            $custom_flat_desc_weights = $cft['description'];
            ?>

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e( 'Text Match Weights', 'hypertaxonomy' ); ?></th>
                <td>
                    <p class="description" style="margin-top: 0;">
                        <?php esc_html_e( 'These weights apply to text search matches for all custom flat (non-hierarchical) taxonomies. For explicit widget selection weights, configure each taxonomy individually in its own tab.', 'hypertaxonomy' ); ?>
                    </p>
                    <p>
                        <label>
                            <input type="checkbox"
                                   id="htax-use-desc-custom-flat"
                                   name="htax_settings[relevance_multipliers][custom_taxonomies_text][flat][use_description]"
                                   value="1"
                                   <?php checked( $custom_flat_use_desc ); ?> />
                            <?php esc_html_e( 'Match term descriptions in PowerSearch', 'hypertaxonomy' ); ?>
                        </label>
                    </p>
                    <table class="htax-relevance-table" style="border-collapse: collapse;">
                        <thead>
                            <tr>
                                <th style="text-align: left; padding: 8px; border-bottom: 2px solid #ddd;"><?php esc_html_e( 'Match Type', 'hypertaxonomy' ); ?></th>
                                <th style="text-align: center; padding: 8px; border-bottom: 2px solid #ddd;"><?php esc_html_e( 'Name Match', 'hypertaxonomy' ); ?></th>
                                <th class="htax-desc-col" style="text-align: center; padding: 8px; border-bottom: 2px solid #ddd;<?php echo $custom_flat_use_desc ? '' : ' display:none;'; ?>"><?php esc_html_e( 'Description Match', 'hypertaxonomy' ); ?></th>
                                <th style="text-align: left; padding: 8px; border-bottom: 2px solid #ddd;"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td style="padding: 8px; font-weight: 600;"><?php esc_html_e( 'Direct assignment', 'hypertaxonomy' ); ?></td>
                                <td style="padding: 8px; text-align: center;">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][custom_taxonomies_text][flat][direct]"
                                           value="<?php echo esc_attr( $custom_flat_weights['direct'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td class="htax-desc-col" style="padding: 8px; text-align: center;<?php echo $custom_flat_use_desc ? '' : ' display:none;'; ?>">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][custom_taxonomies_text][flat][description][direct]"
                                           value="<?php echo esc_attr( $custom_flat_desc_weights['direct'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td style="padding: 8px;" class="description">
                                    <?php esc_html_e( 'Term directly assigned to post', 'hypertaxonomy' ); ?>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px; font-weight: 600;"><?php esc_html_e( 'Non-transitive inclusion', 'hypertaxonomy' ); ?></td>
                                <td style="padding: 8px; text-align: center;">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][custom_taxonomies_text][flat][container]"
                                           value="<?php echo esc_attr( $custom_flat_weights['container'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td class="htax-desc-col" style="padding: 8px; text-align: center;<?php echo $custom_flat_use_desc ? '' : ' display:none;'; ?>">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][custom_taxonomies_text][flat][description][container]"
                                           value="<?php echo esc_attr( $custom_flat_desc_weights['container'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td style="padding: 8px;" class="description">
                                    <?php esc_html_e( 'Term that the selected or text-matched term includes', 'hypertaxonomy' ); ?>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px; font-weight: 600;"><?php esc_html_e( 'Redirect target', 'hypertaxonomy' ); ?></td>
                                <td style="padding: 8px; text-align: center;">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][custom_taxonomies_text][flat][redirect]"
                                           value="<?php echo esc_attr( $custom_flat_weights['redirect'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td class="htax-desc-col" style="padding: 8px; text-align: center;<?php echo $custom_flat_use_desc ? '' : ' display:none;'; ?>">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][custom_taxonomies_text][flat][description][redirect]"
                                           value="<?php echo esc_attr( $custom_flat_desc_weights['redirect'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td style="padding: 8px;" class="description">
                                    <?php esc_html_e( 'Term that redirects to the selected or text-matched term', 'hypertaxonomy' ); ?>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="description" style="margin-top: 12px;">
                        <?php esc_html_e( 'These weights apply globally to all custom flat taxonomies during indexed text search. Explicit selection weights are configured per-taxonomy. The "Match term descriptions" checkbox can be overridden per-taxonomy in each taxonomy\'s own tab.', 'hypertaxonomy' ); ?>
                    </p>
                    <?php ob_start(); ?>
                    (function() {
                        var cb = document.getElementById('htax-use-desc-custom-flat');
                        if ( ! cb ) { return; }
                        cb.addEventListener('change', function() {
                            var cols = document.querySelectorAll('.htax-relevance-table .htax-desc-col');
                            for (var i = 0; i < cols.length; i++) {
                                cols[i].style.display = this.checked ? '' : 'none';
                            }
                        });
                    })();
                    <?php htax_add_inline_script( 'settings', ob_get_clean() ); ?>
                </td>
            </tr>
        </table>

            <?php
        elseif ( 'custom_hierarchical' === $search_subtab ) :
            // Custom hierarchical taxonomies text match weights
            $cht                      = $options['relevance_multipliers']['custom_taxonomies_text']['hierarchical'];
            $custom_hier_use_desc     = ! empty( $cht['use_description'] );
            $custom_hier_weights      = array_intersect_key( $cht, array_flip( array( 'direct', 'hierarchy', 'container', 'redirect' ) ) );
            $custom_hier_desc_weights = $cht['description'];
            ?>

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e( 'Text Match Weights', 'hypertaxonomy' ); ?></th>
                <td>
                    <p class="description" style="margin-top: 0;">
                        <?php esc_html_e( 'These weights apply to text search matches for all custom hierarchical taxonomies. For explicit widget selection weights, configure each taxonomy individually in its own tab.', 'hypertaxonomy' ); ?>
                    </p>
                    <p>
                        <label>
                            <input type="checkbox"
                                   id="htax-use-desc-custom-hier"
                                   name="htax_settings[relevance_multipliers][custom_taxonomies_text][hierarchical][use_description]"
                                   value="1"
                                   <?php checked( $custom_hier_use_desc ); ?> />
                            <?php esc_html_e( 'Match term descriptions in PowerSearch', 'hypertaxonomy' ); ?>
                        </label>
                    </p>
                    <table class="htax-relevance-table" style="border-collapse: collapse;">
                        <thead>
                            <tr>
                                <th style="text-align: left; padding: 8px; border-bottom: 2px solid #ddd;"><?php esc_html_e( 'Match Type', 'hypertaxonomy' ); ?></th>
                                <th style="text-align: center; padding: 8px; border-bottom: 2px solid #ddd;"><?php esc_html_e( 'Name Match', 'hypertaxonomy' ); ?></th>
                                <th class="htax-desc-col" style="text-align: center; padding: 8px; border-bottom: 2px solid #ddd;<?php echo $custom_hier_use_desc ? '' : ' display:none;'; ?>"><?php esc_html_e( 'Description Match', 'hypertaxonomy' ); ?></th>
                                <th style="text-align: left; padding: 8px; border-bottom: 2px solid #ddd;"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td style="padding: 8px; font-weight: 600;"><?php esc_html_e( 'Direct assignment', 'hypertaxonomy' ); ?></td>
                                <td style="padding: 8px; text-align: center;">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][custom_taxonomies_text][hierarchical][direct]"
                                           value="<?php echo esc_attr( $custom_hier_weights['direct'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td class="htax-desc-col" style="padding: 8px; text-align: center;<?php echo $custom_hier_use_desc ? '' : ' display:none;'; ?>">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][custom_taxonomies_text][hierarchical][description][direct]"
                                           value="<?php echo esc_attr( $custom_hier_desc_weights['direct'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td style="padding: 8px;" class="description">
                                    <?php esc_html_e( 'Term directly assigned to post', 'hypertaxonomy' ); ?>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px; font-weight: 600;"><?php esc_html_e( 'Child term', 'hypertaxonomy' ); ?></td>
                                <td style="padding: 8px; text-align: center;">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][custom_taxonomies_text][hierarchical][hierarchy]"
                                           value="<?php echo esc_attr( $custom_hier_weights['hierarchy'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td class="htax-desc-col" style="padding: 8px; text-align: center;<?php echo $custom_hier_use_desc ? '' : ' display:none;'; ?>">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][custom_taxonomies_text][hierarchical][description][hierarchy]"
                                           value="<?php echo esc_attr( $custom_hier_desc_weights['hierarchy'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td style="padding: 8px;" class="description">
                                    <?php esc_html_e( 'Child term via hierarchy', 'hypertaxonomy' ); ?>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px; font-weight: 600;"><?php esc_html_e( 'Non-transitive inclusion', 'hypertaxonomy' ); ?></td>
                                <td style="padding: 8px; text-align: center;">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][custom_taxonomies_text][hierarchical][container]"
                                           value="<?php echo esc_attr( $custom_hier_weights['container'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td class="htax-desc-col" style="padding: 8px; text-align: center;<?php echo $custom_hier_use_desc ? '' : ' display:none;'; ?>">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][custom_taxonomies_text][hierarchical][description][container]"
                                           value="<?php echo esc_attr( $custom_hier_desc_weights['container'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td style="padding: 8px;" class="description">
                                    <?php esc_html_e( 'Term that the selected or text-matched term includes', 'hypertaxonomy' ); ?>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 8px; font-weight: 600;"><?php esc_html_e( 'Redirect target', 'hypertaxonomy' ); ?></td>
                                <td style="padding: 8px; text-align: center;">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][custom_taxonomies_text][hierarchical][redirect]"
                                           value="<?php echo esc_attr( $custom_hier_weights['redirect'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td class="htax-desc-col" style="padding: 8px; text-align: center;<?php echo $custom_hier_use_desc ? '' : ' display:none;'; ?>">
                                    <input type="number"
                                           name="htax_settings[relevance_multipliers][custom_taxonomies_text][hierarchical][description][redirect]"
                                           value="<?php echo esc_attr( $custom_hier_desc_weights['redirect'] ); ?>"
                                           min="0" max="1" step="0.05" style="width: 60px;" />
                                </td>
                                <td style="padding: 8px;" class="description">
                                    <?php esc_html_e( 'Term that redirects to the selected or text-matched term', 'hypertaxonomy' ); ?>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p class="description" style="margin-top: 12px;">
                        <?php esc_html_e( 'These weights apply globally to all custom hierarchical taxonomies during indexed text search. Explicit selection weights are configured per-taxonomy. The "Match term descriptions" checkbox can be overridden per-taxonomy in each taxonomy\'s own tab.', 'hypertaxonomy' ); ?>
                    </p>
                    <?php ob_start(); ?>
                    (function() {
                        var cb = document.getElementById('htax-use-desc-custom-hier');
                        if ( ! cb ) { return; }
                        cb.addEventListener('change', function() {
                            var cols = document.querySelectorAll('.htax-relevance-table .htax-desc-col');
                            for (var i = 0; i < cols.length; i++) {
                                cols[i].style.display = this.checked ? '' : 'none';
                            }
                        });
                    })();
                    <?php htax_add_inline_script( 'settings', ob_get_clean() ); ?>
                </td>
            </tr>
        </table>

        <?php else : // Invalid search subtab - redirect to general ?>
            <?php ob_start(); ?>
                window.location.href = '?page=hypertaxonomy&tab=search&search_subtab=general';
            <?php htax_add_inline_script( 'settings', ob_get_clean() ); ?>
        <?php endif; ?>
        <?php
        return true; // Has content to save
    }


    /**
     * Render the Cache tab: cache durations and the controls to clear each cache.
     *
     * @since 1.0.0
     */
    private function render_cache_tab() {
        $options        = $this->get_options();
        $cache_settings = $options['cache_settings'];
        ?>
        <input type="hidden" name="htax_settings[_cache_tab_present]" value="1" />
        <?php
        $type_nonce = wp_create_nonce( 'htax_clear_cache_type' );
        $type_base  = admin_url( 'options-general.php?page=hypertaxonomy&tab=cache&action=clear_cache_type&_wpnonce=' . $type_nonce . '&cache_type=' );
        ?>
        <h3 style="margin-top:1.5em;"><?php esc_html_e( 'Internal Caches', 'hypertaxonomy' ); ?></h3>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e( 'Cache Durations', 'hypertaxonomy' ); ?></th>
                <td>
                    <table class="htax-cache-table">
                        <tr>
                            <td style="padding-right: 12px;">
                                <?php esc_html_e( 'Search cache:', 'hypertaxonomy' ); ?>
                            </td>
                            <td>
                                <input type="number"
                                       name="htax_settings[cache_settings][search_cache_duration]"
                                       value="<?php echo esc_attr( $cache_settings['search_cache_duration'] ); ?>"
                                       min="60" max="86400" style="width: 80px;" />
                                <?php esc_html_e( 'seconds', 'hypertaxonomy' ); ?>
                            </td>
                            <td style="padding-left: 12px; color: #646970; font-size: 12px;">
                                <?php esc_html_e( 'Contributing-term computation for taxonomy archive pages.', 'hypertaxonomy' ); ?>
                            </td>
                            <td style="padding-left: 12px;">
                                <a href="<?php echo esc_url( $type_base . 'search' ); ?>" class="button button-small"><?php esc_html_e( 'Clear', 'hypertaxonomy' ); ?></a>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding-right: 12px;">
                                <?php esc_html_e( 'Autocomplete cache:', 'hypertaxonomy' ); ?>
                            </td>
                            <td>
                                <input type="number"
                                       name="htax_settings[cache_settings][autocomplete_cache_duration]"
                                       value="<?php echo esc_attr( $cache_settings['autocomplete_cache_duration'] ); ?>"
                                       min="60" max="86400" style="width: 80px;" />
                                <?php esc_html_e( 'seconds', 'hypertaxonomy' ); ?>
                            </td>
                            <td style="padding-left: 12px; color: #646970; font-size: 12px;">
                                <?php esc_html_e( 'Term autocomplete suggestions on term edit screens and the Merge Terms page.', 'hypertaxonomy' ); ?>
                            </td>
                            <td style="padding-left: 12px;">
                                <a href="<?php echo esc_url( $type_base . 'autocomplete' ); ?>" class="button button-small"><?php esc_html_e( 'Clear', 'hypertaxonomy' ); ?></a>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding-right: 12px;">
                                <?php esc_html_e( 'Relationship cache:', 'hypertaxonomy' ); ?>
                            </td>
                            <td>
                                <input type="number"
                                       name="htax_settings[cache_settings][relationship_cache_duration]"
                                       value="<?php echo esc_attr( $cache_settings['relationship_cache_duration'] ); ?>"
                                       min="0" max="2592000" style="width: 80px;" />
                                <?php esc_html_e( 'seconds', 'hypertaxonomy' ); ?>
                            </td>
                            <td style="padding-left: 12px; color: #646970; font-size: 12px;">
                                <?php esc_html_e( 'Inclusions, containers, redirects, hidden terms, group memberships, and custom relationship lookups. 0 = never expire (cleared on save).', 'hypertaxonomy' ); ?>
                            </td>
                            <td style="padding-left: 12px;">
                                <a href="<?php echo esc_url( $type_base . 'relationship' ); ?>" class="button button-small"><?php esc_html_e( 'Clear', 'hypertaxonomy' ); ?></a>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding-right: 12px;">
                                <?php esc_html_e( 'Sticky archive cache:', 'hypertaxonomy' ); ?>
                            </td>
                            <td>
                                <input type="number"
                                       name="htax_settings[cache_settings][sticky_cache_duration]"
                                       value="<?php echo esc_attr( $cache_settings['sticky_cache_duration'] ); ?>"
                                       min="0" max="2592000" style="width: 80px;" />
                                <?php esc_html_e( 'seconds', 'hypertaxonomy' ); ?>
                            </td>
                            <td style="padding-left: 12px; color: #646970; font-size: 12px;">
                                <?php esc_html_e( 'Sticky post lists shown on taxonomy archive pages. 0 = never expire (cleared when pins change).', 'hypertaxonomy' ); ?>
                            </td>
                            <td style="padding-left: 12px;">
                                <a href="<?php echo esc_url( $type_base . 'sticky' ); ?>" class="button button-small"><?php esc_html_e( 'Clear', 'hypertaxonomy' ); ?></a>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding-right: 12px;">
                                <?php esc_html_e( 'Shortcode output cache:', 'hypertaxonomy' ); ?>
                            </td>
                            <td>
                                <input type="number"
                                       name="htax_settings[cache_settings][shortcode_cache_duration]"
                                       value="<?php echo esc_attr( $cache_settings['shortcode_cache_duration'] ); ?>"
                                       min="0" max="2592000" style="width: 80px;" />
                                <?php esc_html_e( 'seconds', 'hypertaxonomy' ); ?>
                            </td>
                            <td style="padding-left: 12px; color: #646970; font-size: 12px;">
                                <?php esc_html_e( '[htax_post_list] and [htax_related_posts] query results (post IDs and totals), cleared when their posts or terms change. 0 = keep them until then (at most 30 days); pages loaded over AJAX are kept a day at most.', 'hypertaxonomy' ); ?>
                            </td>
                            <td style="padding-left: 12px;">
                                <a href="<?php echo esc_url( $type_base . 'shortcode' ); ?>" class="button button-small"><?php esc_html_e( 'Clear', 'hypertaxonomy' ); ?></a>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Clear All Caches', 'hypertaxonomy' ); ?></th>
                <td>
                    <button type="button" class="button button-primary" onclick="if(confirm('<?php esc_attr_e( 'Clear all HyperTaxonomy caches?', 'hypertaxonomy' ); ?>')) { window.location='<?php echo esc_url( wp_nonce_url( admin_url( 'options-general.php?page=hypertaxonomy&tab=cache&action=clear_cache' ), 'htax_clear_cache' ) ); ?>'; }">
                        <?php esc_html_e( 'Clear All', 'hypertaxonomy' ); ?>
                    </button>
                    <p class="description">
                        <?php esc_html_e( 'Clears all HyperTaxonomy transients at once.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

        </table>
        <?php
    }

    /**
     * Render Export / Import tab with its subtabs (Export, Import, Migrate, Sync).
     *
     * @since 1.0.0
     */
    private function render_export_import_tab() {
        $valid_subtabs = array( 'export', 'import', 'migrate', 'sync' );
        $requested     = isset( $_GET['export_import_subtab'] ) ? sanitize_key( wp_unslash( $_GET['export_import_subtab'] ) ) : '';
        $active        = in_array( $requested, $valid_subtabs, true ) ? $requested : 'export';

        $subtabs = array(
            'export'  => __( 'Export', 'hypertaxonomy' ),
            'import'  => __( 'Import', 'hypertaxonomy' ),
            'migrate' => __( 'Migrate', 'hypertaxonomy' ),
            'sync'    => __( 'Sync', 'hypertaxonomy' ),
        );
        ?>
        <ul class="htax-export-import-subtabs">
            <?php foreach ( $subtabs as $subtab_key => $subtab_label ) : ?>
            <li>
                <a href="?page=hypertaxonomy&tab=export-import&export_import_subtab=<?php echo esc_attr( $subtab_key ); ?>"
                   class="<?php echo $active === $subtab_key ? 'current' : ''; ?>">
                    <?php echo esc_html( $subtab_label ); ?>
                </a>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php
        switch ( $active ) {
            case 'export':
                require_once HTAX_PLUGIN_DIR . 'includes/admin/export-ui.php';
                break;
            case 'import':
                require_once HTAX_PLUGIN_DIR . 'includes/admin/import-ui.php';
                break;
            case 'migrate':
                require_once HTAX_PLUGIN_DIR . 'includes/admin/tag-groups-migrate-ui.php';
                break;
            case 'sync':
                require_once HTAX_PLUGIN_DIR . 'includes/admin/tag-groups-sync-ui.php';
                break;
        }
    }

    /**
     * Clear icon metadata for all terms in a taxonomy
     * Note: Does NOT delete the actual image files, only the term meta
     *
     * @since 1.0.0
     */
    private function render_advanced_tab() {
        $options = $this->get_options();
        ?>
        <input type="hidden" name="htax_settings[_advanced_tab_present]" value="1" />
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><?php esc_html_e( 'Terms Menu Position', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="htax_settings[menu_below_posts]"
                               value="1"
                               <?php checked( ! empty( $options['menu_below_posts'] ) ); ?> />
                        <?php esc_html_e( 'Show the Terms menu directly below Posts', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'By default the Terms menu appears after the core WordPress menus, with other plugins. Turn this on if you work with terms as often as with posts.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Concurrent Edit Locking', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="htax_settings[edit_lock_enabled]"
                               value="1"
                               <?php checked( ! empty( $options['edit_lock_enabled'] ) ); ?> />
                        <?php esc_html_e( 'Show a warning when multiple editors edit the same term or relationship type simultaneously', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Uses the WordPress heartbeat API. Disable if this conflicts with another plugin that also hooks into the heartbeat.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Post Editor Term Loading', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="htax_settings[preload_editor_terms]"
                               value="1"
                               <?php checked( ! empty( $options['preload_editor_terms'] ) ); ?> />
                        <?php esc_html_e( 'Pre-load assigned tag data from PHP to avoid per-term REST requests', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'On page load, HyperTaxonomy injects the currently assigned terms into the block editor\'s data store so Gutenberg does not need to fetch each one individually via REST. Uncheck if a plugin adds custom fields to taxonomy terms in the block editor (such as ACF with REST API support) — disabling this allows those fields to be included in the native REST response.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Post Editor Restrictions', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="htax_settings[prevent_tag_creation]"
                               value="1"
                               <?php checked( ! empty( $options['prevent_tag_creation'] ) ); ?> />
                        <?php esc_html_e( 'Disallow creating new tags in post editor', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Editors can only select existing tags in the post editor, not create new ones. Tags can still be created via the Terms admin screens.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Content-Based Tag Suggestions', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               id="htax-content-tag-suggestions"
                               name="htax_settings[content_tag_suggestions]"
                               value="1"
                               <?php checked( ! empty( $options['content_tag_suggestions'] ) ); ?> />
                        <?php esc_html_e( 'Replace "most used tags" suggestions in the post editor with suggestions based on the post content', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Suggests tags whose names match words in the post title, excerpt, or body, ordered by number of matches. Only tags not already assigned to the post are shown.', 'hypertaxonomy' ); ?>
                    </p>

                    <div style="margin-top: 8px;">
                        <label for="htax-ignore-words">
                            <?php esc_html_e( 'Words to ignore:', 'hypertaxonomy' ); ?>
                        </label>
                        <input type="text"
                               id="htax-ignore-words"
                               name="htax_settings[tag_suggestion_ignore_words]"
                               class="regular-text"
                               value="<?php echo esc_attr( $options['tag_suggestion_ignore_words'] ); ?>"
                               placeholder="<?php esc_attr_e( 'e.g. post, page, article, the, a', 'hypertaxonomy' ); ?>"
                               <?php disabled( empty( $options['content_tag_suggestions'] ) ); ?> />
                        <p class="description">
                            <?php esc_html_e( 'Comma-separated. Occurrences of these words are removed from the post text before matching.', 'hypertaxonomy' ); ?>
                        </p>
                    </div>
                    <?php ob_start(); ?>
                    ( function() {
                        var cb    = document.getElementById( 'htax-content-tag-suggestions' );
                        var input = document.getElementById( 'htax-ignore-words' );
                        if ( cb && input ) {
                            cb.addEventListener( 'change', function() {
                                input.disabled = ! this.checked;
                            } );
                        }
                    } )();
                    <?php htax_add_inline_script( 'settings', ob_get_clean() ); ?>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Search Assets', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="htax_settings[always_load_search_assets]"
                               value="1"
                               <?php checked( ! empty( $options['always_load_search_assets'] ) ); ?> />
                        <?php esc_html_e( 'Always load search assets (Search Widget and PowerSearch)', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Enable if using page builders or dynamic content where search shortcodes may be loaded conditionally.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'HyperTaxonomy Presence Header', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="htax_settings[advertise_ht_presence]"
                               value="1"
                               <?php checked( ! empty( $options['advertise_ht_presence'] ) ); ?> />
                        <?php esc_html_e( 'Add X-HyperTaxonomy header to REST API responses', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Peer sites (including TermConnect on remote WordPress installs) use this header to detect HyperTaxonomy and enable scored requests, vocabulary sync, and cross-site term matching. Disable to opt out of being discovered as a vocabulary peer.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Term Inclusion Relationships', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="htax_settings[rest_include_relationship_data]"
                               value="1"
                               <?php checked( ! empty( $options['rest_include_relationship_data'] ) ); ?> />
                        <?php esc_html_e( 'Include term inclusion and synonym relationships in REST term responses', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Exposes inclusion and synonym data for each term. Used by themes and headless clients that display related terms. Disable on sites with deep relationship graphs where REST performance is a concern, or to avoid exposing vocabulary structure publicly. htax_relationships requires Custom Term Relationships and Relationship Types to also be enabled.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Custom Term Relationships and Relationship Types', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="htax_settings[rest_peer_sync_enabled]"
                               value="1"
                               <?php checked( ! empty( $options['rest_peer_sync_enabled'] ) ); ?> />
                        <?php esc_html_e( 'Expose custom relationship type definitions via REST and include custom term relationships in REST term responses', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php
                        printf(
                            wp_kses(
                                /* translators: %s: REST endpoint paths */
                                __( 'Registers <code>GET htax/v1/relationship-types</code> and <code>GET htax/v1/term/{id}/relationships</code>, and adds the <code>htax_relationships</code> field to standard REST term responses. TermConnect uses these to sync custom relationship type definitions and term relationships from peer sites. Private types and remote-delegated types are always excluded regardless of this setting.', 'hypertaxonomy' ),
                                array( 'code' => array() )
                            )
                        );
                        ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Term Meta in REST', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="htax_settings[rest_expose_term_meta]"
                               value="1"
                               <?php checked( ! empty( $options['rest_expose_term_meta'] ) ); ?> />
                        <?php esc_html_e( 'Include the computed term meta keys in REST term responses', 'hypertaxonomy' ); ?>
                    </label>
                    <p class="description">
                        <?php
                        printf(
                            wp_kses(
                                /* translators: 1: example meta keys, 2: REST property name */
                                __( 'Adds the read-only keys that <code>get_term_meta()</code> returns, such as %1$s, to the %2$s object of REST term responses, for plugins and headless front ends that read registered term meta over REST. Off by default: it adds work to every REST term response, and the htax_* REST fields already carry most of the same data. Hidden terms are left out for every viewer. When Term Inclusion Relationships is off, the relationship keys stay out too.', 'hypertaxonomy' ),
                                array( 'code' => array() )
                            ),
                            '<code>htax_includes</code>, <code>htax_groups</code>, <code>htax_icon_url</code>',
                            '<code>meta</code>'
                        );
                        ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Uninstall', 'hypertaxonomy' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox"
                               name="htax_settings[delete_on_uninstall]"
                               value="1"
                               <?php checked( ! empty( $options['delete_on_uninstall'] ) ); ?> />
                        <?php esc_html_e( 'Delete all HyperTaxonomy data when the plugin is deleted', 'hypertaxonomy' ); ?>
                    </label>

                    <p class="description" style="color: #d63638;">
                        <strong><?php esc_html_e( 'Warning:', 'hypertaxonomy' ); ?></strong>
                        <?php esc_html_e( 'This will permanently delete all HyperTaxonomy term data: relationships, groups, redirects, icons, hidden flags, sticky posts and the search index. Settings are removed on uninstall either way.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php esc_html_e( 'Health Check', 'hypertaxonomy' ); ?></th>
                <td>
                    <?php
                    $issues = htax_health_check();
                    if ( empty( $issues ) ) {
                        echo '<p style="color: green;">' . esc_html__( '✓ All systems operational', 'hypertaxonomy' ) . '</p>';
                    } else {
                        echo '<p style="color: orange;">' . esc_html__( '⚠ Issues detected:', 'hypertaxonomy' ) . '</p>';
                        echo '<ul>';
                        foreach ( $issues as $issue ) {
                            echo '<li>' . esc_html( $issue ) . '</li>';
                        }
                        echo '</ul>';
                    }
                    ?>
                    <p class="description">
                        <?php esc_html_e( 'Checks that HyperTaxonomy’s database tables exist and that the Term Groups taxonomy is registered.', 'hypertaxonomy' ); ?>
                    </p>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * Render Term Links tab.
     *
     * @since 1.0.0
     */
    /**
     * Render External Links tab.
     *
     * @since 1.0.0
     */
    public function register_settings() {
        register_setting(
            'htax_settings_group',
            'htax_settings',
            array( $this, 'sanitize_settings' )
        );

        // options.php requires manage_options unless the settings group says otherwise.
        add_filter( 'option_page_capability_htax_settings_group', function () {
            return 'manage_hypertaxonomy_settings';
        } );
    }

    /**
     * Sanitize settings before saving
     *
     * @since 1.0.0
     * @param array $input Submitted settings.
     */
    public function sanitize_settings( $input ) {
        // Each save merges its tab into the stored settings, so two at once (two admins, or a
        // save and another change to the settings) would undo one another. Hold the settings'
        // lock until WordPress writes them, and merge into what is stored now.
        if ( htax_lock_option_until_saved( 'htax_settings' ) ) {
            htax_get_option_fresh( 'htax_settings', array() );
            htax_clear_settings_request_caches();
        }

        // Get existing options first to preserve unchanged values
        $existing = $this->get_options();

        // Start with existing values
        $sanitized = $existing;

        // Sanitize taxonomy settings - only update fields that were actually submitted
        if ( ! empty( $input['_general_tab_present'] ) ) {
            // Only update settings for taxonomies that are present in the form submission
            // Preserve existing values for taxonomies not in this submission

            if ( ! isset( $sanitized['enabled_taxonomies'] ) ) {
                $sanitized['enabled_taxonomies'] = array();
            }
            if ( ! isset( $sanitized['taxonomy_features'] ) ) {
                $sanitized['taxonomy_features'] = array();
            }

            // Get list of taxonomies being edited in this form submission
            $editing_taxonomies = array();
            if ( isset( $input['_editing_taxonomy'] ) ) {
                // Single taxonomy (post_tag or category)
                $editing_taxonomies[] = sanitize_key( $input['_editing_taxonomy'] );
            }
            if ( isset( $input['_editing_taxonomies'] ) && is_array( $input['_editing_taxonomies'] ) ) {
                // Multiple custom taxonomies
                foreach ( $input['_editing_taxonomies'] as $tax ) {
                    $editing_taxonomies[] = sanitize_key( $tax );
                }
            }

            // Determine if we're on the overview subtab
            $is_overview = ! empty( $input['_general_overview_present'] );

            // Process enabled_taxonomies - ONLY if we're on the overview subtab
            // Individual taxonomy subtabs don't have enable/disable checkboxes, only feature checkboxes
            if ( $is_overview ) {
                foreach ( $editing_taxonomies as $taxonomy ) {
                    // If checkbox is present in input, it's checked; otherwise it's unchecked
                    $sanitized['enabled_taxonomies'][ $taxonomy ] = isset( $input['enabled_taxonomies'][ $taxonomy ] ) && ! empty( $input['enabled_taxonomies'][ $taxonomy ] );
                }
            }

            // Sanitize taxonomy features - ONLY if we're NOT on the overview subtab
            // Overview subtab doesn't have feature checkboxes, only enable/disable checkboxes
            if ( ! $is_overview ) {
                foreach ( $editing_taxonomies as $taxonomy ) {
                    // Get submitted features for this taxonomy (might be empty if all unchecked)
                    $features = isset( $input['taxonomy_features'][ $taxonomy ] ) && is_array( $input['taxonomy_features'][ $taxonomy ] )
                    ? $input['taxonomy_features'][ $taxonomy ]
                    : array();

                    // Get feature states (checkboxes not submitted = false)
                    $search_enhancement = ! empty( $features['search_enhancement'] );
                    $icons              = ! empty( $features['icons'] );
                    $visibility         = ! empty( $features['visibility'] );
                    $term_relationships = ! empty( $features['term_relationships'] );
                    $group_assignment   = ! empty( $features['group_assignment'] );
                    $redirects          = ! empty( $features['redirects'] );
                    $customize_archives = ! empty( $features['customize_archives'] );

                    // Check if term_relationships is being re-enabled and has non-zero container weights.
                    $old_term_relationships = isset( $existing['taxonomy_features'][ $taxonomy ]['term_relationships'] ) ? $existing['taxonomy_features'][ $taxonomy ]['term_relationships'] : false;
                    if ( ! $old_term_relationships && $term_relationships ) {
                        $multipliers          = isset( $existing['relevance_multipliers']['taxonomies'][ $taxonomy ] ) ? $existing['relevance_multipliers']['taxonomies'][ $taxonomy ] : array();
                        $has_container_weight = ( isset( $multipliers['container']['explicit'] ) && $multipliers['container']['explicit'] > 0 ) ||
                                           ( isset( $multipliers['container']['text'] ) && $multipliers['container']['text'] > 0 );

                        if ( $has_container_weight ) {
                            add_settings_error(
                            'htax_settings',
                            'htax_term_relationships_reindex_needed',
                            sprintf(
                                /* translators: %s: taxonomy name, plural and lowercase */
                                __( 'Term relationships have been enabled for %s. You may need to rebuild the search index for inclusion/container relationships to be searchable.', 'hypertaxonomy' ),
                                mb_strtolower( get_taxonomy( $taxonomy )->labels->name, 'UTF-8' )
                            ),
                            'warning'
                            );
                        }
                    }

                    // Groups cannot participate in term relationships or be assigned to other groups.
                    if ( HTAX_GROUP_TAXONOMY === $taxonomy ) {
                        $term_relationships = false;
                        $group_assignment   = false;
                        // Note: Groups CAN have redirects, icons, visibility, and archive customization.
                    }

                    $sanitized['taxonomy_features'][ $taxonomy ] = array(
                        'search_enhancement' => $search_enhancement,
                        'icons'              => $icons,
                        'visibility'         => $visibility,
                        'term_relationships' => $term_relationships,
                        'group_assignment'   => $group_assignment,
                        'redirects'          => $redirects,
                        'customize_archives' => $customize_archives,
                        'share_locations'    => ! empty( $features['share_locations'] ),
                    );
                } // end foreach editing_taxonomies
            } // end if not overview
        }

        // Sanitize display settings
        if ( ! empty( $input['_display_tab_present'] ) ) {
            $sanitized['show_contributing_terms'] = ! empty( $input['show_contributing_terms'] );

            // Sanitize template - ensure it contains %s
            // The template is appended directly to the archive title, so a leading space is
            // significant; sanitize_text_field() trims it, so restore one when present.
            $raw_template = isset( $input['contributing_terms_template'] ) ? (string) $input['contributing_terms_template'] : '';
            $template     = sanitize_text_field( $raw_template );
            if ( '' !== $template && preg_match( '/^\s/', $raw_template ) ) {
                $template = ' ' . $template;
            }
            // Without %s, or unchanged from the default, store '' so the translated default applies.
            if ( false === strpos( $template, '%s' ) || htax_get_default_contributing_terms_template() === $template ) {
                $template = '';
            }
            $sanitized['contributing_terms_template'] = $template;

            $valid_visibility                     = array( 'all', 'post_editors', 'none' );
            $sanitized['hidden_terms_visibility'] = isset( $input['hidden_terms_visibility'] ) &&
                in_array( $input['hidden_terms_visibility'], $valid_visibility, true ) ?
                $input['hidden_terms_visibility'] : 'post_editors';

            $sanitized['disable_sticky_styles'] = ! empty( $input['disable_sticky_styles'] );

            // Sanitize max sticky posts - must be between 1 and 100
            $max_sticky                            = isset( $input['max_sticky_posts'] ) ? intval( $input['max_sticky_posts'] ) : 10;
            $max_sticky                            = max( 1, min( 100, $max_sticky ) );
            $sanitized['max_sticky_posts']         = $max_sticky;
            $sanitized['disable_shortcode_styles'] = ! empty( $input['disable_shortcode_styles'] );
            $sanitized['show_archive_description'] = ! empty( $input['show_archive_description'] );
            $sanitized['show_sticky_posts']        = ! empty( $input['show_sticky_posts'] );
        }

        // Sanitize icons - per-taxonomy structure
        if ( ! empty( $input['_icons_tab_present'] ) ) {
            $valid_styles  = array( 'square', 'rounded', 'extra_rounded', 'circular', 'custom' );
            $valid_display = array( 'always', 'when_available', 'never' );

            if ( ! isset( $sanitized['icon_settings'] ) ) {
                $sanitized['icon_settings'] = array();
            }

            $icon_defaults = htax_get_default_icon_settings();

            // Process icon settings for each taxonomy
            if ( isset( $input['icon_settings'] ) && is_array( $input['icon_settings'] ) ) {
                foreach ( $input['icon_settings'] as $taxonomy => $settings ) {
                    $taxonomy = sanitize_key( $taxonomy );

                    if ( ! is_array( $settings ) ) {
                        continue;
                    }

                    // The settings in effect before this save, to detect size changes.
                    $old = htax_get_icon_settings( $taxonomy );

                    // Width and height 16–512 px; small and medium sizes 1–99% of them.
                    $new_width      = isset( $settings['width'] ) ? max( 16, min( 512, intval( $settings['width'] ) ) ) : $icon_defaults['width'];
                    $new_height     = isset( $settings['height'] ) ? max( 16, min( 512, intval( $settings['height'] ) ) ) : $icon_defaults['height'];
                    $new_medium_pct = isset( $settings['medium_pct'] ) ? max( 1, min( 99, intval( $settings['medium_pct'] ) ) ) : $icon_defaults['medium_pct'];
                    $new_small_pct  = isset( $settings['small_pct'] ) ? max( 1, min( 99, intval( $settings['small_pct'] ) ) ) : $icon_defaults['small_pct'];

                    $sanitized['icon_settings'][ $taxonomy ] = array(
                        'enabled'    => ! empty( $settings['enabled'] ),
                        'display'    => in_array( $settings['display'] ?? '', $valid_display, true ) ? $settings['display'] : $icon_defaults['display'],
                        'width'      => $new_width,
                        'height'     => $new_height,
                        'medium_pct' => $new_medium_pct,
                        'small_pct'  => $new_small_pct,
                    );

                    // Check if dimensions changed — clear all icon assignments for this taxonomy
                    $dimensions_changed = false;
                    if ( $old['width'] !== $new_width || $old['height'] !== $new_height ) {
                        $dimensions_changed = true;
                        $svg_kept           = $this->clear_taxonomy_icon_metadata( $taxonomy );
                        $tax_label          = mb_strtolower( get_taxonomy( $taxonomy )->labels->name, 'UTF-8' );

                        add_settings_error(
                            'htax_settings',
                            'htax_icons_cleared',
                            $svg_kept
                                ? sprintf(
                                    /* translators: 1: taxonomy name, plural and lowercase, 2: number of SVG icons */
                                    _n(
                                        'Icon dimensions changed for %1$s. Icons other than SVG have been unassigned (image files preserved). %2$d SVG icon scales to the new size and is still assigned.',
                                        'Icon dimensions changed for %1$s. Icons other than SVG have been unassigned (image files preserved). %2$d SVG icons scale to the new size and are still assigned.',
                                        $svg_kept,
                                        'hypertaxonomy'
                                    ),
                                    $tax_label,
                                    $svg_kept
                                )
                                : sprintf(
                                    /* translators: %s: taxonomy name, plural and lowercase */
                                    __( 'Icon dimensions changed for %s. All icon assignments have been cleared (image files preserved).', 'hypertaxonomy' ),
                                    $tax_label
                                ),
                            'warning'
                        );
                    }

                    // Check if only percentages changed — queue thumbnail regeneration
                    if ( ! $dimensions_changed && ( $old['medium_pct'] !== $new_medium_pct || $old['small_pct'] !== $new_small_pct ) ) {
                        $pending   = htax_get_transient( 'htax_icon_regen_pending' );
                        $pending   = is_array( $pending ) ? $pending : array();
                        $pending[] = $taxonomy;
                        htax_set_transient( 'htax_icon_regen_pending', $pending, 300 );
                    }

                    // Corner radius: a known style, and each corner 0–100.
                    $radius       = is_array( $settings['border_radius'] ?? null ) ? $settings['border_radius'] : array();
                    $new_radius   = $icon_defaults['border_radius'];
                    $radius_style = $radius['style'] ?? '';
                    if ( in_array( $radius_style, $valid_styles, true ) ) {
                        $new_radius['style'] = $radius_style;
                    }
                    foreach ( array( 'top_left', 'top_right', 'bottom_left', 'bottom_right' ) as $corner ) {
                        if ( isset( $radius[ $corner ] ) ) {
                            $new_radius[ $corner ] = max( 0, min( 100, intval( $radius[ $corner ] ) ) );
                        }
                    }
                    $sanitized['icon_settings'][ $taxonomy ]['border_radius'] = $new_radius;
                }
            }
        }

        // Strength model — validated whenever submitted, not only from the Search tab,
        // so code can switch it back with update_option() (e.g. after clearing a model).
        // A provider's model is accepted only once it has full coverage, unless it is
        // already the selected model.
        // The Search tab form also sends strength_model_changed: 0 means the dropdown
        // was left as displayed. It shows the model in effect, which is the built-in
        // model while the saved one is inactive, so saving it unchanged would otherwise
        // replace an inactive provider's selection for good.
        $strength_model_untouched = isset( $input['strength_model_changed'] ) && empty( $input['strength_model_changed'] );
        if ( isset( $input['strength_model'] ) && ! $strength_model_untouched ) {
            $model   = sanitize_text_field( (string) $input['strength_model'] );
            $current = isset( $existing['strength_model'] ) ? (string) $existing['strength_model'] : HTAX_DEFAULT_STRENGTH_MODEL;
            if ( ! isset( htax_get_strength_models()[ $model ] ) ) {
                // Inactive models are listed only so their scores can be cleared.
                $model = $current;
            } elseif ( $model !== $current && ! htax_strength_model_has_full_coverage( $model ) ) {
                add_settings_error(
                    'htax_settings',
                    'htax_strength_model_coverage',
                    sprintf(
                        /* translators: %s: strength model name */
                        __( '"%s" can\'t be selected as the strength model yet: it hasn\'t scored every post–term pair. See Index Coverage on the Search tab.', 'hypertaxonomy' ),
                        htax_get_strength_models()[ $model ]['label']
                    )
                );
                $model = $current;
            }
            $sanitized['strength_model'] = $model;
        }

        // Sanitize search settings
        if ( ! empty( $input['_search_tab_present'] ) ) {
            // Indexed post types
            $valid_post_types = array_keys( get_post_types( array( 'public' => true ) ) );
            $new_indexed      = array();
            if ( isset( $input['indexed_post_types'] ) && is_array( $input['indexed_post_types'] ) ) {
                foreach ( $input['indexed_post_types'] as $pt ) {
                    $pt = sanitize_key( $pt );
                    if ( in_array( $pt, $valid_post_types, true ) && 'attachment' !== $pt ) {
                        $new_indexed[] = $pt;
                    }
                }
            }
            $sanitized['indexed_post_types'] = $new_indexed ? $new_indexed : htax_get_default_settings()['indexed_post_types'];

            $sanitized['always_enhance_search']    = ! empty( $input['always_enhance_search'] );
            $sanitized['expand_secondary_queries'] = ! empty( $input['expand_secondary_queries'] );

            $sanitized['default_match_mode'] = ( isset( $input['default_match_mode'] ) && 'all' === $input['default_match_mode'] ) ? 'all' : 'any';

            // No checkbox ticked sends nothing: direct matches only.
            $sanitized['search_expand_types'] = isset( $input['search_expand_types'] ) && is_array( $input['search_expand_types'] )
                ? array_values( array_intersect( HTAX_RELATIONSHIP_EXPANSIONS, $input['search_expand_types'] ) )
                : array();

            // Keep the order only if it parses; otherwise use the default.
            $orderby = sanitize_text_field( (string) ( $input['enhanced_search_orderby'] ?? '' ) );
            $sanitized['enhanced_search_orderby'] = ( '' !== $orderby && htax_parse_orderby( $orderby ) )
                ? $orderby
                : htax_get_default_settings()['enhanced_search_orderby'];

            $sanitized['rate_limit'] = isset( $input['rate_limit'] ) ? max( 10, min( 100, intval( $input['rate_limit'] ) ) ) : 30;

            // Sanitize per-taxonomy relevance weights (2D matrix: match_type × source_type)
            if ( isset( $input['relevance_multipliers']['taxonomies'] ) && is_array( $input['relevance_multipliers']['taxonomies'] ) ) {
                foreach ( $input['relevance_multipliers']['taxonomies'] as $taxonomy => $match_types ) {
                    if ( ! is_array( $match_types ) ) {
                        continue;
                    }
                    $taxonomy = sanitize_key( $taxonomy );

                    // Checkbox: present = checked, absent = unchecked.
                    $sanitized['relevance_multipliers']['taxonomies'][ $taxonomy ]['use_description'] =
                        ! empty( $match_types['use_description'] );

                    // Each match type has source types: explicit, text, description
                    foreach ( array( 'direct', 'container', 'hierarchy', 'redirect' ) as $match_type ) {
                        if ( isset( $match_types[ $match_type ] ) && is_array( $match_types[ $match_type ] ) ) {
                            foreach ( array( 'explicit', 'text', 'description' ) as $source_type ) {
                                if ( isset( $match_types[ $match_type ][ $source_type ] ) ) {
                                    $value = floatval( $match_types[ $match_type ][ $source_type ] );
                                    $sanitized['relevance_multipliers']['taxonomies'][ $taxonomy ][ $match_type ][ $source_type ] = max( 0, min( 1.0, $value ) );
                                }
                            }
                        }
                    }
                }
            }

            // Sanitize content field relevance weights (title, content, excerpt)
            foreach ( array( 'title', 'content', 'excerpt' ) as $field ) {
                if ( isset( $input['relevance_multipliers'][ $field ] ) ) {
                    $value                                        = floatval( $input['relevance_multipliers'][ $field ] );
                    $sanitized['relevance_multipliers'][ $field ] = max( 0, min( 1.0, $value ) );
                }
            }

            // Sanitize custom taxonomy text-match relevance weights
            if ( isset( $input['relevance_multipliers']['custom_taxonomies_text'] ) &&
                 is_array( $input['relevance_multipliers']['custom_taxonomies_text'] ) ) {
                foreach ( array( 'flat', 'hierarchical' ) as $kind ) {
                    $kind_input = $input['relevance_multipliers']['custom_taxonomies_text'][ $kind ] ?? null;
                    if ( ! is_array( $kind_input ) ) {
                        continue;
                    }
                    // Checkbox: present = checked, absent = unchecked.
                    $sanitized['relevance_multipliers']['custom_taxonomies_text'][ $kind ]['use_description'] =
                        ! empty( $kind_input['use_description'] );
                    // Per-rel-type name match weights (scalar values).
                    foreach ( array( 'direct', 'container', 'hierarchy', 'redirect' ) as $rel_type ) {
                        if ( isset( $kind_input[ $rel_type ] ) && ! is_array( $kind_input[ $rel_type ] ) ) {
                            $sanitized['relevance_multipliers']['custom_taxonomies_text'][ $kind ][ $rel_type ] =
                                max( 0, min( 1.0, floatval( $kind_input[ $rel_type ] ) ) );
                        }
                    }
                    // Per-rel-type description match weights (nested under 'description').
                    if ( isset( $kind_input['description'] ) && is_array( $kind_input['description'] ) ) {
                        foreach ( array( 'direct', 'container', 'hierarchy', 'redirect' ) as $rel_type ) {
                            if ( isset( $kind_input['description'][ $rel_type ] ) ) {
                                $sanitized['relevance_multipliers']['custom_taxonomies_text'][ $kind ]['description'][ $rel_type ] =
                                    max( 0, min( 1.0, floatval( $kind_input['description'][ $rel_type ] ) ) );
                            }
                        }
                    }
                }
            }
        }

        // Sanitize cache settings
        if ( ! empty( $input['_cache_tab_present'] ) ) {
            if ( ! empty( $input['cache_settings'] ) && is_array( $input['cache_settings'] ) ) {
                // Only the known duration keys are stored; anything else submitted is dropped.
                foreach ( array_keys( htax_get_default_settings()['cache_settings'] ) as $key ) {
                    if ( isset( $input['cache_settings'][ $key ] ) ) {
                        // 0 = never expire (explicit invalidation only); max matches the UI's 30-day cap.
                        $sanitized['cache_settings'][ $key ] = max( 0, min( 2592000, absint( $input['cache_settings'][ $key ] ) ) );
                    }
                }
            }

            // Sanitize max_depth (hierarchical taxonomy display)
            if ( isset( $input['max_depth'] ) ) {
                $depth = intval( $input['max_depth'] );
                // Allow -1 for unlimited, or 1-99 for limited depth
                if ( -1 === $depth ) {
                    $sanitized['max_depth'] = -1;
                } else {
                    $sanitized['max_depth'] = max( 1, min( 99, $depth ) );
                }
            }
        }

        // Sanitize advanced settings
        if ( ! empty( $input['_advanced_tab_present'] ) ) {
            $sanitized['preload_editor_terms']           = ! empty( $input['preload_editor_terms'] );
            $sanitized['edit_lock_enabled']              = ! empty( $input['edit_lock_enabled'] );
            $sanitized['prevent_tag_creation']           = ! empty( $input['prevent_tag_creation'] );
            $sanitized['content_tag_suggestions']        = ! empty( $input['content_tag_suggestions'] );
            $sanitized['tag_suggestion_ignore_words']    = isset( $input['tag_suggestion_ignore_words'] )
                ? sanitize_text_field( $input['tag_suggestion_ignore_words'] )
                : '';
            $sanitized['delete_on_uninstall']            = ! empty( $input['delete_on_uninstall'] );
            $sanitized['menu_below_posts']               = ! empty( $input['menu_below_posts'] );
            $sanitized['always_load_search_assets']      = ! empty( $input['always_load_search_assets'] );
            $sanitized['advertise_ht_presence']          = ! empty( $input['advertise_ht_presence'] );
            $sanitized['rest_include_relationship_data'] = ! empty( $input['rest_include_relationship_data'] );
            $sanitized['rest_peer_sync_enabled']         = ! empty( $input['rest_peer_sync_enabled'] );
            $sanitized['rest_expose_term_meta']          = ! empty( $input['rest_expose_term_meta'] );
        }

        // Clear cache after settings change
        htax_clear_all_caches();

        // Add success notice
        add_settings_error(
            'htax_settings',
            'htax_settings_saved',
            __( 'Settings saved successfully.', 'hypertaxonomy' ),
            'success'
        );

        return $sanitized;
    }


    /**
     * Enqueue the settings screen's styles and scripts.
     *
     * @since 1.0.0
     * @param string $hook Admin page hook suffix.
     */
    public function enqueue_settings_scripts( $hook ) {
        if ( 'settings_page_hypertaxonomy' !== $hook ) {
            return;
        }

        // Enqueue CSS
        wp_enqueue_style(
            'htax-settings-css',
            HTAX_PLUGIN_URL . 'admin/css/htax-settings.css',
            array(),
            HTAX_VERSION
        );

        // Enqueue JavaScript
        wp_enqueue_script(
            'htax-settings-js',
            HTAX_PLUGIN_URL . 'admin/js/htax-settings.js',
            array( 'jquery', 'wp-i18n' ),
            HTAX_VERSION,
            true
        );
        wp_set_script_translations( 'htax-settings-js', 'hypertaxonomy', HTAX_PLUGIN_DIR . 'languages' );

        // Localize script with settings data
        wp_localize_script(
            'htax-settings-js',
            'htaxSettings',
            array(
                'rebuildIndexNonce'       => wp_create_nonce( 'htax_rebuild_index' ),
                'indexRebuildSuccess'     => __( 'Search index rebuilt successfully!', 'hypertaxonomy' ),
                'indexRebuildError'       => __( 'Error rebuilding search index. Please try again.', 'hypertaxonomy' ),
                'clearStrengthModelNonce' => wp_create_nonce( 'htax_clear_strength_model' ),
                'confirmClearStrengthModel' => __( 'Remove every score stored for this strength model? The plugin that provides it will have to rescore all posts. This cannot be undone.', 'hypertaxonomy' ),
                'clearingStrengthModel'   => __( 'Clearing…', 'hypertaxonomy' ),
                'clearStrengthModelError' => __( 'Error clearing scores. Please try again.', 'hypertaxonomy' ),
                'deleteAllIconsNonce'     => wp_create_nonce( 'htax_delete_all_icons' ),
                /* translators: %s: taxonomy name */
                'confirmDeleteAllIcons'   => __( 'Are you sure you want to delete all icons for %s? This action cannot be undone.', 'hypertaxonomy' ),
                'deletingIcons'           => __( 'Deleting icons...', 'hypertaxonomy' ),
                'iconsDeleteError'        => __( 'Error deleting icons. Please try again.', 'hypertaxonomy' ),
                'confirmResetWeights'     => __( 'Are you sure you want to reset all relevance weights to their default values?', 'hypertaxonomy' ),
                'weightsResetSuccess'     => __( 'Relevance weights have been reset to default values.', 'hypertaxonomy' ),
            )
        );
    }

    /**
     * Unassign a taxonomy's icons after its icon dimensions change. The image files stay
     * in the media library. SVG icons scale to any size, so they stay assigned.
     *
     * @since 1.0.0
     * @param string $taxonomy Taxonomy slug.
     * @return int Number of SVG icons kept.
     */
    private function clear_taxonomy_icon_metadata( $taxonomy ): int {
        // Get all terms with icons for this taxonomy
        $terms = get_terms( array(
            'taxonomy' => $taxonomy,
            'hide_empty' => false,
            'meta_query' => array(
                array(
                    'key' => '_htax_icon_id',
                    'compare' => 'EXISTS',
                ),
            ),
            'fields' => 'ids',
        ) );

        $kept = 0;
        if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
            foreach ( $terms as $term_id ) {
                $icon_id = (int) get_term_meta( $term_id, '_htax_icon_id', true );
                if ( $icon_id && 'image/svg+xml' === get_post_mime_type( $icon_id ) ) {
                    ++$kept;
                } else {
                    // Delete icon metadata (but keep the attachment file)
                    delete_term_meta( $term_id, '_htax_icon_id' );
                }
            }
        }
        return $kept;
    }
}

HyperTaxonomy_Settings::get_instance();

// Handle cache clearing
add_action( 'admin_init', function () {
    if ( isset( $_GET['page'] ) && 'hypertaxonomy' === $_GET['page'] &&
         isset( $_GET['action'] ) && 'clear_cache' === $_GET['action'] ) {

        if ( ! current_user_can( 'manage_hypertaxonomy_settings' ) ) {
            wp_die( esc_html__( 'You do not have permission to perform this action.', 'hypertaxonomy' ) );
        }

        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'htax_clear_cache' ) ) {
            wp_die( esc_html__( 'Security check failed.', 'hypertaxonomy' ) );
        }

        htax_clear_all_caches();

        wp_safe_redirect( admin_url( 'options-general.php?page=hypertaxonomy&tab=cache&cache_cleared=1' ) );
        exit;
    }

    // Per-type cache clearing
    if ( isset( $_GET['page'] ) && 'hypertaxonomy' === $_GET['page'] &&
         isset( $_GET['action'] ) && 'clear_cache_type' === $_GET['action'] ) {

        if ( ! current_user_can( 'manage_hypertaxonomy_settings' ) ) {
            wp_die( esc_html__( 'You do not have permission to perform this action.', 'hypertaxonomy' ) );
        }

        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'htax_clear_cache_type' ) ) {
            wp_die( esc_html__( 'Security check failed.', 'hypertaxonomy' ) );
        }

        $type = isset( $_GET['cache_type'] ) ? sanitize_key( $_GET['cache_type'] ) : '';
        switch ( $type ) {
            case 'relationship':
                htax_clear_relationship_caches();
                break;
            case 'search':
                htax_clear_search_caches();
                break;
            case 'autocomplete':
                htax_clear_autocomplete_caches();
                break;
            case 'sticky':
                htax_clear_sticky_caches();
                break;
            case 'shortcode':
                htax_clear_shortcode_caches();
                break;
        }

        wp_safe_redirect( admin_url( 'options-general.php?page=hypertaxonomy&tab=cache&cache_cleared=1' ) );
        exit;
    }
});

// Show cache cleared notice
add_action( 'admin_notices', function () {
    $screen = get_current_screen();
    if ( $screen && 'settings_page_hypertaxonomy' === $screen->id && isset( $_GET['cache_cleared'] ) && '1' === $_GET['cache_cleared'] ) {
        ?>
        <div class="notice notice-success is-dismissible">
            <p><?php esc_html_e( 'All caches cleared successfully!', 'hypertaxonomy' ); ?></p>
        </div>
        <?php
    }
});