<?php
/**
 * Legacy component for local 3D models.
 *
 * @package Alharthi3D
 */

namespace Alharthi\Viewer3D;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/** Preserves existing shortcodes and explicit legacy file management. */
final class Legacy {
	/**
	 * Register the component hooks without modifying saved content.
	 */
	public static function boot() {
		add_shortcode( 'model3d', array( __CLASS__, 'shortcode' ) );
		add_action( 'admin_post_wpplugo_3d_delete', array( __CLASS__, 'delete_file' ) );
		add_action(
			'elementor/widgets/register',
			static function ( $manager ) {
				if ( class_exists( '\Elementor\Widget_Base' ) ) {
					require_once ALH3D_PATH . 'includes/class-elementor-widget.php';
					$manager->register( new Elementor_Widget() ); }
			}
		);
	}
	/**
	 * Resolve an uploads URL to a contained existing local file.
	 *
	 * @param string $url Candidate uploads URL.
	 */
	public static function local_path( $url ) {
		$uploads = wp_upload_dir();
		$base    = trailingslashit( $uploads['baseurl'] );
		if ( ! is_string( $url ) || 0 !== strpos( $url, $base ) || false !== strpos( $url, '?' ) || false !== strpos( $url, '#' ) ) {
			return false; }
		$relative = rawurldecode( substr( $url, strlen( $base ) ) );
		if ( false !== strpos( $relative, '..' ) || false !== strpos( $relative, "\0" ) || false !== strpos( $relative, '\\' ) ) {
			return false; }
		$path = realpath( trailingslashit( $uploads['basedir'] ) . $relative );
		$root = realpath( $uploads['basedir'] );
		return $path && $root && 0 === strpos( wp_normalize_path( $path ), trailingslashit( wp_normalize_path( $root ) ) ) && is_file( $path ) ? $path : false;
	}
	/**
	 * Resolve a safe legacy local model or bounded model package.
	 *
	 * @param string $url Candidate uploads URL.
	 */
	public static function resolve( $url ) {
		$path = self::local_path( $url );
		if ( ! $path ) {
			return false; }
		$extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( 'zip' === $extension ) {
			// Legacy archives are accepted only from the original plugin's administrator upload directory.
			$uploads     = wp_upload_dir();
			$legacy_root = realpath( trailingslashit( $uploads['basedir'] ) . 'wpplugo-3d-uploads' );
			if ( ! $legacy_root || 0 !== strpos( wp_normalize_path( $path ), trailingslashit( wp_normalize_path( $legacy_root ) ) ) || filesize( $path ) > Files::MAX_BYTES ) {
				return false; }
			require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
			$zip     = new \PclZip( $path );
			$entries = $zip->listContent();
			if ( ! is_array( $entries ) || count( $entries ) > 100 ) {
				return false; }
			$total = 0;
			foreach ( $entries as $entry ) {
				$name = $entry['filename'];
				if ( preg_match( '~(^/|^[a-z]:|\\\\|\x00|(^|/)\.\.(/|$))~i', $name ) ) {
					return false; }
				if ( empty( $entry['folder'] ) && ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), array( 'gltf', 'glb', 'bin', 'png', 'jpg', 'jpeg' ), true ) ) {
					return false; }
				$total += (int) $entry['size'];
				if ( $total > Files::MAX_BYTES ) {
					return false; }
			}
			$destination = trailingslashit( $uploads['basedir'] ) . 'alh3d-legacy-' . hash_file( 'sha256', $path );
			if ( ! is_dir( $destination ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				WP_Filesystem();
				if ( is_wp_error( unzip_file( $path, $destination ) ) ) {
					return false; }
			}
			$files = glob( $destination . '/*.{glb,gltf}', GLOB_BRACE );
			if ( ! $files ) {
				return false; }
			$path      = $files[0];
			$extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
			$url       = trailingslashit( $uploads['baseurl'] ) . basename( $destination ) . '/' . basename( $path );
		}
		if ( 'glb' === $extension ) {
			return is_wp_error( Files::validate( $path ) ) ? false : $url; }
		if ( 'gltf' !== $extension || filesize( $path ) > 2097152 ) {
			return false; }
		$json = json_decode( file_get_contents( $path ), true, 64 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded local legacy file.
		if ( ! is_array( $json ) || '2.0' !== ( $json['asset']['version'] ?? '' ) || ! empty( $json['extensionsUsed'] ) || ! empty( $json['extensionsRequired'] ) ) {
			return false; }
		$stack  = array( $json );
		$bytes  = filesize( $path );
		$folder = trailingslashit( wp_normalize_path( realpath( dirname( $path ) ) ) );
		while ( $stack ) {
			foreach ( array_pop( $stack ) as $key => $value ) {
				if ( 'uri' === $key ) {
					if ( ! is_string( $value ) || preg_match( '~(:|^/|\\\\|\x00|\?|#|(^|/)\.\.(/|$))~', rawurldecode( $value ) ) ) {
						return false; }
					$resource = realpath( dirname( $path ) . '/' . rawurldecode( $value ) );
					if ( ! $resource || ! is_file( $resource ) || 0 !== strpos( wp_normalize_path( $resource ), $folder ) || ! in_array( strtolower( pathinfo( $resource, PATHINFO_EXTENSION ) ), array( 'bin', 'png', 'jpg', 'jpeg' ), true ) ) {
						return false; }
					$bytes += filesize( $resource );
					if ( $bytes > Files::MAX_BYTES ) {
						return false; }
				}
				if ( is_array( $value ) ) {
					$stack[] = $value; }
			}
		}
		return $url;
	}
	/**
	 * Render a preserved shortcode with validated attributes.
	 *
	 * @param array $atts Shortcode attributes.
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'src'    => '',
				'zip'    => '',
				'width'  => '100%',
				'height' => '400px',
			),
			$atts,
			'model3d'
		);
		$url  = self::resolve( esc_url_raw( $atts['zip'] ? $atts['zip'] : $atts['src'] ) );
		if ( ! $url ) {
			return '<p class="alh3d-message">' . esc_html__( 'This older model could not be loaded safely. Ask the site administrator to import a self-contained GLB into 3D Models.', 'alharthiweb-3d-product-viewer' ) . '</p>'; }
		$model              = Models::demo();
		$model['url']       = $url;
		$model['posterUrl'] = ALH3D_URL . 'assets/demo/model-placeholder.png';
		$model['title']     = __( '3D model', 'alharthiweb-3d-product-viewer' );
		$model['height']    = min( 900, max( 240, absint( $atts['height'] ) ) );
		$model['rotate']    = true;
		$width              = preg_match( '/^(?:[1-9][0-9]{0,3}px|(?:100|[1-9][0-9]?)%)$/', (string) $atts['width'] ) ? $atts['width'] : '100%';
		return '<div class="wpplugo-3d-frame" style="max-width:100%;width:' . esc_attr( $width ) . '">' . Viewer::render( $model ) . '</div>';
	}
	/**
	 * Delete only an explicitly selected legacy upload after capability and nonce checks.
	 */
	public static function delete_file() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You cannot manage these files.', 'alharthiweb-3d-product-viewer' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'wpplugo_3d_delete_nonce' );
		$name = isset( $_POST['wpplugo_delete_filename'] ) && is_string( $_POST['wpplugo_delete_filename'] ) ? sanitize_file_name( wp_unslash( $_POST['wpplugo_delete_filename'] ) ) : '';
		foreach ( self::files() as $url => $filename ) {
			if ( $filename === $name ) {
				$path = self::local_path( $url );
				if ( $path ) {
					wp_delete_file( $path );
				} break; }
		}
		wp_safe_redirect( admin_url( 'admin.php?page=wpplugo-3d-viewer' ) );
		exit;
	}
	/**
	 * Render the explicit legacy file-management controls.
	 */
	public static function management() {
		$files = self::files();
		if ( ! $files ) {
			return; }
		echo '<details class="alh3d-help"><summary>' . esc_html__( 'Existing uploads from WP Plugo 3D Viewer', 'alharthiweb-3d-product-viewer' ) . '</summary><p>' . esc_html__( 'Existing shortcodes are preserved. Deleting a file breaks any preview using it. Keep a backup before deleting.', 'alharthiweb-3d-product-viewer' ) . '</p>';
		foreach ( $files as $url => $filename ) {
			echo '<p><a href="' . esc_url( $url ) . '">' . esc_html( $filename ) . '</a></p><code>' . esc_html( '[model3d src="' . $url . '"]' ) . '</code><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wpplugo_3d_delete" /><input type="hidden" name="wpplugo_delete_filename" value="' . esc_attr( $filename ) . '" />';
			wp_nonce_field( 'wpplugo_3d_delete_nonce' );
			echo '<label><input type="checkbox" required /> ' . esc_html__( 'I understand that previews using this file will stop working.', 'alharthiweb-3d-product-viewer' ) . '</label> <button class="button" type="submit">' . esc_html__( 'Delete this legacy file', 'alharthiweb-3d-product-viewer' ) . '</button></form>';
		}
		echo '</details>';
	}
	/**
	 * List supported original uploads without modifying them.
	 */
	public static function files() {
		$uploads = wp_upload_dir();
		$folder  = trailingslashit( $uploads['basedir'] ) . 'wpplugo-3d-uploads/';
		$files   = array();
		$matches = glob( $folder . '*.{glb,gltf,zip}', GLOB_BRACE );
		foreach ( $matches ? $matches : array() as $path ) {
			$files[ trailingslashit( $uploads['baseurl'] ) . 'wpplugo-3d-uploads/' . basename( $path ) ] = basename( $path ); }
		return $files;
	}
}
