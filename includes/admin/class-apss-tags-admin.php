<?php
/**
 * The "Hashtags & Placeholders" page: hashtag groups, saved text and the
 * list of built-in placeholders, all in one place.
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Tags_Admin {

	const SLUG = 'apss-tags';

	public static function init() {
		add_action( 'admin_post_apss_tags_save', array( __CLASS__, 'save' ) );
	}

	public static function cap() {
		return APSS_Compose::cap();
	}

	private static function code( $tag ) {
		return '<button type="button" class="apss-code" data-copy="' . esc_attr( $tag ) . '" title="' . esc_attr__( 'Click to copy', 'axiomsoftware-autopost-and-share-scheduler' ) . '"><code>' . esc_html( $tag ) . '</code><span class="apss-copied" hidden>' . esc_html__( 'Copied', 'axiomsoftware-autopost-and-share-scheduler' ) . '</span></button>';
	}

	public static function page() {
		if ( ! current_user_can( self::cap() ) ) {
			return;
		}
		$d    = APSS_Placeholders::data();
		$open = isset( $_GET['open'] ) ? sanitize_key( wp_unslash( $_GET['open'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap apss apss-tags">
			<?php APSS_Admin::header( self::SLUG ); ?>
			<p class="apss-intro"><?php esc_html_e( 'Placeholders are words in {curly brackets} that are swapped for something else when your post goes out. Type them into any post on the Compose tab, in your Auto-share text, or in a post\'s "Share on social" box. Click one to copy it.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>

			<div class="apss-tags-grid">
				<section class="apss-box">
					<h2 class="apss-h2"><?php esc_html_e( 'Hashtag groups', 'axiomsoftware-autopost-and-share-scheduler' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Save hashtags you use a lot under one name. Type {#name} in a post and all of them are added, or just a few picked at random so your posts don\'t all look the same.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>

					<?php if ( ! $d['groups'] ) : ?>
						<p class="apss-none"><?php esc_html_e( 'No hashtag groups yet. Add your first one below.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
					<?php endif; ?>
					<?php foreach ( $d['groups'] as $slug => $g ) : ?>
						<details class="apss-item" <?php echo $open === 'g-' . $slug ? 'open' : ''; ?>>
							<summary>
								<?php echo self::code( '{#' . $slug . '}' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<span class="apss-item-sum"><?php echo esc_html( wp_html_excerpt( implode( ' ', $g['tags'] ), 90, '…' ) ); ?></span>
								<span class="apss-item-meta"><?php echo $g['pick'] && $g['pick'] < count( $g['tags'] ) ? esc_html( sprintf( /* translators: 1: number used, 2: total */ __( '%1$d random of %2$d', 'axiomsoftware-autopost-and-share-scheduler' ), $g['pick'], count( $g['tags'] ) ) ) : esc_html( sprintf( /* translators: %d: number */ _n( '%d hashtag', '%d hashtags', count( $g['tags'] ), 'axiomsoftware-autopost-and-share-scheduler' ), count( $g['tags'] ) ) ); ?></span>
								<span class="apss-item-edit"><?php esc_html_e( 'Change', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span>
							</summary>
							<?php self::group_form( $slug, $g ); ?>
						</details>
					<?php endforeach; ?>

					<details class="apss-item apss-add" <?php echo ( 'g-new' === $open || ! $d['groups'] ) ? 'open' : ''; ?>>
						<summary><span class="button"><?php esc_html_e( '+ Add a hashtag group', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span></summary>
						<?php self::group_form( '', array( 'tags' => array(), 'pick' => 0 ) ); ?>
					</details>
				</section>

				<section class="apss-box">
					<h2 class="apss-h2"><?php esc_html_e( 'Saved text', 'axiomsoftware-autopost-and-share-scheduler' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Text you add to lots of posts, like a sign-off ("Follow us for more!") or your store hours. Type {name} and it\'s filled in. Change it here once and every post that uses it changes too.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>

					<?php if ( ! $d['snippets'] ) : ?>
						<p class="apss-none"><?php esc_html_e( 'No saved text yet.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
					<?php endif; ?>
					<?php foreach ( $d['snippets'] as $slug => $s ) : ?>
						<details class="apss-item" <?php echo $open === 's-' . $slug ? 'open' : ''; ?>>
							<summary>
								<?php echo self::code( '{' . $slug . '}' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<span class="apss-item-sum"><?php echo esc_html( wp_html_excerpt( $s['text'], 90, '…' ) ); ?></span>
								<span class="apss-item-edit"><?php esc_html_e( 'Change', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span>
							</summary>
							<?php self::snippet_form( $slug, $s ); ?>
						</details>
					<?php endforeach; ?>

					<details class="apss-item apss-add" <?php echo 's-new' === $open ? 'open' : ''; ?>>
						<summary><span class="button"><?php esc_html_e( '+ Add saved text', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span></summary>
						<?php self::snippet_form( '', array( 'text' => '' ) ); ?>
					</details>
				</section>
			</div>

			<section class="apss-box">
				<h2 class="apss-h2"><?php esc_html_e( 'Built-in placeholders', 'axiomsoftware-autopost-and-share-scheduler' ); ?></h2>
				<div class="apss-ph-cols">
					<div>
						<h3><?php esc_html_e( 'Work everywhere', 'axiomsoftware-autopost-and-share-scheduler' ); ?></h3>
						<table class="apss-ph">
							<?php foreach ( APSS_Placeholders::builtin() as $tag => $what ) : ?>
								<tr><td><?php echo self::code( $tag ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td><td><?php echo esc_html( $what ); ?></td></tr>
							<?php endforeach; ?>
						</table>
					</div>
					<div>
						<h3><?php esc_html_e( 'For sharing your WordPress posts', 'axiomsoftware-autopost-and-share-scheduler' ); ?></h3>
						<p class="description"><?php esc_html_e( 'In Auto-share text and the "Share on social" box.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
						<table class="apss-ph">
							<?php foreach ( APSS_Placeholders::post_builtin() as $tag => $what ) : ?>
								<tr><td><?php echo self::code( $tag ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td><td><?php echo esc_html( $what ); ?></td></tr>
							<?php endforeach; ?>
						</table>
					</div>
				</div>
				<div class="apss-example">
					<strong><?php esc_html_e( 'Example', 'axiomsoftware-autopost-and-share-scheduler' ); ?></strong>
					<p><?php esc_html_e( 'You write:', 'axiomsoftware-autopost-and-share-scheduler' ); ?> <code>New on {site}: {title} {#news}</code></p>
					<p><?php esc_html_e( 'It goes out as:', 'axiomsoftware-autopost-and-share-scheduler' ); ?> <code>New on Jo's Bakery: Our fall menu is here #bakery #fallmenu</code></p>
				</div>
			</section>
			<?php do_action( 'apss_tags_page_after' ); ?>
		</div>
		<?php
	}

	private static function form_open( $type, $slug ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="apss-item-form">
			<input type="hidden" name="action" value="apss_tags_save">
			<input type="hidden" name="type" value="<?php echo esc_attr( $type ); ?>">
			<input type="hidden" name="old" value="<?php echo esc_attr( $slug ); ?>">
			<?php wp_nonce_field( 'apss_tags_save' ); ?>
		<?php
	}

	private static function form_close( $slug, $confirm ) {
		?>
			<p class="apss-item-buttons">
				<button type="submit" class="button button-primary"><?php echo $slug ? esc_html__( 'Save changes', 'axiomsoftware-autopost-and-share-scheduler' ) : esc_html__( 'Add it', 'axiomsoftware-autopost-and-share-scheduler' ); ?></button>
				<?php if ( $slug ) : ?>
					<button type="submit" name="delete" value="1" class="button-link apss-danger" data-apss-confirm="<?php echo esc_attr( $confirm ); ?>"><?php esc_html_e( 'Delete', 'axiomsoftware-autopost-and-share-scheduler' ); ?></button>
				<?php endif; ?>
			</p>
		</form>
		<?php
	}

	private static function group_form( $slug, array $g ) {
		self::form_open( 'group', $slug );
		$id = 'g-' . ( $slug ? $slug : 'new' );
		?>
		<p>
			<label for="<?php echo esc_attr( $id ); ?>-name"><strong><?php esc_html_e( 'Name', 'axiomsoftware-autopost-and-share-scheduler' ); ?></strong></label>
			<input type="text" id="<?php echo esc_attr( $id ); ?>-name" name="name" value="<?php echo esc_attr( $slug ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. news', 'axiomsoftware-autopost-and-share-scheduler' ); ?>" required>
			<span class="apss-slug-wrap"><?php esc_html_e( 'You\'ll type:', 'axiomsoftware-autopost-and-share-scheduler' ); ?> <code class="apss-slug"></code></span>
		</p>
		<p>
			<label for="<?php echo esc_attr( $id ); ?>-tags"><strong><?php esc_html_e( 'Hashtags', 'axiomsoftware-autopost-and-share-scheduler' ); ?></strong></label>
			<textarea id="<?php echo esc_attr( $id ); ?>-tags" name="tags" rows="3" class="apss-wide" placeholder="#bakery #fresh #localfood" required><?php echo esc_textarea( implode( ' ', $g['tags'] ) ); ?></textarea>
			<span class="description"><?php esc_html_e( 'Separate them with spaces or commas. The # is added if you leave it off. Spaces and symbols can\'t be used inside a hashtag, so #Fall Menu becomes #Fall #Menu — write #FallMenu instead.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span>
		</p>
		<p>
			<label for="<?php echo esc_attr( $id ); ?>-pick"><strong><?php esc_html_e( 'Use', 'axiomsoftware-autopost-and-share-scheduler' ); ?></strong></label>
			<select id="<?php echo esc_attr( $id ); ?>-pick" name="pick">
				<option value="0" <?php selected( 0, (int) $g['pick'] ); ?>><?php esc_html_e( 'All of them, every time', 'axiomsoftware-autopost-and-share-scheduler' ); ?></option>
				<?php for ( $i = 1; $i <= 10; $i++ ) : ?>
					<option value="<?php echo (int) $i; ?>" <?php selected( $i, (int) $g['pick'] ); ?>><?php /* translators: %d: number */ echo esc_html( sprintf( _n( '%d picked at random', '%d picked at random', $i, 'axiomsoftware-autopost-and-share-scheduler' ), $i ) ); ?></option>
				<?php endfor; ?>
			</select>
		</p>
		<?php
		self::form_close( $slug, __( 'Delete this hashtag group? Posts that still use it will show the placeholder as typed.', 'axiomsoftware-autopost-and-share-scheduler' ) );
	}

	private static function snippet_form( $slug, array $s ) {
		self::form_open( 'snippet', $slug );
		$id = 's-' . ( $slug ? $slug : 'new' );
		?>
		<p>
			<label for="<?php echo esc_attr( $id ); ?>-name"><strong><?php esc_html_e( 'Name', 'axiomsoftware-autopost-and-share-scheduler' ); ?></strong></label>
			<input type="text" id="<?php echo esc_attr( $id ); ?>-name" name="name" value="<?php echo esc_attr( $slug ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. signature', 'axiomsoftware-autopost-and-share-scheduler' ); ?>" required>
			<span class="apss-slug-wrap"><?php esc_html_e( 'You\'ll type:', 'axiomsoftware-autopost-and-share-scheduler' ); ?> <code class="apss-slug"></code></span>
		</p>
		<p>
			<label for="<?php echo esc_attr( $id ); ?>-text"><strong><?php esc_html_e( 'Text', 'axiomsoftware-autopost-and-share-scheduler' ); ?></strong></label>
			<textarea id="<?php echo esc_attr( $id ); ?>-text" name="text" rows="3" class="apss-wide" required><?php echo esc_textarea( $s['text'] ); ?></textarea>
		</p>
		<?php
		self::form_close( $slug, __( 'Delete this saved text? Posts that still use it will show the placeholder as typed.', 'axiomsoftware-autopost-and-share-scheduler' ) );
	}

	public static function save() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'Sorry, you can\'t do that.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		check_admin_referer( 'apss_tags_save' );
		$in   = APSS_Admin::posted( array( 'type', 'old', 'name', 'text', 'tags', 'pick', 'delete' ) );
		$type = isset( $in['type'] ) && 'group' === $in['type'] ? 'group' : 'snippet';
		$r    = APSS_Placeholders::save_item( $type, $in );
		$p    = 'group' === $type ? 'g-' : 's-';
		if ( is_wp_error( $r ) ) {
			$args = array( 'apss_msg' => rawurlencode( $r->get_error_message() ), 'apss_ok' => 0, 'open' => $p . ( ! empty( $in['old'] ) ? APSS_Placeholders::slug( $in['old'] ) : 'new' ) );
		} elseif ( ! empty( $in['delete'] ) ) {
			$args = array( 'apss_msg' => rawurlencode( __( 'Deleted.', 'axiomsoftware-autopost-and-share-scheduler' ) ), 'apss_ok' => 1 );
		} else {
			$tag  = 'group' === $type ? '{#' . $r . '}' : '{' . $r . '}';
			/* translators: %s: placeholder */
			$args = array( 'apss_msg' => rawurlencode( sprintf( __( 'Saved. Type %s in a post to use it.', 'axiomsoftware-autopost-and-share-scheduler' ), $tag ) ), 'apss_ok' => 1 );
		}
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
