/**
 * Dynamic QRIS front-end checkout behaviour.
 */
( function () {
	'use strict';

	function setupForm( form ) {
		var button = form.querySelector( 'button[type="submit"]' );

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
