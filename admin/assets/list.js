/**
 * Core's Posts, Pages and term lists: fills SEOWard's Quick Edit fields with
 * the row's own search title and description. Wraps core's inline editor
 * (inlineEditPost / inlineEditTax), the only way to know which row opened.
 * Plain ES2018, no build step.
 */
( function () {
	'use strict';

	function fill( id, rowPrefix ) {
		const data = document.querySelector( '#' + rowPrefix + id + ' .seoward-quick-data' );
		const edit = document.getElementById( 'edit-' + id );
		if ( ! data || ! edit ) {
			return;
		}
		[ 'title', 'description' ].forEach( ( field ) => {
			const input = edit.querySelector( '[data-seoward-quick="' + field + '"]' );
			const orig = edit.querySelector( '[data-seoward-quick-orig="' + field + '"]' );
			if ( input ) {
				input.value = data.getAttribute( 'data-' + field ) || '';
				input.placeholder = data.getAttribute( 'data-template-' + field ) || '';
			}
			if ( orig ) {
				orig.value = data.getAttribute( 'data-' + field ) || '';
			}
		} );
	}

	function wrap( editor, rowPrefix ) {
		if ( ! editor || 'function' !== typeof editor.edit ) {
			return;
		}
		const original = editor.edit;
		editor.edit = function ( id ) {
			const result = original.apply( this, arguments );
			// Core passes either the ID or an element inside the row.
			const postId = 'object' === typeof id ? this.getId( id ) : id;
			fill( postId, rowPrefix );
			return result;
		};
	}

	wrap( window.inlineEditPost, 'post-' );
	wrap( window.inlineEditTax, 'tag-' );
}() );
