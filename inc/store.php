<?php
namespace Meetable\Store;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- this file is the only access to the plugin's own custom tables; results are not cacheable across booking writes.

const DB_VERSION = 1;

function table(): string {
	global $wpdb;
	return $wpdb->prefix . 'meetable_bookings';
}

function install(): void {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table = table();
	$cs    = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE $table (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		event_id bigint(20) unsigned NOT NULL DEFAULT 0,
		start_utc datetime NOT NULL,
		end_utc datetime NOT NULL,
		status varchar(10) NOT NULL DEFAULT 'pending',
		name varchar(100) NOT NULL DEFAULT '',
		email varchar(100) NOT NULL DEFAULT '',
		phone varchar(30) NOT NULL DEFAULT '',
		notes text NOT NULL,
		tz varchar(64) NOT NULL DEFAULT 'UTC',
		token char(32) NOT NULL,
		admin_message text NOT NULL,
		created_at datetime NOT NULL,
		updated_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY token (token),
		KEY start_utc (start_utc),
		KEY status (status),
		KEY event_id (event_id)
	) $cs;" );
	update_option( 'meetable_db', DB_VERSION, false );
}

function maybe_upgrade(): void {
	if ( (int) get_option( 'meetable_db', 0 ) < DB_VERSION ) {
		install();
	}
}

function get( int $id ): ?array {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', table(), $id ), ARRAY_A ) ?: null;
}

function by_token( string $token ): ?array {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token = %s', table(), $token ), ARRAY_A ) ?: null;
}

function insert( array $row ): int {
	global $wpdb;
	$now = gmdate( 'Y-m-d H:i:s' );
	$row = array_merge( array( 'notes' => '', 'admin_message' => '' ), $row, array(
		'token'      => bin2hex( random_bytes( 16 ) ),
		'created_at' => $now,
		'updated_at' => $now,
	) );
	return false === $wpdb->insert( table(), $row ) ? 0 : (int) $wpdb->insert_id;
}

function update( int $id, array $row ): bool {
	global $wpdb;
	$row['updated_at'] = gmdate( 'Y-m-d H:i:s' );
	return false !== $wpdb->update( table(), $row, array( 'id' => $id ) );
}

function in_range( int $from, int $to, array $statuses ): array {
	global $wpdb;
	if ( ! $statuses ) {
		return array();
	}
	$in = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
	return $wpdb->get_results(
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- $in is only %s placeholders.
		$wpdb->prepare( "SELECT * FROM %i WHERE start_utc < %s AND end_utc > %s AND status IN ($in) ORDER BY start_utc", array_merge( array( table(), gmdate( 'Y-m-d H:i:s', $to ), gmdate( 'Y-m-d H:i:s', $from ) ), array_values( $statuses ) ) ),
		ARRAY_A
	);
}

const LOCK_NAME = 'meetable_slots_lock';
const LOCK_TTL  = 30; // Seconds before a lock left by a crashed request may be cleared.

// A row in the options table: a plain INSERT fails on the unique option_name while someone else holds it.
// Portable where GET_LOCK is not (WordPress on SQLite). Value: "<expiry ts> <random>", so stale locks
// compare as strings and unlock() only removes our own.
function lock(): bool {
	global $wpdb;
	$deadline = microtime( true ) + 5;
	do {
		$value = ( time() + LOCK_TTL ) . ' ' . wp_generate_password( 12, false );
		$quiet = $wpdb->suppress_errors(); // The expected duplicate-key error is not worth logging.
		$ok    = $wpdb->insert( $wpdb->options, array( 'option_name' => LOCK_NAME, 'option_value' => $value, 'autoload' => 'off' ) );
		$wpdb->suppress_errors( $quiet );
		if ( $ok ) {
			$GLOBALS['meetable_lock'] = $value;
			return true;
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value < %s", LOCK_NAME, (string) time() ) );
		usleep( 50000 );
	} while ( microtime( true ) < $deadline );
	return false;
}

function unlock(): void {
	global $wpdb;
	if ( isset( $GLOBALS['meetable_lock'] ) ) {
		$wpdb->delete( $wpdb->options, array( 'option_name' => LOCK_NAME, 'option_value' => $GLOBALS['meetable_lock'] ) );
		unset( $GLOBALS['meetable_lock'] );
	}
}

add_action( 'plugins_loaded', __NAMESPACE__ . '\maybe_upgrade' );
register_activation_hook( MEETABLE_FILE, __NAMESPACE__ . '\install' );
