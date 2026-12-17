/* AxiomSoftware Autopost and Share Scheduler: Connections page buttons and character counters. */
( function () {
	'use strict';

	function post( data ) {
		var fd = new FormData();
		Object.keys( data ).forEach( function ( k ) { fd.append( k, data[ k ] ); } );
		fd.append( 'nonce', APSS.nonce );
		return fetch( APSS.ajax, { method: 'POST', body: fd, credentials: 'same-origin' } ).then( function ( r ) { return r.json(); } );
	}

	function show( key, ok, msg, url ) {
		var box = document.querySelector( '.apss-result[data-for="' + key + '"]' );
		if ( ! box ) { return; }
		box.hidden = false;
		box.className = 'apss-result ' + ( ok ? 'is-ok' : 'is-bad' );
		box.textContent = msg;
		if ( url ) {
			var a = document.createElement( 'a' );
			a.href = url; a.target = '_blank'; a.rel = 'noopener'; a.textContent = ' ' + APSS.i18n.view + ' →';
			box.appendChild( a );
		}
	}

	document.addEventListener( 'click', function ( e ) {
		var t = e.target.closest( '.apss-test, .apss-send-test' );
		if ( ! t ) { return; }
		var key = t.getAttribute( 'data-platform' );
		var data = { action: 'apss_test', platform: key };
		if ( t.classList.contains( 'apss-send-test' ) ) {
			var text = t.closest( '.apss-testpost' ).querySelector( '.apss-testpost-text' ).value.trim();
			if ( ! text ) { show( key, false, APSS.i18n.empty ); return; }
			data = { action: 'apss_test_post', platform: key, text: text };
		}
		t.disabled = true;
		show( key, true, APSS.i18n.working );
		post( data ).then( function ( j ) {
			show( key, !! j.success, ( j.data && j.data.message ) || APSS.i18n.failed, j.data && j.data.url );
		} ).catch( function () {
			show( key, false, APSS.i18n.failed );
		} ).then( function () { t.disabled = false; } );
	} );

	// Facebook & Instagram: paste token -> list Pages -> pick one.
	function esc( t ) { var d = document.createElement( 'div' ); d.textContent = t; return d.innerHTML; }
	document.addEventListener( 'click', function ( e ) {
		var find = e.target.closest( '#apss-meta-find' );
		var pick = e.target.closest( '#apss-meta-connect' );
		if ( find ) {
			var token = ( document.getElementById( 'apss-meta-token' ).value || '' ).trim();
			if ( ! token ) { show( 'meta', false, APSS.i18n.empty ); return; }
			find.disabled = true;
			show( 'meta', true, APSS.i18n.working );
			post( { action: 'apss_meta_find', token: token } ).then( function ( j ) {
				if ( ! j.success ) { show( 'meta', false, ( j.data && j.data.message ) || APSS.i18n.failed ); return; }
				document.querySelector( '.apss-result[data-for="meta"]' ).hidden = true;
				var box = document.getElementById( 'apss-meta-pages' ), h = '<p><strong>' + esc( APSS.i18n.pick ) + '</strong></p>';
				j.data.pages.forEach( function ( p, i ) {
					h += '<label class="apss-page"><input type="radio" name="apss_page" value="' + esc( p.id ) + '"' + ( i ? '' : ' checked' ) + '> <span><strong>' + esc( p.name ) + '</strong><small>' + esc( p.ig ? APSS.i18n.igyes.replace( '%s', p.ig ) : APSS.i18n.igno ) + '</small></span></label>';
				} );
				h += '<p><button type="button" class="button button-primary" id="apss-meta-connect">' + esc( APSS.i18n.connect ) + '</button></p>';
				box.innerHTML = h;
				box.hidden = false;
			} ).catch( function () { show( 'meta', false, APSS.i18n.failed ); } ).then( function () { find.disabled = false; } );
		}
		if ( pick ) {
			var sel = document.querySelector( 'input[name="apss_page"]:checked' );
			if ( ! sel ) { return; }
			pick.disabled = true;
			post( { action: 'apss_meta_choose', page: sel.value } ).then( function ( j ) {
				if ( ! j.success ) { show( 'meta', false, ( j.data && j.data.message ) || APSS.i18n.failed ); pick.disabled = false; return; }
				// Reload the page with the result message.
				var q = window.location.search.replace( /&?apss_(msg|ok)=[^&]*/g, '' );
				window.location.assign( window.location.pathname + q + '&apss_ok=1&apss_msg=' + encodeURIComponent( j.data.message ) + '&t=' + Date.now() + '#apss-meta' );
			} );
		}
	} );

	// Live character counts.
	function count( ta ) {
		var out = ta.parentNode.querySelector( '.apss-count' ) || ( ta.nextElementSibling && ta.nextElementSibling.querySelector( '.apss-count' ) );
		if ( ! out ) { return; }
		var n = Array.from( ta.value ).length, lim = parseInt( ta.getAttribute( 'data-limit' ), 10 );
		out.textContent = n + ' / ' + lim;
		out.classList.toggle( 'is-over', n > lim );
	}
	document.querySelectorAll( 'textarea[data-limit]' ).forEach( function ( ta ) {
		count( ta );
		ta.addEventListener( 'input', function () { count( ta ); } );
	} );
}() );
