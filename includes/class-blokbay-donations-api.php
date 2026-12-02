<?php
/**
 * Blokbay API client and webhook signature check.
 *
 * Generated from plugins/wordpress-shared/class-blokbay-api.php.tpl by scripts/wp-shared-sync.sh: do not edit the copy in the plugin,
 * edit the template and run the script. Each plugin gets its own class name, so several Blokbay plugins can be active together.
 *
 * @package Blokbay_Donations
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Talks to the Blokbay payments API (https://blokbay.com/docs/api) with the merchant's secret key, and checks signed webhooks.
 */
class Blokbay_Donations_API {
	const DEFAULT_BASE = 'https://blokbay.com';
	const TOLERANCE    = 300;
	const MAX_BODY     = 65536;

	/**
	 * Currencies accepted by the Blokbay API, with their decimals (JPY has none). The buyer pays in crypto at the current
	 * exchange rate; amount and currency come back in the payment and in webhooks exactly as sent.
	 */
	const CURRENCIES = array(
		'USD' => 2,
		'EUR' => 2,
		'GBP' => 2,
		'CHF' => 2,
		'JPY' => 0,
		'CAD' => 2,
		'AUD' => 2,
		'SGD' => 2,
		'HKD' => 2,
		'AED' => 2,
	);

	/**
	 * Secret key (sk_live_...).
	 *
	 * @var string
	 */
	private $secret_key;

	/**
	 * API base address.
	 *
	 * @var string
	 */
	private $base;

	/**
	 * Optional transport for unit tests: function ( $method, $url, $headers, $body ) returning array( 'code' => int, 'body' => string ).
	 *
	 * @var callable|null
	 */
	private $transport;

	/**
	 * Constructor.
	 *
	 * @param string        $secret_key Secret key.
	 * @param string        $base       API base address (already cleaned with clean_base_url()).
	 * @param callable|null $transport  Optional transport (tests).
	 */
	public function __construct( $secret_key, $base = self::DEFAULT_BASE, $transport = null ) {
		$this->secret_key = self::clean_key( $secret_key );
		$this->base       = self::clean_base_url( $base );
		$this->transport  = $transport;
	}

	/**
	 * True when the currency is accepted by Blokbay.
	 *
	 * @param string $currency ISO 4217 code.
	 * @return bool
	 */
	public static function supported( $currency ) {
		return is_string( $currency ) && isset( self::CURRENCIES[ strtoupper( $currency ) ] );
	}

	/**
	 * Amount as a string with the decimals of the currency ("249.90", JPY "25000").
	 *
	 * @param float|string $value    Amount.
	 * @param string       $currency ISO 4217 code (default USD).
	 * @return string
	 */
	public static function amount( $value, $currency = 'USD' ) {
		$code = strtoupper( (string) $currency );
		$dec  = isset( self::CURRENCIES[ $code ] ) ? self::CURRENCIES[ $code ] : 2;
		return number_format( round( (float) $value, $dec ), $dec, '.', '' );
	}

	/**
	 * Creates a payment (POST /api/v1/payments).
	 *
	 * @param array  $data            Payment fields.
	 * @param string $idempotency_key Idempotency key.
	 * @return array
	 */
	public function create_payment( array $data, $idempotency_key = '' ) {
		return $this->request( 'POST', '/api/v1/payments', $data, $idempotency_key );
	}

	/**
	 * Reads a payment (GET /api/v1/payments/:id).
	 *
	 * @param string $id Payment id (gp_...).
	 * @return array
	 */
	public function get_payment( $id ) {
		if ( ! self::valid_payment_id( $id ) ) {
			return array( 'error' => 'bad_id' );
		}
		return $this->request( 'GET', '/api/v1/payments/' . $id );
	}

	/**
	 * Reads the status of the account (GET /api/v1/account): yes/no flags and dates only, used by the status panel.
	 *
	 * @return array
	 */
	public function get_account() {
		return $this->request( 'GET', '/api/v1/account' );
	}

	/**
	 * Sends a request and decodes the JSON answer.
	 *
	 * @param string     $method          HTTP method.
	 * @param string     $path            Path.
	 * @param array|null $data            Body.
	 * @param string     $idempotency_key Idempotency key.
	 * @return array
	 */
	private function request( $method, $path, $data = null, $idempotency_key = '' ) {
		$headers = array(
			'Authorization' => 'Bearer ' . $this->secret_key,
			'Content-Type'  => 'application/json',
			'Accept'        => 'application/json',
		);
		if ( $idempotency_key ) {
			$headers['Idempotency-Key'] = substr( preg_replace( '/[^A-Za-z0-9_.:-]/', '', (string) $idempotency_key ), 0, 100 );
		}
		$body = null === $data ? null : wp_json_encode( $data );
		$res  = $this->transport
			? call_user_func( $this->transport, $method, $this->base . $path, $headers, $body )
			: self::wp_transport( $method, $this->base . $path, $headers, $body );
		$json = json_decode( isset( $res['body'] ) ? (string) $res['body'] : '', true );
		if ( ! is_array( $json ) ) {
			return array(
				'error' => 'bad_response',
				'code'  => isset( $res['code'] ) ? (int) $res['code'] : 0,
			);
		}
		$json['_code'] = isset( $res['code'] ) ? (int) $res['code'] : 0;
		return $json;
	}

	/**
	 * HTTP transport with the WordPress HTTP API.
	 *
	 * @param string      $method  HTTP method.
	 * @param string      $url     Address.
	 * @param array       $headers Headers.
	 * @param string|null $body    Body.
	 * @return array
	 */
	private static function wp_transport( $method, $url, $headers, $body ) {
		$args = array(
			'method'              => $method,
			'headers'             => $headers,
			'timeout'             => 20,
			'redirection'         => 0,
			'limit_response_size' => self::MAX_BODY,
		);
		if ( null !== $body ) {
			$args['body'] = $body;
		}
		$r = wp_remote_request( $url, $args );
		if ( is_wp_error( $r ) ) {
			return array(
				'code' => 0,
				'body' => '',
			);
		}
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $r ),
			'body' => (string) wp_remote_retrieve_body( $r ),
		);
	}

	/**
	 * Checks the Blokbay-Signature header: t=<unix>,v1=<hex HMAC-SHA256 of "<t>.<raw body>" with the signing secret>.
	 * Timestamp within TOLERANCE seconds, comparison in constant time.
	 *
	 * @param string   $raw_body Raw request body.
	 * @param string   $header   Blokbay-Signature header.
	 * @param string   $secret   Webhook signing secret.
	 * @param int|null $now      Current time (tests).
	 * @return bool
	 */
	public static function verify_signature( $raw_body, $header, $secret, $now = null ) {
		$secret = (string) $secret;
		$header = (string) $header;
		if ( '' === $secret || ! preg_match( '/^t=(\d{1,12}),v1=([0-9a-f]{64})$/', $header, $m ) ) {
			return false;
		}
		$now = null === $now ? time() : (int) $now;
		if ( abs( $now - (int) $m[1] ) > self::TOLERANCE ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $m[1] . '.' . (string) $raw_body, $secret );
		return hash_equals( $expected, $m[2] );
	}

	/**
	 * Raw body of the current request, read unmodified through the WordPress core helper (the HMAC is computed on the exact bytes),
	 * at most MAX_BODY bytes (Blokbay events are a few hundred bytes). It is validated by verify_signature() and decode_event().
	 *
	 * @return string
	 */
	public static function raw_body() {
		if ( ! class_exists( 'WP_REST_Server' ) ) {
			require_once ABSPATH . WPINC . '/rest-api/class-wp-rest-server.php';
		}
		$raw = (string) WP_REST_Server::get_raw_data();
		return strlen( $raw ) > self::MAX_BODY ? '' : $raw;
	}

	/**
	 * Blokbay-Signature header of the current request, sanitized and checked against its format, or an empty string.
	 *
	 * @return string
	 */
	public static function signature_header() {
		$header = isset( $_SERVER['HTTP_BLOKBAY_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_BLOKBAY_SIGNATURE'] ) ) : '';
		return preg_match( '/^t=\d{1,12},v1=[0-9a-f]{64}$/', $header ) ? $header : '';
	}

	/**
	 * Decodes a webhook event whose signature has already been verified. Every value used by the plugins is sanitized here.
	 *
	 * @param string $raw Raw body.
	 * @return array|null array( 'type' => string, 'account' => string, 'payment' => array ) or null when the body is not a valid event.
	 */
	public static function decode_event( $raw ) {
		$ev = json_decode( (string) $raw, true );
		if ( ! is_array( $ev ) || empty( $ev['type'] ) || ! is_string( $ev['type'] ) ) {
			return null;
		}
		$type = sanitize_key( str_replace( '.', '_', $ev['type'] ) );
		return array(
			'type'    => str_replace( '_', '.', $type ),
			'account' => isset( $ev['account'] ) && is_string( $ev['account'] ) ? self::clean_key( $ev['account'] ) : '',
			'payment' => self::clean_payment( isset( $ev['data'] ) ? $ev['data'] : array() ),
		);
	}

	/**
	 * Keeps only the fields of a Blokbay payment that the plugins use, each one sanitized as plain text; the id is kept only
	 * when it has the format of a Blokbay payment id.
	 *
	 * @param mixed $payment Payment decoded from a webhook or from an API answer.
	 * @return array
	 */
	public static function clean_payment( $payment ) {
		$clean = array();
		if ( ! is_array( $payment ) ) {
			return $clean;
		}
		foreach ( array( 'id', 'status', 'amount', 'currency', 'reference', 'coin', 'network', 'tx' ) as $field ) {
			if ( isset( $payment[ $field ] ) && is_scalar( $payment[ $field ] ) ) {
				$clean[ $field ] = substr( sanitize_text_field( (string) $payment[ $field ] ), 0, 200 );
			}
		}
		if ( isset( $clean['id'] ) && ! self::valid_payment_id( $clean['id'] ) ) {
			unset( $clean['id'] );
		}
		if ( isset( $payment['url'] ) && is_string( $payment['url'] ) ) {
			$clean['url'] = esc_url_raw( $payment['url'], array( 'https', 'http' ) );
		}
		return $clean;
	}

	/**
	 * True for a Blokbay payment id (gp_ followed by lowercase letters and digits).
	 *
	 * @param mixed $id Value to check.
	 * @return bool
	 */
	public static function valid_payment_id( $id ) {
		return is_string( $id ) && (bool) preg_match( '/^gp_[a-z0-9]{1,64}$/', $id );
	}

	/**
	 * True when the payment belongs to the order that was sent (same reference, amount and currency).
	 *
	 * @param array $payment Blokbay payment (clean_payment()).
	 * @param array $fields  Fields sent for the order.
	 * @return bool
	 */
	public static function matches( array $payment, array $fields ) {
		return isset( $payment['reference'], $payment['amount'], $payment['currency'] )
			&& (string) $payment['reference'] === (string) $fields['reference']
			&& (string) $payment['amount'] === (string) $fields['amount']
			&& (string) $payment['currency'] === (string) $fields['currency'];
	}

	/**
	 * Address of the payment page returned by the API: a clean http(s) URL on the same host as the API, or an empty string.
	 *
	 * @param mixed  $url  Address returned by the API.
	 * @param string $base API base address.
	 * @return string
	 */
	public static function payment_page_url( $url, $base ) {
		$url  = is_string( $url ) ? esc_url_raw( $url, array( 'https', 'http' ) ) : '';
		$host = $url ? wp_parse_url( $url, PHP_URL_HOST ) : '';
		$api  = wp_parse_url( self::clean_base_url( $base ), PHP_URL_HOST );
		return ( $host && $api && strtolower( $host ) === strtolower( $api ) ) ? $url : '';
	}

	/**
	 * Blokbay keys (sk_live_..., pk_live_..., whsec_...) are made of letters, digits and underscores.
	 *
	 * @param mixed $value Value to clean.
	 * @return string
	 */
	public static function clean_key( $value ) {
		$value = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
		return substr( (string) preg_replace( '/[^A-Za-z0-9_]/', '', $value ), 0, 128 );
	}

	/**
	 * API address on https (http only for a local test server on localhost or 127.0.0.1), without trailing slash.
	 *
	 * @param mixed $value Value to clean.
	 * @return string
	 */
	public static function clean_base_url( $value ) {
		$url    = esc_url_raw( trim( is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '' ), array( 'https', 'http' ) );
		$scheme = $url ? wp_parse_url( $url, PHP_URL_SCHEME ) : '';
		$host   = $url ? wp_parse_url( $url, PHP_URL_HOST ) : '';
		$local  = in_array( $host, array( 'localhost', '127.0.0.1' ), true );
		if ( ! $url || ! $host || ( 'https' !== $scheme && ! $local ) ) {
			return self::DEFAULT_BASE;
		}
		return untrailingslashit( $url );
	}
}
