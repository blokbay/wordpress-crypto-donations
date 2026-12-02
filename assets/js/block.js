/**
 * Blokbay Crypto Donations: editor of the "Crypto donate button" block. The preview is rendered by the server (same HTML as on the
 * page); translated labels come from window.blokbayDonationsBlock, printed by the plugin.
 *
 * @package Blokbay_Donations
 */
( function ( wp ) {
	'use strict';
	if ( ! wp || ! wp.blocks || ! wp.element ) {
		return;
	}
	var el = wp.element.createElement;
	var be = wp.blockEditor;
	var c = wp.components;
	var SSR = wp.serverSideRender;
	var data = window.blokbayDonationsBlock || { l10n: {}, currencies: [ 'USD' ], defaults: {} };
	var t = data.l10n;
	wp.blocks.registerBlockType( 'blokbay/donate-button', {
		edit: function ( props ) {
			var a = props.attributes;
			var set = function ( key ) {
				return function ( v ) {
					var o = {};
					o[ key ] = v;
					props.setAttributes( o );
				};
			};
			var currencies = [ { label: '(' + ( data.defaults.currency || 'USD' ) + ')', value: '' } ].concat(
				data.currencies.map( function ( code ) {
					return { label: code, value: code };
				} )
			);
			return el(
				'div',
				be.useBlockProps(),
				el(
					be.InspectorControls,
					null,
					el(
						c.PanelBody,
						{ title: t.settings, initialOpen: true },
						el( c.TextControl, { label: t.title, value: a.title, onChange: set( 'title' ) } ),
						el( c.TextControl, { label: t.amounts, help: t.useDefault, placeholder: data.defaults.amounts || '', value: a.amounts, onChange: set( 'amounts' ) } ),
						el( c.SelectControl, { label: t.currency, value: a.currency, options: currencies, onChange: set( 'currency' ) } ),
						el( c.ToggleControl, { label: t.custom, checked: !! a.allowCustom, onChange: set( 'allowCustom' ) } ),
						el( c.TextControl, { label: t.purpose, help: t.purposeHelp, value: a.purpose, onChange: set( 'purpose' ) } ),
						el( c.TextControl, { label: t.button, value: a.buttonText, onChange: set( 'buttonText' ) } )
					)
				),
				data.ready ? null : el( c.Notice, { status: 'warning', isDismissible: false }, t.notReady ),
				el( SSR, { block: 'blokbay/donate-button', attributes: a } )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
