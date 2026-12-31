<?php
/**
 * Removes the settings of this plugin when it is deleted. The donation records (Crypto donations) and the GiveWP donations stay
 * untouched, because they are the history of your donations.
 *
 * @package Blokbay_Donations
 * @license GPL-2.0-or-later
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( is_multisite() ) {
	$blokbay_donations_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $blokbay_donations_site_ids as $blokbay_donations_site_id ) {
		switch_to_blog( (int) $blokbay_donations_site_id );
		delete_option( 'blokbay_donations' );
		delete_option( 'blokbay_donations_connected' );
		delete_option( 'blokbay_donations_webhook_ok' );
		delete_option( 'blokbay_donations_coins' );
		delete_transient( 'blokbay_donations_connect_status' );
		delete_transient( 'blokbay_donations_account' );
		restore_current_blog();
	}
} else {
	delete_option( 'blokbay_donations' );
	delete_option( 'blokbay_donations_connected' );
	delete_option( 'blokbay_donations_webhook_ok' );
	delete_option( 'blokbay_donations_coins' );
	delete_transient( 'blokbay_donations_connect_status' );
	delete_transient( 'blokbay_donations_account' );
}

require_once __DIR__ . '/includes/class-blokbay-donations-chat.php';
Blokbay_Donations_Chat::uninstall( WP_UNINSTALL_PLUGIN );
