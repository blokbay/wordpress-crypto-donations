<?php
/**
 * Plugin Name:       Blokbay Crypto Donations – Decentralized USDT & USDC Payments
 * Plugin URI:        https://blokbay.com/crypto-payment-gateway
 * Description:       Decentralized Crypto Payment Gateway. Accept crypto donations in USDT, USDC, ETH, BTC and SOL: a donate button (shortcode and block) for any WordPress site and a payment gateway for GiveWP. Donations go straight to your wallet. Fixed 1% fee.
 * Version:           1.2.0
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * Author:            Blokbay
 * Author URI:        https://blokbay.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       blokbay-crypto-donations
 * Domain Path:       /languages
 *
 * @package Blokbay_Donations
 */

defined( 'ABSPATH' ) || exit;

define( 'BLOKBAY_DONATIONS_VERSION', '1.2.0' );
define( 'BLOKBAY_DONATIONS_FILE', __FILE__ );
define( 'BLOKBAY_DONATIONS_DIR', __DIR__ );

require_once __DIR__ . '/includes/class-blokbay-donations-api.php';
require_once __DIR__ . '/includes/class-blokbay-donations-connect.php';
require_once __DIR__ . '/includes/class-blokbay-donations-settings.php';
require_once __DIR__ . '/includes/class-blokbay-donations-button.php';
require_once __DIR__ . '/includes/class-blokbay-donations-give.php';
require_once __DIR__ . '/includes/class-blokbay-donations-webhook.php';

Blokbay_Donations_Settings::instance();
Blokbay_Donations_Button::instance();
Blokbay_Donations_Webhook::instance();
Blokbay_Donations_Give::instance();

/**
 * One-click connection to Blokbay and status panel (settings page).
 */
function blokbay_donations_connect_init() {
	Blokbay_Donations_Connect::init(
		array(
			'capability'   => 'manage_options',
			'settings_url' => admin_url( 'options-general.php?page=' . Blokbay_Donations_Settings::PAGE ),
			'webhook_url'  => Blokbay_Donations_Settings::webhook_url(),
			'get'          => array( 'Blokbay_Donations_Settings', 'connection_settings' ),
			'save'         => array( 'Blokbay_Donations_Settings', 'save_connection' ),
		)
	);
}
add_action( 'init', 'blokbay_donations_connect_init', 2 );

/**
 * Optional chat button (Settings > Blokbay Chat), off by default. Never on pages with a donation form.
 */
function blokbay_donations_chat_init() {
	require_once __DIR__ . '/includes/class-blokbay-donations-chat.php';
	Blokbay_Donations_Chat::init( __FILE__, BLOKBAY_DONATIONS_VERSION );
	add_filter( 'blokbay_chat_is_checkout', array( 'Blokbay_Donations_Button', 'has_form' ) );
}
add_action( 'plugins_loaded', 'blokbay_donations_chat_init' );

/**
 * One line under the settings of the plugin, with the link to the settings of the optional chat button.
 */
function blokbay_donations_chat_row() {
	if ( ! current_user_can( Blokbay_Donations_Chat::CAPABILITY ) ) {
		return;
	}
	echo '<p id="blokbay-chat-row"><strong>' . esc_html__( 'Chat button', 'blokbay-crypto-donations' ) . ':</strong> ' . esc_html__( 'Give your customers a private way to write to you. It is optional and off until you turn it on.', 'blokbay-crypto-donations' ) . ' <a href="' . esc_url( Blokbay_Donations_Chat::settings_url() ) . '">' . esc_html__( 'Set up the chat button', 'blokbay-crypto-donations' ) . '</a></p>';
}

/**
 * Adds a "Settings" link on the Plugins screen.
 *
 * @param array $links Action links.
 * @return array
 */
function blokbay_donations_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=' . Blokbay_Donations_Settings::PAGE );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'blokbay-crypto-donations' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'blokbay_donations_action_links' );
