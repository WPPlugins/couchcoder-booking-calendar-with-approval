<?php
/**
 * Plugin Name: Couch Coder Booking Calendar with Approval
 * Description: Appointment booking with optional approval.
 * Version: 0.2.0
 * Requires at least: 6.9
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: couchcoder-booking-calendar-with-approval
 * Author: Couch Coder
 */

defined( 'ABSPATH' ) || exit;

define( 'MEETABLE_VERSION', '0.2.0' );
define( 'MEETABLE_FILE', __FILE__ );

require_once __DIR__ . '/inc/caps.php';
require_once __DIR__ . '/inc/slots.php';
require_once __DIR__ . '/inc/rules.php';
require_once __DIR__ . '/inc/store.php';
require_once __DIR__ . '/inc/events.php';
require_once __DIR__ . '/inc/booking.php';
require_once __DIR__ . '/inc/rest.php';
require_once __DIR__ . '/inc/emails.php';
require_once __DIR__ . '/inc/cancel.php';
require_once __DIR__ . '/inc/front.php';
require_once __DIR__ . '/inc/admin.php';
