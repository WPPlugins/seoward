/**
 * Seoward block editor UI: a Seoward button in the editor toolbar (next to
 * the settings toggle) opening a Seoward sidebar with every option, a larger
 * modal with social and schema tabs, and a "Search appearance" panel in the document
 * sidebar for quick edits.
 *
 * Reads and writes the registered post meta through the editor's data store,
 * so the post's normal save stores it. The search preview and schema are
 * resolved on the server (POST seoward/v1/preview, the same Seoward_Resolver
 * and Seoward_Schema the front end uses), so they always show what the page
 * will really print.
 *
 * Plain ES2018 on the wp.* globals, no build step (same approach as Siteward and Eventward).
 */
( function ( wp, cfg ) {
	'use strict';

	const { createElement: el, Fragment, useState, useEffect, useRef } = wp.element;
	const { useSelect } = wp.data;
	const { useEntityProp } = wp.coreData;
	const { registerPlugin } = wp.plugins;
	const { TextControl, TextareaControl, SelectControl, ToggleControl, Notice, Button, Modal, TabPanel } = wp.components;
	const { __, sprintf } = wp.i18n;
	const apiFetch = wp.apiFetch;
	const useInstanceId = wp.compose && wp.compose.useInstanceId;
	const { MediaUpload, MediaUploadCheck } = wp.blockEditor || {};
	const SidePanel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	// A plugin sidebar puts its pinned icon in the editor toolbar.
	const PluginSidebar = ( wp.editor && wp.editor.PluginSidebar ) || ( wp.editPost && wp.editPost.PluginSidebar );

	const P = '_seoward_';

	// Opt in to current component sizing; older WordPress ignores these.
	const modern = { __next40pxDefaultSize: true, __nextHasNoMarginBottom: true };
	const modernToggle = { __nextHasNoMarginBottom: true };

	// Roughly what Google shows on desktop before cutting text short.
	const TITLE_PX = 580;
	const DESCRIPTION_PX = 920;

	// The admin menu's magnifier.
	const icon = el(
		'svg',
		{ xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24', width: 24, height: 24, 'aria-hidden': true, focusable: false },
		el( 'path', { fill: 'currentColor', d: 'M10.5 3a7.5 7.5 0 0 1 5.96 12.06l4.24 4.23a1 1 0 0 1-1.42 1.42l-4.23-4.24A7.5 7.5 0 1 1 10.5 3zm0 2a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11z' } )
	);

	let canvas = null;
	function textWidth( text, font ) {
		canvas = canvas || document.createElement( 'canvas' );
		const ctx = canvas.getContext( '2d' );
		ctx.font = font;
		return Math.round( ctx.measureText( text || '' ).width );
	}

	// A width meter: how much of the space search results give this text is used.
	function Meter( props ) {
		const width = textWidth( props.text, props.font );
		const over = width > props.limit;
		const pct = Math.min( 100, Math.round( ( width / props.limit ) * 100 ) );
		const note = over ? __( 'May be cut short in search results.', 'seoward' ) : '';
		return el(
			'div',
			{ className: 'seoward-meter' + ( over ? ' is-over' : '' ), id: props.id },
			el( 'span', { className: 'seoward-meter-bar', 'aria-hidden': 'true' }, el( 'span', { style: { width: pct + '%' } } ) ),
			el(
				'span',
				{ className: 'seoward-meter-text' },
				/* translators: 1: number of characters, 2: width in pixels, 3: limit in pixels. */
				sprintf( __( '%1$d characters, %2$d of about %3$d px', 'seoward' ), ( props.text || '' ).length, width, props.limit ),
				note ? ' ' + note : ''
			)
		);
	}

	// Debounced server preview.
	function usePreview( postId, inputs ) {
		const [ preview, setPreview ] = useState( null );
		const timer = useRef( null );
		const key = JSON.stringify( inputs );

		useEffect( () => {
			clearTimeout( timer.current );
			timer.current = setTimeout( () => {
				const editor = wp.data.select( 'core/editor' );
				apiFetch( {
					path: '/seoward/v1/preview',
					method: 'POST',
					data: {
						post_id: postId,
						post_title: inputs.postTitle,
						post_excerpt: inputs.excerpt,
						post_content: editor.getEditedPostContent(),
						title: inputs.title,
						description: inputs.description,
						robots: inputs.robots,
						schema: inputs.schema,
						share_title: inputs.shareTitle,
						share_description: inputs.shareDescription,
						share_image: inputs.shareImage,
						keyword: inputs.keyword,
					},
				} )
					.then( setPreview )
					.catch( () => {} );
			}, preview ? 700 : 0 );
			return () => clearTimeout( timer.current );
		}, [ key ] ); // eslint-disable-line react-hooks/exhaustive-deps

		return preview;
	}

	/* ---------------------------------------------------------------------
	 * Pieces shared by the panel and the modal
	 * ------------------------------------------------------------------ */

	function Standby( { preview } ) {
		return preview && preview.standby
			? el(
				Notice,
				{ status: 'warning', isDismissible: false },
				/* translators: %s: name of another SEO plugin. */
				sprintf( __( '%s is active, so these fields are saved but not printed yet.', 'seoward' ), preview.standby )
			)
			: null;
	}

	function Serp( { preview } ) {
		const url = preview && preview.url ? preview.url.replace( /^https?:\/\//, '' ).replace( /\/$/, '' ).split( '/' ).join( ' › ' ) : '';
		return el(
			'div',
			{ className: 'seoward-serp', role: 'group', 'aria-label': __( 'Search result preview', 'seoward' ) },
			el( 'div', { className: 'seoward-serp-url' }, url ),
			el( 'div', { className: 'seoward-serp-title' }, ( preview && preview.title ) || ' ' ),
			el( 'div', { className: 'seoward-serp-description' }, ( preview && preview.description ) || __( 'No description: search engines will choose text from the page.', 'seoward' ) ),
			preview && preview.noindex ? el( 'div', { className: 'seoward-serp-noindex' }, __( 'Kept out of search results (noindex).', 'seoward' ) ) : null
		);
	}

	// "Suggest" through the site's own AI provider (WordPress 7.0 AI Client). Fills the field; nothing is saved until the post is.
	function SuggestButton( { s, field } ) {
		const [ busy, setBusy ] = useState( false );
		const [ error, setError ] = useState( '' );
		if ( ! cfg.aiSuggest ) {
			return null;
		}
		const run = () => {
			const editor = wp.data.select( 'core/editor' );
			setBusy( true );
			setError( '' );
			apiFetch( {
				path: '/seoward/v1/suggest',
				method: 'POST',
				data: {
					post_id: editor.getCurrentPostId(),
					field,
					post_title: editor.getEditedPostAttribute( 'title' ) || '',
					post_content: editor.getEditedPostContent ? editor.getEditedPostContent() : '',
					keyword: s.keyword || '',
				},
			} )
				.then( ( r ) => {
					s.set( field, r.suggestion || '' );
					if ( wp.a11y && wp.a11y.speak ) {
						wp.a11y.speak( __( 'Suggestion added to the field. Edit it or undo before saving.', 'seoward' ) );
					}
				} )
				.catch( ( e ) => setError( ( e && e.message ) || __( 'No suggestion this time.', 'seoward' ) ) )
				.finally( () => setBusy( false ) );
		};
		return el(
			'div',
			{ className: 'seoward-suggest' },
			el( Button, {
				variant: 'secondary',
				size: 'small',
				isBusy: busy,
				accessibleWhenDisabled: true,
				disabled: busy,
				'data-seoward-field': 'suggest.' + field,
				onClick: run,
			}, 'title' === field ? __( 'Suggest a title', 'seoward' ) : __( 'Suggest a description', 'seoward' ) ),
			// Always in the page, so screen readers announce what is written into it.
			el( 'span', { className: 'seoward-suggest-error', role: 'status' }, error )
		);
	}

	function MainFields( { s, preview } ) {
		const uid = useInstanceId ? useInstanceId( MainFields ) : 0;
		return el(
			Fragment,
			null,
			el( TextControl, {
				...modern,
				label: __( 'Title', 'seoward' ),
				'data-seoward-field': 'title',
				'aria-describedby': 'seoward-meter-title-' + uid,
				value: s.title,
				placeholder: preview ? preview.template_title : '',
				help: __( 'Leave empty to use the template.', 'seoward' ),
				onChange: ( v ) => s.set( 'title', v ),
			} ),
			el( Meter, { id: 'seoward-meter-title-' + uid, text: preview ? preview.title : '', font: '20px Arial', limit: TITLE_PX } ),
			el( SuggestButton, { s, field: 'title' } ),
			el( TextareaControl, {
				__nextHasNoMarginBottom: true,
				label: __( 'Description', 'seoward' ),
				'data-seoward-field': 'description',
				'aria-describedby': 'seoward-meter-description-' + uid,
				value: s.description,
				placeholder: preview ? preview.template_description : '',
				rows: 4,
				onChange: ( v ) => s.set( 'description', v ),
			} ),
			el( Meter, { id: 'seoward-meter-description-' + uid, text: preview ? preview.description : '', font: '14px Arial', limit: DESCRIPTION_PX } ),
			el( SuggestButton, { s, field: 'description' } ),
			el( SelectControl, {
				...modern,
				label: __( 'Search engines', 'seoward' ),
				'data-seoward-field': 'robots',
				value: s.robots,
				options: [
					{
						value: '',
						label: preview && preview.template_noindex
							? __( 'Default (keep out of search results)', 'seoward' )
							: __( 'Default (show in search results)', 'seoward' ),
					},
					{ value: 'index', label: __( 'Show in search results', 'seoward' ) },
					{ value: 'noindex', label: __( 'Keep out of search results', 'seoward' ) },
				],
				onChange: ( v ) => s.set( 'robots', v ),
			} ),
			el( KeywordField, { s, preview } )
		);
	}

	// Focus keyword: never printed, checked on the server against what the page prints.
	function KeywordField( { s, preview } ) {
		const report = preview && preview.keyword;
		return el(
			'div',
			{ className: 'seoward-keyword' },
			el( TextControl, {
				...modern,
				label: __( 'Focus keyword', 'seoward' ),
				'data-seoward-field': 'keyword',
				value: s.keyword,
				help: s.keyword ? '' : __( 'Optional: the phrase this page should be found for. Only used for the checks below.', 'seoward' ),
				onChange: ( v ) => s.set( 'keyword', v ),
			} ),
			report && s.keyword
				? el(
					'ul',
					{ className: 'seoward-keyword-checks', 'aria-label': __( 'Focus keyword checks', 'seoward' ) },
					report.checks.map( ( check ) => el(
						'li',
						{ key: check.id, className: check.ok ? 'is-ok' : 'is-missing' },
						el( 'span', { 'aria-hidden': true }, check.ok ? '✓ ' : '– ' ),
						el( 'span', { className: 'screen-reader-text' }, check.ok ? __( 'Passed:', 'seoward' ) + ' ' : __( 'Missing:', 'seoward' ) + ' ' ),
						check.label
					) )
				)
				: null
		);
	}

	// The last few saved changes to this page's SEO fields (Seoward_History), newest first.
	function History( { preview } ) {
		const rows = ( preview && preview.history ) || [];
		if ( ! rows.length ) {
			return null;
		}
		const names = {
			title: __( 'Title', 'seoward' ),
			description: __( 'Description', 'seoward' ),
			robots: __( 'Search engines', 'seoward' ),
			nofollow: __( 'Nofollow', 'seoward' ),
			nosnippet: __( 'No snippet', 'seoward' ),
			canonical: __( 'Canonical URL', 'seoward' ),
			share_title: __( 'Share title', 'seoward' ),
			share_description: __( 'Share description', 'seoward' ),
			share_image: __( 'Share image', 'seoward' ),
			keyword: __( 'Focus keyword', 'seoward' ),
			robots_extra: __( 'Extra robots rules', 'seoward' ),
			breadcrumb_title: __( 'Breadcrumb title', 'seoward' ),
			primary_term: __( 'Main category', 'seoward' ),
			schema: __( 'Schema', 'seoward' ),
		};
		return el(
			'div',
			{ className: 'seoward-history' },
			el( 'h3', { className: 'seoward-schema-label' }, __( 'Recent changes', 'seoward' ) ),
			el(
				'ul',
				null,
				rows.map( ( row, i ) => el(
					'li',
					{ key: i },
					el( 'strong', null, names[ row.field ] || row.field ),
					' ',
					sprintf(
						/* translators: 1: date and time, 2: person, 3: previous value. */
						__( '%1$s by %2$s. Was: %3$s', 'seoward' ),
						new Date( row.at ).toLocaleString(),
						row.who || __( 'unknown', 'seoward' ),
						'' === row.old ? __( '(empty, the template)', 'seoward' ) : row.old
					)
				) )
			)
		);
	}

	function AdvancedFields( { s, preview } ) {
		const terms = ( preview && preview.primary_terms ) || [];
		return el(
			Fragment,
			null,
			el( ToggleControl, {
				...modernToggle,
				label: __( 'Ask search engines not to follow links (nofollow)', 'seoward' ),
				checked: s.nofollow,
				onChange: ( v ) => s.set( 'nofollow', v ),
			} ),
			el( ToggleControl, {
				...modernToggle,
				label: __( 'No text snippet in search results or AI answers (nosnippet)', 'seoward' ),
				help: __( 'Search engines show only the title and address. Google also leaves the page out of AI Overviews. Rarely wanted.', 'seoward' ),
				checked: s.nosnippet,
				onChange: ( v ) => s.set( 'nosnippet', v ),
			} ),
			el( TextControl, {
				...modern,
				type: 'url',
				label: __( 'Canonical URL', 'seoward' ),
				'data-seoward-field': 'canonical',
				value: s.canonical,
				placeholder: 'https://',
				help: __( 'Only when this content is a copy of another page.', 'seoward' ),
				onChange: ( v ) => s.set( 'canonical', v ),
			} ),
			el( TextControl, {
				...modern,
				label: __( 'Breadcrumb title', 'seoward' ),
				'data-seoward-field': 'breadcrumb_title',
				value: s.breadcrumb_title,
				help: __( 'A shorter name for this page in breadcrumb trails. Empty uses the title.', 'seoward' ),
				onChange: ( v ) => s.set( 'breadcrumb_title', v ),
			} ),
			terms.length > 1 || s.primary_term
				? el( SelectControl, {
					...modern,
					label: __( 'Main category', 'seoward' ),
					'data-seoward-field': 'primary_term',
					value: s.primary_term,
					options: [ { value: '', label: __( 'Let WordPress choose', 'seoward' ) } ].concat( terms.map( ( term ) => ( { value: term.id, label: term.name } ) ) ),
					help: __( 'Used in breadcrumbs and, where the category is part of the address, in the address. Save the page after changing its categories to see them here.', 'seoward' ),
					onChange: ( v ) => s.set( 'primary_term', v ),
				} )
				: null,
			el( TextControl, {
				...modern,
				label: __( 'Extra robots rules', 'seoward' ),
				'data-seoward-field': 'robots_extra',
				value: s.robots_extra,
				help: __( 'Rarely needed. Google ignores noarchive, and Bing stops reading it for AI in March 2027. Comma-separated: noarchive, noimageindex, notranslate, max-snippet:50, max-video-preview:10, max-image-preview:standard. Anything else is left out when saving.', 'seoward' ),
				onChange: ( v ) => s.set( 'robots_extra', v ),
			} )
		);
	}

	// Schema types and their fields come from PHP (Seoward_Schema_Types::all()).
	const TYPES = cfg.schemaTypes || {};

	function typeLabel( type ) {
		return TYPES[ type ] ? TYPES[ type ].label : type;
	}

	function FaqEditor( { value, onChange } ) {
		const pairs = Array.isArray( value ) ? value : [];
		const update = ( i, key, v ) => onChange( pairs.map( ( pair, j ) => ( j === i ? { ...pair, [ key ]: v } : pair ) ) );
		return el(
			'div',
			{ className: 'seoward-faq' },
			pairs.map( ( pair, i ) =>
				el(
					'div',
					{ className: 'seoward-faq-pair', key: i },
					el( TextControl, {
						...modern,
						label: sprintf( /* translators: %d: question number. */ __( 'Question %d', 'seoward' ), i + 1 ),
						value: pair.q || '',
						onChange: ( v ) => update( i, 'q', v ),
					} ),
					el( TextareaControl, {
						__nextHasNoMarginBottom: true,
						label: sprintf( /* translators: %d: question number. */ __( 'Answer %d', 'seoward' ), i + 1 ),
						value: pair.a || '',
						rows: 3,
						onChange: ( v ) => update( i, 'a', v ),
					} ),
					el( Button, { variant: 'link', isDestructive: true, 'aria-label': sprintf( /* translators: %d: question number. */ __( 'Remove question %d', 'seoward' ), i + 1 ), onClick: () => onChange( pairs.filter( ( p, j ) => j !== i ) ) }, __( 'Remove', 'seoward' ) )
				)
			),
			el( Button, { variant: 'secondary', onClick: () => onChange( pairs.concat( [ { q: '', a: '' } ] ) ) }, __( 'Add a question', 'seoward' ) )
		);
	}

	function SchemaField( { name, field, value, onChange } ) {
		const common = { label: field.label, help: field.help || undefined, 'data-seoward-field': 'schema.' + name };
		switch ( field.input ) {
			case 'faq':
				return el( 'div', { className: 'seoward-schema-field' }, el( 'p', { className: 'seoward-schema-label' }, field.label ), field.help ? el( 'p', { className: 'seoward-schema-help' }, field.help ) : null, el( FaqEditor, { value, onChange } ) );
			case 'lines':
				return el( TextareaControl, { ...common, __nextHasNoMarginBottom: true, rows: 3, value: value || '', placeholder: field.default, onChange } );
			case 'select':
				return el( SelectControl, {
					...common,
					...modern,
					value: value || field.default,
					options: Object.keys( field.options ).map( ( k ) => ( { value: k, label: field.options[ k ] } ) ),
					onChange,
				} );
			default:
				return el( TextControl, {
					...common,
					...modern,
					type: { url: 'url', number: 'number', datetime: 'datetime-local' }[ field.input ] || 'text',
					value: value || '',
					placeholder: field.default,
					onChange,
				} );
		}
	}

	function SchemaTab( { s, preview } ) {
		const schema = s.schema;
		const fallback = preview ? preview.schema_default : '';
		const type = schema.type || fallback;
		const def = TYPES[ type ];
		const setField = ( key, v ) => s.setSchema( { ...schema, fields: { ...schema.fields, [ key ]: v } } );

		let customError = '';
		if ( schema.custom.trim() ) {
			try {
				JSON.parse( schema.custom.trim().replace( /^<script[^>]*>|<\/script>$/gi, '' ) );
			} catch ( e ) {
				customError = __( 'This is not valid JSON, so it will not be saved. Check for a missing comma or quote.', 'seoward' );
			}
		}

		const options = [ { value: '', label: sprintf( /* translators: %s: schema type, such as Blog post. */ __( 'Default for this post type (%s)', 'seoward' ), fallback ? typeLabel( fallback ) : '…' ) } ].concat(
			Object.keys( TYPES ).map( ( k ) => ( {
				value: k,
				label: ( 'page' === TYPES[ k ].kind ? __( 'Page:', 'seoward' ) : __( 'About:', 'seoward' ) ) + ' ' + TYPES[ k ].label,
			} ) )
		);

		const graph = preview && preview.schema;
		return el(
			'div',
			{ className: 'seoward-modal-body seoward-schema-tab' },
			el(
				'div',
				{ className: 'seoward-schema-form' },
				el( SelectControl, {
					...modern,
					label: __( 'What is this page?', 'seoward' ),
					'data-seoward-field': 'schema.type',
					value: schema.type,
					options,
					help: __( '"Page" types describe the page itself. "About" types describe what the page is about (a product, a service, an event) and add it to the page\'s structured data.', 'seoward' ),
					onChange: ( v ) => s.setSchema( { ...schema, type: v } ),
				} ),
				def && def.google
					? el( 'p', { className: 'seoward-schema-google' + ( def.google.shown ? ' is-shown' : '' ) }, def.google.note )
					: null,
				def
					? Object.keys( def.fields ).map( ( name ) =>
						el( SchemaField, { key: name, name, field: def.fields[ name ], value: schema.fields[ name ], onChange: ( v ) => setField( name, v ) } )
					)
					: null,
				el( TextareaControl, {
					__nextHasNoMarginBottom: true,
					label: __( 'Custom JSON-LD (advanced)', 'seoward' ),
					'data-seoward-field': 'schema.custom',
					help: customError || __( 'Extra structured data added to this page, such as a schema.org object you wrote yourself. It joins the page\'s graph; leave out @context. A node with the @id of one SEOWard prints (see the preview) adds to that node. Text can use {seo_title}, {seo_description}, {url} and {featured_image}.', 'seoward' ),
					className: customError ? 'seoward-schema-custom has-error' : 'seoward-schema-custom',
					value: schema.custom,
					rows: 6,
					onChange: ( v ) => s.setSchema( { ...schema, custom: v } ),
				} )
			),
			el(
				'div',
				{ className: 'seoward-schema-output' },
				el( 'h3', { className: 'seoward-schema-label' }, __( 'What this page prints', 'seoward' ) ),
				graph
					? el( 'pre', { className: 'seoward-schema-code', tabIndex: 0, role: 'region', 'aria-label': __( 'Structured data this page prints', 'seoward' ) }, JSON.stringify( graph, null, 2 ) )
					: el( 'p', null, preview ? __( 'Schema is turned off on the SEOWard Schema screen.', 'seoward' ) : __( 'Loading…', 'seoward' ) ),
				cfg.schemaUrl ? el( 'p', null, el( 'a', { href: cfg.schemaUrl }, __( 'Edit who runs the site (site-wide schema)', 'seoward' ) ) ) : null
			)
		);
	}

	// Where a share image comes from, in words.
	function imageSource( source ) {
		return {
			page: __( 'this page\'s share image', 'seoward' ),
			bricks: __( 'the Bricks page settings', 'seoward' ),
			featured: __( 'the featured image', 'seoward' ),
			default: __( 'the default share image (SEOWard Settings)', 'seoward' ),
			logo: __( 'the site logo (small card)', 'seoward' ),
		}[ source ] || source;
	}

	// Roughly how Facebook, LinkedIn and chat apps show a link.
	function ShareCard( { preview } ) {
		const share = preview && preview.share;
		if ( ! share ) {
			return el( 'p', null, __( 'Loading…', 'seoward' ) );
		}
		const host = preview.url ? preview.url.replace( /^https?:\/\//, '' ).split( '/' )[ 0 ] : '';
		return el(
			'div',
			null,
			share.enabled ? null : el( Notice, { status: 'warning', isDismissible: false }, __( 'Social tags are turned off in SEOWard Settings, so nothing here is printed.', 'seoward' ) ),
			el(
				'div',
				{ className: 'seoward-share-card', role: 'group', 'aria-label': __( 'Share preview', 'seoward' ) },
				share.image
					? el( 'img', { className: 'seoward-share-image', src: share.image.url, alt: '' } )
					: el( 'div', { className: 'seoward-share-image is-empty' }, __( 'No image', 'seoward' ) ),
				el(
					'div',
					{ className: 'seoward-share-text' },
					el( 'div', { className: 'seoward-share-host' }, host.toUpperCase() ),
					el( 'div', { className: 'seoward-share-title' }, share.title ),
					share.description ? el( 'div', { className: 'seoward-share-description' }, share.description ) : null
				)
			),
			el(
				'p',
				{ className: 'seoward-schema-help' },
				share.image
					? sprintf(
						/* translators: 1: where the image comes from, 2: width, 3: height. */
						__( 'Image from %1$s%2$s.', 'seoward' ),
						imageSource( share.image.source ),
						share.image.width ? sprintf( ' (%d × %d px)', share.image.width, share.image.height ) : ''
					)
					: __( 'No usable image: add a featured image, a share image, or a default share image in SEOWard Settings.', 'seoward' )
			),
			share.skipped && share.skipped.length
				? el( 'p', { className: 'seoward-schema-help' }, __( 'An AVIF or WebP image with no JPEG or PNG copy was skipped: Facebook cannot show it.', 'seoward' ) )
				: null
		);
	}

	function SocialTab( { s, preview } ) {
		return el(
			'div',
			{ className: 'seoward-modal-body seoward-schema-tab' },
			el(
				'div',
				{ className: 'seoward-schema-form' },
				el( TextControl, {
					...modern,
					label: __( 'Share title', 'seoward' ),
					'data-seoward-field': 'share_title',
					value: s.share_title,
					placeholder: preview ? preview.title : '',
					help: __( 'Leave empty to share the search title. Tokens work here too.', 'seoward' ),
					onChange: ( v ) => s.set( 'share_title', v ),
				} ),
				el( TextareaControl, {
					__nextHasNoMarginBottom: true,
					label: __( 'Share description', 'seoward' ),
					'data-seoward-field': 'share_description',
					value: s.share_description,
					placeholder: preview ? preview.description : '',
					rows: 3,
					help: __( 'Leave empty to share the search description.', 'seoward' ),
					onChange: ( v ) => s.set( 'share_description', v ),
				} ),
				el( TextControl, {
					...modern,
					type: 'url',
					label: __( 'Share image', 'seoward' ),
					'data-seoward-field': 'share_image',
					value: s.share_image,
					placeholder: 'https://',
					help: __( 'A JPEG or PNG, ideally 1200 × 630 px. Leave empty to use the featured image.', 'seoward' ),
					onChange: ( v ) => s.set( 'share_image', v ),
				} ),
				el(
					'div',
					{ className: 'seoward-share-buttons' },
					MediaUpload
						? el(
							MediaUploadCheck,
							null,
							el( MediaUpload, {
								allowedTypes: [ 'image' ],
								onSelect: ( media ) => s.set( 'share_image', media && media.url ? media.url : '' ),
								render: ( { open } ) => el( Button, { variant: 'secondary', onClick: open }, __( 'Choose image', 'seoward' ) ),
							} )
						)
						: null,
					s.share_image ? el( Button, { variant: 'link', isDestructive: true, onClick: () => s.set( 'share_image', '' ) }, __( 'Remove', 'seoward' ) ) : null
				)
			),
			el(
				'div',
				{ className: 'seoward-schema-output' },
				el( 'h3', { className: 'seoward-schema-label' }, __( 'How a shared link looks', 'seoward' ) ),
				el( ShareCard, { preview } )
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * The panel, the toolbar button and the modal
	 * ------------------------------------------------------------------ */

	// Everything for one page: the toolbar sidebar shows it in full, the
	// document panel with the advanced fields folded away.
	function AllOptions( { s, preview, onOpen, foldAdvanced } ) {
		const [ advanced, setAdvanced ] = useState( ! foldAdvanced );
		return el(
			Fragment,
			null,
			el( Standby, { preview } ),
			el( Serp, { preview } ),
			el( MainFields, { s, preview } ),
			foldAdvanced
				? el(
					Button,
					{ variant: 'link', className: 'seoward-advanced-toggle', 'aria-expanded': advanced, onClick: () => setAdvanced( ! advanced ) },
					advanced ? __( 'Hide advanced', 'seoward' ) : __( 'Advanced', 'seoward' )
				)
				: el( 'h3', { className: 'seoward-sidebar-heading' }, __( 'Advanced', 'seoward' ) ),
			advanced ? el( AdvancedFields, { s, preview } ) : null,
			el(
				'p',
				{ className: 'seoward-schema-summary' },
				s.share_title || s.share_description || s.share_image ? __( 'Sharing: customised', 'seoward' ) : __( 'Sharing: same as search', 'seoward' ),
				' ',
				el( Button, { variant: 'link', onClick: () => onOpen( 'social' ), 'data-seoward-field': 'open-social' }, __( 'Edit sharing', 'seoward' ) )
			),
			el(
				'p',
				{ className: 'seoward-schema-summary' },
				/* translators: %s: schema type, such as Blog post. */
				sprintf( __( 'Schema: %s', 'seoward' ), typeLabel( s.schema.type || ( preview ? preview.schema_default : '' ) ) ),
				' ',
				el( Button, { variant: 'link', onClick: () => onOpen( 'schema' ), 'data-seoward-field': 'open-schema' }, __( 'Edit schema', 'seoward' ) )
			),
			el(
				'p',
				{ className: 'seoward-templates-link' },
				el( Button, { variant: 'secondary', onClick: () => onOpen( 'general' ), 'data-seoward-field': 'open-modal' }, __( 'Open larger view', 'seoward' ) )
			),
			cfg.templateUrl
				? el( 'p', { className: 'seoward-templates-link' }, el( 'a', { href: cfg.templateUrl }, __( 'Edit the templates for all pages', 'seoward' ) ) )
				: null
		);
	}

	function SearchPanel( { s, preview, onOpen } ) {
		return el(
			SidePanel,
			{ name: 'seoward', title: __( 'Search appearance', 'seoward' ), className: 'seoward-panel' },
			el( AllOptions, { s, preview, onOpen, foldAdvanced: true } )
		);
	}

	function SeoModal( { s, preview, tab: initialTab, onClose } ) {
		const tabs = [
			{ name: 'general', title: __( 'Search result', 'seoward' ) },
			{ name: 'advanced', title: __( 'Advanced', 'seoward' ) },
			{ name: 'social', title: __( 'Social', 'seoward' ) },
			{ name: 'schema', title: __( 'Schema', 'seoward' ) },
		];
		return el(
			Modal,
			{ title: __( 'SEOWard: search appearance', 'seoward' ), onRequestClose: onClose, className: 'seoward-modal', size: 'large' },
			el( Standby, { preview } ),
			el( TabPanel, { className: 'seoward-tabs', tabs, initialTabName: initialTab }, ( tab ) => {
				if ( 'advanced' === tab.name ) {
					return el( 'div', { className: 'seoward-modal-body' }, el( AdvancedFields, { s, preview } ), el( History, { preview } ) );
				}
				if ( 'schema' === tab.name ) {
					return el( SchemaTab, { s, preview } );
				}
				if ( 'social' === tab.name ) {
					return el( SocialTab, { s, preview } );
				}
				return el(
					'div',
					{ className: 'seoward-modal-body seoward-modal-general' },
					el( 'div', { className: 'seoward-modal-fields' }, el( MainFields, { s, preview } ) ),
					el( 'div', { className: 'seoward-modal-preview' }, el( Serp, { preview } ) )
				);
			} ),
			el(
				'div',
				{ className: 'seoward-modal-foot' },
				el( 'span', null, __( 'Changes are saved with the page when you press Save or Update.', 'seoward' ) ),
				el( Button, { variant: 'primary', onClick: onClose }, __( 'Done', 'seoward' ) )
			)
		);
	}

	// The stored schema JSON as { type, fields, custom }.
	function parseSchema( json ) {
		let value = {};
		try {
			value = json ? JSON.parse( json ) : {};
		} catch ( e ) {}
		return {
			type: typeof value.type === 'string' ? value.type : '',
			fields: value.fields && typeof value.fields === 'object' && ! Array.isArray( value.fields ) ? value.fields : {},
			custom: typeof value.custom === 'string' ? value.custom : '',
		};
	}

	function Seoward() {
		const { postType, postId, postTitle, excerpt, blocks } = useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			return {
				postType: editor.getCurrentPostType(),
				postId: editor.getCurrentPostId(),
				postTitle: editor.getEditedPostAttribute( 'title' ),
				excerpt: editor.getEditedPostAttribute( 'excerpt' ),
				blocks: select( 'core/block-editor' ).getBlocks(), // Changes on every content edit; only used to refresh the preview.
			};
		}, [] );
		const [ meta, setMeta ] = useEntityProp( 'postType', postType, 'meta', postId );
		const [ open, setOpen ] = useState( '' ); // '' closed, else the tab to open on.

		const m = meta || {};
		const s = {
			title: m[ P + 'title' ] || '',
			description: m[ P + 'description' ] || '',
			robots: m[ P + 'robots' ] || '',
			nofollow: !! m[ P + 'nofollow' ],
			nosnippet: !! m[ P + 'nosnippet' ],
			canonical: m[ P + 'canonical' ] || '',
			share_title: m[ P + 'share_title' ] || '',
			share_description: m[ P + 'share_description' ] || '',
			share_image: m[ P + 'share_image' ] || '',
			keyword: m[ P + 'keyword' ] || '',
			robots_extra: m[ P + 'robots_extra' ] || '',
			breadcrumb_title: m[ P + 'breadcrumb_title' ] || '',
			primary_term: m[ P + 'primary_term' ] || '',
			set: ( key, value ) => setMeta( { [ P + key ]: value } ), // Meta edits merge, so a late reply (AI suggest) never reverts other fields.
			schema: parseSchema( m[ P + 'schema' ] ),
			setSchema: ( value ) => setMeta( { [ P + 'schema' ]: JSON.stringify( value ) } ),
		};

		const blocksRef = useRef( 0 );
		const lastBlocks = useRef( blocks );
		if ( lastBlocks.current !== blocks ) {
			lastBlocks.current = blocks;
			blocksRef.current++;
		}

		const preview = usePreview( postId, { postTitle, excerpt, title: s.title, description: s.description, robots: s.robots, schema: m[ P + 'schema' ] || '', shareTitle: s.share_title, shareDescription: s.share_description, shareImage: s.share_image, keyword: s.keyword, edits: blocksRef.current } );

		if ( ! meta ) {
			return null; // This post type does not expose meta over REST.
		}

		return el(
			Fragment,
			null,
			PluginSidebar
				? el(
					PluginSidebar,
					{ name: 'seoward-sidebar', title: __( 'SEOWard', 'seoward' ), icon, className: 'seoward-sidebar' },
					el( 'div', { className: 'seoward-sidebar-body' }, el( AllOptions, { s, preview, onOpen: setOpen } ) )
				)
				: null,
			SidePanel ? el( SearchPanel, { s, preview, onOpen: setOpen } ) : null,
			open ? el( SeoModal, { s, preview, tab: open, onClose: () => setOpen( '' ) } ) : null
		);
	}

	registerPlugin( 'seoward', { render: Seoward } );
}( window.wp, window.seowardEditor || {} ) );
