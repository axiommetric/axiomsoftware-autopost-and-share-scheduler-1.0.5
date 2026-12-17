<?php
/**
 * X (formerly Twitter), API v2 with your app's four keys (OAuth 1.0a).
 * X charges per post from credits you buy in the X developer console.
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_X {

	const API   = 'https://api.x.com';
	const LIMIT = 280;

	public static function configured() {
		foreach ( array( 'x_api_key', 'x_api_secret', 'x_access_token', 'x_access_secret' ) as $k ) {
			if ( ! APSS_Settings::has( $k ) ) {
				return false;
			}
		}
		return true;
	}

	private static function enc( $s ) {
		return str_replace( '%7E', '~', rawurlencode( (string) $s ) );
	}

	/** OAuth 1.0a header. $query = URL query parameters (JSON and multipart bodies aren't signed). */
	public static function auth_header( $method, $url, array $query = array() ) {
		$oauth  = array(
			'oauth_consumer_key'     => trim( (string) APSS_Settings::get( 'x_api_key' ) ),
			'oauth_nonce'            => bin2hex( random_bytes( 16 ) ),
			'oauth_signature_method' => 'HMAC-SHA1',
			'oauth_timestamp'        => (string) time(),
			'oauth_token'            => trim( (string) APSS_Settings::get( 'x_access_token' ) ),
			'oauth_version'          => '1.0',
		);
		$params = array_merge( $oauth, $query );
		ksort( $params );
		$pairs = array();
		foreach ( $params as $k => $v ) {
			$pairs[] = self::enc( $k ) . '=' . self::enc( $v );
		}
		$base                     = strtoupper( $method ) . '&' . self::enc( $url ) . '&' . self::enc( implode( '&', $pairs ) );
		$key                      = self::enc( trim( (string) APSS_Settings::get( 'x_api_secret' ) ) ) . '&' . self::enc( trim( (string) APSS_Settings::get( 'x_access_secret' ) ) );
		$oauth['oauth_signature'] = base64_encode( hash_hmac( 'sha1', $base, $key, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$parts                    = array();
		foreach ( $oauth as $k => $v ) {
			$parts[] = self::enc( $k ) . '="' . self::enc( $v ) . '"';
		}
		return 'OAuth ' . implode( ', ', $parts );
	}

	/** Turn X's errors into something a beginner can act on. */
	public static function explain( WP_Error $e ) {
		$m = $e->get_error_message();
		if ( false !== strpos( $m, '401' ) ) {
			return new WP_Error( 'apss_x', __( 'X didn\'t accept the keys. Check all four were copied completely (no spaces). If you changed the app to "Read and write" after making the Access Token, make a new Access Token and Secret (see the Setup tab).', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		if ( false !== strpos( $m, '402' ) || false !== stripos( $m, 'credit' ) || false !== stripos( $m, 'payment' ) ) {
			return new WP_Error( 'apss_x', __( 'X says your account has no API credits left. Add credits in the X developer console (console.x.com), then try again.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		if ( false !== strpos( $m, '403' ) ) {
			return new WP_Error( 'apss_x', __( 'X refused the post (403). Usually the app is still "Read only": set it to "Read and write", then make a new Access Token and Secret. X also refuses exact duplicate posts.', 'axiomsoftware-autopost-and-share-scheduler' ) . ' [' . $m . ']' );
		}
		if ( false !== strpos( $m, '429' ) ) {
			return new WP_Error( 'apss_x', __( 'X says too many requests right now. Wait 15 minutes and try again.', 'axiomsoftware-autopost-and-share-scheduler' ), array( 'retry' => true ) );
		}
		return $e;
	}

	public static function test() {
		$url = self::API . '/2/users/me';
		$res = APSS_Http::request( 'GET', $url, array( 'headers' => array( 'Authorization' => self::auth_header( 'GET', $url ) ) ), __( 'X sign-in', 'axiomsoftware-autopost-and-share-scheduler' ) );
		if ( is_wp_error( $res ) ) {
			return self::explain( $res );
		}
		/* translators: %s: account name, like a Bluesky handle or X username */
		return sprintf( __( 'Connected as @%s', 'axiomsoftware-autopost-and-share-scheduler' ), isset( $res[1]['data']['username'] ) ? $res[1]['data']['username'] : '?' );
	}

	const MAX_IMAGE = 5000000; // X: 5 MB per picture.

	/** Upload a picture; returns the media id or WP_Error. */
	private static function upload( $image ) {
		list( $bytes, $mime ) = APSS_Images::fit( $image['bytes'], $image['mime'], self::MAX_IMAGE, 4096 );
		$url                  = self::API . '/2/media/upload';
		list( $body, $ctype ) = APSS_Http::multipart(
			array( 'media_category' => 'tweet_image' ),
			array(
				'media' => array(
					'filename' => 'picture.' . APSS_Images::ext( $mime ),
					'type'     => $mime,
					'data'     => $bytes,
				),
			)
		);
		$up = APSS_Http::request(
			'POST',
			$url,
			array(
				'headers' => array(
					'Authorization' => self::auth_header( 'POST', $url ),
					'Content-Type'  => $ctype,
				),
				'body'    => $body,
				'timeout' => 90,
			),
			__( 'X picture upload', 'axiomsoftware-autopost-and-share-scheduler' )
		);
		if ( is_wp_error( $up ) ) {
			return self::explain( $up );
		}
		$id = isset( $up[1]['data']['id'] ) ? $up[1]['data']['id'] : ( isset( $up[1]['media_id_string'] ) ? $up[1]['media_id_string'] : '' );
		if ( '' === (string) $id ) {
			return new WP_Error( 'apss_x', __( 'X accepted the picture but didn\'t say where it went. Try again.', 'axiomsoftware-autopost-and-share-scheduler' ), array( 'retry' => true ) );
		}
		if ( '' !== trim( (string) $image['alt'] ) ) {
			// Alt text is a nice-to-have: the post still goes out if this fails.
			$murl = self::API . '/2/media/metadata';
			APSS_Http::request(
				'POST',
				$murl,
				array(
					'headers' => array(
						'Authorization' => self::auth_header( 'POST', $murl ),
						'Content-Type'  => 'application/json',
					),
					'body'    => wp_json_encode(
						array(
							'id'       => (string) $id,
							'metadata' => array( 'alt_text' => array( 'text' => mb_substr( (string) $image['alt'], 0, 1000 ) ) ),
						)
					),
				),
				__( 'X alt text', 'axiomsoftware-autopost-and-share-scheduler' )
			);
		}
		return (string) $id;
	}

	/** Returns array( id, url ) or WP_Error. $image = array( bytes, mime, alt ) or null. */
	public static function send( $text, $link = '', $image = null ) {
		$payload = array( 'text' => $text );
		if ( $image ) {
			$mid = self::upload( $image );
			if ( is_wp_error( $mid ) ) {
				return $mid;
			}
			$payload['media'] = array( 'media_ids' => array( $mid ) );
		}
		$url = self::API . '/2/tweets';
		$res = APSS_Http::request(
			'POST',
			$url,
			array(
				'headers' => array(
					'Authorization' => self::auth_header( 'POST', $url ),
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $payload ),
			),
			__( 'X post', 'axiomsoftware-autopost-and-share-scheduler' )
		);
		if ( is_wp_error( $res ) ) {
			return self::explain( $res );
		}
		$id = isset( $res[1]['data']['id'] ) ? $res[1]['data']['id'] : '';
		return array(
			'id'  => $id,
			'url' => $id ? 'https://x.com/i/web/status/' . $id : '',
		);
	}
}
