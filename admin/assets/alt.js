/**
 * Seoward > Image alt: character counts, "Use suggestion", decorative rows
 * and a warning before leaving with unsaved changes. Saving is the plain
 * form post. Plain ES2018, no build step, no dependencies.
 */
( function () {
	'use strict';

	const form = document.querySelector( '[data-seoward-alt]' );
	if ( ! form ) {
		return;
	}
	const save = form.querySelector( '[data-seoward-alt-save]' );
	const label = save ? save.textContent : '';
	const rows = Array.from( form.querySelectorAll( '[data-seoward-alt-row]' ) );
	let submitting = false;

	function changed( row ) {
		const input = row.querySelector( '[data-seoward-alt-input]' );
		const box = row.querySelector( '[data-seoward-alt-decorative]' );
		return input.value !== input.defaultValue || box.checked !== box.defaultChecked;
	}

	function update( row ) {
		const input = row.querySelector( '[data-seoward-alt-input]' );
		const box = row.querySelector( '[data-seoward-alt-decorative]' );
		const count = row.querySelector( '[data-seoward-count]' );
		const length = Array.from( input.value.trim() ).length;
		input.disabled = box.checked; // Decorative images have no alt text.
		const note = row.querySelector( '[data-seoward-decorative-note]' );
		if ( note ) {
			note.hidden = ! box.checked; // Says why the field is off, straight away.
		}
		count.textContent = String( length );
		count.classList.toggle( 'is-zero', 0 === length );
		count.classList.toggle( 'is-over', length > 125 );
		const is = changed( row );
		row.querySelector( '[data-seoward-changed]' ).hidden = ! is;
		input.closest( 'td' ).classList.toggle( 'is-changed', is );
		const n = rows.filter( changed ).length;
		if ( save ) {
			save.textContent = n ? label + ' (' + n + ')' : label;
		}
	}

	rows.forEach( ( row ) => {
		const input = row.querySelector( '[data-seoward-alt-input]' );
		input.addEventListener( 'input', () => update( row ) );
		row.querySelector( '[data-seoward-alt-decorative]' ).addEventListener( 'change', () => update( row ) );
		const suggest = row.querySelector( '[data-seoward-suggest]' );
		if ( suggest ) {
			suggest.addEventListener( 'click', () => {
				input.value = suggest.getAttribute( 'data-seoward-suggest' );
				update( row );
				input.focus();
			} );
		}
	} );

	form.addEventListener( 'submit', () => {
		submitting = true; // Decorative rows' alt fields are disabled, so not sent: the server keeps what was there.
	} );

	window.addEventListener( 'beforeunload', ( event ) => {
		if ( ! submitting && rows.some( changed ) ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );
}() );
