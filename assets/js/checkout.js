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

	function refreshNonce( form ) {
		var config = window.DQrisCheckout;
		var field = form.querySelector( 'input[name="dqris_nonce"]' );

		if ( ! field || ! config || ! config.ajaxUrl || typeof window.fetch !== 'function' ) {
			return Promise.resolve();
		}

		var body = 'action=' + encodeURIComponent( config.nonceAction );

		return window
			.fetch( config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				},
				body: body,
			} )
			.then( function ( response ) {
				return response.ok ? response.json() : null;
			} )
			.then( function ( result ) {
				if ( result && result.success && result.data && result.data.nonce ) {
					field.value = result.data.nonce;
				}
			} )
			.catch( function () {} );
	}

	function setupForm( form ) {
		var button = form.querySelector( 'button[type="submit"]' );
		var idField = form.querySelector( 'input[name="dqris_checkout_id"]' );
		var jsField = form.querySelector( 'input[name="dqris_js"]' );
		var nonceFresh = false;
		var noncePending = false;
		var nonceReady = refreshNonce( form );

		nonceReady.then( function () {
			nonceFresh = true;
		} );

		if ( idField ) {
			idField.value = uniqueId();
		}

		if ( jsField ) {
			jsField.value = '1';
		}

		form.addEventListener( 'submit', function ( event ) {
			if ( ! nonceFresh ) {
				event.preventDefault();

				if ( noncePending ) {
					return;
				}

				noncePending = true;

				if ( button ) {
					button.disabled = true;
					button.setAttribute( 'aria-busy', 'true' );
					button.textContent = 'Menyiapkan pembayaran…';
				}

				nonceReady.then( function () {
					noncePending = false;

					if ( button ) {
						button.disabled = false;
						button.removeAttribute( 'aria-busy' );
					}

					if ( typeof form.requestSubmit === 'function' ) {
						form.requestSubmit();
					} else {
						form.submit();
					}
				} );

				return;
			}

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
