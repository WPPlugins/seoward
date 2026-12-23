/**
 * Seoward > Import: runs the import one batch per request (POST seoward/v1/import/step)
 * and adds up the results. Plain ES2018, no build step, no dependencies.
 */
( function () {
	'use strict';

	const box = document.querySelector( '[data-seoward-import]' );
	const all = document.querySelector( '[data-seoward-import-all]' );

	if ( all ) {
		all.addEventListener( 'change', () => {
			document.querySelectorAll( '.seoward-import-table input[name="rows[]"]:not(:disabled)' ).forEach( ( input ) => {
				input.checked = all.checked;
			} );
		} );
	}
	if ( ! box ) {
		return;
	}

	const cfg = JSON.parse( box.getAttribute( 'data-seoward-import' ) );
	const status = box.querySelector( '[data-seoward-import-status]' );
	const log = box.querySelector( '[data-seoward-import-log]' );
	const buttons = box.querySelectorAll( '[data-seoward-import-run]' );
	const t = cfg.text;

	const format = ( text, ...values ) => {
		let i = 0;
		return text.replace( /%(\d+\$)?[sd]/g, ( m, pos ) => String( pos ? values[ parseInt( pos, 10 ) - 1 ] : values[ i++ ] ) );
	};
	const add = ( tag, text, parent ) => {
		const node = document.createElement( tag );
		node.textContent = text;
		( parent || log ).appendChild( node );
		return node;
	};

	async function step( stage, offset, opts ) {
		const response = await fetch( cfg.url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: JSON.stringify( { source: cfg.source, stage, offset, dry_run: opts.dry, overwrite: opts.overwrite, fix_urls: opts.fixUrls } ),
		} );
		const data = await response.json();
		if ( ! response.ok ) {
			throw new Error( data && data.message ? data.message : response.status );
		}
		return data;
	}

	function merge( into, from ) {
		into.items += from.items;
		into.changed += from.changed;
		[ 'unknown', 'skipped' ].forEach( ( key ) => {
			Object.keys( from[ key ] ).forEach( ( name ) => {
				into[ key ][ name ] = ( into[ key ][ name ] || 0 ) + from[ key ][ name ];
			} );
		} );
		Object.keys( from.fields ).forEach( ( field ) => {
			into.fields[ field ] = into.fields[ field ] || { written: 0, kept: 0 };
			into.fields[ field ].written += from.fields[ field ].written || 0;
			into.fields[ field ].kept += from.fields[ field ].kept || 0;
		} );
		into.examples = into.examples.concat( from.examples ).slice( 0, 8 );
		if ( from.caches_cleared ) {
			into.caches = from.caches_cleared;
		}
		// Rank Math's schema builder: counts add up, lists join.
		if ( from.schema_templates ) {
			into.templates = from.schema_templates;
		}
		if ( from.schema ) {
			const s = into.schema = into.schema || { pages: 0, blocks: 0, skipped: 0, written: 0, kept: 0, unchanged: 0, actions: {}, drift: [] };
			[ 'pages', 'blocks', 'skipped', 'written', 'kept', 'unchanged' ].forEach( ( key ) => {
				s[ key ] += from.schema[ key ] || 0;
			} );
			Object.keys( from.schema.actions || {} ).forEach( ( name ) => {
				s.actions[ name ] = ( s.actions[ name ] || 0 ) + from.schema.actions[ name ];
			} );
			s.drift = s.drift.concat( from.schema.drift || [] );
		}
	}

	function schemaReport( totals, dry ) {
		const s = totals.schema;
		const tpl = totals.templates;
		if ( ! s && ! ( tpl && tpl.found ) ) {
			return;
		}
		add( 'h4', t.schemaHead );
		const list = add( 'ul', '' );
		if ( s ) {
			add( 'li', format( t.schemaSum, s.blocks, s.pages ), list );
			[ [ 'type', t.schemaType ], [ 'merged', t.schemaMerged ], [ 'custom', t.schemaCustom ], [ 'dropped', t.schemaDropped ] ].forEach( ( pair ) => {
				if ( s.actions[ pair[ 0 ] ] ) {
					add( 'li', format( pair[ 1 ], s.actions[ pair[ 0 ] ] ), list );
				}
			} );
			if ( s.skipped ) {
				add( 'li', format( t.schemaSkipped, s.skipped ), list ).className = 'is-warning';
			} else {
				add( 'li', t.schemaNone, list );
			}
			add( 'li', format( dry ? t.schemaPagesDry : t.schemaPages, s.written, s.kept ), list );
		}
		if ( tpl && tpl.found ) {
			add( 'li', format( dry ? t.templatesDry : t.templates, tpl.found, tpl.written, tpl.found - tpl.written - tpl.kept - tpl.unchanged ), list );
		}
		if ( s && s.drift.length ) {
			add( 'p', format( t.drift, s.drift.length ) + ' ' + ( s.drift[ 0 ].fixed ? t.driftFixed : t.driftHint ) ).className = 'is-warning';
			const drift = add( 'ul', '' );
			s.drift.slice( 0, 50 ).forEach( ( row ) => {
				add( 'li', ( row.label || '#' + row.id ) + ' (' + row.type + '): ' + row.found, drift );
			} );
		}
	}

	function report( totals, dry ) {
		log.textContent = '';
		add( 'p', format( dry ? t.summaryDry : t.summary, totals.items, totals.changed ) ).className = 'seoward-import-summary';
		const list = add( 'ul', '' );
		Object.keys( totals.fields ).forEach( ( field ) => {
			add( 'li', format( dry ? t.fieldDry : t.field, cfg.fields[ field ] || field, totals.fields[ field ].written, totals.fields[ field ].kept ), list );
		} );
		Object.keys( totals.unknown ).forEach( ( name ) => {
			add( 'li', format( t.unknown, name, totals.unknown[ name ] ), list ).className = 'is-warning';
		} );
		Object.keys( totals.skipped ).forEach( ( name ) => {
			add( 'li', format( t.skip, cfg.skipped[ name ] || name, totals.skipped[ name ] ), list );
		} );
		schemaReport( totals, dry );
		if ( totals.caches && totals.caches.length ) {
			add( 'p', t.cleared + ' ' + totals.caches.join( ', ' ) );
		}
		if ( totals.examples.length ) {
			add( 'h4', t.examples );
			const examples = add( 'ul', '' );
			totals.examples.forEach( ( example ) => {
				const li = add( 'li', '', examples );
				const link = add( example.edit ? 'a' : 'strong', example.label || '#' + example.id, li );
				if ( example.edit ) {
					link.href = example.edit;
				}
				const changes = add( 'ul', '', li );
				Object.keys( example.changes ).forEach( ( field ) => {
					const pair = example.changes[ field ];
					const show = ( v ) => ( v === '' || v === false || v === null ? t.empty : String( v ) );
					add( 'li', ( cfg.fields[ field ] || field ) + ': ' + show( pair[ 0 ] ) + ' → ' + show( pair[ 1 ] ), changes );
				} );
			} );
		}
	}

	let busy = false;

	async function run( dry ) {
		const overwriteBox = box.querySelector( '[data-seoward-import-opt="overwrite"]' );
		const overwrite = !! ( overwriteBox && overwriteBox.checked );
		const fixBox = box.querySelector( '[data-seoward-import-opt="fix_urls"]' );
		const fixUrls = !! ( fixBox && fixBox.checked );
		if ( ! dry && overwrite && ! window.confirm( t.overwrite ) ) { // eslint-disable-line no-alert
			return;
		}
		// aria-disabled, not disabled: the pressed button keeps keyboard focus while it runs.
		if ( busy ) {
			return;
		}
		busy = true;
		buttons.forEach( ( b ) => b.setAttribute( 'aria-disabled', 'true' ) );
		log.textContent = '';
		const totals = { items: 0, changed: 0, fields: {}, unknown: {}, skipped: {}, examples: [], caches: [] };
		try {
			for ( const stage of cfg.stages ) {
				let offset = 0;
				let done = false;
				while ( ! done ) {
					status.textContent = format( t.progress, t[ stage ], offset, cfg.totals[ stage ] || 0 );
					const result = await step( stage, offset, { dry, overwrite, fixUrls } );
					merge( totals, result );
					offset = result.offset;
					done = result.done;
				}
			}
			report( totals, dry );
			// The live region announces the outcome; the full report stays below it.
			status.textContent = format( dry ? t.summaryDry : t.summary, totals.items, totals.changed );
		} catch ( error ) {
			status.textContent = format( t.failed, error.message );
		}
		buttons.forEach( ( b ) => b.removeAttribute( 'aria-disabled' ) );
		busy = false;
	}

	buttons.forEach( ( button ) => {
		button.addEventListener( 'click', () => run( 'dry' === button.getAttribute( 'data-seoward-import-run' ) ) );
	} );
}() );
