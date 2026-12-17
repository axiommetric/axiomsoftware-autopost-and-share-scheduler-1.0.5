<?php
/**
 * Discord, through a channel webhook (no bot or app needed).
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Discord {

	const LIMIT = 2000;

	public static function configured() {
		return APSS_Settings::has( 'discord_webhook' );
	}

	/** Is this a Discord webhook address? */
	public static function valid_url( $url ) {
		return (bool) preg_match( '#^https://(?:(?:ptb|canary)\.)?discord(?:app)?\.com/api/webhooks/\d+/[\w-]+/?$#', trim( (string) $url ) );
	}

	public static function url() {
		return add_query_arg( 'wait', 'true', trim( (string) APSS_Settings::get( 'discord_webhook' ) ) );
	}

	public static function test() {
		$res = APSS_Http::request( 'GET', trim( (string) APSS_Settings::get( 'discord_webhook' ) ), array(), __( 'Discord', 'axiomsoftware-autopost-and-share-scheduler' ) );
		if ( is_wp_error( $res ) ) {
			if ( false !== strpos( $res->get_error_message(), '404' ) || false !== stripos( $res->get_error_message(), 'Unknown Webhook' ) ) {
				return new WP_Error( 'apss_discord', __( 'Discord says this webhook doesn\'t exist (it may have been deleted). Copy the webhook URL again from Discord (see the Setup tab).', 'axiomsoftware-autopost-and-share-scheduler' ) );
			}
			return $res;
		}
		/* translators: %s: webhook name */
		return sprintf( __( 'Connected to webhook "%s"', 'axiomsoftware-autopost-and-share-scheduler' ), isset( $res[1]['name'] ) ? $res[1]['name'] : 'webhook' );
	}

	const MAX_IMAGE = 8000000; // Discord: safe size for every server.

	/** Returns array( id, url ) or WP_Error. $image = array( bytes, mime, alt ) or null. */
	public static function send( $text, $link = '', $image = null ) {
		$payload = array(
			'content'          => $text,
			'allowed_mentions' => array( 'parse' => array() ), // Never ping @everyone by accident.
		);
		$name = trim( (string) APSS_Settings::get( 'discord_username' ) );
		if ( '' !== $name ) {
			$payload['username'] = mb_substr( $name, 0, 80 );
		}
		if ( $image ) {
			list( $bytes, $mime ) = APSS_Images::fit( $image['bytes'], $image['mime'], self::MAX_IMAGE, 4096 );
			$fname                = 'picture.' . APSS_Images::ext( $mime );
			$payload['attachments'] = array(
				array(
					'id'          => 0,
					'filename'    => $fname,
					'description' => mb_substr( (string) $image['alt'], 0, 1000 ),
				),
			);
			list( $body, $ctype ) = APSS_Http::multipart(
				array( 'payload_json' => wp_json_encode( $payload ) ),
				array(
					'files[0]' => array(
						'filename' => $fname,
						'type'     => $mime,
						'data'     => $bytes,
					),
				)
			);
		} else {
			$body  = wp_json_encode( $payload );
			$ctype = 'application/json';
		}
		$res = APSS_Http::request(
			'POST',
			self::url(),
			array(
				'headers' => array( 'Content-Type' => $ctype ),
				'body'    => $body,
				'timeout' => 60,
			),
			__( 'Discord post', 'axiomsoftware-autopost-and-share-scheduler' )
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$d = $res[1];
		return array(
			'id'  => isset( $d['id'] ) ? $d['id'] : '',
			'url' => isset( $d['guild_id'], $d['channel_id'], $d['id'] ) ? 'https://discord.com/channels/' . $d['guild_id'] . '/' . $d['channel_id'] . '/' . $d['id'] : '',
		);
	}
}
