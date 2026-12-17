/* AxiomSoftware Autopost and Share Scheduler: small page helpers (confirm buttons, copy buttons, live previews). */
( function () {
	'use strict';

	// "Are you sure?" on buttons and links that have data-apss-confirm.
	document.addEventListener( 'click', function ( e ) {
		var el = e.target.closest ? e.target.closest( '[data-apss-confirm]' ) : null;
		if ( el && ! window.confirm( el.getAttribute( 'data-apss-confirm' ) ) ) {
			e.preventDefault();
			e.stopImmediatePropagation();
		}
	}, true );

	// Fields that select their text on click, and dropdowns that submit their form.
	document.addEventListener( 'click', function ( e ) {
		if ( e.target.matches && e.target.matches( '[data-apss-select]' ) ) {
			e.target.select();
		}
	} );
	document.addEventListener( 'change', function ( e ) {
		if ( e.target.matches && e.target.matches( '[data-apss-autosubmit]' ) && e.target.form ) {
			e.target.form.submit();
		}
	} );

	function ready( fn ) {
		if ( document.readyState === 'loading' ) {
			document.addEventListener( 'DOMContentLoaded', fn );
		} else {
			fn();
		}
	}

	ready( function () {
		// Auto-share page: show the category list only when it's needed.
		var list = document.getElementById( 'apss-catlist' );
		if ( list ) {
			document.querySelectorAll( 'input[name="cats_mode"]' ).forEach( function ( r ) {
				r.addEventListener( 'change', function () { list.hidden = r.value === 'all' && r.checked; } );
			} );
		}

		// Hashtags & Placeholders page: copy buttons.
		document.querySelectorAll( '.apss-tags .apss-code' ).forEach( function ( b ) {
			b.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				e.stopPropagation();
				var t = b.getAttribute( 'data-copy' );
				var done = function () {
					var s = b.querySelector( '.apss-copied' );
					if ( ! s ) { return; }
					s.hidden = false;
					setTimeout( function () { s.hidden = true; }, 1200 );
				};
				if ( navigator.clipboard ) {
					navigator.clipboard.writeText( t ).then( done, function () {} );
				} else {
					var a = document.createElement( 'textarea' );
					a.value = t;
					document.body.appendChild( a );
					a.select();
					try { document.execCommand( 'copy' ); done(); } catch ( x ) {}
					a.remove();
				}
			} );
		} );

		// Show the placeholder name as it's typed.
		document.querySelectorAll( '.apss-tags input[name="name"]' ).forEach( function ( i ) {
			var form = i.closest( 'form' );
			var out = form.querySelector( '.apss-slug' );
			var type = form.querySelector( 'input[name="type"]' );
			if ( ! out || ! type ) { return; }
			var g = type.value === 'group';
			var upd = function () {
				var s = i.value.toLowerCase().normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' );
				out.textContent = s ? '{' + ( g ? '#' : '' ) + s + '}' : '';
			};
			i.addEventListener( 'input', upd );
			upd();
		} );
	} );
}() );
