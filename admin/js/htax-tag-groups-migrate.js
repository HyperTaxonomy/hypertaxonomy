/* HyperTaxonomy — Settings, Tag Groups migration
 *
 * Data from PHP (includes/admin/tag-groups-migrate-ui.php): window.htaxTagGroupsMigrate.
 */
jQuery(document).ready(function($) {
    var nonce      = htaxTagGroupsMigrate.nonce;
    var BATCH_SIZE = 50;

    $('#htax-open-import-modal').on('click', function() {
        $('#htax-import-modal').show();
    });

    $('#htax-close-modal, #htax-import-modal-backdrop').on('click', function() {
        $('#htax-import-modal').hide();
    });

    function showError(msg) {
        $('#htax-import-progress').html(
            '<div style="background:#f8d7da;border-left:4px solid #d63638;padding:12px">' +
            '<p style="margin:0"><strong>' + htaxTagGroupsMigrate.error + '</strong> ' +
            $('<div>').text(msg).html() + '</p></div>'
        );
        $('#htax-start-import').prop('disabled', false).text(htaxTagGroupsMigrate.retry);
    }

    function setProgress(pct, label) {
        $('#htax-progress-bar').css('width', pct + '%').attr('aria-valuenow', pct);
        $('#htax-progress-label').text(label);
    }

    function runBatch(groupMapping, offset, totalTerms, totals, mode) {
        $.post(ajaxurl, {
            action:        'htax_import_tag_groups_batch',
            nonce:         nonce,
            group_mapping: JSON.stringify(groupMapping),
            offset:        offset,
            batch_size:    BATCH_SIZE,
            mode:          mode
        })
        .done(function(r) {
            if (!r.success) { showError(r.data || htaxTagGroupsMigrate.batchFailed); return; }
            var d = r.data;
            totals.assigned += d.assigned;
            totals.skipped  += d.skipped;
            totals.errors   += d.errors;

            var processed = Math.min(d.next_offset, totalTerms);
            var pct       = totalTerms > 0 ? Math.round(processed / totalTerms * 100) : 100;
            setProgress(pct, htaxTagGroupsMigrate.termsProgress.replace('%1$d', processed).replace('%2$d', totalTerms));

            if (d.row_count === BATCH_SIZE && d.next_offset < totalTerms) {
                runBatch(groupMapping, d.next_offset, totalTerms, totals, mode);
            } else {
                finish(totals);
            }
        })
        .fail(function(xhr) { showError(xhr.statusText); });
    }

    function finish(totals) {
        $.post(ajaxurl, { action: 'htax_import_tag_groups_finish', nonce: nonce })
        .always(function() {
            setProgress(100, htaxTagGroupsMigrate.complete);
            var problems = '';
            if (totals.errors > 0) {
                problems += '<p style="margin:0 0 6px 0">' + htaxTagGroupsMigrate.dTermsCouldNotBe.replace('%d', totals.errors) + '</p>';
            }
            if (totals.groupErrors && totals.groupErrors.length) {
                problems += '<p style="margin:0 0 4px 0">' + htaxTagGroupsMigrate.groupsThatCouldNotBe + '</p><ul style="margin:0 0 0 18px">' +
                    totals.groupErrors.map(function(e) { return '<li>' + $('<div>').text(e).html() + '</li>'; }).join('') + '</ul>';
            }
            if (problems) {
                problems = '<div style="background:#fcf9e8;border-left:4px solid #dba617;padding:12px;margin-top:12px">' + problems + '</div>';
            }
            $('#htax-import-progress').append(
                '<div style="background:#d1f0d1;border-left:4px solid #46b450;padding:12px;margin-top:16px">' +
                '<p style="margin:0 0 6px 0"><strong>' + htaxTagGroupsMigrate.migrationComplete + '</strong></p>' +
                '<p style="margin:0">' + htaxTagGroupsMigrate.assignedSkipped.replace('%1$d', totals.assigned).replace('%2$d', totals.skipped) + '</p>' +
                '</div>' +
                problems +
                '<p style="margin-top:12px"><a href="' + htaxTagGroupsMigrate.nonce2 + '" class="button button-primary">' +
                htaxTagGroupsMigrate.viewTermGroups + '</a></p>'
            );
            $('#htax-start-import').hide();
            $('#htax-close-modal').text(htaxTagGroupsMigrate.done);
        });
    }

    $('#htax-start-import').on('click', function() {
        $(this).prop('disabled', true).text(htaxTagGroupsMigrate.migrating);
        $('#htax-import-progress').html(
            '<p style="margin:0 0 8px 0"><strong>' + htaxTagGroupsMigrate.creatingGroups + '</strong></p>' +
            '<div style="background:#e0e0e0;border-radius:4px;height:20px;overflow:hidden">' +
            '<div id="htax-progress-bar" style="background:#2271b1;height:100%;width:0%;transition:width .3s" aria-valuenow="0"></div>' +
            '</div>' +
            '<p id="htax-progress-label" style="margin:6px 0 0 0;font-size:12px;color:#666">0%</p>'
        );

        $('#htax-run-mode').hide();
        var runMode = $('input[name="htax_run_mode"]:checked').val() || 'keep';

        $.post(ajaxurl, { action: 'htax_import_tag_groups_init', nonce: nonce, mode: runMode })
        .done(function(r) {
            if (!r.success) { showError(r.data || htaxTagGroupsMigrate.initFailed); return; }
            var d = r.data;
            setProgress(0, htaxTagGroupsMigrate.termsProgress.replace('%1$d', 0).replace('%2$d', d.total_terms));

            var summary = htaxTagGroupsMigrate.created1DGroups2
                .replace('%1$d', d.groups_created)
                .replace('%2$d', d.groups_existing)
                .replace('%3$d', d.groups_renamed)
                .replace('%4$d', d.parents_applied);
            if (d.groups_orphaned && d.groups_orphaned.length) {
                summary += ' ' + htaxTagGroupsMigrate.groupMappingsClearedDeletedIn.replace('%1$d', d.groups_orphaned.length);
            }
            if (d.groups_adopted && d.groups_adopted.length) {
                summary += ' ' + htaxTagGroupsMigrate.matchedExistingGroupsByName.replace('%s', d.groups_adopted.join(', '));
            }
            if (d.groups_disambiguated && d.groups_disambiguated.length) {
                summary += ' ' + htaxTagGroupsMigrate.renamedToTellApartGroups.replace('%s', d.groups_disambiguated.join(', '));
            }
            $('#htax-import-progress p:first').text(summary + ' ' + htaxTagGroupsMigrate.assigningTerms);

            if (d.total_terms === 0) {
                finish({ assigned: 0, skipped: 0, errors: 0, groupErrors: d.errors });
            } else {
                runBatch(d.group_mapping, 0, d.total_terms, { assigned: 0, skipped: 0, errors: 0, groupErrors: d.errors }, runMode);
            }
        })
        .fail(function(xhr) { showError(xhr.statusText); });
    });

    // Opened with ?resync: start the migration at once.
    if (htaxTagGroupsMigrate.autoResync) {
        $('#htax-open-import-modal').trigger('click');
        $('#htax-start-import').trigger('click');
    }
});
