<?php
/**
 * Admin screens: Connections, Setup, Status (one screen with tabs).
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Admin {

	const CAP  = 'manage_options';
	const SLUG = 'apss-connections';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu_order' ), 999 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_apss_save_connection', array( __CLASS__, 'save_connection' ) );
		add_action( 'admin_post_apss_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'wp_ajax_apss_test', array( __CLASS__, 'ajax_test' ) );
		add_action( 'wp_ajax_apss_test_post', array( __CLASS__, 'ajax_test_post' ) );
		add_action( 'wp_ajax_apss_meta_find', array( __CLASS__, 'ajax_meta_find' ) );
		add_action( 'wp_ajax_apss_meta_choose', array( __CLASS__, 'ajax_meta_choose' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( APSS_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu() {
		$bad   = current_user_can( self::CAP ) ? APSS_Status::problems() : 0;
		$badge = $bad ? ' <span class="awaiting-mod">' . (int) $bad . '</span>' : '';
		$post  = APSS_Compose::cap();
		add_menu_page( __( 'AxiomSoftware Social', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'AxiomSoftware Social', 'axiomsoftware-autopost-and-share-scheduler' ) . $badge, $post, 'apss-compose', array( 'APSS_Compose', 'page' ), 'dashicons-share-alt', 26 );
		add_submenu_page( 'apss-compose', __( 'Compose', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Compose', 'axiomsoftware-autopost-and-share-scheduler' ), $post, 'apss-compose', array( 'APSS_Compose', 'page' ) );
		add_submenu_page( 'apss-compose', __( 'Queue', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Queue', 'axiomsoftware-autopost-and-share-scheduler' ), $post, 'apss-queue', array( 'APSS_Compose', 'queue_page' ) );
		add_submenu_page( 'apss-compose', __( 'Auto-share', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Auto-share', 'axiomsoftware-autopost-and-share-scheduler' ), self::CAP, 'apss-auto', array( 'APSS_Auto_Admin', 'page' ) );
		add_submenu_page( 'apss-compose', __( 'Hashtags & Placeholders', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Hashtags & Placeholders', 'axiomsoftware-autopost-and-share-scheduler' ), $post, 'apss-tags', array( 'APSS_Tags_Admin', 'page' ) );
		add_submenu_page( 'apss-compose', __( 'Connections', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Connections', 'axiomsoftware-autopost-and-share-scheduler' ), self::CAP, self::SLUG, array( __CLASS__, 'page_connections' ) );
		add_submenu_page( 'apss-compose', __( 'Setup', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Setup', 'axiomsoftware-autopost-and-share-scheduler' ), self::CAP, 'apss-guide', array( __CLASS__, 'page_guide' ) );
		add_submenu_page( 'apss-compose', __( 'Status', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Status', 'axiomsoftware-autopost-and-share-scheduler' ) . $badge, self::CAP, 'apss-status', array( __CLASS__, 'page_status' ) );
		add_submenu_page( 'apss-compose', __( 'Design (AxioStyle)', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Design', 'axiomsoftware-autopost-and-share-scheduler' ), self::CAP, APSS_AxioStyle::PAGE, array( 'APSS_AxioStyle', 'page' ) );
	}

	/** Keep the menu in the same order as the tabs, including tabs added by Pro. */
	public static function menu_order() {
		global $submenu;
		if ( empty( $submenu['apss-compose'] ) ) {
			return;
		}
		$order = array_keys( self::tabs() );
		$items = $submenu['apss-compose'];
		usort(
			$items,
			function ( $a, $b ) use ( $order ) {
				$x = array_search( $a[2], $order, true );
				$y = array_search( $b[2], $order, true );
				$x = false === $x ? 999 : $x;
				$y = false === $y ? 999 : $y;
				return $x - $y;
			}
		);
		$submenu['apss-compose'] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only reorders our own menu.
	}

	/**
	 * Read only the named fields from the submitted form, each one cleaned right away:
	 * text is run through sanitize_textarea_field(), keys through sanitize_key(), and
	 * lists are cleaned item by item. Fields that weren't asked for are never read.
	 *
	 * @param string[] $keys Field names to read.
	 * @return array
	 */
	public static function posted( array $keys ) {
		$out = array();
		foreach ( $keys as $k ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Every caller checks its nonce first.
			if ( isset( $_POST[ $k ] ) ) {
				$out[ $k ] = self::clean_value( wp_unslash( $_POST[ $k ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- Cleaned by clean_value().
			}
		}
		return $out;
	}

	/** Clean one submitted value (a string, or a list of strings). */
	public static function clean_value( $v ) {
		if ( is_array( $v ) ) {
			$clean = array();
			foreach ( $v as $k => $item ) {
				$clean[ is_int( $k ) ? $k : sanitize_key( $k ) ] = self::clean_value( $item );
			}
			return $clean;
		}
		return sanitize_textarea_field( (string) $v );
	}

	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=apss-compose' ) ) . '">' . esc_html__( 'Compose', 'axiomsoftware-autopost-and-share-scheduler' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Connections', 'axiomsoftware-autopost-and-share-scheduler' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=apss-guide' ) ) . '">' . esc_html__( 'Setup', 'axiomsoftware-autopost-and-share-scheduler' ) . '</a>'
		);
		return $links;
	}

	public static function assets( $hook ) {
		// Small helpers (confirm buttons etc.) on our pages, and on the post list and editor
		// where the "Share now" links and the "Share on social" box live.
		if ( false !== strpos( (string) $hook, 'apss-' ) || in_array( $hook, array( 'edit.php', 'post.php', 'post-new.php' ), true ) ) {
			wp_enqueue_script( 'apss-ui', APSS_URL . 'assets/ui.js', array(), APSS_VERSION, true );
		}
		if ( false === strpos( (string) $hook, 'apss-' ) ) {
			return;
		}
		wp_enqueue_style( 'apss-admin', APSS_URL . 'assets/admin.css', array(), APSS_VERSION );
		wp_enqueue_script( 'apss-admin', APSS_URL . 'assets/admin.js', array(), APSS_VERSION, true );
		wp_localize_script(
			'apss-admin',
			'APSS',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'apss_ajax' ),
				'i18n'  => array(
					'working' => __( 'Working…', 'axiomsoftware-autopost-and-share-scheduler' ),
					'failed'  => __( 'Something went wrong. Try again.', 'axiomsoftware-autopost-and-share-scheduler' ),
					'empty'   => __( 'Type a message first.', 'axiomsoftware-autopost-and-share-scheduler' ),
					'view'    => __( 'View post', 'axiomsoftware-autopost-and-share-scheduler' ),
					'pick'    => __( 'Which Page should this site post to?', 'axiomsoftware-autopost-and-share-scheduler' ),
					/* translators: %s: Instagram username */
					'igyes'   => __( 'Instagram: @%s', 'axiomsoftware-autopost-and-share-scheduler' ),
					'igno'    => __( 'no Instagram linked', 'axiomsoftware-autopost-and-share-scheduler' ),
					'connect' => __( 'Connect this Page', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			)
		);
	}

	/** Notice from a redirect (?apss_msg=…&apss_ok=1). */
	private static function notice() {
		if ( empty( $_GET['apss_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$msg = sanitize_text_field( wp_unslash( $_GET['apss_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ok  = ! empty( $_GET['apss_ok'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $ok ? 'success' : 'error', esc_html( $msg ) );
	}

	private static function back( $page, $msg, $ok = true, $anchor = '' ) {
		wp_safe_redirect( add_query_arg( array( 'page' => $page, 'apss_msg' => rawurlencode( $msg ), 'apss_ok' => $ok ? 1 : 0 ), admin_url( 'admin.php' ) ) . ( $anchor ? '#' . $anchor : '' ) );
		exit;
	}

	/** The tabs: slug => [ label, capability ]. Add-ons (like Pro) can add their own. */
	public static function tabs() {
		$tabs = array(
			'apss-compose' => array( __( 'Compose', 'axiomsoftware-autopost-and-share-scheduler' ), APSS_Compose::cap() ),
			'apss-queue'   => array( __( 'Queue', 'axiomsoftware-autopost-and-share-scheduler' ), APSS_Compose::cap() ),
			'apss-auto'    => array( __( 'Auto-share', 'axiomsoftware-autopost-and-share-scheduler' ), self::CAP ),
			'apss-tags'    => array( __( 'Hashtags & Placeholders', 'axiomsoftware-autopost-and-share-scheduler' ), APSS_Compose::cap() ),
			self::SLUG     => array( __( 'Connections', 'axiomsoftware-autopost-and-share-scheduler' ), self::CAP ),
			'apss-guide'   => array( __( 'Setup', 'axiomsoftware-autopost-and-share-scheduler' ), self::CAP ),
			'apss-status'  => array( __( 'Status', 'axiomsoftware-autopost-and-share-scheduler' ), self::CAP ),
			'apss-design'  => array( __( 'Design', 'axiomsoftware-autopost-and-share-scheduler' ), self::CAP ),
		);
		return apply_filters( 'apss_admin_tabs', $tabs );
	}

	/** Page header: title + the Compose / Queue / Auto-share / Connections / Setup / Status tabs. */
	public static function header( $current ) {
		$tabs = self::tabs();
		$bad  = current_user_can( self::CAP ) ? APSS_Status::problems() : 0;
		$up   = APSS_Queue::count( 'upcoming' );
		echo '<h1 class="apss-title">' . esc_html__( 'AxiomSoftware Social', 'axiomsoftware-autopost-and-share-scheduler' ) . '</h1>';
		echo '<nav class="nav-tab-wrapper apss-tabs">';
		foreach ( $tabs as $slug => $t ) {
			if ( ! current_user_can( $t[1] ) ) {
				continue;
			}
			$extra = '';
			if ( 'apss-status' === $slug && $bad ) {
				$extra = ' <span class="apss-badge">' . (int) $bad . '</span>';
			} elseif ( 'apss-queue' === $slug && $up ) {
				$extra = ' <span class="apss-badge is-info">' . (int) $up . '</span>';
			}
			printf(
				'<a href="%s" class="nav-tab%s"%s>%s%s</a>',
				esc_url( admin_url( 'admin.php?page=' . $slug ) ),
				$slug === $current ? ' nav-tab-active' : '',
				$slug === $current ? ' aria-current="page"' : '',
				esc_html( $t[0] ),
				$extra // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			);
		}
		echo '</nav>';
		self::notice();
		if ( class_exists( 'APSS_Upsell' ) ) {
			APSS_Upsell::tip( $current );
		}
	}

	/* ------------------------------------------------------------------ *
	 * Connections
	 * ------------------------------------------------------------------ */

	/** The form fields for each Connections card. [ key, label, type, help, placeholder ] */
	public static function fields() {
		return apply_filters(
			'apss_connection_fields',
			array(
				'bluesky' => array(
					array( 'bsky_handle', __( 'Bluesky handle', 'axiomsoftware-autopost-and-share-scheduler' ), 'text', __( 'The name after the @ on your profile, like yourname.bsky.social (or your own domain if you use one).', 'axiomsoftware-autopost-and-share-scheduler' ), 'yourname.bsky.social' ),
					array( 'bsky_app_password', __( 'App password', 'axiomsoftware-autopost-and-share-scheduler' ), 'secret', __( 'Not your normal Bluesky password: a special one you create just for this site. It looks like xxxx-xxxx-xxxx-xxxx.', 'axiomsoftware-autopost-and-share-scheduler' ), 'xxxx-xxxx-xxxx-xxxx' ),
					array( 'bsky_service', __( 'Server (advanced)', 'axiomsoftware-autopost-and-share-scheduler' ), 'text', __( 'Leave as https://bsky.social unless you run your own Bluesky server.', 'axiomsoftware-autopost-and-share-scheduler' ), 'https://bsky.social' ),
				),
				'x'       => array(
					array( 'x_api_key', __( 'API Key', 'axiomsoftware-autopost-and-share-scheduler' ), 'secret', __( 'Also called "Consumer Key".', 'axiomsoftware-autopost-and-share-scheduler' ), '' ),
					array( 'x_api_secret', __( 'API Key Secret', 'axiomsoftware-autopost-and-share-scheduler' ), 'secret', __( 'Also called "Consumer Secret".', 'axiomsoftware-autopost-and-share-scheduler' ), '' ),
					array( 'x_access_token', __( 'Access Token', 'axiomsoftware-autopost-and-share-scheduler' ), 'secret', __( 'Starts with numbers and a dash.', 'axiomsoftware-autopost-and-share-scheduler' ), '' ),
					array( 'x_access_secret', __( 'Access Token Secret', 'axiomsoftware-autopost-and-share-scheduler' ), 'secret', __( 'Make the Access Token and Secret after setting the app to "Read and write".', 'axiomsoftware-autopost-and-share-scheduler' ), '' ),
				),
				'meta'    => array(
					array( 'meta_app_id', __( 'App ID', 'axiomsoftware-autopost-and-share-scheduler' ), 'text', __( 'From your Meta app: App settings → Basic.', 'axiomsoftware-autopost-and-share-scheduler' ), '1234567890123456' ),
					array( 'meta_app_secret', __( 'App Secret', 'axiomsoftware-autopost-and-share-scheduler' ), 'secret', __( 'Same page, click "Show" next to App secret.', 'axiomsoftware-autopost-and-share-scheduler' ), '' ),
				),
				'discord' => array(
					array( 'discord_webhook', __( 'Webhook URL', 'axiomsoftware-autopost-and-share-scheduler' ), 'secret', __( 'The address Discord gives you when you create a webhook for a channel. It starts with https://discord.com/api/webhooks/', 'axiomsoftware-autopost-and-share-scheduler' ), 'https://discord.com/api/webhooks/…' ),
					array( 'discord_username', __( 'Post as (optional)', 'axiomsoftware-autopost-and-share-scheduler' ), 'text', __( 'The name shown on posts. Leave blank to use the webhook\'s name.', 'axiomsoftware-autopost-and-share-scheduler' ), get_bloginfo( 'name' ) ),
				),
			)
		);
	}

	/** Cards on the Connections tab: card => [ title, guide tab, platform keys ]. */
	public static function cards() {
		$cards = array();
		foreach ( APSS_Platforms::all() as $key => $p ) {
			$c = isset( $p['card'] ) ? $p['card'] : $key;
			if ( ! isset( $cards[ $c ] ) ) {
				$cards[ $c ] = array(
					'title'     => 'meta' === $c ? __( 'Facebook & Instagram', 'axiomsoftware-autopost-and-share-scheduler' ) : $p['label'],
					'guide'     => $p['guide'],
					'platforms' => array(),
				);
			}
			$cards[ $c ]['platforms'][] = $key;
		}
		return $cards;
	}

	private static function field_rows( $card ) {
		$fields = self::fields();
		foreach ( isset( $fields[ $card ] ) ? $fields[ $card ] : array() as $f ) {
			list( $name, $label, $type, $help, $ph ) = $f;
			$saved = APSS_Settings::has( $name );
			$id    = 'apss-f-' . $name;
			?>
			<p class="apss-field">
				<label for="<?php echo esc_attr( $id ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label>
				<?php if ( 'secret' === $type ) : ?>
					<input type="password" id="<?php echo esc_attr( $id ); ?>" name="f[<?php echo esc_attr( $name ); ?>]" value="" autocomplete="new-password" class="regular-text" placeholder="<?php echo $saved ? esc_attr__( 'Saved — leave blank to keep it', 'axiomsoftware-autopost-and-share-scheduler' ) : esc_attr( $ph ); ?>">
				<?php else : ?>
					<input type="text" id="<?php echo esc_attr( $id ); ?>" name="f[<?php echo esc_attr( $name ); ?>]" value="<?php echo esc_attr( (string) APSS_Settings::get( $name ) ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $ph ); ?>">
				<?php endif; ?>
				<?php if ( '' !== $help ) : ?><span class="description"><?php echo esc_html( $help ); ?></span><?php endif; ?>
			</p>
			<?php
		}
	}

	/** Test button + "Send a test post" for one platform. */
	private static function tools( $key ) {
		$p = APSS_Platforms::get( $key );
		if ( ! APSS_Platforms::configured( $key ) ) {
			return;
		}
		?>
		<div class="apss-tools">
			<p class="apss-actions"><button type="button" class="button apss-test" data-platform="<?php echo esc_attr( $key ); ?>"><?php /* translators: %s: platform */ printf( esc_html__( 'Test %s', 'axiomsoftware-autopost-and-share-scheduler' ), esc_html( $p['label'] ) ); ?></button></p>
			<div class="apss-result" data-for="<?php echo esc_attr( $key ); ?>" hidden></div>
			<details class="apss-testpost">
				<summary><?php /* translators: %s: platform */ printf( esc_html__( 'Send a test post to %s', 'axiomsoftware-autopost-and-share-scheduler' ), esc_html( $p['label'] ) ); ?></summary>
				<p class="description"><?php esc_html_e( 'This really posts to your account, so you can see it worked. You can delete it afterwards.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
				<?php if ( ! empty( $p['cost'] ) ) : ?>
					<p class="apss-cost">💲 <?php echo esc_html( $p['cost'] ); ?></p>
				<?php endif; ?>
				<?php if ( 'instagram' === $key ) : ?>
					<p class="description"><?php esc_html_e( 'Instagram posts need a picture, so the test post uses a simple picture with your site\'s name.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
				<?php endif; ?>
				<textarea class="large-text apss-testpost-text" rows="2" data-limit="<?php echo (int) $p['limit']; ?>"><?php /* translators: %s: site name */ echo esc_textarea( sprintf( __( 'Testing posting from %s 👋', 'axiomsoftware-autopost-and-share-scheduler' ), get_bloginfo( 'name' ) ) ); ?></textarea>
				<p><span class="apss-count"></span> <button type="button" class="button apss-send-test" data-platform="<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Post it', 'axiomsoftware-autopost-and-share-scheduler' ); ?></button></p>
			</details>
		</div>
		<?php
	}

	private static function disconnect_form( $card, $title ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="apss-disconnect">
			<input type="hidden" name="action" value="apss_disconnect">
			<input type="hidden" name="card" value="<?php echo esc_attr( $card ); ?>">
			<?php wp_nonce_field( 'apss_disconnect_' . $card ); ?>
			<?php /* translators: %s: platform */ ?>
			<button class="button-link apss-danger" data-apss-confirm="<?php echo esc_attr( sprintf( __( 'Remove the %s connection? The saved details are deleted from this site.', 'axiomsoftware-autopost-and-share-scheduler' ), $title ) ); ?>"><?php esc_html_e( 'Disconnect', 'axiomsoftware-autopost-and-share-scheduler' ); ?></button>
		</form>
		<?php
	}

	public static function page_connections() {
		?>
		<div class="wrap apss">
			<?php self::header( self::SLUG ); ?>
			<p class="apss-lead"><?php echo wp_kses_post( sprintf( /* translators: %s: link */ __( 'Connect the places you want to post to. New to this? The <a href="%s">Setup</a> tab walks you through each one, step by step. You only do it once.', 'axiomsoftware-autopost-and-share-scheduler' ), esc_url( admin_url( 'admin.php?page=apss-guide' ) ) ) ); ?></p>
			<div class="apss-cards">
			<?php
			foreach ( self::cards() as $card => $c ) :
				$on = false;
				foreach ( $c['platforms'] as $k ) {
					$on = $on || APSS_Platforms::configured( $k );
				}
				?>
				<div class="apss-card" id="apss-<?php echo esc_attr( $card ); ?>">
					<div class="apss-card-head">
						<h2><?php echo esc_html( $c['title'] ); ?></h2>
						<span class="apss-pill <?php echo $on ? 'is-on' : 'is-off'; ?>"><?php echo $on ? esc_html__( 'Connected', 'axiomsoftware-autopost-and-share-scheduler' ) : esc_html__( 'Not connected', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span>
					</div>
					<p class="apss-guide-link"><a href="<?php echo esc_url( APSS_Guide::url( $c['guide'] ) ); ?>"><?php /* translators: %s: platform */ printf( esc_html__( 'How to connect %s (step by step)', 'axiomsoftware-autopost-and-share-scheduler' ), esc_html( $c['title'] ) ); ?> →</a></p>
					<?php
					if ( has_action( 'apss_connection_card_' . $card ) ) {
						do_action( 'apss_connection_card_' . $card, $c ); // An add-on's own connection (e.g. sign in with Google).
					} elseif ( 'meta' === $card ) {
						self::meta_card();
					} else {
						?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="apss_save_connection">
							<input type="hidden" name="card" value="<?php echo esc_attr( $card ); ?>">
							<?php wp_nonce_field( 'apss_save_' . $card ); ?>
							<?php self::field_rows( $card ); ?>
							<p class="apss-actions"><button class="button button-primary"><?php esc_html_e( 'Save', 'axiomsoftware-autopost-and-share-scheduler' ); ?></button></p>
						</form>
						<?php
						foreach ( $c['platforms'] as $k ) {
							self::tools( $k );
						}
						if ( $on ) {
							self::disconnect_form( $card, $c['title'] );
						}
					}
					?>
				</div>
			<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/** Facebook & Instagram: app details, then "find my Pages" from a pasted token. */
	private static function meta_card() {
		$app  = APSS_Meta::app_ready();
		$fb   = APSS_Platforms::configured( 'facebook' );
		$ig   = APSS_Platforms::configured( 'instagram' );
		$step = $fb ? 3 : ( $app ? 2 : 1 );
		?>
		<?php if ( $fb ) : ?>
			<ul class="apss-linked">
				<li class="is-on">✓ <?php /* translators: %s: Page name */ printf( esc_html__( 'Facebook Page: %s', 'axiomsoftware-autopost-and-share-scheduler' ), '<strong>' . esc_html( (string) APSS_Settings::get( 'meta_page_name' ) ) . '</strong>' ); ?></li>
				<li class="<?php echo $ig ? 'is-on' : 'is-off'; ?>"><?php echo $ig ? '✓ ' . sprintf( /* translators: %s: Instagram username */ esc_html__( 'Instagram: %s', 'axiomsoftware-autopost-and-share-scheduler' ), '<strong>@' . esc_html( (string) APSS_Settings::get( 'meta_ig_username' ) ) . '</strong>' ) : '– ' . esc_html__( 'Instagram: not linked to this Page', 'axiomsoftware-autopost-and-share-scheduler' ) . ' (<a href="' . esc_url( APSS_Guide::url( 'instagram' ) ) . '">' . esc_html__( 'how to link it', 'axiomsoftware-autopost-and-share-scheduler' ) . '</a>)'; ?></li>
			</ul>
		<?php endif; ?>

		<details class="apss-part" <?php echo 1 === $step ? 'open' : ''; ?>>
			<summary><span class="apss-n">1</span> <?php esc_html_e( 'Your Meta app', 'axiomsoftware-autopost-and-share-scheduler' ); ?> <?php echo $app ? '<span class="apss-ok">✓</span>' : ''; ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="apss_save_connection">
				<input type="hidden" name="card" value="meta">
				<?php wp_nonce_field( 'apss_save_meta' ); ?>
				<?php self::field_rows( 'meta' ); ?>
				<p class="apss-actions"><button class="button button-primary"><?php esc_html_e( 'Save', 'axiomsoftware-autopost-and-share-scheduler' ); ?></button></p>
			</form>
		</details>

		<details class="apss-part" <?php echo 2 === $step ? 'open' : ''; ?>>
			<summary><span class="apss-n">2</span> <?php echo $fb ? esc_html__( 'Change Page or reconnect', 'axiomsoftware-autopost-and-share-scheduler' ) : esc_html__( 'Connect your Page', 'axiomsoftware-autopost-and-share-scheduler' ); ?></summary>
			<?php if ( ! $app ) : ?>
				<p class="description"><?php esc_html_e( 'Save your App ID and App Secret first.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
			<?php else : ?>
				<p class="description"><?php echo wp_kses_post( sprintf( /* translators: %s: link */ __( 'Paste the token you made in Meta\'s Graph API Explorer (<a href="%s">how</a>). It only lasts about an hour, so paste it right away.', 'axiomsoftware-autopost-and-share-scheduler' ), esc_url( APSS_Guide::url( 'facebook' ) . '#apss-token' ) ) ); ?></p>
				<textarea id="apss-meta-token" class="large-text" rows="3" placeholder="EAAG…" autocomplete="off" spellcheck="false"></textarea>
				<p class="apss-actions"><button type="button" class="button button-primary" id="apss-meta-find"><?php esc_html_e( 'Find my Pages', 'axiomsoftware-autopost-and-share-scheduler' ); ?></button></p>
				<div id="apss-meta-pages" hidden></div>
				<div class="apss-result" data-for="meta" hidden></div>
			<?php endif; ?>
		</details>

		<?php
		if ( $fb ) {
			self::tools( 'facebook' );
			self::tools( 'instagram' );
			self::disconnect_form( 'meta', __( 'Facebook & Instagram', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
	}

	public static function save_connection() {
		$card  = isset( $_POST['card'] ) ? sanitize_key( wp_unslash( $_POST['card'] ) ) : '';
		$cards = self::cards();
		if ( ! current_user_can( self::CAP ) || ! isset( $cards[ $card ] ) ) {
			wp_die( esc_html__( 'Not allowed.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		check_admin_referer( 'apss_save_' . $card );
		$fields = self::fields();
		$in     = isset( $_POST['f'] ) && is_array( $_POST['f'] ) ? self::clean_value( wp_unslash( $_POST['f'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Cleaned by clean_value(), then checked per field below.
		$save   = array();
		foreach ( isset( $fields[ $card ] ) ? $fields[ $card ] : array() as $f ) {
			$name = $f[0];
			$v    = isset( $in[ $name ] ) ? trim( sanitize_text_field( (string) $in[ $name ] ) ) : '';
			if ( 'secret' === $f[2] && '' === $v ) {
				continue; // Blank = keep the saved one.
			}
			$save[ $name ] = preg_match( '/^(x_|meta_)/', $name ) ? preg_replace( '/\s+/', '', $v ) : $v;
		}
		$anchor = 'apss-' . $card;
		// Friendly checks before saving.
		if ( isset( $save['bsky_handle'] ) ) {
			$save['bsky_handle'] = APSS_Bluesky::clean_handle( $save['bsky_handle'] );
		}
		if ( isset( $save['bsky_app_password'] ) ) {
			$save['bsky_app_password'] = strtolower( preg_replace( '/\s+/', '', $save['bsky_app_password'] ) );
		}
		if ( isset( $save['discord_webhook'] ) && ! APSS_Discord::valid_url( $save['discord_webhook'] ) ) {
			self::back( self::SLUG, __( 'That doesn\'t look like a Discord webhook URL. It should start with https://discord.com/api/webhooks/ — copy it again with the "Copy Webhook URL" button in Discord.', 'axiomsoftware-autopost-and-share-scheduler' ), false, $anchor );
		}
		if ( isset( $save['meta_app_id'] ) && '' !== $save['meta_app_id'] && ! ctype_digit( $save['meta_app_id'] ) ) {
			self::back( self::SLUG, __( 'The App ID is only numbers. Copy it from your Meta app\'s Settings → Basic page.', 'axiomsoftware-autopost-and-share-scheduler' ), false, $anchor );
		}
		APSS_Settings::update( $save );

		if ( 'meta' === $card ) {
			self::back( self::SLUG, APSS_Meta::app_ready() ? __( 'Meta app saved. Next: paste a token from Graph API Explorer in step 2.', 'axiomsoftware-autopost-and-share-scheduler' ) : __( 'Saved, but the App ID or App Secret is still missing.', 'axiomsoftware-autopost-and-share-scheduler' ), APSS_Meta::app_ready(), $anchor );
		}
		$key   = $cards[ $card ]['platforms'][0];
		$label = $cards[ $card ]['title'];
		if ( ! APSS_Platforms::configured( $key ) ) {
			/* translators: %s: platform */
			self::back( self::SLUG, sprintf( __( '%s saved, but some details are still missing.', 'axiomsoftware-autopost-and-share-scheduler' ), $label ), false, $anchor );
		}
		$t = APSS_Platforms::test( $key );
		if ( is_wp_error( $t ) ) {
			/* translators: 1: platform, 2: error */
			self::back( self::SLUG, sprintf( __( '%1$s saved, but the connection test failed: %2$s', 'axiomsoftware-autopost-and-share-scheduler' ), $label, $t->get_error_message() ), false, $anchor );
		}
		/* translators: 1: platform, 2: result */
		self::back( self::SLUG, sprintf( __( '%1$s connected. %2$s', 'axiomsoftware-autopost-and-share-scheduler' ), $label, $t ), true, $anchor );
	}

	public static function disconnect() {
		$card  = isset( $_POST['card'] ) ? sanitize_key( wp_unslash( $_POST['card'] ) ) : '';
		$cards = self::cards();
		if ( ! current_user_can( self::CAP ) || ! isset( $cards[ $card ] ) ) {
			wp_die( esc_html__( 'Not allowed.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		check_admin_referer( 'apss_disconnect_' . $card );
		if ( 'meta' === $card ) {
			APSS_Meta::disconnect(); // Keeps the App ID and Secret, so reconnecting is quick.
		} else {
			$clear = array();
			foreach ( self::fields()[ $card ] as $f ) {
				$clear[ $f[0] ] = 'bsky_service' === $f[0] ? APSS_Settings::defaults()['bsky_service'] : '';
			}
			APSS_Settings::update( $clear );
		}
		/* translators: %s: platform */
		self::back( self::SLUG, sprintf( __( '%s disconnected.', 'axiomsoftware-autopost-and-share-scheduler' ), $cards[ $card ]['title'] ) );
	}

	public static function ajax_meta_find() {
		if ( ! current_user_can( self::CAP ) || ! check_ajax_referer( 'apss_ajax', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'axiomsoftware-autopost-and-share-scheduler' ) ), 403 );
		}
		$r = APSS_Meta::find_pages( isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '' );
		is_wp_error( $r ) ? wp_send_json_error( array( 'message' => $r->get_error_message() ) ) : wp_send_json_success( array( 'pages' => $r ) );
	}

	public static function ajax_meta_choose() {
		if ( ! current_user_can( self::CAP ) || ! check_ajax_referer( 'apss_ajax', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'axiomsoftware-autopost-and-share-scheduler' ) ), 403 );
		}
		$r = APSS_Meta::choose_page( isset( $_POST['page'] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_POST['page'] ) ) ) : '' );
		is_wp_error( $r ) ? wp_send_json_error( array( 'message' => $r->get_error_message() ) ) : wp_send_json_success( array( 'message' => $r ) );
	}

	private static function ajax_guard() {
		if ( ! current_user_can( self::CAP ) || ! check_ajax_referer( 'apss_ajax', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'axiomsoftware-autopost-and-share-scheduler' ) ), 403 );
		}
		$key = isset( $_POST['platform'] ) ? sanitize_key( wp_unslash( $_POST['platform'] ) ) : '';
		if ( ! APSS_Platforms::get( $key ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown platform.', 'axiomsoftware-autopost-and-share-scheduler' ) ) );
		}
		return $key;
	}

	public static function ajax_test() {
		$key = self::ajax_guard();
		$r   = APSS_Platforms::test( $key );
		is_wp_error( $r ) ? wp_send_json_error( array( 'message' => $r->get_error_message() ) ) : wp_send_json_success( array( 'message' => $r ) );
	}

	public static function ajax_test_post() {
		$key  = self::ajax_guard();
		$text = isset( $_POST['text'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce and capability are checked in ajax_guard().
		if ( '' === $text ) {
			wp_send_json_error( array( 'message' => __( 'Type a message first.', 'axiomsoftware-autopost-and-share-scheduler' ) ) );
		}
		$r = APSS_Platforms::send( $key, $text );
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array( 'message' => $r->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'message' => __( 'Posted!', 'axiomsoftware-autopost-and-share-scheduler' ),
				'url'     => isset( $r['url'] ) ? $r['url'] : '',
			)
		);
	}

	/* ------------------------------------------------------------------ *
	 * Status
	 * ------------------------------------------------------------------ */

	public static function page_status() {
		$net    = isset( $_GET['run'] ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'apss_status' );
		$checks = APSS_Status::checks( $net );
		$icons  = array( 'ok' => '✓', 'warn' => '!', 'bad' => '✕' );
		?>
		<div class="wrap apss">
			<?php self::header( 'apss-status' ); ?>
			<p class="apss-lead"><?php esc_html_e( 'Everything this plugin needs to post on time. Anything red tells you how to fix it.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
			<table class="widefat apss-status">
				<tbody>
				<?php foreach ( $checks as $c ) : ?>
					<tr class="is-<?php echo esc_attr( $c[1] ); ?>">
						<td class="apss-st-icon"><span><?php echo esc_html( $icons[ $c[1] ] ); ?></span></td>
						<th><?php echo esc_html( $c[0] ); ?></th>
						<td><?php echo esc_html( $c[2] ); ?><?php if ( '' !== $c[3] ) : ?><p class="apss-fix"><?php echo esc_html( $c[3] ); ?></p><?php endif; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=apss-status&run=1' ), 'apss_status' ) ); ?>"><?php esc_html_e( 'Run checks again (including the internet connection)', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a></p>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ *
	 * Setup
	 * ------------------------------------------------------------------ */

	public static function page_guide() {
		echo '<div class="wrap apss apss-guide">';
		self::header( 'apss-guide' );
		APSS_Guide::render();
		echo '</div>';
	}
}
