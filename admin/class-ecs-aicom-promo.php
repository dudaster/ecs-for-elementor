<?php
/**
 * AICOM promotion.
 *
 * A dismissible admin notice on the Dashboard, Plugins and ECS License screens,
 * and a banner at the top of ECS → Modules. Both are shown only to users who can
 * install plugins, and never once AICOM is active.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ECS_AICOM_Promo {

	const PLUGIN_FILE  = 'aicom/aicom.php';
	const SLUG         = 'aicom';
	const DISMISS_META = 'ecs_aicom_notice_dismissed';
	const DISMISS_ARG  = 'ecs_aicom_dismiss';

	/** Screens where the admin notice may appear (the Modules page shows the banner instead). */
	const NOTICE_SCREENS = [ 'dashboard', 'dashboard-network', 'plugins', 'plugins-network', 'ecs_page_ecs-license' ];

	const BANNER_SCREEN = 'toplevel_page_ecs-modules';

	public function __construct() {
		add_action( 'admin_init', [ $this, 'handle_dismiss' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'admin_notices', [ $this, 'render_notice' ] );
		add_action( 'network_admin_notices', [ $this, 'render_notice' ] );
	}

	/**
	 * Whether the promotion may be shown to the current user at all.
	 */
	public static function is_eligible(): bool {
		if ( ! current_user_can( 'install_plugins' ) ) {
			return false;
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return ! is_plugin_active( self::PLUGIN_FILE );
	}

	/**
	 * Call to action: activate AICOM when it is installed, otherwise open its
	 * WordPress.org details in the standard plugin modal, which has the Install button.
	 *
	 * @return array{url: string, modal: bool}
	 */
	public static function get_cta(): array {
		if ( file_exists( WP_PLUGIN_DIR . '/' . self::PLUGIN_FILE ) ) {
			return [
				'url'   => wp_nonce_url(
					self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( self::PLUGIN_FILE ) ),
					'activate-plugin_' . self::PLUGIN_FILE
				),
				'modal' => false,
			];
		}

		$install_base = is_multisite() ? network_admin_url( 'plugin-install.php' ) : admin_url( 'plugin-install.php' );

		return [
			'url'   => add_query_arg(
				[
					'tab'       => 'plugin-information',
					'plugin'    => self::SLUG,
					'TB_iframe' => 'true',
					'width'     => 772,
					'height'    => 700,
				],
				$install_base
			),
			'modal' => true,
		];
	}

	private static function current_screen_id(): string {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen ? $screen->id : '';
	}

	private static function notice_dismissed(): bool {
		return (bool) get_user_meta( get_current_user_id(), self::DISMISS_META, true );
	}

	public function handle_dismiss(): void {
		if ( empty( $_GET[ self::DISMISS_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below.
			return;
		}
		check_admin_referer( 'ecs_aicom_dismiss' );
		update_user_meta( get_current_user_id(), self::DISMISS_META, 1 );
		wp_safe_redirect( remove_query_arg( [ self::DISMISS_ARG, '_wpnonce' ] ) );
		exit;
	}

	public function enqueue_assets(): void {
		$screen_id = self::current_screen_id();
		$notice    = in_array( $screen_id, self::NOTICE_SCREENS, true ) && ! self::notice_dismissed();

		if ( ! ( $notice || self::BANNER_SCREEN === $screen_id ) || ! self::is_eligible() ) {
			return;
		}

		wp_enqueue_style(
			'ecs-aicom-promo',
			ecs_asset_url( ECS_URL . 'assets/admin/css/ecs-aicom-promo.css', ECS_PATH . 'assets/admin/css/ecs-aicom-promo.css' ),
			[],
			ECS_VERSION
		);

		if ( self::get_cta()['modal'] ) {
			add_thickbox();
			wp_enqueue_script( 'plugin-install' );
		}
	}

	private static function cta_link( string $classes ): void {
		$cta = self::get_cta();
		if ( $cta['modal'] ) {
			$classes .= ' thickbox open-plugin-details-modal';
		}
		printf(
			'<a href="%1$s" class="%2$s">%3$s</a>',
			esc_url( $cta['url'] ),
			esc_attr( $classes ),
			esc_html__( 'Connect Your AI', 'ele-custom-skin' )
		);
	}

	/**
	 * Example requests, shown as prompt chips.
	 */
	private static function render_prompts(): void {
		$prompts = [
			__( 'Redesign my homepage.', 'ele-custom-skin' ),
			__( 'Update all my product descriptions.', 'ele-custom-skin' ),
			__( 'Create a new Elementor template.', 'ele-custom-skin' ),
		];
		echo '<ul class="ecs-aicom-prompts">';
		foreach ( $prompts as $prompt ) {
			printf( '<li>&ldquo;%s&rdquo;</li>', esc_html( $prompt ) );
		}
		echo '</ul>';
	}

	public function render_notice(): void {
		if ( ! in_array( self::current_screen_id(), self::NOTICE_SCREENS, true ) || self::notice_dismissed() || ! self::is_eligible() ) {
			return;
		}

		$dismiss_url = wp_nonce_url( add_query_arg( self::DISMISS_ARG, '1' ), 'ecs_aicom_dismiss' );
		?>
		<div class="notice notice-info ecs-aicom-notice">
			<img class="ecs-aicom-notice__icon" src="<?php echo esc_url( ECS_URL . 'assets/images/aicom-icon.svg' ); ?>" width="40" height="40" alt="">
			<div class="ecs-aicom-notice__body">
				<p class="ecs-aicom-notice__title"><?php esc_html_e( 'Talk to WordPress. Let your AI do the work. Undo anytime.', 'ele-custom-skin' ); ?></p>
				<p><?php esc_html_e( 'Connect the AI assistant you already use to WordPress with AICOM and simply ask:', 'ele-custom-skin' ); ?></p>
				<?php self::render_prompts(); ?>
				<p><?php esc_html_e( 'Let your AI work with confidence. Review and undo its changes anytime.', 'ele-custom-skin' ); ?></p>
				<p class="ecs-aicom-notice__meta"><?php esc_html_e( 'Free and open source. No account or subscription needed. From the creator of Ele Custom Skin.', 'ele-custom-skin' ); ?></p>
				<p class="ecs-aicom-notice__actions">
					<?php self::cta_link( 'button button-primary' ); ?>
					<a href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'No thanks', 'ele-custom-skin' ); ?></a>
				</p>
			</div>
			<a href="<?php echo esc_url( $dismiss_url ); ?>" class="notice-dismiss"><span class="screen-reader-text"><?php esc_html_e( 'Dismiss this notice.', 'ele-custom-skin' ); ?></span></a>
		</div>
		<?php
	}

	/**
	 * Banner at the top of ECS → Modules. Called from the page view.
	 */
	public static function render_banner(): void {
		if ( ! self::is_eligible() ) {
			return;
		}
		?>
		<div class="ecs-aicom-banner">
			<img class="ecs-aicom-banner__icon" src="<?php echo esc_url( ECS_URL . 'assets/images/aicom-icon.svg' ); ?>" width="56" height="56" alt="">
			<div class="ecs-aicom-banner__body">
				<span class="ecs-aicom-banner__eyebrow"><?php esc_html_e( 'From the creator of Ele Custom Skin', 'ele-custom-skin' ); ?></span>
				<h2 class="ecs-aicom-banner__title"><?php esc_html_e( 'Talk to WordPress. Let your AI do the work. Undo anytime.', 'ele-custom-skin' ); ?></h2>
				<p class="ecs-aicom-banner__text"><?php esc_html_e( 'Connect the AI assistant you already use to WordPress with AICOM and simply ask:', 'ele-custom-skin' ); ?></p>
				<?php self::render_prompts(); ?>
				<p class="ecs-aicom-banner__text"><?php esc_html_e( 'Let your AI work with confidence. Review and undo its changes anytime. Free and open source. No account or subscription needed.', 'ele-custom-skin' ); ?></p>
			</div>
			<?php self::cta_link( 'button ecs-aicom-banner__cta' ); ?>
		</div>
		<?php
	}
}
