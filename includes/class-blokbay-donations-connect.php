<?php
/**
 * Connects the site to Blokbay without copying keys, and shows the status of the connection.
 *
 * Shared by the Blokbay plugins for WordPress (copied into each plugin by scripts/wp-shared-sync.sh with its own class name).
 * Two ways, both started by an administrator from the plugin settings:
 * - "Connect with Blokbay": the administrator is sent to blokbay.com with a random state and a PKCE code challenge, signs in,
 *   confirms the wallet and comes back with a one-time code. The plugin exchanges the code from the server
 *   (POST /api/v1/connect/token with the code verifier) and saves the keys it receives. No key ever travels in a URL.
 * - "Just a wallet": the plugin sends the site address, an email and a wallet address (POST /api/v1/connect/express). Blokbay
 *   creates a new account for that email and answers with the keys.
 *
 * No request leaves the site when the settings page is opened (WordPress.org guideline 7): Blokbay is contacted only after an
 * action of the administrator, that is "Connect with Blokbay" (GET /api/v1/connect/status, then the redirect), "Activate" of
 * "Just a wallet", or "Check connection" (GET /api/v1/connect/status and GET /api/v1/account with the secret key: yes/no flags and
 * dates only). The answers are cached and the settings page only reads the cache. The buttons are hidden only when the last answer
 * of Blokbay said that the one-click connection is off; then the settings page shows the manual key fields, as before.
 *
 * @package Blokbay_Donations
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * One-click connection and status panel.
 */
final class Blokbay_Donations_Connect {
	const SLUG              = 'blokbay_donations';
	const PLATFORM          = 'wp-donations';
	const NONCE             = 'blokbay_donations_connect';
	const STATUS_TRANSIENT  = 'blokbay_donations_connect_status';
	const STATE_TRANSIENT   = 'blokbay_donations_connect_state_';
	const CONNECTED_OPTION  = 'blokbay_donations_connected';
	const WEBHOOK_OK_OPTION = 'blokbay_donations_webhook_ok';
	const COINS_OPTION      = 'blokbay_donations_coins';
	const ACCOUNT_TRANSIENT = 'blokbay_donations_account';

	/**
	 * How this plugin stores its settings: capability, settings_url, webhook_url, logo, get (callable returning secret_key,
	 * public_key, webhook_secret, base_url) and save (callable receiving the three keys).
	 *
	 * @var array
	 */
	private static $config = array();

	/**
	 * Hooks.
	 *
	 * @param array $config See $config.
	 */
	public static function init( array $config ) {
		self::$config = $config;
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_post_blokbay_donations_connect_start', array( self::class, 'start' ) );
		add_action( 'admin_post_blokbay_donations_connect', array( self::class, 'finish' ) );
		add_action( 'admin_post_blokbay_donations_express', array( self::class, 'express' ) );
		add_action( 'admin_post_blokbay_donations_check', array( self::class, 'check' ) );
	}

	/**
	 * Names of the options and transients of this class, for the uninstall routine.
	 *
	 * @return array
	 */
	public static function option_names() {
		return array( self::CONNECTED_OPTION, self::WEBHOOK_OK_OPTION, self::COINS_OPTION, '_transient_' . self::STATUS_TRANSIENT, '_transient_timeout_' . self::STATUS_TRANSIENT, '_transient_' . self::ACCOUNT_TRANSIENT, '_transient_timeout_' . self::ACCOUNT_TRANSIENT );
	}

	/**
	 * Saved keys and API address of this plugin.
	 *
	 * @return array
	 */
	private static function settings() {
		$settings = isset( self::$config['get'] ) && is_callable( self::$config['get'] ) ? call_user_func( self::$config['get'] ) : array();
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * True when a secret key is saved.
	 *
	 * @return bool
	 */
	public static function connected() {
		$settings = self::settings();
		return ! empty( $settings['secret_key'] );
	}

	/**
	 * Webhook address of this plugin.
	 *
	 * @return string
	 */
	private static function webhook_url() {
		return isset( self::$config['webhook_url'] ) ? (string) self::$config['webhook_url'] : '';
	}

	/**
	 * API address from the settings: https only (http for a local test server), default https://blokbay.com.
	 *
	 * @return string
	 */
	public static function base_url() {
		$settings = self::settings();
		$url      = isset( $settings['base_url'] ) ? esc_url_raw( (string) $settings['base_url'], array( 'https', 'http' ) ) : '';
		$scheme   = $url ? wp_parse_url( $url, PHP_URL_SCHEME ) : '';
		$host     = $url ? wp_parse_url( $url, PHP_URL_HOST ) : '';
		$local    = in_array( $host, array( 'localhost', '127.0.0.1' ), true );
		if ( ! $url || ! $host || ( 'https' !== $scheme && ! $local ) ) {
			return Blokbay_Donations_API::DEFAULT_BASE;
		}
		return untrailingslashit( $url );
	}

	/**
	 * Address of the plugin settings page.
	 *
	 * @param string $result Optional result code shown as a notice.
	 * @return string
	 */
	public static function settings_url( $result = '' ) {
		$url = isset( self::$config['settings_url'] ) ? (string) self::$config['settings_url'] : admin_url();
		return $result ? add_query_arg( 'blokbay_connect', $result, $url ) : $url;
	}

	/**
	 * Address that starts "Connect with Blokbay" (nonce protected).
	 *
	 * @return string
	 */
	public static function start_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=blokbay_donations_connect_start' ), self::NONCE );
	}

	/**
	 * Address of "Check connection" (nonce protected).
	 *
	 * @return string
	 */
	public static function check_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=blokbay_donations_check' ), self::NONCE );
	}

	/**
	 * Last known answer of Blokbay about the one-click connection. It only reads the cache: no remote call. Before the first
	 * answer the buttons are shown (Blokbay is asked when the administrator presses one of them).
	 *
	 * @return array{connect: bool, express: bool}
	 */
	public static function status() {
		$base   = self::base_url();
		$cached = get_transient( self::STATUS_TRANSIENT );
		if ( is_array( $cached ) && isset( $cached['base'], $cached['connect'], $cached['express'] ) && $cached['base'] === $base ) {
			return $cached;
		}
		return array(
			'base'    => $base,
			'connect' => true,
			'express' => true,
		);
	}

	/**
	 * Asks Blokbay whether the one-click connection is on. Called only after an action of the administrator (a button), never
	 * when a page is opened. No site data is sent. The answer is cached (6 hours when on, 15 minutes when off or unreachable).
	 *
	 * @return array{connect: bool, express: bool}
	 */
	private static function fetch_status() {
		$base   = self::base_url();
		$status = array(
			'base'    => $base,
			'connect' => false,
			'express' => false,
		);
		$res    = wp_remote_get(
			$base . '/api/v1/connect/status',
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 4096,
				'headers'             => array( 'Accept' => 'application/json' ),
			)
		);
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( is_array( $json ) ) {
				$status['connect'] = ! empty( $json['connect'] );
				$status['express'] = ! empty( $json['express'] );
			}
		}
		set_transient( self::STATUS_TRANSIENT, $status, $status['connect'] ? 6 * HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS );
		return $status;
	}

	/**
	 * Only administrators can connect the site.
	 */
	private static function require_capability() {
		if ( ! current_user_can( isset( self::$config['capability'] ) ? (string) self::$config['capability'] : 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'blokbay-crypto-donations' ), 403 );
		}
	}

	/**
	 * Redirect to the settings page with a result code.
	 *
	 * @param string $result Result code.
	 */
	private static function back( $result ) {
		wp_safe_redirect( self::settings_url( $result ) );
		exit;
	}

	/**
	 * Lets wp_safe_redirect() go to the Blokbay host of the settings.
	 *
	 * @param array $hosts Allowed hosts.
	 * @return array
	 */
	public static function allow_blokbay_host( $hosts ) {
		$host = wp_parse_url( self::base_url(), PHP_URL_HOST );
		if ( $host ) {
			$hosts[] = $host;
		}
		return $hosts;
	}

	/**
	 * Step 1 of "Connect with Blokbay": creates the state and the code verifier, keeps them for 30 minutes for this
	 * administrator and sends the browser to blokbay.com/connect.
	 */
	public static function start() {
		self::require_capability();
		check_admin_referer( self::NONCE );
		$on = self::fetch_status();
		if ( empty( $on['connect'] ) ) {
			self::back( 'failed' );
		}
		$base     = self::base_url();
		$state    = wp_generate_password( 40, false );
		$verifier = wp_generate_password( 64, false );
		set_transient(
			self::STATE_TRANSIENT . get_current_user_id(),
			array(
				'state'    => $state,
				'verifier' => $verifier,
				'base'     => $base,
			),
			30 * MINUTE_IN_SECONDS
		);
		$query = array(
			'site'           => untrailingslashit( home_url() ),
			'return'         => admin_url( 'admin-post.php?action=blokbay_donations_connect' ),
			'webhook'        => self::webhook_url(),
			'platform'       => self::PLATFORM,
			'state'          => $state,
			'code_challenge' => hash( 'sha256', $verifier ),
			'lang'           => substr( (string) get_user_locale(), 0, 2 ),
		);
		add_filter( 'allowed_redirect_hosts', array( self::class, 'allow_blokbay_host' ) );
		wp_safe_redirect( $base . '/connect?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) );
		exit;
	}

	/**
	 * Step 2 of "Connect with Blokbay": the administrator comes back from blokbay.com with ?code=...&state=... The state
	 * saved in step 1 is the proof that this browser started the connection (it plays the role of a nonce: the request
	 * arrives from another site, so a WordPress nonce cannot travel with it). The code is exchanged from the server.
	 */
	public static function finish() {
		self::require_capability();
		$key   = self::STATE_TRANSIENT . get_current_user_id();
		$saved = get_transient( $key );
		delete_transient( $key );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the random state checked below with hash_equals() is the nonce of this request.
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! is_array( $saved ) || empty( $saved['state'] ) || empty( $saved['verifier'] ) || '' === $state || ! hash_equals( (string) $saved['state'], $state ) ) {
			self::back( 'state' );
		}
		if ( '' !== $error ) {
			self::back( 'cancelled' );
		}
		if ( ! preg_match( '/^[0-9a-f]{64}$/', $code ) ) {
			self::back( 'failed' );
		}
		$base = isset( $saved['base'] ) && self::base_url() === $saved['base'] ? $saved['base'] : self::base_url();
		$res  = self::post(
			$base . '/api/v1/connect/token',
			array(
				'code'          => $code,
				'code_verifier' => (string) $saved['verifier'],
			)
		);
		if ( ! self::save_keys( $res, 'connect' ) ) {
			self::back( 'failed' );
		}
		self::refresh();
		self::back( 'connected' );
	}

	/**
	 * "Just a wallet": sends the site address, the email and the wallet address, and saves the keys of the new account.
	 */
	public static function express() {
		self::require_capability();
		check_admin_referer( self::NONCE );
		$wallet = isset( $_POST['blokbay_wallet'] ) ? sanitize_text_field( wp_unslash( $_POST['blokbay_wallet'] ) ) : '';
		$email  = isset( $_POST['blokbay_email'] ) ? sanitize_email( wp_unslash( $_POST['blokbay_email'] ) ) : '';
		if ( ! preg_match( '/^0x[0-9a-fA-F]{40}$/', $wallet ) ) {
			self::back( 'wallet' );
		}
		if ( ! is_email( $email ) ) {
			self::back( 'email' );
		}
		$res = self::post(
			self::base_url() . '/api/v1/connect/express',
			array(
				'site'     => untrailingslashit( home_url() ),
				'email'    => $email,
				'wallet'   => $wallet,
				'platform' => self::PLATFORM,
				'webhook'  => self::webhook_url(),
				'lang'     => substr( (string) get_user_locale(), 0, 2 ),
			)
		);
		if ( self::save_keys( $res, 'express' ) ) {
			self::refresh();
			self::back( 'activated' );
		}
		$error = isset( $res['error'] ) && is_string( $res['error'] ) ? sanitize_key( $res['error'] ) : '';
		self::back( in_array( $error, array( 'account_exists', 'rate_limited', 'wallet', 'email', 'site' ), true ) ? $error : 'failed' );
	}

	/**
	 * "Check connection": asks Blokbay, with the saved secret key, for the status of the account, then goes back to the settings.
	 */
	public static function check() {
		self::require_capability();
		check_admin_referer( self::NONCE );
		self::refresh();
		self::back( 'checked' );
	}

	/**
	 * Reads from Blokbay the one-click status and, when a secret key is saved, the account (GET /api/v1/account), and caches
	 * both for the settings page. Called only after an action of the administrator.
	 */
	private static function refresh() {
		self::fetch_status();
		$settings = self::settings();
		$secret   = isset( $settings['secret_key'] ) ? (string) $settings['secret_key'] : '';
		if ( '' === $secret ) {
			delete_transient( self::ACCOUNT_TRANSIENT );
			return;
		}
		$api = new Blokbay_Donations_API( $secret, self::base_url() );
		$acc = $api->get_account();
		set_transient(
			self::ACCOUNT_TRANSIENT,
			array(
				'key' => hash( 'sha256', $secret ),
				'acc' => is_array( $acc ) ? $acc : array(),
			),
			DAY_IN_SECONDS
		);
	}

	/**
	 * Account data of the last "Check connection" for the secret key saved now, or null when it was never checked (or the key
	 * changed since).
	 *
	 * @return array|null
	 */
	private static function cached_account() {
		$cache    = get_transient( self::ACCOUNT_TRANSIENT );
		$settings = self::settings();
		$secret   = isset( $settings['secret_key'] ) ? (string) $settings['secret_key'] : '';
		if ( '' === $secret || ! is_array( $cache ) || ! isset( $cache['key'], $cache['acc'] ) || ! is_array( $cache['acc'] ) || ! hash_equals( (string) $cache['key'], hash( 'sha256', $secret ) ) ) {
			return null;
		}
		return $cache['acc'];
	}

	/**
	 * POST with a JSON body, from the server. The answer is decoded and never logged.
	 *
	 * @param string $url  Address.
	 * @param array  $body Body.
	 * @return array
	 */
	private static function post( $url, array $body ) {
		$res = wp_remote_post(
			$url,
			array(
				'timeout'             => 20,
				'redirection'         => 0,
				'limit_response_size' => 16384,
				'headers'             => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'                => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return array( 'error' => 'unreachable' );
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		return is_array( $json ) ? $json : array( 'error' => 'bad_response' );
	}

	/**
	 * Validates the keys received from Blokbay and saves them in the settings of this plugin.
	 *
	 * @param array  $res Answer of the API.
	 * @param string $via "connect" or "express".
	 * @return bool
	 */
	private static function save_keys( array $res, $via ) {
		$sk = isset( $res['secret_key'] ) && is_string( $res['secret_key'] ) ? $res['secret_key'] : '';
		$pk = isset( $res['public_key'] ) && is_string( $res['public_key'] ) ? $res['public_key'] : '';
		$wh = isset( $res['webhook_secret'] ) && is_string( $res['webhook_secret'] ) ? $res['webhook_secret'] : '';
		if ( ! preg_match( '/^sk_live_[0-9a-f]{48}$/', $sk ) || ! preg_match( '/^pk_live_[0-9a-f]{8,64}$/', $pk ) || ! preg_match( '/^whsec_[0-9a-f]{16,128}$/', $wh ) ) {
			return false;
		}
		if ( ! isset( self::$config['save'] ) || ! is_callable( self::$config['save'] ) ) {
			return false;
		}
		call_user_func(
			self::$config['save'],
			array(
				'secret_key'     => $sk,
				'public_key'     => $pk,
				'webhook_secret' => $wh,
			)
		);
		$email = isset( $res['account']['email'] ) && is_string( $res['account']['email'] ) ? sanitize_email( $res['account']['email'] ) : '';
		update_option(
			self::CONNECTED_OPTION,
			array(
				'email' => $email,
				'via'   => 'express' === $via ? 'express' : 'connect',
				'time'  => time(),
			),
			false
		);
		delete_option( self::WEBHOOK_OK_OPTION );
		delete_transient( self::ACCOUNT_TRANSIENT );
		return true;
	}

	/**
	 * Remembers that a signed event arrived (called by the webhook handler of the plugin).
	 */
	public static function webhook_seen() {
		update_option( self::WEBHOOK_OK_OPTION, time(), false );
	}

	/**
	 * Coins the Blokbay account can receive, as saved by the status panel (empty until an administrator opens the settings).
	 *
	 * @return array
	 */
	public static function coins() {
		$coins = get_option( self::COINS_OPTION );
		return is_array( $coins ) ? array_values( array_intersect( array( 'USDT', 'USDC', 'ETH', 'BTC', 'SOL' ), array_map( 'strval', $coins ) ) ) : array();
	}

	/**
	 * Replaces the default list of coins of a text ("USDT, USDC, ETH, BTC or SOL", also translated or with a comma) with the coins the account
	 * can really receive: Bitcoin only with a Bitcoin address, SOL only with a Solana address. Texts written by the site
	 * owner without that list are returned unchanged.
	 *
	 * @param string $text Text shown to customers.
	 * @return string
	 */
	public static function only_my_coins( $text ) {
		$coins = self::coins();
		if ( ! $coins || 5 === count( $coins ) ) {
			return (string) $text;
		}
		return (string) preg_replace( '/USDT, USDC, ETH, BTC(?:, | \S{1,8} )SOL/u', implode( ', ', $coins ), (string) $text, 1 );
	}

	/**
	 * Address on the Blokbay site of the settings (dashboard pages, guides).
	 *
	 * @param string $path Path that starts with a slash.
	 * @return string
	 */
	private static function blokbay_url( $path ) {
		return self::base_url() . $path;
	}

	/**
	 * One row of the status panel: green when fine, red with what to do and a link.
	 *
	 * @param string $id    Row id.
	 * @param bool   $ok    True for a green row.
	 * @param string $text  Text.
	 * @param string $label Optional link label.
	 * @param string $url   Optional link address.
	 * @return string
	 */
	private static function row( $id, $ok, $text, $label = '', $url = '' ) {
		$html  = '<li id="blokbay-status-' . esc_attr( $id ) . '" data-ok="' . ( $ok ? '1' : '0' ) . '" style="display:flex;gap:10px;align-items:flex-start;margin:0;padding:8px 0;border-top:1px solid #f0f0f1">';
		$html .= '<span aria-hidden="true" style="flex:none;width:12px;height:12px;border-radius:50%;margin-top:4px;background:' . ( $ok ? '#00a32a' : '#d63638' ) . '"></span>';
		$html .= '<span><span class="screen-reader-text">' . ( $ok ? esc_html__( 'OK:', 'blokbay-crypto-donations' ) : esc_html__( 'To do:', 'blokbay-crypto-donations' ) ) . ' </span>' . esc_html( $text );
		if ( $label && $url ) {
			$html .= ' <a href="' . esc_url( $url ) . '"' . ( 0 === strpos( $url, admin_url() ) ? '' : ' target="_blank" rel="noopener noreferrer"' ) . '>' . esc_html( $label ) . '</a>';
		}
		return $html . '</span></li>';
	}

	/**
	 * Status panel of the settings page: connection, wallet, payment notifications, last payment. The data come from the last
	 * "Check connection" (GET /api/v1/account, yes/no flags and dates, read with the secret key from the server; cached) and from
	 * the last signed event this site received. Opening the page makes no remote call: before the first check the panel only
	 * shows the "Check connection" button. The coins the account can receive are saved for the default checkout description.
	 *
	 * @param Blokbay_Donations_API|null $api Not used any more (kept for the callers): the panel reads the cache.
	 * @return string HTML.
	 */
	public static function status_panel( $api = null ) {
		unset( $api );
		$acc = self::cached_account();
		if ( null === $acc ) {
			return self::panel( '', false );
		}
		$code   = isset( $acc['_code'] ) ? (int) $acc['_code'] : 0;
		$status = get_transient( self::STATUS_TRANSIENT );
		$again  = is_array( $status ) && ! empty( $status['connect'] ) ? self::start_url() : self::blokbay_url( '/dashboard/gateway#keys' );
		$date   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$rows   = '';
		if ( 200 !== $code || empty( $acc['public_key'] ) ) {
			if ( 401 === $code ) {
				$rows .= self::row( 'keys', false, __( 'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.', 'blokbay-crypto-donations' ), __( 'Connect again', 'blokbay-crypto-donations' ), $again );
			} else {
				$rows .= self::row( 'keys', false, __( 'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.', 'blokbay-crypto-donations' ) );
			}
			return self::panel( $rows, false );
		}
		$rows .= self::row( 'keys', true, __( 'Connected: the API keys are valid.', 'blokbay-crypto-donations' ) );
		// Wallet and coins.
		$coins = array();
		foreach ( isset( $acc['coins'] ) && is_array( $acc['coins'] ) ? $acc['coins'] : array() as $coin ) {
			if ( is_string( $coin ) && preg_match( '/^[A-Z]{2,6}$/', $coin ) ) {
				$coins[] = $coin;
			}
		}
		update_option( self::COINS_OPTION, $coins, false );
		if ( ! empty( $acc['can_receive'] ) && $coins ) {
			/* translators: %s: list of coins, for example "USDT, USDC, ETH". */
			$rows .= self::row( 'wallet', true, sprintf( __( 'Wallet set: your customers can pay with %s.', 'blokbay-crypto-donations' ), implode( ', ', $coins ) ) );
		} else {
			$rows .= self::row( 'wallet', false, __( 'No wallet address yet: customers cannot pay until you add the address where you want to be paid.', 'blokbay-crypto-donations' ), __( 'Add your wallet', 'blokbay-crypto-donations' ), self::blokbay_url( '/dashboard/settings' ) );
		}
		// Payment notifications (webhook).
		$seen    = (int) get_option( self::WEBHOOK_OK_OPTION, 0 );
		$here    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$port    = wp_parse_url( home_url(), PHP_URL_PORT );
		$here    = $port ? $here . ':' . $port : $here;
		$wh_host = isset( $acc['webhook']['host'] ) && is_string( $acc['webhook']['host'] ) ? $acc['webhook']['host'] : '';
		if ( empty( $acc['webhook']['set'] ) ) {
			$rows .= self::row( 'webhook', false, __( 'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.', 'blokbay-crypto-donations' ), __( 'Connect again', 'blokbay-crypto-donations' ), $again );
		} elseif ( $wh_host && strtolower( $wh_host ) !== strtolower( $here ) ) {
			/* translators: %s: host name of another site. */
			$rows .= self::row( 'webhook', false, sprintf( __( 'Payment notifications go to another site (%s), not to this site.', 'blokbay-crypto-donations' ), $wh_host ), __( 'Connect again', 'blokbay-crypto-donations' ), $again );
		} elseif ( $seen ) {
			/* translators: %s: date and time. */
			$rows .= self::row( 'webhook', true, sprintf( __( 'Payment notifications work: last event received on %s.', 'blokbay-crypto-donations' ), wp_date( $date, $seen ) ) );
		} else {
			$rows .= self::row( 'webhook', false, __( 'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.', 'blokbay-crypto-donations' ), __( 'Send a test event', 'blokbay-crypto-donations' ), self::blokbay_url( '/dashboard/gateway#webhook' ) );
		}
		// Last payment.
		$paid = isset( $acc['last_paid_payment'] ) && is_array( $acc['last_paid_payment'] ) ? Blokbay_Donations_API::clean_payment( $acc['last_paid_payment'] ) : array();
		$when = isset( $acc['last_paid_payment']['paid_at'] ) && is_string( $acc['last_paid_payment']['paid_at'] ) ? strtotime( $acc['last_paid_payment']['paid_at'] ) : 0;
		$has  = ! empty( $paid['amount'] ) && ! empty( $paid['currency'] ) && $when;
		if ( $has ) {
			/* translators: 1: amount, 2: currency, 3: date and time. */
			$rows .= self::row( 'payment', true, sprintf( __( 'Last payment received: %1$s %2$s on %3$s.', 'blokbay-crypto-donations' ), $paid['amount'], $paid['currency'], wp_date( $date, $when ) ) );
		} else {
			$rows .= self::row( 'payment', false, __( 'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.', 'blokbay-crypto-donations' ) );
		}
		return self::panel( $rows, true );
	}

	/**
	 * Wraps the rows of the status panel, with the "Check connection" button and the test payment button.
	 *
	 * @param string $rows   Rows (empty before the first check).
	 * @param bool   $button True to show the test payment button.
	 * @return string
	 */
	private static function panel( $rows, $button ) {
		$html  = '<div id="blokbay-status" style="background:#fff;border:1px solid #c3c4c7;padding:14px 20px;max-width:760px;margin:0 0 14px"><h3 style="margin:0 0 8px">' . esc_html__( 'Status', 'blokbay-crypto-donations' ) . '</h3>';
		$html .= $rows ? '<ul style="margin:0">' . $rows . '</ul>' : '';
		$html .= '<p class="description" style="margin:8px 0 0">' . esc_html__( 'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.', 'blokbay-crypto-donations' ) . '</p>';
		$html .= '<p style="margin:12px 0 0"><a class="button" id="blokbay-check-button" href="' . esc_url( self::check_url() ) . '">' . esc_html__( 'Check connection', 'blokbay-crypto-donations' ) . '</a>';
		if ( $button ) {
			$html .= ' <a class="button" id="blokbay-test-payment" href="' . esc_url( self::blokbay_url( '/dashboard/gateway#first-pay' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Make a 1 USD test payment', 'blokbay-crypto-donations' ) . '</a>';
		}
		return $html . '</p></div>';
	}

	/**
	 * Message for a result code, with its notice class.
	 *
	 * @param string $result Result code.
	 * @return array{0: string, 1: string}|null
	 */
	public static function message( $result ) {
		$messages = array(
			'connected'      => array( 'success', __( 'Your site is connected to Blokbay: the keys and the payment notifications are set up.', 'blokbay-crypto-donations' ) ),
			'activated'      => array( 'success', __( 'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.', 'blokbay-crypto-donations' ) ),
			'cancelled'      => array( 'warning', __( 'The connection was cancelled. Nothing was changed.', 'blokbay-crypto-donations' ) ),
			'state'          => array( 'error', __( 'The connection could not be verified (it expired or was started in another browser). Click the button again.', 'blokbay-crypto-donations' ) ),
			'failed'         => array( 'error', __( 'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.', 'blokbay-crypto-donations' ) ),
			'account_exists' => array( 'warning', __( 'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.', 'blokbay-crypto-donations' ) ),
			'rate_limited'   => array( 'warning', __( 'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.', 'blokbay-crypto-donations' ) ),
			'wallet'         => array( 'error', __( 'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).', 'blokbay-crypto-donations' ) ),
			'email'          => array( 'error', __( 'Enter a valid email address.', 'blokbay-crypto-donations' ) ),
			'site'           => array( 'error', __( 'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.', 'blokbay-crypto-donations' ) ),
		);
		return isset( $messages[ $result ] ) ? $messages[ $result ] : null;
	}

	/**
	 * The connection box of the settings page.
	 *
	 * @param bool  $connected True when a secret key is saved.
	 * @param array $status    Answer of status().
	 * @return string HTML.
	 */
	public static function box( $connected, array $status ) {
		$logo = isset( self::$config['logo'] ) ? (string) self::$config['logo'] : '';
		$html = '<div id="blokbay-connect-box" style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #b8935a;padding:16px 20px;max-width:760px">';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only result code of the redirect, compared with a fixed list.
		$result = isset( $_GET['blokbay_connect'] ) ? sanitize_key( wp_unslash( $_GET['blokbay_connect'] ) ) : '';
		$notice = $result ? self::message( $result ) : null;
		if ( $notice ) {
			$html .= '<div class="notice notice-' . esc_attr( $notice[0] ) . ' inline" id="blokbay-connect-result" data-result="' . esc_attr( $result ) . '" style="margin:0 0 14px"><p>' . esc_html( $notice[1] ) . '</p></div>';
		}
		$button = '<a class="button button-primary button-hero" id="blokbay-connect-button" href="' . esc_url( self::start_url() ) . '" style="display:inline-flex;align-items:center;gap:10px">'
			. ( $logo ? '<img src="' . esc_url( $logo ) . '" alt="" width="24" height="24" style="border-radius:4px">' : '' ) . esc_html__( 'Connect with Blokbay', 'blokbay-crypto-donations' ) . '</a>';
		if ( $connected ) {
			$info  = get_option( self::CONNECTED_OPTION );
			$email = is_array( $info ) && ! empty( $info['email'] ) ? (string) $info['email'] : '';
			$html .= '<h3 style="margin:0 0 6px">' . esc_html__( 'Connected to Blokbay', 'blokbay-crypto-donations' ) . '</h3>';
			if ( $email ) {
				/* translators: %s: email address of the Blokbay account. */
				$html .= '<p id="blokbay-connect-account">' . esc_html( sprintf( __( 'Blokbay account: %s', 'blokbay-crypto-donations' ), $email ) ) . '</p>';
			}
			$html .= '<p><a class="button" href="' . esc_url( self::blokbay_url( '/dashboard/gateway' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open the Blokbay dashboard', 'blokbay-crypto-donations' ) . '</a> ';
			$html .= '<a class="button" id="blokbay-reconnect-button" href="' . esc_url( self::start_url() ) . '">' . esc_html__( 'Connect again', 'blokbay-crypto-donations' ) . '</a></p>';
			return $html . '</div>';
		}
		$html .= '<h3 style="margin:0 0 6px">' . esc_html__( 'Connect with Blokbay in one click', 'blokbay-crypto-donations' ) . '</h3>';
		$html .= '<p>' . esc_html__( 'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.', 'blokbay-crypto-donations' ) . '</p>';
		$html .= '<p>' . $button . '</p>';
		if ( ! empty( $status['express'] ) ) {
			$user  = wp_get_current_user();
			$html .= '<hr style="margin:18px 0"><h3 style="margin:0 0 6px">' . esc_html__( 'Or start with just a wallet', 'blokbay-crypto-donations' ) . '</h3>';
			$html .= '<p>' . esc_html__( 'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.', 'blokbay-crypto-donations' ) . '</p>';
			$html .= '<p><label for="blokbay-express-wallet"><strong>' . esc_html__( 'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)', 'blokbay-crypto-donations' ) . '</strong></label><br>';
			$html .= '<input type="text" class="regular-text code" id="blokbay-express-wallet" name="blokbay_wallet" form="blokbay-express-form" placeholder="0x..." maxlength="42" pattern="0x[0-9a-fA-F]{40}" autocomplete="off" spellcheck="false" style="width:100%;max-width:420px"></p>';
			$html .= '<p><label for="blokbay-express-email"><strong>' . esc_html__( 'Email', 'blokbay-crypto-donations' ) . '</strong></label><br>';
			$html .= '<input type="email" class="regular-text" id="blokbay-express-email" name="blokbay_email" form="blokbay-express-form" value="' . esc_attr( $user && $user->exists() ? (string) $user->user_email : '' ) . '" autocomplete="email" style="width:100%;max-width:420px"></p>';
			$html .= '<p><button type="submit" class="button button-secondary" id="blokbay-express-button" form="blokbay-express-form">' . esc_html__( 'Activate', 'blokbay-crypto-donations' ) . '</button></p>';
			$html .= '<p class="description">' . esc_html__( 'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".', 'blokbay-crypto-donations' ) . '</p>';
			$html .= '<p class="description" id="blokbay-no-wallet"><strong>' . esc_html__( 'No wallet yet? Create one in 2 minutes.', 'blokbay-crypto-donations' ) . '</strong> ' . esc_html__( 'Do not use the deposit address of an exchange: use a wallet whose keys you hold.', 'blokbay-crypto-donations' ) . ' <a href="' . esc_url( 'https://blokbay.com/guides/which-wallet-receive-crypto-payments-seller' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Which wallet to choose', 'blokbay-crypto-donations' ) . '</a></p>';
		}
		return $html . '</div>';
	}

	/**
	 * True unless the last answer of Blokbay said that the one-click connection is off. It only reads the cached answer (no
	 * remote call), so it can be used while the settings fields are built.
	 *
	 * @return bool
	 */
	public static function cached_on() {
		$status = self::status();
		return ! empty( $status['connect'] );
	}

	/**
	 * Top of the settings page: the status panel when a secret key is saved and, unless Blokbay said that the one-click
	 * connection is off, the connection box (with the form of "Just a wallet" printed in the page footer). No remote call:
	 * Blokbay is contacted only when the administrator presses a button.
	 *
	 * @param Blokbay_Donations_API|null $api Not used any more (kept for the callers).
	 * @return string HTML, already escaped piece by piece (it contains form fields).
	 */
	public static function settings_top( $api = null ) {
		$connected = self::connected();
		$status    = self::status();
		$html      = $connected ? wp_kses_post( self::status_panel( $api ) ) : '';
		if ( empty( $status['connect'] ) ) {
			return $html;
		}
		if ( ! $connected && ! empty( $status['express'] ) ) {
			add_action( 'admin_footer', array( self::class, 'express_form' ) );
		}
		return $html . self::box( $connected, $status );
	}

	/**
	 * Keys and API address of a WooCommerce gateway that keeps them in its settings option.
	 *
	 * @param string $option Option name (woocommerce_<gateway id>_settings).
	 * @return array
	 */
	public static function wc_get( $option ) {
		$settings = get_option( $option, array() );
		$settings = is_array( $settings ) ? $settings : array();
		$out      = array();
		foreach ( array( 'secret_key', 'public_key', 'webhook_secret', 'base_url' ) as $name ) {
			$out[ $name ] = isset( $settings[ $name ] ) && is_scalar( $settings[ $name ] ) ? (string) $settings[ $name ] : '';
		}
		return $out;
	}

	/**
	 * Saves the keys of the one-click connection in the settings option of a WooCommerce gateway and enables the method.
	 *
	 * @param string $option Option name (woocommerce_<gateway id>_settings).
	 * @param array  $keys   secret_key, public_key, webhook_secret.
	 */
	public static function wc_save( $option, array $keys ) {
		$settings = get_option( $option, array() );
		$settings = is_array( $settings ) ? $settings : array();
		foreach ( array( 'secret_key', 'public_key', 'webhook_secret' ) as $name ) {
			if ( isset( $keys[ $name ] ) ) {
				$settings[ $name ] = Blokbay_Donations_API::clean_key( $keys[ $name ] );
			}
		}
		$settings['enabled'] = 'yes';
		update_option( $option, $settings );
	}

	/**
	 * Title of the section with the manual key fields, shown when the one-click connection is available.
	 *
	 * @return string
	 */
	public static function advanced_title() {
		return __( 'Advanced settings: API keys (for developers)', 'blokbay-crypto-donations' );
	}

	/**
	 * Note under the title of the manual key fields.
	 *
	 * @return string
	 */
	public static function advanced_note() {
		return __( 'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.', 'blokbay-crypto-donations' );
	}

	/**
	 * The form of "Just a wallet", printed in the page footer: the fields of the box point to it with the form attribute,
	 * because the settings page is itself a form.
	 */
	public static function express_form() {
		echo '<form id="blokbay-express-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:none">';
		echo '<input type="hidden" name="action" value="blokbay_donations_express">';
		wp_nonce_field( self::NONCE );
		echo '</form>';
	}
}
