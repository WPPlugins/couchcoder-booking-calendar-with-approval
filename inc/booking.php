<?php
namespace Meetable\Booking;

use Meetable;
use Meetable\Events;
use Meetable\Slots;
use Meetable\Store;

defined( 'ABSPATH' ) || exit;

// Every booking and status change goes through here, under Store\lock(), so a slot is never given twice.

function ts( string $mysql_utc ): int {
	return (int) strtotime( $mysql_utc . ' UTC' );
}

function busy( int $from, int $to, int $exclude_id = 0 ): array {
	$out   = array();
	$modes = array();
	foreach ( Store\in_range( $from, $to, array( 'pending', 'confirmed' ) ) as $b ) {
		$event_id = (int) $b['event_id'];
		$modes[ $event_id ] ??= Events\settings( $event_id )['pending'];
		if ( (int) $b['id'] !== $exclude_id && Meetable\blocks( $b['status'], $modes[ $event_id ] ) ) {
			$out[] = array( ts( $b['start_utc'] ), ts( $b['end_utc'] ) );
		}
	}
	return $out;
}

function error( string $code, string $message, int $status, array $data = array() ): \WP_Error {
	return new \WP_Error( $code, $message, array( 'status' => $status ) + $data );
}

function busy_error(): \WP_Error {
	return error( 'meetable_busy', __( 'The booking system is busy. Please try again.', 'couchcoder-booking-calendar-with-approval' ), 503 );
}

function create( int $event_id, int $start, array $customer, int $now ) {
	$post = get_post( $event_id );
	if ( ! $post || Events\POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
		return error( 'meetable_no_event', __( 'This event type does not exist.', 'couchcoder-booking-calendar-with-approval' ), 404 );
	}

	$c = array();
	foreach ( array( 'name', 'email', 'phone', 'notes', 'tz' ) as $k ) {
		$c[ $k ] = isset( $customer[ $k ] ) && is_scalar( $customer[ $k ] ) ? (string) $customer[ $k ] : '';
	}
	$c['name']  = sanitize_text_field( $c['name'] );
	$c['email'] = sanitize_email( $c['email'] );
	$c['phone'] = sanitize_text_field( $c['phone'] );
	$c['notes'] = sanitize_textarea_field( $c['notes'] );
	$invalid    = array(
		'name'  => '' === $c['name'] || mb_strlen( $c['name'] ) > 100,
		'email' => ! is_email( $c['email'] ) || strlen( $c['email'] ) > 100, // Column is varchar(100).
		'phone' => mb_strlen( $c['phone'] ) > 30,
		'notes' => mb_strlen( $c['notes'] ) > 2000,
	);
	foreach ( $invalid as $field => $bad ) {
		if ( $bad ) {
			/* translators: %s: form field name */
			return error( 'meetable_invalid', sprintf( __( 'Please check the %s field.', 'couchcoder-booking-calendar-with-approval' ), $field ), 400, array( 'field' => $field ) );
		}
	}
	if ( ! in_array( $c['tz'], timezone_identifiers_list(), true ) ) {
		$c['tz'] = wp_timezone_string();
	}

	$s = Events\settings( $event_id );
	if ( ! Store\lock() ) {
		return busy_error();
	}
	try {
		if ( ! Slots\is_slot( $s, wp_timezone(), $start, busy( $start - DAY_IN_SECONDS, $start + DAY_IN_SECONDS ), $now ) ) {
			return error( 'meetable_taken', __( 'This time is no longer available.', 'couchcoder-booking-calendar-with-approval' ), 409 );
		}
		$id = Store\insert( array(
			'event_id'  => $event_id,
			'start_utc' => gmdate( 'Y-m-d H:i:s', $start ),
			'end_utc'   => gmdate( 'Y-m-d H:i:s', $start + $s['duration'] * 60 ),
			'status'    => Meetable\initial_status( $s ),
		) + $c );
	} finally {
		Store\unlock();
	}
	$row = $id ? Store\get( $id ) : null;
	if ( ! $row ) {
		return error( 'meetable_error', __( 'The booking could not be saved.', 'couchcoder-booking-calendar-with-approval' ), 500 );
	}
	do_action( 'meetable_booking_status_changed', $row, '', 'customer' );
	return $row;
}

// $now is part of the interface for callers that act at a given time; status rules don't need it yet.
function transition( int $id, string $to, string $by, string $message = '', int $now = 0 ) {
	if ( ! Store\lock() ) {
		return busy_error();
	}
	$changed = array(); // [ id, old status, by ] in the order the actions fire.
	try {
		$row = Store\get( $id );
		if ( ! $row ) {
			return error( 'meetable_not_found', __( 'Booking not found.', 'couchcoder-booking-calendar-with-approval' ), 404 );
		}
		if ( ! Meetable\can_transition( $row['status'], $to ) ) {
			return error( 'meetable_bad_transition', __( 'This booking can no longer be changed that way.', 'couchcoder-booking-calendar-with-approval' ), 409 );
		}
		$start = ts( $row['start_utc'] );
		$end   = ts( $row['end_utc'] );
		if ( 'confirmed' === $to ) {
			foreach ( Store\in_range( $start, $end, array( 'confirmed' ) ) as $other ) {
				if ( (int) $other['id'] !== $id ) {
					return error( 'meetable_conflict', __( 'Another confirmed booking now uses this time.', 'couchcoder-booking-calendar-with-approval' ), 409 );
				}
			}
		}
		if ( ! Store\update( $id, array( 'status' => $to ) + ( '' !== $message ? array( 'admin_message' => $message ) : array() ) ) ) {
			return error( 'meetable_error', __( 'The booking could not be updated.', 'couchcoder-booking-calendar-with-approval' ), 500 );
		}
		$changed[] = array( $id, $row['status'], $by );

		if ( 'confirmed' === $to && 'open' === Events\settings( (int) $row['event_id'] )['pending'] ) {
			foreach ( Store\in_range( $start, $end, array( 'pending' ) ) as $other ) {
				if ( (int) $other['id'] !== $id ) {
					if ( Store\update( (int) $other['id'], array( 'status' => 'declined', 'admin_message' => __( 'This time was given to another booking.', 'couchcoder-booking-calendar-with-approval' ) ) ) ) {
						$changed[] = array( (int) $other['id'], 'pending', 'system' );
					}
				}
			}
		}
	} finally {
		Store\unlock();
	}
	foreach ( $changed as list( $cid, $old, $cby ) ) {
		do_action( 'meetable_booking_status_changed', Store\get( $cid ), $old, $cby );
	}
	return Store\get( $id );
}

function expire_overdue( int $now ): int {
	$count  = 0;
	$expiry = array();
	// Pending rows start at most max_days (≤ 365) + notice ahead of when they were made, so two years covers all.
	foreach ( Store\in_range( 0, $now + 2 * YEAR_IN_SECONDS, array( 'pending' ) ) as $b ) {
		$event_id = (int) $b['event_id'];
		$expiry[ $event_id ] ??= Events\settings( $event_id )['expiry_hours'];
		if ( Meetable\is_overdue( $b, $expiry[ $event_id ], $now ) && ! is_wp_error( transition( (int) $b['id'], 'expired', 'system', '', $now ) ) ) {
			++$count;
		}
	}
	return $count;
}

function run_expiry(): void {
	expire_overdue( time() );
}

function schedule(): void {
	if ( ! wp_next_scheduled( 'meetable_expire' ) ) {
		wp_schedule_event( time(), 'hourly', 'meetable_expire' );
	}
}

function unschedule(): void {
	wp_clear_scheduled_hook( 'meetable_expire' );
}

add_action( 'init', __NAMESPACE__ . '\schedule' );
add_action( 'meetable_expire', __NAMESPACE__ . '\run_expiry' );
register_deactivation_hook( MEETABLE_FILE, __NAMESPACE__ . '\unschedule' );
