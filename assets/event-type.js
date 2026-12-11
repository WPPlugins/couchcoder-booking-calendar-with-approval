// Approval options show only for "Ask me to approve". Runs even without the step layout.
( function () {
	var box = document.getElementById( 'meetable-approval-opts' );
	if ( ! box ) {
		return;
	}
	var radios = document.querySelectorAll( 'input[name="meetable[mode]"]' );
	function sync() {
		var c = document.querySelector( 'input[name="meetable[mode]"]:checked' ), show = c && c.value === 'approval';
		box.style.display = show ? '' : 'none';
		if ( ! show ) {
			// A hidden field the browser rejects would block saving with no message: put back its saved value.
			box.querySelectorAll( 'input' ).forEach( function ( f ) { if ( ! f.checkValidity() ) { f.value = f.defaultValue; } } );
		}
	}
	radios.forEach( function ( r ) { r.addEventListener( 'change', sync ); } );
	sync();
} )();

// Event type card: shows one step at a time with Back / Next. Without this script all steps show stacked.
( function () {
	var card = document.querySelector( '.meetable-card' );
	if ( ! card ) {
		return;
	}
	var form = card.closest( 'form' );
	var steps = Array.prototype.slice.call( card.querySelectorAll( '.meetable-step' ) );
	var nav = Array.prototype.slice.call( card.querySelectorAll( '.meetable-steps li' ) );
	var back = card.querySelector( '.meetable-back' );
	var next = card.querySelector( '.meetable-next' );
	var submit = document.getElementById( 'meetable-submit' );
	var isNew = submit.name === 'publish';
	var current = 0;

	function fields( i ) {
		return Array.prototype.slice.call( steps[ i ].querySelectorAll( 'input, textarea, select' ) );
	}

	// Checks one step; shows the browser's message on the first bad field.
	function valid( i ) {
		var bad = fields( i ).filter( function ( f ) { return ! f.checkValidity(); } )[ 0 ];
		if ( bad ) {
			show( i, false );
			bad.reportValidity();
			return false;
		}
		return true;
	}

	function show( i, focus ) {
		current = i;
		steps.forEach( function ( s, k ) { s.hidden = k !== i; } );
		nav.forEach( function ( li, k ) {
			li.classList.toggle( 'is-current', k === i );
			li.classList.toggle( 'is-done', k < i );
			if ( k === i ) {
				li.setAttribute( 'aria-current', 'step' );
			} else {
				li.removeAttribute( 'aria-current' );
			}
		} );
		back.hidden = i === 0;
		next.hidden = i === steps.length - 1;
		submit.hidden = isNew && i !== steps.length - 1;
		if ( focus !== false ) {
			steps[ i ].querySelector( 'h2' ).focus();
		}
	}

	function go( i ) {
		for ( var k = current; k < i; k++ ) {
			if ( ! valid( k ) ) {
				return;
			}
		}
		show( i );
	}

	card.classList.add( 'is-wizard' );
	next.addEventListener( 'click', function () { go( current + 1 ); } );
	back.addEventListener( 'click', function () { show( current - 1 ); } );
	nav.forEach( function ( li, k ) {
		li.querySelector( 'a' ).addEventListener( 'click', function ( e ) {
			e.preventDefault();
			go( k );
		} );
	} );

	// Enter in a one-line field moves on instead of publishing half-way through.
	card.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'submit' && ( isNew && current < steps.length - 1 ) ) {
			e.preventDefault();
			go( current + 1 );
		}
	} );

	// A bad field in a hidden step blocks saving: bring its step forward so the message shows.
	if ( form ) {
		form.addEventListener( 'invalid', function ( e ) {
			var k = steps.indexOf( e.target.closest( '.meetable-step' ) );
			if ( k > -1 && k !== current ) {
				show( k, false );
				setTimeout( function () { e.target.reportValidity(); }, 0 );
			}
		}, true );
	}

	show( 0, false );
} )();
