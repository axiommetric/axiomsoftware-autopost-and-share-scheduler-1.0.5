<?php
/**
 * Facebook Pages and Instagram (professional accounts linked to a Page),
 * through Meta's Graph API with the site owner's own Meta app.
 *
 * Connecting: the person pastes a temporary token from Meta's Graph API
 * Explorer. The plugin swaps it for a long-lived one, lists their Pages, and
 * saves the chosen Page's token (which doesn't expire) plus the Instagram
 * account linked to that Page. No IDs to look up by hand.
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Meta {

	const PICK = 'apss_meta_pick_'; // + user id: Pages found, waiting to be picked (15 minutes).

	public static function version() {
		return apply_filters( 'apss_meta_graph_version', 'v24.0' );
	}

	public static function base() {
		return 'https://graph.facebook.com/' . self::version();
	}

	public static function token() {
		return trim( (string) APSS_Settings::get( 'meta_page_token' ) );
	}

	public static function get( $path, array $query, $label ) {
		$res = APSS_Http::request( 'GET', self::base() . $path . '?' . http_build_query( $query ), array(), $label );
		return is_wp_error( $res ) ? self::explain( $res ) : $res;
	}

	public static function post_form( $path, array $fields, $label ) {
		$res = APSS_Http::request( 'POST', self::base() . $path, array( 'body' => $fields ), $label );
		return is_wp_error( $res ) ? self::explain( $res ) : $res;
	}

	/** Meta's errors, in plain words where we can. */
	private static function explain( WP_Error $e ) {
		$m = $e->get_error_message();
		if ( false !== stripos( $m, 'Session has expired' ) || false !== stripos( $m, 'Error validating access token' ) ) {
			return new WP_Error( 'apss_meta', __( 'That Meta token has expired. Tokens from Graph API Explorer only last about an hour — make a new one and paste it right away (see the Setup tab).', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		if ( false !== stripos( $m, 'Invalid OAuth access token' ) || false !== stripos( $m, 'Cannot parse access token' ) ) {
			return new WP_Error( 'apss_meta', __( 'Meta didn\'t recognize that token. Copy the whole "Access Token" from Graph API Explorer and paste it again.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		if ( false !== stripos( $m, 'Error validating application' ) || false !== stripos( $m, 'client secret' ) || false !== stripos( $m, 'Invalid Client ID' ) ) {
			return new WP_Error( 'apss_meta', __( 'Meta didn\'t accept the App ID or App Secret. Copy them again from your app\'s Settings → Basic page.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		if ( false !== stripos( $m, 'pages_manage_posts' ) || false !== stripos( $m, 'permission' ) ) {
			return new WP_Error( 'apss_meta', __( 'The token is missing a permission. In Graph API Explorer, add every permission listed in the Setup tab, generate a new token, and make sure you tick your Page when Facebook asks.', 'axiomsoftware-autopost-and-share-scheduler' ) . ' [' . $m . ']' );
		}
		return $e;
	}

	public static function app_ready() {
		return APSS_Settings::has( 'meta_app_id' ) && APSS_Settings::has( 'meta_app_secret' );
	}

	/**
	 * Step 1 of connecting: swap the Explorer token for a long-lived one and list Pages.
	 * Returns [ [ id, name, ig_id, ig_username ], ... ] or WP_Error.
	 */
	public static function find_pages( $short_token ) {
		if ( ! self::app_ready() ) {
			return new WP_Error( 'apss_meta', __( 'Save your App ID and App Secret first.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		$short_token = preg_replace( '/\s+/', '', (string) $short_token );
		if ( '' === $short_token ) {
			return new WP_Error( 'apss_meta', __( 'Paste the token from Graph API Explorer first.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		$ll = self::get(
			'/oauth/access_token',
			array(
				'grant_type'        => 'fb_exchange_token',
				'client_id'         => trim( (string) APSS_Settings::get( 'meta_app_id' ) ),
				'client_secret'     => trim( (string) APSS_Settings::get( 'meta_app_secret' ) ),
				'fb_exchange_token' => $short_token,
			),
			__( 'Meta token', 'axiomsoftware-autopost-and-share-scheduler' )
		);
		if ( is_wp_error( $ll ) ) {
			return $ll;
		}
		$pages = self::get(
			'/me/accounts',
			array(
				'fields'       => 'id,name,access_token,instagram_business_account{id,username}',
				'limit'        => 100,
				'access_token' => $ll[1]['access_token'],
			),
			__( 'Finding your Pages', 'axiomsoftware-autopost-and-share-scheduler' )
		);
		if ( is_wp_error( $pages ) ) {
			return $pages;
		}
		$list = isset( $pages[1]['data'] ) ? (array) $pages[1]['data'] : array();
		if ( ! $list ) {
			return new WP_Error( 'apss_meta', __( 'No Facebook Pages came back with that token. When Facebook asked which Pages to allow, your Page has to be ticked. Generate a new token, tick your Page, and paste it again.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		$keep = array();
		$out  = array();
		foreach ( $list as $p ) {
			$keep[ $p['id'] ] = array(
				'name'  => $p['name'],
				'token' => APSS_Crypt::encrypt( $p['access_token'] ),
				'ig'    => isset( $p['instagram_business_account']['id'] ) ? $p['instagram_business_account']['id'] : '',
				'igu'   => isset( $p['instagram_business_account']['username'] ) ? $p['instagram_business_account']['username'] : '',
			);
			$out[] = array( 'id' => $p['id'], 'name' => $p['name'], 'ig' => $keep[ $p['id'] ]['igu'] );
		}
		set_transient( self::PICK . get_current_user_id(), $keep, 15 * MINUTE_IN_SECONDS );
		return $out;
	}

	/** Step 2: save the chosen Page (and its Instagram account). */
	public static function choose_page( $page_id ) {
		$keep = get_transient( self::PICK . get_current_user_id() );
		if ( ! is_array( $keep ) || ! isset( $keep[ $page_id ] ) ) {
			return new WP_Error( 'apss_meta', __( 'That list has expired. Paste the token again to find your Pages.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		$p = $keep[ $page_id ];
		APSS_Settings::update(
			array(
				'meta_page_id'     => (string) $page_id,
				'meta_page_name'   => $p['name'],
				'meta_page_token'  => APSS_Crypt::decrypt( $p['token'] ),
				'meta_ig_id'       => $p['ig'],
				'meta_ig_username' => $p['igu'],
			)
		);
		delete_transient( self::PICK . get_current_user_id() );
		/* translators: %s: Page name */
		$msg = sprintf( __( 'Facebook Page "%s" connected.', 'axiomsoftware-autopost-and-share-scheduler' ), $p['name'] );
		$msg .= ' ' . ( $p['igu']
			/* translators: %s: Instagram username */
			? sprintf( __( 'Instagram @%s connected too.', 'axiomsoftware-autopost-and-share-scheduler' ), $p['igu'] )
			: __( 'No Instagram account is linked to this Page yet (see the Instagram page on the Setup tab).', 'axiomsoftware-autopost-and-share-scheduler' ) );
		return $msg;
	}

	public static function disconnect() {
		APSS_Settings::update(
			array(
				'meta_page_id'     => '',
				'meta_page_name'   => '',
				'meta_page_token'  => '',
				'meta_ig_id'       => '',
				'meta_ig_username' => '',
			)
		);
	}

	/** "Never expires" / "Expires Mar 3, 2027" / error, for the Connections card. */
	public static function token_note() {
		if ( '' === self::token() || ! self::app_ready() ) {
			return '';
		}
		$d = self::get(
			'/debug_token',
			array(
				'input_token'  => self::token(),
				'access_token' => trim( (string) APSS_Settings::get( 'meta_app_id' ) ) . '|' . trim( (string) APSS_Settings::get( 'meta_app_secret' ) ),
			),
			__( 'Token check', 'axiomsoftware-autopost-and-share-scheduler' )
		);
		if ( is_wp_error( $d ) || ! isset( $d[1]['data'] ) ) {
			return '';
		}
		if ( empty( $d[1]['data']['is_valid'] ) ) {
			return __( 'The saved Page token no longer works — connect again.', 'axiomsoftware-autopost-and-share-scheduler' );
		}
		$exp = isset( $d[1]['data']['expires_at'] ) ? (int) $d[1]['data']['expires_at'] : 0;
		/* translators: %s: date */
		return $exp ? sprintf( __( 'Token expires %s.', 'axiomsoftware-autopost-and-share-scheduler' ), wp_date( 'M j, Y', $exp ) ) : __( 'Token never expires.', 'axiomsoftware-autopost-and-share-scheduler' );
	}
}

class APSS_Facebook {

	const LIMIT = 5000;

	public static function configured() {
		return APSS_Settings::has( 'meta_page_id' ) && APSS_Settings::has( 'meta_page_token' );
	}

	public static function test() {
		$res = APSS_Meta::get( '/' . rawurlencode( (string) APSS_Settings::get( 'meta_page_id' ) ), array( 'fields' => 'name', 'access_token' => APSS_Meta::token() ), __( 'Facebook', 'axiomsoftware-autopost-and-share-scheduler' ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		/* translators: %s: Page name */
		$msg  = sprintf( __( 'Connected to the Page "%s".', 'axiomsoftware-autopost-and-share-scheduler' ), isset( $res[1]['name'] ) ? $res[1]['name'] : '' );
		$note = APSS_Meta::token_note();
		return trim( $msg . ' ' . $note );
	}

	/**
	 * A post on the Page. With a picture it's a photo post (link in the text);
	 * without one, Facebook shows the link's preview card.
	 */
	public static function send( $text, $link = '', $image = null ) {
		$page = rawurlencode( (string) APSS_Settings::get( 'meta_page_id' ) );
		if ( $image ) {
			list( $bytes, $mime ) = APSS_Images::fit( $image['bytes'], $image['mime'], 10000000, 4096 );
			$message              = ( '' !== $link && false === strpos( $text, $link ) ) ? trim( $text . "\n\n" . $link ) : $text;
			list( $body, $ctype ) = APSS_Http::multipart(
				array(
					'caption'      => $message,
					'published'    => 'true',
					'access_token' => APSS_Meta::token(),
				),
				array(
					'source' => array(
						'filename' => 'picture.' . APSS_Images::ext( $mime ),
						'type'     => $mime,
						'data'     => $bytes,
					),
				)
			);
			$res = APSS_Http::request(
				'POST',
				APSS_Meta::base() . '/' . $page . '/photos',
				array(
					'headers' => array( 'Content-Type' => $ctype ),
					'body'    => $body,
					'timeout' => 90,
				),
				__( 'Facebook photo post', 'axiomsoftware-autopost-and-share-scheduler' )
			);
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$id = isset( $res[1]['post_id'] ) ? $res[1]['post_id'] : ( isset( $res[1]['id'] ) ? $res[1]['id'] : '' );
		} else {
			$fields = array(
				'message'      => $text,
				'access_token' => APSS_Meta::token(),
			);
			if ( '' !== $link ) {
				$fields['link'] = $link;
			}
			$res = APSS_Meta::post_form( '/' . $page . '/feed', $fields, __( 'Facebook post', 'axiomsoftware-autopost-and-share-scheduler' ) );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$id = isset( $res[1]['id'] ) ? $res[1]['id'] : '';
		}
		return array(
			'id'  => $id,
			'url' => $id ? 'https://www.facebook.com/' . $id : '',
		);
	}
}

class APSS_Instagram {

	const LIMIT = 2200;

	public static function configured() {
		return APSS_Settings::has( 'meta_ig_id' ) && APSS_Settings::has( 'meta_page_token' );
	}

	public static function test() {
		$res = APSS_Meta::get( '/' . rawurlencode( (string) APSS_Settings::get( 'meta_ig_id' ) ), array( 'fields' => 'username', 'access_token' => APSS_Meta::token() ), __( 'Instagram', 'axiomsoftware-autopost-and-share-scheduler' ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		/* translators: %s: account name, like a Bluesky handle or X username */
		return sprintf( __( 'Connected as @%s', 'axiomsoftware-autopost-and-share-scheduler' ), isset( $res[1]['username'] ) ? $res[1]['username'] : '' );
	}

	/**
	 * Instagram posts must have a picture. $image = array( bytes, alt ) or null
	 * (null: a simple picture with the site's name is made, for test posts).
	 */
	public static function send( $text, $link = '', $image = null ) {
		if ( ! $image ) {
			$image = array(
				'bytes' => APSS_Images::test_card(),
				'alt'   => get_bloginfo( 'name' ),
			);
		}
		if ( '' === (string) $image['bytes'] ) {
			return new WP_Error( 'apss_ig', __( 'Instagram posts need a picture, and none could be made (the PHP image tools are missing — see the Status tab).', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		// Instagram downloads the picture from a public address, so it's written
		// to a temporary file and deleted again as soon as Instagram is done.
		$tmp = APSS_Temp::write( APSS_Images::for_instagram( $image['bytes'] ), 'jpg' );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		$ig = rawurlencode( (string) APSS_Settings::get( 'meta_ig_id' ) );
		try {
			$c = APSS_Meta::post_form(
				'/' . $ig . '/media',
				array(
					'image_url'    => $tmp['url'],
					'caption'      => $text,
					'alt_text'     => mb_substr( (string) $image['alt'], 0, 1000 ),
					'access_token' => APSS_Meta::token(),
				),
				__( 'Instagram upload', 'axiomsoftware-autopost-and-share-scheduler' )
			);
			if ( is_wp_error( $c ) ) {
				if ( false !== stripos( $c->get_error_message(), 'image_url' ) || false !== stripos( $c->get_error_message(), 'media' ) ) {
					return new WP_Error( 'apss_ig', __( 'Instagram couldn\'t download the picture from your site. Your site has to be reachable from the internet (not a local or password-protected test site).', 'axiomsoftware-autopost-and-share-scheduler' ) . ' [' . $c->get_error_message() . ']' );
				}
				return $c;
			}
			$creation = $c[1]['id'];
			$ready    = false;
			for ( $i = 0; $i < 15; $i++ ) {
				$st = APSS_Meta::get( '/' . rawurlencode( $creation ), array( 'fields' => 'status_code', 'access_token' => APSS_Meta::token() ), __( 'Instagram status', 'axiomsoftware-autopost-and-share-scheduler' ) );
				if ( ! is_wp_error( $st ) && isset( $st[1]['status_code'] ) ) {
					if ( 'FINISHED' === $st[1]['status_code'] ) {
						$ready = true;
						break;
					}
					if ( in_array( $st[1]['status_code'], array( 'ERROR', 'EXPIRED' ), true ) ) {
						return new WP_Error( 'apss_ig', __( 'Instagram couldn\'t process the picture.', 'axiomsoftware-autopost-and-share-scheduler' ) );
					}
				}
				sleep( 2 );
			}
			if ( ! $ready ) {
				return new WP_Error( 'apss_ig', __( 'Instagram took too long to process the picture. Try again in a few minutes.', 'axiomsoftware-autopost-and-share-scheduler' ), array( 'retry' => true ) );
			}
			$pub = APSS_Meta::post_form( '/' . $ig . '/media_publish', array( 'creation_id' => $creation, 'access_token' => APSS_Meta::token() ), __( 'Instagram publish', 'axiomsoftware-autopost-and-share-scheduler' ) );
			if ( is_wp_error( $pub ) ) {
				return $pub;
			}
			$mid  = $pub[1]['id'];
			$link = APSS_Meta::get( '/' . rawurlencode( $mid ), array( 'fields' => 'permalink', 'access_token' => APSS_Meta::token() ), __( 'Instagram link', 'axiomsoftware-autopost-and-share-scheduler' ) );
			return array(
				'id'  => $mid,
				'url' => ( ! is_wp_error( $link ) && isset( $link[1]['permalink'] ) ) ? $link[1]['permalink'] : '',
			);
		} finally {
			APSS_Temp::delete( $tmp['path'] );
		}
	}
}
