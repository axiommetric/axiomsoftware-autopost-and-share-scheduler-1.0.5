<?php
/**
 * Setup: one tab per posting place, plus "Posting on time" and
 * "Troubleshooting". Written for someone who has never done this before:
 * every click, in large easy-to-read steps.
 *
 * Add-ons add a tab with the 'apss_setup_tabs' filter:
 *   'key' => array( 'label' => 'Name', 'render' => callable ).
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Guide {

	public static function tabs() {
		return apply_filters(
			'apss_setup_tabs',
			array(
				'bluesky' => array(
					'label'  => 'Bluesky',
					'render' => array( __CLASS__, 'bluesky' ),
				),
				'x'         => array(
					'label'  => 'X',
					'render' => array( __CLASS__, 'x' ),
				),
				'facebook'  => array(
					'label'  => 'Facebook',
					'render' => array( __CLASS__, 'facebook' ),
				),
				'instagram' => array(
					'label'  => 'Instagram',
					'render' => array( __CLASS__, 'instagram' ),
				),
				'discord' => array(
					'label'  => 'Discord',
					'render' => array( __CLASS__, 'discord' ),
				),
				'cron'    => array(
					'label'  => __( 'Posting on time', 'axiomsoftware-autopost-and-share-scheduler' ),
					'render' => array( __CLASS__, 'cron' ),
				),
				'help'    => array(
					'label'  => __( 'Troubleshooting', 'axiomsoftware-autopost-and-share-scheduler' ),
					'render' => array( __CLASS__, 'help' ),
				),
			)
		);
	}

	public static function current() {
		$tabs = self::tabs();
		$t    = isset( $_GET['guide'] ) ? sanitize_key( wp_unslash( $_GET['guide'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $tabs[ $t ] ) ? $t : (string) key( $tabs );
	}

	public static function url( $tab ) {
		return add_query_arg( array( 'page' => 'apss-guide', 'guide' => $tab ), admin_url( 'admin.php' ) );
	}

	public static function render() {
		$tabs = self::tabs();
		$cur  = self::current();
		echo '<nav class="apss-subtabs" aria-label="' . esc_attr__( 'Setup steps', 'axiomsoftware-autopost-and-share-scheduler' ) . '">';
		foreach ( $tabs as $k => $t ) {
			$on = $k === $cur;
			$ok = APSS_Platforms::get( $k ) && APSS_Platforms::configured( $k );
			printf(
				'<a href="%s" class="apss-subtab%s"%s>%s%s</a>',
				esc_url( self::url( $k ) ),
				$on ? ' is-active' : '',
				$on ? ' aria-current="page"' : '',
				esc_html( $t['label'] ),
				$ok ? ' <span class="apss-done" title="' . esc_attr__( 'Connected', 'axiomsoftware-autopost-and-share-scheduler' ) . '">✓</span>' : ''
			);
		}
		echo '</nav><div class="apss-gpage">';
		call_user_func( $tabs[ $cur ]['render'] );
		echo '</div>';
	}

	/* ---------------- Pieces ---------------- */

	/** Heading with the "Free / About N minutes" tags. */
	private static function head( $title, $tags ) {
		echo '<h2 class="apss-gtitle">' . esc_html( $title );
		foreach ( $tags as $cls => $text ) {
			echo ' <span class="apss-tag ' . esc_attr( $cls ) . '">' . esc_html( $text ) . '</span>';
		}
		echo '</h2>';
	}

	/** "What you need" box. */
	private static function need( $html ) {
		echo '<div class="apss-need"><span class="apss-need-label">' . esc_html__( 'What you need', 'axiomsoftware-autopost-and-share-scheduler' ) . '</span><p>' . wp_kses_post( $html ) . '</p></div>';
	}

	/** Numbered steps (each item is HTML). */
	private static function steps( array $items ) {
		echo '<ol class="apss-steps">';
		foreach ( $items as $i ) {
			echo '<li>' . wp_kses_post( $i ) . '</li>';
		}
		echo '</ol>';
	}

	private static function note( $html, $kind = 'info' ) {
		echo '<div class="apss-note is-' . esc_attr( $kind ) . '">' . wp_kses_post( $html ) . '</div>';
	}

	/** Button to the platform's box on the Connections tab. */
	private static function go( $platform ) {
		$p = APSS_Platforms::get( $platform );
		if ( ! $p ) {
			return;
		}
		$done = APSS_Platforms::configured( $platform );
		printf(
			'<p class="apss-go"><a class="button button-primary button-hero" href="%s">%s</a>%s</p>',
			esc_url( admin_url( 'admin.php?page=apss-connections#apss-' . ( isset( $p['card'] ) ? $p['card'] : $platform ) ) ),
			/* translators: %s: platform */
			esc_html( sprintf( __( 'Go to the %s connection', 'axiomsoftware-autopost-and-share-scheduler' ), $p['label'] ) ),
			$done ? ' <span class="apss-done-text">✓ ' . esc_html__( 'Already connected', 'axiomsoftware-autopost-and-share-scheduler' ) . '</span>' : ''
		);
	}

	private static function conn_link( $platform ) {
		$p = APSS_Platforms::get( $platform );
		return esc_url( admin_url( 'admin.php?page=apss-connections#apss-' . ( $p && isset( $p['card'] ) ? $p['card'] : $platform ) ) );
	}

	/** A sub-heading inside a page. */
	private static function part( $title, $id = '' ) {
		echo '<h3 class="apss-gpart"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>' . esc_html( $title ) . '</h3>';
	}

	/** Your site's address, ready to copy. */
	private static function site_box() {
		return '<code class="apss-copy">' . esc_html( home_url( '/' ) ) . '</code>';
	}

	/* ---------------- Bluesky ---------------- */

	public static function bluesky() {
		self::head( 'Bluesky', array( 'is-free' => __( 'Free', 'axiomsoftware-autopost-and-share-scheduler' ), '' => __( 'About 3 minutes', 'axiomsoftware-autopost-and-share-scheduler' ) ) );
		self::need( __( 'A Bluesky account. Instead of your real password, Bluesky lets you make an <strong>app password</strong> just for this site. It can post for you, but it can\'t change your password or delete your account, and you can cancel it any time.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		self::steps(
			array(
				__( 'Go to <a href="https://bsky.app" target="_blank" rel="noopener">bsky.app</a> and sign in.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Click <strong>Settings</strong> — the gear in the menu on the left. (On a phone, tap your profile picture first.)', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Click <strong>Privacy and security</strong>, then <strong>App passwords</strong>.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Click <strong>Add App Password</strong>. Give it a name you\'ll recognize, like <em>My website</em>. Leave "Allow access to your direct messages" turned <strong>off</strong> — it isn\'t needed.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Bluesky shows a password that looks like <code>abcd-efgh-ijkl-mnop</code>. <strong>Copy it now</strong> — Bluesky only shows it once. (Lost it? Just make another one.)', 'axiomsoftware-autopost-and-share-scheduler' ),
				/* translators: %s: link */
				sprintf( __( 'Come back here and open the <a href="%s">Connections</a> tab. In the Bluesky box, type your <strong>handle</strong> — the name after the @ on your profile, like <code>yourname.bsky.social</code> — and paste the app password.', 'axiomsoftware-autopost-and-share-scheduler' ), self::conn_link( 'bluesky' ) ),
				__( 'Click <strong>Save</strong>. The plugin signs in right away and tells you if it worked.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'To be sure, open <strong>Send a test post</strong> and click <strong>Post it</strong>, then look at your Bluesky profile. Done!', 'axiomsoftware-autopost-and-share-scheduler' ),
			)
		);
		self::note( __( '<strong>Good to know:</strong> Bluesky posts can be up to 300 characters. To stop this site posting, click <strong>Disconnect</strong>, or delete the app password in Bluesky (Settings → Privacy and security → App passwords).', 'axiomsoftware-autopost-and-share-scheduler' ) );
		self::go( 'bluesky' );
	}

	/* ---------------- X ---------------- */

	public static function x() {
		self::head( 'X', array( 'is-cost' => __( 'Costs money', 'axiomsoftware-autopost-and-share-scheduler' ), '' => __( 'About 15 minutes', 'axiomsoftware-autopost-and-share-scheduler' ) ) );
		?>
		<div class="apss-cost-box">
			<h3>💲 <?php esc_html_e( 'How X charges', 'axiomsoftware-autopost-and-share-scheduler' ); ?></h3>
			<p><?php esc_html_e( 'X doesn\'t let websites post for free. You buy credits from X ahead of time, and every post this site makes takes a little from them. This plugin never charges you anything — the money goes to X.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></p>
			<ul>
				<li><?php esc_html_e( 'At the time of writing, a normal post costs about 1.5 cents, and a post with a link costs about 20 cents. X sets and changes these prices — check the current prices in the X developer console.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
				<li><?php esc_html_e( 'Start small (for example $5) and see how fast it goes. The console shows your balance and what each day cost.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
				<li><?php esc_html_e( 'If your credits run out, posts to X stop (the plugin tells you why) and everything else keeps working. Add credits and X posting starts again.', 'axiomsoftware-autopost-and-share-scheduler' ); ?></li>
			</ul>
		</div>
		<?php
		self::need( __( 'The X account you want to post from, and a payment card for X credits. Setting up takes four "keys" — long codes that let this site post as you. You\'ll copy all four into the X box on the Connections tab.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		self::part( __( 'Part 1: Make a developer app', 'axiomsoftware-autopost-and-share-scheduler' ) );
		self::steps(
			array(
				__( 'Go to <a href="https://console.x.com" target="_blank" rel="noopener">console.x.com</a> and sign in with the X account you want this site to post as.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'If it\'s your first time, X asks you to accept the <strong>Developer Agreement</strong> and describe what you\'ll do. Something simple is fine: <em>"Posting updates from my own website to my own X account."</em>', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Add credits: find <strong>Billing</strong> or <strong>Credits</strong> in the console menu and buy a small amount to start.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Click <strong>Create App</strong> (or <strong>New App</strong>). Name it after your site and add a short description.', 'axiomsoftware-autopost-and-share-scheduler' ),
			)
		);
		self::part( __( 'Part 2: Let the app post (Read and write)', 'axiomsoftware-autopost-and-share-scheduler' ) );
		self::steps(
			array(
				__( 'Open your new app and find <strong>User authentication settings</strong>. Click <strong>Set up</strong> (or <strong>Edit</strong>).', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Under <strong>App permissions</strong>, pick <strong>Read and write</strong>. (Not "Read only" — then it can\'t post.)', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Under <strong>Type of App</strong>, pick <strong>Web App, Automated App or Bot</strong>.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'X asks for a <strong>Callback URI</strong> and a <strong>Website URL</strong>. This plugin doesn\'t use them, but X wants something there — paste your site\'s address into both:', 'axiomsoftware-autopost-and-share-scheduler' ) . '<br>' . self::site_box(),
				__( 'Click <strong>Save</strong>. If X shows you a "Client ID" and "Client Secret", you can close that — they\'re not needed here.', 'axiomsoftware-autopost-and-share-scheduler' ),
			)
		);
		self::part( __( 'Part 3: Copy the four keys', 'axiomsoftware-autopost-and-share-scheduler' ) );
		self::steps(
			array(
				__( 'In your app, open <strong>Keys and tokens</strong>.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Under <strong>API Key and Secret</strong> (sometimes "Consumer Keys"), click <strong>Generate</strong> or <strong>Regenerate</strong>. Copy the <strong>API Key</strong> and the <strong>API Key Secret</strong> somewhere safe right away — X only shows them once.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Under <strong>Access Token and Secret</strong>, click <strong>Generate</strong>. Copy the <strong>Access Token</strong> and the <strong>Access Token Secret</strong>. It should say they were created with <strong>Read and Write</strong> permissions. If it says "Read", go back to Part 2, then generate them again.', 'axiomsoftware-autopost-and-share-scheduler' ),
				/* translators: %s: link */
				sprintf( __( 'Open the <a href="%s">Connections</a> tab, paste the four keys into the X box (each into its own field), and click <strong>Save</strong>. The plugin checks them right away.', 'axiomsoftware-autopost-and-share-scheduler' ), self::conn_link( 'x' ) ),
				__( 'Want to be sure? Use <strong>Send a test post to X</strong>. (It uses one post\'s worth of credits.)', 'axiomsoftware-autopost-and-share-scheduler' ),
			)
		);
		self::note( __( '<strong>Can\'t find a button?</strong> X changes its developer console often, so names can differ a little. Look for the same words: "Read and write", "Keys and tokens", "Access Token and Secret".', 'axiomsoftware-autopost-and-share-scheduler' ) );
		self::note( __( '<strong>Keep the keys private</strong> — anyone with all four can post as you. If they ever leak, click Regenerate in the X console and paste the new ones here.', 'axiomsoftware-autopost-and-share-scheduler' ), 'warn' );
		self::go( 'x' );
	}

	/* ---------------- Facebook ---------------- */

	public static function facebook() {
		self::head( 'Facebook', array( 'is-free' => __( 'Free', 'axiomsoftware-autopost-and-share-scheduler' ), '' => __( 'About 15 minutes', 'axiomsoftware-autopost-and-share-scheduler' ) ) );
		self::need( __( 'A <strong>Facebook Page</strong> (not a personal profile — Facebook doesn\'t let sites post to personal profiles), and the Facebook account that manages that Page. You\'ll make a free "Meta app": it\'s just a key that belongs to you. It doesn\'t need to be approved or published.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		self::part( __( 'Part 1: Make your Meta app', 'axiomsoftware-autopost-and-share-scheduler' ) );
		self::steps(
			array(
				__( 'Go to <a href="https://developers.facebook.com" target="_blank" rel="noopener">developers.facebook.com</a> and log in with the Facebook account that manages your Page. First time? Click <strong>Get Started</strong> and follow the prompts to register as a developer (it\'s free; Facebook may ask to confirm your phone or email).', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Click <strong>My Apps</strong>, then <strong>Create App</strong>.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Type an <strong>app name</strong> (your site\'s name is fine) and your email, then click <strong>Next</strong>.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Facebook asks what the app is for (<strong>use cases</strong>). Tick <strong>Manage everything on your Page</strong>. If you\'ll post to Instagram too, also tick the Instagram one (<strong>Manage messaging & content on Instagram</strong>). Click <strong>Next</strong>.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'If it asks about a <strong>business portfolio</strong>, you can pick <strong>I don\'t want to connect a business portfolio yet</strong>. Click <strong>Next</strong>, then <strong>Create app</strong> (Facebook may ask for your password).', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'In your app\'s menu on the left, open <strong>App settings</strong> → <strong>Basic</strong>. You\'ll see the <strong>App ID</strong> (only numbers) and <strong>App secret</strong> (click <strong>Show</strong>).', 'axiomsoftware-autopost-and-share-scheduler' ),
				/* translators: %s: link */
				sprintf( __( 'Open the <a href="%s">Connections</a> tab. In the Facebook & Instagram box, step 1, paste the App ID and App secret and click <strong>Save</strong>.', 'axiomsoftware-autopost-and-share-scheduler' ), self::conn_link( 'facebook' ) ),
			)
		);
		self::note( __( 'Your app can stay in <strong>Development</strong> mode. Because you\'re the app\'s owner and your Page\'s admin, you don\'t need Meta\'s "App Review" to post to your own Page.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		self::part( __( 'Part 2: Get a token and connect your Page', 'axiomsoftware-autopost-and-share-scheduler' ), 'apss-token' );
		echo '<p class="apss-gtext">' . esc_html__( 'A token is a long code that proves you said this site may post. You make it in a Meta tool called Graph API Explorer, then paste it here once. The plugin swaps it for one that doesn\'t expire.', 'axiomsoftware-autopost-and-share-scheduler' ) . '</p>';
		self::steps(
			array(
				__( 'Open <a href="https://developers.facebook.com/tools/explorer/" target="_blank" rel="noopener">Graph API Explorer</a> (logged in as the same Facebook account).', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'On the right, under <strong>Meta App</strong>, choose the app you just made.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Under <strong>User or Page</strong>, choose <strong>User Token</strong> (or "Get User Access Token").', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Under <strong>Permissions</strong>, add each of these (type the name and click it):', 'axiomsoftware-autopost-and-share-scheduler' ) . '<ul class="apss-perms"><li><code>pages_show_list</code></li><li><code>pages_read_engagement</code></li><li><code>pages_manage_posts</code></li><li><code>business_management</code></li><li><code>instagram_basic</code> ' . esc_html__( '(for Instagram)', 'axiomsoftware-autopost-and-share-scheduler' ) . '</li><li><code>instagram_content_publish</code> ' . esc_html__( '(for Instagram)', 'axiomsoftware-autopost-and-share-scheduler' ) . '</li></ul>',
				__( 'Click <strong>Generate Access Token</strong>. A Facebook window opens. Click <strong>Continue</strong>. <strong>When it asks which Pages to allow, tick your Page</strong> (and your Instagram account, if it\'s listed). This is the step people most often miss. Then click <strong>Save</strong> / <strong>Done</strong>.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Back in Graph API Explorer, the <strong>Access Token</strong> box at the top now has a long code starting with <code>EAA</code>. Click inside it, select all, and copy it.', 'axiomsoftware-autopost-and-share-scheduler' ),
				/* translators: %s: link */
				sprintf( __( 'Within the hour (this token is temporary), open the <a href="%s">Connections</a> tab → Facebook & Instagram → step 2. Paste it and click <strong>Find my Pages</strong>.', 'axiomsoftware-autopost-and-share-scheduler' ), self::conn_link( 'facebook' ) ),
				__( 'Pick your Page from the list and click <strong>Connect this Page</strong>. Done — the saved Page token doesn\'t expire. If your Instagram account is linked to that Page, it\'s connected at the same time.', 'axiomsoftware-autopost-and-share-scheduler' ),
			)
		);
		self::note( __( '<strong>Later on:</strong> if you change your Facebook password or remove the app from your Facebook settings, the connection stops. Just repeat Part 2.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		self::go( 'facebook' );
	}

	/* ---------------- Instagram ---------------- */

	public static function instagram() {
		self::head( 'Instagram', array( 'is-free' => __( 'Free', 'axiomsoftware-autopost-and-share-scheduler' ), '' => __( 'About 10 minutes', 'axiomsoftware-autopost-and-share-scheduler' ) ) );
		self::need(
			/* translators: %s: link */
			sprintf( __( 'An Instagram <strong>professional</strong> account (Business or Creator — switching is free), linked to your Facebook Page. Instagram goes through Facebook, so do the <a href="%s">Facebook</a> steps first.', 'axiomsoftware-autopost-and-share-scheduler' ), esc_url( self::url( 'facebook' ) ) )
		);
		self::part( __( 'Part 1: Get Instagram ready', 'axiomsoftware-autopost-and-share-scheduler' ) );
		self::steps(
			array(
				__( 'In the Instagram app, go to your profile, tap the menu <strong>☰</strong>, then <strong>Settings</strong>.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Tap <strong>Account type and tools</strong> → <strong>Switch to professional account</strong>, and choose <strong>Creator</strong> or <strong>Business</strong>. (Already professional? Skip this.)', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Link it to your Facebook Page: on your Instagram profile tap <strong>Edit profile</strong> → <strong>Page</strong> (or "Connect or create") and choose your Page. You can also do it from your Facebook Page: <strong>Settings</strong> → <strong>Linked accounts</strong> → <strong>Instagram</strong> → <strong>Connect</strong>.', 'axiomsoftware-autopost-and-share-scheduler' ),
			)
		);
		self::part( __( 'Part 2: Connect it here', 'axiomsoftware-autopost-and-share-scheduler' ) );
		self::steps(
			array(
				/* translators: %s: link */
				sprintf( __( 'Make a new token as in <a href="%s">Facebook, Part 2</a>. Include <code>instagram_basic</code> and <code>instagram_content_publish</code>, and when Facebook asks, tick your Instagram account as well as your Page.', 'axiomsoftware-autopost-and-share-scheduler' ), esc_url( self::url( 'facebook' ) . '#apss-token' ) ),
				/* translators: %s: link */
				sprintf( __( 'On the <a href="%s">Connections</a> tab, paste it into Facebook & Instagram → step 2 and click <strong>Find my Pages</strong>. Your Page should now say <strong>Instagram: @yourname</strong>.', 'axiomsoftware-autopost-and-share-scheduler' ), self::conn_link( 'instagram' ) ),
				__( 'Click <strong>Connect this Page</strong>, then try <strong>Send a test post to Instagram</strong>. It posts a simple picture with your site\'s name.', 'axiomsoftware-autopost-and-share-scheduler' ),
			)
		);
		self::note( __( '<strong>Instagram is different:</strong> every post needs a picture, and links in captions can\'t be clicked. Instagram also downloads the picture from your site, so your site must be public on the internet — not a local test site, behind a password, or in maintenance mode.', 'axiomsoftware-autopost-and-share-scheduler' ), 'warn' );
		self::go( 'instagram' );
	}

	/* ---------------- Discord ---------------- */

	public static function discord() {
		self::head( 'Discord', array( 'is-free' => __( 'Free', 'axiomsoftware-autopost-and-share-scheduler' ), '' => __( 'About 2 minutes', 'axiomsoftware-autopost-and-share-scheduler' ) ) );
		self::need( __( 'A Discord server where you\'re the owner, or have the <strong>Manage Webhooks</strong> permission. A <strong>webhook</strong> is a private address that lets this site post into one channel — there\'s no bot to install.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		self::steps(
			array(
				__( 'Open Discord (the app, or <a href="https://discord.com/app" target="_blank" rel="noopener">discord.com/app</a>) and go to your server.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Hover over the channel you want posts in — for example <em>#announcements</em> — and click the <strong>gear</strong> next to it (Edit Channel).', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'On the left, click <strong>Integrations</strong>. Then click <strong>Webhooks</strong> (or <strong>Create Webhook</strong>).', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Click <strong>New Webhook</strong>. Discord gives it a funny name — click it to change the name and picture to your site\'s, if you like. Check that <strong>Channel</strong> shows the right channel.', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Click <strong>Copy Webhook URL</strong>. If a bar appears at the bottom, click <strong>Save Changes</strong>.', 'axiomsoftware-autopost-and-share-scheduler' ),
				/* translators: %s: link */
				sprintf( __( 'Come back here and open the <a href="%s">Connections</a> tab. Paste it into <strong>Webhook URL</strong> in the Discord box and click <strong>Save</strong>.', 'axiomsoftware-autopost-and-share-scheduler' ), self::conn_link( 'discord' ) ),
				__( 'Open <strong>Send a test post</strong> and click <strong>Post it</strong>. It should show up in your channel within a second or two. Done!', 'axiomsoftware-autopost-and-share-scheduler' ),
			)
		);
		self::note( __( '<strong>Keep the webhook URL private</strong> — anyone who has it can post in that channel. If it ever leaks, delete the webhook in Discord and make a new one. Discord posts can be up to 2,000 characters.', 'axiomsoftware-autopost-and-share-scheduler' ), 'warn' );
		self::go( 'discord' );
	}

	/* ---------------- Cron ---------------- */

	public static function cron() {
		self::head( __( 'Posting on time', 'axiomsoftware-autopost-and-share-scheduler' ), array( '' => __( 'Recommended', 'axiomsoftware-autopost-and-share-scheduler' ), 'is-time' => __( 'About 5 minutes', 'axiomsoftware-autopost-and-share-scheduler' ) ) );
		self::need( __( 'Access to your web hosting control panel (cPanel, Site Tools, hPanel, Plesk…). Not sure? Your host\'s support can do this for you — ask them to <strong>"run wp-cron.php every 5 minutes"</strong>.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		echo '<p class="apss-gtext">' . esc_html__( 'WordPress has a built-in scheduler, but on most sites it only runs when someone visits. On a quiet site, a post scheduled for 8:00 might not go out until the next visitor shows up. A "cron job" on your hosting fixes that by waking WordPress up every few minutes.', 'axiomsoftware-autopost-and-share-scheduler' ) . '</p>';
		self::steps(
			array(
				__( 'Log in to your hosting control panel and look for <strong>Cron Jobs</strong> (sometimes under "Advanced" or "Devs").', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'Add a new cron job that runs <strong>every 5 minutes</strong>. If it asks for a timing line, use: <code>*/5 * * * *</code>', 'axiomsoftware-autopost-and-share-scheduler' ),
				__( 'For the command, copy and paste this line — it\'s already filled in with your site\'s address:', 'axiomsoftware-autopost-and-share-scheduler' ) . '<br><code class="apss-copy">wget -q -O - "' . esc_html( site_url( 'wp-cron.php?doing_wp_cron' ) ) . '" &gt;/dev/null 2&gt;&amp;1</code>',
				__( 'Save it. After about 10 minutes, open the <strong>Status</strong> tab: "Scheduler" should show a green check.', 'axiomsoftware-autopost-and-share-scheduler' ),
			)
		);
		self::note( __( '<strong>Optional:</strong> once the cron job works, you can tell WordPress to rely on it by adding <code>define( \'DISABLE_WP_CRON\', true );</code> to <code>wp-config.php</code>, above the line that says "That\'s all, stop editing". Skip this if you\'re not comfortable editing that file.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		printf( '<p class="apss-go"><a class="button button-hero" href="%s">%s</a></p>', esc_url( admin_url( 'admin.php?page=apss-status' ) ), esc_html__( 'Check the Status tab', 'axiomsoftware-autopost-and-share-scheduler' ) );
	}

	/* ---------------- Troubleshooting ---------------- */

	public static function help() {
		self::head( __( 'Troubleshooting', 'axiomsoftware-autopost-and-share-scheduler' ), array() );
		$faq = array(
			array( __( 'Bluesky says it "didn\'t accept the handle or app password"', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Check the handle for typos (yourname.bsky.social — you don\'t need the @). Make sure you pasted the <strong>app password</strong>, not your normal password. When in doubt, make a new app password and paste that.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( __( 'Discord says the webhook "doesn\'t exist"', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'The webhook was deleted in Discord, or only part of the address was copied. Use the <strong>Copy Webhook URL</strong> button again and paste the whole thing.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( __( 'X says the keys weren\'t accepted (401)', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'One of the four keys is incomplete, or the Access Token was made before you switched the app to <strong>Read and write</strong>. Generate a new Access Token and Secret and paste them again.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( __( 'X says no credits / payment required (402)', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Your X API credits ran out. Add more in the X developer console (console.x.com) under Billing or Credits.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( __( 'Facebook: "No Facebook Pages came back"', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'When Facebook asked which Pages to allow, your Page wasn\'t ticked. In Graph API Explorer, generate a new token and tick your Page this time.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( __( 'Facebook: "the token has expired"', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Tokens from Graph API Explorer only last about an hour. Make a new one and paste it straight away — once connected, the saved Page token doesn\'t expire.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( __( 'Instagram isn\'t found, or "not linked to this Page"', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Check the Instagram account is a professional account and linked to the same Facebook Page, and that the token included <code>instagram_basic</code> and <code>instagram_content_publish</code>. Then paste a new token.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( __( 'Instagram "couldn\'t download the picture"', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Instagram fetches the picture from your site, so the site has to be public. Local test sites, password-protected sites and maintenance mode block it.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( __( '"cURL error 28" or "couldn\'t connect"', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Your site couldn\'t reach the platform. Try again in a minute. If it keeps happening, a security plugin or your host may be blocking outgoing connections — the <strong>Status</strong> tab has a check for this.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
			array( __( 'Scheduled posts go out late', 'axiomsoftware-autopost-and-share-scheduler' ), sprintf( /* translators: %s: link */ __( 'Set up the cron job on the <a href="%s">Posting on time</a> tab.', 'axiomsoftware-autopost-and-share-scheduler' ), esc_url( self::url( 'cron' ) ) ) ),
			array( __( 'Something else', 'axiomsoftware-autopost-and-share-scheduler' ), __( 'Open the <strong>Status</strong> tab and click <strong>Run checks again</strong>. Anything red explains what\'s wrong and how to fix it.', 'axiomsoftware-autopost-and-share-scheduler' ) ),
		);
		echo '<div class="apss-faq">';
		foreach ( $faq as $q ) {
			echo '<details class="apss-q"><summary>' . esc_html( $q[0] ) . '</summary><p>' . wp_kses_post( $q[1] ) . '</p></details>';
		}
		echo '</div>';
	}
}
