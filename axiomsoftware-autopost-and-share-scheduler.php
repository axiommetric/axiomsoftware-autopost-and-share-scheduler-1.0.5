<?php
/**
 * Plugin Name:       AxiomSoftware Autopost and Share Scheduler
 * Description:       Post to Bluesky, X, Facebook, Instagram and Discord from WordPress, now or on a schedule. Restyle every screen with AxioStyle Design.
 * Version:           1.0.5
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Joseph Mosley
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       axiomsoftware-autopost-and-share-scheduler
 * Domain Path:       /languages
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'APSS_VERSION', '1.0.5' );
define( 'APSS_FILE', __FILE__ );
define( 'APSS_DIR', plugin_dir_path( __FILE__ ) );
define( 'APSS_URL', plugin_dir_url( __FILE__ ) );

require_once APSS_DIR . 'includes/class-apss-crypt.php';
require_once APSS_DIR . 'includes/class-apss-settings.php';
require_once APSS_DIR . 'includes/class-apss-http.php';
require_once APSS_DIR . 'includes/platforms/class-apss-bluesky.php';
require_once APSS_DIR . 'includes/platforms/class-apss-discord.php';
require_once APSS_DIR . 'includes/platforms/class-apss-x.php';
require_once APSS_DIR . 'includes/platforms/class-apss-meta.php';
require_once APSS_DIR . 'includes/class-apss-images.php';
require_once APSS_DIR . 'includes/class-apss-temp.php';
require_once APSS_DIR . 'includes/class-apss-platforms.php';
require_once APSS_DIR . 'includes/class-apss-status.php';
require_once APSS_DIR . 'includes/class-apss-queue.php';
require_once APSS_DIR . 'includes/class-apss-placeholders.php';
require_once APSS_DIR . 'includes/class-apss-auto.php';

register_activation_hook(
	__FILE__,
	function () {
		APSS_Queue::install();
		APSS_Status::schedule_heartbeat();
		APSS_Queue::schedule();
	}
);
register_deactivation_hook(
	__FILE__,
	function () {
		APSS_Status::clear_heartbeat();
		APSS_Queue::unschedule();
		wp_clear_scheduled_hook( APSS_Temp::SWEEP );
		APSS_Temp::empty_dir();
	}
);

add_filter( 'cron_schedules', array( 'APSS_Status', 'cron_schedules' ) );
add_filter( 'cron_schedules', array( 'APSS_Queue', 'cron_schedules' ) );
add_action( APSS_Queue::HOOK, array( 'APSS_Queue', 'process_due' ) );
add_action( APSS_Queue::PRUNE, array( 'APSS_Queue', 'prune' ) );
add_action( 'init', array( 'APSS_Queue', 'maybe_install' ), 5 );
add_action( 'init', array( 'APSS_Queue', 'schedule' ) );
add_action( APSS_Status::HEARTBEAT, array( 'APSS_Status', 'heartbeat' ) );
add_action( 'init', array( 'APSS_Status', 'schedule_heartbeat' ) );
add_action( 'init', array( 'APSS_Temp', 'schedule' ) );
add_action( APSS_Temp::SWEEP, array( 'APSS_Temp', 'sweep' ) );
APSS_Auto::init();
APSS_Placeholders::init();

if ( is_admin() ) {
	require_once APSS_DIR . 'includes/admin/class-apss-admin.php';
	require_once APSS_DIR . 'includes/admin/guide.php';
	require_once APSS_DIR . 'includes/admin/class-apss-compose.php';
	require_once APSS_DIR . 'includes/admin/class-apss-auto-admin.php';
	require_once APSS_DIR . 'includes/admin/class-apss-tags-admin.php';
	require_once APSS_DIR . 'includes/admin/class-apss-upsell.php';
	require_once APSS_DIR . 'includes/admin/class-apss-support.php';
	require_once APSS_DIR . 'includes/admin/class-apss-axiostyle.php';
	APSS_Admin::init();
	APSS_Compose::init();
	APSS_Auto_Admin::init();
	APSS_Tags_Admin::init();
	APSS_Upsell::init();
	APSS_Support::init();
	APSS_AxioStyle::init();
	add_action(
		'admin_init',
		function () {
			if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
				wp_add_privacy_policy_content(
					__( 'AxiomSoftware Autopost and Share Scheduler', 'axiomsoftware-autopost-and-share-scheduler' ),
					wp_kses_post( wpautop( __( 'This site uses AxiomSoftware Autopost and Share Scheduler to share its posts on social media. It doesn\'t collect anything from visitors and doesn\'t add cookies or tracking to the site. When a post is shared, its text, link and picture are sent to the social networks the site owner has connected (such as Bluesky, X, Facebook, Instagram or Discord), under those services\' own privacy policies.', 'axiomsoftware-autopost-and-share-scheduler' ) ) )
				);
			}
		}
	);
}
