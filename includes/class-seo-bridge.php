<?php
/**
 * Universal SEO Bridge for Rank Math, Yoast SEO, All in One SEO, and standalone fallback.
 *
 * @package CiteGEO
 */

namespace CiteGEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SEO_Bridge {

	/**
	 * Register standalone frontend SEO output hooks when no third-party SEO plugin is active.
	 */
	public function __construct() {
		add_filter( 'pre_get_document_title', array( $this, 'filter_document_title' ), 20 );
		add_action( 'wp_head', array( $this, 'render_standalone_head_tags' ), 1 );
	}

	/**
	 * Detect which SEO plugin is currently active.
	 *
	 * @return string One of 'rankmath', 'yoast', 'aioseo', or 'none'.
	 */
	public function detect_active_plugin() {
		if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) {
			return 'rankmath';
		}

		if ( defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Options' ) ) {
			return 'yoast';
		}

		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			return 'aioseo';
		}

		return 'none';
	}

	/**
	 * Return a human-readable label for the detected SEO environment.
	 *
	 * @return string
	 */
	public function get_active_plugin_label() {
		switch ( $this->detect_active_plugin() ) {
			case 'rankmath':
				return 'Rank Math SEO';
			case 'yoast':
				return 'Yoast SEO';
			case 'aioseo':
				return 'All in One SEO';
			default:
				return __( 'CiteGEO Standalone SEO', 'twookeys-citegeo' );
		}
	}

	/**
	 * Read the focus keyword/keyphrase from the active SEO plugin or fallback meta.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public function get_focus_keyword( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 ) {
			return '';
		}

		$plugin = $this->detect_active_plugin();

		if ( 'rankmath' === $plugin ) {
			$kw = get_post_meta( $post_id, 'rank_math_focus_keyword', true );
			if ( is_string( $kw ) && '' !== trim( $kw ) ) {
				return sanitize_text_field( $kw );
			}
		}

		if ( 'yoast' === $plugin ) {
			$kw = get_post_meta( $post_id, '_yoast_wpseo_focuskw', true );
			if ( is_string( $kw ) && '' !== trim( $kw ) ) {
				return sanitize_text_field( $kw );
			}
		}

		if ( 'aioseo' === $plugin ) {
			$aioseo_kw = $this->get_aioseo_focus_keyword( $post_id );
			if ( '' !== $aioseo_kw ) {
				return $aioseo_kw;
			}
		}

		// Secondary fallback checks in case an SEO plugin was previously used or disabled.
		$fallback_keys = array(
			'rank_math_focus_keyword',
			'_yoast_wpseo_focuskw',
			'_citegeo_focus_keyword',
		);

		foreach ( $fallback_keys as $meta_key ) {
			$val = get_post_meta( $post_id, $meta_key, true );
			if ( is_string( $val ) && '' !== trim( $val ) ) {
				return sanitize_text_field( $val );
			}
		}

		return '';
	}

	/**
	 * Extract AIOSEO keyphrase from post meta or the aioseo_posts table when available.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function get_aioseo_focus_keyword( $post_id ) {
		global $wpdb;

		$raw_meta = get_post_meta( $post_id, '_aioseo_keywords', true );
		if ( is_string( $raw_meta ) && '' !== trim( $raw_meta ) ) {
			$decoded = json_decode( $raw_meta, true );
			if ( is_array( $decoded ) && isset( $decoded[0] ) && is_string( $decoded[0] ) ) {
				return sanitize_text_field( $decoded[0] );
			}
			return sanitize_text_field( $raw_meta );
		}

		$table_name = $wpdb->prefix . 'aioseo_posts';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$table_exists = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name )
		);

		if ( $table_exists === $table_name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$keyphrases_json = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT keyphrases FROM {$table_name} WHERE post_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$post_id
				)
			);
			if ( is_string( $keyphrases_json ) && '' !== trim( $keyphrases_json ) ) {
				$kp = json_decode( $keyphrases_json, true );
				if ( is_array( $kp ) && ! empty( $kp['focus']['keyphrase'] ) ) {
					return sanitize_text_field( $kp['focus']['keyphrase'] );
				}
			}
		}

		return '';
	}

	/**
	 * Sync an SEO title or meta description to the active SEO plugin or CiteGEO standalone meta.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $field   Either 'title' or 'description'.
	 * @param string $value   New SEO value.
	 * @return array{plugin: string, meta_key: string, value: string}
	 */
	public function update_seo_meta( $post_id, $field, $value ) {
		$post_id = absint( $post_id );
		$value   = 'title' === $field
			? sanitize_text_field( $value )
			: sanitize_textarea_field( $value );

		$plugin   = $this->detect_active_plugin();
		$meta_key = '';

		switch ( $plugin ) {
			case 'rankmath':
				$meta_key = 'title' === $field ? 'rank_math_title' : 'rank_math_description';
				update_post_meta( $post_id, $meta_key, $value );
				break;

			case 'yoast':
				$meta_key = 'title' === $field ? '_yoast_wpseo_title' : '_yoast_wpseo_metadesc';
				update_post_meta( $post_id, $meta_key, $value );
				break;

			case 'aioseo':
				$meta_key = 'title' === $field ? '_aioseo_title' : '_aioseo_description';
				update_post_meta( $post_id, $meta_key, $value );
				$this->sync_aioseo_table( $post_id, $field, $value );
				break;

			default:
				$meta_key = 'title' === $field ? CITEGEO_SEO_TITLE_META_KEY : CITEGEO_SEO_DESC_META_KEY;
				update_post_meta( $post_id, $meta_key, $value );
				break;
		}

		return array(
			'plugin'   => $plugin,
			'meta_key' => $meta_key,
			'value'    => $value,
		);
	}

	/**
	 * Update AIOSEO custom database table if present on the site.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $field   'title' or 'description'.
	 * @param string $value   Sanitized value.
	 * @return void
	 */
	private function sync_aioseo_table( $post_id, $field, $value ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'aioseo_posts';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$table_exists = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name )
		);

		if ( $table_exists !== $table_name ) {
			return;
		}

		$column = 'title' === $field ? 'title' : 'description';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table_name} WHERE post_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$post_id
			)
		);

		if ( $existing_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table_name,
				array(
					$column   => $value,
					'updated' => current_time( 'mysql', true ),
				),
				array( 'post_id' => $post_id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->insert(
				$table_name,
				array(
					'post_id' => $post_id,
					$column   => $value,
					'created' => current_time( 'mysql', true ),
					'updated' => current_time( 'mysql', true ),
				),
				array( '%d', '%s', '%s', '%s' )
			);
		}
	}

	/**
	 * Filter the HTML document <title> when running in standalone SEO mode.
	 *
	 * @param string $title Current document title.
	 * @return string
	 */
	public function filter_document_title( $title ) {
		if ( 'none' !== $this->detect_active_plugin() || ! is_singular() ) {
			return $title;
		}

		$post_id = get_queried_object_id();
		if ( ! $post_id ) {
			return $title;
		}

		$custom_title = get_post_meta( $post_id, CITEGEO_SEO_TITLE_META_KEY, true );
		if ( is_string( $custom_title ) && '' !== trim( $custom_title ) ) {
			return sanitize_text_field( $custom_title );
		}

		return $title;
	}

	/**
	 * Render standalone <meta name="description"> and OpenGraph tags when no other SEO plugin is active.
	 *
	 * @return void
	 */
	public function render_standalone_head_tags() {
		if ( 'none' !== $this->detect_active_plugin() || ! is_singular() ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( ! $post_id ) {
			return;
		}

		$seo_title = get_post_meta( $post_id, CITEGEO_SEO_TITLE_META_KEY, true );
		$seo_desc  = get_post_meta( $post_id, CITEGEO_SEO_DESC_META_KEY, true );

		$seo_title = is_string( $seo_title ) ? trim( $seo_title ) : '';
		$seo_desc  = is_string( $seo_desc ) ? trim( $seo_desc ) : '';

		if ( '' === $seo_title && '' === $seo_desc ) {
			return;
		}

		$og_title = '' !== $seo_title ? $seo_title : get_the_title( $post_id );
		$og_url   = get_permalink( $post_id );

		echo "\n<!-- CiteGEO Standalone SEO Bridge -->\n";
		if ( '' !== $seo_desc ) {
			echo '<meta name="description" content="' . esc_attr( $seo_desc ) . "\" />\n";
		}
		if ( '' !== $og_title ) {
			echo '<meta property="og:title" content="' . esc_attr( $og_title ) . "\" />\n";
		}
		if ( '' !== $seo_desc ) {
			echo '<meta property="og:description" content="' . esc_attr( $seo_desc ) . "\" />\n";
		}
		echo '<meta property="og:type" content="' . ( is_page() ? 'website' : 'article' ) . "\" />\n";
		if ( $og_url ) {
			echo '<meta property="og:url" content="' . esc_url( $og_url ) . "\" />\n";
		}
		echo "<!-- /CiteGEO Standalone SEO Bridge -->\n";
	}
}
