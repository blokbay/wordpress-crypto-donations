<?php
/**
 * GiveWP payment gateway "Crypto (Blokbay)", built on the GiveWP Payment Gateway API: an offsite gateway for the visual form
 * builder (enqueueScript and formSettings) and for the option-based forms (getLegacyFormFieldMarkup). createPayment() creates the
 * Blokbay payment and returns RedirectOffsite; the signed webhook completes the donation. Loaded only from the
 * givewp_register_payment_gateway action.
 *
 * @package Blokbay_Donations
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

use Give\Donations\Models\Donation;
use Give\Framework\Http\Response\Types\RedirectResponse;
use Give\Framework\PaymentGateways\Commands\RedirectOffsite;
use Give\Framework\PaymentGateways\Exceptions\PaymentGatewayException;
use Give\Framework\PaymentGateways\PaymentGateway;

/**
 * Gateway "blokbay".
 */
class Blokbay_Give_Gateway extends PaymentGateway {

	/**
	 * Routes reachable only with a GiveWP route signature.
	 *
	 * @var string[]
	 */
	public $secureRouteMethods = array( 'blokbayReturn', 'blokbayCancel' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase -- property name defined by GiveWP.

	/**
	 * Gateway id.
	 *
	 * @return string
	 */
	public static function id(): string {
		return Blokbay_Donations_Give::GATEWAY;
	}

	/**
	 * Gateway id.
	 *
	 * @return string
	 */
	public function getId(): string { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- method defined by GiveWP.
		return self::id();
	}

	/**
	 * Name in the GiveWP settings.
	 *
	 * @return string
	 */
	public function getName(): string { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- method defined by GiveWP.
		return __( 'Crypto (Blokbay)', 'blokbay-crypto-donations' );
	}

	/**
	 * Label shown to the donor.
	 *
	 * @return string
	 */
	public function getPaymentMethodLabel(): string { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- method defined by GiveWP.
		return __( 'Crypto (USDT, USDC, ETH, BTC, SOL)', 'blokbay-crypto-donations' );
	}

	/**
	 * Script of the visual form builder forms (GiveWP 3.0+): registers the gateway with window.givewp.gateways.
	 *
	 * @param int $formId Form id.
	 */
	public function enqueueScript( int $formId ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid, WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- method defined by GiveWP.
		unset( $formId ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		wp_enqueue_script( 'blokbay-givewp-gateway', plugins_url( 'assets/js/givewp-gateway.js', BLOKBAY_DONATIONS_FILE ), array( 'react' ), BLOKBAY_DONATIONS_VERSION, true );
	}

	/**
	 * Settings given to the script (window.givewp gateway "settings").
	 *
	 * @param int $formId Form id.
	 * @return array
	 */
	public function formSettings( int $formId ): array { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid, WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- method defined by GiveWP.
		unset( $formId ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		return array(
			'message' => Blokbay_Donations_Give::description(),
			'ready'   => Blokbay_Donations_Settings::ready(),
		);
	}

	/**
	 * Fields of the option-based forms: an offsite gateway only needs a short text.
	 *
	 * @param int   $formId Form id.
	 * @param array $args   Arguments.
	 * @return string
	 */
	public function getLegacyFormFieldMarkup( int $formId, array $args ): string { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid, WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- method defined by GiveWP.
		unset( $formId, $args ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		return '<fieldset class="no-fields give-blokbay"><p>' . esc_html( Blokbay_Donations_Give::description() ) . '</p></fieldset>';
	}

	/**
	 * Creates the Blokbay payment and sends the donor to the payment page. The donation stays pending until the webhook.
	 *
	 * @param Donation $donation    Donation.
	 * @param array    $gatewayData Data from the form (successUrl and cancelUrl on visual builder forms).
	 * @return RedirectOffsite
	 * @throws PaymentGatewayException When the payment cannot be created.
	 */
	public function createPayment( Donation $donation, $gatewayData ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid, WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- method defined by GiveWP.
		$data    = is_array( $gatewayData ) ? $gatewayData : array(); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		$success = self::site_url( isset( $data['successUrl'] ) ? $data['successUrl'] : '', function_exists( 'give_get_success_page_uri' ) ? give_get_success_page_uri() : '' );
		$cancel  = self::site_url( isset( $data['cancelUrl'] ) ? $data['cancelUrl'] : '', function_exists( 'give_get_failed_transaction_uri' ) ? give_get_failed_transaction_uri() : '' );
		$return  = $this->generateSecureGatewayRouteUrl(
			'blokbayReturn',
			(int) $donation->id,
			array(
				'givewp-donation-id' => (int) $donation->id,
				'givewp-return-url'  => $success,
			)
		);
		$cancel  = $this->generateSecureGatewayRouteUrl(
			'blokbayCancel',
			(int) $donation->id,
			array(
				'givewp-donation-id' => (int) $donation->id,
				'givewp-return-url'  => $cancel,
			)
		);
		if ( ! Blokbay_Donations_API::supported( Blokbay_Donations_Give::currency( $donation ) ) ) {
			throw new PaymentGatewayException(
				/* translators: %s: list of accepted currencies. */
				sprintf( esc_html__( 'Crypto donations are available for amounts in %s.', 'blokbay-crypto-donations' ), esc_html( implode( ', ', array_keys( Blokbay_Donations_API::CURRENCIES ) ) ) )
			);
		}
		$give = Blokbay_Donations_Give::instance();
		$url  = $give->start_payment( $donation, $return, $cancel );
		if ( '' === $url && 'min' === $give->last_error ) {
			throw new PaymentGatewayException( esc_html( Blokbay_Donations_Button::min_text() ) );
		}
		if ( '' === $url ) {
			throw new PaymentGatewayException( esc_html__( 'The crypto payment could not be created. Please try again or choose another method.', 'blokbay-crypto-donations' ) );
		}
		return new RedirectOffsite( $url );
	}

	/**
	 * Address on this site: the value given by GiveWP (sometimes URL-encoded), else the fallback, else the home page.
	 *
	 * @param mixed  $url      Address.
	 * @param string $fallback Fallback address.
	 * @return string
	 */
	private static function site_url( $url, $fallback ) {
		$url = is_string( $url ) ? $url : '';
		if ( preg_match( '#^https?%3A#i', $url ) ) {
			$url = rawurldecode( $url );
		}
		$url = esc_url_raw( '' !== $url ? $url : (string) $fallback, array( 'https', 'http' ) );
		return wp_validate_redirect( $url, home_url( '/' ) );
	}

	/**
	 * Donor leaving the Blokbay payment page without paying (signed GiveWP route): the pending donation is cancelled, then the donor
	 * goes back to the form. A payment made later still completes it through the webhook.
	 *
	 * @param array $queryParams Query parameters.
	 * @return RedirectResponse
	 */
	protected function blokbayCancel( array $queryParams ): RedirectResponse { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid, WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- route method called by GiveWP.
		$params = $queryParams; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		$give   = Blokbay_Donations_Give::instance();
		$give->cancel( $give->load( isset( $params['givewp-donation-id'] ) ? absint( $params['givewp-donation-id'] ) : 0 ) );
		return new RedirectResponse( self::site_url( isset( $params['givewp-return-url'] ) ? $params['givewp-return-url'] : '', '' ) );
	}

	/**
	 * Return from the Blokbay payment page (signed GiveWP route): checks the payment status when the webhook is late, then sends
	 * the donor to the GiveWP receipt.
	 *
	 * @param array $queryParams Query parameters.
	 * @return RedirectResponse
	 */
	protected function blokbayReturn( array $queryParams ): RedirectResponse { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid, WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- route method called by GiveWP.
		$params = $queryParams; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
		$give   = Blokbay_Donations_Give::instance();
		$id     = isset( $params['givewp-donation-id'] ) ? absint( $params['givewp-donation-id'] ) : 0;
		$give->check_on_return( $give->load( $id ) );
		return new RedirectResponse( self::site_url( isset( $params['givewp-return-url'] ) ? $params['givewp-return-url'] : '', '' ) );
	}
}
