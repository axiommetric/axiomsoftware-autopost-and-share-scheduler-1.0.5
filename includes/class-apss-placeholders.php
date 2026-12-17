<?php
/**
 * Placeholders and hashtag groups, kept in one place.
 *
 * - Built-in placeholders: {site}, {date}, {day}... (and post ones like {title} for auto-share).
 * - Hashtag groups: a named list of hashtags, used as {#name}. Can use all of them or a few at random.
 * - Saved text: a named piece of text, used as {name}. Handy for a sign-off like "Follow us for more!".
 *
 * Placeholders are filled in when the post goes out (Compose and Auto-share).
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Placeholders {

	const OPTION = 'apss_tags';
	const MAX_TAGS = 30;

	public static function init() {
		// After auto-share has filled in its post (priority 10).
		add_filter( 'apss_prepare_job', array( __CLASS__, 'prepare' ), 20 );
	}

	/* ---------------- Saved groups and text ---------------- */

	public static function data() {
		$d = get_option( self::OPTION, array() );
		$d = is_array( $d ) ? $d : array();
		return array(
			'groups'   => isset( $d['groups'] ) && is_array( $d['groups'] ) ? $d['groups'] : array(),
			'snippets' => isset( $d['snippets'] ) && is_array( $d['snippets'] ) ? $d['snippets'] : array(),
		);
	}

	private static function store( array $d ) {
		ksort( $d['groups'] );
		ksort( $d['snippets'] );
		update_option( self::OPTION, $d, false );
	}

	/** "Game Day!" → "game-day". Placeholder names: small letters, numbers and dashes. */
	public static function slug( $name ) {
		$s = strtolower( remove_accents( (string) $name ) );
		$s = preg_replace( '/[^a-z0-9]+/', '-', $s );
		return substr( trim( $s, '-' ), 0, 40 );
	}

	/** "hockey, #NHL  Go Blues" → [ '#hockey', '#NHL', '#Go', '#Blues' ] */
	public static function clean_tags( $raw ) {
		$out = array();
		foreach ( preg_split( '/[\s,;]+/u', (string) $raw, -1, PREG_SPLIT_NO_EMPTY ) as $t ) {
			$t = preg_replace( '/[^\p{L}\p{N}_]/u', '', $t );
			if ( '' !== $t && ! preg_match( '/^\d+$/', $t ) ) { // A hashtag can't be only numbers.
				$out[ strtolower( $t ) ] = '#' . $t;
			}
		}
		return array_slice( array_values( $out ), 0, self::MAX_TAGS );
	}

	/** Reserved names: the built-in placeholders. */
	public static function reserved() {
		$names = array();
		foreach ( array_merge( array_keys( self::builtin() ), array_keys( self::post_builtin() ) ) as $k ) {
			$names[] = trim( $k, '{}' );
		}
		return $names;
	}

	/** Add, change or delete a hashtag group or saved text. Returns the slug or WP_Error. */
	public static function save_item( $type, array $in ) {
		$d    = self::data();
		$list = 'group' === $type ? 'groups' : 'snippets';
		$old  = isset( $in['old'] ) ? self::slug( $in['old'] ) : '';
		if ( ! empty( $in['delete'] ) ) {
			unset( $d[ $list ][ $old ] );
			self::store( $d );
			return $old;
		}
		$slug = self::slug( isset( $in['name'] ) ? $in['name'] : '' );
		if ( '' === $slug ) {
			return new WP_Error( 'apss', __( 'Give it a name, like "hockey" or "signature".', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		if ( 'snippet' === $type && in_array( $slug, self::reserved(), true ) ) {
			/* translators: %s: placeholder */
			return new WP_Error( 'apss', sprintf( __( '{%s} is already a built-in placeholder. Pick another name.', 'axiomsoftware-autopost-and-share-scheduler' ), $slug ) );
		}
		if ( $slug !== $old && isset( $d[ $list ][ $slug ] ) ) {
			/* translators: %s: name */
			return new WP_Error( 'apss', sprintf( __( 'There\'s already one called "%s". Pick another name, or change that one.', 'axiomsoftware-autopost-and-share-scheduler' ), $slug ) );
		}
		if ( 'group' === $type ) {
			$tags = self::clean_tags( isset( $in['tags'] ) ? $in['tags'] : '' );
			if ( ! $tags ) {
				return new WP_Error( 'apss', __( 'Add at least one hashtag.', 'axiomsoftware-autopost-and-share-scheduler' ) );
			}
			$item = array(
				'tags' => $tags,
				'pick' => max( 0, min( self::MAX_TAGS, (int) ( isset( $in['pick'] ) ? $in['pick'] : 0 ) ) ),
			);
		} else {
			$text = trim( sanitize_textarea_field( isset( $in['text'] ) ? $in['text'] : '' ) );
			if ( '' === $text ) {
				return new WP_Error( 'apss', __( 'Write the text it should be replaced with.', 'axiomsoftware-autopost-and-share-scheduler' ) );
			}
			$item = array( 'text' => $text );
		}
		if ( $old && $old !== $slug ) {
			unset( $d[ $list ][ $old ] );
		}
		$d[ $list ][ $slug ] = $item;
		self::store( $d );
		return $slug;
	}

	/* ---------------- What each placeholder becomes ---------------- */

	/** Built-in placeholders that work everywhere. [ '{x}' => description ] */
	public static function builtin() {
		return array(
			'{site}'  => __( 'Your site\'s name', 'axiomsoftware-autopost-and-share-scheduler' ),
			'{date}'  => __( 'Today\'s date (for auto-shared posts: the date the post was published)', 'axiomsoftware-autopost-and-share-scheduler' ),
			'{day}'   => __( 'The day of the week, like Monday', 'axiomsoftware-autopost-and-share-scheduler' ),
			'{month}' => __( 'The month, like November', 'axiomsoftware-autopost-and-share-scheduler' ),
			'{year}'  => __( 'The year', 'axiomsoftware-autopost-and-share-scheduler' ),
		);
	}

	/** Extra built-in placeholders for auto-shared WordPress posts. */
	public static function post_builtin() {
		$list = array(
			'{title}'    => __( 'The post\'s title', 'axiomsoftware-autopost-and-share-scheduler' ),
			'{excerpt}'  => __( 'A short summary (the excerpt, or the start of the post). Shortened automatically to fit.', 'axiomsoftware-autopost-and-share-scheduler' ),
			'{author}'   => __( 'The author\'s name', 'axiomsoftware-autopost-and-share-scheduler' ),
			'{category}' => __( 'The post\'s first category', 'axiomsoftware-autopost-and-share-scheduler' ),
			'{tags}'     => __( 'The post\'s WordPress tags as hashtags (up to 5)', 'axiomsoftware-autopost-and-share-scheduler' ),
			'{url}'      => __( 'The link to the post (it\'s added at the end anyway if you leave this out)', 'axiomsoftware-autopost-and-share-scheduler' ),
		);
		return apply_filters( 'apss_post_placeholders', $list );
	}

	/**
	 * Values for everything except the post placeholders.
	 * $worst = true gives the longest a random group could come out, for counting characters.
	 */
	public static function values( $worst = false, $time = null ) {
		$time = $time ? $time : time();
		$vars = array(
			'{site}'  => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
			'{date}'  => wp_date( get_option( 'date_format' ), $time ),
			'{day}'   => wp_date( 'l', $time ),
			'{month}' => wp_date( 'F', $time ),
			'{year}'  => wp_date( 'Y', $time ),
		);
		$d = self::data();
		foreach ( $d['snippets'] as $k => $s ) {
			$vars[ '{' . $k . '}' ] = $s['text'];
		}
		foreach ( $d['groups'] as $k => $g ) {
			$vars[ '{#' . $k . '}' ] = self::group_text( $g, $worst );
		}
		return apply_filters( 'apss_placeholder_values', $vars, $worst );
	}

	/** A group's hashtags: all of them, or a few picked at random. */
	public static function group_text( array $g, $worst = false ) {
		$tags = (array) $g['tags'];
		$pick = (int) $g['pick'];
		if ( $pick && $pick < count( $tags ) ) {
			if ( $worst ) {
				usort(
					$tags,
					function ( $a, $b ) {
						return mb_strlen( $b ) - mb_strlen( $a );
					}
				);
				$tags = array_slice( $tags, 0, $pick );
			} else {
				shuffle( $tags );
				$tags = array_slice( $tags, 0, $pick );
			}
		}
		return implode( ' ', $tags );
	}

	/** Fill in placeholders. Unknown ones are left as they are. */
	public static function render( $text, array $vars ) {
		$t = strtr( (string) $text, $vars );
		$t = preg_replace( "/[ \t]+\n/", "\n", $t );
		$t = preg_replace( "/\n{3,}/", "\n\n", $t ); // Tidy up gaps left by empty placeholders.
		$t = preg_replace( '/[ \t]{2,}/', ' ', $t );
		return trim( $t );
	}

	/** Placeholders in $text that don't exist (probably a typo). */
	public static function unknown( $text, $post = false ) {
		if ( ! preg_match_all( '/\{#?[a-z0-9_-]+\}/i', (string) $text, $m ) ) {
			return array();
		}
		$known = array_keys( self::values( true ) );
		if ( $post ) {
			$known = array_merge( $known, array_keys( self::post_builtin() ) );
		}
		return array_values( array_unique( array_diff( $m[0], $known ) ) );
	}

	/** At send time: fill in placeholders in Compose posts (auto-shares are already filled in). */
	public static function prepare( $job ) {
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$vars        = self::values(); // Once per post, so random hashtags match on every platform.
		$job['text'] = self::render( $job['text'], $vars );
		foreach ( (array) $job['texts'] as $k => $t ) {
			$job['texts'][ $k ] = self::render( $t, $vars );
		}
		return $job;
	}
}
