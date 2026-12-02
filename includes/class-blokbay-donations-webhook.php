<?php
/**
 * Webhook endpoint https://your-site/?blokbay-donations-listener=1: one address for the donate button and for GiveWP. The request
 * comes from the Blokbay server and is authenticated by its HMAC signature (not by a nonce).
 *
 * @package Blokbay_Donations
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Webhook listener.
 */
class Blokbay_Donations_Webhook {
	const QUERY = 'blokbay-donations-listener';

	/**
	 * Single instance.
	 *
	 * @var Blokbay_Donations_Webhook|null
	 */
	private static $instance = null;

	/**
	 * Returns the single instance and registers the hooks once.
	 *
	 * @return Blokbay_Donations_Webhook
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			add_action( 'init', array( self::$instance, 'listen' ), 20 );
		}
		return self::$instance;
	}

	/**
	 * Answers the webhook request and stops.
	 */
	public function listen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- server-to-server request authenticated by its HMAC signature.
		if ( ! isset( $_GET[ self::QUERY ] ) ) {
			return;
		}
		list( $code, $msg ) = self::handle( Blokbay_Donations_API::raw_body(), Blokbay_Donations_API::signature_header() );
		status_header( $code );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $msg );
		exit;
	}

	/**
	 * Checks a webhook event and gives it to the donate button or to GiveWP, according to the payment reference.
	 *
	 * @param string   $raw    Raw body.
	 * @param string   $header Blokbay-Signature header.
	 * @param int|null $now    Current time (tests).
	 * @return array{0: int, 1: string} HTTP code and message.
	 */
	public static function handle( $raw, $header, $now = null ) {
		if ( ! Blokbay_Donations_API::verify_signature( $raw, $header, Blokbay_Donations_Settings::get( 'webhook_secret' ), $now ) ) {
			return array( 400, 'bad signature' );
		}
		$ev = Blokbay_Donations_API::decode_event( $raw );
		if ( null === $ev ) {
			return array( 400, 'bad payload' );
		}
		$pk = Blokbay_Donations_Settings::get( 'public_key' );
		if ( '' !== $pk && ! hash_equals( $pk, $ev['account'] ) ) {
			return array( 400, 'other account' );
		}
		Blokbay_Donations_Connect::webhook_seen();
		if ( 'ping' === $ev['type'] ) {
			return array( 200, 'pong' );
		}
		$p = $ev['payment'];
		if ( empty( $p['id'] ) ) {
			return array( 400, 'no payment' );
		}
		$id = Blokbay_Donations_Button::find( $p );
		if ( $id ) {
			return Blokbay_Donations_Button::apply_payment( $id, $p );
		}
		$give = Blokbay_Donations_Give::instance();
		if ( $give->active() ) {
			$donation = $give->find( $p );
			if ( $donation ) {
				return $give->apply_payment( $donation, $p );
			}
		}
		return array( 200, 'unknown payment' ); // A payment of another site or plugin on the same Blokbay account: nothing to do.
	}
}
