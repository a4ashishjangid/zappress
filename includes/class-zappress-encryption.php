<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Encryption helper.
 *
 * Current format ("v2:"): AES-256-GCM (authenticated) with a key derived from the
 * site secret via HKDF. Legacy values (unauthenticated AES-256-CTR, no prefix) can
 * still be read and are re-encrypted by ZapPress_DB::reencrypt_connections().
 */
class ZapPress_Encryption {

	const PREFIX = 'v2:';
	const CIPHER = 'aes-256-gcm';

	/**
	 * Get the site secret from wp-config or a generated fallback.
	 */
	private static function get_key() {
		if ( defined( 'SECURE_AUTH_KEY' ) && SECURE_AUTH_KEY ) {
			return SECURE_AUTH_KEY;
		}
		if ( defined( 'AUTH_KEY' ) && AUTH_KEY ) {
			return AUTH_KEY;
		}

		$key = get_option( 'zappress_encryption_key' );
		if ( ! $key ) {
			$key = wp_generate_password( 64, true, true );
			update_option( 'zappress_encryption_key', $key, false );
		}
		return $key;
	}

	/**
	 * Derive a dedicated 32-byte key for the v2 format.
	 */
	private static function derive_key() {
		return hash_hkdf( 'sha256', self::get_key(), 32, 'zappress-credentials-v2' );
	}

	/**
	 * Whether a stored value uses the legacy (pre-GCM) format.
	 */
	public static function is_legacy( $value ) {
		return ! empty( $value ) && 0 !== strpos( $value, self::PREFIX );
	}

	/**
	 * Encrypt a string. Returns '' for empty input and false on failure.
	 */
	public static function encrypt( $value ) {
		if ( empty( $value ) ) {
			return '';
		}
		if ( ! function_exists( 'openssl_encrypt' ) || ! in_array( self::CIPHER, openssl_get_cipher_methods(), true ) ) {
			do_action( 'zappress_encryption_failed', 'cipher_unavailable' );
			return false;
		}

		$iv  = random_bytes( 12 );
		$tag = '';
		$enc = openssl_encrypt( $value, self::CIPHER, self::derive_key(), OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
		if ( false === $enc ) {
			do_action( 'zappress_encryption_failed', 'encrypt_failed' );
			return false;
		}
		return self::PREFIX . base64_encode( $iv . $tag . $enc );
	}

	/**
	 * Decrypt a string. Returns '' (never the ciphertext) when it cannot be decrypted,
	 * and fires `zappress_decryption_failed` so the problem is visible.
	 */
	public static function decrypt( $value ) {
		if ( empty( $value ) ) {
			return '';
		}

		if ( 0 === strpos( $value, self::PREFIX ) ) {
			$data = base64_decode( substr( $value, strlen( self::PREFIX ) ), true );
			if ( false === $data || strlen( $data ) <= 28 ) {
				do_action( 'zappress_decryption_failed', 'malformed' );
				return '';
			}
			$plain = openssl_decrypt(
				substr( $data, 28 ),
				self::CIPHER,
				self::derive_key(),
				OPENSSL_RAW_DATA,
				substr( $data, 0, 12 ),
				substr( $data, 12, 16 )
			);
			if ( false === $plain ) {
				// Wrong key (e.g. rotated salts) or tampered data.
				do_action( 'zappress_decryption_failed', 'auth_failed' );
				return '';
			}
			return $plain;
		}

		return self::decrypt_legacy( $value );
	}

	/**
	 * Read values written by the original AES-256-CTR implementation.
	 */
	private static function decrypt_legacy( $value ) {
		// Very old rows may hold plain JSON.
		$trim = ltrim( $value );
		if ( '' !== $trim && ( '{' === $trim[0] || '[' === $trim[0] ) ) {
			return $value;
		}

		$method    = 'aes-256-ctr';
		$data      = base64_decode( $value, true );
		$iv_length = openssl_cipher_iv_length( $method );
		if ( false === $data || strlen( $data ) <= $iv_length ) {
			do_action( 'zappress_decryption_failed', 'malformed_legacy' );
			return '';
		}
		$plain = openssl_decrypt( substr( $data, $iv_length ), $method, self::get_key(), 0, substr( $data, 0, $iv_length ) );
		if ( false === $plain ) {
			do_action( 'zappress_decryption_failed', 'legacy_failed' );
			return '';
		}
		return $plain;
	}
}
