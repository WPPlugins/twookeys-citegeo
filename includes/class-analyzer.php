<?php
/**
 * Gemini API Content, GEO, Topical Authority & Image Alt Audit Engine.
 *
 * @package CiteGEO
 */

namespace CiteGEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Analyzer {

	/**
	 * Transient TTL for cached live AI model lists (12 hours).
	 *
	 * @var int
	 */
	const MODEL_CACHE_TTL = 43200;

	/**
	 * Universal SEO Bridge instance.
	 *
	 * @var SEO_Bridge
	 */
	private $seo_bridge;

	/**
	 * Constructor.
	 *
	 * @param SEO_Bridge $seo_bridge SEO bridge instance.
	 */
	public function __construct( SEO_Bridge $seo_bridge ) {
		$this->seo_bridge = $seo_bridge;

		add_action( 'wp_ajax_citegeo_analyze_post', array( $this, 'ajax_analyze_post' ) );
		add_action( 'wp_ajax_citegeo_test_connection', array( $this, 'ajax_test_connection' ) );
	}

	/**
	 * Return full configuration metadata for all supported BYOK AI providers.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_providers() {
		return array(
			'gemini'     => array(
				'label'         => __( 'Google Gemini (Recommended)', 'twookeys-citegeo' ),
				'short_name'    => __( 'Google Gemini', 'twookeys-citegeo' ),
				'placeholder'   => 'AIzaSy...',
				'key_help'      => __( 'Paste your Google AI Studio Gemini API key. Never stored in plaintext or exposed in frontend output.', 'twookeys-citegeo' ),
				'model_help'    => __( 'Default models shown until verified. Click "Verify & Fetch Models" above to load all active gemini-* models supporting generateContent.', 'twookeys-citegeo' ),
				'default_model' => 'gemini-3.5-flash-lite',
				'models'        => array(
					'gemini-3.5-flash-lite' => __( 'gemini-3.5-flash-lite (Default — Fast & Cost-Efficient)', 'twookeys-citegeo' ),
					'gemini-3.5-flash'      => __( 'gemini-3.5-flash (Balanced Reasoning)', 'twookeys-citegeo' ),
				),
			),
			'openai'     => array(
				'label'         => __( 'OpenAI (GPT-4.1 / GPT-4o)', 'twookeys-citegeo' ),
				'short_name'    => __( 'OpenAI', 'twookeys-citegeo' ),
				'placeholder'   => 'sk-...',
				'key_help'      => __( 'Paste your OpenAI Platform API key. Never stored in plaintext or exposed in frontend output.', 'twookeys-citegeo' ),
				'model_help'    => __( 'Default models shown until verified. Click "Verify & Fetch Models" above to fetch all active OpenAI chat models from /v1/models.', 'twookeys-citegeo' ),
				'default_model' => 'gpt-4.1-mini',
				'models'        => array(
					'gpt-4.1-mini' => __( 'gpt-4.1-mini (Fast & Cost-Efficient)', 'twookeys-citegeo' ),
					'gpt-4.1'      => __( 'gpt-4.1 (Flagship Reasoning)', 'twookeys-citegeo' ),
					'gpt-4o-mini'  => __( 'gpt-4o-mini (Lightweight Chat)', 'twookeys-citegeo' ),
				),
			),
			'anthropic'  => array(
				'label'         => __( 'Anthropic (Claude Sonnet / Haiku)', 'twookeys-citegeo' ),
				'short_name'    => __( 'Anthropic', 'twookeys-citegeo' ),
				'placeholder'   => 'sk-ant-...',
				'key_help'      => __( 'Paste your Anthropic Console API key. Never stored in plaintext or exposed in frontend output.', 'twookeys-citegeo' ),
				'model_help'    => __( 'Default models shown until verified. Click "Verify & Fetch Models" above to fetch all active Anthropic models from /v1/models.', 'twookeys-citegeo' ),
				'default_model' => 'claude-sonnet-4-20250514',
				'models'        => array(
					'claude-sonnet-4-20250514' => __( 'claude-sonnet-4-20250514 (Recommended)', 'twookeys-citegeo' ),
					'claude-3-7-sonnet-latest' => __( 'claude-3-7-sonnet-latest (Balanced Sonnet)', 'twookeys-citegeo' ),
					'claude-3-5-haiku-latest'  => __( 'claude-3-5-haiku-latest (Fast & Lightweight)', 'twookeys-citegeo' ),
				),
			),
			'openrouter' => array(
				'label'         => __( 'OpenRouter (Universal — 100+ Models)', 'twookeys-citegeo' ),
				'short_name'    => __( 'OpenRouter', 'twookeys-citegeo' ),
				'placeholder'   => 'sk-or-...',
				'key_help'      => __( 'Paste your OpenRouter API key to access 100+ AI models through a single unified key.', 'twookeys-citegeo' ),
				'model_help'    => __( 'Click "Verify & Fetch Models" above to fetch all active models from /api/v1/models, or choose Custom Model ID.', 'twookeys-citegeo' ),
				'default_model' => 'openai/gpt-4.1-mini',
				'models'        => array(
					'openai/gpt-4.1-mini'          => __( 'openai/gpt-4.1-mini (Recommended)', 'twookeys-citegeo' ),
					'anthropic/claude-sonnet-4'    => __( 'anthropic/claude-sonnet-4', 'twookeys-citegeo' ),
					'google/gemini-3.5-flash-lite' => __( 'google/gemini-3.5-flash-lite', 'twookeys-citegeo' ),
					'custom'                       => __( 'Custom Model ID...', 'twookeys-citegeo' ),
				),
			),
		);
	}

	/**
	 * Return short display name for a provider slug.
	 *
	 * @param string $provider Provider slug.
	 * @return string
	 */
	public static function get_provider_short_name( $provider ) {
		$providers = self::get_providers();
		$provider  = Security::normalize_provider_slug( $provider );
		return isset( $providers[ $provider ]['short_name'] ) ? $providers[ $provider ]['short_name'] : 'Google Gemini';
	}

	/**
	 * Return available models for a given provider.
	 *
	 * @param string $provider Provider slug.
	 * @return array<string, string>
	 */
	public static function get_models_for_provider( $provider ) {
		$providers = self::get_providers();
		$provider  = Security::normalize_provider_slug( $provider );
		return isset( $providers[ $provider ]['models'] ) ? $providers[ $provider ]['models'] : $providers['gemini']['models'];
	}

	/**
	 * Return supported models for the default provider (backwards-compatible helper).
	 *
	 * @return array<string, string>
	 */
	public static function get_available_models() {
		return self::get_models_for_provider( 'gemini' );
	}

	/**
	 * Return transient key for a provider's cached live model list.
	 *
	 * @param string $provider Provider slug.
	 * @return string
	 */
	public static function get_model_transient_key( $provider ) {
		return 'citegeo_models_' . Security::normalize_provider_slug( $provider );
	}

	/**
	 * Validate a model slug safely.
	 *
	 * @param string $model Model ID string.
	 * @return bool
	 */
	public static function is_valid_model_slug( $model ) {
		$model = trim( (string) $model );
		return '' !== $model && 1 === preg_match( '/^[a-zA-Z0-9._:\/-]{2,140}$/', $model );
	}

	/**
	 * Return cached live models for a provider if available, otherwise fallback models.
	 *
	 * @param string $provider Provider slug.
	 * @return array<string, string>
	 */
	public static function get_cached_models_for_provider( $provider ) {
		$provider  = Security::normalize_provider_slug( $provider );
		$fallbacks = self::get_models_for_provider( $provider );
		$cached    = get_transient( self::get_model_transient_key( $provider ) );

		if ( is_array( $cached ) && ! empty( $cached ) ) {
			$clean = array();
			foreach ( $cached as $id => $label ) {
				if ( is_string( $id ) && is_string( $label ) && self::is_valid_model_slug( $id ) ) {
					$clean[ $id ] = $label;
				}
			}
			if ( ! empty( $clean ) ) {
				if ( 'openrouter' === $provider && ! isset( $clean['custom'] ) ) {
					$clean['custom'] = __( 'Custom Model ID...', 'twookeys-citegeo' );
				}
				return $clean;
			}
		}

		return $fallbacks;
	}

	/**
	 * Return effective model lists (cached live or fallback) keyed by provider slug.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_all_cached_models_map() {
		$providers = array_keys( self::get_providers() );
		$map       = array();

		foreach ( $providers as $provider ) {
			$map[ $provider ] = self::get_cached_models_for_provider( $provider );
		}

		return $map;
	}

	/**
	 * Resolve the concrete model identifier to dispatch to the active AI provider.
	 *
	 * @param array $settings Merged plugin settings.
	 * @return string
	 */
	public static function resolve_active_model( $settings ) {
		$providers = self::get_providers();
		$provider  = isset( $settings['ai_provider'] )
			? Security::normalize_provider_slug( $settings['ai_provider'] )
			: 'gemini';

		$provider_cfg = $providers[ $provider ];
		$model        = isset( $settings['model'] ) ? trim( (string) $settings['model'] ) : $provider_cfg['default_model'];

		if ( 'openrouter' === $provider && 'custom' === $model ) {
			$custom = isset( $settings['openrouter_custom_model'] ) ? trim( (string) $settings['openrouter_custom_model'] ) : '';
			return self::is_valid_model_slug( $custom ) ? $custom : $provider_cfg['default_model'];
		}

		if ( ! self::is_valid_model_slug( $model ) ) {
			return $provider_cfg['default_model'];
		}

		if ( 'gemini' === $provider && in_array( $model, array( 'gemini-2.5-flash', 'gemini-2.5-pro' ), true ) ) {
			return 'gemini-2.5-pro' === $model ? 'gemini-3.5-flash' : 'gemini-3.5-flash-lite';
		}

		return $model;
	}

	/**
	 * Retrieve merged plugin settings with safe defaults (preserves upgrades via wp_parse_args).
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults  = citegeo_get_default_settings();
		$providers = self::get_providers();
		$saved     = get_option( CITEGEO_OPTION_KEY, array() );

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$merged   = wp_parse_args( $saved, $defaults );
		$provider = Security::normalize_provider_slug( $merged['ai_provider'] );

		$merged['ai_provider'] = $provider;
		$merged['model']       = trim( (string) $merged['model'] );

		if ( ! self::is_valid_model_slug( $merged['model'] ) ) {
			$merged['model'] = $providers[ $provider ]['default_model'];
		} elseif ( 'gemini' === $provider && in_array( $merged['model'], array( 'gemini-2.5-flash', 'gemini-2.5-pro' ), true ) ) {
			$merged['model'] = 'gemini-2.5-pro' === $merged['model'] ? 'gemini-3.5-flash' : 'gemini-3.5-flash-lite';
		}

		$merged['openrouter_custom_model'] = sanitize_text_field( (string) $merged['openrouter_custom_model'] );
		$merged['editorial_tone']          = sanitize_textarea_field( (string) $merged['editorial_tone'] );
		$merged['enable_faq_ld']           = ! empty( $merged['enable_faq_ld'] ) ? 1 : 0;

		return $merged;
	}

	/**
	 * Map HTTP status codes from an AI provider API to clear user-facing English messages.
	 *
	 * @param int    $status_code   HTTP status code.
	 * @param string $api_error     Raw API error message.
	 * @param string $provider_name Human-readable provider name.
	 * @return string
	 */
	public static function map_http_error_message( $status_code, $api_error = '', $provider_name = 'AI Provider' ) {
		$detail = '' !== $api_error ? ' (' . $api_error . ')' : '';

		switch ( (int) $status_code ) {
			case 400:
				return sprintf(
					/* translators: %s: AI provider display name */
					__( 'Invalid %s API request (HTTP 400). Please check your API key, model ID, and request configuration.', 'twookeys-citegeo' ),
					$provider_name
				) . $detail;
			case 401:
			case 403:
				return sprintf(
					/* translators: 1: AI provider display name, 2: HTTP status code */
					__( '%1$s API authentication failed (HTTP %2$d). Your API key may be invalid, restricted, or expired.', 'twookeys-citegeo' ),
					$provider_name,
					(int) $status_code
				) . $detail;
			case 404:
				return sprintf(
					/* translators: %s: AI provider display name */
					__( 'Selected %s model was not found (HTTP 404). Please choose a supported model in CiteGEO > Settings.', 'twookeys-citegeo' ),
					$provider_name
				) . $detail;
			case 429:
				return sprintf(
					/* translators: %s: AI provider display name */
					__( '%s API rate limit or quota reached (HTTP 429). Please wait a moment and try again.', 'twookeys-citegeo' ),
					$provider_name
				) . $detail;
			case 500:
			case 502:
			case 503:
			case 529:
				return sprintf(
					/* translators: 1: AI provider display name, 2: HTTP status code */
					__( 'Temporary %1$s API server error (HTTP %2$d). Please retry in a few seconds.', 'twookeys-citegeo' ),
					$provider_name,
					(int) $status_code
				) . $detail;
			default:
				return sprintf(
					/* translators: 1: AI provider display name, 2: HTTP status code */
					__( '%1$s API returned an unexpected error (HTTP %2$d).', 'twookeys-citegeo' ),
					$provider_name,
					(int) $status_code
				) . $detail;
		}
	}

	/**
	 * Extract a sanitized error message from varied provider JSON error shapes.
	 *
	 * @param mixed $decoded Decoded JSON payload.
	 * @return string
	 */
	private function extract_api_error_detail( $decoded ) {
		if ( ! is_array( $decoded ) ) {
			return '';
		}
		if ( isset( $decoded['error']['message'] ) && is_string( $decoded['error']['message'] ) ) {
			return sanitize_text_field( $decoded['error']['message'] );
		}
		if ( isset( $decoded['error'] ) && is_string( $decoded['error'] ) ) {
			return sanitize_text_field( $decoded['error'] );
		}
		if ( isset( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
			return sanitize_text_field( $decoded['message'] );
		}
		return '';
	}

	/**
	 * AJAX: Test active AI provider API connectivity and fetch live supported models.
	 *
	 * @return void
	 */
	public function ajax_test_connection() {
		Security::verify_ajax_request( 'manage_options' );

		$settings      = self::get_settings();
		$providers     = self::get_providers();
		$provider      = isset( $_POST['provider'] )
			? Security::normalize_provider_slug( wp_unslash( $_POST['provider'] ) )
			: $settings['ai_provider'];
		$provider_cfg  = $providers[ $provider ];
		$provider_name = $provider_cfg['short_name'];

		$submitted_key = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';

		if ( '' === $submitted_key || Security::is_masked_key( $submitted_key ) ) {
			$api_key = Security::get_decrypted_api_key( $provider );
		} else {
			$api_key = $submitted_key;
		}

		if ( '' === $api_key ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %s: AI provider display name */
						__( 'Please enter or save a valid %s API key before testing the connection.', 'twookeys-citegeo' ),
						$provider_name
					),
				),
				400
			);
		}

		$submitted_model  = isset( $_POST['model'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['model'] ) ) ) : $provider_cfg['default_model'];
		$submitted_custom = isset( $_POST['custom_model'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['custom_model'] ) ) ) : '';

		if ( 'openrouter' === $provider && 'custom' === $submitted_model ) {
			$model = self::is_valid_model_slug( $submitted_custom ) ? $submitted_custom : $provider_cfg['default_model'];
		} elseif ( self::is_valid_model_slug( $submitted_model ) ) {
			$model = $submitted_model;
		} else {
			$model = $provider_cfg['default_model'];
		}

		// 1. Fetch live supported models from the provider FIRST so retired defaults never block verification.
		$fetched_models = $this->fetch_live_models_from_provider( $provider, $api_key );

		if ( is_wp_error( $fetched_models ) ) {
			$err_data = $fetched_models->get_error_data();
			$code     = ( is_array( $err_data ) && isset( $err_data['status'] ) ) ? (int) $err_data['status'] : 500;
			wp_send_json_error( array( 'message' => $fetched_models->get_error_message() ), $code );
		}

		$models_list  = $fetched_models;
		$models_count = count( $models_list );

		// 2. Choose the active model: keep submitted model only if present in live list; otherwise pick first suitable live model.
		$candidates_to_try = array();
		if ( 'openrouter' === $provider && 'custom' === $submitted_model ) {
			$candidates_to_try[] = $model;
		} else {
			if ( isset( $models_list[ $model ] ) && 'custom' !== $model ) {
				$candidates_to_try[] = $model;
			}
			if ( isset( $models_list[ $provider_cfg['default_model'] ] ) && ! in_array( $provider_cfg['default_model'], $candidates_to_try, true ) ) {
				$candidates_to_try[] = $provider_cfg['default_model'];
			}
			foreach ( array_keys( $models_list ) as $candidate_id ) {
				if ( 'custom' !== $candidate_id && ! in_array( $candidate_id, $candidates_to_try, true ) ) {
					$candidates_to_try[] = $candidate_id;
					if ( count( $candidates_to_try ) >= 4 ) {
						break;
					}
				}
			}
		}

		$test_model = ! empty( $candidates_to_try ) ? $candidates_to_try[0] : $provider_cfg['default_model'];
		$start_time = microtime( true );
		$result     = null;

		// 3. Test live generation using the verified live model (with automatic fallback if a preview entry returns 400/404).
		foreach ( $candidates_to_try as $candidate_model ) {
			$test_model = $candidate_model;
			$result     = $this->send_provider_test_request( $provider, $test_model, $api_key );
			if ( ! is_wp_error( $result ) ) {
				break;
			}
			$err_data = $result->get_error_data();
			$status   = ( is_array( $err_data ) && isset( $err_data['status'] ) ) ? (int) $err_data['status'] : 500;
			if ( ! in_array( $status, array( 400, 404 ), true ) ) {
				break;
			}
		}

		$elapsed_ms = (int) round( ( microtime( true ) - $start_time ) * 1000 );

		if ( is_wp_error( $result ) ) {
			$err_data = $result->get_error_data();
			$code     = ( is_array( $err_data ) && isset( $err_data['status'] ) ) ? (int) $err_data['status'] : 500;
			wp_send_json_error(
				array(
					'models'         => $models_list,
					'selected_model' => $test_model,
					'message'        => $result->get_error_message(),
				),
				$code
			);
		}

		wp_send_json_success(
			array(
				'models'         => $models_list,
				'selected_model' => $test_model,
				'modelsCount'    => $models_count,
				'message'        => sprintf(
					/* translators: 1: provider name, 2: model identifier, 3: latency in ms, 4: number of models fetched */
					__( 'Verified %1$s connection! Active model: %2$s (%3$d ms). Loaded %4$d models.', 'twookeys-citegeo' ),
					$provider_name,
					$test_model,
					$elapsed_ms,
					$models_count
				),
			)
		);
	}

	/**
	 * Fetch live supported text models from a provider's official models endpoint and cache for 12 hours.
	 *
	 * @param string $provider Provider slug.
	 * @param string $api_key  Plaintext API key.
	 * @return array<string, string>|\WP_Error
	 */
	public function fetch_live_models_from_provider( $provider, $api_key ) {
		$provider      = Security::normalize_provider_slug( $provider );
		$provider_name = self::get_provider_short_name( $provider );
		$headers       = array( 'Accept' => 'application/json' );

		switch ( $provider ) {
			case 'openai':
				$endpoint                 = 'https://api.openai.com/v1/models';
				$headers['Authorization'] = 'Bearer ' . $api_key;
				break;

			case 'anthropic':
				$endpoint                     = 'https://api.anthropic.com/v1/models?limit=100';
				$headers['x-api-key']         = $api_key;
				$headers['anthropic-version'] = '2023-06-01';
				break;

			case 'openrouter':
				$endpoint                 = 'https://openrouter.ai/api/v1/models';
				$headers['Authorization'] = 'Bearer ' . $api_key;
				$headers['HTTP-Referer']  = home_url( '/' );
				$headers['X-Title']       = 'CiteGEO WordPress Plugin';
				break;

			case 'gemini':
			default:
				$endpoint                  = 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=100';
				$headers['x-goog-api-key'] = $api_key;
				break;
		}

		$response = wp_remote_get(
			$endpoint,
			array(
				'timeout' => 25,
				'headers' => $headers,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'citegeo_models_http_error',
				sprintf(
					/* translators: %s: WP_Error message */
					__( 'Failed to fetch model list: %s', 'twookeys-citegeo' ),
					$response->get_error_message()
				),
				array( 'status' => 500 )
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$decoded     = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $status_code < 200 || $status_code >= 300 ) {
			return new \WP_Error(
				'citegeo_models_api_error',
				self::map_http_error_message( $status_code, $this->extract_api_error_detail( $decoded ), $provider_name ),
				array( 'status' => $status_code )
			);
		}

		$models = $this->parse_provider_models_response( $provider, $decoded );

		if ( empty( $models ) ) {
			return new \WP_Error(
				'citegeo_models_empty',
				sprintf(
					/* translators: %s: AI provider display name */
					__( 'No compatible text models were returned by %s.', 'twookeys-citegeo' ),
					$provider_name
				),
				array( 'status' => 502 )
			);
		}

		set_transient( self::get_model_transient_key( $provider ), $models, self::MODEL_CACHE_TTL );

		return $models;
	}

	/**
	 * Parse and filter provider-specific model listing payloads into [model_id => label].
	 *
	 * @param string $provider Provider slug.
	 * @param mixed  $decoded  Decoded JSON array.
	 * @return array<string, string>
	 */
	private function parse_provider_models_response( $provider, $decoded ) {
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$models = array();

		switch ( $provider ) {
			case 'gemini':
				$raw_list = isset( $decoded['models'] ) && is_array( $decoded['models'] ) ? $decoded['models'] : array();
				foreach ( $raw_list as $item ) {
					if ( ! is_array( $item ) || empty( $item['name'] ) ) {
						continue;
					}
					$methods = isset( $item['supportedGenerationMethods'] ) && is_array( $item['supportedGenerationMethods'] )
						? $item['supportedGenerationMethods']
						: array();
					if ( ! in_array( 'generateContent', $methods, true ) ) {
						continue;
					}
					$id = preg_replace( '#^models/#', '', (string) $item['name'] );
					$id = sanitize_text_field( $id );
					if ( ! self::is_valid_model_slug( $id ) || 0 !== stripos( $id, 'gemini-' ) ) {
						continue;
					}
					if ( preg_match( '/(embedding|aqa|imagen|veo|tts|robotics|computer-use|native-audio)/i', $id ) ) {
						continue;
					}
					$display       = isset( $item['displayName'] ) && is_string( $item['displayName'] )
						? sanitize_text_field( $item['displayName'] )
						: $id;
					$models[ $id ] = ( $display !== $id ) ? ( $display . ' (' . $id . ')' ) : $id;
				}
				if ( ! empty( $models ) ) {
					uksort(
						$models,
						function ( $a, $b ) {
							return strnatcasecmp( $b, $a );
						}
					);
				}
				break;

			case 'openai':
				$raw_list = isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? $decoded['data'] : array();
				foreach ( $raw_list as $item ) {
					if ( ! is_array( $item ) || empty( $item['id'] ) ) {
						continue;
					}
					$id = sanitize_text_field( (string) $item['id'] );
					if ( ! self::is_valid_model_slug( $id ) ) {
						continue;
					}
					if ( ! preg_match( '/^(gpt-|chatgpt-|o[134]($|-))/', $id ) ) {
						continue;
					}
					if ( preg_match( '/(audio|realtime|transcribe|tts|image|dall-e|embedding|whisper|moderation|search-api|codex|instruct)/i', $id ) ) {
						continue;
					}
					$models[ $id ] = $id;
				}
				if ( ! empty( $models ) ) {
					uksort(
						$models,
						function ( $a, $b ) {
							return strnatcasecmp( $b, $a );
						}
					);
				}
				break;

			case 'anthropic':
				$raw_list = isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? $decoded['data'] : array();
				foreach ( $raw_list as $item ) {
					if ( ! is_array( $item ) || empty( $item['id'] ) ) {
						continue;
					}
					$id = sanitize_text_field( (string) $item['id'] );
					if ( ! self::is_valid_model_slug( $id ) ) {
						continue;
					}
					$display      = isset( $item['display_name'] ) && is_string( $item['display_name'] )
						? sanitize_text_field( $item['display_name'] )
						: $id;
					$models[ $id ] = ( $display !== $id ) ? ( $display . ' (' . $id . ')' ) : $id;
				}
				break;

			case 'openrouter':
				$raw_list = isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? $decoded['data'] : array();
				foreach ( $raw_list as $item ) {
					if ( ! is_array( $item ) || empty( $item['id'] ) ) {
						continue;
					}
					$id = sanitize_text_field( (string) $item['id'] );
					if ( ! self::is_valid_model_slug( $id ) ) {
						continue;
					}
					$name         = isset( $item['name'] ) && is_string( $item['name'] )
						? sanitize_text_field( $item['name'] )
						: $id;
					$models[ $id ] = ( $name !== $id ) ? ( $name . ' (' . $id . ')' ) : $id;
				}
				if ( ! empty( $models ) ) {
					asort( $models, SORT_NATURAL | SORT_FLAG_CASE );
					$models['custom'] = __( 'Custom Model ID...', 'twookeys-citegeo' );
				}
				break;
		}

		return $models;
	}

	/**
	 * Dispatch a lightweight verification call to the selected provider.
	 *
	 * @param string $provider Provider slug.
	 * @param string $model    Concrete model identifier.
	 * @param string $api_key  Plaintext API key.
	 * @return true|\WP_Error
	 */
	private function send_provider_test_request( $provider, $model, $api_key ) {
		$provider_name = self::get_provider_short_name( $provider );

		switch ( $provider ) {
			case 'openai':
				$endpoint = 'https://api.openai.com/v1/chat/completions';
				$headers  = array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $api_key,
				);
				$body     = array(
					'model'       => $model,
					'temperature' => 0.0,
					'max_tokens'  => 16,
					'messages'    => array(
						array(
							'role'    => 'user',
							'content' => 'Connection test: reply with OK only.',
						),
					),
				);
				break;

			case 'anthropic':
				$endpoint = 'https://api.anthropic.com/v1/messages';
				$headers  = array(
					'Content-Type'      => 'application/json',
					'x-api-key'         => $api_key,
					'anthropic-version' => '2023-06-01',
				);
				$body     = array(
					'model'      => $model,
					'max_tokens' => 16,
					'messages'   => array(
						array(
							'role'    => 'user',
							'content' => 'Connection test: reply with OK only.',
						),
					),
				);
				break;

			case 'openrouter':
				$endpoint = 'https://openrouter.ai/api/v1/chat/completions';
				$headers  = array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $api_key,
					'HTTP-Referer'  => home_url( '/' ),
					'X-Title'       => 'CiteGEO WordPress Plugin',
				);
				$body     = array(
					'model'       => $model,
					'temperature' => 0.0,
					'max_tokens'  => 16,
					'messages'    => array(
						array(
							'role'    => 'user',
							'content' => 'Connection test: reply with OK only.',
						),
					),
				);
				break;

			case 'gemini':
			default:
				$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
				$headers  = array(
					'Content-Type'   => 'application/json',
					'x-goog-api-key' => $api_key,
				);
				$body     = array(
					'contents'         => array(
						array(
							'parts' => array(
								array( 'text' => 'Connection test: reply with OK only.' ),
							),
						),
					),
					'generationConfig' => array(
						'maxOutputTokens' => 64,
						'temperature'     => 0.0,
					),
				);
				break;
		}

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 45,
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'citegeo_connection_failed',
				sprintf(
					/* translators: %s: WP_Error message */
					__( 'Connection failed: %s', 'twookeys-citegeo' ),
					$response->get_error_message()
				),
				array( 'status' => 500 )
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$decoded     = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $status_code < 200 || $status_code >= 300 ) {
			return new \WP_Error(
				'citegeo_test_http_error',
				self::map_http_error_message( $status_code, $this->extract_api_error_detail( $decoded ), $provider_name ),
				array( 'status' => $status_code )
			);
		}

		return true;
	}

	/**
	 * AJAX: Analyze live editor post/page draft (available in Lite & Pro).
	 *
	 * @return void
	 */
	public function ajax_analyze_post() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		Security::verify_ajax_request( 'edit_posts', $post_id );

		$title         = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$content       = isset( $_POST['content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['content'] ) ) : '';
		$focus_keyword = isset( $_POST['focus_keyword'] ) ? sanitize_text_field( wp_unslash( $_POST['focus_keyword'] ) ) : '';
		$headings_json = isset( $_POST['headings'] ) ? wp_unslash( $_POST['headings'] ) : '[]'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$images_json   = isset( $_POST['images'] ) ? wp_unslash( $_POST['images'] ) : '[]'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$cats_json     = isset( $_POST['category_ids'] ) ? wp_unslash( $_POST['category_ids'] ) : '[]'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( '' === $focus_keyword && $post_id > 0 ) {
			$focus_keyword = $this->seo_bridge->get_focus_keyword( $post_id );
		}

		$headings     = $this->parse_headings_input( $headings_json );
		$images       = $this->parse_images_input( $images_json );
		$category_ids = $this->parse_category_ids_input( $cats_json );

		// Fallback: if client sent no images array and post exists in DB, inspect saved post content.
		if ( empty( $images ) && $post_id > 0 ) {
			$post_obj = get_post( $post_id );
			if ( $post_obj instanceof \WP_Post ) {
				$images = $this->extract_images_from_html( (string) $post_obj->post_content );
			}
		}

		$result = $this->run_analysis( $post_id, $title, $headings, $content, $focus_keyword, $images, $category_ids );

		if ( is_wp_error( $result ) ) {
			$err_data = $result->get_error_data();
			$code     = ( is_array( $err_data ) && isset( $err_data['status'] ) ) ? (int) $err_data['status'] : 400;
			wp_send_json_error( array( 'message' => $result->get_error_message() ), $code );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Analyze an existing post by ID (used by Pro Bulk Queue and server-side workflows).
	 *
	 * @param int $post_id Post ID.
	 * @return array|\WP_Error
	 */
	public function analyze_post_by_id( $post_id ) {
		$post = get_post( absint( $post_id ) );
		if ( ! ( $post instanceof \WP_Post ) ) {
			return new \WP_Error(
				'citegeo_post_not_found',
				__( 'Post not found for analysis.', 'twookeys-citegeo' ),
				array( 'status' => 404 )
			);
		}

		$title       = (string) $post->post_title;
		$raw_content = (string) $post->post_content;
		$headings    = $this->extract_headings_from_html( $raw_content );
		$images      = $this->extract_images_from_html( $raw_content );
		$clean_text  = $this->extract_plain_text_from_content( $raw_content );
		$focus_kw    = $this->seo_bridge->get_focus_keyword( $post->ID );

		return $this->run_analysis( $post->ID, $title, $headings, $clean_text, $focus_kw, $images );
	}

	/**
	 * Backwards-compatible alias for run_analysis().
	 *
	 * @param int    $post_id       Post ID.
	 * @param string $title         Post title.
	 * @param array  $headings      Extracted H2/H3 headings.
	 * @param string $content       Plain text content.
	 * @param string $focus_keyword Focus keyword.
	 * @param array  $images        Extracted image metadata for alt audit.
	 * @param array  $category_ids  Optional explicit category term IDs from live editor.
	 * @return array|\WP_Error
	 */
	public function run_gemini_analysis( $post_id, $title, $headings, $content, $focus_keyword = '', $images = array(), $category_ids = array() ) {
		return $this->run_analysis( $post_id, $title, $headings, $content, $focus_keyword, $images, $category_ids );
	}

	/**
	 * Core multi-provider AI analysis pipeline shared by single editor and bulk queue.
	 *
	 * @param int    $post_id       Post ID.
	 * @param string $title         Post title.
	 * @param array  $headings      Extracted H2/H3 headings.
	 * @param string $content       Plain text content.
	 * @param string $focus_keyword Focus keyword.
	 * @param array  $images        Extracted image metadata for alt audit.
	 * @param array  $category_ids  Optional explicit category term IDs from live editor.
	 * @return array|\WP_Error
	 */
	public function run_analysis( $post_id, $title, $headings, $content, $focus_keyword = '', $images = array(), $category_ids = array() ) {
		$settings      = self::get_settings();
		$provider      = $settings['ai_provider'];
		$provider_name = self::get_provider_short_name( $provider );
		$model         = self::resolve_active_model( $settings );
		$api_key       = Security::get_decrypted_api_key( $provider );

		if ( '' === $api_key ) {
			return new \WP_Error(
				'citegeo_missing_key',
				sprintf(
					/* translators: %s: active AI provider short name */
					__( '%s API key is not configured yet. Please add your key in CiteGEO > Settings.', 'twookeys-citegeo' ),
					$provider_name
				),
				array( 'status' => 400 )
			);
		}

		$content_trimmed = trim( (string) $content );
		$content_length  = function_exists( 'mb_strlen' ) ? mb_strlen( $content_trimmed, 'UTF-8' ) : strlen( $content_trimmed );

		if ( '' === trim( (string) $title ) && $content_length < 40 ) {
			return new \WP_Error(
				'citegeo_empty_content',
				__( 'Please enter at least a post title and a short draft (40+ characters) before running analysis.', 'twookeys-citegeo' ),
				array( 'status' => 400 )
			);
		}

		if ( $content_length > 28000 ) {
			$content_trimmed = function_exists( 'mb_substr' )
				? mb_substr( $content_trimmed, 0, 28000, 'UTF-8' )
				: substr( $content_trimmed, 0, 28000 );
		}

		$image_audit      = $this->audit_images( $images );
		$category_context = $this->resolve_post_categories_context( (int) $post_id, $category_ids );
		$candidates       = $this->get_internal_link_candidates(
			(int) $post_id,
			(string) $title,
			(string) $focus_keyword,
			15,
			$category_context['specific_ids']
		);
		$prompts          = $this->build_prompt_context(
			(string) $title,
			$headings,
			$content_trimmed,
			(string) $focus_keyword,
			$candidates,
			$image_audit,
			$settings,
			$category_context
		);

		$raw_text = $this->dispatch_provider_analysis(
			$provider,
			$model,
			$api_key,
			$prompts['system'],
			$prompts['user']
		);

		if ( is_wp_error( $raw_text ) ) {
			return $raw_text;
		}

		$parsed_json = $this->clean_and_decode_json( $raw_text );
		if ( ! is_array( $parsed_json ) ) {
			return new \WP_Error(
				'citegeo_invalid_json',
				sprintf(
					/* translators: %s: AI provider display name */
					__( 'Could not parse %s response into valid structured JSON. Please retry.', 'twookeys-citegeo' ),
					$provider_name
				),
				array( 'status' => 502 )
			);
		}

		$report = $this->normalize_report_data(
			$parsed_json,
			$model,
			$provider,
			(string) $focus_keyword,
			$candidates,
			$image_audit
		);

		if ( $post_id > 0 ) {
			update_post_meta( $post_id, CITEGEO_REPORT_META_KEY, $report );
			update_post_meta( $post_id, CITEGEO_FAQ_META_KEY, $report['faq_items'] );
		}

		return $report;
	}

	/**
	 * Audit extracted images for missing, empty, single-word, generic, or duplicate alt attributes.
	 *
	 * @param array $images List of ['src' => string, 'alt' => string|null, 'has_alt' => bool].
	 * @return array
	 */
	public function audit_images( $images ) {
		$total_images = is_array( $images ) ? count( $images ) : 0;
		$issues       = array();
		$passed_count = 0;

		if ( 0 === $total_images ) {
			return array(
				'total_images' => 0,
				'passed_count' => 0,
				'issue_count'  => 0,
				'issues'       => array(),
			);
		}

		$alt_counts = array();
		foreach ( $images as $img ) {
			if ( ! empty( $img['has_alt'] ) ) {
				$norm = trim( preg_replace( '/\s+/u', ' ', (string) $img['alt'] ) );
				$norm = function_exists( 'mb_strtolower' ) ? mb_strtolower( $norm, 'UTF-8' ) : strtolower( $norm );
				if ( '' !== $norm ) {
					$alt_counts[ $norm ] = isset( $alt_counts[ $norm ] ) ? ( $alt_counts[ $norm ] + 1 ) : 1;
				}
			}
		}

		$generic_words = array( 'image', 'img', 'photo', 'picture', 'pic', 'banner', 'thumbnail', 'gorsel', 'resim', 'foto' );

		foreach ( $images as $index => $img ) {
			$src     = isset( $img['src'] ) ? (string) $img['src'] : '';
			$has_alt = ! empty( $img['has_alt'] );
			$alt_raw = isset( $img['alt'] ) ? trim( (string) $img['alt'] ) : '';

			$src_label = __( 'Embedded image', 'twookeys-citegeo' ) . ' #' . ( $index + 1 );
			if ( '' !== $src ) {
				$path = wp_parse_url( $src, PHP_URL_PATH );
				$base = $path ? wp_basename( $path ) : '';
				if ( '' !== $base ) {
					$src_label = sanitize_text_field( $base );
				}
			}

			$norm_alt = function_exists( 'mb_strtolower' ) ? mb_strtolower( $alt_raw, 'UTF-8' ) : strtolower( $alt_raw );
			$words    = '' !== $alt_raw ? preg_split( '/\s+/u', $alt_raw, -1, PREG_SPLIT_NO_EMPTY ) : array();
			$word_cnt = is_array( $words ) ? count( $words ) : 0;

			$issue_type = '';
			$issue_msg  = '';

			if ( ! $has_alt ) {
				$issue_type = 'missing';
				$issue_msg  = __( 'Missing alt attribute', 'twookeys-citegeo' );
			} elseif ( '' === $alt_raw ) {
				$issue_type = 'empty';
				$issue_msg  = __( 'Empty alt="" attribute', 'twookeys-citegeo' );
			} elseif ( $word_cnt <= 1 || in_array( $norm_alt, $generic_words, true ) ) {
				$issue_type = 'single_word';
				$issue_msg  = __( 'Single-word or generic alt text', 'twookeys-citegeo' );
			} elseif ( isset( $alt_counts[ $norm_alt ] ) && $alt_counts[ $norm_alt ] > 1 ) {
				$issue_type = 'duplicate';
				$issue_msg  = __( 'Duplicate alt text repeated across images', 'twookeys-citegeo' );
			}

			if ( '' !== $issue_type ) {
				$issues[] = array(
					'src_label'  => $src_label,
					'alt_text'   => sanitize_text_field( $alt_raw ),
					'issue_type' => $issue_type,
					'issue_msg'  => $issue_msg,
				);
			} else {
				++$passed_count;
			}
		}

		return array(
			'total_images' => $total_images,
			'passed_count' => $passed_count,
			'issue_count'  => count( $issues ),
			'issues'       => array_slice( $issues, 0, 30 ),
		);
	}

	/**
	 * Extract <img> tags from HTML/Gutenberg content for server-side auditing.
	 *
	 * @param string $html Raw post HTML/blocks.
	 * @return array
	 */
	private function extract_images_from_html( $html ) {
		$images = array();
		if ( '' === trim( (string) $html ) ) {
			return $images;
		}

		if ( preg_match_all( '/<img\b([^>]*)>/is', (string) $html, $matches ) ) {
			foreach ( $matches[1] as $attr_string ) {
				$src     = '';
				$alt     = '';
				$has_alt = false;

				if ( preg_match( '/\bsrc\s*=\s*(["\'])(.*?)\1/is', $attr_string, $src_match ) ) {
					$src = esc_url_raw( $src_match[2] );
				}

				if ( preg_match( '/\balt\s*=\s*(["\'])(.*?)\1/is', $attr_string, $alt_match ) ) {
					$has_alt = true;
					$alt     = sanitize_text_field( html_entity_decode( $alt_match[2], ENT_QUOTES, 'UTF-8' ) );
				} elseif ( preg_match( '/\balt\s*=\s*([^\s"\'>]+)/is', $attr_string, $alt_match_unquoted ) ) {
					$has_alt = true;
					$alt     = sanitize_text_field( $alt_match_unquoted[1] );
				} elseif ( preg_match( '/\balt(?:\s|$)/is', $attr_string ) ) {
					$has_alt = true;
					$alt     = '';
				}

				$images[] = array(
					'src'     => $src,
					'alt'     => $alt,
					'has_alt' => $has_alt,
				);
			}
		}

		return array_slice( $images, 0, 60 );
	}

	/**
	 * Sanitize image metadata array submitted from editor JS.
	 *
	 * @param string $images_json Raw JSON string.
	 * @return array
	 */
	private function parse_images_input( $images_json ) {
		$decoded = json_decode( (string) $images_json, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$clean = array();
		foreach ( array_slice( $decoded, 0, 60 ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$clean[] = array(
				'src'     => isset( $item['src'] ) ? esc_url_raw( (string) $item['src'] ) : '',
				'alt'     => isset( $item['alt'] ) ? sanitize_text_field( (string) $item['alt'] ) : '',
				'has_alt' => ! empty( $item['has_alt'] ),
			);
		}

		return $clean;
	}

	/**
	 * Parse category term IDs JSON array sent from the editor client.
	 *
	 * @param string $cats_json Raw JSON string.
	 * @return int[]
	 */
	private function parse_category_ids_input( $cats_json ) {
		$decoded = json_decode( (string) $cats_json, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$ids = array();
		foreach ( array_slice( $decoded, 0, 20 ) as $raw_id ) {
			$id = absint( $raw_id );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Resolve hierarchical WordPress category paths and detect Uncategorized status.
	 *
	 * @param int   $post_id              Post ID.
	 * @param int[] $client_category_ids  Optional unsaved category IDs from Gutenberg editor.
	 * @return array{paths: string[], specific_ids: int[], is_uncategorized: bool}
	 */
	public function resolve_post_categories_context( $post_id, $client_category_ids = array() ) {
		$terms = array();

		if ( ! empty( $client_category_ids ) ) {
			foreach ( $client_category_ids as $cat_id ) {
				$term = get_term( (int) $cat_id, 'category' );
				if ( $term instanceof \WP_Term ) {
					$terms[] = $term;
				}
			}
		} elseif ( $post_id > 0 ) {
			$post_terms = get_the_category( $post_id );
			if ( is_array( $post_terms ) ) {
				$terms = $post_terms;
			}
		}

		$paths        = array();
		$specific_ids = array();
		$default_cat  = (int) get_option( 'default_category', 1 );

		foreach ( $terms as $term ) {
			if ( ! ( $term instanceof \WP_Term ) ) {
				continue;
			}

			$trail     = array();
			$ancestors = array_reverse( get_ancestors( $term->term_id, 'category', 'taxonomy' ) );
			foreach ( $ancestors as $ancestor_id ) {
				$anc_term = get_term( (int) $ancestor_id, 'category' );
				if ( $anc_term instanceof \WP_Term ) {
					$trail[] = sanitize_text_field( $anc_term->name );
				}
			}
			$trail[] = sanitize_text_field( $term->name );
			$paths[] = implode( ' > ', $trail );

			$is_default_uncat = ( 'uncategorized' === $term->slug || ( (int) $term->term_id === $default_cat && false !== stripos( $term->slug, 'uncategorized' ) ) );
			if ( ! $is_default_uncat ) {
				$specific_ids[] = (int) $term->term_id;
			}
		}

		$is_uncategorized = empty( $specific_ids );

		return array(
			'paths'            => array_values( array_unique( $paths ) ),
			'specific_ids'     => array_values( array_unique( $specific_ids ) ),
			'is_uncategorized' => $is_uncategorized,
		);
	}

	/**
	 * Fetch up to 15 relevant published posts from the site for internal link matching.
	 *
	 * @param int    $exclude_post_id Current post ID to exclude.
	 * @param string $title           Current post title.
	 * @param string $focus_keyword   Focus keyword.
	 * @param int    $limit           Maximum candidate posts.
	 * @param int[]  $category_ids    Active specific category IDs for topical clustering.
	 * @return array
	 */
	private function get_internal_link_candidates( $exclude_post_id, $title, $focus_keyword, $limit = 15, $category_ids = array() ) {
		$stopwords = array(
			'the', 'and', 'for', 'with', 'that', 'this', 'from', 'into', 'how', 'what', 'why',
			'are', 'was', 'were', 'your', 'about', 'guide', 'best',
			've', 'ile', 'bir', 'bu', 'için', 'gibi', 'daha', 'nasıl', 'nedir',
		);

		$seed_text  = trim( $focus_keyword . ' ' . $title );
		$seed_text  = preg_replace( '/[^\p{L}\p{N}\s]+/u', ' ', $seed_text );
		$lower_seed = function_exists( 'mb_strtolower' )
			? mb_strtolower( (string) $seed_text, 'UTF-8' )
			: strtolower( (string) $seed_text );
		$raw_words  = preg_split( '/\s+/u', $lower_seed, -1, PREG_SPLIT_NO_EMPTY );

		$keywords = array();
		if ( is_array( $raw_words ) ) {
			foreach ( $raw_words as $w ) {
				$len = function_exists( 'mb_strlen' ) ? mb_strlen( $w, 'UTF-8' ) : strlen( $w );
				if ( $len >= 3 && ! in_array( $w, $stopwords, true ) ) {
					$keywords[] = $w;
				}
			}
		}
		$keywords = array_slice( array_unique( $keywords ), 0, 5 );

		$collected = array();
		$used_ids  = array();
		if ( $exclude_post_id > 0 ) {
			$used_ids[] = $exclude_post_id;
		}

		// 1. Prioritize keyword-matched posts (weighted toward same category if present).
		if ( ! empty( $keywords ) ) {
			$search_args = array(
				'post_type'           => 'post',
				'post_status'         => 'publish',
				'posts_per_page'      => $limit,
				'post__not_in'        => $used_ids,
				's'                   => implode( ' ', $keywords ),
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			);

			$search_query = new \WP_Query( $search_args );

			if ( $search_query->have_posts() ) {
				foreach ( $search_query->posts as $candidate_post ) {
					$url = get_permalink( $candidate_post->ID );
					if ( ! $url ) {
						continue;
					}
					$used_ids[]  = (int) $candidate_post->ID;
					$collected[] = array(
						'id'    => (int) $candidate_post->ID,
						'title' => sanitize_text_field( $candidate_post->post_title ),
						'url'   => esc_url_raw( $url ),
					);
				}
			}
			wp_reset_postdata();
		}

		// 2. Fill remaining slots with posts from the same specific category cluster first.
		$remaining = $limit - count( $collected );
		if ( $remaining > 0 && ! empty( $category_ids ) ) {
			$cat_query = new \WP_Query(
				array(
					'post_type'           => 'post',
					'post_status'         => 'publish',
					'posts_per_page'      => $remaining,
					'post__not_in'        => $used_ids,
					'category__in'        => array_map( 'absint', $category_ids ),
					'orderby'             => 'date',
					'order'               => 'DESC',
					'ignore_sticky_posts' => true,
					'no_found_rows'       => true,
				)
			);

			if ( $cat_query->have_posts() ) {
				foreach ( $cat_query->posts as $cat_post ) {
					$url = get_permalink( $cat_post->ID );
					if ( ! $url ) {
						continue;
					}
					$used_ids[]  = (int) $cat_post->ID;
					$collected[] = array(
						'id'    => (int) $cat_post->ID,
						'title' => sanitize_text_field( $cat_post->post_title ),
						'url'   => esc_url_raw( $url ),
					);
				}
			}
			wp_reset_postdata();
		}

		// 3. Fallback to site-wide recent posts if slots still remain.
		$remaining = $limit - count( $collected );
		if ( $remaining > 0 ) {
			$recent_query = new \WP_Query(
				array(
					'post_type'           => 'post',
					'post_status'         => 'publish',
					'posts_per_page'      => $remaining,
					'post__not_in'        => $used_ids,
					'orderby'             => 'date',
					'order'               => 'DESC',
					'ignore_sticky_posts' => true,
					'no_found_rows'       => true,
				)
			);

			if ( $recent_query->have_posts() ) {
				foreach ( $recent_query->posts as $recent_post ) {
					$url = get_permalink( $recent_post->ID );
					if ( ! $url ) {
						continue;
					}
					$collected[] = array(
						'id'    => (int) $recent_post->ID,
						'title' => sanitize_text_field( $recent_post->post_title ),
						'url'   => esc_url_raw( $url ),
					);
				}
			}
			wp_reset_postdata();
		}

		return array_slice( $collected, 0, $limit );
	}

	/**
	 * Extract H2/H3 headings from raw HTML content.
	 *
	 * @param string $html Raw post content.
	 * @return array
	 */
	private function extract_headings_from_html( $html ) {
		$headings = array();
		if ( '' === trim( (string) $html ) ) {
			return $headings;
		}

		if ( preg_match_all( '/<(h2|h3)\b[^>]*>(.*?)<\/\1>/is', (string) $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$level = strtoupper( $match[1] );
				$text  = trim( wp_strip_all_tags( $match[2] ) );
				if ( '' !== $text ) {
					$headings[] = array(
						'level' => $level,
						'text'  => sanitize_text_field( $text ),
					);
				}
			}
		}

		return array_slice( $headings, 0, 50 );
	}

	/**
	 * Convert raw Gutenberg/HTML content into clean plain text.
	 *
	 * @param string $raw_content Raw post content.
	 * @return string
	 */
	private function extract_plain_text_from_content( $raw_content ) {
		$no_blocks = preg_replace( '/<!--\s*\/?wp:.*?-->/s', '', (string) $raw_content );
		$no_short  = strip_shortcodes( (string) $no_blocks );
		$with_nl   = preg_replace( '/<\/(p|h1|h2|h3|h4|h5|h6|li|blockquote)>/i', "\n\n", $no_short );
		$plain     = wp_strip_all_tags( (string) $with_nl, false );
		$plain     = preg_replace( "/\n{3,}/", "\n\n", (string) $plain );
		return trim( (string) $plain );
	}

	/**
	 * Parse and sanitize headings JSON sent by the editor client.
	 *
	 * @param string $headings_json Raw JSON string.
	 * @return array
	 */
	private function parse_headings_input( $headings_json ) {
		$decoded = json_decode( (string) $headings_json, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$clean = array();
		foreach ( $decoded as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$level = isset( $item['level'] ) ? strtoupper( sanitize_text_field( $item['level'] ) ) : 'H2';
			if ( ! in_array( $level, array( 'H2', 'H3' ), true ) ) {
				$level = 'H2';
			}
			$text = isset( $item['text'] ) ? trim( sanitize_text_field( $item['text'] ) ) : '';
			if ( '' !== $text ) {
				$clean[] = array(
					'level' => $level,
					'text'  => $text,
				);
			}
		}

		return array_slice( $clean, 0, 50 );
	}

	/**
	 * Resolve a human-readable language instruction from the site's WordPress locale.
	 *
	 * @param string $locale WordPress locale code (e.g. en_US, tr_TR, de_DE).
	 * @return string
	 */
	private function resolve_locale_language_label( $locale ) {
		$map = array(
			'en' => 'English',
			'tr' => 'Turkish (Türkçe)',
			'de' => 'German (Deutsch)',
			'fr' => 'French (Français)',
			'es' => 'Spanish (Español)',
			'it' => 'Italian (Italiano)',
			'pt' => 'Portuguese (Português)',
			'nl' => 'Dutch (Nederlands)',
			'pl' => 'Polish (Polski)',
			'ru' => 'Russian (Русский)',
			'ar' => 'Arabic (العربية)',
			'ja' => 'Japanese (日本語)',
			'ko' => 'Korean (한국어)',
			'zh' => 'Chinese (中文)',
			'sv' => 'Swedish (Svenska)',
			'da' => 'Danish (Dansk)',
			'fi' => 'Finnish (Suomi)',
			'nb' => 'Norwegian (Norsk)',
			'el' => 'Greek (Ελληνικά)',
			'uk' => 'Ukrainian (Українська)',
		);

		$parts = preg_split( '/[_-]/', strtolower( (string) $locale ) );
		$lang  = ! empty( $parts[0] ) ? $parts[0] : 'en';

		return isset( $map[ $lang ] ) ? $map[ $lang ] : 'the language of locale ' . $locale;
	}

	/**
	 * Build shared system & user prompts for all AI providers using Smart Site Context and post categories.
	 *
	 * @param string $title            Post title.
	 * @param array  $headings         Extracted H2/H3 headings.
	 * @param string $content          Plain text content.
	 * @param string $focus_keyword    Focus keyword.
	 * @param array  $candidates       Internal link candidates.
	 * @param array  $image_audit      Image alt audit summary.
	 * @param array  $settings         Plugin settings.
	 * @param array  $category_context Resolved post category hierarchy.
	 * @return array{system: string, user: string}
	 */
	private function build_prompt_context( $title, $headings, $content, $focus_keyword, $candidates, $image_audit, $settings, $category_context = array() ) {
		$locale         = function_exists( 'get_locale' ) ? get_locale() : 'en_US';
		$language_label = $this->resolve_locale_language_label( $locale );
		$custom_context = isset( $settings['editorial_tone'] ) ? trim( (string) $settings['editorial_tone'] ) : '';

		$site_name = function_exists( 'get_bloginfo' ) ? sanitize_text_field( (string) get_bloginfo( 'name' ) ) : '';
		$site_desc = function_exists( 'get_bloginfo' ) ? sanitize_text_field( (string) get_bloginfo( 'description' ) ) : '';

		$cat_paths     = isset( $category_context['paths'] ) && is_array( $category_context['paths'] ) ? $category_context['paths'] : array();
		$category_line = ! empty( $cat_paths ) ? implode( ' | ', $cat_paths ) : 'None / Uncategorized';

		$context_instruction = '' !== $custom_context
			? 'Automatic WordPress Site Signals (Site Title, Tagline, Post Category) combined with Custom Site Niche & Brand Voice provided below.'
			: 'Pure Automatic Mode: Derive exact publisher domain expertise, target audience, and editorial tone automatically from WordPress Site Title, Tagline, and Active Post Category.';

		$custom_voice_line = '' !== $custom_context
			? $custom_context
			: '(Not specified — automatically match the domain authority and reader intent of the Site Title, Tagline, and Post Category.)';

		$system_instruction = sprintf(
			"You are CiteGEO, a senior Generative Engine Optimization (GEO), Topical Authority Strategist, and Technical SEO Editor.\n\n"
			. "TARGET SITE & ARTICLE IDENTITY:\n"
			. "- Site Title: %s\n"
			. "- Site Tagline / Description: %s\n"
			. "- Active Post Category / Subcategory: %s\n"
			. "- Context Mode: %s\n"
			. "- Custom Site Niche & Brand Voice: %s\n"
			. "- WordPress Site Locale: %s (%s)\n\n"
			. "CRITICAL MULTILINGUAL OUTPUT RULE:\n"
			. "You MUST write EVERY generated text field—including 'score_summary', 'strong_concepts', 'missing_subtopics', 'citation_gaps', 'suggested_sections', 'alternative_titles', 'meta_description', 'faq_items' (questions and answers), 'internal_links.anchor_context', and 'editorial_style'—strictly in natural, idiomatic %s matching WordPress locale '%s'. Never reply in a different language unless the target locale matches it.\n\n"
			. "TASK RULES:\n"
			. "1. Return ONLY valid JSON adhering strictly to the required schema (no markdown fences or commentary).\n"
			. "2. Score 'overall_score' objectively from 0 to 100 based on topical depth, AI citation readiness (clear entity definitions, concise factual answers, scannable hierarchy), SEO meta alignment, and image accessibility.\n"
			. "3. Write 'score_summary' as exactly 2 concise editorial sentences.\n"
			. "4. In 'topical_authority', list 3-6 'strong_concepts' thoroughly covered and 3-5 'missing_subtopics' (semantic blind spots needed for authority within this site's niche and active post category).\n"
			. "5. In 'geo_readiness.suggested_sections', generate exactly 2 ready-to-insert H2 or H3 sections, each with a citation-ready encyclopedic summary paragraph (45-75 words) that AI search engines (ChatGPT, Gemini, Perplexity) can directly quote.\n"
			. "6. In 'seo_meta', provide exactly 2 high-CTR, non-clickbait 'alternative_titles' (50-65 chars) and 1 'meta_description' (145-158 chars).\n"
			. "7. In 'faq_items', generate 2 to 3 concise, high-intent question-and-answer pairs directly grounded in the article topic, suitable for an FAQPage JSON-LD schema.\n"
			. "8. In 'internal_links', select ONLY 2 or 3 genuinely semantically relevant posts from the 'INTERNAL LINK CANDIDATES' list below (return an empty array if none fit or list is empty). NEVER invent URLs not present in the list.\n"
			. "9. In 'editorial_style', evaluate tone alignment with the target site identity/niche/category and provide concrete readability & structural recommendations (referencing image alt hygiene if issues exist).",
			'' !== $site_name ? $site_name : '(WordPress Site)',
			'' !== $site_desc ? $site_desc : '(Not set)',
			$category_line,
			$context_instruction,
			$custom_voice_line,
			$locale,
			$language_label,
			$language_label,
			$locale
		);

		$headings_text = 'None (No H2/H3 headings found yet)';
		if ( ! empty( $headings ) ) {
			$lines = array();
			foreach ( $headings as $h ) {
				$lines[] = '- [' . $h['level'] . '] ' . $h['text'];
			}
			$headings_text = implode( "\n", $lines );
		}

		$candidates_text = 'No published candidate posts found on site.';
		if ( ! empty( $candidates ) ) {
			$cand_lines = array();
			foreach ( $candidates as $cand ) {
				$cand_lines[] = '- Title: "' . $cand['title'] . '" | URL: ' . $cand['url'];
			}
			$candidates_text = implode( "\n", $cand_lines );
		}

		$image_summary = sprintf(
			'Total images: %d | Passed: %d | Issues: %d',
			(int) $image_audit['total_images'],
			(int) $image_audit['passed_count'],
			(int) $image_audit['issue_count']
		);

		$keyword_text = '' !== $focus_keyword ? $focus_keyword : 'Not specified (infer primary entities from content)';

		$user_prompt = "Analyze the following content for GEO, Topical Authority, and SEO:\n\n"
			. "POST TITLE:\n" . ( '' !== $title ? $title : '(Untitled draft)' ) . "\n\n"
			. "POST CATEGORY / SUBCATEGORY:\n" . $category_line . "\n\n"
			. "FOCUS KEYWORD:\n" . $keyword_text . "\n\n"
			. "IMAGE ALT AUDIT SUMMARY:\n" . $image_summary . "\n\n"
			. "EXISTING HEADINGS (H2/H3):\n" . $headings_text . "\n\n"
			. "INTERNAL LINK CANDIDATES (Choose ONLY from these):\n" . $candidates_text . "\n\n"
			. "ARTICLE CONTENT:\n" . $content;

		return array(
			'system' => $system_instruction,
			'user'   => $user_prompt,
		);
	}

	/**
	 * Return standard strict JSON Schema (used by OpenAI json_schema and prompt-guided providers).
	 *
	 * @return array
	 */
	private function get_standard_json_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array(
				'overall_score',
				'score_summary',
				'topical_authority',
				'geo_readiness',
				'seo_meta',
				'faq_items',
				'internal_links',
				'editorial_style',
			),
			'properties'           => array(
				'overall_score'     => array(
					'type'        => 'integer',
					'description' => 'Overall GEO and Topical Authority score from 0 to 100.',
				),
				'score_summary'     => array(
					'type'        => 'string',
					'description' => 'Two-sentence editorial assessment.',
				),
				'topical_authority' => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'strong_concepts', 'missing_subtopics' ),
					'properties'           => array(
						'strong_concepts'   => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'missing_subtopics' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
				),
				'geo_readiness'     => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'citation_gaps', 'suggested_sections' ),
					'properties'           => array(
						'citation_gaps'      => array( 'type' => 'string' ),
						'suggested_sections' => array(
							'type'  => 'array',
							'items' => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'heading_level', 'heading_text', 'summary_paragraph' ),
								'properties'           => array(
									'heading_level'     => array( 'type' => 'string' ),
									'heading_text'      => array( 'type' => 'string' ),
									'summary_paragraph' => array( 'type' => 'string' ),
								),
							),
						),
					),
				),
				'seo_meta'          => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'alternative_titles', 'meta_description' ),
					'properties'           => array(
						'alternative_titles' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'meta_description'   => array( 'type' => 'string' ),
					),
				),
				'faq_items'         => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array( 'question', 'answer' ),
						'properties'           => array(
							'question' => array( 'type' => 'string' ),
							'answer'   => array( 'type' => 'string' ),
						),
					),
				),
				'internal_links'    => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array( 'target_title', 'target_url', 'anchor_context' ),
						'properties'           => array(
							'target_title'   => array( 'type' => 'string' ),
							'target_url'     => array( 'type' => 'string' ),
							'anchor_context' => array( 'type' => 'string' ),
						),
					),
				),
				'editorial_style'   => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'tone_fit', 'readability_notes' ),
					'properties'           => array(
						'tone_fit'          => array( 'type' => 'string' ),
						'readability_notes' => array( 'type' => 'string' ),
					),
				),
			),
		);
	}

	/**
	 * Return Gemini responseSchema (uppercase types without additionalProperties).
	 *
	 * @return array
	 */
	private function get_gemini_response_schema() {
		return array(
			'type'       => 'OBJECT',
			'required'   => array(
				'overall_score',
				'score_summary',
				'topical_authority',
				'geo_readiness',
				'seo_meta',
				'faq_items',
				'internal_links',
				'editorial_style',
			),
			'properties' => array(
				'overall_score'     => array(
					'type'        => 'INTEGER',
					'description' => 'Overall GEO and Topical Authority score from 0 to 100.',
				),
				'score_summary'     => array(
					'type'        => 'STRING',
					'description' => 'Two-sentence editorial assessment.',
				),
				'topical_authority' => array(
					'type'       => 'OBJECT',
					'required'   => array( 'strong_concepts', 'missing_subtopics' ),
					'properties' => array(
						'strong_concepts'   => array(
							'type'  => 'ARRAY',
							'items' => array( 'type' => 'STRING' ),
						),
						'missing_subtopics' => array(
							'type'  => 'ARRAY',
							'items' => array( 'type' => 'STRING' ),
						),
					),
				),
				'geo_readiness'     => array(
					'type'       => 'OBJECT',
					'required'   => array( 'citation_gaps', 'suggested_sections' ),
					'properties' => array(
						'citation_gaps'      => array( 'type' => 'STRING' ),
						'suggested_sections' => array(
							'type'  => 'ARRAY',
							'items' => array(
								'type'       => 'OBJECT',
								'required'   => array( 'heading_level', 'heading_text', 'summary_paragraph' ),
								'properties' => array(
									'heading_level'     => array( 'type' => 'STRING' ),
									'heading_text'      => array( 'type' => 'STRING' ),
									'summary_paragraph' => array( 'type' => 'STRING' ),
								),
							),
						),
					),
				),
				'seo_meta'          => array(
					'type'       => 'OBJECT',
					'required'   => array( 'alternative_titles', 'meta_description' ),
					'properties' => array(
						'alternative_titles' => array(
							'type'  => 'ARRAY',
							'items' => array( 'type' => 'STRING' ),
						),
						'meta_description'   => array( 'type' => 'STRING' ),
					),
				),
				'faq_items'         => array(
					'type'  => 'ARRAY',
					'items' => array(
						'type'       => 'OBJECT',
						'required'   => array( 'question', 'answer' ),
						'properties' => array(
							'question' => array( 'type' => 'STRING' ),
							'answer'   => array( 'type' => 'STRING' ),
						),
					),
				),
				'internal_links'    => array(
					'type'  => 'ARRAY',
					'items' => array(
						'type'       => 'OBJECT',
						'required'   => array( 'target_title', 'target_url', 'anchor_context' ),
						'properties' => array(
							'target_title'   => array( 'type' => 'STRING' ),
							'target_url'     => array( 'type' => 'STRING' ),
							'anchor_context' => array( 'type' => 'STRING' ),
						),
					),
				),
				'editorial_style'   => array(
					'type'       => 'OBJECT',
					'required'   => array( 'tone_fit', 'readability_notes' ),
					'properties' => array(
						'tone_fit'          => array( 'type' => 'STRING' ),
						'readability_notes' => array( 'type' => 'STRING' ),
					),
				),
			),
		);
	}

	/**
	 * Route the analysis request to the active AI provider adapter.
	 *
	 * @param string $provider           Provider slug.
	 * @param string $model              Concrete model identifier.
	 * @param string $api_key            Plaintext API key.
	 * @param string $system_instruction System prompt text.
	 * @param string $user_prompt        User prompt text.
	 * @return string|\WP_Error Raw response text or WP_Error.
	 */
	private function dispatch_provider_analysis( $provider, $model, $api_key, $system_instruction, $user_prompt ) {
		switch ( $provider ) {
			case 'openai':
				return $this->request_openai( $model, $api_key, $system_instruction, $user_prompt );
			case 'anthropic':
				return $this->request_anthropic( $model, $api_key, $system_instruction, $user_prompt );
			case 'openrouter':
				return $this->request_openrouter( $model, $api_key, $system_instruction, $user_prompt );
			case 'gemini':
			default:
				return $this->request_gemini( $model, $api_key, $system_instruction, $user_prompt );
		}
	}

	/**
	 * Execute a wp_remote_post call and validate HTTP status for any AI provider.
	 *
	 * @param string $provider Provider slug.
	 * @param string $endpoint REST endpoint URL.
	 * @param array  $headers  HTTP headers.
	 * @param array  $payload  Request JSON body.
	 * @return array|\WP_Error Decoded JSON response array or WP_Error.
	 */
	private function perform_provider_post( $provider, $endpoint, $headers, $payload ) {
		$provider_name = self::get_provider_short_name( $provider );

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 45,
				'headers' => $headers,
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$err_msg = $response->get_error_message();
			if ( false !== stripos( $err_msg, 'timed out' ) || false !== stripos( $err_msg, 'timeout' ) ) {
				return new \WP_Error(
					'citegeo_timeout',
					sprintf(
						/* translators: %s: AI provider display name */
						__( '%s API request timed out after 45 seconds. Please try again.', 'twookeys-citegeo' ),
						$provider_name
					),
					array( 'status' => 504 )
				);
			}
			return new \WP_Error(
				'citegeo_http_error',
				sprintf(
					/* translators: %s: WP_Error message */
					__( 'API connection error: %s', 'twookeys-citegeo' ),
					$err_msg
				),
				array( 'status' => 500 )
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$decoded     = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $status_code < 200 || $status_code >= 300 ) {
			return new \WP_Error(
				'citegeo_api_status',
				self::map_http_error_message( $status_code, $this->extract_api_error_detail( $decoded ), $provider_name ),
				array( 'status' => $status_code )
			);
		}

		if ( ! is_array( $decoded ) ) {
			return new \WP_Error(
				'citegeo_empty_response',
				sprintf(
					/* translators: %s: AI provider display name */
					__( '%s API returned an empty or unexpected response. Please try again.', 'twookeys-citegeo' ),
					$provider_name
				),
				array( 'status' => 502 )
			);
		}

		return $decoded;
	}

	/**
	 * Google Gemini adapter.
	 *
	 * @param string $model              Model slug.
	 * @param string $api_key            API key.
	 * @param string $system_instruction System instruction.
	 * @param string $user_prompt        User prompt.
	 * @return string|\WP_Error
	 */
	private function request_gemini( $model, $api_key, $system_instruction, $user_prompt ) {
		$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
		$payload  = array(
			'systemInstruction' => array(
				'parts' => array(
					array( 'text' => $system_instruction ),
				),
			),
			'contents'          => array(
				array(
					'role'  => 'user',
					'parts' => array(
						array( 'text' => $user_prompt ),
					),
				),
			),
			'generationConfig'  => array(
				'temperature'      => 0.4,
				'responseMimeType' => 'application/json',
				'responseSchema'   => $this->get_gemini_response_schema(),
			),
		);

		$decoded = $this->perform_provider_post(
			'gemini',
			$endpoint,
			array(
				'Content-Type'   => 'application/json',
				'x-goog-api-key' => $api_key,
			),
			$payload
		);

		if ( is_wp_error( $decoded ) ) {
			return $decoded;
		}

		$raw_text = $this->extract_text_from_gemini_response( $decoded );
		if ( '' === $raw_text ) {
			return new \WP_Error(
				'citegeo_empty_response',
				__( 'Google Gemini API returned an empty or unexpected response. Please try again.', 'twookeys-citegeo' ),
				array( 'status' => 502 )
			);
		}

		return $raw_text;
	}

	/**
	 * OpenAI Chat Completions adapter with strict JSON schema output.
	 *
	 * @param string $model              Model slug.
	 * @param string $api_key            API key.
	 * @param string $system_instruction System instruction.
	 * @param string $user_prompt        User prompt.
	 * @return string|\WP_Error
	 */
	private function request_openai( $model, $api_key, $system_instruction, $user_prompt ) {
		$payload = array(
			'model'           => $model,
			'temperature'     => 0.4,
			'response_format' => array(
				'type'        => 'json_schema',
				'json_schema' => array(
					'name'   => 'citegeo_analysis_report',
					'strict' => true,
					'schema' => $this->get_standard_json_schema(),
				),
			),
			'messages'        => array(
				array(
					'role'    => 'system',
					'content' => $system_instruction,
				),
				array(
					'role'    => 'user',
					'content' => $user_prompt,
				),
			),
		);

		$decoded = $this->perform_provider_post(
			'openai',
			'https://api.openai.com/v1/chat/completions',
			array(
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $api_key,
			),
			$payload
		);

		if ( is_wp_error( $decoded ) ) {
			return $decoded;
		}

		$text = isset( $decoded['choices'][0]['message']['content'] ) && is_string( $decoded['choices'][0]['message']['content'] )
			? trim( $decoded['choices'][0]['message']['content'] )
			: '';

		if ( '' === $text ) {
			return new \WP_Error(
				'citegeo_empty_response',
				__( 'OpenAI API returned an empty or unexpected response. Please try again.', 'twookeys-citegeo' ),
				array( 'status' => 502 )
			);
		}

		return $text;
	}

	/**
	 * Anthropic Messages API adapter.
	 *
	 * @param string $model              Model slug.
	 * @param string $api_key            API key.
	 * @param string $system_instruction System instruction.
	 * @param string $user_prompt        User prompt.
	 * @return string|\WP_Error
	 */
	private function request_anthropic( $model, $api_key, $system_instruction, $user_prompt ) {
		$schema_json = wp_json_encode( $this->get_standard_json_schema() );
		$system      = $system_instruction . "\n\nREQUIRED JSON SCHEMA:\n" . $schema_json;

		$payload = array(
			'model'       => $model,
			'max_tokens'  => 4096,
			'temperature' => 0.4,
			'system'      => $system,
			'messages'    => array(
				array(
					'role'    => 'user',
					'content' => $user_prompt,
				),
			),
		);

		$decoded = $this->perform_provider_post(
			'anthropic',
			'https://api.anthropic.com/v1/messages',
			array(
				'Content-Type'      => 'application/json',
				'x-api-key'         => $api_key,
				'anthropic-version' => '2023-06-01',
			),
			$payload
		);

		if ( is_wp_error( $decoded ) ) {
			return $decoded;
		}

		$buffer = '';
		if ( isset( $decoded['content'] ) && is_array( $decoded['content'] ) ) {
			foreach ( $decoded['content'] as $block ) {
				if ( is_array( $block ) && isset( $block['type'], $block['text'] ) && 'text' === $block['type'] && is_string( $block['text'] ) ) {
					$buffer .= $block['text'];
				}
			}
		}

		$buffer = trim( $buffer );
		if ( '' === $buffer ) {
			return new \WP_Error(
				'citegeo_empty_response',
				__( 'Anthropic API returned an empty or unexpected response. Please try again.', 'twookeys-citegeo' ),
				array( 'status' => 502 )
			);
		}

		return $buffer;
	}

	/**
	 * OpenRouter unified Chat Completions adapter.
	 *
	 * @param string $model              Model slug.
	 * @param string $api_key            API key.
	 * @param string $system_instruction System instruction.
	 * @param string $user_prompt        User prompt.
	 * @return string|\WP_Error
	 */
	private function request_openrouter( $model, $api_key, $system_instruction, $user_prompt ) {
		$schema_json = wp_json_encode( $this->get_standard_json_schema() );
		$system      = $system_instruction . "\n\nREQUIRED JSON SCHEMA:\n" . $schema_json;

		$payload = array(
			'model'           => $model,
			'temperature'     => 0.4,
			'response_format' => array(
				'type' => 'json_object',
			),
			'messages'        => array(
				array(
					'role'    => 'system',
					'content' => $system,
				),
				array(
					'role'    => 'user',
					'content' => $user_prompt,
				),
			),
		);

		$decoded = $this->perform_provider_post(
			'openrouter',
			'https://openrouter.ai/api/v1/chat/completions',
			array(
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $api_key,
				'HTTP-Referer'  => home_url( '/' ),
				'X-Title'       => 'CiteGEO WordPress Plugin',
			),
			$payload
		);

		if ( is_wp_error( $decoded ) ) {
			return $decoded;
		}

		$text = isset( $decoded['choices'][0]['message']['content'] ) && is_string( $decoded['choices'][0]['message']['content'] )
			? trim( $decoded['choices'][0]['message']['content'] )
			: '';

		if ( '' === $text ) {
			return new \WP_Error(
				'citegeo_empty_response',
				__( 'OpenRouter API returned an empty or unexpected response. Please try again.', 'twookeys-citegeo' ),
				array( 'status' => 502 )
			);
		}

		return $text;
	}

	/**
	 * Extract final text from Gemini response while skipping any thinking parts.
	 *
	 * @param mixed $decoded Decoded API JSON response.
	 * @return string
	 */
	private function extract_text_from_gemini_response( $decoded ) {
		if ( ! is_array( $decoded ) || empty( $decoded['candidates'][0]['content']['parts'] ) ) {
			return '';
		}

		$parts  = $decoded['candidates'][0]['content']['parts'];
		$buffer = '';

		foreach ( $parts as $part ) {
			if ( ! is_array( $part ) ) {
				continue;
			}
			if ( isset( $part['thought'] ) && true === $part['thought'] ) {
				continue;
			}
			if ( ! empty( $part['thought'] ) ) {
				continue;
			}
			if ( isset( $part['text'] ) && is_string( $part['text'] ) ) {
				$buffer .= $part['text'];
			}
		}

		return trim( $buffer );
	}

	/**
	 * Strip markdown fences if present and decode JSON safely.
	 *
	 * @param string $raw_text Raw Gemini output text.
	 * @return array|null
	 */
	private function clean_and_decode_json( $raw_text ) {
		$cleaned = trim( (string) $raw_text );
		$cleaned = preg_replace( '/^\s*```(?:json)?\s*/i', '', $cleaned );
		$cleaned = preg_replace( '/\s*```\s*$/', '', $cleaned );
		$cleaned = trim( (string) $cleaned );

		$data = json_decode( $cleaned, true );
		if ( JSON_ERROR_NONE === json_last_error() && is_array( $data ) ) {
			return $data;
		}

		$first_brace = strpos( $cleaned, '{' );
		$last_brace  = strrpos( $cleaned, '}' );

		if ( false !== $first_brace && false !== $last_brace && $last_brace > $first_brace ) {
			$slice = substr( $cleaned, $first_brace, $last_brace - $first_brace + 1 );
			$data  = json_decode( $slice, true );
			if ( JSON_ERROR_NONE === json_last_error() && is_array( $data ) ) {
				return $data;
			}
		}

		return null;
	}

	/**
	 * Normalize and sanitize the parsed AI report alongside deterministic image audit results.
	 *
	 * @param array  $raw           Decoded JSON data.
	 * @param string $model         Model identifier used.
	 * @param string $provider      Provider slug used.
	 * @param string $focus_keyword Focus keyword.
	 * @param array  $candidates    Allowed internal link candidates.
	 * @param array  $image_audit   Image alt attribute audit results.
	 * @return array
	 */
	private function normalize_report_data( $raw, $model, $provider, $focus_keyword, $candidates, $image_audit ) {
		$score = isset( $raw['overall_score'] ) ? (int) $raw['overall_score'] : 0;
		$score = max( 0, min( 100, $score ) );

		$score_summary = isset( $raw['score_summary'] ) && is_string( $raw['score_summary'] )
			? sanitize_textarea_field( $raw['score_summary'] )
			: '';

		$strong_concepts = array();
		if ( isset( $raw['topical_authority']['strong_concepts'] ) && is_array( $raw['topical_authority']['strong_concepts'] ) ) {
			foreach ( $raw['topical_authority']['strong_concepts'] as $item ) {
				if ( is_string( $item ) && '' !== trim( $item ) ) {
					$strong_concepts[] = sanitize_text_field( $item );
				}
			}
		}

		$missing_subtopics = array();
		if ( isset( $raw['topical_authority']['missing_subtopics'] ) && is_array( $raw['topical_authority']['missing_subtopics'] ) ) {
			foreach ( $raw['topical_authority']['missing_subtopics'] as $item ) {
				if ( is_string( $item ) && '' !== trim( $item ) ) {
					$missing_subtopics[] = sanitize_text_field( $item );
				}
			}
		}

		$citation_gaps = isset( $raw['geo_readiness']['citation_gaps'] ) && is_string( $raw['geo_readiness']['citation_gaps'] )
			? sanitize_textarea_field( $raw['geo_readiness']['citation_gaps'] )
			: '';

		$suggested_sections = array();
		if ( isset( $raw['geo_readiness']['suggested_sections'] ) && is_array( $raw['geo_readiness']['suggested_sections'] ) ) {
			foreach ( array_slice( $raw['geo_readiness']['suggested_sections'], 0, 2 ) as $sec ) {
				if ( ! is_array( $sec ) ) {
					continue;
				}
				$lvl = isset( $sec['heading_level'] ) ? strtoupper( sanitize_text_field( $sec['heading_level'] ) ) : 'H2';
				if ( ! in_array( $lvl, array( 'H2', 'H3' ), true ) ) {
					$lvl = 'H2';
				}
				$suggested_sections[] = array(
					'heading_level'     => $lvl,
					'heading_text'      => isset( $sec['heading_text'] ) ? sanitize_text_field( $sec['heading_text'] ) : '',
					'summary_paragraph' => isset( $sec['summary_paragraph'] ) ? sanitize_textarea_field( $sec['summary_paragraph'] ) : '',
				);
			}
		}

		$alternative_titles = array();
		if ( isset( $raw['seo_meta']['alternative_titles'] ) && is_array( $raw['seo_meta']['alternative_titles'] ) ) {
			foreach ( array_slice( $raw['seo_meta']['alternative_titles'], 0, 2 ) as $alt_title ) {
				if ( is_string( $alt_title ) && '' !== trim( $alt_title ) ) {
					$alternative_titles[] = sanitize_text_field( $alt_title );
				}
			}
		}

		$meta_description = isset( $raw['seo_meta']['meta_description'] ) && is_string( $raw['seo_meta']['meta_description'] )
			? sanitize_textarea_field( $raw['seo_meta']['meta_description'] )
			: '';

		$faq_items = array();
		if ( isset( $raw['faq_items'] ) && is_array( $raw['faq_items'] ) ) {
			foreach ( array_slice( $raw['faq_items'], 0, 4 ) as $faq ) {
				if ( ! is_array( $faq ) ) {
					continue;
				}
				$q = isset( $faq['question'] ) ? trim( sanitize_text_field( $faq['question'] ) ) : '';
				$a = isset( $faq['answer'] ) ? trim( sanitize_textarea_field( $faq['answer'] ) ) : '';
				if ( '' !== $q && '' !== $a ) {
					$faq_items[] = array(
						'question' => $q,
						'answer'   => $a,
					);
				}
			}
		}

		$allowed_urls = array();
		foreach ( $candidates as $cand ) {
			if ( ! empty( $cand['url'] ) ) {
				$allowed_urls[ untrailingslashit( $cand['url'] ) ] = $cand;
			}
		}

		$internal_links = array();
		if ( isset( $raw['internal_links'] ) && is_array( $raw['internal_links'] ) ) {
			foreach ( array_slice( $raw['internal_links'], 0, 3 ) as $link_item ) {
				if ( ! is_array( $link_item ) ) {
					continue;
				}
				$target_url = isset( $link_item['target_url'] ) ? esc_url_raw( $link_item['target_url'] ) : '';
				if ( '' === $target_url ) {
					continue;
				}

				$normalized_key = untrailingslashit( $target_url );
				if ( ! empty( $allowed_urls ) && ! isset( $allowed_urls[ $normalized_key ] ) ) {
					continue;
				}

				$target_title = isset( $link_item['target_title'] ) ? sanitize_text_field( $link_item['target_title'] ) : '';
				if ( '' === $target_title && isset( $allowed_urls[ $normalized_key ]['title'] ) ) {
					$target_title = $allowed_urls[ $normalized_key ]['title'];
				}
				if ( '' === $target_title ) {
					continue;
				}

				$anchor_context = isset( $link_item['anchor_context'] )
					? sanitize_textarea_field( $link_item['anchor_context'] )
					: '';

				$html_link = '<a href="' . esc_url( $target_url ) . '">' . esc_html( $target_title ) . '</a>';

				$internal_links[] = array(
					'target_title'   => $target_title,
					'target_url'     => $target_url,
					'anchor_context' => $anchor_context,
					'html_link'      => $html_link,
				);
			}
		}

		$tone_fit = isset( $raw['editorial_style']['tone_fit'] ) && is_string( $raw['editorial_style']['tone_fit'] )
			? sanitize_textarea_field( $raw['editorial_style']['tone_fit'] )
			: '';

		$readability_notes = isset( $raw['editorial_style']['readability_notes'] ) && is_string( $raw['editorial_style']['readability_notes'] )
			? sanitize_textarea_field( $raw['editorial_style']['readability_notes'] )
			: '';

		$formatted_date = function_exists( 'wp_date' )
			? wp_date( 'Y-m-d H:i' )
			: gmdate( 'Y-m-d H:i' );

		return array(
			'overall_score'     => $score,
			'score_summary'     => $score_summary,
			'topical_authority' => array(
				'strong_concepts'   => $strong_concepts,
				'missing_subtopics' => $missing_subtopics,
			),
			'image_audit'       => $image_audit,
			'geo_readiness'     => array(
				'citation_gaps'      => $citation_gaps,
				'suggested_sections' => $suggested_sections,
			),
			'seo_meta'          => array(
				'alternative_titles' => $alternative_titles,
				'meta_description'   => $meta_description,
			),
			'faq_items'         => $faq_items,
			'internal_links'    => $internal_links,
			'editorial_style'   => array(
				'tone_fit'          => $tone_fit,
				'readability_notes' => $readability_notes,
			),
			'meta'              => array(
				'analyzed_at'           => current_time( 'mysql' ),
				'analyzed_at_formatted' => $formatted_date,
				'provider_used'         => Security::normalize_provider_slug( $provider ),
				'model_used'            => sanitize_text_field( $model ),
				'focus_keyword'         => sanitize_text_field( $focus_keyword ),
				'locale'                => function_exists( 'get_locale' ) ? sanitize_text_field( get_locale() ) : 'en_US',
			),
		);
	}
}
