<?php
namespace Meetable\Front;

use Meetable\Emails;
use Meetable\Events;

defined( 'ABSPATH' ) || exit;

function register(): void {
	$url = plugins_url( 'assets/', MEETABLE_FILE );
	wp_register_style( 'meetable-booking', $url . 'booking.css', array(), MEETABLE_VERSION );
	wp_register_script( 'meetable-booking', $url . 'booking.js', array(), MEETABLE_VERSION, true );
	wp_localize_script( 'meetable-booking', 'meetableL10n', array(
		'approval'  => __( "Request sent. You'll get an email when it's confirmed.", 'couchcoder-booking-calendar-with-approval' ),
		'auto'      => __( 'Confirmed. A confirmation email is on its way.', 'couchcoder-booking-calendar-with-approval' ),
		'taken'     => __( 'That time was just taken. Please pick another.', 'couchcoder-booking-calendar-with-approval' ),
		'error'     => __( 'Something went wrong. Please try again.', 'couchcoder-booking-calendar-with-approval' ),
		'loading'   => __( 'Loading times…', 'couchcoder-booking-calendar-with-approval' ),
		'dayEmpty'  => __( 'No times are left on that day.', 'couchcoder-booking-calendar-with-approval' ),
		'startOfWeek' => (int) get_option( 'start_of_week', 0 ),
		'noSlots'   => __( 'No times available this month.', 'couchcoder-booking-calendar-with-approval' ),
		'pickDay'   => __( 'Pick a day to see available times.', 'couchcoder-booking-calendar-with-approval' ),
		'times'     => __( 'Available times', 'couchcoder-booking-calendar-with-approval' ),
		'timezone'  => __( 'Times are shown in your time zone:', 'couchcoder-booking-calendar-with-approval' ),
		'prev'      => __( 'Previous month', 'couchcoder-booking-calendar-with-approval' ),
		'next'      => __( 'Next month', 'couchcoder-booking-calendar-with-approval' ),
		'name'      => __( 'Your name', 'couchcoder-booking-calendar-with-approval' ),
		'email'     => __( 'Email', 'couchcoder-booking-calendar-with-approval' ),
		'phone'     => __( 'Phone (optional)', 'couchcoder-booking-calendar-with-approval' ),
		'notes'     => __( 'Anything we should know?', 'couchcoder-booking-calendar-with-approval' ),
		'book'      => __( 'Book', 'couchcoder-booking-calendar-with-approval' ),
		'request'   => __( 'Request this time', 'couchcoder-booking-calendar-with-approval' ),
		/* translators: %d: number of open times */
		'open'      => __( '%d open', 'couchcoder-booking-calendar-with-approval' ),
		/* translators: %d: number of open times */
		'left'      => __( '%d left', 'couchcoder-booking-calendar-with-approval' ),
		'full'      => __( 'Full', 'couchcoder-booking-calendar-with-approval' ),
		/* translators: 1: date, 2: number of open times */
		'dayOpen'   => __( '%1$s, %2$d times available', 'couchcoder-booking-calendar-with-approval' ),
		/* translators: %s: date */
		'dayOpenOne' => __( '%s, 1 time available', 'couchcoder-booking-calendar-with-approval' ),
		/* translators: %s: date */
		'dayFull'   => __( '%s, fully booked', 'couchcoder-booking-calendar-with-approval' ),
	) );
	register_block_type( __DIR__ . '/../blocks/booking', array( 'render_callback' => static fn( array $a ): string => render( (int) ( $a['eventId'] ?? 0 ) ) ) );
}

function render( int $event_id ): string {
	$post = $event_id ? get_post( $event_id ) : null;
	if ( ! $post || Events\POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
		return current_user_can( 'edit_posts' ) ? '<p class="meetable-notice">' . esc_html__( 'Choose an event type.', 'couchcoder-booking-calendar-with-approval' ) . '</p>' : '';
	}
	wp_enqueue_style( 'meetable-booking' );
	wp_enqueue_script( 'meetable-booking' );

	$s      = Events\settings( $event_id );
	$brand  = Emails\branding();
	$accent = sanitize_hex_color( (string) $brand['accent_color'] ) ?: '#2563eb';
	$out    = sprintf(
		'<div class="meetable" data-event="%d" data-rest="%s" data-days="%d" style="--meetable-accent:%s">',
		$event_id,
		esc_url( rest_url( 'meetable/v1/' ) ),
		(int) $s['max_days'],
		esc_attr( $accent )
	);
	$out .= '<h3 class="meetable-title">' . esc_html( get_the_title( $post ) ) . '</h3>';
	$meta = array(
		/* translators: %d: minutes */
		sprintf( _n( '%d minute', '%d minutes', (int) $s['duration'], 'couchcoder-booking-calendar-with-approval' ), (int) $s['duration'] ),
	);
	if ( '' !== $s['location'] ) {
		$meta[] = $s['location'];
	}
	$out .= '<p class="meetable-meta">' . esc_html( implode( ' · ', $meta ) ) . '</p>';
	$out .= '<div class="meetable-app"></div>';
	$out .= '<noscript><p>' . esc_html__( 'Please enable JavaScript to book a time.', 'couchcoder-booking-calendar-with-approval' ) . '</p></noscript>';
	if ( $brand['show_credit'] ) {
		$logo  = esc_url( (string) $brand['logo_url'] );
		$label = 'Couch Coder' === $brand['name'] ? __( 'Scheduling by Couch Coder', 'couchcoder-booking-calendar-with-approval' ) : (string) $brand['name'];
		$out  .= '<p class="meetable-credit"><a class="meetable-brand" href="' . esc_url( (string) $brand['url'] ) . '" rel="noopener">'
			. ( '' !== $logo ? '<img src="' . $logo . '" alt="' . esc_attr( (string) $brand['name'] ) . '">' : esc_html( $label ) )
			. '</a></p>';
	}
	return $out . '</div>';
}

function shortcode( $atts ): string {
	$ref = (string) ( shortcode_atts( array( 'event' => '' ), $atts )['event'] );
	$id  = ctype_digit( $ref ) ? (int) $ref : 0;
	if ( ! $id && '' !== $ref ) {
		$post = get_page_by_path( sanitize_title( $ref ), OBJECT, Events\POST_TYPE );
		$id   = $post ? $post->ID : 0;
	}
	return render( $id );
}

add_action( 'init', __NAMESPACE__ . '\register' );
add_shortcode( 'couchcoder_booking', __NAMESPACE__ . '\shortcode' );
add_shortcode( 'meetable', __NAMESPACE__ . '\shortcode' ); // The old name, so pages made before 0.2.0 keep working.
