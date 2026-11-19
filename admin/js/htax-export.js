/* HyperTaxonomy — Settings, Export / Import tab: export
 *
 * Data from PHP (includes/admin/export-ui.php): window.htaxExport.
 */
jQuery(document).ready(function($) {
    $('#htax-export-button').on('click', function() {
        var $button = $(this);
        var $message = $('#htax-export-message');

        // Get selected taxonomies
        var taxonomies = [];
        $('.htax-export-taxonomy:checked').each(function() {
            taxonomies.push($(this).val());
        });

        if (taxonomies.length === 0) {
            $message.html('<span style="color: #d63638;">' + htaxExport.pleaseSelectAtLeastOne + '</span>');
            return;
        }

        var includeTermPosts = $('#htax-export-term-posts').is(':checked');

        $button.prop('disabled', true).text(htaxExport.generating);
        $message.html('<span style="color: #666;">' + htaxExport.generatingExportFile + '</span>');

        // Create form and submit to trigger download
        var $form = $('<form>', {
            method: 'POST',
            action: ajaxurl
        });

        $form.append($('<input>', {
            type: 'hidden',
            name: 'action',
            value: 'htax_export'
        }));

        $form.append($('<input>', {
            type: 'hidden',
            name: 'nonce',
            value: htaxExport.nonce
        }));

        $form.append($('<input>', {
            type: 'hidden',
            name: 'taxonomies',
            value: JSON.stringify(taxonomies)
        }));

        $form.append($('<input>', {
            type: 'hidden',
            name: 'include_term_posts',
            value: includeTermPosts ? '1' : '0'
        }));

        // Use iframe to trigger download without page navigation
        var iframe = document.createElement('iframe');
        iframe.style.display = 'none';
        document.body.appendChild(iframe);

        iframe.contentDocument.body.appendChild($form[0]);
        $form.submit();

        setTimeout(function() {
            $button.prop('disabled', false).text(htaxExport.downloadExportFile);
            $message.html('<span style="color: #46b450;">✓ ' + htaxExport.exportFileDownloaded + '</span>');
            setTimeout(function() {
                $message.empty();
            }, 3000);
        }, 1000);
    });
});
