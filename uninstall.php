<?php
/**
 * Désinstallation de WezaPay pour WooCommerce : suppression des réglages.
 *
 * Les méta-données des commandes (_wezapay_*) sont conservées : elles font
 * partie de l'historique comptable de la boutique.
 *
 * @package WezaPay_For_WooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'woocommerce_wezapay_settings' );
