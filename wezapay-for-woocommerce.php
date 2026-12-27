<?php
/**
 * Plugin Name:          WezaPay for WooCommerce
 * Plugin URI:           https://wezapay.wezafiles.com/documentation/widgets
 * Description:          Accept Mobile Money payments (M-Pesa, Orange Money, Airtel Money, MTN MoMo, Moov Money) in WooCommerce with WezaPay.
 * Version:              1.1.1
 * Author:               WezaPay
 * Author URI:           https://wezapay.wezafiles.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          wezapay-for-woocommerce
 * Domain Path:          /languages
 * Requires at least:    6.0
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 7.0
 * WC tested up to:      11.3
 *
 * @package WezaPay_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WEZAPAY_WC_VERSION', '1.1.1' );
define( 'WEZAPAY_WC_FILE', __FILE__ );
define( 'WEZAPAY_WC_DIR', plugin_dir_path( __FILE__ ) );
define( 'WEZAPAY_WC_URL', plugin_dir_url( __FILE__ ) );

// Fonctions de signature pures (sans dépendance à WooCommerce).
require_once WEZAPAY_WC_DIR . 'includes/class-wezapay-signer.php';

/**
 * Déclare la compatibilité avec HPOS (tables de commandes personnalisées)
 * et avec le tunnel de commande en blocs.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WEZAPAY_WC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WEZAPAY_WC_FILE, true );
		}
	}
);

/**
 * Initialise le plugin une fois toutes les extensions chargées.
 */
function wezapay_wc_init() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		add_action( 'admin_notices', 'wezapay_wc_missing_woocommerce_notice' );
		return;
	}

	require_once WEZAPAY_WC_DIR . 'includes/class-wezapay-api.php';
	require_once WEZAPAY_WC_DIR . 'includes/class-wezapay-wc-gateway.php';

	add_filter( 'woocommerce_payment_gateways', 'wezapay_wc_add_gateway' );
	add_filter( 'plugin_action_links_' . plugin_basename( WEZAPAY_WC_FILE ), 'wezapay_wc_action_links' );

	// Vérification du paiement au retour du client sur la page de remerciement.
	add_action( 'template_redirect', 'wezapay_wc_maybe_verify_on_return' );
}
add_action( 'plugins_loaded', 'wezapay_wc_init', 11 );

/**
 * Message d'administration si WooCommerce est absent.
 */
function wezapay_wc_missing_woocommerce_notice() {
	echo '<div class="notice notice-error"><p>' . esc_html__( 'WezaPay for WooCommerce requires WooCommerce (version 7.0 or later) to be installed and active.', 'wezapay-for-woocommerce' ) . '</p></div>';
}

/**
 * Ajoute la passerelle WezaPay à la liste des moyens de paiement.
 *
 * @param array $gateways Passerelles existantes.
 * @return array
 */
function wezapay_wc_add_gateway( $gateways ) {
	$gateways[] = 'WezaPay_WC_Gateway';
	return $gateways;
}

/**
 * Lien « Réglages » dans la liste des extensions.
 *
 * @param array $links Liens existants.
 * @return array
 */
function wezapay_wc_action_links( $links ) {
	$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=wezapay' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'wezapay-for-woocommerce' ) . '</a>' );
	return $links;
}

/**
 * Retourne l'instance chargée de la passerelle WezaPay, ou null.
 *
 * @return WezaPay_WC_Gateway|null
 */
function wezapay_wc_gateway() {
	if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
		return null;
	}
	$gateways = WC()->payment_gateways()->payment_gateways();
	return ( isset( $gateways['wezapay'] ) && $gateways['wezapay'] instanceof WezaPay_WC_Gateway ) ? $gateways['wezapay'] : null;
}

/**
 * Au retour sur la page « Commande reçue », si la commande est encore en attente
 * et que WezaPay annonce un succès, on interroge l'API de vérification.
 * Les paramètres d'URL ne suffisent jamais à valider un paiement.
 */
function wezapay_wc_maybe_verify_on_return() {
	if ( ! function_exists( 'is_order_received_page' ) || ! is_order_received_page() ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- return from an external service; nothing is changed without a server-side check.
	if ( empty( $_GET['wezapay_status'] ) || 'success' !== sanitize_text_field( wp_unslash( $_GET['wezapay_status'] ) ) ) {
		return;
	}
	global $wp;
	$order_id  = isset( $wp->query_vars['order-received'] ) ? absint( $wp->query_vars['order-received'] ) : 0;
	$order_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
	// phpcs:enable
	if ( ! $order_id || '' === $order_key ) {
		return;
	}
	$order = wc_get_order( $order_id );
	if ( ! $order || ! hash_equals( $order->get_order_key(), $order_key ) ) {
		return;
	}
	if ( 'wezapay' !== $order->get_payment_method() || ! $order->has_status( array( 'pending', 'on-hold', 'failed' ) ) ) {
		return;
	}
	$gateway = wezapay_wc_gateway();
	if ( $gateway ) {
		$gateway->verify_order_payment( $order );
	}
}

/**
 * Prise en charge du paiement en blocs (Cart/Checkout Blocks).
 */
add_action(
	'woocommerce_blocks_loaded',
	function () {
		if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			return;
		}
		require_once WEZAPAY_WC_DIR . 'includes/class-wezapay-blocks.php';
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			function ( $registry ) {
				$registry->register( new WezaPay_Blocks_Payment_Method() );
			}
		);
	}
);
