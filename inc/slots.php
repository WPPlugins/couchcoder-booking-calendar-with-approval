<?php
namespace Meetable\Slots;

defined( 'ABSPATH' ) || exit;

// Pure functions (unit-testable without WordPress).

const DEFAULTS = array(
	'duration'      => 30,
	'location'      => '',
	'weekly'        => array(),
	'overrides'     => array(),
	'buffer_before' => 0,
	'buffer_after'  => 0,
	'min_notice'    => 4,
	'max_days'      => 60,
	'mode'          => 'approval',
	'pending'       => 'hold',
	'expiry_hours'  => 48,
);

function clamp_int( $value, int $min, int $max ): int {
	return max( $min, min( $max, (int) $value ) );
}

function clean_ranges( $ranges ): array {
	$out = array();
	foreach ( (array) $ranges as $r ) {
		$ok = is_array( $r ) && isset( $r[0], $r[1] ) && is_string( $r[0] ) && is_string( $r[1] )
			&& preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $r[0] ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $r[1] )
			&& $r[1] > $r[0];
		if ( $ok ) {
			$out[] = array( $r[0], $r[1] );
		}
	}
	return $out;
}

function normalize( array $raw ): array {
	$s = array_merge( DEFAULTS, $raw );

	$s['duration']      = clamp_int( $s['duration'], 5, 480 );
	$s['buffer_before'] = clamp_int( $s['buffer_before'], 0, 240 );
	$s['buffer_after']  = clamp_int( $s['buffer_after'], 0, 240 );
	$s['min_notice']    = clamp_int( $s['min_notice'], 0, 720 );
	$s['max_days']      = clamp_int( $s['max_days'], 1, 365 );
	$s['expiry_hours']  = clamp_int( $s['expiry_hours'], 1, 720 );
	$s['mode']          = in_array( $s['mode'], array( 'auto', 'approval' ), true ) ? $s['mode'] : DEFAULTS['mode'];
	$s['pending']       = in_array( $s['pending'], array( 'hold', 'open' ), true ) ? $s['pending'] : DEFAULTS['pending'];
	$s['location']      = is_string( $s['location'] ) ? $s['location'] : '';

	$weekly = array();
	foreach ( (array) $s['weekly'] as $day => $ranges ) {
		if ( is_numeric( $day ) && (int) $day >= 0 && (int) $day <= 6 ) {
			$weekly[ (int) $day ] = clean_ranges( $ranges );
		}
	}
	$s['weekly'] = $weekly;

	$overrides = array();
	foreach ( (array) $s['overrides'] as $date => $ranges ) {
		if ( is_string( $date ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$overrides[ $date ] = clean_ranges( $ranges );
		}
	}
	$s['overrides'] = $overrides;

	return $s;
}

function generate( array $s, \DateTimeZone $tz, int $from, int $to, array $busy, int $now ): array {
	$min_start = $now + $s['min_notice'] * 3600;
	$max_start = $now + $s['max_days'] * 86400;
	$step      = $s['duration'] * 60;
	$before    = $s['buffer_before'] * 60;
	$after     = $s['buffer_after'] * 60;
	$out       = array();

	$day = ( new \DateTimeImmutable( '@' . $from ) )->setTimezone( $tz )->setTime( 0, 0 );
	while ( $day->getTimestamp() < $to ) {
		$date   = $day->format( 'Y-m-d' );
		$ranges = array_key_exists( $date, $s['overrides'] ) ? $s['overrides'][ $date ] : ( $s['weekly'][ (int) $day->format( 'w' ) ] ?? array() );
		foreach ( $ranges as $r ) {
			list( $h0, $m0 ) = explode( ':', $r[0] );
			list( $h1, $m1 ) = explode( ':', $r[1] );
			$end             = $day->setTime( (int) $h1, (int) $m1 )->getTimestamp();
			for ( $t = $day->setTime( (int) $h0, (int) $m0 ); $t->getTimestamp() + $step <= $end; $t = $t->modify( '+' . $s['duration'] . ' minutes' ) ) {
				$start = $t->getTimestamp();
				if ( $start < $from || $start >= $to || $start < $min_start || $start > $max_start ) {
					continue;
				}
				foreach ( $busy as $b ) {
					if ( $start - $before < $b[1] && $start + $step + $after > $b[0] ) {
						continue 2;
					}
				}
				$out[] = $start;
			}
		}
		$day = $day->modify( '+1 day' )->setTime( 0, 0 );
	}

	sort( $out );
	return $out;
}

function is_slot( array $s, \DateTimeZone $tz, int $start, array $busy, int $now ): bool {
	return in_array( $start, generate( $s, $tz, $start - 86400, $start + 86400, $busy, $now ), true );
}
