/**
 * WezaPay pour WooCommerce : moyen de paiement du tunnel de commande en blocs.
 * JavaScript simple, sans étape de compilation.
 */
( function () {
	'use strict';

	if ( ! window.wc || ! window.wc.wcBlocksRegistry || ! window.wp || ! window.wp.element ) {
		return;
	}

	var registry = window.wc.wcBlocksRegistry;
	var createElement = window.wp.element.createElement;
	var getSetting = window.wc.wcSettings && window.wc.wcSettings.getSetting
		? window.wc.wcSettings.getSetting
		: function () { return {}; };
	var decode = window.wp.htmlEntities && window.wp.htmlEntities.decodeEntities
		? window.wp.htmlEntities.decodeEntities
		: function ( text ) { return text; };

	var settings = getSetting( 'wezapay_data', {} );
	var title = decode( settings.title || 'Mobile Money (WezaPay)' );
	var description = decode( settings.description || '' );

	// Description affichée quand le client choisit WezaPay.
	var Content = function () {
		return description ? createElement( 'p', null, description ) : null;
	};

	// Libellé du moyen de paiement.
	var Label = function ( props ) {
		var PaymentMethodLabel = props && props.components && props.components.PaymentMethodLabel;
		return PaymentMethodLabel
			? createElement( PaymentMethodLabel, { text: title } )
			: createElement( 'span', null, title );
	};

	registry.registerPaymentMethod( {
		name: 'wezapay',
		label: createElement( Label, null ),
		content: createElement( Content, null ),
		edit: createElement( Content, null ),
		canMakePayment: function () {
			return true;
		},
		ariaLabel: title,
		supports: {
			features: settings.supports || [ 'products' ]
		}
	} );
} )();
