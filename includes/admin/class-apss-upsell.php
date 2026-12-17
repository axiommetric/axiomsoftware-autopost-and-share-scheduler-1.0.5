<?php
/**
 * Pro: the "Go Pro" page, the link on the Plugins screen, and a few small
 * tips that can be closed for good. None of this shows once Pro is installed.
 *
 * Kept small on purpose (WordPress.org guideline 11: upgrade prompts must be
 * limited and dismissible). Nothing in the free plugin is locked.
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Upsell {

	const SLUG    = 'apss-pro';
	const PRO_URL = 'https://flyingmittshockey.com/product/axiomsoftware-autopost-and-share-scheduler-pro/';
	const DISMISS = 'apss_dismissed_tips'; // User meta: tips this person closed.

	public static function init() {
		if ( self::has_pro() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_filter( 'plugin_action_links_' . plugin_basename( APSS_FILE ), array( __CLASS__, 'plugin_link' ), 20 );
		add_action( 'admin_post_apss_dismiss_tip', array( __CLASS__, 'dismiss' ) );
	}

	/** True when AxiomSoftware Autopost and Share Scheduler Pro is active. */
	public static function has_pro() {
		return (bool) apply_filters( 'apss_has_pro', defined( 'APSS_PRO_VERSION' ) );
	}

	/** The product page, tagged with where the click came from (shows up in your site's stats). */
	public static function url( $from = 'page' ) {
		$url = (string) apply_filters( 'apss_pro_url', self::PRO_URL );
		return add_query_arg(
			array(
				'utm_source'   => 'apss-free',
				'utm_medium'   => 'plugin',
				'utm_campaign' => sanitize_key( $from ),
			),
			$url
		);
	}

	public static function menu() {
		add_submenu_page( 'apss-compose', __( 'Go Pro', 'axiomsoftware-autopost-and-share-scheduler' ), '<span class="apss-menu-pro">' . esc_html__( 'Go Pro', 'axiomsoftware-autopost-and-share-scheduler' ) . '</span>', APSS_Admin::CAP, self::SLUG, array( __CLASS__, 'page' ) );
	}

	public static function plugin_link( $links ) {
		$links['apss_pro'] = '<a href="' . esc_url( self::url( 'plugins-screen' ) ) . '" target="_blank" rel="noopener" style="font-weight:600;">' . esc_html__( 'Go Pro', 'axiomsoftware-autopost-and-share-scheduler' ) . '</a>';
		return $links;
	}

	/** What Pro adds: [ icon, title, text ]. */
	public static function features() {
		return array(
			array( '🏷️', __( 'Content tags', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Create your own tags, mark your posts with them, and choose what gets shared, and where, just by tag.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( '🧩', __( 'Post builder', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Pick placeholders and hashtag groups from drop-down menus to drop them into your post. No curly brackets to remember.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( '♻️', __( 'Re-share your best posts', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Older posts that are still useful get shared again on a schedule you set.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( '🖼️', __( 'Image cards', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Share images made for you from the post\'s title and picture, in your own colors.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( '📅', __( 'Calendar', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'See your month at a glance and drag a post to a new day to reschedule it.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( '✅', __( 'Approvals', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Writers line posts up, and nothing goes out until an editor approves it.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( '⚙️', __( 'Sharing rules', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Different text, hashtags or platforms for each category.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( '🎨', __( 'AxioStyle CSS editor', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Edit the plugin\'s styles in small labeled blocks, with tips under each one, Save and Reset on every block, and changes that survive updates.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( '📈', __( 'Post stats', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'See which posts brought the most clicks back to your site.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
		);
	}

	public static function page() {
		if ( ! current_user_can( APSS_Admin::CAP ) ) {
			return;
		}
		?>
		<div class="wrap apss apss-pro">
			<?php APSS_Admin::header( self::SLUG ); ?>
			<div class="apss-pro-hero">
				<img src="<?php echo esc_url( APSS_URL . 'assets/icon.svg' ); ?>" alt="" class="apss-pro-logo" width="96" height="96">
				<div>
					<p class="apss-pro-kicker"><?php esc_html_e( 'AxiomSoftware Autopost and Share Scheduler Pro', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
					<h2><?php esc_html_e( 'Let it do even more of the work for you', 'axiomsoftware-autopost-and-share-scheduler' ); ?></h2>
					<p><?php esc_html_e( 'Everything you use now stays free. Pro is an add-on that adds the tools below, and your settings and scheduled posts stay exactly as they are.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
					<p class="apss-pro-cta">
						<a class="button button-primary button-hero" href="<?php echo esc_url( self::url( 'go-pro-page' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See Pro and pricing', 'axiomsoftware-autopost-and-share-scheduler' ); ?> <span aria-hidden="true">↗</span></a>
					</p>
					<ul class="apss-pro-points">
						<li><?php esc_html_e( 'One-time payment, lifetime updates', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
						<li><?php esc_html_e( 'One license per website', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
						<li><?php esc_html_e( '30-day money-back guarantee', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
					</ul>
				</div>
			</div>

			<h2 class="apss-h2 apss-pro-h"><?php esc_html_e( 'What Pro adds', 'axiomsoftware-autopost-and-share-scheduler' ); ?></h2>
			<div class="apss-pro-grid">
				<?php foreach ( self::features() as $f ) : ?>
					<div class="apss-pro-card">
						<span class="apss-pro-icon" aria-hidden="true"><?php echo esc_html( $f[0] ); ?></span>
						<h3><?php echo esc_html( $f[1] ); ?></h3>
						<p><?php echo esc_html( $f[2] ); ?></p>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="apss-box apss-pro-how">
				<h2 class="apss-h2"><?php esc_html_e( 'How upgrading works', 'axiomsoftware-autopost-and-share-scheduler' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'Buy Pro on our website. You can download it right away, and your license key is emailed to you.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
					<li><?php esc_html_e( 'In WordPress, go to Plugins → Add New → Upload Plugin, choose the Pro file and click Activate. Keep this free plugin installed.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
					<li><?php esc_html_e( 'Enter your license key when Pro asks for it, so it can update itself like any other plugin.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
				</ol>
			</div>
		</div>
		<?php
	}

	/* ---------------- Small tips (one per page, can be closed for good) ---------------- */

	private static function tips() {
		return array(
			'apss-queue' => array( 'calendar', __( 'Want to see your posts on a calendar and drag them to a new day? That\'s in Pro.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			'apss-auto'  => array( 'reshare', __( 'Pro can also re-share your best older posts on a schedule, and use different rules for each category.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			'apss-tags'  => array( 'builder', __( 'Pro\'s post builder lets you insert these from drop-down menus while you write.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
		);
	}

	/** Called from the page header. */
	public static function tip( $page ) {
		$tips = self::tips();
		if ( self::has_pro() || ! isset( $tips[ $page ] ) || ! current_user_can( APSS_Admin::CAP ) ) {
			return;
		}
		list( $key, $text ) = $tips[ $page ];
		$closed = (array) get_user_meta( get_current_user_id(), self::DISMISS, true );
		if ( in_array( $key, $closed, true ) ) {
			return;
		}
		$close = wp_nonce_url( admin_url( 'admin-post.php?action=apss_dismiss_tip&tip=' . $key . '&back=' . rawurlencode( $page ) ), 'apss_dismiss_tip' );
		printf(
			'<div class="apss-tip"><span class="apss-tip-badge">%1$s</span> %2$s <a href="%3$s" target="_blank" rel="noopener">%4$s</a><a class="apss-tip-close" href="%5$s" aria-label="%6$s" title="%6$s">×</a></div>',
			esc_html__( 'Pro', 'axiomsoftware-autopost-and-share-scheduler' ),
			esc_html( $text ),
			esc_url( self::url( 'tip-' . $key ) ),
			esc_html__( 'Learn more', 'axiomsoftware-autopost-and-share-scheduler' ),
			esc_url( $close ),
			esc_attr__( 'Don\'t show this again', 'axiomsoftware-autopost-and-share-scheduler' )
		);
	}

	public static function dismiss() {
		check_admin_referer( 'apss_dismiss_tip' );
		$tip  = isset( $_GET['tip'] ) ? sanitize_key( wp_unslash( $_GET['tip'] ) ) : '';
		$back = isset( $_GET['back'] ) ? sanitize_key( wp_unslash( $_GET['back'] ) ) : 'apss-compose';
		if ( $tip ) {
			$closed   = array_filter( (array) get_user_meta( get_current_user_id(), self::DISMISS, true ) );
			$closed[] = $tip;
			update_user_meta( get_current_user_id(), self::DISMISS, array_values( array_unique( $closed ) ) );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . $back ) );
		exit;
	}
}
