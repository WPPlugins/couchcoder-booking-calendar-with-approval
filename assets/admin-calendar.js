( function () {
	var root = document.getElementById( 'meetable-calendar' );
	if ( ! root ) {
		return;
	}
	var L = window.meetableAdminL10n;
	var tz = root.dataset.tz;
	var weekStartDay = parseInt( root.dataset.start, 10 ) || 0;
	// A site timezone given as a UTC offset (+02:00) is not an IANA name: PHP sends it in minutes and we shift by hand.
	var offsetMs = ( parseInt( root.dataset.offset, 10 ) || 0 ) * 60000;
	if ( root.dataset.offset !== undefined ) {
		tz = 'UTC';
	}
	function shifted( date ) {
		return new Date( date.getTime() + offsetMs );
	}
	var view = 'month';
	var anchor = ymdIn( new Date() );
	var seq = 0;

	function ymdIn( date ) {
		var p = new Intl.DateTimeFormat( 'en-CA', { timeZone: tz, year: 'numeric', month: '2-digit', day: '2-digit' } ).formatToParts( shifted( date ) );
		var o = {};
		p.forEach( function ( x ) { o[ x.type ] = x.value; } );
		return o.year + '-' + o.month + '-' + o.day;
	}
	function utcDate( ymd ) {
		return new Date( ymd + 'T00:00:00Z' );
	}
	function addDays( ymd, n ) {
		var d = utcDate( ymd );
		d.setUTCDate( d.getUTCDate() + n );
		return d.toISOString().slice( 0, 10 );
	}
	function weekStart( ymd ) {
		return addDays( ymd, -( ( utcDate( ymd ).getUTCDay() - weekStartDay + 7 ) % 7 ) );
	}
	function fmt( ymd, opts ) {
		return new Intl.DateTimeFormat( L.locale, Object.assign( { timeZone: 'UTC' }, opts ) ).format( utcDate( ymd ) );
	}
	function el( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) {
			n.className = cls;
		}
		if ( text !== undefined ) {
			n.textContent = text;
		}
		return n;
	}
	function button( label, onClick, pressed ) {
		var b = el( 'button', 'button', label );
		b.type = 'button';
		if ( pressed !== undefined ) {
			b.setAttribute( 'aria-pressed', pressed ? 'true' : 'false' );
		}
		b.addEventListener( 'click', onClick );
		return b;
	}
	function range() {
		if ( view === 'week' ) {
			var s = weekStart( anchor );
			return { from: s, to: addDays( s, 6 ), month: null };
		}
		var first = anchor.slice( 0, 8 ) + '01';
		var last = addDays( addDays( first, 32 ).slice( 0, 8 ) + '01', -1 );
		return { from: weekStart( first ), to: addDays( weekStart( last ), 6 ), month: anchor.slice( 0, 7 ) };
	}
	function step( dir ) {
		if ( view === 'week' ) {
			anchor = addDays( anchor, 7 * dir );
		} else {
			var d = utcDate( anchor.slice( 0, 8 ) + '01' );
			d.setUTCMonth( d.getUTCMonth() + dir );
			anchor = d.toISOString().slice( 0, 10 );
		}
		load();
	}
	function title( r ) {
		return view === 'week'
			? fmt( r.from, { day: 'numeric', month: 'short' } ) + ' – ' + fmt( r.to, { day: 'numeric', month: 'short', year: 'numeric' } )
			: fmt( anchor, { month: 'long', year: 'numeric' } );
	}
	function toolbar( r ) {
		var bar = el( 'div', 'mc-bar' );
		var h = el( 'h2', 'mc-title', title( r ) );
		h.setAttribute( 'aria-live', 'polite' );
		bar.appendChild( h );
		bar.appendChild( button( L.prev, function () { step( -1 ); } ) );
		bar.appendChild( button( L.today, function () { anchor = ymdIn( new Date() ); load(); } ) );
		bar.appendChild( button( L.next, function () { step( 1 ); } ) );
		var group = el( 'span' );
		group.setAttribute( 'role', 'group' );
		group.setAttribute( 'aria-label', L.view );
		[ [ 'month', L.month ], [ 'week', L.week ] ].forEach( function ( v ) {
			group.appendChild( button( v[ 1 ], function () { view = v[ 0 ]; load(); }, view === v[ 0 ] ) );
		} );
		bar.appendChild( group );
		return bar;
	}
	function chip( b ) {
		var start = new Date( b.start_utc.replace( ' ', 'T' ) + 'Z' );
		var time = new Intl.DateTimeFormat( L.locale, { timeZone: tz, hour: 'numeric', minute: '2-digit' } ).format( shifted( start ) );
		var a = el( 'a', 'mc-b is-' + b.status, time + ' ' + b.name );
		a.href = root.dataset.detail + ( root.dataset.detail.indexOf( '?' ) < 0 ? '?' : '&' ) + 'booking=' + b.id;
		a.title = b.event_title + ' · ' + b.name + ' · ' + L.status[ b.status ];
		var s = el( 'span', 'screen-reader-text', ' (' + L.status[ b.status ] + ')' );
		a.appendChild( s );
		return a;
	}
	function draw( r, rows, open ) {
		var byDay = {};
		rows.forEach( function ( b ) {
			var k = ymdIn( new Date( b.start_utc.replace( ' ', 'T' ) + 'Z' ) );
			( byDay[ k ] = byDay[ k ] || [] ).push( b );
		} );
		var grid = el( 'div', 'mc-grid mc-' + view );
		for ( var i = 0; i < 7; i++ ) {
			grid.appendChild( el( 'div', 'mc-dow', fmt( addDays( weekStart( anchor ), i ), { weekday: 'short' } ) ) );
		}
		var today = ymdIn( new Date() );
		for ( var d = r.from; d <= r.to; d = addDays( d, 1 ) ) {
			var cell = el( 'div', 'mc-day' + ( d === today ? ' is-today' : '' ) + ( r.month && d.slice( 0, 7 ) !== r.month ? ' is-other' : '' ) );
			cell.appendChild( el( 'span', 'mc-num', String( parseInt( d.slice( 8 ), 10 ) ) ) );
			if ( open[ d ] ) {
				cell.appendChild( el( 'span', 'mc-open', L.open.replace( '%d', open[ d ] ) ) ); // Keys are site-local dates from the server.
			}
			( byDay[ d ] || [] ).forEach( function ( b ) { cell.appendChild( chip( b ) ); } );
			grid.appendChild( cell );
		}
		return grid;
	}
	function load() {
		var r = range();
		var mine = ++seq;
		root.replaceChildren( toolbar( r ), el( 'p', '', L.loading ) );
		fetch( root.dataset.rest + 'bookings?from=' + r.from + '&to=' + r.to, { headers: { 'X-WP-Nonce': root.dataset.nonce } } )
			.then( function ( res ) {
				if ( ! res.ok ) {
					throw new Error( res.status );
				}
				return res.json();
			} )
			.then( function ( data ) {
				if ( mine === seq ) {
					root.replaceChildren( toolbar( r ), draw( r, data.bookings, data.open || {} ) );
				}
			} )
			.catch( function () {
				if ( mine === seq ) {
					root.replaceChildren( toolbar( r ), el( 'p', 'mc-error', L.error ) );
				}
			} );
	}
	load();
}() );
