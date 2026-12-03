/**
 * Karuhun QRIS admin interactions.
 */
( function () {
	'use strict';

	var config = window.DQrisAdmin || {};
	var messages = config.messages || {};

	function post( action, data ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce', config.nonce || '' );

		Object.keys( data || {} ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );

		return fetch( config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
		} ).then( function ( response ) {
			return response.json();
		} );
	}

	function toggleField( selector ) {
		var field = document.querySelector( selector );

		if ( ! field ) {
			return;
		}

		field.type = 'password' === field.type ? 'text' : 'password';
	}

	function copyValue( selector ) {
		var field = document.querySelector( selector );

		if ( ! field ) {
			return;
		}

		var value = field.value || field.textContent || '';

		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( value ).then( function () {
				flashCopied( field );
			} );
			return;
		}

		field.select();
		document.execCommand( 'copy' );
		flashCopied( field );
	}

	function flashCopied( element ) {
		var original = element.getAttribute( 'data-original-label' );

		if ( ! element.dataset ) {
			return;
		}

		if ( element.tagName === 'BUTTON' ) {
			if ( ! original ) {
				element.setAttribute( 'data-original-label', element.textContent );
			}

			element.textContent = messages.copied || 'Tersalin';

			window.setTimeout( function () {
				element.textContent = original || messages.copy || 'Salin';
			}, 1500 );
		}
	}

	function statusClass( status ) {
		if ( status === 'valid' || status === 'configured' ) {
			return 'is-success';
		}

		if ( status === 'invalid' ) {
			return 'is-error';
		}

		if ( [ 'not_set', 'not_configured', 'incomplete', 'expired' ].indexOf( status ) !== -1 ) {
			return 'is-warning';
		}

		return 'is-neutral';
	}

	function statusLabel( status ) {
		var labels = {
			valid: 'Sesi valid',
			invalid: 'Sesi tidak valid',
			not_set: 'Belum diatur',
			not_configured: 'Belum dikonfigurasi',
			configured: 'Siap',
			incomplete: 'Belum lengkap',
			expired: 'Kedaluwarsa',
		};

		return labels[ status ] || status;
	}

	function updateSessionBadge( selector, data ) {
		var badge = document.querySelector( '[data-dqris-session-status="' + selector + '"]' );

		if ( ! badge ) {
			return;
		}

		badge.textContent = statusLabel( data.token_status );
		badge.className = 'dqris-badge ' + statusClass( data.token_status );
	}

	function checkSession( button ) {
		var selector = button.getAttribute( 'data-selector' );
		var cell = button.closest( 'td' );

		if ( ! selector ) {
			return Promise.resolve();
		}

		button.disabled = true;
		button.textContent = messages.checking || 'Mengecek…';

		return post( 'dqris_check_session', { selector: selector } )
			.then( function ( result ) {
				if ( ! result || ! result.success ) {
					throw new Error( result && result.data && result.data.message ? result.data.message : messages.error );
				}

				updateSessionBadge( selector, result.data );

				if ( cell ) {
					var note = cell.querySelector( '.dqris-session-message' );

					if ( ! note ) {
						note = document.createElement( 'span' );
						note.className = 'dqris-session-message';
						cell.appendChild( note );
					}

					note.textContent = result.data.message || '';
				}
			} )
			.catch( function ( error ) {
				window.alert( error.message || messages.error || 'Terjadi kesalahan.' );
			} )
			.finally( function () {
				button.disabled = false;
				button.textContent = 'Cek Sesi';
			} );
	}

	document.addEventListener( 'click', function ( event ) {
		var toggle = event.target.closest( '[data-dqris-toggle]' );

		if ( toggle ) {
			event.preventDefault();
			toggleField( toggle.getAttribute( 'data-dqris-toggle' ) );
			return;
		}

		var copy = event.target.closest( '[data-dqris-copy]' );

		if ( copy ) {
			event.preventDefault();
			copyValue( copy.getAttribute( 'data-dqris-copy' ) );
			return;
		}

		var session = event.target.closest( '.dqris-check-session' );

		if ( session ) {
			event.preventDefault();
			checkSession( session );
			return;
		}

		if ( event.target.closest( '#dqris-check-all-sessions' ) ) {
			event.preventDefault();
			checkAllSessions( event.target.closest( '#dqris-check-all-sessions' ) );
			return;
		}

		if ( event.target.closest( '#dqris-refresh-account' ) ) {
			event.preventDefault();
			refreshAccount( event.target.closest( '#dqris-refresh-account' ) );
			return;
		}

		if ( event.target.closest( '#dqris-test-connection' ) ) {
			event.preventDefault();
			testConnection( event.target.closest( '#dqris-test-connection' ) );
		}
	} );

	function checkAllSessions( button ) {
		button.disabled = true;
		button.textContent = messages.checking || 'Mengecek…';

		post( 'dqris_check_all_sessions', {} )
			.then( function ( result ) {
				if ( ! result || ! result.success ) {
					throw new Error( result && result.data && result.data.message ? result.data.message : messages.error );
				}

				var sessions = result.data.sessions || {};

				Object.keys( sessions ).forEach( function ( selector ) {
					updateSessionBadge( selector, sessions[ selector ] );
				} );
			} )
			.catch( function ( error ) {
				window.alert( error.message || messages.error || 'Terjadi kesalahan.' );
			} )
			.finally( function () {
				button.disabled = false;
				button.textContent = 'Cek Semua Sesi';
			} );
	}

	function refreshAccount( button ) {
		button.disabled = true;
		button.textContent = messages.refreshing || 'Memuat ulang…';

		post( 'dqris_refresh_account', {} )
			.then( function ( result ) {
				if ( ! result || ! result.success ) {
					throw new Error( result && result.data && result.data.message ? result.data.message : messages.error );
				}

				window.location.reload();
			} )
			.catch( function ( error ) {
				window.alert( error.message || messages.error || 'Terjadi kesalahan.' );
				button.disabled = false;
				button.textContent = 'Refresh';
			} );
	}

	function testConnection( button ) {
		var target = document.getElementById( 'dqris-test-result' );
		var keyField = document.getElementById( 'dqris-api-key' );
		var baseField = document.querySelector( 'input[name="dqris_settings[base_url]"]' );

		button.disabled = true;

		if ( target ) {
			target.className = 'dqris-inline-result';
			target.textContent = messages.checking || 'Mengecek…';
		}

		post( 'dqris_test_connection', {
			api_key: keyField ? keyField.value : '',
			base_url: baseField ? baseField.value : '',
		} )
			.then( function ( result ) {
				if ( ! result || ! result.success ) {
					throw new Error( result && result.data && result.data.message ? result.data.message : messages.error );
				}

				var data = result.data || {};
				var text = data.message || 'Koneksi berhasil.';

				if ( data.balance ) {
					text += ' Saldo: ' + data.balance + '.';
				}

				if ( data.provider ) {
					text += ' Provider: ' + data.provider + '.';
				}

				if ( target ) {
					target.className = 'dqris-inline-result is-success';
					target.textContent = text;
				}
			} )
			.catch( function ( error ) {
				if ( target ) {
					target.className = 'dqris-inline-result is-error';
					target.textContent = error.message || messages.error || 'Terjadi kesalahan.';
				}
			} )
			.finally( function () {
				button.disabled = false;
			} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( '.dqris-check-session[data-auto="1"]' ).forEach( function ( button ) {
			checkSession( button );
		} );
	} );
} )();
