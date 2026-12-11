<?php
namespace Meetable\Cancel;

use Meetable\Booking;
use Meetable\Emails;
use Meetable\Store;

defined( 'ABSPATH' ) || exit;

// The emailed link only shows this page; cancelling takes a POST, because mail scanners open links.

function token( $raw ): string {
	return is_string( $raw ) && preg_match( '/^[a-f0-9]{32}$/', $raw ) ? $raw : '';
}

function render(): void {
	// phpcs:ignore WordPress.Security.NonceVerification -- read-only page; the button below carries a nonce.
	if ( ! isset( $_GET['meetable_cancel'] ) ) {
		return;
	}
	$token = token( sanitize_text_field( wp_unslash( $_GET['meetable_cancel'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$b     = $token ? Store\by_token( $token ) : null;
	nocache_headers();
	header( 'Referrer-Policy: no-referrer' ); // The token is in the URL.
	status_header( 200 );
	$block = wp_is_block_theme(); // Block themes have no header.php; get_header() would fall back to deprecated theme-compat.
	if ( $block ) {
		echo '<!doctype html><html ' . get_language_attributes() . '><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '"><meta name="viewport" content="width=device-width, initial-scale=1">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_language_attributes() returns escaped attributes.
		wp_head();
		echo '</head><body class="' . esc_attr( implode( ' ', get_body_class() ) ) . '">';
		wp_body_open();
		echo '<div class="wp-site-blocks">';
		block_template_part( 'header' );
	} else {
		get_header();
	}
	echo '<main class="meetable-cancel" style="max-width:560px;margin:2em auto;padding:0 1em">';
	if ( $b && 'cancelled' === $b['status'] ) {
		echo '<p>' . esc_html__( 'This booking has been cancelled.', 'couchcoder-booking-calendar-with-approval' ) . '</p>';
	} elseif ( ! $b || ! \Meetable\can_transition( $b['status'], 'cancelled' ) ) {
		echo '<p>' . esc_html__( "This booking can't be cancelled any more.", 'couchcoder-booking-calendar-with-approval' ) . '</p>';
	} else {
		/* translators: 1: event title, 2: date and time */
		echo '<p>' . esc_html( sprintf( __( 'Cancel %1$s on %2$s?', 'couchcoder-booking-calendar-with-approval' ), Emails\title( $b ), Emails\when( $b, true ) ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'meetable_cancel', '_wpnonce', false );
		echo '<input type="hidden" name="action" value="meetable_cancel"><input type="hidden" name="token" value="' . esc_attr( $token ) . '">';
		echo '<button type="submit">' . esc_html__( 'Cancel this booking', 'couchcoder-booking-calendar-with-approval' ) . '</button></form>';
	}
	echo '</main>';
	if ( $block ) {
		block_template_part( 'footer' );
		echo '</div>';
		wp_footer();
		echo '</body></html>';
	} else {
		get_footer();
	}
	exit;
}

function handle(): void {
	if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'meetable_cancel' ) ) {
		wp_die( esc_html__( 'This page has expired. Please open the link in your email again.', 'couchcoder-booking-calendar-with-approval' ), '', array( 'response' => 403 ) );
	}
	$token = token( isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '' );
	$b     = $token ? Store\by_token( $token ) : null;
	if ( $b ) {
		Booking\transition( (int) $b['id'], 'cancelled', 'customer' ); // A refused change shows on the page below.
	}
	wp_safe_redirect( home_url( '/?meetable_cancel=' . $token ) );
	exit;
}

add_action( 'template_redirect', __NAMESPACE__ . '\render' );
add_action( 'admin_post_meetable_cancel', __NAMESPACE__ . '\handle' );
add_action( 'admin_post_nopriv_meetable_cancel', __NAMESPACE__ . '\handle' );
