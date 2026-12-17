<?php
/**
 * AxioStyle: the Design page.
 *
 * Every stylesheet this plugin uses is split into labeled blocks ("@axiostyle id" comments in
 * the CSS file). This page reads those blocks and lists every selector (class name) in them,
 * with a plain-English note on what it styles, so nobody has to dig through files or guess
 * in the browser's Inspect tool.
 *
 * The free plugin shows the Selectors tab. The block-by-block CSS editor on the CSS tab comes
 * with Pro, which hooks in through the apss_axiostyle_editor filter and the
 * apss_axiostyle_css_tab action. No editing code ships in this plugin.
 *
 * @package AxiomSoftwareAutopostShareScheduler
 */

defined( 'ABSPATH' ) || exit;

class APSS_AxioStyle {

	const PAGE = 'apss-design';

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/** True when an add-on (Pro) supplies the CSS editor. */
	public static function has_editor() {
		return (bool) apply_filters( 'apss_axiostyle_editor', false );
	}

	/**
	 * The stylesheets split into blocks.
	 *
	 * Each: id, handle (the wp_enqueue_style handle), path, label, where ("admin" or "site").
	 *
	 * @return array[]
	 */
	public static function files() {
		$files = array(
			array(
				'id'     => 'admin',
				'handle' => 'apss-admin',
				'path'   => APSS_DIR . 'assets/admin.css',
				'label'  => __( 'Main screens', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where'  => 'admin',
			),
		);
		return (array) apply_filters( 'apss_axiostyle_files', $files );
	}

	/**
	 * Split a stylesheet into its blocks: block id => CSS text.
	 *
	 * @param string $path Full path to a .css file inside a plugin folder.
	 * @return array
	 */
	public static function parse( $path ) {
		static $cache = array();
		if ( isset( $cache[ $path ] ) ) {
			return $cache[ $path ];
		}
		$out = array();
		$css = is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading our own stylesheet from disk.
		$css = str_replace( "\r\n", "\n", $css );
		$parts = preg_split( '#/\*@axiostyle\s+([a-z0-9-]+)\s*\*/#', $css, -1, PREG_SPLIT_DELIM_CAPTURE );
		for ( $i = 1, $n = count( $parts ); $i < $n; $i += 2 ) {
			$out[ $parts[ $i ] ] = trim( $parts[ $i + 1 ] );
		}
		$cache[ $path ] = $out;
		return $out;
	}

	/**
	 * Every selector in a block of CSS, in order, without repeats.
	 *
	 * @param string $css Block CSS.
	 * @return string[]
	 */
	public static function selectors( $css ) {
		$css  = preg_replace( '#/\*.*?\*/#s', '', (string) $css );
		$list = array();
		if ( preg_match_all( '#([^{}@]+)\{[^{}]*\}#', $css, $m ) ) {
			foreach ( $m[1] as $group ) {
				foreach ( explode( ',', $group ) as $sel ) {
					$sel = trim( preg_replace( '/\s+/', ' ', $sel ) );
					if ( '' !== $sel && false === strpos( $sel, '(max-width' ) ) {
						$list[ $sel ] = true;
					}
				}
			}
		}
		return array_keys( $list );
	}

	/**
	 * All blocks, ready to show: each has id, file, file_label, title, where, desc, hints,
	 * notes (selector => what it styles), css (the plugin's own CSS).
	 *
	 * @return array[]
	 */
	public static function blocks() {
		$texts = (array) apply_filters( 'apss_axiostyle_blocks', self::texts() );
		$out   = array();
		foreach ( self::files() as $file ) {
			foreach ( self::parse( $file['path'] ) as $id => $css ) {
				if ( isset( $texts[ $id ]['show'] ) && ! $texts[ $id ]['show'] ) {
					continue;
				}
				$t     = isset( $texts[ $id ] ) ? $texts[ $id ] : array();
				$out[] = array(
					'id'         => $id,
					'file'       => $file['id'],
					'file_label' => $file['label'],
					'title'      => isset( $t['title'] ) ? $t['title'] : $id,
					'where'      => isset( $t['where'] ) ? $t['where'] : '',
					'desc'       => isset( $t['desc'] ) ? $t['desc'] : '',
					'hints'      => isset( $t['hints'] ) ? (array) $t['hints'] : array(),
					'notes'      => isset( $t['sel'] ) ? (array) $t['sel'] : array(),
					'css'        => $css,
				);
			}
		}
		return $out;
	}

	public static function url( $tab = '' ) {
		return add_query_arg( array_filter( array( 'page' => self::PAGE, 'tab' => $tab ) ), admin_url( 'admin.php' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'apss-axiostyle', APSS_URL . 'assets/axiostyle.css', array(), APSS_VERSION );
		wp_enqueue_script( 'apss-axiostyle', APSS_URL . 'assets/axiostyle.js', array(), APSS_VERSION, true );
		wp_localize_script(
			'apss-axiostyle',
			'apssAxioStyle',
			array(
				'copied' => __( 'Copied', 'axiomsoftware-autopost-and-share-scheduler' ),
				/* translators: %d: number of matching selectors */
				'found'  => __( '%d found', 'axiomsoftware-autopost-and-share-scheduler' ),
			)
		);
	}

	/** The Design page. */
	public static function page() {
		if ( ! current_user_can( APSS_Admin::CAP ) ) {
			return;
		}
		$editor = self::has_editor();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which tab to show.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( ! in_array( $tab, array( 'css', 'selectors' ), true ) ) {
			$tab = $editor ? 'css' : 'selectors';
		}
		$blocks = self::blocks();
		?>
		<div class="wrap apss apss-axs">
			<?php APSS_Admin::header( self::PAGE ); ?>
			<div class="apss-axs-hero">
				<span class="apss-axs-logo" aria-hidden="true">Ax</span>
				<div>
					<h2><?php esc_html_e( 'AxioStyle Design', 'axiomsoftware-autopost-and-share-scheduler' ); ?></h2>
					<p><?php esc_html_e( 'Change how every part of the plugin looks without opening a single file. Each piece is labeled in plain English, with the class names it uses and tips on what to change.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
				</div>
			</div>
			<nav class="apss-axs-tabs" aria-label="<?php esc_attr_e( 'Design', 'axiomsoftware-autopost-and-share-scheduler' ); ?>">
				<a href="<?php echo esc_url( self::url( 'css' ) ); ?>" class="<?php echo 'css' === $tab ? 'is-active' : ''; ?>"<?php echo 'css' === $tab ? ' aria-current="page"' : ''; ?>>
					<span class="apss-axs-tab-title"><?php esc_html_e( 'CSS', 'axiomsoftware-autopost-and-share-scheduler' ); ?><?php echo $editor ? '' : ' <span class="apss-axs-pro">PRO</span>'; ?></span>
					<small><?php esc_html_e( 'Edit the styles block by block', 'axiomsoftware-autopost-and-share-scheduler' ); ?></small>
				</a>
				<a href="<?php echo esc_url( self::url( 'selectors' ) ); ?>" class="<?php echo 'selectors' === $tab ? 'is-active' : ''; ?>"<?php echo 'selectors' === $tab ? ' aria-current="page"' : ''; ?>>
					<span class="apss-axs-tab-title"><?php esc_html_e( 'Selectors', 'axiomsoftware-autopost-and-share-scheduler' ); ?></span>
					<small><?php esc_html_e( 'Every class name and what it styles', 'axiomsoftware-autopost-and-share-scheduler' ); ?></small>
				</a>
			</nav>
			<?php
			if ( 'css' === $tab ) {
				if ( $editor ) {
					do_action( 'apss_axiostyle_css_tab', $blocks );
				} else {
					self::css_promo( $blocks );
				}
			} else {
				self::selectors_tab( $blocks );
			}
			?>
		</div>
		<?php
	}

	/** Selectors tab: every class name, grouped by what it's part of. */
	public static function selectors_tab( $blocks ) {
		$total = 0;
		foreach ( $blocks as $b ) {
			$total += count( self::selectors( $b['css'] ) );
		}
		?>
		<div class="apss-axs-help">
			<h3><?php esc_html_e( 'What is a selector?', 'axiomsoftware-autopost-and-share-scheduler' ); ?></h3>
			<p><?php esc_html_e( 'A selector is the name CSS uses to pick which part of the page a style applies to. Most here are class names that start with a dot, like .apss-qitem, which is one post in the Queue.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
			<ol>
				<li><?php esc_html_e( 'Find the part you want to change in the list below. Type in the search box to narrow it down.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
				<li><?php esc_html_e( 'Click a selector to copy it.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
				<li><?php esc_html_e( 'Not sure which part is which? Right-click it on the screen, choose Inspect, and look for a class starting with "apss-". Then search for it here.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
			</ol>
			<?php if ( ! self::has_editor() ) : ?>
				<p class="apss-axs-help-pro">
					<?php esc_html_e( 'With Pro, the CSS tab shows the styles for each of these parts in its own small box, with tips, a Save button and a Reset button.', 'axiomsoftware-autopost-and-share-scheduler' ); ?>
					<a href="<?php echo esc_url( self::url( 'css' ) ); ?>"><?php esc_html_e( 'See how it works', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a>
				</p>
			<?php endif; ?>
		</div>

		<div class="apss-axs-bar">
			<label class="screen-reader-text" for="apss-axs-search"><?php esc_html_e( 'Search selectors', 'axiomsoftware-autopost-and-share-scheduler' ); ?></label>
			<input type="search" id="apss-axs-search" class="apss-axs-search" placeholder="<?php esc_attr_e( 'Search: queue, button, .apss-qitem, color…', 'axiomsoftware-autopost-and-share-scheduler' ); ?>" data-scope=".apss-axs-sel-group">
			<span class="apss-axs-count" aria-live="polite">
				<?php
				/* translators: %d: number of selectors */
				echo esc_html( sprintf( _n( '%d selector', '%d selectors', $total, 'axiomsoftware-autopost-and-share-scheduler' ), $total ) );
				?>
			</span>
		</div>

		<div class="apss-axs-jump">
			<?php foreach ( $blocks as $b ) : ?>
				<a href="#sel-<?php echo esc_attr( $b['id'] ); ?>"><?php echo esc_html( $b['title'] ); ?></a>
			<?php endforeach; ?>
		</div>

		<?php foreach ( $blocks as $b ) : ?>
			<section class="apss-axs-sel-group" id="sel-<?php echo esc_attr( $b['id'] ); ?>">
				<header>
					<h3><?php echo esc_html( $b['title'] ); ?></h3>
					<?php if ( $b['where'] ) : ?>
						<p class="apss-axs-where"><?php echo esc_html( $b['where'] ); ?></p>
					<?php endif; ?>
				</header>
				<table class="apss-axs-sel-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Selector', 'axiomsoftware-autopost-and-share-scheduler' ); ?></th>
							<th scope="col"><?php esc_html_e( 'What it styles', 'axiomsoftware-autopost-and-share-scheduler' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( self::selectors( $b['css'] ) as $sel ) : ?>
							<tr data-search="<?php echo esc_attr( strtolower( $sel . ' ' . self::note( $b, $sel ) . ' ' . $b['title'] ) ); ?>">
								<td><button type="button" class="apss-axs-copy" data-copy="<?php echo esc_attr( $sel ); ?>"><code><?php echo esc_html( $sel ); ?></code></button></td>
								<td><?php echo esc_html( self::note( $b, $sel ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</section>
		<?php endforeach; ?>
		<p class="apss-axs-none" hidden><?php esc_html_e( 'Nothing matches that search.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
		<?php
	}

	/**
	 * What a selector styles: its own note, or a note built from its parts (".is-sent"
	 * versions, ":hover" states, child tags) when it has none.
	 */
	public static function note( $block, $sel ) {
		$notes = $block['notes'];
		if ( isset( $notes[ $sel ] ) ) {
			return $notes[ $sel ];
		}
		// "Parent child" or "Parent > child": describe through the parent.
		if ( preg_match( '/^(.*?)\s*(>\s*)?([a-z0-9]+|\[[^\]]+\]|::?[a-z-]+.*)$/i', $sel, $m ) && isset( $notes[ trim( $m[1] ) ] ) ) {
			/* translators: 1: an HTML tag or part such as "img", 2: what the parent is */
			return sprintf( __( 'The %1$s inside: %2$s', 'axiomsoftware-autopost-and-share-scheduler' ), trim( $m[3] ), lcfirst( $notes[ trim( $m[1] ) ] ) );
		}
		if ( preg_match( '/^(.+?)(:hover|:focus)$/', $sel, $m ) && isset( $notes[ $m[1] ] ) ) {
			/* translators: %s: what the item is */
			return sprintf( __( 'Mouse-over look of: %s', 'axiomsoftware-autopost-and-share-scheduler' ), lcfirst( $notes[ $m[1] ] ) );
		}
		if ( preg_match( '/^(.+?)\.is-([a-z-]+)$/', $sel, $m ) && isset( $notes[ $m[1] ] ) ) {
			/* translators: 1: what the item is, 2: a state such as "sent" or "on" */
			return sprintf( __( '%1$s, when it is %2$s', 'axiomsoftware-autopost-and-share-scheduler' ), $notes[ $m[1] ], str_replace( '-', ' ', $m[2] ) );
		}
		/* translators: %s: name of the part of the page */
		return sprintf( __( 'Part of: %s', 'axiomsoftware-autopost-and-share-scheduler' ), $block['title'] );
	}

	/** CSS tab without Pro: what the editor does, and where to get it. */
	public static function css_promo( $blocks ) {
		$examples = array_values(
			array_filter(
				$blocks,
				function ( $b ) {
					return 'queue-items' === $b['id'];
				}
			)
		);
		$examples = $examples ? $examples : array_slice( $blocks, 0, 1 );
		$url      = class_exists( 'APSS_Upsell' ) ? APSS_Upsell::url( 'axiostyle' ) : '';
		?>
		<div class="apss-axs-promo">
			<div class="apss-axs-promo-text">
				<h3><?php esc_html_e( 'Edit the styles one small block at a time', 'axiomsoftware-autopost-and-share-scheduler' ); ?> <span class="apss-axs-pro">PRO</span></h3>
				<p><?php esc_html_e( 'The AxioStyle CSS editor comes with Pro. Instead of one long stylesheet, you get the CSS for each part of the plugin in its own labeled box:', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'A plain-English name for every block, like "Queue: post cards"', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
					<li><?php esc_html_e( 'Tips under each box, like "raise the padding for more room inside the card"', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
					<li><?php esc_html_e( 'Type your changes right in the box', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
					<li><?php esc_html_e( 'Save one box, or Save all at the top or bottom of the page', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
					<li><?php esc_html_e( 'Reset any box back to the plugin\'s original CSS in one click', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
					<li><?php esc_html_e( 'Your changes survive plugin updates', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
				</ul>
				<?php if ( $url ) : ?>
					<p><a class="button button-primary button-hero" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get AxioStyle with Pro', 'axiomsoftware-autopost-and-share-scheduler' ); ?> <span aria-hidden="true">↗</span></a></p>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'The Selectors tab is free and lists every class name the plugin uses.', 'axiomsoftware-autopost-and-share-scheduler' ); ?> <a href="<?php echo esc_url( self::url( 'selectors' ) ); ?>"><?php esc_html_e( 'Open Selectors', 'axiomsoftware-autopost-and-share-scheduler' ); ?></a></p>
			</div>
			<?php foreach ( $examples as $b ) : ?>
				<figure class="apss-axs-promo-sample" aria-label="<?php esc_attr_e( 'Example block', 'axiomsoftware-autopost-and-share-scheduler' ); ?>">
					<figcaption><strong><?php echo esc_html( $b['title'] ); ?></strong><span><?php echo esc_html( $b['where'] ); ?></span></figcaption>
					<pre><?php echo esc_html( $b['css'] ); ?></pre>
					<?php if ( $b['hints'] ) : ?>
						<p class="apss-axs-hint"><?php echo esc_html( $b['hints'][0] ); ?></p>
					<?php endif; ?>
				</figure>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Names, descriptions, tips and selector notes for the free plugin's blocks.
	 * Pro adds its own through the apss_axiostyle_blocks filter.
	 *
	 * @return array
	 */
	public static function texts() {
		return array(
			'page'              => array(
				'title' => __( 'Page basics', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Every Social Scheduler screen', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'Shared bits used on every screen: the intro text under the title, the page title spacing, and red "danger" links.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Raise max-width on .apss-intro to let the intro text run wider.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Change the color on .apss-danger to restyle Delete and Disconnect links.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Leave the [hidden] rule alone: it keeps closed panels closed.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss .apss-lead'   => __( 'Short lead paragraph under a page title', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-title'        => __( 'The big "AxiomSoftware Social" page title', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-intro'        => __( 'Intro paragraph at the top of a screen', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-danger'       => __( 'Red links and buttons for Delete and Disconnect', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-none'         => __( 'Gray "nothing here yet" text', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss [hidden]'     => __( 'Keeps hidden panels hidden (leave as is)', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'tabs'              => array(
				'title' => __( 'Top tabs and badges', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'The row of tabs under the title (Compose, Queue, Auto-share…)', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The tab row and the small number badges, like the red count on Status and the blue count on Queue.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Lower font-size on .apss-tabs .nav-tab to fit more tabs on one line.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Raise margin-bottom on .apss-tabs for more space between the tabs and the page.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Change background on .apss-badge to recolor the problem count.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-tabs'           => __( 'The whole row of tabs', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-tabs .nav-tab'  => __( 'Each tab', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-badge'          => __( 'Red number badge (problems on Status)', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-badge.is-info'  => __( 'Blue number badge (posts waiting in the Queue)', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'tip'               => array(
				'title' => __( 'Tip bar', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'The light-blue tip strip some screens show near the top', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The small tip box, its label and its × close button.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Change background and border on .apss-tip to recolor the strip.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Raise the top margin on .apss-tip to move it down, lower it to move it up.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-tip'             => __( 'The tip strip', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-tip-badge'       => __( 'Small dark label at the start of the tip', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-tip-close'       => __( 'The × that closes the tip', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'conn-cards'        => array(
				'title' => __( 'Connections: cards', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Connections screen, one card per place you post to', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The grid of cards (Bluesky, Discord, X, Facebook, Instagram), each card\'s heading and its Connected / Not connected pill.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Lower 360px in grid-template-columns on .apss-cards to fit more cards in a row, raise it for fewer, wider cards.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Raise padding on .apss-card for more room inside each card.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Set border-radius on .apss-card to 0 for square corners.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-cards'          => __( 'The grid that holds the cards', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-card'           => __( 'One connection card', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-card-head'      => __( 'Top row of a card: name and status pill', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-card-head h2'   => __( 'The platform name on a card', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-pill'           => __( 'Connected / Not connected pill', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-pill.is-on'     => __( 'Green "Connected" pill', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-pill.is-off'    => __( 'Gray "Not connected" pill', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-guide-link'     => __( '"How to connect" link under the heading', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-more'           => __( 'Space above the extra section under the cards', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'conn-fields'       => array(
				'title' => __( 'Connections: fields and buttons', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Inside each connection card', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The boxes you paste keys into, the Save / Test buttons, the green or red result message, and the "Send a test post" area.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Raise margin on .apss-field for more space between fields.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Change the background colors on .apss-result.is-ok and .is-bad to restyle the success and error messages.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-field'               => __( 'One label + box pair', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-field label'         => __( 'Field label', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-field input'         => __( 'The box you type or paste into', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-field .description'  => __( 'Gray help text under a field', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-actions'             => __( 'Row of buttons (Save, Test)', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-result'              => __( 'Message after saving or testing', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-result.is-ok'        => __( 'Green "it worked" message', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-result.is-bad'       => __( 'Red "something went wrong" message', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-testpost'            => __( '"Send a test post" section', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-testpost summary'    => __( 'The clickable "Send a test post" heading', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-count'               => __( 'Character counter', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-count.is-over'       => __( 'Character counter when the text is too long', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-disconnect'          => __( 'Disconnect link at the bottom of a card', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'conn-extras'       => array(
				'title' => __( 'Connections: extras', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Connections screen, Facebook / Instagram and X details', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'Linked pages list, cost notes, the numbered fold-out parts and the Facebook page picker.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Change background on .apss-cost to recolor the yellow cost note.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Raise padding on .apss-page to make the page picker rows taller and easier to click.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-tools'               => __( 'Tools area at the bottom of a card', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-cost'                => __( 'Yellow note about API costs', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-linked'              => __( 'List of linked pages or accounts', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-part'                => __( 'Numbered fold-out part of a connection', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-part > summary'      => __( 'Clickable heading of a fold-out part', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-part[open] > summary' => __( 'That heading while the part is open', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-n'                   => __( 'Round step number', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-ok'                  => __( 'Green check mark', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-page'                => __( 'One row in the Facebook page picker', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-page small'          => __( 'Small gray line under a page name', 'axiomsoftware-autopost-and-share-scheduler' ),
					'#apss-meta-token'          => __( 'The Facebook / Instagram token box', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'status'            => array(
				'title' => __( 'Status table', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Status screen', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The checklist table with the green, yellow and red round icons, and the "how to fix it" lines.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Raise width on .apss-status th to give the check names more room.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Change the three background colors on the .apss-st-icon span rules to recolor good / warning / problem icons.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-status'                     => __( 'The status table', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-status th'                  => __( 'Name of each check', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-status td'                  => __( 'Result cells', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-st-icon'                    => __( 'Column with the round icon', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-st-icon span'               => __( 'The round icon itself', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-status .is-ok .apss-st-icon span'   => __( 'Green "all good" icon', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-status .is-warn .apss-st-icon span' => __( 'Yellow "worth a look" icon', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-status .is-bad .apss-st-icon span'  => __( 'Red "needs fixing" icon', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-status .is-bad'             => __( 'Pink background on a row with a problem', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-fix'                        => __( '"How to fix it" line under a problem', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'setup-tabs'        => array(
				'title' => __( 'Setup: platform buttons', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Setup screen, the round buttons for each place to post', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The pill-shaped buttons that switch between each platform\'s setup guide.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Change background and border-color on .apss-subtab.is-active to recolor the selected button.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Lower padding on .apss-subtab for smaller buttons.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-guide'                     => __( 'The whole Setup area', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-subtabs'                   => __( 'Row of platform buttons', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-subtab'                    => __( 'One platform button', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-subtab.is-active'          => __( 'The button for the guide you\'re reading', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-subtab .apss-done'         => __( 'Green check on a platform that\'s set up', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-subtab.is-active .apss-done' => __( 'That check on the selected button', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'setup-page'        => array(
				'title' => __( 'Setup: guide page', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Setup screen, the white guide area', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The guide card, its big title, the section headings and the Free / Costs money tags.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Lower font-size on .apss-gpage p, li to fit more of the guide on screen.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Raise padding on .apss-gpage for wider white margins around the guide.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-gpage'         => __( 'The white guide card', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-gpage p'       => __( 'Guide paragraphs', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-gpage li'      => __( 'Guide list items', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-gpage dd'      => __( 'Guide definitions', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-gtitle'        => __( 'Big title at the top of a guide', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-gtext'         => __( 'Intro text under the guide title', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-gpart'         => __( 'Section heading inside a guide', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-tag'           => __( 'Small rounded tag next to the title', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-tag.is-free'   => __( 'Green "Free" tag', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-tag.is-cost'   => __( 'Yellow "Costs money" tag', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'setup-steps'       => array(
				'title' => __( 'Setup: numbered steps', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Setup screen, the 1-2-3 steps', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The step list with big round numbers on the left.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Change background on .apss-steps > li::before to recolor the round numbers.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Raise the top and bottom padding on .apss-steps > li for more space between steps.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'If you make the circles bigger (width / height), raise the left padding (58px) on .apss-steps > li to match.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-steps'                 => __( 'The list of steps', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-steps > li'            => __( 'One step', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-steps > li:last-child' => __( 'The last step (no line under it)', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-steps > li::before'    => __( 'The round step number', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-steps code'            => __( 'Code or text to copy inside a step', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-need code'             => __( 'Code inside the "You\'ll need" box', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-note code'             => __( 'Code inside a note', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'setup-notes'       => array(
				'title' => __( 'Setup: notes and boxes', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Setup screen, the colored boxes inside a guide', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The blue "You\'ll need" box, gray and yellow notes, the dashed copy box, cost boxes and permission lists.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Change border-left on .apss-note to restyle the colored stripe on notes.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Set columns to 1 on .apss-perms to list permissions in a single column.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-need'          => __( 'Blue "You\'ll need" box', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-need-label'    => __( 'Small uppercase label in that box', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-need p'        => __( 'Text in that box', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-note'          => __( 'Gray note with a blue stripe', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-note.is-warn'  => __( 'Yellow warning note', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-copy'          => __( 'Dashed box with text to copy', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-go'            => __( 'Row with the "Go to Connections" button', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-done-text'     => __( 'Green "You\'re connected" text', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-cost-box'      => __( 'Yellow box about costs', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-cost-box h3'   => __( 'Heading in the cost box', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-cost-box ul'   => __( 'List in the cost box', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-perms'         => __( 'Two-column list of permissions', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-perms code'    => __( 'Each permission name', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'faq'               => array(
				'title' => __( 'Questions (FAQ)', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Setup screen, the questions at the bottom', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The fold-out question boxes.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Raise padding on .apss-q summary to make the questions taller and easier to tap.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-faq'               => __( 'The list of questions', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-q'                 => __( 'One question box', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-q summary'         => __( 'The question you click', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-q[open] summary'   => __( 'The question while its answer is open', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-q p'               => __( 'The answer', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'compose-layout'    => array(
				'title' => __( 'Compose: layout and boxes', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Compose screen', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The two-column layout (writing on the left, "Post to" and "When" on the right), the white boxes, their labels and the yellow "editing a scheduled post" bar.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Raise 320px in grid-template-columns on .apss-compose-grid for a wider right column.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Raise max-width on .apss-compose-grid to use more of a wide screen.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Raise padding on .apss-box for more room inside each box.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-compose-grid'                       => __( 'Two-column Compose layout', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-box'                                => __( 'A white box (Your post, Picture, Post to, When…)', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-label'                              => __( 'Bold label at the top of a box', 'axiomsoftware-autopost-and-share-scheduler' ),
					'details.apss-box > summary.apss-label'    => __( 'Label of a box that folds open', 'axiomsoftware-autopost-and-share-scheduler' ),
					'details.apss-box[open] > summary.apss-label' => __( 'That label while the box is open', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-editing'                            => __( 'Yellow "You\'re editing a scheduled post" bar', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-empty'                              => __( '"Connect a place to post first" box', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-empty h2'                           => __( 'Heading in that box', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'compose-text'      => array(
				'title' => __( 'Compose: writing box and counters', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Compose screen, "Your post"', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The big box you write in, the per-platform text boxes, and the character-count chips under them.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Raise font-size on .apss-big to make what you type bigger.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Change background on .apss-chip.is-over to restyle the "too long" warning.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-big'             => __( 'The main box you write your post in', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-wide'            => __( 'Full-width boxes (link, per-platform text)', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-sub'             => __( 'Smaller row under a box (like "Insert a placeholder")', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-sub select'      => __( 'Dropdown in that row', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-counts'          => __( 'Row of character counters', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-chip'            => __( 'One counter chip, like "Bluesky 120 / 300"', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-chip.is-over'    => __( 'Counter chip when the post is too long for that platform', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-vcount'          => __( 'Small counter next to a per-platform box', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-vcount.is-over'  => __( 'That counter when it\'s too long', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'compose-picture'   => array(
				'title' => __( 'Compose: picture', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Compose screen, "Picture"', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The chosen picture preview and its buttons.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Raise max-width and max-height on .apss-pic img for a bigger preview.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-pic'      => __( 'Picture preview row', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-pic img'  => __( 'The picture preview', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'compose-platforms' => array(
				'title' => __( 'Compose: places to post', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Compose screen, "Post to"', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The list of checkboxes for each connected platform, and the small yellow notes beside them.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Raise the padding on .apss-plat to space the platforms out more.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Remove border-bottom on .apss-plat to drop the lines between them.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-plat'             => __( 'One platform row with its checkbox', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-plat:last-child'  => __( 'The last platform row (no line under it)', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-plat.is-off'      => __( 'A platform that isn\'t connected (grayed out)', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-plat-note'        => __( 'Small yellow note next to a platform', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'compose-when'      => array(
				'title' => __( 'Compose: when to post', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Compose screen, "When" and the big button', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The Right now / Schedule for later choices, the date and time boxes, and the big Post / Schedule button.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Raise the top margin on .apss-submit to move the big button down, lower it to move it up.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Change width on .apss-submit .button-hero to auto for a button that fits its text.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-when'                 => __( 'Right now / Schedule for later choice', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-later'                => __( 'Date and time boxes', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-later label'          => __( 'Date / Time labels', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-later .description'   => __( 'Time zone note under the date and time', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-submit'               => __( 'Area around the big button', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-submit .button-hero'  => __( 'The big Post / Schedule button', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'queue-items'       => array(
				'title' => __( 'Queue: post cards', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Queue screen, one card per post', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'Each scheduled or sent post: the card, the colored stripe on its left (blue scheduled, green sent, yellow partly sent, red failed), the date column, picture, text and buttons.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Increase padding to add more space inside each card, decrease it for a tighter list.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Raise margin (the last number, 10px) on .apss-qitem for more space between cards.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Change the border-left-color on .is-sent, .is-failed and the others to recolor the status stripes.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Raise width and height on .apss-qthumb for a bigger picture.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-qnew'                 => __( '"New post" button at the top right', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qlist'                => __( 'The list of post cards', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qitem'                => __( 'One post card', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qitem.is-sent'        => __( 'A post that went out everywhere (green stripe)', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qitem.is-partial'     => __( 'A post that went out to some places (yellow stripe)', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qitem.is-failed'      => __( 'A post that failed (red stripe)', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qitem.is-cancelled'   => __( 'A cancelled post (gray, faded)', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qitem.is-hl'          => __( 'The post you just saved (blue outline)', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qwhen'                => __( 'Date and time column', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qwhen strong'         => __( 'The date', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qstatus'              => __( 'Status word under the date (Scheduled, Sent…)', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qthumb'               => __( 'Small picture on the card', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qbody'                => __( 'Middle of the card: text, link and results', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qtext'                => __( 'The post text', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qlink'                => __( 'The link in the post', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qactions'             => __( 'Buttons on the right (Edit, Post now, Cancel)', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'queue-results'     => array(
				'title' => __( 'Queue: results per platform', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Queue screen, the little chips on each post', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The chips that show each platform with ✓ sent, ✕ failed or – skipped, plus error text and notes.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Change the content on the ::before rules to use your own symbols instead of ✓ and ✕.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Raise gap on .apss-qplats for more space between chips.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-qplats'                    => __( 'Row of platform chips', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qplats li'                 => __( 'One platform chip', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qplats li.is-ok'           => __( 'Green chip: posted there', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qplats li.is-ok::before'   => __( 'The ✓ in front of a green chip', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qplats li.is-bad'          => __( 'Red chip: failed there', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qplats li.is-bad::before'  => __( 'The ✕ in front of a red chip', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qplats li.is-skip'         => __( 'Gray chip: skipped', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qplats li.is-skip::before' => __( 'The – in front of a gray chip', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qerr'                      => __( 'Error message inside a red chip', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qnote'                     => __( 'Gray italic note on a post', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-qfrom'                     => __( '"From: post title" line for auto-shared posts', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'auto'              => array(
				'title' => __( 'Auto-share settings', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Auto-share screen, and the "Share on social" box in the post editor', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The on/off switch, the placeholder table, the indented options, the category list and the editor box status line.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Raise max-height on .apss-catlist to show more categories before it scrolls.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Change scale(1.25) on .apss-switch input to make the on/off checkbox bigger or smaller.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-switch'                     => __( 'The "Turn on auto-share" switch row', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-switch input'               => __( 'The switch checkbox', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-ph'                         => __( 'Table of placeholders like {title}', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-ph td'                      => __( 'Cells in the placeholder table', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-ph code'                    => __( 'Each placeholder code', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-indent'                     => __( 'Options tucked in under another option', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-muted'                      => __( 'Small gray extra text', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-catlist'                    => __( 'Scrolling list of categories', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-catlist label'              => __( 'One category checkbox', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-sharebox .apss-sb-status'   => __( 'Status line in the post editor\'s "Share on social" box', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'tags-lists'        => array(
				'title' => __( 'Hashtags & Placeholders: lists', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Hashtags & Placeholders screen', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The two columns (hashtag groups and saved text), each saved item that folds open to edit, and the dashed "+ Add" boxes.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Change grid-template-columns on .apss-tags-grid to 1fr to stack the two columns.', 'axiomsoftware-autopost-and-share-scheduler' ),
					__( 'Raise the padding on .apss-item > summary to make each item taller.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-tags-grid'                         => __( 'Two-column layout', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-h2'                                => __( 'Column headings', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-tags .description'                 => __( 'Help text under the headings', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-item'                              => __( 'One saved group or text', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-item > summary'                    => __( 'The row you click to open it', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-item > summary::-webkit-details-marker' => __( 'Hides the default arrow (leave as is)', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-item[open] > summary'              => __( 'That row while it\'s open', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-item-sum'                          => __( 'Preview of what\'s saved', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-item-meta'                         => __( 'Small gray details (like "8 tags")', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-item-edit'                         => __( 'The "Edit" link', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-item-form'                         => __( 'Edit form inside an item', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-item-form label'                   => __( 'Labels in the edit form', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-item-buttons'                      => __( 'Save and Delete buttons', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-add'                               => __( 'Dashed "+ Add" box', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-add[open]'                         => __( 'That box while it\'s open', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-slug-wrap'                         => __( 'Live preview of the placeholder name', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'tags-codes'        => array(
				'title' => __( 'Hashtags & Placeholders: codes', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Hashtags & Placeholders screen, the codes you click to copy', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The blue {placeholder} codes, the "Copied" bubble, the placeholder table and the example box.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(
					__( 'Change background and color on .apss-code code to restyle the codes.', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
				'sel'   => array(
					'.apss-code'              => __( 'A code you click to copy', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-code code'         => __( 'The blue code text', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-code:hover code'   => __( 'The code under the mouse', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-copied'            => __( 'Dark "Copied" bubble', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-ph-cols'           => __( 'Two-column placeholder list', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-ph-cols h3'        => __( 'Headings in the placeholder list', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-ph td'             => __( 'Cells in the placeholder table', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-example'           => __( 'Gray example box', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-example p'         => __( 'Lines in the example box', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-phhint'            => __( 'Small hint under a field', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-phhint code'       => __( 'Code inside that hint', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
			'gopro'             => array(
				'show'  => ! class_exists( 'APSS_Upsell' ) || ! APSS_Upsell::has_pro(),
				'title' => __( 'Go Pro page', 'axiomsoftware-autopost-and-share-scheduler' ),
				'where' => __( 'Go Pro screen (only without Pro)', 'axiomsoftware-autopost-and-share-scheduler' ),
				'desc'  => __( 'The dark banner, feature cards and steps on the Go Pro page.', 'axiomsoftware-autopost-and-share-scheduler' ),
				'hints' => array(),
				'sel'   => array(
					'#adminmenu .apss-menu-pro' => __( 'Blue "Go Pro" link in the left menu', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-pro-hero'            => __( 'Dark banner at the top', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-pro-grid'            => __( 'Grid of feature cards', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-pro-card'            => __( 'One feature card', 'axiomsoftware-autopost-and-share-scheduler' ),
					'.apss-pro-how'             => __( '"How to add Pro" steps', 'axiomsoftware-autopost-and-share-scheduler' ),
				),
			),
		);
	}
}
