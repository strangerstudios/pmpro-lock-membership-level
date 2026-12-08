<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register mapping fields so locked member data can be assigned to a CSV
 * column when using the Import Users from CSV add on.
 *
 * @since 1.1
 *
 * @param array $fields Existing mapping fields, grouped by add on.
 * @return array
 */
function pmprolml_pmproiucsv_mapping_fields( $fields ) {
	$fields['pmprolml'] = array(
		'label'  => __( 'Lock Membership Level', 'pmpro-lock-membership-level' ),
		'fields' => array(
			'pmprolml_lockedmember'             => __( 'Locked Member', 'pmpro-lock-membership-level' ),
			'pmprolml_lockedmember_expiration'  => __( 'Locked Member Expiration', 'pmpro-lock-membership-level' ),
			'pmprolml_lockedmember_payments'    => __( 'Locked Member Payments Required', 'pmpro-lock-membership-level' ),
		),
	);

	return $fields;
}
add_filter( 'pmproiucsv_mapping_fields', 'pmprolml_pmproiucsv_mapping_fields' );

/**
 * Register CSV column header aliases so the columns exported by this add on
 * are auto-detected on the mapping screen.
 *
 * @since 1.1
 *
 * @param array $aliases Existing header-to-field-key aliases.
 * @return array
 */
function pmprolml_pmproiucsv_field_aliases( $aliases ) {
	$aliases['lockedmember'] = 'pmprolml_lockedmember';
	$aliases['lockedmemberexpiration'] = 'pmprolml_lockedmember_expiration';
	$aliases['lockedmemberpayments'] = 'pmprolml_lockedmember_payments';

	return $aliases;
}
add_filter( 'pmproiucsv_field_aliases', 'pmprolml_pmproiucsv_field_aliases' );

/**
 * Lock the imported membership level for the user when using the Import
 * Users from CSV add on.
 *
 * @since 1.1
 *
 * @param WP_User $user The user object that was imported.
 * @param int $membership_id The membership level ID that was imported.
 * @param MemberOrder|null $order The order object created during import.
 */
function pmprolml_pmproiucsv_after_member_import( $user, $membership_id, $order ) {
	// Nothing to lock if the row wasn't marked as locked.
	if ( empty( $user->pmprolml_lockedmember ) ) {
		return;
	}

	// Nothing to lock if we don't know which level was imported.
	if ( ! isset( $membership_id ) || '' === $membership_id ) {
		return;
	}

	// A payment-based lock takes precedence over an expiration date, matching the level settings where only one can be chosen.
	$payments_required = empty( $user->pmprolml_lockedmember_payments ) ? 0 : (int)$user->pmprolml_lockedmember_payments;

	$expiration = 0;
	if ( empty( $payments_required ) && ! empty( $user->pmprolml_lockedmember_expiration ) ) {
		// The CSV value is in the site's local time, matching the export format. Convert to a GMT timestamp for storage.
		$expiration = (int)strtotime( get_gmt_from_date( $user->pmprolml_lockedmember_expiration ) );
	}

	// The import's level change queues pmpro_after_all_membership_level_changes, which would replace this lock
	// with the level's own lock settings. Run it now so the imported lock is saved last and takes precedence.
	if ( function_exists( 'pmpro_do_action_after_all_membership_level_changes' ) ) {
		pmpro_do_action_after_all_membership_level_changes();
	}

	// Don't save a lock for a level the member doesn't hold after the import, such as a row imported as cancelled.
	if ( ! empty( $membership_id ) && ! pmpro_hasMembershipLevel( (int)$membership_id, $user->ID ) ) {
		return;
	}

	// If an order was created during this import, it has already been tracked as this lock's checkout order.
	pmprolml_add_lock_for_user( $user->ID, (int)$membership_id, $expiration, $payments_required );
}
add_action( 'pmproiucsv_after_member_import', 'pmprolml_pmproiucsv_after_member_import', 10, 3 );
