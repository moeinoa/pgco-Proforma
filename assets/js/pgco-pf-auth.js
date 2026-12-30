/**
 * PGCO Proforma — Vanilla JS OTP Authentication (no jQuery).
 */
( function () {
	'use strict';

	if ( typeof PGCO_PF_AUTH === 'undefined' ) {
		return;
	}

	var cfg = PGCO_PF_AUTH;
	var currentMobile = '';
	var timerId = null;

	function toEnglishDigits( str ) {
		return String( str )
			.replace( /[۰-۹]/g, function ( ch ) { return String( ch.charCodeAt( 0 ) - 0x06F0 ); } )
			.replace( /[٠-٩]/g, function ( ch ) { return String( ch.charCodeAt( 0 ) - 0x0660 ); } );
	}

	function refreshNonce() {
		return fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: new URLSearchParams( { action: 'pgco_pf_auth_refresh_nonce' } ).toString(),
		} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( res && res.success && res.data && res.data.nonce ) {
					cfg.nonce = res.data.nonce;
				}
			} );
	}

	function postAjax( action, payload, retry ) {
		var body = new URLSearchParams( Object.assign( { action: action, nonce: cfg.nonce }, payload || {} ) );
		return fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString(),
		} ).then( function ( res ) {
			return res.text().then( function ( text ) {
				var trimmed = text.trim();
				if ( ( trimmed === '-1' || trimmed === '0' ) && retry !== false ) {
					return refreshNonce().then( function () {
						return postAjax( action, payload, false );
					} );
				}
				try {
					return JSON.parse( text );
				} catch ( e ) {
					return { success: false, data: { message: cfg.i18n.error } };
				}
			} );
		} );
	}

	function setError( el, msg ) {
		if ( ! el ) {
			return;
		}
		if ( ! msg ) {
			el.textContent = '';
			el.hidden = true;
			return;
		}
		el.textContent = msg;
		el.hidden = false;
	}

	function setLoading( btn, loading ) {
		if ( ! btn ) {
			return;
		}
		btn.disabled = !! loading;
		btn.classList.toggle( 'is-loading', !! loading );
	}

	function showStep( root, stepName ) {
		root.querySelectorAll( '[data-pgco-pf-auth-step]' ).forEach( function ( step ) {
			step.hidden = step.getAttribute( 'data-pgco-pf-auth-step' ) !== stepName;
		} );
	}

	function startTimer( root, seconds ) {
		if ( timerId ) {
			window.clearInterval( timerId );
			timerId = null;
		}
		var resendBtn = root.querySelector( '[data-pgco-pf-auth-resend]' );
		var timerEl = root.querySelector( '[data-pgco-pf-auth-resend-timer]' );
		if ( ! resendBtn ) {
			return;
		}

		var remaining = Math.max( 0, parseInt( seconds, 10 ) || 120 );
		resendBtn.disabled = true;

		function render() {
			var m = String( Math.floor( remaining / 60 ) ).padStart( 2, '0' );
			var s = String( remaining % 60 ).padStart( 2, '0' );
			if ( timerEl ) {
				timerEl.textContent = m + ':' + s;
			}
			if ( remaining <= 0 ) {
				window.clearInterval( timerId );
				timerId = null;
				resendBtn.disabled = false;
				resendBtn.textContent = cfg.i18n.resendReady;
			}
		}

		resendBtn.innerHTML = cfg.i18n.resendReady + ' (<span data-pgco-pf-auth-resend-timer></span>)';
		timerEl = root.querySelector( '[data-pgco-pf-auth-resend-timer]' );
		render();

		timerId = window.setInterval( function () {
			remaining--;
			render();
		}, 1000 );
	}

	function openModal() {
		var modal = document.querySelector( '[data-pgco-pf-auth-modal]' );
		var overlay = document.querySelector( '[data-pgco-pf-auth-overlay]' );
		if ( ! modal || ! overlay ) {
			return;
		}

		overlay.hidden = false;
		requestAnimationFrame( function () {
			overlay.classList.add( 'pgco-pf-visible' );
			modal.classList.add( 'pgco-pf-open' );
		} );
		modal.setAttribute( 'aria-hidden', 'false' );

		var input = modal.querySelector( '[data-pgco-pf-auth-mobile]' );
		if ( input ) {
			window.setTimeout( function () { input.focus(); }, 100 );
		}
	}

	function closeModal() {
		var modal = document.querySelector( '[data-pgco-pf-auth-modal]' );
		var overlay = document.querySelector( '[data-pgco-pf-auth-overlay]' );
		if ( ! modal || ! overlay ) {
			return;
		}

		modal.classList.remove( 'pgco-pf-open' );
		overlay.classList.remove( 'pgco-pf-visible' );
		modal.setAttribute( 'aria-hidden', 'true' );
		window.setTimeout( function () {
			overlay.hidden = true;
		}, 220 );
	}

	function switchIconsToLoggedIn( logoutUrl ) {
		document.querySelectorAll( '[data-pgco-pf-auth-icon-wrap]' ).forEach( function ( wrap ) {
			wrap.setAttribute( 'data-pgco-pf-auth-state', 'in' );
			var guestBtn = wrap.querySelector( '[data-pgco-pf-open-auth]' );
			var menuRoot = wrap.querySelector( '[data-pgco-pf-account-menu-root]' );
			var logoutLink = wrap.querySelector( '[data-pgco-pf-logout-link]' );
			if ( guestBtn ) {
				guestBtn.hidden = true;
			}
			if ( menuRoot ) {
				menuRoot.hidden = false;
			}
			if ( logoutLink && logoutUrl ) {
				logoutLink.setAttribute( 'href', logoutUrl );
			}
		} );
	}

	function requestCode( root ) {
		var mobileInput = root.querySelector( '[data-pgco-pf-auth-mobile]' );
		var nameWrap = root.querySelector( '[data-pgco-pf-auth-name-fields]' );
		var nameInput = root.querySelector( '[data-pgco-pf-auth-full-name]' );
		var errEl = root.querySelector( '[data-pgco-pf-auth-error-mobile]' );
		var sendBtn = root.querySelector( '[data-pgco-pf-auth-send-code]' );

		var mobile = toEnglishDigits( mobileInput ? mobileInput.value : '' ).trim();
		var fullName = nameInput ? nameInput.value.trim() : '';

		setError( errEl, '' );
		if ( ! mobile ) {
			setError( errEl, cfg.i18n.invalidMobile );
			return;
		}
		if ( nameWrap && ! nameWrap.hidden && ! fullName ) {
			setError( errEl, cfg.i18n.nameRequired );
			return;
		}

		setLoading( sendBtn, true );
		postAjax( 'pgco_pf_request_code', { mobile: mobile, full_name: fullName } )
			.then( function ( res ) {
				setLoading( sendBtn, false );
				if ( ! res || ! res.success ) {
					var data = ( res && res.data ) ? res.data : {};
					if ( data.needsName && nameWrap ) {
						nameWrap.hidden = false;
						if ( nameInput ) {
							nameInput.focus();
						}
					}
					setError( errEl, data.message || cfg.i18n.error );
					return;
				}

				currentMobile = res.data.mobile || mobile;
				var display = root.querySelector( '[data-pgco-pf-auth-mobile-display]' );
				if ( display ) {
					display.textContent = currentMobile;
				}

				var modalTitle = document.querySelector( '[data-pgco-pf-auth-modal-title]' );
				if ( modalTitle ) {
					modalTitle.textContent = res.data.isNewUser ? cfg.i18n.signupTitle : cfg.i18n.loginTitle;
				}

				showStep( root, 'code' );
				startTimer( root, res.data.ttlSeconds || 120 );

				var codeInput = root.querySelector( '[data-pgco-pf-auth-code]' );
				if ( codeInput ) {
					codeInput.value = '';
					codeInput.focus();
				}
			} )
			.catch( function () {
				setLoading( sendBtn, false );
				setError( errEl, cfg.i18n.error );
			} );
	}

	function verifyCode( root ) {
		var codeInput = root.querySelector( '[data-pgco-pf-auth-code]' );
		var errEl = root.querySelector( '[data-pgco-pf-auth-error-code]' );
		var verifyBtn = root.querySelector( '[data-pgco-pf-auth-verify-code]' );

		var code = toEnglishDigits( codeInput ? codeInput.value : '' ).replace( /\D/g, '' );
		setError( errEl, '' );

		if ( code.length < 5 ) {
			setError( errEl, cfg.i18n.invalidCode );
			return;
		}

		setLoading( verifyBtn, true );
		postAjax( 'pgco_pf_verify_code', { mobile: currentMobile, code: code } )
			.then( function ( res ) {
				setLoading( verifyBtn, false );
				if ( ! res || ! res.success ) {
					var msg = ( res && res.data && res.data.message ) ? res.data.message : cfg.i18n.error;
					setError( errEl, msg );
					return;
				}

				if ( timerId ) {
					window.clearInterval( timerId );
					timerId = null;
				}

				cfg.isLoggedIn = true;
				switchIconsToLoggedIn( res.data && res.data.logoutUrl );

				var successMsg = root.querySelector( '[data-pgco-pf-auth-success-message]' );
				if ( successMsg && res.data && res.data.message ) {
					successMsg.textContent = res.data.message;
				}
				showStep( root, 'success' );

				document.dispatchEvent( new CustomEvent( 'pgco-pf:loggedIn', { detail: res.data || {} } ) );

				var isInModal = !! root.closest( '[data-pgco-pf-auth-modal]' );
				if ( isInModal ) {
					window.setTimeout( function () {
						closeModal();
						showStep( root, 'mobile' );
					}, 900 );
				}
			} )
			.catch( function () {
				setLoading( verifyBtn, false );
				setError( errEl, cfg.i18n.error );
			} );
	}

	document.addEventListener( 'submit', function ( e ) {
		var form = e.target.closest( '[data-pgco-pf-auth-step]' );
		if ( ! form ) {
			return;
		}
		var root = form.closest( '[data-pgco-pf-auth-root]' );
		if ( ! root ) {
			return;
		}
		e.preventDefault();
		var step = form.getAttribute( 'data-pgco-pf-auth-step' );
		if ( step === 'mobile' ) {
			requestCode( root );
		} else if ( step === 'code' ) {
			verifyCode( root );
		}
	} );

	document.addEventListener( 'click', function ( e ) {
		if ( e.target.closest( '[data-pgco-pf-open-auth]' ) ) {
			e.preventDefault();
			openModal();
			return;
		}

		if ( e.target.closest( '[data-pgco-pf-auth-close]' ) || e.target.closest( '[data-pgco-pf-auth-overlay]' ) ) {
			closeModal();
			return;
		}

		var backBtn = e.target.closest( '[data-pgco-pf-auth-back]' );
		if ( backBtn ) {
			var root = backBtn.closest( '[data-pgco-pf-auth-root]' );
			if ( root ) {
				setError( root.querySelector( '[data-pgco-pf-auth-error-code]' ), '' );
				showStep( root, 'mobile' );
			}
			return;
		}

		var resendBtn = e.target.closest( '[data-pgco-pf-auth-resend]' );
		if ( resendBtn && ! resendBtn.disabled ) {
			var resendRoot = resendBtn.closest( '[data-pgco-pf-auth-root]' );
			if ( resendRoot ) {
				requestCode( resendRoot );
			}
			return;
		}

		var menuToggle = e.target.closest( '[data-pgco-pf-toggle-account-menu]' );
		if ( menuToggle ) {
			e.preventDefault();
			var menuRoot = menuToggle.closest( '[data-pgco-pf-account-menu-root]' );
			var menu = menuRoot ? menuRoot.querySelector( '[data-pgco-pf-account-menu]' ) : null;
			if ( menu ) {
				var willOpen = menu.hidden;
				menu.hidden = ! willOpen;
				menuToggle.setAttribute( 'aria-expanded', willOpen ? 'true' : 'false' );
			}
			return;
		}

		if ( ! e.target.closest( '[data-pgco-pf-account-menu-root]' ) ) {
			document.querySelectorAll( '[data-pgco-pf-account-menu]' ).forEach( function ( menu ) {
				menu.hidden = true;
			} );
			document.querySelectorAll( '[data-pgco-pf-toggle-account-menu]' ).forEach( function ( btn ) {
				btn.setAttribute( 'aria-expanded', 'false' );
			} );
		}
	} );

	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Escape' ) {
			closeModal();
			document.querySelectorAll( '[data-pgco-pf-account-menu]' ).forEach( function ( menu ) {
				menu.hidden = true;
			} );
		}
	} );

	document.addEventListener( 'pgco-pf:openAuth', openModal );
} )();
