<?php
/**
 * Settings page (Settings > Crypto donations): Blokbay keys, webhook, defaults of the donate button and text of the GiveWP method.
 *
 * @package Blokbay_Donations
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * One option array, "blokbay_donations", shared by the donate button and the GiveWP gateway.
 */
class Blokbay_Donations_Settings {
	const OPTION = 'blokbay_donations';
	const PAGE   = 'blokbay-crypto-donations';
	const GROUP  = 'blokbay_donations_group';

	/**
	 * Single instance.
	 *
	 * @var Blokbay_Donations_Settings|null
	 */
	private static $instance = null;

	/**
	 * Returns the single instance and registers the hooks once.
	 *
	 * @return Blokbay_Donations_Settings
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			add_action( 'admin_menu', array( self::$instance, 'menu' ) );
			add_action( 'admin_init', array( self::$instance, 'register' ) );
		}
		return self::$instance;
	}

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'secret_key'     => '',
			'public_key'     => '',
			'webhook_secret' => '',
			'base_url'       => Blokbay_Donations_API::DEFAULT_BASE,
			'currency'       => 'USD',
			'amounts'        => '10,25,50,100',
			'allow_custom'   => '1',
			'min_amount'     => '1',
			'max_amount'     => '100000',
			'ask_email'      => '1',
			'thank_you'      => '',
		);
	}

	/**
	 * Saved setting.
	 *
	 * @param string $key Setting name.
	 * @return string
	 */
	public static function get( $key ) {
		$all      = get_option( self::OPTION, array() );
		$defaults = self::defaults();
		if ( is_array( $all ) && isset( $all[ $key ] ) && is_scalar( $all[ $key ] ) ) {
			return (string) $all[ $key ];
		}
		return isset( $defaults[ $key ] ) ? (string) $defaults[ $key ] : '';
	}

	/**
	 * True when the secret key is saved (payments can be created).
	 *
	 * @return bool
	 */
	public static function ready() {
		return '' !== self::get( 'secret_key' );
	}

	/**
	 * Webhook address of this site (one address for the donate button and for GiveWP).
	 *
	 * @return string
	 */
	public static function webhook_url() {
		return add_query_arg( Blokbay_Donations_Webhook::QUERY, '1', home_url( '/' ) );
	}

	/**
	 * API client with the saved secret key.
	 *
	 * @return Blokbay_Donations_API
	 */
	public static function api() {
		return new Blokbay_Donations_API( self::get( 'secret_key' ), self::get( 'base_url' ) );
	}

	/**
	 * Keys and API address for the one-click connection (Blokbay_Donations_Connect).
	 *
	 * @return array
	 */
	public static function connection_settings() {
		return array(
			'secret_key'     => self::get( 'secret_key' ),
			'public_key'     => self::get( 'public_key' ),
			'webhook_secret' => self::get( 'webhook_secret' ),
			'base_url'       => self::get( 'base_url' ),
		);
	}

	/**
	 * Saves the keys received from the one-click connection; every other setting stays as it is.
	 *
	 * @param array $keys secret_key, public_key, webhook_secret.
	 */
	public static function save_connection( array $keys ) {
		$all = get_option( self::OPTION, array() );
		$all = array_merge( self::defaults(), is_array( $all ) ? $all : array() );
		foreach ( array( 'secret_key', 'public_key', 'webhook_secret' ) as $name ) {
			if ( isset( $keys[ $name ] ) ) {
				$all[ $name ] = Blokbay_Donations_API::clean_key( $keys[ $name ] );
			}
		}
		update_option( self::OPTION, $all );
	}

	/**
	 * Adds the page under Settings.
	 */
	public function menu() {
		add_options_page(
			__( 'Crypto donations (Blokbay)', 'blokbay-crypto-donations' ),
			__( 'Crypto donations', 'blokbay-crypto-donations' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * Registers the option with its sanitize callback.
	 */
	public function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Cleans a list of amounts ("10, 25,50.5") into a sorted list of positive numbers with the decimals of the currency.
	 *
	 * @param mixed  $value    Raw list.
	 * @param string $currency ISO 4217 code.
	 * @return string[]
	 */
	public static function clean_amounts( $value, $currency = 'USD' ) {
		$out = array();
		foreach ( explode( ',', is_scalar( $value ) ? (string) $value : '' ) as $part ) {
			$part = trim( str_replace( ' ', '', $part ) );
			if ( '' === $part || ! preg_match( '/^\d{1,9}(\.\d{1,2})?$/', $part ) || (float) $part <= 0 ) {
				continue;
			}
			$out[ Blokbay_Donations_API::amount( $part, $currency ) ] = (float) $part;
		}
		asort( $out );
		return array_slice( array_map( 'strval', array_keys( $out ) ), 0, 8 ); // Keys like "1000" (JPY) become integers.
	}

	/**
	 * Sanitizes the option on save.
	 *
	 * @param mixed $input Submitted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? wp_unslash( $input ) : array();
		$old   = get_option( self::OPTION, array() );
		$old   = is_array( $old ) ? $old : array();
		$out   = self::defaults();
		foreach ( array( 'secret_key', 'webhook_secret' ) as $key ) {
			// Secret fields are never printed back: an empty field keeps the saved value.
			$value       = isset( $input[ $key ] ) ? Blokbay_Donations_API::clean_key( $input[ $key ] ) : '';
			$out[ $key ] = '' !== $value ? $value : ( isset( $old[ $key ] ) ? Blokbay_Donations_API::clean_key( $old[ $key ] ) : '' );
		}
		$out['public_key'] = isset( $input['public_key'] ) ? Blokbay_Donations_API::clean_key( $input['public_key'] ) : '';
		$out['base_url']   = Blokbay_Donations_API::clean_base_url( isset( $input['base_url'] ) ? $input['base_url'] : '' );
		$currency          = isset( $input['currency'] ) ? strtoupper( sanitize_text_field( (string) $input['currency'] ) ) : 'USD';
		$out['currency']   = Blokbay_Donations_API::supported( $currency ) ? $currency : 'USD';
		$amounts           = self::clean_amounts( isset( $input['amounts'] ) ? $input['amounts'] : '', $out['currency'] );
		$out['amounts']    = implode( ',', $amounts );
		$out['allow_custom'] = empty( $input['allow_custom'] ) ? '0' : '1';
		$out['ask_email']    = empty( $input['ask_email'] ) ? '0' : '1';
		$min                 = isset( $input['min_amount'] ) ? (float) $input['min_amount'] : 1;
		$max                 = isset( $input['max_amount'] ) ? (float) $input['max_amount'] : 100000;
		$min                 = $min > 0 ? $min : 1;
		$max                 = $max >= $min ? $max : 100000;
		$out['min_amount']   = Blokbay_Donations_API::amount( $min, $out['currency'] );
		$out['max_amount']   = Blokbay_Donations_API::amount( $max, $out['currency'] );
		$out['thank_you']    = isset( $input['thank_you'] ) ? substr( sanitize_textarea_field( (string) $input['thank_you'] ), 0, 1000 ) : '';
		if ( ! $amounts && '0' === $out['allow_custom'] ) {
			$out['allow_custom'] = '1'; // Without suggested amounts the donor must be able to type one.
		}
		return $out;
	}

	/**
	 * Settings page.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$o    = self::OPTION;
		$give = class_exists( 'Give' ) || defined( 'GIVE_VERSION' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Crypto donations (Blokbay)', 'blokbay-crypto-donations' ); ?></h1>
			<p><?php esc_html_e( 'Accept donations in USDT, USDC, ETH, BTC and SOL. Each donation goes straight to the wallet of your organization: Blokbay never holds the funds. Fixed fee of 1% per donation, no monthly cost, no documents to send.', 'blokbay-crypto-donations' ); ?></p>
			<p>
				<?php
				printf(
					/* translators: %s: address of the Blokbay dashboard. */
					esc_html__( 'Create your keys in the Blokbay dashboard, "Payments on your site": %s', 'blokbay-crypto-donations' ),
					'<a href="https://blokbay.com/dashboard/gateway" target="_blank" rel="noopener noreferrer">https://blokbay.com/dashboard/gateway</a>'
				);
				?>
			</p>
			<?php echo Blokbay_Donations_Connect::settings_top( self::api() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped piece by piece in Blokbay_Donations_Connect (it contains form fields, which wp_kses_post would remove). ?>
			<?php blokbay_donations_chat_row(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>
				<h2><?php esc_html_e( 'Blokbay keys', 'blokbay-crypto-donations' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bbd-sk"><?php esc_html_e( 'Secret key', 'blokbay-crypto-donations' ); ?></label></th>
						<td><input type="password" id="bbd-sk" class="regular-text" autocomplete="off" name="<?php echo esc_attr( $o ); ?>[secret_key]" value="" placeholder="<?php echo esc_attr( self::ready() ? __( 'Saved. Leave empty to keep it.', 'blokbay-crypto-donations' ) : 'sk_live_...' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="bbd-pk"><?php esc_html_e( 'Public key', 'blokbay-crypto-donations' ); ?></label></th>
						<td><input type="text" id="bbd-pk" class="regular-text" name="<?php echo esc_attr( $o ); ?>[public_key]" value="<?php echo esc_attr( self::get( 'public_key' ) ); ?>" placeholder="pk_live_...">
						<p class="description"><?php esc_html_e( 'Checked on every webhook.', 'blokbay-crypto-donations' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="bbd-wh"><?php esc_html_e( 'Webhook signing secret', 'blokbay-crypto-donations' ); ?></label></th>
						<td><input type="password" id="bbd-wh" class="regular-text" autocomplete="off" name="<?php echo esc_attr( $o ); ?>[webhook_secret]" value="" placeholder="<?php echo esc_attr( '' !== self::get( 'webhook_secret' ) ? __( 'Saved. Leave empty to keep it.', 'blokbay-crypto-donations' ) : 'whsec_...' ); ?>">
						<p class="description">
							<?php
							printf(
								/* translators: %s: webhook address of this site. */
								esc_html__( 'In Blokbay set the webhook URL to: %s', 'blokbay-crypto-donations' ),
								'<code>' . esc_html( self::webhook_url() ) . '</code>'
							);
							?>
						</p></td>
					</tr>
					<tr>
						<th scope="row"><label for="bbd-base"><?php esc_html_e( 'API address', 'blokbay-crypto-donations' ); ?></label></th>
						<td><input type="url" id="bbd-base" class="regular-text" name="<?php echo esc_attr( $o ); ?>[base_url]" value="<?php echo esc_attr( self::get( 'base_url' ) ); ?>">
						<p class="description"><?php esc_html_e( 'Leave as it is.', 'blokbay-crypto-donations' ); ?></p></td>
					</tr>
				</table>
				<h2><?php esc_html_e( 'Donate button', 'blokbay-crypto-donations' ); ?></h2>
				<p><?php esc_html_e( 'Add the "Crypto donate button" block, or the shortcode [blokbay_donate], to any page. These are the default values; each block or shortcode can change them.', 'blokbay-crypto-donations' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bbd-cur"><?php esc_html_e( 'Currency', 'blokbay-crypto-donations' ); ?></label></th>
						<td><select id="bbd-cur" name="<?php echo esc_attr( $o ); ?>[currency]">
							<?php foreach ( array_keys( Blokbay_Donations_API::CURRENCIES ) as $code ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>" <?php selected( self::get( 'currency' ), $code ); ?>><?php echo esc_html( $code ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Donors pay in crypto at the current exchange rate.', 'blokbay-crypto-donations' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="bbd-amounts"><?php esc_html_e( 'Suggested amounts', 'blokbay-crypto-donations' ); ?></label></th>
						<td><input type="text" id="bbd-amounts" class="regular-text" name="<?php echo esc_attr( $o ); ?>[amounts]" value="<?php echo esc_attr( self::get( 'amounts' ) ); ?>">
						<p class="description"><?php esc_html_e( 'Separated by commas, up to 8. Example: 10,25,50,100', 'blokbay-crypto-donations' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Custom amount', 'blokbay-crypto-donations' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[allow_custom]" value="1" <?php checked( self::get( 'allow_custom' ), '1' ); ?>> <?php esc_html_e( 'Let donors type their own amount', 'blokbay-crypto-donations' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="bbd-min"><?php esc_html_e( 'Minimum and maximum', 'blokbay-crypto-donations' ); ?></label></th>
						<td><input type="number" id="bbd-min" min="1" step="0.01" class="small-text" name="<?php echo esc_attr( $o ); ?>[min_amount]" value="<?php echo esc_attr( self::get( 'min_amount' ) ); ?>">
						&ndash; <input type="number" min="1" step="0.01" class="small-text" aria-label="<?php esc_attr_e( 'Maximum', 'blokbay-crypto-donations' ); ?>" name="<?php echo esc_attr( $o ); ?>[max_amount]" value="<?php echo esc_attr( self::get( 'max_amount' ) ); ?>">
						<p class="description"><?php esc_html_e( 'Bitcoin is offered from the equivalent of 100 USD; stablecoins from 1 USD.', 'blokbay-crypto-donations' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Donor email', 'blokbay-crypto-donations' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[ask_email]" value="1" <?php checked( self::get( 'ask_email' ), '1' ); ?>> <?php esc_html_e( 'Show an optional email field', 'blokbay-crypto-donations' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="bbd-ty"><?php esc_html_e( 'Thank-you message', 'blokbay-crypto-donations' ); ?></label></th>
						<td><textarea id="bbd-ty" class="large-text" rows="3" name="<?php echo esc_attr( $o ); ?>[thank_you]"><?php echo esc_textarea( self::get( 'thank_you' ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Shown to the donor after the payment. Leave empty for the default message.', 'blokbay-crypto-donations' ); ?></p></td>
					</tr>
				</table>
				<h2><?php esc_html_e( 'GiveWP', 'blokbay-crypto-donations' ); ?></h2>
				<p>
					<?php
					if ( $give ) {
						esc_html_e( 'GiveWP is active: enable "Crypto (Blokbay)" in Donations > Settings > Payment Gateways. It works with the visual form builder and with the option-based forms.', 'blokbay-crypto-donations' );
					} else {
						esc_html_e( 'If you use GiveWP, this plugin also adds "Crypto (Blokbay)" to its payment gateways. GiveWP is not active on this site.', 'blokbay-crypto-donations' );
					}
					?>
				</p>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
