<?php
/**
 * HyperTaxonomy Import UI Section
 *
 * Renders the Import subtab within the Export / Import settings tab.
 *
 * @package HyperTaxonomy
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>

<h3><?php esc_html_e( 'Import HyperTaxonomy Data', 'hypertaxonomy' ); ?></h3>

<p class="description" style="margin: 0 0 15px 0;">
    <?php esc_html_e( 'Import term groups, relationships, and metadata from a HyperTaxonomy export JSON file.', 'hypertaxonomy' ); ?>
</p>

<div style="margin-bottom: 15px;">
    <label style="display: block; margin-bottom: 10px; font-weight: 600;">
        <?php esc_html_e( 'Select Export File:', 'hypertaxonomy' ); ?>
    </label>
    <input type="file"
           id="htax-import-file"
           accept=".json,application/json"
           style="margin-bottom: 10px;" />
</div>

<div style="margin-bottom: 15px;">
    <label>
        <input type="checkbox"
               id="htax-import-update-existing"
               name="htax_import_update_existing"
               value="1"
               checked />
        <?php esc_html_e( 'Update existing terms (recommended)', 'hypertaxonomy' ); ?>
    </label>
    <p class="description" style="margin: 5px 0 0 25px;">
        <?php esc_html_e( 'If unchecked, existing terms will be skipped and only new terms will be created.', 'hypertaxonomy' ); ?>
    </p>
</div>

<div style="margin-bottom: 15px;">
    <label>
        <input type="checkbox"
               id="htax-import-term-posts"
               name="htax_import_term_posts"
               value="1" />
        <?php esc_html_e( 'Import term-to-post assignments (if included in export file)', 'hypertaxonomy' ); ?>
    </label>
</div>

<button type="button" id="htax-preview-import" class="button">
    <?php esc_html_e( 'Preview Import', 'hypertaxonomy' ); ?>
</button>
<button type="button" id="htax-import-button" class="button button-primary" style="display: none;">
    <?php esc_html_e( 'Start Import', 'hypertaxonomy' ); ?>
</button>

<div id="htax-import-preview" style="margin-top: 15px;"></div>

<?php
htax_enqueue_page_script( 'import', 'htaxImport', array(
    'pleaseSelectAFileTo' => esc_html__( 'Please select a file to import', 'hypertaxonomy' ),
    'loading' => esc_html__( 'Loading...', 'hypertaxonomy' ),
    'readingImportFile' => esc_html__( 'Reading import file...', 'hypertaxonomy' ),
    'nonce' => wp_create_nonce( 'htax_import' ),
    'importPreview' => esc_html__( 'Import Preview', 'hypertaxonomy' ),
    'exportedFrom' => esc_html__( 'Exported from:', 'hypertaxonomy' ),
    'exportedAt' => esc_html__( 'Exported at:', 'hypertaxonomy' ),
    'totalTerms' => esc_html__( 'Total Terms:', 'hypertaxonomy' ),
    'totalRelationships' => esc_html__( 'Total Relationships:', 'hypertaxonomy' ),
    'termsByTaxonomy' => esc_html__( 'Terms by Taxonomy:', 'hypertaxonomy' ),
    'invalidImportFile' => __( 'Invalid import file', 'hypertaxonomy' ),
    'previewImport' => esc_html__( 'Preview Import', 'hypertaxonomy' ),
    'errorCommunicatingWithServer' => esc_html__( 'Error communicating with server', 'hypertaxonomy' ),
    'invalidJsonFile' => esc_html__( 'Invalid JSON file', 'hypertaxonomy' ),
    'areYouSureYouWant' => esc_html__( 'Are you sure you want to import this data? This will create/update terms and relationships.', 'hypertaxonomy' ),
    'importing' => esc_html__( 'Importing...', 'hypertaxonomy' ),
    'importInProgress' => esc_html__( 'Import in progress...', 'hypertaxonomy' ),
    'importAnotherFile' => esc_html__( 'Import Another File', 'hypertaxonomy' ),
    'importFailed' => __( 'Import failed', 'hypertaxonomy' ),
    'startImport' => esc_html__( 'Start Import', 'hypertaxonomy' ),
) );
?>
