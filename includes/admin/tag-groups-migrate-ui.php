<?php
/**
 * Tag Groups Migrate UI Section
 *
 * Renders the Migrate subtab within the Export / Import settings tab: the
 * one-time or repeated import of Tag Groups data. Sync behavior (integration
 * mode, removal handling) is configured on the Sync subtab.
 *
 * @package HyperTaxonomy
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

global $wpdb;

// Tag Groups stores groups in WordPress options: term_groups, term_group_labels
// Term assignments are stored in termmeta with key '_cm_term_group_array'
$tag_groups_ids = array_filter( get_option( 'term_groups', array() ), function ( $id ) {
    return $id > 0;
} );

$tag_groups_count = count( $tag_groups_ids );

$terms_count = $wpdb->get_var(
    "SELECT COUNT(DISTINCT term_id)
    FROM {$wpdb->termmeta}
    WHERE meta_key = '_cm_term_group_array'"
);

$last_import = get_option( 'htax_tag_groups_last_import' );
$sync_mode   = get_option( 'htax_tag_groups_sync_mode', 'keep' );
$sync_mode   = in_array( $sync_mode, array( 'mirror', 'keep' ), true ) ? $sync_mode : 'keep';

// Pre-selects the removal handling the continuous sync uses when it is on, otherwise the default.
$run_mode_default = htax_tag_groups_live_sync_enabled() ? $sync_mode : 'keep';

$integration_mode = htax_tag_groups_integration_mode();
$mapped_count     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key = '_htax_tag_groups_source_id'" );

// Set by the Sync subtab after enabling continuous sync, which needs one full resync first.
$auto_resync = isset( $_GET['resync'] ) && $tag_groups_count > 0;
?>
<h3><?php esc_html_e( 'Migrate from Tag Groups', 'hypertaxonomy' ); ?></h3>

<p class="description" style="margin: 0 0 15px 0; font-style: italic;">
    <?php esc_html_e( 'Tag Groups was rebranded "PublishPress Tag Groups" in October 2026; both names refer to the same plugin and database format, so this tool works with data from either.', 'hypertaxonomy' ); ?>
</p>

<p class="description" style="margin: 0 0 15px 0;">
    <?php esc_html_e( 'Migrates term group data from Tag Groups plugin database tables to HyperTaxonomy. Tag Groups does not need to be active or installed - only the database data needs to be present (can be migrated via database backup tools).', 'hypertaxonomy' ); ?>
</p>

<p class="description" style="margin: 0 0 15px 0; font-style: italic;">
    <?php esc_html_e( 'Note: Although Tag Groups provides an export feature, it does not contain enough information for a complete migration. This tool reads directly from the WordPress database tables where Tag Groups stores its data.', 'hypertaxonomy' ); ?>
</p>

<details style="margin-bottom: 15px;">
    <summary style="cursor: pointer; color: #2271b1; text-decoration: underline;">
        <?php esc_html_e( 'Database Tables Used', 'hypertaxonomy' ); ?>
    </summary>
    <ul style="list-style: disc; margin: 8px 0 0 25px; font-family: monospace; font-size: 13px;">
        <li><code>wp_options</code> - <code>term_groups</code> (group IDs)</li>
        <li><code>wp_options</code> - <code>term_group_labels</code> (group names)</li>
        <li><code>wp_termmeta</code> - <code>_cm_term_group_array</code> (term assignments)</li>
    </ul>
</details>

<?php if ( $tag_groups_count > 0 ) : ?>
    <div style="background: #e7f7e7; border-left: 4px solid #46b450; padding: 12px; margin-bottom: 15px;">
        <p style="margin: 0 0 8px 0;">
            <strong><?php esc_html_e( 'Tag Groups Data Found!', 'hypertaxonomy' ); ?></strong>
        </p>
        <p style="margin: 0;">
            <?php
            printf(
                /* translators: 1: number of groups, 2: number of terms */
                esc_html__( 'Found %1$d Tag Groups containing %2$d terms in the database.', 'hypertaxonomy' ),
                (int) $tag_groups_count,
                (int) $terms_count
            );
            ?>
            <?php
            if ( is_array( $last_import ) ) :
                $group_diff = (int) $tag_groups_count - (int) $last_import['groups'];
                $term_diff  = (int) $terms_count - (int) $last_import['terms'];
                if ( $group_diff > 0 || $term_diff > 0 ) :
                    ?>
                    <br />
                    <?php
                    printf(
                        /* translators: 1: count of new groups, e.g. "3 new groups", 2: count of new term assignments, e.g. "12 new term assignments" */
                        esc_html__( '%1$s and %2$s since your last migration.', 'hypertaxonomy' ),
                        /* translators: %d: number of groups */
                        esc_html( sprintf( _n( '%d new group', '%d new groups', max( 0, $group_diff ), 'hypertaxonomy' ), max( 0, $group_diff ) ) ),
                        /* translators: %d: number of term assignments */
                        esc_html( sprintf( _n( '%d new term assignment', '%d new term assignments', max( 0, $term_diff ), 'hypertaxonomy' ), max( 0, $term_diff ) ) )
                    );
                    ?>
                <?php endif; ?>
            <?php endif; ?>
        </p>
    </div>

    <p style="margin-bottom: 8px;"><strong><?php esc_html_e( 'What will be migrated:', 'hypertaxonomy' ); ?></strong></p>
    <ul style="list-style: disc; margin: 8px 0 15px 25px;">
        <li><?php esc_html_e( 'All Tag Groups will be converted to HyperTaxonomy Term Groups', 'hypertaxonomy' ); ?></li>
        <li><?php esc_html_e( 'Group names will be preserved (or auto-generated if necessary), and renames on the Tag Groups side are detected and propagated on subsequent re-run', 'hypertaxonomy' ); ?></li>
        <li><?php esc_html_e( 'Tag Groups Pro parent group hierarchy is applied to the corresponding Term Groups, where present, once when each group is migrated initially', 'hypertaxonomy' ); ?></li>
        <li><?php esc_html_e( 'All term-to-group assignments will be preserved', 'hypertaxonomy' ); ?></li>
        <li><?php esc_html_e( 'Existing groups with the same name will not be duplicated', 'hypertaxonomy' ); ?></li>
    </ul>

    <p class="description" style="margin-bottom: 15px;">
        <?php esc_html_e( 'This process does not modify any Tag Groups data. You can run it multiple times safely — if Tag Groups is still active, re-run this migration before deactivating it to pick up any changes made since your last run, or turn on the option to sync continuously.', 'hypertaxonomy' ); ?>
    </p>

    <?php if ( 'independent' === $integration_mode && $mapped_count > 0 ) : ?>
        <p style="background: #fcf9e8; border-left: 4px solid #dba617; padding: 8px 12px; margin: 0 0 15px 0;">
            <?php esc_html_e( 'Groups from Tag Groups are not locked. Running the migration again can overwrite any edits made to them in HyperTaxonomy. Switch to Locked on the Sync subtab if you will keep re-running the migration.', 'hypertaxonomy' ); ?>
        </p>
    <?php endif; ?>

    <button type="button" id="htax-open-import-modal" class="button button-primary" style="margin-top: 5px;">
        <?php esc_html_e( 'Migrate Tag Groups Now', 'hypertaxonomy' ); ?>
    </button>

<?php else : ?>
    <div style="background: #fff3cd; border-left: 4px solid #ffb900; padding: 12px;">
        <p style="margin: 0 0 8px 0;">
            <strong><?php esc_html_e( 'No Tag Groups Data Found', 'hypertaxonomy' ); ?></strong>
        </p>
        <p style="margin: 0;">
            <?php esc_html_e( 'No Tag Groups groups were found in the database: the term_groups option, where Tag Groups keeps its groups, is empty or missing.', 'hypertaxonomy' ); ?>
        </p>
    </div>
<?php endif; ?>

<!-- Import Modal -->
<div id="htax-import-modal" style="display: none;">
    <div id="htax-import-modal-backdrop" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.7); z-index: 100000;"></div>
    <div id="htax-import-modal-content" style="position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); background: #fff; padding: 20px; border-radius: 4px; box-shadow: 0 3px 15px rgba(0,0,0,0.3); z-index: 100001; max-width: 800px; width: 90%; max-height: 80vh; overflow-y: auto;">
        <h2 style="margin-top: 0;"><?php esc_html_e( 'Migrate Tag Groups', 'hypertaxonomy' ); ?></h2>
        <div id="htax-run-mode" style="margin-bottom: 15px;">
            <p style="margin-bottom: 8px;"><strong><?php esc_html_e( 'How removed assignments are handled on this run:', 'hypertaxonomy' ); ?></strong></p>
            <label style="display:block; margin-bottom: 4px;">
                <input type="radio" name="htax_run_mode" value="keep" <?php checked( $run_mode_default, 'keep' ); ?> />
                <?php esc_html_e( 'Keep (recommended, default) — never remove a Term Groups assignment, even if it no longer exists in Tag Groups', 'hypertaxonomy' ); ?>
            </label>
            <label style="display:block;">
                <input type="radio" name="htax_run_mode" value="mirror" <?php checked( $run_mode_default, 'mirror' ); ?> />
                <?php esc_html_e( 'Mirror — make Term Groups match Tag Groups\' current state exactly, including removals', 'hypertaxonomy' ); ?>
            </label>
        </div>
        <div id="htax-import-progress">
            <p><?php esc_html_e( 'Click "Start Migration" to begin migrating Tag Groups data...', 'hypertaxonomy' ); ?></p>
        </div>
        <div style="margin-top: 20px; padding-top: 20px; border-top: 1px solid #ddd;">
            <button type="button" id="htax-start-import" class="button button-primary"><?php esc_html_e( 'Start Migration', 'hypertaxonomy' ); ?></button>
            <button type="button" id="htax-close-modal" class="button" style="margin-left: 10px;"><?php esc_html_e( 'Close', 'hypertaxonomy' ); ?></button>
        </div>
    </div>
</div>

<?php
htax_enqueue_page_script( 'tag-groups-migrate', 'htaxTagGroupsMigrate', array(
    'nonce' => wp_create_nonce( 'htax_import_tag_groups' ),
    'autoResync' => $auto_resync,
    'error' => esc_html__( 'Error:', 'hypertaxonomy' ),
    'retry' => esc_html__( 'Retry', 'hypertaxonomy' ),
    'batchFailed' => esc_html__( 'Batch failed.', 'hypertaxonomy' ),
    'termsProgress' => /* translators: %1$d: number of terms processed, %2$d: total number of terms */ __( '%1$d / %2$d terms', 'hypertaxonomy' ),
    'complete' => esc_html__( 'Complete', 'hypertaxonomy' ),
    'dTermsCouldNotBe' => /* translators: %d: number of terms */ __( '%d terms could not be updated.', 'hypertaxonomy' ),
    'groupsThatCouldNotBe' => __( 'Groups that could not be created:', 'hypertaxonomy' ),
    'migrationComplete' => esc_html__( 'Migration Complete!', 'hypertaxonomy' ),
    'assignedSkipped' => /* translators: %1$d: number of group assignments added, %2$d: number skipped */ __( '%1$d assigned, %2$d skipped.', 'hypertaxonomy' ),
    'value2' => esc_url( admin_url( 'edit-tags.php?taxonomy=' . HTAX_GROUP_TAXONOMY ) ),
    'viewTermGroups' => esc_html__( 'View Term Groups', 'hypertaxonomy' ),
    'done' => esc_html__( 'Done', 'hypertaxonomy' ),
    'migrating' => esc_html__( 'Migrating...', 'hypertaxonomy' ),
    'creatingGroups' => esc_html__( 'Creating groups...', 'hypertaxonomy' ),
    'initFailed' => esc_html__( 'Init failed.', 'hypertaxonomy' ),
    'created1DGroups2' => /* translators: %1$d: groups created, %2$d: groups that already existed, %3$d: groups renamed, %4$d: groups whose hierarchy was set */ __( 'Created %1$d groups, %2$d already existed, %3$d renamed. Hierarchy applied to %4$d.', 'hypertaxonomy' ),
    'groupMappingsClearedDeletedIn' => /* translators: %1$d: number of group mappings cleared */ __( 'Group mappings cleared (deleted in Tag Groups): %1$d.', 'hypertaxonomy' ),
    'matchedExistingGroupsByName' => /* translators: %s: comma-separated list of group names */ __( 'Matched existing groups by name, now managed by Tag Groups: %s.', 'hypertaxonomy' ),
    'renamedToTellApartGroups' => /* translators: %s: comma-separated list of group names */ __( 'Renamed to tell apart groups that share a label: %s.', 'hypertaxonomy' ),
    'assigningTerms' => esc_html__( 'Assigning terms...', 'hypertaxonomy' ),
) );
?>
