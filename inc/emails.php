<?php
namespace Meetable\Emails;

use Meetable;
use Meetable\Booking;
use Meetable\Events;

defined( 'ABSPATH' ) || exit;

const CREDIT_URL = 'https://couchcoder.shop/';
const WHEN       = 'l j F Y, g:i a T';

function branding(): array {
	return apply_filters( 'meetable_branding', array(
		'name'         => 'Couch Coder',
		'logo_url'     => '',
		'url'          => CREDIT_URL,
		'accent_color' => '#2563eb',
		'show_credit'  => 'yes' === get_option( 'meetable_credit' ),
		'show_admin_badge' => true,
		'show_email_credit' => true, // Emails aren't the public site; only Pro's white-label turns this off.
	) );
}

function title( array $b ): string {
	return (string) get_post_field( 'post_title', (int) $b['event_id'] );
}

function key(): string {
	return wp_salt( 'auth' );
}

function cancel_url( array $b ): string {
	return home_url( '/?meetable_cancel=' . $b['token'] );
}

function quick_url( array $b, string $do ): string {
	$exp = Booking\ts( $b['created_at'] ) + Events\settings( (int) $b['event_id'] )['expiry_hours'] * 3600;
	return admin_url( 'admin-post.php?action=meetable_quick&id=' . (int) $b['id'] . '&do=' . $do . '&exp=' . $exp . '&sig=' . Meetable\sign( (int) $b['id'], $do, $exp, key() ) );
}

function when( array $b, bool $customer ): string {
	$tz = $customer && in_array( $b['tz'], timezone_identifiers_list(), true ) ? new \DateTimeZone( $b['tz'] ) : wp_timezone();
	return wp_date( WHEN, Booking\ts( $b['start_utc'] ), $tz );
}

function subject( string $kind, array $b, string $event, string $when ): string {
	$name = $b['name'];
	$subjects = array(
		/* translators: %1$s: event title, %2$s: date and time, %3$s: customer name. */
		'received'           => __( 'Request received: %1$s on %2$s', 'couchcoder-booking-calendar-with-approval' ),
		/* translators: %1$s: event title, %2$s: date and time, %3$s: customer name. */
		'confirmed'          => __( 'Confirmed: %1$s on %2$s', 'couchcoder-booking-calendar-with-approval' ),
		/* translators: %1$s: event title, %2$s: date and time, %3$s: customer name. */
		'declined'           => __( 'Not available: %1$s on %2$s', 'couchcoder-booking-calendar-with-approval' ),
		/* translators: %1$s: event title, %2$s: date and time, %3$s: customer name. */
		'expired'            => __( 'Request expired: %1$s on %2$s', 'couchcoder-booking-calendar-with-approval' ),
		/* translators: %1$s: event title, %2$s: date and time, %3$s: customer name. */
		'cancelled'          => __( 'Cancelled: %1$s on %2$s', 'couchcoder-booking-calendar-with-approval' ),
		/* translators: %1$s: event title, %2$s: date and time, %3$s: customer name. */
		'new_request'        => __( 'New request: %1$s on %2$s from %3$s', 'couchcoder-booking-calendar-with-approval' ),
		/* translators: %1$s: event title, %2$s: date and time, %3$s: customer name. */
		'new_booking'        => __( 'New booking: %1$s on %2$s with %3$s', 'couchcoder-booking-calendar-with-approval' ),
		/* translators: %1$s: event title, %2$s: date and time, %3$s: customer name. */
		'customer_cancelled' => __( '%3$s cancelled %1$s on %2$s', 'couchcoder-booking-calendar-with-approval' ),
	);
	return sprintf( $subjects[ $kind ], $event, $when, $name );
}

function button( string $url, string $label, string $color ): string {
	return sprintf( '<p><a href="%s" style="display:inline-block;padding:10px 18px;background:%s;color:#fff;text-decoration:none;border-radius:4px;margin-right:8px">%s</a></p>', esc_url( $url ), esc_attr( $color ), esc_html( $label ) );
}

// Everything customer- or admin-typed goes through esc_html here.
function body_html( string $kind, array $b, string $event, string $when ): string {
	$brand  = branding();
	$color  = sanitize_hex_color( (string) $brand['accent_color'] ) ?: '#2563eb';
	$s      = Events\settings( (int) $b['event_id'] );
	$p      = static function ( string $text ): string {
		return '<p>' . esc_html( $text ) . '</p>';
	};
	$out    = '';
	$admin  = in_array( $kind, array( 'new_request', 'new_booking', 'customer_cancelled' ), true );
	$name   = $b['name'];
	$intro  = array(
		/* translators: %s: customer name */
		'received'           => sprintf( __( 'Hi %s, thanks for your request.', 'couchcoder-booking-calendar-with-approval' ), $name ),
		/* translators: %s: customer name */
		'confirmed'          => sprintf( __( 'Hi %s, your booking is confirmed.', 'couchcoder-booking-calendar-with-approval' ), $name ),
		/* translators: %s: customer name */
		'declined'           => sprintf( __( 'Hi %s, unfortunately that time is not available.', 'couchcoder-booking-calendar-with-approval' ), $name ),
		/* translators: %s: customer name */
		'expired'            => sprintf( __( 'Hi %s, your request was not answered in time and has expired.', 'couchcoder-booking-calendar-with-approval' ), $name ),
		/* translators: %s: customer name */
		'cancelled'          => sprintf( __( 'Hi %s, this booking was cancelled.', 'couchcoder-booking-calendar-with-approval' ), $name ),
		/* translators: %1$s: event title, %2$s: date and time, %3$s: customer name. */
		'new_request'        => __( 'Someone asked for a time. Approve or decline it:', 'couchcoder-booking-calendar-with-approval' ),
		/* translators: %1$s: event title, %2$s: date and time, %3$s: customer name. */
		'new_booking'        => __( 'A booking was confirmed automatically.', 'couchcoder-booking-calendar-with-approval' ),
		/* translators: %1$s: event title, %2$s: date and time, %3$s: customer name. */
		'customer_cancelled' => __( 'The customer cancelled this booking.', 'couchcoder-booking-calendar-with-approval' ),
	);
	$out   .= $p( $intro[ $kind ] );
	if ( 'received' === $kind ) {
		$out .= '<p><strong>' . esc_html__( 'This is a request, not a confirmation yet.', 'couchcoder-booking-calendar-with-approval' ) . '</strong> ' . esc_html__( "You'll get an email when it's confirmed.", 'couchcoder-booking-calendar-with-approval' ) . '</p>';
	}
	$out .= '<table cellpadding="4" style="border-collapse:collapse">';
	$rows = array( __( 'Event', 'couchcoder-booking-calendar-with-approval' ) => $event, __( 'When', 'couchcoder-booking-calendar-with-approval' ) => $when );
	if ( '' !== $s['location'] ) {
		$rows[ __( 'Where', 'couchcoder-booking-calendar-with-approval' ) ] = $s['location'];
	}
	if ( $admin ) {
		$rows += array( __( 'Name', 'couchcoder-booking-calendar-with-approval' ) => $name, __( 'Email', 'couchcoder-booking-calendar-with-approval' ) => $b['email'], __( 'Phone', 'couchcoder-booking-calendar-with-approval' ) => $b['phone'], __( 'Notes', 'couchcoder-booking-calendar-with-approval' ) => $b['notes'] );
	}
	foreach ( $rows as $label => $value ) {
		if ( '' !== $value ) {
			$out .= '<tr><th align="left" valign="top">' . esc_html( $label ) . '</th><td>' . nl2br( esc_html( $value ) ) . '</td></tr>';
		}
	}
	$out .= '</table>';
	if ( in_array( $kind, array( 'declined', 'expired' ), true ) && '' !== $b['admin_message'] ) {
		$out .= '<p>' . nl2br( esc_html( $b['admin_message'] ) ) . '</p>'; // Admin-typed, stored raw.
	}
	if ( 'new_request' === $kind ) {
		$out .= button( quick_url( $b, 'approve' ), __( 'Approve', 'couchcoder-booking-calendar-with-approval' ), $color ) . button( quick_url( $b, 'decline' ), __( 'Decline', 'couchcoder-booking-calendar-with-approval' ), '#6b7280' );
	}
	if ( in_array( $kind, array( 'received', 'confirmed' ), true ) ) {
		$out .= '<p><a href="' . esc_url( cancel_url( $b ) ) . '">' . esc_html__( 'Need to cancel?', 'couchcoder-booking-calendar-with-approval' ) . '</a></p>';
	}
	$head = ( $brand['logo_url'] ? '<img src="' . esc_url( $brand['logo_url'] ) . '" alt="" style="max-height:48px"> ' : '' ) . esc_html( $brand['name'] );
	$foot = ! empty( $brand['show_email_credit'] ) ? '<p style="font-size:12px;color:#6b7280"><a href="' . esc_url( (string) $brand['url'] ) . '">' . esc_html( 'Couch Coder' === $brand['name'] ? __( 'Scheduling by Couch Coder', 'couchcoder-booking-calendar-with-approval' ) : (string) $brand['name'] ) . '</a></p>' : '';
	return '<div style="font-family:sans-serif;max-width:560px;margin:0 auto"><h2 style="color:' . esc_attr( $color ) . '">' . $head . '</h2>' . $out . $foot . '</div>';
}

function send( string $who, string $kind, array $b ): void {
	$event   = title( $b );
	$to      = 'customer' === $who ? $b['email'] : ( get_option( 'meetable_notify_email' ) ?: get_option( 'admin_email' ) );
	$when    = when( $b, 'customer' === $who );
	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	$from    = (string) get_option( 'meetable_from_email' );
	if ( is_email( $from ) ) {
		$headers[] = 'From: ' . (string) get_option( 'meetable_from_name' ) . ' <' . $from . '>';
	}
	$files = array();
	if ( 'confirmed' === $kind ) {
		require_once ABSPATH . 'wp-admin/includes/file.php'; // wp_tempnam() is not loaded outside wp-admin.
		$file = wp_tempnam( 'meetable.ics' ); // Unguessable name; the customer sees the display name below.
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( $file && false !== file_put_contents( $file, Meetable\ics( $b, $event, Events\settings( (int) $b['event_id'] )['location'], $host ) ) ) {
			$files[ 'booking-' . (int) $b['id'] . '.ics' ] = $file;
		}
	}
	try {
		wp_mail( $to, subject( $kind, $b, $event, $when ), body_html( $kind, $b, $event, $when ), $headers, $files );
	} finally {
		foreach ( $files as $f ) {
			wp_delete_file( $f );
		}
	}
}

function on_status_changed( array $booking, string $old, string $by ): void {
	foreach ( Meetable\emails_for( $old, $booking['status'], $by ) as list( $who, $kind ) ) {
		send( $who, $kind, $booking );
	}
}

function quick(): void {
	$denied = static function () {
		wp_die( esc_html__( 'This link has expired. Open the booking in Booking Calendar to approve or decline it.', 'couchcoder-booking-calendar-with-approval' ), '', array( 'response' => 403 ) );
	};
	if ( ! current_user_can( \Meetable\Caps\CAP ) ) {
		$denied();
	}
	// phpcs:disable WordPress.Security.NonceVerification -- authorised by the HMAC signature below.
	$id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	$do  = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
	$exp = isset( $_GET['exp'] ) ? absint( $_GET['exp'] ) : 0;
	$sig = isset( $_GET['sig'] ) ? sanitize_text_field( wp_unslash( $_GET['sig'] ) ) : '';
	// phpcs:enable
	if ( ! in_array( $do, array( 'approve', 'decline' ), true ) || ! Meetable\verify( $id, $do, $exp, $sig, key(), time() ) ) {
		$denied();
	}
	$r    = Booking\transition( $id, 'approve' === $do ? 'confirmed' : 'declined', 'admin' );
	$args = array( 'page' => 'meetable-bookings', 'booking' => $id ) + ( is_wp_error( $r ) ? array( 'meetable_error' => $r->get_error_message() ) : array( 'meetable_done' => $do ) );
	wp_safe_redirect( add_query_arg( rawurlencode_deep( $args ), admin_url( 'admin.php' ) ) );
	exit;
}

add_action( 'meetable_booking_status_changed', __NAMESPACE__ . '\on_status_changed', 10, 3 );
add_action( 'admin_post_meetable_quick', __NAMESPACE__ . '\quick' );
add_action( 'admin_post_nopriv_meetable_quick', 'auth_redirect' ); // Logged-out: log in, then come back to this link.
