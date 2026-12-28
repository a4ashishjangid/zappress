<?php
// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin Screen Enqueuer and Menu Registrar
 */
class ZapPress_Admin {

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', [ $this, 'register_menu_pages' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'admin_notices', [ $this, 'decryption_notice' ] );
		add_action( 'admin_head', [ $this, 'render_menu_icon_styles' ] );
	}

	/**
	 * Keep the custom ZapPress admin menu icon crisp at 20x20 inside WordPress's sidebar.
	 */
	public function render_menu_icon_styles() {
		echo '<style>#adminmenu .toplevel_page_zappress-platform .wp-menu-image img{width:20px;height:20px;padding-top:7px;opacity:.92;}</style>';
	}

	/**
	 * Warn admins when stored API credentials could not be decrypted.
	 */
	public function decryption_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! get_transient( 'zappress_decrypt_failed' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'ZapPress could not decrypt some saved API credentials. This usually means the security keys in wp-config.php changed. Re-enter the affected credentials under ZapPress > API Credentials.', 'zappress' ) . '</p></div>';
	}

	/**
	 * Register sidebar admin menus.
	 */
	public function register_menu_pages() {
		$capability = 'manage_options';

		// Crisp vector SVG of the ZapPress symbol cropped tightly to the icon bounds for 20x20 WP sidebar rendering.
		$menu_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="6 16 188 168" width="20" height="20">'
			. '<g stroke="#38BDF8" stroke-width="3.5" stroke-opacity="0.7" stroke-linecap="round">'
			. '<line x1="79" y1="64" x2="63" y2="36"/><line x1="121" y1="64" x2="137" y2="36"/>'
			. '<line x1="142" y1="100" x2="174" y2="100"/><line x1="121" y1="136" x2="137" y2="164"/>'
			. '<line x1="79" y1="136" x2="63" y2="164"/><line x1="58" y1="100" x2="26" y2="100"/>'
			. '</g>'
			. '<circle cx="100" cy="100" r="42" fill="#21759B" stroke="#FFFFFF" stroke-width="3"/>'
			. '<g transform="translate(70, 70) scale(2.5)"><path fill="#FFFFFF" d="M12 2C6.486 2 2 6.486 2 12s4.486 10 10 10 10-4.486 10-10S17.514 2 12 2zm-8.49 10c0-1.267.289-2.467.798-3.541l4.397 12.044C5.639 19.018 3.51 15.76 3.51 12zM12 20.49c-.85 0-1.669-.13-2.441-.367l2.593-7.533 2.656 7.277c.018.043.04.082.064.119-.904.324-1.874.504-2.872.504zm1.163-12.487c.521-.027.99-.082.99-.082.466-.055.411-.74-.055-.713 0 0-1.402.11-2.307.11-.85 0-2.28-.11-2.28-.11-.466-.027-.521.685-.055.713 0 0 .442.055.908.082l1.348 3.694-1.894 5.68-3.151-9.374c.521-.027.99-.082.99-.082.466-.055.411-.74-.055-.713 0 0-1.402.11-2.307.11-.162 0-.353-.004-.555-.011C6.453 5.041 9.035 3.51 12 3.51c2.212 0 4.225.847 5.736 2.233-.037-.002-.072-.007-.11-.007-.85 0-1.453.74-1.453 1.535 0 .713.411 1.316.85 2.029.329.576.713 1.316.713 2.385 0 .74-.284 1.6-.658 2.796l-.862 2.881-3.053-9.359zm4.962 10.677l2.634-7.613c.493-1.234.658-2.221.658-3.098 0-.318-.021-.614-.058-.891.681 1.249 1.073 2.677 1.073 4.202 0 3.214-1.787 6.008-4.307 7.4z"/></g>'
			. '<circle cx="63" cy="36" r="18" fill="#FFFFFF"/><circle cx="63" cy="36" r="11" fill="#7F54B3"/>'
			. '<circle cx="137" cy="36" r="18" fill="#FFFFFF"/><circle cx="137" cy="36" r="11" fill="#10A37F"/>'
			. '<circle cx="174" cy="100" r="18" fill="#FFFFFF"/><circle cx="174" cy="100" r="11" fill="#0F9D58"/>'
			. '<circle cx="137" cy="164" r="18" fill="#FFFFFF"/><circle cx="137" cy="164" r="11" fill="#E01E5A"/>'
			. '<circle cx="63" cy="164" r="18" fill="#FFFFFF"/><circle cx="63" cy="164" r="11" fill="#FF7A59"/>'
			. '<circle cx="26" cy="100" r="18" fill="#FFFFFF"/><circle cx="26" cy="100" r="11" fill="#25D366"/>'
			. '</svg>';

		// Main Parent Page
		add_menu_page(
			__( 'ZapPress Automation', 'zappress' ),
			__( 'ZapPress', 'zappress' ),
			$capability,
			'zappress-platform',
			[ $this, 'render_admin_page' ],
			'data:image/svg+xml;base64,' . base64_encode( $menu_svg ),
			58
		);

		// Submenus mapping directly to the React Router tabs
		$subpages = [
			'dashboard'   => __( 'Dashboard', 'zappress' ),
			'workflows'   => __( 'Workflows', 'zappress' ),
			'templates'   => __( 'Templates', 'zappress' ),
			'connections' => __( 'API Credentials', 'zappress' ),
			'logs'        => __( 'Logs', 'zappress' ),
			'settings'    => __( 'Settings', 'zappress' ),
			'help'        => __( 'Help', 'zappress' ),
		];

		foreach ( $subpages as $tab => $title ) {
			add_submenu_page(
				'zappress-platform',
				$title,
				$title,
				$capability,
				'zappress-platform&tab=' . $tab,
				[ $this, 'render_admin_page' ]
			);
		}

		// Remove the auto-created duplicate parent submenu (must run after the submenus exist).
		remove_submenu_page( 'zappress-platform', 'zappress-platform' );
	}

	/**
	 * HTML Wrapper node for React SPA mount.
	 */
	public function render_admin_page() {
		echo '<div id="zappress-admin-root" class="zappress-admin-wrap"></div>';
	}

	/**
	 * Enqueue frontend compiled bundle files.
	 */
	public function enqueue_assets( $hook ) {
		// Only enqueue on our plugin pages
		if ( strpos( $hook, 'zappress-platform' ) === false ) {
			return;
		}

		$js_path  = ZAPPRESS_PLUGIN_DIR . 'admin/build/index.js';
		$css_path = ZAPPRESS_PLUGIN_DIR . 'admin/build/index.css';
		$js_ver   = file_exists( $js_path ) ? (string) filemtime( $js_path ) : ZAPPRESS_VERSION;
		$css_ver  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : ZAPPRESS_VERSION;

		// Inject React resources
		wp_enqueue_script(
			'zappress-admin-js',
			ZAPPRESS_PLUGIN_URL . 'admin/build/index.js',
			[ 'wp-element', 'wp-api-fetch' ],
			$js_ver,
			true
		);

		// Localize REST variables and current tab context
		$current_tab = isset( $_GET['tab'] ) ? sanitize_text_field( $_GET['tab'] ) : 'dashboard';
		wp_localize_script( 'zappress-admin-js', 'zapPressSettings', [
			'root'        => esc_url_raw( rest_url() ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'current_tab' => $current_tab,
			'admin_url'   => admin_url(),
			'plugin_url'  => esc_url_raw( ZAPPRESS_PLUGIN_URL ),
			'version'     => ZAPPRESS_VERSION,
		] );

		wp_enqueue_style(
			'zappress-admin-css',
			ZAPPRESS_PLUGIN_URL . 'admin/build/index.css',
			[],
			$css_ver
		);
	}
}
