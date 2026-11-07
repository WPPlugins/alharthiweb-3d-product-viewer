<?php
/**
 * Poster component for local 3D models.
 *
 * @package Alharthi3D
 */

namespace Alharthi\Viewer3D;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/** Validates generated screenshots before storing them as normal media. */
final class Poster {
	/**
	 * Store a bounded PNG screenshot. REST cookie authentication enforces a nonce.
	 *
	 * @param \WP_REST_Request $request Authenticated upload.
	 * @return array|\WP_Error
	 */
	public static function upload( $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'alh3d_forbidden', __( 'Only an administrator can create model covers.', 'alharthiweb-3d-product-viewer' ), array( 'status' => 403 ) );
		}
		$files = $request->get_file_params();
		$file  = $files['poster'] ?? null;
		if ( ! is_array( $file ) || ! is_string( $file['tmp_name'] ?? null ) || UPLOAD_ERR_OK !== ( $file['error'] ?? -1 ) || ! is_uploaded_file( $file['tmp_name'] ) || filesize( $file['tmp_name'] ) > 2097152 ) {
			return Files::error( __( 'Choose a complete PNG cover under 2 MB.', 'alharthiweb-3d-product-viewer' ) );
		}
		$size = wp_getimagesize( $file['tmp_name'] );
		if ( ! $size || 'image/png' !== $size['mime'] || $size[0] > 2048 || $size[1] > 2048 ) {
			return Files::error( __( 'Use a PNG cover no larger than 2048 pixels per side.', 'alharthiweb-3d-product-viewer' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$file['name'] = '3d-model-cover.png';
		$upload       = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => array( 'png' => 'image/png' ),
			)
		);
		if ( isset( $upload['error'] ) ) {
			return Files::error( __( 'The cover could not be stored. Choose an existing image instead.', 'alharthiweb-3d-product-viewer' ) ); }
		$id = wp_insert_attachment(
			array(
				'post_title'     => __( '3D model cover', 'alharthiweb-3d-product-viewer' ),
				'post_mime_type' => 'image/png',
				'post_status'    => 'inherit',
			),
			$upload['file'],
			0,
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id; }
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		return array(
			'id'  => $id,
			'url' => wp_get_attachment_image_url( $id, 'large' ),
		);
	}
}
