<?php
namespace Meetable\Rest;

use Meetable\Booking;
use Meetable\Events;
use Meetable\Slots;
use Meetable\Store;

defined( 'ABSPATH' ) || exit;

const NS         = 'meetable/v1';
const RATE_LIMIT = 20; // Bookings per IP per hour.
const STATUSES   = array( 'pending', 'confirmed', 'declined', 'expired', 'cancelled' );

function bad( string $field, string $message ): \WP_Error {
	return new \WP_Error( 'meetable_invalid', $message, array( 'status' => 400, 'field' => $field ) );
}

// shortcut: REMOTE_ADDR only; behind a proxy all visitors share one IP — read the proxy header if a site needs it.
function rate_key(): string {
	return 'meetable_rl_' . md5( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
}

// Site-timezone day boundaries: [ start of $from, start of the day after $to ] as timestamps, or WP_Error.
function day_range( \WP_REST_Request $r ) {
	$tz  = wp_timezone();
	$out = array();
	foreach ( array( 'from', 'to' ) as $k ) {
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $r[ $k ], $tz );
		if ( ! $d || $d->format( 'Y-m-d' ) !== (string) $r[ $k ] ) {
			return bad( $k, __( 'Dates must look like YYYY-MM-DD.', 'couchcoder-booking-calendar-with-approval' ) );
		}
		$out[ $k ] = $d;
	}
	if ( $out['to'] < $out['from'] || $out['from']->diff( $out['to'] )->days > 42 ) {
		return bad( 'to', __( 'Choose a range of at most 42 days.', 'couchcoder-booking-calendar-with-approval' ) );
	}
	return array( $out['from']->getTimestamp(), $out['to']->modify( '+1 day' )->getTimestamp() );
}

function slots( \WP_REST_Request $r ) {
	$id   = (int) $r['id'];
	$post = get_post( $id );
	if ( ! $post || Events\POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
		return new \WP_Error( 'meetable_no_event', __( 'This event type does not exist.', 'couchcoder-booking-calendar-with-approval' ), array( 'status' => 404 ) );
	}
	$range = day_range( $r );
	if ( is_wp_error( $range ) ) {
		return $range;
	}
	$s     = Events\settings( $id );
	$now   = time();
	$tz    = wp_timezone();
	$slots = Slots\generate( $s, $tz, $range[0], $range[1], Booking\busy( $range[0] - DAY_IN_SECONDS, $range[1] + DAY_IN_SECONDS ), $now );
	$taken = array_diff( Slots\generate( $s, $tz, $range[0], $range[1], array(), $now ), $slots ); // Same $now, so past slots are in neither.
	return array(
		'timezone' => wp_timezone_string(),
		'mode'     => $s['mode'],
		'duration' => $s['duration'],
		'slots'    => array_map( fn( $t ) => gmdate( 'Y-m-d\TH:i:s\Z', $t ), $slots ),
		'taken'    => array_map( fn( $t ) => gmdate( 'Y-m-d\TH:i:s\Z', $t ), array_values( $taken ) ),
	);
}

function create_booking( \WP_REST_Request $r ) {
	if ( '' !== trim( (string) $r['website'] ) ) { // Honeypot: pretend it worked, store nothing.
		return new \WP_REST_Response( array( 'id' => 0, 'status' => 'pending' ), 201 );
	}
	$start = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i:s\Z', (string) $r['start'], new \DateTimeZone( 'UTC' ) );
	if ( ! $start || $start->format( 'Y-m-d\TH:i:s\Z' ) !== $r['start'] ) {
		return bad( 'start', __( 'The start time is not valid.', 'couchcoder-booking-calendar-with-approval' ) );
	}
	$key   = rate_key();
	$count = (int) get_transient( $key );
	if ( $count >= RATE_LIMIT ) {
		return new \WP_Error( 'meetable_rate_limited', __( 'Too many bookings. Please try again later.', 'couchcoder-booking-calendar-with-approval' ), array( 'status' => 429 ) );
	}
	set_transient( $key, $count + 1, HOUR_IN_SECONDS );

	$customer = array();
	foreach ( array( 'name', 'email', 'phone', 'notes', 'tz' ) as $k ) {
		$customer[ $k ] = $r[ $k ];
	}
	$row = Booking\create( (int) $r['event_id'], $start->getTimestamp(), $customer, time() );
	return is_wp_error( $row ) ? $row : new \WP_REST_Response( array( 'id' => (int) $row['id'], 'status' => $row['status'] ), 201 );
}

function list_bookings( \WP_REST_Request $r ) {
	$range = day_range( $r );
	if ( is_wp_error( $range ) ) {
		return $range;
	}
	$statuses = $r['status'] ? array_values( array_intersect( explode( ',', (string) $r['status'] ), STATUSES ) ) : STATUSES;
	$out      = array();
	foreach ( Store\in_range( $range[0], $range[1], $statuses ) as $b ) {
		$out[] = array(
			'id'          => (int) $b['id'],
			'event_id'    => (int) $b['event_id'],
			'event_title' => get_the_title( (int) $b['event_id'] ),
			'start_utc'   => $b['start_utc'],
			'end_utc'     => $b['end_utc'],
			'status'      => $b['status'],
			'name'        => $b['name'],
			'email'       => $b['email'],
		);
	}
	// shortcut: one generate() per published event per call; fine at the 42-day cap, cache if event counts grow.
	// Open slots per site-local day, summed over every published event type.
	$open = array();
	$busy = Booking\busy( $range[0] - DAY_IN_SECONDS, $range[1] + DAY_IN_SECONDS );
	$now  = time();
	foreach ( get_posts( array( 'post_type' => Events\POST_TYPE, 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) ) as $event_id ) {
		foreach ( Slots\generate( Events\settings( (int) $event_id ), wp_timezone(), $range[0], $range[1], $busy, $now ) as $t ) {
			$day          = wp_date( 'Y-m-d', $t );
			$open[ $day ] = ( $open[ $day ] ?? 0 ) + 1;
		}
	}
	return array( 'bookings' => $out, 'open' => (object) $open );
}

function set_status( \WP_REST_Request $r ) {
	$row = Booking\transition( (int) $r['id'], (string) $r['status'], 'admin', (string) $r['message'] );
	return is_wp_error( $row ) ? $row : array( 'id' => (int) $row['id'], 'status' => $row['status'] );
}

function register(): void {
	$admin = static fn() => current_user_can( \Meetable\Caps\CAP );
	$str   = array( 'type' => 'string', 'default' => '' );
	$dates = array(
		'from' => array( 'type' => 'string', 'required' => true ),
		'to'   => array( 'type' => 'string', 'required' => true ),
	);

	register_rest_route( NS, '/events/(?P<id>\d+)/slots', array(
		'methods'             => 'GET',
		'callback'            => __NAMESPACE__ . '\slots',
		'permission_callback' => '__return_true',
		'args'                => $dates,
	) );
	register_rest_route( NS, '/bookings', array(
		array(
			'methods'             => 'POST',
			'callback'            => __NAMESPACE__ . '\create_booking',
			'permission_callback' => '__return_true',
			'args'                => array(
				'event_id' => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ),
				'start'    => array( 'type' => 'string', 'required' => true ),
				'name'     => $str,
				'email'    => $str,
				'phone'    => $str,
				'notes'    => $str,
				'tz'       => $str,
				'website'  => $str,
			),
		),
		array(
			'methods'             => 'GET',
			'callback'            => __NAMESPACE__ . '\list_bookings',
			'permission_callback' => $admin,
			'args'                => $dates + array( 'status' => $str ),
		),
	) );
	register_rest_route( NS, '/bookings/(?P<id>\d+)/status', array(
		'methods'             => 'POST',
		'callback'            => __NAMESPACE__ . '\set_status',
		'permission_callback' => $admin,
		'args'                => array(
			'status'  => array( 'type' => 'string', 'required' => true ),
			'message' => $str,
		),
	) );
}

add_action( 'rest_api_init', __NAMESPACE__ . '\register' );
