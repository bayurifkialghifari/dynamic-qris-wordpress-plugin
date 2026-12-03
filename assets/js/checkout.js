/**
 * Dynamic QRIS front-end checkout behaviour.
 */
( function () {
	'use strict';

	function uniqueId() {
		if ( window.crypto && typeof window.crypto.randomUUID === 'function' ) {
			return window.crypto.randomUUID();
		}

		var bytes = new Uint8Array( 16 );

		if ( window.crypto && typeof window.crypto.getRandomValues === 'function' ) {
			window.crypto.getRandomValues( bytes );
		} else {
			for ( var i = 0; i < bytes.length; i++ ) {
				bytes[ i ] = Math.floor( Math.random() * 256 );
			}
		}

		return Array.prototype.map
			.call( bytes, function ( byte ) {
				return ( '0' + byte.toString( 16 ) ).slice( -2 );
			} )
			.join( '' );
	}

	function setupForm( form ) {
		var button = form.querySelector( 'button[type="submit"]' );
		var idField = form.querySelector( 'input[name="dqris_checkout_id"]' );
		var jsField = form.querySelector( 'input[name="dqris_js"]' );

		if ( idField ) {
			idField.value = uniqueId();
		}

		if ( jsField ) {
			jsField.value = '1';
		}

		form.addEventListener( 'submit', function () {
			if ( ! button ) {
				return;
			}

			if ( typeof form.checkValidity === 'function' && ! form.checkValidity() ) {
				return;
			}

			button.disabled = true;
			button.setAttribute( 'aria-busy', 'true' );
			button.textContent = 'Menyiapkan pembayaran…';
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( '.dqris-checkout__form' ).forEach( setupForm );
	} );
} )();
