<?php
/**
 * Support page for AxiomSoftware Autopost and Share Scheduler.
 *
 * Adds a "Support" page with a short form. When someone clicks Send, the
 * message, and the site details shown on the page, go to https://flyingmittshockey.com and
 * become a support ticket there. Nothing is sent before that click.
 *
 * Load it from the plugin's main file:
 *     require_once __DIR__ . '/includes/class-apss-support.php';
 *     APSS_Support::init();
 * A Pro add-on can pass its license key (so buyers get their priority level):
 *     add_filter( 'apss_support_license_key', function () { return 'THE-KEY'; } );
 *
 * Readme "External services" note to copy:
 *     Support requests: when you send a message from the plugin's Support page, it goes to
 *     https://flyingmittshockey.com (our support desk) with the details listed on that page. Nothing is sent
 *     until you click Send. Privacy policy: https://flyingmittshockey.com/privacy-policy/
 *
 * @package APSS_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'APSS_Support' ) ) :

	class APSS_Support {

		const SERVER = 'https://flyingmittshockey.com';
		const SLUG   = 'axiomsoftware-autopost-and-share-scheduler';
		const PAGE   = 'apss-support';
		const FORUM  = 'https://wordpress.org/support/plugin/axiomsoftware-autopost-and-share-scheduler/';

		public static function init() {
			add_action( 'admin_menu', array( __CLASS__, 'menu' ), 98 );
			add_action( 'admin_post_apss_support_send', array( __CLASS__, 'send' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ) );
		}

		public static function menu() {
			$parent = (string) apply_filters( 'apss_support_parent', 'apss-compose' );
			if ( 'none' === $parent ) {
				return; // Shown inside the plugin's own screen instead (it calls page()).
			}
			add_submenu_page( $parent, __( 'Support', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Support', 'axiomsoftware-autopost-and-share-scheduler' ), 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
		}

		public static function url() {
			return (string) apply_filters( 'apss_support_url', admin_url( 'admin.php?page=' . self::PAGE ) );
		}

		/** The license key from the Pro add-on, if any. */
		public static function key() {
			return (string) apply_filters( 'apss_support_license_key', '' );
		}

		/** This plugin's version, read from its own header. */
		public static function version() {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			foreach ( get_plugins() as $file => $data ) {
				if ( 0 === strpos( $file, self::SLUG . '/' ) ) {
					return $data['Version'];
				}
			}
			return '';
		}

		/** What gets sent with the message (shown on the page first). */
		public static function details( $with_plugins = false ) {
			global $wp_version;
			$theme = wp_get_theme();
			$d     = array(
				'site'  => home_url(),
				'wp'    => $wp_version,
				'php'   => PHP_VERSION,
				'theme' => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
				'pro'   => '' !== self::key() ? __( 'Yes (sent with your message)', 'axiomsoftware-autopost-and-share-scheduler' ) : __( 'No', 'axiomsoftware-autopost-and-share-scheduler' ),
			);
			if ( $with_plugins ) {
				if ( ! function_exists( 'get_plugins' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}
				$names = array();
				$all   = get_plugins();
				foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
					if ( isset( $all[ $file ] ) ) {
						$names[] = $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'];
					}
				}
				$d['others'] = implode( ', ', $names );
			}
			return $d;
		}

		public static function levels() {
			return json_decode( '[{"key":"top","label":"Top","color":"#03002e","who":"4+ spots or an unlimited license","expect":"within 1 business day"},{"key":"high","label":"High","color":"#0057d9","who":"2+ license spots","expect":"within 1–2 business days"},{"key":"priority","label":"Priority","color":"#00a3ff","who":"1 license spot","expect":"within 2 business days"},{"key":"standard","label":"Standard","color":"#8c8f94","who":"Everyone","expect":"within 3–5 business days"}]', true );
		}

		public static function styles( $hook ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$embedded = isset( $_GET['tab'] ) && 'support' === $_GET['tab'];
			if ( false === strpos( (string) $hook, self::PAGE ) && ! $embedded ) {
				return;
			}
			wp_register_style( 'apss-support', false, array(), '1.0.0' );
			wp_enqueue_style( 'apss-support' );
			wp_add_inline_style( 'apss-support', '.axs-wrap{max-width:1100px}.axs-head{display:flex;align-items:center;gap:12px;margin:16px 0}.axs-head h1{margin:0;color:#03002e}.axs-cols{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:18px;align-items:start}@media(max-width:1000px){.axs-cols{grid-template-columns:1fr}}.axs-box{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:18px 20px;margin:0 0 16px}.axs-box h2{margin:0 0 10px;font-size:15px;color:#03002e}.axs-field{margin:0 0 14px}.axs-field label{display:block;font-weight:600;margin:0 0 3px}.axs-field .axs-help{display:block;color:#646970;font-size:12px;margin:0 0 5px}.axs-field input[type=text],.axs-field input[type=email],.axs-field textarea{width:100%}.axs-send{display:block;margin-top:6px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;padding:10px 12px;font-size:12px}.axs-send table{border-collapse:collapse;width:100%}.axs-send th{text-align:left;font-weight:400;color:#646970;padding:2px 10px 2px 0;width:120px;vertical-align:top}.axs-send td{padding:2px 0;word-break:break-word}.axs-level{display:flex;justify-content:space-between;gap:8px;padding:8px 0;border-bottom:1px solid #f0f0f1}.axs-level:last-child{border:0}.axs-pill{display:inline-block;padding:1px 9px;border-radius:99px;color:#fff;font-size:12px;font-weight:600}.axs-level small{display:block;color:#646970}.axs-ok{border-left:4px solid #00a32a}.axs-err{border-left:4px solid #d63638}.axs-mine{background:#f0f6fc;border-radius:6px;padding:10px 12px;margin:0 0 12px}' );
		}

		public static function page() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$user   = wp_get_current_user();
			$result = get_transient( 'apss_support_result_' . get_current_user_id() );
			delete_transient( 'apss_support_result_' . get_current_user_id() );
			$key    = self::key();
			?>
			<div class="wrap axs-wrap">
				<?php do_action( 'apss_support_before' ); ?>
				<div class="axs-head"><span class="dashicons dashicons-sos" style="font-size:32px;width:32px;height:32px;color:#03002e;" aria-hidden="true"></span><h1><?php /* translators: %s: plugin name */ echo esc_html( sprintf( __( 'Get help with %s', 'axiomsoftware-autopost-and-share-scheduler' ), 'AxiomSoftware Autopost and Share Scheduler' ) ); ?></h1></div>
				<?php if ( is_array( $result ) ) : ?>
					<div class="axs-box <?php echo ! empty( $result['ok'] ) ? 'axs-ok' : 'axs-err'; ?>"><p style="margin:0;font-size:14px;"><?php echo esc_html( $result['message'] ); ?></p></div>
				<?php endif; ?>
				<div class="axs-cols">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="axs-box">
						<input type="hidden" name="action" value="apss_support_send"><?php wp_nonce_field( 'apss_support_send' ); ?>
						<h2><?php esc_html_e( 'Send us a message', 'axiomsoftware-autopost-and-share-scheduler' ); ?></h2>
						<p><?php esc_html_e( 'Your message becomes a support ticket, and our answer comes to your email. All fields are required.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
						<div class="axs-field"><label for="axs-name"><?php esc_html_e( 'Your name', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label><input type="text" id="axs-name" name="name" value="<?php echo esc_attr( $user->display_name ); ?>" placeholder="<?php esc_attr_e( 'e.g. Jordan Smith', 'axiomsoftware-autopost-and-share-scheduler' ); ?>" required></div>
						<div class="axs-field"><label for="axs-email"><?php esc_html_e( 'Email for our reply', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label><span class="axs-help"><?php esc_html_e( 'If you bought Pro, use the email from your order: your licenses decide your support level.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span><input type="email" id="axs-email" name="email" value="<?php echo esc_attr( $user->user_email ); ?>" placeholder="<?php esc_attr_e( 'e.g. jordan@example.com', 'axiomsoftware-autopost-and-share-scheduler' ); ?>" required></div>
						<div class="axs-field"><label for="axs-subject"><?php esc_html_e( 'Subject', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label><span class="axs-help"><?php esc_html_e( 'A few words that sum it up.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span><input type="text" id="axs-subject" name="subject" placeholder="<?php esc_attr_e( 'e.g. Settings won\'t save', 'axiomsoftware-autopost-and-share-scheduler' ); ?>" required></div>
						<div class="axs-field"><label for="axs-message"><?php esc_html_e( 'What\'s happening?', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label><span class="axs-help"><?php esc_html_e( 'What did you do, what did you expect, and what happened instead? Copy any error message exactly.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span><textarea id="axs-message" name="message" rows="8" required placeholder="<?php esc_attr_e( 'e.g. When I click Save on the settings page, the page reloads but my changes are gone…', 'axiomsoftware-autopost-and-share-scheduler' ); ?>"></textarea></div>
						<div style="position:absolute;left:-9999px;" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
						<div class="axs-field">
							<label><input type="checkbox" name="details" value="1" checked> <?php esc_html_e( 'Include these site details (they help us fix things faster)', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
							<div class="axs-send"><table>
								<?php
								$labels = array(
									'site'  => __( 'Site', 'axiomsoftware-autopost-and-share-scheduler' ),
									'wp'    => __( 'WordPress', 'axiomsoftware-autopost-and-share-scheduler' ),
									'php'   => __( 'PHP', 'axiomsoftware-autopost-and-share-scheduler' ),
									'theme' => __( 'Theme', 'axiomsoftware-autopost-and-share-scheduler' ),
									'pro'   => __( 'Pro license', 'axiomsoftware-autopost-and-share-scheduler' ),
								);
								echo '<tr><th>' . esc_html__( 'Plugin', 'axiomsoftware-autopost-and-share-scheduler' ) . '</th><td>' . esc_html( 'AxiomSoftware Autopost and Share Scheduler ' . self::version() ) . '</td></tr>';
								foreach ( self::details() as $k => $v ) {
									echo '<tr><th>' . esc_html( $labels[ $k ] ) . '</th><td>' . esc_html( $v ) . '</td></tr>';
								}
								?>
							</table></div>
							<label style="font-weight:400;margin-top:8px;"><input type="checkbox" name="plugins" value="1"> <?php esc_html_e( 'Also include the names of my active plugins', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
						</div>
						<p style="color:#646970;font-size:12px;"><?php /* translators: %s: website address */ echo esc_html( sprintf( __( 'Clicking Send shares your name, email, message and the ticked details with our support desk at %s, only to answer you.', 'axiomsoftware-autopost-and-share-scheduler' ), wp_parse_url( self::SERVER, PHP_URL_HOST ) ) ); ?></p>
						<p><button class="button button-primary button-hero"><?php esc_html_e( 'Send', 'axiomsoftware-autopost-and-share-scheduler' ); ?></button></p>
					</form>
					<div>
						<div class="axs-box">
							<h2><?php esc_html_e( 'Support levels', 'axiomsoftware-autopost-and-share-scheduler' ); ?></h2>
							<?php if ( '' !== $key ) : ?>
								<p class="axs-mine"><strong><?php esc_html_e( 'You have Pro.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></strong> <?php esc_html_e( 'Your license key is sent with your message, so your ticket gets your level automatically.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
							<?php endif; ?>
							<?php foreach ( (array) self::levels() as $l ) : ?>
								<div class="axs-level"><div><span class="axs-pill" style="background:<?php echo esc_attr( $l['color'] ); ?>;"><?php echo esc_html( $l['label'] ); ?></span><small><?php echo esc_html( $l['who'] ); ?></small></div><div style="text-align:right;"><small><?php esc_html_e( 'We aim to reply', 'axiomsoftware-autopost-and-share-scheduler' ); ?></small><?php echo esc_html( $l['expect'] ); ?></div></div>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Each license counts its sites (1, 2 or 3), and an unlimited license counts 5. All your licenses are added together.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
						</div>
						<?php if ( self::FORUM ) : ?>
							<div class="axs-box"><h2><?php esc_html_e( 'Prefer a forum?', 'axiomsoftware-autopost-and-share-scheduler' ); ?></h2><p><a href="<?php echo esc_url( self::FORUM ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Ask on WordPress.org', 'axiomsoftware-autopost-and-share-scheduler' ); ?> ↗</a></p></div>
						<?php endif; ?>
					</div>
				</div>
			</div>
			<?php
		}

		public static function send() {
			check_admin_referer( 'apss_support_send' );
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Sorry, you can\'t do that.', 'axiomsoftware-autopost-and-share-scheduler' ) );
			}
			$body = array(
				'plugin'      => self::SLUG,
				'version'     => self::version(),
				'name'        => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
				'email'       => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
				'subject'     => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '',
				'message'     => isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '',
				'website'     => isset( $_POST['website'] ) ? sanitize_text_field( wp_unslash( $_POST['website'] ) ) : '',
				'license_key' => self::key(),
			);
			if ( ! empty( $_POST['details'] ) ) {
				$body = array_merge( $body, self::details( ! empty( $_POST['plugins'] ) ) );
			}
			$res = wp_remote_post(
				self::SERVER . '/wp-json/axsd/v1/plugin-ticket',
				array(
					'timeout' => 20,
					'body'    => $body,
				)
			);
			$out = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( ! is_array( $out ) || ! isset( $out['message'] ) ) {
				/* translators: %s: website address */
				$out = array( 'ok' => false, 'message' => sprintf( __( 'Your message couldn\'t be sent from this site. Please use the contact form at %s instead.', 'axiomsoftware-autopost-and-share-scheduler' ), self::SERVER ) );
			}
			set_transient( 'apss_support_result_' . get_current_user_id(), array( 'ok' => ! empty( $out['ok'] ), 'message' => (string) $out['message'] ), 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( self::url() );
			exit;
		}
	}

endif;
