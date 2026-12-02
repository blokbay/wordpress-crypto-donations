<?php
/**
 * Plugin Name:       Blokbay Crypto Donations – Decentralized USDT & USDC Payments
 * Plugin URI:        https://blokbay.com/crypto-payment-gateway
 * Description:       Decentralized Crypto Payment Gateway. Accept crypto donations in USDT, USDC, ETH, BTC and SOL: a donate button (shortcode and block) for any WordPress site and a payment gateway for GiveWP. Donations go straight to your wallet. Fixed 1% fee.
 * Version:           1.1.1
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

define( 'BLOKBAY_DONATIONS_VERSION', '1.1.1' );
define( 'BLOKBAY_DONATIONS_FILE', __FILE__ );
define( 'BLOKBAY_DONATIONS_DIR', __DIR__ );

require_once __DIR__ . '/includes/class-blokbay-donations-api.php';
require_once __DIR__ . '/includes/class-blokbay-donations-connect.php';
require_once __DIR__ . '/includes/class-blokbay-donations-settings.php';
require_once __DIR__ . '/includes/class-blokbay-donations-button.php';
require_once __DIR__ . '/includes/class-blokbay-donations-give.php';
require_once __DIR__ . '/includes/class-blokbay-donations-webhook.php';

/**
 * Loads the translations shipped in /languages (the language packs of WordPress.org take precedence when they exist).
 */
function blokbay_donations_load_textdomain() {
	load_plugin_textdomain( 'blokbay-crypto-donations', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- bundled translations in 15 languages until the language packs exist.
}
add_action( 'init', 'blokbay_donations_load_textdomain', 1 );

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
