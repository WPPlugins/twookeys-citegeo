<?php
/**
 * Security utilities: AES-256-CBC API key encryption, masking, nonce & capability verification.
 *
 * @package CiteGEO
 */

namespace CiteGEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Security {

	/**
	 * Prefix used to identify encrypted API key payloads.
	 *
	 * @var string
	 */
	const CIPHER_PREFIX = 'citegeo_enc_v1:';

	/**
	 * OpenSSL cipher algorithm.
	 *
	 * @var string
	 */
	const CIPHER_ALGO = 'AES-256-CBC';

	/**
	 * Derive a 256-bit binary encryption key from AUTH_SALT.
	 *
	 * @return string
	 */
	private static function get_encryption_key() {
		if ( defined( 'AUTH_SALT' ) && '' !== AUTH_SALT && 'put your unique phrase here' !== AUTH_SALT ) {
			$secret = AUTH_SALT;
		} else {
			$secret = wp_salt( 'auth' );
		}

		return hash( 'sha256', $secret . '|citegeo_api_key_v1', true );
	}

	/**
	 * Encrypt a plaintext Gemini API key with AES-256-CBC and HMAC-SHA256 authentication.
	 *
	 * @param string $plaintext Plaintext API key.
	 * @return string Encrypted payload or empty string on empty input/failure.
	 */
	public static function encrypt_api_key( $plaintext ) {
		$plaintext = trim( (string) $plaintext );
		if ( '' === $plaintext ) {
			return '';
		}

		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return '';
		}

		$iv_length = openssl_cipher_iv_length( self::CIPHER_ALGO );
		if ( ! $iv_length || $iv_length <= 0 ) {
			$iv_length = 16;
		}

		try {
			$iv = random_bytes( $iv_length );
		} catch ( \Exception $e ) {
			$iv = openssl_random_pseudo_bytes( $iv_length );
		}

		if ( false === $iv || strlen( $iv ) !== $iv_length ) {
			return '';
		}

		$key        = self::get_encryption_key();
		$ciphertext = openssl_encrypt( $plaintext, self::CIPHER_ALGO, $key, OPENSSL_RAW_DATA, $iv );

		if ( false === $ciphertext ) {
			return '';
		}

		$mac = hash_hmac( 'sha256', $iv . $ciphertext, $key, true );

		return self::CIPHER_PREFIX . base64_encode( $iv . $mac . $ciphertext );
	}

	/**
	 * Decrypt a stored encrypted API key payload.
	 *
	 * @param string $stored Stored encrypted payload.
	 * @return string Plaintext API key or empty string if invalid/unset.
	 */
	public static function decrypt_api_key( $stored ) {
		$stored = trim( (string) $stored );
		if ( '' === $stored ) {
			return '';
		}

		if ( 0 !== strpos( $stored, self::CIPHER_PREFIX ) ) {
			return '';
		}

		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}

		$encoded = substr( $stored, strlen( self::CIPHER_PREFIX ) );
		$raw     = base64_decode( $encoded, true );

		if ( false === $raw ) {
			return '';
		}

		$iv_length  = openssl_cipher_iv_length( self::CIPHER_ALGO );
		$mac_length = 32; // SHA-256 raw output length.

		if ( ! $iv_length || strlen( $raw ) <= ( $iv_length + $mac_length ) ) {
			return '';
		}

		$iv         = substr( $raw, 0, $iv_length );
		$mac        = substr( $raw, $iv_length, $mac_length );
		$ciphertext = substr( $raw, $iv_length + $mac_length );

		$key          = self::get_encryption_key();
		$expected_mac = hash_hmac( 'sha256', $iv . $ciphertext, $key, true );

		if ( ! hash_equals( $expected_mac, $mac ) ) {
			return '';
		}

		$plaintext = openssl_decrypt( $ciphertext, self::CIPHER_ALGO, $key, OPENSSL_RAW_DATA, $iv );

		return false !== $plaintext ? trim( $plaintext ) : '';
	}

	/**
	 * Normalize and validate an AI provider key slug.
	 *
	 * @param string $provider Provider slug.
	 * @return string
	 */
	public static function normalize_provider_slug( $provider ) {
		$allowed  = array( 'gemini', 'openai', 'anthropic', 'openrouter' );
		$provider = sanitize_key( (string) $provider );
		return in_array( $provider, $allowed, true ) ? $provider : 'gemini';
	}

	/**
	 * Retrieve the decrypted API key for the requested AI provider.
	 * Falls back seamlessly to the v1.0.0 single-key option for Gemini upgrades.
	 *
	 * @param string $provider AI provider slug ('gemini', 'openai', 'anthropic', 'openrouter').
	 * @return string
	 */
	public static function get_decrypted_api_key( $provider = 'gemini' ) {
		$provider = self::normalize_provider_slug( $provider );
		$keys_map = get_option( CITEGEO_API_KEYS_OPTION, array() );

		if ( is_array( $keys_map ) && ! empty( $keys_map[ $provider ] ) && is_string( $keys_map[ $provider ] ) ) {
			$decrypted = self::decrypt_api_key( $keys_map[ $provider ] );
			if ( '' !== $decrypted ) {
				return $decrypted;
			}
		}

		// Seamless v1.0.0 -> v1.0.1 upgrade compatibility for existing Gemini keys.
		if ( 'gemini' === $provider ) {
			$legacy_encrypted = get_option( CITEGEO_API_KEY_OPTION, '' );
			if ( is_string( $legacy_encrypted ) && '' !== $legacy_encrypted ) {
				return self::decrypt_api_key( $legacy_encrypted );
			}
		}

		return '';
	}

	/**
	 * Persist an API key encrypted at rest for a specific provider.
	 *
	 * @param string $plaintext Plaintext API key (empty string clears the provider's stored key).
	 * @param string $provider  AI provider slug.
	 * @return bool
	 */
	public static function save_api_key( $plaintext, $provider = 'gemini' ) {
		$provider  = self::normalize_provider_slug( $provider );
		$plaintext = trim( (string) $plaintext );
		$keys_map  = get_option( CITEGEO_API_KEYS_OPTION, array() );

		if ( ! is_array( $keys_map ) ) {
			$keys_map = array();
		}

		if ( '' === $plaintext ) {
			unset( $keys_map[ $provider ] );
			if ( empty( $keys_map ) ) {
				delete_option( CITEGEO_API_KEYS_OPTION );
			} else {
				update_option( CITEGEO_API_KEYS_OPTION, $keys_map, false );
			}
			if ( 'gemini' === $provider ) {
				delete_option( CITEGEO_API_KEY_OPTION );
			}
			return true;
		}

		$encrypted = self::encrypt_api_key( $plaintext );
		if ( '' === $encrypted ) {
			return false;
		}

		$keys_map[ $provider ] = $encrypted;
		$saved                 = update_option( CITEGEO_API_KEYS_OPTION, $keys_map, false );

		if ( 'gemini' === $provider ) {
			update_option( CITEGEO_API_KEY_OPTION, $encrypted, false );
		}

		return (bool) $saved;
	}

	/**
	 * Return a map of masked API keys indexed by provider slug for admin UI display.
	 *
	 * @return array<string, string>
	 */
	public static function get_masked_keys_map() {
		$providers = array( 'gemini', 'openai', 'anthropic', 'openrouter' );
		$masked    = array();

		foreach ( $providers as $provider ) {
			$plain               = self::get_decrypted_api_key( $provider );
			$masked[ $provider ] = '' !== $plain ? self::mask_api_key( $plain ) : '';
		}

		return $masked;
	}

	/**
	 * Return a safe masked representation of an API key (e.g., AIzaSy••••••••••••).
	 *
	 * @param string $plaintext Plaintext API key.
	 * @return string
	 */
	public static function mask_api_key( $plaintext ) {
		$plaintext = trim( (string) $plaintext );
		if ( '' === $plaintext ) {
			return '';
		}

		$prefix = substr( $plaintext, 0, 6 );
		return $prefix . str_repeat( "\xE2\x80\xA2", 12 );
	}

	/**
	 * Determine whether an input string represents a masked placeholder rather than a newly typed key.
	 *
	 * @param string $value Input value.
	 * @return bool
	 */
	public static function is_masked_key( $value ) {
		$value = (string) $value;
		return false !== strpos( $value, "\xE2\x80\xA2" );
	}

	/**
	 * Verify AJAX nonce and user capability, terminating with JSON error if unauthorized.
	 *
	 * @param string $capability Required capability (default 'edit_posts').
	 * @param int    $post_id    Optional post ID to check object-level 'edit_post' permission.
	 * @return void
	 */
	public static function verify_ajax_request( $capability = 'edit_posts', $post_id = 0 ) {
		check_ajax_referer( 'citegeo_nonce', 'nonce' );

		if ( ! current_user_can( $capability ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to perform this action.', 'twookeys-citegeo' ),
				),
				403
			);
		}

		$post_id = absint( $post_id );
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to edit this post.', 'twookeys-citegeo' ),
				),
				403
			);
		}
	}
}
