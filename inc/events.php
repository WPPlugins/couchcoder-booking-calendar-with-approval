<?php
namespace Meetable\Events;

use Meetable\Slots;

defined( 'ABSPATH' ) || exit;

const POST_TYPE = 'meetable_event';
const META      = '_meetable_settings';

function register(): void {
	register_post_type( POST_TYPE, array(
		// Unset labels fall back to "Post" wording, so set them all.
		'labels'          => array(
			'name'                     => __( 'Event types', 'couchcoder-booking-calendar-with-approval' ),
			'singular_name'            => __( 'Event type', 'couchcoder-booking-calendar-with-approval' ),
			'add_new'                  => __( 'Add Event Type', 'couchcoder-booking-calendar-with-approval' ),
			'add_new_item'             => __( 'Add Event Type', 'couchcoder-booking-calendar-with-approval' ),
			'edit_item'                => __( 'Edit Event Type', 'couchcoder-booking-calendar-with-approval' ),
			'new_item'                 => __( 'New Event Type', 'couchcoder-booking-calendar-with-approval' ),
			'view_item'                => __( 'View Event Type', 'couchcoder-booking-calendar-with-approval' ),
			'view_items'               => __( 'View Event Types', 'couchcoder-booking-calendar-with-approval' ),
			'search_items'             => __( 'Search Event Types', 'couchcoder-booking-calendar-with-approval' ),
			'not_found'                => __( 'No event types found.', 'couchcoder-booking-calendar-with-approval' ),
			'not_found_in_trash'       => __( 'No event types found in Trash.', 'couchcoder-booking-calendar-with-approval' ),
			'all_items'                => __( 'All Event Types', 'couchcoder-booking-calendar-with-approval' ),
			'archives'                 => __( 'Event Type Archives', 'couchcoder-booking-calendar-with-approval' ),
			'attributes'               => __( 'Event Type Attributes', 'couchcoder-booking-calendar-with-approval' ),
			'insert_into_item'         => __( 'Insert into event type', 'couchcoder-booking-calendar-with-approval' ),
			'uploaded_to_this_item'    => __( 'Uploaded to this event type', 'couchcoder-booking-calendar-with-approval' ),
			'filter_items_list'        => __( 'Filter event types list', 'couchcoder-booking-calendar-with-approval' ),
			'items_list_navigation'    => __( 'Event types list navigation', 'couchcoder-booking-calendar-with-approval' ),
			'items_list'               => __( 'Event types list', 'couchcoder-booking-calendar-with-approval' ),
			'item_published'           => __( 'Event type published.', 'couchcoder-booking-calendar-with-approval' ),
			'item_published_privately' => __( 'Event type published privately.', 'couchcoder-booking-calendar-with-approval' ),
			'item_reverted_to_draft'   => __( 'Event type reverted to draft.', 'couchcoder-booking-calendar-with-approval' ),
			'item_scheduled'           => __( 'Event type scheduled.', 'couchcoder-booking-calendar-with-approval' ),
			'item_updated'             => __( 'Event type updated.', 'couchcoder-booking-calendar-with-approval' ),
			'item_link'                => __( 'Event Type Link', 'couchcoder-booking-calendar-with-approval' ),
			'item_link_description'    => __( 'A link to an event type.', 'couchcoder-booking-calendar-with-approval' ),
		),
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => false, // Added under the Meetable menu.
		'show_in_rest'    => true,
		'supports'        => array( 'title', 'revisions' ), // Title stays for REST (block dropdown); the edit screen hides it in add_box().
		// Every primitive maps to manage_meetable, so post editors can't touch event types and testers can.
		'capabilities'    => array_fill_keys( array( 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_others_posts', 'delete_private_posts', 'delete_published_posts', 'create_posts' ), \Meetable\Caps\CAP ),
		'map_meta_cap'    => true,
	) );
}

function settings( int $event_id ): array {
	$raw = get_post_meta( $event_id, META, true );
	return Slots\normalize( is_array( $raw ) ? $raw : array() );
}

// "09:00-12:00" lines or comma-separated -> list of [from, to]; junk is dropped by normalize().
function parse_ranges( string $text ): array {
	$out = array();
	foreach ( preg_split( '/[\r\n,]+/', $text ) as $part ) {
		if ( preg_match( '/^\s*(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})\s*$/', $part, $m ) ) {
			$out[] = array( sprintf( '%02d:%s', $m[1], $m[2] ), sprintf( '%02d:%s', $m[3], $m[4] ) );
		}
	}
	return $out;
}

function parse_form( array $post ): array {
	$f   = isset( $post['meetable'] ) && is_array( $post['meetable'] ) ? $post['meetable'] : array();
	$raw = array();
	foreach ( array( 'duration', 'buffer_before', 'buffer_after', 'min_notice', 'max_days', 'expiry_hours', 'mode', 'pending' ) as $k ) {
		if ( isset( $f[ $k ] ) && is_scalar( $f[ $k ] ) ) {
			$raw[ $k ] = $f[ $k ];
		}
	}
	$raw['location'] = isset( $f['location'] ) && is_string( $f['location'] ) ? sanitize_text_field( $f['location'] ) : '';

	$raw['weekly'] = array();
	foreach ( (array) ( $f['weekly'] ?? array() ) as $day => $text ) {
		$raw['weekly'][ $day ] = is_string( $text ) ? parse_ranges( $text ) : array();
	}

	$raw['overrides'] = array();
	$lines            = is_string( $f['overrides'] ?? null ) ? preg_split( '/\r\n|\r|\n/', $f['overrides'] ) : array();
	foreach ( $lines as $line ) {
		if ( preg_match( '/^\s*(\d{4}-\d{2}-\d{2})\s*:\s*(.*)$/', $line, $m ) ) {
			$raw['overrides'][ $m[1] ] = parse_ranges( $m[2] ); // "closed" parses to no ranges.
		}
	}
	return Slots\normalize( $raw );
}

function ranges_text( array $ranges ): string {
	return implode( "\n", array_map( fn( $r ) => $r[0] . '-' . $r[1], $ranges ) );
}

// The Add/Edit Event Type screen (classic editor, our card only).
function is_screen(): bool {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	return $screen && 'post' === $screen->base && POST_TYPE === $screen->post_type;
}

function add_box(): void {
	remove_post_type_support( POST_TYPE, 'title' ); // The name field is in the card; runs before the title box prints.
	remove_meta_box( 'submitdiv', POST_TYPE, 'side' ); // Publish/Update lives in the card.
	remove_meta_box( 'slugdiv', POST_TYPE, 'normal' );
	add_screen_option( 'layout_columns', array( 'max' => 1, 'default' => 1 ) );
	add_meta_box( 'meetable_settings', __( 'Booking settings', 'couchcoder-booking-calendar-with-approval' ), __NAMESPACE__ . '\render_box', POST_TYPE, 'normal', 'high' );
}

// One field: label, "?" help with an example, control, one-line hint.
function field( string $id, string $label, string $control, string $hint, string $help, string $example ): void {
	$head = '' === $id ? '<span class="meetable-label">' . esc_html( $label ) . '</span>' : '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
	/* translators: %s: field name */
	$aria = sprintf( __( 'Help: %s', 'couchcoder-booking-calendar-with-approval' ), $label );
	echo '<div class="meetable-field"><div class="meetable-field-head">' . $head // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts above.
		. '<details class="meetable-help"><summary aria-label="' . esc_attr( $aria ) . '" title="' . esc_attr( $aria ) . '">?</summary><div class="meetable-help-body"><p>' . esc_html( $help ) . '</p>'
		. ( '' === $example ? '' : '<p class="meetable-example"><strong>' . esc_html__( 'Example:', 'couchcoder-booking-calendar-with-approval' ) . '</strong> ' . esc_html( $example ) . '</p>' )
		. '</div></details></div>'
		. $control // phpcs:ignore WordPress.Security.EscapeOutput -- controls are escaped by the caller.
		. '<p class="description">' . esc_html( $hint ) . '</p></div>';
}

function number_input( string $key, int $value, string $unit, int $min = 0 ): string {
	return '<span class="meetable-num"><input type="number" min="' . (int) $min . '" id="meetable-' . esc_attr( $key ) . '" name="meetable[' . esc_attr( $key ) . ']" value="' . (int) $value . '" class="small-text"> ' . esc_html( $unit ) . '</span>';
}

function render_box( \WP_Post $post ): void {
	$s     = settings( $post->ID );
	$days  = array( __( 'Sunday', 'couchcoder-booking-calendar-with-approval' ), __( 'Monday', 'couchcoder-booking-calendar-with-approval' ), __( 'Tuesday', 'couchcoder-booking-calendar-with-approval' ), __( 'Wednesday', 'couchcoder-booking-calendar-with-approval' ), __( 'Thursday', 'couchcoder-booking-calendar-with-approval' ), __( 'Friday', 'couchcoder-booking-calendar-with-approval' ), __( 'Saturday', 'couchcoder-booking-calendar-with-approval' ) );
	$first = (int) get_option( 'start_of_week', 1 );
	$ov    = '';
	foreach ( $s['overrides'] as $date => $ranges ) {
		$ov .= $date . ': ' . ( $ranges ? implode( ', ', array_map( fn( $r ) => $r[0] . '-' . $r[1], $ranges ) ) : 'closed' ) . "\n";
	}
	$is_new = ! in_array( $post->post_status, array( 'publish', 'private', 'future' ), true );
	$steps  = array(
		'basics'       => __( 'Basics', 'couchcoder-booking-calendar-with-approval' ),
		'availability' => __( 'Availability', 'couchcoder-booking-calendar-with-approval' ),
		'rules'        => __( 'Rules', 'couchcoder-booking-calendar-with-approval' ),
		'approval'     => __( 'Approval', 'couchcoder-booking-calendar-with-approval' ),
	);
	$open = function ( string $key, string $intro ) use ( $steps ): void {
		$n = array_search( $key, array_keys( $steps ), true ) + 1;
		printf( '<section class="meetable-step" id="meetable-step-%1$s" data-step="%2$d" aria-labelledby="meetable-step-%1$s-title"><h2 id="meetable-step-%1$s-title" tabindex="-1"><span class="meetable-step-n">%2$d</span> %3$s</h2><p class="meetable-intro">%4$s</p>', esc_attr( $key ), (int) $n, esc_html( $steps[ $key ] ), esc_html( $intro ) );
	};

	wp_nonce_field( 'meetable_save_event', 'meetable_nonce' );
	echo '<div class="meetable-card"><ol class="meetable-steps">';
	$n = 0;
	foreach ( $steps as $key => $label ) {
		printf( '<li data-step="%1$d"><a href="#meetable-step-%2$s"><span class="meetable-step-n">%1$d</span> %3$s</a></li>', (int) ++$n, esc_attr( $key ), esc_html( $label ) );
	}
	echo '</ol>';

	$open( 'basics', __( 'Name this kind of appointment and say how long it takes.', 'couchcoder-booking-calendar-with-approval' ) );
	field( 'meetable-name', __( 'Event name', 'couchcoder-booking-calendar-with-approval' ),
		'<input type="text" id="meetable-name" name="post_title" value="' . esc_attr( 'auto-draft' === $post->post_status ? '' : $post->post_title ) . '" maxlength="100" required class="large-text">',
		__( 'Shown to visitors above the booking calendar.', 'couchcoder-booking-calendar-with-approval' ),
		__( 'Use a name that tells visitors what they are booking. You can add more event types later, for example a short call and a longer session.', 'couchcoder-booking-calendar-with-approval' ),
		__( '30-minute intro call', 'couchcoder-booking-calendar-with-approval' ) );
	field( 'meetable-duration', __( 'Duration', 'couchcoder-booking-calendar-with-approval' ), number_input( 'duration', (int) $s['duration'], __( 'minutes', 'couchcoder-booking-calendar-with-approval' ), 5 ),
		__( 'How long each appointment lasts.', 'couchcoder-booking-calendar-with-approval' ),
		__( 'Visitors can only book a time where the whole appointment fits inside your hours.', 'couchcoder-booking-calendar-with-approval' ),
		__( '30 for a half-hour call.', 'couchcoder-booking-calendar-with-approval' ) );
	field( 'meetable-location', __( 'Location', 'couchcoder-booking-calendar-with-approval' ),
		'<input type="text" id="meetable-location" name="meetable[location]" value="' . esc_attr( $s['location'] ) . '" class="large-text">',
		__( 'Where you meet: an address, a phone number or a video link. Optional.', 'couchcoder-booking-calendar-with-approval' ),
		__( 'Shown on the booking form and in the booking emails. Leave it empty if you send the details yourself.', 'couchcoder-booking-calendar-with-approval' ),
		__( 'Zoom (link sent after approval)', 'couchcoder-booking-calendar-with-approval' ) );
	echo '</section>';

	$open( 'availability', __( 'Set the times you take bookings. Visitors only see free times inside these hours.', 'couchcoder-booking-calendar-with-approval' ) );
	$week = '<div class="meetable-week">';
	for ( $i = 0; $i < 7; $i++ ) {
		$d     = ( $first + $i ) % 7;
		$week .= sprintf( '<div class="meetable-day-row"><label for="meetable-day-%1$d">%2$s</label><textarea id="meetable-day-%1$d" name="meetable[weekly][%1$d]" rows="2" placeholder="%3$s">%4$s</textarea></div>', (int) $d, esc_html( $days[ $d ] ), esc_attr__( 'Closed', 'couchcoder-booking-calendar-with-approval' ), esc_textarea( ranges_text( $s['weekly'][ $d ] ?? array() ) ) );
	}
	$week .= '</div>';
	/* translators: %s: site timezone, e.g. Europe/London */
	field( '', __( 'Weekly hours', 'couchcoder-booking-calendar-with-approval' ), $week, sprintf( __( 'One time range per line, in 24-hour time (%s). Leave a day empty to close it.', 'couchcoder-booking-calendar-with-approval' ), wp_timezone_string() ),
		__( 'Write each range as start-end. Two ranges on one day make a break between them. Visitors see the times in their own timezone.', 'couchcoder-booking-calendar-with-approval' ),
		__( '09:00-12:00 on the first line and 13:00-17:00 on the second gives a lunch break from 12 to 1.', 'couchcoder-booking-calendar-with-approval' ) );
	field( 'meetable-overrides', __( 'Days off and special days', 'couchcoder-booking-calendar-with-approval' ),
		'<textarea id="meetable-overrides" name="meetable[overrides]" rows="4" class="large-text code" placeholder="2027-01-04: closed">' . esc_textarea( trim( $ov ) ) . '</textarea>',
		__( 'One date per line. These replace the weekly hours on that date.', 'couchcoder-booking-calendar-with-approval' ),
		__( 'Write the date as YYYY-MM-DD, then a colon, then closed for a day off, or the hours for that day only.', 'couchcoder-booking-calendar-with-approval' ),
		__( '2026-12-25: closed, or 2026-12-24: 09:00-12:00', 'couchcoder-booking-calendar-with-approval' ) );
	echo '</section>';

	$open( 'rules', __( 'Leave yourself breathing room between appointments and control how far ahead people can book.', 'couchcoder-booking-calendar-with-approval' ) );
	echo '<div class="meetable-grid">';
	field( 'meetable-buffer_before', __( 'Buffer before', 'couchcoder-booking-calendar-with-approval' ), number_input( 'buffer_before', (int) $s['buffer_before'], __( 'minutes', 'couchcoder-booking-calendar-with-approval' ) ),
		__( 'Free time kept before each appointment.', 'couchcoder-booking-calendar-with-approval' ),
		__( 'Use it for travel or preparation. No booking can start inside this time.', 'couchcoder-booking-calendar-with-approval' ),
		__( '10 keeps ten minutes clear before every booking.', 'couchcoder-booking-calendar-with-approval' ) );
	field( 'meetable-buffer_after', __( 'Buffer after', 'couchcoder-booking-calendar-with-approval' ), number_input( 'buffer_after', (int) $s['buffer_after'], __( 'minutes', 'couchcoder-booking-calendar-with-approval' ) ),
		__( 'Free time kept after each appointment.', 'couchcoder-booking-calendar-with-approval' ),
		__( 'Gives you a break or time to write notes before the next booking.', 'couchcoder-booking-calendar-with-approval' ),
		__( '15 after a 30-minute call leaves 45 minutes before the next booking can start.', 'couchcoder-booking-calendar-with-approval' ) );
	field( 'meetable-min_notice', __( 'Minimum notice', 'couchcoder-booking-calendar-with-approval' ), number_input( 'min_notice', (int) $s['min_notice'], __( 'hours', 'couchcoder-booking-calendar-with-approval' ) ),
		__( 'How long before the start visitors must book.', 'couchcoder-booking-calendar-with-approval' ),
		__( 'Stops last-minute bookings you could not prepare for. 0 allows booking right up to the start.', 'couchcoder-booking-calendar-with-approval' ),
		__( '4 means someone looking at 10:00 can book 14:00 or later.', 'couchcoder-booking-calendar-with-approval' ) );
	field( 'meetable-max_days', __( 'Booking window', 'couchcoder-booking-calendar-with-approval' ), number_input( 'max_days', (int) $s['max_days'], __( 'days ahead', 'couchcoder-booking-calendar-with-approval' ), 1 ),
		__( 'How far into the future visitors can book.', 'couchcoder-booking-calendar-with-approval' ),
		__( 'Keeps your calendar from filling up months in advance.', 'couchcoder-booking-calendar-with-approval' ),
		__( '60 opens the next two months.', 'couchcoder-booking-calendar-with-approval' ) );
	echo '</div></section>';

	$open( 'approval', __( 'Decide whether bookings are confirmed straight away or wait for you.', 'couchcoder-booking-calendar-with-approval' ) );
	$radios = function ( string $name, array $choices, string $current ): string {
		$out = '<div class="meetable-choices">';
		foreach ( $choices as $v => $c ) {
			$out .= sprintf( '<label class="meetable-choice"><input type="radio" name="meetable[%1$s]" value="%2$s"%3$s> <span><strong>%4$s</strong><br>%5$s</span></label>', esc_attr( $name ), esc_attr( $v ), checked( $current, $v, false ), esc_html( $c[0] ), esc_html( $c[1] ) );
		}
		return $out . '</div>';
	};
	field( '', __( 'Confirmation', 'couchcoder-booking-calendar-with-approval' ), $radios( 'mode', array(
		'auto'     => array( __( 'Confirm automatically', 'couchcoder-booking-calendar-with-approval' ), __( 'Bookings are final the moment they are made.', 'couchcoder-booking-calendar-with-approval' ) ),
		'approval' => array( __( 'I approve each booking', 'couchcoder-booking-calendar-with-approval' ), __( 'Each request waits until you approve or decline it.', 'couchcoder-booking-calendar-with-approval' ) ),
	), $s['mode'] ),
		__( 'How new bookings are confirmed.', 'couchcoder-booking-calendar-with-approval' ),
		__( 'With approval, you get an email for each request and can approve or decline it from the email or from Booking Calendar → Bookings. The visitor is emailed either way.', 'couchcoder-booking-calendar-with-approval' ),
		__( 'Choose approval if you want to check who is booking before you commit.', 'couchcoder-booking-calendar-with-approval' ) );
	echo '<div id="meetable-approval-opts">';
	field( '', __( 'While a request waits', 'couchcoder-booking-calendar-with-approval' ), $radios( 'pending', array(
		'hold' => array( __( 'Hold the time until I decide', 'couchcoder-booking-calendar-with-approval' ), __( 'Nobody else can book that time meanwhile.', 'couchcoder-booking-calendar-with-approval' ) ),
		'open' => array( __( 'Leave the time open', 'couchcoder-booking-calendar-with-approval' ), __( 'Others can request it too; approving one declines the others.', 'couchcoder-booking-calendar-with-approval' ) ),
	), $s['pending'] ),
		__( 'What happens to the time until you answer.', 'couchcoder-booking-calendar-with-approval' ),
		__( 'Hold is simplest. Leave open lets you choose between several people who want the same time; the ones you do not pick get a polite email.', 'couchcoder-booking-calendar-with-approval' ),
		__( 'A popular slot gets two requests: with open, you approve one and the other is declined for you.', 'couchcoder-booking-calendar-with-approval' ) );
	field( 'meetable-expiry_hours', __( 'Expire unanswered requests after', 'couchcoder-booking-calendar-with-approval' ), number_input( 'expiry_hours', (int) $s['expiry_hours'], __( 'hours', 'couchcoder-booking-calendar-with-approval' ), 1 ),
		__( 'Requests you have not answered by then are closed automatically.', 'couchcoder-booking-calendar-with-approval' ),
		__( 'The visitor gets an email that the request expired, and the time is free again.', 'couchcoder-booking-calendar-with-approval' ),
		__( '48 gives you two days to answer.', 'couchcoder-booking-calendar-with-approval' ) );
	echo '</div></section>';

	printf(
		'<div class="meetable-card-foot"><button type="button" class="button button-large meetable-back" hidden>%1$s</button><span class="meetable-foot-gap"></span><button type="button" class="button button-large meetable-next" hidden>%2$s</button><input type="submit" name="%3$s" id="meetable-submit" class="button button-primary button-large" value="%4$s"></div></div>',
		esc_html__( '‹ Back', 'couchcoder-booking-calendar-with-approval' ),
		esc_html__( 'Next ›', 'couchcoder-booking-calendar-with-approval' ),
		$is_new ? 'publish' : 'save',
		esc_attr( $is_new ? __( 'Publish Event Type', 'couchcoder-booking-calendar-with-approval' ) : __( 'Update Event Type', 'couchcoder-booking-calendar-with-approval' ) )
	);
}

// Classic-editor notices say "Post updated" unless the type has its own.
function messages( array $messages ): array {
	$updated = __( 'Event type updated.', 'couchcoder-booking-calendar-with-approval' );
	$messages[ POST_TYPE ] = array(
		1  => $updated,
		4  => $updated,
		6  => __( 'Event type published.', 'couchcoder-booking-calendar-with-approval' ),
		7  => __( 'Event type saved.', 'couchcoder-booking-calendar-with-approval' ),
		10 => __( 'Event type draft updated.', 'couchcoder-booking-calendar-with-approval' ),
	);
	return $messages;
}

function save( int $post_id ): void {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! isset( $_POST['meetable_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['meetable_nonce'] ) ), 'meetable_save_event' ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	update_post_meta( $post_id, META, wp_slash( parse_form( wp_unslash( $_POST ) ) ) );
}

add_action( 'init', __NAMESPACE__ . '\register' );
add_action( 'add_meta_boxes_' . POST_TYPE, __NAMESPACE__ . '\add_box' );
add_filter( 'use_block_editor_for_post_type', static fn( $use, $type ) => POST_TYPE === $type ? false : $use, 10, 2 );
add_filter( 'get_user_option_screen_layout_' . POST_TYPE, static fn() => 1 );
add_filter( 'post_updated_messages', __NAMESPACE__ . '\\messages' );
add_action( 'save_post_' . POST_TYPE, __NAMESPACE__ . '\save' );
