<?php
/**
 * Client HTTP pour l'API WezaPay (création et vérification des commandes).
 *
 * @package WezaPay_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Appels serveur à serveur vers WezaPay.
 */
class WezaPay_API {

	/**
	 * Adresse de base par défaut du service.
	 */
	const DEFAULT_BASE_URL = 'https://appwezapay.wezafiles.com';

	/**
	 * Identifiant marchand (slug de la Page Pro).
	 *
	 * @var string
	 */
	protected $merchant;

	/**
	 * Fonction de journalisation (reçoit niveau et message).
	 *
	 * @var callable|null
	 */
	protected $logger;

	/**
	 * Constructeur.
	 *
	 * @param string        $merchant Identifiant marchand.
	 * @param callable|null $logger   Journalisation facultative.
	 */
	public function __construct( $merchant, $logger = null ) {
		$this->merchant = (string) $merchant;
		$this->logger   = $logger;
	}

	/**
	 * Adresse de base (modifiable par le filtre « wezapay_wc_api_base_url »).
	 *
	 * @return string
	 */
	public static function base_url() {
		return untrailingslashit( apply_filters( 'wezapay_wc_api_base_url', self::DEFAULT_BASE_URL ) );
	}

	/**
	 * Crée (ou rouvre) une commande WezaPay à partir d'un jeton signé.
	 *
	 * @param string $token Jeton signé.
	 * @return array|WP_Error Tableau « data » de la réponse, ou erreur.
	 */
	public function create_checkout_session( $token ) {
		$response = wp_remote_post(
			self::base_url() . '/api/widget/v1/checkout-sessions',
			array(
				'timeout' => 30,
				'headers' => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode( array( 'token' => $token ) ),
			)
		);
		return $this->parse_response( $response, 'create' );
	}

	/**
	 * Récupère une commande WezaPay par son identifiant cs_….
	 *
	 * @param string $session_id Identifiant de la commande.
	 * @param string $key        Clé live ou test (mot de passe HTTP Basic).
	 * @return array|WP_Error
	 */
	public function get_checkout_session( $session_id, $key ) {
		return $this->authenticated_get( '/api/widget/v1/checkout-sessions/' . rawurlencode( $session_id ), $key );
	}

	/**
	 * Récupère une commande WezaPay par la référence du marchand.
	 *
	 * @param string $reference Référence (ex. WC-123).
	 * @param string $key       Clé live ou test.
	 * @return array|WP_Error
	 */
	public function find_checkout_session_by_reference( $reference, $key ) {
		return $this->authenticated_get( '/api/widget/v1/checkout-sessions?reference=' . rawurlencode( $reference ), $key );
	}

	/**
	 * Requête GET authentifiée (HTTP Basic : merchant / clé).
	 *
	 * @param string $path Chemin de l'API.
	 * @param string $key  Clé secrète.
	 * @return array|WP_Error
	 */
	protected function authenticated_get( $path, $key ) {
		$response = wp_remote_get(
			self::base_url() . $path,
			array(
				'timeout' => 20,
				'headers' => array(
					'Accept'        => 'application/json',
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication header.
					'Authorization' => 'Basic ' . base64_encode( $this->merchant . ':' . $key ),
				),
			)
		);
		return $this->parse_response( $response, 'verify' );
	}

	/**
	 * Transforme la réponse HTTP en données ou en WP_Error avec un message lisible.
	 *
	 * @param array|WP_Error $response Réponse de wp_remote_*.
	 * @param string         $context  « create » ou « verify ».
	 * @return array|WP_Error
	 */
	protected function parse_response( $response, $context ) {
		if ( is_wp_error( $response ) ) {
			$this->log( 'error', sprintf( 'Network error (%s): %s', $context, $response->get_error_message() ) );
			return new WP_Error( 'wezapay_network', __( 'WezaPay cannot be reached right now. Please try again in a moment.', 'wezapay-for-woocommerce' ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 200 && $code < 300 && is_array( $body ) && isset( $body['data'] ) && is_array( $body['data'] ) ) {
			return $body['data'];
		}

		$message = $this->extract_message( $body );
		$this->log( 'error', sprintf( 'WezaPay response %d (%s): %s', $code, $context, $message ? $message : '(empty)' ) );

		switch ( $code ) {
			case 401:
				return new WP_Error( 'wezapay_unauthorized', __( 'Invalid WezaPay merchant ID or key.', 'wezapay-for-woocommerce' ) );
			case 404:
				return new WP_Error( 'wezapay_not_found', __( 'WezaPay checkout not found.', 'wezapay-for-woocommerce' ) );
			case 422:
				if ( $this->is_amount_conflict( $message ) ) {
					return new WP_Error( 'wezapay_amount_conflict', $message );
				}
				return new WP_Error(
					'wezapay_invalid',
					$message ? $message : __( 'WezaPay rejected the checkout (invalid data).', 'wezapay-for-woocommerce' )
				);
			case 429:
				return new WP_Error( 'wezapay_rate_limited', __( 'Too many payment attempts in a short time. Please try again in a minute.', 'wezapay-for-woocommerce' ) );
			default:
				return new WP_Error( 'wezapay_http_' . $code, __( 'WezaPay is temporarily unavailable. Please try again in a moment.', 'wezapay-for-woocommerce' ) );
		}
	}

	/**
	 * Assemble un message lisible à partir d'une erreur de validation Laravel.
	 *
	 * @param mixed $body Corps JSON décodé.
	 * @return string
	 */
	protected function extract_message( $body ) {
		if ( ! is_array( $body ) ) {
			return '';
		}
		$messages = array();
		if ( ! empty( $body['errors'] ) && is_array( $body['errors'] ) ) {
			foreach ( $body['errors'] as $field_errors ) {
				foreach ( (array) $field_errors as $error ) {
					if ( is_string( $error ) && '' !== $error ) {
						$messages[] = $error;
					}
				}
			}
		}
		if ( empty( $messages ) && ! empty( $body['message'] ) && is_string( $body['message'] ) ) {
			$messages[] = $body['message'];
		}
		return implode( ' ', array_unique( $messages ) );
	}

	/**
	 * La référence a-t-elle déjà servi pour un autre montant ?
	 *
	 * @param string $message Message d'erreur.
	 * @return bool
	 */
	protected function is_amount_conflict( $message ) {
		$message = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $message ) : strtolower( (string) $message );
		foreach ( array( 'autre montant', 'another amount', 'different amount' ) as $needle ) {
			if ( false !== strpos( $message, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Journalise via la fonction fournie (jamais de clé dans les messages).
	 *
	 * @param string $level   Niveau.
	 * @param string $message Message.
	 */
	protected function log( $level, $message ) {
		if ( is_callable( $this->logger ) ) {
			call_user_func( $this->logger, $level, $message );
		}
	}
}
