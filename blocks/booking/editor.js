( function ( wp ) {
	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;

	wp.blocks.registerBlockType( 'meetable/booking', {
		edit: function ( props ) {
			var options = useState( [ { value: 0, label: '…' } ] );
			useEffect( function () {
				wp.apiFetch( { path: '/wp/v2/meetable_event?per_page=100' } ).then( function ( events ) {
					options[ 1 ]( [ { value: 0, label: wp.i18n.__( 'Choose an event type', 'couchcoder-booking-calendar-with-approval' ) } ].concat(
						events.map( function ( e ) { return { value: e.id, label: e.title.rendered }; } )
					) );
				} );
			}, [] );
			return el( 'div', {},
				el( wp.components.SelectControl, {
					label: wp.i18n.__( 'Event type', 'couchcoder-booking-calendar-with-approval' ),
					value: props.attributes.eventId,
					options: options[ 0 ],
					onChange: function ( v ) { props.setAttributes( { eventId: parseInt( v, 10 ) || 0 } ); }
				} ),
				el( wp.serverSideRender, { block: 'meetable/booking', attributes: props.attributes } )
			);
		},
		save: function () { return null; }
	} );
}( window.wp ) );
