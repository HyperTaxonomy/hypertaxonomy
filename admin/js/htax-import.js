/* HyperTaxonomy — Settings, Export / Import tab: import
 *
 * Data from PHP (includes/admin/import-ui.php): window.htaxImport.
 */
jQuery(document).ready(function($) {
    // Preview import
    $('#htax-preview-import').on('click', function() {
        var $button = $(this);
        var $preview = $('#htax-import-preview');
        var $importButton = $('#htax-import-button');
        var fileInput = document.getElementById('htax-import-file');

        if (!fileInput.files || !fileInput.files[0]) {
            $preview.html('<div style="background: #f8d7da; border-left: 4px solid #d63638; padding: 12px;"><p style="margin: 0;">' + htaxImport.pleaseSelectAFileTo + '</p></div>');
            return;
        }

        $button.prop('disabled', true).text(htaxImport.loading);
        $preview.html('<p>' + htaxImport.readingImportFile + '</p>');

        var reader = new FileReader();
        reader.onload = function(e) {
            try {
                var importData = JSON.parse(e.target.result);

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'htax_preview_import',
                        nonce: htaxImport.nonce,
                        import_data: JSON.stringify(importData)
                    },
                    success: function(response) {
                        if (response.success && response.data.preview) {
                            var preview = response.data.preview;
                            // Values from the import file are inserted as text.
                            var esc = function(v) { return $('<div>').text(String(v)).html(); };

                            var html = '<div style="background: #e7f7e7; border-left: 4px solid #46b450; padding: 12px; margin-bottom: 15px;">';
                            html += '<p style="margin: 0 0 8px 0;"><strong>' + htaxImport.importPreview + '</strong></p>';
                            html += '<table style="width: 100%; border-collapse: collapse;">';
                            html += '<tr><td style="padding: 2px 10px 2px 0;"><strong>' + htaxImport.exportedFrom + '</strong></td><td>' + esc(preview.exported_from) + '</td></tr>';
                            html += '<tr><td style="padding: 2px 10px 2px 0;"><strong>' + htaxImport.exportedAt + '</strong></td><td>' + esc(preview.exported_at) + '</td></tr>';
                            html += '<tr><td style="padding: 2px 10px 2px 0;"><strong>' + htaxImport.totalTerms + '</strong></td><td>' + esc(preview.total_terms) + '</td></tr>';
                            html += '<tr><td style="padding: 2px 10px 2px 0;"><strong>' + htaxImport.totalRelationships + '</strong></td><td>' + esc(preview.total_relationships) + '</td></tr>';
                            html += '</table></div>';

                            if (Object.keys(preview.taxonomies).length > 0) {
                                html += '<p style="margin-bottom: 8px;"><strong>' + htaxImport.termsByTaxonomy + '</strong></p>';
                                html += '<ul style="list-style: disc; margin: 0 0 15px 25px;">';
                                $.each(preview.taxonomies, function(tax, counts) {
                                    html += '<li>' + esc(tax) + ': ' + esc(counts.new) + ' new, ' + esc(counts.existing) + ' existing</li>';
                                });
                                html += '</ul>';
                            }

                            $preview.html(html);
                            $importButton.show();
                        } else {
                            $preview.html('<div style="background: #f8d7da; border-left: 4px solid #d63638; padding: 12px;"><p style="margin: 0;"></p></div>').find('p').text(response.data.error || htaxImport.invalidImportFile);
                            $importButton.hide();
                        }

                        $button.prop('disabled', false).text(htaxImport.previewImport);
                    },
                    error: function() {
                        $preview.html('<div style="background: #f8d7da; border-left: 4px solid #d63638; padding: 12px;"><p style="margin: 0;">' + htaxImport.errorCommunicatingWithServer + '</p></div>');
                        $button.prop('disabled', false).text(htaxImport.previewImport);
                        $importButton.hide();
                    }
                });

            } catch (err) {
                $preview.html('<div style="background: #f8d7da; border-left: 4px solid #d63638; padding: 12px;"><p style="margin: 0;">' + htaxImport.invalidJsonFile + '</p></div>');
                $button.prop('disabled', false).text(htaxImport.previewImport);
                $importButton.hide();
            }
        };

        reader.readAsText(fileInput.files[0]);
    });

    // Start import
    $('#htax-import-button').on('click', function() {
        var $button = $(this);
        var $preview = $('#htax-import-preview');
        var fileInput = document.getElementById('htax-import-file');

        if (!fileInput.files || !fileInput.files[0]) {
            return;
        }

        if (!confirm(htaxImport.areYouSureYouWant)) {
            return;
        }

        $button.prop('disabled', true).text(htaxImport.importing);
        $('#htax-preview-import').prop('disabled', true);
        $preview.html('<p>' + htaxImport.importInProgress + '</p>');

        var reader = new FileReader();
        reader.onload = function(e) {
            try {
                var importData = JSON.parse(e.target.result);

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'htax_import',
                        nonce: htaxImport.nonce,
                        import_data: JSON.stringify(importData),
                        update_existing: $('#htax-import-update-existing').is(':checked') ? '1' : '0',
                        import_term_posts: $('#htax-import-term-posts').is(':checked') ? '1' : '0'
                    },
                    success: function(response) {
                        if (response.success && response.data.html) {
                            $preview.html(response.data.html);
                            $button.hide();
                            $('#htax-preview-import').prop('disabled', false).text(htaxImport.importAnotherFile);
                        } else {
                            $preview.html('<div style="background: #f8d7da; border-left: 4px solid #d63638; padding: 12px;"><p style="margin: 0;"></p></div>').find('p').text(response.data.error || htaxImport.importFailed);
                            $button.prop('disabled', false).text(htaxImport.startImport);
                            $('#htax-preview-import').prop('disabled', false);
                        }
                    },
                    error: function() {
                        $preview.html('<div style="background: #f8d7da; border-left: 4px solid #d63638; padding: 12px;"><p style="margin: 0;">' + htaxImport.errorCommunicatingWithServer + '</p></div>');
                        $button.prop('disabled', false).text(htaxImport.startImport);
                        $('#htax-preview-import').prop('disabled', false);
                    }
                });

            } catch (err) {
                $preview.html('<div style="background: #f8d7da; border-left: 4px solid #d63638; padding: 12px;"><p style="margin: 0;">' + htaxImport.invalidJsonFile + '</p></div>');
                $button.prop('disabled', false).text(htaxImport.startImport);
                $('#htax-preview-import').prop('disabled', false);
            }
        };

        reader.readAsText(fileInput.files[0]);
    });
});
