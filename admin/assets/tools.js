/**
 * SEOWard > Site checks (Inspect a page, Check every page) and AI agents (copy buttons).
 * Plain ES2018 on wp.apiFetch and wp.a11y, no build step. Every result is
 * written as text (textContent), never as HTML.
 */
( function () {
	'use strict';

	const root = document.querySelector( '[data-seoward-tools]' );
	if ( ! root ) {
		return;
	}
	const cfg = JSON.parse( root.getAttribute( 'data-seoward-tools' ) || '{}' );
	const t = cfg.text || {};
	const speak = ( msg ) => window.wp && wp.a11y && wp.a11y.speak && wp.a11y.speak( msg );
	const format = ( text, ...values ) => {
		let i = 0;
		return String( text ).replace( /%(\d+\$)?[sd]/g, ( m, pos ) => String( pos ? values[ parseInt( pos, 10 ) - 1 ] : values[ i++ ] ) );
	};
	const make = ( tag, cls, text ) => {
		const node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		if ( undefined !== text && null !== text ) {
			node.textContent = String( text );
		}
		return node;
	};
	const busy = ( button, on ) => {
		button.setAttribute( 'aria-disabled', on ? 'true' : 'false' );
		button.classList.toggle( 'is-busy', on );
	};

	/* Copy buttons (AI agents). */
	const copyStatus = root.querySelector( '[data-seoward-copy-status]' );
	root.querySelectorAll( '[data-seoward-copy]' ).forEach( ( button ) => {
		button.addEventListener( 'click', () => {
			const field = document.getElementById( button.getAttribute( 'data-seoward-copy' ) );
			if ( ! field ) {
				return;
			}
			const done = () => {
				if ( copyStatus ) {
					copyStatus.textContent = t.copied || 'Copied.';
				}
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( field.value ).then( done, () => {
					field.select();
				} );
			} else {
				field.select();
				document.execCommand( 'copy' ); // Older browsers and plain-http admin screens.
				done();
			}
		} );
	} );

	/* Inspect a page. */
	const box = root.querySelector( '[data-seoward-inspect]' );
	if ( box ) {
		const input = box.querySelector( '#seoward-inspect-url' );
		const fresh = box.querySelector( '[data-seoward-inspect-fresh]' );
		const run = box.querySelector( '[data-seoward-inspect-run]' );
		const status = box.querySelector( '[data-seoward-inspect-status]' );
		const out = box.querySelector( '[data-seoward-inspect-result]' );

		const facts = ( r ) => {
			const f = r.facts || {};
			const rows = [
				[ t.status, String( r.status ) + ( r.chain && r.chain.length > 1 ? ' ' + format( t.after, r.chain.length - 1 ) : '' ) ],
				[ t.title, ( f.titles || [] ).join( ' | ' ) || t.none ],
				[ t.description, ( f.descriptions || [] ).join( ' | ' ) || t.none ],
				[ t.canonical, ( f.canonicals || [] ).join( ' | ' ) || t.none ],
				[ t.robots, ( f.robots || [] ).join( ' | ' ) || t.none ],
				[ t.h1, ( f.h1 || [] ).join( ' | ' ) || t.none ],
				[ t.images, format( t.imagesCount, ( f.images || {} ).count || 0, ( f.images || {} ).no_alt || 0 ) ],
				[ t.schema, ( f.jsonld || [] ).map( ( b ) => ( b.ok ? ( b.ours ? 'SEOWard: ' : '' ) + ( b.types || [] ).join( ', ' ) : t.broken ) ).join( ' | ' ) || t.none ],
				[ t.language, f.lang || t.none ],
				[ t.links, format( t.linksCount, ( f.links || {} ).internal || 0, ( f.links || {} ).external || 0 ) ],
				[ t.time, r.ms + ' ms' ],
			];
			const table = make( 'table', 'widefat striped seoward-inspect-facts' );
			const caption = make( 'caption', '', t.received );
			table.appendChild( caption );
			const body = make( 'tbody' );
			rows.forEach( ( row ) => {
				const tr = make( 'tr' );
				const th = make( 'th', '', row[ 0 ] );
				th.setAttribute( 'scope', 'row' );
				tr.appendChild( th );
				tr.appendChild( make( 'td', '', row[ 1 ] ) );
				body.appendChild( tr );
			} );
			table.appendChild( body );
			return table;
		};

		const show = ( r ) => {
			out.textContent = '';
			const groups = [
				[ t.issues, ( r.findings || [] ).filter( ( f ) => 'issue' === f.status ) ],
				[ t.notices, ( r.findings || [] ).filter( ( f ) => 'issue' !== f.status ) ],
			];
			let found = 0;
			groups.forEach( ( group ) => {
				if ( ! group[ 1 ].length ) {
					return;
				}
				found += group[ 1 ].length;
				out.appendChild( make( 'h4', '', group[ 0 ] ) );
				const list = make( 'ul', 'seoward-checks' );
				group[ 1 ].forEach( ( f ) => {
					const li = make( 'li', 'seoward-check-item' );
					li.appendChild( make( 'strong', '', f.title ) );
					if ( f.detail ) {
						li.appendChild( make( 'span', 'seoward-hint', f.detail ) );
					}
					list.appendChild( li );
				} );
				out.appendChild( list );
			} );
			if ( ! found ) {
				out.appendChild( make( 'p', '', t.nothing ) );
			}
			out.appendChild( facts( r ) );
			out.hidden = false;
			const summary = found ? format( t.summary, r.url, found ) : format( t.summaryNone, r.url );
			status.textContent = summary;
		};

		const inspect = ( url ) => {
			if ( 'true' === run.getAttribute( 'aria-disabled' ) ) {
				return;
			}
			busy( run, true );
			status.textContent = t.working;
			apiFetch( {
				path: '/seoward/v1/inspect',
				method: 'POST',
				data: { url, fresh: !! ( fresh && fresh.checked ) },
			} )
				.then( show )
				.catch( ( e ) => {
					out.hidden = true;
					status.textContent = ( e && e.message ) || t.failed;
				} )
				.finally( () => busy( run, false ) );
		};
		const apiFetch = window.wp && wp.apiFetch;

		run.addEventListener( 'click', () => inspect( input.value.trim() ) );
		input.addEventListener( 'keydown', ( e ) => {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				inspect( input.value.trim() );
			}
		} );
		root.querySelectorAll( '[data-seoward-inspect-this]' ).forEach( ( button ) => {
			button.addEventListener( 'click', () => {
				input.value = button.getAttribute( 'data-seoward-inspect-this' );
				box.scrollIntoView( { block: 'start' } );
				input.focus();
				inspect( input.value );
			} );
		} );
	}

	/* Check every page. */
	const all = root.querySelector( '[data-seoward-inspect-all]' );
	if ( all ) {
		const start = all.querySelector( '[data-seoward-inspect-start]' );
		const stop = all.querySelector( '[data-seoward-inspect-stop]' );
		const progress = all.querySelector( '[data-seoward-inspect-progress]' );
		let stopped = false;

		const step = ( offset ) => {
			if ( stopped ) {
				progress.textContent = t.stopped;
				busy( start, false );
				stop.hidden = true;
				return;
			}
			window.wp.apiFetch( {
				path: '/seoward/v1/inspect/site',
				method: 'POST',
				data: { offset, restart: 0 === offset },
			} )
				.then( ( r ) => {
					progress.textContent = format( t.progress, r.checked, r.total );
					if ( r.done ) {
						speak( t.allDone );
						progress.textContent = t.allDone;
						window.location.reload();
						return;
					}
					step( r.next );
				} )
				.catch( ( e ) => {
					progress.textContent = ( e && e.message ) || t.failed;
					busy( start, false );
					stop.hidden = true;
				} );
		};

		start.addEventListener( 'click', () => {
			if ( 'true' === start.getAttribute( 'aria-disabled' ) ) {
				return;
			}
			stopped = false;
			busy( start, true );
			stop.hidden = false;
			progress.textContent = t.working;
			step( 0 );
		} );
		stop.addEventListener( 'click', () => {
			stopped = true;
		} );
	}
}() );
