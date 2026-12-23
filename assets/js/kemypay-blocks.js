/**
 * KemyPay in the WooCommerce Checkout block. No build step: it uses the globals of WordPress and WooCommerce.
 */
( function () {
	'use strict';

	var registry = window.wc && window.wc.wcBlocksRegistry;
	var settingsApi = window.wc && window.wc.wcSettings;
	var element = window.wp && window.wp.element;
	if ( ! registry || ! settingsApi || ! element ) {
		return;
	}

	var el = element.createElement;
	var __ = window.wp.i18n ? window.wp.i18n.__ : function ( text ) { return text; };
	var decode = window.wp.htmlEntities ? window.wp.htmlEntities.decodeEntities : function ( text ) { return text; };
	var settings = settingsApi.getSetting( 'kemypay_data', {} );
	var title = decode( settings.title || __( 'Crypto or mobile money', 'kemypay-for-woocommerce' ) );
	var methods = settings.methods && settings.methods.length ? settings.methods : [ 'crypto', 'mobile_money' ];

	var badgeStyle = {
		display: 'inline-block',
		padding: '2px 8px',
		marginRight: '6px',
		borderRadius: '999px',
		border: '1px solid currentColor',
		fontSize: '12px',
		lineHeight: '18px',
		opacity: 0.8
	};

	function Content() {
		var badges = [];
		if ( methods.indexOf( 'crypto' ) !== -1 ) {
			badges.push( el( 'span', { key: 'crypto', style: badgeStyle }, __( 'Crypto', 'kemypay-for-woocommerce' ) ) );
		}
		if ( methods.indexOf( 'mobile_money' ) !== -1 ) {
			badges.push( el( 'span', { key: 'mm', style: badgeStyle }, __( 'Mobile money', 'kemypay-for-woocommerce' ) ) );
		}
		return el(
			'div',
			{ className: 'kemypay-blocks-description' },
			el( 'p', { style: { margin: '0 0 8px' } }, decode( settings.description || '' ) ),
			el( 'div', null, badges ),
			settings.testmode
				? el( 'p', { style: { margin: '8px 0 0', fontSize: '12px', opacity: 0.7 } }, __( 'Test mode: no real money moves.', 'kemypay-for-woocommerce' ) )
				: null
		);
	}

	function Label( props ) {
		var PaymentMethodLabel = props.components && props.components.PaymentMethodLabel;
		return PaymentMethodLabel ? el( PaymentMethodLabel, { text: title } ) : el( 'span', null, title );
	}

	registry.registerPaymentMethod( {
		name: 'kemypay',
		label: el( Label, null ),
		content: el( Content, null ),
		edit: el( Content, null ),
		canMakePayment: function () {
			return true;
		},
		ariaLabel: title,
		supports: {
			features: settings.supports || [ 'products' ]
		}
	} );
}() );
