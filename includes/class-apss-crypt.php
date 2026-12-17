<?php
/**
 * Encrypts passwords and keys before they are saved in the database, using
 * this site's own secret keys (wp-config.php). If someone gets a copy of the
 * database without wp-config.php, the saved passwords are unreadable.
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Crypt {

	const PREFIX = 'apss1:';

	private static function key() {
		return hash( 'sha256', wp_salt( 'auth' ) . '|apss', true );
	}

	public static function available() {
		return function_exists( 'openssl_encrypt' ) && in_array( 'aes-256-cbc', array_map( 'strtolower', openssl_get_cipher_methods() ), true );
	}

	public static function encrypt( $plain ) {
		$plain = (string) $plain;
		if ( '' === $plain || ! self::available() ) {
			return $plain;
		}
		$iv  = random_bytes( 16 );
		$enc = openssl_encrypt( $plain, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv );
		if ( false === $enc ) {
			return $plain;
		}
		$mac = hash_hmac( 'sha256', $iv . $enc, self::key(), true );
		return self::PREFIX . base64_encode( $iv . $mac . $enc ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( 0 !== strpos( $stored, self::PREFIX ) ) {
			return $stored; // Saved before encryption was available.
		}
		if ( ! self::available() ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) < 49 ) {
			return '';
		}
		$iv  = substr( $raw, 0, 16 );
		$mac = substr( $raw, 16, 32 );
		$enc = substr( $raw, 48 );
		if ( ! hash_equals( $mac, hash_hmac( 'sha256', $iv . $enc, self::key(), true ) ) ) {
			return ''; // Site keys changed: the password has to be entered again.
		}
		$plain = openssl_decrypt( $enc, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv );
		return false === $plain ? '' : $plain;
	}
}
