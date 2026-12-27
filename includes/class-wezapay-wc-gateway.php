<?php
/**
 * Passerelle de paiement WezaPay (Mobile Money) pour WooCommerce.
 *
 * @package WezaPay_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Passerelle WezaPay.
 */
class WezaPay_WC_Gateway extends WC_Payment_Gateway {

	/**
	 * Devises acceptées par WezaPay (RDC : CDF/USD ; Côte d'Ivoire et Bénin : XOF).
	 */
	const SUPPORTED_CURRENCIES = array( 'CDF', 'USD', 'XOF' );

	/**
	 * Identifiant marchand.
	 *
	 * @var string
	 */
	public $merchant;

	/**
	 * Clé live (whsec_…).
	 *
	 * @var string
	 */
	protected $live_key;

	/**
	 * Clé test (whsec_test_…).
	 *
	 * @var string
	 */
	protected $test_key;

	/**
	 * Mode test actif ?
	 *
	 * @var bool
	 */
	public $testmode;

	/**
	 * Journalisation active ?
	 *
	 * @var bool
	 */
	public $logging;

	/**
	 * Constructeur.
	 */
	public function __construct() {
		$this->id                 = 'wezapay';
		$this->has_fields         = false;
		$this->method_title       = __( 'WezaPay (Mobile Money)', 'wezapay-for-woocommerce' );
		$this->method_description = __( 'Mobile Money payments through WezaPay: M-Pesa, Orange Money, Airtel Money, MTN MoMo, Moov Money. The customer is redirected to the secure WezaPay payment page.', 'wezapay-for-woocommerce' );
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );
		$this->merchant    = trim( (string) $this->get_option( 'merchant' ) );
		$this->live_key    = trim( (string) $this->get_option( 'live_key' ) );
		$this->test_key    = trim( (string) $this->get_option( 'test_key' ) );
		$this->testmode    = 'yes' === $this->get_option( 'testmode' );
		$this->logging     = 'yes' === $this->get_option( 'logging' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_api_wezapay', array( $this, 'handle_callback' ) );
	}

	/**
	 * Champs de réglage.
	 */
	public function init_form_fields() {
		$callback_url = WC()->api_request_url( 'wezapay' );

		$this->form_fields = array(
			'enabled'       => array(
				'title'   => __( 'Enable / disable', 'wezapay-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable WezaPay Mobile Money payments', 'wezapay-for-woocommerce' ),
				'default' => 'no',
			),
			'title'         => array(
				'title'       => __( 'Title', 'wezapay-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Payment method name shown to the customer at checkout.', 'wezapay-for-woocommerce' ),
				'default'     => __( 'Mobile Money (WezaPay)', 'wezapay-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'description'   => array(
				'title'       => __( 'Description', 'wezapay-for-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Text shown below the payment method.', 'wezapay-for-woocommerce' ),
				'default'     => __( 'Pay with M-Pesa, Orange Money, Airtel Money, MTN MoMo or Moov Money.', 'wezapay-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'account'       => array(
				'title'       => __( 'WezaPay account', 'wezapay-for-woocommerce' ),
				'type'        => 'title',
				'description' => __( 'You will find these details in your WezaPay dashboard, on the "Widgets" page.', 'wezapay-for-woocommerce' ),
			),
			'merchant'      => array(
				'title'       => __( 'Merchant ID', 'wezapay-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'The slug of your WezaPay Pro Page, for example "boutique-ruth".', 'wezapay-for-woocommerce' ),
				'default'     => '',
				'placeholder' => 'boutique-ruth',
			),
			'live_key'      => array(
				'title'       => __( 'Live key', 'wezapay-for-woocommerce' ),
				'type'        => 'password',
				'description' => __( 'Starts with "whsec_". Used for real payments. Never share it.', 'wezapay-for-woocommerce' ),
				'default'     => '',
				'placeholder' => 'whsec_…',
			),
			'test_key'      => array(
				'title'       => __( 'Test key', 'wezapay-for-woocommerce' ),
				'type'        => 'password',
				'description' => __( 'Starts with "whsec_test_". Used for simulated payments in test mode.', 'wezapay-for-woocommerce' ),
				'default'     => '',
				'placeholder' => 'whsec_test_…',
			),
			'testmode'      => array(
				'title'       => __( 'Test mode', 'wezapay-for-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Enable test mode (simulated payments, no money is charged)', 'wezapay-for-woocommerce' ),
				'description' => __( 'In test mode, orders are signed with the test key. Turn it off before accepting real payments.', 'wezapay-for-woocommerce' ),
				'default'     => 'no',
			),
			'logging'       => array(
				'title'       => __( 'Logging', 'wezapay-for-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Log events in the WooCommerce logs (source "wezapay")', 'wezapay-for-woocommerce' ),
				'description' => __( 'Useful for troubleshooting. Secret keys are never logged. Logs: WooCommerce › Status › Logs.', 'wezapay-for-woocommerce' ),
				'default'     => 'no',
			),
			'callback_info' => array(
				'title'       => __( 'Callback URL', 'wezapay-for-woocommerce' ),
				'type'        => 'title',
				'description' => sprintf(
					/* translators: %s: callback URL. */
					__( 'Copy this URL into your WezaPay dashboard ("Widgets" page, "Adresse de callback" field):<br><code style="user-select:all">%s</code><br>WezaPay sends a signed payment notification to this URL: it is what finally confirms the payment and moves the order to "Processing". The URL must use https.', 'wezapay-for-woocommerce' ),
					esc_html( $callback_url )
				),
			),
		);
	}

	/**
	 * Nettoie la clé live et avertit si le préfixe semble incorrect.
	 *
	 * @param string $key   Clé du champ.
	 * @param string $value Valeur saisie.
	 * @return string
	 */
	public function validate_live_key_field( $key, $value ) {
		$value = trim( (string) $value );
		if ( '' !== $value && ( 0 !== strpos( $value, 'whsec_' ) || 0 === strpos( $value, 'whsec_test_' ) ) ) {
			WC_Admin_Settings::add_error( __( 'The live key should start with "whsec_" (not "whsec_test_"). Please check it.', 'wezapay-for-woocommerce' ) );
		}
		return $value;
	}

	/**
	 * Nettoie la clé test et avertit si le préfixe semble incorrect.
	 *
	 * @param string $key   Clé du champ.
	 * @param string $value Valeur saisie.
	 * @return string
	 */
	public function validate_test_key_field( $key, $value ) {
		$value = trim( (string) $value );
		if ( '' !== $value && 0 !== strpos( $value, 'whsec_test_' ) ) {
			WC_Admin_Settings::add_error( __( 'The test key should start with "whsec_test_". Please check it.', 'wezapay-for-woocommerce' ) );
		}
		return $value;
	}

	/**
	 * Description affichée au client (avec mention du mode test).
	 *
	 * @return string
	 */
	public function get_description() {
		$description = parent::get_description();
		if ( $this->testmode ) {
			$description = trim( $description . ' ' . __( '(TEST MODE: simulated payment, no money will be charged.)', 'wezapay-for-woocommerce' ) );
		}
		return $description;
	}

	/**
	 * La passerelle n'est proposée que si elle est configurée pour le mode actif.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( ! parent::is_available() ) {
			return false;
		}
		return '' !== $this->merchant && '' !== $this->get_key( ! $this->testmode );
	}

	/**
	 * Clé à utiliser selon le mode.
	 *
	 * @param bool $livemode true pour la clé live, false pour la clé test.
	 * @return string
	 */
	protected function get_key( $livemode ) {
		return $livemode ? $this->live_key : $this->test_key;
	}

	/**
	 * Client API.
	 *
	 * @return WezaPay_API
	 */
	protected function api() {
		return new WezaPay_API( $this->merchant, array( $this, 'log' ) );
	}

	/**
	 * Journalisation (si activée). Ne jamais y passer de clé.
	 *
	 * @param string $level   Niveau (info, error…).
	 * @param string $message Message.
	 */
	public function log( $level, $message ) {
		if ( ! $this->logging || ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		wc_get_logger()->log( $level, $message, array( 'source' => 'wezapay' ) );
	}

	/*
	|--------------------------------------------------------------------------
	| Création du paiement
	|--------------------------------------------------------------------------
	*/

	/**
	 * Crée la commande WezaPay et redirige le client vers la page de paiement.
	 *
	 * @param int $order_id Identifiant de la commande.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wc_add_notice( __( 'Order not found. Please try again.', 'wezapay-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$currency = strtoupper( $order->get_currency() );
		if ( ! in_array( $currency, self::SUPPORTED_CURRENCIES, true ) ) {
			wc_add_notice(
				sprintf(
					/* translators: 1: order currency, 2: accepted currencies. */
					__( 'WezaPay Mobile Money does not accept the %1$s currency. Accepted currencies: %2$s. Please choose another payment method.', 'wezapay-for-woocommerce' ),
					$currency,
					implode( ', ', self::SUPPORTED_CURRENCIES )
				),
				'error'
			);
			return array( 'result' => 'failure' );
		}

		$livemode = ! $this->testmode;
		$key      = $this->get_key( $livemode );
		if ( '' === $this->merchant || '' === $key ) {
			$this->log( 'error', 'Gateway not configured: merchant ID or key missing.' );
			wc_add_notice( __( 'Mobile Money payment is temporarily unavailable. Please choose another payment method.', 'wezapay-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$amount = WezaPay_Signer::format_amount( $order->get_total(), $currency );
		if ( (float) $amount <= 0 ) {
			wc_add_notice( __( 'The order amount is invalid.', 'wezapay-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		// Même référence pour une nouvelle tentative : WezaPay rouvre alors la même commande.
		$reference = (string) $order->get_meta( '_wezapay_reference' );
		if ( ! $this->reference_belongs_to_order( $reference, $order ) ) {
			$reference = 'WC-' . $order->get_id();
		}

		$session = $this->create_session( $order, $reference, $amount, $currency, $key );

		if ( is_wp_error( $session ) && 'wezapay_amount_conflict' === $session->get_error_code() ) {
			// La référence a déjà servi pour un autre montant (commande modifiée) : nouvelle référence.
			$reference = 'WC-' . $order->get_id() . '-' . time();
			$this->log( 'info', sprintf( 'Order %d: reference already used for another amount, retrying with %s.', $order->get_id(), $reference ) );
			$session = $this->create_session( $order, $reference, $amount, $currency, $key );
		}

		if ( is_wp_error( $session ) ) {
			wc_add_notice( $this->customer_error_message( $session ), 'error' );
			$order->add_order_note(
				sprintf(
					/* translators: %s: error message. */
					__( 'WezaPay: the payment could not be created (%s).', 'wezapay-for-woocommerce' ),
					$session->get_error_message()
				)
			);
			return array( 'result' => 'failure' );
		}

		$url = isset( $session['url'] ) ? (string) $session['url'] : '';
		if ( ! $this->is_trusted_checkout_url( $url ) ) {
			$this->log( 'error', sprintf( 'Order %d: unexpected payment URL received from WezaPay.', $order->get_id() ) );
			wc_add_notice( __( 'Unexpected response from WezaPay. Please try again.', 'wezapay-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$order->update_meta_data( '_wezapay_checkout_id', isset( $session['id'] ) ? sanitize_text_field( $session['id'] ) : '' );
		$order->update_meta_data( '_wezapay_reference', $reference );
		$order->update_meta_data( '_wezapay_livemode', $livemode ? 'yes' : 'no' );
		$order->update_meta_data( '_wezapay_amount', $amount );
		$order->update_meta_data( '_wezapay_currency', $currency );

		$note = sprintf(
			/* translators: 1: WezaPay checkout ID, 2: reference. */
			__( 'WezaPay: customer redirected to the payment page (checkout %1$s, reference %2$s).', 'wezapay-for-woocommerce' ),
			isset( $session['id'] ) ? $session['id'] : '?',
			$reference
		);
		if ( ! $livemode ) {
			$note .= ' ' . __( '[TEST MODE]', 'wezapay-for-woocommerce' );
		}

		if ( $order->has_status( 'pending' ) ) {
			$order->add_order_note( $note );
			$order->save();
		} else {
			$order->update_status( 'pending', $note ); // update_status enregistre la commande.
		}

		$this->log( 'info', sprintf( 'Order %d: checkout %s created (%s %s, %s).', $order->get_id(), isset( $session['id'] ) ? $session['id'] : '?', $amount, $currency, $livemode ? 'live' : 'test' ) );

		return array(
			'result'   => 'success',
			'redirect' => $url,
		);
	}

	/**
	 * Signe le jeton puis crée la commande WezaPay.
	 *
	 * @param WC_Order $order     Commande.
	 * @param string   $reference Référence unique.
	 * @param string   $amount    Montant formaté.
	 * @param string   $currency  Devise.
	 * @param string   $key       Clé de signature.
	 * @return array|WP_Error
	 */
	protected function create_session( $order, $reference, $amount, $currency, $key ) {
		$payload = array(
			'merchant'    => $this->merchant,
			'amount'      => $amount,
			'currency'    => $currency,
			'reference'   => $reference,
			'description' => $this->order_description( $order ),
			'metadata'    => array(
				'order_id'  => $order->get_id(),
				'order_key' => $order->get_order_key(),
				'site'      => home_url( '/' ),
			),
		);

		// return_url uniquement si le site est en https (exigence WezaPay).
		$return_url = $order->get_checkout_order_received_url();
		if ( 0 === strpos( $return_url, 'https://' ) ) {
			$payload['return_url'] = $return_url;
		}

		$customer = array_filter(
			array(
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
				'phone'      => $order->get_billing_phone(),
			),
			'strlen'
		);
		if ( ! empty( $customer ) ) {
			$payload['customer'] = $customer;
		}

		$payload = apply_filters( 'wezapay_wc_token_payload', $payload, $order );

		try {
			$token = WezaPay_Signer::sign_token( $payload, $key );
		} catch ( Exception $e ) {
			$this->log( 'error', 'Could not sign the token: ' . $e->getMessage() );
			return new WP_Error( 'wezapay_token', __( 'The payment could not be prepared.', 'wezapay-for-woocommerce' ) );
		}

		return $this->api()->create_checkout_session( $token );
	}

	/**
	 * Description courte de la commande (160 caractères maximum).
	 *
	 * @param WC_Order $order Commande.
	 * @return string
	 */
	protected function order_description( $order ) {
		$text = sprintf(
			/* translators: 1: order number, 2: site name. */
			__( 'Order #%1$s – %2$s', 'wezapay-for-woocommerce' ),
			$order->get_order_number(),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
		);
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 160 ) : substr( $text, 0, 160 );
	}

	/**
	 * Message d'erreur affiché au client.
	 *
	 * @param WP_Error $error Erreur.
	 * @return string
	 */
	protected function customer_error_message( $error ) {
		$message = $error->get_error_message();
		if ( in_array( $error->get_error_code(), array( 'wezapay_invalid', 'wezapay_amount_conflict' ), true ) ) {
			return sprintf(
				/* translators: %s: message returned by WezaPay. */
				__( 'The Mobile Money payment could not be started: %s', 'wezapay-for-woocommerce' ),
				$message
			);
		}
		if ( 'wezapay_unauthorized' === $error->get_error_code() ) {
			return __( 'Mobile Money payment is temporarily unavailable. Please choose another payment method.', 'wezapay-for-woocommerce' );
		}
		return $message;
	}

	/**
	 * L'adresse de paiement renvoyée appartient-elle bien à WezaPay ?
	 *
	 * @param string $url Adresse.
	 * @return bool
	 */
	protected function is_trusted_checkout_url( $url ) {
		$expected_host = wp_parse_url( WezaPay_API::base_url(), PHP_URL_HOST );
		return 0 === strpos( $url, 'https://' ) && wp_parse_url( $url, PHP_URL_HOST ) === $expected_host;
	}

	/**
	 * La référence WezaPay correspond-elle à cette commande ?
	 * Accepte la référence enregistrée, « WC-{id} » et « WC-{id}-{timestamp} ».
	 *
	 * @param string   $reference Référence.
	 * @param WC_Order $order     Commande.
	 * @return bool
	 */
	protected function reference_belongs_to_order( $reference, $order ) {
		if ( ! is_string( $reference ) || '' === $reference ) {
			return false;
		}
		$stored = (string) $order->get_meta( '_wezapay_reference' );
		if ( '' !== $stored && hash_equals( $stored, $reference ) ) {
			return true;
		}
		return 1 === preg_match( '/^WC-' . (int) $order->get_id() . '(-\d+)?$/', $reference );
	}

	/*
	|--------------------------------------------------------------------------
	| Confirmation du paiement
	|--------------------------------------------------------------------------
	*/

	/**
	 * Réception du callback signé envoyé par WezaPay (/wc-api/wezapay/).
	 */
	public function handle_callback() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- raw request body is required to verify the HMAC signature.
		$raw_body  = (string) file_get_contents( 'php://input' );
		$signature = isset( $_SERVER['HTTP_X_WEZAPAY_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WEZAPAY_SIGNATURE'] ) ) : '';
		$delivery  = isset( $_SERVER['HTTP_X_WEZAPAY_DELIVERY'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WEZAPAY_DELIVERY'] ) ) : '';

		$payload = json_decode( $raw_body, true );
		if ( ! is_array( $payload ) ) {
			$this->log( 'error', 'Callback: invalid JSON body.' );
			$this->respond( 400, array( 'error' => 'invalid_json' ) );
		}

		// Le champ livemode (non encore authentifié) sert seulement à choisir la clé ;
		// une fausse valeur ferait échouer la signature.
		$livemode = ! ( array_key_exists( 'livemode', $payload ) && false === $payload['livemode'] );
		if ( ! WezaPay_Signer::verify_signature( $raw_body, $signature, $this->get_key( $livemode ) ) ) {
			$this->log( 'error', sprintf( 'Callback %s: invalid or expired signature (%s).', $delivery, $livemode ? 'live' : 'test' ) );
			$this->respond( 401, array( 'error' => 'invalid_signature' ) );
		}

		// Signature vérifiée sur le corps brut : chaque texte reçu est ensuite nettoyé avant tout usage (journal, commande).
		$payload = map_deep( $payload, array( $this, 'sanitize_callback_value' ) );

		$event = isset( $payload['event'] ) ? (string) $payload['event'] : '';
		$data  = isset( $payload['data'] ) && is_array( $payload['data'] ) ? $payload['data'] : array();
		if ( 'payment.succeeded' !== $event || ( isset( $data['status'] ) && 'succeeded' !== $data['status'] ) ) {
			$this->log( 'info', sprintf( 'Callback %s: event "%s" ignored.', $delivery, $event ) );
			$this->respond( 200, array( 'received' => true, 'ignored' => 'event' ) );
		}

		$order = $this->find_order_from_callback( $data );
		if ( ! $order ) {
			$this->log( 'error', sprintf( 'Callback %s: order not found or reference mismatch.', $delivery ) );
			$this->respond( 200, array( 'received' => true, 'ignored' => 'order_not_found' ) );
		}

		if ( $order->is_paid() ) {
			$this->respond( 200, array( 'received' => true, 'status' => 'already_paid' ) );
		}

		if ( ! $livemode && ! $this->testmode ) {
			$order->add_order_note( __( 'WezaPay: TEST payment notification received while test mode is off. Order NOT confirmed.', 'wezapay-for-woocommerce' ) );
			$this->respond( 200, array( 'received' => true, 'ignored' => 'test_payment_in_live_mode' ) );
		}

		if ( ! $this->amount_and_currency_match( $order, isset( $data['amount'] ) ? $data['amount'] : null, isset( $data['currency'] ) ? $data['currency'] : null ) ) {
			$order->update_status(
				'on-hold',
				sprintf(
					/* translators: 1: amount received, 2: currency received. */
					__( 'WezaPay: payment received (%1$s %2$s) but the amount or currency does not match the order. Manual check required.', 'wezapay-for-woocommerce' ),
					isset( $data['amount'] ) ? sanitize_text_field( (string) $data['amount'] ) : '?',
					isset( $data['currency'] ) ? sanitize_text_field( (string) $data['currency'] ) : '?'
				)
			);
			$this->respond( 200, array( 'received' => true, 'status' => 'amount_mismatch' ) );
		}

		$payer = '';
		if ( isset( $data['payer'] ) && is_array( $data['payer'] ) ) {
			$payer = trim( ( isset( $data['payer']['name'] ) ? $data['payer']['name'] : '' ) . ' ' . ( isset( $data['payer']['phone'] ) ? $data['payer']['phone'] : '' ) );
		}

		$this->complete_order(
			$order,
			isset( $data['reference'] ) ? (string) $data['reference'] : '',
			$livemode,
			__( 'signed callback', 'wezapay-for-woocommerce' ),
			$payer
		);

		$this->respond( 200, array( 'received' => true, 'status' => 'paid' ) );
	}

	/**
	 * Nettoie une valeur texte du callback (les nombres et booléens sont gardés tels quels).
	 *
	 * @param mixed $value Valeur reçue.
	 * @return mixed
	 */
	public function sanitize_callback_value( $value ) {
		return is_string( $value ) ? sanitize_text_field( $value ) : $value;
	}

	/**
	 * Retrouve la commande d'un callback : metadata.order_id (ou référence),
	 * puis contrôle de merchant_reference et de la clé de commande.
	 *
	 * @param array $data Bloc « data » du callback.
	 * @return WC_Order|null
	 */
	protected function find_order_from_callback( array $data ) {
		$metadata  = isset( $data['metadata'] ) && is_array( $data['metadata'] ) ? $data['metadata'] : array();
		$reference = isset( $data['merchant_reference'] ) ? (string) $data['merchant_reference'] : '';

		$order_id = isset( $metadata['order_id'] ) ? absint( $metadata['order_id'] ) : 0;
		if ( ! $order_id && preg_match( '/^WC-(\d+)(-\d+)?$/', $reference, $matches ) ) {
			$order_id = absint( $matches[1] );
		}

		$order = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! $order || 'wezapay' !== $order->get_payment_method() ) {
			return null;
		}
		if ( ! $this->reference_belongs_to_order( $reference, $order ) ) {
			return null;
		}
		if ( isset( $metadata['order_key'] ) && ! hash_equals( $order->get_order_key(), (string) $metadata['order_key'] ) ) {
			return null;
		}
		return $order;
	}

	/**
	 * Vérifie le paiement auprès de l'API WezaPay (retour du client sur le site).
	 *
	 * @param WC_Order $order Commande.
	 * @return bool true si la commande est payée.
	 */
	public function verify_order_payment( $order ) {
		$stored_mode = (string) $order->get_meta( '_wezapay_livemode' );
		$livemode    = '' === $stored_mode ? ! $this->testmode : ( 'yes' === $stored_mode );
		$key         = $this->get_key( $livemode );
		if ( '' === $this->merchant || '' === $key ) {
			return false;
		}

		$checkout_id = (string) $order->get_meta( '_wezapay_checkout_id' );
		$reference   = (string) $order->get_meta( '_wezapay_reference' );
		if ( '' !== $checkout_id ) {
			$session = $this->api()->get_checkout_session( $checkout_id, $key );
		} elseif ( '' !== $reference ) {
			$session = $this->api()->find_checkout_session_by_reference( $reference, $key );
		} else {
			return false;
		}

		if ( is_wp_error( $session ) ) {
			$this->log( 'error', sprintf( 'Order %d: verification failed: %s', $order->get_id(), $session->get_error_message() ) );
			return false;
		}

		$status         = isset( $session['status'] ) ? $session['status'] : '';
		$payment        = isset( $session['payment'] ) && is_array( $session['payment'] ) ? $session['payment'] : array();
		$payment_status = isset( $payment['status'] ) ? $payment['status'] : '';
		$session_live   = isset( $session['livemode'] ) ? (bool) $session['livemode'] : null;

		if ( 'paid' !== $status || 'succeeded' !== $payment_status ) {
			$this->log( 'info', sprintf( 'Order %d: verification status %s / payment %s, nothing to do.', $order->get_id(), $status, $payment_status ? $payment_status : '-' ) );
			return false;
		}
		if ( $session_live !== $livemode || ! $this->reference_belongs_to_order( isset( $session['reference'] ) ? (string) $session['reference'] : '', $order ) ) {
			$this->log( 'error', sprintf( 'Order %d: verification mode or reference mismatch.', $order->get_id() ) );
			return false;
		}
		if ( ! $livemode && ! $this->testmode ) {
			$this->log( 'error', sprintf( 'Order %d: test payment ignored during verification (test mode is off).', $order->get_id() ) );
			return false;
		}
		if ( ! $this->amount_and_currency_match( $order, isset( $session['amount'] ) ? $session['amount'] : null, isset( $session['currency'] ) ? $session['currency'] : null ) ) {
			if ( ! $order->has_status( 'on-hold' ) ) {
				$order->update_status( 'on-hold', __( 'WezaPay: payment confirmed by the API but the amount or currency does not match the order. Manual check required.', 'wezapay-for-woocommerce' ) );
			}
			return false;
		}

		// Relit la commande : le callback a pu la valider entre-temps.
		$fresh = wc_get_order( $order->get_id() );
		if ( $fresh && $fresh->is_paid() ) {
			return true;
		}

		$this->complete_order(
			$fresh ? $fresh : $order,
			isset( $payment['reference'] ) ? (string) $payment['reference'] : '',
			$livemode,
			__( 'verification API', 'wezapay-for-woocommerce' ),
			''
		);
		return true;
	}

	/**
	 * Le montant et la devise payés correspondent-ils à la commande ?
	 *
	 * @param WC_Order $order    Commande.
	 * @param mixed    $amount   Montant payé.
	 * @param mixed    $currency Devise payée.
	 * @return bool
	 */
	protected function amount_and_currency_match( $order, $amount, $currency ) {
		$order_currency = strtoupper( $order->get_currency() );
		if ( ! is_string( $currency ) || strtoupper( $currency ) !== $order_currency ) {
			return false;
		}
		$expected = WezaPay_Signer::format_amount( $order->get_total(), $order_currency );
		return WezaPay_Signer::amounts_match( $amount, $expected );
	}

	/**
	 * Marque la commande comme payée et ajoute une note.
	 *
	 * @param WC_Order $order             Commande.
	 * @param string   $payment_reference Référence du paiement WezaPay (WZ-…).
	 * @param bool     $livemode          Paiement réel (true) ou de test (false).
	 * @param string   $source            Origine de la confirmation.
	 * @param string   $payer             Nom / téléphone du payeur.
	 */
	protected function complete_order( $order, $payment_reference, $livemode, $source, $payer ) {
		$payment_reference = sanitize_text_field( $payment_reference );
		$order->update_meta_data( '_wezapay_payment_reference', $payment_reference );
		$order->update_meta_data( '_wezapay_paid_livemode', $livemode ? 'yes' : 'no' );
		$order->payment_complete( $payment_reference );

		$note = sprintf(
			/* translators: 1: payment reference, 2: confirmation source. */
			__( 'WezaPay Mobile Money payment confirmed (reference %1$s, via %2$s).', 'wezapay-for-woocommerce' ),
			$payment_reference ? $payment_reference : '?',
			$source
		);
		if ( '' !== $payer ) {
			/* translators: %s: payer name and phone. */
			$note .= ' ' . sprintf( __( 'Payer: %s.', 'wezapay-for-woocommerce' ), sanitize_text_field( $payer ) );
		}
		if ( ! $livemode ) {
			$note .= ' ' . __( 'TEST payment (simulated): no money was collected.', 'wezapay-for-woocommerce' );
		}
		$order->add_order_note( $note );

		$this->log( 'info', sprintf( 'Order %d paid (%s, %s, %s).', $order->get_id(), $payment_reference, $livemode ? 'live' : 'test', $source ) );
	}

	/**
	 * Envoie une réponse JSON et termine la requête.
	 *
	 * @param int   $status Code HTTP.
	 * @param array $body   Corps de la réponse.
	 */
	protected function respond( $status, array $body ) {
		wp_send_json( $body, $status );
	}
}
