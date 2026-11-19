/* HyperTaxonomy — Term Relationship Types screen
 *
 * Data from PHP (includes/admin/relationship-types-admin.php): window.htaxRelationshipTypes.
 */
(function($) {
    var nonces = {
        save:   htaxRelationshipTypes.nonceSave,
        remove: htaxRelationshipTypes.nonceRemove,
        sync:   htaxRelationshipTypes.nonceSync
    };

    // ---- Pane ----

    var paneIsNew = false;

    function updatePaneSymmetric() {
        var sym = $('#htax-rt-pane-symmetric').is(':checked');
        $('#htax-rt-pane-inverse-row').toggle( ! sym );
    }

    function openPane( type ) {
        paneIsNew = false;
        var isInclusion = ( 'includes' === type.core_type );

        $( '#htax-rt-pane-title' ).text(
            isInclusion
                ? htaxRelationshipTypes.editInclusionBasedRelationshipType
                : htaxRelationshipTypes.editCustomRelationshipType
        );

        $( '#htax-rt-pane-slug-display-row' ).show();
        $( '#htax-rt-pane-slug-new-row' ).hide();
        $( '#htax-rt-pane-slug-display' ).text( type.slug );
        $( '#htax-rt-pane-slug' ).val( type.slug );
        $( '#htax-rt-pane-core-type' ).val( type.core_type || '' );
        $( '#htax-rt-pane-label' ).val( type.label || '' );
        $( '#htax-rt-pane-inverse-label' ).val( type.inverse_label || '' );
        $( '#htax-rt-pane-description' ).val( type.description || '' );
        $( '#htax-rt-pane-symmetric' ).prop( 'checked', !! type.symmetric );
        $( '#htax-rt-pane-show-in-ui' ).prop( 'checked', !! type.show_in_ui );
        $( '#htax-rt-pane-is-private' ).prop( 'checked', !! type.is_private );
        $( '#htax-rt-pane-error' ).hide().text( '' );

        if ( isInclusion ) {
            $( '#htax-rt-pane-symmetric-row' ).hide();
            $( '#htax-rt-pane-inverse-row' ).show();
            $( '#htax-rt-pane-taxonomy-row' ).show();
            $( '#htax-rt-pane-source-row, #htax-rt-pane-target-row' ).hide();
            var tax = type.source_taxonomies && type.source_taxonomies[0] ? type.source_taxonomies[0] : '';
            $( '#htax-rt-pane-taxonomy' ).val( tax );
        } else {
            $( '#htax-rt-pane-symmetric-row' ).show();
            $( '#htax-rt-pane-taxonomy-row' ).hide();
            $( '#htax-rt-pane-source-row, #htax-rt-pane-target-row' ).show();

            $( '#htax-rt-pane-source-taxes input[type="checkbox"]' ).prop( 'checked', false );
            $( '#htax-rt-pane-target-taxes input[type="checkbox"]' ).prop( 'checked', false );

            if ( type.source_taxonomies ) {
                type.source_taxonomies.forEach( function( t ) {
                    $( '#htax-rt-pane-source-taxes input[value="' + t + '"]' ).prop( 'checked', true );
                } );
            }
            if ( type.target_taxonomies ) {
                type.target_taxonomies.forEach( function( t ) {
                    $( '#htax-rt-pane-target-taxes input[value="' + t + '"]' ).prop( 'checked', true );
                } );
            }
        }

        updatePaneSymmetric();

        $( '#htax-rt-pane-save' ).text( htaxRelationshipTypes.updateRelationshipType );
        $( '#htax-rt-pane-backdrop, #htax-rt-pane' ).show();
        paneBaseline = paneState();
        $( '#htax-rt-pane-label' ).trigger( 'focus' );
    }

    function openPaneNew( kind ) {
        paneIsNew = true;
        var isInclusion = ( 'inclusion' === kind );

        $( '#htax-rt-pane-title' ).text(
            isInclusion
                ? htaxRelationshipTypes.newInclusionBasedRelationshipType
                : htaxRelationshipTypes.newCustomRelationshipType
        );

        $( '#htax-rt-pane-slug-display-row' ).hide();
        $( '#htax-rt-pane-slug-new-row' ).show();
        $( '#htax-rt-pane-slug-input' ).val( '' );
        $( '#htax-rt-pane-slug' ).val( '' );
        $( '#htax-rt-pane-core-type' ).val( isInclusion ? 'includes' : '' );
        $( '#htax-rt-pane-label' ).val( '' );
        $( '#htax-rt-pane-inverse-label' ).val( '' );
        $( '#htax-rt-pane-description' ).val( '' );
        $( '#htax-rt-pane-symmetric' ).prop( 'checked', false );
        $( '#htax-rt-pane-show-in-ui' ).prop( 'checked', true );
        $( '#htax-rt-pane-is-private' ).prop( 'checked', false );
        $( '#htax-rt-pane-error' ).hide().text( '' );

        if ( isInclusion ) {
            $( '#htax-rt-pane-symmetric-row' ).hide();
            $( '#htax-rt-pane-inverse-row' ).show();
            $( '#htax-rt-pane-taxonomy-row' ).show();
            $( '#htax-rt-pane-source-row, #htax-rt-pane-target-row' ).hide();
            $( '#htax-rt-pane-taxonomy' ).val( '' );
        } else {
            $( '#htax-rt-pane-symmetric-row' ).show();
            $( '#htax-rt-pane-taxonomy-row' ).hide();
            $( '#htax-rt-pane-source-row, #htax-rt-pane-target-row' ).show();
            $( '#htax-rt-pane-source-taxes input[type="checkbox"]' ).prop( 'checked', false );
            $( '#htax-rt-pane-target-taxes input[type="checkbox"]' ).prop( 'checked', false );
        }

        updatePaneSymmetric();

        $( '#htax-rt-pane-save' ).text( htaxRelationshipTypes.addRelationshipType );
        $( '#htax-rt-pane-backdrop, #htax-rt-pane' ).show();
        paneBaseline = paneState();
        $( '#htax-rt-pane-label' ).trigger( 'focus' );
    }

    function closePane() {
        $( '#htax-rt-pane-backdrop, #htax-rt-pane' ).hide();
    }

    // Warn before leaving the page while the pane is open with unsaved changes: its values
    // are compared with those it opened with. A successful save closes the pane before it
    // reloads the page, so it doesn't warn.
    var paneBaseline = null;
    function paneState() {
        // The pane's fields mostly have ids but no names (it saves over AJAX), so
        // serialize() would skip them: key each field by id (or name) and position.
        return $( '#htax-rt-pane' ).find( 'input, select, textarea' ).map( function( i ) {
            var value = ( 'checkbox' === this.type || 'radio' === this.type ) ? this.checked : $( this ).val();
            return ( this.id || this.name ) + ':' + i + '=' + value;
        } ).get().join( '&' );
    }
    $( window ).on( 'beforeunload.htaxRtPane', function( e ) {
        if ( null === paneBaseline || ! $( '#htax-rt-pane' ).is( ':visible' ) || paneState() === paneBaseline ) {
            return;
        }
        // Browsers show their own wording; the value only has to be non-empty.
        e.preventDefault();
        e.returnValue = true;
        return true;
    } );

    $( '#htax-rt-pane-symmetric' ).on( 'change', updatePaneSymmetric );

    $( document ).on( 'click', '.htax-rt-edit-btn', function() {
        try {
            openPane( JSON.parse( $( this ).attr( 'data-type' ) ) );
        } catch ( e ) {
            alert( htaxRelationshipTypes.couldNotOpenEditor );
        }
    } );

    $( document ).on( 'click', '.htax-rt-new-btn', function() {
        openPaneNew( $( this ).data( 'kind' ) );
    } );

    $( '#htax-rt-pane-backdrop, #htax-rt-pane-cancel' ).on( 'click', closePane );

    $( document ).on( 'keydown', function( e ) {
        if ( 27 === e.which && $( '#htax-rt-pane' ).is( ':visible' ) ) {
            closePane();
        }
    } );

    // ---- Pane save ----

    $( '#htax-rt-pane-save' ).on( 'click', function() {
        var btn      = $( this );
        var slug     = paneIsNew
            ? $( '#htax-rt-pane-slug-input' ).val().trim()
            : $( '#htax-rt-pane-slug' ).val();
        var coreType = $( '#htax-rt-pane-core-type' ).val();
        var label    = $( '#htax-rt-pane-label' ).val().trim();
        var sym      = $( '#htax-rt-pane-symmetric' ).is( ':checked' );
        var invLabel = sym ? label : $( '#htax-rt-pane-inverse-label' ).val().trim();
        var sourceTaxes, targetTaxes;

        if ( paneIsNew && ! slug ) {
            $( '#htax-rt-pane-error' ).show().text( htaxRelationshipTypes.slugIsRequired );
            return;
        }

        if ( ! label || ( ! sym && ! invLabel ) ) {
            $( '#htax-rt-pane-error' ).show().text( htaxRelationshipTypes.labelAndInverseLabelAre );
            return;
        }

        if ( 'includes' === coreType ) {
            var tax = $( '#htax-rt-pane-taxonomy' ).val();
            sourceTaxes = tax ? [ tax ] : [];
            targetTaxes = sourceTaxes;
        } else {
            sourceTaxes = $( '#htax-rt-pane-source-taxes input:checked' ).map( function() { return this.value; } ).get();
            targetTaxes = $( '#htax-rt-pane-target-taxes input:checked' ).map( function() { return this.value; } ).get();
        }

        btn.prop( 'disabled', true );

        function doSave() {
            var fd = new FormData();
            fd.append( 'action', 'htax_save_relationship_type_pane' );
            fd.append( 'nonce', nonces.save );
            fd.append( 'htax_rt_slug', slug );
            fd.append( 'htax_rt_core_type', coreType );
            fd.append( 'htax_rt_label', label );
            fd.append( 'htax_rt_inverse_label', invLabel );
            fd.append( 'htax_rt_description', $( '#htax-rt-pane-description' ).val() );
            fd.append( 'htax_rt_show_in_ui', $( '#htax-rt-pane-show-in-ui' ).is( ':checked' ) ? '1' : '' );
            fd.append( 'htax_rt_is_private', $( '#htax-rt-pane-is-private' ).is( ':checked' ) ? '1' : '' );
            if ( sym ) { fd.append( 'htax_rt_symmetric', '1' ); }
            if ( paneIsNew ) { fd.append( 'htax_rt_is_new', '1' ); }
            if ( 'includes' === coreType ) {
                fd.append( 'htax_rt_taxonomy', sourceTaxes[0] || '' );
            } else {
                sourceTaxes.forEach( function( t ) { fd.append( 'htax_rt_source_taxonomies[]', t ); } );
                targetTaxes.forEach( function( t ) { fd.append( 'htax_rt_target_taxonomies[]', t ); } );
            }

            fetch( ajaxurl, { method: 'POST', body: fd, credentials: 'same-origin' } )
                .then( function( r ) { return r.json(); } )
                .then( function( json ) {
                    btn.prop( 'disabled', false );
                    if ( json.success ) {
                        closePane();
                        location.reload();
                    } else {
                        $( '#htax-rt-pane-error' ).show().text(
                            json.data && json.data.message
                                ? json.data.message
                                : htaxRelationshipTypes.saveFailed
                        );
                    }
                } )
                .catch( function() {
                    btn.prop( 'disabled', false );
                    $( '#htax-rt-pane-error' ).show().text( htaxRelationshipTypes.requestFailed );
                } );
        }

        // New types have no existing rows — skip the ineligible-rows check.
        if ( paneIsNew ) {
            doSave();
            return;
        }

        // Check for ineligible rows before saving.
        var countFd = new FormData();
        countFd.append( 'action', 'htax_count_ineligible_custom_relationships' );
        countFd.append( 'nonce', nonces.save );
        countFd.append( 'htax_rt_slug', slug );
        countFd.append( 'htax_rt_core_type', coreType );
        sourceTaxes.forEach( function( t ) { countFd.append( 'htax_rt_source_taxonomies[]', t ); } );
        targetTaxes.forEach( function( t ) { countFd.append( 'htax_rt_target_taxonomies[]', t ); } );

        fetch( ajaxurl, { method: 'POST', body: countFd, credentials: 'same-origin' } )
            .then( function( r ) { return r.json(); } )
            .then( function( json ) {
                if ( json.success && json.data.count > 0 ) {
                    var msg = json.data.message;
                    if ( ! window.confirm( msg ) ) {
                        btn.prop( 'disabled', false );
                        return;
                    }
                }
                doSave();
            } )
            .catch( function() { doSave(); } );
    } );

    // ---- Sync button ----

    $( document ).on( 'click', '.htax-rt-sync-btn', function() {
        var btn        = $( this );
        var sourceSite = btn.data( 'source-site' );
        btn.prop( 'disabled', true ).text( htaxRelationshipTypes.syncing );
        $.post( ajaxurl, {
            action:      'htax_sync_remote_relationship_type',
            nonce:       nonces.sync,
            source_site: sourceSite
        } ).done( function( r ) {
            if ( r.success ) {
                location.reload();
            } else {
                alert( r.data && r.data.message ? r.data.message : htaxRelationshipTypes.syncFailed );
                btn.prop( 'disabled', false ).text( htaxRelationshipTypes.sync );
            }
        } ).fail( function() {
            alert( htaxRelationshipTypes.requestFailed );
            btn.prop( 'disabled', false ).text( htaxRelationshipTypes.sync );
        } );
    } );

    // ---- Delete button ----

    $( document ).on( 'click', '.htax-rt-delete-btn', function() {
        var btn  = $( this );
        var slug = btn.data( 'slug' );
        if ( ! window.confirm( htaxRelationshipTypes.deleteThisRelationshipTypeAll ) ) {
            return;
        }
        btn.prop( 'disabled', true );
        $.post( ajaxurl, {
            action: 'htax_remove_relationship_type_ajax',
            nonce:  nonces.remove,
            slug:   slug
        } ).done( function( r ) {
            if ( r.success ) {
                btn.closest( 'tr' ).fadeOut( 200, function() { $( this ).remove(); } );
            } else {
                alert( r.data && r.data.message ? r.data.message : htaxRelationshipTypes.deleteFailed );
                btn.prop( 'disabled', false );
            }
        } ).fail( function() {
            alert( htaxRelationshipTypes.requestFailed );
            btn.prop( 'disabled', false );
        } );
    } );

})(jQuery);
