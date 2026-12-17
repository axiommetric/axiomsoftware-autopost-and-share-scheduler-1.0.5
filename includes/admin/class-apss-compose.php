<?php
/**
 * Compose (write a post, post now or schedule it) and Queue (what's coming,
 * what went out).
 *
 * Who can use them: people who can edit other people's posts (Editors and
 * Administrators) by default. Change it with the 'apss_post_capability'
 * filter. Connections, Setup and Status stay Administrator-only.
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Compose {

	const DRAFT = 'apss_form_'; // + user id: the form, kept for a moment when something needs fixing.

	public static function cap() {
		return apply_filters( 'apss_post_capability', 'edit_others_posts' );
	}

	public static function init() {
		add_action( 'admin_post_apss_compose', array( __CLASS__, 'submit' ) );
		add_action( 'admin_post_apss_queue_action', array( __CLASS__, 'queue_action' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'apss-compose' ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'apss-compose', APSS_URL . 'assets/compose.js', array(), APSS_VERSION, true );
		$limits = array();
		foreach ( APSS_Platforms::all() as $k => $p ) {
			$limits[ $k ] = array(
				'label' => $p['label'],
				'limit' => (int) $p['limit'],
			);
		}
		wp_localize_script(
			'apss-compose',
			'APSS_COMPOSE',
			array(
				'platforms' => $limits,
				'vars'      => APSS_Placeholders::values( true ), // For counting characters.
				'i18n'      => array(
					'pick'     => __( 'Choose a picture', 'axiomsoftware-autopost-and-share-scheduler' ),
					'use'      => __( 'Use this picture', 'axiomsoftware-autopost-and-share-scheduler' ),
					'now'      => __( 'Post now', 'axiomsoftware-autopost-and-share-scheduler' ),
					'schedule' => __( 'Schedule post', 'axiomsoftware-autopost-and-share-scheduler' ),
					'save'     => __( 'Save changes', 'axiomsoftware-autopost-and-share-scheduler' ),
					'needpic'  => __( 'needs a picture', 'axiomsoftware-autopost-and-share-scheduler' ),
					'confirm'  => __( 'Post this now to the places you ticked?', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			)
		);
	}

	private static function back( $page, $msg, $ok = true, $extra = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $page, 'apss_msg' => rawurlencode( $msg ), 'apss_ok' => $ok ? 1 : 0 ), $extra ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/** Site-time "Y-m-d" and "H:i" for a UTC mysql date. */
	private static function local_parts( $utc ) {
		$ts = strtotime( $utc . ' UTC' );
		return array( wp_date( 'Y-m-d', $ts ), wp_date( 'H:i', $ts ) );
	}

	/* ------------------------------------------------------------------ *
	 * Compose
	 * ------------------------------------------------------------------ */

	public static function page() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'Not allowed.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		$edit = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$copy = isset( $_GET['copy'] ) ? absint( $_GET['copy'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$job  = null;
		if ( $edit ) {
			$job = APSS_Queue::get( $edit );
			if ( ! $job || 'scheduled' !== $job['status'] ) {
				$job  = null;
				$edit = 0;
			}
		} elseif ( $copy ) {
			$job = APSS_Queue::get( $copy );
		}
		$form = get_transient( self::DRAFT . get_current_user_id() );
		if ( is_array( $form ) ) {
			delete_transient( self::DRAFT . get_current_user_id() );
		}
		$v = array(
			'text'      => '',
			'texts'     => array(),
			'link'      => '',
			'image_id'  => 0,
			'image_alt' => '',
			'platforms' => array(),
			'mode'      => 'now',
			'date'      => wp_date( 'Y-m-d', time() + HOUR_IN_SECONDS ),
			'time'      => wp_date( 'H:00', time() + HOUR_IN_SECONDS ),
		);
		if ( $job ) {
			$v = array_merge( $v, array_intersect_key( $job, $v ) );
			if ( $edit ) {
				list( $v['date'], $v['time'] ) = self::local_parts( $job['scheduled_at'] );
				$v['mode']                     = 'later';
			}
		}
		if ( is_array( $form ) ) {
			$v    = array_merge( $v, array_intersect_key( $form, $v ) );
			$edit = isset( $form['edit'] ) ? (int) $form['edit'] : $edit;
		}
		$connected = array();
		foreach ( APSS_Platforms::all() as $k => $p ) {
			if ( APSS_Platforms::configured( $k ) ) {
				$connected[] = $k;
			}
		}
		if ( ! $job && ! is_array( $form ) ) {
			$v['platforms'] = $connected; // New post: everything connected is ticked.
		}
		$thumb  = $v['image_id'] ? wp_get_attachment_image_url( (int) $v['image_id'], 'medium' ) : '';
		$recent = get_posts(
			array(
				'post_type'      => array( 'post', 'page' ),
				'post_status'    => 'publish',
				'posts_per_page' => 40,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		$admin = current_user_can( APSS_Admin::CAP );
		?>
		<div class="wrap apss apss-compose">
			<?php APSS_Admin::header( 'apss-compose' ); ?>
			<?php if ( ! $connected ) : ?>
				<div class="apss-empty">
					<h2><?php esc_html_e( 'Connect a place to post to first', 'axiomsoftware-autopost-and-share-scheduler' ); ?></h2>
					<p><?php esc_html_e( 'Nothing is connected yet. It only takes a few minutes, and the Setup tab shows every step.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
					<?php if ( $admin ) : ?>
						<p><a class="button button-primary button-hero" href="<?php echo esc_url( admin_url( 'admin.php?page=apss-guide' ) ); ?>"><?php esc_html_e( 'Show me how', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a></p>
					<?php else : ?>
						<p><?php esc_html_e( 'Ask your site\'s administrator to connect your social accounts.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
					<?php endif; ?>
				</div>
			</div>
				<?php
				return;
			endif;
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="apss-compose-form" class="apss-compose-grid">
				<input type="hidden" name="action" value="apss_compose">
				<input type="hidden" name="edit" value="<?php echo (int) $edit; ?>">
				<?php wp_nonce_field( 'apss_compose' ); ?>

				<div class="apss-col-main">
					<?php if ( $edit ) : ?>
						<div class="apss-editing"><?php /* translators: %s: date */ printf( esc_html__( 'Editing a scheduled post. %s', 'axiomsoftware-autopost-and-share-scheduler' ), '<a href="' . esc_url( admin_url( 'admin.php?page=apss-queue' ) ) . '">' . esc_html__( 'Back to the queue', 'axiomsoftware-autopost-and-share-scheduler' ) . '</a>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
					<?php endif; ?>
					<div class="apss-box">
						<label for="apss-text" class="apss-label"><?php esc_html_e( 'What do you want to say?', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
						<textarea id="apss-text" name="text" rows="6" class="apss-big" placeholder="<?php esc_attr_e( 'Write your post here…', 'axiomsoftware-autopost-and-share-scheduler' ); ?>"><?php echo esc_textarea( $v['text'] ); ?></textarea>
						<div class="apss-counts" id="apss-counts" aria-live="polite"></div>
						<p class="apss-phhint"><?php
						$apss_d   = APSS_Placeholders::data();
						$apss_ex  = array( '{site}', '{day}' );
						foreach ( array_slice( array_keys( $apss_d['groups'] ), 0, 3 ) as $apss_g ) {
							$apss_ex[] = '{#' . $apss_g . '}';
						}
						foreach ( array_slice( array_keys( $apss_d['snippets'] ), 0, 2 ) as $apss_s ) {
							$apss_ex[] = '{' . $apss_s . '}';
						}
						/* translators: 1: examples, 2: link */
						printf( esc_html__( 'You can use placeholders like %1$s. %2$s', 'axiomsoftware-autopost-and-share-scheduler' ), '<code>' . implode( '</code> <code>', array_map( 'esc_html', $apss_ex ) ) . '</code>', '<a href="' . esc_url( admin_url( 'admin.php?page=apss-tags' ) ) . '">' . esc_html__( 'See them all, or add hashtag groups', 'axiomsoftware-autopost-and-share-scheduler' ) . '</a>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						?></p>
						<?php do_action( 'apss_text_tools', 'apss-text', 'compose' ); // Lets add-ons add tools (like an insert-placeholder builder) under the text box. ?>
					</div>

					<div class="apss-box">
						<label for="apss-link" class="apss-label"><?php esc_html_e( 'Link (optional)', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
						<input type="url" id="apss-link" name="link" class="apss-wide" value="<?php echo esc_attr( $v['link'] ); ?>" placeholder="https://">
						<?php if ( $recent ) : ?>
							<p class="apss-sub">
								<label for="apss-pickpost"><?php esc_html_e( 'or pick one of your posts:', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
								<select id="apss-pickpost">
									<option value=""><?php esc_html_e( '— Choose —', 'axiomsoftware-autopost-and-share-scheduler' ); ?></option>
									<?php foreach ( $recent as $p ) : ?>
										<option value="<?php echo esc_url( get_permalink( $p ) ); ?>" data-img="<?php echo (int) get_post_thumbnail_id( $p ); ?>" data-src="<?php echo esc_url( (string) get_the_post_thumbnail_url( $p, 'medium' ) ); ?>"><?php echo esc_html( wp_html_excerpt( get_the_title( $p ), 70, '…' ) ); ?></option>
									<?php endforeach; ?>
								</select>
							</p>
						<?php endif; ?>
						<p class="description"><?php esc_html_e( 'The link is added to the end of your post. Facebook and Bluesky show it as a preview card when there\'s no picture. Instagram can\'t show clickable links, so it\'s left off there.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
					</div>

					<div class="apss-box">
						<span class="apss-label"><?php esc_html_e( 'Picture (optional)', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span>
						<input type="hidden" name="image_id" id="apss-image-id" value="<?php echo (int) $v['image_id']; ?>">
						<div class="apss-pic" id="apss-pic"<?php echo $thumb ? '' : ' hidden'; ?>>
							<img src="<?php echo esc_url( (string) $thumb ); ?>" alt="" id="apss-pic-img">
							<button type="button" class="button-link apss-danger" id="apss-pic-remove"><?php esc_html_e( 'Remove picture', 'axiomsoftware-autopost-and-share-scheduler' ); ?></button>
						</div>
						<p><button type="button" class="button" id="apss-pic-choose"><?php echo $thumb ? esc_html__( 'Change picture', 'axiomsoftware-autopost-and-share-scheduler' ) : esc_html__( 'Add a picture', 'axiomsoftware-autopost-and-share-scheduler' ); ?></button></p>
						<p class="apss-field" id="apss-alt-wrap"<?php echo $thumb ? '' : ' hidden'; ?>>
							<label for="apss-alt"><?php esc_html_e( 'Describe the picture (alt text)', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
							<input type="text" id="apss-alt" name="image_alt" class="apss-wide" value="<?php echo esc_attr( $v['image_alt'] ); ?>" placeholder="<?php esc_attr_e( 'For people using screen readers. Leave blank to use the Media Library description.', 'axiomsoftware-autopost-and-share-scheduler' ); ?>">
						</p>
						<p class="description"><?php esc_html_e( 'Big pictures are resized automatically to fit each platform.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
					</div>
					<?php do_action( 'apss_compose_media', $v, $edit ? $edit : $copy ); // Lets add-ons add more media (like a video). ?>

					<details class="apss-box apss-variants" <?php echo $v['texts'] ? 'open' : ''; ?>>
						<summary class="apss-label"><?php esc_html_e( 'Different text for a platform (optional)', 'axiomsoftware-autopost-and-share-scheduler' ); ?></summary>
						<p class="description"><?php esc_html_e( 'Leave a box empty to use the main text. Handy when X\'s 280 characters is too short for what you wrote.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
						<?php foreach ( APSS_Platforms::all() as $k => $p ) : ?>
							<?php
							if ( ! in_array( $k, $connected, true ) ) {
								continue;
							}
							?>
							<p class="apss-variant" data-platform="<?php echo esc_attr( $k ); ?>">
								<label for="apss-t-<?php echo esc_attr( $k ); ?>"><strong><?php echo esc_html( $p['label'] ); ?></strong> <span class="apss-vcount" data-for="<?php echo esc_attr( $k ); ?>"></span></label>
								<textarea id="apss-t-<?php echo esc_attr( $k ); ?>" name="texts[<?php echo esc_attr( $k ); ?>]" rows="3" class="apss-wide" data-platform="<?php echo esc_attr( $k ); ?>"><?php echo esc_textarea( isset( $v['texts'][ $k ] ) ? $v['texts'][ $k ] : '' ); ?></textarea>
							</p>
						<?php endforeach; ?>
					</details>
				</div>

				<div class="apss-col-side">
					<div class="apss-box">
						<span class="apss-label"><?php esc_html_e( 'Post to', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span>
						<?php foreach ( APSS_Platforms::all() as $k => $p ) : ?>
							<?php if ( in_array( $k, $connected, true ) ) : ?>
								<label class="apss-plat"><input type="checkbox" name="platforms[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, (array) $v['platforms'], true ) ); ?>> <?php echo esc_html( $p['label'] ); ?>
									<?php if ( ! empty( $p['cost'] ) ) : ?><span class="apss-plat-note" title="<?php echo esc_attr( $p['cost'] ); ?>">💲 <?php esc_html_e( 'costs credits', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span><?php endif; ?>
									<?php if ( 'instagram' === $k ) : ?><span class="apss-plat-note apss-needpic" hidden><?php esc_html_e( 'needs a picture', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span><?php endif; ?>
								</label>
							<?php else : ?>
								<span class="apss-plat is-off"><?php echo esc_html( $p['label'] ); ?> <?php if ( $admin ) : ?><a href="<?php echo esc_url( admin_url( 'admin.php?page=apss-connections#apss-' . ( isset( $p['card'] ) ? $p['card'] : $k ) ) ); ?>"><?php esc_html_e( 'Connect', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a><?php else : ?><em><?php esc_html_e( 'not connected', 'axiomsoftware-autopost-and-share-scheduler' ); ?></em><?php endif; ?></span>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>

					<div class="apss-box">
						<span class="apss-label"><?php esc_html_e( 'When', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span>
						<label class="apss-when"><input type="radio" name="mode" value="now" <?php checked( 'now', $v['mode'] ); ?>> <?php esc_html_e( 'Right now', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
						<label class="apss-when"><input type="radio" name="mode" value="later" <?php checked( 'later', $v['mode'] ); ?>> <?php esc_html_e( 'Schedule for later', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
						<div class="apss-later" id="apss-later"<?php echo 'later' === $v['mode'] ? '' : ' hidden'; ?>>
							<label><?php esc_html_e( 'Date', 'axiomsoftware-autopost-and-share-scheduler' ); ?> <input type="date" name="date" value="<?php echo esc_attr( $v['date'] ); ?>" min="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>"></label>
							<label><?php esc_html_e( 'Time', 'axiomsoftware-autopost-and-share-scheduler' ); ?> <input type="time" name="time" value="<?php echo esc_attr( $v['time'] ); ?>"></label>
							<p class="description"><?php /* translators: %s: time zone */ printf( esc_html__( 'Your site\'s time zone: %s', 'axiomsoftware-autopost-and-share-scheduler' ), esc_html( wp_timezone_string() ) ); ?></p>
						</div>
						<p class="apss-submit"><button type="submit" class="button button-primary button-hero" id="apss-submit"><?php echo $edit ? esc_html__( 'Save changes', 'axiomsoftware-autopost-and-share-scheduler' ) : ( 'later' === $v['mode'] ? esc_html__( 'Schedule post', 'axiomsoftware-autopost-and-share-scheduler' ) : esc_html__( 'Post now', 'axiomsoftware-autopost-and-share-scheduler' ) ); ?></button></p>
						<?php if ( $edit ) : ?>
							<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=apss-queue' ) ); ?>"><?php esc_html_e( 'Cancel editing', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a></p>
						<?php endif; ?>
					</div>
				</div>
			</form>
		</div>
		<?php
	}

	public static function submit() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'Not allowed.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		check_admin_referer( 'apss_compose' );
		$in  = APSS_Admin::posted( array( 'text', 'texts', 'link', 'image_id', 'image_alt', 'platforms', 'mode', 'date', 'time', 'edit' ) );
		/**
		 * Extra fields an add-on puts on the Compose form (for example a video). Only fields
		 * named here are read, and they arrive already cleaned; add-ons validate them further.
		 */
		$extra = APSS_Admin::posted( array_map( 'sanitize_key', (array) apply_filters( 'apss_compose_fields', array() ) ) );
		$form = array(
			'text'      => isset( $in['text'] ) ? sanitize_textarea_field( $in['text'] ) : '',
			'texts'     => array(),
			'link'      => isset( $in['link'] ) ? sanitize_text_field( $in['link'] ) : '',
			'image_id'  => isset( $in['image_id'] ) ? absint( $in['image_id'] ) : 0,
			'image_alt' => isset( $in['image_alt'] ) ? sanitize_text_field( $in['image_alt'] ) : '',
			'platforms' => isset( $in['platforms'] ) ? array_map( 'sanitize_key', (array) $in['platforms'] ) : array(),
			'mode'      => isset( $in['mode'] ) && 'later' === $in['mode'] ? 'later' : 'now',
			'date'      => isset( $in['date'] ) ? sanitize_text_field( $in['date'] ) : '',
			'time'      => isset( $in['time'] ) ? sanitize_text_field( $in['time'] ) : '',
			'edit'      => isset( $in['edit'] ) ? absint( $in['edit'] ) : 0,
		);
		foreach ( isset( $in['texts'] ) ? (array) $in['texts'] : array() as $k => $t ) {
			$form['texts'][ sanitize_key( $k ) ] = sanitize_textarea_field( $t );
		}
		$form = (array) apply_filters( 'apss_compose_form', $form, $extra ); // Add-ons add their own fields, like a video.
		$fail = function ( $msg ) use ( $form, $extra ) {
			do_action( 'apss_compose_failed', $extra ); // Add-ons can keep their fields for the form.
			set_transient( self::DRAFT . get_current_user_id(), $form, 10 * MINUTE_IN_SECONDS );
			$back = $form['edit'] ? array( 'edit' => $form['edit'] ) : array();
			self::back( 'apss-compose', $msg, false, $back );
		};
		$job = APSS_Queue::clean( $form );
		if ( is_wp_error( $job ) ) {
			$fail( $job->get_error_message() );
		}
		$when = time();
		if ( 'later' === $form['mode'] ) {
			$dt = DateTime::createFromFormat( 'Y-m-d H:i', $form['date'] . ' ' . $form['time'], wp_timezone() );
			if ( ! $dt ) {
				$fail( __( 'Pick a date and time for the post.', 'axiomsoftware-autopost-and-share-scheduler' ) );
			}
			$when = $dt->getTimestamp();
			if ( $when < time() - 60 ) {
				$fail( __( 'That time has already passed. Pick a time in the future, or choose "Right now".', 'axiomsoftware-autopost-and-share-scheduler' ) );
			}
		}
		if ( $form['edit'] ) {
			$r = APSS_Queue::edit( $form['edit'], $job, $when );
			if ( is_wp_error( $r ) ) {
				$fail( $r->get_error_message() );
			}
			$id = $form['edit'];
		} else {
			$id = APSS_Queue::create( $job, $when );
			if ( is_wp_error( $id ) ) {
				$fail( $id->get_error_message() );
			}
		}
		do_action( 'apss_compose_saved', $id, $extra ); // Add-ons save their own fields (before a "Right now" post goes out).
		if ( 'now' === $form['mode'] ) {
			$row = APSS_Queue::send( $id );
			self::back( 'apss-queue', self::summary( $row ), $row && 'sent' === $row['status'], array( 'view' => 'scheduled' === $row['status'] ? 'upcoming' : 'history', 'hl' => $id ) );
		}
		/* translators: %s: date and time */
		self::back( 'apss-queue', sprintf( $form['edit'] ? __( 'Changes saved. It goes out %s.', 'axiomsoftware-autopost-and-share-scheduler' ) : __( 'Scheduled for %s.', 'axiomsoftware-autopost-and-share-scheduler' ), wp_date( 'l, M j \a\t g:i a', $when ) ), true, array( 'hl' => $id ) );
	}

	/** "Posted to Bluesky and X. Facebook failed: …" */
	public static function summary( $row ) {
		if ( ! $row ) {
			return __( 'Something went wrong.', 'axiomsoftware-autopost-and-share-scheduler' );
		}
		$ok   = array();
		$bad  = array();
		$skip = array();
		$wait = 'scheduled' === $row['status'];
		foreach ( $row['platforms'] as $k ) {
			$p     = APSS_Platforms::get( $k );
			$label = $p ? $p['label'] : $k;
			if ( ! empty( $row['results'][ $k ]['ok'] ) ) {
				$ok[] = $label;
			} elseif ( ! empty( $row['results'][ $k ]['skipped'] ) ) {
				$skip[] = $row['results'][ $k ]['error'];
			} elseif ( isset( $row['results'][ $k ] ) ) {
				$bad[] = $label . ': ' . $row['results'][ $k ]['error'];
			}
		}
		$msg = $ok ? sprintf( /* translators: %s: list of platforms */ __( 'Posted to %s.', 'axiomsoftware-autopost-and-share-scheduler' ), implode( ', ', $ok ) ) : '';
		if ( $bad ) {
			$msg .= ' ' . ( $wait ? __( 'Will try again in 10 minutes —', 'axiomsoftware-autopost-and-share-scheduler' ) : __( 'Didn\'t work —', 'axiomsoftware-autopost-and-share-scheduler' ) ) . ' ' . implode( ' · ', $bad );
		}
		if ( $skip ) {
			$msg .= ' ' . implode( ' ', $skip );
		}
		if ( '' === trim( $msg ) && ! empty( $row['results']['_note']['error'] ) ) {
			$msg = $row['results']['_note']['error'];
		}
		return trim( $msg );
	}

	/* ------------------------------------------------------------------ *
	 * Queue
	 * ------------------------------------------------------------------ */

	private static function action_url( $do, $id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=apss_queue_action&do=' . $do . '&id=' . (int) $id ), 'apss_q_' . $do . '_' . (int) $id );
	}

	public static function queue_page() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'Not allowed.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		$view  = isset( $_GET['view'] ) && 'history' === $_GET['view'] ? 'history' : 'upcoming'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$hl    = isset( $_GET['hl'] ) ? absint( $_GET['hl'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per   = 30;
		$jobs  = APSS_Queue::list_jobs( $view, $per, ( $paged - 1 ) * $per );
		$total = APSS_Queue::count( $view );
		$base  = admin_url( 'admin.php?page=apss-queue' );
		?>
		<div class="wrap apss apss-queue">
			<?php APSS_Admin::header( 'apss-queue' ); ?>
			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( $base ); ?>" class="<?php echo 'upcoming' === $view ? 'current' : ''; ?>"><?php esc_html_e( 'Coming up', 'axiomsoftware-autopost-and-share-scheduler' ); ?> <span class="count">(<?php echo (int) APSS_Queue::count( 'upcoming' ); ?>)</span></a> |</li>
				<li><a href="<?php echo esc_url( add_query_arg( 'view', 'history', $base ) ); ?>" class="<?php echo 'history' === $view ? 'current' : ''; ?>"><?php esc_html_e( 'History', 'axiomsoftware-autopost-and-share-scheduler' ); ?> <span class="count">(<?php echo (int) APSS_Queue::count( 'history' ); ?>)</span></a></li>
			</ul>
			<p class="apss-qnew"><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=apss-compose' ) ); ?>"><?php esc_html_e( 'Write a new post', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a></p>
			<br class="clear">
			<?php if ( ! $jobs ) : ?>
				<div class="apss-empty"><p><?php echo 'upcoming' === $view ? esc_html__( 'Nothing scheduled. Posts you schedule on the Compose tab wait here until it\'s their time.', 'axiomsoftware-autopost-and-share-scheduler' ) : esc_html__( 'Nothing posted yet.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p></div>
			<?php else : ?>
				<div class="apss-qlist">
				<?php foreach ( $jobs as $j ) : ?>
					<?php self::row( $j, $view, $hl ); ?>
				<?php endforeach; ?>
				</div>
				<?php
				$pages = (int) ceil( $total / $per );
				if ( $pages > 1 ) {
					echo '<div class="tablenav"><div class="tablenav-pages">' . paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $pages ) ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				?>
			<?php endif; ?>
			<?php if ( 'history' === $view ) : ?>
				<p class="description"><?php /* translators: %d: days */ printf( esc_html__( 'History is kept for %d days.', 'axiomsoftware-autopost-and-share-scheduler' ), (int) APSS_Queue::keep_days() ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function row( $j, $view, $hl ) {
		$labels = array(
			'scheduled' => __( 'Scheduled', 'axiomsoftware-autopost-and-share-scheduler' ),
			'sending'   => __( 'Sending…', 'axiomsoftware-autopost-and-share-scheduler' ),
			'sent'      => __( 'Posted', 'axiomsoftware-autopost-and-share-scheduler' ),
			'partial'   => __( 'Partly posted', 'axiomsoftware-autopost-and-share-scheduler' ),
			'failed'    => __( 'Didn\'t post', 'axiomsoftware-autopost-and-share-scheduler' ),
			'cancelled' => __( 'Cancelled', 'axiomsoftware-autopost-and-share-scheduler' ),
		);
		$auto  = $j['post_id'] && in_array( $j['source'], APSS_Auto::sources(), true );
		if ( $auto && 'scheduled' === $j['status'] && '' === $j['text'] && class_exists( 'APSS_Auto' ) && get_post( $j['post_id'] ) ) {
			if ( 'auto' === $j['source'] && ! $j['attempts'] ) {
				$j['platforms'] = APSS_Auto::post_platforms( $j['post_id'] );
			}
			$j = APSS_Auto::fill( $j, get_post( $j['post_id'] ) ); // Preview what will be posted.
		}
		$j = apply_filters( 'apss_preview_job', $j ); // Add-ons show their changes too (a video, an image card...).
		$when  = 'upcoming' === $view ? strtotime( $j['scheduled_at'] . ' UTC' ) : strtotime( ( $j['sent_at'] ? $j['sent_at'] : $j['updated_at'] ) . ' UTC' );
		$thumb = $j['image_id'] ? wp_get_attachment_image_url( $j['image_id'], 'thumbnail' ) : '';
		$text  = '' !== $j['text'] ? $j['text'] : ( $j['texts'] ? reset( $j['texts'] ) : '' );
		if ( 'scheduled' === $j['status'] ) {
			$text = APSS_Placeholders::render( $text, APSS_Placeholders::values() ); // Show it the way it will go out.
		}
		$short = mb_strlen( $text ) > 260 ? rtrim( mb_substr( $text, 0, 260 ) ) . '…' : $text;
		$retry = 'scheduled' === $j['status'] && $j['attempts'] > 0;
		?>
		<div class="apss-qitem is-<?php echo esc_attr( $j['status'] ); ?><?php echo (int) $hl === (int) $j['id'] ? ' is-hl' : ''; ?>" id="apss-job-<?php echo (int) $j['id']; ?>">
			<div class="apss-qwhen">
				<strong><?php echo esc_html( wp_date( 'M j', $when ) ); ?></strong>
				<span><?php echo esc_html( wp_date( 'g:i a', $when ) ); ?></span>
				<span class="apss-qstatus"><?php echo esc_html( $retry ? __( 'Trying again', 'axiomsoftware-autopost-and-share-scheduler' ) : $labels[ $j['status'] ] ); ?></span>
			</div>
			<?php if ( $thumb ) : ?><img class="apss-qthumb" src="<?php echo esc_url( $thumb ); ?>" alt=""><?php endif; ?>
			<div class="apss-qbody">
				<p class="apss-qtext"><?php echo esc_html( preg_replace( "/\n{2,}/", "\n", $short ) ); ?></p>
				<?php do_action( 'apss_queue_item', $j ); // Add-ons can show more (like a video). ?>
				<?php if ( $j['link'] ) : ?><p class="apss-qlink">🔗 <a href="<?php echo esc_url( $j['link'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( wp_html_excerpt( $j['link'], 80, '…' ) ); ?></a></p><?php endif; ?>
				<ul class="apss-qplats">
				<?php
				foreach ( $j['platforms'] as $k ) :
					$p = APSS_Platforms::get( $k );
					$r = isset( $j['results'][ $k ] ) ? $j['results'][ $k ] : null;
					$c = $r ? ( ! empty( $r['ok'] ) ? 'is-ok' : ( ! empty( $r['skipped'] ) ? 'is-skip' : 'is-bad' ) ) : ( isset( $j['skip'][ $k ] ) ? 'is-skip' : 'is-wait' );
					?>
					<li class="<?php echo esc_attr( $c ); ?>">
						<?php echo esc_html( $p ? $p['label'] : $k ); ?>
						<?php if ( $r && ! empty( $r['ok'] ) && ! empty( $r['url'] ) ) : ?> <a href="<?php echo esc_url( $r['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a><?php endif; ?>
						<?php if ( $r && empty( $r['ok'] ) ) : ?><span class="apss-qerr"><?php echo esc_html( $r['error'] ); ?></span><?php endif; ?>
						<?php if ( ! $r && isset( $j['skip'][ $k ] ) ) : ?><span class="apss-qerr"><?php echo esc_html( $j['skip'][ $k ] ); ?></span><?php endif; ?>
					</li>
				<?php endforeach; ?>
				</ul>
				<?php if ( ! empty( $j['results']['_note']['error'] ) ) : ?>
					<p class="apss-qnote"><?php echo esc_html( $j['results']['_note']['error'] ); ?></p>
				<?php endif; ?>
				<?php if ( $auto && 'scheduled' === $j['status'] ) : ?>
					<p class="apss-qnote"><?php esc_html_e( 'Auto-share: the text is read from the post when it goes out, so edits to the post are included.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
				<?php endif; ?>
				<?php if ( $j['post_id'] && get_post( $j['post_id'] ) ) : ?>
					<p class="apss-qfrom"><?php /* translators: %s: post title */ printf( esc_html__( 'Shared from: %s', 'axiomsoftware-autopost-and-share-scheduler' ), '<a href="' . esc_url( (string) get_edit_post_link( $j['post_id'] ) ) . '">' . esc_html( get_the_title( $j['post_id'] ) ) . '</a>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
				<?php endif; ?>
			</div>
			<div class="apss-qactions">
				<?php if ( 'scheduled' === $j['status'] ) : ?>
					<?php if ( $auto ) : ?>
						<a class="button" href="<?php echo esc_url( (string) get_edit_post_link( $j['post_id'] ) ); ?>#apss-share" title="<?php esc_attr_e( 'Change the text in the post\'s "Share on social" box', 'axiomsoftware-autopost-and-share-scheduler' ); ?>"><?php esc_html_e( 'Edit', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a>
					<?php else : ?>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=apss-compose&edit=' . (int) $j['id'] ) ); ?>"><?php esc_html_e( 'Edit', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a>
					<?php endif; ?>
					<a class="button" href="<?php echo esc_url( self::action_url( 'now', $j['id'] ) ); ?>" data-apss-confirm="<?php echo esc_attr( __( 'Post this now?', 'axiomsoftware-autopost-and-share-scheduler' ) ); ?>"><?php esc_html_e( 'Post now', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a>
					<a class="button-link apss-danger" href="<?php echo esc_url( self::action_url( 'cancel', $j['id'] ) ); ?>" data-apss-confirm="<?php echo esc_attr( __( 'Cancel this post? It won\'t go out.', 'axiomsoftware-autopost-and-share-scheduler' ) ); ?>"><?php esc_html_e( 'Cancel', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a>
				<?php elseif ( 'sending' !== $j['status'] ) : ?>
					<?php if ( in_array( $j['status'], array( 'failed', 'partial' ), true ) ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( self::action_url( 'retry', $j['id'] ) ); ?>"><?php esc_html_e( 'Try again', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a>
					<?php endif; ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=apss-compose&copy=' . (int) $j['id'] ) ); ?>"><?php esc_html_e( 'Use again', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a>
					<a class="button-link apss-danger" href="<?php echo esc_url( self::action_url( 'delete', $j['id'] ) ); ?>" data-apss-confirm="<?php echo esc_attr( __( 'Remove this from the history? (It isn\'t deleted from the social sites.)', 'axiomsoftware-autopost-and-share-scheduler' ) ); ?>"><?php esc_html_e( 'Remove', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	public static function queue_action() {
		$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		if ( ! current_user_can( self::cap() ) || ! wp_verify_nonce( isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '', 'apss_q_' . $do . '_' . $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		switch ( $do ) {
			case 'now':
				$row = APSS_Queue::get( $id );
				if ( $row && 'scheduled' === $row['status'] ) {
					APSS_Queue::edit( $id, $row, time() );
					$row = APSS_Queue::send( $id );
					self::back( 'apss-queue', self::summary( $row ), $row && 'sent' === $row['status'], array( 'view' => $row && 'scheduled' === $row['status'] ? 'upcoming' : 'history', 'hl' => $id ) );
				}
				self::back( 'apss-queue', __( 'That post isn\'t waiting any more.', 'axiomsoftware-autopost-and-share-scheduler' ), false );
				break;
			case 'cancel':
				$ok = APSS_Queue::cancel( $id );
				self::back( 'apss-queue', $ok ? __( 'Cancelled. It\'s in History if you want to use it again.', 'axiomsoftware-autopost-and-share-scheduler' ) : __( 'That post isn\'t waiting any more.', 'axiomsoftware-autopost-and-share-scheduler' ), $ok );
				break;
			case 'retry':
				if ( APSS_Queue::retry( $id ) ) {
					$row = APSS_Queue::send( $id );
					self::back( 'apss-queue', self::summary( $row ), $row && 'sent' === $row['status'], array( 'view' => $row && 'scheduled' === $row['status'] ? 'upcoming' : 'history', 'hl' => $id ) );
				}
				self::back( 'apss-queue', __( 'There\'s nothing to try again for that post.', 'axiomsoftware-autopost-and-share-scheduler' ), false, array( 'view' => 'history' ) );
				break;
			case 'delete':
				$ok = APSS_Queue::delete( $id );
				self::back( 'apss-queue', $ok ? __( 'Removed from the history.', 'axiomsoftware-autopost-and-share-scheduler' ) : __( 'Couldn\'t remove that one.', 'axiomsoftware-autopost-and-share-scheduler' ), $ok, array( 'view' => 'history' ) );
				break;
		}
		self::back( 'apss-queue', __( 'Unknown action.', 'axiomsoftware-autopost-and-share-scheduler' ), false );
	}
}
