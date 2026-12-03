/**
 * Karuhun QRIS front-end checkout behaviour.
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
		var buttonText = button ? button.textContent : '';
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

			// The form posts to a new tab, so the original page stays open.
			// Re-enable the button so the buyer can retry if the tab failed.
			window.setTimeout( function () {
				button.disabled = false;
				button.removeAttribute( 'aria-busy' );
				button.textContent = buttonText;
			}, 4000 );
		} );
	}

	function getQueryParam( url, name ) {
		var anchor = document.createElement( 'a' );
		anchor.href = url;

		var match = anchor.search.match( new RegExp( '[?&]' + name + '=([^&]*)' ) );

		if ( ! match ) {
			return '';
		}

		try {
			return decodeURIComponent( match[ 1 ].replace( /\+/g, ' ' ) );
		} catch ( error ) {
			return '';
		}
	}

	/*
	 * WooCommerce submits checkout over AJAX and then redirects the current
	 * tab. For Karuhun QRIS we redirect to a small local page that opens the
	 * gateway in a new tab, then move the current tab to the order-received
	 * page so the store stays open.
	 */
	function setupWooCommerce() {
		if ( ! window.jQuery ) {
			return;
		}

		var $ = window.jQuery;

		$( function () {
			$( 'form.checkout' ).on( 'checkout_place_order_success', function ( event, result ) {
				if ( ! result || ! result.redirect || result.redirect.indexOf( 'dqris_pay=' ) === -1 ) {
					return;
				}

				var paymentUrl = getQueryParam( result.redirect, 'dqris_link' );
				var returnUrl = getQueryParam( result.redirect, 'dqris_return' );

				if ( ! paymentUrl ) {
					return;
				}

				var newTab = null;

				try {
					newTab = window.open( paymentUrl, '_blank' );
				} catch ( error ) {
					newTab = null;
				}

				if ( newTab ) {
					try {
						newTab.opener = null;
					} catch ( error ) {}

					window.location.href = returnUrl || result.redirect;
				} else {
					// Popup blocked: fall back to the local page with a button.
					window.location.href = result.redirect;
				}

				return false;
			} );
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( '.dqris-checkout__form' ).forEach( setupForm );
		setupWooCommerce();
	} );
} )();
