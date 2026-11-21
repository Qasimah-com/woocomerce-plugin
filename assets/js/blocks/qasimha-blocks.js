( function () {
	'use strict';

	if ( ! window.wc || ! window.wc.wcBlocksRegistry || ! window.wc.wcSettings || ! window.wp || ! window.wp.element ) {
		return;
	}

	var registerPaymentMethod = window.wc.wcBlocksRegistry.registerPaymentMethod;
	var getSetting = window.wc.wcSettings.getSetting;
	var createElement = window.wp.element.createElement;
	var decodeEntities = window.wp.htmlEntities ? window.wp.htmlEntities.decodeEntities : function ( s ) { return s; };

	var settings = getSetting( 'qasimha_data', {} );
	var title = decodeEntities( settings.title || 'Qasimha' );
	var description = decodeEntities( settings.description || '' );

	function Content() {
		var children = [];
		if ( description ) {
			children.push( createElement( 'p', { key: 'description' }, description ) );
		}
		if ( settings.showWidget ) {
			children.push( createElement( 'qasimha-widget', { key: 'snippet', type: 'card-snippet' } ) );
		}
		return createElement( 'div', { className: 'qasimha-blocks-content' }, children );
	}

	function withinLimits( cartTotals ) {
		if ( ! cartTotals || typeof cartTotals.total_price === 'undefined' ) {
			return true;
		}
		var minor = parseInt( cartTotals.total_price, 10 );
		if ( isNaN( minor ) ) {
			return true;
		}
		if ( typeof settings.minAmount === 'number' && minor < settings.minAmount ) {
			return false;
		}
		if ( typeof settings.maxAmount === 'number' && minor > settings.maxAmount ) {
			return false;
		}
		return true;
	}

	registerPaymentMethod( {
		name: 'qasimha',
		label: createElement( 'span', { className: 'qasimha-blocks-label' }, title ),
		ariaLabel: title,
		content: createElement( Content, null ),
		edit: createElement( Content, null ),
		canMakePayment: function ( data ) {
			return withinLimits( data && data.cartTotals );
		},
		supports: {
			features: Array.isArray( settings.supports ) ? settings.supports : [ 'products' ]
		}
	} );
}() );
