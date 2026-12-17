<?php
/**
 * Auto-share screens: the Auto-share tab, the "Share on social" box on each
 * post, and the "Share now" link in the posts list.
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Auto_Admin {

	const SLUG = 'apss-auto';

	public static function init() {
		add_action( 'admin_post_apss_auto_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_apss_share_now', array( __CLASS__, 'share_now' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_box' ), 20, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_filter( 'page_row_actions', array( __CLASS__, 'row_action' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'shared_notice' ) );
	}

	/* ---------------- The Auto-share tab ---------------- */

	public static function page() {
		if ( ! current_user_can( APSS_Admin::CAP ) ) {
			return;
		}
		$s         = APSS_Auto::settings();
		$connected = array();
		foreach ( APSS_Platforms::all() as $k => $p ) {
			if ( APSS_Platforms::configured( $k ) ) {
				$connected[ $k ] = $p;
			}
		}
		$cats = get_categories( array( 'hide_empty' => false ) );
		?>
		<div class="wrap apss apss-auto">
			<?php APSS_Admin::header( self::SLUG ); ?>
			<p class="apss-intro"><?php esc_html_e( 'Share your new WordPress posts automatically. When you publish, the post is added to the Queue and goes out a few minutes later with its title, a short summary and the link.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="apss-compose-grid">
				<input type="hidden" name="action" value="apss_auto_save">
				<?php wp_nonce_field( 'apss_auto_save' ); ?>
				<div class="apss-col-main">
					<div class="apss-box apss-switch-box">
						<label class="apss-switch"><input type="checkbox" name="enabled" value="1" <?php checked( $s['enabled'] ); ?>> <strong><?php esc_html_e( 'Share new posts automatically', 'axiomsoftware-autopost-and-share-scheduler' ); ?></strong></label>
						<p class="description"><?php esc_html_e( 'Turn this off to stop all auto-sharing. You can still share any post by hand with "Share now".', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
					</div>

					<div class="apss-box">
						<label for="apss-template" class="apss-label"><?php esc_html_e( 'What the post says', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
						<textarea id="apss-template" name="template" rows="4" class="apss-big"><?php echo esc_textarea( $s['template'] ); ?></textarea>
						<?php do_action( 'apss_text_tools', 'apss-template', 'auto' ); ?>
						<p class="description"><?php esc_html_e( 'The words in {curly brackets} are filled in from your post. The link to the post is added at the end by itself.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
						<table class="apss-ph">
							<?php foreach ( APSS_Auto::placeholders() as $tag => $what ) : ?>
								<tr><td><code><?php echo esc_html( $tag ); ?></code></td><td><?php echo esc_html( $what ); ?></td></tr>
							<?php endforeach; ?>
						</table>
						<p class="description"><?php /* translators: %s: link */ printf( esc_html__( 'Your hashtag groups {#name} and saved text {name} work here too. %s', 'axiomsoftware-autopost-and-share-scheduler' ), '<a href="' . esc_url( admin_url( 'admin.php?page=apss-tags' ) ) . '">' . esc_html__( 'Hashtags & Placeholders', 'axiomsoftware-autopost-and-share-scheduler' ) . '</a>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
					</div>

					<details class="apss-box apss-variants" <?php echo $s['templates'] ? 'open' : ''; ?>>
						<summary class="apss-label"><?php esc_html_e( 'Different text for a platform (optional)', 'axiomsoftware-autopost-and-share-scheduler' ); ?></summary>
						<p class="description"><?php esc_html_e( 'Leave a box empty to use the text above. For example, a shorter one for X, or one with hashtags for Instagram.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
						<?php foreach ( APSS_Platforms::all() as $k => $p ) : ?>
							<p>
								<label for="apss-tpl-<?php echo esc_attr( $k ); ?>"><strong><?php echo esc_html( $p['label'] ); ?></strong> <span class="apss-muted"><?php /* translators: %d: characters */ printf( esc_html__( 'up to %d characters', 'axiomsoftware-autopost-and-share-scheduler' ), (int) $p['limit'] ); ?></span></label>
								<textarea id="apss-tpl-<?php echo esc_attr( $k ); ?>" name="templates[<?php echo esc_attr( $k ); ?>]" rows="2" class="apss-wide"><?php echo esc_textarea( isset( $s['templates'][ $k ] ) ? $s['templates'][ $k ] : '' ); ?></textarea>
							</p>
						<?php endforeach; ?>
					</details>

					<div class="apss-box">
						<span class="apss-label"><?php esc_html_e( 'Picture', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span>
						<label class="apss-when"><input type="radio" name="picture" value="card" <?php checked( 'card', $s['picture'] ); ?>> <?php esc_html_e( 'Link preview card (recommended)', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
						<p class="description apss-indent"><?php esc_html_e( 'Shows the post\'s picture, title and link in a box people can click. Best for getting visitors to your site.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
						<label class="apss-when"><input type="radio" name="picture" value="featured" <?php checked( 'featured', $s['picture'] ); ?>> <?php esc_html_e( 'Featured image as a picture post', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
						<p class="description apss-indent"><?php esc_html_e( 'Posts the featured image full size, with the link in the text. Pictures get noticed more, but fewer people click through.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
						<p class="description"><?php esc_html_e( 'Instagram always uses the featured image. Posts without one are skipped on Instagram.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
					</div>
				</div>

				<div class="apss-col-side">
					<div class="apss-box">
						<span class="apss-label"><?php esc_html_e( 'Share to', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span>
						<?php if ( ! $connected ) : ?>
							<p><?php esc_html_e( 'Nothing is connected yet.', 'axiomsoftware-autopost-and-share-scheduler' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=apss-guide' ) ); ?>"><?php esc_html_e( 'Show me how', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a></p>
						<?php endif; ?>
						<?php foreach ( $connected as $k => $p ) : ?>
							<label class="apss-plat"><input type="checkbox" name="platforms[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( ! $s['platforms'] || in_array( $k, $s['platforms'], true ) ); ?>> <?php echo esc_html( $p['label'] ); ?>
								<?php if ( ! empty( $p['cost'] ) ) : ?><span class="apss-plat-note" title="<?php echo esc_attr( $p['cost'] ); ?>">💲 <?php esc_html_e( 'costs credits', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span><?php endif; ?>
							</label>
						<?php endforeach; ?>
					</div>

					<div class="apss-box">
						<span class="apss-label"><?php esc_html_e( 'What gets shared', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span>
						<?php foreach ( APSS_Auto::post_types() as $k => $label ) : ?>
							<label class="apss-plat"><input type="checkbox" name="types[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, $s['types'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</div>

					<?php if ( $cats ) : ?>
					<div class="apss-box">
						<span class="apss-label"><?php esc_html_e( 'Categories', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span>
						<label class="apss-when"><input type="radio" name="cats_mode" value="all" <?php checked( 'all', $s['cats_mode'] ); ?>> <?php esc_html_e( 'All categories', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
						<label class="apss-when"><input type="radio" name="cats_mode" value="only" <?php checked( 'only', $s['cats_mode'] ); ?>> <?php esc_html_e( 'Only these:', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
						<label class="apss-when"><input type="radio" name="cats_mode" value="except" <?php checked( 'except', $s['cats_mode'] ); ?>> <?php esc_html_e( 'All except these:', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
						<div class="apss-catlist" id="apss-catlist"<?php echo 'all' === $s['cats_mode'] ? ' hidden' : ''; ?>>
							<?php foreach ( $cats as $c ) : ?>
								<label><input type="checkbox" name="cats[]" value="<?php echo (int) $c->term_id; ?>" <?php checked( in_array( (int) $c->term_id, $s['cats'], true ) ); ?>> <?php echo esc_html( $c->name ); ?></label>
							<?php endforeach; ?>
						</div>
					</div>
					<?php endif; ?>

					<div class="apss-box">
						<span class="apss-label"><?php esc_html_e( 'Each new post', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span>
						<label class="apss-when"><input type="radio" name="default_on" value="1" <?php checked( $s['default_on'] ); ?>> <?php esc_html_e( 'Is shared unless I say not to', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
						<label class="apss-when"><input type="radio" name="default_on" value="0" <?php checked( ! $s['default_on'] ); ?>> <?php esc_html_e( 'Is only shared when I tick "Share"', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
						<p class="description"><?php esc_html_e( 'Each post has a "Share on social" box in the editor where you can choose.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
					</div>

					<div class="apss-box">
						<label for="apss-delay" class="apss-label"><?php esc_html_e( 'Wait before sharing', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
						<input type="number" id="apss-delay" name="delay" min="1" max="1440" value="<?php echo (int) $s['delay']; ?>" class="small-text"> <?php esc_html_e( 'minutes', 'axiomsoftware-autopost-and-share-scheduler' ); ?>
						<p class="description"><?php esc_html_e( 'Gives you time to fix a typo after you publish. Changes you make in that time are included.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
					</div>

					<p><button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save auto-share settings', 'axiomsoftware-autopost-and-share-scheduler' ); ?></button></p>
				</div>
			</form>
		</div>
		<?php
	}

	public static function save() {
		if ( ! current_user_can( APSS_Admin::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you can\'t do that.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		check_admin_referer( 'apss_auto_save' );
		$in = APSS_Admin::posted( array( 'enabled', 'platforms', 'template', 'templates', 'picture', 'types', 'cats_mode', 'cats', 'default_on', 'delay' ) );
		$s  = APSS_Auto::save_settings( $in );
		$msg = $s['enabled'] ? __( 'Saved. New posts will be shared automatically.', 'axiomsoftware-autopost-and-share-scheduler' ) : __( 'Saved. Auto-share is off.', 'axiomsoftware-autopost-and-share-scheduler' );
		$typos = APSS_Placeholders::unknown( $s['template'] . ' ' . implode( ' ', $s['templates'] ), true );
		if ( $typos ) {
			/* translators: %s: placeholders */
			$msg = sprintf( __( 'Saved, but these placeholders don\'t exist and will show as typed: %s. Check the spelling on the Hashtags & Placeholders page.', 'axiomsoftware-autopost-and-share-scheduler' ), implode( ', ', $typos ) );
		} elseif ( $s['enabled'] && ! $s['types'] ) {
			$msg = __( 'Saved, but nothing is ticked under "What gets shared", so nothing will be auto-shared.', 'axiomsoftware-autopost-and-share-scheduler' );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'apss_msg' => rawurlencode( $msg ), 'apss_ok' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ---------------- The "Share on social" box ---------------- */

	private static function box_types() {
		$s = APSS_Auto::settings();
		return array_unique( array_merge( $s['types'], array( 'post' ) ) );
	}

	public static function meta_box() {
		if ( ! current_user_can( APSS_Compose::cap() ) ) {
			return;
		}
		foreach ( self::box_types() as $type ) {
			add_meta_box( 'apss-share', __( 'Share on social', 'axiomsoftware-autopost-and-share-scheduler' ), array( __CLASS__, 'render_box' ), $type, 'side', 'default' );
		}
	}

	public static function render_box( $post ) {
		$s      = APSS_Auto::settings();
		$choice = (string) get_post_meta( $post->ID, APSS_Auto::M_SHARE, true );
		$text   = (string) get_post_meta( $post->ID, APSS_Auto::M_TEXT, true );
		$job    = APSS_Auto::last_job( $post->ID );
		$auto   = $s['enabled'] && in_array( $post->post_type, $s['types'], true );
		wp_nonce_field( 'apss_box', 'apss_box_nonce' );
		?>
		<div class="apss-sharebox">
			<?php if ( $job ) : ?>
				<p class="apss-sb-status"><?php echo wp_kses_post( self::job_line( $job ) ); ?></p>
			<?php endif; ?>

			<?php if ( $auto && ! get_post_meta( $post->ID, APSS_Auto::M_JOB, true ) ) : ?>
				<p><strong><?php esc_html_e( 'When this is published:', 'axiomsoftware-autopost-and-share-scheduler' ); ?></strong></p>
				<p>
					<label><input type="radio" name="apss_share" value="" <?php checked( '', $choice ); ?>> <?php echo esc_html( $s['default_on'] ? __( 'Share it (default)', 'axiomsoftware-autopost-and-share-scheduler' ) : __( 'Don\'t share it (default)', 'axiomsoftware-autopost-and-share-scheduler' ) ); ?></label><br>
					<label><input type="radio" name="apss_share" value="<?php echo $s['default_on'] ? 'no' : 'yes'; ?>" <?php checked( $s['default_on'] ? 'no' : 'yes', $choice ); ?>> <?php echo esc_html( $s['default_on'] ? __( 'Don\'t share it', 'axiomsoftware-autopost-and-share-scheduler' ) : __( 'Share it', 'axiomsoftware-autopost-and-share-scheduler' ) ); ?></label>
				</p>
			<?php elseif ( ! $s['enabled'] && current_user_can( APSS_Admin::CAP ) ) : ?>
				<p class="description"><?php /* translators: %s: link */ printf( esc_html__( 'Auto-share is off. %s', 'axiomsoftware-autopost-and-share-scheduler' ), '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Turn it on', 'axiomsoftware-autopost-and-share-scheduler' ) . '</a>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<?php endif; ?>

			<p>
				<label for="apss-own-text"><strong><?php esc_html_e( 'Your own text (optional)', 'axiomsoftware-autopost-and-share-scheduler' ); ?></strong></label>
				<textarea id="apss-own-text" name="apss_text" rows="4" style="width:100%" placeholder="<?php echo esc_attr( $s['template'] ); ?>"><?php echo esc_textarea( $text ); ?></textarea>
				<?php do_action( 'apss_text_tools', 'apss-own-text', 'post' ); ?>
				<span class="description"><?php esc_html_e( 'Leave empty to use the auto-share text. {title} and {excerpt} work here too. The link is added for you.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span>
			</p>

			<?php do_action( 'apss_share_box', $post ); // Add-ons can add their own settings here. ?>

			<?php if ( 'publish' === $post->post_status ) : ?>
				<p><a class="button" href="<?php echo esc_url( self::share_url( $post->ID ) ); ?>" data-apss-confirm="<?php echo esc_attr( __( 'Share this post now? (Save any changes first.)', 'axiomsoftware-autopost-and-share-scheduler' ) ); ?>"><?php esc_html_e( 'Share now', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** One line about the latest share of a post. */
	private static function job_line( $job ) {
		$queue = admin_url( 'admin.php?page=apss-queue' . ( 'scheduled' === $job['status'] ? '' : '&view=history' ) . '#apss-job-' . $job['id'] );
		$link  = '<a href="' . esc_url( $queue ) . '">' . esc_html__( 'See it in the Queue', 'axiomsoftware-autopost-and-share-scheduler' ) . '</a>';
		switch ( $job['status'] ) {
			case 'scheduled':
				/* translators: 1: time, 2: link */
				return sprintf( esc_html__( '⏳ Will be shared at %1$s. %2$s', 'axiomsoftware-autopost-and-share-scheduler' ), esc_html( wp_date( 'M j, g:i a', strtotime( $job['scheduled_at'] . ' UTC' ) ) ), $link );
			case 'sending':
				return esc_html__( '⏳ Sharing now…', 'axiomsoftware-autopost-and-share-scheduler' );
			case 'sent':
				/* translators: 1: time, 2: link */
				return sprintf( esc_html__( '✅ Shared %1$s. %2$s', 'axiomsoftware-autopost-and-share-scheduler' ), esc_html( wp_date( 'M j, g:i a', strtotime( $job['sent_at'] . ' UTC' ) ) ), $link );
			case 'partial':
				/* translators: %s: link */
				return sprintf( esc_html__( '⚠️ Shared to some places, not all. %s', 'axiomsoftware-autopost-and-share-scheduler' ), $link );
			case 'failed':
				/* translators: %s: link */
				return sprintf( esc_html__( '❌ Sharing didn\'t work. %s', 'axiomsoftware-autopost-and-share-scheduler' ), $link );
			default:
				$note = ! empty( $job['results']['_note']['error'] ) ? $job['results']['_note']['error'] : __( 'Not shared.', 'axiomsoftware-autopost-and-share-scheduler' );
				return esc_html( $note ) . ' ' . $link;
		}
	}

	public static function save_box( $post_id, $post ) {
		if ( ! isset( $_POST['apss_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['apss_box_nonce'] ) ), 'apss_box' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( APSS_Compose::cap() ) ) {
			return;
		}
		if ( isset( $_POST['apss_share'] ) ) {
			$choice = sanitize_key( wp_unslash( $_POST['apss_share'] ) );
			if ( in_array( $choice, array( 'yes', 'no' ), true ) ) {
				update_post_meta( $post_id, APSS_Auto::M_SHARE, $choice );
			} else {
				delete_post_meta( $post_id, APSS_Auto::M_SHARE );
			}
		}
		$text = isset( $_POST['apss_text'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['apss_text'] ) ) ) : '';
		if ( '' !== $text ) {
			update_post_meta( $post_id, APSS_Auto::M_TEXT, $text );
		} else {
			delete_post_meta( $post_id, APSS_Auto::M_TEXT );
		}
		do_action( 'apss_share_box_save', $post_id, $post );
		// The block editor saves this box just after publishing, so check again now.
		APSS_Auto::maybe_queue( $post );
	}

	/* ---------------- Share now ---------------- */

	private static function share_url( $post_id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=apss_share_now&post=' . (int) $post_id ), 'apss_share_' . (int) $post_id );
	}

	public static function row_action( $actions, $post ) {
		if ( 'publish' === $post->post_status && in_array( $post->post_type, self::box_types(), true ) && current_user_can( APSS_Compose::cap() ) && current_user_can( 'edit_post', $post->ID ) ) {
			$actions['apss_share'] = '<a href="' . esc_url( self::share_url( $post->ID ) ) . '" data-apss-confirm="' . esc_attr__( 'Share this post now?', 'axiomsoftware-autopost-and-share-scheduler' ) . '">' . esc_html__( 'Share now', 'axiomsoftware-autopost-and-share-scheduler' ) . '</a>';
		}
		return $actions;
	}

	public static function share_now() {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'apss_share_' . $id );
		if ( ! current_user_can( APSS_Compose::cap() ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'Sorry, you can\'t do that.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		$row = APSS_Auto::share_now( $id );
		if ( is_wp_error( $row ) ) {
			$msg = $row->get_error_message();
			$ok  = 0;
		} else {
			$msg = APSS_Compose::summary( $row );
			$ok  = in_array( $row['status'], array( 'sent' ), true ) ? 1 : 0;
		}
		$back = wp_get_referer();
		$back = $back ? $back : admin_url( 'edit.php' );
		$back = remove_query_arg( array( 'apss_shared', 'apss_ok' ), $back );
		wp_safe_redirect( add_query_arg( array( 'apss_shared' => rawurlencode( $msg ), 'apss_ok' => $ok ), $back ) );
		exit;
	}

	/** After "Share now", say how it went (on the posts list or the editor). */
	public static function shared_notice() {
		if ( empty( $_GET['apss_shared'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$msg = sanitize_text_field( wp_unslash( $_GET['apss_shared'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ok  = ! empty( $_GET['apss_ok'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
			$ok ? 'success' : 'warning',
			esc_html( $msg ),
			esc_url( admin_url( 'admin.php?page=apss-queue&view=history' ) ),
			esc_html__( 'Open the Queue', 'axiomsoftware-autopost-and-share-scheduler' )
		);
	}
}
