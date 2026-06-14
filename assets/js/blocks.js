( function () {
	'use strict';

	var settings = window.wc.wcSettings.getSetting( 'inter_pix_data', {} );
	var registerPaymentMethod = window.wc.wcBlocksRegistry.registerPaymentMethod;
	var createElement = window.wp.element.createElement;
	var decodeEntities = window.wp.htmlEntities.decodeEntities;
	var title = decodeEntities( settings.title || 'Pix' );
	var description = decodeEntities( settings.description || 'Pague com Pix usando QR Code ou Pix Copia e Cola.' );

	registerPaymentMethod( {
		name: 'inter_pix',
		label: createElement( 'span', null, title ),
		ariaLabel: title,
		content: createElement( 'div', null, description ),
		edit: createElement( 'div', null, description ),
		canMakePayment: function () {
			return true;
		},
		supports: {
			features: settings.supports || [ 'products' ]
		}
	} );
}() );

