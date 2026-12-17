<?php
/**
 * Status checks: can this site post on time? Each check says what's wrong
 * and how to fix it in plain words.
 *
 * Scheduled posts depend on WordPress's built-in scheduler (WP-Cron), so a
 * small "heartbeat" runs every 5 minutes and saves the time it ran. If it
 * hasn't run for a while, scheduled posts would be late, and Status says so.
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Status {

	const HEARTBEAT = 'apss_heartbeat';
	const LAST_BEAT = 'apss_last_heartbeat';
	const FIRST_ON  = 'apss_activated_at';

	public static function cron_schedules( $s ) {
		$s['apss_5min'] = array(
			'interval' => 300,
			'display'  => __( 'Every 5 minutes (AxiomSoftware Autopost and Share Scheduler)', 'axiomsoftware-autopost-and-share-scheduler' ),
		);
		return $s;
	}

	public static function schedule_heartbeat() {
		if ( ! get_option( self::FIRST_ON ) ) {
			update_option( self::FIRST_ON, time(), false );
		}
		if ( ! wp_next_scheduled( self::HEARTBEAT ) ) {
			wp_schedule_event( time() + 60, 'apss_5min', self::HEARTBEAT );
		}
	}

	public static function clear_heartbeat() {
		wp_clear_scheduled_hook( self::HEARTBEAT );
	}

	public static function heartbeat() {
		update_option( self::LAST_BEAT, time(), false );
	}

	/**
	 * All checks: [ key => [ label, state (ok|warn|bad), text, fix ] ].
	 * $network = true also checks that the site can reach the internet
	 * (only when the person clicks "Run checks").
	 */
	public static function checks( $network = false ) {
		global $wp_version;
		$out = array();

		$php_ok      = version_compare( PHP_VERSION, '7.4', '>=' );
		$out['php'] = array(
			__( 'PHP version', 'axiomsoftware-autopost-and-share-scheduler' ),
			$php_ok ? 'ok' : 'bad',
			PHP_VERSION,
			$php_ok ? '' : __( 'This plugin needs PHP 7.4 or newer. Your web host can switch it in their control panel (look for "PHP Manager" or "PHP version").', 'axiomsoftware-autopost-and-share-scheduler' ),
		);
		$wp_ok      = version_compare( $wp_version, '6.3', '>=' );
		$out['wp'] = array(
			__( 'WordPress version', 'axiomsoftware-autopost-and-share-scheduler' ),
			$wp_ok ? 'ok' : 'bad',
			$wp_version,
			$wp_ok ? '' : __( 'Update WordPress (Dashboard → Updates).', 'axiomsoftware-autopost-and-share-scheduler' ),
		);

		// Scheduler.
		$disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$beat     = (int) get_option( self::LAST_BEAT, 0 );
		$since    = (int) get_option( self::FIRST_ON, time() );
		if ( $beat && time() - $beat <= 15 * MINUTE_IN_SECONDS ) {
			/* translators: %s: time ago */
			$out['cron'] = array( __( 'Scheduler (WP-Cron)', 'axiomsoftware-autopost-and-share-scheduler' ), 'ok', sprintf( __( 'Working — last ran %s ago.', 'axiomsoftware-autopost-and-share-scheduler' ), human_time_diff( $beat ) ), $disabled ? __( 'WP-Cron is turned off in wp-config.php but a server cron job is running it. Good.', 'axiomsoftware-autopost-and-share-scheduler' ) : __( 'Tip: on low-traffic sites WordPress only runs scheduled jobs when someone visits. For posts exactly on time, add a server cron job (see the Setup tab).', 'axiomsoftware-autopost-and-share-scheduler' ) );
		} elseif ( ! $beat && time() - $since < 15 * MINUTE_IN_SECONDS ) {
			$out['cron'] = array( __( 'Scheduler (WP-Cron)', 'axiomsoftware-autopost-and-share-scheduler' ), 'warn', __( 'Not checked yet — come back in about 10 minutes.', 'axiomsoftware-autopost-and-share-scheduler' ), '' );
		} else {
			$out['cron'] = array(
				__( 'Scheduler (WP-Cron)', 'axiomsoftware-autopost-and-share-scheduler' ),
				'bad',
				$beat ? sprintf( /* translators: %s: time ago */ __( 'Last ran %s ago.', 'axiomsoftware-autopost-and-share-scheduler' ), human_time_diff( $beat ) ) : __( 'Hasn\'t run yet.', 'axiomsoftware-autopost-and-share-scheduler' ),
				$disabled
					? __( 'WP-Cron is turned off in wp-config.php (DISABLE_WP_CRON) and no server cron job is running it, so scheduled posts won\'t go out. Add a server cron job (see the Setup tab).', 'axiomsoftware-autopost-and-share-scheduler' )
					: __( 'WordPress\'s scheduler isn\'t running, so scheduled posts would be late. Add a server cron job (see the Setup tab), or ask your host whether "loopback requests" are blocked.', 'axiomsoftware-autopost-and-share-scheduler' ),
			);
		}

		// Posts that should have gone out but haven't.
		if ( class_exists( 'APSS_Queue' ) ) {
			global $wpdb;
			$late = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'scheduled' AND scheduled_at < %s", APSS_Queue::table(), gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our own table; results change every minute, so no caching.
			if ( $late ) {
				$out['late'] = array(
					__( 'Late posts', 'axiomsoftware-autopost-and-share-scheduler' ),
					'bad',
					/* translators: %d: number of posts */
					sprintf( _n( '%d scheduled post is more than 15 minutes late.', '%d scheduled posts are more than 15 minutes late.', $late, 'axiomsoftware-autopost-and-share-scheduler' ), $late ),
					__( 'The scheduler isn\'t running often enough. Set up the cron job on Setup → Posting on time. You can also open the Queue and click "Post now".', 'axiomsoftware-autopost-and-share-scheduler' ),
				);
			}
		}

		// Time zone.
		$tz         = wp_timezone_string();
		$named      = (bool) preg_match( '#^[A-Za-z]+/#', $tz );
		$out['tz'] = array(
			__( 'Time zone', 'axiomsoftware-autopost-and-share-scheduler' ),
			$named ? 'ok' : 'warn',
			$tz . ' — ' . wp_date( 'M j, g:i a' ),
			$named ? '' : __( 'Your site uses a fixed offset (like UTC-5), which doesn\'t change for daylight saving time, so scheduled posts can be an hour off half the year. Pick your city in Settings → General → Timezone.', 'axiomsoftware-autopost-and-share-scheduler' ),
		);

		// Images (used when posting pictures).
		$gd         = function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagettftext' );
		$out['gd'] = array(
			__( 'Image tools (PHP GD)', 'axiomsoftware-autopost-and-share-scheduler' ),
			$gd ? 'ok' : 'warn',
			$gd ? __( 'Available', 'axiomsoftware-autopost-and-share-scheduler' ) : __( 'Missing', 'axiomsoftware-autopost-and-share-scheduler' ),
			$gd ? '' : __( 'Needed for resizing images before they\'re posted. Ask your host to turn on the PHP "GD" extension with FreeType.', 'axiomsoftware-autopost-and-share-scheduler' ),
		);

		$ssl         = APSS_Crypt::available();
		$out['enc'] = array(
			__( 'Password encryption', 'axiomsoftware-autopost-and-share-scheduler' ),
			$ssl ? 'ok' : 'warn',
			$ssl ? __( 'On — passwords and keys are saved encrypted.', 'axiomsoftware-autopost-and-share-scheduler' ) : __( 'Off', 'axiomsoftware-autopost-and-share-scheduler' ),
			$ssl ? '' : __( 'Your server is missing PHP\'s OpenSSL extension, so passwords are saved without encryption. Ask your host to turn on OpenSSL.', 'axiomsoftware-autopost-and-share-scheduler' ),
		);

		if ( $network ) {
			$res = wp_remote_get( 'https://bsky.social/xrpc/_health', array( 'timeout' => 15 ) );
			$ok  = ! is_wp_error( $res ) && (int) wp_remote_retrieve_response_code( $res ) < 500;
			$out['net'] = array(
				__( 'Reaching the internet', 'axiomsoftware-autopost-and-share-scheduler' ),
				$ok ? 'ok' : 'bad',
				$ok ? __( 'Your site can reach outside services.', 'axiomsoftware-autopost-and-share-scheduler' ) : ( is_wp_error( $res ) ? $res->get_error_message() : __( 'No answer.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
				$ok ? '' : __( 'Your site couldn\'t connect out to the internet. A security plugin or your host\'s firewall may be blocking outgoing connections — ask your host to allow them.', 'axiomsoftware-autopost-and-share-scheduler' ),
			);
		}

		// Instagram downloads pictures from the site, so it must be public.
		if ( APSS_Platforms::configured( 'instagram' ) ) {
			$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
			$private = 'localhost' === $host || preg_match( '/\.(local|test|localhost|invalid)$/', $host ) || ( filter_var( $host, FILTER_VALIDATE_IP ) && ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) );
			$out['public'] = array(
				__( 'Public site (for Instagram)', 'axiomsoftware-autopost-and-share-scheduler' ),
				$private ? 'warn' : 'ok',
				$host,
				$private ? __( 'This looks like a local or private test site. Instagram downloads pictures from your site, so Instagram posts won\'t work until the site is on the public internet.', 'axiomsoftware-autopost-and-share-scheduler' ) : '',
			);
		}

		// Connections.
		$n = 0;
		foreach ( APSS_Platforms::all() as $k => $p ) {
			$n += APSS_Platforms::configured( $k ) ? 1 : 0;
		}
		$out['connected'] = array(
			__( 'Connected platforms', 'axiomsoftware-autopost-and-share-scheduler' ),
			$n ? 'ok' : 'warn',
			/* translators: %d: number */
			sprintf( _n( '%d connected', '%d connected', $n, 'axiomsoftware-autopost-and-share-scheduler' ), $n ),
			$n ? '' : __( 'Connect at least one platform on the Connections page.', 'axiomsoftware-autopost-and-share-scheduler' ),
		);

		return apply_filters( 'apss_status_checks', $out, $network );
	}

	/** Worst state, for the menu badge. */
	public static function problems() {
		$n = 0;
		foreach ( self::checks( false ) as $c ) {
			$n += 'bad' === $c[1] ? 1 : 0;
		}
		return $n;
	}
}
