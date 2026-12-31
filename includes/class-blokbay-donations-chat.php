<?php
/**
 * Optional button that opens a private chat with the shop owner on Blokbay Chat (Settings > Blokbay Chat).
 *
 * Off by default. It prints a plain link to https://chat.blokbay.com/@nickname: no script, no iframe, nothing loaded from
 * another server, no request sent from the site or from the dashboard, no cookie. It does not touch payments or orders.
 * The same component is included in other Blokbay plugins: the first one loaded runs it and they share the same settings,
 * so the button and its settings page appear once. If the plugin "Blokbay Chat Button" is active and has a nickname, that
 * plugin shows the button and this component stays out of the way.
 *
 * @package Blokbay_Donations
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Chat button and its settings page.
 */
final class Blokbay_Donations_Chat {

	const OPTION     = 'blokbay_chat_options';
	const LOADED     = 'blokbay_chat_component_loaded';
	const STYLE      = 'blokbay-chat';
	const PAGE       = 'blokbay-chat';
	const GROUP      = 'blokbay_chat';
	const CAPABILITY = 'manage_options';
	const LABEL_MAX  = 40;
	const PAGES_MAX  = 200;
	const HOST       = 'chat.blokbay.com';
	const MIN        = 5;
	const MAX        = 32;

	/**
	 * Main file of the plugin that includes this component.
	 *
	 * @var string
	 */
	private static $file = '';

	/**
	 * Version of that plugin.
	 *
	 * @var string
	 */
	private static $version = '';

	/**
	 * Hooks. Call it on plugins_loaded.
	 *
	 * @param string $file    Main file of the plugin.
	 * @param string $version Version of the plugin.
	 */
	public static function init( $file, $version ) {
		add_filter( 'plugin_action_links_' . plugin_basename( $file ), array( __CLASS__, 'action_links' ), 20 );
		if ( did_action( self::LOADED ) ) {
			return;
		}
		do_action( 'blokbay_chat_component_loaded' );
		self::$file    = $file;
		self::$version = $version;
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'floating' ) );
		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
			add_action( 'admin_init', array( __CLASS__, 'register' ) );
			add_action( 'admin_init', array( __CLASS__, 'privacy' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_enqueue' ) );
		}
	}

	/**
	 * Whether the plugin "Blokbay Chat Button" is active and already has a nickname: it takes care of the button.
	 *
	 * @return bool
	 */
	public static function standalone() {
		if ( ! class_exists( 'Blokbay_Chat_Button_Display' ) || ! class_exists( 'Blokbay_Chat_Button_Options' ) ) {
			return false;
		}
		$options = Blokbay_Chat_Button_Options::get();
		return ! empty( $options['nickname'] );
	}

	/**
	 * Address of the settings page of the button.
	 *
	 * @return string
	 */
	public static function settings_url() {
		return admin_url( 'options-general.php?page=' . ( self::standalone() ? 'blokbay-chat-button' : self::PAGE ) );
	}

	/*
	 * Settings: one option, read and cleaned in one place.
	 */

	/**
	 * Default values: off, and no nickname.
	 *
	 * @return array
	 */
	private static function defaults() {
		return array(
			'enabled'  => false,
			'nickname' => '',
			'label'    => '',
			'where'    => 'all',
			'pages'    => array(),
			'position' => 'right',
			'color'    => 'dark',
		);
	}

	/**
	 * Current settings, always complete and always with allowed values, whatever is in the database.
	 *
	 * @return array
	 */
	public static function options() {
		$saved = get_option( self::OPTION, array() );
		$out   = self::clean( is_array( $saved ) ? $saved : array() );
		if ( '' !== self::nickname_error( $out['nickname'] ) ) {
			$out['nickname'] = '';
		}
		return $out;
	}

	/**
	 * Text of the button: the owner's, or the translated default.
	 *
	 * @param string $label Saved text.
	 * @return string
	 */
	private static function label( $label ) {
		return '' !== $label ? $label : __( 'Message us privately', 'blokbay-crypto-donations' );
	}

	/**
	 * Keeps only known fields and allowed values. The nickname is parsed, not validated: the caller decides what to do with a wrong one.
	 *
	 * @param array $in Raw values.
	 * @return array
	 */
	private static function clean( array $in ) {
		$out             = self::defaults();
		$out['enabled']  = ! empty( $in['enabled'] );
		$out['nickname'] = self::parse_nickname( isset( $in['nickname'] ) ? $in['nickname'] : '' );
		$out['label']    = isset( $in['label'] ) && is_scalar( $in['label'] ) ? trim( mb_substr( sanitize_text_field( (string) $in['label'] ), 0, self::LABEL_MAX ) ) : '';
		$allowed         = array(
			'where'    => array( 'all', 'pages', 'products' ),
			'position' => array( 'right', 'left' ),
			'color'    => array( 'dark', 'light' ),
		);
		foreach ( $allowed as $key => $values ) {
			if ( isset( $in[ $key ] ) && in_array( $in[ $key ], $values, true ) ) {
				$out[ $key ] = $in[ $key ];
			}
		}
		if ( isset( $in['pages'] ) && is_array( $in['pages'] ) ) {
			$ids          = array_map( 'absint', array_filter( $in['pages'], 'is_scalar' ) );
			$out['pages'] = array_values( array_unique( array_filter( $ids ) ) );
		}
		return $out;
	}

	/*
	 * Nickname. Same shape rules as Blokbay Chat. Only the shape is checked, here: no request is ever sent to find out whether
	 * a nickname exists.
	 */

	/**
	 * Turns "Name", "@name" or a pasted personal link into a plain lowercase nickname (not yet validated).
	 *
	 * @param mixed $input What was typed.
	 * @return string The candidate, or the input unchanged when it is not a link of the chat (validation will refuse it).
	 */
	public static function parse_nickname( $input ) {
		if ( ! is_string( $input ) ) {
			return '';
		}
		// Spaces and invisible characters that come along when copying from a page or a message.
		$clean = preg_replace( '/^[\s\p{Z}\p{C}]+|[\s\p{Z}\p{C}]+$/u', '', $input );
		if ( null === $clean ) {
			return $input;
		}
		if ( preg_match( '~^(?:https?://)?' . preg_quote( self::HOST, '~' ) . '/(?:@|%40)([^/?#]*)/?(?:[?#].*)?$~iD', $clean, $m ) ) {
			$clean = $m[1];
		} elseif ( '@' === substr( $clean, 0, 1 ) ) {
			$clean = substr( $clean, 1 );
		}
		return strtolower( $clean );
	}

	/**
	 * Checks the shape of a nickname.
	 *
	 * @param mixed $nick Nickname, already lowercase and without @.
	 * @return string Empty when valid, otherwise: format, short, long, start or underscore.
	 */
	public static function nickname_error( $nick ) {
		if ( ! is_string( $nick ) || ! preg_match( '/^[a-z0-9_]*$/D', $nick ) ) {
			return 'format';
		}
		if ( strlen( $nick ) < self::MIN ) {
			return 'short';
		}
		if ( strlen( $nick ) > self::MAX ) {
			return 'long';
		}
		if ( ! preg_match( '/^[a-z]/', $nick ) ) {
			return 'start';
		}
		if ( false !== strpos( $nick, '__' ) || '_' === substr( $nick, -1 ) ) {
			return 'underscore';
		}
		return '';
	}

	/**
	 * Explains an error code to the shop owner.
	 *
	 * @param string $code Code returned by nickname_error().
	 * @return string
	 */
	public static function nickname_message( $code ) {
		switch ( $code ) {
			case 'short':
				return __( 'The nickname is too short: at least 5 characters.', 'blokbay-crypto-donations' );
			case 'long':
				return __( 'The nickname is too long: at most 32 characters.', 'blokbay-crypto-donations' );
			case 'start':
				return __( 'The nickname must start with a letter.', 'blokbay-crypto-donations' );
			case 'underscore':
				return __( 'The nickname cannot contain a double underscore or end with an underscore.', 'blokbay-crypto-donations' );
			default:
				return __( 'Use only letters a-z, numbers and underscore, or paste your personal link: https://chat.blokbay.com/@yourname', 'blokbay-crypto-donations' );
		}
	}

	/**
	 * The personal link of a nickname.
	 *
	 * @param string $nick Nickname.
	 * @return string Empty when the nickname is not valid.
	 */
	public static function nickname_link( $nick ) {
		return '' === self::nickname_error( $nick ) ? 'https://' . self::HOST . '/@' . $nick : '';
	}

	/*
	 * The button on the site.
	 */

	/**
	 * Whether the floating button belongs on the page being shown.
	 *
	 * @return bool
	 */
	public static function floats_here() {
		$options = self::options();
		if ( ! $options['enabled'] || '' === $options['nickname'] || is_embed() || self::standalone() || self::is_checkout() ) {
			return false;
		}
		if ( 'products' === $options['where'] ) {
			return function_exists( 'is_product' ) && is_product();
		}
		if ( 'pages' === $options['where'] ) {
			return in_array( self::current_page_id(), $options['pages'], true );
		}
		return true;
	}

	/**
	 * Cart and checkout pages: the button never goes over them.
	 *
	 * @return bool
	 */
	private static function is_checkout() {
		foreach ( array( 'is_cart', 'is_checkout', 'edd_is_checkout', 'pmpro_is_checkout' ) as $check ) {
			if ( function_exists( $check ) && $check() ) {
				return true;
			}
		}
		/**
		 * Lets the plugin that includes this component name its own checkout page.
		 *
		 * @param bool $is_checkout Whether the page being shown is a checkout.
		 */
		return (bool) apply_filters( 'blokbay_chat_is_checkout', false );
	}

	/**
	 * ID of the page being shown, also when that page is the shop or the list of posts. 0 when it is not a page.
	 *
	 * @return int
	 */
	private static function current_page_id() {
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return (int) wc_get_page_id( 'shop' );
		}
		return is_page() || ( is_home() && ! is_front_page() ) ? (int) get_queried_object_id() : 0;
	}

	/**
	 * Loads the style in the head only where the button is shown.
	 */
	public static function enqueue() {
		if ( self::floats_here() ) {
			self::style();
		}
	}

	/**
	 * Style of the button.
	 */
	private static function style() {
		wp_enqueue_style( self::STYLE, plugins_url( 'assets/css/blokbay-chat.css', self::$file ), array(), self::$version );
	}

	/**
	 * Floating button, at the end of the page.
	 */
	public static function floating() {
		if ( ! self::floats_here() ) {
			return;
		}
		$options = self::options();
		printf(
			'<aside class="blokbay-chat-button-float blokbay-chat-button-float--%1$s" aria-label="%2$s">',
			esc_attr( $options['position'] ),
			esc_attr__( 'Private chat', 'blokbay-crypto-donations' )
		);
		self::button( $options['nickname'], $options['label'], $options['color'], __( 'You sign in with a crypto wallet', 'blokbay-crypto-donations' ) );
		echo '</aside>';
	}

	/**
	 * Prints the link itself. The only address it can point to is the personal page of the saved nickname.
	 *
	 * @param string $nickname Nickname.
	 * @param string $label    Text, empty for the default one.
	 * @param string $color    dark or light.
	 * @param string $note     Small second line, may be empty.
	 */
	private static function button( $nickname, $label, $color, $note = '' ) {
		$url = self::nickname_link( $nickname );
		if ( '' === $url ) {
			return;
		}
		?>
		<a class="<?php echo esc_attr( 'blokbay-chat-button blokbay-chat-button--' . $color ); ?>" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener" referrerpolicy="no-referrer">
			<svg class="blokbay-chat-button__icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M20 4H4a1 1 0 0 0-1 1v11a1 1 0 0 0 1 1h3v4l5-4h8a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1z"/><path d="M9.2 10.2h5.6v3.6H9.2zM10.3 10.2V8.9a1.7 1.7 0 0 1 3.4 0v1.3"/></svg>
			<span class="blokbay-chat-button__text">
				<span class="blokbay-chat-button__label"><?php echo esc_html( self::label( $label ) ); ?></span>
				<?php if ( '' !== $note ) : ?>
					<span class="blokbay-chat-button__note"><?php echo esc_html( $note ); ?></span>
				<?php endif; ?>
			</span>
			<span class="blokbay-chat-button__sr"><?php esc_html_e( '(opens Blokbay Chat in a new tab)', 'blokbay-crypto-donations' ); ?></span>
		</a>
		<?php
	}

	/*
	 * Settings > Blokbay Chat, built on the WordPress Settings API (which checks the nonce and the capability on save).
	 * Opening or saving it sends no request to any other server.
	 */

	/**
	 * Menu entry.
	 */
	public static function menu() {
		if ( ! self::standalone() ) {
			add_options_page( __( 'Blokbay Chat', 'blokbay-crypto-donations' ), __( 'Blokbay Chat', 'blokbay-crypto-donations' ), self::CAPABILITY, self::PAGE, array( __CLASS__, 'page' ) );
		}
	}

	/**
	 * Registers the option.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Text the owner can use in the site's privacy policy (Settings > Privacy > Policy guide), only once the button is on.
	 */
	public static function privacy() {
		$options = self::options();
		if ( ! $options['enabled'] || '' === $options['nickname'] || self::standalone() ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Blokbay Chat', 'blokbay-crypto-donations' ),
			'<p>' . esc_html__( 'Our site has a button that opens a private chat with us on Blokbay Chat (chat.blokbay.com), a separate service with its own terms. The button is a plain link: it sets no cookies and sends nothing to Blokbay Chat until you follow it.', 'blokbay-crypto-donations' ) . '</p>'
		);
	}

	/**
	 * Styles of the settings page, loaded on that page only.
	 *
	 * @param string $hook Current screen.
	 */
	public static function admin_enqueue( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		self::style();
		wp_enqueue_style( 'blokbay-chat-admin', plugins_url( 'assets/css/blokbay-chat-admin.css', self::$file ), array(), self::$version );
	}

	/**
	 * "Chat button" link in the list of plugins.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		if ( current_user_can( self::CAPABILITY ) ) {
			$links['blokbay_chat'] = '<a href="' . esc_url( self::settings_url() ) . '">' . esc_html__( 'Chat button', 'blokbay-crypto-donations' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Cleans what was sent. A wrong nickname is refused with its reason and the previous one stays.
	 *
	 * @param mixed $input Raw values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$out   = self::clean( is_array( $input ) ? $input : array() );
		$error = '' === $out['nickname'] ? '' : self::nickname_error( $out['nickname'] );
		if ( '' !== $error ) {
			$previous        = self::options();
			$out['nickname'] = $previous['nickname'];
			// WordPress may run this twice on the first save: one message is enough.
			if ( function_exists( 'add_settings_error' ) && ! get_settings_errors( self::OPTION ) ) {
				add_settings_error( self::OPTION, 'blokbay_chat_nickname', __( 'Nickname not saved.', 'blokbay-crypto-donations' ) . ' ' . self::nickname_message( $error ) );
			}
		}
		return $out;
	}

	/**
	 * The page.
	 */
	public static function page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$options = self::options();
		$link    = self::nickname_link( $options['nickname'] );
		?>
		<div class="wrap blokbay-chat-button-admin">
			<h1><?php esc_html_e( 'Blokbay Chat', 'blokbay-crypto-donations' ); ?></h1>
			<p class="blokbay-chat-button-admin__lead"><?php esc_html_e( 'Give your customers a private way to write to you. The button opens an end-to-end encrypted chat with you on Blokbay Chat: only you and your customer can read the messages.', 'blokbay-crypto-donations' ); ?></p>

			<?php if ( '' === $link || ! $options['enabled'] ) : ?>
				<div class="notice notice-info inline" id="blokbay-chat-off"><p><?php esc_html_e( 'The button is not on your site: it appears after you turn it on and save your nickname.', 'blokbay-crypto-donations' ); ?></p></div>
			<?php endif; ?>

			<div class="blokbay-chat-button-admin__card">
				<h2><?php esc_html_e( 'Not on Blokbay Chat yet?', 'blokbay-crypto-donations' ); ?></h2>
				<ol>
					<li>
						<?php
						printf(
							/* translators: %s: link to chat.blokbay.com */
							esc_html__( 'Open %s in the browser where you have a crypto wallet such as MetaMask.', 'blokbay-crypto-donations' ),
							'<a href="https://chat.blokbay.com/" target="_blank" rel="noopener">chat.blokbay.com</a>'
						);
						?>
					</li>
					<li><?php esc_html_e( 'Connect the wallet and sign in. No password, no email, no phone number: your wallet is your account. Signing in sends no transaction and costs nothing.', 'blokbay-crypto-donations' ); ?></li>
					<li><?php esc_html_e( 'Choose your @nickname with care: each wallet has one, and it cannot be changed later. People who know it can see your wallet address in the chat, so you may prefer a wallet used only for your shop.', 'blokbay-crypto-donations' ); ?></li>
					<li><?php esc_html_e( 'Come back here, turn the button on, write the nickname below and save.', 'blokbay-crypto-donations' ); ?></li>
				</ol>
				<h3><?php esc_html_e( 'So you do not miss a customer', 'blokbay-crypto-donations' ); ?></h3>
				<ul>
					<li><?php esc_html_e( 'Turn on notifications in your Blokbay Chat profile, on the device you use most.', 'blokbay-crypto-donations' ); ?></li>
					<li><?php esc_html_e( 'The first message of each new customer arrives as a request. Accept it in the chat: until you do, you cannot reply.', 'blokbay-crypto-donations' ); ?></li>
				</ul>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Chat button', 'blokbay-crypto-donations' ); ?></th>
						<td><label for="blokbay-chat-enabled"><input type="checkbox" id="blokbay-chat-enabled" name="<?php self::name( 'enabled' ); ?>" value="1"<?php checked( $options['enabled'] ); ?>> <?php esc_html_e( 'Show the chat button on my site', 'blokbay-crypto-donations' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="blokbay-chat-nickname"><?php esc_html_e( 'Your nickname', 'blokbay-crypto-donations' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="blokbay-chat-nickname" name="<?php self::name( 'nickname' ); ?>" value="<?php echo esc_attr( $options['nickname'] ); ?>" placeholder="@yourname" autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="blokbay-chat-nickname-help">
							<p class="description" id="blokbay-chat-nickname-help"><?php esc_html_e( 'Your @nickname on Blokbay Chat, or your personal link. Leave it empty to take the button off the site.', 'blokbay-crypto-donations' ); ?></p>
							<?php if ( '' !== $link ) : ?>
								<p class="description">
									<?php
									printf(
										/* translators: %s: personal link on Blokbay Chat */
										esc_html__( 'The button opens %s. We cannot check that a nickname exists: open the link once and make sure it is yours.', 'blokbay-crypto-donations' ),
										'<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html( $link ) . '</a>'
									);
									?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="blokbay-chat-label"><?php esc_html_e( 'Button text', 'blokbay-crypto-donations' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="blokbay-chat-label" name="<?php self::name( 'label' ); ?>" value="<?php echo esc_attr( $options['label'] ); ?>" maxlength="<?php echo (int) self::LABEL_MAX; ?>" placeholder="<?php echo esc_attr( self::label( '' ) ); ?>" aria-describedby="blokbay-chat-label-help">
							<p class="description" id="blokbay-chat-label-help"><?php esc_html_e( 'A line under it tells customers that they sign in with a crypto wallet, so nobody is surprised.', 'blokbay-crypto-donations' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Where to show it', 'blokbay-crypto-donations' ); ?></th>
						<td><?php self::where_field( $options ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Position', 'blokbay-crypto-donations' ); ?></th>
						<td>
							<?php
							self::radios(
								'position',
								__( 'Position', 'blokbay-crypto-donations' ),
								$options['position'],
								array(
									'right' => __( 'Bottom right corner', 'blokbay-crypto-donations' ),
									'left'  => __( 'Bottom left corner', 'blokbay-crypto-donations' ),
								)
							);
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Color', 'blokbay-crypto-donations' ); ?></th>
						<td>
							<?php
							self::radios(
								'color',
								__( 'Color', 'blokbay-crypto-donations' ),
								$options['color'],
								array(
									'dark'  => __( 'Dark', 'blokbay-crypto-donations' ),
									'light' => __( 'Light', 'blokbay-crypto-donations' ),
								)
							);
							?>
						</td>
					</tr>
					<?php if ( '' !== $link ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Preview', 'blokbay-crypto-donations' ); ?></th>
							<td><?php self::button( $options['nickname'], $options['label'], $options['color'], __( 'You sign in with a crypto wallet', 'blokbay-crypto-donations' ) ); ?></td>
						</tr>
					<?php endif; ?>
				</table>
				<?php submit_button(); ?>
			</form>

			<p><?php esc_html_e( 'Customers can also send you USDC or USDT in the chat, from their wallet to yours. The chat does not hold the funds. The fee is 1% and is paid by the person who receives: you get 99%. Messages are private; payments are transactions on a public blockchain.', 'blokbay-crypto-donations' ); ?></p>
			<p>
				<a href="https://chat.blokbay.com/what-we-store" target="_blank" rel="noopener"><?php esc_html_e( 'What Blokbay Chat stores', 'blokbay-crypto-donations' ); ?></a> ·
				<a href="https://chat.blokbay.com/terms" target="_blank" rel="noopener"><?php esc_html_e( 'Terms of use of Blokbay Chat', 'blokbay-crypto-donations' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Prints the name of a field.
	 *
	 * @param string $key Key of the option.
	 */
	private static function name( $key ) {
		echo esc_attr( self::OPTION . '[' . $key . ']' );
	}

	/**
	 * Prints a group of radio buttons.
	 *
	 * @param string $key      Key of the option.
	 * @param string $legend   Name of the group for screen readers.
	 * @param string $current  Current value.
	 * @param array  $choices  Value => label.
	 * @param array  $disabled Values that cannot be chosen.
	 */
	private static function radios( $key, $legend, $current, array $choices, array $disabled = array() ) {
		echo '<fieldset><legend class="screen-reader-text">' . esc_html( $legend ) . '</legend>';
		foreach ( $choices as $value => $label ) {
			printf(
				'<label><input type="radio" name="%1$s" value="%2$s"%3$s%4$s> %5$s</label><br>',
				esc_attr( self::OPTION . '[' . $key . ']' ),
				esc_attr( $value ),
				checked( $current, $value, false ),
				disabled( in_array( $value, $disabled, true ), true, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset>';
	}

	/**
	 * Where to show the floating button, and the list of pages.
	 *
	 * @param array $options Settings.
	 */
	private static function where_field( array $options ) {
		$shop    = class_exists( 'WooCommerce' );
		$choices = array(
			'all'   => __( 'On the whole site', 'blokbay-crypto-donations' ),
			'pages' => __( 'Only on the pages I choose below', 'blokbay-crypto-donations' ),
		);
		if ( $shop || 'products' === $options['where'] ) {
			$choices['products'] = $shop ? __( 'Only on WooCommerce product pages', 'blokbay-crypto-donations' ) : __( 'Only on WooCommerce product pages (WooCommerce is not active)', 'blokbay-crypto-donations' );
		}
		self::radios( 'where', __( 'Where to show it', 'blokbay-crypto-donations' ), $options['where'], $choices );
		echo '<p class="description">' . esc_html__( 'The button never appears on the cart and checkout pages.', 'blokbay-crypto-donations' ) . '</p>';
		$pages = self::pages( $options['pages'] );
		if ( ! $pages ) {
			return;
		}
		echo '<fieldset class="blokbay-chat-button-admin__pages"><legend>' . esc_html__( 'Pages', 'blokbay-crypto-donations' ) . '</legend>';
		foreach ( $pages as $page ) {
			$title = get_the_title( $page );
			printf(
				'<label><input type="checkbox" name="%1$s" value="%2$d"%3$s> %4$s</label>',
				esc_attr( self::OPTION . '[pages][]' ),
				(int) $page->ID,
				checked( in_array( (int) $page->ID, $options['pages'], true ), true, false ),
				/* translators: %d: page ID */
				esc_html( '' !== $title ? wp_strip_all_tags( $title ) : sprintf( __( 'Page %d (no title)', 'blokbay-crypto-donations' ), $page->ID ) )
			);
		}
		echo '</fieldset>';
	}

	/**
	 * Published pages that can be chosen: the first ones by title, plus those already chosen. Cart and checkout are left out.
	 *
	 * @param int[] $chosen IDs already saved.
	 * @return WP_Post[]
	 */
	private static function pages( array $chosen ) {
		$list = get_pages(
			array(
				'number'      => self::PAGES_MAX,
				'sort_column' => 'post_title',
			)
		);
		$list = is_array( $list ) ? $list : array();
		if ( $chosen ) {
			$more = get_pages( array( 'include' => $chosen ) );
			$list = array_merge( $list, is_array( $more ) ? $more : array() );
		}
		$out  = array();
		$skip = function_exists( 'wc_get_page_id' ) ? array( (int) wc_get_page_id( 'cart' ), (int) wc_get_page_id( 'checkout' ) ) : array();
		foreach ( $list as $page ) {
			if ( ! in_array( (int) $page->ID, $skip, true ) ) {
				$out[ $page->ID ] = $page;
			}
		}
		return $out;
	}

	/**
	 * Removes the settings of the button when a plugin that includes this component is deleted. They stay where another active
	 * plugin with the same component still uses them. Call it from uninstall.php with WP_UNINSTALL_PLUGIN.
	 *
	 * @param string $plugin Plugin being deleted (folder/file.php).
	 */
	public static function uninstall( $plugin ) {
		if ( ! is_multisite() ) {
			self::uninstall_site( $plugin );
			return;
		}
		$sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $sites as $site ) {
			switch_to_blog( (int) $site );
			self::uninstall_site( $plugin );
			restore_current_blog();
		}
	}

	/**
	 * The same, on the current site.
	 *
	 * @param string $plugin Plugin being deleted.
	 */
	private static function uninstall_site( $plugin ) {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		foreach ( $active as $other ) {
			if ( $other !== $plugin && 0 === strpos( $other, 'blokbay-' ) && glob( WP_PLUGIN_DIR . '/' . dirname( $other ) . '/includes/class-blokbay-*-chat.php' ) ) {
				return;
			}
		}
		delete_option( self::OPTION );
	}
}
