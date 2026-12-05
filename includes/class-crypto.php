<?php
/**
 * Symmetric encryption helper for storing the HarisLab API key safely.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class HarisLab_Crypto {

	const PREFIX = 'enc:v1:';

	/**
	 * Derive a 256-bit encryption key bound to this WordPress installation.
	 *
	 * @return string Raw 32-byte key.
	 */
	private static function get_key() {
		$material = '';
		if ( defined( 'AUTH_KEY' ) && AUTH_KEY ) {
			$material .= AUTH_KEY;
		}
		if ( defined( 'SECURE_AUTH_KEY' ) && SECURE_AUTH_KEY ) {
			$material .= SECURE_AUTH_KEY;
		}

		if ( '' === $material ) {
			$fallback = get_option( 'harislab_mod_fallback_secret', '' );
			if ( empty( $fallback ) ) {
				$fallback = function_exists( 'wp_generate_password' )
					? wp_generate_password( 64, true, true )
					: bin2hex( random_bytes( 32 ) );
				update_option( 'harislab_mod_fallback_secret', $fallback, false );
			}
			$material = $fallback;
		}

		return hash_hmac( 'sha256', 'harislab_ai_moderation_api_key_v1', $material, true );
	}

	/**
	 * Encrypt a plaintext secret.
	 *
	 * @param string $plaintext Secret string.
	 * @return string Encrypted payload or empty string on failure.
	 */
	public static function encrypt( $plaintext ) {
		$plaintext = (string) $plaintext;
		if ( '' === $plaintext ) {
			return '';
		}

		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return '';
		}

		$key     = self::get_key();
		$ciphers = openssl_get_cipher_methods();

		if ( in_array( 'aes-256-gcm', $ciphers, true ) ) {
			$iv_len = openssl_cipher_iv_length( 'aes-256-gcm' );
			$iv     = random_bytes( $iv_len );
			$tag    = '';
			$cipher = openssl_encrypt( $plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
			if ( false === $cipher ) {
				return '';
			}
			$payload = wp_json_encode(
				array(
					'alg' => 'gcm',
					'iv'  => base64_encode( $iv ),
					'tag' => base64_encode( $tag ),
					'ct'  => base64_encode( $cipher ),
				)
			);
			return self::PREFIX . base64_encode( $payload );
		}

		// Fallback to AES-256-CBC + HMAC-SHA256.
		$iv_len = openssl_cipher_iv_length( 'aes-256-cbc' );
		$iv     = random_bytes( $iv_len );
		$cipher = openssl_encrypt( $plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $cipher ) {
			return '';
		}
		$mac     = hash_hmac( 'sha256', $iv . $cipher, $key, true );
		$payload = wp_json_encode(
			array(
				'alg' => 'cbc',
				'iv'  => base64_encode( $iv ),
				'mac' => base64_encode( $mac ),
				'ct'  => base64_encode( $cipher ),
			)
		);
		return self::PREFIX . base64_encode( $payload );
	}

	/**
	 * Decrypt a stored secret.
	 *
	 * @param string $stored Encrypted payload.
	 * @return string Plaintext or empty string on failure.
	 */
	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( '' === $stored || 0 !== strpos( $stored, self::PREFIX ) ) {
			return '';
		}

		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}

		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true );
		if ( false === $raw ) {
			return '';
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) || empty( $data['alg'] ) || empty( $data['iv'] ) || empty( $data['ct'] ) ) {
			return '';
		}

		$key = self::get_key();
		$iv  = base64_decode( $data['iv'], true );
		$ct  = base64_decode( $data['ct'], true );
		if ( false === $iv || false === $ct ) {
			return '';
		}

		if ( 'gcm' === $data['alg'] && ! empty( $data['tag'] ) ) {
			$tag = base64_decode( $data['tag'], true );
			if ( false === $tag ) {
				return '';
			}
			$plain = openssl_decrypt( $ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			return false === $plain ? '' : $plain;
		}

		if ( 'cbc' === $data['alg'] && ! empty( $data['mac'] ) ) {
			$mac      = base64_decode( $data['mac'], true );
			$expected = hash_hmac( 'sha256', $iv . $ct, $key, true );
			if ( false === $mac || ! hash_equals( $expected, $mac ) ) {
				return '';
			}
			$plain = openssl_decrypt( $ct, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
			return false === $plain ? '' : $plain;
		}

		return '';
	}

	/**
	 * Save and encrypt the API key, storing only a masked hint separately.
	 *
	 * @param string $api_key Raw API key.
	 * @return bool True on success.
	 */
	public static function save_api_key( $api_key ) {
		$api_key = trim( (string) $api_key );
		if ( '' === $api_key ) {
			return false;
		}

		$encrypted = self::encrypt( $api_key );
		if ( '' === $encrypted ) {
			return false;
		}

		$len  = strlen( $api_key );
		$hint = $len > 8
			? substr( $api_key, 0, 4 ) . str_repeat( '•', 12 ) . substr( $api_key, -4 )
			: str_repeat( '•', 12 );

		update_option( 'harislab_api_key_encrypted', $encrypted, false );
		update_option( 'harislab_api_key_hint', $hint, false );

		return true;
	}

	/**
	 * Retrieve the decrypted API key.
	 *
	 * @return string
	 */
	public static function get_api_key() {
		$stored = get_option( 'harislab_api_key_encrypted', '' );
		return self::decrypt( $stored );
	}

	/**
	 * Check whether an encrypted API key is saved.
	 *
	 * @return bool
	 */
	public static function has_api_key() {
		$stored = get_option( 'harislab_api_key_encrypted', '' );
		return ! empty( $stored ) && '' !== self::decrypt( $stored );
	}

	/**
	 * Delete the stored API key and hint.
	 */
	public static function delete_api_key() {
		delete_option( 'harislab_api_key_encrypted' );
		delete_option( 'harislab_api_key_hint' );
	}
}
