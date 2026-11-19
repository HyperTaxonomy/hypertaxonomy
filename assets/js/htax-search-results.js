/* Shared result rendering for the advanced search widget and PowerSearch.
 *
 * window.htaxSearchResults:
 *   escapeHtml( text )                          Escape text for HTML content and quoted attributes.
 *   fillPostTemplate( tpl, post )               Replace {id}, {title}, {url}, ... in a prepend/append template.
 *   renderList( posts, format, prepend, append ) Render posts as a <ul>/<ol> of title links.
 *   noticesHtml( notices )                      The server's search notices (e.g. near:me without a known location).
 */
( function () {
    'use strict';

    var HTML_ESCAPES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };

    function escapeHtml( text ) {
        return String( null == text ? '' : text ).replace( /[&<>"']/g, function ( c ) {
            return HTML_ESCAPES[ c ];
        } );
    }

    function fillPostTemplate( tpl, post ) {
        var values = {
            id: null != post.id ? String( post.id ) : '',
            title: escapeHtml( post.title ),
            url: escapeHtml( post.permalink ),
            date: escapeHtml( post.date ),
            modified: escapeHtml( post.modified ),
            author: escapeHtml( post.author ),
            excerpt: escapeHtml( post.excerpt ),
            comment_count: null != post.comment_count ? String( post.comment_count ) : ''
        };
        // A replacer function, so "$&" and the like in a value are inserted literally.
        return tpl.replace( /\{(id|title|url|date|modified|author|excerpt|comment_count)\}/g, function ( m, key ) {
            return values[ key ];
        } );
    }

    function renderList( posts, format, prepend, append ) {
        var html = '<' + format + ' class="htax-result-list">';
        posts.forEach( function ( post ) {
            html += '<li class="htax-result-item">';
            if ( prepend ) {
                html += fillPostTemplate( prepend, post );
            }
            html += '<a href="' + escapeHtml( post.permalink ) + '">' + escapeHtml( post.title ) + '</a>';
            if ( append ) {
                html += fillPostTemplate( append, post );
            }
            html += '</li>';
        } );
        return html + '</' + format + '>';
    }

    function noticesHtml( notices ) {
        return ( notices || [] ).map( function ( n ) {
            return '<p class="htax-search-notice" role="status">' + escapeHtml( n ) + '</p>';
        } ).join( '' );
    }

    window.htaxSearchResults = {
        escapeHtml: escapeHtml,
        fillPostTemplate: fillPostTemplate,
        renderList: renderList,
        noticesHtml: noticesHtml
    };
}() );
