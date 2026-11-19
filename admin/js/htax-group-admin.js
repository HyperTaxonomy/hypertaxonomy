/**
 * Term Groups Admin JavaScript
 *
 * Hides the cells of hidden columns in a group row added by the Add New Group form.
 *
 * @package HyperTaxonomy
 * @since 1.0
 */

(function($) {
    'use strict';

    $(document).ready(function() {
        // Fix column display after inline term addition via AJAX
        $(document).ajaxSuccess(function(event, xhr, settings) {
            // Check if this is a term addition (works for all taxonomies, not just groups)
            if (settings.data && settings.data.indexOf('action=add-tag') !== -1) {

                setTimeout(function() {
                    // Find the newest row (should be first row in tbody)
                    var $newRow = $('#the-list tr:first');

                    if ($newRow.length) {
                        // Check which columns are hidden via Screen Options
                        // WordPress adds a 'hidden' class to <th> elements for hidden columns
                        var $table = $newRow.closest('table');
                        var $headerRow = $table.find('thead tr, thead tr:first');
                        var hiddenColumns = [];

                        $headerRow.find('th, td').each(function(index) {
                            var $th = $(this);
                            // Check multiple ways columns can be hidden
                            var isHidden = $th.hasClass('hidden') ||
                                          $th.css('display') === 'none' ||
                                          $th.is(':hidden');
                            var columnClass = '';

                            // Extract column class (e.g., 'column-description')
                            var classes = $th.attr('class');
                            if (classes) {
                                var match = classes.match(/column-[a-z_]+/);
                                if (match) {
                                    columnClass = match[0];
                                }
                            }

                            if (isHidden && columnClass) {
                                hiddenColumns.push({index: index, class: columnClass});
                            }
                        });

                        // Apply hidden class to corresponding cells in new row
                        hiddenColumns.forEach(function(col) {
                            var $cell = $newRow.find('td.' + col.class);
                            if ($cell.length) {
                                $cell.addClass('hidden').hide();
                            }
                        });
                    }
                }, 150); // Slightly longer delay to ensure DOM is fully updated
            }
        });

    });

})(jQuery);
