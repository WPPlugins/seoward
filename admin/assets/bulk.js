/**
 * Seoward > Bulk editor: live character counts, marks changed fields, and
 * warns before leaving with unsaved changes. Saving is the plain form post;
 * this file only helps. Plain ES2018, no build step, no dependencies.
 */
( function () {
	'use strict';

	const form = document.querySelector( '[data-seoward-bulk]' );
	if ( ! form ) {
		return;
	}
	const save = form.querySelector( '[data-seoward-bulk-save]' );
	const label = save ? save.textContent : '';
	let submitting = false;

	const fields = Array.from( form.querySelectorAll( '[data-seoward-max], [data-seoward-keyword]' ) );

	function update( field ) {
		const cell = field.closest( 'td' );
		const count = cell.querySelector( '[data-seoward-count]' );
		const prints = cell.querySelector( '[data-seoward-prints]' );
		const flag = cell.querySelector( '[data-seoward-changed]' );
		const value = field.value.trim();
		const changed = field.value !== field.defaultValue;
		const max = parseInt( field.getAttribute( 'data-seoward-max' ), 10 );
		flag.hidden = ! changed;
		cell.classList.toggle( 'is-changed', changed );
		if ( ! count ) {
			return; // The keyword field has no character count.
		}

		// Tokens only resolve on save, so a value with one has no honest count yet.
		const text = '' === value ? field.getAttribute( 'data-seoward-template' ) : value;
		const length = text.indexOf( '{' ) === -1 ? Array.from( text ).length : null;
		if ( changed ) {
			count.textContent = null === length ? '~' : String( length );
			count.classList.toggle( 'is-over', null !== length && length > max );
		} else {
			// Back to what was loaded: the count the server worked out.
			count.textContent = count.getAttribute( 'data-seoward-count' );
			count.classList.toggle( 'is-over', parseInt( count.textContent, 10 ) > max );
		}
		count.classList.toggle( 'is-zero', '0' === count.textContent );
		if ( prints ) {
			prints.classList.toggle( 'is-stale', changed );
		}
		flag.hidden = ! changed;
		cell.classList.toggle( 'is-changed', changed );
	}

	function pending() {
		return fields.filter( ( field ) => field.value !== field.defaultValue ).length;
	}

	function refresh() {
		const n = pending();
		if ( save ) {
			save.textContent = n ? label + ' (' + n + ')' : label;
		}
	}

	fields.forEach( ( field ) => {
		field.addEventListener( 'input', () => {
			update( field );
			refresh();
		} );
	} );

	form.addEventListener( 'submit', () => {
		submitting = true;
	} );

	window.addEventListener( 'beforeunload', ( event ) => {
		if ( ! submitting && pending() ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );
}() );
