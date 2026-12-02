/**
 * Blokbay Crypto Donations: registers the "Crypto (Blokbay)" gateway in GiveWP forms built with the visual form builder.
 * Offsite gateway: no fields, only the text given by formSettings(); GiveWP sends the donor to the Blokbay payment page.
 *
 * @package Blokbay_Donations
 */
( function () {
	'use strict';
	var R = window.React || ( window.wp && window.wp.element );
	if ( ! window.givewp || ! window.givewp.gateways || ! R ) {
		return;
	}
	var el = R.createElement;
	var gateway = {
		id: 'blokbay',
		Fields: function () {
			var s = gateway.settings || {};
			return el( 'p', { className: 'givewp-blokbay-message' }, s.message || '' );
		}
	};
	window.givewp.gateways.register( gateway );
}() );
