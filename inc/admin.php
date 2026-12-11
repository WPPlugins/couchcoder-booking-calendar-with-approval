<?php
namespace Meetable\Admin;

use Meetable;
use Meetable\Booking;
use Meetable\Emails;
use Meetable\Events;
use Meetable\Store;

defined( 'ABSPATH' ) || exit;

const PER_PAGE = 100; // shortcut: no pagination, the newest/soonest 100 per tab; add paging if a site outgrows it.

function pending_count(): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', Store\table(), 'pending' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the bookings table is custom.
}

// Menu titles are printed unescaped by WordPress, so this is built from translated text and an int only.
function menu_label(): string {
	$n = pending_count();
	return esc_html__( 'Booking Calendar', 'couchcoder-booking-calendar-with-approval' ) . ( $n > 0 ? ' <span class="awaiting-mod">' . $n . '</span>' : '' );
}

function menu(): void {
	add_menu_page( __( 'Booking Calendar', 'couchcoder-booking-calendar-with-approval' ), menu_label(), \Meetable\Caps\CAP, 'meetable', __NAMESPACE__ . '\page_calendar', 'dashicons-calendar-alt', 30 );
	add_submenu_page( 'meetable', __( 'Calendar', 'couchcoder-booking-calendar-with-approval' ), __( 'Calendar', 'couchcoder-booking-calendar-with-approval' ), \Meetable\Caps\CAP, 'meetable', __NAMESPACE__ . '\page_calendar' );
	add_submenu_page( 'meetable', __( 'Bookings', 'couchcoder-booking-calendar-with-approval' ), __( 'Bookings', 'couchcoder-booking-calendar-with-approval' ), \Meetable\Caps\CAP, 'meetable-bookings', __NAMESPACE__ . '\page_bookings' );
	add_submenu_page( 'meetable', __( 'Event types', 'couchcoder-booking-calendar-with-approval' ), __( 'Event types', 'couchcoder-booking-calendar-with-approval' ), \Meetable\Caps\CAP, 'edit.php?post_type=' . Events\POST_TYPE );
	// Without its own entry, WordPress files the add screen under Posts and refuses it to people who can't edit posts.
	add_submenu_page( 'meetable', __( 'Add Event Type', 'couchcoder-booking-calendar-with-approval' ), __( 'Add Event Type', 'couchcoder-booking-calendar-with-approval' ), \Meetable\Caps\CAP, 'post-new.php?post_type=' . Events\POST_TYPE );
	add_submenu_page( 'meetable', __( 'Settings', 'couchcoder-booking-calendar-with-approval' ), __( 'Settings', 'couchcoder-booking-calendar-with-approval' ), \Meetable\Caps\CAP, 'meetable-settings', __NAMESPACE__ . '\page_settings' );
}

function status_label( string $status ): string {
	$labels = array(
		'pending'   => __( 'Pending', 'couchcoder-booking-calendar-with-approval' ),
		'confirmed' => __( 'Confirmed', 'couchcoder-booking-calendar-with-approval' ),
		'declined'  => __( 'Declined', 'couchcoder-booking-calendar-with-approval' ),
		'expired'   => __( 'Expired', 'couchcoder-booking-calendar-with-approval' ),
		'cancelled' => __( 'Cancelled', 'couchcoder-booking-calendar-with-approval' ),
	);
	return $labels[ $status ] ?? $status;
}

function bookings_url( array $args = array() ): string {
	return add_query_arg( array( 'page' => 'meetable-bookings' ) + $args, admin_url( 'admin.php' ) );
}

function when( array $b ): string {
	return wp_date( 'D j M Y, g:i a', Booking\ts( $b['start_utc'] ) );
}

function enqueue( string $hook ): void {
	$url = plugins_url( 'assets/', MEETABLE_FILE );
	if ( Events\is_screen() ) {
		wp_enqueue_style( 'meetable-admin', $url . 'admin.css', array(), MEETABLE_VERSION );
		wp_enqueue_script( 'meetable-event-type', $url . 'event-type.js', array(), MEETABLE_VERSION, true );
		return;
	}
	if ( false === strpos( $hook, 'meetable' ) ) {
		return;
	}
	wp_enqueue_style( 'meetable-admin', $url . 'admin.css', array(), MEETABLE_VERSION );
	if ( 'toplevel_page_meetable' !== $hook ) {
		return;
	}
	wp_enqueue_script( 'meetable-admin-calendar', $url . 'admin-calendar.js', array(), MEETABLE_VERSION, true );
	wp_localize_script( 'meetable-admin-calendar', 'meetableAdminL10n', array(
		'month'  => __( 'Month', 'couchcoder-booking-calendar-with-approval' ),
		'week'   => __( 'Week', 'couchcoder-booking-calendar-with-approval' ),
		'today'  => __( 'Today', 'couchcoder-booking-calendar-with-approval' ),
		'prev'   => __( 'Previous', 'couchcoder-booking-calendar-with-approval' ),
		'next'   => __( 'Next', 'couchcoder-booking-calendar-with-approval' ),
		'view'   => __( 'Calendar view', 'couchcoder-booking-calendar-with-approval' ),
		'error'  => __( 'The bookings could not be loaded.', 'couchcoder-booking-calendar-with-approval' ),
		'loading' => __( 'Loading…', 'couchcoder-booking-calendar-with-approval' ),
		'empty'  => __( 'No bookings', 'couchcoder-booking-calendar-with-approval' ),
		/* translators: %d: number of open times */
		'open'   => __( '%d open', 'couchcoder-booking-calendar-with-approval' ),
		'status' => array(
			'pending'   => status_label( 'pending' ),
			'confirmed' => status_label( 'confirmed' ),
			'declined'  => status_label( 'declined' ),
			'expired'   => status_label( 'expired' ),
			'cancelled' => status_label( 'cancelled' ),
		),
		'locale' => str_replace( '_', '-', get_user_locale() ),
	) );
}

function ribbon(): void {
	$b = Emails\branding();
	if ( ! $b['show_admin_badge'] ) {
		return;
	}
	$name = (string) $b['name'];
	echo '<span class="meetable-ribbon">';
	if ( '' !== (string) $b['logo_url'] ) {
		echo '<img src="' . esc_url( (string) $b['logo_url'] ) . '" alt="' . esc_attr( $name ) . '">';
	} else {
		/* translators: %s: plugin name */
		echo esc_html( 'Couch Coder' === $name ? __( 'Booking Calendar by Couch Coder', 'couchcoder-booking-calendar-with-approval' ) : $name );
	}
	echo '</span>';
}

function page_calendar(): void {
	if ( ! current_user_can( \Meetable\Caps\CAP ) ) {
		wp_die( esc_html__( 'You do not have permission to view this page.', 'couchcoder-booking-calendar-with-approval' ), '', array( 'response' => 403 ) );
	}
	$tz = wp_timezone_string();
	echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Calendar', 'couchcoder-booking-calendar-with-approval' ) . '</h1>';
	ribbon();
	echo '<hr class="wp-header-end">';
	echo '<ul class="meetable-legend">';
	foreach ( array( 'pending', 'confirmed', 'declined', 'expired', 'cancelled' ) as $s ) {
		echo '<li><span class="meetable-swatch is-' . esc_attr( $s ) . '" aria-hidden="true"></span>' . esc_html( status_label( $s ) ) . '</li>';
	}
	echo '</ul>';
	printf(
		'<div id="meetable-calendar" data-rest="%s" data-nonce="%s" data-detail="%s" data-tz="%s"%s data-start="%d"></div></div>',
		esc_url( rest_url( 'meetable/v1/' ) ),
		esc_attr( wp_create_nonce( 'wp_rest' ) ),
		esc_url( bookings_url() ),
		esc_attr( $tz ),
		// A UTC-offset timezone ("+05:30") is not a name the browser knows, so send the offset in minutes.
		preg_match( '/^[+-]\d/', $tz ) ? ' data-offset="' . (int) ( wp_timezone()->getOffset( new \DateTimeImmutable() ) / 60 ) . '"' : '',
		(int) get_option( 'start_of_week', 0 )
	);
}

function tabs(): array {
	// Each: label, WHERE (%s placeholders get the current UTC time), ORDER BY.
	return array(
		'pending'   => array( __( 'Pending', 'couchcoder-booking-calendar-with-approval' ), "status = 'pending'", 'start_utc ASC' ),
		'upcoming'  => array( __( 'Upcoming', 'couchcoder-booking-calendar-with-approval' ), "status = 'confirmed' AND end_utc >= %s", 'start_utc ASC' ),
		'past'      => array( __( 'Past', 'couchcoder-booking-calendar-with-approval' ), "status = 'confirmed' AND end_utc < %s", 'start_utc DESC' ),
		'declined'  => array( __( 'Declined / expired', 'couchcoder-booking-calendar-with-approval' ), "status IN ('declined','expired')", 'start_utc DESC' ),
		'cancelled' => array( __( 'Cancelled', 'couchcoder-booking-calendar-with-approval' ), "status = 'cancelled'", 'start_utc DESC' ),
	);
}

function notice_for( string $done, string $error ): string {
	$done_text = array(
		'approve' => __( 'Booking confirmed.', 'couchcoder-booking-calendar-with-approval' ),
		'decline' => __( 'Booking declined.', 'couchcoder-booking-calendar-with-approval' ),
		'cancel'  => __( 'Booking cancelled.', 'couchcoder-booking-calendar-with-approval' ),
	);
	if ( '' !== $error ) {
		return '<div class="notice notice-error is-dismissible"><p>' . esc_html( $error ) . '</p></div>';
	}
	return isset( $done_text[ $done ] ) ? '<div class="notice notice-success is-dismissible"><p>' . esc_html( $done_text[ $done ] ) . '</p></div>' : '';
}

function page_bookings(): void {
	if ( ! current_user_can( \Meetable\Caps\CAP ) ) {
		wp_die( esc_html__( 'You do not have permission to view this page.', 'couchcoder-booking-calendar-with-approval' ), '', array( 'response' => 403 ) );
	}
	// phpcs:disable WordPress.Security.NonceVerification -- read-only display parameters.
	$id    = isset( $_GET['booking'] ) ? absint( $_GET['booking'] ) : 0;
	$done  = isset( $_GET['meetable_done'] ) ? sanitize_key( wp_unslash( $_GET['meetable_done'] ) ) : '';
	$error = isset( $_GET['meetable_error'] ) ? sanitize_text_field( wp_unslash( $_GET['meetable_error'] ) ) : '';
	$tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'pending';
	// phpcs:enable
	echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Bookings', 'couchcoder-booking-calendar-with-approval' ) . '</h1>';
	ribbon();
	echo '<hr class="wp-header-end">';
	echo wp_kses_post( notice_for( $done, $error ) );
	$row = $id ? Store\get( $id ) : null;
	if ( $row ) {
		detail( $row );
	} else {
		listing( isset( tabs()[ $tab ] ) ? $tab : 'pending' );
	}
	echo '</div>';
}

function listing( string $tab ): void {
	global $wpdb;
	list( , $where, $order ) = tabs()[ $tab ];
	$now  = gmdate( 'Y-m-d H:i:s' );
	$args = array_merge( array( Store\table() ), substr_count( $where, '%s' ) ? array( $now ) : array() );
	// $where and $order come from the fixed map above.
	$sql  = "SELECT * FROM %i WHERE $where ORDER BY $order LIMIT " . PER_PAGE;
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- fixed fragments; every value is bound.

	echo '<nav class="nav-tab-wrapper">';
	foreach ( tabs() as $key => $t ) {
		$label = $t[0] . ( 'pending' === $key && pending_count() ? ' (' . pending_count() . ')' : '' );
		printf( '<a class="nav-tab%s" href="%s">%s</a>', $key === $tab ? ' nav-tab-active' : '', esc_url( bookings_url( array( 'tab' => $key ) ) ), esc_html( $label ) );
	}
	echo '</nav>';
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'No bookings here.', 'couchcoder-booking-calendar-with-approval' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped meetable-table"><thead><tr>';
	foreach ( array( __( 'Time', 'couchcoder-booking-calendar-with-approval' ), __( 'Event', 'couchcoder-booking-calendar-with-approval' ), __( 'Name', 'couchcoder-booking-calendar-with-approval' ), __( 'Email', 'couchcoder-booking-calendar-with-approval' ), __( 'Status', 'couchcoder-booking-calendar-with-approval' ) ) as $h ) {
		echo '<th scope="col">' . esc_html( $h ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $rows as $b ) {
		printf(
			'<tr><td><a href="%s">%s</a></td><td>%s</td><td>%s</td><td>%s</td><td><span class="meetable-status is-%s">%s</span></td></tr>',
			esc_url( bookings_url( array( 'booking' => (int) $b['id'] ) ) ),
			esc_html( when( $b ) ),
			esc_html( get_the_title( (int) $b['event_id'] ) ),
			esc_html( $b['name'] ),
			esc_html( $b['email'] ),
			esc_attr( $b['status'] ),
			esc_html( status_label( $b['status'] ) )
		);
	}
	echo '</tbody></table>';
}

function status_form( array $b, string $to, string $label, bool $primary ): void {
	$id = (int) $b['id'];
	echo '<form method="post" class="meetable-action" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="meetable_admin_status">';
	echo '<input type="hidden" name="id" value="' . esc_attr( (string) $id ) . '">';
	echo '<input type="hidden" name="to" value="' . esc_attr( $to ) . '">';
	echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'meetable_status_' . $id ) ) . '">';
	if ( 'declined' === $to ) {
		echo '<p><label for="meetable-message">' . esc_html__( 'Message to the customer (optional)', 'couchcoder-booking-calendar-with-approval' ) . '</label><br><textarea id="meetable-message" name="message" rows="3" class="large-text"></textarea></p>';
	}
	echo '<button type="submit" class="button' . ( $primary ? ' button-primary' : '' ) . '">' . esc_html( $label ) . '</button></form>';
}

function detail( array $b ): void {
	echo '<p><a href="' . esc_url( bookings_url() ) . '">&larr; ' . esc_html__( 'All bookings', 'couchcoder-booking-calendar-with-approval' ) . '</a></p>';
	$rows = array(
		__( 'Event', 'couchcoder-booking-calendar-with-approval' )   => get_the_title( (int) $b['event_id'] ),
		__( 'When', 'couchcoder-booking-calendar-with-approval' )    => when( $b ),
		__( 'Status', 'couchcoder-booking-calendar-with-approval' )  => status_label( $b['status'] ),
		__( 'Name', 'couchcoder-booking-calendar-with-approval' )    => $b['name'],
		__( 'Email', 'couchcoder-booking-calendar-with-approval' )   => $b['email'],
		__( 'Phone', 'couchcoder-booking-calendar-with-approval' )   => $b['phone'],
		__( 'Notes', 'couchcoder-booking-calendar-with-approval' )   => $b['notes'],
		__( 'Message sent', 'couchcoder-booking-calendar-with-approval' ) => $b['admin_message'],
	);
	echo '<table class="form-table meetable-detail" role="presentation">';
	foreach ( $rows as $label => $value ) {
		if ( '' !== (string) $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . nl2br( esc_html( $value ) ) . '</td></tr>';
		}
	}
	echo '</table>';
	foreach ( array( 'confirmed' => array( __( 'Approve', 'couchcoder-booking-calendar-with-approval' ), true ), 'declined' => array( __( 'Decline', 'couchcoder-booking-calendar-with-approval' ), false ), 'cancelled' => array( __( 'Cancel booking', 'couchcoder-booking-calendar-with-approval' ), false ) ) as $to => $f ) {
		if ( Meetable\can_transition( $b['status'], $to ) ) {
			status_form( $b, $to, $f[0], $f[1] );
		}
	}
}

function handle_status(): void {
	if ( ! current_user_can( \Meetable\Caps\CAP ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'couchcoder-booking-calendar-with-approval' ), '', array( 'response' => 403 ) );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by check_admin_referer() right below.
	$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	check_admin_referer( 'meetable_status_' . $id );
	$to  = isset( $_POST['to'] ) ? sanitize_key( wp_unslash( $_POST['to'] ) ) : '';
	$msg = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
	// phpcs:enable
	$do = array( 'confirmed' => 'approve', 'declined' => 'decline', 'cancelled' => 'cancel' )[ $to ] ?? '';
	if ( '' === $do ) {
		wp_die( esc_html__( 'Unknown action.', 'couchcoder-booking-calendar-with-approval' ), '', array( 'response' => 400 ) );
	}
	$r    = Booking\transition( $id, $to, 'admin', 'declined' === $to ? $msg : '' );
	$args = array( 'booking' => $id ) + ( is_wp_error( $r ) ? array( 'meetable_error' => $r->get_error_message() ) : array( 'meetable_done' => $do ) );
	wp_safe_redirect( bookings_url( rawurlencode_deep( $args ) ) );
	exit;
}

function page_settings(): void {
	if ( ! current_user_can( \Meetable\Caps\CAP ) ) {
		wp_die( esc_html__( 'You do not have permission to view this page.', 'couchcoder-booking-calendar-with-approval' ), '', array( 'response' => 403 ) );
	}
	$field = static function ( string $name, string $label, string $type, string $help ): void {
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="%3$s" id="%1$s" name="%1$s" value="%4$s" class="regular-text"><p class="description">%5$s</p></td></tr>',
			esc_attr( $name ),
			esc_html( $label ),
			esc_attr( $type ),
			esc_attr( (string) get_option( $name, '' ) ),
			esc_html( $help )
		);
	};
	echo '<div class="wrap"><h1>' . esc_html__( 'Booking Calendar settings', 'couchcoder-booking-calendar-with-approval' ) . '</h1>';
	settings_errors(); // Pages outside Settings do not get the "Settings saved." notice for free.
	echo '<form method="post" action="options.php">';
	settings_fields( 'meetable' );
	echo '<table class="form-table" role="presentation">';
	$field( 'meetable_notify_email', __( 'Notification email', 'couchcoder-booking-calendar-with-approval' ), 'email', __( 'Where new requests and cancellations are sent. Empty uses the site admin email.', 'couchcoder-booking-calendar-with-approval' ) );
	$field( 'meetable_from_name', __( 'Email sender name', 'couchcoder-booking-calendar-with-approval' ), 'text', __( 'Optional. Shown as the sender of emails to customers.', 'couchcoder-booking-calendar-with-approval' ) );
	$field( 'meetable_from_email', __( 'Email sender address', 'couchcoder-booking-calendar-with-approval' ), 'email', __( 'Optional. Leave empty to use the WordPress default.', 'couchcoder-booking-calendar-with-approval' ) );
	printf(
		'<tr><th scope="row">%s</th><td><label><input type="checkbox" name="meetable_credit" value="yes"%s> %s</label></td></tr>',
		esc_html__( 'Credit', 'couchcoder-booking-calendar-with-approval' ),
		checked( 'yes', get_option( 'meetable_credit' ), false ), // phpcs:ignore WordPress.Security.EscapeOutput -- checked() returns a fixed attribute.
		esc_html__( "Show 'Scheduling by Couch Coder' under the booking form", 'couchcoder-booking-calendar-with-approval' )
	);
	echo '</table>';
	submit_button();
	echo '</form></div>';
}

function register_settings(): void {
	$text = array( 'type' => 'string', 'default' => '' );
	register_setting( 'meetable', 'meetable_notify_email', $text + array( 'sanitize_callback' => static fn( $v ): string => sanitize_email( is_scalar( $v ) ? (string) $v : '' ) ) );
	register_setting( 'meetable', 'meetable_from_email', $text + array( 'sanitize_callback' => static fn( $v ): string => sanitize_email( is_scalar( $v ) ? (string) $v : '' ) ) );
	// The name goes into the From header, so no angle brackets or commas.
	register_setting( 'meetable', 'meetable_from_name', $text + array( 'sanitize_callback' => static fn( $v ): string => sanitize_text_field( str_replace( array( '<', '>', ',' ), '', is_scalar( $v ) ? (string) $v : '' ) ) ) );
	register_setting( 'meetable', 'meetable_credit', $text + array( 'sanitize_callback' => static fn( $v ): string => is_scalar( $v ) && in_array( (string) $v, array( 'yes', '1', 'on' ), true ) ? 'yes' : 'no' ) );
}

function on_meetable_screen(): bool {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	return $screen && false !== strpos( $screen->id, 'meetable' );
}

function credit_notice_html(): string {
	if ( ! current_user_can( \Meetable\Caps\CAP ) || in_array( get_option( 'meetable_credit' ), array( 'yes', 'no' ), true ) ) {
		return '';
	}
	$link = static fn( string $v, string $label, string $class ): string => '<a class="button ' . $class . '" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=meetable_credit&v=' . $v ), 'meetable_credit' ) ) . '">' . esc_html( $label ) . '</a> ';
	return '<div class="notice notice-info"><p>' . esc_html__( "Show 'Scheduling by Couch Coder' under your booking form? It helps others find the plugin.", 'couchcoder-booking-calendar-with-approval' ) . '</p><p>'
		. $link( 'yes', __( 'Yes', 'couchcoder-booking-calendar-with-approval' ), 'button-primary' ) . $link( 'no', __( 'No', 'couchcoder-booking-calendar-with-approval' ), '' ) . '</p></div>';
}

function credit_notice(): void {
	if ( on_meetable_screen() ) {
		echo wp_kses_post( credit_notice_html() );
	}
}

function handle_credit(): void {
	if ( ! current_user_can( \Meetable\Caps\CAP ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'couchcoder-booking-calendar-with-approval' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'meetable_credit' );
	$v = isset( $_GET['v'] ) ? sanitize_key( wp_unslash( $_GET['v'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
	if ( in_array( $v, array( 'yes', 'no' ), true ) ) {
		update_option( 'meetable_credit', $v );
	}
	wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=meetable' ) );
	exit;
}

add_action( 'init', __NAMESPACE__ . '\register_settings' );
add_action( 'admin_menu', __NAMESPACE__ . '\menu' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\enqueue' );
add_action( 'admin_notices', __NAMESPACE__ . '\credit_notice' );
add_action( 'admin_post_meetable_admin_status', __NAMESPACE__ . '\handle_status' );
add_action( 'admin_post_meetable_credit', __NAMESPACE__ . '\handle_credit' );
