/* HyperTaxonomy — Settings, Tag Groups sync
 *
 * Data from PHP (includes/admin/tag-groups-sync-ui.php): window.htaxTagGroupsSync.
 */
jQuery(document).ready(function($) {
    var nonce = htaxTagGroupsSync.nonce;

    // Continuous sync is only meaningful under Locked, and removal handling only applies to it.
    function syncRemovalOptions() {
        var show = 'locked' === $('input[name="htax_tag_groups_integration_mode"]:checked').val()
            && $('#htax-live-sync').is(':checked');
        $('#htax-removal-options').toggle(show);
    }

    $('input[name="htax_tag_groups_integration_mode"]').on('change', function() {
        var locked = 'locked' === $(this).val();
        $('#htax-live-sync').prop('disabled', !locked);
        if (!locked) {
            $('#htax-live-sync').prop('checked', false);
        }
        syncRemovalOptions();
    });

    $('#htax-live-sync').on('change', syncRemovalOptions);

    $('#htax-save-sync-settings').on('click', function() {
        var $btn    = $(this);
        var $status = $('#htax-sync-settings-status');

        $btn.prop('disabled', true);
        $status.text(htaxTagGroupsSync.saving);

        $.post(ajaxurl, {
            action:           'htax_save_tag_groups_sync_settings',
            nonce:            nonce,
            integration_mode: $('input[name="htax_tag_groups_integration_mode"]:checked').val(),
            live_sync:        $('#htax-live-sync').is(':checked') ? '1' : '0',
            sync_mode:        $('input[name="htax_tag_groups_sync_mode"]:checked').val()
        })
        .done(function(r) {
            $btn.prop('disabled', false);
            if (!r.success) {
                $status.text(r.data || htaxTagGroupsSync.failedToSave);
                return;
            }
            $(document).trigger('htax:sync-settings-saved');

            if (r.data && r.data.needs_resync) {
                $status.text(htaxTagGroupsSync.savedRedirectingToRunThe);
                window.location.href = '?page=hypertaxonomy&tab=export-import&export_import_subtab=migrate&resync=1';
                return;
            }
            $status.text(htaxTagGroupsSync.saved);
        })
        .fail(function(xhr) {
            $btn.prop('disabled', false);
            $status.text(xhr.statusText);
        });
    });
});
