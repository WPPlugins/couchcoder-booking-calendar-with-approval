<?php
namespace Meetable;

defined( 'ABSPATH' ) || exit;

// Pure functions (unit-testable without WordPress).

function initial_status( array $settings ): string {
	return ( $settings['mode'] ?? '' ) === 'auto' ? 'confirmed' : 'pending';
}

function blocks( string $status, string $pending_mode ): bool {
	return 'confirmed' === $status || ( 'pending' === $status && 'hold' === $pending_mode );
}

function can_transition( string $from, string $to ): bool {
	$allowed = array(
		'pending'   => array( 'confirmed', 'declined', 'expired', 'cancelled' ),
		'confirmed' => array( 'cancelled' ),
	);
	return in_array( $to, $allowed[ $from ] ?? array(), true );
}

function overlaps( int $a0, int $a1, int $b0, int $b1 ): bool {
	return $a0 < $b1 && $b0 < $a1;
}

function is_overdue( array $booking, int $expiry_hours, int $now ): bool {
	return 'pending' === ( $booking['status'] ?? '' )
		&& strtotime( $booking['created_at'] . ' UTC' ) + $expiry_hours * 3600 <= $now;
}

function sign( int $id, string $action, int $expires, string $key ): string {
	return '' === $key ? '' : hash_hmac( 'sha256', "$id|$action|$expires", $key );
}

function verify( int $id, string $action, int $expires, string $sig, string $key, int $now ): bool {
	return '' !== $key && '' !== $sig && $now <= $expires && hash_equals( sign( $id, $action, $expires, $key ), $sig );
}

function ics_escape( string $text ): string {
	return str_replace( array( '\\', ',', ';', "\r\n", "\n", "\r" ), array( '\\\\', '\\,', '\;', '\\n', '\\n', '\\n' ), $text );
}

// RFC 5545 §3.1: fold at 75 octets, continuation lines start with a space; never split a UTF-8 character.
function ics_fold( string $line ): string {
	$out   = '';
	$limit = 75;
	while ( strlen( $line ) > $limit ) {
		$cut = $limit;
		while ( $cut > 0 && 0x80 === ( ord( $line[ $cut ] ) & 0xC0 ) ) {
			--$cut;
		}
		$out  .= substr( $line, 0, $cut ) . "\r\n ";
		$line  = substr( $line, $cut );
		$limit = 74; // The leading space of a continuation line counts too.
	}
	return $out . $line;
}

function ics( array $booking, string $title, string $location, string $host ): string {
	$utc   = static function ( string $mysql ): string {
		return gmdate( 'Ymd\THis\Z', strtotime( $mysql . ' UTC' ) );
	};
	$lines = array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//Couch Coder//Booking Calendar//EN',
		'METHOD:PUBLISH',
		'BEGIN:VEVENT',
		'UID:meetable-' . (int) $booking['id'] . '@' . $host,
		'DTSTAMP:' . $utc( $booking['start_utc'] ),
		'DTSTART:' . $utc( $booking['start_utc'] ),
		'DTEND:' . $utc( $booking['end_utc'] ),
		'SUMMARY:' . ics_escape( $title ),
		'LOCATION:' . ics_escape( $location ),
		'END:VEVENT',
		'END:VCALENDAR',
	);
	return implode( "\r\n", array_map( __NAMESPACE__ . '\ics_fold', $lines ) ) . "\r\n";
}

function emails_for( string $old, string $new, string $by ): array {
	if ( '' === $old ) {
		return 'pending' === $new
			? array( array( 'customer', 'received' ), array( 'admin', 'new_request' ) )
			: array( array( 'customer', 'confirmed' ), array( 'admin', 'new_booking' ) );
	}
	if ( 'cancelled' === $new ) {
		return 'customer' === $by
			? array( array( 'customer', 'cancelled' ), array( 'admin', 'customer_cancelled' ) )
			: array( array( 'customer', 'cancelled' ) );
	}
	if ( 'pending' === $old && in_array( $new, array( 'confirmed', 'declined', 'expired' ), true ) ) {
		return array( array( 'customer', $new ) );
	}
	return array();
}
