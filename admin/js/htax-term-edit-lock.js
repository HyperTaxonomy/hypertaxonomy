/**
 * Term Edit Locking
 *
 * Manages the heartbeat-based lock refresh and the take-over / displacement dialog
 * for term edit screens and the relationship type edit form.
 *
 * Expects HTAX_Lock to be localised by PHP:
 *   term_id   {number|null}  - Term ID (term locks only)
 *   rt_slug   {string|null}  - Relationship type slug (RT locks only)
 *   nonce     {string}       - Per-item nonce for heartbeat verification
 *   locked    {object|false} - If another user holds the lock: { name, avatar,
 *                               take_over_url, back_url }; false otherwise
 *   list_url  {string}       - List screen URL for the "Go to list" button
 *   ajax_url  {string}       - admin-ajax.php, for releasing the lock on leaving
 *   i18n      {object}       - Translated strings
 */
( function ( $ ) {
    'use strict';

    var lock = window.HTAX_Lock;
    if ( ! lock ) {
        return;
    }

    var $dialog = $( '#htax-term-lock-dialog' );

    // Whether this page still holds the lock: false once someone else takes it over.
    var held = true;

    // -------------------------------------------------------------------------
    // PAGE LOAD — another user already holds the lock
    // -------------------------------------------------------------------------

    if ( lock.locked ) {
        // Dialog and editing-section are already visible via inline PHP styles.
        // Nothing more to do: the user can click Go Back or Take Over.
        return;
    }

    // -------------------------------------------------------------------------
    // WE HOLD THE LOCK — send heartbeat refresh each tick
    // -------------------------------------------------------------------------

    $( document ).on( 'heartbeat-send', function ( e, data ) {
        var payload = { nonce: lock.nonce };

        if ( lock.term_id ) {
            payload.term_id = lock.term_id;
            data.htax_term_lock_refresh = payload;
        } else if ( lock.rt_slug ) {
            payload.slug = lock.rt_slug;
            data.htax_rt_lock_refresh = payload;
        }
    } );

    $( document ).on( 'heartbeat-tick', function ( e, data ) {
        var response = lock.term_id ? data.htax_term_lock : data.htax_rt_lock;

        if ( ! response || ! response.lock_error ) {
            return;
        }

        // Someone else has taken the lock — show displacement dialog.
        $( '#htax-lock-taken-avatar' ).attr( { src: response.avatar, alt: response.name } );
        $( '#htax-lock-taken-name' ).text( response.name );
        $( '#htax-lock-taken-text' ).text( ' ' + lock.i18n.taken_over_suffix );
        $( '#htax-lock-taken-secondary' ).text( lock.i18n.taken_over_changes );

        $( '#htax-lock-message-editing' ).hide();
        $( '#htax-lock-message-taken' ).show();
        $dialog.show();

        // Stop sending refresh ticks — we no longer hold the lock.
        $( document ).off( 'heartbeat-send' );
        held = false;
    } );

    // -------------------------------------------------------------------------
    // LEAVING THE SCREEN — release the lock so others needn't wait for it to expire
    // -------------------------------------------------------------------------

    window.addEventListener( 'pagehide', function () {
        if ( ! held || ! navigator.sendBeacon ) {
            return;
        }
        var form = new FormData();
        form.append( 'action', 'htax_release_edit_lock' );
        form.append( 'nonce', lock.nonce );
        if ( lock.term_id ) {
            form.append( 'term_id', lock.term_id );
        } else if ( lock.rt_slug ) {
            form.append( 'slug', lock.rt_slug );
        }
        navigator.sendBeacon( lock.ajax_url, form );
    } );

} )( jQuery );
