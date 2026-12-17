<?php
/**
 * Auto-share: when a WordPress post is published, share it to social media.
 *
 * How it works, in plain words:
 * 1. A post is published → a queue item is added, set to go out a few minutes later.
 * 2. When it's time, the text, link and picture are read from the post *then*,
 *    so last-minute edits (and the "Share on social" box) are always used.
 * 3. Each post is only ever auto-shared once. "Share now" can share it again.
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Auto {

	const OPTION = 'apss_auto';
	const M_SHARE = '_apss_share'; // '' (use the default) | 'yes' | 'no'.
	const M_TEXT  = '_apss_text';  // Custom text for this post.
	const M_JOB   = '_apss_job';   // Queue id of the auto-share (stops it sharing twice).

	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_publish' ), 20, 3 );
		add_filter( 'apss_prepare_job', array( __CLASS__, 'prepare' ) );
	}

	/* ---------------- Settings ---------------- */

	public static function defaults() {
		return array(
			'enabled'    => false,
			'platforms'  => array(),
			'types'      => array( 'post' ),
			'cats_mode'  => 'all', // all | only | except.
			'cats'       => array(),
			'default_on' => true,
			'delay'      => 5,
			'picture'    => 'card', // card (link preview) | featured (featured image).
			'template'   => "{title}\n\n{excerpt}",
			'templates'  => array(),
		);
	}

	public static function settings() {
		$s = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $s ) ? $s : array() );
	}

	public static function save_settings( array $in ) {
		$d   = self::defaults();
		$all = array_keys( APSS_Platforms::all() );
		$out = array(
			'enabled'    => ! empty( $in['enabled'] ),
			'platforms'  => array_values( array_intersect( $all, (array) ( isset( $in['platforms'] ) ? $in['platforms'] : array() ) ) ),
			'types'      => array_values( array_intersect( array_keys( self::post_types() ), (array) ( isset( $in['types'] ) ? $in['types'] : array() ) ) ),
			'cats_mode'  => isset( $in['cats_mode'] ) && in_array( $in['cats_mode'], array( 'all', 'only', 'except' ), true ) ? $in['cats_mode'] : 'all',
			'cats'       => array_values( array_filter( array_map( 'absint', (array) ( isset( $in['cats'] ) ? $in['cats'] : array() ) ) ) ),
			'default_on' => ! empty( $in['default_on'] ),
			'delay'      => max( 1, min( 1440, (int) ( isset( $in['delay'] ) ? $in['delay'] : $d['delay'] ) ) ),
			'picture'    => isset( $in['picture'] ) && 'featured' === $in['picture'] ? 'featured' : 'card',
			'template'   => trim( sanitize_textarea_field( isset( $in['template'] ) ? $in['template'] : '' ) ),
			'templates'  => array(),
		);
		if ( '' === $out['template'] ) {
			$out['template'] = $d['template'];
		}
		foreach ( (array) ( isset( $in['templates'] ) ? $in['templates'] : array() ) as $k => $t ) {
			$t = trim( sanitize_textarea_field( $t ) );
			if ( in_array( $k, $all, true ) && '' !== $t ) {
				$out['templates'][ $k ] = $t;
			}
		}
		update_option( self::OPTION, $out, false );
		return $out;
	}

	/** Public post types people can pick (Posts, Pages, and any custom ones like Products or Events). */
	public static function post_types() {
		$out = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $k => $t ) {
			if ( 'attachment' !== $k ) {
				$out[ $k ] = $t->labels->name;
			}
		}
		return $out;
	}

	/** Platforms for one post: the usual ones, unless an add-on (like Pro's content tags) changes them. */
	public static function post_platforms( $post ) {
		$all = self::platforms();
		$out = (array) apply_filters( 'apss_post_platforms', $all, get_post( $post ) );
		return array_values( array_filter( $out, array( 'APSS_Platforms', 'configured' ) ) );
	}

	/** Platforms auto-share and "Share now" post to: the ones picked, else every connected one. */
	public static function platforms() {
		$s   = self::settings();
		$out = array();
		foreach ( APSS_Platforms::all() as $k => $p ) {
			if ( APSS_Platforms::configured( $k ) && ( ! $s['platforms'] || in_array( $k, $s['platforms'], true ) ) ) {
				$out[] = $k;
			}
		}
		return $out;
	}

	/* ---------------- Should this post be shared? ---------------- */

	/**
	 * true, or a short reason it won't be auto-shared.
	 */
	public static function wanted( $post ) {
		$post = get_post( $post );
		$why  = self::wanted_base( $post );
		/**
		 * Add-ons can add their own reasons not to share (return a string), or allow a post (return true).
		 */
		return $post ? apply_filters( 'apss_auto_wanted', $why, $post, (string) get_post_meta( $post->ID, self::M_SHARE, true ) ) : $why;
	}

	private static function wanted_base( $post ) {
		$post = get_post( $post );
		$s    = self::settings();
		if ( ! $post ) {
			return __( 'The post was deleted.', 'axiomsoftware-autopost-and-share-scheduler' );
		}
		if ( ! $s['enabled'] ) {
			return __( 'Auto-share is turned off.', 'axiomsoftware-autopost-and-share-scheduler' );
		}
		if ( ! in_array( $post->post_type, $s['types'], true ) ) {
			return __( 'Auto-share is off for this type of content.', 'axiomsoftware-autopost-and-share-scheduler' );
		}
		if ( '' !== (string) $post->post_password ) {
			return __( 'The post is password protected.', 'axiomsoftware-autopost-and-share-scheduler' );
		}
		$choice = (string) get_post_meta( $post->ID, self::M_SHARE, true );
		if ( 'no' === $choice ) {
			return __( '"Don\'t share" was chosen for this post.', 'axiomsoftware-autopost-and-share-scheduler' );
		}
		if ( 'yes' === $choice ) {
			return true; // Chosen by hand: share it whatever the category.
		}
		if ( ! $s['default_on'] ) {
			return __( 'Posts are only shared when "Share" is chosen in the post\'s "Share on social" box.', 'axiomsoftware-autopost-and-share-scheduler' );
		}
		if ( 'all' !== $s['cats_mode'] && $s['cats'] && is_object_in_taxonomy( $post->post_type, 'category' ) ) {
			$in = (bool) array_intersect( $s['cats'], wp_get_post_categories( $post->ID ) );
			if ( 'only' === $s['cats_mode'] && ! $in ) {
				return __( 'The post isn\'t in one of the categories picked for auto-share.', 'axiomsoftware-autopost-and-share-scheduler' );
			}
			if ( 'except' === $s['cats_mode'] && $in ) {
				return __( 'The post is in a category that\'s left out of auto-share.', 'axiomsoftware-autopost-and-share-scheduler' );
			}
		}
		return true;
	}

	/* ---------------- Publishing ---------------- */

	/** A post was just published (now, or a scheduled one whose time came). */
	public static function on_publish( $new, $old, $post ) {
		if ( 'publish' !== $new || 'publish' === $old || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		self::maybe_queue( $post );
	}

	/**
	 * Add the auto-share to the queue, once per post. Called on publish, and
	 * again when the "Share on social" box is saved (the block editor saves
	 * that box a moment after publishing).
	 */
	public static function maybe_queue( $post ) {
		$post = get_post( $post );
		if ( ! $post || 'publish' !== $post->post_status || get_post_meta( $post->ID, self::M_JOB, true ) ) {
			return 0;
		}
		if ( true !== self::wanted( $post ) ) {
			return 0;
		}
		$platforms = self::post_platforms( $post );
		if ( ! $platforms ) {
			return 0;
		}
		// Very old posts being published again (e.g. imported) aren't news; skip anything dated over a week ago.
		if ( strtotime( $post->post_date_gmt . ' UTC' ) < time() - 7 * DAY_IN_SECONDS && '0000-00-00 00:00:00' !== $post->post_date_gmt ) {
			return 0;
		}
		$s  = self::settings();
		$id = APSS_Queue::create( self::empty_job( $platforms ), time() + 60 * (int) $s['delay'], 'auto', $post->ID );
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		update_post_meta( $post->ID, self::M_JOB, $id );
		return $id;
	}

	/** "Share now": share a published post right away (even if it was shared before). */
	public static function share_now( $post ) {
		$post = get_post( $post );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return new WP_Error( 'apss', __( 'Only published posts can be shared.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		$platforms = self::post_platforms( $post );
		if ( ! $platforms ) {
			return new WP_Error( 'apss', __( 'Nothing is connected yet. Connect a platform on the Connections tab first.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		$id = APSS_Queue::create( self::empty_job( $platforms ), time(), 'share', $post->ID );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( ! get_post_meta( $post->ID, self::M_JOB, true ) ) {
			update_post_meta( $post->ID, self::M_JOB, $id ); // Shared by hand, so don't auto-share it too.
		}
		return APSS_Queue::send( $id );
	}

	private static function empty_job( $platforms ) {
		return array(
			'text'      => '',
			'texts'     => array(),
			'link'      => '',
			'image_id'  => 0,
			'image_alt' => '',
			'platforms' => $platforms,
		);
	}

	/* ---------------- At send time: fill in the post ---------------- */

	public static function prepare( $job ) {
		if ( is_wp_error( $job ) || empty( $job['post_id'] ) || ! in_array( $job['source'], self::sources(), true ) ) {
			return $job;
		}
		$post = get_post( $job['post_id'] );
		if ( ! $post ) {
			return new WP_Error( 'apss_skip', __( 'Not shared: the post was deleted.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		if ( 'publish' !== $post->post_status ) {
			return new WP_Error( 'apss_skip', __( 'Not shared: the post isn\'t published anymore.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		if ( 'auto' === $job['source'] ) {
			$why = self::wanted( $post );
			if ( true !== $why ) {
				return new WP_Error( 'apss_skip', __( 'Not shared:', 'axiomsoftware-autopost-and-share-scheduler' ) . ' ' . $why );
			}
			// The editor saves the "Share on social" box after publishing, so work out the platforms again on the first try.
			if ( ! (int) $job['attempts'] ) {
				$job['platforms'] = self::post_platforms( $post );
				if ( ! $job['platforms'] ) {
					return new WP_Error( 'apss_skip', __( 'Not shared: none of this post\'s platforms are connected.', 'axiomsoftware-autopost-and-share-scheduler' ) );
				}
				APSS_Queue::set_platforms( $job['id'], $job['platforms'] );
			}
		}
		return self::fill( $job, $post );
	}

	/** Queue sources that are filled in from a WordPress post when they go out. Add-ons can add their own. */
	public static function sources() {
		return (array) apply_filters( 'apss_post_sources', array( 'auto', 'share' ) );
	}

	/** Text, link and picture for each platform, read from the post. Also used for the preview. */
	public static function fill( array $job, $post ) {
		$s     = self::settings();
		$own   = trim( (string) get_post_meta( $post->ID, self::M_TEXT, true ) );
		$thumb = (int) get_post_thumbnail_id( $post );
		if ( $thumb && ! wp_attachment_is_image( $thumb ) ) {
			$thumb = 0;
		}
		$job['link']      = get_permalink( $post );
		$job['image_id']  = 'featured' === $s['picture'] ? $thumb : 0;
		$job['image_alt'] = $thumb ? (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ) : '';
		if ( '' === $job['image_alt'] ) {
			$job['image_alt'] = wp_strip_all_tags( get_the_title( $post ) );
		}
		$job['images'] = array();
		$job['skip']   = array();
		if ( in_array( 'instagram', $job['platforms'], true ) ) {
			if ( $thumb ) {
				$job['images']['instagram'] = $thumb; // Instagram always needs a picture.
			} else {
				$job['skip']['instagram'] = __( 'Skipped: Instagram needs a picture and this post has no featured image.', 'axiomsoftware-autopost-and-share-scheduler' );
			}
		}

		$vars = self::vars( $post );
		$main = '' !== $own ? $own : $s['template'];
		$job['texts'] = array();
		foreach ( $job['platforms'] as $k ) {
			$tpl = '' !== $own ? $own : ( isset( $s['templates'][ $k ] ) ? $s['templates'][ $k ] : $main );
			$tpl = (string) apply_filters( 'apss_post_template', $tpl, $k, $post, '' !== $own ); // Add-ons can change the wording per post.
			$tpl = (string) apply_filters( 'apss_job_template', $tpl, $k, $job, $post ); // ...or per queued post (e.g. Pro's re-shares).
			$job['texts'][ $k ] = self::fit( $tpl, $vars, $k, $job );
		}
		$job['text'] = self::render( (string) apply_filters( 'apss_job_template', $main, '', $job, $post ), $vars );
		return $job;
	}

	/** The words the placeholders are replaced with. */
	public static function vars( $post ) {
		$excerpt = has_excerpt( $post ) ? $post->post_excerpt : wp_trim_words( excerpt_remove_blocks( strip_shortcodes( $post->post_content ) ), 55, '…' );
		$cats    = is_object_in_taxonomy( $post->post_type, 'category' ) ? get_the_category( $post->ID ) : array();
		$tags    = array();
		foreach ( array_slice( (array) get_the_tags( $post->ID ), 0, 5 ) as $t ) {
			if ( $t instanceof WP_Term ) {
				$tags = array_merge( $tags, APSS_Placeholders::clean_tags( str_replace( ' ', '', ucwords( $t->name ) ) ) );
			}
		}
		$vars    = array(
			'{title}'    => get_the_title( $post ),
			'{excerpt}'  => $excerpt,
			'{author}'   => get_the_author_meta( 'display_name', (int) $post->post_author ),
			'{site}'     => get_bloginfo( 'name' ),
			'{date}'     => get_the_date( '', $post ),
			'{category}' => $cats ? $cats[0]->name : '',
			'{url}'      => get_permalink( $post ),
			'{tags}'     => implode( ' ', $tags ),
		);
		foreach ( $vars as $k => $v ) {
			$vars[ $k ] = trim( preg_replace( '/[ \t]+/', ' ', html_entity_decode( wp_strip_all_tags( (string) $v ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		}
		// Plus {day}, {year}, your hashtag groups {#name} and saved text {name}.
		$vars = array_merge( APSS_Placeholders::values(), $vars );
		return apply_filters( 'apss_auto_vars', $vars, $post );
	}

	/** The placeholders people can use in auto-share text, with a short description of each. */
	public static function placeholders() {
		return array_merge( APSS_Placeholders::post_builtin(), APSS_Placeholders::builtin() );
	}

	public static function render( $tpl, array $vars ) {
		return APSS_Placeholders::render( $tpl, $vars );
	}

	/**
	 * Fill in the template for one platform, shortening the excerpt (and, if
	 * that's still not enough, the whole text) so it fits the platform's limit.
	 */
	public static function fit( $tpl, array $vars, $platform, array $job ) {
		$p     = APSS_Platforms::get( $platform );
		$limit = $p ? (int) $p['limit'] : 300;
		$len   = function ( $text ) use ( $job, $platform ) {
			$job['texts'] = array( $platform => $text );
			$job['text']  = $text;
			return APSS_Platforms::length( $platform, APSS_Queue::text_for( APSS_Queue::with_link( $job, $platform ), $platform ) ); // Measured with the link as it will be sent.
		};
		$text = self::render( $tpl, $vars );
		if ( $len( $text ) <= $limit ) {
			return $text;
		}
		// Shorten the excerpt word by word.
		if ( false !== strpos( $tpl, '{excerpt}' ) && '' !== $vars['{excerpt}'] ) {
			$words = preg_split( '/\s+/u', rtrim( $vars['{excerpt}'], '…. ' ) );
			while ( count( $words ) > 1 ) {
				array_pop( $words );
				$v              = $vars;
				$v['{excerpt}'] = rtrim( implode( ' ', $words ), ',;:-–— ' ) . '…';
				$text           = self::render( $tpl, $v );
				if ( $len( $text ) <= $limit ) {
					return $text;
				}
			}
			$v              = $vars;
			$v['{excerpt}'] = '';
			$text           = self::render( $tpl, $v );
		}
		// Still too long (a very long title or custom text): cut the end off.
		$chars = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
		while ( $chars && $len( implode( '', $chars ) . '…' ) > $limit ) {
			array_splice( $chars, -max( 1, (int) ( ( $len( implode( '', $chars ) ) - $limit ) / 2 ) ) );
		}
		return rtrim( implode( '', $chars ) ) . '…';
	}

	/** The latest queue item for a post (auto or shared by hand). */
	public static function last_job( $post_id ) {
		global $wpdb;
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE post_id = %d ORDER BY id DESC LIMIT 1', APSS_Queue::table(), $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our own table; results change every minute, so no caching.
		return $id ? APSS_Queue::get( $id ) : null;
	}
}
