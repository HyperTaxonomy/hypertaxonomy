<?php
/**
 * HyperTaxonomy Advanced Search Widget System
 *
 * @package HyperTaxonomy
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class HyperTaxonomy_Search_Widget {

    /**
     * Singleton instance
     */
    private static $instance = null;

    private static $instance_counter   = 0;
    private static $forms              = array();
    private static $current_controller = null;
    private static $current_option     = null;
    private static $current_group      = null;
    private static $current_form_id    = null;

    /** @var bool Whether assets should be printed in the footer via print_deferred_assets(). */
    private $should_load_assets = false;

    /** @var bool Whether enqueue_assets() has already run during this request. */
    private $assets_enqueued = false;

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
        // Register shortcodes
        add_shortcode( 'htax_search_form', array( $this, 'form_shortcode' ) );
        add_shortcode( 'htax_pills_field', array( $this, 'pills_field_shortcode' ) );
        add_shortcode( 'htax_checklist_field', array( $this, 'checklist_field_shortcode' ) );
        add_shortcode( 'htax_hidden_field', array( $this, 'hidden_field_shortcode' ) );
        add_shortcode( 'htax_text_field', array( $this, 'text_field_shortcode' ) );
        add_shortcode( 'htax_field_group', array( $this, 'field_group_shortcode' ) );
        add_shortcode( 'htax_search_controller', array( $this, 'controller_shortcode' ) );
        add_shortcode( 'htax_search_option', array( $this, 'option_shortcode' ) );
        add_shortcode( 'htax_option_action', array( $this, 'option_action_shortcode' ) );
        add_shortcode( 'htax_search_submit', array( $this, 'submit_shortcode' ) );
        add_shortcode( 'htax_search_toggle', array( $this, 'toggle_shortcode' ) );
        add_shortcode( 'htax_search_results', array( $this, 'results_shortcode' ) );

        // Frontend assets
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );
        add_action( 'wp_footer', array( $this, 'print_deferred_assets' ), 999 );

        // AJAX handlers
        add_action( 'wp_ajax_htax_search_posts', array( $this, 'ajax_search_posts' ) );
        add_action( 'wp_ajax_nopriv_htax_search_posts', array( $this, 'ajax_search_posts' ) );
        add_action( 'wp_ajax_htax_prefetch_options', array( $this, 'ajax_prefetch_options' ) );
        add_action( 'wp_ajax_nopriv_htax_prefetch_options', array( $this, 'ajax_prefetch_options' ) );
        add_action( 'wp_ajax_htax_autocomplete_options', array( $this, 'ajax_autocomplete_options' ) );
        add_action( 'wp_ajax_nopriv_htax_autocomplete_options', array( $this, 'ajax_autocomplete_options' ) );
    }

    /**
     * Main form container shortcode
     *
     * @since 1.0.0
     * @param array|string $atts    Shortcode attributes.
     * @param string|null  $content Content enclosed by the shortcode, if any.
     */
    public function form_shortcode( $atts, $content = null ) {
        $defaults = array(
            'id' => 'htax-search-' . ++self::$instance_counter,
            'state' => 'collapsed', // collapsed or expanded
            'ajax' => '', // ID of results container for AJAX mode; if empty, form submits via POST
            'action' => '',
            'class' => '',
            'orderby' => HTAX_DEFAULT_ORDERBY, // Format: field:order,field:order or just field,field (defaults to DESC)
            'min_score' => '', // Minimum overall relevance score (empty = auto: taxonomies act as filters)
            'posts_per_page' => htax_get_search_results_per_page(),
            'max_results' => 0, // Hard cap across all pages (0 = no cap)
        );

        $atts = shortcode_atts( $defaults, $atts );

        // Determine if AJAX mode
        // ajax="" (empty) → POST submission
        // ajax="results-container-id" → AJAX with specific container
        $is_ajax    = ! empty( $atts['ajax'] );
        $results_id = $is_ajax ? $atts['ajax'] : '';

        // Ensure assets are enqueued when shortcode is rendered
        // Mark that we need to load assets
        $this->should_load_assets = true;
        $this->enqueue_assets();

        // Set current form context for field validation
        self::$current_form_id = $atts['id'];

        // Store form configuration
        self::$forms[ $atts['id'] ] = array(
            'atts' => $atts,
            'fields' => array(),
            'controllers' => array(),
        );

        $classes   = array( 'htax-search-form' );
        $classes[] = 'htax-state-' . $atts['state'];
        if ( ! empty( $atts['class'] ) ) {
            $classes[] = $atts['class'];
        }

        $output  = '<form class="' . esc_attr( implode( ' ', $classes ) ) . '" ';
        $output .= 'id="' . esc_attr( $atts['id'] ) . '" ';
        $output .= 'data-state="' . esc_attr( $atts['state'] ) . '" ';
        $output .= 'data-ajax="' . esc_attr( $is_ajax ? 'true' : 'false' ) . '" ';
        $output .= 'data-orderby="' . esc_attr( $atts['orderby'] ) . '" ';
        $output .= 'data-posts-per-page="' . max( 1, intval( $atts['posts_per_page'] ) ) . '" ';
        $output .= 'data-max-results="' . max( 0, intval( $atts['max_results'] ) ) . '" ';
        if ( '' !== $atts['min_score'] ) {
            $output .= 'data-min-score="' . esc_attr( $atts['min_score'] ) . '" ';
        }
        if ( ! empty( $results_id ) ) {
            $output .= 'data-results="' . esc_attr( $results_id ) . '" ';
        }

        // For non-AJAX forms, set method and action
        if ( ! $is_ajax ) {
            // Always set method to POST
            $output .= 'method="post" ';
            // Set action URL if specified, otherwise POST to current page
            if ( ! empty( $atts['action'] ) ) {
                $output .= 'action="' . esc_url( $atts['action'] ) . '" ';
            }
        }

        $output .= '>';

        // The form's fields and submission run on JavaScript, in both modes.
        $output .= '<noscript><p class="htax-noscript">' . esc_html__( 'Search needs JavaScript. Please turn it on in your browser.', 'hypertaxonomy' ) . '</p></noscript>';

        // Add nonce field
        $output .= wp_nonce_field( 'htax_search_widget', 'htax_search_nonce', true, false );

        // Hidden fields for POST submissions: identify search and carry all form-level config
        if ( ! $is_ajax ) {
            $output .= '<input type="hidden" name="htax_post_search" value="1" />';
            // Carry the submitted UI state forward, as validated by get_saved_ui_state().
            $ui_state = $this->get_saved_ui_state();
            $output  .= '<input type="hidden" name="htax_ui_state" value="' . esc_attr( empty( $ui_state ) ? '' : (string) wp_json_encode( $ui_state ) ) . '" />';
            $output  .= '<input type="hidden" name="htax_orderby" value="' . esc_attr( $atts['orderby'] ) . '" />';
            $output  .= '<input type="hidden" name="htax_posts_per_page" value="' . max( 1, intval( $atts['posts_per_page'] ) ) . '" />';
            $output  .= '<input type="hidden" name="htax_max_results" value="' . max( 0, intval( $atts['max_results'] ) ) . '" />';
            if ( '' !== $atts['min_score'] ) {
                $output .= '<input type="hidden" name="htax_min_score" value="' . esc_attr( $atts['min_score'] ) . '" />';
            }
        }

        // Process nested shortcodes (field groups are paired by depth — see render_form_content()).
        $output .= $this->render_form_content( $content );
        $output .= $this->render_group_members_map( $atts['id'] );

        // Generate validation warnings if any
        $validation_warnings = $this->get_validation_warnings( $atts['id'] );
        if ( ! empty( $validation_warnings ) ) {
            $output .= '<div class="htax-validation-warnings" style="background: #fff3cd; border: 1px solid #ffc107; padding: 10px; margin: 10px 0; border-radius: 4px;">';
            foreach ( $validation_warnings as $warning ) {
                $output .= '<p style="margin: 5px 0; color: #856404;"><strong>⚠ HyperTaxonomy:</strong> ' . esc_html( $warning ) . '</p>';
            }
            $output .= '</div>';
        }

        $output .= '</form>';

        // Clear form context
        self::$current_form_id = null;

        return $output;
    }

    /**
     * Shortcode defaults shared by the pills and checklist fields.
     *
     * @since 1.0.0
     */
    private function term_options_field_defaults(): array {
        return array(
            'id'                         => '',
            'name'                       => '',
            'taxonomy'                   => 'post_tag',
            'label'                      => '',
            'show_when'                  => 'always',
            'enabled'                    => 'true',
            'match'                      => 'any',
            'min_items'                  => '0',
            'max_items'                  => '0',
            'min_items_message'          => '',
            'max_items_message'          => '',
            'class'                      => '',
            'expand'                     => 'all',
            'placeholder'                => '',
            // Option pool
            'include_term_options'       => '',
            'include_group_options'      => '',
            'include_descendant_options' => '',
            'exclude_term_options'       => '',
            'exclude_group_options'      => '',
            'exclude_descendant_options' => '',
            'filterby'                   => '',
            'taxonomy_type'              => 'post',
            // Initial selection
            'add_terms'                  => '',
            'add_groups'                 => '',
            'add_descendants'            => '',
            'remove_terms'               => '',
            'remove_groups'              => '',
            'remove_descendants'         => '',
            // Display
            'show_count'                 => 'false',
            'show_icons'                 => '',
            'max_rows'                   => 0,
        );
    }

    /**
     * Fold the add_groups / remove_groups selection attributes into add_terms / remove_terms.
     *
     * In post mode a group stands for its member terms in the field's taxonomy; in term
     * mode (taxonomy_type="term") the options are groups, so the IDs are used as-is.
     * The *_groups attributes are cleared afterwards — selection is carried by *_terms only.
     *
     * @since 1.0.0
     * @param array $atts Parsed field attributes.
     * @return array
     */
    private function fold_group_selection_atts( array $atts ): array {
        // Terms named outright join the option pool; terms folded in from groups don't.
        $atts['_explicit_add_terms'] = $atts['add_terms'] ?? '';
        $term_mode                   = 'term' === ( $atts['taxonomy_type'] ?? 'post' );
        foreach ( array( 'add', 'remove' ) as $op ) {
            if ( empty( $atts[ $op . '_groups' ] ) ) {
                continue;
            }
            $group_ids = htax_parse_term_ids( $atts[ $op . '_groups' ], HTAX_GROUP_TAXONOMY );
            $ids       = $term_mode ? $group_ids : array_keys( htax_get_terms_in_groups( $group_ids, $atts['taxonomy'] ) );
            $existing  = ! empty( $atts[ $op . '_terms' ] ) ? htax_parse_term_ids( $atts[ $op . '_terms' ], $atts['taxonomy'] ) : array();

            $atts[ $op . '_terms' ]  = implode( ',', array_unique( array_merge( $existing, array_map( 'intval', $ids ) ) ) );
            $atts[ $op . '_groups' ] = '';
        }

        // The browser only understands IDs, and shouldn't learn about terms this viewer can't see.
        foreach ( array( 'add_terms', 'remove_terms', 'include_term_options', 'exclude_term_options' ) as $key ) {
            if ( ! empty( $atts[ $key ] ) ) {
                $ids = htax_parse_term_ids( $atts[ $key ], $atts['taxonomy'] );
                if ( 'add_terms' === $key || 'include_term_options' === $key ) {
                    $ids = $this->filter_visible_term_ids( $ids, $atts['taxonomy'] );
                }
                $atts[ $key ] = implode( ',', $ids );
            }
        }
        return $atts;
    }

    /**
     * Drop terms hidden from the current viewer.
     *
     * @since 1.0.0
     * @param int[]  $term_ids Term IDs.
     * @param string $taxonomy Taxonomy, for the visibility policy.
     * @return int[]
     */
    private function filter_visible_term_ids( array $term_ids, string $taxonomy ): array {
        if ( htax_can_see_hidden_terms( $taxonomy ) ) {
            return array_values( $term_ids );
        }
        return array_values( array_diff( array_map( 'intval', $term_ids ), array_map( 'intval', htax_get_all_hidden_term_ids() ) ) );
    }

    /**
     * Render the member terms of the groups that controller actions name, per target field.
     *
     * Controller add_groups / remove_groups / include_group_options / exclude_group_options
     * actions carry group IDs only; pills and checklist fields resolve them in the browser
     * from this map, rendered once after all fields and controllers are known. Post mode:
     * a group's member terms in the field's taxonomy (descendant groups included); term
     * mode: the group itself. Pills also get names/icons for the members, since a pill may
     * be added for a term the field hasn't prefetched. Hidden fields resolve groups from
     * their own pool map.
     *
     * Also lists `implied`: terms named by the field's own add_terms. They belong to its
     * initial option pool whatever else the pool declares, unless the field excludes them
     * with exclude_term_options. Terms named by add_terms actions join the pool in the
     * browser while added; `terms` carries their names. Hidden terms are left out for viewers
     * who can't see them.
     *
     * @since 1.0.0
     * @param string $form_id Form ID.
     * @return string JSON script element, or '' when no field needs one.
     */
    private function render_group_members_map( string $form_id ): string {
        $actions      = self::$forms[ $form_id ]['group_actions'] ?? array();
        $term_actions = self::$forms[ $form_id ]['term_actions'] ?? array();
        $fields       = self::$forms[ $form_id ]['fields'] ?? array();
        $map          = array();

        // Fields naming individual terms need those terms resolved up front too.
        $named_fields = array_filter(
            $fields,
            static fn( $f ) => in_array( $f['type'] ?? '', array( 'pills', 'checklist', 'hidden' ), true )
                && ( ! empty( $f['_explicit_add_terms'] ?? $f['add_terms'] ?? '' ) || ( 'pills' === $f['type'] && ! empty( $f['include_term_options'] ) ) )
        );

        foreach ( array_keys( $actions + $term_actions + $named_fields ) as $target ) {
            $field = $fields[ $target ] ?? null;
            if ( ! $field || ! in_array( $field['type'] ?? '', array( 'pills', 'checklist', 'hidden' ), true ) ) {
                continue;
            }
            $group_ids = 'hidden' === $field['type'] ? array() : ( $actions[ $target ] ?? array() );

            // The entry is the same for every visitor with the same access to hidden terms, so
            // it is cached per field configuration (htax_get_term_data_cache_version() changes
            // whenever the terms, their groups, counts or icons may have). Only the checklist's
            // initial selection depends on the request.
            $cache_key = 'htax_swmap_v' . htax_get_term_data_cache_version() . 'x' . md5( wp_json_encode( array(
                array_intersect_key( $field, array_flip( array( 'type', 'taxonomy', 'taxonomy_type', 'exclude_term_options', '_explicit_add_terms', 'add_terms', 'include_term_options', 'show_icons' ) ) ),
                array_values( array_map( 'intval', $group_ids ) ),
                $term_actions[ $target ] ?? array(),
            ) ) ) . ( htax_can_see_hidden_terms( $field['taxonomy'] ?? '' ) ? 'h' : '' );
            $entry     = htax_get_transient( $cache_key );
            if ( is_array( $entry ) ) {
                $map[ $target ] = $this->add_initial_selection( $entry, $field, $form_id );
                continue;
            }

            $term_mode = 'term' === ( $field['taxonomy_type'] ?? 'post' );
            $entry     = array(
                'groups' => array(),
                'terms' => array(),
            );
            $all_ids   = array();
            foreach ( array_unique( array_map( 'intval', $group_ids ) ) as $gid ) {
                $ids = $term_mode
                    ? array( $gid )
                    : array_map( 'intval', array_keys( htax_get_terms_in_groups( array( $gid ), $field['taxonomy'] ) ) );
                $ids = array_values( htax_get_visible_term_ids( $ids ) );

                $entry['groups'][ $gid ] = $ids;
                $all_ids                 = array_merge( $all_ids, $ids );
            }
            if ( 'checklist' === $field['type'] ) {
                $all_ids = array(); // Rendered options already carry their own names.
            }

            $excluded = ! empty( $field['exclude_term_options'] ) ? htax_parse_term_ids( $field['exclude_term_options'], $field['taxonomy'] ) : array();
            // Fields register either before or after folding groups in; before, add_terms is still explicit.
            $own_add = $field['_explicit_add_terms'] ?? $field['add_terms'] ?? '';
            $implied = array_diff(
                ! empty( $own_add ) ? array_map( 'intval', htax_parse_term_ids( $own_add, $field['taxonomy'] ) ) : array(),
                array_map( 'intval', $excluded )
            );
            $named   = array_merge(
                $implied,
                $term_actions[ $target ] ?? array(),
                ( 'pills' === $field['type'] && ! empty( $field['include_term_options'] ) ) ? htax_parse_term_ids( $field['include_term_options'], $field['taxonomy'] ) : array()
            );
            if ( 'checklist' === $field['type'] ) {
                $named = array_diff( array_map( 'intval', $named ), array_map( 'intval', $excluded ) );
            }
            $all_ids              = array_merge( $all_ids, htax_get_visible_term_ids( array_map( 'intval', array_values( $named ) ) ) );
            $entry['check_terms'] = ! empty( $term_actions[ $target ] );

            if ( $all_ids ) {
                $terms = get_terms( array(
                    'taxonomy'   => $field['taxonomy'],
                    'include'    => array_values( array_unique( $all_ids ) ),
                    'hide_empty' => false,
                ) );
                if ( ! is_wp_error( $terms ) && $terms ) {
                    $entry['terms'] = $this->build_terms_data( $terms, $field['taxonomy'], (string) ( $field['show_icons'] ?? '' ) );
                }
            }

            // Only terms that exist and this viewer may see.
            $entry['implied'] = array_values( array_intersect( array_unique( $implied ), array_map( 'intval', array_keys( $entry['terms'] ) ) ) );
            htax_set_transient( $cache_key, $entry, DAY_IN_SECONDS );
            $map[ $target ] = $this->add_initial_selection( $entry, $field, $form_id );
        }

        if ( empty( $map ) ) {
            return '';
        }
        return '<div hidden class="htax-group-members" data-map="' . esc_attr( (string) wp_json_encode( $map ) ) . '"></div>';
    }

    /**
     * Add a checklist field's initial selection to its group-members entry: the implied
     * options it didn't render, checked if this request selects them.
     *
     * @since 1.0.0
     *
     * @param array  $entry   Cached entry from render_group_members_map().
     * @param array  $field   Field definition.
     * @param string $form_id Form ID.
     * @return array The entry.
     */
    private function add_initial_selection( array $entry, array $field, string $form_id ): array {
        if ( 'checklist' === ( $field['type'] ?? '' ) && ! empty( $entry['implied'] ) ) {
            $field['_field_suffix'] = '_' . $form_id;
            $entry['initial']       = array_values( array_intersect( $entry['implied'], array_map( 'intval', $this->get_default_terms_for_field( $field ) ) ) );
        }
        return $entry;
    }

    /**
     * Shared post-parse processing: ID generation, depth resolution, form registration.
     *
     * @since 1.0.0
     * @param array $atts Shortcode attributes.
     */
    private function process_base_field_atts( array $atts ): array {
        if ( empty( $atts['id'] ) ) {
            $atts['id'] = 'htax-field-' . sanitize_key( $atts['name'] ) . '-' . self::$instance_counter;
        }
        if ( isset( $atts['max_depth'] ) && intval( $atts['max_depth'] ) === -1 ) {
            $atts['max_depth'] = intval( htax_get_setting( 'max_depth' ) );
        }
        $form_id = $this->get_current_form_id();
        if ( $form_id ) {
            self::$forms[ $form_id ]['fields'][ $atts['name'] ] = $atts;
        }
        if ( isset( $atts['enabled'] ) ) {
            $atts['enabled'] = $this->get_saved_enabled( 'field', $atts['name'], $atts['enabled'] );
        }
        return $atts;
    }

    /**
     * Pills field shortcode [htax_pills_field]
     *
     * @since 1.0.0
     * @param array|string $atts Shortcode attributes.
     */
    public function pills_field_shortcode( $atts ) {
        $defaults     = array_merge( $this->term_options_field_defaults(), array(
            'prefetch'         => 'true',
            'suggest_on_focus' => 'true',
        ) );
        $atts         = shortcode_atts( $defaults, $atts, 'htax_pills_field' );
        $atts['type'] = 'pills';
        $atts         = $this->process_base_field_atts( $atts );
        $atts         = $this->fold_group_selection_atts( $atts );
        return $this->render_pills_field( $atts );
    }

    /**
     * Checklist field shortcode [htax_checklist_field]
     *
     * @since 1.0.0
     * @param array|string $atts Shortcode attributes.
     */
    public function checklist_field_shortcode( $atts ) {
        $defaults     = array_merge( $this->term_options_field_defaults(), array(
            'hierarchical' => 'true',
            'max_depth'    => -1,
        ) );
        $atts         = shortcode_atts( $defaults, $atts, 'htax_checklist_field' );
        $atts['type'] = 'checklist';
        $atts         = $this->process_base_field_atts( $atts );
        $atts         = $this->fold_group_selection_atts( $atts );
        return $this->render_checklist_field( $atts );
    }

    /**
     * Hidden field shortcode [htax_hidden_field]
     *
     * @since 1.0.0
     * @param array|string $atts Shortcode attributes.
     */
    public function hidden_field_shortcode( $atts ) {
        $defaults     = array(
            'id'                         => '',
            'name'                       => '',
            'taxonomy'                   => 'post_tag',
            'taxonomy_type'              => 'post',
            'match'                      => 'any',
            'filterby'                   => '',
            'include_group_options'      => '',
            'include_descendant_options' => '',
            'include_term_options'       => '',
            'exclude_term_options'       => '',
            'exclude_group_options'      => '',
            'exclude_descendant_options' => '',
            'add_terms'                  => '',
            'add_groups'                 => '',
            'add_descendants'            => '',
            'remove_terms'               => '',
            'remove_groups'              => '',
            'remove_descendants'         => '',
            'min_items'                  => '0',
            'max_items'                  => '0',
            'min_items_message'          => '',
            'max_items_message'          => '',
            'expand'                     => 'all',
        );
        $atts         = shortcode_atts( $defaults, $atts, 'htax_hidden_field' );
        $atts['type'] = 'hidden';
        $atts         = $this->process_base_field_atts( $atts );

        // Expand *_descendants → descendant group IDs → fold into *_groups.
        if ( ! empty( $atts['add_descendants'] ) ) {
            $branch_ids         = htax_parse_term_ids( $atts['add_descendants'], HTAX_GROUP_TAXONOMY );
            $desc_ids           = array_values( array_diff( htax_get_group_hierarchy( $branch_ids ), $branch_ids ) );
            $existing           = ! empty( $atts['add_groups'] ) ? htax_parse_term_ids( $atts['add_groups'], HTAX_GROUP_TAXONOMY ) : array();
            $atts['add_groups'] = implode( ',', array_unique( array_merge( $existing, $desc_ids ) ) );
        }
        if ( ! empty( $atts['remove_descendants'] ) ) {
            $branch_ids            = htax_parse_term_ids( $atts['remove_descendants'], HTAX_GROUP_TAXONOMY );
            $desc_ids              = array_values( array_diff( htax_get_group_hierarchy( $branch_ids ), $branch_ids ) );
            $existing              = ! empty( $atts['remove_groups'] ) ? htax_parse_term_ids( $atts['remove_groups'], HTAX_GROUP_TAXONOMY ) : array();
            $atts['remove_groups'] = implode( ',', array_unique( array_merge( $existing, $desc_ids ) ) );
        }
        if ( ! empty( $atts['exclude_descendant_options'] ) ) {
            $branch_ids                    = htax_parse_term_ids( $atts['exclude_descendant_options'], HTAX_GROUP_TAXONOMY );
            $desc_ids                      = array_values( array_diff( htax_get_group_hierarchy( $branch_ids ), $branch_ids ) );
            $existing                      = ! empty( $atts['exclude_group_options'] ) ? htax_parse_term_ids( $atts['exclude_group_options'], HTAX_GROUP_TAXONOMY ) : array();
            $atts['exclude_group_options'] = implode( ',', array_unique( array_merge( $existing, $desc_ids ) ) );
        }

        $atts = $this->fold_group_selection_atts( $atts );

        // Build pool groups map (rendered inline; JS resolves controller group actions from it).
        // Group exclusions are resolved server-side: excluded groups are simply absent from the map.
        $pool_group_ids = ! empty( $atts['include_group_options'] )
            ? htax_parse_term_ids( $atts['include_group_options'], HTAX_GROUP_TAXONOMY )
            : array();
        if ( ! empty( $atts['include_descendant_options'] ) ) {
            $root_ids       = htax_parse_term_ids( $atts['include_descendant_options'], HTAX_GROUP_TAXONOMY );
            $desc_ids       = array_values( array_diff( htax_get_group_hierarchy( $root_ids ), $root_ids ) );
            $pool_group_ids = array_unique( array_merge( $pool_group_ids, $desc_ids ) );
        }
        if ( ! empty( $atts['exclude_group_options'] ) ) {
            $exclude_gids   = htax_parse_term_ids( $atts['exclude_group_options'], HTAX_GROUP_TAXONOMY );
            $pool_group_ids = array_values( array_diff( $pool_group_ids, $exclude_gids ) );
        }

        $exclude_term_ids = ! empty( $atts['exclude_term_options'] )
            ? array_flip( htax_parse_term_ids( $atts['exclude_term_options'], $atts['taxonomy'] ) )
            : array();

        $groups_map = array();
        foreach ( $pool_group_ids as $gid ) {
            $member_terms = htax_get_terms_in_groups( array( $gid ), $atts['taxonomy'] );
            if ( ! empty( $member_terms ) ) {
                $member_ids = array_map( 'intval', array_keys( $member_terms ) );
                if ( ! empty( $exclude_term_ids ) ) {
                    $member_ids = array_values( array_diff_key( array_flip( $member_ids ), $exclude_term_ids ) );
                }
                if ( ! empty( $member_ids ) ) {
                    $groups_map[ $gid ] = $member_ids;
                }
            }
        }

        $atts['_group_ids']        = $pool_group_ids;
        $atts['_groups_map']       = $groups_map;
        $atts['_include_term_ids'] = ! empty( $atts['include_term_options'] )
            ? htax_parse_term_ids( $atts['include_term_options'], $atts['taxonomy'] )
            : array();

        return $this->render_hidden_field( $atts );
    }

    /**
     * Text search field shortcode [htax_text_field]
     *
     * @since 1.0.0
     * @param array|string $atts Shortcode attributes.
     */
    public function text_field_shortcode( $atts ) {
        $defaults     = array(
            'id'            => '',
            'name'          => '',
            'label'         => '',
            'placeholder'   => '',
            'show_when'     => 'always',
            'enabled'       => 'true',
            'class'         => '',
            'min_length'         => '3',
            'min_length_message' => '',
            'max_length'         => '0',
            'default_value'      => '',
            'search_in'          => 'all',
            'match'              => '', // 'any' or 'all'; empty = the Default Match Mode setting.
        );
        $atts         = shortcode_atts( $defaults, $atts, 'htax_text_field' );
        $atts['type'] = 'text';
        $atts         = $this->process_base_field_atts( $atts );
        return $this->render_text_field( $atts );
    }

    /**
     * Field group shortcode for AND/OR grouping
     *
     * @since 1.0.0
     * @param array|string $atts    Shortcode attributes.
     * @param string|null  $content Content enclosed by the shortcode, if any.
     */
    public function field_group_shortcode( $atts, $content = null ) {
        $defaults = array(
            'relation' => 'AND', // AND or OR
            'name' => '',        // Optional identifier for targeting
            'show_when' => 'always', // always, expanded, collapsed, never
            'class' => '',
        );

        $atts = shortcode_atts( $defaults, $atts );

        // Normalize relation to uppercase
        $atts['relation'] = strtoupper( $atts['relation'] );
        if ( ! in_array( $atts['relation'], array( 'AND', 'OR' ), true ) ) {
            $atts['relation'] = 'AND';
        }

        $classes = array( 'htax-field-group' );
        $this->apply_show_when_classes( $classes, $atts['show_when'] );
        if ( ! empty( $atts['class'] ) ) {
            $classes[] = $atts['class'];
        }

        // Set current group context for nested controllers/fields
        $previous_group      = self::$current_group;
        self::$current_group = ! empty( $atts['name'] ) ? $atts['name'] : null;

        $output  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" ';
        $output .= 'data-group-relation="' . esc_attr( $atts['relation'] ) . '" ';
        $output .= 'data-group-label="' . esc_attr( 'OR' === $atts['relation'] ? _x( 'OR', 'search field group relation', 'hypertaxonomy' ) : _x( 'AND', 'search field group relation', 'hypertaxonomy' ) ) . '" ';
        if ( ! empty( $atts['name'] ) ) {
            $output .= 'data-group-name="' . esc_attr( $atts['name'] ) . '" ';
        }
        $output .= '>';
        $output .= $this->render_form_content( $content );
        $output .= '</div>';

        // Restore previous group context
        self::$current_group = $previous_group;

        return $output;
    }

    /**
     * Controller shortcode with nested options
     *
     * @since 1.0.0
     * @param array|string $atts    Shortcode attributes.
     * @param string|null  $content Content enclosed by the shortcode, if any.
     */
    public function controller_shortcode( $atts, $content = null ) {
        $defaults = array(
            'id' => '',
            'name' => '',
            'type' => 'radio', // radio, checkbox, toggle, dropdown, link, button
            'label' => '',
            'required' => 'false', // For radio and dropdown: shows * indicator.

            // Constraints (for checkbox/toggle type)
            'min_items' => 0,
            'max_items' => 0,
            'min_items_message' => '',
            'max_items_message' => '',

            // Display settings
            'show_when' => 'always',
            'enabled' => 'true',

            // CSS
            'class' => '',
            'inline' => 'false',
        );

        $atts              = shortcode_atts( $defaults, $atts );
        $atts['show_when'] = $this->get_saved_show_when( 'controller', $atts['name'], $atts['show_when'] );
        $atts['enabled']   = $this->get_saved_enabled( 'controller', $atts['name'], $atts['enabled'] );

        // Generate ID if not provided
        if ( empty( $atts['id'] ) ) {
            $atts['id'] = 'htax-controller-' . sanitize_key( $atts['name'] ) . '-' . self::$instance_counter;
        }

        // Store controller configuration
        $form_id = $this->get_current_form_id();
        if ( $form_id ) {
            self::$forms[ $form_id ]['controllers'][ $atts['name'] ] = $atts;
        }

        // Handle link and button types differently - just wrap the content
        if ( 'link' === $atts['type'] ) {
            return $this->render_wrapped_controller( $atts, $content, 'link' );
        }
        if ( 'button' === $atts['type'] ) {
            return $this->render_wrapped_controller( $atts, $content, 'button' );
        }

        // For other types, process nested options
        self::$current_controller = array(
            'atts' => $atts,
            'options' => array(),
        );

        // Process nested shortcodes (htax_search_option)
        if ( ! empty( $content ) ) {
            do_shortcode( $content );
        }

        // Build output based on type with collected options
        $output = '';
        switch ( $atts['type'] ) {
            case 'radio':
                $output = $this->render_radio_controller( $atts, self::$current_controller['options'] );
                break;
            case 'checkbox':
            case 'toggle':
                $output = $this->render_multi_choice_controller( $atts, self::$current_controller['options'], $atts['type'] );
                break;
            case 'dropdown':
                $output = $this->render_dropdown_controller( $atts, self::$current_controller['options'] );
                break;
        }

        // Clear controller context
        self::$current_controller = null;

        return $output;
    }

    /**
     * Controller option shortcode
     *
     * @since 1.0.0
     * @param array|string $atts    Shortcode attributes.
     * @param string|null  $content Content enclosed by the shortcode, if any.
     */
    public function option_shortcode( $atts, $content = null ) {
        if ( ! self::$current_controller ) {
            return '<!-- htax_search_option must be inside htax_search_controller -->';
        }

        $defaults = array(
            'value' => '',
            'label' => '',
            'default' => 'false',
        );

        $atts = shortcode_atts( $defaults, $atts );

        if ( empty( $atts['value'] ) && ! empty( $atts['label'] ) ) {
            $atts['value'] = sanitize_key( $atts['label'] );
        }

        // Create option structure
        $option = array(
            'value' => $atts['value'],
            'label' => $atts['label'],
            'default' => 'true' === $atts['default'],
            'actions' => array(),
        );

        // Set current option context for nested actions
        self::$current_option = &$option;

        // Process nested action shortcodes
        if ( ! empty( $content ) ) {
            do_shortcode( $content );
        }

        // Add option to current controller
        self::$current_controller['options'][] = $option;

        // Clear option context
        self::$current_option = null;

        // No output - data is collected for parent controller
        return '';
    }

    /**
     * Option action shortcode
     *
     * @since 1.0.0
     * @param array|string $atts Shortcode attributes.
     */
    public function option_action_shortcode( $atts ) {
        if ( ! self::$current_option ) {
            return '<!-- htax_option_action must be inside htax_search_option -->';
        }

        $defaults = array(
            'type'              => '', // Multiple types - see validation below
            'target'            => '', // Target field or controller name
            'terms'             => '', // Comma-separated term IDs (e.g., "1,2,5")
            'groups'            => '', // Comma-separated group IDs (e.g., "3,7")
            'value'             => '', // For set_min_items, set_max_items, set_show_when
            'not_found_message' => '', // Shown on the controller when requested terms are absent from the option pool
        );

        $atts = shortcode_atts( $defaults, $atts );

        // Validate action type
        $valid_types = array(
            // Option pool actions
            'include_term_options',
            'include_group_options',
            'exclude_term_options',
            'exclude_group_options',
            // Selection actions
            'add_terms',
            'add_groups',
            'remove_terms',
            'remove_groups',
            'add_descendants',
            'remove_descendants',
            // Constraint actions
            'set_min_items',
            'set_max_items',
            // Visibility actions
            'set_show_when', // Sets to: always, expanded, collapsed, never
            'enable',
            'disable',
            // Clear/Reset actions
            'clear',          // Clear current selections (text, pills, checkboxes, hidden)
            'clearOptions',   // Remove all options from pills/checklist
            'resetOptions',   // Reset options to field's initial defaults
            'reset',          // Reset selection to default AND reset options (for fields) OR reset to default state (for controllers)
            'resetAll',        // Reset all controllers and fields to their defaults (no target needed)
        );

        if ( ! in_array( $atts['type'], $valid_types, true ) ) {
            return '<!-- Invalid action type: ' . esc_html( $atts['type'] ) . ' -->';
        }

        // Build action structure
        $action = array(
            'type' => $atts['type'],
            'target' => $atts['target'],
        );

        // Add parameters based on action type
        if ( in_array( $atts['type'], array( 'include_term_options', 'exclude_term_options', 'add_terms', 'remove_terms' ), true ) ) {
            $action['terms'] = $this->parse_id_list( $atts['terms'] );
        }

        if ( in_array( $atts['type'], array( 'include_group_options', 'exclude_group_options', 'add_groups', 'remove_groups', 'add_descendants', 'remove_descendants' ), true ) ) {
            $action['groups'] = $this->parse_id_list( $atts['groups'] );
        }

        if ( in_array( $atts['type'], array( 'set_min_items', 'set_max_items' ), true ) ) {
            $action['value'] = intval( $atts['value'] );
        }

        if ( 'set_show_when' === $atts['type'] ) {
            // Validate show_when values
            $valid_values = array( 'always', 'expanded', 'collapsed', 'never' );
            if ( in_array( $atts['value'], $valid_values, true ) ) {
                $action['value'] = $atts['value'];
            } else {
                return '<!-- Invalid show_when value: ' . esc_html( $atts['value'] ) . ' -->';
            }
        }

        // Emit notFoundMessage for selection actions that add terms/groups.
        $add_action_types = array( 'add_terms', 'add_groups', 'add_descendants' );
        if ( in_array( $atts['type'], $add_action_types, true ) && ! empty( $atts['not_found_message'] ) ) {
            $action['notFoundMessage'] = $atts['not_found_message'];
        }

        // Remember which groups each target field is acted on with; their members are
        // rendered once at the end of the form (render_group_members_map()).
        if ( ! empty( $action['groups'] ) && in_array( $atts['type'], array( 'include_group_options', 'exclude_group_options', 'add_groups', 'remove_groups' ), true ) ) {
            $form_id = $this->get_current_form_id();
            if ( $form_id ) {
                $known = self::$forms[ $form_id ]['group_actions'][ $atts['target'] ] ?? array();
                self::$forms[ $form_id ]['group_actions'][ $atts['target'] ] = array_merge( $known, $action['groups'] );
            }
        }

        if ( in_array( $atts['type'], array( 'add_terms', 'include_term_options' ), true ) && ! empty( $action['terms'] ) ) {
            $form_id = $this->get_current_form_id();
            if ( $form_id ) {
                $known = self::$forms[ $form_id ]['term_actions'][ $atts['target'] ] ?? array();
                self::$forms[ $form_id ]['term_actions'][ $atts['target'] ] = array_merge( $known, $action['terms'] );
            }
        }

        // Add action to current option
        self::$current_option['actions'][] = $action;

        // No output - data is collected for parent option
        return '';
    }

    /**
     * Parse comma-separated list of positive integer IDs.
     * Returns an array of unique positive integers.
     *
     * @since 1.0.0
     * @param array $input Comma-separated IDs.
     */
    private function parse_id_list( $input ) {
        if ( empty( $input ) ) {
            return array();
        }

        $ids = array();
        foreach ( explode( ',', $input ) as $part ) {
            $id = intval( trim( $part ) );
            if ( $id > 0 ) {
                $ids[] = $id;
            }
        }

        return array_unique( $ids );
    }

    /**
     * Render text field for search queries
     *
     * @since 1.0.0
     * @param array|string $atts Shortcode attributes.
     */
    private function render_text_field( $atts ) {
        // Track field type for validation
        $this->track_field_type( 'text', $atts['name'] );

        $classes = array( 'htax-field-wrapper', 'htax-field-text' );

        // Unified show_when handling
        $this->apply_show_when_classes( $classes, $atts['show_when'] );

        if ( 'true' !== $atts['enabled'] ) {
            $classes[] = 'htax-disabled';
        }
        if ( ! empty( $atts['class'] ) ) {
            $classes[] = $atts['class'];
        }

        $output  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" ';
        $output .= 'id="' . esc_attr( $atts['id'] ) . '-wrapper" ';
        $output .= 'data-field-name="' . esc_attr( $atts['name'] ) . '" ';
        $output .= 'data-field-type="text" ';
        $output .= 'data-search-in="' . esc_attr( $atts['search_in'] ) . '" ';
        if ( in_array( $atts['match'], array( 'any', 'all' ), true ) ) {
            $output .= 'data-match="' . esc_attr( $atts['match'] ) . '" ';
        }
        if ( ! empty( $atts['min_length_message'] ) ) {
            $output .= 'data-min-length-message="' . esc_attr( $atts['min_length_message'] ) . '" ';
        }
        $output .= '>';

        // Label
        if ( ! empty( $atts['label'] ) ) {
            $output .= '<label class="htax-field-label" for="' . esc_attr( $atts['id'] ) . '">';
            $output .= esc_html( $atts['label'] );
            $output .= '</label>';
        }

        // Preserve value after POST submission
        $field_value = $atts['default_value'] ?? '';
        if ( isset( $_POST['htax_post_search'] ) && isset( $_POST[ $atts['name'] ] ) ) {
            $field_value = sanitize_text_field( wp_unslash( $_POST[ $atts['name'] ] ) );
        }

        // Text input
        $output .= '<input type="text" ';
        $output .= 'id="' . esc_attr( $atts['id'] ) . '" ';
        $output .= 'name="' . esc_attr( $atts['name'] ) . '" ';
        $output .= 'class="htax-text-input" ';
        $output .= 'value="' . esc_attr( $field_value ) . '" ';
        $output .= 'placeholder="' . esc_attr( $atts['placeholder'] ?: __( 'Enter search terms...', 'hypertaxonomy' ) ) . '" ';
        if ( isset( $atts['min_length'] ) ) {
            $output .= 'data-min-length="' . intval( $atts['min_length'] ) . '" ';
        }
        $max_length = intval( $atts['max_length'] ?? 0 );
        if ( $max_length > 0 ) {
            $output .= 'maxlength="' . $max_length . '" ';
        }
        if ( 'true' !== $atts['enabled'] ) {
            $output .= 'disabled ';
        }
        $output .= '/>';
        $output .= '<div class="htax-validation-message" style="display:none;"></div>';
        $output .= '</div>';

        return $output;
    }

    /**
     * Add the CSS classes that show or hide a field or controller by its show_when setting.
     *
     * @since 1.0.0
     * @param string[] $classes   CSS classes, extended in place.
     * @param string   $show_when 'always', 'never', 'expanded' or 'collapsed'.
     */
    private function apply_show_when_classes( &$classes, $show_when ) {
        switch ( $show_when ) {
            case 'never':
                $classes[] = 'htax-hidden';
                break;
            case 'expanded':
                $classes[] = 'htax-show-expanded';
                break;
            case 'collapsed':
                $classes[] = 'htax-show-collapsed';
                break;
            // 'always' needs no special class
        }
    }

    /**
     * Render pills field (tag selector with autocomplete)
     *
     * @since 1.0.0
     * @param array|string $atts Shortcode attributes.
     */
    private function render_pills_field( $atts ) {
        // Get current form ID to make field names unique across multiple forms
        $form_id      = $this->get_current_form_id();
        $field_suffix = $form_id ? '_' . sanitize_key( $form_id ) : '';

        // The shortcode's show_icons, else the taxonomy's Icon Display setting.
        $show_icons = htax_get_icon_display( $atts['taxonomy'], (string) $atts['show_icons'] );

        $classes = array( 'htax-field-wrapper', 'htax-field-pills' );

        // Handle show_when consistently
        switch ( $atts['show_when'] ) {
            case 'never':
                $classes[] = 'htax-hidden';
                break;
            case 'expanded':
                $classes[] = 'htax-show-expanded';
                break;
            case 'collapsed':
                $classes[] = 'htax-show-collapsed';
                break;
            // 'always' needs no special class
        }

        if ( 'true' !== $atts['enabled'] ) {
            $classes[] = 'htax-disabled';
        }
        if ( ! empty( $atts['class'] ) ) {
            $classes[] = $atts['class'];
        }

        $output  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" ';
        $output .= 'id="' . esc_attr( $atts['id'] ) . '-wrapper" ';
        $output .= 'data-field-name="' . esc_attr( $atts['name'] ) . '" ';
        $output .= 'data-field-type="pills" ';
        $output .= 'data-taxonomy="' . esc_attr( $atts['taxonomy'] ) . '" ';
        $output .= 'data-show-when="' . esc_attr( $atts['show_when'] ) . '" ';

        // Add option pool configuration
        foreach ( array( 'include_term_options', 'include_group_options', 'include_descendant_options', 'exclude_term_options', 'exclude_group_options', 'exclude_descendant_options', 'filterby' ) as $key ) {
            if ( ! empty( $atts[ $key ] ) ) {
                $output .= 'data-' . str_replace( '_', '-', $key ) . '="' . esc_attr( $atts[ $key ] ) . '" ';
            }
        }
        if ( 'term' === $atts['taxonomy_type'] ) {
            $output .= 'data-taxonomy-type="term" ';
        }

        // Add initial selection configuration
        foreach ( array( 'add_terms', 'add_descendants', 'remove_terms', 'remove_descendants' ) as $key ) {
            if ( ! empty( $atts[ $key ] ) ) {
                $output .= 'data-' . str_replace( '_', '-', $key ) . '="' . esc_attr( $atts[ $key ] ) . '" ';
            }
        }

        // Add constraints
        $output .= 'data-min-items="' . intval( $atts['min_items'] ) . '" ';
        $output .= 'data-max-items="' . intval( $atts['max_items'] ) . '" ';

        // Icon display setting
        $output .= 'data-show-icons="' . esc_attr( $show_icons ) . '" ';

        $has_groups = ! empty( $atts['include_group_options'] ) || ! empty( $atts['include_descendant_options'] );
        if ( 'true' !== $atts['prefetch'] || ! $has_groups ) {
            $output .= 'data-prefetch="false" ';
        }
        if ( 'true' !== $atts['suggest_on_focus'] ) {
            $output .= 'data-suggest-on-focus="false" ';
        }

        // Match parameter (how to match selected terms: any/all/none)
        $output .= 'data-match="' . esc_attr( $atts['match'] ) . '" ';
        if ( 'all' !== $atts['expand'] ) {
            $output .= 'data-expand-types="' . esc_attr( $atts['expand'] ) . '" ';
        }

        list( $atts['min_items_message'], $atts['max_items_message'] ) = $this->items_messages( $atts );
        if ( ! empty( $atts['min_items_message'] ) ) {
            $output .= 'data-min-items-message="' . esc_attr( $atts['min_items_message'] ) . '" ';
        }
        if ( ! empty( $atts['max_items_message'] ) ) {
            $output .= 'data-max-items-message="' . esc_attr( $atts['max_items_message'] ) . '" ';
        }

        $output .= '>';

        // Label — associated with the autocomplete input via its id.
        if ( ! empty( $atts['label'] ) ) {
            $output .= '<label class="htax-field-label" for="' . esc_attr( $atts['id'] ) . '-input">';
            $output .= esc_html( $atts['label'] );
            if ( intval( $atts['min_items'] ) >= 1 ) {
                $output .= ' <span class="htax-required">*</span>';
            }
            $output .= '</label>';
        }

        // Pills container with autocomplete input inside.
        $output .= '<div class="htax-tag-container htax-pills-container"';
        if ( ! empty( $atts['max_rows'] ) ) {
            $output .= ' data-max-rows="' . intval( $atts['max_rows'] ) . '"';
        }
        $output .= '>';
        // Pills are added dynamically by JS before the input.
        $output .= '<input type="text" ';
        $output .= 'id="' . esc_attr( $atts['id'] ) . '-input" ';
        $output .= 'class="htax-search htax-pills-input" ';
        $output .= 'placeholder="' . esc_attr( $atts['placeholder'] ?: __( 'Type to search...', 'hypertaxonomy' ) ) . '" ';
        if ( 'true' !== $atts['enabled'] ) {
            $output .= 'disabled ';
        }
        $output .= '/>';
        $output .= '</div>';

        // Validation message (shown by JS when min/max constraints not met)
        $output .= '<div class="htax-validation-message" aria-live="polite"></div>';

        // Preserve value after POST submission
        // Use form-specific field names to prevent conflicts between multiple forms
        $pills_field_name = $atts['name'] . $field_suffix;
        $pills_value      = '';
        if ( isset( $_POST['htax_post_search'] ) && isset( $_POST[ $pills_field_name ] ) ) {
            $pills_value = sanitize_text_field( wp_unslash( $_POST[ $pills_field_name ] ) );
        }

        // Hidden field to store selected values
        $output .= '<input type="hidden" ';
        $output .= 'name="' . esc_attr( $pills_field_name ) . '" ';
        $output .= 'class="htax-pills-value" ';
        $output .= 'value="' . esc_attr( $pills_value ) . '" />';

        // Hidden field to store available terms pool (for POST restoration)
        $available_field_name  = $atts['name'] . '_available' . $field_suffix;
        $available_terms_value = '';
        if ( isset( $_POST['htax_post_search'] ) && isset( $_POST[ $available_field_name ] ) ) {
            $available_terms_value = sanitize_text_field( wp_unslash( $_POST[ $available_field_name ] ) );
        }
        $output .= '<input type="hidden" ';
        $output .= 'name="' . esc_attr( $available_field_name ) . '" ';
        $output .= 'class="htax-pills-available" ';
        $output .= 'value="' . esc_attr( $available_terms_value ) . '" />';

        // Hidden field to store term metadata (for POST restoration)
        $termdata_field_name = $atts['name'] . '_termdata' . $field_suffix;
        $term_data_value     = '';
        if ( isset( $_POST['htax_post_search'] ) && isset( $_POST[ $termdata_field_name ] ) ) {
            // Labels of the submitted pills, as JSON; sanitized, then passed back to the form.
            $term_data       = htax_decode_json_request( wp_unslash( $_POST[ $termdata_field_name ] ) );
            $term_data_value = null === $term_data ? '' : (string) wp_json_encode( $term_data );
        } elseif ( ! empty( $atts['add_terms'] ) ) {
            // Seed names/icons for the initial selection so its pills are labeled even
            // when there is no prefetched option pool to supply them.
            $seed_ids = htax_parse_term_ids( $atts['add_terms'], $atts['taxonomy'] );
            $seed     = $seed_ids ? get_terms( array(
                'taxonomy'   => $atts['taxonomy'],
                'include'    => $seed_ids,
                'hide_empty' => false,
            ) ) : array();
            if ( ! is_wp_error( $seed ) && $seed ) {
                $term_data_value = wp_json_encode( $this->build_terms_data( $seed, $atts['taxonomy'], $show_icons ) );
            }
        }
        $output .= '<input type="hidden" ';
        $output .= 'name="' . esc_attr( $termdata_field_name ) . '" ';
        $output .= 'class="htax-pills-termdata" ';
        $output .= 'value="' . esc_attr( $term_data_value ) . '" />';

        $output .= '</div>';

        return $output;
    }

    /**
     * Render checklist field (hierarchical checkboxes)
     */
    /**
     * The min/max validation messages for a field: the shortcode's own, or a translated default.
     *
     * @since 1.0.0
     *
     * @param array $atts Field attributes with min_items, max_items and their messages.
     * @return string[] The minimum message and the maximum message; empty when that limit is off.
     */
    private function items_messages( array $atts ): array {
        $min     = (int) ( $atts['min_items'] ?? 0 );
        $max     = (int) ( $atts['max_items'] ?? 0 );
        $min_msg = (string) ( $atts['min_items_message'] ?? '' );
        $max_msg = (string) ( $atts['max_items_message'] ?? '' );
        if ( '' === $min_msg && $min > 0 ) {
            /* translators: %d: the least number of items the visitor must select */
            $min_msg = sprintf( _n( 'Please select at least %d item.', 'Please select at least %d items.', $min, 'hypertaxonomy' ), $min );
        }
        if ( '' === $max_msg && $max > 0 ) {
            /* translators: %d: the most items the visitor may select */
            $max_msg = sprintf( _n( 'Please select no more than %d item.', 'Please select no more than %d items.', $max, 'hypertaxonomy' ), $max );
        }
        return array( $min_msg, $max_msg );
    }

    /**
     * Render a checklist field: the taxonomy's terms as checkboxes, flat or hierarchical.
     *
     * @since 1.0.0
     * @param array $atts Field shortcode attributes.
     * @return string Field HTML.
     */
    private function render_checklist_field( $atts ) {
        // Get current form ID to make field names unique across multiple forms
        $form_id      = $this->get_current_form_id();
        $field_suffix = $form_id ? '_' . sanitize_key( $form_id ) : '';

        // The shortcode's show_icons, else the taxonomy's Icon Display setting.
        $show_icons = htax_get_icon_display( $atts['taxonomy'], (string) $atts['show_icons'] );

        $classes = array( 'htax-field-wrapper', 'htax-field-checklist' );
        // Match pills field: use htax-hidden for never (htax-show-never has no CSS rule).
        switch ( $atts['show_when'] ) {
            case 'never':
                $classes[] = 'htax-hidden';
                break;
            case 'expanded':
                $classes[] = 'htax-show-expanded';
                break;
            case 'collapsed':
                $classes[] = 'htax-show-collapsed';
                break;
        }
        if ( 'true' !== $atts['enabled'] ) {
            $classes[] = 'htax-disabled';
        }
        if ( ! empty( $atts['class'] ) ) {
            $classes[] = $atts['class'];
        }

        // Route to descendant-options renderer (term mode) or expand into include_group_options (post mode).
        if ( ! empty( $atts['include_descendant_options'] ) ) {
            if ( 'term' === $atts['taxonomy_type'] ) {
                return $this->render_descendant_options_checklist( $atts, $classes, $field_suffix );
            }
            // Post mode: options are member terms of the descendant groups, not the groups themselves.
            // Expand descendant group IDs and fold them into include_group_options so the regular
            // renderer fetches their members.
            $root_ids = htax_parse_term_ids( $atts['include_descendant_options'], HTAX_GROUP_TAXONOMY );
            $desc_ids = array_values( array_diff( htax_get_group_hierarchy( $root_ids ), $root_ids ) );
            if ( ! empty( $atts['exclude_descendant_options'] ) ) {
                $branch_ids     = htax_parse_term_ids( $atts['exclude_descendant_options'], HTAX_GROUP_TAXONOMY );
                $subtree_remove = array();
                foreach ( $branch_ids as $bid ) {
                    $ch = get_term_children( $bid, HTAX_GROUP_TAXONOMY );
                    if ( ! is_wp_error( $ch ) ) {
                        $subtree_remove = array_merge( $subtree_remove, array_map( 'intval', $ch ) );
                    }
                }
                $desc_ids = array_values( array_diff( $desc_ids, $subtree_remove ) );
            }
            $existing                      = ! empty( $atts['include_group_options'] ) ? htax_parse_term_ids( $atts['include_group_options'], HTAX_GROUP_TAXONOMY ) : array();
            $atts['include_group_options'] = implode( ',', array_unique( array_merge( $existing, $desc_ids ) ) );
        }

        $output  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" ';
        $output .= 'id="' . esc_attr( $atts['id'] ) . '-wrapper" ';
        $output .= 'data-field-name="' . esc_attr( $atts['name'] ) . '" ';
        $output .= 'data-field-type="checklist" ';
        $output .= 'data-taxonomy="' . esc_attr( $atts['taxonomy'] ) . '" ';
        $output .= 'data-show-when="' . esc_attr( $atts['show_when'] ) . '" ';
        $output .= 'data-show-icons="' . esc_attr( $show_icons ) . '" ';
        $output .= 'data-match="' . esc_attr( $atts['match'] ) . '" ';
        if ( 'all' !== $atts['expand'] ) {
            $output .= 'data-expand-types="' . esc_attr( $atts['expand'] ) . '" ';
        }
        if ( ! empty( $atts['filterby'] ) ) {
            $output .= 'data-filterby="' . esc_attr( $atts['filterby'] ) . '" ';
        }
        if ( 'term' === $atts['taxonomy_type'] ) {
            $output .= 'data-taxonomy-type="term" ';
        }
        if ( ! empty( $atts['add_descendants'] ) ) {
            $output .= 'data-add-descendants="' . esc_attr( $atts['add_descendants'] ) . '" ';
        }
        if ( ! empty( $atts['remove_descendants'] ) ) {
            $output .= 'data-remove-descendants="' . esc_attr( $atts['remove_descendants'] ) . '" ';
        }
        $output .= '>';

        // A checklist is a group of checkboxes with no single target input, so the field
        // label is rendered as a <p> with an id rather than a <label> (which would trigger
        // "label not associated" browser warnings).  The checklist container uses
        // role="group" + aria-labelledby to associate the heading semantically.
        if ( ! empty( $atts['label'] ) ) {
            $output .= '<p id="' . esc_attr( $atts['id'] ) . '-label" class="htax-field-label">';
            $output .= esc_html( $atts['label'] );
            if ( intval( $atts['min_items'] ) >= 1 ) {
                $output .= ' <span class="htax-required">*</span>';
            }
            $output .= '</p>';
        }

        // Get terms
        $terms = $this->get_field_terms( $atts );

        // Add icon display setting and field suffix to atts for sub-rendering
        $atts['_show_icons']   = $show_icons;
        $atts['_field_suffix'] = $field_suffix;

        if ( ! empty( $terms ) ) {
            $output .= '<div class="htax-checklist-container" ';
            $output .= 'role="group" ';
            if ( ! empty( $atts['label'] ) ) {
                $output .= 'aria-labelledby="' . esc_attr( $atts['id'] ) . '-label" ';
            }
            $output                           .= 'data-min-items="' . intval( $atts['min_items'] ) . '" ';
            $output                           .= 'data-max-items="' . intval( $atts['max_items'] ) . '" ';
            list( $min_message, $max_message ) = $this->items_messages( $atts );
            if ( '' !== $min_message ) {
                $output .= 'data-min-items-message="' . esc_attr( $min_message ) . '" ';
            }
            if ( '' !== $max_message ) {
                $output .= 'data-max-items-message="' . esc_attr( $max_message ) . '" ';
            }
            if ( ! empty( $atts['max_rows'] ) ) {
                $output .= 'data-max-rows="' . intval( $atts['max_rows'] ) . '" ';
            }
            $output .= '>';

            if ( 'true' === $atts['hierarchical'] && is_taxonomy_hierarchical( $atts['taxonomy'] ) ) {
                $output .= $this->render_hierarchical_checklist( $terms, $atts );
            } else {
                $output .= $this->render_flat_checklist( $terms, $atts );
            }

            $output .= '</div>';
        }

        $output .= '</div>';

        return $output;
    }

    /**
     * Get the selected term IDs for a checklist field.
     *
     * Returns add_terms minus remove_terms from the shortcode attributes, overridden by
     * POST data when a post-search form was submitted.
     *
     * @since 1.0.0
     *
     * @param array $atts Field attributes (uses 'add_terms', 'remove_terms', 'name', '_field_suffix').
     * @return int[] Array of selected term IDs.
     */
    private function get_default_terms_for_field( $atts ) {
        $default_terms = array_values( array_diff(
            htax_parse_term_ids( $atts['add_terms'], $atts['taxonomy'] ),
            htax_parse_term_ids( $atts['remove_terms'] ?? '', $atts['taxonomy'] )
        ) );

        $field_suffix = isset( $atts['_field_suffix'] ) ? $atts['_field_suffix'] : '';
        $field_name   = $atts['name'] . $field_suffix;

        if ( isset( $_POST['htax_post_search'] ) && isset( $_POST[ $field_name ] ) && is_array( $_POST[ $field_name ] ) ) {
            $default_terms = array_map( 'intval', $_POST[ $field_name ] );
        }

        return $default_terms;
    }

    /**
     * Render hierarchical checklist
     *
     * @since 1.0.0
     * @param WP_Term[]    $terms  Term objects.
     * @param array|string $atts   Shortcode attributes.
     * @param int          $parent Parent term ID.
     * @param int          $depth  Nesting depth, 0 at the top level.
     */
    private function render_hierarchical_checklist( $terms, $atts, $parent = 0, $depth = 0 ) {
        $output    = '';
        $max_depth = intval( $atts['max_depth'] );

        // Check depth limit: -1 = unlimited, 0 = no subcategories, >0 = limited
        if ( $max_depth >= 0 && $depth >= $max_depth ) {
            return $output;
        }

        $default_terms = $this->get_default_terms_for_field( $atts );
        $field_suffix  = isset( $atts['_field_suffix'] ) ? $atts['_field_suffix'] : '';
        $field_name    = $atts['name'] . $field_suffix;

        // At the top level, a term whose parent is not among the options (e.g. an
        // include_term_options list of subcategories) is a root, not an orphan to drop.
        $present = array();
        if ( 0 === $depth ) {
            foreach ( $terms as $t ) {
                $present[ (int) $t->term_id ] = true;
            }
        }

        foreach ( $terms as $term ) {
            if ( 0 === $depth ) {
                if ( $term->parent && isset( $present[ (int) $term->parent ] ) ) {
                    continue;
                }
            } elseif ( (int) $term->parent !== (int) $parent ) {
                continue;
            }

            $checked = in_array( (int) $term->term_id, array_map( 'intval', (array) $default_terms ), true ) ? 'checked' : '';
            $indent  = $depth * 20;

            $output .= '<div class="htax-checklist-item"';
            $output .= ' data-term-id="' . esc_attr( $term->term_id ) . '"';
            $output .= ' data-parent-id="' . esc_attr( $term->parent ) . '"';
            $output .= ' style="padding-inline-start: ' . $indent . 'px;">';
            $output .= $this->render_checklist_item_label( $term, $atts, $field_name, $checked );
            $output .= '</div>';

            // Render children (after closing parent div, not nested inside)
            $output .= $this->render_hierarchical_checklist( $terms, $atts, $term->term_id, $depth + 1 );
        }

        return $output;
    }

    /**
     * Render a checklist item's label: its checkbox, icon, name and optional count.
     *
     * @since 1.0.0
     *
     * @param WP_Term $term       Term.
     * @param array   $atts       Field attributes.
     * @param string  $field_name Input name, without the [] suffix.
     * @param string  $checked    'checked' or ''.
     * @return string HTML.
     */
    private function render_checklist_item_label( $term, $atts, $field_name, $checked ) {
        $output  = '<label>';
        $output .= '<input type="checkbox" ';
        $output .= 'name="' . esc_attr( $field_name ) . '[]" ';
        $output .= 'value="' . esc_attr( $term->term_id ) . '" ';
        $output .= 'data-term-name="' . esc_attr( $term->name ) . '" ';
        $output .= $checked . ' ';
        if ( 'true' !== $atts['enabled'] ) {
            $output .= 'disabled ';
        }
        $output .= '/>';
        $output .= $this->render_checklist_item_icon( $term, isset( $atts['_show_icons'] ) ? $atts['_show_icons'] : 'never' );
        $output .= ' ' . esc_html( $term->name );
        if ( 'true' === $atts['show_count'] ) {
            $output .= ' <span class="htax-count">(' . $term->count . ')</span>';
        }
        $output .= '</label>';
        return $output;
    }

    /**
     * Render flat checklist
     *
     * @since 1.0.0
     * @param WP_Term[]    $terms Term objects.
     * @param array|string $atts  Shortcode attributes.
     */
    private function render_flat_checklist( $terms, $atts ) {
        $output = '';

        $default_terms = $this->get_default_terms_for_field( $atts );
        $field_suffix  = isset( $atts['_field_suffix'] ) ? $atts['_field_suffix'] : '';
        $field_name    = $atts['name'] . $field_suffix;

        foreach ( $terms as $term ) {
            $checked = in_array( (int) $term->term_id, array_map( 'intval', (array) $default_terms ), true ) ? 'checked' : '';

            // data-term-id identifies the item for controller selection actions (as in the hierarchical renderer).
            $output .= '<div class="htax-checklist-item" data-term-id="' . esc_attr( $term->term_id ) . '">';
            $output .= $this->render_checklist_item_label( $term, $atts, $field_name, $checked );
            $output .= '</div>';
        }

        return $output;
    }

    /**
     * Render a checklist where options are group descendants.
     * Used when include_descendant_options is set.
     *
     * include_descendant_options — root group ID(s); all descendants become options (roots excluded).
     * exclude_term_options       — specific group term IDs to exclude from the displayed set.
     * hierarchical               — 'true' renders a nested tree; 'false' renders a flat sorted list.
     * filterby                   — comma-separated taxonomy slugs; submitted group IDs are expanded
     *                              to member terms in these taxonomies at query time.
     *
     * @since 1.0.0
     * @param array|string $atts         Shortcode attributes.
     * @param string[]     $classes      CSS classes.
     * @param string       $field_suffix Suffix for the field names.
     */
    private function render_descendant_options_checklist( $atts, $classes, $field_suffix ) {
        $root_ids    = htax_parse_term_ids( $atts['include_descendant_options'], HTAX_GROUP_TAXONOMY );
        $exclude_ids = ! empty( $atts['exclude_term_options'] ) ? htax_parse_term_ids( $atts['exclude_term_options'], $atts['taxonomy'] ) : array();

        if ( empty( $root_ids ) ) {
            return '';
        }

        // All descendants of the root groups, excluding the roots themselves
        $all_ids = array_values( array_diff( htax_get_group_hierarchy( $root_ids ), $root_ids ) );

        // Prune branches: keep the specified nodes but remove everything below them
        if ( ! empty( $atts['exclude_descendant_options'] ) ) {
            $branch_ids     = htax_parse_term_ids( $atts['exclude_descendant_options'], HTAX_GROUP_TAXONOMY );
            $subtree_remove = array();
            foreach ( $branch_ids as $branch_id ) {
                $branch_children = get_term_children( $branch_id, $atts['taxonomy'] );
                if ( ! is_wp_error( $branch_children ) ) {
                    $subtree_remove = array_merge( $subtree_remove, array_map( 'intval', $branch_children ) );
                }
            }
            if ( ! empty( $subtree_remove ) ) {
                $all_ids = array_values( array_diff( $all_ids, $subtree_remove ) );
            }
        }

        if ( ! empty( $exclude_ids ) ) {
            $all_ids = array_values( array_diff( $all_ids, $exclude_ids ) );
        }
        // HyperTaxonomy's own term queries include hidden terms; the options must not.
        $all_ids = $this->filter_visible_term_ids( $all_ids, $atts['taxonomy'] );

        if ( empty( $all_ids ) ) {
            return '';
        }

        $group_terms = get_terms( array(
            'taxonomy'   => $atts['taxonomy'],
            'include'    => $all_ids,
            'hide_empty' => false,
            'orderby'    => 'name',
            'order'      => 'ASC',
        ) );

        if ( is_wp_error( $group_terms ) || empty( $group_terms ) ) {
            return '';
        }

        // POST state restoration
        $field_name  = $atts['name'] . $field_suffix;
        $post_values = ( isset( $_POST['htax_post_search'] ) && isset( $_POST[ $field_name ] ) )
            ? array_map( 'intval', (array) wp_unslash( $_POST[ $field_name ] ) )
            : null;

        $output  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" ';
        $output .= 'id="' . esc_attr( $atts['id'] ) . '-wrapper" ';
        $output .= 'data-field-name="' . esc_attr( $atts['name'] ) . '" ';
        $output .= 'data-field-type="checklist" ';
        $output .= 'data-taxonomy="' . esc_attr( $atts['taxonomy'] ) . '" ';
        $output .= 'data-match="' . esc_attr( $atts['match'] ) . '" ';
        $output .= 'data-show-when="' . esc_attr( $atts['show_when'] ) . '"';
        $output .= ' data-taxonomy-type="term"';
        if ( ! empty( $atts['filterby'] ) ) {
            $output .= ' data-filterby="' . esc_attr( $atts['filterby'] ) . '"';
        }
        if ( ! empty( $atts['add_descendants'] ) ) {
            $output .= ' data-add-descendants="' . esc_attr( $atts['add_descendants'] ) . '"';
        }
        if ( ! empty( $atts['remove_descendants'] ) ) {
            $output .= ' data-remove-descendants="' . esc_attr( $atts['remove_descendants'] ) . '"';
        }
        $output .= '>';

        if ( ! empty( $atts['label'] ) ) {
            $output .= '<p id="' . esc_attr( $atts['id'] ) . '-label" class="htax-field-label">';
            $output .= esc_html( $atts['label'] );
            $output .= '</p>';
        }

        $output .= '<div class="htax-checklist-container" role="group"';
        if ( ! empty( $atts['label'] ) ) {
            $output .= ' aria-labelledby="' . esc_attr( $atts['id'] ) . '-label"';
        }
        $output                           .= ' data-min-items="' . intval( $atts['min_items'] ) . '"';
        $output                           .= ' data-max-items="' . intval( $atts['max_items'] ) . '"';
        list( $min_message, $max_message ) = $this->items_messages( $atts );
        if ( '' !== $min_message ) {
            $output .= ' data-min-items-message="' . esc_attr( $min_message ) . '"';
        }
        if ( '' !== $max_message ) {
            $output .= ' data-max-items-message="' . esc_attr( $max_message ) . '"';
        }
        if ( ! empty( $atts['max_rows'] ) ) {
            $output .= ' data-max-rows="' . intval( $atts['max_rows'] ) . '"';
        }
        $output .= '>';

        if ( 'true' === $atts['hierarchical'] ) {
            $all_id_set = array_flip( $all_ids );
            $by_parent  = array();
            foreach ( $group_terms as $g ) {
                $parent_key                 = isset( $all_id_set[ $g->parent ] ) ? $g->parent : 0;
                $by_parent[ $parent_key ][] = $g;
            }
            foreach ( isset( $by_parent[0] ) ? $by_parent[0] : array() as $g ) {
                $output .= $this->render_descendant_option_tree( $g, $by_parent, $field_name, $post_values, 0 );
            }
        } else {
            foreach ( $group_terms as $g ) {
                $output .= $this->render_descendant_option_item( $g, $field_name, $post_values );
            }
        }

        $output .= '</div>';
        $output .= '</div>';
        return $output;
    }

    /**
     * Recursively render a descendant group and its children as a nested checklist.
     *
     * @since 1.0.0
     * @param WP_Term $group       Group term object.
     * @param array   $by_parent   Terms grouped by parent term ID.
     * @param string  $field_name  Form field name.
     * @param array   $post_values Submitted form values.
     * @param int     $depth       Nesting depth, 0 at the top level.
     */
    private function render_descendant_option_tree( $group, $by_parent, $field_name, $post_values, $depth ) {
        $output   = $this->render_descendant_option_item( $group, $field_name, $post_values, $depth );
        $children = isset( $by_parent[ $group->term_id ] ) ? $by_parent[ $group->term_id ] : array();
        foreach ( $children as $child ) {
            $output .= $this->render_descendant_option_tree( $child, $by_parent, $field_name, $post_values, $depth + 1 );
        }
        return $output;
    }

    /**
     * Render a single descendant group as a checkbox item.
     *
     * @since 1.0.0
     * @param WP_Term $group       Group term object.
     * @param string  $field_name  Form field name.
     * @param array   $post_values Submitted form values.
     * @param int     $depth       Nesting depth, 0 at the top level.
     */
    private function render_descendant_option_item( $group, $field_name, $post_values, $depth = 0 ) {
        $checked = ( null !== $post_values && in_array( $group->term_id, $post_values, true ) ) ? 'checked ' : '';
        $indent  = $depth * 16;
        $output  = '<div class="htax-checklist-item"';
        $output .= ' data-term-id="' . esc_attr( $group->term_id ) . '"';
        $output .= ' data-parent-id="' . esc_attr( $group->parent ) . '"';
        if ( $indent ) {
            $output .= ' style="padding-inline-start:' . $indent . 'px"';
        }
        $output .= '><label>';
        $output .= '<input type="checkbox" ';
        $output .= 'name="' . esc_attr( $field_name ) . '[]" ';
        $output .= 'value="' . esc_attr( $group->term_id ) . '" ';
        $output .= $checked . '/>';
        $output .= ' ' . esc_html( $group->name );
        $output .= '</label></div>';
        return $output;
    }

    /**
     * Render icon HTML for a single checklist item.
     *
     * Returns an <img> for terms that have an icon set, a colored placeholder span
     * when show_icons is 'always', or an empty string when nothing should display.
     *
     * @since 1.0.0
     *
     * @param WP_Term $term       Term object.
     * @param string  $show_icons 'when_available', 'always', or 'never'.
     * @return string Icon HTML or empty string.
     */
    private function render_checklist_item_icon( $term, $show_icons ) {
        return htax_get_term_icon_display_html( $term, $show_icons, 'small', array( 'class' => 'htax-pill-icon' ) );
    }

    /**
     * Build terms_data array (name, icon_url, placeholder_color) for a list of WP_Term objects.
     * Used by the AJAX prefetch methods and to seed the pills field's initial selection.
     *
     * @since 1.0.0
     * @param array  $terms      Term objects.
     * @param string $taxonomy   Taxonomy slug.
     * @param string $show_icons 'always', 'when_available', 'never', or '' for the taxonomy's
     *                           Icon Display setting.
     */
    private function build_terms_data( array $terms, string $taxonomy, string $show_icons ): array {
        $show_icons = htax_get_icon_display( $taxonomy, $show_icons );
        $terms_data = array();
        if ( 'never' !== $show_icons ) {
            htax_prime_term_icons( $terms );
        }

        foreach ( $terms as $term ) {
            $icon_url          = null;
            $placeholder_color = null;
            if ( 'never' !== $show_icons ) {
                $icon_url = htax_get_term_icon_url( $term, 'small' ) ?: null;
                if ( ! $icon_url && 'always' === $show_icons ) {
                    $placeholder_color = HyperTaxonomy_Term_Icons::get_color_for_slug( $term->slug );
                }
            }
            $terms_data[ $term->term_id ] = array(
                'name'              => wp_specialchars_decode( $term->name, ENT_QUOTES ),
                'parent'            => (int) $term->parent,
                'count'             => (int) $term->count,
                'icon_url'          => $icon_url,
                'placeholder_color' => $placeholder_color,
            );
        }

        return $terms_data;
    }

    /**
     * Render hidden field
     *
     * @since 1.0.0
     * @param array|string $atts Shortcode attributes.
     */
    private function render_hidden_field( $atts ) {
        $min_items = intval( $atts['min_items'] );
        $max_items = intval( $atts['max_items'] );

        $output  = '<input type="hidden" ';
        $output .= 'id="' . esc_attr( $atts['id'] ) . '" ';
        $output .= 'name="' . esc_attr( $atts['name'] ) . '" ';
        $output .= 'value="" ';
        $output .= 'class="htax-field-wrapper" ';
        $output .= 'data-field-name="' . esc_attr( $atts['name'] ) . '" ';
        $output .= 'data-field-type="hidden" ';
        $output .= 'data-taxonomy="' . esc_attr( $atts['taxonomy'] ) . '" ';
        $output .= 'data-match="' . esc_attr( $atts['match'] ) . '" ';
        if ( 'all' !== $atts['expand'] ) {
            $output .= 'data-expand-types="' . esc_attr( $atts['expand'] ) . '" ';
        }
        if ( ! empty( $atts['filterby'] ) ) {
            $output .= 'data-filterby="' . esc_attr( $atts['filterby'] ) . '" ';
        }
        if ( $min_items > 0 ) {
            $output .= 'data-min-items="' . $min_items . '" ';
        }
        if ( $max_items > 0 ) {
            $output .= 'data-max-items="' . $max_items . '" ';
        }

        if ( ! empty( $atts['add_terms'] ) ) {
            $output .= 'data-add-terms="' . esc_attr( $atts['add_terms'] ) . '" ';
        }
        if ( ! empty( $atts['remove_terms'] ) ) {
            $output .= 'data-remove-terms="' . esc_attr( $atts['remove_terms'] ) . '" ';
        }
        if ( ! empty( $atts['_include_term_ids'] ) ) {
            $output .= 'data-include-term-options="' . esc_attr( implode( ',', $atts['_include_term_ids'] ) ) . '" ';
        }
        if ( ! empty( $atts['_group_ids'] ) ) {
            $output .= 'data-group-ids="' . esc_attr( implode( ',', $atts['_group_ids'] ) ) . '" ';
        }
        if ( ! empty( $atts['_groups_map'] ) ) {
            $output .= "data-groups-map='" . esc_attr( wp_json_encode( $atts['_groups_map'] ) ) . "' ";
        }

        $output .= '/>';

        // Validation message span — visible sibling for min/max constraint messages.
        $has_messages = $min_items > 0 || $max_items > 0;
        if ( $has_messages ) {
            $output .= '<span class="htax-validation-message htax-hidden-field-message" style="display:none;"';
            list( $atts['min_items_message'], $atts['max_items_message'] ) = $this->items_messages( $atts );
            if ( ! empty( $atts['min_items_message'] ) ) {
                $output .= ' data-min-items-message="' . esc_attr( $atts['min_items_message'] ) . '"';
            }
            if ( ! empty( $atts['max_items_message'] ) ) {
                $output .= ' data-max-items-message="' . esc_attr( $atts['max_items_message'] ) . '"';
            }
            $output .= '></span>';
        }

        return $output;
    }

    /**
     * Render a link or button controller, which wraps content holding links or buttons with data-actions.
     *
     * @since 1.0.0
     *
     * @param array  $atts    Controller attributes.
     * @param string $content Shortcode content.
     * @param string $type    'link' or 'button'.
     * @return string HTML.
     */
    private function render_wrapped_controller( $atts, $content, $type ) {
        $classes   = array( 'htax-controller-wrapper', 'htax-controller-' . $type );
        $classes[] = 'htax-show-' . $atts['show_when'];
        if ( 'never' === $atts['show_when'] ) {
            $classes[] = 'htax-hidden';
        }
        if ( 'true' !== $atts['enabled'] ) {
            $classes[] = 'htax-disabled';
        }
        if ( ! empty( $atts['class'] ) ) {
            $classes[] = $atts['class'];
        }

        $output  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" ';
        $output .= 'id="' . esc_attr( $atts['id'] ) . '-wrapper" ';
        $output .= 'data-controller-name="' . esc_attr( $atts['name'] ) . '" ';
        $output .= 'data-controller-type="' . esc_attr( $type ) . '" ';
        $output .= $this->get_group_data_attr();
        $output .= '>';

        // The author's HTML around the nested field shortcodes; the shortcodes expand afterwards.
        $output .= do_shortcode( wp_kses_post( (string) $content ) );

        $output .= '</div>';

        return $output;
    }

    /**
     * Get group data attribute if controller is inside a group
     *
     * @since 1.0.0
     */
    private function get_group_data_attr() {
        if ( ! empty( self::$current_group ) ) {
            return 'data-group-name="' . esc_attr( self::$current_group ) . '" ';
        }
        return '';
    }

    /**
     * Render radio controller
     *
     * @since 1.0.0
     * @param array|string $atts    Shortcode attributes.
     * @param array        $options Options of the controller.
     */
    private function render_radio_controller( $atts, $options ) {
        $classes   = array( 'htax-controller-wrapper', 'htax-controller-radio' );
        $classes[] = 'htax-show-' . $atts['show_when'];
        if ( 'never' === $atts['show_when'] ) {
            $classes[] = 'htax-hidden';
        }
        if ( 'true' !== $atts['enabled'] ) {
            $classes[] = 'htax-disabled';
        }
        if ( 'true' === $atts['inline'] ) {
            $classes[] = 'htax-inline';
        }
        if ( ! empty( $atts['class'] ) ) {
            $classes[] = $atts['class'];
        }

        $output  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" ';
        $output .= 'id="' . esc_attr( $atts['id'] ) . '-wrapper" ';
        $output .= 'data-controller-name="' . esc_attr( $atts['name'] ) . '" ';
        $output .= 'data-controller-type="radio" ';
        $output .= $this->get_group_data_attr();
        $output .= '>';

        // Label
        if ( ! empty( $atts['label'] ) ) {
            $output .= '<div class="htax-controller-label">';
            $output .= esc_html( $atts['label'] );
            if ( 'true' === $atts['required'] ) {
                $output .= ' <span class="htax-required">*</span>';
            }
            $output .= '</div>';
        }

        $output .= '<div class="htax-radio-group">';

        foreach ( $options as $option ) {
            $option_id = $atts['id'] . '-' . sanitize_key( $option['value'] );
            $checked   = $option['default'] ? 'checked' : '';

            $output .= '<div class="htax-radio-item">';
            $output .= '<label for="' . esc_attr( $option_id ) . '">';
            $output .= '<input type="radio" ';
            $output .= 'id="' . esc_attr( $option_id ) . '" ';
            $output .= 'name="' . esc_attr( $atts['name'] ) . '" ';
            $output .= 'value="' . esc_attr( $option['value'] ) . '" ';
            if ( ! empty( $option['actions'] ) ) {
                $output .= 'data-actions=\'' . esc_attr( wp_json_encode( array( 'actions' => $option['actions'] ) ) ) . '\' ';
            }
            $output .= $checked . ' ';
            if ( 'true' !== $atts['enabled'] ) {
                $output .= 'disabled ';
            }
            $output .= '/>';
            $output .= ' ' . esc_html( $option['label'] );
            $output .= '</label>';
            $output .= '</div>';
        }

        $output .= '</div>';
        $output .= '</div>';

        return $output;
    }

    /**
     * Parse and cache the htax_ui_state JSON submitted with a POST search.
     * Returns the full decoded array, or an empty array when not a POST search or JSON is invalid.
     *
     * @since 1.0.0
     */
    private function get_saved_ui_state(): array {
        static $parsed = false;
        static $saved  = array();

        if ( ! $parsed ) {
            $parsed = true;
            if ( isset( $_POST['htax_post_search'], $_POST['htax_ui_state'] ) ) {
                // The state is a flat JSON object of short keys and keyword values, which
                // sanitize_text_field() leaves intact; each entry is then validated below.
                $decoded = json_decode( sanitize_text_field( wp_unslash( $_POST['htax_ui_state'] ) ), true );
                if ( is_array( $decoded ) ) {
                    $valid_show_when = array( 'always', 'expanded', 'collapsed', 'never' );
                    foreach ( $decoded as $key => $value ) {
                        if ( ! is_string( $key ) || ! is_string( $value ) || sanitize_text_field( $key ) !== $key ) {
                            continue;
                        }
                        if ( strpos( $key, 'enabled:' ) === 0 ) {
                            if ( 'true' === $value || 'false' === $value ) {
                                $saved[ $key ] = $value;
                            }
                        } elseif ( in_array( $value, $valid_show_when, true ) ) {
                            $saved[ $key ] = $value;
                        }
                    }
                }
            }
        }

        return $saved;
    }

    /**
     * Return the saved show_when value for a controller or field from the submitted htax_ui_state,
     * falling back to $default when no saved value exists.
     *
     * @since 1.0.0
     * @param string $type    Element type: 'controller' or 'field'.
     * @param string $name    Controller or field name.
     * @param string $default Value to use when none was saved.
     */
    private function get_saved_show_when( string $type, string $name, string $default ): string {
        $saved = $this->get_saved_ui_state();
        return $saved[ $type . ':' . $name ] ?? $default;
    }

    /**
     * Return the saved enabled value ('true'/'false') for a controller or field from
     * the submitted htax_ui_state, falling back to $default when no saved value exists.
     *
     * @since 1.0.0
     * @param string $type    Element type: 'controller' or 'field'.
     * @param string $name    Controller or field name.
     * @param string $default Value to use when none was saved ('true' or 'false').
     */
    private function get_saved_enabled( string $type, string $name, string $default ): string {
        $saved = $this->get_saved_ui_state();
        return $saved[ 'enabled:' . $type . ':' . $name ] ?? $default;
    }

    /**
     * Return the submitted values for a checkbox/toggle controller, or null if not a POST search.
     * Distinguishes "submitted but nothing checked" (empty array) from "not a POST search" (null).
     *
     * @since 1.0.0
     * @param string $name Controller name.
     */
    private function get_post_controller_values( string $name ): ?array {
        if ( ! isset( $_POST['htax_post_search'] ) ) {
            return null;
        }
        if ( isset( $_POST[ $name ] ) ) {
            return array_map( 'sanitize_text_field', (array) wp_unslash( $_POST[ $name ] ) );
        }
        // Sentinel: controller was rendered and submitted but all options were unchecked.
        $submitted = isset( $_POST['htax_ctrl_submitted'] )
            ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['htax_ctrl_submitted'] ) )
            : array();
        return in_array( $name, $submitted, true ) ? array() : null;
    }

    /**
     * Render a checkbox or toggle controller. Both let visitors pick several options and
     * behave the same; a toggle shows each option as a switch.
     *
     * @since 1.0.0
     *
     * @param array  $atts    Controller attributes.
     * @param array  $options Collected options.
     * @param string $type    'checkbox' or 'toggle'.
     * @return string HTML.
     */
    private function render_multi_choice_controller( $atts, $options, string $type ) {
        $classes   = array( 'htax-controller-wrapper', 'htax-controller-' . $type );
        $classes[] = 'htax-show-' . $atts['show_when'];
        if ( 'never' === $atts['show_when'] ) {
            $classes[] = 'htax-hidden';
        }
        if ( 'true' !== $atts['enabled'] ) {
            $classes[] = 'htax-disabled';
        }
        if ( 'true' === $atts['inline'] ) {
            $classes[] = 'htax-inline';
        }
        if ( ! empty( $atts['class'] ) ) {
            $classes[] = $atts['class'];
        }

        $output  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" ';
        $output .= 'id="' . esc_attr( $atts['id'] ) . '-wrapper" ';
        $output .= 'data-controller-name="' . esc_attr( $atts['name'] ) . '" ';
        $output .= 'data-controller-type="' . esc_attr( $type ) . '" ';
        $output .= 'data-min-items="' . intval( $atts['min_items'] ) . '" ';
        $output .= 'data-max-items="' . intval( $atts['max_items'] ) . '" ';
        list( $atts['min_items_message'], $atts['max_items_message'] ) = $this->items_messages( $atts );
        if ( ! empty( $atts['min_items_message'] ) ) {
            $output .= 'data-min-items-message="' . esc_attr( $atts['min_items_message'] ) . '" ';
        }
        if ( ! empty( $atts['max_items_message'] ) ) {
            $output .= 'data-max-items-message="' . esc_attr( $atts['max_items_message'] ) . '" ';
        }
        $output .= $this->get_group_data_attr();
        $output .= '>';

        // Label — auto-asterisk when min_items >= 1
        if ( ! empty( $atts['label'] ) ) {
            $output .= '<div class="htax-controller-label">';
            $output .= esc_html( $atts['label'] );
            if ( intval( $atts['min_items'] ) >= 1 ) {
                $output .= ' <span class="htax-required">*</span>';
            }
            $output .= '</div>';
        }

        $output .= '<div class="htax-' . $type . '-group">';
        $output .= '<input type="hidden" name="htax_ctrl_submitted[]" value="' . esc_attr( $atts['name'] ) . '" />';

        $post_controller = $this->get_post_controller_values( $atts['name'] );

        foreach ( $options as $option ) {
            $option_id = $atts['id'] . '-' . sanitize_key( $option['value'] );
            if ( null !== $post_controller ) {
                $checked = in_array( $option['value'], $post_controller, true ) ? 'checked' : '';
            } else {
                $checked = $option['default'] ? 'checked' : '';
            }

            $output .= '<div class="htax-' . $type . '-item htax-option-item">';
            $output .= '<label for="' . esc_attr( $option_id ) . '">';
            $output .= '<input type="checkbox" ';
            $output .= 'id="' . esc_attr( $option_id ) . '" ';
            $output .= 'name="' . esc_attr( $atts['name'] ) . '[]" ';
            $output .= 'value="' . esc_attr( $option['value'] ) . '" ';
            if ( ! empty( $option['actions'] ) ) {
                $output .= 'data-actions=\'' . esc_attr( wp_json_encode( array( 'actions' => $option['actions'] ) ) ) . '\' ';
            }
            $output .= $checked . ' ';
            if ( 'true' !== $atts['enabled'] ) {
                $output .= 'disabled ';
            }
            $output .= '/>';
            if ( 'toggle' === $type ) {
                $output .= '<span class="htax-toggle-switch" aria-hidden="true"></span>';
            }
            $output .= ' ' . esc_html( $option['label'] );
            $output .= '</label>';
            $output .= '</div>';
        }

        $output .= '</div>';
        $output .= '<div class="htax-validation-message" aria-live="polite"></div>';
        $output .= '</div>';

        return $output;
    }

    /**
     * Render dropdown controller
     *
     * @since 1.0.0
     * @param array|string $atts    Shortcode attributes.
     * @param array        $options Options of the controller.
     */
    private function render_dropdown_controller( $atts, $options ) {
        $classes   = array( 'htax-controller-wrapper', 'htax-controller-dropdown' );
        $classes[] = 'htax-show-' . $atts['show_when'];
        if ( 'never' === $atts['show_when'] ) {
            $classes[] = 'htax-hidden';
        }
        if ( 'true' !== $atts['enabled'] ) {
            $classes[] = 'htax-disabled';
        }
        if ( ! empty( $atts['class'] ) ) {
            $classes[] = $atts['class'];
        }

        $output  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" ';
        $output .= 'id="' . esc_attr( $atts['id'] ) . '-wrapper" ';
        $output .= 'data-controller-name="' . esc_attr( $atts['name'] ) . '" ';
        $output .= 'data-controller-type="dropdown" ';
        $output .= $this->get_group_data_attr();
        $output .= '>';

        // Label
        if ( ! empty( $atts['label'] ) ) {
            $output .= '<label for="' . esc_attr( $atts['id'] ) . '" class="htax-controller-label">';
            $output .= esc_html( $atts['label'] );
            if ( 'true' === $atts['required'] ) {
                $output .= ' <span class="htax-required">*</span>';
            }
            $output .= '</label>';
        }

        $output .= '<select id="' . esc_attr( $atts['id'] ) . '" ';
        $output .= 'name="' . esc_attr( $atts['name'] ) . '" ';
        $output .= 'class="htax-dropdown" ';
        if ( 'true' !== $atts['enabled'] ) {
            $output .= 'disabled ';
        }
        $output .= '>';

        // Add default empty option if no option has default=true
        $has_default = false;
        foreach ( $options as $option ) {
            if ( $option['default'] ) {
                $has_default = true;
                break;
            }
        }

        if ( ! $has_default ) {
            $output .= '<option value="">' . esc_html__( 'Select...', 'hypertaxonomy' ) . '</option>';
        }

        foreach ( $options as $option ) {
            $selected = $option['default'] ? 'selected' : '';
            $output  .= '<option value="' . esc_attr( $option['value'] ) . '" ';
            if ( ! empty( $option['actions'] ) ) {
                $output .= 'data-actions=\'' . esc_attr( wp_json_encode( array( 'actions' => $option['actions'] ) ) ) . '\' ';
            }
            $output .= $selected . '>';
            $output .= esc_html( $option['label'] );
            $output .= '</option>';
        }

        $output .= '</select>';
        $output .= '</div>';

        return $output;
    }

    /**
     * Submit button shortcode
     *
     * @since 1.0.0
     * @param array|string $atts Shortcode attributes.
     */
    public function submit_shortcode( $atts ) {
        $defaults = array(
            'text' => __( 'Search', 'hypertaxonomy' ),
            'class' => '',
            'show_when' => 'always',
        );

        $atts = shortcode_atts( $defaults, $atts );

        $classes   = array( 'htax-submit-button' );
        $classes[] = 'htax-show-' . $atts['show_when'];
        if ( ! empty( $atts['class'] ) ) {
            $classes[] = $atts['class'];
        }

        $output  = '<button type="submit" class="' . esc_attr( implode( ' ', $classes ) ) . '">';
        $output .= esc_html( $atts['text'] );
        $output .= '</button>';

        return $output;
    }

    /**
     * Toggle button shortcode
     *
     * @since 1.0.0
     * @param array|string $atts Shortcode attributes.
     */
    public function toggle_shortcode( $atts ) {
        $defaults = array(
            'text_collapsed' => __( 'Show advanced options', 'hypertaxonomy' ),
            'text_expanded' => __( 'Hide advanced options', 'hypertaxonomy' ),
            'class' => '',
        );

        $atts = shortcode_atts( $defaults, $atts );

        $classes = array( 'htax-toggle-button' );
        if ( ! empty( $atts['class'] ) ) {
            $classes[] = $atts['class'];
        }

        $output  = '<button type="button" class="' . esc_attr( implode( ' ', $classes ) ) . '">';
        $output .= '<span class="htax-text-collapsed">' . esc_html( $atts['text_collapsed'] ) . '</span>';
        $output .= '<span class="htax-text-expanded">' . esc_html( $atts['text_expanded'] ) . '</span>';
        $output .= '</button>';

        return $output;
    }

    /**
     * Results container shortcode
     *
     * @since 1.0.0
     * @param array|string $atts Shortcode attributes.
     */
    public function results_shortcode( $atts ) {
        // Get form's orderby
        $form_orderby = HTAX_DEFAULT_ORDERBY; // Default
        $form_id      = $this->get_current_form_id();
        if ( $form_id && isset( self::$forms[ $form_id ]['atts']['orderby'] ) ) {
            $form_orderby = self::$forms[ $form_id ]['atts']['orderby'];
        }

        $defaults = array(
            'id'                 => 'htax-results-' . self::$instance_counter,
            'template'           => 'default',
            'show_thumbnail'     => 'true',
            'show_excerpt'       => 'true',
            'show_meta'          => 'true',
            'format'             => 'div', // div | ul | ol
            'image_size'         => 'medium',
            'columns'            => '1',
            'prepend'            => '',
            'append'             => '',
            'class'              => '',
            'no_results_message' => '',
            'sort_order_options' => '',
            'filters'            => '',
            'filter_options'     => '',
            'sort_order_align'   => '',
            'filters_align'      => '',
        );

        $atts = shortcode_atts( $defaults, $atts );

        $classes   = array( 'htax-search-results' );
        $classes[] = 'htax-template-' . $atts['template'];
        if ( ! empty( $atts['class'] ) ) {
            $classes[] = $atts['class'];
        }

        $columns_int = max( 1, intval( $atts['columns'] ) );
        $col_style   = $columns_int > 1 ? ' style="--htax-columns:' . $columns_int . '"' : '';

        $output  = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" ';
        $output .= 'id="' . esc_attr( $atts['id'] ) . '" ';
        $output .= 'data-orderby="' . esc_attr( $form_orderby ) . '" ';
        $output .= 'data-template="' . esc_attr( $atts['template'] ) . '" ';
        $output .= 'data-show-thumbnail="' . esc_attr( $atts['show_thumbnail'] ) . '" ';
        $output .= 'data-show-excerpt="' . esc_attr( $atts['show_excerpt'] ) . '" ';
        $output .= 'data-show-meta="' . esc_attr( $atts['show_meta'] ) . '" ';
        $output .= 'data-image-size="' . esc_attr( sanitize_key( $atts['image_size'] ) ) . '" ';
        $output .= 'data-columns="' . $columns_int . '" ';
        $output .= 'data-prepend="' . htax_esc_attr_html( $atts['prepend'] ) . '" ';
        $output .= 'data-append="' . htax_esc_attr_html( $atts['append'] ) . '" ';
        $output .= 'data-no-results-message="' . htax_esc_attr_html( $atts['no_results_message'] ) . '" ';
        $output .= 'data-format="' . esc_attr( in_array( $atts['format'], array( 'div', 'ul', 'ol' ), true ) ? $atts['format'] : 'div' ) . '"';
        $output .= $col_style . '>';

        $output .= '<div class="htax-results-container"></div>';
        $output .= '<div class="htax-loading" style="display: none;">' . esc_html__( 'Loading...', 'hypertaxonomy' ) . '</div>';
        $output .= '<nav class="htax-search-results-nav" aria-label="' . esc_attr__( 'Search results navigation', 'hypertaxonomy' ) . '"></nav>';

        $output .= '</div>'; // .htax-search-results

        // Build sort picker HTML (placed in the controls bar above the results div).
        $sort_html = '';
        if ( ! empty( $atts['sort_order_options'] ) ) {
            htax_enqueue_sort_order_assets();
            $sort_class = ! empty( $atts['sort_order_align'] )
                ? 'htax-align-' . sanitize_html_class( $atts['sort_order_align'] )
                : '';
            $sort_html  = htax_render_sort_order_picker( array(
                'fields'        => trim( $atts['sort_order_options'] ),
                'state'         => 'expanded',
                'action'        => '',
                'default_value' => $form_orderby,
                'class'         => $sort_class,
            ) );
        }

        // Build inline filter panel HTML.
        $filter_html = '';
        if ( ! empty( $atts['filters'] ) ) {
            $raw_filter_configs = htax_parse_inline_filters( $atts['filters'], $atts['filter_options'] );
            if ( ! empty( $raw_filter_configs ) ) {
                $filter_class = ! empty( $atts['filters_align'] )
                    ? 'htax-align-' . sanitize_html_class( $atts['filters_align'] )
                    : '';
                $resolved     = htax_resolve_filter_configs( $raw_filter_configs, array(), null );
                $filter_html  = htax_render_filter_options( $resolved, array(
                    'action' => '',
                    'class' => $filter_class,
                ), array() );
            }
        }

        // Wrap sort picker and/or filter panel in a controls bar above the results div.
        if ( $sort_html || $filter_html ) {
            $controls_bar = '<div class="htax-controls-bar">' . $filter_html . $sort_html . '</div>';
            $output       = '<div class="htax-search-results-block">' . $controls_bar . $output . '</div>';
        }

        return $output;
    }

    /**
     * Get terms for field based on configuration
     *
     * @since 1.0.0
     * @param array|string $atts Shortcode attributes.
     */
    private function get_field_terms( $atts ) {
        // CRITICAL: Limit term loading during AJAX to prevent memory exhaustion
        $max_terms = ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ? 100 : 5000;

        $args = array(
            'taxonomy' => $atts['taxonomy'],
            'hide_empty' => false,
            'number' => $max_terms,
            'update_term_meta_cache' => false, // Don't load metadata
        );

        // Include groups → exclude groups → include terms → exclude terms.
        $selection                = htax_resolve_term_selection(
            $atts['taxonomy'],
            (string) ( $atts['include_group_options'] ?? '' ),
            (string) ( $atts['exclude_group_options'] ?? '' ),
            (string) ( $atts['include_term_options'] ?? '' ),
            (string) ( $atts['exclude_term_options'] ?? '' )
        );
        $include_ids              = $selection['include_ids'];
        $exclude_ids              = $selection['exclude_ids'];
        $include_groups_specified = $selection['include_groups_specified'];
        $include_terms_specified  = $selection['include_terms_specified'];

        // Apply final include/exclude to get_terms args
        if ( ! empty( $include_ids ) ) {
            $args['include'] = $include_ids;
        } elseif ( ! empty( $exclude_ids ) ) {
            $args['exclude'] = $exclude_ids;
        }

        // Return empty if include filter was specified but resulted in no terms
        // (either invalid IDs or all terms were excluded)
        if ( ( $include_groups_specified || $include_terms_specified ) && empty( $include_ids ) ) {
            return array();
        }

        $terms = get_terms( $args );

        // Hidden terms are options only for viewers who may see them (editors, by default).
        if ( ! is_wp_error( $terms ) && is_array( $terms ) && ! htax_can_see_hidden_terms( $atts['taxonomy'] ) ) {
            $terms = array_filter( $terms, function ( $term ) {
                return ! htax_is_term_hidden( $term->term_id );
            });
        }

        return $terms;
    }

    /**
     * Resolve fields over a term-organizing taxonomy (taxonomy_type="term", e.g. group)
     * into fields over the post taxonomies whose terms belong to the submitted groups.
     *
     * Such taxonomies are attached to no post type, so the search index has no rows for
     * them. Submitted IDs are expanded (with descendant groups) via htax_get_terms_in_groups()
     * into member terms of every taxonomy in the field's 'filterby' list — or every indexed
     * HT taxonomy when 'filterby' is empty. A post is "in" a group when it carries a member
     * term in any of those taxonomies.
     *
     * - match any / none: one field over the members of all selected groups (in place for a
     *   single target taxonomy, an OR sub-group of one field per taxonomy otherwise).
     * - match all: the post must be in every selected group — an AND sub-group with one
     *   any-match member field (or OR sub-group) per selected group.
     *
     * A group with no members matches nothing (term 0) rather than dropping the field.
     *
     * @since 1.0.0
     * @param array $structure Field structure {relation, fields, groups, ...}.
     * @return array
     */
    private function expand_term_type_fields( $structure ) {
        if ( ! is_array( $structure ) ) {
            return $structure;
        }

        if ( isset( $structure['fields'] ) && is_array( $structure['fields'] ) ) {
            foreach ( $structure['fields'] as $field_name => $field ) {
                if ( empty( $field['terms'] ) || empty( $field['taxonomy'] ) ) {
                    continue;
                }
                $tax_obj = get_taxonomy( $field['taxonomy'] );
                if ( ! $tax_obj || ! empty( $tax_obj->object_type ) ) {
                    continue;
                }

                $targets   = ! empty( $field['filterby'] ) && is_string( $field['filterby'] )
                    ? array_values( array_filter( array_map( 'sanitize_key', explode( ',', $field['filterby'] ) ) ) )
                    : array_values( array_filter( htax_get_enabled_taxonomies(), function ( $tax ) {
                        $obj = get_taxonomy( $tax );
                        return $obj && ! empty( $obj->object_type );
                    } ) );
                $group_ids = array_values( array_unique( array_map( 'intval', (array) $field['terms'] ) ) );
                unset( $field['filterby'] );

                if ( 'all' === ( $field['match'] ?? 'any' ) ) {
                    $field['match'] = 'any';
                    $all            = array(
                        'relation' => 'AND',
                        'fields' => array(),
                        'groups' => array(),
                    );
                    foreach ( $group_ids as $gid ) {
                        $all['groups'][] = $this->group_member_structure( $field, $field_name . '_g' . $gid, array( $gid ), $targets );
                    }
                    unset( $structure['fields'][ $field_name ] );
                    $structure['groups']   = isset( $structure['groups'] ) && is_array( $structure['groups'] ) ? $structure['groups'] : array();
                    $structure['groups'][] = $all;
                    continue;
                }

                $members = $this->group_member_structure( $field, $field_name, $group_ids, $targets );
                if ( 1 === count( $members['fields'] ) ) {
                    $structure['fields'][ $field_name ] = reset( $members['fields'] );
                    continue;
                }
                unset( $structure['fields'][ $field_name ] );
                $structure['groups']   = isset( $structure['groups'] ) && is_array( $structure['groups'] ) ? $structure['groups'] : array();
                $structure['groups'][] = $members;
            }
        }

        if ( isset( $structure['groups'] ) && is_array( $structure['groups'] ) ) {
            foreach ( $structure['groups'] as $i => $group ) {
                $structure['groups'][ $i ] = $this->expand_term_type_fields( $group );
            }
        }

        return $structure;
    }

    /**
     * Build an OR sub-structure matching posts that carry a member term of $group_ids.
     *
     * One field per target taxonomy that has members; when none has, a single field over
     * term 0 so the selection matches nothing.
     *
     * @since 1.0.0
     * @param array    $field      Original field data (taxonomy, match, expand_types, ...).
     * @param string   $field_name Base name for the generated fields.
     * @param int[]    $group_ids  Group IDs.
     * @param string[] $targets    Post taxonomies to resolve members in.
     * @return array{relation: string, fields: array, groups: array}
     */
    private function group_member_structure( array $field, string $field_name, array $group_ids, array $targets ): array {
        $per_tax = array();
        foreach ( $targets as $tax ) {
            $members = array_map( 'intval', array_keys( htax_get_terms_in_groups( $group_ids, $tax ) ) );
            if ( ! empty( $members ) ) {
                $per_tax[ $tax ] = $members;
            }
        }

        $fields = array();
        if ( empty( $per_tax ) ) {
            $fields[ $field_name ] = array_merge( $field, array(
                'taxonomy' => $targets ? reset( $targets ) : $field['taxonomy'],
                'terms'    => array( 0 ),
            ) );
        } elseif ( 1 === count( $per_tax ) ) {
            $fields[ $field_name ] = array_merge( $field, array(
                'taxonomy' => key( $per_tax ),
                'terms' => reset( $per_tax ),
            ) );
        } else {
            foreach ( $per_tax as $tax => $members ) {
                $fields[ $field_name . '_' . $tax ] = array_merge( $field, array(
                    'taxonomy' => $tax,
                    'terms' => $members,
                ) );
            }
        }

        return array(
            'relation' => 'OR',
            'fields' => $fields,
            'groups' => array(),
        );
    }

    /**
     * Render form or field-group content, pairing nested [htax_field_group] tags by depth.
     *
     * WordPress's shortcode parser closes an enclosing shortcode at the first matching
     * closing tag, so [htax_field_group] nested inside [htax_field_group] would be split
     * incorrectly by do_shortcode(). The enclosing form receives its raw content intact,
     * so groups are matched here with a depth counter and rendered through
     * field_group_shortcode() (which recurses back into this method for its own content);
     * everything between groups goes through do_shortcode() as usual.
     *
     * @since 1.0.0
     * @param string|null $content Raw shortcode content.
     * @return string Rendered HTML.
     */
    private function render_form_content( $content ) {
        // The author's HTML around the nested field shortcodes; the shortcodes expand afterwards.
        $content = wp_kses_post( (string) $content );
        $pattern = '/(?<!\[)\[(\/?)htax_field_group\b([^\]]*)\](?!\])/';
        if ( ! preg_match_all( $pattern, $content, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
            return do_shortcode( $content );
        }

        $output = '';
        $cursor = 0;
        $depth  = 0;
        $open   = null; // [ offset after the opening tag, attribute string, offset of the opening tag ]

        foreach ( $tags as $tag ) {
            $offset = $tag[0][1];
            if ( '/' !== $tag[1][0] ) {
                if ( 0 === $depth ) {
                    $open = array( $offset + strlen( $tag[0][0] ), $tag[2][0], $offset );
                }
                ++$depth;
                continue;
            }
            if ( 0 === $depth ) {
                continue; // Stray closing tag — left for do_shortcode().
            }
            --$depth;
            if ( 0 === $depth ) {
                $output .= do_shortcode( substr( $content, $cursor, $open[2] - $cursor ) );
                $atts    = shortcode_parse_atts( trim( $open[1] ) );
                $output .= $this->field_group_shortcode( is_array( $atts ) ? $atts : array(), substr( $content, $open[0], $offset - $open[0] ) );
                $cursor  = $offset + strlen( $tag[0][0] );
            }
        }

        // Anything after the last complete group (including an unclosed one) renders as usual.
        return $output . do_shortcode( substr( $content, $cursor ) );
    }

    /**
     * Recursively flatten field structure to extract all fields for scoring
     *
     * match='none' (exclusion) fields contribute WHERE NOT IN conditions rather than scoring
     * subqueries, so they are left out unless $include_exclusions is true.
     *
     * @since 1.0.0
     *
     * @param array $structure          Hierarchical field structure.
     * @param bool  $include_exclusions Include match='none' fields.
     * @return array Flat array of field_name => field_data
     */
    private function flatten_field_structure_for_scoring( $structure, bool $include_exclusions = false ) {
        $flat_fields = array();

        // Process direct fields at this level.
        if ( isset( $structure['fields'] ) && is_array( $structure['fields'] ) ) {
            foreach ( $structure['fields'] as $field_name => $field_data ) {
                if ( ! empty( $field_data['terms'] ) && ! empty( $field_data['taxonomy'] ) ) {
                    $match = isset( $field_data['match'] ) ? $field_data['match'] : 'any';
                    if ( $include_exclusions || 'none' !== $match ) {
                        $flat_fields[ $field_name ] = $field_data;
                    }
                }
            }
        }

        // Process nested groups recursively
        if ( isset( $structure['groups'] ) && is_array( $structure['groups'] ) ) {
            foreach ( $structure['groups'] as $group ) {
                $group_fields = $this->flatten_field_structure_for_scoring( $group, $include_exclusions );
                $flat_fields  = array_merge( $flat_fields, $group_fields );
            }
        }

        return $flat_fields;
    }

    /**
     * Reduce a user-supplied field name to an identifier-safe token.
     *
     * Field names are emitted as bare SQL column aliases (e.g. {$field}_score) and
     * referenced again in HAVING, so they must not contain anything other than
     * word characters. Legitimate field names are already alphanumeric/underscore,
     * so this is a no-op for them and does not change which posts match.
     *
     * @since 1.0.0
     * @param string $field_name Raw field name.
     * @return string Identifier-safe field name.
     */
    private function sanitize_field_identifier( $field_name ) {
        return preg_replace( '/[^a-z0-9_]/i', '', (string) $field_name );
    }

    /**
     * Recursively build HAVING clause from hierarchical field structure
     *
     * @since 1.0.0
     *
     * @param array $structure Hierarchical field structure.
     * @return string SQL HAVING condition
     */
    private function build_having_clause_recursive( $structure ) {
        $conditions = array();
        // The structure comes from the request: anything but OR is AND.
        $relation = ( isset( $structure['relation'] ) && is_string( $structure['relation'] ) && 'OR' === strtoupper( $structure['relation'] ) ) ? 'OR' : 'AND';

        // Add conditions for direct fields at this level.
        // match='none' (exclusion) fields generate no HAVING condition — they are
        // enforced via WHERE NOT IN before LIMIT and must not appear here.
        if ( isset( $structure['fields'] ) && is_array( $structure['fields'] ) ) {
            foreach ( $structure['fields'] as $field_name => $field_data ) {
                $match = isset( $field_data['match'] ) ? $field_data['match'] : 'any';
                if ( ! empty( $field_data['terms'] ) && 'none' !== $match ) {
                    // Must match the identifier-safe alias built in get_posts_by_custom_sql().
                    $safe_field_name = $this->sanitize_field_identifier( $field_name );
                    $conditions[]    = sprintf( '%s_score > 0', $safe_field_name );
                }
            }
        }

        // Process nested groups recursively
        if ( isset( $structure['groups'] ) && is_array( $structure['groups'] ) ) {
            foreach ( $structure['groups'] as $group ) {
                $group_condition = $this->build_having_clause_recursive( $group );
                if ( ! empty( $group_condition ) ) {
                    $conditions[] = "($group_condition)";
                }
            }
        }

        // Combine conditions with the relation operator
        if ( empty( $conditions ) ) {
            return '';
        }

        if ( 1 === count( $conditions ) ) {
            return $conditions[0];
        }

        return implode( " $relation ", $conditions );
    }

    /**
     * Normalize an expand value (string from JS or array from resolve step) to a list of
     * relationship_type DB values. Returns null to defer to taxonomy feature-flag defaults.
     *
     * Valid string tokens: all, none, container, hierarchy, redirect.
     * Mixing none/all with specific types is invalid and returns null (all behavior).
     *
     * @since 1.0.0
     *
     * @param mixed $raw String from JS or pre-normalized array from resolve step.
     * @return string[]|null Normalized types, or null for feature-flag defaults.
     */
    private static function normalize_expand_types( $raw ): ?array {
        if ( is_array( $raw ) ) {
            return $raw;
        }
        $str = trim( (string) $raw );
        if ( '' === $str || 'all' === $str ) {
            return null;
        }
        if ( 'none' === $str ) {
            return array( 'direct' );
        }
        $map    = array(
            'container' => 'container',
            'hierarchy' => 'hierarchy',
            'redirect' => 'redirect_target',
        );
        $tokens = array_map( 'trim', explode( ',', $str ) );
        if ( in_array( 'none', $tokens, true ) || in_array( 'all', $tokens, true ) ) {
            return null;
        }
        $allowed = array( 'direct' );
        foreach ( $tokens as $token ) {
            if ( isset( $map[ $token ] ) ) {
                $allowed[] = $map[ $token ];
            }
        }
        return count( $allowed ) > 1 ? array_values( array_unique( $allowed ) ) : null;
    }

    /**
     * The relationship types a field's terms expand through: the field's own expand
     * setting, or the taxonomy's defaults.
     *
     * @since 1.0.0
     *
     * @param array  $field_data Field spec.
     * @param string $taxonomy   The field's taxonomy.
     * @return string[] relationship_type values; never empty.
     */
    private function get_field_expand_types( array $field_data, string $taxonomy ): array {
        $types = isset( $field_data['expand_types'] ) ? self::normalize_expand_types( $field_data['expand_types'] ) : null;
        // The taxonomy's feature flags apply to a field's own types too (they may come from the request).
        return htax_get_expand_types_for_taxonomy( $taxonomy, $types );
    }

    /**
     * Get posts using custom SQL query with taxonomy term relevance scoring and text search
     *
     * Handles three search scenarios:
     * 1. Taxonomy terms only - weighted relevance scoring by relationship types
     * 2. Text search only - LIKE matching on title, content, excerpt
     * 3. Combined - text search as filter + taxonomy relevance scoring
     *
     * Supports dynamic ORDER BY for any combination of fields (relevance, date, title, etc.)
     *
     * @since 1.0.0
     *
     * @param array  $query             Search query: hierarchical group spec {relation, fields, groups}.
     * @param array  $orderby_parsed    Parsed orderby parameters.
     * @param int    $posts_per_page    Results per page.
     * @param int    $page              Current page number.
     * @param string $text_search_query Optional text search query.
     * @param float  $min_score         Minimum overall relevance score (default 0).
     * @param string $search_in         Comma-separated list of fields to search (title,content,excerpt or 'all').
     * @param string $extra_where       Additional SQL WHERE fragment (with leading AND) appended to the query.
     * @param int    $max_results       Hard cap on total results across all pages (0 = no cap).
     * @return array{results: int[], total: int, no_criteria?: bool} no_criteria is true when
     *               the search had nothing to search or filter by.
     */
    public function get_posts_by_custom_sql( $query, $orderby_parsed, $posts_per_page, $page, $text_search_query = '', $min_score = 0, $search_in = 'all', $extra_where = '', $max_results = 0 ) {
        global $wpdb;

        $boolean_query = '';

        $query = $this->expand_term_type_fields( $query );

        $flat_fields = $this->flatten_field_structure_for_scoring( $query );

        // Build SQL WHERE conditions for excluded (match='none') and required-all (match='all') fields.
        // These must run before LIMIT so pagination counts are accurate.
        // Each condition is prepared where it is built.
        $pre_where_parts = array();
        $pt_table        = $wpdb->prefix . 'htax_post_text';

        foreach ( $this->flatten_field_structure_for_scoring( $query, true ) as $field_name => $field_data ) {
            if ( empty( $field_data['terms'] ) || empty( $field_data['taxonomy'] ) ) {
                continue;
            }
            $match    = isset( $field_data['match'] ) ? $field_data['match'] : 'any';
            $taxonomy = sanitize_key( $field_data['taxonomy'] );
            $term_ids = array_map( 'intval', (array) $field_data['terms'] );
            if ( empty( $term_ids ) || ! in_array( $match, array( 'none', 'all' ), true ) ) {
                continue;
            }
            $rel_types = $this->get_field_expand_types( $field_data, $taxonomy );
            $hidden    = htax_get_hidden_term_filter_clause();

            if ( 'none' === $match ) {
                // Exclusion: post must NOT be indexed with any of these terms.
                $pre_where_parts[] = $wpdb->prepare(
                    "pt.post_id NOT IN (
                        SELECT post_id FROM {$wpdb->prefix}htax_search_terms
                        WHERE taxonomy = %s
                          AND relationship_type IN (" . implode( ',', array_fill( 0, count( $rel_types ), '%s' ) ) . ')
                          AND term_id IN (' . implode( ',', array_fill( 0, count( $term_ids ), '%d' ) ) . ")
                          {$hidden}
                    )",
                    array_merge( array( $taxonomy ), $rel_types, $term_ids )
                );
            } else {
                // Required-all: post must be indexed with EVERY selected term individually.
                $pre_where_parts[] = $wpdb->prepare(
                    "pt.post_id IN (
                        SELECT post_id FROM {$wpdb->prefix}htax_search_terms
                        WHERE taxonomy = %s
                          AND relationship_type IN (" . implode( ',', array_fill( 0, count( $rel_types ), '%s' ) ) . ')
                          AND term_id IN (' . implode( ',', array_fill( 0, count( $term_ids ), '%d' ) ) . ")
                          {$hidden}
                        GROUP BY post_id
                        HAVING COUNT(DISTINCT term_id) >= %d
                    )",
                    array_merge( array( $taxonomy ), $rel_types, $term_ids, array( count( $term_ids ) ) )
                );
            }
        }

        // Build strength-based scoring subqueries — one per field.
        // Relationship-type weights are baked into the strength column at index time,
        // so a single subquery per field suffices; no per-type weighting at query time.
        $score_subqueries = array();
        $field_names      = array();

        foreach ( $flat_fields as $field_name => $field_data ) {
            if ( empty( $field_data['terms'] ) || empty( $field_data['taxonomy'] ) ) {
                continue;
            }
            // Exclusion fields are handled via WHERE NOT IN above; skip scoring for them.
            if ( isset( $field_data['match'] ) && 'none' === $field_data['match'] ) {
                continue;
            }

            $taxonomy          = sanitize_key( $field_data['taxonomy'] );
            $selected_term_ids = array_map( 'intval', (array) $field_data['terms'] );

            if ( ! in_array( $field_name, $field_names, true ) ) {
                $field_names[] = $field_name;
            }

            $relationship_types = $this->get_field_expand_types( $field_data, $taxonomy );
            $hidden_clause      = htax_get_hidden_term_filter_clause() . htax_strength_model_sql();

            // Per-term score combines all rows for a (post, term) pair via noisy-OR
            // (1 - Π(1 - strength)) — multiple paths to the same term (multiple source
            // terms, or one source reached via more than one relationship type) raise the
            // term's score monotonically while staying strictly below 1.0, the ceiling a
            // single direct row can reach. A term reached by exactly one path is
            // unaffected. SUM then keeps the breadth of distinct query terms as the
            // field's total relevance. Relationship-type weights are already encoded in
            // strength at index build time.
            // LEAST(1, ...) bounds (1 - strength): every stored strength is in [0,1] (built-in
            // formula, and htax_set_term_strengths() rejects out-of-range scores), so this only
            // guards against a negative value written to the table directly, which would push
            // the noisy-OR product above 1 and yield a negative combined score.
            $score_subqueries[] = $wpdb->prepare(
                "(SELECT post_id,
                  %s as field_name,
                  SUM(term_score) as field_score
                 FROM (
                   SELECT post_id, term_id,
                          1 - EXP(SUM(LN(LEAST(1, GREATEST(1 - strength, 0.000001))))) as term_score
                   FROM {$wpdb->prefix}htax_search_terms
                   WHERE taxonomy = %s
                   AND relationship_type IN (" . implode( ',', array_fill( 0, count( $relationship_types ), '%s' ) ) . ')
                   AND term_id IN (' . implode( ',', array_fill( 0, count( $selected_term_ids ), '%d' ) ) . ")
                   {$hidden_clause}
                   GROUP BY post_id, term_id
                 ) t
                 GROUP BY post_id)",
                array_merge(
                    array( $this->sanitize_field_identifier( $field_name ), $taxonomy ),
                    $relationship_types,
                    $selected_term_ids
                )
            );
        }

        // If no taxonomy terms but has text search, we can still proceed
        // (will use text search filter in WHERE clause without relevance scoring)
        // (exclusion-only and filter-only queries also proceed: every post that passes them, newest first).
        if ( empty( $score_subqueries ) && empty( $text_search_query ) && empty( $pre_where_parts ) && empty( $extra_where ) ) {
            return array(
                'results' => array(),
                'total' => 0,
                'no_criteria' => true,
            );
        }

        // Union all field scores (may be empty if text-only search)
        $scores_union = ! empty( $score_subqueries ) ? implode( ' UNION ALL ', $score_subqueries ) : '';

        // Calculate pagination offset and effective page limit
        // Clamped here too, for every path that reaches the query (AJAX, form, shortcode).
        $page           = max( 1, (int) $page );
        $posts_per_page = htax_clamp_search_page_size( $posts_per_page );
        $offset      = ( $page - 1 ) * $posts_per_page;
        $max_results = max( 0, (int) $max_results );
        if ( $max_results > 0 && $offset >= $max_results ) {
            return array(
                'results' => array(),
                'total' => 0,
            );
        }
        $effective_limit = ( $max_results > 0 ) ? min( $posts_per_page, $max_results - $offset ) : $posts_per_page;

        // Build WHERE clause for post filtering
        // Every value in the WHERE clause is a placeholder, so both queries below are
        // always prepared: the post types, the status, then any text search terms.
        $indexed_post_types = htax_get_indexed_post_types();
        if ( empty( $indexed_post_types ) ) {
            $indexed_post_types = array( '' );
        }
        $where_parts  = array(
            'pt.post_type IN (' . implode( ',', array_fill( 0, count( $indexed_post_types ), '%s' ) ) . ')',
            'pt.post_status = %s',
        );
        $query_params = array_merge( $indexed_post_types, array( 'publish' ) );

        // Add text search filter if present
        if ( ! empty( $text_search_query ) ) {
            // Parse search_in parameter to determine which fields to search
            // Default: 'all' (title, content, excerpt)
            $search_in_values = array_map( 'trim', explode( ',', $search_in ) );

            // Build list of fields to search based on search_in parameter
            $search_fields = array();

            if ( in_array( 'all', $search_in_values, true ) ) {
                // Search all text fields
                $search_fields = array( 'title', 'content', 'excerpt' );
            } else {
                // Parse individual values
                foreach ( $search_in_values as $value ) {
                    if ( in_array( $value, array( 'title', 'content', 'excerpt' ), true ) ) {
                        $search_fields[] = $value;
                    }
                }
            }

            // Build WHERE clause using FULLTEXT search with boolean operators
            if ( ! empty( $search_fields ) ) {
                // The text field is a plain keyword box: the widget's search_in setting decides
                // where to search, and location filtering belongs to [htax_distance_field]. So
                // PowerSearch's field, taxonomy and near: prefixes (title:, tags:, near:, …) are
                // not operators here: the text is searched as typed, and "title:react" looks for
                // the words "title" and "react". +, - and quotes work as usual.
                $plain_text = preg_replace( '/(?<![\w:\/])([+-]?)([\p{L}\p{N}_]+):(?=\S)/u', '$1$2 ', $text_search_query );
                $parsed     = htax_parse_search_query( $plain_text );

                // match="all" (the text field's attribute, or the Default Match Mode setting):
                // every word without + or - is required, as in PowerSearch.
                $text_match = $query['text_search']['match'] ?? '';
                if ( ! in_array( $text_match, array( 'any', 'all' ), true ) ) {
                    $text_match = htax_get_default_match_mode();
                }
                if ( 'all' === $text_match ) {
                    foreach ( array( 'general', 'title', 'body', 'excerpt' ) as $part ) {
                        foreach ( $parsed[ $part ] as &$term_data ) {
                            if ( empty( $term_data['excluded'] ) ) {
                                $term_data['required'] = true;
                            }
                        }
                        unset( $term_data );
                    }
                }
                $all_terms     = array_merge(
                    $parsed['general'],
                    $parsed['title'],
                    $parsed['body'],
                    $parsed['excerpt']
                );
                $boolean_query = htax_build_boolean_query_string( $all_terms );

                if ( ! empty( $boolean_query ) ) {
                    $pt_col_map       = array(
                        'title'   => 'pt.title',
                        'content' => 'pt.body',
                        'excerpt' => 'pt.excerpt',
                    );
                    $field_conditions = array();
                    foreach ( $search_fields as $field ) {
                        $column             = $pt_col_map[ $field ] ?? 'pt.body';
                        $field_conditions[] = "MATCH($column) AGAINST(%s IN BOOLEAN MODE)";
                        $query_params[]     = $boolean_query;
                    }
                    $where_parts[] = '(' . implode( ' OR ', $field_conditions ) . ')';
                }
            }
        }

        // Merge exclusion/required-all conditions (built before LIMIT) into the WHERE clause.
        if ( ! empty( $pre_where_parts ) ) {
            $where_parts = array_merge( $where_parts, $pre_where_parts );
        }

        $where_clause = implode( ' AND ', $where_parts );

        if ( ! empty( $extra_where ) ) {
            $where_clause .= ' ' . $extra_where;
        }

        // Main query: sum all field scores per post, filter, order, paginate
        if ( ! empty( $scores_union ) ) {
            // Has taxonomy terms - use relevance scoring with per-field tracking

            // Build CASE statements for each field to track per-field scores
            $field_score_selects = array();

            foreach ( $field_names as $field_name ) {
                // Field names are used both as a string literal (compared against the
                // field_name column) and as a bare SQL column alias (%s_score). Reduce to
                // an identifier-safe form so the alias cannot inject SQL; the same form is
                // stored in the field_name column above, so the comparison still matches.
                $safe_field_name = $this->sanitize_field_identifier( $field_name );
                // Build a score column for this field using CASE statement
                $field_score_selects[] = sprintf(
                    "MAX(CASE WHEN scores.field_name = '%s' THEN scores.field_score ELSE 0 END) as %s_score",
                    $safe_field_name,
                    $safe_field_name
                );
            }

            $main_sql = '
                SELECT pt.post_id,
                       ' . implode( ",\n                       ", $field_score_selects ) . ",
                       COALESCE(SUM(scores.field_score), 0) as total_relevance
                FROM {$pt_table} pt
                LEFT JOIN ($scores_union) AS scores ON scores.post_id = pt.post_id
                WHERE $where_clause
                GROUP BY pt.post_id
            ";

            // Build HAVING clause recursively to preserve field group structure
            $having_condition = $this->build_having_clause_recursive( $query );

            if ( $min_score > 0 && ! empty( $having_condition ) ) {
                $having_clause = sprintf( 'total_relevance >= %F AND (%s)', floatval( $min_score ), $having_condition );
            } elseif ( $min_score > 0 ) {
                $having_clause = sprintf( 'total_relevance >= %F', floatval( $min_score ) );
            } elseif ( ! empty( $having_condition ) ) {
                $having_clause = $having_condition;
            } else {
                $having_clause = '1=1'; // No filtering
            }

            $main_sql .= ' HAVING ' . $having_clause;
        } else {
            // Text-only search - no relevance scoring needed.
            $main_sql = "
                SELECT pt.post_id,
                       0 as relevance
                FROM {$pt_table} pt
                WHERE $where_clause
            ";
        }

        // Build dynamic ORDER BY clause
        $relevance_column = ! empty( $scores_union ) ? 'total_relevance' : 'relevance';
        if ( ! empty( $orderby_parsed ) ) {
            $main_sql .= ' ORDER BY ' . htax_build_orderby_sql( $orderby_parsed, 'pt', $relevance_column );
        } else {
            // No valid orderby: default to relevance first, then date
            $main_sql .= " ORDER BY $relevance_column DESC, pt.post_date_gmt DESC, pt.post_id DESC";
        }

        $results = $wpdb->get_results(
            $wpdb->prepare( $main_sql . ' LIMIT %d OFFSET %d', array_merge( $query_params, array( $effective_limit, $offset ) ) )
        );

        // Get total count (same query without LIMIT)
        if ( ! empty( $scores_union ) ) {
            // Has taxonomy terms - use relevance filtering.
            // The inner SELECT must expose the same per-field _score aliases as the main
            // query so the recursive HAVING ($having_condition) can be applied identically;
            // otherwise AND-grouped fields produce a count larger than the actual result
            // set (ghost pages). The relevance column is named 'relevance' here, so the
            // overall min_score threshold uses that name.
            $count_sql = '
                SELECT COUNT(*) as total
                FROM (
                    SELECT pt.post_id,
                           ' . implode( ",\n                           ", $field_score_selects ) . ",
                           COALESCE(SUM(scores.field_score), 0) as relevance
                    FROM {$pt_table} pt
                    LEFT JOIN ($scores_union) AS scores ON scores.post_id = pt.post_id
                    WHERE $where_clause
                    GROUP BY pt.post_id
            ";

            // Mirror the main query's HAVING exactly (with total_relevance -> relevance)
            // so the count matches the displayed result set. $having_condition must be
            // applied even when a text search is present, or found_posts/max_pages would
            // overstate AND-grouped fields (ghost pages).
            if ( $min_score > 0 && ! empty( $having_condition ) ) {
                $count_having = sprintf( 'relevance >= %F AND (%s)', floatval( $min_score ), $having_condition );
            } elseif ( $min_score > 0 ) {
                $count_having = sprintf( 'relevance >= %F', floatval( $min_score ) );
            } elseif ( ! empty( $having_condition ) ) {
                $count_having = $having_condition;
            } elseif ( empty( $text_search_query ) ) {
                // No per-field HAVING and no text search: the main query's default ORDER BY
                // relevance with 1=1 returns 0-score rows last, so the count includes only
                // scored rows to match.
                $count_having = 'relevance > 0';
            } else {
                $count_having = ''; // Text search only: WHERE already filters.
            }

            if ( '' !== $count_having ) {
                $count_sql .= ' HAVING ' . $count_having;
            }

            $count_sql .= ') AS filtered_posts';
        } else {
            // Text-only search - simple count
            $count_sql = "
                SELECT COUNT(*) as total
                FROM {$pt_table} pt
                WHERE $where_clause
            ";
        }

        $total_count = $wpdb->get_var( $wpdb->prepare( $count_sql, $query_params ) );

        // Format results
        $post_ids = array_map( function ( $row ) {
            return (int) $row->post_id;
        }, $results );

        return array(
            'results' => $post_ids,
            'total'   => intval( $total_count ),
        );
    }

    /**
     * Get current form ID from context
     *
     * @since 1.0.0
     */
    private function get_current_form_id() {
        // Return the last form ID being processed
        if ( ! empty( self::$forms ) ) {
            $keys = array_keys( self::$forms );
            return end( $keys );
        }
        return null;
    }

    /**
     * AJAX handler: return all option terms for a set of groups, grouped by group ID.
     * Used by PillsField to prefetch the full option universe on page load so that
     * subsequent autocomplete and controller-driven filtering can run client-side.
     *
     * Request params: taxonomy, groups[] (group IDs), show_icons, nonce.
     * Response: { terms: { id: {name, icon_url, placeholder_color} }, groups: { groupId: [termIds] } }
     *
     * @since 1.0.0
     */
    public function ajax_prefetch_options() {
        if ( ! $this->validate_ajax_request() ) {
            return;
        }

        $taxonomy      = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : 'post_tag';
        $taxonomy_type = isset( $_GET['taxonomy_type'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy_type'] ) ) : 'post';
        $show_icons    = isset( $_GET['show_icons'] ) ? sanitize_key( wp_unslash( $_GET['show_icons'] ) ) : 'never';

        if ( isset( $_GET['roots'] ) ) {
            // Descendant mode: roots[] drives which subtree to expand.
            // taxonomy_type controls whether descendant groups or their member terms become options.
            $root_ids         = array_map( 'intval', (array) wp_unslash( $_GET['roots'] ) );
            $exclude_desc_ids = isset( $_GET['exclude_descendants'] ) ? array_map( 'intval', (array) wp_unslash( $_GET['exclude_descendants'] ) ) : array();
            $this->send_prefetch_descendant_options( $taxonomy, $root_ids, $show_icons, $exclude_desc_ids, $taxonomy_type );
            return;
        }

        $group_ids = isset( $_GET['groups'] ) ? array_map( 'intval', (array) wp_unslash( $_GET['groups'] ) ) : array();

        if ( 'term' === $taxonomy_type ) {
            // Direct term mode: the group IDs themselves are the options (no member expansion).
            $this->send_prefetch_direct_options( $taxonomy, $group_ids, $show_icons );
            return;
        }

        if ( empty( $group_ids ) || ! is_taxonomy_viewable( $taxonomy ) ) {
            wp_send_json_success( array(
                'terms' => new stdClass(),
                'groups' => new stdClass(),
            ) );
            return;
        }

        $all_term_ids = array();
        $groups_map   = array();

        foreach ( $group_ids as $gid ) {
            $members            = htax_get_terms_in_groups( array( $gid ), $taxonomy );
            $member_ids         = array_keys( $members );
            $groups_map[ $gid ] = $member_ids;
            $all_term_ids       = array_merge( $all_term_ids, $member_ids );
        }

        $all_term_ids = array_unique( $all_term_ids );

        // Remove hidden terms
        $all_term_ids = $this->filter_visible_term_ids( $all_term_ids, $taxonomy );

        // Propagate hidden-term removal into groups map
        $visible_set = array_flip( $all_term_ids );
        foreach ( $groups_map as &$member_ids ) {
            $member_ids = array_values( array_filter( $member_ids, function ( $id ) use ( $visible_set ) {
                return isset( $visible_set[ $id ] );
            } ) );
        }
        unset( $member_ids );

        if ( empty( $all_term_ids ) ) {
            wp_send_json_success( array(
                'terms' => new stdClass(),
                'groups' => $groups_map,
            ) );
            return;
        }

        $terms = get_terms( array(
            'taxonomy'               => $taxonomy,
            'include'                => $all_term_ids,
            'hide_empty'             => false,
            'update_term_meta_cache' => false,
        ) );

        $terms_data = ! is_wp_error( $terms ) ? $this->build_terms_data( $terms, $taxonomy, $show_icons ) : array();

        wp_send_json_success( array(
            'terms'  => empty( $terms_data ) ? new stdClass() : $terms_data,
            'groups' => $groups_map,
        ) );
    }

    /**
     * Build and send the prefetch response for include_descendant_options.
     *
     * taxonomy_type=term: descendant group terms ARE the options; groups_map maps each
     *   group to the descendants within the universe (for controller narrowing).
     * taxonomy_type=post: member terms of the descendant groups are the options; groups_map
     *   maps each descendant group to its member terms (controller include_group_options
     *   activates a group to restrict which members are shown).
     *
     * @since 1.0.0
     * @param string $taxonomy         Taxonomy slug.
     * @param int[]  $root_ids         IDs of the top-level terms.
     * @param bool   $show_icons       Whether to show term icons.
     * @param array  $exclude_desc_ids Term IDs whose descendants are left out.
     * @param string $taxonomy_type    What the taxonomy's terms are assigned to: 'post' or 'term'.
     */
    private function send_prefetch_descendant_options( $taxonomy, $root_ids, $show_icons, $exclude_desc_ids = array(), $taxonomy_type = 'post' ) {
        if ( empty( $root_ids ) || ! is_taxonomy_viewable( $taxonomy ) ) {
            wp_send_json_success( array(
                'terms' => new stdClass(),
                'groups' => new stdClass(),
            ) );
            return;
        }

        // Collect all descendants across all roots (roots themselves excluded).
        $all_descendant_ids = array();
        foreach ( $root_ids as $root_id ) {
            $children = get_term_children( $root_id, $taxonomy );
            if ( ! is_wp_error( $children ) ) {
                $all_descendant_ids = array_merge( $all_descendant_ids, array_map( 'intval', $children ) );
            }
        }
        $all_descendant_ids = array_unique( $all_descendant_ids );

        // Prune branches: keep specified nodes but remove their entire subtrees.
        if ( ! empty( $exclude_desc_ids ) ) {
            $subtree_remove = array();
            foreach ( $exclude_desc_ids as $branch_id ) {
                $branch_children = get_term_children( $branch_id, $taxonomy );
                if ( ! is_wp_error( $branch_children ) ) {
                    $subtree_remove = array_merge( $subtree_remove, array_map( 'intval', $branch_children ) );
                }
            }
            if ( ! empty( $subtree_remove ) ) {
                $all_descendant_ids = array_values( array_diff( $all_descendant_ids, $subtree_remove ) );
            }
        }

        $all_descendant_ids = $this->filter_visible_term_ids( $all_descendant_ids, $taxonomy );

        if ( empty( $all_descendant_ids ) ) {
            wp_send_json_success( array(
                'terms' => new stdClass(),
                'groups' => new stdClass(),
            ) );
            return;
        }

        if ( 'term' === $taxonomy_type ) {
            // Options are the descendant group terms themselves.
            $universe_set = array_flip( $all_descendant_ids );
            $groups_map   = array();
            foreach ( array_merge( $root_ids, $all_descendant_ids ) as $gid ) {
                $desc = get_term_children( $gid, $taxonomy );
                if ( ! is_wp_error( $desc ) ) {
                    $in_universe = array_values( array_filter( array_map( 'intval', $desc ), function ( $id ) use ( $universe_set ) {
                        return isset( $universe_set[ $id ] );
                    } ) );
                    if ( ! empty( $in_universe ) ) {
                        $groups_map[ $gid ] = $in_universe;
                    }
                }
            }
            $option_terms = get_terms( array(
                'taxonomy'               => $taxonomy,
                'include'                => $all_descendant_ids,
                'hide_empty'             => false,
                'orderby'                => 'name',
                'order'                  => 'ASC',
                'update_term_meta_cache' => false,
            ) );
        } else {
            // Post mode: options are the member terms of the descendant groups.
            $all_term_ids = array();
            $groups_map   = array();
            foreach ( $all_descendant_ids as $gid ) {
                $members            = htax_get_terms_in_groups( array( $gid ), $taxonomy );
                $member_ids         = array_keys( $members );
                $groups_map[ $gid ] = $member_ids;
                $all_term_ids       = array_merge( $all_term_ids, $member_ids );
            }
            $all_term_ids = array_unique( $all_term_ids );

            // Remove terms hidden from this viewer and propagate removal into groups_map.
            $all_term_ids = $this->filter_visible_term_ids( $all_term_ids, $taxonomy );
            $visible_set  = array_flip( $all_term_ids );
            foreach ( $groups_map as &$member_ids ) {
                $member_ids = array_values( array_filter( $member_ids, function ( $id ) use ( $visible_set ) {
                    return isset( $visible_set[ $id ] );
                } ) );
            }
            unset( $member_ids );

            $option_terms = get_terms( array(
                'taxonomy'               => $taxonomy,
                'include'                => $all_term_ids,
                'hide_empty'             => false,
                'update_term_meta_cache' => false,
            ) );
        }

        $terms_data = ! is_wp_error( $option_terms ) ? $this->build_terms_data( $option_terms, $taxonomy, $show_icons ) : array();

        wp_send_json_success( array(
            'terms'  => empty( $terms_data ) ? new stdClass() : $terms_data,
            'groups' => empty( $groups_map ) ? new stdClass() : $groups_map,
        ) );
    }

    /**
     * Build and send the prefetch response for include_group_options with taxonomy_type=term.
     *
     * The specified group IDs are the options themselves (no member expansion).
     * groups_map maps each group ID to itself so controller include_group_options actions
     * correctly narrow the visible set to specific groups.
     *
     * @since 1.0.0
     * @param string $taxonomy   Taxonomy slug.
     * @param int[]  $group_ids  Group term IDs.
     * @param bool   $show_icons Whether to show term icons.
     */
    private function send_prefetch_direct_options( $taxonomy, $group_ids, $show_icons ) {
        if ( empty( $group_ids ) || ! is_taxonomy_viewable( $taxonomy ) ) {
            wp_send_json_success( array(
                'terms' => new stdClass(),
                'groups' => new stdClass(),
            ) );
            return;
        }

        $group_ids = $this->filter_visible_term_ids( $group_ids, $taxonomy );
        if ( empty( $group_ids ) ) {
            wp_send_json_success( array(
                'terms' => new stdClass(),
                'groups' => new stdClass(),
            ) );
            return;
        }

        $option_terms = get_terms( array(
            'taxonomy'               => $taxonomy,
            'include'                => $group_ids,
            'hide_empty'             => false,
            'update_term_meta_cache' => false,
        ) );

        $terms_data = ! is_wp_error( $option_terms ) ? $this->build_terms_data( $option_terms, $taxonomy, $show_icons ) : array();
        $groups_map = array();
        foreach ( array_keys( $terms_data ) as $term_id ) {
            $groups_map[ $term_id ] = array( $term_id );
        }

        wp_send_json_success( array(
            'terms'  => empty( $terms_data ) ? new stdClass() : $terms_data,
            'groups' => empty( $groups_map ) ? new stdClass() : $groups_map,
        ) );
    }

    /**
     * AJAX handler: search-as-you-type term suggestions for pills fields with prefetch=false.
     *
     * Request params: taxonomy, groups (comma-separated group IDs to search within),
     *   search (user-typed string), show_icons, nonce.
     * Response: [ { id, name, count, icon_url, placeholder_color }, ... ] — max 20 results.
     * When search is empty, returns top terms by count. When groups is empty, searches all
     * terms in the taxonomy.
     *
     * @since 1.0.0
     */
    public function ajax_autocomplete_options() {
        if ( ! $this->validate_ajax_request() ) {
            return;
        }

        $taxonomy   = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : 'post_tag';
        $search     = isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '';
        $show_icons = isset( $_GET['show_icons'] ) ? sanitize_key( wp_unslash( $_GET['show_icons'] ) ) : 'never';
        $groups_raw = isset( $_GET['groups'] ) ? sanitize_text_field( wp_unslash( $_GET['groups'] ) ) : '';
        $terms_in   = isset( $_GET['include_terms'] ) ? array_filter( array_map( 'intval', explode( ',', sanitize_text_field( wp_unslash( $_GET['include_terms'] ) ) ) ) ) : array();
        $terms_out  = isset( $_GET['exclude_terms'] ) ? array_filter( array_map( 'intval', explode( ',', sanitize_text_field( wp_unslash( $_GET['exclude_terms'] ) ) ) ) ) : array();

        if ( ! is_taxonomy_viewable( $taxonomy ) ) {
            wp_send_json_success( array() );
            return;
        }

        // Resolve group IDs to the set of allowed term IDs.
        $include_ids = array();
        if ( '' !== $groups_raw ) {
            $group_ids = array_filter( array_map( 'intval', explode( ',', $groups_raw ) ) );
            foreach ( $group_ids as $gid ) {
                $members     = htax_get_terms_in_groups( array( $gid ), $taxonomy );
                $include_ids = array_merge( $include_ids, array_map( 'intval', array_keys( $members ) ) );
            }
        }

        // Groups and individually included terms form the pool together.
        if ( '' !== $groups_raw || $terms_in ) {
            $include_ids = array_diff( array_unique( array_merge( $include_ids, $terms_in ) ), $terms_out );

            // Filter out hidden terms.
            $include_ids = $this->filter_visible_term_ids( $include_ids, $taxonomy );

            if ( empty( $include_ids ) ) {
                wp_send_json_success( array() );
                return;
            }
        }

        $args = array(
            'taxonomy'               => $taxonomy,
            'hide_empty'             => false,
            'number'                 => 20,
            'update_term_meta_cache' => false,
        );

        if ( '' !== $search ) {
            $args['search']  = htax_encode_term_search( $search );
            $args['orderby'] = 'name';
        } else {
            $args['orderby'] = 'count';
            $args['order']   = 'DESC';
        }

        if ( ! empty( $include_ids ) ) {
            $args['include'] = $include_ids;
        } else {
            // Admin-ajax counts as admin, so the front-end hidden-term filter doesn't run here.
            $hidden_ids = htax_can_see_hidden_terms( $taxonomy ) ? array() : htax_get_all_hidden_term_ids();
            if ( $terms_out || $hidden_ids ) {
                $args['exclude'] = array_values( array_unique( array_merge( $terms_out, array_map( 'intval', $hidden_ids ) ) ) );
            }
        }

        $terms      = get_terms( $args );
        $terms_data = ! is_wp_error( $terms ) ? $this->build_terms_data( $terms, $taxonomy, $show_icons ) : array();

        $result = array();
        foreach ( $terms_data as $id => $data ) {
            $result[] = array_merge( array( 'id' => (int) $id ), $data );
        }

        wp_send_json_success( $result );
    }

    /**
     * AJAX handler for post search
     *
     * @since 1.0.0
     */
    public function ajax_search_posts() {
        if ( ! $this->validate_ajax_request() ) {
            return;
        }

        // The search spec: a nested array of field definitions, term IDs and search text.
        $query = isset( $_POST['fields'] ) && is_array( $_POST['fields'] )
            ? htax_sanitize_decoded_json( wp_unslash( $_POST['fields'] ), static function ( string $value ): string {
                return sanitize_text_field( $value );
            } )
            : array();

        if ( ! is_array( $query ) ) {
            wp_send_json_error( __( 'Invalid fields format.', 'hypertaxonomy' ) );
            return;
        }

        $query = $this->prepare_submitted_fields( $query );
        if ( null === $query ) {
            wp_send_json_error( __( 'Invalid field type.', 'hypertaxonomy' ) );
            return;
        }

        // Visitors' values: a page below 1 or a negative count would make LIMIT/OFFSET
        // invalid SQL, and a huge count would return every indexed post at once.
        $page           = isset( $_POST['page'] ) ? max( 1, intval( wp_unslash( $_POST['page'] ) ) ) : 1;
        $posts_per_page = isset( $_POST['posts_per_page'] ) ? htax_clamp_search_page_size( intval( wp_unslash( $_POST['posts_per_page'] ) ) ) : htax_get_search_results_per_page();
        $max_results    = isset( $_POST['max_results'] ) ? max( 0, intval( $_POST['max_results'] ) ) : 0;
        $min_score      = isset( $_POST['min_score'] ) ? max( 0.0, floatval( $_POST['min_score'] ) ) : 0.0;
        $image_size     = isset( $_POST['image_size'] ) ? sanitize_key( wp_unslash( $_POST['image_size'] ) ) : 'medium';

        // Parse orderby parameter early so it's available for text search
        $orderby_string = isset( $_POST['orderby'] ) ? sanitize_text_field( wp_unslash( $_POST['orderby'] ) ) : HTAX_DEFAULT_ORDERBY;
        $orderby_parsed = htax_parse_orderby( $orderby_string );

        // Extract text search using helper method
        $text_search_data  = $this->extract_text_search_from_fields( $query );
        $text_search_query = $text_search_data['query'];
        $text_search_in    = $text_search_data['search_in'];

        // Build extra WHERE from filter state
        $extra_where = '';
        $raw_filter  = isset( $_POST['htax_filter'] ) ? htax_decode_json_request( wp_unslash( $_POST['htax_filter'] ) ) : null;
        if ( null !== $raw_filter ) {
            $filter_state = htax_parse_filter_state_ajax( $raw_filter );
            if ( ! empty( $filter_state ) ) {
                $extra_where = htax_build_filter_sql( $filter_state );
            }
        }

        $search_result = $this->get_posts_by_custom_sql(
            $query,
            $orderby_parsed,
            $posts_per_page,
            $page,
            $text_search_query,
            $min_score,
            $text_search_in,
            $extra_where,
            $max_results
        );
        $all_post_ids  = $search_result['results'];
        $total_found   = $search_result['total'];

        if ( empty( $all_post_ids ) ) {
            wp_send_json_success( array(
                'posts'        => array(),
                'found_posts'  => 0,
                'max_pages'    => 0,
                'current_page' => $page,
                'notices'      => htax_get_search_notices(),
                'no_criteria'  => ! empty( $search_result['no_criteria'] ),
            ) );
            return;
        }

        // Get full post objects in the order returned by SQL. The SQL already applied every
        // filter and the page LIMIT, so this query must not drop or add posts: it covers all
        // indexed post types and ignores sticky posts (an argument-less query is "home",
        // where WordPress would prepend every sticky post).
        $query = new WP_Query( array(
            'post__in'            => $all_post_ids,
            'orderby'             => 'post__in',
            'posts_per_page'      => count( $all_post_ids ),
            'post_type'           => htax_get_indexed_post_types(),
            'post_status'         => 'publish',
            'ignore_sticky_posts' => true,
            'no_found_rows'       => true,
        ) );

        $effective_total = ( $max_results > 0 ) ? min( $total_found, $max_results ) : $total_found;

        $results = array(
            'posts'        => array(),
            'found_posts'  => $effective_total,
            'max_pages'    => $posts_per_page > 0 ? (int) ceil( $effective_total / $posts_per_page ) : 1,
            'current_page' => $page,
            'notices'      => htax_get_search_notices(),
        );

        foreach ( $query->posts as $post ) {
            $results['posts'][] = htax_format_search_result_post( $post, $image_size );
        }

        wp_send_json_success( $results );
    }

    /**
     * Check a submitted field structure and let integrations resolve their own field types.
     *
     * Used for every submission, AJAX or a POST-mode form, so a field type an integration
     * adds (e.g. As the Crow Flies' distance field) works in both.
     *
     * @since 1.0.0
     * @param array $query Search query spec {relation, fields, groups, text_search}.
     * @return array|null The spec ready for get_posts_by_custom_sql(), or null when a field
     *                    has a type no one registered.
     */
    public function prepare_submitted_fields( array $query ): ?array {
        /**
         * Filters the list of allowed field type slugs.
         * Integrations (e.g. ATCF distance filter) use this to register extra types.
         *
         * @since 1.0.0
         * @param string[] $types Allowed type slugs.
         */
        $allowed_types = apply_filters( 'htax_allowed_field_types', array( 'pills', 'checklist', 'text', 'hidden' ) );
        if ( ! $this->validate_field_types_recursive( $query, $allowed_types ) ) {
            return null;
        }

        /**
         * Filters the search widget fields array before the SQL query runs.
         *
         * Integrations can use this to resolve special field types (e.g. distance
         * fields) into standard term ID sets before get_posts_by_custom_sql runs.
         *
         * @since 1.0.0
         * @param array $query The search query spec {relation, fields, groups, text_search}.
         */
        $query = apply_filters( 'htax_pre_search_fields', $query );
        return is_array( $query ) ? $query : null;
    }

    /**
     * Extract text search query and search_in parameter from a query spec.
     *
     * @since 1.0.0
     *
     * @param array $query            Search query spec {relation, fields, groups, text_search}.
     * @param int   $default_min_length Default minimum search length (default 3).
     * @return array Array with 'query' and 'search_in' keys.
     */
    public function extract_text_search_from_fields( $query, $default_min_length = 3 ) {
        if ( empty( $query ) || ! isset( $query['text_search'] ) || ! is_array( $query['text_search'] ) ) {
            return array(
                'query' => '',
                'search_in' => 'all',
            );
        }

        $ts         = $query['text_search'];
        $value      = isset( $ts['value'] ) ? trim( $ts['value'] ) : '';
        $min_length = isset( $ts['min_length'] ) ? intval( $ts['min_length'] ) : $default_min_length;
        if ( empty( $value ) || mb_strlen( $value ) < $min_length ) {
            return array(
                'query' => '',
                'search_in' => 'all',
            );
        }
        return array(
            'query'     => sanitize_text_field( $value ),
            'search_in' => isset( $ts['search_in'] ) ? $ts['search_in'] : 'all',
        );
    }

    /**
     * Check if a query spec contains any taxonomy terms.
     *
     * @since 1.0.0
     *
     * @param array $query Search query spec {relation, fields, groups}.
     * @return bool True if taxonomy terms present.
     */
    public function has_taxonomy_terms_in_fields( $query ) {
        if ( empty( $query ) ) {
            return false;
        }

        if ( ! empty( $query['fields'] ) && is_array( $query['fields'] ) ) {
            foreach ( $query['fields'] as $field ) {
                if ( ! empty( $field['terms'] ) ) {
                    return true;
                }
            }
        }

        if ( ! empty( $query['groups'] ) && is_array( $query['groups'] ) ) {
            foreach ( $query['groups'] as $group ) {
                if ( $this->has_taxonomy_terms_in_fields( $group ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Recursively validate that every field's type is in the allow-list.
     *
     * Mirrors has_taxonomy_terms_in_fields()'s recursion so fields nested inside
     * groups are validated, not just top-level fields.
     *
     * @since 1.0.0
     * @param array    $query         Hierarchical field structure (fields + groups).
     * @param string[] $allowed_types Allowed field type slugs.
     * @return bool True if all fields are valid, false otherwise.
     */
    private function validate_field_types_recursive( $query, $allowed_types ) {
        if ( ! empty( $query['fields'] ) && is_array( $query['fields'] ) ) {
            foreach ( $query['fields'] as $field_data ) {
                if ( ! is_array( $field_data ) ) {
                    return false;
                }
                if ( isset( $field_data['type'] ) && ! in_array( $field_data['type'], $allowed_types, true ) ) {
                    return false;
                }
            }
        }

        if ( ! empty( $query['groups'] ) && is_array( $query['groups'] ) ) {
            foreach ( $query['groups'] as $group ) {
                if ( ! is_array( $group ) ) {
                    return false;
                }
                if ( ! $this->validate_field_types_recursive( $group, $allowed_types ) ) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Check rate limit
     */
    /**
     * Verify nonce and rate limit for AJAX handlers.
     * Sends a JSON error and returns false if either check fails.
     *
     * @since 1.0.0
     *
     * @return bool True if request is valid, false if error was already sent.
     */
    private function validate_ajax_request(): bool {
        if ( ! check_ajax_referer( 'htax_search_widget', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'hypertaxonomy' ) ), 403 );
            return false;
        }
        $action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'search_widget';
        if ( ! htax_check_ajax_rate_limit( $action ) ) {
            wp_send_json_error( array( 'message' => __( 'Rate limit exceeded. Please wait a moment and try again.', 'hypertaxonomy' ) ), 429 );
            return false;
        }
        return true;
    }

    /**
     * Enqueue widget scripts and styles.
     *
     * @since 1.0.0
     *
     * @param bool $in_footer Pass false when already printing in the footer.
     */
    private function enqueue_assets( $in_footer = true ) {
        if ( $this->assets_enqueued ) {
            return;
        }
        $this->assets_enqueued = true;

        wp_enqueue_script( 'jquery' );
        wp_enqueue_script( 'jquery-ui-autocomplete' );

        wp_enqueue_script( 'htax-search-results', HTAX_PLUGIN_URL . 'assets/js/htax-search-results.js', array(), HTAX_VERSION, $in_footer );
        wp_enqueue_script(
            'htax-search-widget',
            HTAX_PLUGIN_URL . 'assets/js/htax-search-widget.js',
            array( 'jquery', 'jquery-ui-autocomplete', 'htax-search-results' ),
            HTAX_VERSION,
            $in_footer
        );

        wp_enqueue_style(
            'htax-term-picker',
            HTAX_PLUGIN_URL . 'assets/css/htax-term-picker.css',
            array(),
            HTAX_VERSION
        );

        wp_enqueue_style(
            'htax-search-widget',
            HTAX_PLUGIN_URL . 'assets/css/htax-search-widget.css',
            array( 'htax-term-picker' ),
            HTAX_VERSION
        );

        wp_localize_script( 'htax-search-widget', 'HTAX_Search', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'      => wp_create_nonce( 'htax_search_widget' ),
            'i18n'       => array(
                'loading'    => __( 'Loading...', 'hypertaxonomy' ),
                'no_results' => __( 'No results found', 'hypertaxonomy' ),
                'error'      => __( 'An error occurred', 'hypertaxonomy' ),
                /* translators: {n} is replaced with the minimum character count */
                'min_length_message' => __( 'Please enter at least {n} characters.', 'hypertaxonomy' ),
                /* translators: pagination previous button label */
                'prev'       => __( 'Previous', 'hypertaxonomy' ),
                /* translators: pagination next button label */
                'next'           => __( 'Next', 'hypertaxonomy' ),
                /* translators: 1: current page, 2: total pages */
                'page_of'        => __( 'Page %1$d of %2$d', 'hypertaxonomy' ),
                'currentLocation' => __( 'Current Location', 'hypertaxonomy' ),
                /* translators: %s: post author display name, shown after the date in search result meta */
                'by_author'       => __( 'by %s', 'hypertaxonomy' ),
                'type_to_search'  => __( 'Type to search...', 'hypertaxonomy' ),
                'max_reached'     => __( 'Maximum items reached', 'hypertaxonomy' ),
                'remove'          => __( 'Remove', 'hypertaxonomy' ),
                'remove_term'     => __( 'Remove term:', 'hypertaxonomy' ),
                /* translators: {id} is replaced with the term ID; shown when a term's name is unknown */
                'term_fallback'   => __( 'Term {id}', 'hypertaxonomy' ),
            ),
        ));
    }

    /**
     * Enqueue frontend scripts and styles
     *
     * Only loads globally when 'always_load_search_assets' is enabled in settings.
     * When disabled (default), assets are enqueued on-demand by the shortcode itself.
     *
     * @since 1.0.0
     */
    public function enqueue_frontend_scripts() {
        if ( ! empty( htax_get_setting( 'always_load_search_assets' ) ) ) {
            $this->enqueue_assets();
        }
    }

    /**
     * Print assets in footer if shortcode was used but assets weren't printed yet.
     *
     * enqueue_frontend_scripts() already enqueues assets via wp_enqueue_scripts.
     * This method only needs to force-print them when they are queued but not yet output
     * (e.g., shortcode rendered in a widget after wp_footer began).
     *
     * @since 1.0.0
     */
    public function print_deferred_assets() {
        if ( ! empty( $this->should_load_assets ) && ! wp_script_is( 'htax-search-widget', 'done' ) ) {
            // Only call enqueue_assets() if assets haven't been enqueued yet (e.g., no
            // wp_enqueue_scripts hook ran). If already enqueued, skip straight to printing.
            if ( ! wp_script_is( 'htax-search-widget', 'enqueued' ) ) {
                $this->enqueue_assets( false );
            }
            wp_print_scripts( 'htax-search-widget' );
            wp_print_styles( 'htax-search-widget' );
        }
    }

    /**
     * Track field type for validation
     *
     * @since 1.0.0
     *
     * @param string $type Field type (text, pills, checklist).
     * @param string $name Field name.
     */
    private function track_field_type( $type, $name ) {
        if ( empty( self::$current_form_id ) || ! isset( self::$forms[ self::$current_form_id ] ) ) {
            return;
        }

        // Use existing fields array structure
        if ( ! isset( self::$forms[ self::$current_form_id ]['fields'][ $name ] ) ) {
            self::$forms[ self::$current_form_id ]['fields'][ $name ] = array();
        }

        self::$forms[ self::$current_form_id ]['fields'][ $name ] = array(
            'type' => $type,
            'name' => $name,
            'in_group' => ! empty( self::$current_group ),
        );
    }

    /**
     * Get validation warnings for a form
     *
     * @since 1.0.0
     *
     * @param string $form_id Form ID.
     * @return array Array of warning messages
     */
    private function get_validation_warnings( $form_id ) {
        $warnings = array();

        if ( empty( self::$forms[ $form_id ]['fields'] ) ) {
            return $warnings;
        }

        $all_fields = self::$forms[ $form_id ]['fields'];

        // Group fields by type for validation
        $text_fields = array();

        foreach ( $all_fields as $field ) {
            if ( 'text' === $field['type'] ) {
                $text_fields[] = $field;
            }
        }

        // Check for multiple text fields
        if ( ! empty( $text_fields ) ) {
            if ( count( $text_fields ) > 1 ) {
                $field_names = array_column( $text_fields, 'name' );
                $warnings[]  = 'Multiple text fields detected (' . implode( ', ', $field_names ) . '). Only the first text field will be used. Consider using a single text field or the PowerSearch shortcode for multiple search inputs.';
            }
        }

        return $warnings;
    }

    /**
     * Parse text search query for boolean operators and quoted phrases
     *
     * @param string $query Search query string
     * @return array Array of term data with 'term', 'required', 'excluded' keys
     */
}


// Initialize the search widget system
HyperTaxonomy_Search_Widget::get_instance();
