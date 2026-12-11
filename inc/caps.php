<?php
namespace Meetable\Caps;

defined( 'ABSPATH' ) || exit;

// One permission for every Meetable screen, form, REST route and event type.
const CAP  = 'manage_meetable';
const ROLE = 'meetable_tester';

// Anyone who can manage options (administrators) gets it on the fly, so nothing is stored for them.
function grant( array $allcaps ): array {
	if ( ! empty( $allcaps['manage_options'] ) ) {
		$allcaps[ CAP ] = true;
	}
	return $allcaps;
}

// A role for people who should use Meetable and nothing else, e.g. app reviewers or a receptionist.
function add_tester_role(): void {
	if ( ! get_role( ROLE ) ) {
		add_role( ROLE, 'Booking Calendar Tester', array( 'read' => true, CAP => true ) );
	}
}

// Settings saved through options.php check this instead of manage_options.
function option_page_cap(): string {
	return CAP;
}

add_filter( 'user_has_cap', __NAMESPACE__ . '\grant' );
add_action( 'init', __NAMESPACE__ . '\add_tester_role' );
add_filter( 'option_page_capability_meetable', __NAMESPACE__ . '\option_page_cap' );
