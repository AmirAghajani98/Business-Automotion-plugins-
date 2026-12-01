<?php
/**
 * Unified Admin Dashboard Shell & Router for StorePilot Core.
 *
 * Registers one central WordPress menu, loads RTL assets strictly on StorePilot screens,
 * and hosts both Core pages and registered feature module screens inside one consistent shell.
 *
 * @package StorePilot\Core
 */

declare(strict_types=1);

namespace StorePilot\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Dashboard {

	public const MENU_SLUG = 'storepilot';

	private Core $core;
	private string $page_hook = '';

	public function __construct( Core $core ) {
		$this->core = $core;
	}

	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register single unified WordPress admin menu entry.
	 */
	public function register_menu(): void {
		$this->page_hook = (string) add_menu_page(
			__( 'StorePilot — مدیریت فروشگاه', 'storepilot-core' ),
			__( 'StorePilot', 'storepilot-core' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			'dashicons-store',
			55
		);
	}

	/**
	 * Enqueue dashboard CSS/JS exclusively on StorePilot admin pages.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( '' === $this->page_hook || $hook_suffix !== $this->page_hook ) {
			return;
		}

		wp_enqueue_style(
			'storepilot-core-admin',
			STOREPILOT_CORE_URL . 'admin/assets/css/admin.css',
			array(),
			STOREPILOT_CORE_VERSION
		);

		wp_enqueue_script(
			'storepilot-core-admin',
			STOREPILOT_CORE_URL . 'admin/assets/js/admin.js',
			array(),
			STOREPILOT_CORE_VERSION,
			true
		);

		/**
		 * Notify active modules that StorePilot admin assets are being enqueued so they can
		 * load module-specific scripts exclusively on their active tab.
		 */
		$current_tab    = $this->get_current_tab();
		$current_module = $this->get_current_module_id();
		do_action( 'storepilot_enqueue_module_assets', $current_tab, $current_module );
	}

	public function get_current_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		$allowed = array( 'overview', 'action_center', 'activity', 'settings', 'module' );
		return in_array( $tab, $allowed, true ) ? $tab : 'overview';
	}

	public function get_current_module_id(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['module'] ) ? sanitize_key( wp_unslash( $_GET['module'] ) ) : '';
	}

	/**
	 * Render unified StorePilot RTL SaaS dashboard shell.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'شما دسترسی لازم برای مشاهده این صفحه را ندارید.', 'storepilot-core' ), 403 );
		}

		$tab            = $this->get_current_tab();
		$module_id      = $this->get_current_module_id();
		$modules        = $this->core->get_module_manager()->get_all_modules();
		$summary        = $this->core->get_module_manager()->get_summary_counts();
		$wc_active      = $this->core->is_woocommerce_active();
		$store_name     = $this->core->get_settings()->get_store_name();
		$flash_notice   = Admin_Notices::pop_flash_notice();
		$base_url       = admin_url( 'admin.php?page=' . self::MENU_SLUG );
		$core           = $this->core;
		$ac_stats       = $this->core->action_center()->get_repository()->get_overview_stats();

		?>
		<div class="wrap sp-app" dir="rtl">
			<div class="sp-shell">
				<aside class="sp-sidebar" id="sp-sidebar" aria-label="<?php esc_attr_e( 'ناوبری اصلی داشبورد', 'storepilot-core' ); ?>">
					<div class="sp-brand">
						<span class="sp-brand-mark" aria-hidden="true">SP</span>
						<span class="sp-brand-title">StorePilot</span>
					</div>

					<nav class="sp-nav">
						<div class="sp-nav-group">
							<p class="sp-nav-heading"><?php esc_html_e( 'مدیریت فروشگاه', 'storepilot-core' ); ?></p>
							<a class="sp-nav-link <?php echo 'overview' === $tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( $base_url ); ?>">
								<span><?php esc_html_e( 'نمای کلی', 'storepilot-core' ); ?></span>
							</a>
							<a class="sp-nav-link <?php echo 'action_center' === $tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'tab', 'action_center', $base_url ) ); ?>">
								<span><?php esc_html_e( 'مرکز اقدامات', 'storepilot-core' ); ?></span>
								<?php if ( ! empty( $ac_stats['open_total'] ) ) : ?>
									<span class="sp-nav-meta sp-num"><?php echo esc_html( (string) $ac_stats['open_total'] ); ?></span>
								<?php endif; ?>
							</a>
							<a class="sp-nav-link <?php echo 'activity' === $tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'tab', 'activity', $base_url ) ); ?>">
								<span><?php esc_html_e( 'گزارش رویدادها', 'storepilot-core' ); ?></span>
							</a>
							<a class="sp-nav-link <?php echo 'settings' === $tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'tab', 'settings', $base_url ) ); ?>">
								<span><?php esc_html_e( 'تنظیمات عمومی', 'storepilot-core' ); ?></span>
							</a>
						</div>

						<div class="sp-nav-group">
							<p class="sp-nav-heading"><?php esc_html_e( 'ابزارهای فروشگاه', 'storepilot-core' ); ?></p>
							<?php foreach ( $modules as $mod ) : ?>
								<?php
								$is_current = 'module' === $tab && $module_id === $mod['id'];
								$mod_url    = add_query_arg(
									array(
										'tab'    => 'module',
										'module' => $mod['id'],
									),
									$base_url
								);
								?>
								<a class="sp-nav-link <?php echo $is_current ? 'is-active' : ''; ?>" href="<?php echo esc_url( $mod_url ); ?>">
									<span><?php echo esc_html( (string) $mod['nav_label'] ); ?></span>
									<span class="sp-nav-meta"><?php echo esc_html( (string) $mod['state_label'] ); ?></span>
								</a>
							<?php endforeach; ?>
						</div>
					</nav>
				</aside>

				<div class="sp-workspace">
					<header class="sp-topbar">
						<div class="sp-topbar-start">
							<button type="button" class="sp-mobile-toggle" id="sp-mobile-toggle" aria-expanded="false" aria-controls="sp-sidebar">
								<?php esc_html_e( 'منو', 'storepilot-core' ); ?>
							</button>
							<div class="sp-topbar-heading">
								<h1><?php esc_html_e( 'داشبورد مدیریت فروشگاه', 'storepilot-core' ); ?></h1>
								<span class="sp-topbar-meta">
									<?php echo esc_html( $store_name ); ?>
									&middot;
									<?php
									echo $wc_active
										? esc_html__( 'ووکامرس متصل است', 'storepilot-core' )
										: esc_html__( 'ووکامرس فعال نیست', 'storepilot-core' );
									?>
								</span>
							</div>
						</div>
						<div class="sp-topbar-actions">
							<a class="sp-btn sp-btn-secondary" href="<?php echo esc_url( add_query_arg( 'tab', 'action_center', $base_url ) ); ?>">
								<?php esc_html_e( 'مرکز اقدامات', 'storepilot-core' ); ?>
							</a>
						</div>
					</header>

					<main class="sp-main">
						<?php if ( null !== $flash_notice ) : ?>
							<div class="sp-alert sp-alert-<?php echo esc_attr( $flash_notice['type'] ); ?>" role="status">
								<p><?php echo esc_html( $flash_notice['message'] ); ?></p>
							</div>
						<?php endif; ?>

						<?php if ( ! $wc_active ) : ?>
							<div class="sp-alert sp-alert-warning" role="alert">
								<p>
									<strong><?php esc_html_e( 'ووکامرس شناسایی نشد:', 'storepilot-core' ); ?></strong>
									<?php esc_html_e( 'برای اتصال به سفارش‌ها و موجودی انبار، ابتدا افزونه WooCommerce را نصب و فعال کنید. داشبورد مرکزی همچنان بدون خطا در دسترس است.', 'storepilot-core' ); ?>
								</p>
							</div>
						<?php endif; ?>

						<?php
						if ( 'action_center' === $tab ) {
							require STOREPILOT_CORE_DIR . 'admin/pages/action-center.php';
						} elseif ( 'activity' === $tab ) {
							require STOREPILOT_CORE_DIR . 'admin/pages/activity.php';
						} elseif ( 'settings' === $tab ) {
							require STOREPILOT_CORE_DIR . 'admin/pages/settings.php';
						} elseif ( 'module' === $tab ) {
							$this->render_module_view( $module_id, $modules );
						} else {
							require STOREPILOT_CORE_DIR . 'admin/pages/overview.php';
						}
						?>
					</main>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Safely render a feature module view or a friendly Persian installation/activation state.
	 *
	 * @param string                              $module_id Requested module ID.
	 * @param array<string, array<string, mixed>> $modules   Resolved modules map.
	 */
	private function render_module_view( string $module_id, array $modules ): void {
		if ( ! isset( $modules[ $module_id ] ) ) {
			?>
			<section class="sp-panel sp-empty-panel">
				<h2><?php esc_html_e( 'بخش مورد نظر یافت نشد', 'storepilot-core' ); ?></h2>
				<p><?php esc_html_e( 'این ابزار در فهرست افزونه‌های نصب‌شده وجود ندارد. برای مدیریت ابزارها به نمای کلی بازگردید.', 'storepilot-core' ); ?></p>
				<a class="sp-btn sp-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ); ?>">
					<?php esc_html_e( 'بازگشت به نمای کلی', 'storepilot-core' ); ?>
				</a>
			</section>
			<?php
			return;
		}

		$module     = $modules[ $module_id ];
		$capability = ! empty( $module['capability'] ) ? (string) $module['capability'] : 'manage_options';

		if ( ! current_user_can( $capability ) ) {
			wp_die( esc_html__( 'شما مجوز لازم برای دسترسی به این بخش را ندارید.', 'storepilot-core' ), 403 );
		}

		if ( Module_Manager::STATE_ACTIVE === $module['state'] && is_callable( $module['render_callback'] ) ) {
			try {
				call_user_func( $module['render_callback'], $this->core, $module );
			} catch ( \Throwable $e ) {
				?>
				<section class="sp-panel">
					<h2><?php echo esc_html( (string) $module['name'] ); ?></h2>
					<div class="sp-alert sp-alert-error">
						<p><?php esc_html_e( 'در بارگذاری این بخش خطای غیرمنتظره‌ای رخ داد. سایر بخش‌های فروشگاه بدون مشکل کار می‌کنند.', 'storepilot-core' ); ?></p>
					</div>
				</section>
				<?php
			}
			return;
		}

		// Friendly non-active state (Not Installed, Inactive, Incompatible, or Error).
		?>
		<section class="sp-panel sp-empty-panel">
			<p class="sp-kicker"><?php echo esc_html( (string) $module['state_label'] ); ?></p>
			<h2><?php echo esc_html( (string) $module['name'] ); ?></h2>
			<p><?php echo esc_html( (string) $module['state_message'] ); ?></p>

			<?php if ( Module_Manager::STATE_INACTIVE === $module['state'] ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sp-inline-form">
					<input type="hidden" name="action" value="storepilot_activate_module" />
					<input type="hidden" name="module_id" value="<?php echo esc_attr( (string) $module['id'] ); ?>" />
					<?php wp_nonce_field( 'storepilot_activate_module_' . $module['id'] ); ?>
					<button type="submit" class="sp-btn sp-btn-primary">
						<?php esc_html_e( 'فعال‌سازی افزونه', 'storepilot-core' ); ?>
					</button>
				</form>
			<?php elseif ( Module_Manager::STATE_NOT_INSTALLED === $module['state'] && ! empty( $module['has_package_url'] ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sp-inline-form">
					<input type="hidden" name="action" value="storepilot_install_module" />
					<input type="hidden" name="module_id" value="<?php echo esc_attr( (string) $module['id'] ); ?>" />
					<?php wp_nonce_field( 'storepilot_install_module_' . $module['id'] ); ?>
					<button type="submit" class="sp-btn sp-btn-primary">
						<?php esc_html_e( 'نصب افزونه', 'storepilot-core' ); ?>
					</button>
				</form>
			<?php elseif ( Module_Manager::STATE_NOT_INSTALLED === $module['state'] ) : ?>
				<div class="sp-guide-box">
					<h3><?php esc_html_e( 'راهنمای نصب دستی افزونه', 'storepilot-core' ); ?></h3>
					<ol>
						<li><?php esc_html_e( 'فایل ZIP مربوط به این افزونه را آماده کنید.', 'storepilot-core' ); ?></li>
						<li><?php esc_html_e( 'در پیشخوان وردپرس به مسیر «افزونه‌ها ← افزودن افزونه تازه ← بارگذاری افزونه» بروید.', 'storepilot-core' ); ?></li>
						<li><?php esc_html_e( 'فایل را بارگذاری، نصب و فعال کنید؛ سپس به همین داشبورد بازگردید.', 'storepilot-core' ); ?></li>
					</ol>
					<a class="sp-btn sp-btn-secondary" href="<?php echo esc_url( admin_url( 'plugin-install.php?tab=upload' ) ); ?>">
						<?php esc_html_e( 'رفتن به صفحه بارگذاری افزونه', 'storepilot-core' ); ?>
					</a>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}
}
