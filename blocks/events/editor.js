/**
 * «Eventi Smappo» in the block editor: the same cards as on the site (drawn by the server), with the look and the
 * number of events in the sidebar. Plain JavaScript, no build step.
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var RangeControl = wp.components.RangeControl;
	var ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( 'smappo-event-management/events', {
		edit: function ( props ) {
			var attributes = props.attributes;
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Show the events', 'smappo-event-management' ) },
						el( SelectControl, {
							label: __( 'Look', 'smappo-event-management' ),
							value: attributes.layout,
							options: [
								{ label: __( 'As in the settings', 'smappo-event-management' ), value: '' },
								{ label: __( 'Grid', 'smappo-event-management' ), value: 'grid' },
								{ label: __( 'List', 'smappo-event-management' ), value: 'list' },
							],
							onChange: function ( value ) {
								props.setAttributes( { layout: value } );
							},
						} ),
						el( RangeControl, {
							label: __( 'Events to show', 'smappo-event-management' ),
							help: __( '0: as in the settings.', 'smappo-event-management' ),
							value: attributes.count,
							min: 0,
							max: 24,
							onChange: function ( value ) {
								props.setAttributes( { count: value || 0 } );
							},
						} )
					)
				),
				el( ServerSideRender, { block: 'smappo-event-management/events', attributes: attributes } )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
