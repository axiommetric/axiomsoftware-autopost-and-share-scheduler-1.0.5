<?php
/**
 * The list of platforms. Everything else (Connections page, sending) goes
 * through this list, so an add-on can add a platform with the
 * 'apss_platforms' filter.
 *
 * Each platform: label, class (with configured(), test(), send( $text, $link )),
 * limit (characters), guide (Setup tab key), card (Connections box it lives
 * in — Facebook and Instagram share one), cost (a note shown before posting
 * for platforms that charge).
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Platforms {

	public static function all() {
		$list = array(
			'bluesky'   => array(
				'label' => 'Bluesky',
				'class' => 'APSS_Bluesky',
				'limit' => APSS_Bluesky::LIMIT,
				'guide' => 'bluesky',
				'card'  => 'bluesky',
			),
			'x'         => array(
				'label' => 'X',
				'class' => 'APSS_X',
				'limit' => APSS_X::LIMIT,
				'guide' => 'x',
				'card'  => 'x',
				'cost'  => __( 'X charges for every post from your API credits.', 'axiomsoftware-autopost-and-share-scheduler' ),
			),
			'facebook'  => array(
				'label' => 'Facebook',
				'class' => 'APSS_Facebook',
				'limit' => APSS_Facebook::LIMIT,
				'guide' => 'facebook',
				'card'  => 'meta',
			),
			'instagram' => array(
				'label' => 'Instagram',
				'class' => 'APSS_Instagram',
				'limit' => APSS_Instagram::LIMIT,
				'guide' => 'instagram',
				'card'  => 'meta',
			),
			'discord'   => array(
				'label' => 'Discord',
				'class' => 'APSS_Discord',
				'limit' => APSS_Discord::LIMIT,
				'guide' => 'discord',
				'card'  => 'discord',
			),
		);
		return apply_filters( 'apss_platforms', $list );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function configured( $key ) {
		$p = self::get( $key );
		return $p && class_exists( $p['class'] ) && call_user_func( array( $p['class'], 'configured' ) );
	}

	public static function test( $key ) {
		$p = self::get( $key );
		if ( ! $p ) {
			return new WP_Error( 'apss', __( 'Unknown platform.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		if ( ! self::configured( $key ) ) {
			/* translators: %s: platform name */
			return new WP_Error( 'apss', sprintf( __( '%s isn\'t set up yet. Fill in its details and save first.', 'axiomsoftware-autopost-and-share-scheduler' ), $p['label'] ) );
		}
		return call_user_func( array( $p['class'], 'test' ) );
	}

	/**
	 * How long a post is on a platform. X counts every link as 23 characters,
	 * whatever its real length; the others count every character.
	 */
	public static function length( $key, $text ) {
		if ( 'x' === $key ) {
			$text = preg_replace( '#https?://\S+#u', str_repeat( 'x', 23 ), $text );
		}
		return function_exists( 'grapheme_strlen' ) ? (int) grapheme_strlen( $text ) : mb_strlen( $text, 'UTF-8' );
	}

	/** $image = array( bytes, mime, alt ) or null. Returns array( id, url ) or WP_Error. */
	public static function send( $key, $text, $link = '', $image = null ) {
		$p = self::get( $key );
		if ( ! $p || ! self::configured( $key ) ) {
			return new WP_Error( 'apss', __( 'This platform isn\'t connected.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		$len = self::length( $key, $text );
		if ( $len > $p['limit'] ) {
			/* translators: 1: platform, 2: characters, 3: limit */
			return new WP_Error( 'apss', sprintf( __( 'Too long for %1$s: %2$d characters (the limit is %3$d).', 'axiomsoftware-autopost-and-share-scheduler' ), $p['label'], $len, $p['limit'] ) );
		}
		try {
			return call_user_func( array( $p['class'], 'send' ), $text, $link, $image );
		} catch ( Throwable $e ) {
			return new WP_Error( 'apss', $e->getMessage() );
		}
	}
}
