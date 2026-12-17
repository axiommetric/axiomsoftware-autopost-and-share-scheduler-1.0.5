<?php
/**
 * All settings live in one option, apss_settings. Passwords and keys
 * (SECRETS) are stored encrypted and never printed back into a form.
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Settings {

	const OPTION = 'apss_settings';

	const SECRETS = array(
		'bsky_app_password',
		'discord_webhook',
		'x_api_key',
		'x_api_secret',
		'x_access_token',
		'x_access_secret',
		'meta_app_secret',
		'meta_page_token',
	);

	public static function defaults() {
		return array(
			// Bluesky.
			'bsky_service'      => 'https://bsky.social',
			'bsky_handle'       => '',
			'bsky_app_password' => '',
			// Discord.
			'discord_webhook'   => '',
			'discord_username'  => '',
			// X.
			'x_api_key'         => '',
			'x_api_secret'      => '',
			'x_access_token'    => '',
			'x_access_secret'   => '',
			// Meta (Facebook + Instagram).
			'meta_app_id'       => '',
			'meta_app_secret'   => '',
			'meta_page_id'      => '',
			'meta_page_name'    => '',
			'meta_page_token'   => '',
			'meta_ig_id'        => '',
			'meta_ig_username'  => '',
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		$out   = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		foreach ( self::SECRETS as $k ) {
			$out[ $k ] = APSS_Crypt::decrypt( $out[ $k ] );
		}
		return $out;
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/** Save some values (secrets are encrypted here). */
	public static function update( array $values ) {
		$current = get_option( self::OPTION, array() );
		$current = is_array( $current ) ? $current : array();
		foreach ( $values as $k => $v ) {
			if ( ! array_key_exists( $k, self::defaults() ) ) {
				continue;
			}
			$current[ $k ] = in_array( $k, self::SECRETS, true ) ? APSS_Crypt::encrypt( $v ) : $v;
		}
		update_option( self::OPTION, $current, false );
	}

	public static function has( $key ) {
		return '' !== trim( (string) self::get( $key ) );
	}
}
