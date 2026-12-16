<?php
/**
 * Registers zeen101's Leaky Paywall class
 *
 * @package zeen101's Leaky Paywall
 * @since 1.0.0
 */

/**
 * This class registers the main issuem functionality
 *
 * @since 1.0.0
 */
class Leaky_Paywall {

	/**
	 * Leaky Paywall Name
	 *
	 * @var string
	 */
	private $plugin_name = LEAKY_PAYWALL_NAME;

	/**
	 * Leaky Paywall Slug
	 *
	 * @var string
	 */
	private $plugin_slug = LEAKY_PAYWALL_SLUG;

	/**
	 * Leaky Paywall Basename
	 *
	 * @var string
	 */
	private $basename = LEAKY_PAYWALL_BASENAME;

	/**
	 * the_content callback added while an ability runs outside a REST request.
	 *
	 * @var array|null
	 */
	private $ability_content_filter = null;

	/**
	 * How many ability executions are in progress, so nested calls only
	 * remove the content filter when the outermost one finishes.
	 *
	 * @var int
	 */
	private $ability_depth = 0;

	/**
	 * Whether the JavaScript method's fallback prompt has been added to the
	 * post content, so it is added once per page.
	 *
	 * @var bool
	 */
	private $js_fallback_added = false;

	/**
	 * Class constructor, puts things in motion
	 *
	 * @since 1.0.0
	 */
	public function __construct() {


		add_action( 'admin_enqueue_scripts', array( $this, 'admin_wp_enqueue_scripts' ) );
		add_filter('script_loader_tag', array( $this, 'add_type_attribute' ) , 10, 3);
		add_action( 'admin_print_styles', array( $this, 'admin_wp_print_styles' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'frontend_scripts' ) );

		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_menu', array( $this, 'suppress_legacy_reporting_tool_menu' ), 999 );
		add_action( 'admin_menu', array( $this, 'suppress_legacy_bulk_import_menu' ), 999 );
		add_action( 'admin_notices', array( $this, 'multiple_levels_deactivation_notice' ) );
		add_action( 'admin_notices', array( $this, 'reporting_tool_deactivation_notice' ) );
		add_action( 'admin_notices', array( $this, 'bulk_import_deactivation_notice' ) );

		add_action( 'wp_ajax_leaky_paywall_process_notice_link', array( $this, 'ajax_process_notice_link' ) );
		add_action( 'wp_ajax_leaky_paywall_add_subscriber', array( $this, 'ajax_add_subscriber' ) );

		add_action( 'wp', array( $this, 'process_content_restrictions' ) );
		add_action( 'wp', array( $this, 'process_pdf_restrictions' ) );
		add_action( 'rest_api_init', array( $this, 'process_rest_content_restrictions' ) );
		add_filter( 'wp_register_ability_args', array( $this, 'restrict_ability_content' ) );
		add_action( 'wp_head', array( $this, 'output_paywall_schema' ) );

		add_filter( 'issuem_pdf_attachment_url', array( $this, 'restrict_pdf_attachment_url' ), 10, 2 );
	}

	/**
	 * Process restrictions with WP REST API
	 */
	public function process_rest_content_restrictions() {

		// rest_api_init also fires on normal page loads when a plugin calls
		// rest_get_server() early. Only filter content for real REST requests.
		if ( ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		$restrictions = new Leaky_Paywall_Restrictions();
		add_filter( 'the_content', array( $restrictions, 'process_rest_content_restrictions' ) );

	}

	/**
	 * Restrict content rendered by an ability that runs outside a REST request.
	 *
	 * Abilities such as core/content-query (WP 7.2) render the_content for any
	 * logged-in user. Over REST, process_rest_content_restrictions() already
	 * filters it; when an ability runs from PHP (the MCP Adapter's WP-CLI
	 * transport, or a plugin calling WP_Ability::execute() for the current
	 * reader), nothing did, and restricted posts came back in full.
	 *
	 * Wraps each ability's execute callback rather than using the
	 * wp_before/after_execute_ability actions, because the after action does
	 * not fire when the callback errors or throws, which would leave the
	 * filter on for the rest of the request.
	 *
	 * @param array $args Ability registration arguments.
	 * @return array
	 */
	public function restrict_ability_content( $args ) {
		if ( ! is_array( $args ) || empty( $args['execute_callback'] ) || ! is_callable( $args['execute_callback'] ) ) {
			return $args;
		}

		$callback = $args['execute_callback'];

		$args['execute_callback'] = function ( ...$callback_args ) use ( $callback ) {
			$this->start_ability_content_restrictions();

			try {
				return $callback( ...$callback_args );
			} finally {
				$this->stop_ability_content_restrictions();
			}
		};

		return $args;
	}

	/**
	 * Add the REST content filter for the duration of an ability's callback.
	 */
	private function start_ability_content_restrictions() {
		++$this->ability_depth;

		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || null !== $this->ability_content_filter ) {
			return;
		}

		$this->ability_content_filter = array( new Leaky_Paywall_Restrictions(), 'process_rest_content_restrictions' );
		add_filter( 'the_content', $this->ability_content_filter );
	}

	/**
	 * Remove the filter added by start_ability_content_restrictions() once the
	 * outermost ability finishes, so later front-end rendering is unaffected.
	 */
	private function stop_ability_content_restrictions() {
		$this->ability_depth = max( 0, $this->ability_depth - 1 );

		if ( $this->ability_depth > 0 || null === $this->ability_content_filter ) {
			return;
		}

		remove_filter( 'the_content', $this->ability_content_filter );
		$this->ability_content_filter = null;
	}

	/**
	 * Process restrictions with javascript
	 *
	 * Note: The AJAX handlers are no longer needed when using the REST API
	 * restriction check (leaky-paywall-check.js). The REST endpoint registered
	 * by Leaky_Paywall_REST_Restrictions handles all restriction checks.
	 */
	public function process_js_content_restrictions() {
	}

	/**
	 * Process restrictions with php
	 */
	public function process_content_restrictions() {
		if ( is_admin() ) {
			return;
		}

		if ( 'js' === leaky_paywall_get_restriction_method( $this->get_restriction_post_id() ) ) {
			return;
		}

		$restrictions = new Leaky_Paywall_Restrictions();
		$restrictions->process_content_restrictions();
	}

	/**
	 * The post a restriction method is chosen for: the one being viewed,
	 * or 0 on anything that isn't a single post or page.
	 *
	 * @since 5.2.2
	 *
	 * @return int
	 */
	private function get_restriction_post_id() {
		return is_singular() ? (int) get_queried_object_id() : 0;
	}

	/**
	 * Process restrictions for IssueM PDFs
	 */
	public function process_pdf_restrictions() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.
		if ( isset( $_GET['issuem-pdf-download'] ) ) {
			$restrictions = new Leaky_Paywall_Restrictions();
			$restrictions->pdf_access();
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	/**
	 * Output JSON-LD schema markup for paywalled content
	 *
	 * @since 5.0
	 */
	public function output_paywall_schema() {
		if ( ! is_singular() ) {
			return;
		}

		$settings = get_leaky_paywall_settings();

		if ( empty( $settings['paywall_schema_markup'] ) || 'on' !== $settings['paywall_schema_markup'] ) {
			return;
		}

		$restrictions = new Leaky_Paywall_Restrictions( get_the_ID() );

		if ( ! $restrictions->post_is_restricted_by_rules() ) {
			return;
		}

		$schema = array(
			'@context'            => 'https://schema.org',
			'@type'               => apply_filters( 'leaky_paywall_schema_type', 'Article', get_the_ID() ),
			'headline'            => get_the_title(),
			'isAccessibleForFree' => false,
			'hasPart'             => array(
				'@type'               => 'WebPageElement',
				'isAccessibleForFree' => false,
				'cssSelector'         => apply_filters( 'leaky_paywall_schema_css_selector', '.entry-content' ),
			),
		);

		echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES ) . '</script>' . "\n";
	}

	/**
	 * Send the user to the my account page if they user has paid and they try to access the login page
	 *
	 * @since 4.10.3
	 */
	public function redirect_from_login_page() {
		$settings = get_leaky_paywall_settings();

		if ( ! empty( $settings['page_for_login'] ) && is_page( $settings['page_for_login'] ) ) {

			if ( ! empty( $settings['page_for_profile'] ) ) {
				wp_safe_redirect( get_page_link( $settings['page_for_profile'] ) );
				exit;
			} elseif ( ! empty( $settings['page_for_subscription'] ) ) {
				wp_safe_redirect( get_page_link( $settings['page_for_subscription'] ) );
				exit;
			}
		}
	}

	/**
	 * Process the passwordless login functionality
	 *
	 * @since 4.10.3
	 */
	public function process_passwordless_login() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reads request parameters to choose what to show or where to go; reviewed for 5.3.3, nothing here acts on them without its own check.
		$settings = get_leaky_paywall_settings();

		if ( ! empty( $settings['page_for_login'] ) && is_page( $settings['page_for_login'] ) ) {

			if ( empty( $_REQUEST['r'] ) ) {
				return;
			}

			$login_hash = sanitize_text_field( wp_unslash( $_REQUEST['r'] ) );

			if ( verify_leaky_paywall_login_hash( $login_hash ) ) {

				leaky_paywall_attempt_login( $login_hash );
				if ( ! empty( $settings['page_for_profile'] ) ) {
					wp_safe_redirect( get_page_link( $settings['page_for_profile'] ) );
					exit;
				} elseif ( ! empty( $settings['page_for_subscription'] ) ) {
					wp_safe_redirect( get_page_link( $settings['page_for_subscription'] ) );
					exit;
				}
			} else {

				$output = '<h3>' . __( 'Invalid or Expired Login Link', 'leaky-paywall' ) . '</h3>';
				/* Translators: %s - page for login url */
				$output .= '<p>' . sprintf( __( 'Sorry, this login link is invalid or has expired. <a href="%s">Try again?</a>', 'leaky-paywall' ), get_page_link( $settings['page_for_login'] ) ) . '</p>';
				/* Translators: %s - site name */
				$output .= '<a href="' . get_home_url() . '">' . sprintf( __( 'back to %s', 'leaky-paywall' ), $settings['site_name'] ) . '</a>';

				$message = apply_filters( 'leaky_paywall_invalid_login_link' );

				wp_die( esc_attr( $message ), esc_attr( $output ) );
			}
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	/**
	 * Restrict a PDF attachment url
	 *
	 * @param string $attachment_url The attachment url.
	 * @param int    $attachment_id The id of the attachment.
	 * @return string The new attachment url
	 */
	public function restrict_pdf_attachment_url( $attachment_url, $attachment_id ) {

		$settings = get_leaky_paywall_settings();

		if ( 'on' === $settings['restrict_pdf_downloads'] ) {
			return esc_url( add_query_arg( 'issuem-pdf-download', $attachment_id ) );
		}

		return $attachment_url;

	}

	/**
	 * Initialize pigeonpack Admin Menu
	 *
	 * @since 1.0.0
	 * @uses add_menu_page() Creates Pigeon Pack menu
	 * @uses add_submenu_page() Creates Settings submenu to Pigeon Pack menu
	 * @uses add_submenu_page() Creates Help submenu to Pigeon Pack menu
	 * @uses do_action() To call 'pigeonpack_admin_menu' for future addons
	 */
	public function admin_menu() {

		$dashboard        = new Leaky_Paywall_Dashboard();
		$settings         = new Leaky_Paywall_Settings();
		$insights         = new Leaky_Paywall_Insights();
		$admin_subscriber = new Leaky_Paywall_Admin_Subscriber();

		$capability = apply_filters( 'manage_leaky_paywall_settings', 'manage_options' );
		$admin_icon = $this->get_svg();

		add_menu_page( __( 'Leaky Paywall', 'leaky-paywall' ), __( 'Leaky Paywall', 'leaky-paywall' ), $capability, 'issuem-leaky-paywall', array( $dashboard, 'dashboard_page' ), $admin_icon );

		add_submenu_page( 'issuem-leaky-paywall', __( 'Dashboard', 'leaky-paywall' ), __( 'Dashboard', 'leaky-paywall' ), $capability, 'issuem-leaky-paywall', array( $dashboard, 'dashboard_page' ) );

		add_submenu_page( 'issuem-leaky-paywall', __( 'Settings', 'leaky-paywall' ), __( 'Settings', 'leaky-paywall' ), $capability, 'leaky-paywall-settings', array( $settings, 'settings_page' ) );

		add_submenu_page( 'issuem-leaky-paywall', __( 'Subscribers', 'leaky-paywall' ), __( 'Subscribers', 'leaky-paywall' ), $capability, 'leaky-paywall-subscribers', array( $admin_subscriber, 'show_subscribers_page' ) );

		add_submenu_page( 'issuem-leaky-paywall', __( 'Transactions', 'leaky-paywall' ), __( 'Transactions', 'leaky-paywall' ), $capability, 'edit.php?post_type=lp_transaction' );

		$tools = new Leaky_Paywall_Tools();
		add_submenu_page( 'issuem-leaky-paywall', __( 'Tools', 'leaky-paywall' ), __( 'Tools', 'leaky-paywall' ), $capability, 'leaky-paywall-tools', array( $tools, 'tools_page' ) );

		$extensions_page = isset( $GLOBALS['leaky_paywall_extensions_page'] ) ? $GLOBALS['leaky_paywall_extensions_page'] : new Leaky_Paywall_Extensions_Page();
		add_submenu_page( 'issuem-leaky-paywall', __( 'Extensions', 'leaky-paywall' ), __( 'Extensions', 'leaky-paywall' ), $capability, 'leaky-paywall-extensions', array( $extensions_page, 'render_page' ) );

		$license_page = new Leaky_Paywall_License_Page();
		add_submenu_page( 'issuem-leaky-paywall', __( 'License', 'leaky-paywall' ), __( 'License', 'leaky-paywall' ), $capability, 'leaky-paywall-license', array( $license_page, 'render_page' ) );

		if ( ! leaky_paywall_is_pro() ) {
			add_submenu_page( 'issuem-leaky-paywall', __( 'Upgrade', 'leaky-paywall' ), __( 'Upgrade', 'leaky-paywall' ), $capability, 'leaky-paywall-upgrade', array( $this, 'upgrade_page' ) );
		}


	}


	/**
	 * Prints backend Leaky Paywall styles
	 *
	 * @global $hook_suffix
	 * @since 1.0.0
	 */
	public function admin_wp_print_styles() {
		global $hook_suffix;

		if (
			'leaky-paywall_page_leaky-paywall-subscribers' === $hook_suffix
			|| 'toplevel_page_issuem-leaky-paywall' === $hook_suffix
			|| 'leaky-paywall_page_leaky-paywall-settings' === $hook_suffix
			|| 'index.php' === $hook_suffix
			|| 'leaky-paywall_page_leaky-paywall-upgrade' === $hook_suffix
			|| 'leaky-paywall_page_leaky-paywall-insights' === $hook_suffix
			|| 'leaky-paywall_page_leaky-paywall-tools' === $hook_suffix
			|| 'leaky-paywall_page_leaky-paywall-license' === $hook_suffix
			|| 'leaky-paywall_page_leaky-paywall-extensions' === $hook_suffix
			|| 'admin_page_leaky-paywall-setup' === $hook_suffix
		) {
			wp_enqueue_style( 'leaky_paywall_admin_style', LEAKY_PAYWALL_URL . 'css/issuem-leaky-paywall-admin.css', '', LEAKY_PAYWALL_VERSION );
		}

		if ( 'leaky-paywall_page_leaky-paywall-insights' === $hook_suffix ) {
			wp_enqueue_style( 'leaky_paywall_admin_insights_style', LEAKY_PAYWALL_URL . 'css/leaky-paywall-admin-insights.css', '', LEAKY_PAYWALL_VERSION );
		}

		if ( 'leaky-paywall_page_leaky-paywall-tools' === $hook_suffix ) {
			wp_enqueue_style( 'jquery-ui-css', LEAKY_PAYWALL_URL . 'css/jquery-ui-1.10.4-smoothness/jquery-ui.css', array(), '1.10.4' );
		}

		if ( 'toplevel_page_issuem-leaky-paywall' === $hook_suffix ) {
			wp_enqueue_style( 'leaky_paywall_admin_dashboard_style', LEAKY_PAYWALL_URL . 'css/leaky-paywall-admin-dashboard.css', '', LEAKY_PAYWALL_VERSION );
		}

		if ( 'post.php' === $hook_suffix || 'post-new.php' === $hook_suffix ) {
			wp_enqueue_style( 'leaky_paywall_post_style', LEAKY_PAYWALL_URL . 'css/issuem-leaky-paywall-post.css', '', LEAKY_PAYWALL_VERSION );

			$screen = get_current_screen();
			if ( $screen && 'lp_transaction' === $screen->post_type ) {
				wp_enqueue_style( 'leaky_paywall_admin_style', LEAKY_PAYWALL_URL . 'css/issuem-leaky-paywall-admin.css', '', LEAKY_PAYWALL_VERSION );
			}
		}

		if ( 'edit.php' === $hook_suffix ) {
			$screen = get_current_screen();
			if ( $screen && 'lp_transaction' === $screen->post_type ) {
				wp_enqueue_style( 'leaky_paywall_admin_style', LEAKY_PAYWALL_URL . 'css/issuem-leaky-paywall-admin.css', '', LEAKY_PAYWALL_VERSION );
			}
		}

	}

	public function get_svg() {

		$svg_b64 = 'PHN2ZyB3aWR0aD0iNDIzIiBoZWlnaHQ9IjQyMyIgdmlld0JveD0iMCAwIDQyMyA0MjMiIGZpbGw9Im5vbmUiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+CjxwYXRoIGQ9Ik0zNjEuNDAzIDAuNzY0MTZWNjMuMDA5M0g2MS40MDgyQzkxLjQ1NTggMjMuNzc3MiAxMzguMDY3IDAuNzY0MTYgMTg3LjQ4MSAwLjc2NDE2SDM2MS40MDNaIiBmaWxsPSIjRTQ1NjM3Ii8+CjxwYXRoIGQ9Ik02MS40MDgyIDQyMi41MTVWMzYwLjI3SDM2MS40MDNDMzMxLjM1NSAzOTkuNTAyIDI4NC43NjIgNDIyLjUxNSAyMzUuMzMgNDIyLjUxNUg2MS40MDgyWiIgZmlsbD0iI0U0NTYzNyIvPgo8cGF0aCBkPSJNMjQuMDg5NCA2Mi40MDg3SDYxLjQyOTZWMzYwLjg3MkgyNC4wODk0QzExLjE4OTcgMzYwLjg3MiAwLjczMjQyMiAzNTAuNDE1IDAuNzMyNDIyIDMzNy41MTVWODUuNzY1N0MwLjczMjQyMiA3Mi44ODMyIDExLjE4OTcgNjIuNDA4NyAyNC4wODk0IDYyLjQwODdaIiBmaWxsPSIjRTQ1NjM3Ii8+CjxwYXRoIGQ9Ik0zOTguNzQ3IDM2MC44NzJIMzYxLjQwNkwzNjEuNDA2IDYyLjQwODNIMzk4Ljc0N0M0MTEuNjI5IDYyLjQwODMgNDIyLjEwNCA3Mi44NjU3IDQyMi4xMDQgODUuNzY1M0w0MjIuMTA0IDMzNy41MTVDNDIyLjEwNCAzNTAuMzk4IDQxMS42NDYgMzYwLjg3MiAzOTguNzQ3IDM2MC44NzJaIiBmaWxsPSIjRTQ1NjM3Ii8+CjxwYXRoIGQ9Ik0yOTkuOTE4IDEyMy4xNDFIMTIyLjkxOFYzMDAuMTQxSDI5OS45MThWMTIzLjE0MVoiIGZpbGw9IiNFNDU2MzciLz4KPC9zdmc+Cg==';

		$icon = 'data:image/svg+xml;base64,' . $svg_b64;

		return $icon;
	}

	/**
	 * Enqueues backend IssueM styles
	 *
	 * @param string $hook_suffix The hook suffix.
	 * @since 1.0.0
	 */
	public function admin_wp_enqueue_scripts( $hook_suffix ) {

		if ( 'leaky-paywall_page_leaky-paywall-settings' === $hook_suffix ) {
			wp_enqueue_media();
			wp_enqueue_script( 'leaky_paywall_js', LEAKY_PAYWALL_URL . 'js/issuem-leaky-paywall-settings.js', array( 'jquery' ), LEAKY_PAYWALL_VERSION, true );

			wp_localize_script(
				'leaky_paywall_js',
				'leaky_paywall_js',
				array(
					'lpJsNonce' => wp_create_nonce('leaky-paywall-js-nonce'),
				)
			);
		}

		if ( 'leaky-paywall_page_leaky-paywall-subscribers' === $hook_suffix ) {

			// Removing i18n of UI datepicker for subscriber page only.
			remove_action( 'admin_enqueue_scripts', 'wp_localize_jquery_ui_datepicker', 1000 );

			wp_enqueue_script( 'leaky_paywall_subscribers_js', LEAKY_PAYWALL_URL . 'js/issuem-leaky-paywall-subscribers.js', array( 'jquery-ui-datepicker' ), LEAKY_PAYWALL_VERSION, true );
			wp_enqueue_style( 'leaky_paywall_admin_subscribers_style', LEAKY_PAYWALL_URL . 'css/leaky-paywall-subscribers.css', '', LEAKY_PAYWALL_VERSION );
		}


		if ( 'leaky-paywall_page_leaky-paywall-tools' === $hook_suffix ) {
			wp_enqueue_script( 'leaky_paywall_export_js', LEAKY_PAYWALL_URL . 'js/leaky-paywall-export.js', array( 'jquery', 'jquery-ui-datepicker' ), LEAKY_PAYWALL_VERSION, true );
			wp_enqueue_media();
			wp_enqueue_script( 'leaky_paywall_import_js', LEAKY_PAYWALL_URL . 'js/leaky-paywall-import.js', array( 'jquery' ), LEAKY_PAYWALL_VERSION, true );
		}

		if ( 'leaky-paywall_page_leaky-paywall-insights' === $hook_suffix
			|| 'toplevel_page_issuem-leaky-paywall' === $hook_suffix ) {
			wp_enqueue_script('leaky_paywall_chart_js', LEAKY_PAYWALL_URL . 'js/chart.min.js', array(), LEAKY_PAYWALL_VERSION, false);
		}

		wp_localize_script(
			'leaky_paywall_subscribers_js',
			'leaky_paywall_notice_ajax',
			array(
				'ajaxurl'              => admin_url( 'admin-ajax.php' ),
				'lpNoticeNonce'        => wp_create_nonce( 'leaky-paywall-notice-nonce' ),
				'addSubscriberNonce'   => wp_create_nonce( 'leaky_paywall_admin_subscriber_add' ),
			)
		);

		if ( 'post.php' === $hook_suffix || 'post-new.php' === $hook_suffix ) {
			wp_enqueue_script( 'leaky_paywall_post_js', LEAKY_PAYWALL_URL . 'js/issuem-leaky-paywall-post.js', array( 'jquery' ), LEAKY_PAYWALL_VERSION, true );
		}
	}

	public function add_type_attribute( $tag, $handle, $src )
	{

		// Insights script gets the type="module" treatment. Mark WordPress' own
		// tag rather than printing a new one, so inline scripts attached to the
		// handle are left as they are.
		if ( 'leaky_paywall_insights' === $handle ) {
			$tag = preg_replace( '/(<script\b[^>]*?)\s+type=([\'"])[^\'"]*\2(?=[^>]*\ssrc=)/', '$1', $tag );
			return preg_replace( '/<script\b(?=[^>]*\ssrc=)/', '<script type="module"', $tag, 1 );
		}

		// Let publishers inject extra attributes (e.g., data-cookieconsent="ignore"
		// for Cookiebot, data-ot-ignore for OneTrust) onto any LP-owned script tag
		// so consent-management platforms don't block functional scripts. Filter
		// receives an empty array by default; each returned key/value becomes an
		// attribute on the <script> tag. Only fires for handles we consider ours.
		$lp_handles = array(
			'leaky-paywall',
			'lp-list-builder',
			'lp-listbuilder-preview',
			'leaky_paywall_insights',
			'leaky-paywall-recurring',
			'lp-offer-engine',
			'lp-offer-engine-email-admin',
			// Stripe.js (js.stripe.com/v3/) and LP's Stripe-side registration
			// glue. Both are required for payment and are 'Necessary' under
			// GDPR (the visitor is trying to complete a purchase). Including
			// them here lets publishers whitelist Stripe in one snippet via
			// the leaky_paywall_script_tag_attributes filter, so their
			// consent-management platform doesn't block payment scripts.
			'stripe',
			'leaky_paywall_stripe_registration',
		);

		if ( ! in_array( $handle, apply_filters( 'leaky_paywall_owned_script_handles', $lp_handles ), true ) ) {
			return $tag;
		}

		$extra_attrs = apply_filters( 'leaky_paywall_script_tag_attributes', array(), $handle, $src );

		if ( empty( $extra_attrs ) || ! is_array( $extra_attrs ) ) {
			return $tag;
		}

		$attr_string = '';
		foreach ( $extra_attrs as $key => $value ) {
			$attr_string .= ' ' . esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
		}

		// Inject the new attributes right after the opening <script tag.
		return preg_replace( '/^<script\b/', '<script' . $attr_string, $tag, 1 );
	}


	/**
	 * Put a fallback prompt at the top of the post for the JavaScript
	 * restriction method. It stays hidden while leaky-paywall-check.js works
	 * normally (the script removes it), and shows if the script never runs,
	 * so the reader sees why the article is missing and, when logged out, how
	 * to subscribe or log in, instead of a blank page.
	 *
	 * @since 5.3.12
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function add_js_fallback_prompt( $content ) {

		if ( $this->js_fallback_added || is_feed() || ! is_single() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$post_id = (int) get_the_ID();

		if ( $post_id !== (int) get_queried_object_id() ) {
			return $content;
		}

		$this->js_fallback_added = true;

		/**
		 * The notice in the JavaScript method's fallback prompt.
		 *
		 * @since 5.3.12
		 *
		 * @param string $notice  Notice text.
		 * @param int    $post_id Post being viewed.
		 */
		$notice = apply_filters(
			'leaky_paywall_js_fallback_notice',
			__( 'This article did not finish loading. Please reload the page. If you use a browser extension that blocks scripts, turn it off for this site and try again.', 'leaky-paywall' ),
			$post_id
		);

		$prompt = '<div class="leaky-paywall-js-fallback"><p class="leaky-paywall-js-fallback-notice">' . esc_html( $notice ) . '</p>';

		// Logged-out readers also get the subscribe message, so a blocked
		// script doesn't cost the signup. Logged-in readers may be paying
		// subscribers, so they only get the notice.
		if ( ! is_user_logged_in() ) {
			$restrictions = new Leaky_Paywall_Restrictions( $post_id );
			$prompt      .= $restrictions->the_content_paywall_message();
		}

		$prompt .= '</div>';

		/**
		 * The JavaScript method's fallback prompt HTML.
		 *
		 * @since 5.3.12
		 *
		 * @param string $prompt  Prompt HTML. Return '' to leave it out.
		 * @param int    $post_id Post being viewed.
		 */
		$prompt = apply_filters( 'leaky_paywall_js_fallback_prompt', $prompt, $post_id );

		return $prompt . $content;
	}

	/**
	 * Enqueues frontend scripts and styles
	 *
	 * @since 1.0.0
	 */
	public function frontend_scripts() {

		$settings = get_leaky_paywall_settings();

		if ( 'default' === $settings['css_style'] ) {
			wp_enqueue_style( 'issuem-leaky-paywall', LEAKY_PAYWALL_URL . '/css/issuem-leaky-paywall.css', '', LEAKY_PAYWALL_VERSION );
		}

		if ( 'js' === leaky_paywall_get_restriction_method( $this->get_restriction_post_id() ) ) {

			if ( is_home() || is_front_page() || is_archive() ) {
				return;
			}

			$post_container   = apply_filters( 'leaky_paywall_js_restriction_post_container', $settings['js_restrictions_post_container'] );
			$page_container   = apply_filters( 'leaky_paywall_js_restriction_page_container', $settings['js_restrictions_page_container'] );
			$lead_in_elements = leaky_paywall_get_lead_in_elements();

			$check_deps = array();
			if ( wp_script_is( 'lp-list-builder', 'registered' ) ) {
				$check_deps[] = 'lp-list-builder';
			}

			wp_enqueue_script(
				'leaky-paywall-check',
				LEAKY_PAYWALL_URL . 'js/leaky-paywall-check.js',
				$check_deps,
				LEAKY_PAYWALL_VERSION,
				true
			);

			wp_localize_script(
				'leaky-paywall-check',
				'leaky_paywall_check_config',
				array(
					'rest_url'         => rest_url( 'leaky-paywall/v1/check-restrictions' ),
					'nonce'            => wp_create_nonce( 'wp_rest' ),
					'post_container'   => $post_container,
					'page_container'   => $page_container,
					'lead_in_elements' => $lead_in_elements,
					/**
					 * How long, in milliseconds, the restriction check waits for
					 * the site to answer before showing the content.
					 *
					 * @since 5.3.12
					 *
					 * @param int $timeout Milliseconds. Default 8000.
					 */
					'timeout'          => max( 1000, (int) apply_filters( 'leaky_paywall_check_timeout', 8000 ) ),
				)
			);

			// Hide content before JS restriction check to prevent CLS.
			$container = is_page() ? $page_container : $post_container;
			$selectors = array_filter( array_map( 'trim', explode( ',', $container ) ) );
			$hide_css  = '';

			foreach ( $selectors as $selector ) {
				$hide_css .= '.single ' . $selector . ' { visibility: hidden; }';
			}

			// If the check script never runs (blocked by a browser extension,
			// say), the content stays hidden. A prompt at the top of the post
			// shows after a delay instead; the script removes it as it starts.
			if ( is_single() && '' !== $hide_css ) {
				/**
				 * Seconds before the fallback prompt shows when the restriction
				 * check script has not run.
				 *
				 * @since 5.3.12
				 *
				 * @param int $delay Seconds. Default 6.
				 */
				$fallback_delay = max( 1, (int) apply_filters( 'leaky_paywall_js_fallback_delay', 6 ) );

				$hide_css .= '.leaky-paywall-js-fallback { visibility: hidden; max-height: 0; overflow: hidden; animation: leaky-paywall-js-fallback 0s linear ' . $fallback_delay . 's forwards; }';
				$hide_css .= '@keyframes leaky-paywall-js-fallback { to { visibility: visible; max-height: none; overflow: visible; } }';

				add_filter( 'the_content', array( $this, 'add_js_fallback_prompt' ), 20 );
			}

			wp_register_style( 'leaky-paywall-restrictions', false );
			wp_enqueue_style( 'leaky-paywall-restrictions' );
			wp_add_inline_style( 'leaky-paywall-restrictions', $hide_css );
		}

		wp_enqueue_script( 'zeen101_micromodal', LEAKY_PAYWALL_URL . 'js/micromodal.min.js', array('jquery'), LEAKY_PAYWALL_VERSION, true);
		wp_enqueue_script( 'leaky_paywall_validate', LEAKY_PAYWALL_URL . 'js/leaky-paywall-validate.js', array( 'jquery' ), LEAKY_PAYWALL_VERSION, true );
		wp_enqueue_script( 'leaky_paywall_script', LEAKY_PAYWALL_URL . 'js/script.js', array( 'jquery' ), LEAKY_PAYWALL_VERSION, true );

		wp_localize_script(
			'leaky_paywall_validate',
			'leaky_paywall_validate_ajax',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php', 'relative' ),
				'register_nonce' => wp_create_nonce( 'lp_register_nonce' ),
				'password_text' =>  esc_html__('Passwords do not match.', 'leaky-paywall'),
				// When this page's nonces were made, so a copy served from a
				// page cache can tell they may have expired.
				'nonces_created' => time(),
			)
		);

		wp_localize_script(
			'leaky_paywall_script',
			'leaky_paywall_script_ajax',
			array(
				'ajaxurl'   => admin_url( 'admin-ajax.php', 'relative' ),
				'stripe_pk' => leaky_paywall_get_stripe_public_key(),
			)
		);

		$gateways = new Leaky_Paywall_Payment_Gateways();

		if ( ( $gateways->is_gateway_enabled( 'stripe' ) || $gateways->is_gateway_enabled('stripe_checkout') ) && leaky_paywall_get_stripe_public_key() ) {

			// Same loading as Stripe.js: WordPress won't defer Stripe.js while a script that depends on it loads normally.
			wp_enqueue_script('leaky_paywall_stripe_registration', LEAKY_PAYWALL_URL . 'js/stripe-registration.js', array('jquery', 'stripe'), LEAKY_PAYWALL_VERSION, leaky_paywall_stripe_script_args(true));

			wp_localize_script(
				'leaky_paywall_stripe_registration',
				'leaky_paywall_stripe_registration_ajax',
				array(
					'ajaxurl'   => admin_url('admin-ajax.php', 'relative'),
					'stripe_pk' => leaky_paywall_get_stripe_public_key(),
					'continue_text' => esc_html__('Processing... Please Wait', 'leaky-paywall'),
					'next_text' => esc_html(leaky_paywall_get_registration_next_text()),
					'billing_address' => $settings['stripe_billing_address'],
					'redirect_url' => get_page_link($settings['page_for_profile']),
					'client_id' => ( 'live' === leaky_paywall_get_current_mode() && ! empty( $settings['connected_account_id'] ) ) ? $settings['connected_account_id'] : '',
					'automatic_tax_enabled' => ( 'on' === $settings['stripe_automatic_tax'] && 'on' === $settings['stripe_billing_address'] ) ? 'on' : 'off',
					'tax_preview_nonce' => wp_create_nonce( 'lp_tax_preview' ),
					'error_nonce' => wp_create_nonce( 'lp_checkout_error' ),
					'request_timeout' => 45000,
					'change_subscription_text' => esc_html__( 'Change Subscription', 'leaky-paywall' ),
					/**
					 * Filters the Stripe Elements appearance used by the registration form.
					 *
					 * Passed to stripe.elements() as `appearance`, so the payment and
					 * address fields can match the site's colours, fonts and corners.
					 * See https://docs.stripe.com/elements/appearance-api.
					 *
					 * @since 5.3.6
					 *
					 * @param array $appearance Stripe appearance object.
					 */
					'elements_appearance' => (object) apply_filters(
						'leaky_paywall_stripe_elements_appearance',
						array(
							'theme'     => 'stripe',
							'variables' => array(
								'borderRadius' => '6px',
							),
						)
					),
					/**
					 * Filters the fonts loaded into Stripe Elements.
					 *
					 * Stripe's fields render in an iframe and can't use the site's web
					 * fonts unless they are loaded here, for example
					 * array( array( 'cssSrc' => 'https://fonts.googleapis.com/css2?family=Inter' ) ).
					 * Pair it with a fontFamily variable in the appearance filter.
					 *
					 * @since 5.3.6
					 *
					 * @param array $fonts Stripe fonts array.
					 */
					'elements_fonts' => array_values( (array) apply_filters( 'leaky_paywall_stripe_elements_fonts', array() ) ),
					'messages' => array(
						'address_needed' => esc_html__( 'Please enter your billing address.', 'leaky-paywall' ),
						'request_failed' => esc_html__( 'We could not reach the payment step. Please check your connection and try again.', 'leaky-paywall' ),
						'timeout' => esc_html__( 'This is taking longer than it should. Please try again.', 'leaky-paywall' ),
						'unexpected' => esc_html__( 'An unexpected error occurred. Please try again.', 'leaky-paywall' ),
						'payment_incomplete' => esc_html__( 'Your payment was not completed. Please try again or use a different payment method.', 'leaky-paywall' ),
						'stripe_blocked' => esc_html__( 'Our secure payment form could not load. Cookie settings, a browser extension or a work network can block it. Please allow necessary cookies for this site, or try another browser or network, then reload this page.', 'leaky-paywall' ),
					),
				)
			);

		}
	}

	/**
	 * Check if zeen101's Leaky Paywall MultiSite options are enabled
	 *
	 * @since CHANGEME
	 */
	public function is_site_wide_enabled() {
		return ( is_multisite() ) ? get_site_option( 'issuem-leaky-paywall-site-wide' ) : false;
	}

	/**
	 * Create and Display Leaky Paywall Subscribers page
	 *
	 * @since 1.0.0
	 */
	public function subscribers_page() {
		global $blog_id;
		$settings = get_leaky_paywall_settings();

		if ( is_multisite_premium() && ! is_main_site( $blog_id ) ) {
			$site = '_' . $blog_id;
		} else {
			$site = '';
		}

		$date_format        = 'F j, Y';
		$jquery_date_format = leaky_paywall_jquery_datepicker_format( $date_format );
		$headings           = apply_filters( 'leaky_paywall_bulk_add_headings', array( 'username', 'email', 'price', 'expires', 'status', 'level-id', 'subscriber-id' ) );

		$mode = 'off' === $settings['test_mode'] ? 'live' : 'test';

		$this->display_zeen101_dot_com_leaky_rss_item();

		?>

		<div id="lp-header" class="lp-header">
			<div id="lp-header-wrapper">
				<span id="lp-header-branding">
					<img class="lp-header-logo" width="200" src="<?php echo esc_url( LEAKY_PAYWALL_URL ) . '/images/leaky-paywall-logo.png'; ?>">
				</span>
				<span class="lp-header-page-title-wrap">
					<span class="lp-header-separator">/</span>
					<h1 class="lp-header-page-title">Subscribers</h1>
				</span>
			</div>
		</div>


			<div class="wrap">

			<?php
			if ( ! empty( $_POST['leaky_paywall_add_subscriber'] ) ) {
				if ( ! wp_verify_nonce( sanitize_key( $_POST['leaky_paywall_add_subscriber'] ), 'add_new_subscriber' ) ) {
					echo '<div class="error settings-error" id="setting-error-invalid_nonce"><p><strong>' . esc_html__( 'Unable to verify security token. Subscriber not added. Please try again.', 'leaky-paywall' ) . '</strong></p></div>';
				} else {
					// process form data.
					if (
						! empty( $_POST['leaky-paywall-subscriber-email'] ) && is_email( trim( rawurldecode( sanitize_email( wp_unslash( $_POST['leaky-paywall-subscriber-email'] ) ) ) ) )
						&& ! empty( $_POST['leaky-paywall-subscriber-login'] )
					) {

						$login           = isset( $_POST['leaky-paywall-subscriber-login'] ) ? sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-login'] ) ) : '';
						$email           = isset( $_POST['leaky-paywall-subscriber-email'] ) ? sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-email'] ) ) : '';
						$payment_gateway = isset( $_POST['leaky-paywall-subscriber-payment-gateway'] ) ? sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-payment-gateway'] ) ) : '';
						$subscriber_id   = isset( $_POST['leaky-paywall-subscriber-id'] ) ? sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-id'] ) ) : '';
						if ( empty( $_POST['leaky-paywall-subscriber-expires'] ) ) {
							$expires = 0;
						} else {
							$expires = gmdate( 'Y-m-d 23:59:59', strtotime( trim( urldecode( sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-expires'] ) ) ) ) ) );
						}

						$meta = array(
							'level_id'        => isset( $_POST['leaky-paywall-subscriber-level-id'] ) ? sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-level-id'] ) ) : '',
							'subscriber_id'   => $subscriber_id,
							'price'           => isset( $_POST['leaky-paywall-subscriber-price'] ) ? sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-price'] ) ) : '',
							'description'     => __( 'Manual Addition', 'leaky-paywall' ),
							'expires'         => $expires,
							'payment_gateway' => $payment_gateway,
							'payment_status'  => isset( $_POST['leaky-paywall-subscriber-status'] ) ? sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-status'] ) ) : '',
							'interval'        => 0,
							'plan'            => '',
							'site'            => $site,
						);

						$user_id = leaky_paywall_new_subscriber( null, $email, $subscriber_id, $meta, $login );

						do_action( 'add_leaky_paywall_subscriber', $user_id );

						echo '<div class="updated notice is-dismissible" id="message"><p><strong>' . esc_html__( 'Subscriber added.', 'leaky-paywall' ) . '</strong></p></div>';
					} else {

						echo '<div class="error settings-error" id="setting-error-missing_email"><p><strong>' . esc_html__( 'You must include a valid email address.', 'leaky-paywall' ) . '</strong></p></div>';
					}
				}
			} elseif ( ! empty( $_POST['leaky_paywall_edit_subscriber'] ) ) {

				if ( ! wp_verify_nonce( sanitize_key( $_POST['leaky_paywall_edit_subscriber'] ), 'edit_subscriber' ) ) {
					echo '<div class="error settings-error" id="setting-error-invalid_nonce"><p><strong>' . esc_html__( 'Unable to verify security token. Subscriber not added. Please try again.', 'leaky-paywall' ) . '</strong></p></div>';
				} else {
					// process form data.
					if (
						! empty( $_POST['leaky-paywall-subscriber-email'] ) && is_email( trim( rawurldecode( sanitize_email( wp_unslash( $_POST['leaky-paywall-subscriber-email'] ) ) ) ) )
						&& ! empty( $_POST['leaky-paywall-subscriber-original-email'] ) && is_email( trim( rawurldecode( sanitize_email( wp_unslash( $_POST['leaky-paywall-subscriber-original-email'] ) ) ) ) )
						&& ! empty( $_POST['leaky-paywall-subscriber-login'] ) && ! empty( $_POST['leaky-paywall-subscriber-original-login'] )
					) {

						$orig_login = isset( $_POST['leaky-paywall-subscriber-original-login'] ) ? trim( rawurldecode( sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-original-login'] ) ) ) ) : '';
						$orig_email = isset( $_POST['leaky-paywall-subscriber-original-email'] ) ? trim( rawurldecode( sanitize_email( wp_unslash( $_POST['leaky-paywall-subscriber-original-email'] ) ) ) ) : '';
						$user       = get_user_by( 'email', $orig_email );

						if ( ! empty( $user ) ) {
							$new_login       = isset( $_POST['leaky-paywall-subscriber-login'] ) ? trim( rawurldecode( sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-login'] ) ) ) ) : '';
							$new_email       = isset( $_POST['leaky-paywall-subscriber-email'] ) ? trim( rawurldecode( sanitize_email( wp_unslash( $_POST['leaky-paywall-subscriber-email'] ) ) ) ) : '';
							$price           = isset( $_POST['leaky-paywall-subscriber-price'] ) ? sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-price'] ) ) : '';
							$status          = isset( $_POST['leaky-paywall-subscriber-status'] ) ? sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-status'] ) ) : '';
							$payment_gateway = isset( $_POST['leaky-paywall-subscriber-payment-gateway'] ) ? trim( rawurldecode( sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-payment-gateway'] ) ) ) ) : '';
							$subscriber_id   = isset( $_POST['leaky-paywall-subscriber-id'] ) ? trim( rawurldecode( sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-id'] ) ) ) ) : '';
							$plan            = isset( $_POST['leaky-paywall-plan'] ) ? sanitize_text_field( wp_unslash( $_POST['leaky-paywall-plan'] ) ) : '';

							if ( empty( $_POST['leaky-paywall-subscriber-expires'] ) ) {
								$expires = 0;
							} else {
								$expires = gmdate( 'Y-m-d 23:59:59', strtotime( urldecode( sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-expires'] ) ) ) ) );
							}

							if ( get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_price' . $site, true ) !== $price ) {
								update_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_price' . $site, $price );
							}
							if ( get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, true ) !== $expires ) {
								update_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, $expires );
							}
							if ( get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site, true ) !== $status ) {
								leaky_paywall_set_subscriber_status( $user->ID, $status, 'registration' );
							}
							if ( get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_gateway' . $site, true ) !== $payment_gateway ) {
								update_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_gateway' . $site, $payment_gateway );
							}
							if ( get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site, true ) !== $subscriber_id ) {
								update_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site, $subscriber_id );
							}
							if ( get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_plan' . $site, true ) !== $plan ) {
								update_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_plan' . $site, $plan );
							}

							if ( $orig_email !== $new_email ) {
								$args               = array( 'ID' => $user->ID );
								$args['user_email'] = ( $orig_email === $new_email ) ? $orig_email : $new_email;

								$user_id = wp_update_user( $args );
							}

							if ( $orig_login !== $new_login ) {
								global $wpdb;
								$wpdb->update(
									$wpdb->users,
									array( 'user_login' => $new_login ),
									array( 'ID' => $user->ID ),
									array( '%s' ),
									array( '%d' )
								);
								clean_user_cache( $user->ID );
							}

							if ( isset( $_POST['leaky-paywall-subscriber-level-id'] ) ) {
								leaky_paywall_set_subscriber_level( $user->ID, sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-level-id'] ) ), 'admin' );
							}

							if ( isset( $_POST['leaky-paywall-subscriber-notes'] ) ) {
								update_user_meta( $user->ID, '_leaky_paywall_subscriber_notes', sanitize_text_field( wp_unslash( $_POST['leaky-paywall-subscriber-notes'] ) ) );
							}

							do_action( 'update_leaky_paywall_subscriber', $user->ID );

							echo '<div class="updated notice is-dismissible" id="message"><p><strong>' . esc_html__( 'Subscriber updated.', 'leaky-paywall' ) . '</strong></p></div>';
						}
					} else {

						echo '<div class="error settings-error" id="setting-error-missing_email"><p><strong>' . esc_html__( 'You must include a valid email address.', 'leaky-paywall' ) . '</strong></p></div>';
					}
				}
			}

			// Create an instance of our package class...
			$subscriber_table = new Leaky_Paywall_Subscriber_List_Table();
			$pagenum          = $subscriber_table->get_pagenum();
			// Fetch, prepare, sort, and filter our data...
			$subscriber_table->prepare_items();
			$total_pages = $subscriber_table->get_pagination_arg( 'total_pages' );
			if ( $pagenum > $total_pages && $total_pages > 0 ) {
				wp_safe_redirect( esc_url_raw( add_query_arg( 'paged', $total_pages ) ) );
				exit();
			}

			?>

				<div id="leaky-paywall-subscriber-add-edit">
				<?php

				$email = '';

				if ( isset( $_GET['edit'] ) ) {
					$email = rawurldecode( sanitize_email( wp_unslash( $_GET['edit'] ) ) );
				}

				$user = get_user_by( 'email', $email );

				if ( ! empty( $email ) && ! empty( $user ) ) {

					$login = $user->user_login;

					$subscriber_id       = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_subscriber_id' . $site, true );
					$plan                = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_plan' . $site, true );
					$subscriber_level_id = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_level_id' . $site, true );
					$payment_status      = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_status' . $site, true );
					$payment_gateway     = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_payment_gateway' . $site, true );
					$price               = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_price' . $site, true );
					$expires             = get_user_meta( $user->ID, '_issuem_leaky_paywall_' . $mode . '_expires' . $site, true );
					$subscriber_notes    = get_user_meta( $user->ID, '_leaky_paywall_subscriber_notes', true );

					if ( '0000-00-00 00:00:00' === $expires ) {
						$expires = '';
					} else {
						$expires = mysql2date( $date_format, $expires, false );
					}

					?>
						<form id="leaky-paywall-susbcriber-edit" name="leaky-paywall-subscriber-edit" method="post">
							<div style="display: table">
								<p><label for="leaky-paywall-subscriber-login" style="display:table-cell"><?php esc_html_e( 'Username (required)', 'leaky-paywall' ); ?></label><input id="leaky-paywall-subscriber-login" class="regular-text" type="text" value="<?php echo esc_attr( $login ); ?>" name="leaky-paywall-subscriber-login" /></p><input id="leaky-paywall-subscriber-original-login" type="hidden" value="<?php echo esc_attr( $login ); ?>" name="leaky-paywall-subscriber-original-login" /></p>
								<p><label for="leaky-paywall-subscriber-email" style="display:table-cell"><?php esc_html_e( 'Email Address (required)', 'leaky-paywall' ); ?></label><input id="leaky-paywall-subscriber-email" class="regular-text" type="text" value="<?php echo esc_attr( $email ); ?>" placeholder="support@zeen101.com" name="leaky-paywall-subscriber-email" /></p><input id="leaky-paywall-subscriber-original-email" type="hidden" value="<?php echo esc_attr( $email ); ?>" name="leaky-paywall-subscriber-original-email" /></p>
								<p><label for="leaky-paywall-subscriber-price" style="display:table-cell"><?php esc_html_e( 'Price Paid', 'leaky-paywall' ); ?></label><input id="leaky-paywall-subscriber-price" class="regular-text" type="text" value="<?php echo esc_attr( $price ); ?>" placeholder="0.00" name="leaky-paywall-subscriber-price" /></p>
								<p>
									<label for="leaky-paywall-subscriber-expires" style="display:table-cell"><?php esc_html_e( 'Expires', 'leaky-paywall' ); ?></label><input id="leaky-paywall-subscriber-expires" class="regular-text datepicker" type="text" value="<?php echo esc_attr( $expires ); ?>" placeholder="<?php echo esc_attr( gmdate( $date_format, time() ) ); ?>" name="leaky-paywall-subscriber-expires" autocomplete="off" />
									<input type="hidden" name="date_format" value="<?php echo esc_attr( $jquery_date_format ); ?>" />
									<br><span style="color: #999;"><?php esc_html_e( 'Enter 0 for never expires', 'leaky-paywall' ); ?></span>
								</p>
								<p>
									<label for="leaky-paywall-subscriber-level-id" style="display:table-cell"><?php esc_html_e( 'Subscription Level', 'leaky-paywall' ); ?></label>
									<select name="leaky-paywall-subscriber-level-id">
									<?php
									foreach ( $settings['levels'] as $key => $level ) {
										if ( ! $level['label'] ) {
											continue;
										}
										echo '<option value="' . esc_attr( $key ) . '" ' . selected( $key, $subscriber_level_id, true ) . '>' . esc_html( stripslashes( $level['label'] ) );
										echo isset($level['deleted']) && $level['deleted'] == 1 ? '(deleted)' : '';
										echo '</option>';
									}
									?>
									</select>
								</p>
								<p>
									<label for="leaky-paywall-subscriber-status" style="display:table-cell"><?php esc_html_e( 'Payment Status', 'leaky-paywall' ); ?></label>
									<select name="leaky-paywall-subscriber-status">
										<option value="active" <?php selected( 'active', $payment_status ); ?>><?php esc_html_e( 'Active', 'leaky-paywall' ); ?></option>
										<option value="pending_cancel" <?php selected( 'pending_cancel', $payment_status ); ?>><?php esc_html_e( 'Pending Cancel', 'leaky-paywall' ); ?></option>
										<option value="trial" <?php selected( 'trial', $payment_status ); ?>><?php esc_html_e( 'Trial', 'leaky-paywall' ); ?></option>
										<option value="past_due" <?php selected( 'past_due', $payment_status ); ?>><?php esc_html_e( 'Past Due', 'leaky-paywall' ); ?></option>
										<option value="canceled" <?php selected( 'canceled', $payment_status ); ?>><?php esc_html_e( 'Canceled', 'leaky-paywall' ); ?></option>
										<option value="expired" <?php selected( 'expired', $payment_status ); ?>><?php esc_html_e( 'Expired', 'leaky-paywall' ); ?></option>
										<option value="deactivated" <?php selected( 'deactivated', $payment_status ); ?>><?php esc_html_e( 'Deactivated', 'leaky-paywall' ); ?></option>
									</select>
								</p>
								<p>
									<label for="leaky-paywall-subscriber-payment-gateway" style="display:table-cell"><?php esc_html_e( 'Payment Method', 'leaky-paywall' ); ?></label>
									<?php $payment_gateways = leaky_paywall_payment_gateways(); ?>
									<select name="leaky-paywall-subscriber-payment-gateway">
										<?php
										foreach ( $payment_gateways as $key => $gateway ) {
											echo '<option value="' . esc_attr( $key ) . '" ' . selected( $key, $payment_gateway, false ) . '>' . esc_html( $gateway ) . '</option>';
										}
										?>
									</select>
								</p>
								<p>
									<label for="leaky-paywall-subscriber-id" style="display:table-cell"><?php esc_html_e( 'Subscriber ID', 'leaky-paywall' ); ?></label><input id="leaky-paywall-subscriber-id" class="regular-text" type="text" value="<?php echo esc_attr( $subscriber_id ); ?>" name="leaky-paywall-subscriber-id" />
								</p>
								<p>
									<label for="leaky-paywall-plan" style="display:table-cell"><?php esc_html_e( 'Plan', 'leaky-paywall' ); ?></label><input id="leaky-paywall-plan" class="regular-text" type="text" value="<?php echo esc_attr( $plan ); ?>" name="leaky-paywall-plan" />
									<br><span style="color: #999;"><?php esc_html_e( 'Leave empty for Non-Recurring', 'leaky-paywall' ); ?></span>
								</p>
								<p>
									<label for="leaky-paywall-subscriber-notes" style="display:table-cell"><?php esc_html_e( 'Subscriber Notes', 'leaky-paywall' ); ?></label>
									<textarea id="leaky-paywall-subscriber-notes" class="regular-text" name="leaky-paywall-subscriber-notes"><?php echo esc_html( $subscriber_notes ); ?></textarea>
								</p>
								<?php do_action( 'update_leaky_paywall_subscriber_form', $user->ID ); ?>
							</div>
							<?php submit_button( 'Update Subscriber' ); ?>
							<p>
								<a href="<?php echo esc_url( remove_query_arg( 'edit' ) ); ?>"><?php esc_html_e( 'Cancel', 'leaky-paywall' ); ?></a>
							</p>
							<?php wp_nonce_field( 'edit_subscriber', 'leaky_paywall_edit_subscriber' ); ?>
						</form>
					<?php } else { ?>
						<form id="leaky-paywall-susbcriber-add" name="leaky-paywall-subscriber-add" method="post">
							<div style="display: table">
								<p><label for="leaky-paywall-subscriber-login" style="display:table-cell"><?php esc_html_e( 'Username (required)', 'leaky-paywall' ); ?></label><input id="leaky-paywall-subscriber-login" class="regular-text" type="text" value="" name="leaky-paywall-subscriber-login" /></p>
								<p><label for="leaky-paywall-subscriber-email" style="display:table-cell"><?php esc_html_e( 'Email Address (required)', 'leaky-paywall' ); ?></label><input id="leaky-paywall-subscriber-email" class="regular-text" type="text" value="" placeholder="support@zeen101.com" name="leaky-paywall-subscriber-email" /></p>
								<p><label for="leaky-paywall-subscriber-price" style="display:table-cell"><?php esc_html_e( 'Price Paid', 'leaky-paywall' ); ?></label><input id="leaky-paywall-subscriber-price" class="regular-text" type="text" value="" placeholder="0.00" name="leaky-paywall-subscriber-price" /></p>
								<p>
									<label for="leaky-paywall-subscriber-expires" style="display:table-cell"><?php esc_html_e( 'Expires', 'leaky-paywall' ); ?></label><input id="leaky-paywall-subscriber-expires" class="regular-text datepicker" type="text" value="" placeholder="<?php echo esc_attr( gmdate( $date_format, time() ) ); ?>" name="leaky-paywall-subscriber-expires" autocomplete="off" />
									<input type="hidden" name="date_format" value="<?php echo esc_attr( $jquery_date_format ); ?>" />
									<br><span style="color: #999;"><?php esc_html_e( 'Enter 0 for never expires', 'leaky-paywall' ); ?></span>
								</p>
								<p>
									<label for="leaky-paywall-subscriber-level-id" style="display:table-cell"><?php esc_html_e( 'Subscription Level', 'leaky-paywall' ); ?></label>
									<select name="leaky-paywall-subscriber-level-id">
										<?php
										foreach ( $settings['levels'] as $key => $level ) {
											if ( ! $level['label'] ) {
												continue;
											}
											if (isset($level['deleted']) ) {
												continue;
											}
											echo '<option value="' . esc_attr( $key ) . '">' . esc_html( stripslashes( $level['label'] ) );
											echo isset( $level['deleted'] ) && $level['deleted'] == 1 ? '(deleted)' : '';
											echo '</option>';
										}
										?>
									</select>
								</p>
								<p>
									<label for="leaky-paywall-subscriber-status" style="display:table-cell"><?php esc_html_e( 'Payment Status', 'leaky-paywall' ); ?></label>
									<select name="leaky-paywall-subscriber-status">
										<option value="active"><?php esc_html_e( 'Active', 'leaky-paywall' ); ?></option>
										<option value="pending_cancel"><?php esc_html_e( 'Pending Cancel', 'leaky-paywall' ); ?></option>
										<option value="trial"><?php esc_html_e( 'Trial', 'leaky-paywall' ); ?></option>
										<option value="past_due"><?php esc_html_e( 'Past Due', 'leaky-paywall' ); ?></option>
										<option value="canceled"><?php esc_html_e( 'Canceled', 'leaky-paywall' ); ?></option>
										<option value="expired"><?php esc_html_e( 'Expired', 'leaky-paywall' ); ?></option>
										<option value="deactivated"><?php esc_html_e( 'Deactivated', 'leaky-paywall' ); ?></option>
									</select>
								</p>
								<p>
									<label for="leaky-paywall-subscriber-payment-gateway" style="display:table-cell"><?php esc_html_e( 'Payment Method', 'leaky-paywall' ); ?></label>
									<?php $payment_gateways = leaky_paywall_payment_gateways(); ?>
									<select name="leaky-paywall-subscriber-payment-gateway">
										<?php
										foreach ( $payment_gateways as $key => $gateway ) {
											echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $gateway ) . '</option>';
										}
										?>
									</select>
								</p>
								<p>
									<label for="leaky-paywall-subscriber-id" style="display:table-cell"><?php esc_html_e( 'Subscriber ID', 'leaky-paywall' ); ?></label><input id="leaky-paywall-subscriber-id" class="regular-text" type="text" value="" name="leaky-paywall-subscriber-id" />
								</p>
								<?php do_action( 'add_leaky_paywall_subscriber_form' ); ?>
							</div>
							<?php submit_button( 'Add New Subscriber' ); ?>
							<?php wp_nonce_field( 'add_new_subscriber', 'leaky_paywall_add_subscriber' ); ?>
						</form>

						<?php do_action( 'leaky_paywall_after_new_subscriber_form' ); ?>

					<?php } ?>
					<br class="clear">
				</div>

				<!-- Forms are NOT created automatically, so you need to wrap the table in one to use features like bulk actions -->
				<form id="leaky-paywall-subscribers" method="get">
					<!-- For plugins, we also need to ensure that the form posts back to our current page -->
					<input type="hidden" name="page" value="<?php echo isset( $_GET['page'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_GET['page'] ) ) ) : ''; ?>" />
					<!-- Now we can render the completed list table -->
					<div class="tablenav top">
						<?php $subscriber_table->user_views(); ?>
						<?php $subscriber_table->search_box( __( 'Search Subscribers', 'leaky-paywall' ), 'leaky-paywall' ); ?>
					</div>
					<?php $subscriber_table->display(); ?>
				</form>

			</div>
			<?php

	}

	/**
	 * Outputs the Leaky Paywall Add Ons page
	 *
	 * @since 3.1.3
	 */
	public function insights_page() {
		?>
			<div id="lp-wit-app">

				<div class="wrap">

					<app-stats></app-stats>

				</div>

			</div>
		<?php

	}

	/**
	 * Display admin notice when the standalone Multiple Levels plugin is still active.
	 */
	public function multiple_levels_deactivation_notice() {
		if ( is_plugin_active( 'leaky-paywall-multiple-levels/leaky-paywall-multiple-levels.php' ) ) {
			echo '<div class="notice notice-info is-dismissible">';
			echo '<p><strong>Leaky Paywall:</strong> Multiple Levels is now built into Leaky Paywall. You can safely deactivate and delete the <em>Leaky Paywall - Multiple Levels</em> plugin.</p>';
			echo '</div>';
		}
	}

	/**
	 * Display admin notice when the standalone Reporting Tool plugin is still active.
	 */
	public function reporting_tool_deactivation_notice() {
		if ( is_plugin_active( 'leaky-paywall-reporting-tool/leaky-paywall-reporting-tool.php' ) ) {
			echo '<div class="notice notice-warning is-dismissible">';
			echo '<p><strong>Leaky Paywall:</strong> The Reporting Tool is now built into Leaky Paywall under <strong>Tools &gt; Export</strong>. Please deactivate and delete the <em>Leaky Paywall - Reporting Tool</em> plugin. Its own export downloads no longer work, because the folder it saved them to is now closed to direct access.</p>';
			echo '</div>';
		}
	}

	/**
	 * Remove the old Reporting Tool submenu when the plugin is still active.
	 */
	public function suppress_legacy_reporting_tool_menu() {
		if ( is_plugin_active( 'leaky-paywall-reporting-tool/leaky-paywall-reporting-tool.php' ) ) {
			remove_submenu_page( 'issuem-leaky-paywall', 'reporting-tool' );
		}
	}

	/**
	 * Display admin notice when the standalone Bulk Import plugin is still active.
	 */
	public function bulk_import_deactivation_notice() {
		if ( is_plugin_active( 'leaky-paywall-bulk-import-subscribers/leaky-paywall-bulk-import-subscribers.php' ) ) {
			echo '<div class="notice notice-info is-dismissible">';
			echo '<p><strong>Leaky Paywall:</strong> Bulk Import is now built into Leaky Paywall under <strong>Tools &gt; Import</strong>. You can safely deactivate and delete the <em>Leaky Paywall - Bulk Import Subscribers</em> plugin.</p>';
			echo '</div>';
		}
	}

	/**
	 * Remove the old Bulk Import submenu when the plugin is still active.
	 */
	public function suppress_legacy_bulk_import_menu() {
		if ( is_plugin_active( 'leaky-paywall-bulk-import-subscribers/leaky-paywall-bulk-import-subscribers.php' ) ) {
			remove_submenu_page( 'issuem-leaky-paywall', 'lp-bulk-import' );
		}
	}

	/**
	 * Outputs the Leaky Paywall Add Ons page
	 *
	 * @since 3.1.3
	 */
	public function upgrade_page() {
		?>
			<div id="leaky-paywall-upgrade-page-wrapper">
				<div class="lp-upgrade-header">
					<img src="<?php echo esc_url( LEAKY_PAYWALL_URL ) . '/images/leaky-paywall-logo.png'; ?>" width="200" alt="Leaky Paywall">
				</div>
				<div class="lp-upgrade-card">
					<h2><?php esc_html_e( 'Upgrade to Leaky Paywall Pro', 'leaky-paywall' ); ?></h2>
					<p class="lp-upgrade-tagline">
						<?php esc_html_e( 'Gain access to our proven subscription building system and 40+ Leaky Paywall extensions when you upgrade.', 'leaky-paywall' ); ?>
					</p>
					<ul>
						<li><?php esc_html_e( 'Personal setup meeting and priority support', 'leaky-paywall' ); ?></li>
						<li><?php esc_html_e( 'One-on-one strategic support meeting', 'leaky-paywall' ); ?></li>
						<li><?php esc_html_e( 'Free-to-paid subscription plans, donations, pay per article, timewall, and flipbook access', 'leaky-paywall' ); ?></li>
						<li><?php esc_html_e( 'Add smart on-site subscriber level targeting for your promotions', 'leaky-paywall' ); ?></li>
						<li><?php esc_html_e( 'Group and corporate access plans', 'leaky-paywall' ); ?></li>
						<li><?php esc_html_e( 'Paywall hardening to stop incognito browsing', 'leaky-paywall' ); ?></li>
						<li><?php esc_html_e( 'Integrations with CRMs, circulation software, and payment gateways', 'leaky-paywall' ); ?></li>
						<li><?php esc_html_e( 'Sell single purchase access to multiple websites', 'leaky-paywall' ); ?></li>
					</ul>
					<p>
						<a class="lp-upgrade-button" target="_blank" href="https://leakypaywall.com/upgrade-to-leaky-paywall-pro/?utm_medium=plugin&utm_source=upgrade&utm_campaign=settings"><?php esc_html_e( 'Upgrade Now', 'leaky-paywall' ); ?></a>
					</p>
				</div>
			</div>

			<?php

	}

	/**
	 * Display paypal setup notice in WP admin
	 */
	public function paypal_standard_secure_notice() {
		if ( current_user_can( 'manage_options' ) ) {
			?>
				<div id="missing-paypal-settings" class="update-nag notice">
				<?php
				$settings_link = esc_url(
					add_query_arg(
						array(
							'page' => 'issuem-leaky-paywall',
							'tab'  => 'payments',
						),
						admin_url( 'admin.php' )
					)
				);
				/* Translators: %s - url for settings */
				printf( esc_attr__( 'Please complete your PayPal setup for Leaky Paywall. %s.', 'leaky-paywall' ), '<a class="btn" href="' . esc_url( $settings_link ) . '">' . esc_html__( 'Complete Your Setup Now', 'leaky-paywall' ) . '</a>' );
				?>
				</div>
				<?php
		}
	}


	/**
	 * Displays latest RSS item from Zeen101.com on Subscriber page
	 *
	 * @since 1.0.0
	 */
	public function display_zeen101_dot_com_leaky_rss_item() {
		$current_user = wp_get_current_user();

		$hide = get_user_meta( $current_user->ID, 'leaky_paywall_rss_item_notice_link', true );

		if ( 1 === $hide ) {
			return;
		}

		$last_rss_item = get_option( 'last_zeen101_dot_com_leaky_rss_item', true );

		if ( $last_rss_item ) {
			echo '<div class="notice notice-success">';
			echo wp_kses_post( $last_rss_item );
			echo '<p><a href="#" class="lp-notice-link" data-notice="rss_item" data-type="dismiss">' . esc_html__( 'Dismiss', 'leaky-paywall' ) . '</a></p>';
			echo '</div>';
		}
	}

	/**
	 * Process ajax calls for notice links
	 *
	 * @since 2.0.3
	 */
	public function ajax_process_notice_link() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_key( $_POST['nonce'] ) : '';

		if ( ! wp_verify_nonce( $nonce, 'leaky-paywall-notice-nonce' ) ) {
			die( 'Busted!' );
		}

		$current_user = wp_get_current_user();

		update_user_meta( $current_user->ID, 'leaky_paywall_rss_item_notice_link', 1 );

		exit;
	}

	public function ajax_add_subscriber() {
		$admin_subscriber = new Leaky_Paywall_Admin_Subscriber();
		$admin_subscriber->ajax_add_subscriber();
	}

	/**
	 * Sanitize level settings
	 *
	 * @param array $levels The levels to sanitize.
	 * @return array
	 */
	public function sanitize_levels( $levels ) {
		$text_fields     = array( 'label', 'deleted', 'price', 'subscription_length_type', 'interval_count', 'interval', 'hide_subscribe_card' );
		$textarea_fields = array( 'description', 'registration_form_description' );

		foreach ( $levels as $i => $level ) {

			foreach ( $level as $key => $value ) {

				if ( in_array( $key, $text_fields ) ) {
					$levels[ $i ][ $key ] = sanitize_text_field( wp_unslash( $value ) );
				}

				if ( in_array( $key, $textarea_fields ) ) {
					$levels[ $i ][ $key ] = wp_kses_post( wp_unslash( $value ) );
				}

				if ( 'post_types' == $key ) {
					$levels[ $i ][ $key ] = $this->sanitize_level_post_types( $value );
				}
			}
		}

		return $levels;
	}

	/**
	 * Sanitize level post types
	 *
	 * @param array $post_types The post types to sanitize.
	 */
	public function sanitize_level_post_types( $post_types ) {
		foreach ( $post_types as $i => $rules ) {
			foreach ( $rules as $key => $rule ) {
				$post_types[ $i ][ $key ] = sanitize_text_field( $rule );
			}
		}

		return $post_types;
	}

	/**
	 * Sanitize restriction settings
	 *
	 * @param array $restrictions restrictions settings.
	 * @return array
	 */
	public function sanitize_restrictions( $restrictions ) {
		foreach ( $restrictions as $i => $restriction ) {

			foreach ( $restriction as $key => $value ) {

				$restrictions[ $i ] [ $key ] = array_map( 'sanitize_text_field', $value );

			}
		}

		return $restrictions;
	}
}
