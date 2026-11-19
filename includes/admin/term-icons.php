<?php
/**
 * Term Icons functionality for HyperTaxonomy
 *
 * @package HyperTaxonomy
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class HyperTaxonomy_Term_Icons {

    /**
     * Singleton instance
     */
    private static $instance = null;

    /**
     * Slugs of terms being edited, captured before the update: term ID => slug.
     *
     * @var array<int,string>
     */
    private $slugs_before_edit = array();

    /**
     * Icon image sizes for a taxonomy. The configured dimensions are the large (full) size;
     * medium and small are percentages of it. Icons are uploaded at the large size and
     * WordPress generates the smaller ones.
     *
     * @since 1.0.0
     * @param string $taxonomy Taxonomy slug.
     * @return array Sizes, keyed by size name: [ width, height, crop ].
     */
    private static function get_icon_sizes_for_taxonomy( $taxonomy ) {
        $sizes = array();
        foreach ( array( 'small', 'medium', 'large' ) as $size_type ) {
            $dimensions = self::get_icon_dimensions( $taxonomy, $size_type );

            $sizes[ "htax-icon-{$size_type}-{$taxonomy}" ] = array( $dimensions['width'], $dimensions['height'], true );
        }
        return $sizes;
    }

    /**
     * Get all icon sizes for all enabled taxonomies
     *
     * @since 1.0.0
     */
    private static function get_all_icon_sizes() {
        $all_sizes          = array();
        $enabled_taxonomies = htax_get_enabled_taxonomies();

        foreach ( $enabled_taxonomies as $taxonomy ) {
            if ( htax_taxonomy_has_feature( $taxonomy, 'icons' ) ) {
                $all_sizes = array_merge( $all_sizes, self::get_icon_sizes_for_taxonomy( $taxonomy ) );
            }
        }

        return $all_sizes;
    }

    /**
     * Get taxonomy-specific size name for a given size type
     *
     * @since 1.0.0
     *
     * @param string $taxonomy  Taxonomy name.
     * @param string $size_type Size type: 'small', 'medium', or 'large'.
     * @return string Size name like 'htax-icon-small-post_tag'
     */
    public static function get_size_name( $taxonomy, $size_type = 'small' ) {
        return "htax-icon-{$size_type}-{$taxonomy}";
    }

    /**
     * The help text under the icon upload buttons: the size an uploaded icon must have.
     *
     * @since 1.0.0
     * @param string $taxonomy Taxonomy slug.
     * @return string Plain text.
     */
    public static function icon_requirements_text( $taxonomy ) {
        $dimensions = self::get_icon_dimensions( $taxonomy, 'large' );
        return sprintf(
            /* translators: 1: required width px, 2: required height px */
            __( 'Required: %1$d×%2$d px exactly, or larger (you will be prompted to crop). Images smaller than this are not accepted. SVG accepted at any size; a warning is shown if the SVG\'s natural proportions differ from the slot.', 'hypertaxonomy' ),
            $dimensions['width'],
            $dimensions['height']
        );
    }

    /**
     * Get icon dimensions for a taxonomy
     *
     * @since 1.0.0
     *
     * @param string $taxonomy  Taxonomy name.
     * @param string $size_type Size type: 'small', 'medium', or 'large'.
     * @return array ['width' => int, 'height' => int]
     */
    public static function get_icon_dimensions( $taxonomy, $size_type = 'small' ) {
        $settings = htax_get_icon_settings( $taxonomy );
        $percent  = array(
            'large'  => 100,
            'medium' => $settings['medium_pct'],
        )[ $size_type ] ?? $settings['small_pct'];

        return array(
            'width'  => (int) round( $settings['width'] * $percent / 100 ),
            'height' => (int) round( $settings['height'] * $percent / 100 ),
        );
    }

    /**
     * Color palette for icon-shaped placeholders
     */
    private static $color_palette = array(
        '#e53935',
        '#d81b60',
        '#8e24aa',
        '#5e35b1',
        '#3949ab',
        '#1e88e5',
        '#039be5',
        '#00acc1',
        '#00897b',
        '#43a047',
        '#7cb342',
        '#c0ca33',
        '#fdd835',
        '#ffb300',
        '#fb8c00',
        '#f4511e',
        '#6d4c41',
        '#757575',
        '#546e7a',
        '#424242',
    );

    /**
     * Number of colors in the placeholder palette.
     *
     * @since 1.0.0
     * @return int
     */
    public static function get_palette_size(): int {
        return count( self::$color_palette );
    }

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
        // Nothing to do unless some taxonomy has the Term Icons feature.
        if ( ! array_filter( htax_get_enabled_taxonomies(), static function ( $taxonomy ) {
            return htax_taxonomy_has_feature( $taxonomy, 'icons' );
        } ) ) {
            return;
        }

        // Register custom image sizes
        add_action( 'init', array( $this, 'register_image_sizes' ) );

        // Admin UI - register for all enabled taxonomies dynamically (priority 13)
        add_action( 'init', function () {
            $enabled_taxonomies = htax_get_enabled_taxonomies();
            foreach ( $enabled_taxonomies as $taxonomy ) {
                add_action( "{$taxonomy}_edit_form_fields", array( $this, 'add_icon_field' ), 13 );
                add_action( "{$taxonomy}_add_form_fields", array( $this, 'add_icon_field_new' ), 13 );
            }
        }, 999 );

        // save_term_icon() is called by the htax_save_term_data() orchestrator.

        // Admin scripts
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );

        // AJAX handlers
        add_action( 'wp_ajax_htax_delete_all_icons', array( $this, 'ajax_delete_all_icons' ) );
        add_action( 'wp_ajax_htax_crop_term_icon', array( $this, 'ajax_crop_term_icon' ) );

        // Handle slug changes - rename icon attachment to match
        add_action( 'edit_terms', array( $this, 'remember_slug_before_edit' ), 10, 1 );
        add_action( 'edited_term', array( $this, 'handle_slug_change' ), 10, 3 );

        // Remove a deleted term's icon. WordPress deletes term meta before delete_term, so this
        // runs on pre_delete_term, after a conversion has copied the icon to the new term (priority 5).
        add_action( 'pre_delete_term', array( $this, 'cleanup_deleted_term_icon' ), 10, 1 );
    }

    /**
     * Whether the term edit screen lets users upload, replace or remove a taxonomy's icons
     * (the Icon Uploads setting). Icons already set keep showing either way.
     *
     * @since 1.0.0
     * @param string $taxonomy Taxonomy slug.
     * @return bool
     */
    public static function uploads_allowed( string $taxonomy ): bool {
        return htax_taxonomy_has_feature( $taxonomy, 'icons' ) && htax_get_icon_settings( $taxonomy )['enabled'];
    }

    /**
     * Register custom image sizes
     *
     * @since 1.0.0
     */
    public function register_image_sizes() {
        $all_sizes = self::get_all_icon_sizes();
        foreach ( $all_sizes as $name => $size ) {
            add_image_size( $name, $size[0], $size[1], $size[2] );
        }
    }

    /**
     * Add icon field to term edit form
     *
     * @since 1.0.0
     * @param WP_Term $term Term object.
     */
    public function add_icon_field( $term ) {
        $current_screen = get_current_screen();
        $taxonomy       = $current_screen ? $current_screen->taxonomy : '';

        if ( ! htax_taxonomy_has_feature( $taxonomy, 'icons' ) ) {
            return;
        }

        $term_id   = is_object( $term ) ? $term->term_id : 0;
        $term_slug = is_object( $term ) ? $term->slug : '';
        $icon_id   = get_term_meta( $term_id, '_htax_icon_id', true );
        $icon_url  = htax_get_term_icon_url( $term, 'medium' );
        $uploads   = self::uploads_allowed( $taxonomy );
        if ( ! $uploads && ! $icon_url ) {
            return;
        }
        ?>
        <tr class="form-field htax-term-icon-wrap">
            <th scope="row">
                <label for="htax-term-icon"><?php esc_html_e( 'Term Icon', 'hypertaxonomy' ); ?></label>
            </th>
            <td>
                <div id="htax-icon-container" data-term-slug="<?php echo esc_attr( $term_slug ); ?>">
                    
                    <div id="htax-icon-preview" class="htax-icon-preview"<?php echo $icon_url ? '' : ' style="display:none;"'; ?>>
                        <?php if ( $icon_url ) : ?>
                            <img src="<?php echo esc_url( $icon_url ); ?>"
                                 alt="<?php esc_attr_e( 'Term icon', 'hypertaxonomy' ); ?>"
                                 class="htax-term-icon"
                                 data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>" />
                        <?php endif; ?>
                    </div>
                    
                    <?php if ( $uploads ) : ?>
                    <input type="hidden" id="htax-icon-id" name="htax_icon_id"
                           value="<?php echo esc_attr( $icon_id ); ?>" />

                    <div class="htax-icon-buttons">
                        <button type="button" class="button htax-upload-icon-button" id="htax-upload-icon">
                            <?php echo $icon_id ? esc_html__( 'Replace Icon', 'hypertaxonomy' ) : esc_html__( 'Upload Icon', 'hypertaxonomy' ); ?>
                        </button>

                        <button type="button" class="button" id="htax-remove-icon"
                                <?php echo $icon_id ? '' : 'style="display:none;"'; ?>>
                            <?php esc_html_e( 'Remove Icon', 'hypertaxonomy' ); ?>
                        </button>
                    </div>

                    <p class="description">
                        <?php echo esc_html( self::icon_requirements_text( $taxonomy ) ); ?>
                    </p>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
        <?php
    }

    /**
     * Add icon field to new term form
     *
     * @since 1.0.0
     * @param string $taxonomy Taxonomy slug.
     */
    public function add_icon_field_new( $taxonomy ) {
        if ( ! self::uploads_allowed( $taxonomy ) ) {
            return;
        }
        ?>
        <div class="form-field htax-term-icon-wrap">
            <label for="htax-term-icon"><?php esc_html_e( 'Term Icon', 'hypertaxonomy' ); ?></label>
            
            <div id="htax-icon-container-new">
                <div id="htax-icon-preview" class="htax-icon-preview" style="display:none;"></div>
                
                <input type="hidden" id="htax-icon-id" name="htax_icon_id" value="" />
                
                <div class="htax-icon-buttons">
                    <button type="button" class="button" id="htax-upload-icon">
                        <?php esc_html_e( 'Upload Icon', 'hypertaxonomy' ); ?>
                    </button>
                    
                    <button type="button" class="button" id="htax-remove-icon" style="display:none;">
                        <?php esc_html_e( 'Remove Icon', 'hypertaxonomy' ); ?>
                    </button>
                </div>

                <p class="description">
                    <?php echo esc_html( self::icon_requirements_text( $taxonomy ) ); ?>
                </p>
            </div>
        </div>
        <?php
    }

    /**
     * Save term icon with strict validation
     *
     * @since 1.0.0
     * @param int $term_id Term ID.
     */
    public function save_term_icon( $term_id ) {
        // Note: Validation (nonce, permissions) is done by htax_save_term_data() orchestrator

        if ( ! isset( $_POST['htax_icon_id'] ) ) {
            return;
        }

        // Get taxonomy from term_id
        $term = htax_get_valid_term( $term_id );
        if ( ! $term ) {
            return;
        }
        $taxonomy = $term->taxonomy;

        // Icons change here only where Icon Uploads is on, by users who may manage them.
        if ( ! self::uploads_allowed( $taxonomy ) || ! current_user_can( 'manage_term_icons' ) ) {
            return;
        }

        $attachment_id     = intval( wp_unslash( $_POST['htax_icon_id'] ) );
        $old_attachment_id = (int) get_term_meta( $term_id, '_htax_icon_id', true );

        // Early return when icon hasn't changed — avoids image validation, resize, rename,
        // meta write, and cache clear on every term save that doesn't touch the icon.
        if ( $attachment_id === $old_attachment_id ) {
            return;
        }

        if ( $attachment_id ) {
            $assigned = $this->assign_icon( $term_id, $attachment_id );
            if ( is_wp_error( $assigned ) ) {
                htax_add_admin_notice( $assigned->get_error_message(), 'error' );
            }
            return;
        }

        // Removing an icon here unassigns it; the image stays in the media library.
        delete_term_meta( $term_id, '_htax_icon_id' );
    }

    /**
     * Make an image a term's icon, after the checks the term edit screen makes.
     *
     * The image must be an image attachment (raster or SVG) at least the taxonomy's
     * configured icon size; a larger raster image gets its icon sizes cropped from
     * the centre. Generates the taxonomy's icon sizes and names the file after the
     * term (unless site content uses it). Doesn't check capabilities: callers do.
     *
     * @since 1.0.0
     *
     * @param int $term_id       Term ID.
     * @param int $attachment_id Attachment ID.
     * @return true|WP_Error True when set, or why the image can't be the icon.
     */
    public function assign_icon( int $term_id, int $attachment_id ) {
        $term = htax_get_valid_term( $term_id );
        if ( ! $term ) {
            return new WP_Error( 'htax_icon_no_term', __( 'Term not found.', 'hypertaxonomy' ) );
        }

        if ( ! htax_taxonomy_has_feature( $term->taxonomy, 'icons' ) ) {
            return new WP_Error( 'htax_icon_feature_off', __( 'Icons are turned off for this taxonomy.', 'hypertaxonomy' ) );
        }

        if ( $attachment_id === (int) get_term_meta( $term_id, '_htax_icon_id', true ) ) {
            return true;
        }

        if ( ! wp_attachment_is_image( $attachment_id ) ) {
            return new WP_Error(
                'htax_icon_not_image',
                __( 'Invalid file format. Please upload an image file in one of the supported formats.', 'hypertaxonomy' )
            );
        }

        if ( ! $this->validate_image_dimensions( $attachment_id, $term->taxonomy ) ) {
            $dimensions = self::get_icon_dimensions( $term->taxonomy, 'large' );
            return new WP_Error(
                'htax_icon_too_small',
                sprintf(
                    /* translators: %1$d: width in pixels, %2$d: height in pixels */
                    __( 'Image must be at least %1$d×%2$d pixels. Please upload an image at least this size.', 'hypertaxonomy' ),
                    $dimensions['width'],
                    $dimensions['height']
                )
            );
        }

        $this->process_uploaded_icon( $attachment_id, $term_id );
        $this->rename_icon_attachment( $attachment_id, $term_id );
        update_term_meta( $term_id, '_htax_icon_id', $attachment_id );

        return true;
    }

    /**
     * Whether an image is at least the taxonomy's configured icon size (SVGs always are)
     *
     * @since 1.0.0
     *
     * @param int    $attachment_id Attachment ID.
     * @param string $taxonomy      Taxonomy name.
     * @return bool True if large enough, false otherwise
     */
    private function validate_image_dimensions( $attachment_id, $taxonomy ) {
        // SVGs are vector — no pixel dimensions to validate.
        if ( 'image/svg+xml' === get_post_mime_type( $attachment_id ) ) {
            return true;
        }

        $metadata = wp_get_attachment_metadata( $attachment_id );

        if ( ! $metadata || ! isset( $metadata['width'] ) || ! isset( $metadata['height'] ) ) {
            return false;
        }

        $img_width  = $metadata['width'];
        $img_height = $metadata['height'];

        // Validate against the large (uploaded) size — the configured dimensions
        $dimensions = self::get_icon_dimensions( $taxonomy, 'large' );

        // Require at least the configured (large) dimensions; larger is accepted and cropped.
        return ( (int) $img_width >= (int) $dimensions['width'] && (int) $img_height >= (int) $dimensions['height'] );
    }

    /**
     * Process uploaded icon - regenerate thumbnails for taxonomy-specific sizes
     *
     * @since 1.0.0
     *
     * @param int $attachment_id Attachment ID.
     * @param int $term_id       Term ID.
     */
    private function process_uploaded_icon( $attachment_id, $term_id ) {
        // SVGs are vector — no raster thumbnail generation needed.
        if ( 'image/svg+xml' === get_post_mime_type( $attachment_id ) ) {
            return;
        }

        $file_path = get_attached_file( $attachment_id );

        if ( ! $file_path ) {
            return;
        }

        // Get term taxonomy to determine which sizes to generate
        $term = htax_get_valid_term( $term_id );
        if ( ! $term ) {
            return;
        }

        $taxonomy = $term->taxonomy;
        $metadata = wp_get_attachment_metadata( $attachment_id );

        // Generate sizes for this taxonomy
        $icon_sizes = self::get_icon_sizes_for_taxonomy( $taxonomy );

        foreach ( $icon_sizes as $size_name => $size_data ) {
            $resized = image_make_intermediate_size(
                $file_path,
                $size_data[0],
                $size_data[1],
                $size_data[2]
            );

            if ( $resized ) {
                $metadata['sizes'][ $size_name ] = $resized;
            }
        }

        wp_update_attachment_metadata( $attachment_id, $metadata );
    }

    /**
     * Regenerate small and medium thumbnail sizes for all icons in a taxonomy.
     * Called after the small_pct or medium_pct settings change (large/original is preserved).
     *
     * @since 1.0.0
     *
     * @param string $taxonomy Taxonomy slug.
     * @return int Number of attachments regenerated.
     */
    public function regenerate_thumbnail_sizes( string $taxonomy ): int {
        $term_ids = get_terms( array(
            'taxonomy'   => $taxonomy,
            'hide_empty' => false,
            'fields'     => 'ids',
        ) );

        if ( is_wp_error( $term_ids ) || empty( $term_ids ) ) {
            return 0;
        }

        $new_sizes   = self::get_icon_sizes_for_taxonomy( $taxonomy );
        $size_keys   = array( "htax-icon-small-{$taxonomy}", "htax-icon-medium-{$taxonomy}" );
        $regenerated = 0;
        $seen_ids    = array();

        foreach ( $term_ids as $term_id ) {
            $attachment_id = (int) get_term_meta( $term_id, '_htax_icon_id', true );
            if ( ! $attachment_id || isset( $seen_ids[ $attachment_id ] ) ) {
                continue;
            }
            $seen_ids[ $attachment_id ] = true;

            $file_path = get_attached_file( $attachment_id );
            if ( ! $file_path || ! file_exists( $file_path ) ) {
                continue;
            }

            $metadata = wp_get_attachment_metadata( $attachment_id );
            if ( ! is_array( $metadata ) ) {
                $metadata = array();
            }

            // Delete old small/medium files before regenerating with new dimensions.
            foreach ( $size_keys as $size_name ) {
                if ( isset( $metadata['sizes'][ $size_name ]['file'] ) ) {
                    $old_file = path_join( dirname( $file_path ), $metadata['sizes'][ $size_name ]['file'] );
                    if ( $old_file !== $file_path && file_exists( $old_file ) ) {
                        wp_delete_file( $old_file );
                    }
                    unset( $metadata['sizes'][ $size_name ] );
                }
            }

            // Generate new small/medium at the updated percentages.
            foreach ( $size_keys as $size_name ) {
                if ( ! isset( $new_sizes[ $size_name ] ) ) {
                    continue;
                }
                $size_data = $new_sizes[ $size_name ];
                $resized   = image_make_intermediate_size( $file_path, $size_data[0], $size_data[1], $size_data[2] );
                if ( $resized ) {
                    $metadata['sizes'][ $size_name ] = $resized;
                }
            }

            wp_update_attachment_metadata( $attachment_id, $metadata );
            ++$regenerated;
        }

        return $regenerated;
    }

    /**
     * Return the placeholder hex color for a term slug.
     * Color is deterministic: same slug always produces the same color.
     *
     * @since 1.0.0
     *
     * @param string $slug Term slug.
     * @return string Hex color (e.g. '#1e88e5').
     */
    public static function get_color_for_slug( $slug ) {
        $index = abs( crc32( $slug ) ) % count( self::$color_palette );
        return self::$color_palette[ $index ];
    }

    /**
     * Whether site content uses an image, so its file must not be deleted or renamed.
     *
     * An icon can be any image from the media library, including one that already
     * appears in posts. Counts as used: a featured image of any post, an image
     * embedded in post content (by its wp-image-{id} class, its file URL, or a
     * [gallery] shortcode), and the site icon or custom logo. Revisions don't count.
     *
     * @since 1.0.0
     *
     * @param int $attachment_id Attachment ID.
     * @return bool
     */
    public static function is_attachment_used_by_content( int $attachment_id ): bool {
        global $wpdb;

        if ( $attachment_id <= 0 ) {
            return false;
        }

        $in_use = $attachment_id === (int) get_option( 'site_icon' )
            || $attachment_id === (int) get_theme_mod( 'custom_logo' );

        if ( ! $in_use ) {
            $in_use = (bool) $wpdb->get_var( $wpdb->prepare(
                "SELECT 1 FROM {$wpdb->postmeta} pm
                 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                 WHERE pm.meta_key = '_thumbnail_id' AND pm.meta_value = %s AND p.post_type <> 'revision'
                 LIMIT 1",
                (string) $attachment_id
            ) );
        }

        if ( ! $in_use ) {
            // The class WordPress adds to embedded images, ended by a quote or a space so
            // that wp-image-12 doesn't match wp-image-123.
            $class_quote = '%' . $wpdb->esc_like( 'wp-image-' . $attachment_id . '"' ) . '%';
            $class_space = '%' . $wpdb->esc_like( 'wp-image-' . $attachment_id . ' ' ) . '%';

            // The file URL, at any size: "2026/05/php.png" also has "2026/05/php-150x150.png".
            // Without a file, the class patterns stand in.
            $file     = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
            $stem     = '' !== $file ? '/' . preg_replace( '/\.[^.\/]+$/', '', $file ) : '';
            $url_full = '' !== $stem ? '%' . $wpdb->esc_like( $stem . '.' ) . '%' : $class_quote;
            $url_size = '' !== $stem ? '%' . $wpdb->esc_like( $stem . '-' ) . '%' : $class_space;

            $in_use = (bool) $wpdb->get_var( $wpdb->prepare(
                "SELECT 1 FROM {$wpdb->posts}
                 WHERE post_type NOT IN ( 'revision', 'attachment' )
                   AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s )
                 LIMIT 1",
                $class_quote,
                $class_space,
                $url_full,
                $url_size
            ) );
        }

        if ( ! $in_use ) {
            // [gallery ids="…"] names images by ID only.
            $contents = $wpdb->get_col( $wpdb->prepare(
                "SELECT post_content FROM {$wpdb->posts}
                 WHERE post_type NOT IN ( 'revision', 'attachment' )
                   AND post_content LIKE %s AND post_content LIKE %s",
                '%' . $wpdb->esc_like( '[gallery' ) . '%',
                '%' . $wpdb->esc_like( (string) $attachment_id ) . '%'
            ) );
            $pattern  = '/\[gallery\b[^\]]*\b(?:ids|include)\s*=\s*["\']?[\d,\s]*\b' . $attachment_id . '\b/';
            foreach ( $contents as $content ) {
                if ( preg_match( $pattern, $content ) ) {
                    $in_use = true;
                    break;
                }
            }
        }

        /**
         * Filters whether site content uses an image that is, or was, a term icon.
         *
         * Return true to keep the file when HyperTaxonomy would otherwise delete or
         * rename it, for example when a page builder stores the image outside post content.
         *
         * @since 1.0.0
         *
         * @param bool $in_use        Whether HyperTaxonomy found the image in use.
         * @param int  $attachment_id Attachment ID.
         */
        return (bool) apply_filters( 'htax_icon_attachment_in_use', $in_use, $attachment_id );
    }

    /**
     * Delete a term's icon file, unless another term or site content still uses it.
     *
     * @since 1.0.0
     *
     * @param int $attachment_id Attachment ID of the icon.
     * @param int $term_id       Term the icon is being removed from.
     * @return bool Whether the file was deleted.
     */
    public static function delete_icon_attachment_if_unused( int $attachment_id, int $term_id ): bool {
        if ( $attachment_id <= 0 ) {
            return false;
        }

        $other_terms = get_terms( array(
            'meta_key'   => '_htax_icon_id',
            'meta_value' => (string) $attachment_id,
            'fields'     => 'ids',
            'hide_empty' => false,
            'exclude'    => array( $term_id ),
            'number'     => 1,
        ) );

        // On an error, keep the file: it can't be shown to be unused.
        if ( is_wp_error( $other_terms ) || ! empty( $other_terms ) || self::is_attachment_used_by_content( $attachment_id ) ) {
            return false;
        }

        return (bool) wp_delete_attachment( $attachment_id, true );
    }

    /**
     * Remove a term's icon: unassign it and delete its file unless another term or site
     * content still uses it. Used by term deletion, the Remove Icon bulk action and Delete
     * All Icons. (The term edit screen only unassigns: see save_term_icon().)
     *
     * @since 1.0.0
     * @param int $term_id Term ID.
     * @return bool Whether the term had an icon.
     */
    public static function remove_icon( int $term_id ): bool {
        $attachment_id = (int) get_term_meta( $term_id, '_htax_icon_id', true );
        if ( ! $attachment_id ) {
            return false;
        }
        self::delete_icon_attachment_if_unused( $attachment_id, $term_id );
        delete_term_meta( $term_id, '_htax_icon_id' );
        return true;
    }

    /**
     * Remove the icon of a term about to be deleted. Hooked to pre_delete_term.
     *
     * @since 1.0.0
     * @param int $term_id Term ID.
     */
    public function cleanup_deleted_term_icon( $term_id ) {
        self::remove_icon( (int) $term_id );
    }

    /**
     * AJAX handler: crop an image to the configured icon dimensions and create
     * a new media attachment from the result.
     *
     * Expects POST: id (attachment ID), x/y/w/h (crop rect in original px),
     *               dst_w/dst_h (output dimensions), nonce.
     *
     * @since 1.0.0
     */
    public function ajax_crop_term_icon() {
        check_ajax_referer( 'htax_crop_term_icon', 'nonce' );

        $taxonomy = sanitize_key( wp_unslash( $_POST['taxonomy'] ?? '' ) );
        if ( ! current_user_can( 'manage_term_icons' ) || ! self::uploads_allowed( $taxonomy ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'hypertaxonomy' ) ) );
        }

        $attachment_id = absint( wp_unslash( $_POST['id'] ?? 0 ) );
        $x             = absint( wp_unslash( $_POST['x'] ?? 0 ) );
        $y             = absint( wp_unslash( $_POST['y'] ?? 0 ) );
        $w             = absint( wp_unslash( $_POST['w'] ?? 0 ) );
        $h             = absint( wp_unslash( $_POST['h'] ?? 0 ) );
        $dst_w         = absint( wp_unslash( $_POST['dst_w'] ?? 0 ) );
        $dst_h         = absint( wp_unslash( $_POST['dst_h'] ?? 0 ) );

        if ( ! $attachment_id || ! $w || ! $h || ! $dst_w || ! $dst_h ) {
            wp_send_json_error( array( 'message' => __( 'Invalid crop parameters.', 'hypertaxonomy' ) ) );
        }

        if ( ! wp_attachment_is_image( $attachment_id ) || ! current_user_can( 'edit_post', $attachment_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid attachment.', 'hypertaxonomy' ) ) );
        }

        $cropped = wp_crop_image( $attachment_id, $x, $y, $w, $h, $dst_w, $dst_h );
        if ( is_wp_error( $cropped ) ) {
            htax_log_error( 'Icon crop failed for attachment ' . $attachment_id . ': ' . $cropped->get_error_message() );
            wp_send_json_error( array( 'message' => __( 'Crop failed. Please try again.', 'hypertaxonomy' ) ) );
        }

        $new_id = $this->create_attachment_from_cropped_file( $cropped, $attachment_id );
        if ( is_wp_error( $new_id ) ) {
            htax_log_error( 'Icon crop attachment creation failed: ' . $new_id->get_error_message() );
            wp_send_json_error( array( 'message' => __( 'Crop failed. Please try again.', 'hypertaxonomy' ) ) );
        }

        $thumb_url = wp_get_attachment_image_url( $new_id, 'thumbnail' )
            ?: wp_get_attachment_url( $new_id );

        wp_send_json_success( array(
            'id'            => $new_id,
            'url'           => wp_get_attachment_url( $new_id ),
            'thumbnail_url' => $thumb_url,
        ) );
    }

    /**
     * Register a cropped file as a child media attachment and generate sizes.
     *
     * @since 1.0.0
     *
     * @param string $file_path Absolute path returned by wp_crop_image().
     * @param int    $parent_id Original attachment ID (used as post_parent).
     * @return int|WP_Error New attachment ID or error.
     */
    private function create_attachment_from_cropped_file( $file_path, $parent_id ) {
        $mime = wp_check_filetype( basename( $file_path ), null );
        if ( ! $mime['type'] ) {
            return new WP_Error( 'invalid_mime', __( 'Could not determine the file format of the cropped image.', 'hypertaxonomy' ) );
        }

        $attachment_id = wp_insert_attachment(
            array(
                'post_mime_type' => $mime['type'],
                'post_title'     => preg_replace( '/\.[^.]+$/', '', basename( $file_path ) ),
                'post_content'   => '',
                'post_status'    => 'inherit',
                'post_parent'    => $parent_id,
            ),
            $file_path,
            $parent_id
        );

        if ( is_wp_error( $attachment_id ) ) {
            return $attachment_id;
        }

        wp_update_attachment_metadata(
            $attachment_id,
            wp_generate_attachment_metadata( $attachment_id, $file_path )
        );

        return $attachment_id;
    }

    /**
     * AJAX handler to delete all icons for a taxonomy
     *
     * @since 1.0.0
     */
    public function ajax_delete_all_icons() {
        // Check nonce
        if ( ! check_ajax_referer( 'htax_delete_all_icons', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'hypertaxonomy' ) ) );
            return;
        }

        // Check capabilities
        if ( ! current_user_can( 'manage_hypertaxonomy_settings' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unauthorized access.', 'hypertaxonomy' ) ) );
            return;
        }

        // Get taxonomy
        $taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
        if ( ! htax_is_taxonomy_enabled( $taxonomy ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid taxonomy.', 'hypertaxonomy' ) ) );
            return;
        }

        htax_log_debug( 'Starting bulk icon deletion', array( 'taxonomy' => $taxonomy ) );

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
        ) );

        if ( is_wp_error( $terms ) ) {
            htax_log_error( 'Failed to get terms for icon deletion', array(
                'taxonomy' => $taxonomy,
                'error' => $terms->get_error_message(),
            ) );
            wp_send_json_error( array( 'message' => __( 'Failed to retrieve terms.', 'hypertaxonomy' ) ) );
            return;
        }

        $deleted_count = 0;
        foreach ( $terms as $term ) {
            if ( self::remove_icon( (int) $term->term_id ) ) {
                ++$deleted_count;
            }
        }

        htax_log_debug( 'Completed bulk icon deletion', array(
            'taxonomy' => $taxonomy,
            'icons_removed' => $deleted_count,
        ) );

        wp_send_json_success( array(
            'message' => sprintf(
                /* translators: %d: number of icons deleted */
                _n( 'Successfully deleted %d icon.', 'Successfully deleted %d icons.', $deleted_count, 'hypertaxonomy' ),
                $deleted_count
            ),
            'deleted_count' => $deleted_count,
        ) );
    }

    /**
     * Generate unique icon filename based on term slug
     *
     * Attempts to create a unique filename following this priority:
     * 1. slug.ext (e.g., "php.png")
     * 2. slug-taxonomy.ext (e.g., "php-tag.png")
     * 3. slug-taxonomy-N.ext (e.g., "php-tag-2.png") where N starts at 2
     *
     * @since 1.0.0
     *
     * @param string $slug      Term slug.
     * @param string $taxonomy  Taxonomy name.
     * @param string $extension File extension (e.g., "png", "svg").
     * @return string Unique filename
     */
    public static function generate_unique_icon_filename( $slug, $taxonomy, $extension ) {
        // Sanitize inputs
        $slug      = sanitize_file_name( $slug );
        $extension = strtolower( preg_replace( '/[^A-Za-z0-9]/', '', $extension ) );

        // Get uploads directory
        $upload_dir = wp_upload_dir();
        $base_dir   = $upload_dir['basedir'];

        // Try 1: slug.ext
        $filename = $slug . '.' . $extension;
        if ( ! self::file_exists_in_uploads( $filename, $base_dir ) ) {
            return $filename;
        }

        // Try 2: slug-taxonomy.ext (use taxonomy singular label)
        $tax_obj    = get_taxonomy( $taxonomy );
        $tax_suffix = $tax_obj && isset( $tax_obj->labels->singular_name )
            ? sanitize_file_name( strtolower( $tax_obj->labels->singular_name ) )
            : sanitize_file_name( $taxonomy );

        $filename = $slug . '-' . $tax_suffix . '.' . $extension;
        if ( ! self::file_exists_in_uploads( $filename, $base_dir ) ) {
            return $filename;
        }

        // Try 3: slug-taxonomy-N.ext (starting with 2)
        $counter = 2;
        while ( $counter < 100 ) { // Safety limit
            $filename = $slug . '-' . $tax_suffix . '-' . $counter . '.' . $extension;
            if ( ! self::file_exists_in_uploads( $filename, $base_dir ) ) {
                return $filename;
            }
            ++$counter;
        }

        // Fallback: append timestamp if we somehow hit the limit
        return $slug . '-' . $tax_suffix . '-' . time() . '.' . $extension;
    }

    /**
     * Check if a file exists anywhere in the uploads directory tree
     *
     * Searches recursively through uploads directory for a matching filename.
     *
     * @since 1.0.0
     *
     * @param string $filename Filename to search for.
     * @param string $base_dir Base uploads directory path.
     * @return bool True if file exists, false otherwise
     */
    private static function file_exists_in_uploads( $filename, $base_dir ) {
        global $wpdb;

        // Query postmeta for any attachment with this filename
        // This is more reliable than filesystem checks since WP organizes by date
        $exists = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$wpdb->postmeta}
             WHERE meta_key = '_wp_attached_file'
             AND meta_value LIKE %s",
            '%' . $wpdb->esc_like( $filename )
        ) );

        return ( $exists > 0 );
    }

    /**
     * Remember a term's slug before it's edited, so handle_slug_change() can tell whether
     * it changed. Hooked to edit_terms, which fires before the update.
     *
     * @since 1.0.0
     * @param int $term_id Term ID.
     */
    public function remember_slug_before_edit( $term_id ) {
        $term = get_term( (int) $term_id );
        if ( $term instanceof WP_Term ) {
            $this->slugs_before_edit[ (int) $term_id ] = $term->slug;
        }
    }

    /**
     * Handle slug changes - rename icon attachment if slug changed
     *
     * Called on edited_term hook to detect slug changes and rename icon accordingly.
     *
     * @since 1.0.0
     *
     * @param int    $term_id  Term ID.
     * @param int    $tt_id    Term taxonomy ID.
     * @param string $taxonomy Taxonomy slug.
     */
    public function handle_slug_change( $term_id, $tt_id, $taxonomy ) {
        // Only process if icons enabled for this taxonomy
        if ( ! htax_taxonomy_has_feature( $taxonomy, 'icons' ) ) {
            return;
        }

        // Check if term has an icon
        $icon_id = get_term_meta( $term_id, '_htax_icon_id', true );
        if ( ! $icon_id ) {
            return;
        }

        // Slug before this edit, captured on edit_terms.
        $old_slug = $this->slugs_before_edit[ $term_id ] ?? '';
        unset( $this->slugs_before_edit[ $term_id ] );

        $term = htax_get_valid_term( $term_id );
        if ( ! $term || '' === $old_slug || $old_slug === $term->slug ) {
            return;
        }

        // Slug changed - rename the icon attachment
        $this->rename_icon_attachment( $icon_id, $term_id, $old_slug );
    }

    /**
     * Move (rename) a file in the uploads directory through the WordPress filesystem API.
     *
     * @since 1.0.0
     * @param string $from Current path.
     * @param string $to   New path.
     * @return bool Whether the file was moved.
     */
    private static function move_file( $from, $to ) {
        global $wp_filesystem;
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if ( ! WP_Filesystem() || ! $wp_filesystem ) {
            return false;
        }
        return $wp_filesystem->move( $from, $to );
    }

    /**
     * Rename an existing attachment file to match term slug
     *
     * Updates both the file on disk and all WordPress metadata references.
     *
     * @since 1.0.0
     *
     * @param int    $attachment_id Attachment ID to rename.
     * @param int    $term_id       Term ID (for getting slug and taxonomy).
     * @param string $old_slug      Old term slug (optional, for comparison).
     * @return bool True on success, false on failure or when site content uses the image
     */
    public function rename_icon_attachment( $attachment_id, $term_id, $old_slug = '' ) {
        // Get term details
        $term = htax_get_valid_term( $term_id );
        if ( ! $term ) {
            return false;
        }

        // Renaming the file would break posts that show the image by its URL.
        if ( self::is_attachment_used_by_content( (int) $attachment_id ) ) {
            return false;
        }

        // Get current file path
        $old_file_path = get_attached_file( $attachment_id );
        if ( ! $old_file_path || ! file_exists( $old_file_path ) ) {
            return false;
        }

        // Get file info
        $path_info  = pathinfo( $old_file_path );
        $extension  = isset( $path_info['extension'] ) ? $path_info['extension'] : 'png';
        $upload_dir = wp_upload_dir();

        // Generate new unique filename
        $new_filename = self::generate_unique_icon_filename( $term->slug, $term->taxonomy, $extension );

        // If filename hasn't changed, no need to rename
        $old_filename = basename( $old_file_path );
        if ( $old_filename === $new_filename ) {
            return true; // Already correctly named
        }

        // Build new file path (same directory, new filename)
        $new_file_path = $path_info['dirname'] . '/' . $new_filename;

        // Rename the main file
        if ( ! self::move_file( $old_file_path, $new_file_path ) ) {
            return false;
        }

        // Update attachment metadata
        $metadata = wp_get_attachment_metadata( $attachment_id );

        // Rename all size variations
        if ( isset( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
            foreach ( $metadata['sizes'] as $size_name => $size_data ) {
                if ( ! isset( $size_data['file'] ) ) {
                    continue;
                }

                $old_size_file = $path_info['dirname'] . '/' . $size_data['file'];

                // Generate new size filename (preserves dimension suffix)
                // e.g., "old-24x24.png" → "new-24x24.png"
                $size_path_info = pathinfo( $size_data['file'] );
                $size_basename  = $size_path_info['filename'];

                // Extract dimension suffix if present (e.g., "-24x24")
                if ( preg_match( '/-(\d+x\d+)$/', $size_basename, $matches ) ) {
                    $dimension_suffix  = '-' . $matches[1];
                    $new_size_filename = str_replace( '.' . $extension, '', $new_filename ) . $dimension_suffix . '.' . $extension;
                } else {
                    $new_size_filename = $new_filename;
                }

                $new_size_file = $path_info['dirname'] . '/' . $new_size_filename;

                // Rename size variation file; only update metadata if rename succeeded
                if ( file_exists( $old_size_file ) && ! self::move_file( $old_size_file, $new_size_file ) ) {
                    continue;
                }

                // Update metadata
                $metadata['sizes'][ $size_name ]['file'] = $new_size_filename;
            }
        }

        // Update the metadata's own 'file' key to reflect the new path.
        // This key stores the year/month-relative path (e.g. "2026/05/gap-gift-cards.png")
        // and is used by wp_get_attachment_image_src to resolve intermediate size URLs.
        $upload_basedir = trailingslashit( $upload_dir['basedir'] );
        $relative_new   = str_replace( $upload_basedir, '', $new_file_path );
        if ( $relative_new && $relative_new !== $new_file_path ) {
            $metadata['file'] = $relative_new;
        }

        // Update file metadata in database
        update_attached_file( $attachment_id, $new_file_path );
        wp_update_attachment_metadata( $attachment_id, $metadata );

        // Clear caches
        clean_attachment_cache( $attachment_id );

        return true;
    }

    /**
     * Enqueue admin scripts for icon upload
     *
     * @since 1.0.0
     * @param string $hook Admin page hook suffix.
     */
    public function enqueue_admin_scripts( $hook ) {
        if ( ! in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) ) {
            return;
        }

        $taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : '';
        if ( ! htax_taxonomy_has_feature( $taxonomy, 'icons' ) ) {
            return;
        }

        wp_enqueue_style(
            'htax-term-icons-css',
            HTAX_PLUGIN_URL . 'assets/css/htax-term-icons.css',
            array(),
            HTAX_VERSION
        );
        if ( ! self::uploads_allowed( $taxonomy ) ) {
            return;
        }

        wp_enqueue_media();
        wp_enqueue_script( 'imgareaselect' );
        wp_enqueue_style( 'imgareaselect' );
        wp_enqueue_script(
            'htax-term-icons-js',
            HTAX_PLUGIN_URL . 'assets/js/htax-term-icons.js',
            array( 'jquery', 'imgareaselect', 'media-editor' ),
            HTAX_VERSION,
            true
        );

        $dims       = self::get_icon_dimensions( $taxonomy, 'large' );
        $dims_small = self::get_icon_dimensions( $taxonomy, 'small' );
        wp_localize_script(
            'htax-term-icons-js',
            'HTAX_Icons',
            array(
                'upload_title'       => __( 'Select Icon', 'hypertaxonomy' ),
                'upload_button'      => __( 'Use as icon', 'hypertaxonomy' ),
                /* translators: %s: singular taxonomy name, e.g. "tag" or "category" */
                'remove_confirm'     => sprintf( __( 'Remove this icon? The image will remain in the Media Library, but will no longer be associated with this %s.', 'hypertaxonomy' ), mb_strtolower( get_taxonomy( $taxonomy )->labels->singular_name ?? __( 'term', 'hypertaxonomy' ), 'UTF-8' ) ),
                'crop_title'         => __( 'Crop Icon', 'hypertaxonomy' ),
                'crop_button'        => __( 'Crop & use', 'hypertaxonomy' ),
                'crop_cancel'        => __( 'Cancel', 'hypertaxonomy' ),
                'crop_saving'        => __( 'Saving…', 'hypertaxonomy' ),
                'crop_error'         => __( 'Crop failed. Please try again.', 'hypertaxonomy' ),
                /* translators: 1: required width px, 2: required height px */
                'too_small'          => sprintf(
                    /* translators: %1$d: width in pixels, %2$d: height in pixels */
                    __( 'Image is too small. Required minimum: %1$d×%2$d px. Please upload a larger image.', 'hypertaxonomy' ),
                    $dims['width'],
                    $dims['height']
                ),
                /* translators: 1: SVG natural width, 2: SVG natural height, 3: configured icon width, 4: configured icon height */
                'svg_ratio_warning'  => __( 'This SVG\'s natural size is %1$d×%2$d px, but the icon slot is %3$d×%4$d px — the proportions differ. It may appear stretched or letterboxed. Use it anyway?', 'hypertaxonomy' ),
                /* translators: 1: required width px, 2: required height px */
                'crop_instructions'  => sprintf(
                    /* translators: %1$d: width in pixels, %2$d: height in pixels */
                    __( 'Drag the selection to choose which %1$d×%2$d px region to use. The selection size is fixed — only its position can be moved.', 'hypertaxonomy' ),
                    $dims['width'],
                    $dims['height']
                ),
                'target_w'           => $dims['width'],
                'target_h'           => $dims['height'],
                'preview_w'          => $dims_small['width'],
                'preview_h'          => $dims_small['height'],
                'taxonomy'           => $taxonomy,
                'upload_label'       => __( 'Upload Icon', 'hypertaxonomy' ),
                'replace_label'      => __( 'Replace Icon', 'hypertaxonomy' ),
                'nonce'              => wp_create_nonce( 'htax_crop_term_icon' ),
                'ajax_url'           => admin_url( 'admin-ajax.php' ),
            )
        );
    }
}

// Initialize the module
HyperTaxonomy_Term_Icons::get_instance();

/**
 * Serve the media modal's month list from a cache.
 *
 * wp_enqueue_media() otherwise runs a DISTINCT/ORDER BY query over every attachment each
 * time a screen loads the media picker (term and group screens, for icons). The list is
 * kept in a site-wide transient, cleared when an attachment is added or deleted.
 *
 * @since 1.0.0
 * @param array|null $months Months, or null to let WordPress query them.
 * @return array|null
 */
function htax_cached_media_library_months( $months ) {
    if ( null !== $months ) {
        return $months;
    }
    $cached = htax_get_transient( 'htax_media_months' );
    if ( is_array( $cached ) ) {
        return $cached;
    }
    global $wpdb;
    $months = $wpdb->get_results( $wpdb->prepare(
        "SELECT DISTINCT YEAR( post_date ) AS year, MONTH( post_date ) AS month
         FROM {$wpdb->posts}
         WHERE post_type = %s
         ORDER BY post_date DESC",
        'attachment'
    ) );
    htax_set_transient( 'htax_media_months', $months, DAY_IN_SECONDS );
    return $months;
}
add_filter( 'media_library_months_with_files', 'htax_cached_media_library_months' );

/**
 * Clear the cached media month list when an attachment is added or deleted.
 *
 * @since 1.0.0
 */
function htax_clear_media_library_months() {
    htax_delete_transient( 'htax_media_months' );
}
add_action( 'add_attachment', 'htax_clear_media_library_months' );
add_action( 'delete_attachment', 'htax_clear_media_library_months' );

