( function () {
	'use strict';

	function copyText( text, button ) {
		var onSuccess = function () {
			var original = button.textContent;
			button.textContent = 'Código Pix copiado';
			window.setTimeout( function () {
				button.textContent = original;
			}, 2200 );
		};

		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( text ).then( onSuccess );
			return;
		}

		var textarea = document.createElement( 'textarea' );
		textarea.value = text;
		textarea.setAttribute( 'readonly', 'readonly' );
		textarea.style.position = 'fixed';
		textarea.style.opacity = '0';
		document.body.appendChild( textarea );
		textarea.select();
		document.execCommand( 'copy' );
		document.body.removeChild( textarea );
		onSuccess();
	}

	function pollStatus( box ) {
		var statusNode = box.querySelector( '.wcip-pix-box__status' );
		var statusUrl = box.getAttribute( 'data-status-url' );
		if ( ! statusNode || ! statusUrl ) {
			return;
		}

		var timer = window.setInterval( function () {
			window.fetch( statusUrl, { credentials: 'same-origin' } )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( data ) {
					if ( data.label ) {
						statusNode.textContent = data.label;
					}
					if ( 'paid' === data.status || 'expired' === data.status ) {
						box.classList.add( 'wcip-pix-box--' + data.status );
						window.clearInterval( timer );
					}
				} )
				.catch( function () {} );
		}, 15000 );
	}

	function initBox( box ) {
		if ( box.getAttribute( 'data-wcip-ready' ) ) {
			return;
		}

		var code = box.getAttribute( 'data-pix-code' );
		var canvas = box.querySelector( '.wcip-pix-box__canvas' );
		var button = box.querySelector( '.wcip-pix-box__copy' );

		if ( code && canvas && window.QRious ) {
			new window.QRious( {
				element: canvas,
				value: code,
				size: 220,
				level: 'M'
			} );
		}

		if ( code && button ) {
			button.addEventListener( 'click', function () {
				copyText( code, button );
			} );
		}

		box.setAttribute( 'data-wcip-ready', 'yes' );
		pollStatus( box );
	}

	function init() {
		document.querySelectorAll( '.wcip-pix-box' ).forEach( initBox );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );

