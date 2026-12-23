/**
 * SEOWard Breadcrumbs block: the editor shows a sample trail; the page shows
 * the real one (rendered in PHP by Seoward_Breadcrumbs). Plain ES2018 on wp.* globals, no build step.
 */
( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { useBlockProps, InspectorControls } = wp.blockEditor;
	const { PanelBody, TextControl, ToggleControl } = wp.components;
	const { __ } = wp.i18n;

	registerBlockType( 'seoward/breadcrumbs', {
		apiVersion: 3,
		title: __( 'SEOWard Breadcrumbs', 'seoward' ),
		edit( { attributes, setAttributes } ) {
			const sep = attributes.separator || '›';
			const parts = [ __( 'Home', 'seoward' ), __( 'Section', 'seoward' ) ];
			if ( attributes.showCurrent ) {
				parts.push( __( 'This page', 'seoward' ) );
			}
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Breadcrumbs', 'seoward' ) },
						el( TextControl, {
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
							label: __( 'Separator', 'seoward' ),
							value: attributes.separator,
							onChange: ( v ) => setAttributes( { separator: v } ),
						} ),
						el( ToggleControl, {
							__nextHasNoMarginBottom: true,
							label: __( 'Show the current page at the end', 'seoward' ),
							checked: attributes.showCurrent,
							onChange: ( v ) => setAttributes( { showCurrent: v } ),
						} )
					)
				),
				el(
					'nav',
					useBlockProps( { className: 'seoward-breadcrumbs', 'aria-label': __( 'Breadcrumb (sample)', 'seoward' ) } ),
					parts.map( ( part, i ) => el(
						Fragment,
						{ key: i },
						i ? el( 'span', { 'aria-hidden': true }, ' ' + sep + ' ' ) : null,
						// A sample, so no real links (no dead tab stops in the editor canvas).
						el( 'span', { style: i < parts.length - 1 || ! attributes.showCurrent ? { textDecoration: 'underline' } : undefined }, part )
					) )
				)
			);
		},
		save: () => null,
	} );
}( window.wp ) );
