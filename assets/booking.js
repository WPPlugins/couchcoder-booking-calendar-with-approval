( function () {
	var L = window.meetableL10n || {};
	var TZ = Intl.DateTimeFormat().resolvedOptions().timeZone;
	var dayKey = new Intl.DateTimeFormat( 'en-CA', { year: 'numeric', month: '2-digit', day: '2-digit' } );
	var timeFmt = new Intl.DateTimeFormat( undefined, { hour: 'numeric', minute: '2-digit' } );
	var monthFmt = new Intl.DateTimeFormat( undefined, { month: 'long', year: 'numeric' } );
	var dayFmt = new Intl.DateTimeFormat( undefined, { weekday: 'long', day: 'numeric', month: 'long' } );
	var wdShort = new Intl.DateTimeFormat( undefined, { weekday: 'short' } );
	var wdLong = new Intl.DateTimeFormat( undefined, { weekday: 'long' } );
	var weekStart = ( parseInt( L.startOfWeek, 10 ) || 0 ) % 7;
	var pad = function ( n ) { return ( n < 10 ? '0' : '' ) + n; };
	var ymd = function ( y, m, d ) { return y + '-' + pad( m + 1 ) + '-' + pad( d ); };

	function fmtL( str, a, b ) {
		return String( str ).replace( '%1$s', a ).replace( '%2$d', b ).replace( '%s', a ).replace( '%d', a );
	}

	function h( tag, props, kids ) {
		var e = document.createElement( tag );
		Object.keys( props || {} ).forEach( function ( k ) {
			if ( k === 'role' || k.indexOf( 'aria-' ) === 0 ) { e.setAttribute( k, props[ k ] ); } else { e[ k ] = props[ k ]; }
		} );
		( kids || [] ).forEach( function ( c ) { e.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c ); } );
		return e;
	}

	function init( root ) {
		var app = root.querySelector( '.meetable-app' );
		var eventId = parseInt( root.getAttribute( 'data-event' ), 10 );
		var rest = root.getAttribute( 'data-rest' );
		var maxDays = parseInt( root.getAttribute( 'data-days' ), 10 ) || 60;
		var now = new Date();
		var first = new Date( now.getFullYear(), now.getMonth(), 1 );
		var limit = new Date( now.getTime() + maxDays * 864e5 );
		var state = { year: first.getFullYear(), month: first.getMonth(), days: {}, taken: {}, error: false, mode: 'approval', day: null, slot: null };
		var uid = 'meetable-' + eventId + '-' + Math.random().toString( 36 ).slice( 2, 6 );

		var head = h( 'div', { className: 'meetable-head' } );
		var grid = h( 'div', { className: 'meetable-grid', role: 'group' } );
		var times = h( 'div', { className: 'meetable-times' } );
		var formBox = h( 'div', { className: 'meetable-form' } );
		var result = h( 'div', { className: 'meetable-result', tabIndex: -1 } );
		result.setAttribute( 'aria-live', 'polite' );
		app.appendChild( head );
		app.appendChild( grid );
		app.appendChild( times );
		app.appendChild( formBox );
		app.appendChild( result );

		function say( text, bad ) {
			result.textContent = text;
			result.className = 'meetable-result' + ( bad ? ' meetable-bad' : '' );
		}

		function api( path, opts ) {
			// Plain permalinks give a rest URL that already has a query string.
			return fetch( rest + ( rest.indexOf( '?' ) > -1 ? path.replace( '?', '&' ) : path ), opts ).then( function ( r ) {
				return r.json().catch( function () { return {}; } ).then( function ( j ) { return { ok: r.ok, status: r.status, body: j }; } );
			} );
		}

		function load() {
			var last = new Date( state.year, state.month + 1, 0 ).getDate();
			var from = new Date( state.year, state.month, 0 ); // Day before: site and visitor zones can differ.
			var to = new Date( state.year, state.month, last + 1 );
			grid.setAttribute( 'aria-busy', 'true' );
			grid.textContent = L.loading;
			return api( 'events/' + eventId + '/slots?from=' + ymd( from.getFullYear(), from.getMonth(), from.getDate() ) + '&to=' + ymd( to.getFullYear(), to.getMonth(), to.getDate() ) ).then( function ( r ) {
				state.days = {};
				state.taken = {};
				state.error = ! r.ok;
				if ( r.ok ) {
					state.mode = r.body.mode;
					r.body.slots.forEach( function ( iso ) {
						var k = dayKey.format( new Date( iso ) );
						( state.days[ k ] = state.days[ k ] || [] ).push( iso );
					} );
					( r.body.taken || [] ).forEach( function ( iso ) {
						var k = dayKey.format( new Date( iso ) );
						state.taken[ k ] = ( state.taken[ k ] || 0 ) + 1;
					} );
				}
				drawGrid();
			} ).catch( function () { state.days = {}; state.taken = {}; state.error = true; drawGrid(); } );
		}

		function shift( by ) {
			var d = new Date( state.year, state.month + by, 1 );
			state.year = d.getFullYear();
			state.month = d.getMonth();
			state.day = null;
			state.slot = null;
			times.textContent = '';
			formBox.textContent = '';
			load().then( function () {
				var nav = by < 0 ? head.firstChild : head.lastChild;
				( nav.disabled ? head.children[ 1 ] : nav ).focus();
			} );
		}

		function drawGrid() {
			var firstDay = new Date( state.year, state.month, 1 );
			var count = new Date( state.year, state.month + 1, 0 ).getDate();
			var any = false;
			grid.removeAttribute( 'aria-busy' );
			grid.textContent = '';
			head.textContent = '';
			var prev = h( 'button', { type: 'button', className: 'meetable-nav', textContent: '‹', disabled: state.year === first.getFullYear() && state.month === first.getMonth() } );
			var next = h( 'button', { type: 'button', className: 'meetable-nav', textContent: '›', disabled: new Date( state.year, state.month + 1, 1 ) > limit } );
			prev.setAttribute( 'aria-label', L.prev );
			next.setAttribute( 'aria-label', L.next );
			prev.onclick = function () { shift( -1 ); };
			next.onclick = function () { shift( 1 ); };
			head.appendChild( prev );
			head.appendChild( h( 'strong', { tabIndex: -1, textContent: monthFmt.format( firstDay ) } ) );
			head.appendChild( next );
			grid.setAttribute( 'aria-label', monthFmt.format( firstDay ) );
			for ( var w = 0; w < 7; w++ ) {
				var wd = new Date( 2023, 0, 1 + ( weekStart + w ) % 7 ); // 2023-01-01 is a Sunday.
				grid.appendChild( h( 'span', { className: 'meetable-wd', textContent: wdShort.format( wd ), 'aria-label': wdLong.format( wd ) } ) );
			}
			for ( var i = 0; i < ( firstDay.getDay() - weekStart + 7 ) % 7; i++ ) {
				grid.appendChild( h( 'span' ) );
			}
			for ( var d = 1; d <= count; d++ ) {
				var key = ymd( state.year, state.month, d );
				var open = ( state.days[ key ] || [] ).length;
				if ( open || state.taken[ key ] ) {
					var dateText = dayFmt.format( new Date( state.year, state.month, d ) );
					var cls = open === 0 ? 'is-full' : open <= 2 ? 'is-low' : 'is-open';
					var text = open === 0 ? L.full : fmtL( open <= 2 ? L.left : L.open, open );
					var b = h( 'button', { type: 'button', className: 'meetable-day' }, [ h( 'span', { textContent: String( d ) } ), h( 'span', { className: 'meetable-badge ' + cls, textContent: text } ) ] );
					b.setAttribute( 'aria-label', open === 0 ? fmtL( L.dayFull, dateText ) : ( open === 1 ? fmtL( L.dayOpenOne, dateText ) : fmtL( L.dayOpen, dateText, open ) ) );
					if ( open ) {
						any = true;
						b.setAttribute( 'aria-pressed', String( key === state.day ) );
						b.onclick = pickDay.bind( null, key );
					} else {
						b.setAttribute( 'aria-disabled', 'true' ); // Stays focusable so the "fully booked" label is reachable.
					}
					grid.appendChild( b );
				} else {
					grid.appendChild( h( 'span', { className: 'meetable-day meetable-off', textContent: String( d ) } ) );
				}
			}
			if ( state.error ) {
				say( L.error, true );
			} else if ( ! any ) {
				say( L.noSlots );
			} else if ( ! state.day ) {
				say( L.pickDay );
			}
		}

		function pickDay( key, focus ) {
			state.day = key;
			state.slot = null;
			formBox.textContent = '';
			say( '' ); // Clear the "Pick a day" hint.
			var p = key.split( '-' );
			var list = state.days[ key ] || [];
			times.textContent = '';
			var title = h( 'p', { className: 'meetable-times-title', tabIndex: -1, textContent: L.times + ' – ' + dayFmt.format( new Date( +p[ 0 ], p[ 1 ] - 1, +p[ 2 ] ) ) } );
			times.appendChild( title );
			times.appendChild( h( 'p', { className: 'meetable-tz', textContent: L.timezone + ' ' + TZ } ) );
			var ul = h( 'ul', { className: 'meetable-slots' } );
			list.forEach( function ( iso ) {
				var b = h( 'button', { type: 'button', className: 'meetable-slot', textContent: timeFmt.format( new Date( iso ) ) } );
				b.onclick = pickSlot.bind( null, iso );
				ul.appendChild( h( 'li', {}, [ b ] ) );
			} );
			times.appendChild( ul );
			drawGrid();
			if ( focus !== false ) {
				title.focus();
			}
		}

		function field( name, label, type, required ) {
			var id = uid + '-' + name;
			var input = type === 'textarea' ? h( 'textarea', { rows: 3 } ) : h( 'input', { type: type } );
			input.id = id;
			input.name = name;
			input.required = !! required;
			if ( type === 'email' ) { input.autocomplete = 'email'; }
			if ( name === 'name' ) { input.autocomplete = 'name'; }
			var err = h( 'span', { className: 'meetable-error', id: id + '-err' } );
			input.setAttribute( 'aria-describedby', err.id );
			return h( 'p', {}, [ h( 'label', { htmlFor: id, textContent: label } ), input, err ] );
		}

		function pickSlot( iso ) {
			state.slot = iso;
			formBox.textContent = '';
			say( '' );
			var form = h( 'form', { noValidate: false } );
			form.appendChild( h( 'p', { className: 'meetable-chosen', textContent: dayFmt.format( new Date( iso ) ) + ', ' + timeFmt.format( new Date( iso ) ) } ) );
			form.appendChild( field( 'name', L.name, 'text', true ) );
			form.appendChild( field( 'email', L.email, 'email', true ) );
			form.appendChild( field( 'phone', L.phone, 'tel', false ) );
			form.appendChild( field( 'notes', L.notes, 'textarea', false ) );
			var trap = h( 'input', { type: 'text', name: 'website', tabIndex: -1, autocomplete: 'off' } );
			form.appendChild( h( 'div', { className: 'meetable-hp', 'aria-hidden': 'true' }, [ trap ] ) );
			var submit = h( 'button', { type: 'submit', className: 'meetable-submit', textContent: state.mode === 'auto' ? L.book : L.request } );
			form.appendChild( submit );
			form.onsubmit = function ( e ) {
				e.preventDefault();
				send( form, submit );
			};
			formBox.appendChild( form );
			form.elements.name.focus();
		}

		function send( form, submit ) {
			var body = { event_id: eventId, start: state.slot, tz: TZ };
			[ 'name', 'email', 'phone', 'notes', 'website' ].forEach( function ( k ) { body[ k ] = form.elements[ k ].value; } );
			Array.prototype.forEach.call( form.querySelectorAll( '.meetable-error' ), function ( s ) { s.textContent = ''; } );
			submit.disabled = true;
			api( 'bookings', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( body ) } ).then( function ( r ) {
				submit.disabled = false;
				if ( r.ok ) {
					formBox.textContent = '';
					times.textContent = '';
					grid.textContent = '';
					head.textContent = '';
					say( r.body.status === 'confirmed' ? L.auto : L.approval );
					result.focus();
				} else if ( r.status === 409 ) {
					formBox.textContent = '';
					load().then( function () {
						pickDay( state.day, false );
						say( L.taken + ( state.days[ state.day ] ? '' : ' ' + L.dayEmpty ), true );
						result.focus();
					} );
				} else if ( r.status === 400 && r.body.data && form.elements[ r.body.data.field ] ) {
					var f = form.elements[ r.body.data.field ];
					document.getElementById( f.id + '-err' ).textContent = r.body.message;
					f.setAttribute( 'aria-invalid', 'true' );
					f.focus();
				} else {
					say( r.body.message || L.error, true );
					result.focus();
				}
			} ).catch( function () {
				submit.disabled = false;
				say( L.error, true );
			} );
		}

		load();
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		Array.prototype.forEach.call( document.querySelectorAll( '.meetable' ), init );
	} );
}() );
