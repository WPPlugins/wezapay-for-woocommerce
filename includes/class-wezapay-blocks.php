<?php
/**
 * Intégration de WezaPay au tunnel de commande en blocs (Cart/Checkout Blocks).
 *
 * @package WezaPay_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Moyen de paiement WezaPay pour les blocs.
 */
final class WezaPay_Blocks_Payment_Method extends AbstractPaymentMethodType {

	/**
	 * Nom du moyen de paiement (identique à l'id de la passerelle).
	 *
	 * @var string
	 */
	protected $name = 'wezapay';

	/**
	 * Charge les réglages de la passerelle.
	 */
	public function initialize() {
		$this->settings = get_option( 'woocommerce_wezapay_settings', array() );
	}

	/**
	 * Le moyen de paiement est-il actif ?
	 *
	 * @return bool
	 */
	public function is_active() {
		$gateway = function_exists( 'wezapay_wc_gateway' ) ? wezapay_wc_gateway() : null;
		return $gateway ? $gateway->is_available() : false;
	}

	/**
	 * Script JS du moyen de paiement.
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		wp_register_script(
			'wezapay-blocks',
			WEZAPAY_WC_URL . 'assets/js/wezapay-blocks.js',
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ),
			WEZAPAY_WC_VERSION,
			true
		);
		return array( 'wezapay-blocks' );
	}

	/**
	 * Données transmises au script (lisibles via wcSettings.getSetting('wezapay_data')).
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		$gateway = function_exists( 'wezapay_wc_gateway' ) ? wezapay_wc_gateway() : null;
		return array(
			'title'       => $gateway ? $gateway->get_title() : $this->get_setting( 'title', __( 'Mobile Money (WezaPay)', 'wezapay-for-woocommerce' ) ),
			'description' => $gateway ? $gateway->get_description() : $this->get_setting( 'description', '' ),
			'supports'    => $gateway ? array_values( array_filter( $gateway->supports, array( $gateway, 'supports' ) ) ) : array( 'products' ),
		);
	}
}
