<?php
/**
 * Image helpers (PHP GD): fit images to each platform's rules, and a simple
 * test picture for Instagram test posts.
 *
 * Font: Inter (SIL Open Font License, assets/fonts/OFL-LICENSE.txt).
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Images {

	public static function available() {
		return function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagettftext' );
	}

	/**
	 * A Media Library picture, ready to post: array( bytes, mime, alt ) or WP_Error.
	 * Big pictures are shrunk to 2048 px on the long side so every platform takes them.
	 */
	public static function from_attachment( $id, $alt = '' ) {
		$id   = (int) $id;
		$file = $id ? get_attached_file( $id ) : '';
		$raw  = ( $file && is_readable( $file ) ) ? file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( '' === $raw && $id ) {
			$url = wp_get_attachment_url( $id );
			$res = $url ? wp_safe_remote_get( $url, array( 'timeout' => 20, 'limit_response_size' => 20 * MB_IN_BYTES ) ) : null;
			$raw = ( $res && ! is_wp_error( $res ) ) ? wp_remote_retrieve_body( $res ) : '';
		}
		if ( '' === $raw ) {
			return new WP_Error( 'apss_img', __( 'The picture couldn\'t be found in the Media Library (was it deleted?).', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		$mime = (string) get_post_mime_type( $id );
		if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), true ) ) {
			return new WP_Error( 'apss_img', __( 'Only JPG, PNG, GIF and WebP pictures can be posted.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		if ( '' === trim( (string) $alt ) ) {
			$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		}
		$out = self::fit( $raw, $mime, 0, 2048 );
		return array(
			'bytes' => $out[0],
			'mime'  => $out[1],
			'alt'   => trim( (string) $alt ),
		);
	}

	/**
	 * Make a picture fit: at most $max_side pixels on the long side and (if
	 * $max_bytes) at most that many bytes. Returns array( bytes, mime, w, h ).
	 * Pictures that already fit are left exactly as they are.
	 */
	public static function fit( $bytes, $mime, $max_bytes = 0, $max_side = 2048 ) {
		$info = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$w    = $info ? (int) $info[0] : 0;
		$h    = $info ? (int) $info[1] : 0;
		$fits = $w && max( $w, $h ) <= $max_side && ( ! $max_bytes || strlen( $bytes ) <= $max_bytes ) && 'image/webp' !== $mime;
		if ( $fits || ! self::available() ) {
			return array( $bytes, $mime, $w, $h );
		}
		$src = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $src ) {
			return array( $bytes, $mime, $w, $h );
		}
		$w = imagesx( $src );
		$h = imagesy( $src );
		$k = min( 1, $max_side / max( $w, $h ) );
		for ( $try = 0; $try < 6; $try++ ) {
			$nw  = max( 1, (int) round( $w * $k ) );
			$nh  = max( 1, (int) round( $h * $k ) );
			$dst = imagecreatetruecolor( $nw, $nh );
			imagefill( $dst, 0, 0, imagecolorallocate( $dst, 255, 255, 255 ) ); // Transparent areas become white in a JPEG.
			imagecopyresampled( $dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h );
			ob_start();
			imagejpeg( $dst, null, $try < 3 ? 88 - $try * 8 : 70 );
			$out = ob_get_clean();
			imagedestroy( $dst );
			if ( ! $max_bytes || strlen( $out ) <= $max_bytes ) {
				break;
			}
			$k *= 0.8;
		}
		imagedestroy( $src );
		return array( $out, 'image/jpeg', $nw, $nh );
	}

	public static function ext( $mime ) {
		$m = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp' );
		return isset( $m[ $mime ] ) ? $m[ $mime ] : 'jpg';
	}

	/** A 1080×1080 picture with the site's name, for test posts. JPEG bytes or ''. */
	public static function test_card() {
		if ( ! self::available() ) {
			return '';
		}
		$s    = 1080;
		$im   = imagecreatetruecolor( $s, $s );
		$top  = array( 34, 113, 177 );
		$bot  = array( 19, 60, 101 );
		for ( $y = 0; $y < $s; $y++ ) {
			$t = $y / $s;
			$c = imagecolorallocate( $im, (int) ( $top[0] + ( $bot[0] - $top[0] ) * $t ), (int) ( $top[1] + ( $bot[1] - $top[1] ) * $t ), (int) ( $top[2] + ( $bot[2] - $top[2] ) * $t ) );
			imageline( $im, 0, $y, $s, $y, $c );
		}
		$font  = APSS_DIR . 'assets/fonts/Inter-Bold.otf';
		$white = imagecolorallocate( $im, 255, 255, 255 );
		$soft  = imagecolorallocate( $im, 200, 222, 240 );
		$name  = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
		$name  = '' === trim( $name ) ? wp_parse_url( home_url(), PHP_URL_HOST ) : $name;
		$size  = 86;
		while ( $size > 30 ) {
			$b = imagettfbbox( $size, 0, $font, $name );
			if ( $b[2] - $b[0] <= $s - 160 ) {
				break;
			}
			$size -= 4;
		}
		$b = imagettfbbox( $size, 0, $font, $name );
		imagettftext( $im, $size, 0, (int) ( ( $s - ( $b[2] - $b[0] ) ) / 2 ), 560, $white, $font, $name );
		$sub = __( 'Test post', 'axiomsoftware-autopost-and-share-scheduler' );
		$b   = imagettfbbox( 38, 0, $font, $sub );
		imagettftext( $im, 38, 0, (int) ( ( $s - ( $b[2] - $b[0] ) ) / 2 ), 660, $soft, $font, $sub );
		ob_start();
		imagejpeg( $im, null, 90 );
		$out = ob_get_clean();
		imagedestroy( $im );
		return $out;
	}

	/**
	 * Instagram: JPEG, aspect ratio between 4:5 (tall) and 1.91:1 (wide),
	 * max 1440 wide. Pads with white if needed.
	 */
	public static function for_instagram( $bytes ) {
		if ( ! self::available() ) {
			return $bytes;
		}
		$src = @imagecreatefromstring( $bytes );
		if ( ! $src ) {
			return $bytes;
		}
		$w  = imagesx( $src );
		$h  = imagesy( $src );
		$nw = $w;
		$nh = $h;
		if ( $w / $h > 1.91 ) {
			$nh = (int) ceil( $w / 1.9 );
		} elseif ( $w / $h < 0.8 ) {
			$nw = (int) ceil( $h * 0.81 );
		}
		$k   = min( 1, 1440 / $nw );
		$dst = imagecreatetruecolor( (int) round( $nw * $k ), (int) round( $nh * $k ) );
		imagefill( $dst, 0, 0, imagecolorallocate( $dst, 255, 255, 255 ) );
		imagecopyresampled( $dst, $src, (int) round( ( $nw - $w ) / 2 * $k ), (int) round( ( $nh - $h ) / 2 * $k ), 0, 0, (int) round( $w * $k ), (int) round( $h * $k ), $w, $h );
		ob_start();
		imagejpeg( $dst, null, 90 );
		$out = ob_get_clean();
		imagedestroy( $src );
		imagedestroy( $dst );
		return $out;
	}
}
