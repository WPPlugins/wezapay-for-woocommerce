<?php
/**
 * Fonctions cryptographiques WezaPay : jeton de commande signé et
 * vérification de la signature des callbacks.
 *
 * Cette classe n'utilise aucune fonction WordPress : elle peut être testée seule (définir ABSPATH).
 *
 * @package WezaPay_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signature et vérification HMAC-SHA256.
 */
class WezaPay_Signer {

	/**
	 * Tolérance par défaut sur l'horodatage des callbacks (secondes).
	 */
	const DEFAULT_TOLERANCE = 300;

	/**
	 * Encodage base64url : base64 standard, « + » → « - », « / » → « _ », sans « = ».
	 *
	 * @param string $data Données brutes.
	 * @return string
	 */
	public static function base64url_encode( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	/**
	 * Construit le jeton de commande : base64url(JSON) . "." . hex(HMAC-SHA256(base64url(JSON), clé)).
	 *
	 * @param array  $payload Contenu du jeton (merchant, amount, currency, reference…).
	 * @param string $key     Clé secrète whsec_… ou whsec_test_….
	 * @return string
	 * @throws InvalidArgumentException Si la clé est vide ou si l'encodage JSON échoue.
	 */
	public static function sign_token( array $payload, $key ) {
		if ( ! is_string( $key ) || '' === $key ) {
			throw new InvalidArgumentException( 'Missing signing key.' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- this class has no WordPress dependency and can be tested standalone.
		$json = json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) {
			throw new InvalidArgumentException( 'Could not encode the token as JSON.' );
		}
		$encoded = self::base64url_encode( $json );
		return $encoded . '.' . hash_hmac( 'sha256', $encoded, $key );
	}

	/**
	 * Découpe l'en-tête X-WezaPay-Signature (« t=<timestamp>,v1=<hex> »).
	 *
	 * @param string $header Valeur de l'en-tête.
	 * @return array{t: int|null, v1: string[]}
	 */
	public static function parse_signature_header( $header ) {
		$result = array(
			't'  => null,
			'v1' => array(),
		);
		if ( ! is_string( $header ) || '' === $header ) {
			return $result;
		}
		foreach ( explode( ',', $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			$name  = trim( $pair[0] );
			$value = trim( $pair[1] );
			if ( 't' === $name && ctype_digit( $value ) ) {
				$result['t'] = (int) $value;
			} elseif ( 'v1' === $name && '' !== $value ) {
				$result['v1'][] = strtolower( $value );
			}
		}
		return $result;
	}

	/**
	 * Vérifie la signature d'un callback : HMAC-SHA256 de "<timestamp>.<corps brut>".
	 *
	 * @param string   $raw_body  Corps brut de la requête, tel que reçu.
	 * @param string   $header    Valeur de l'en-tête X-WezaPay-Signature.
	 * @param string   $key       Clé secrète à essayer.
	 * @param int      $tolerance Écart maximal accepté avec l'heure actuelle (secondes).
	 * @param int|null $now       Heure actuelle (pour les tests).
	 * @return bool
	 */
	public static function verify_signature( $raw_body, $header, $key, $tolerance = self::DEFAULT_TOLERANCE, $now = null ) {
		if ( ! is_string( $key ) || '' === $key || ! is_string( $raw_body ) ) {
			return false;
		}
		$parsed = self::parse_signature_header( $header );
		if ( null === $parsed['t'] || empty( $parsed['v1'] ) ) {
			return false;
		}
		$now = ( null === $now ) ? time() : (int) $now;
		if ( abs( $now - $parsed['t'] ) > $tolerance ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $parsed['t'] . '.' . $raw_body, $key );
		foreach ( $parsed['v1'] as $candidate ) {
			if ( hash_equals( $expected, $candidate ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Devises sans décimales (montant envoyé sans partie décimale).
	 *
	 * @return string[]
	 */
	public static function zero_decimal_currencies() {
		return array( 'XOF', 'XAF', 'CDF', 'GNF', 'RWF', 'BIF', 'UGX', 'KMF', 'MGA' );
	}

	/**
	 * Formate un montant selon la devise : « 25000 » en XOF/CDF, « 35.50 » en USD.
	 *
	 * @param float|string $amount   Montant.
	 * @param string       $currency Code devise ISO 4217.
	 * @return string
	 */
	public static function format_amount( $amount, $currency ) {
		$decimals = in_array( strtoupper( (string) $currency ), self::zero_decimal_currencies(), true ) ? 0 : 2;
		return number_format( round( (float) $amount, $decimals ), $decimals, '.', '' );
	}

	/**
	 * Compare deux montants (chaînes ou nombres) au centime près.
	 *
	 * @param float|string $a Premier montant.
	 * @param float|string $b Second montant.
	 * @return bool
	 */
	public static function amounts_match( $a, $b ) {
		if ( ! is_numeric( $a ) || ! is_numeric( $b ) ) {
			return false;
		}
		return (int) round( (float) $a * 100 ) === (int) round( (float) $b * 100 );
	}
}
