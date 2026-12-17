<?php
/**
 * The post queue: everything waiting to go out and everything that went out.
 *
 * One row per post. It holds only text, the link, the Media Library picture's
 * ID and settings — the picture itself is read from the Media Library when
 * the post is sent. Each platform's result is kept so a failed platform can be
 * retried without posting twice to the ones that worked.
 *
 * A job runs every minute and sends whatever is due. Temporary problems
 * (no connection, a busy server, too many requests) are retried up to 3
 * times, 10 minutes apart. Problems that won't fix themselves (wrong keys, a
 * post that's too long) are reported straight away.
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Queue {

	const DB_VERSION   = '2';
	const DB_OPTION    = 'apss_db_version';
	const HOOK         = 'apss_process_queue';
	const PRUNE        = 'apss_prune_history';
	const MAX_ATTEMPTS = 3;
	const RETRY_AFTER  = 600;
	const LOCK         = 'apss_queue_lock';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'apss_queue';
	}

	/* ---------------- Setup ---------------- */

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		dbDelta(
			"CREATE TABLE {$t} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				text longtext NOT NULL,
				texts longtext NULL,
				link varchar(1000) NOT NULL DEFAULT '',
				image_id bigint(20) unsigned NOT NULL DEFAULT 0,
				image_alt text NULL,
				platforms varchar(255) NOT NULL DEFAULT '',
				scheduled_at datetime NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'scheduled',
				results longtext NULL,
				attempts smallint(5) unsigned NOT NULL DEFAULT 0,
				source varchar(40) NOT NULL DEFAULT 'compose',
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				sent_at datetime NULL,
				PRIMARY KEY  (id),
				KEY status_time (status, scheduled_at),
				KEY post_id (post_id)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( self::DB_OPTION, self::DB_VERSION, false );
	}

	public static function maybe_install() {
		if ( get_option( self::DB_OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function cron_schedules( $s ) {
		$s['apss_1min'] = array(
			'interval' => 60,
			'display'  => __( 'Every minute (AxiomSoftware Autopost and Share Scheduler)', 'axiomsoftware-autopost-and-share-scheduler' ),
		);
		return $s;
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'apss_1min', self::HOOK );
		}
		if ( ! wp_next_scheduled( self::PRUNE ) ) {
			wp_schedule_event( time() + 3600, 'daily', self::PRUNE );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::PRUNE );
	}

	/** Days of history to keep. */
	public static function keep_days() {
		return max( 1, (int) apply_filters( 'apss_history_days', 90 ) );
	}

	/* ---------------- Reading / writing ---------------- */

	private static function hydrate( $row ) {
		if ( ! $row ) {
			return null;
		}
		$row['platforms'] = array_values( array_filter( explode( ',', (string) $row['platforms'] ) ) );
		$row['texts']     = json_decode( (string) $row['texts'], true );
		$row['results']   = json_decode( (string) $row['results'], true );
		$row['texts']     = is_array( $row['texts'] ) ? $row['texts'] : array();
		$row['results']   = is_array( $row['results'] ) ? $row['results'] : array();
		$row['id']        = (int) $row['id'];
		$row['post_id']   = isset( $row['post_id'] ) ? (int) $row['post_id'] : 0;
		$row['image_id']  = (int) $row['image_id'];
		return $row;
	}

	public static function get( $id ) {
		global $wpdb;
		return self::hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our own table; results change every minute, so no caching.
	}

	/**
	 * Clean a post from the Compose form. Returns the fields or WP_Error.
	 * $in: text, texts (platform => text), link, image_id, image_alt, platforms, when (UTC timestamp).
	 */
	public static function clean( array $in ) {
		$platforms = array_values( array_intersect( array_keys( APSS_Platforms::all() ), (array) ( isset( $in['platforms'] ) ? $in['platforms'] : array() ) ) );
		if ( ! $platforms ) {
			return new WP_Error( 'apss', __( 'Pick at least one place to post to.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		$text  = trim( (string) ( isset( $in['text'] ) ? $in['text'] : '' ) );
		$texts = array();
		foreach ( (array) ( isset( $in['texts'] ) ? $in['texts'] : array() ) as $k => $v ) {
			$v = trim( (string) $v );
			if ( in_array( $k, $platforms, true ) && '' !== $v ) {
				$texts[ $k ] = $v;
			}
		}
		$link = trim( (string) ( isset( $in['link'] ) ? $in['link'] : '' ) );
		if ( '' !== $link ) {
			if ( ! preg_match( '#^https?://#i', $link ) ) {
				$link = 'https://' . $link;
			}
			$link = esc_url_raw( $link );
			if ( ! wp_http_validate_url( $link ) && ! preg_match( '#^https?://[^/\s]+\.[^/\s]+#', $link ) ) {
				return new WP_Error( 'apss', __( 'That link doesn\'t look like a web address. It should look like https://example.com/page', 'axiomsoftware-autopost-and-share-scheduler' ) );
			}
		}
		$image = isset( $in['image_id'] ) ? absint( $in['image_id'] ) : 0;
		if ( $image && ! wp_attachment_is_image( $image ) ) {
			$image = 0;
		}
		$job = array(
			'text'      => $text,
			'texts'     => $texts,
			'link'      => $link,
			'image_id'  => $image,
			'image_alt' => trim( (string) ( isset( $in['image_alt'] ) ? $in['image_alt'] : '' ) ),
			'platforms' => $platforms,
		);
		// Every platform needs something to say, and Instagram needs a picture.
		$problems = array();
		$typos    = APSS_Placeholders::unknown( $text . ' ' . implode( ' ', $texts ) );
		if ( $typos ) {
			/* translators: %s: placeholders */
			$problems[] = sprintf( __( 'These placeholders don\'t exist: %s. Check the spelling on the Hashtags & Placeholders page.', 'axiomsoftware-autopost-and-share-scheduler' ), implode( ', ', $typos ) );
		}
		// Count with placeholders filled in (random hashtags counted at their longest).
		$vars  = APSS_Placeholders::values( true );
		$check = $job;
		$check['text'] = APSS_Placeholders::render( $text, $vars );
		foreach ( $texts as $k => $v ) {
			$check['texts'][ $k ] = APSS_Placeholders::render( $v, $vars );
		}
		foreach ( $platforms as $k ) {
			$p     = APSS_Platforms::get( $k );
			$out   = self::text_for( $check, $k );
			$media = $image || (bool) apply_filters( 'apss_job_has_media', false, $k, $in ); // Add-ons: e.g. a video.
			if ( '' === trim( $out ) && ! $media ) {
				/* translators: %s: platform */
				$problems[] = sprintf( __( '%s: write something or add a picture.', 'axiomsoftware-autopost-and-share-scheduler' ), $p['label'] );
			}
			if ( 'instagram' === $k && ! $media ) {
				$problems[] = __( 'Instagram: posts need a picture. Add one, or untick Instagram.', 'axiomsoftware-autopost-and-share-scheduler' );
			}
			$len = APSS_Platforms::length( $k, $out );
			if ( $len > $p['limit'] ) {
				/* translators: 1: platform, 2: characters, 3: limit */
				$problems[] = sprintf( __( '%1$s: %2$d characters, but the limit is %3$d. Shorten it, or write a shorter version just for %1$s.', 'axiomsoftware-autopost-and-share-scheduler' ), $p['label'], $len, $p['limit'] );
			}
		}
		$problems = (array) apply_filters( 'apss_job_problems', $problems, $job, $in );
		if ( $problems ) {
			return new WP_Error( 'apss', implode( ' ', $problems ) );
		}
		return $job;
	}

	/** Save a new post. $when = UTC timestamp. Returns the id or WP_Error. */
	public static function create( array $job, $when, $source = 'compose', $post_id = 0 ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$ok  = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::table(),
			array(
				'text'         => $job['text'],
				'texts'        => wp_json_encode( $job['texts'] ),
				'link'         => $job['link'],
				'image_id'     => (int) $job['image_id'],
				'image_alt'    => $job['image_alt'],
				'platforms'    => implode( ',', $job['platforms'] ),
				'scheduled_at' => gmdate( 'Y-m-d H:i:s', (int) $when ),
				'status'       => 'scheduled',
				'results'      => '{}',
				'attempts'     => 0,
				'source'       => $source,
				'post_id'      => (int) $post_id,
				'user_id'      => get_current_user_id(),
				'created_at'   => $now,
				'updated_at'   => $now,
			)
		);
		return $ok ? (int) $wpdb->insert_id : new WP_Error( 'apss', __( 'Couldn\'t save the post:', 'axiomsoftware-autopost-and-share-scheduler' ) . ' ' . $wpdb->last_error );
	}

	/** Which platforms a waiting post goes to. */
	public static function set_platforms( $id, array $platforms ) {
		self::save( $id, array( 'platforms' => implode( ',', $platforms ) ) );
	}

	/** Change a scheduled post (only while it's still waiting). */
	public static function edit( $id, array $job, $when ) {
		$row = self::get( $id );
		if ( ! $row || 'scheduled' !== $row['status'] ) {
			return new WP_Error( 'apss', __( 'That post has already gone out, so it can\'t be changed.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		self::save(
			$id,
			array(
				'text'         => $job['text'],
				'texts'        => wp_json_encode( $job['texts'] ),
				'link'         => $job['link'],
				'image_id'     => (int) $job['image_id'],
				'image_alt'    => $job['image_alt'],
				'platforms'    => implode( ',', $job['platforms'] ),
				'scheduled_at' => gmdate( 'Y-m-d H:i:s', (int) $when ),
				'source'       => 'compose', // Edited by hand: send exactly this text.
			)
		);
		return $id;
	}

	private static function save( $id, array $fields ) {
		global $wpdb;
		foreach ( array( 'results', 'texts' ) as $k ) {
			if ( isset( $fields[ $k ] ) && is_array( $fields[ $k ] ) ) {
				$fields[ $k ] = wp_json_encode( $fields[ $k ] );
			}
		}
		$fields['updated_at'] = current_time( 'mysql', true );
		$wpdb->update( self::table(), $fields, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/** $view: upcoming | history. */
	public static function list_jobs( $view, $limit = 50, $offset = 0 ) {
		global $wpdb;
		$t   = self::table();
		$sql = 'upcoming' === $view
			? $wpdb->prepare( "SELECT * FROM %i WHERE status IN ('scheduled','sending') ORDER BY scheduled_at ASC LIMIT %d OFFSET %d", $t, $limit, $offset )
			: $wpdb->prepare( "SELECT * FROM %i WHERE status NOT IN ('scheduled','sending') ORDER BY COALESCE(sent_at, updated_at) DESC LIMIT %d OFFSET %d", $t, $limit, $offset );
		return array_map( array( __CLASS__, 'hydrate' ), (array) $wpdb->get_results( $sql, ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- $sql is prepared just above.
	}

	public static function count( $view ) {
		global $wpdb;
		$t = self::table();
		if ( 'upcoming' === $view ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status IN ('scheduled','sending')", $t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our own table; results change every minute, so no caching.
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status NOT IN ('scheduled','sending')", $t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our own table; results change every minute, so no caching.
	}

	public static function cancel( $id ) {
		$row = self::get( $id );
		if ( $row && 'scheduled' === $row['status'] ) {
			self::save( $id, array( 'status' => 'cancelled' ) );
			return true;
		}
		return false;
	}

	public static function delete( $id ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row || 'sending' === $row['status'] ) {
			return false;
		}
		return (bool) $wpdb->delete( self::table(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Try again on the platforms that didn't work (the ones that did aren't posted twice). */
	public static function retry( $id ) {
		$row = self::get( $id );
		if ( ! $row || ! in_array( $row['status'], array( 'failed', 'partial' ), true ) ) {
			return false;
		}
		self::save(
			$id,
			array(
				'status'       => 'scheduled',
				'attempts'     => 0,
				'scheduled_at' => current_time( 'mysql', true ),
			)
		);
		return true;
	}

	public static function prune() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status IN ('sent','partial','failed','cancelled') AND updated_at < %s", self::table(), gmdate( 'Y-m-d H:i:s', time() - self::keep_days() * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our own table; results change every minute, so no caching.
	}

	/* ---------------- What each platform gets ---------------- */

	/**
	 * The text a platform posts: its own text if one was written, else the
	 * main text, with the link added at the end (except Facebook link posts
	 * and Instagram, which can't show clickable links).
	 */
	/**
	 * The job as one platform sends it: add-ons can give each platform its
	 * own link (e.g. with a tracking code). The link is swapped in the text
	 * too, so it's never posted twice.
	 */
	public static function with_link( array $job, $platform ) {
		$old  = (string) $job['link'];
		$link = (string) apply_filters( 'apss_platform_link', $old, $platform, $job );
		if ( '' === $old || $link === $old ) {
			return $job;
		}
		$swap = function ( $t ) use ( $old, $link ) {
			return preg_replace( '#' . preg_quote( $old, '#' ) . '(?![\w/?&=%.-])#u', addcslashes( $link, '\\$' ), (string) $t );
		};
		$job['text'] = $swap( $job['text'] );
		foreach ( (array) $job['texts'] as $k => $t ) {
			$job['texts'][ $k ] = $swap( $t );
		}
		$job['link'] = $link;
		return $job;
	}

	public static function text_for( array $job, $platform ) {
		$text = isset( $job['texts'][ $platform ] ) && '' !== trim( $job['texts'][ $platform ] ) ? $job['texts'][ $platform ] : $job['text'];
		$text = trim( (string) $text );
		$link = (string) $job['link'];
		if ( '' === $link || false !== strpos( $text, $link ) ) {
			return $text;
		}
		if ( 'instagram' === $platform || ( 'facebook' === $platform && empty( $job['image_id'] ) ) ) {
			return $text; // Facebook shows the link as a card; Instagram links can't be clicked.
		}
		return '' === $text ? $link : $text . "\n\n" . $link;
	}

	/* ---------------- Sending ---------------- */

	/** Every minute: send whatever is due. */
	public static function process_due() {
		global $wpdb;
		update_option( 'apss_last_queue_run', time(), false );
		if ( get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 5 * MINUTE_IN_SECONDS );
		$t = self::table();
		// Posts stuck "sending" by a crashed request go back in line.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'scheduled' WHERE status = 'sending' AND updated_at < %s", $t, gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our own table; results change every minute, so no caching.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'scheduled' AND scheduled_at <= %s ORDER BY scheduled_at ASC LIMIT 5", $t, current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our own table; results change every minute, so no caching.
		foreach ( (array) $ids as $id ) {
			self::send( (int) $id );
		}
		delete_transient( self::LOCK );
	}

	/** Send one post now. Returns the updated row. */
	public static function send( $id ) {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Instagram can take a minute to process a picture; this only runs while sending.
		}
		global $wpdb;
		// Claim it, so two requests never send the same post.
		$claimed = $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'sending', updated_at = %s WHERE id = %d AND status = 'scheduled'", self::table(), current_time( 'mysql', true ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our own table; results change every minute, so no caching.
		if ( ! $claimed ) {
			return self::get( $id );
		}
		$job = self::get( $id );
		/*
		 * Last chance to fill in the post: auto-shared WordPress posts get
		 * their text, link and picture here, at send time. Return WP_Error
		 * 'apss_skip' to cancel quietly, any other WP_Error to fail.
		 */
		$job = apply_filters( 'apss_prepare_job', $job );
		if ( is_wp_error( $job ) ) {
			$note = array( 'ok' => false, 'error' => $job->get_error_message(), 'time' => current_time( 'mysql', true ), 'final' => true );
			self::save(
				$id,
				array(
					'status'  => 'apss_skip' === $job->get_error_code() ? 'cancelled' : 'failed',
					'results' => array( '_note' => $note ),
				)
			);
			return self::get( $id );
		}
		// Keep what was actually posted, so History shows it.
		self::save(
			$id,
			array(
				'text'     => $job['text'],
				'texts'    => $job['texts'],
				'link'     => $job['link'],
				'image_id' => (int) $job['image_id'],
			)
		);
		$results = $job['results'];
		// A platform can have its own picture (Instagram gets the featured image even when the others show a link card).
		$images = array();
		$picture = function ( $att ) use ( &$images, $job ) {
			$att = (int) $att;
			if ( ! $att ) {
				return null;
			}
			if ( ! isset( $images[ $att ] ) ) {
				$images[ $att ] = APSS_Images::from_attachment( $att, (string) $job['image_alt'] );
			}
			return $images[ $att ];
		};
		foreach ( $job['platforms'] as $k ) {
			if ( ! empty( $results[ $k ]['ok'] ) ) {
				continue; // Already posted there.
			}
			$now = current_time( 'mysql', true );
			if ( ! APSS_Platforms::configured( $k ) ) {
				$results[ $k ] = array( 'ok' => false, 'error' => __( 'Not connected — connect it on the Connections tab.', 'axiomsoftware-autopost-and-share-scheduler' ), 'time' => $now, 'final' => true );
				continue;
			}
			if ( isset( $job['skip'][ $k ] ) ) {
				$results[ $k ] = array( 'ok' => false, 'error' => $job['skip'][ $k ], 'time' => $now, 'final' => true, 'skipped' => true );
				continue;
			}
			$image = $picture( isset( $job['images'][ $k ] ) ? $job['images'][ $k ] : $job['image_id'] );
			if ( is_wp_error( $image ) ) {
				$results[ $k ] = array( 'ok' => false, 'error' => $image->get_error_message(), 'time' => $now, 'final' => true );
				continue;
			}
			$jk = self::with_link( $job, $k );
			/*
			 * Add-ons can send it themselves (e.g. a video post). Return null to
			 * let the platform send it, or array( id, url ) / WP_Error.
			 */
			$r = apply_filters( 'apss_pre_send', null, $k, $jk, $image );
			if ( null === $r ) {
				$r = APSS_Platforms::send( $k, self::text_for( $jk, $k ), (string) $jk['link'], $image );
			}
			if ( is_wp_error( $r ) ) {
				$results[ $k ] = array( 'ok' => false, 'error' => $r->get_error_message(), 'time' => $now, 'final' => ! APSS_Http::retryable( $r ) );
			} else {
				$results[ $k ] = array( 'ok' => true, 'url' => isset( $r['url'] ) ? (string) $r['url'] : '', 'time' => $now );
			}
		}
		$image = null;
		unset( $images );

		$ok = 0;
		$bad = 0;
		$again = 0;
		foreach ( $job['platforms'] as $k ) {
			if ( ! empty( $results[ $k ]['ok'] ) ) {
				$ok++;
			} elseif ( ! empty( $results[ $k ]['skipped'] ) ) {
				continue;
			} else {
				$bad++;
				$again += empty( $results[ $k ]['final'] ) ? 1 : 0;
			}
		}
		$attempts = (int) $job['attempts'] + 1;
		$fields   = array(
			'results'  => $results,
			'attempts' => $attempts,
		);
		if ( ! $bad && ! $ok ) {
			$fields['status'] = 'cancelled'; // Every platform was skipped.
		} elseif ( ! $bad ) {
			$fields['status']  = 'sent';
			$fields['sent_at'] = current_time( 'mysql', true );
		} elseif ( $again && $attempts < self::MAX_ATTEMPTS ) {
			$fields['status']       = 'scheduled'; // Try the failed ones again in 10 minutes.
			$fields['scheduled_at'] = gmdate( 'Y-m-d H:i:s', time() + self::RETRY_AFTER );
		} else {
			$fields['status'] = $ok ? 'partial' : 'failed';
			if ( $ok ) {
				$fields['sent_at'] = current_time( 'mysql', true );
			}
		}
		self::save( $id, $fields );
		$row = self::get( $id );
		do_action( 'apss_post_processed', $row );
		return $row;
	}
}
