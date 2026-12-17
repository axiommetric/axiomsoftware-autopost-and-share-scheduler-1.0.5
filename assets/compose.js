/* AxiomSoftware Autopost and Share Scheduler: Compose screen. */
( function () {
	'use strict';
	var form = document.getElementById( 'apss-compose-form' );
	if ( ! form ) { return; }
	var C = window.APSS_COMPOSE, T = C.i18n;
	var text = document.getElementById( 'apss-text' );
	var link = document.getElementById( 'apss-link' );
	var imgId = document.getElementById( 'apss-image-id' );
	var counts = document.getElementById( 'apss-counts' );
	var submit = document.getElementById( 'apss-submit' );
	var editing = form.querySelector( 'input[name="edit"]' ).value !== '0';

	function chosen() {
		return Array.prototype.map.call( form.querySelectorAll( 'input[name="platforms[]"]:checked' ), function ( b ) { return b.value; } );
	}

	// Same rules as the server: the platform's own text if written, the link at the end
	// (not on Instagram, and not on Facebook link posts), and X counts every link as 23.
	function postText( k ) {
		var own = form.querySelector( 'textarea[data-platform="' + k + '"]' );
		var t = fill( ( own && own.value.trim() ) ? own.value.trim() : text.value.trim() );
		var l = link.value.trim();
		if ( l && t.indexOf( l ) === -1 && k !== 'instagram' && ! ( k === 'facebook' && imgId.value === '0' ) ) {
			t = t ? t + '\n\n' + l : l;
		}
		return t;
	}
	// Fill in placeholders the way the server does (random hashtags counted at their longest).
	function fill( t ) {
		Object.keys( C.vars || {} ).forEach( function ( k ) { t = t.split( k ).join( C.vars[ k ] ); } );
		return t.replace( /[ \t]+\n/g, '\n' ).replace( /\n{3,}/g, '\n\n' ).replace( /[ \t]{2,}/g, ' ' ).trim();
	}
	function length( k, t ) {
		if ( k === 'x' ) { t = t.replace( /https?:\/\/\S+/g, 'xxxxxxxxxxxxxxxxxxxxxxx' ); }
		if ( window.Intl && Intl.Segmenter ) {
			var n = 0, it = new Intl.Segmenter().segment( t )[ Symbol.iterator ]();
			while ( ! it.next().done ) { n++; }
			return n;
		}
		return Array.from( t ).length;
	}

	/** A picture, or other media an add-on put on the form (an input with data-apss-media, like a video). */
	function hasMedia() {
		if ( imgId.value && imgId.value !== '0' ) { return true; }
		return Array.prototype.some.call( form.querySelectorAll( 'input[data-apss-media]' ), function ( i ) { return i.value && i.value !== '0'; } );
	}

	function refresh() {
		var html = '', on = chosen();
		on.forEach( function ( k ) {
			var p = C.platforms[ k ], n = length( k, postText( k ) ), over = n > p.limit;
			var nopic = k === 'instagram' && ! hasMedia();
			html += '<span class="apss-chip' + ( over || nopic ? ' is-over' : '' ) + '">' + p.label + ' <b>' + n + '</b>/' + p.limit + ( nopic ? ' · ' + T.needpic : '' ) + '</span>';
			var vc = form.querySelector( '.apss-vcount[data-for="' + k + '"]' );
			if ( vc ) { vc.textContent = n + ' / ' + p.limit; vc.classList.toggle( 'is-over', over ); }
		} );
		counts.innerHTML = html;
		// Only show "different text" boxes for ticked platforms.
		form.querySelectorAll( '.apss-variant' ).forEach( function ( v ) { v.hidden = on.indexOf( v.getAttribute( 'data-platform' ) ) === -1; } );
		var np = form.querySelector( '.apss-needpic' );
		if ( np ) { np.hidden = hasMedia(); }
		var later = form.querySelector( 'input[name="mode"]:checked' ).value === 'later';
		document.getElementById( 'apss-later' ).hidden = ! later;
		submit.textContent = editing ? T.save : ( later ? T.schedule : T.now );
	}
	form.addEventListener( 'input', refresh );
	form.addEventListener( 'change', refresh );

	// Pick one of your posts: fills the link (and the picture, if the post has one and none is chosen).
	var pick = document.getElementById( 'apss-pickpost' );
	if ( pick ) {
		pick.addEventListener( 'change', function () {
			var o = pick.options[ pick.selectedIndex ];
			if ( ! o.value ) { return; }
			link.value = o.value;
			if ( imgId.value === '0' && o.getAttribute( 'data-img' ) !== '0' && o.getAttribute( 'data-src' ) ) {
				setPic( o.getAttribute( 'data-img' ), o.getAttribute( 'data-src' ) );
			}
			pick.selectedIndex = 0;
			refresh();
		} );
	}

	// Picture from the Media Library.
	var frame;
	function setPic( id, src ) {
		imgId.value = id || '0';
		document.getElementById( 'apss-pic-img' ).src = src || '';
		document.getElementById( 'apss-pic' ).hidden = ! id;
		document.getElementById( 'apss-alt-wrap' ).hidden = ! id;
		refresh();
	}
	document.getElementById( 'apss-pic-choose' ).addEventListener( 'click', function () {
		if ( ! window.wp || ! wp.media ) { return; }
		if ( ! frame ) {
			frame = wp.media( { title: T.pick, button: { text: T.use }, library: { type: 'image' }, multiple: false } );
			frame.on( 'select', function () {
				var a = frame.state().get( 'selection' ).first().toJSON();
				var src = ( a.sizes && a.sizes.medium ) ? a.sizes.medium.url : a.url;
				setPic( String( a.id ), src );
				var alt = document.getElementById( 'apss-alt' );
				if ( ! alt.value && a.alt ) { alt.value = a.alt; }
			} );
		}
		frame.open();
	} );
	document.getElementById( 'apss-pic-remove' ).addEventListener( 'click', function () { setPic( '', '' ); } );

	form.addEventListener( 'submit', function ( e ) {
		var later = form.querySelector( 'input[name="mode"]:checked' ).value === 'later';
		if ( ! later && ! editing && ! window.confirm( T.confirm ) ) { e.preventDefault(); return; }
		submit.disabled = true;
	} );

	refresh();
}() );
