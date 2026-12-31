<?php
/**
 * Donate button for any WordPress site (shortcode [blokbay_donate] and block "Crypto donate button"): suggested amounts, custom
 * amount and purpose. It creates a Blokbay payment, sends the donor to the Blokbay payment page and shows a thank-you message
 * when the donor comes back. Donations are listed under "Crypto donations" in the admin menu.
 *
 * @package Blokbay_Donations
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Donate button.
 */
class Blokbay_Donations_Button {
	const CPT         = 'blokbay_donation';
	const ACTION      = 'blokbay_donate';
	const PREFIX      = 'bbd-';
	const META_STATUS = '_bbd_status';
	const META_AMOUNT = '_bbd_amount';
	const META_CUR    = '_bbd_currency';
	const META_PURP   = '_bbd_purpose';
	const META_EMAIL  = '_bbd_email';
	const META_KEY    = '_bbd_key';
	const META_PAY    = '_bbd_payment_id';
	const META_TX     = '_bbd_tx';
	const META_COIN   = '_bbd_coin';
	const RATE_MAX    = 60;
	const RATE_WINDOW = 600;
	const NEW_MAX     = 5;

	/**
	 * Single instance.
	 *
	 * @var Blokbay_Donations_Button|null
	 */
	private static $instance = null;

	/**
	 * Optional API client (tests).
	 *
	 * @var Blokbay_Donations_API|null
	 */
	public $api_override = null;

	/**
	 * Whether a donate button was printed on this page.
	 *
	 * @var bool
	 */
	private static $printed = false;

	/**
	 * True once a thank-you message was printed on this page (several buttons on one page show it once).
	 *
	 * @var bool
	 */
	private $thanked = false;

	/**
	 * Returns the single instance and registers the hooks once.
	 *
	 * @return Blokbay_Donations_Button
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->hooks();
		}
		return self::$instance;
	}

	/**
	 * Hooks.
	 */
	private function hooks() {
		add_action( 'init', array( $this, 'register' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_form' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'handle_form' ) );
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( $this, 'column' ), 10, 2 );
	}

	/**
	 * Whether the page being shown has a donation form, of this plugin or of GiveWP: the optional chat button never goes over it.
	 *
	 * @param bool $is_checkout Whether the page is already known to be a checkout.
	 * @return bool
	 */
	public static function has_form( $is_checkout ) {
		if ( $is_checkout || self::$printed || is_singular( 'give_forms' ) ) {
			return true;
		}
		$post = is_singular() ? get_post() : null;
		if ( ! $post ) {
			return false;
		}
		foreach ( array( 'blokbay_donate', 'give_form', 'givewp_campaign_form' ) as $shortcode ) {
			if ( has_shortcode( $post->post_content, $shortcode ) ) {
				return true;
			}
		}
		foreach ( array( 'blokbay/donate-button', 'give/donation-form', 'givewp/donation-form', 'givewp/campaign-form', 'givewp/campaign-donate-button' ) as $block ) {
			if ( has_block( $block, $post ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Registers the donation post type (admin only), the shortcode, the block and the assets.
	 */
	public function register() {
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'          => __( 'Crypto donations', 'blokbay-crypto-donations' ),
					'singular_name' => __( 'Crypto donation', 'blokbay-crypto-donations' ),
					'menu_name'     => __( 'Crypto donations', 'blokbay-crypto-donations' ),
					'not_found'     => __( 'No crypto donations yet.', 'blokbay-crypto-donations' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'show_in_rest'    => false,
				'menu_icon'       => 'dashicons-heart',
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				// Donor emails: only administrators (manage_options) see and handle the donations.
				'capabilities'    => array(
					'create_posts'       => 'do_not_allow',
					'edit_post'          => 'manage_options',
					'read_post'          => 'manage_options',
					'delete_post'        => 'manage_options',
					'edit_posts'         => 'manage_options',
					'edit_others_posts'  => 'manage_options',
					'delete_posts'       => 'manage_options',
					'publish_posts'      => 'manage_options',
					'read_private_posts' => 'manage_options',
				),
				'map_meta_cap'    => false,
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
		$url = plugins_url( '', BLOKBAY_DONATIONS_FILE );
		wp_register_style( 'blokbay-donations', $url . '/assets/css/donate.css', array(), BLOKBAY_DONATIONS_VERSION );
		wp_register_script( 'blokbay-donations-block-editor', $url . '/assets/js/block.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render' ), BLOKBAY_DONATIONS_VERSION, true );
		wp_add_inline_script( 'blokbay-donations-block-editor', 'window.blokbayDonationsBlock = ' . wp_json_encode( $this->editor_data() ) . ';', 'before' );
		add_shortcode( 'blokbay_donate', array( $this, 'shortcode' ) );
		register_block_type(
			BLOKBAY_DONATIONS_DIR . '/blocks/donate',
			array( 'render_callback' => array( $this, 'render_block' ) )
		);
	}

	/**
	 * Translated labels and defaults for the block editor script (no JavaScript translation files are needed).
	 *
	 * @return array
	 */
	private function editor_data() {
		return array(
			'currencies' => array_keys( Blokbay_Donations_API::CURRENCIES ),
			'defaults'   => array(
				'currency' => Blokbay_Donations_Settings::get( 'currency' ),
				'amounts'  => Blokbay_Donations_Settings::get( 'amounts' ),
			),
			'ready'      => Blokbay_Donations_Settings::ready(),
			'l10n'       => array(
				'settings'   => __( 'Donation settings', 'blokbay-crypto-donations' ),
				'title'      => __( 'Title', 'blokbay-crypto-donations' ),
				'amounts'    => __( 'Suggested amounts (comma separated)', 'blokbay-crypto-donations' ),
				'currency'   => __( 'Currency', 'blokbay-crypto-donations' ),
				'custom'     => __( 'Let donors type their own amount', 'blokbay-crypto-donations' ),
				'purpose'    => __( 'Purpose of the donation', 'blokbay-crypto-donations' ),
				'purposeHelp' => __( 'One purpose is shown as text. Several purposes, separated by commas, become a list the donor chooses from.', 'blokbay-crypto-donations' ),
				'button'     => __( 'Button text', 'blokbay-crypto-donations' ),
				'useDefault' => __( 'Leave empty to use the value from Settings > Crypto donations.', 'blokbay-crypto-donations' ),
				'notReady'   => __( 'Add your Blokbay keys in Settings > Crypto donations to receive donations.', 'blokbay-crypto-donations' ),
			),
		);
	}

	/**
	 * Configuration of one button: block attributes or shortcode attributes, completed with the settings.
	 *
	 * @param array $atts Attributes.
	 * @return array
	 */
	public static function config( $atts ) {
		$atts     = is_array( $atts ) ? $atts : array();
		$pick     = static function ( $key ) use ( $atts ) {
			return isset( $atts[ $key ] ) && is_scalar( $atts[ $key ] ) ? trim( (string) $atts[ $key ] ) : '';
		};
		$currency = strtoupper( sanitize_text_field( $pick( 'currency' ) ) );
		$currency = Blokbay_Donations_API::supported( $currency ) ? $currency : Blokbay_Donations_Settings::get( 'currency' );
		$amounts  = '' !== $pick( 'amounts' ) ? $pick( 'amounts' ) : Blokbay_Donations_Settings::get( 'amounts' );
		$amounts  = Blokbay_Donations_Settings::clean_amounts( $amounts, $currency );
		$custom   = $pick( 'allow_custom' );
		if ( '' === $custom && isset( $atts['allowCustom'] ) ) {
			$custom = $atts['allowCustom'] ? 'yes' : 'no';
		}
		$custom   = '' === $custom ? '1' === Blokbay_Donations_Settings::get( 'allow_custom' ) : in_array( strtolower( $custom ), array( '1', 'yes', 'true', 'on' ), true );
		$purposes = array();
		foreach ( explode( ',', $pick( 'purpose' ) ) as $p ) {
			$p = substr( sanitize_text_field( $p ), 0, 80 );
			if ( '' !== $p ) {
				$purposes[] = $p;
			}
		}
		$button = '' !== $pick( 'button' ) ? $pick( 'button' ) : $pick( 'buttonText' );
		return array(
			'currency' => $currency,
			'amounts'  => $amounts,
			'custom'   => $custom || ! $amounts,
			'purposes' => array_slice( array_values( array_unique( $purposes ) ), 0, 12 ),
			'title'    => substr( sanitize_text_field( $pick( 'title' ) ), 0, 120 ),
			'button'   => substr( sanitize_text_field( $button ), 0, 60 ),
		);
	}

	/**
	 * Signs the configuration of a button, so that the donor cannot change currency, amounts or purposes in the form.
	 *
	 * @param array $cfg Configuration (config()).
	 * @return string
	 */
	public static function pack_config( array $cfg ) {
		$data = base64_encode( (string) wp_json_encode( array( $cfg['currency'], $cfg['amounts'], $cfg['custom'] ? 1 : 0, $cfg['purposes'] ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- transport of the signed button settings, not obfuscation.
		return $data . '.' . hash_hmac( 'sha256', $data, wp_salt( 'nonce' ) . self::ACTION );
	}

	/**
	 * Reads a signed configuration; null when the signature does not match.
	 *
	 * @param string $packed Value of the form.
	 * @return array|null
	 */
	public static function unpack_config( $packed ) {
		$parts = explode( '.', (string) $packed );
		if ( 2 !== count( $parts ) || ! hash_equals( hash_hmac( 'sha256', $parts[0], wp_salt( 'nonce' ) . self::ACTION ), $parts[1] ) ) {
			return null;
		}
		$raw = json_decode( (string) base64_decode( $parts[0], true ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- signed button settings, checked above.
		if ( ! is_array( $raw ) || 4 !== count( $raw ) || ! Blokbay_Donations_API::supported( (string) $raw[0] ) ) {
			return null;
		}
		return array(
			'currency' => (string) $raw[0],
			'amounts'  => array_map( 'strval', (array) $raw[1] ),
			'custom'   => (bool) $raw[2],
			'purposes' => array_map( 'strval', (array) $raw[3] ),
		);
	}

	/**
	 * Amount chosen by the donor, checked against the button configuration and the minimum and maximum; null when not accepted.
	 *
	 * @param array  $cfg    Configuration (unpack_config()).
	 * @param string $choice Selected suggested amount.
	 * @param string $custom Typed amount.
	 * @return string|null Amount with the decimals of the currency.
	 */
	public static function chosen_amount( array $cfg, $choice, $custom ) {
		$cur    = $cfg['currency'];
		$custom = trim( str_replace( array( ' ', ',' ), array( '', '.' ), (string) $custom ) );
		if ( '' !== $custom && $cfg['custom'] ) {
			$dec = Blokbay_Donations_API::CURRENCIES[ $cur ];
			if ( ! preg_match( $dec ? '/^\d{1,9}(\.\d{1,2})?$/' : '/^\d{1,9}$/', $custom ) ) {
				return null;
			}
			$value = Blokbay_Donations_API::amount( $custom, $cur );
			$min   = (float) Blokbay_Donations_Settings::get( 'min_amount' );
			$max   = (float) Blokbay_Donations_Settings::get( 'max_amount' );
			if ( (float) $value < max( $min, 1 ) || ( $max > 0 && (float) $value > $max ) ) {
				return null;
			}
			return $value;
		}
		$choice = (string) $choice;
		return in_array( $choice, $cfg['amounts'], true ) ? $choice : null;
	}

	/**
	 * Amount with the currency symbol, for display.
	 *
	 * @param string $amount   Amount.
	 * @param string $currency ISO 4217 code.
	 * @return string
	 */
	public static function money( $amount, $currency ) {
		$symbols = array(
			'USD' => '$',
			'EUR' => '€',
			'GBP' => '£',
			'JPY' => '¥',
		);
		$dec     = isset( Blokbay_Donations_API::CURRENCIES[ $currency ] ) ? Blokbay_Donations_API::CURRENCIES[ $currency ] : 2;
		$num     = (float) $amount;
		$text    = number_format_i18n( $num, ( floor( $num ) === $num ) ? 0 : $dec );
		return isset( $symbols[ $currency ] ) ? $symbols[ $currency ] . $text : $currency . ' ' . $text;
	}

	/**
	 * Shortcode [blokbay_donate amounts="10,25,50" currency="USD" allow_custom="yes" purpose="Clean water, School meals" title="" button=""].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		return $this->render( is_array( $atts ) ? $atts : array() );
	}

	/**
	 * Render callback of the block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_block( $attributes ) {
		return $this->render( is_array( $attributes ) ? $attributes : array() );
	}

	/**
	 * HTML of the button: thank-you message after the payment, otherwise the form.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public function render( array $atts ) {
		wp_enqueue_style( 'blokbay-donations' );
		self::$printed = true;
		$cfg           = self::config( $atts );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- return from the payment page: only shows a message, the donation is identified by its id and secret key.
		if ( ! $this->thanked && isset( $_GET['bbd_thanks'], $_GET['bbd_key'] ) ) {
			$thanks = $this->thank_you( absint( wp_unslash( $_GET['bbd_thanks'] ) ), sanitize_text_field( wp_unslash( $_GET['bbd_key'] ) ) );
			if ( '' !== $thanks ) {
				$this->thanked = true;
				return $thanks;
			}
		}
		$notice = '';
		if ( isset( $_GET['bbd_error'] ) ) {
			$notice = self::error_text( sanitize_key( wp_unslash( $_GET['bbd_error'] ) ), $cfg['currency'] );
		} elseif ( isset( $_GET['bbd_cancelled'] ) ) {
			$notice = __( 'The donation was not completed. You can try again whenever you like.', 'blokbay-crypto-donations' );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! Blokbay_Donations_Settings::ready() ) {
			return current_user_can( 'manage_options' )
				? '<p class="bbd-notice">' . esc_html__( 'Add your Blokbay keys in Settings > Crypto donations to receive donations.', 'blokbay-crypto-donations' ) . '</p>'
				: '';
		}
		$uid    = wp_unique_id( 'bbd-' );
		$button = '' !== $cfg['button'] ? $cfg['button'] : __( 'Donate in crypto', 'blokbay-crypto-donations' );
		$return = get_permalink() ? get_permalink() : home_url( add_query_arg( array() ) );
		ob_start();
		?>
		<form class="bbd-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php if ( '' !== $cfg['title'] ) : ?>
				<p class="bbd-title"><?php echo esc_html( $cfg['title'] ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== $notice ) : ?>
				<p class="bbd-notice" role="alert"><?php echo esc_html( $notice ); ?></p>
			<?php endif; ?>
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
			<input type="hidden" name="bbd_cfg" value="<?php echo esc_attr( self::pack_config( $cfg ) ); ?>">
			<input type="hidden" name="bbd_return" value="<?php echo esc_url( $return ); ?>">
			<?php wp_nonce_field( self::ACTION, 'bbd_nonce' ); ?>
			<?php if ( $cfg['amounts'] ) : ?>
				<fieldset class="bbd-amounts">
					<legend><?php esc_html_e( 'Amount', 'blokbay-crypto-donations' ); ?></legend>
					<?php foreach ( $cfg['amounts'] as $i => $amount ) : ?>
						<label class="bbd-amount"><input type="radio" name="bbd_amount" value="<?php echo esc_attr( $amount ); ?>" <?php checked( 0 === $i && ! $cfg['custom'] ); ?>><span><?php echo esc_html( self::money( $amount, $cfg['currency'] ) ); ?></span></label>
					<?php endforeach; ?>
				</fieldset>
			<?php endif; ?>
			<?php if ( $cfg['custom'] ) : ?>
				<p class="bbd-custom">
					<label for="<?php echo esc_attr( $uid ); ?>-custom">
						<?php
						/* translators: %s: currency code (USD, EUR...). */
						echo esc_html( sprintf( __( 'Other amount (%s)', 'blokbay-crypto-donations' ), $cfg['currency'] ) );
						?>
					</label>
					<input type="number" inputmode="decimal" min="1" step="<?php echo esc_attr( Blokbay_Donations_API::CURRENCIES[ $cfg['currency'] ] ? '0.01' : '1' ); ?>" id="<?php echo esc_attr( $uid ); ?>-custom" name="bbd_custom">
				</p>
			<?php endif; ?>
			<?php if ( count( $cfg['purposes'] ) > 1 ) : ?>
				<p class="bbd-purpose">
					<label for="<?php echo esc_attr( $uid ); ?>-purpose"><?php esc_html_e( 'Purpose', 'blokbay-crypto-donations' ); ?></label>
					<select id="<?php echo esc_attr( $uid ); ?>-purpose" name="bbd_purpose">
						<?php foreach ( $cfg['purposes'] as $purpose ) : ?>
							<option value="<?php echo esc_attr( $purpose ); ?>"><?php echo esc_html( $purpose ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
			<?php elseif ( 1 === count( $cfg['purposes'] ) ) : ?>
				<p class="bbd-purpose-fixed">
					<?php
					/* translators: %s: purpose of the donation chosen by the site owner. */
					echo esc_html( sprintf( __( 'Purpose: %s', 'blokbay-crypto-donations' ), $cfg['purposes'][0] ) );
					?>
				</p>
			<?php endif; ?>
			<?php if ( '1' === Blokbay_Donations_Settings::get( 'ask_email' ) ) : ?>
				<p class="bbd-email">
					<label for="<?php echo esc_attr( $uid ); ?>-email"><?php esc_html_e( 'Email (optional)', 'blokbay-crypto-donations' ); ?></label>
					<input type="email" id="<?php echo esc_attr( $uid ); ?>-email" name="bbd_email" autocomplete="email">
				</p>
			<?php endif; ?>
			<p class="bbd-submit"><button type="submit"><?php echo esc_html( $button ); ?></button></p>
			<p class="bbd-note"><?php echo esc_html( Blokbay_Donations_Connect::only_my_coins( __( 'Pay with USDT, USDC, ETH, BTC or SOL from your wallet or an exchange. Your donation goes straight to our wallet.', 'blokbay-crypto-donations' ) ) ); ?></p>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Message for an error code of the form.
	 *
	 * @param string $code     Error code.
	 * @param string $currency Currency of the button (minimum and maximum are shown in it).
	 * @return string
	 */
	public static function error_text( $code, $currency = '' ) {
		$currency = Blokbay_Donations_API::supported( $currency ) ? strtoupper( $currency ) : Blokbay_Donations_Settings::get( 'currency' );
		switch ( $code ) {
			case 'amount':
				$min = max( (float) Blokbay_Donations_Settings::get( 'min_amount' ), 1 );
				$max = (float) Blokbay_Donations_Settings::get( 'max_amount' );
				/* translators: 1: minimum amount, 2: maximum amount. */
				return sprintf( __( 'Please choose an amount between %1$s and %2$s.', 'blokbay-crypto-donations' ), self::money( Blokbay_Donations_API::amount( $min, $currency ), $currency ), self::money( Blokbay_Donations_API::amount( $max, $currency ), $currency ) );
			case 'min':
				return self::min_text();
			case 'expired':
				return __( 'The page had expired. Please try again.', 'blokbay-crypto-donations' );
			case 'busy':
				return __( 'Too many attempts. Please wait a few minutes and try again.', 'blokbay-crypto-donations' );
			default:
				return __( 'The crypto payment could not be created. Please try again later.', 'blokbay-crypto-donations' );
		}
	}

	/**
	 * Message shown when Blokbay refuses an amount below its minimum (the equivalent of 1 USD).
	 *
	 * @return string
	 */
	public static function min_text() {
		return __( 'The amount is too low: the minimum donation is the equivalent of 1 USD. Please choose a higher amount.', 'blokbay-crypto-donations' );
	}

	/**
	 * True when the API refused the payment because the amount is below the Blokbay minimum.
	 *
	 * @param mixed $res Raw API answer of create_payment().
	 * @return bool
	 */
	public static function api_too_low( $res ) {
		return is_array( $res ) && isset( $res['error'], $res['message'] ) && 'amount' === $res['error'] && is_string( $res['message'] )
			&& (bool) preg_match( '/at least|from 1\.00/i', $res['message'] );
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
	 * Return address of the form: a page of this site, or the home page.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public static function return_url( $value ) {
		$url = is_string( $value ) ? esc_url_raw( $value, array( 'https', 'http' ) ) : '';
		$url = remove_query_arg( array( 'bbd_thanks', 'bbd_key', 'bbd_error', 'bbd_cancelled' ), $url );
		return wp_validate_redirect( $url, home_url( '/' ) );
	}

	/**
	 * Form submission (admin-post.php): checks the nonce and the amount, records the donation, creates the Blokbay payment and sends
	 * the donor to the payment page.
	 */
	public function handle_form() {
		$return = self::return_url( isset( $_POST['bbd_return'] ) ? sanitize_text_field( wp_unslash( $_POST['bbd_return'] ) ) : '' );
		if ( ! isset( $_POST['bbd_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bbd_nonce'] ) ), self::ACTION ) ) {
			self::rate_fail( self::client_ip() );
			$this->back( $return, self::rate_ok( self::client_ip() ) ? 'expired' : 'busy' );
			return;
		}
		$result = $this->start(
			array(
				'cfg'     => isset( $_POST['bbd_cfg'] ) ? sanitize_text_field( wp_unslash( $_POST['bbd_cfg'] ) ) : '',
				'amount'  => isset( $_POST['bbd_amount'] ) ? sanitize_text_field( wp_unslash( $_POST['bbd_amount'] ) ) : '',
				'custom'  => isset( $_POST['bbd_custom'] ) ? sanitize_text_field( wp_unslash( $_POST['bbd_custom'] ) ) : '',
				'purpose' => isset( $_POST['bbd_purpose'] ) ? sanitize_text_field( wp_unslash( $_POST['bbd_purpose'] ) ) : '',
				'email'   => isset( $_POST['bbd_email'] ) ? sanitize_email( wp_unslash( $_POST['bbd_email'] ) ) : '',
				'return'  => $return,
			),
			self::client_ip()
		);
		if ( isset( $result['error'] ) ) {
			$this->back( $return, $result['error'] );
			return;
		}
		$host = wp_parse_url( $result['url'], PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) use ( $host ) {
				$hosts[] = $host;
				return $hosts;
			}
		);
		wp_safe_redirect( $result['url'], 303 );
		exit;
	}

	/**
	 * Sends the donor back to the page of the button with an error code.
	 *
	 * @param string $return Page address.
	 * @param string $code   Error code.
	 */
	private function back( $return, $code ) {
		wp_safe_redirect( add_query_arg( 'bbd_error', rawurlencode( $code ), $return ), 303 );
		exit;
	}

	/**
	 * Published Cloudflare ranges: only from these addresses the CF-Connecting-IP header is trusted.
	 */
	const CF_RANGES = array( '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32' );

	/**
	 * True when an address is inside a CIDR range (IPv4 or IPv6).
	 *
	 * @param string $ip   Address.
	 * @param string $cidr Range.
	 * @return bool
	 */
	public static function in_range( $ip, $cidr ) {
		list( $net, $bits ) = explode( '/', $cidr );
		$a                  = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$b                  = @inet_pton( $net ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $a || false === $b || strlen( $a ) !== strlen( $b ) ) {
			return false;
		}
		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		if ( substr( $a, 0, $bytes ) !== substr( $b, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		return 0 === $rest || 0 === ( ( ord( $a[ $bytes ] ) ^ ord( $b[ $bytes ] ) ) & ( 0xFF << ( 8 - $rest ) ) & 0xFF );
	}

	/**
	 * Address of the visitor for the light limits. Behind Cloudflare (REMOTE_ADDR in its ranges) the CF-Connecting-IP header; behind a
	 * local proxy (REMOTE_ADDR private or reserved) the last public address of X-Forwarded-For. Otherwise REMOTE_ADDR: headers sent
	 * straight by the visitor are never trusted.
	 *
	 * @param array $server Server variables.
	 * @return string
	 */
	public static function ip_from( array $server ) {
		$get    = static function ( $key ) use ( $server ) {
			return isset( $server[ $key ] ) && is_string( $server[ $key ] ) ? trim( $server[ $key ] ) : '';
		};
		$public = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
		$remote = $get( 'REMOTE_ADDR' );
		if ( false === filter_var( $remote, FILTER_VALIDATE_IP ) ) {
			return $remote;
		}
		foreach ( self::CF_RANGES as $range ) {
			if ( self::in_range( $remote, $range ) ) {
				$cf = $get( 'HTTP_CF_CONNECTING_IP' );
				return false !== filter_var( $cf, FILTER_VALIDATE_IP ) ? $cf : $remote;
			}
		}
		if ( false === filter_var( $remote, FILTER_VALIDATE_IP, $public ) ) {
			foreach ( array_reverse( array_map( 'trim', explode( ',', $get( 'HTTP_X_FORWARDED_FOR' ) ) ) ) as $ip ) {
				if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, $public ) ) {
					return $ip;
				}
			}
			$real = $get( 'HTTP_X_REAL_IP' );
			if ( false !== filter_var( $real, FILTER_VALIDATE_IP, $public ) ) {
				return $real;
			}
		}
		return $remote;
	}

	/**
	 * Address of the visitor, used only (hashed) for the light limits.
	 *
	 * @return string
	 */
	private static function client_ip() {
		return self::ip_from( wp_unslash( $_SERVER ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is validated as an IP address.
	}

	/**
	 * Most failed attempts (expired nonce, tampered settings, refused amount) allowed from one address every RATE_WINDOW seconds.
	 * Valid donations have their own light limit (take_new).
	 *
	 * @return int
	 */
	public static function rate_limit() {
		/**
		 * Filters the number of failed donate form attempts allowed from one address every 10 minutes (default 60).
		 *
		 * @param int $limit Failed attempts.
		 */
		return max( 1, (int) apply_filters( 'blokbay_donations_rate_limit', self::RATE_MAX ) );
	}

	/**
	 * Cache key of the failed attempts of an address (hashed, the address itself is not stored).
	 *
	 * @param string $ip Visitor address.
	 * @return string
	 */
	private static function rate_key( $ip ) {
		return 'bbd_rate_' . md5( wp_salt( 'nonce' ) . $ip );
	}

	/**
	 * Light limit: true while the address has fewer failed attempts than rate_limit() in the current window.
	 *
	 * @param string $ip Visitor address.
	 * @return bool True when the attempt is allowed.
	 */
	public static function rate_ok( $ip ) {
		return (int) get_transient( self::rate_key( $ip ) ) < self::rate_limit();
	}

	/**
	 * Counts one failed attempt of an address.
	 *
	 * @param string $ip Visitor address.
	 */
	public static function rate_fail( $ip ) {
		$key = self::rate_key( $ip );
		set_transient( $key, (int) get_transient( $key ) + 1, self::RATE_WINDOW );
	}

	/**
	 * Light limit on donations started from one address every RATE_WINDOW seconds (default 5).
	 *
	 * @param string $ip Visitor address.
	 * @return bool True when one more donation can be started (and it is counted).
	 */
	private static function take_new( $ip ) {
		$key = self::rate_key( $ip ) . '_new';
		$n   = (int) get_transient( $key );
		if ( $n >= max( 1, (int) apply_filters( 'blokbay_donations_new_limit', self::NEW_MAX ) ) ) {
			return false;
		}
		set_transient( $key, $n + 1, self::RATE_WINDOW );
		return true;
	}

	/**
	 * Moves to the trash (recoverable) the donations still waiting after 24 hours; at most once an hour. A payment that arrives
	 * later still finds its donation and restores it.
	 */
	public static function cleanup() {
		if ( get_transient( 'bbd_cleanup' ) || ! function_exists( 'get_posts' ) ) {
			return;
		}
		set_transient( 'bbd_cleanup', 1, 3600 );
		$old = get_posts(
			array(
				'post_type'   => self::CPT,
				'post_status' => 'publish',
				'fields'      => 'ids',
				'numberposts' => 100,
				'date_query'  => array( array( 'before' => '24 hours ago' ) ),
				'meta_key'    => self::META_STATUS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'  => 'pending', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		foreach ( $old as $old_id ) {
			wp_trash_post( $old_id );
		}
	}

	/**
	 * Brings back from the trash a donation that the cleanup had moved there, when a late payment arrives for it.
	 *
	 * @param int $id Donation id.
	 */
	private static function restore( $id ) {
		if ( function_exists( 'get_post_status' ) && 'trash' === get_post_status( $id ) ) {
			wp_untrash_post( $id );
			wp_publish_post( $id );
		}
	}

	/**
	 * Records the donation and creates the Blokbay payment.
	 *
	 * @param array  $in Cleaned form values (cfg, amount, custom, purpose, email, return).
	 * @param string $ip Visitor address.
	 * @return array array( 'url' => payment page, 'id' => donation id ) or array( 'error' => code ).
	 */
	public function start( array $in, $ip = '' ) {
		if ( ! self::rate_ok( $ip ) ) {
			return array( 'error' => 'busy' );
		}
		$cfg = self::unpack_config( $in['cfg'] );
		if ( null === $cfg ) {
			self::rate_fail( $ip );
			return array( 'error' => 'expired' );
		}
		$amount = self::chosen_amount( $cfg, $in['amount'], $in['custom'] );
		if ( null === $amount ) {
			self::rate_fail( $ip );
			return array( 'error' => 'amount' );
		}
		$purpose = '';
		if ( count( $cfg['purposes'] ) > 1 ) {
			$purpose = in_array( $in['purpose'], $cfg['purposes'], true ) ? $in['purpose'] : $cfg['purposes'][0];
		} elseif ( 1 === count( $cfg['purposes'] ) ) {
			$purpose = $cfg['purposes'][0];
		}
		if ( ! Blokbay_Donations_Settings::ready() ) {
			return array( 'error' => 'api' );
		}
		if ( ! self::take_new( $ip ) ) {
			return array( 'error' => 'busy' );
		}
		self::cleanup();
		$email = is_email( $in['email'] ) ? $in['email'] : '';
		$id    = wp_insert_post(
			array(
				'post_type'   => self::CPT,
				'post_status' => 'publish',
				/* translators: 1: amount with currency, 2: purpose (may be empty). */
				'post_title'  => trim( sprintf( __( 'Donation %1$s %2$s', 'blokbay-crypto-donations' ), self::money( $amount, $cfg['currency'] ), $purpose ) ),
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return array( 'error' => 'api' );
		}
		$key = wp_generate_password( 24, false );
		update_post_meta( $id, self::META_STATUS, 'pending' );
		update_post_meta( $id, self::META_AMOUNT, $amount );
		update_post_meta( $id, self::META_CUR, $cfg['currency'] );
		update_post_meta( $id, self::META_PURP, $purpose );
		update_post_meta( $id, self::META_EMAIL, $email );
		update_post_meta( $id, self::META_KEY, $key );
		$fields = self::payment_fields( $id, $amount, $cfg['currency'], $purpose, $email, $key, $in['return'] );
		$raw    = $this->api()->create_payment( $fields, self::PREFIX . $id . '-' . $key );
		if ( self::api_too_low( $raw ) ) {
			wp_delete_post( $id, true );
			return array( 'error' => 'min' );
		}
		$res    = Blokbay_Donations_API::clean_payment( $raw );
		$url    = Blokbay_Donations_API::payment_page_url( isset( $res['url'] ) ? $res['url'] : '', Blokbay_Donations_Settings::get( 'base_url' ) );
		if ( empty( $res['id'] ) || '' === $url || ! Blokbay_Donations_API::matches( $res, $fields ) ) {
			wp_delete_post( $id, true );
			return array( 'error' => 'api' );
		}
		update_post_meta( $id, self::META_PAY, $res['id'] );
		return array(
			'url' => $url,
			'id'  => $id,
		);
	}

	/**
	 * Fields sent to the Blokbay API for a donation.
	 *
	 * @param int    $id       Donation id.
	 * @param string $amount   Amount.
	 * @param string $currency Currency.
	 * @param string $purpose  Purpose.
	 * @param string $email    Donor email (may be empty).
	 * @param string $key      Secret key of the donation (thank-you link).
	 * @param string $return   Page of the button.
	 * @return array
	 */
	public static function payment_fields( $id, $amount, $currency, $purpose, $email, $key, $return ) {
		$site = wp_strip_all_tags( get_bloginfo( 'name' ) );
		/* translators: %s: name of the site. */
		$desc   = '' !== $purpose ? $purpose : sprintf( __( 'Donation to %s', 'blokbay-crypto-donations' ), $site );
		$fields = array(
			'amount'      => $amount,
			'currency'    => $currency,
			'reference'   => self::PREFIX . (int) $id,
			'description' => substr( $desc, 0, 200 ),
			'url_success' => add_query_arg(
				array(
					'bbd_thanks' => (int) $id,
					'bbd_key'    => $key,
				),
				$return
			),
			'url_cancel'  => add_query_arg( 'bbd_cancelled', '1', $return ),
		);
		if ( '' !== $email ) {
			$fields['customer_email'] = $email;
		}
		return $fields;
	}

	/**
	 * Donation of this site that holds a Blokbay payment (reference bbd-<id> and the same payment id).
	 *
	 * @param array $p Blokbay payment (clean_payment()).
	 * @return int Donation id or 0.
	 */
	public static function find( array $p ) {
		if ( empty( $p['id'] ) || empty( $p['reference'] ) || ! preg_match( '/^' . self::PREFIX . '(\d{1,20})$/', (string) $p['reference'], $m ) ) {
			return 0;
		}
		$id = (int) $m[1];
		if ( self::CPT !== get_post_type( $id ) || (string) get_post_meta( $id, self::META_PAY, true ) !== $p['id'] ) {
			return 0;
		}
		return $id;
	}

	/**
	 * Applies a Blokbay payment to a donation (webhook and thank-you page).
	 *
	 * @param int   $id Donation id.
	 * @param array $p  Blokbay payment (clean_payment()).
	 * @return array{0: int, 1: string}
	 */
	public static function apply_payment( $id, array $p ) {
		$status = isset( $p['status'] ) ? $p['status'] : '';
		$now    = (string) get_post_meta( $id, self::META_STATUS, true );
		if ( 'paid' === $status ) {
			$fields = array(
				'reference' => self::PREFIX . (int) $id,
				'amount'    => (string) get_post_meta( $id, self::META_AMOUNT, true ),
				'currency'  => (string) get_post_meta( $id, self::META_CUR, true ),
			);
			if ( ! Blokbay_Donations_API::matches( $p, $fields ) ) {
				update_post_meta( $id, self::META_STATUS, 'check' );
				self::restore( $id );
				return array( 200, 'amount mismatch' );
			}
			if ( 'paid' === $now ) {
				return array( 200, 'already paid' );
			}
			update_post_meta( $id, self::META_STATUS, 'paid' );
			self::restore( $id );
			update_post_meta( $id, self::META_TX, isset( $p['tx'] ) ? $p['tx'] : '' );
			update_post_meta( $id, self::META_COIN, trim( ( isset( $p['coin'] ) ? $p['coin'] : '' ) . ' ' . ( isset( $p['network'] ) ? $p['network'] : '' ) ) );
			/**
			 * Fires when a crypto donation of the donate button is paid.
			 *
			 * @param int   $id Donation id.
			 * @param array $p  Blokbay payment.
			 */
			do_action( 'blokbay_donations_paid', $id, $p );
			return array( 200, 'paid' );
		}
		if ( 'expired' === $status && 'pending' === $now ) {
			update_post_meta( $id, self::META_STATUS, 'expired' );
			return array( 200, 'expired' );
		}
		return array( 200, 'ok' );
	}

	/**
	 * Thank-you message for the donor who comes back from the payment page; when the webhook is late, the status is read from the
	 * API (from the server, with the secret key). Empty string when id and key do not match a donation.
	 *
	 * @param int    $id  Donation id.
	 * @param string $key Secret key of the donation.
	 * @return string
	 */
	public function thank_you( $id, $key ) {
		$saved = $id && self::CPT === get_post_type( $id ) ? (string) get_post_meta( $id, self::META_KEY, true ) : '';
		if ( '' === $saved || '' === $key || ! hash_equals( $saved, $key ) ) {
			return '';
		}
		if ( 'pending' === get_post_meta( $id, self::META_STATUS, true ) ) {
			$pay = (string) get_post_meta( $id, self::META_PAY, true );
			if ( Blokbay_Donations_API::valid_payment_id( $pay ) ) {
				$p = Blokbay_Donations_API::clean_payment( $this->api()->get_payment( $pay ) );
				if ( isset( $p['id'] ) && $p['id'] === $pay ) {
					self::apply_payment( $id, $p );
				}
			}
		}
		if ( 'expired' === get_post_meta( $id, self::META_STATUS, true ) ) {
			$again = get_permalink() ? get_permalink() : home_url( '/' );
			$again = remove_query_arg( array( 'bbd_thanks', 'bbd_key', 'bbd_error', 'bbd_cancelled' ), $again );
			return '<div class="bbd-thanks bbd-expired" role="status"><p>' . esc_html__( 'This donation was not paid in time and has expired. You can try again whenever you like.', 'blokbay-crypto-donations' ) . '</p><p><a class="bbd-again" href="' . esc_url( $again ) . '">' . esc_html__( 'Make a new donation', 'blokbay-crypto-donations' ) . '</a></p></div>';
		}
		$paid    = 'paid' === get_post_meta( $id, self::META_STATUS, true );
		$custom  = Blokbay_Donations_Settings::get( 'thank_you' );
		$amount  = self::money( (string) get_post_meta( $id, self::META_AMOUNT, true ), (string) get_post_meta( $id, self::META_CUR, true ) );
		$message = '' !== $custom ? $custom : __( 'Thank you for your donation!', 'blokbay-crypto-donations' );
		$status  = $paid
			/* translators: %s: donated amount with currency. */
			? sprintf( __( 'Your donation of %s has been received.', 'blokbay-crypto-donations' ), $amount )
			/* translators: %s: donated amount with currency. */
			: sprintf( __( 'Your donation of %s is being confirmed on the blockchain. This can take a few minutes.', 'blokbay-crypto-donations' ), $amount );
		return '<div class="bbd-thanks" role="status"><p class="bbd-thanks-title">' . esc_html( $message ) . '</p><p>' . esc_html( $status ) . '</p></div>';
	}

	/**
	 * Columns of the donations list.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function columns( $columns ) {
		return array(
			'cb'          => isset( $columns['cb'] ) ? $columns['cb'] : '',
			'title'       => __( 'Donation', 'blokbay-crypto-donations' ),
			'bbd_status'  => __( 'Status', 'blokbay-crypto-donations' ),
			'bbd_purpose' => __( 'Purpose', 'blokbay-crypto-donations' ),
			'bbd_email'   => __( 'Email', 'blokbay-crypto-donations' ),
			'bbd_tx'      => __( 'Transaction', 'blokbay-crypto-donations' ),
			'date'        => isset( $columns['date'] ) ? $columns['date'] : __( 'Date', 'blokbay-crypto-donations' ),
		);
	}

	/**
	 * Value of a column.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Donation id.
	 */
	public function column( $column, $post_id ) {
		switch ( $column ) {
			case 'bbd_status':
				$labels = array(
					'pending' => __( 'Waiting for payment', 'blokbay-crypto-donations' ),
					'paid'    => __( 'Paid', 'blokbay-crypto-donations' ),
					'expired' => __( 'Not paid in time', 'blokbay-crypto-donations' ),
					'check'   => __( 'Check in the Blokbay dashboard', 'blokbay-crypto-donations' ),
				);
				$s      = (string) get_post_meta( $post_id, self::META_STATUS, true );
				echo esc_html( isset( $labels[ $s ] ) ? $labels[ $s ] : $s );
				break;
			case 'bbd_purpose':
				echo esc_html( (string) get_post_meta( $post_id, self::META_PURP, true ) );
				break;
			case 'bbd_email':
				echo esc_html( (string) get_post_meta( $post_id, self::META_EMAIL, true ) );
				break;
			case 'bbd_tx':
				echo esc_html( trim( get_post_meta( $post_id, self::META_COIN, true ) . ' ' . get_post_meta( $post_id, self::META_TX, true ) ) );
				break;
		}
	}
}
