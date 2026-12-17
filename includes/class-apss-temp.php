<?php
/**
 * Temporary image files, only for platforms that download the picture from
 * your site (Instagram). Random names, deleted as soon as the post is done,
 * plus an hourly sweep of anything older than a day. Nothing goes into the
 * Media Library.
 *
 * @package AxiomSoftware_Autopost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APSS_Temp {

	const SWEEP = 'apss_temp_sweep';

	public static function dir() {
		$up = wp_upload_dir();
		return trailingslashit( $up['basedir'] ) . 'apss-temp/';
	}

	public static function base_url() {
		$up = wp_upload_dir();
		return trailingslashit( $up['baseurl'] ) . 'apss-temp/';
	}

	private static function ensure_dir() {
		$dir = self::dir();
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! file_exists( $dir . 'index.php' ) ) {
			file_put_contents( $dir . 'index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return true;
	}

	/** Returns array( path, url ) or WP_Error. */
	public static function write( $bytes, $ext = 'jpg' ) {
		if ( ! self::ensure_dir() ) {
			return new WP_Error( 'apss_temp', __( 'Couldn\'t create a temporary folder in wp-content/uploads. Check that uploads folder can be written to.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		$name = bin2hex( random_bytes( 16 ) ) . '.' . ( 'png' === $ext ? 'png' : 'jpg' );
		$path = self::dir() . $name;
		if ( false === file_put_contents( $path, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new WP_Error( 'apss_temp', __( 'Couldn\'t write a temporary picture.', 'axiomsoftware-autopost-and-share-scheduler' ) );
		}
		return array(
			'path' => $path,
			'url'  => self::base_url() . $name,
		);
	}

	public static function delete( $path ) {
		if ( $path && 0 === strpos( wp_normalize_path( $path ), wp_normalize_path( self::dir() ) ) && file_exists( $path ) ) {
			wp_delete_file( $path );
		}
	}

	private static function files() {
		$dir = self::dir();
		return is_dir( $dir ) ? array_merge( (array) glob( $dir . '*.jpg' ), (array) glob( $dir . '*.png' ) ) : array();
	}

	public static function sweep( $max_age = DAY_IN_SECONDS ) {
		foreach ( self::files() as $f ) {
			if ( is_file( $f ) && time() - filemtime( $f ) > $max_age ) {
				wp_delete_file( $f );
			}
		}
	}

	public static function empty_dir() {
		self::sweep( -1 );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::SWEEP ) ) {
			wp_schedule_event( time() + 600, 'hourly', self::SWEEP );
		}
	}
}
