<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small HTTP helpers shared by the platform connections.
 *
 * @package AxiomSoftware_Autopost
 */
class APSS_Http {

	/**
	 * Build a multipart/form-data body.
	 * $fields: name => string value.
	 * $files:  name => array( 'filename' => ..., 'type' => ..., 'data' => bytes ).
	 * Returns array( body, content_type ).
	 */
	public static function multipart( array $fields, array $files = array() ) {
		$boundary = '----apss' . bin2hex( random_bytes( 12 ) );
		$eol      = "\r\n";
		$body     = '';
		foreach ( $fields as $name => $value ) {
			$body .= '--' . $boundary . $eol;
			$body .= 'Content-Disposition: form-data; name="' . $name . '"' . $eol . $eol;
			$body .= $value . $eol;
		}
		foreach ( $files as $name => $f ) {
			$body .= '--' . $boundary . $eol;
			$body .= 'Content-Disposition: form-data; name="' . $name . '"; filename="' . $f['filename'] . '"' . $eol;
			$body .= 'Content-Type: ' . $f['type'] . $eol . $eol;
			$body .= $f['data'] . $eol;
		}
		$body .= '--' . $boundary . '--' . $eol;
		return array( $body, 'multipart/form-data; boundary=' . $boundary );
	}

	/**
	 * Run wp_remote_request and decode JSON.
	 * Returns array( code, data ) or WP_Error with a readable message.
	 */
	public static function request( $method, $url, array $args, $label ) {
		$args['method']  = $method;
		$args['timeout'] = isset( $args['timeout'] ) ? $args['timeout'] : 45;
		$res             = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			// Couldn't connect at all: worth trying again later.
			return new WP_Error( 'apss_http', $label . ': ' . $res->get_error_message(), array( 'status' => 0, 'retry' => true ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$raw  = wp_remote_retrieve_body( $res );
		$data = json_decode( $raw, true );
		if ( $code < 200 || $code >= 300 ) {
			// Busy / rate-limited / server trouble: try again later. Anything else won't fix itself.
			return new WP_Error( 'apss_http', $label . ' (HTTP ' . $code . '): ' . self::error_text( $data, $raw ), array( 'status' => $code, 'retry' => 429 === $code || $code >= 500 ) );
		}
		return array( $code, is_array( $data ) ? $data : array() );
	}

	/** Should this error be tried again later? */
	public static function retryable( $err ) {
		if ( ! is_wp_error( $err ) ) {
			return false;
		}
		$d = $err->get_error_data();
		if ( is_array( $d ) && isset( $d['retry'] ) ) {
			return (bool) $d['retry'];
		}
		return (bool) preg_match( '/cURL error|timed out|HTTP 5\d\d|HTTP 429|too long to process|too many|try again in/i', $err->get_error_message() );
	}

	public static function error_text( $data, $raw ) {
		if ( is_array( $data ) ) {
			if ( isset( $data['error']['message'] ) ) {
				return $data['error']['message'];             // Meta.
			}
			if ( isset( $data['message'] ) && is_string( $data['message'] ) ) {
				return $data['message'] . ( isset( $data['error'] ) && is_string( $data['error'] ) ? ' [' . $data['error'] . ']' : '' ); // Bluesky / Discord.
			}
			if ( isset( $data['detail'] ) ) {
				return $data['detail'];                       // X.
			}
			if ( isset( $data['errors'][0]['message'] ) ) {
				return $data['errors'][0]['message'];         // X.
			}
			if ( isset( $data['title'] ) ) {
				return $data['title'];
			}
		}
		return mb_substr( wp_strip_all_tags( (string) $raw ), 0, 300 );
	}
}
