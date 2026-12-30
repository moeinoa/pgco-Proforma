/**
 * PGCO Proforma — Vanilla JS cart logic with instant optimistic UI.
 * No jQuery, no external dependencies.
 */
( function () {
	'use strict';

	if ( typeof PGCO_PF_CART === 'undefined' ) {
		return;
	}

	var cfg = PGCO_PF_CART;
	var unitLabels = cfg.unitLabels || {};
	var decimalUnits = Array.isArray( cfg.decimalUnits ) ? cfg.decimalUnits : [ 'kg', 'meter', 'ton' ];

	var cartState = {
		items: [],
		count: 0,
		subtotal: 0,
		subtotal_formatted: '۰',
	};

	var qtyTimers = {};
	var pendingRequests = 0;
	var pendingIssueAfterLogin = false;
	var pendingIssueRoot = null;

	function toEnglishDigits( str ) {
		return String( str )
			.replace( /[۰-۹]/g, function ( ch ) { return String( ch.charCodeAt( 0 ) - 0x06F0 ); } )
			.replace( /[٠-٩]/g, function ( ch ) { return String( ch.charCodeAt( 0 ) - 0x0660 ); } );
	}

	function toPersianDigits( str ) {
		return String( str ).replace( /\d/g, function ( d ) {
			return String.fromCharCode( 0x06F0 + Number( d ) );
		} );
	}

	function formatToman( amount ) {
		var rounded = Math.round( Number( amount ) || 0 );
		return toPersianDigits( rounded.toLocaleString( 'en-US' ) );
	}

	function escapeHtml( str ) {
		return String( str == null ? '' : str )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#39;' );
	}

	function recomputeState( items ) {
		var list = Array.isArray( items ) ? items : [];
		var subtotal = 0;

		list.forEach( function ( item ) {
			var unit = item.unit || 'adad';
			var allowsDec = decimalUnits.indexOf( unit ) !== -1;
			var price = Math.round( Number( item.unit_price ) || 0 );
			var qty = Number( item.quantity ) || 1;
			qty = allowsDec ? Math.max( 0.001, Math.round( qty * 1000 ) / 1000 ) : Math.max( 1, Math.round( qty ) );

			item.unit = unit;
			item.unit_label = item.unit_label || unitLabels[ unit ] || unit;
			item.allows_decimal = allowsDec;
			item.unit_price = price;
			item.unit_price_formatted = formatToman( price );
			item.quantity = qty;
			item.line_total = Math.round( price * qty );
			item.line_total_formatted = formatToman( item.line_total );
			subtotal += item.line_total;
		} );

		cartState = {
			items: list,
			count: list.length,
			subtotal: subtotal,
			subtotal_formatted: formatToman( subtotal ),
		};
		return cartState;
	}

	function refreshNonce() {
		return fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: new URLSearchParams( { action: 'pgco_pf_cart_refresh_nonce' } ).toString(),
		} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( res && res.success && res.data && res.data.nonce ) {
					cfg.nonce = res.data.nonce;
				}
			} );
	}

	function ajax( action, payload, retry ) {
		var params = new URLSearchParams( Object.assign( { action: action, nonce: cfg.nonce }, payload || {} ) );
		return fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: params.toString(),
		} ).then( function ( res ) {
			return res.text().then( function ( text ) {
				var trimmed = text.trim();
				if ( ( trimmed === '-1' || trimmed === '0' ) && retry !== false ) {
					return refreshNonce().then( function () {
						return ajax( action, payload, false );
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

	function updateAllCounts( count, animate ) {
		document.querySelectorAll( '[data-pgco-pf-cart-count]' ).forEach( function ( el ) {
			el.textContent = String( count );
			el.setAttribute( 'data-pgco-pf-cart-count', String( count ) );
			if ( animate ) {
				el.classList.remove( 'pgco-pf-pulse' );
				void el.offsetWidth;
				el.classList.add( 'pgco-pf-pulse' );
			}
		} );
	}

	function patchTotalsInDom() {
		document.querySelectorAll( '[data-pgco-pf-cart-total]' ).forEach( function ( el ) {
			el.textContent = cartState.subtotal_formatted;
		} );
		updateAllCounts( cartState.count, false );
	}

	function patchItemInDom( item ) {
		document.querySelectorAll( '[data-item-key="' + CSS.escape( item.item_key ) + '"]' ).forEach( function ( row ) {
			var input = row.querySelector( '[data-pgco-pf-qty-input]' );
			if ( input && document.activeElement !== input ) {
				input.value = String( item.quantity );
			}
			var drawerTotal = row.querySelector( '.pgco-pf-item-total' );
			if ( drawerTotal ) {
				drawerTotal.textContent = item.line_total_formatted + ' ' + cfg.i18n.toman;
			}
			var pageTotal = row.querySelector( '.pgco-pf-col-total' );
			if ( pageTotal ) {
				pageTotal.textContent = item.line_total_formatted;
			}
		} );
		patchTotalsInDom();
	}

	/* ── Smart description fallback for tables without a description column ── */

	function findPrecedingHeading( el, tag ) {
		var cur = el;
		while ( cur && cur !== document.body ) {
			var prev = cur.previousElementSibling;
			while ( prev ) {
				if ( prev.tagName && prev.tagName.toLowerCase() === tag ) {
					return prev;
				}
				var nested = prev.querySelectorAll ? prev.querySelectorAll( tag ) : [];
				if ( nested.length > 0 ) {
					return nested[ nested.length - 1 ];
				}
				prev = prev.previousElementSibling;
			}
			cur = cur.parentElement;
		}
		return null;
	}

	function buildDescription( btn ) {
		var base = ( btn.getAttribute( 'data-pgco-pf-description' ) || '' ).trim();
		if ( btn.getAttribute( 'data-pgco-pf-desc-fallback' ) !== '1' ) {
			return base;
		}

		var tableTitle = ( btn.getAttribute( 'data-pgco-pf-table-title' ) || '' ).trim();
		var heading = findPrecedingHeading( btn, 'h3' ) ||
			findPrecedingHeading( btn, 'h2' ) ||
			findPrecedingHeading( btn, 'h1' );
		var prefix = heading ? ( heading.textContent || '' ).trim() : tableTitle;

		if ( prefix && prefix.indexOf( 'قیمت' ) !== -1 ) {
			prefix = prefix
				.split( 'قیمت' )
				.map( function ( p ) { return p.trim(); } )
				.filter( Boolean )
				.join( ' ' )
				.trim();
		}

		if ( ! prefix ) {
			prefix = tableTitle;
		}

		if ( prefix && base ) {
			return prefix + ' — ' + base;
		}
		return prefix || base;
	}

	/* ── Rendering ────────────────────────────────────────────────────────── */

	function buildEmptyHtml() {
		return '<div class="pgco-pf-cart-empty">' +
			'<p class="pgco-pf-cart-empty-title">' + escapeHtml( cfg.i18n.emptyTitle ) + '</p>' +
			'<p class="pgco-pf-cart-empty-hint">' + escapeHtml( cfg.i18n.emptyHint ) + '</p>' +
			'</div>';
	}

	function buildQtyControl( item ) {
		return '<div class="pgco-pf-qty-ctrl" data-item-key="' + escapeHtml( item.item_key ) + '" data-allows-decimal="' + ( item.allows_decimal ? '1' : '0' ) + '">' +
			'<button type="button" class="pgco-pf-qty-btn" data-pgco-pf-qty-step="1" aria-label="' + escapeHtml( cfg.i18n.increase ) + '">+</button>' +
			'<input type="text" inputmode="' + ( item.allows_decimal ? 'decimal' : 'numeric' ) + '" class="pgco-pf-qty-input" data-pgco-pf-qty-input value="' + escapeHtml( String( item.quantity ) ) + '" aria-label="' + escapeHtml( cfg.i18n.quantity ) + '">' +
			'<button type="button" class="pgco-pf-qty-btn" data-pgco-pf-qty-step="-1" aria-label="' + escapeHtml( cfg.i18n.decrease ) + '">−</button>' +
			'</div>';
	}

	function renderDrawerItems( items ) {
		var html = '<ul class="pgco-pf-drawer-list">';
		items.forEach( function ( item ) {
			html += '<li class="pgco-pf-drawer-item" data-item-key="' + escapeHtml( item.item_key ) + '" data-price-processed="1">' +
				'<div class="pgco-pf-item-top">' +
				'<div class="pgco-pf-item-info">' +
				'<div class="pgco-pf-item-desc">' + escapeHtml( item.description ) + '</div>' +
				( item.code ? '<div class="pgco-pf-item-meta">' + escapeHtml( cfg.i18n.code ) + ': ' + escapeHtml( item.code ) + '</div>' : '' ) +
				'</div>' +
				'<button type="button" class="pgco-pf-item-remove" data-pgco-pf-remove="' + escapeHtml( item.item_key ) + '" aria-label="' + escapeHtml( cfg.i18n.remove ) + '">×</button>' +
				'</div>' +
				'<div class="pgco-pf-item-bottom">' +
				'<div class="pgco-pf-item-qty-wrap">' +
				buildQtyControl( item ) +
				'<span class="pgco-pf-item-unit">' + escapeHtml( item.unit_label ) + '</span>' +
				'</div>' +
				'<div class="pgco-pf-item-price">' +
				'<span class="pgco-pf-item-total" data-price-processed="1">' + escapeHtml( item.line_total_formatted ) + ' ' + escapeHtml( cfg.i18n.toman ) + '</span>' +
				'<span class="pgco-pf-item-unit-price" data-price-processed="1">' + escapeHtml( cfg.i18n.unitPrice ) + ': ' + escapeHtml( item.unit_price_formatted ) + '</span>' +
				'</div>' +
				'</div>' +
				'</li>';
		} );
		html += '</ul>';
		return html;
	}

	function renderPageItems( items ) {
		var html = '<div class="pgco-pf-cart-table-wrap"><table class="pgco-pf-cart-table"><thead><tr>' +
			'<th>شرح کالا</th>' +
			'<th>' + escapeHtml( cfg.i18n.unitPrice ) + ' (' + escapeHtml( cfg.i18n.toman ) + ')</th>' +
			'<th>' + escapeHtml( cfg.i18n.quantity ) + '</th>' +
			'<th>' + escapeHtml( cfg.i18n.lineTotal ) + ' (' + escapeHtml( cfg.i18n.toman ) + ')</th>' +
			'<th>' + escapeHtml( cfg.i18n.remove ) + '</th>' +
			'</tr></thead><tbody>';

		items.forEach( function ( item ) {
			html += '<tr data-item-key="' + escapeHtml( item.item_key ) + '">' +
				'<td class="pgco-pf-col-desc" data-label="شرح کالا" data-price-processed="1">' +
				'<div class="pgco-pf-item-desc">' + escapeHtml( item.description ) + '</div>' +
				( item.code ? '<div class="pgco-pf-item-meta">' + escapeHtml( cfg.i18n.code ) + ': ' + escapeHtml( item.code ) + '</div>' : '' ) +
				'</td>' +
				'<td class="pgco-pf-col-num" data-label="' + escapeHtml( cfg.i18n.unitPrice ) + ' (' + escapeHtml( cfg.i18n.toman ) + ')" data-price-processed="1">' + escapeHtml( item.unit_price_formatted ) + '</td>' +
				'<td class="pgco-pf-col-qty" data-label="' + escapeHtml( cfg.i18n.quantity ) + '" data-price-processed="1"><div class="pgco-pf-item-qty-wrap">' + buildQtyControl( item ) + '<span class="pgco-pf-item-unit">' + escapeHtml( item.unit_label ) + '</span></div></td>' +
				'<td class="pgco-pf-col-num pgco-pf-col-total" data-label="' + escapeHtml( cfg.i18n.lineTotal ) + ' (' + escapeHtml( cfg.i18n.toman ) + ')" data-price-processed="1">' + escapeHtml( item.line_total_formatted ) + '</td>' +
				'<td class="pgco-pf-col-del" data-label="' + escapeHtml( cfg.i18n.remove ) + '" data-price-processed="1"><button type="button" class="pgco-pf-item-remove" data-pgco-pf-remove="' + escapeHtml( item.item_key ) + '" aria-label="' + escapeHtml( cfg.i18n.remove ) + '">×</button></td>' +
				'</tr>';
		} );

		html += '</tbody></table></div>';
		return html;
	}

	function renderCart( root, data ) {
		var body = root.querySelector( '[data-pgco-pf-cart-body]' );
		var footer = root.querySelector( '[data-pgco-pf-cart-footer]' );
		var totalEl = root.querySelector( '[data-pgco-pf-cart-total]' );
		var clearBtn = root.querySelector( '[data-pgco-pf-clear-cart]' );
		var items = ( data && Array.isArray( data.items ) ) ? data.items : [];
		var isDrawer = root.getAttribute( 'data-pgco-pf-cart-root' ) === 'drawer';

		if ( ! body ) {
			return;
		}

		if ( items.length === 0 ) {
			body.innerHTML = buildEmptyHtml();
			if ( footer ) {
				footer.hidden = true;
			}
			if ( clearBtn ) {
				clearBtn.hidden = true;
			}
			return;
		}

		body.innerHTML = isDrawer ? renderDrawerItems( items ) : renderPageItems( items );
		if ( totalEl ) {
			totalEl.textContent = data.subtotal_formatted || '۰';
		}
		if ( footer ) {
			footer.hidden = false;
		}
		if ( clearBtn ) {
			clearBtn.hidden = false;
		}
	}

	function renderAllRoots( data, animateCount ) {
		if ( ! data ) {
			return;
		}
		cartState = data;
		updateAllCounts( data.count || 0, !! animateCount );
		document.querySelectorAll( '[data-pgco-pf-cart-root]' ).forEach( function ( root ) {
			renderCart( root, data );
		} );
	}

	function syncServerData( res, animateCount ) {
		if ( res && res.success && res.data ) {
			if ( pendingRequests === 0 ) {
				renderAllRoots( res.data, animateCount );
			}
		}
	}

	function loadCart( preloadedData ) {
		if ( preloadedData ) {
			renderAllRoots( preloadedData, false );
			return Promise.resolve( preloadedData );
		}
		return ajax( 'pgco_pf_cart_get' ).then( function ( res ) {
			if ( res && res.success && res.data ) {
				renderAllRoots( res.data, false );
				return res.data;
			}
			return null;
		} );
	}

	/* ── Drawer open / close ──────────────────────────────────────────────── */

	function openDrawer( preloadedData ) {
		var drawer = document.querySelector( '[data-pgco-pf-drawer]' );
		var overlay = document.querySelector( '[data-pgco-pf-drawer-overlay]' );
		if ( ! drawer || ! overlay ) {
			return;
		}

		overlay.hidden = false;
		requestAnimationFrame( function () {
			overlay.classList.add( 'pgco-pf-visible' );
			drawer.classList.add( 'pgco-pf-open' );
		} );
		drawer.setAttribute( 'aria-hidden', 'false' );

		if ( preloadedData ) {
			renderAllRoots( preloadedData, true );
		} else if ( cartState.items.length > 0 ) {
			renderAllRoots( cartState, false );
		} else {
			loadCart();
		}
	}

	function closeDrawer() {
		var drawer = document.querySelector( '[data-pgco-pf-drawer]' );
		var overlay = document.querySelector( '[data-pgco-pf-drawer-overlay]' );
		if ( ! drawer || ! overlay ) {
			return;
		}

		drawer.classList.remove( 'pgco-pf-open' );
		overlay.classList.remove( 'pgco-pf-visible' );
		drawer.setAttribute( 'aria-hidden', 'true' );
		window.setTimeout( function () {
			overlay.hidden = true;
		}, 260 );
	}

	/* ── Button feedback ──────────────────────────────────────────────────── */

	function setBtnState( btn, added ) {
		var iconWrap = btn.querySelector( '.pgco-pf-btn-icon' );
		var tooltip = btn.querySelector( '.pgco-pf-btn-tooltip' );
		if ( added ) {
			btn.classList.add( 'pgco-pf-added' );
			if ( iconWrap ) {
				iconWrap.innerHTML = cfg.icons.check;
			}
			if ( tooltip ) {
				tooltip.textContent = cfg.i18n.added;
			}
		} else {
			btn.classList.remove( 'pgco-pf-added' );
			if ( iconWrap ) {
				iconWrap.innerHTML = cfg.icons.add;
			}
			if ( tooltip ) {
				tooltip.textContent = cfg.i18n.addToProforma;
			}
		}
	}

	function scheduleQtySync( itemKey, qty ) {
		if ( qtyTimers[ itemKey ] ) {
			window.clearTimeout( qtyTimers[ itemKey ] );
		}
		qtyTimers[ itemKey ] = window.setTimeout( function () {
			delete qtyTimers[ itemKey ];
			pendingRequests++;
			ajax( 'pgco_pf_cart_update_qty', { item_key: itemKey, quantity: qty } )
				.then( function ( res ) {
					pendingRequests = Math.max( 0, pendingRequests - 1 );
					if ( ! res || ! res.success ) {
						loadCart();
						return;
					}
					syncServerData( res, false );
				} )
				.catch( function () {
					pendingRequests = Math.max( 0, pendingRequests - 1 );
					loadCart();
				} );
		}, 300 );
	}

	function applyLocalQtyChange( itemKey, nextQty ) {
		var nextItems = cartState.items.slice();
		var target = null;

		if ( nextQty <= 0 ) {
			nextItems = nextItems.filter( function ( i ) { return i.item_key !== itemKey; } );
			recomputeState( nextItems );
			renderAllRoots( cartState, true );
			scheduleQtySync( itemKey, 0 );
			return;
		}

		for ( var i = 0; i < nextItems.length; i++ ) {
			if ( nextItems[ i ].item_key === itemKey ) {
				target = nextItems[ i ];
				target.quantity = nextQty;
				break;
			}
		}
		if ( ! target ) {
			return;
		}

		recomputeState( nextItems );
		patchItemInDom( target );
		scheduleQtySync( itemKey, target.quantity );
	}

	/* ── Event listeners ──────────────────────────────────────────────────── */

	document.addEventListener( 'click', function ( e ) {
		var openTrigger = e.target.closest( '[data-pgco-pf-open-drawer]' );
		if ( openTrigger ) {
			e.preventDefault();
			openDrawer();
			return;
		}

		if ( e.target.closest( '[data-pgco-pf-close-drawer]' ) || e.target.closest( '[data-pgco-pf-drawer-overlay]' ) ) {
			closeDrawer();
			return;
		}

		var addBtn = e.target.closest( '.pgco-pf-add-btn[data-pgco-pf-action="add"]' );
		if ( addBtn ) {
			e.preventDefault();

			var tableId = Number( addBtn.getAttribute( 'data-pgco-pf-table-id' ) || 0 );
			var rowHash = addBtn.getAttribute( 'data-pgco-pf-row-hash' ) || '';
			var desc = buildDescription( addBtn );
			var code = addBtn.getAttribute( 'data-pgco-pf-code' ) || '';
			var unit = addBtn.getAttribute( 'data-pgco-pf-unit' ) || 'adad';
			var price = Math.round( Number( addBtn.getAttribute( 'data-pgco-pf-price' ) || 0 ) );
			var qty = Number( addBtn.getAttribute( 'data-pgco-pf-quantity' ) || 1 ) || 1;

			// Optimistic update: instant 0ms UI feedback and drawer open
			setBtnState( addBtn, true );
			window.setTimeout( function () { setBtnState( addBtn, false ); }, 1200 );

			var dedupeKey = tableId + '|' + rowHash;
			var nextItems = cartState.items.slice();
			var existing = null;
			for ( var i = 0; i < nextItems.length; i++ ) {
				if ( String( nextItems[ i ].table_id ) + '|' + String( nextItems[ i ].row_hash ) === dedupeKey ) {
					existing = nextItems[ i ];
					break;
				}
			}

			if ( existing ) {
				existing.quantity = ( Number( existing.quantity ) || 1 ) + qty;
			} else {
				nextItems.push( {
					item_key: 'tmp_' + Date.now() + '_' + Math.random().toString( 36 ).slice( 2, 7 ),
					table_id: tableId,
					row_hash: rowHash,
					description: desc,
					code: code,
					unit: unit,
					unit_price: price,
					quantity: qty,
				} );
			}

			recomputeState( nextItems );
			openDrawer( cartState );

			pendingRequests++;
			ajax( 'pgco_pf_cart_add', {
				table_id: String( tableId ),
				row_hash: rowHash,
				description: desc,
				code: code,
				unit: unit,
				price: String( price ),
				quantity: String( qty ),
			} ).then( function ( res ) {
				pendingRequests = Math.max( 0, pendingRequests - 1 );
				if ( ! res || ! res.success ) {
					loadCart();
					return;
				}
				syncServerData( res, false );
			} ).catch( function () {
				pendingRequests = Math.max( 0, pendingRequests - 1 );
				loadCart();
			} );
			return;
		}

		var removeBtn = e.target.closest( '[data-pgco-pf-remove]' );
		if ( removeBtn ) {
			e.preventDefault();
			var key = removeBtn.getAttribute( 'data-pgco-pf-remove' );
			if ( ! key ) {
				return;
			}
			if ( qtyTimers[ key ] ) {
				window.clearTimeout( qtyTimers[ key ] );
				delete qtyTimers[ key ];
			}

			var remaining = cartState.items.filter( function ( item ) { return item.item_key !== key; } );
			recomputeState( remaining );
			renderAllRoots( cartState, true );

			pendingRequests++;
			ajax( 'pgco_pf_cart_remove', { item_key: key } )
				.then( function ( res ) {
					pendingRequests = Math.max( 0, pendingRequests - 1 );
					if ( ! res || ! res.success ) {
						loadCart();
						return;
					}
					syncServerData( res, false );
				} )
				.catch( function () {
					pendingRequests = Math.max( 0, pendingRequests - 1 );
					loadCart();
				} );
			return;
		}

		var stepBtn = e.target.closest( '[data-pgco-pf-qty-step]' );
		if ( stepBtn ) {
			e.preventDefault();
			var ctrl = stepBtn.closest( '.pgco-pf-qty-ctrl' );
			if ( ! ctrl ) {
				return;
			}
			var input = ctrl.querySelector( '[data-pgco-pf-qty-input]' );
			var itemKey = ctrl.getAttribute( 'data-item-key' );
			var allowDec = ctrl.getAttribute( 'data-allows-decimal' ) === '1';
			var dir = parseFloat( stepBtn.getAttribute( 'data-pgco-pf-qty-step' ) || '1' );
			var current = parseFloat( toEnglishDigits( input ? input.value : '1' ) );
			if ( isNaN( current ) || current <= 0 ) {
				current = 1;
			}
			var next = allowDec ? Math.round( ( current + dir ) * 1000 ) / 1000 : Math.round( current + dir );
			if ( next <= 0 ) {
				next = 0;
			}
			if ( input && next > 0 ) {
				input.value = String( next );
			}
			applyLocalQtyChange( itemKey, next );
			return;
		}

		var clearBtn = e.target.closest( '[data-pgco-pf-clear-cart]' );
		if ( clearBtn ) {
			e.preventDefault();
			if ( ! window.confirm( cfg.i18n.confirmClear ) ) {
				return;
			}
			Object.keys( qtyTimers ).forEach( function ( k ) {
				window.clearTimeout( qtyTimers[ k ] );
				delete qtyTimers[ k ];
			} );
			recomputeState( [] );
			renderAllRoots( cartState, true );

			pendingRequests++;
			ajax( 'pgco_pf_cart_clear' )
				.then( function ( res ) {
					pendingRequests = Math.max( 0, pendingRequests - 1 );
					syncServerData( res, false );
				} )
				.catch( function () {
					pendingRequests = Math.max( 0, pendingRequests - 1 );
					loadCart();
				} );
			return;
		}

		var issueBtn = e.target.closest( '[data-pgco-pf-issue-invoice]' );
		if ( issueBtn && ! issueBtn.disabled ) {
			e.preventDefault();
			var root = issueBtn.closest( '[data-pgco-pf-cart-root]' );
			var preWin = null;
			if ( cfg.isLoggedIn ) {
				preWin = window.open( 'about:blank', '_blank' );
				showLoadingInTab( preWin );
			}
			triggerIssueInvoice( root, issueBtn, preWin );
		}
	} );

	document.addEventListener( 'change', function ( e ) {
		var input = e.target.closest( '[data-pgco-pf-qty-input]' );
		if ( ! input ) {
			return;
		}
		var ctrl = input.closest( '.pgco-pf-qty-ctrl' );
		if ( ! ctrl ) {
			return;
		}
		var itemKey = ctrl.getAttribute( 'data-item-key' );
		var raw = toEnglishDigits( input.value ).replace( /[,٬،\s]/g, '' ).replace( /٫/g, '.' );
		var val = parseFloat( raw );
		if ( isNaN( val ) ) {
			loadCart();
			return;
		}
		applyLocalQtyChange( itemKey, val );
	} );

	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Escape' ) {
			var open = document.querySelector( '[data-pgco-pf-drawer].pgco-pf-open' );
			if ( open ) {
				closeDrawer();
			}
		}
	} );

	function showLoadingInTab( win ) {
		if ( ! win || win.closed ) {
			return;
		}
		try {
			win.document.open();
			win.document.write(
				'<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="UTF-8">' +
				'<meta name="viewport" content="width=device-width, initial-scale=1">' +
				'<title>' + escapeHtml( cfg.i18n.issuing ) + '</title>' +
				'<style>' +
				'html,body{height:100%;margin:0;}' +
				'body{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;' +
				'padding:24px;box-sizing:border-box;text-align:center;font-family:Tahoma,system-ui,sans-serif;' +
				'color:#334155;background:#f8fafc;}' +
				'.pgco-pf-tab-spin{width:38px;height:38px;border-radius:50%;border:4px solid #e2e8f0;border-top-color:#d71a20;animation:s 0.75s linear infinite;}' +
				'@keyframes s{to{transform:rotate(360deg);}}' +
				'p{margin:0;font-size:15px;font-weight:600;}' +
				'</style></head><body><div class="pgco-pf-tab-spin"></div><p>' + escapeHtml( cfg.i18n.issuing ) + '</p></body></html>'
			);
			win.document.close();
		} catch ( e ) {}
	}

	function triggerIssueInvoice( root, issueBtn, preOpenedWin ) {
		var msgEl = root ? root.querySelector( '[data-pgco-pf-issue-msg]' ) : null;
		if ( msgEl ) {
			msgEl.textContent = cfg.i18n.issuing;
			msgEl.className = 'pgco-pf-cart-issue-msg';
		}
		if ( issueBtn ) {
			issueBtn.disabled = true;
		}

		ajax( 'pgco_pf_cart_issue_invoice' ).then( function ( res ) {
			if ( issueBtn ) {
				issueBtn.disabled = false;
			}
			if ( res && res.success && res.data && res.data.url ) {
				if ( msgEl ) {
					msgEl.textContent = '';
				}
				recomputeState( [] );
				renderAllRoots( cartState, false );
				closeDrawer();

				if ( preOpenedWin && ! preOpenedWin.closed ) {
					preOpenedWin.location.href = res.data.url;
					return;
				}
				var opened = window.open( res.data.url, '_blank', 'noopener,noreferrer' );
				if ( ! opened ) {
					window.location.href = res.data.url;
				}
				return;
			}
			if ( preOpenedWin && ! preOpenedWin.closed ) {
				preOpenedWin.close();
			}
			var message = ( res && res.data && res.data.message ) ? res.data.message : cfg.i18n.error;
			if ( msgEl ) {
				msgEl.textContent = message;
				msgEl.className = 'pgco-pf-cart-issue-msg is-error';
			}
			if ( res && res.data && res.data.needsLogin ) {
				pendingIssueAfterLogin = true;
				pendingIssueRoot = root;
				document.dispatchEvent( new CustomEvent( 'pgco-pf:openAuth' ) );
			}
		} ).catch( function () {
			if ( preOpenedWin && ! preOpenedWin.closed ) {
				preOpenedWin.close();
			}
			if ( issueBtn ) {
				issueBtn.disabled = false;
			}
			if ( msgEl ) {
				msgEl.textContent = cfg.i18n.error;
				msgEl.className = 'pgco-pf-cart-issue-msg is-error';
			}
		} );
	}

	document.addEventListener( 'pgco-pf:loggedIn', function () {
		cfg.isLoggedIn = true;
		refreshNonce().then( function () {
			return loadCart();
		} ).then( function () {
			if ( pendingIssueAfterLogin ) {
				var targetRoot = pendingIssueRoot;
				pendingIssueAfterLogin = false;
				pendingIssueRoot = null;
				var btn = targetRoot ? targetRoot.querySelector( '[data-pgco-pf-issue-invoice]' ) : null;
				triggerIssueInvoice( targetRoot, btn );
			}
		} );
	} );

	function init() {
		// Preload cart in background so drawer opens instantly with accurate items
		loadCart();
	}

	window.PGCO_PF_CartAPI = {
		openDrawer: openDrawer,
		closeDrawer: closeDrawer,
		refresh: loadCart,
		addMany: function ( items ) {
			return ajax( 'pgco_pf_cart_add_many', { items: JSON.stringify( items ) } ).then( function ( res ) {
				if ( res && res.success && res.data ) {
					openDrawer( res.data );
				}
				return res;
			} );
		},
	};

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
