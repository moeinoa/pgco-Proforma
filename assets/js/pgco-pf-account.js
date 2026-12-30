/**
 * PGCO Proforma — Customer account page interactions (Vanilla JS).
 */
( function () {
	'use strict';

	if ( typeof PGCO_PF_ACCOUNT === 'undefined' ) {
		return;
	}

	var cfg = PGCO_PF_ACCOUNT;
	var pendingMobile = '';

	function toEnglishDigits( str ) {
		return String( str )
			.replace( /[۰-۹]/g, function ( ch ) { return String( ch.charCodeAt( 0 ) - 0x06F0 ); } )
			.replace( /[٠-٩]/g, function ( ch ) { return String( ch.charCodeAt( 0 ) - 0x0660 ); } );
	}

	function postAjax( action, payload ) {
		var body = new URLSearchParams( Object.assign( { action: action, nonce: cfg.nonce }, payload || {} ) );
		return fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString(),
		} ).then( function ( r ) { return r.json(); } );
	}

	function setMsg( el, text, isError ) {
		if ( ! el ) {
			return;
		}
		if ( ! text ) {
			el.textContent = '';
			el.hidden = true;
			return;
		}
		el.textContent = text;
		el.classList.toggle( 'is-error', !! isError );
		el.hidden = false;
	}

	// Reload account page once a guest finishes OTP login inside [pgco_proforma_account].
	document.addEventListener( 'pgco-pf:loggedIn', function () {
		if ( document.querySelector( '[data-pgco-pf-account-guest-login]' ) ) {
			window.location.reload();
		}
	} );

	document.addEventListener( 'submit', function ( e ) {
		var nameForm = e.target.closest( '[data-pgco-pf-edit-name-form]' );
		if ( nameForm ) {
			e.preventDefault();
			var input = nameForm.querySelector( 'input[name="full_name"]' );
			var msgEl = nameForm.querySelector( '[data-pgco-pf-name-msg]' );
			var btn = nameForm.querySelector( 'button[type="submit"]' );
			var val = input ? input.value.trim() : '';

			if ( ! val ) {
				setMsg( msgEl, cfg.i18n.nameRequired, true );
				return;
			}
			if ( btn ) {
				btn.disabled = true;
			}
			setMsg( msgEl, cfg.i18n.saving, false );

			postAjax( 'pgco_pf_account_update_name', { full_name: val } )
				.then( function ( res ) {
					if ( btn ) {
						btn.disabled = false;
					}
					if ( ! res || ! res.success ) {
						setMsg( msgEl, ( res && res.data && res.data.message ) || cfg.i18n.error, true );
						return;
					}
					setMsg( msgEl, res.data.message || cfg.i18n.saved, false );
					var title = document.querySelector( '[data-pgco-pf-account-name]' );
					if ( title && res.data.displayName ) {
						title.textContent = res.data.displayName;
					}
				} )
				.catch( function () {
					if ( btn ) {
						btn.disabled = false;
					}
					setMsg( msgEl, cfg.i18n.error, true );
				} );
			return;
		}

		var mobileForm = e.target.closest( '[data-pgco-pf-edit-mobile-form]' );
		if ( mobileForm ) {
			e.preventDefault();
			var mobileInput = mobileForm.querySelector( '[data-pgco-pf-new-mobile]' );
			var codeWrap = mobileForm.querySelector( '[data-pgco-pf-mobile-code-wrap]' );
			var codeInput = mobileForm.querySelector( '[data-pgco-pf-mobile-code]' );
			var msg = mobileForm.querySelector( '[data-pgco-pf-mobile-msg]' );
			var submitBtn = mobileForm.querySelector( '[data-pgco-pf-mobile-submit]' );

			if ( ! codeWrap || codeWrap.hidden ) {
				var mobileVal = toEnglishDigits( mobileInput ? mobileInput.value : '' ).trim();
				if ( ! mobileVal ) {
					setMsg( msg, cfg.i18n.invalidPhone, true );
					return;
				}
				if ( submitBtn ) {
					submitBtn.disabled = true;
				}
				setMsg( msg, cfg.i18n.saving, false );

				postAjax( 'pgco_pf_account_request_mobile_change', { mobile: mobileVal } )
					.then( function ( res ) {
						if ( submitBtn ) {
							submitBtn.disabled = false;
						}
						if ( ! res || ! res.success ) {
							setMsg( msg, ( res && res.data && res.data.message ) || cfg.i18n.error, true );
							return;
						}
						pendingMobile = res.data.mobile || mobileVal;
						codeWrap.hidden = false;
						if ( mobileInput ) {
							mobileInput.disabled = true;
						}
						if ( submitBtn ) {
							submitBtn.textContent = 'تأیید و تغییر شماره';
						}
						setMsg( msg, res.data.message, false );
						if ( codeInput ) {
							codeInput.focus();
						}
					} )
					.catch( function () {
						if ( submitBtn ) {
							submitBtn.disabled = false;
						}
						setMsg( msg, cfg.i18n.error, true );
					} );
			} else {
				var codeVal = toEnglishDigits( codeInput ? codeInput.value : '' ).replace( /\D/g, '' );
				if ( codeVal.length < 5 ) {
					setMsg( msg, cfg.i18n.invalidCode, true );
					return;
				}
				if ( submitBtn ) {
					submitBtn.disabled = true;
				}
				setMsg( msg, cfg.i18n.saving, false );

				postAjax( 'pgco_pf_account_confirm_mobile_change', { mobile: pendingMobile, code: codeVal } )
					.then( function ( res ) {
						if ( submitBtn ) {
							submitBtn.disabled = false;
						}
						if ( ! res || ! res.success ) {
							setMsg( msg, ( res && res.data && res.data.message ) || cfg.i18n.error, true );
							return;
						}
						setMsg( msg, res.data.message, false );
						var mobileDisplay = document.querySelector( '[data-pgco-pf-account-mobile] span' );
						if ( mobileDisplay && res.data.mobile ) {
							mobileDisplay.textContent = res.data.mobile;
						}
						codeWrap.hidden = true;
						if ( mobileInput ) {
							mobileInput.disabled = false;
							mobileInput.value = '';
						}
						if ( codeInput ) {
							codeInput.value = '';
						}
						if ( submitBtn ) {
							submitBtn.textContent = 'ارسال کد تأیید';
						}
						pendingMobile = '';
					} )
					.catch( function () {
						if ( submitBtn ) {
							submitBtn.disabled = false;
						}
						setMsg( msg, cfg.i18n.error, true );
					} );
			}
		}
	} );

	document.addEventListener( 'click', function ( e ) {
		var reorderBtn = e.target.closest( '[data-pgco-pf-reorder]' );
		if ( ! reorderBtn || reorderBtn.disabled ) {
			return;
		}
		e.preventDefault();
		var invoiceId = reorderBtn.getAttribute( 'data-pgco-pf-reorder' );
		var msgEl = document.querySelector( '[data-pgco-pf-reorder-msg]' );
		var origText = reorderBtn.textContent;

		reorderBtn.disabled = true;
		reorderBtn.textContent = cfg.i18n.reordering;
		setMsg( msgEl, '', false );

		postAjax( 'pgco_pf_account_reorder', { invoice_id: invoiceId } )
			.then( function ( res ) {
				reorderBtn.disabled = false;
				reorderBtn.textContent = origText;
				if ( ! res || ! res.success || ! res.data ) {
					setMsg( msgEl, ( res && res.data && res.data.message ) || cfg.i18n.error, true );
					return;
				}
				if ( window.PGCO_PF_CartAPI && window.PGCO_PF_CartAPI.openDrawer ) {
					window.PGCO_PF_CartAPI.openDrawer( res.data );
				}
			} )
			.catch( function () {
				reorderBtn.disabled = false;
				reorderBtn.textContent = origText;
				setMsg( msgEl, cfg.i18n.error, true );
			} );
	} );
} )();
