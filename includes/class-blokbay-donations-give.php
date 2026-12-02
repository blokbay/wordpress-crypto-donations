<?php
/**
 * GiveWP integration: registers the "Crypto (Blokbay)" gateway with the GiveWP Payment Gateway API (visual form builder and
 * option-based forms) and applies Blokbay payments to GiveWP donations. Nothing here runs when GiveWP is not active.
 *
 * @package Blokbay_Donations
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * GiveWP helper: payment creation, lookup and status updates. The gateway class itself (extending the GiveWP PaymentGateway) is
 * loaded only inside the givewp_register_payment_gateway action, when GiveWP and its classes are available.
 */
class Blokbay_Donations_Give {
	const GATEWAY  = 'blokbay';
	const PREFIX   = 'give-';
	const META_ID  = '_blokbay_payment_id';
	const META_ALL = '_blokbay_payment_ids';

	/**
	 * Single instance.
	 *
	 * @var Blokbay_Donations_Give|null
	 */
	private static $instance = null;

	/**
	 * Optional API client (tests).
	 *
	 * @var Blokbay_Donations_API|null
	 */
	public $api_override = null;

	/**
	 * Reason of the last failed start_payment(): 'min' when Blokbay refused an amount below its minimum, otherwise empty.
	 *
	 * @var string
	 */
	public $last_error = '';

	/**
	 * Returns the single instance and registers the hooks once.
	 *
	 * @return Blokbay_Donations_Give
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			add_action( 'givewp_register_payment_gateway', array( self::$instance, 'register_gateway' ) );
		}
		return self::$instance;
	}

	/**
	 * Registers the gateway with the GiveWP registrar.
	 *
	 * @param object $registrar Give\Framework\PaymentGateways\PaymentGatewayRegister.
	 */
	public function register_gateway( $registrar ) {
		if ( ! class_exists( '\Give\Framework\PaymentGateways\PaymentGateway' ) || ! is_object( $registrar ) || ! method_exists( $registrar, 'registerGateway' ) ) {
			return;
		}
		require_once __DIR__ . '/class-blokbay-give-gateway.php';
		$registrar->registerGateway( Blokbay_Give_Gateway::class );
	}

	/**
	 * True when the GiveWP donation model is available.
	 *
	 * @return bool
	 */
	public function active() {
		return class_exists( '\Give\Donations\Models\Donation' );
	}

	/**
	 * API client.
	 *
	 * @return Blokbay_Donations_API
	 */
	public function api() {
		return $this->api_override ? $this->api_override : Blokbay_Donations_Settings::api();
	}

	/**
	 * Text shown to the donor under the payment method.
	 *
	 * @return string
	 */
	public static function description() {
		return Blokbay_Donations_Connect::only_my_coins( __( 'Donate in crypto: USDT, USDC, ETH, BTC or SOL, from your wallet or an exchange. You will continue on a secure payment page and come back here.', 'blokbay-crypto-donations' ) );
	}

	/**
	 * Currency code of a donation.
	 *
	 * @param object $donation GiveWP donation.
	 * @return string
	 */
	public static function currency( $donation ) {
		return strtoupper( (string) $donation->amount->getCurrency()->getCode() );
	}

	/**
	 * Amount of a donation with the decimals of its currency.
	 *
	 * @param object $donation GiveWP donation.
	 * @return string
	 */
	public static function amount( $donation ) {
		return Blokbay_Donations_API::amount( $donation->amount->formatToDecimal(), self::currency( $donation ) );
	}

	/**
	 * Status of a donation as a string (publish, pending, failed, abandoned, refunded...).
	 *
	 * @param object $donation GiveWP donation.
	 * @return string
	 */
	public static function status( $donation ) {
		$s = $donation->status;
		return is_object( $s ) && method_exists( $s, 'getValue' ) ? (string) $s->getValue() : (string) $s;
	}

	/**
	 * Fields sent to the Blokbay API for a donation.
	 *
	 * @param object $donation   GiveWP donation.
	 * @param string $return_url Address the donor comes back to after paying.
	 * @param string $cancel_url Address the donor comes back to when leaving the payment page.
	 * @return array
	 */
	public static function payment_fields( $donation, $return_url, $cancel_url ) {
		$title = isset( $donation->formTitle ) ? wp_strip_all_tags( (string) $donation->formTitle ) : '';
		/* translators: %s: name of the donation form or of the site. */
		$desc   = sprintf( __( 'Donation: %s', 'blokbay-crypto-donations' ), '' !== $title ? $title : wp_strip_all_tags( get_bloginfo( 'name' ) ) );
		$fields = array(
			'amount'      => self::amount( $donation ),
			'currency'    => self::currency( $donation ),
			'reference'   => self::PREFIX . (int) $donation->id,
			'description' => substr( $desc, 0, 200 ),
			'url_success' => $return_url,
			'url_cancel'  => $cancel_url,
		);
		$email  = isset( $donation->email ) ? sanitize_email( (string) $donation->email ) : '';
		if ( '' !== $email ) {
			$fields['customer_email'] = $email;
		}
		return $fields;
	}

	/**
	 * Reads a meta value of a donation.
	 *
	 * @param int    $id  Donation id.
	 * @param string $key Meta key.
	 * @return string
	 */
	public static function meta( $id, $key ) {
		$v = function_exists( 'give_get_meta' ) ? give_get_meta( (int) $id, $key, true ) : get_post_meta( (int) $id, $key, true );
		return is_scalar( $v ) ? (string) $v : '';
	}

	/**
	 * Saves a meta value of a donation.
	 *
	 * @param int    $id    Donation id.
	 * @param string $key   Meta key.
	 * @param string $value Value.
	 */
	public static function set_meta( $id, $key, $value ) {
		if ( function_exists( 'give_update_meta' ) ) {
			give_update_meta( (int) $id, $key, $value );
		} else {
			update_post_meta( (int) $id, $key, $value );
		}
	}

	/**
	 * Adds a note to a donation.
	 *
	 * @param int    $id   Donation id.
	 * @param string $text Note.
	 */
	public static function note( $id, $text ) {
		if ( class_exists( '\Give\Donations\Models\DonationNote' ) ) {
			\Give\Donations\Models\DonationNote::create(
				array(
					'donationId' => (int) $id,
					'content'    => $text,
				)
			);
		} elseif ( function_exists( 'give_insert_payment_note' ) ) {
			give_insert_payment_note( (int) $id, $text );
		}
	}

	/**
	 * Creates (or reuses) the Blokbay payment of a donation and returns the payment page address, or an empty string.
	 *
	 * @param object $donation   GiveWP donation.
	 * @param string $return_url Return address.
	 * @param string $cancel_url Cancel address.
	 * @return string
	 */
	public function start_payment( $donation, $return_url, $cancel_url ) {
		$this->last_error = '';
		if ( ! Blokbay_Donations_Settings::ready() || ! Blokbay_Donations_API::supported( self::currency( $donation ) ) ) {
			return '';
		}
		$fields = self::payment_fields( $donation, $return_url, $cancel_url );
		$pkey   = isset( $donation->purchaseKey ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $donation->purchaseKey ) : '';
		$key    = self::PREFIX . (int) $donation->id . '-' . substr( (string) $pkey, 0, 32 ) . '-' . $fields['amount'] . '-' . $fields['currency'];
		$api    = $this->api();
		$raw    = $api->create_payment( $fields, $key );
		if ( Blokbay_Donations_Button::api_too_low( $raw ) ) {
			$this->last_error = 'min';
			return '';
		}
		$res    = Blokbay_Donations_API::clean_payment( $raw );
		if ( ( ! empty( $res['id'] ) && ! Blokbay_Donations_API::matches( $res, $fields ) ) || ( isset( $res['status'] ) && 'expired' === $res['status'] ) ) {
			$res = Blokbay_Donations_API::clean_payment( $api->create_payment( $fields, $key . '-' . time() ) );
		}
		$url = Blokbay_Donations_API::payment_page_url( isset( $res['url'] ) ? $res['url'] : '', Blokbay_Donations_Settings::get( 'base_url' ) );
		if ( empty( $res['id'] ) || '' === $url || ! Blokbay_Donations_API::matches( $res, $fields ) ) {
			return '';
		}
		$known = array_filter( explode( ',', self::meta( $donation->id, self::META_ALL ) ) );
		if ( ! in_array( $res['id'], $known, true ) ) {
			$known[] = $res['id'];
			self::set_meta( $donation->id, self::META_ALL, implode( ',', array_slice( $known, -20 ) ) );
			self::note( $donation->id, __( 'Waiting for the crypto payment (Blokbay).', 'blokbay-crypto-donations' ) . ' ' . $res['id'] );
		}
		self::set_meta( $donation->id, self::META_ID, $res['id'] );
		return $url;
	}

	/**
	 * Loads a GiveWP donation.
	 *
	 * @param int $id Donation id.
	 * @return object|null
	 */
	public function load( $id ) {
		if ( ! $this->active() || $id <= 0 ) {
			return null;
		}
		$donation = \Give\Donations\Models\Donation::find( (int) $id );
		return $donation ? $donation : null;
	}

	/**
	 * GiveWP donation that holds a Blokbay payment: reference give-<id>, gateway blokbay and a payment id created for that donation.
	 *
	 * @param array $p Blokbay payment (clean_payment()).
	 * @return object|null
	 */
	public function find( array $p ) {
		if ( empty( $p['id'] ) || empty( $p['reference'] ) || ! preg_match( '/^' . self::PREFIX . '(\d{1,20})$/', (string) $p['reference'], $m ) ) {
			return null;
		}
		$donation = $this->load( (int) $m[1] );
		if ( ! $donation || self::GATEWAY !== (string) $donation->gatewayId ) {
			return null;
		}
		$known = array_filter( explode( ',', self::meta( $donation->id, self::META_ALL ) ) );
		return in_array( $p['id'], $known, true ) ? $donation : null;
	}

	/**
	 * Same rules for the webhook and for the return of the donor.
	 *
	 * @param object $donation GiveWP donation.
	 * @param array  $p        Blokbay payment (clean_payment()).
	 * @return array{0: int, 1: string}
	 */
	public function apply_payment( $donation, array $p ) {
		$status = isset( $p['status'] ) ? $p['status'] : '';
		// An older payment of the same donation (expired, then paid late) counts only when it is paid.
		if ( self::meta( $donation->id, self::META_ID ) !== $p['id'] && 'paid' !== $status ) {
			return array( 200, 'old payment' );
		}
		$now = self::status( $donation );
		if ( 'paid' === $status ) {
			$fields = array(
				'reference' => self::PREFIX . (int) $donation->id,
				'amount'    => self::amount( $donation ),
				'currency'  => self::currency( $donation ),
			);
			if ( ! Blokbay_Donations_API::matches( $p, $fields ) ) {
				self::note( $donation->id, __( 'Blokbay: amount does not match the donation, check it in the Blokbay dashboard.', 'blokbay-crypto-donations' ) );
				return array( 200, 'amount mismatch' );
			}
			if ( in_array( $now, array( 'publish', 'complete', 'refunded', 'revoked' ), true ) ) { // Cancelled or abandoned donations are completed by a late payment: the funds are already in the wallet.
				return array( 200, 'already paid' );
			}
			$tx = isset( $p['tx'] ) ? $p['tx'] : '';
			if ( class_exists( '\Give\Donations\ValueObjects\DonationStatus' ) ) {
				$donation->status = \Give\Donations\ValueObjects\DonationStatus::COMPLETE();
			}
			if ( '' !== $tx ) {
				$donation->gatewayTransactionId = $tx;
			}
			$donation->save();
			/* translators: 1: coin (USDT, USDC, ETH, BTC, SOL), 2: network, 3: transaction hash. */
			self::note( $donation->id, sprintf( __( 'Blokbay: paid in %1$s on %2$s. Transaction %3$s', 'blokbay-crypto-donations' ), isset( $p['coin'] ) ? $p['coin'] : '', isset( $p['network'] ) ? $p['network'] : '', $tx ) );
			return array( 200, 'paid' );
		}
		if ( 'expired' === $status && 'pending' === $now ) {
			if ( class_exists( '\Give\Donations\ValueObjects\DonationStatus' ) ) {
				$donation->status = \Give\Donations\ValueObjects\DonationStatus::ABANDONED();
				$donation->save();
			}
			self::note( $donation->id, __( 'Blokbay: the crypto payment was not made in time.', 'blokbay-crypto-donations' ) );
			return array( 200, 'expired' );
		}
		return array( 200, 'ok' );
	}

	/**
	 * Cancels a pending donation of this gateway (the donor left the payment page). A later webhook payment.paid still completes it.
	 *
	 * @param object|null $donation GiveWP donation.
	 */
	public function cancel( $donation ) {
		if ( ! $donation || self::GATEWAY !== (string) $donation->gatewayId || 'pending' !== self::status( $donation ) || ! class_exists( '\Give\Donations\ValueObjects\DonationStatus' ) ) {
			return;
		}
		$donation->status = \Give\Donations\ValueObjects\DonationStatus::CANCELLED();
		$donation->save();
	}

	/**
	 * When the donor comes back and the webhook is late, asks the API for the status of the current payment of the donation.
	 *
	 * @param object $donation GiveWP donation.
	 */
	public function check_on_return( $donation ) {
		if ( ! $donation || self::GATEWAY !== (string) $donation->gatewayId || 'pending' !== self::status( $donation ) ) {
			return;
		}
		$id = self::meta( $donation->id, self::META_ID );
		if ( ! Blokbay_Donations_API::valid_payment_id( $id ) ) {
			return;
		}
		$p = Blokbay_Donations_API::clean_payment( $this->api()->get_payment( $id ) );
		if ( isset( $p['id'] ) && $p['id'] === $id ) {
			$this->apply_payment( $donation, $p );
		}
	}
}
