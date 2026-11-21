( function () {
	'use strict';

	var config = window.qasimhaAdmin || {};
	var button = document.getElementById( 'qasimha-test-connection' );
	var result = document.getElementById( 'qasimha-test-connection-result' );
	if ( ! button || ! result || ! config.ajaxUrl ) {
		return;
	}

	button.addEventListener( 'click', function () {
		button.disabled = true;
		result.textContent = config.testing || '';
		result.className = 'description';

		var body = new URLSearchParams();
		body.append( 'action', config.action );
		body.append( 'nonce', button.getAttribute( 'data-nonce' ) || '' );

		window.fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		} ).then( function ( response ) {
			return response.json();
		} ).then( function ( payload ) {
			var message = payload && payload.data && payload.data.message ? payload.data.message : '';
			if ( payload && payload.success ) {
				result.textContent = message;
				result.className = 'description qasimha-ok';
			} else {
				result.textContent = ( config.failed || '' ) + ' ' + message;
				result.className = 'description qasimha-error';
			}
		} ).catch( function () {
			result.textContent = config.failed || '';
			result.className = 'description qasimha-error';
		} ).finally( function () {
			button.disabled = false;
		} );
	} );
}() );
