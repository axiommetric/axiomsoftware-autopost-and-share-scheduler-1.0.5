<?php
/**
 * Bluesky, signed in with an app password (not the account password).
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Bluesky {

	const LIMIT = 300; // Bluesky allows 300 characters per post.

	/** The account's server (add-ons use these too). */
	public static function service() {
		$s = untrailingslashit( trim( (string) APSS_Settings::get( 'bsky_service' ) ) );
		return '' === $s ? 'https://bsky.social' : $s;
	}

	public static function configured() {
		return APSS_Settings::has( 'bsky_handle' ) && APSS_Settings::has( 'bsky_app_password' );
	}

	/** "@name.bsky.social" or "name" → "name.bsky.social". */
	public static function clean_handle( $h ) {
		$h = strtolower( trim( ltrim( trim( (string) $h ), '@' ) ) );
		if ( '' !== $h && false === strpos( $h, '.' ) && false === strpos( $h, '@' ) ) {
			$h .= '.bsky.social';
		}
		return $h;
	}

	public static function session() {
		$res = APSS_Http::request(
			'POST',
			self::service() . '/xrpc/com.atproto.server.createSession',
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'identifier' => self::clean_handle( APSS_Settings::get( 'bsky_handle' ) ),
						'password'   => trim( (string) APSS_Settings::get( 'bsky_app_password' ) ),
					)
				),
			),
			__( 'Bluesky sign-in', 'axiomsoftware-autopost-and-share-scheduler' )
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'apss_bsky', self::explain( $res->get_error_message() ) );
		}
		return $res[1];
	}

	/** Turn Bluesky's error into something a beginner can act on. */
	public static function explain( $msg ) {
		if ( false !== stripos( $msg, 'Invalid identifier or password' ) || false !== stripos( $msg, 'AuthenticationRequired' ) ) {
			return __( 'Bluesky didn\'t accept the handle or app password. Check the handle (like yourname.bsky.social) and create a new app password if needed (see the Setup tab).', 'axiomsoftware-autopost-and-share-scheduler' );
		}
		if ( false !== stripos( $msg, 'RateLimit' ) || false !== stripos( $msg, '429' ) ) {
			return __( 'Bluesky says too many sign-ins in a short time. Wait a few minutes and try again.', 'axiomsoftware-autopost-and-share-scheduler' );
		}
		return $msg;
	}

	public static function test() {
		$s = self::session();
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		/* translators: %s: account name, like a Bluesky handle or X username */
		return sprintf( __( 'Connected as @%s', 'axiomsoftware-autopost-and-share-scheduler' ), $s['handle'] );
	}

	const MAX_IMAGE = 950000; // Bluesky's limit is about 1 MB per picture.

	private static function upload( $s, $bytes, $mime ) {
		$res = APSS_Http::request(
			'POST',
			self::service() . '/xrpc/com.atproto.repo.uploadBlob',
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $s['accessJwt'],
					'Content-Type'  => $mime,
				),
				'body'    => $bytes,
			),
			__( 'Bluesky picture upload', 'axiomsoftware-autopost-and-share-scheduler' )
		);
		return is_wp_error( $res ) ? $res : $res[1]['blob'];
	}

	/**
	 * Fetch a public web page or picture for a link preview. Only http(s) addresses on the
	 * public internet are allowed: wp_http_validate_url() and wp_safe_remote_get() refuse
	 * local and private-network addresses (so a page can't point us at the server itself),
	 * and every redirect is checked the same way. Big answers are cut off at $max bytes.
	 */
	private static function safe_get( $url, $max ) {
		$url = esc_url_raw( trim( (string) $url ), array( 'http', 'https' ) );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return new WP_Error( 'apss_url', __( 'That address can\'t be used for a link preview.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		return wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 10,
				'redirection'         => 3,
				'limit_response_size' => (int) $max,
				'user-agent'          => 'Mozilla/5.0 (compatible; AxiomSoftware; +' . home_url() . ')',
			)
		);
	}

	/** Turn a picture address from a page ("/img/a.jpg" or "//cdn/a.jpg") into a full https address. */
	private static function absolute_url( $src, $page ) {
		$src = trim( (string) $src );
		if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $src ) && ! preg_match( '#^https?://#i', $src ) ) {
			return ''; // data:, javascript:, ftp: and the like are never fetched.
		}
		if ( 0 === strpos( $src, '//' ) ) {
			$src = 'https:' . $src;
		} elseif ( '' !== $src && ! preg_match( '#^https?://#i', $src ) ) {
			$p = wp_parse_url( $page );
			if ( empty( $p['scheme'] ) || empty( $p['host'] ) ) {
				return '';
			}
			$base = $p['scheme'] . '://' . $p['host'] . ( isset( $p['port'] ) ? ':' . (int) $p['port'] : '' );
			$src  = '/' === $src[0] ? $base . $src : $base . '/' . ltrim( $src, './' );
		}
		return preg_match( '#^https?://#i', $src ) ? $src : '';
	}

	/**
	 * Bluesky doesn't make link previews by itself, so read the page's title,
	 * description and picture (its "Open Graph" tags) and build the card.
	 */
	private static function link_card( $s, $link ) {
		$card = array(
			'uri'         => $link,
			'title'       => '',
			'description' => '',
		);
		$res  = self::safe_get( $link, 300000 );
		$html = ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) ? substr( (string) wp_remote_retrieve_body( $res ), 0, 300000 ) : '';
		$meta = function ( $names ) use ( $html ) {
			foreach ( (array) $names as $n ) {
				if ( preg_match( '#<meta[^>]+(?:property|name)=["\']' . preg_quote( $n, '#' ) . '["\'][^>]*content=["\']([^"\']*)#i', $html, $m ) || preg_match( '#<meta[^>]+content=["\']([^"\']*)["\'][^>]*(?:property|name)=["\']' . preg_quote( $n, '#' ) . '["\']#i', $html, $m ) ) {
					return html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
				}
			}
			return '';
		};
		$card['title'] = $meta( array( 'og:title', 'twitter:title' ) );
		if ( '' === $card['title'] && preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $m ) ) {
			$card['title'] = trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) );
		}
		$card['title']       = mb_substr( '' !== $card['title'] ? $card['title'] : $link, 0, 300 );
		$card['description'] = mb_substr( $meta( array( 'og:description', 'twitter:description', 'description' ) ), 0, 1000 );
		$img                 = $meta( array( 'og:image', 'twitter:image' ) );
		$img                 = $img ? self::absolute_url( $img, $link ) : '';
		if ( $img ) {
			$ir = self::safe_get( $img, 5 * MB_IN_BYTES );
			if ( ! is_wp_error( $ir ) && 200 === (int) wp_remote_retrieve_response_code( $ir ) ) {
				$bytes = wp_remote_retrieve_body( $ir );
				$info  = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( $info ) {
					list( $b, $mime ) = APSS_Images::fit( $bytes, $info['mime'], self::MAX_IMAGE, 1200 );
					$blob             = self::upload( $s, $b, $mime );
					if ( ! is_wp_error( $blob ) ) {
						$card['thumb'] = $blob;
					}
				}
			}
		}
		return $card;
	}

	/**
	 * Post text, with a picture ( array( bytes, mime, alt ) ) or a link card.
	 * Links and #hashtags in the text are made clickable.
	 * Returns array( id, url ) or WP_Error.
	 */
	public static function send( $text, $link = '', $image = null ) {
		$s = self::session();
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		$record = array(
			'$type'     => 'app.bsky.feed.post',
			'text'      => $text,
			'createdAt' => gmdate( 'Y-m-d\TH:i:s.000\Z' ),
			'langs'     => array( substr( get_locale(), 0, 2 ) ),
		);
		$facets = self::facets( $text, $link );
		if ( $facets ) {
			$record['facets'] = $facets;
		}
		if ( $image ) {
			list( $bytes, $mime, $w, $h ) = APSS_Images::fit( $image['bytes'], $image['mime'], self::MAX_IMAGE, 2000 );
			$blob                         = self::upload( $s, $bytes, $mime );
			if ( is_wp_error( $blob ) ) {
				return $blob;
			}
			$pic = array(
				'alt'   => (string) $image['alt'],
				'image' => $blob,
			);
			if ( $w && $h ) {
				$pic['aspectRatio'] = array( 'width' => (int) $w, 'height' => (int) $h );
			}
			$record['embed'] = array(
				'$type'  => 'app.bsky.embed.images',
				'images' => array( $pic ),
			);
		} elseif ( '' !== $link ) {
			$record['embed'] = array(
				'$type'    => 'app.bsky.embed.external',
				'external' => self::link_card( $s, $link ),
			);
		}
		$res = APSS_Http::request(
			'POST',
			self::service() . '/xrpc/com.atproto.repo.createRecord',
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $s['accessJwt'],
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'repo'       => $s['did'],
						'collection' => 'app.bsky.feed.post',
						'record'     => $record,
					)
				),
			),
			__( 'Bluesky post', 'axiomsoftware-autopost-and-share-scheduler' )
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$uri  = isset( $res[1]['uri'] ) ? $res[1]['uri'] : '';
		$rkey = substr( $uri, strrpos( $uri, '/' ) + 1 );
		return array(
			'id'  => $uri,
			'url' => 'https://bsky.app/profile/' . $s['handle'] . '/post/' . $rkey,
		);
	}

	/** Clickable links and hashtags. Bluesky counts positions in UTF-8 bytes. */
	public static function facets( $text, $link ) {
		$facets = array();
		$links  = array();
		if ( preg_match_all( '#https?://[^\s]+#u', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m[0] as $match ) {
				$links[ $match[1] ] = rtrim( $match[0], '.,;:!?)' );
			}
		}
		if ( '' !== $link && false !== ( $pos = strrpos( $text, $link ) ) ) {
			$links[ $pos ] = $link;
		}
		foreach ( $links as $pos => $url ) {
			$facets[] = array(
				'index'    => array( 'byteStart' => $pos, 'byteEnd' => $pos + strlen( $url ) ),
				'features' => array( array( '$type' => 'app.bsky.richtext.facet#link', 'uri' => $url ) ),
			);
		}
		if ( preg_match_all( '/(?<=^|\s)#([\p{L}\p{N}_]+)/u', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m[0] as $i => $match ) {
				$facets[] = array(
					'index'    => array( 'byteStart' => $match[1], 'byteEnd' => $match[1] + strlen( $match[0] ) ),
					'features' => array( array( '$type' => 'app.bsky.richtext.facet#tag', 'tag' => $m[1][ $i ][0] ) ),
				);
			}
		}
		return $facets;
	}
}
