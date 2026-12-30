<?php
/**
 * Admin UI: Settings Page, Post/Page Editor Cockpit Meta Box, and All-Posts Authority Dashboard.
 *
 * @package CiteGEO
 */

namespace CiteGEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin_UI {

	/**
	 * Analyzer engine instance.
	 *
	 * @var Analyzer
	 */
	private $analyzer;

	/**
	 * Universal SEO Bridge instance.
	 *
	 * @var SEO_Bridge
	 */
	private $seo_bridge;

	/**
	 * Constructor.
	 *
	 * @param Analyzer   $analyzer   Analyzer engine.
	 * @param SEO_Bridge $seo_bridge SEO bridge.
	 */
	public function __construct( Analyzer $analyzer, SEO_Bridge $seo_bridge ) {
		$this->analyzer   = $analyzer;
		$this->seo_bridge = $seo_bridge;

		add_action( 'admin_menu', array( $this, 'register_admin_menus' ) );
		add_action( 'admin_init', array( $this, 'register_settings_fields' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_editor_metabox' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Register CiteGEO top-level menu, Authority Dashboard, and Settings submenu.
	 *
	 * @return void
	 */
	public function register_admin_menus() {
		add_menu_page(
			__( 'CiteGEO — AI Search Optimization & GEO', 'twookeys-citegeo' ),
			__( 'CiteGEO', 'twookeys-citegeo' ),
			'edit_posts',
			'citegeo-dashboard',
			array( $this, 'render_dashboard_page' ),
			'dashicons-analytics',
			26
		);

		add_submenu_page(
			'citegeo-dashboard',
			__( 'All Posts Authority Cockpit', 'twookeys-citegeo' ),
			__( 'Authority Cockpit', 'twookeys-citegeo' ),
			'edit_posts',
			'citegeo-dashboard',
			array( $this, 'render_dashboard_page' )
		);

		add_submenu_page(
			'citegeo-dashboard',
			__( 'CiteGEO Settings', 'twookeys-citegeo' ),
			__( 'Settings', 'twookeys-citegeo' ),
			'manage_options',
			'citegeo-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register WordPress Settings API sections and fields.
	 *
	 * @return void
	 */
	public function register_settings_fields() {
		register_setting(
			'citegeo_settings_group',
			CITEGEO_OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => citegeo_get_default_settings(),
			)
		);

		add_settings_section(
			'citegeo_api_section',
			__( 'AI Provider & Model Configuration', 'twookeys-citegeo' ),
			array( $this, 'render_api_section_description' ),
			'citegeo-settings'
		);

		add_settings_field(
			'citegeo_ai_provider',
			__( 'AI Provider', 'twookeys-citegeo' ),
			array( $this, 'render_ai_provider_field' ),
			'citegeo-settings',
			'citegeo_api_section'
		);

		add_settings_field(
			'citegeo_api_key',
			__( 'API Key', 'twookeys-citegeo' ),
			array( $this, 'render_api_key_field' ),
			'citegeo-settings',
			'citegeo_api_section'
		);

		add_settings_field(
			'citegeo_model',
			__( 'AI Model', 'twookeys-citegeo' ),
			array( $this, 'render_model_field' ),
			'citegeo-settings',
			'citegeo_api_section'
		);

		add_settings_section(
			'citegeo_context_section',
			__( 'Site Context & Structured Data', 'twookeys-citegeo' ),
			array( $this, 'render_context_section_description' ),
			'citegeo-settings'
		);

		add_settings_field(
			'citegeo_editorial_tone',
			__( 'Site Niche & Brand Voice (Optional)', 'twookeys-citegeo' ),
			array( $this, 'render_editorial_tone_field' ),
			'citegeo-settings',
			'citegeo_context_section'
		);

		add_settings_field(
			'citegeo_enable_faq_ld',
			__( 'Auto-Inject FAQPage JSON-LD', 'twookeys-citegeo' ),
			array( $this, 'render_faq_ld_field' ),
			'citegeo-settings',
			'citegeo_context_section'
		);
	}

	/**
	 * Sanitize settings form submission and securely encrypt any newly entered API key.
	 *
	 * @param mixed $input Raw submitted option array.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$defaults  = citegeo_get_default_settings();
		$providers = Analyzer::get_providers();

		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		$ai_provider = isset( $input['ai_provider'] )
			? Security::normalize_provider_slug( wp_unslash( $input['ai_provider'] ) )
			: $defaults['ai_provider'];

		// Handle encrypted API key separately per provider via dedicated non-autoload option.
		if ( isset( $_POST['citegeo_api_key_input'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Settings API options.php.
			$raw_key = trim( sanitize_text_field( wp_unslash( $_POST['citegeo_api_key_input'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( '' === $raw_key ) {
				Security::save_api_key( '', $ai_provider );
			} elseif ( ! Security::is_masked_key( $raw_key ) ) {
				Security::save_api_key( $raw_key, $ai_provider );
			}
		}

		$model = isset( $input['model'] ) ? trim( sanitize_text_field( wp_unslash( $input['model'] ) ) ) : $providers[ $ai_provider ]['default_model'];
		if ( ! Analyzer::is_valid_model_slug( $model ) ) {
			$model = $providers[ $ai_provider ]['default_model'];
		}

		$openrouter_custom_model = isset( $input['openrouter_custom_model'] )
			? trim( sanitize_text_field( wp_unslash( $input['openrouter_custom_model'] ) ) )
			: '';

		$editorial_tone = isset( $input['editorial_tone'] )
			? trim( sanitize_textarea_field( wp_unslash( $input['editorial_tone'] ) ) )
			: '';

		$enable_faq_ld = ! empty( $input['enable_faq_ld'] ) ? 1 : 0;

		return array(
			'ai_provider'             => $ai_provider,
			'model'                   => $model,
			'openrouter_custom_model' => $openrouter_custom_model,
			'editorial_tone'          => $editorial_tone,
			'enable_faq_ld'           => $enable_faq_ld,
		);
	}

	/**
	 * Render API section intro.
	 *
	 * @return void
	 */
	public function render_api_section_description() {
		echo '<p>' . esc_html__( 'Bring Your Own Key (BYOK): choose your preferred AI provider and store each API key encrypted at rest with AES-256-CBC using your site AUTH_SALT.', 'twookeys-citegeo' ) . '</p>';
	}

	/**
	 * Render Context section intro.
	 *
	 * @return void
	 */
	public function render_context_section_description() {
		$locale = function_exists( 'get_locale' ) ? get_locale() : 'en_US';
		echo '<p>' . sprintf(
			/* translators: %s: current WordPress site locale */
			esc_html__( 'CiteGEO automatically reads your WordPress Site Title, Tagline, active Post Category, and locale (%s). Optionally customize your niche or editorial voice below.', 'twookeys-citegeo' ),
			esc_html( $locale )
		) . '</p>';
	}

	/**
	 * Render AI Provider selector dropdown.
	 *
	 * @return void
	 */
	public function render_ai_provider_field() {
		$settings  = Analyzer::get_settings();
		$providers = Analyzer::get_providers();
		?>
		<select id="citegeo_ai_provider" name="<?php echo esc_attr( CITEGEO_OPTION_KEY ); ?>[ai_provider]" class="regular-text">
			<?php foreach ( $providers as $slug => $cfg ) : ?>
				<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $settings['ai_provider'], $slug ); ?>>
					<?php echo esc_html( $cfg['label'] ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<p class="description">
			<?php echo esc_html__( 'Each provider key is encrypted and stored separately so you can switch providers anytime without losing saved keys.', 'twookeys-citegeo' ); ?>
		</p>
		<?php
	}

	/**
	 * Render masked API key field with Show/Hide toggle and Test Connection button.
	 *
	 * @return void
	 */
	public function render_api_key_field() {
		$settings     = Analyzer::get_settings();
		$providers    = Analyzer::get_providers();
		$provider     = $settings['ai_provider'];
		$provider_cfg = $providers[ $provider ];
		$decrypted    = Security::get_decrypted_api_key( $provider );
		$masked_val   = Security::mask_api_key( $decrypted );
		?>
		<div class="citegeo-key-row">
			<input
				type="password"
				id="citegeo_api_key_input"
				name="citegeo_api_key_input"
				value="<?php echo esc_attr( $masked_val ); ?>"
				class="regular-text"
				autocomplete="off"
				placeholder="<?php echo esc_attr( $provider_cfg['placeholder'] ); ?>"
			/>
			<button type="button" class="button" id="citegeo-toggle-key-btn">
				<?php echo esc_html__( 'Show', 'twookeys-citegeo' ); ?>
			</button>
			<button type="button" class="button button-secondary" id="citegeo-test-connection-btn">
				<?php echo esc_html__( 'Verify & Fetch Models', 'twookeys-citegeo' ); ?>
			</button>
			<span id="citegeo-test-spinner" class="spinner"></span>
		</div>
		<p class="description" id="citegeo-api-key-description">
			<?php
			if ( '' !== $masked_val ) {
				echo esc_html(
					sprintf(
						/* translators: %s: active AI provider short name */
						__( 'An encrypted %s API key is currently stored. Leave the masked value unchanged to keep it, or paste a new key to replace it.', 'twookeys-citegeo' ),
						$provider_cfg['short_name']
					)
				);
			} else {
				echo esc_html( $provider_cfg['key_help'] );
			}
			?>
		</p>
		<div id="citegeo-test-result" aria-live="polite"></div>
		<?php
	}

	/**
	 * Render AI model select dropdown (populated from cached live API models) and optional OpenRouter custom input.
	 *
	 * @return void
	 */
	public function render_model_field() {
		$settings     = Analyzer::get_settings();
		$providers    = Analyzer::get_providers();
		$provider     = $settings['ai_provider'];
		$provider_cfg = $providers[ $provider ];
		$models       = Analyzer::get_cached_models_for_provider( $provider );
		if ( ! empty( $settings['model'] ) && ! array_key_exists( $settings['model'], $models ) && Analyzer::is_valid_model_slug( $settings['model'] ) ) {
			$models = array( $settings['model'] => $settings['model'] ) + $models;
		}
		$show_custom = ( 'openrouter' === $provider && 'custom' === $settings['model'] );
		?>
		<select id="citegeo_model" name="<?php echo esc_attr( CITEGEO_OPTION_KEY ); ?>[model]" class="regular-text citegeo-model-select">
			<?php foreach ( $models as $model_id => $model_label ) : ?>
				<option value="<?php echo esc_attr( $model_id ); ?>" <?php selected( $settings['model'], $model_id ); ?>>
					<?php echo esc_html( $model_label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<div id="citegeo-openrouter-custom-wrap" style="margin-top:8px;<?php echo $show_custom ? '' : 'display:none;'; ?>">
			<input
				type="text"
				id="citegeo_openrouter_custom_model"
				name="<?php echo esc_attr( CITEGEO_OPTION_KEY ); ?>[openrouter_custom_model]"
				value="<?php echo esc_attr( $settings['openrouter_custom_model'] ); ?>"
				class="regular-text"
				placeholder="e.g. meta-llama/llama-3.3-70b-instruct"
			/>
			<p class="description">
				<?php echo esc_html__( 'Enter any valid OpenRouter model ID (provider/model-name).', 'twookeys-citegeo' ); ?>
			</p>
		</div>
		<p class="description" id="citegeo-model-description">
			<?php echo esc_html( $provider_cfg['model_help'] ); ?>
		</p>
		<?php
	}

	/**
	 * Render optional Site Niche & Brand Voice textarea.
	 *
	 * @return void
	 */
	public function render_editorial_tone_field() {
		$settings = Analyzer::get_settings();
		?>
		<textarea
			id="citegeo_editorial_tone"
			name="<?php echo esc_attr( CITEGEO_OPTION_KEY ); ?>[editorial_tone]"
			rows="4"
			class="large-text"
			style="max-width:620px;"
			placeholder="<?php echo esc_attr__( 'Optional: e.g., B2B SaaS security blog for DevOps teams — concise, technical, evidence-driven tone.', 'twookeys-citegeo' ); ?>"
		><?php echo esc_textarea( $settings['editorial_tone'] ); ?></textarea>
		<p class="description">
			<?php echo esc_html__( 'Leave empty to rely purely on your WordPress Site Title, Tagline, and each post\'s Category. Fill this in to layer custom niche, audience, and tone guidance on top.', 'twookeys-citegeo' ); ?>
		</p>
		<?php
	}

	/**
	 * Render Pro FAQPage JSON-LD toggle field.
	 *
	 * @return void
	 */
	public function render_faq_ld_field() {
		$settings = Analyzer::get_settings();
		$is_pro   = citegeo_is_pro();
		?>
		<label for="citegeo_enable_faq_ld">
			<input
				type="checkbox"
				id="citegeo_enable_faq_ld"
				name="<?php echo esc_attr( CITEGEO_OPTION_KEY ); ?>[enable_faq_ld]"
				value="1"
				<?php checked( $settings['enable_faq_ld'], 1 ); ?>
				<?php disabled( ! $is_pro ); ?>
			/>
			<?php echo esc_html__( 'Output FAQPage JSON-LD only for FAQ questions that are visibly present in the post content (review the AI answers first)', 'twookeys-citegeo' ); ?>
		</label>
		<?php if ( ! $is_pro ) : ?>
			<span class="citegeo-pro-badge"><?php echo esc_html__( 'PRO', 'twookeys-citegeo' ); ?></span>
			<p class="description">
				<a href="<?php echo esc_url( citegeo_get_upgrade_url() ); ?>">
					<?php echo esc_html__( 'Upgrade to CiteGEO Pro to unlock automatic FAQPage JSON-LD schema injection.', 'twookeys-citegeo' ); ?>
				</a>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render the Settings admin page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$is_pro     = citegeo_is_pro();
		$seo_label  = $this->seo_bridge->get_active_plugin_label();
		$seo_plugin = $this->seo_bridge->detect_active_plugin();
		?>
		<div class="wrap citegeo-admin-wrap">
			<div class="citegeo-page-header">
				<div>
					<h1><?php echo esc_html__( 'CiteGEO Settings', 'twookeys-citegeo' ); ?></h1>
					<p class="citegeo-subtitle"><?php echo esc_html__( 'AI Search Optimization, GEO & Topical Authority by AetherPress', 'twookeys-citegeo' ); ?></p>
				</div>
				<div class="citegeo-header-badges">
					<span class="citegeo-pill <?php echo $is_pro ? 'citegeo-pill-pro' : 'citegeo-pill-free'; ?>">
						<?php echo $is_pro ? esc_html__( 'Pro License Active', 'twookeys-citegeo' ) : esc_html__( 'Free (Lite) Edition', 'twookeys-citegeo' ); ?>
					</span>
					<span class="citegeo-pill citegeo-pill-seo">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: detected SEO plugin or standalone mode */
								__( 'SEO Bridge: %s', 'twookeys-citegeo' ),
								$seo_label
							)
						);
						?>
					</span>
				</div>
			</div>

			<?php if ( 'none' === $seo_plugin ) : ?>
				<div class="notice notice-info inline citegeo-inline-banner">
					<p>
						<?php echo esc_html__( 'No third-party SEO plugin detected. CiteGEO Standalone SEO Bridge is active and will output <title>, meta description, and OpenGraph tags for synced posts.', 'twookeys-citegeo' ); ?>
					</p>
				</div>
			<?php endif; ?>

			<div class="citegeo-settings-card">
				<form method="post" action="options.php">
					<?php
					settings_fields( 'citegeo_settings_group' );
					do_settings_sections( 'citegeo-settings' );
					submit_button( __( 'Save Settings', 'twookeys-citegeo' ) );
					?>
				</form>
			</div>

			<?php if ( ! $is_pro ) : ?>
				<div class="citegeo-upgrade-banner">
					<div class="citegeo-upgrade-copy">
						<h3><?php echo esc_html__( 'Unlock CiteGEO Pro Automation', 'twookeys-citegeo' ); ?></h3>
						<p><?php echo esc_html__( 'Audit content gaps, generate citation-ready summaries, fix missing image alt tags, and inject valid structured data — using your own AI API key with zero monthly credit fees. Upgrade to Pro for a resumable Bulk Archive Queue, 1-Click Gutenberg GEO Block Injection, 1-Click SEO Bridge Sync, and Auto-Injected FAQPage JSON-LD Schema.', 'twookeys-citegeo' ); ?></p>
					</div>
					<a href="<?php echo esc_url( citegeo_get_upgrade_url() ); ?>" class="button button-primary button-hero">
						<?php echo esc_html__( 'Upgrade to Pro', 'twookeys-citegeo' ); ?>
					</a>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Register the Editor Cockpit Meta Box on Posts and Pages.
	 *
	 * @return void
	 */
	public function register_editor_metabox() {
		$post_types = apply_filters( 'citegeo_supported_post_types', array( 'post', 'page' ) );

		foreach ( $post_types as $post_type ) {
			add_meta_box(
				'citegeo-editor-cockpit',
				__( 'CiteGEO — AI Search & Authority Cockpit', 'twookeys-citegeo' ),
				array( $this, 'render_editor_metabox' ),
				$post_type,
				'side',
				'high'
			);
		}
	}

	/**
	 * Render Editor Cockpit Meta Box inside the Post/Page sidebar.
	 *
	 * @param \WP_Post $post Current post object.
	 * @return void
	 */
	public function render_editor_metabox( $post ) {
		$settings      = Analyzer::get_settings();
		$provider      = $settings['ai_provider'];
		$provider_name = Analyzer::get_provider_short_name( $provider );
		$has_api_key   = '' !== Security::get_decrypted_api_key( $provider );
		$is_pro        = citegeo_is_pro();
		$settings_url  = admin_url( 'admin.php?page=citegeo-settings' );
		$saved_report  = get_post_meta( $post->ID, CITEGEO_REPORT_META_KEY, true );
		$has_report    = is_array( $saved_report ) && isset( $saved_report['overall_score'] );
		$show_cat_tip  = false;
		if ( 'post' === $post->post_type ) {
			$cat_ctx      = $this->analyzer->resolve_post_categories_context( $post->ID );
			$show_cat_tip = ! empty( $cat_ctx['is_uncategorized'] );
		}
		?>
		<div id="citegeo-cockpit-root" class="citegeo-cockpit-root">
			<div class="citegeo-cockpit-head">
				<span class="citegeo-seo-bridge-chip">
					<?php echo esc_html( $this->seo_bridge->get_active_plugin_label() ); ?>
				</span>
				<?php if ( ! $is_pro ) : ?>
					<a href="<?php echo esc_url( citegeo_get_upgrade_url() ); ?>" class="citegeo-pro-badge citegeo-pro-link">
						<?php echo esc_html__( 'Upgrade to Pro', 'twookeys-citegeo' ); ?>
					</a>
				<?php else : ?>
					<span class="citegeo-pill citegeo-pill-pro"><?php echo esc_html__( 'PRO', 'twookeys-citegeo' ); ?></span>
				<?php endif; ?>
			</div>

			<?php if ( 'post' === $post->post_type ) : ?>
				<div id="citegeo-category-tip" class="citegeo-alert citegeo-alert-tip"<?php echo $show_cat_tip ? '' : ' hidden'; ?>>
					<p><?php echo esc_html__( 'Tip: Assign a specific category for stronger Topical Authority & internal linking', 'twookeys-citegeo' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( ! $has_api_key ) : ?>
				<div class="citegeo-alert citegeo-alert-warning">
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: active AI provider short name */
								__( '%s API key is not configured yet.', 'twookeys-citegeo' ),
								$provider_name
							)
						);
						?>
						<a href="<?php echo esc_url( $settings_url ); ?>"><?php echo esc_html__( 'Configure in Settings', 'twookeys-citegeo' ); ?></a>
					</p>
				</div>
			<?php endif; ?>

			<div class="citegeo-cockpit-actions">
				<button
					type="button"
					id="citegeo-analyze-btn"
					class="button button-primary citegeo-btn-full"
					<?php disabled( ! $has_api_key ); ?>
				>
					<span class="citegeo-btn-label"><?php echo esc_html__( 'Analyze Post', 'twookeys-citegeo' ); ?></span>
				</button>

				<button
					type="button"
					id="citegeo-open-modal-btn"
					class="button button-secondary citegeo-btn-full"
					<?php disabled( ! $has_report ); ?>
				>
					<?php echo esc_html__( 'Open Fullscreen Report', 'twookeys-citegeo' ); ?>
				</button>
			</div>

			<div id="citegeo-loading" class="citegeo-loading" hidden>
				<span class="spinner is-active"></span>
				<span><?php echo esc_html__( 'Running GEO, Topical Authority & Image Alt audit...', 'twookeys-citegeo' ); ?></span>
			</div>

			<div id="citegeo-error" class="citegeo-alert citegeo-alert-error" hidden></div>
			<div id="citegeo-feedback" class="citegeo-alert citegeo-alert-success" hidden></div>

			<div id="citegeo-report-container" class="citegeo-report-container">
				<?php if ( ! $has_report ) : ?>
					<div class="citegeo-empty-state">
						<p><?php echo esc_html__( 'Click "Analyze Post" to inspect your GEO readiness, Topical Authority gaps, image alt hygiene, and SEO metadata.', 'twookeys-citegeo' ); ?></p>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the All-Posts Authority Cockpit Dashboard page.
	 *
	 * @return void
	 */
	public function render_dashboard_page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$settings      = Analyzer::get_settings();
		$provider      = $settings['ai_provider'];
		$provider_name = Analyzer::get_provider_short_name( $provider );
		$is_pro        = citegeo_is_pro();
		$has_api_key   = '' !== Security::get_decrypted_api_key( $provider );
		$settings_url  = admin_url( 'admin.php?page=citegeo-settings' );
		$status_filter = isset( $_GET['status_filter'] ) ? sanitize_key( wp_unslash( $_GET['status_filter'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$category_id   = isset( $_GET['cat'] ) ? absint( $_GET['cat'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged         = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per_page      = 25;

		if ( ! in_array( $status_filter, array( 'all', 'unanalyzed', 'low', 'high' ), true ) ) {
			$status_filter = 'all';
		}

		$query_args = array(
			'post_type'           => 'post',
			'post_status'         => array( 'publish', 'draft', 'pending', 'future' ),
			'posts_per_page'      => -1,
			'orderby'             => 'date',
			'order'               => 'DESC',
			'ignore_sticky_posts' => true,
		);

		if ( $category_id > 0 ) {
			$query_args['cat'] = $category_id;
		}

		$all_posts = get_posts( $query_args );

		$rows           = array();
		$total_count    = count( $all_posts );
		$analyzed_count = 0;
		$score_sum      = 0;

		foreach ( $all_posts as $post_obj ) {
			$report  = get_post_meta( $post_obj->ID, CITEGEO_REPORT_META_KEY, true );
			$has_rep = is_array( $report ) && isset( $report['overall_score'] );
			$score   = $has_rep ? (int) $report['overall_score'] : null;

			if ( $has_rep ) {
				++$analyzed_count;
				$score_sum += $score;
			}

			if ( 'unanalyzed' === $status_filter && $has_rep ) {
				continue;
			}
			if ( 'low' === $status_filter && ( ! $has_rep || $score >= 60 ) ) {
				continue;
			}
			if ( 'high' === $status_filter && ( ! $has_rep || $score < 80 ) ) {
				continue;
			}

			$rows[] = array(
				'post'   => $post_obj,
				'report' => $has_rep ? $report : null,
				'score'  => $score,
			);
		}

		$filtered_total = count( $rows );
		$total_pages    = max( 1, (int) ceil( $filtered_total / $per_page ) );
		$paged          = min( $paged, $total_pages );
		$offset         = ( $paged - 1 ) * $per_page;
		$visible_rows   = array_slice( $rows, $offset, $per_page );
		$avg_score      = $analyzed_count > 0 ? round( $score_sum / $analyzed_count ) : 0;

		$categories = get_categories( array( 'hide_empty' => false ) );
		?>
		<div class="wrap citegeo-admin-wrap" id="citegeo-dashboard-root">
			<div class="citegeo-page-header">
				<div>
					<h1 class="wp-heading-inline"><?php echo esc_html__( 'CiteGEO Authority Cockpit', 'twookeys-citegeo' ); ?></h1>
					<a href="<?php echo esc_url( $settings_url ); ?>" class="page-title-action">
						<?php echo esc_html__( 'Settings & API', 'twookeys-citegeo' ); ?>
					</a>
				</div>
				<div class="citegeo-header-badges">
					<span class="citegeo-pill <?php echo $is_pro ? 'citegeo-pill-pro' : 'citegeo-pill-free'; ?>">
						<?php echo $is_pro ? esc_html__( 'Pro Active', 'twookeys-citegeo' ) : esc_html__( 'Free Edition', 'twookeys-citegeo' ); ?>
					</span>
					<?php if ( ! $is_pro ) : ?>
						<a href="<?php echo esc_url( citegeo_get_upgrade_url() ); ?>" class="button button-primary">
							<?php echo esc_html__( 'Upgrade to Pro', 'twookeys-citegeo' ); ?>
						</a>
					<?php endif; ?>
				</div>
			</div>
			<hr class="wp-header-end" />

			<?php if ( ! $has_api_key ) : ?>
				<div class="notice notice-warning">
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: active AI provider short name */
								__( '%s API key is not configured yet. ', 'twookeys-citegeo' ),
								$provider_name
							)
						);
						?>
						<a href="<?php echo esc_url( $settings_url ); ?>"><?php echo esc_html__( 'Go to CiteGEO > Settings', 'twookeys-citegeo' ); ?></a>
						<?php echo esc_html__( ' to add and test your key.', 'twookeys-citegeo' ); ?>
					</p>
				</div>
			<?php endif; ?>

			<!-- Summary Cards -->
			<div class="citegeo-dash-stats">
				<div class="citegeo-dash-stat">
					<span class="citegeo-dash-stat-label"><?php echo esc_html__( 'Total Posts', 'twookeys-citegeo' ); ?></span>
					<strong class="citegeo-dash-stat-val"><?php echo esc_html( (string) $total_count ); ?></strong>
				</div>
				<div class="citegeo-dash-stat">
					<span class="citegeo-dash-stat-label"><?php echo esc_html__( 'Analyzed Posts', 'twookeys-citegeo' ); ?></span>
					<strong class="citegeo-dash-stat-val"><?php echo esc_html( (string) $analyzed_count ); ?></strong>
				</div>
				<div class="citegeo-dash-stat">
					<span class="citegeo-dash-stat-label"><?php echo esc_html__( 'Average GEO Score', 'twookeys-citegeo' ); ?></span>
					<strong class="citegeo-dash-stat-val"><?php echo $analyzed_count > 0 ? esc_html( $avg_score . '/100' ) : '—'; ?></strong>
				</div>
				<div class="citegeo-dash-stat">
					<span class="citegeo-dash-stat-label"><?php echo esc_html__( 'SEO Bridge Target', 'twookeys-citegeo' ); ?></span>
					<strong class="citegeo-dash-stat-val citegeo-dash-stat-sm"><?php echo esc_html( $this->seo_bridge->get_active_plugin_label() ); ?></strong>
				</div>
			</div>

			<?php if ( ! $is_pro ) : ?>
				<div class="citegeo-upgrade-banner">
					<div class="citegeo-upgrade-copy">
						<h3><?php echo esc_html__( 'Bulk Archive Queue is a Pro Feature', 'twookeys-citegeo' ); ?></h3>
						<p><?php echo esc_html__( 'Audit content gaps, generate citation-ready summaries, fix missing image alt tags, and inject valid structured data — using your own AI API key with zero monthly credit fees. Upgrade to Pro to run a resumable Bulk Queue with rate-limit backoff across your entire archive.', 'twookeys-citegeo' ); ?></p>
					</div>
					<a href="<?php echo esc_url( citegeo_get_upgrade_url() ); ?>" class="button button-primary">
						<?php echo esc_html__( 'Unlock Pro Bulk Queue', 'twookeys-citegeo' ); ?>
					</a>
				</div>
			<?php else : ?>
				<?php
				$active_queue    = get_option( 'citegeo_active_bulk_queue_' . get_current_user_id(), array() );
				$remaining_ids   = ( is_array( $active_queue ) && ! empty( $active_queue['remaining'] ) && is_array( $active_queue['remaining'] ) )
					? array_values( array_filter( array_map( 'absint', $active_queue['remaining'] ) ) )
					: array();
				$remaining_count = count( $remaining_ids );
				$queue_total     = ( is_array( $active_queue ) && isset( $active_queue['total'] ) )
					? max( $remaining_count, absint( $active_queue['total'] ) )
					: $remaining_count;
				$queue_done      = max( 0, $queue_total - $remaining_count );
				?>
				<div id="citegeo-resume-queue-banner" class="notice notice-info citegeo-resume-banner"<?php echo ( $remaining_count > 0 ) ? '' : ' hidden'; ?>>
					<div class="citegeo-resume-copy">
						<strong id="citegeo-resume-queue-text">
							<?php
							if ( $remaining_count > 0 ) {
								echo esc_html(
									sprintf(
										/* translators: %d: number of remaining posts in incomplete bulk queue */
										_n(
											'Incomplete bulk queue found (%d post remaining).',
											'Incomplete bulk queue found (%d posts remaining).',
											$remaining_count,
											'twookeys-citegeo'
										),
										$remaining_count
									)
								);
							}
							?>
						</strong>
						<span id="citegeo-resume-queue-meta" class="citegeo-resume-meta">
							<?php
							if ( $remaining_count > 0 ) {
								echo esc_html(
									sprintf(
										/* translators: 1: completed count, 2: total count */
										__( '(%1$d of %2$d completed)', 'twookeys-citegeo' ),
										$queue_done,
										$queue_total
									)
								);
							}
							?>
						</span>
					</div>
					<div class="citegeo-resume-actions">
						<button
							type="button"
							id="citegeo-resume-queue-btn"
							class="button button-primary"
							<?php disabled( ! $has_api_key ); ?>
						>
							<?php echo esc_html__( 'Resume Queue', 'twookeys-citegeo' ); ?>
						</button>
						<button type="button" id="citegeo-discard-queue-btn" class="button">
							<?php echo esc_html__( 'Discard', 'twookeys-citegeo' ); ?>
						</button>
					</div>
				</div>
			<?php endif; ?>

			<!-- Toolbar: Filters & Bulk Queue -->
			<div class="citegeo-dash-toolbar">
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="citegeo-dash-filters">
					<input type="hidden" name="page" value="citegeo-dashboard" />

					<label for="citegeo-filter-status" class="screen-reader-text"><?php echo esc_html__( 'Status Filter', 'twookeys-citegeo' ); ?></label>
					<select name="status_filter" id="citegeo-filter-status">
						<option value="all" <?php selected( $status_filter, 'all' ); ?>><?php echo esc_html__( 'Status: All Posts', 'twookeys-citegeo' ); ?></option>
						<option value="unanalyzed" <?php selected( $status_filter, 'unanalyzed' ); ?>><?php echo esc_html__( 'Not Analyzed', 'twookeys-citegeo' ); ?></option>
						<option value="low" <?php selected( $status_filter, 'low' ); ?>><?php echo esc_html__( 'Low Score (< 60)', 'twookeys-citegeo' ); ?></option>
						<option value="high" <?php selected( $status_filter, 'high' ); ?>><?php echo esc_html__( 'High Score (>= 80)', 'twookeys-citegeo' ); ?></option>
					</select>

					<label for="citegeo-filter-cat" class="screen-reader-text"><?php echo esc_html__( 'Category Filter', 'twookeys-citegeo' ); ?></label>
					<select name="cat" id="citegeo-filter-cat">
						<option value="0"><?php echo esc_html__( 'Category: All', 'twookeys-citegeo' ); ?></option>
						<?php foreach ( $categories as $cat ) : ?>
							<option value="<?php echo esc_attr( (string) $cat->term_id ); ?>" <?php selected( $category_id, (int) $cat->term_id ); ?>>
								<?php echo esc_html( $cat->name ); ?>
							</option>
						<?php endforeach; ?>
					</select>

					<button type="submit" class="button"><?php echo esc_html__( 'Filter', 'twookeys-citegeo' ); ?></button>
				</form>

				<div class="citegeo-dash-bulk">
					<?php if ( $is_pro ) : ?>
						<button
							type="button"
							id="citegeo-bulk-analyze-btn"
							class="button button-primary"
							<?php disabled( ! $has_api_key ); ?>
						>
							<?php echo esc_html__( 'Analyze Selected Sequentially', 'twookeys-citegeo' ); ?>
						</button>
						<button type="button" id="citegeo-bulk-stop-btn" class="button" hidden>
							<?php echo esc_html__( 'Stop Queue', 'twookeys-citegeo' ); ?>
						</button>
					<?php else : ?>
						<a href="<?php echo esc_url( citegeo_get_upgrade_url() ); ?>" class="button citegeo-locked-btn">
							<span class="dashicons dashicons-lock"></span>
							<?php echo esc_html__( 'Bulk Queue Analyze', 'twookeys-citegeo' ); ?>
							<span class="citegeo-pro-badge"><?php echo esc_html__( 'PRO', 'twookeys-citegeo' ); ?></span>
						</a>
					<?php endif; ?>
				</div>
			</div>

			<!-- Bulk Queue Progress Box -->
			<div id="citegeo-queue-box" class="citegeo-queue-box" hidden>
				<div class="citegeo-queue-head">
					<span id="citegeo-queue-status">0 / 0</span>
					<span id="citegeo-queue-current"></span>
				</div>
				<div class="citegeo-queue-track">
					<div id="citegeo-queue-fill" class="citegeo-queue-fill" style="width:0%;"></div>
				</div>
			</div>

			<div id="citegeo-dash-notice" class="citegeo-alert citegeo-alert-error" hidden></div>

			<div class="citegeo-table-wrap">
				<table class="wp-list-table widefat fixed striped table-view-list citegeo-cockpit-table">
					<thead>
						<tr>
							<td id="cb" class="manage-column column-cb check-column citegeo-col-cb">
								<input type="checkbox" id="citegeo-select-all" <?php disabled( ! $is_pro ); ?> />
							</td>
							<th scope="col" class="manage-column column-primary citegeo-col-title"><?php echo esc_html__( 'Post Title', 'twookeys-citegeo' ); ?></th>
							<th scope="col" class="manage-column citegeo-col-category"><?php echo esc_html__( 'Category', 'twookeys-citegeo' ); ?></th>
							<th scope="col" class="manage-column citegeo-col-author"><?php echo esc_html__( 'Author', 'twookeys-citegeo' ); ?></th>
							<th scope="col" class="manage-column citegeo-col-keyword"><?php echo esc_html__( 'Focus Keyword', 'twookeys-citegeo' ); ?></th>
							<th scope="col" class="manage-column citegeo-col-score"><?php echo esc_html__( 'GEO Score', 'twookeys-citegeo' ); ?></th>
							<th scope="col" class="manage-column citegeo-col-alt"><?php echo esc_html__( 'Image Alt', 'twookeys-citegeo' ); ?></th>
							<th scope="col" class="manage-column citegeo-col-date"><?php echo esc_html__( 'Last Analyzed', 'twookeys-citegeo' ); ?></th>
							<th scope="col" class="manage-column citegeo-col-actions"><?php echo esc_html__( 'Actions', 'twookeys-citegeo' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $visible_rows ) ) : ?>
							<tr class="citegeo-empty-row">
								<td colspan="9">
									<?php if ( 0 === $total_count && 0 === $category_id ) : ?>
										<?php echo esc_html__( 'No published or draft posts found yet. Open any post in the WordPress Editor to run your first CiteGEO analysis.', 'twookeys-citegeo' ); ?>
									<?php else : ?>
										<?php echo esc_html__( 'No posts matched the selected filters.', 'twookeys-citegeo' ); ?>
									<?php endif; ?>
								</td>
							</tr>
						<?php else : ?>
							<?php foreach ( $visible_rows as $row ) : ?>
								<?php
								$p_obj       = $row['post'];
								$p_id        = (int) $p_obj->ID;
								$rep         = $row['report'];
								$score       = $row['score'];
								$edit_link   = get_edit_post_link( $p_id );
								$cats        = get_the_category( $p_id );
								$cat_names   = ! empty( $cats ) ? implode( ', ', wp_list_pluck( $cats, 'name' ) ) : '—';
								$author_name = get_the_author_meta( 'display_name', $p_obj->post_author );
								$focus_kw    = $this->seo_bridge->get_focus_keyword( $p_id );
								$focus_kw    = '' !== $focus_kw ? $focus_kw : '—';
								$date_str    = ( is_array( $rep ) && ! empty( $rep['meta']['analyzed_at_formatted'] ) ) ? $rep['meta']['analyzed_at_formatted'] : '—';
								$post_title  = '' !== trim( $p_obj->post_title ) ? $p_obj->post_title : __( '(Untitled Post)', 'twookeys-citegeo' );

								$badge_class = 'citegeo-badge-none';
								$badge_text  = __( 'Not Analyzed', 'twookeys-citegeo' );
								if ( null !== $score ) {
									$badge_text = $score . ' / 100';
									if ( $score >= 80 ) {
										$badge_class = 'citegeo-badge-green';
									} elseif ( $score >= 50 ) {
										$badge_class = 'citegeo-badge-orange';
									} else {
										$badge_class = 'citegeo-badge-red';
									}
								}

								$alt_badge_text  = '—';
								$alt_badge_class = 'citegeo-badge-none';
								if ( is_array( $rep ) && isset( $rep['image_audit'] ) ) {
									$tot_img = (int) $rep['image_audit']['total_images'];
									$iss_img = (int) $rep['image_audit']['issue_count'];
									if ( 0 === $tot_img ) {
										$alt_badge_text = __( 'No Images', 'twookeys-citegeo' );
									} elseif ( $iss_img > 0 ) {
										$alt_badge_class = 'citegeo-badge-red';
										$alt_badge_text  = sprintf(
											/* translators: %d: number of image alt issues */
											__( '%d Issues', 'twookeys-citegeo' ),
											$iss_img
										);
									} else {
										$alt_badge_class = 'citegeo-badge-green';
										$alt_badge_text  = __( 'All Valid', 'twookeys-citegeo' );
									}
								}
								?>
								<tr id="citegeo-row-<?php echo esc_attr( (string) $p_id ); ?>" data-post-id="<?php echo esc_attr( (string) $p_id ); ?>" data-post-title="<?php echo esc_attr( $post_title ); ?>">
									<th scope="row" class="check-column citegeo-col-cb">
										<input type="checkbox" class="citegeo-row-check" value="<?php echo esc_attr( (string) $p_id ); ?>" <?php disabled( ! $is_pro ); ?> />
									</th>
									<td class="title column-title column-primary citegeo-col-title">
										<strong>
											<a href="<?php echo esc_url( $edit_link ? $edit_link : '#' ); ?>" class="row-title">
												<?php echo esc_html( $post_title ); ?>
											</a>
										</strong>
										<?php
										if ( 'publish' !== $p_obj->post_status ) :
											$status_obj   = get_post_status_object( $p_obj->post_status );
											$status_label = ( $status_obj && isset( $status_obj->label ) ) ? $status_obj->label : $p_obj->post_status;
											?>
											<span class="post-state"> — <?php echo esc_html( $status_label ); ?></span>
										<?php endif; ?>
									</td>
									<td class="citegeo-col-category"><?php echo esc_html( $cat_names ); ?></td>
									<td class="citegeo-col-author"><?php echo esc_html( $author_name ? $author_name : '—' ); ?></td>
									<td class="citegeo-col-keyword"><?php echo esc_html( $focus_kw ); ?></td>
									<td class="citegeo-col-score">
										<span class="citegeo-dash-badge <?php echo esc_attr( $badge_class ); ?>">
											<?php echo esc_html( $badge_text ); ?>
										</span>
									</td>
									<td class="citegeo-col-alt">
										<span class="citegeo-dash-badge <?php echo esc_attr( $alt_badge_class ); ?>">
											<?php echo esc_html( $alt_badge_text ); ?>
										</span>
									</td>
									<td class="citegeo-col-date"><?php echo esc_html( $date_str ); ?></td>
									<td class="citegeo-col-actions">
										<div class="citegeo-actions-inner">
											<?php if ( $is_pro ) : ?>
												<button
													type="button"
													class="button button-small citegeo-row-analyze-btn"
													data-post-id="<?php echo esc_attr( (string) $p_id ); ?>"
													<?php disabled( ! $has_api_key ); ?>
												>
													<?php echo esc_html__( 'Analyze Now', 'twookeys-citegeo' ); ?>
												</button>
											<?php else : ?>
												<a href="<?php echo esc_url( $edit_link ? $edit_link : '#' ); ?>" class="button button-small">
													<?php echo esc_html__( 'Open in Editor', 'twookeys-citegeo' ); ?>
												</a>
											<?php endif; ?>
											<button
												type="button"
												class="button button-small citegeo-row-view-btn"
												data-post-id="<?php echo esc_attr( (string) $p_id ); ?>"
												<?php disabled( null === $rep ); ?>
											>
												<?php echo esc_html__( 'View Report', 'twookeys-citegeo' ); ?>
											</button>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg( 'paged', '%#%' ),
									'format'    => '',
									'prev_text' => '&laquo;',
									'next_text' => '&raquo;',
									'total'     => $total_pages,
									'current'   => $paged,
								)
							)
						);
						?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Enqueue admin CSS and Vanilla JS strictly on CiteGEO pages and Post/Page editor screens.
	 *
	 * @param string $hook_suffix Current admin screen hook suffix.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		$is_editor_screen    = in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true );
		$is_dashboard_screen = 'toplevel_page_citegeo-dashboard' === $hook_suffix;
		$is_settings_screen  = 'citegeo_page_citegeo-settings' === $hook_suffix;

		if ( ! $is_editor_screen && ! $is_dashboard_screen && ! $is_settings_screen ) {
			return;
		}

		wp_enqueue_style(
			'citegeo-admin-css',
			CITEGEO_PLUGIN_URL . 'assets/admin.css',
			array(),
			CITEGEO_VERSION
		);

		wp_enqueue_script(
			'citegeo-admin-js',
			CITEGEO_PLUGIN_URL . 'assets/admin.js',
			array(),
			CITEGEO_VERSION,
			true
		);

		$post_id      = 0;
		$saved_report = null;
		$focus_kw     = '';
		$reports_map  = array();

		if ( $is_editor_screen ) {
			global $post;
			if ( $post instanceof \WP_Post ) {
				$post_id      = (int) $post->ID;
				$raw_report   = get_post_meta( $post_id, CITEGEO_REPORT_META_KEY, true );
				$saved_report = is_array( $raw_report ) ? $raw_report : null;
				$focus_kw     = $this->seo_bridge->get_focus_keyword( $post_id );
			}
		}

		$active_bulk_queue = null;
		$queue_post_titles = array();

		if ( $is_dashboard_screen ) {
			$dash_posts = get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => array( 'publish', 'draft', 'pending', 'future' ),
					'posts_per_page' => 250,
					'fields'         => 'ids',
				)
			);
			foreach ( $dash_posts as $dash_id ) {
				$rep = get_post_meta( $dash_id, CITEGEO_REPORT_META_KEY, true );
				if ( is_array( $rep ) && isset( $rep['overall_score'] ) ) {
					$reports_map[ (int) $dash_id ] = $rep;
				}
			}

			if ( citegeo_is_pro() ) {
				$raw_queue = get_option( 'citegeo_active_bulk_queue_' . get_current_user_id(), array() );
				if ( is_array( $raw_queue ) && ! empty( $raw_queue['remaining'] ) && is_array( $raw_queue['remaining'] ) ) {
					$rem_ids = array_values( array_filter( array_map( 'absint', $raw_queue['remaining'] ) ) );
					if ( ! empty( $rem_ids ) ) {
						$active_bulk_queue = array(
							'total'     => isset( $raw_queue['total'] ) ? max( count( $rem_ids ), absint( $raw_queue['total'] ) ) : count( $rem_ids ),
							'remaining' => $rem_ids,
						);
						foreach ( $rem_ids as $rem_id ) {
							$title = get_the_title( $rem_id );
							$queue_post_titles[ (string) $rem_id ] = '' !== trim( (string) $title ) ? $title : sprintf( '#%d', $rem_id );
						}
					}
				}
			}
		}

		$settings = Analyzer::get_settings();
		$provider = $settings['ai_provider'];

		wp_localize_script(
			'citegeo-admin-js',
			'citegeoData',
			array(
				'ajaxUrl'               => admin_url( 'admin-ajax.php' ),
				'nonce'                 => wp_create_nonce( 'citegeo_nonce' ),
				'postId'                => $post_id,
				'hasApiKey'             => '' !== Security::get_decrypted_api_key( $provider ),
				'activeProvider'        => $provider,
				'activeModel'           => $settings['model'],
				'openrouterCustomModel' => $settings['openrouter_custom_model'],
				'providersConfig'       => $is_settings_screen ? Analyzer::get_providers() : array(),
				'cachedModelsMap'       => $is_settings_screen ? Analyzer::get_all_cached_models_map() : array(),
				'maskedKeys'            => $is_settings_screen ? Security::get_masked_keys_map() : array(),
				'defaultCategoryId'     => (int) get_option( 'default_category', 1 ),
				'isPro'                 => citegeo_is_pro(),
				'upgradeUrl'            => citegeo_get_upgrade_url(),
				'seoPlugin'             => $this->seo_bridge->detect_active_plugin(),
				'seoPluginLabel'        => $this->seo_bridge->get_active_plugin_label(),
				'focusKeyword'          => $focus_kw,
				'savedReport'           => $saved_report,
				'reportsMap'            => $reports_map,
				'activeBulkQueue'       => $active_bulk_queue,
				'queuePostTitles'       => $queue_post_titles,
				'i18n'                  => array(
					'analyzing'            => __( 'Analyzing...', 'twookeys-citegeo' ),
					'analyzePost'          => __( 'Analyze Post', 'twookeys-citegeo' ),
					'analyzeNow'           => __( 'Analyze Now', 'twookeys-citegeo' ),
					'queued'               => __( 'Queued...', 'twookeys-citegeo' ),
					'testAndFetchModels'   => __( 'Verify & Fetch Models', 'twookeys-citegeo' ),
					'testingFetching'      => __( 'Verifying & Fetching...', 'twookeys-citegeo' ),
					'copy'                 => __( 'Copy', 'twookeys-citegeo' ),
					'copied'               => __( 'Copied ✓', 'twookeys-citegeo' ),
					'copyLink'             => __( 'Copy Link', 'twookeys-citegeo' ),
					'insertBlock'          => __( 'Insert Block', 'twookeys-citegeo' ),
					'inserted'             => __( 'Inserted ✓', 'twookeys-citegeo' ),
					'syncSeo'              => sprintf(
						/* translators: %s: active SEO plugin label */
						__( 'Sync to %s', 'twookeys-citegeo' ),
						$this->seo_bridge->get_active_plugin_label()
					),
					'syncing'              => __( 'Syncing...', 'twookeys-citegeo' ),
					'synced'               => __( 'Synced ✓', 'twookeys-citegeo' ),
					'proBadge'             => __( 'PRO', 'twookeys-citegeo' ),
					'upgradeToPro'         => __( 'Upgrade to Pro', 'twookeys-citegeo' ),
					'show'                 => __( 'Show', 'twookeys-citegeo' ),
					'hide'                 => __( 'Hide', 'twookeys-citegeo' ),
					'close'                => __( 'Close ✕', 'twookeys-citegeo' ),
					'storedKeyNotice'      => __( 'An encrypted %s API key is currently stored. Leave the masked value unchanged to keep it, or paste a new key to replace it.', 'twookeys-citegeo' ),
					'lastAnalyzed'         => __( 'Last analyzed:', 'twookeys-citegeo' ),
					'chars'                => __( 'chars', 'twookeys-citegeo' ),
					'strongAuthority'      => __( 'Strong Authority & GEO Readiness', 'twookeys-citegeo' ),
					'moderateAuthority'    => __( 'Moderate Authority — Room to Grow', 'twookeys-citegeo' ),
					'weakAuthority'        => __( 'Low Authority — Needs Depth', 'twookeys-citegeo' ),
					'cardScoreTitle'       => __( '1. Overall Authority & GEO Score', 'twookeys-citegeo' ),
					'cardTopicalTitle'     => __( '2. Topical Authority Map', 'twookeys-citegeo' ),
					'strongConcepts'       => __( 'Strong Concepts Covered', 'twookeys-citegeo' ),
					'missingSubtopics'     => __( 'Missing Subtopics / Blind Spots', 'twookeys-citegeo' ),
					'noStrongConcepts'     => __( 'No distinct strong concepts detected.', 'twookeys-citegeo' ),
					'noMissingSubtopics'   => __( 'No critical topical gaps detected.', 'twookeys-citegeo' ),
					'cardImageAltTitle'    => __( '3. Image Alt Attribute Audit', 'twookeys-citegeo' ),
					'noImagesFound'        => __( 'No images found in this post.', 'twookeys-citegeo' ),
					'allImagesPassed'      => __( 'All images have descriptive, unique alt attributes.', 'twookeys-citegeo' ),
					'imagesSummary'        => __( 'Images checked:', 'twookeys-citegeo' ),
					'imagesPassed'         => __( 'Passed:', 'twookeys-citegeo' ),
					'imagesIssues'         => __( 'Issues:', 'twookeys-citegeo' ),
					'cardGeoTitle'         => __( '4. GEO (AI Citation) Readiness', 'twookeys-citegeo' ),
					'suggestedGeoSections' => __( 'Citation-Ready GEO Sections', 'twookeys-citegeo' ),
					'cardSeoTitle'         => __( '5. SEO Titles & Meta Description', 'twookeys-citegeo' ),
					'altTitlesLabel'       => __( 'Alternative SEO Titles', 'twookeys-citegeo' ),
					'metaDescLabel'        => __( 'Suggested Meta Description', 'twookeys-citegeo' ),
					'cardFaqTitle'         => __( '6. FAQPage JSON-LD Schema', 'twookeys-citegeo' ),
					'faqProDesc'           => __( 'Pro outputs FAQPage JSON-LD for FAQ items you have added to the visible post content.', 'twookeys-citegeo' ),
					'insertFaq'            => __( 'Insert into post', 'twookeys-citegeo' ),
					'faqActiveDesc'        => __( 'Review these answers, then insert them into your post. Schema is output only for questions that appear in the post content:', 'twookeys-citegeo' ),
					'cardLinksTitle'       => __( '7. Internal Link Suggestions', 'twookeys-citegeo' ),
					'noInternalLinks'      => __( 'No strong semantic internal link matches found.', 'twookeys-citegeo' ),
					'cardStyleTitle'       => __( '8. Editorial Style & Readability', 'twookeys-citegeo' ),
					'toneFitLabel'         => __( 'Brand Voice Alignment', 'twookeys-citegeo' ),
					'readabilityLabel'     => __( 'Structure & Readability', 'twookeys-citegeo' ),
					'emptyDraftError'      => __( 'Please enter at least a title or 40+ characters of content before analyzing.', 'twookeys-citegeo' ),
					'serverInvalidJson'    => __( 'Invalid JSON response from server. Check PHP error logs.', 'twookeys-citegeo' ),
					'networkError'         => __( 'Network error. Please check your connection and try again.', 'twookeys-citegeo' ),
					'analysisSaved'        => __( 'Analysis completed and saved to this post.', 'twookeys-citegeo' ),
					'blockInsertedMsg'     => __( 'GEO section appended to your post content.', 'twookeys-citegeo' ),
					'blockInsertFailMsg'   => __( 'Could not insert block automatically; please use the Copy button.', 'twookeys-citegeo' ),
					'saveDraftFirst'       => __( 'Please save the post as a draft before syncing SEO fields.', 'twookeys-citegeo' ),
					'selectOnePost'        => __( 'Please select at least one post to start the sequential queue.', 'twookeys-citegeo' ),
					'queueStopped'         => __( 'Queue stopped by user.', 'twookeys-citegeo' ),
					'queueCompleted'       => __( 'Queue completed!', 'twookeys-citegeo' ),
					'analyzedProgress'     => __( 'analyzed...', 'twookeys-citegeo' ),
					'processingNow'        => __( 'Processing:', 'twookeys-citegeo' ),
					'rateLimitCountdown'   => __( 'API rate limit reached. Waiting %d seconds before automatically retrying...', 'twookeys-citegeo' ),
					'retryingAttempt'      => __( 'Retrying (%1$d/%2$d):', 'twookeys-citegeo' ),
					'skippedAfterRetries'  => __( 'Skipped after 3 rate-limit retries.', 'twookeys-citegeo' ),
					'incompleteQueueSingle'=> __( 'Incomplete bulk queue found (%d post remaining).', 'twookeys-citegeo' ),
					'incompleteQueuePlural'=> __( 'Incomplete bulk queue found (%d posts remaining).', 'twookeys-citegeo' ),
					'incompleteQueueMeta'  => __( '(%1$d of %2$d completed)', 'twookeys-citegeo' ),
					'discardingQueue'      => __( 'Discarding...', 'twookeys-citegeo' ),
					'discardQueue'         => __( 'Discard', 'twookeys-citegeo' ),
					'modalDefaultTitle'    => __( 'CiteGEO Authority & GEO Report', 'twookeys-citegeo' ),
					'noImagesBadge'        => __( 'No Images', 'twookeys-citegeo' ),
					'allValidBadge'        => __( 'All Valid', 'twookeys-citegeo' ),
					'issuesBadgeSuffix'    => __( 'Issues', 'twookeys-citegeo' ),
				),
			)
		);
	}
}
