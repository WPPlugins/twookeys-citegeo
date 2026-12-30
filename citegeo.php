<?php
/**
 * Plugin Name:       CiteGEO — AI Search Optimization, GEO & Topical Authority
 * Plugin URI:        https://aetherpress.dev/citegeo
 * Description:       Audit content gaps, generate citation-ready summaries, fix missing image alt tags, and inject valid structured data — using your own AI API key (Gemini, OpenAI, Anthropic, or OpenRouter) with zero monthly credit fees.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            AetherPress
 * Author URI:        https://aetherpress.dev
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       twookeys-citegeo
 *
 * @package CiteGEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CITEGEO_VERSION', '1.1.0' );
define( 'CITEGEO_PLUGIN_FILE', __FILE__ );
define( 'CITEGEO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CITEGEO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CITEGEO_OPTION_KEY', 'citegeo_settings' );
define( 'CITEGEO_API_KEY_OPTION', 'citegeo_encrypted_api_key' );
define( 'CITEGEO_API_KEYS_OPTION', 'citegeo_encrypted_api_keys' );
define( 'CITEGEO_REPORT_META_KEY', '_citegeo_last_report' );
define( 'CITEGEO_SEO_TITLE_META_KEY', '_citegeo_seo_title' );
define( 'CITEGEO_SEO_DESC_META_KEY', '_citegeo_meta_description' );
define( 'CITEGEO_FAQ_META_KEY', '_citegeo_faq_items' );

// Freemius product keys. Fill these from Freemius Dashboard > Settings > Keys before building the release.
define( 'CITEGEO_FS_ID', '48050' );
define( 'CITEGEO_FS_PUBLIC_KEY', 'pk_f0698503d3893c05ed13b2362765d' );

if ( ! function_exists( 'citegeo_fs' ) ) {
	/**
	 * Initialize Freemius SDK or provide a safe Free-tier fallback when SDK vendor files are not bundled.
	 *
	 * @return object
	 */
	function citegeo_fs() {
		global $citegeo_fs;

		if ( isset( $citegeo_fs ) ) {
			return $citegeo_fs;
		}

		$sdk_path = CITEGEO_PLUGIN_DIR . 'vendor/freemius/start.php';

		$fs_keys_set = ( '0000' !== CITEGEO_FS_ID && 0 === strpos( CITEGEO_FS_PUBLIC_KEY, 'pk_' ) && false === strpos( CITEGEO_FS_PUBLIC_KEY, 'REPLACE' ) );

		if ( $fs_keys_set && file_exists( $sdk_path ) ) {
			require_once $sdk_path;

			$citegeo_fs = fs_dynamic_init(
				array(
					// TODO: replace both values with the ones from Freemius Dashboard > Settings > Keys.
					'id'                  => CITEGEO_FS_ID,
					'slug'                => 'twookeys-citegeo',
					'premium_slug'        => 'twookeys-citegeo-premium',
					'type'                => 'plugin',
					'public_key'          => CITEGEO_FS_PUBLIC_KEY,
					'is_premium'          => false,
					'premium_suffix'      => 'Pro',
					'has_premium_version' => true,
					'has_addons'          => false,
					'has_paid_plans'      => true,
					'is_org_compliant'    => true,
					'menu'                => array(
						'slug'    => 'citegeo-dashboard',
						'support' => false,
					),
				)
			);
		} else {
			$citegeo_fs = new class() {
				/**
				 * Fallback premium check alias.
				 *
				 * @return bool
				 */
				public function can_use_premium_code() {
					return false;
				}

				/**
				 * Fallback upgrade URL.
				 *
				 * @return string
				 */
				public function get_upgrade_url() {
					return 'https://aetherpress.dev/citegeo-pro';
				}

				/**
				 * Fallback filter registration stub.
				 *
				 * @param string   $tag      Filter name.
				 * @param callable $callback Callback.
				 * @return void
				 */
				public function add_filter( $tag, $callback ) {
					unset( $tag, $callback );
				}

				/**
				 * Fallback action registration stub.
				 *
				 * @param string   $tag      Action name.
				 * @param callable $callback Callback.
				 * @return void
				 */
				public function add_action( $tag, $callback ) {
					unset( $tag, $callback );
				}
			};
		}

		return $citegeo_fs;
	}

	citegeo_fs();
	do_action( 'citegeo_fs_loaded' );
}

/**
 * Remove all plugin data on uninstall (runs through the Freemius after_uninstall hook).
 *
 * @return void
 */
function citegeo_uninstall_cleanup() {
	global $wpdb;

	$options = array(
		'citegeo_settings',
		'citegeo_encrypted_api_key',
		'citegeo_encrypted_api_keys',
		'citegeo_active_bulk_queue',
	);
	foreach ( $options as $option ) {
		delete_option( $option );
		delete_site_option( $option );
	}

	foreach ( array( 'gemini', 'openai', 'anthropic', 'openrouter' ) as $provider ) {
		delete_transient( 'citegeo_models_' . $provider );
		delete_site_transient( 'citegeo_models_' . $provider );
	}

	foreach ( array( '_citegeo_last_report', '_citegeo_seo_title', '_citegeo_meta_description', '_citegeo_faq_items', '_citegeo_focus_keyword' ) as $meta_key ) {
		delete_post_meta_by_key( $meta_key );
	}

	// Per-user bulk queue options (citegeo_active_bulk_queue_{user_id}).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->esc_like( 'citegeo_active_bulk_queue_' ) . '%'
		)
	);
}
citegeo_fs()->add_action( 'after_uninstall', 'citegeo_uninstall_cleanup' );

/**
 * Check whether CiteGEO Pro features are unlocked for the current license.
 *
 * @return bool
 */
function citegeo_is_pro() {
	if ( ! function_exists( 'citegeo_fs' ) ) {
		return false;
	}

	$fs = citegeo_fs();
	if ( is_object( $fs ) && method_exists( $fs, 'can_use_premium_code' ) ) {
		return (bool) $fs->can_use_premium_code();
	}

	return false;
}

/**
 * Return the Freemius upgrade URL.
 *
 * @return string
 */
function citegeo_get_upgrade_url() {
	if ( function_exists( 'citegeo_fs' ) ) {
		$fs = citegeo_fs();
		if ( is_object( $fs ) && method_exists( $fs, 'get_upgrade_url' ) ) {
			return (string) $fs->get_upgrade_url();
		}
	}

	return 'https://aetherpress.dev/citegeo-pro';
}

/**
 * Return default plugin settings.
 *
 * @return array
 */
function citegeo_get_default_settings() {
	return array(
		'ai_provider'             => 'gemini',
		'model'                   => 'gemini-3.5-flash-lite',
		'openrouter_custom_model' => '',
		'editorial_tone'          => '',
		'enable_faq_ld'           => 0,
	);
}

/**
 * Plugin activation hook: seed default options without overwriting existing user data.
 *
 * @return void
 */
function citegeo_activate() {
	if ( false === get_option( CITEGEO_OPTION_KEY, false ) ) {
		add_option( CITEGEO_OPTION_KEY, citegeo_get_default_settings() );
	}
}
register_activation_hook( __FILE__, 'citegeo_activate' );

/**
 * Plugin deactivation hook.
 *
 * @return void
 */
function citegeo_deactivate() {
	// Keep user settings and encrypted API keys intact on temporary deactivation.
}
register_deactivation_hook( __FILE__, 'citegeo_deactivate' );

require_once CITEGEO_PLUGIN_DIR . 'includes/class-security.php';
require_once CITEGEO_PLUGIN_DIR . 'includes/class-seo-bridge.php';
require_once CITEGEO_PLUGIN_DIR . 'includes/class-analyzer.php';
require_once CITEGEO_PLUGIN_DIR . 'includes/class-admin-ui.php';

/**
 * Bootstrap CiteGEO services.
 *
 * @return void
 */
function citegeo_bootstrap() {
	$seo_bridge = new \CiteGEO\SEO_Bridge();
	$analyzer   = new \CiteGEO\Analyzer( $seo_bridge );
	new \CiteGEO\Admin_UI( $analyzer, $seo_bridge );
}
add_action( 'plugins_loaded', 'citegeo_bootstrap' );

/**
 * Add Settings and Upgrade links on the Plugins list table.
 *
 * @param array $links Existing action links.
 * @return array
 */
function citegeo_plugin_action_links( $links ) {
	$settings_url  = admin_url( 'admin.php?page=citegeo-settings' );
	$dashboard_url = admin_url( 'admin.php?page=citegeo-dashboard' );

	$custom_links = array(
		'<a href="' . esc_url( $dashboard_url ) . '">' . esc_html__( 'Dashboard', 'twookeys-citegeo' ) . '</a>',
		'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'twookeys-citegeo' ) . '</a>',
	);

	if ( ! citegeo_is_pro() ) {
		$custom_links[] = '<a href="' . esc_url( citegeo_get_upgrade_url() ) . '" style="color:#b45309;font-weight:600;">' . esc_html__( 'Upgrade to Pro', 'twookeys-citegeo' ) . '</a>';
	}

	return array_merge( $custom_links, $links );
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'citegeo_plugin_action_links' );
