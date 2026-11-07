<?php
/**
 * Models component for local 3D models.
 *
 * @package Alharthi3D
 */

namespace Alharthi\Viewer3D;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/** Owns model records and authenticated REST operations. */
final class Models {
	const TYPE = 'alh3d_model';
	/**
	 * Register the component hooks without modifying saved content.
	 */
	public static function boot() {
		add_action(
			'init',
			static function () {
				register_post_type(
					self::TYPE,
					array(
						'public'       => false,
						'show_ui'      => false,
						'show_in_rest' => false,
						'rewrite'      => false,
						'supports'     => array( 'title' ),
					)
				);
			}
		);
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}
	/**
	 * Require administrator capability for model-library operations.
	 */
	public static function allowed() {
		return current_user_can( 'manage_options' ); }
	/**
	 * Register nonce-authenticated WordPress REST endpoints.
	 */
	public static function routes() {
		register_rest_route(
			'alharthi-3d/v1',
			'/models',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'listing' ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'save' ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
				),
			)
		);
		register_rest_route(
			'alharthi-3d/v1',
			'/poster',
			array(
				'methods'             => 'POST',
				'callback'            => array( 'Alharthi\\Viewer3D\\Poster', 'upload' ),
				'permission_callback' => array( __CLASS__, 'allowed' ),
			)
		);
		register_rest_route(
			'alharthi-3d/v1',
			'/upload',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( $request ) {
					$files = $request->get_file_params();
					return Files::upload( $files['model'] ?? null );
				},
				'permission_callback' => array( __CLASS__, 'allowed' ),
			)
		);
	}
	/**
	 * Return the original local sample without inserting content.
	 */
	public static function demo() {
		return array(
			'id'         => 'demo',
			'title'      => __( 'Studio Camera - sample', 'alharthiweb-3d-product-viewer' ),
			'source'     => 'demo',
			'demo_asset' => 'studio-camera',
			'attachment' => 0,
			'poster'     => 0,
			'posterUrl'  => ALH3D_URL . 'assets/demo/camera-poster.png',
			'url'        => ALH3D_URL . 'assets/demo/studio-camera.glb',
			'background' => '#edf3f1',
			'angle'      => 30,
			'elevation'  => 70,
			'rotate'     => false,
			'height'     => 440,
			'preset'     => 'studio',
		);
	}
	/**
	 * Resolve a stable model ID and its local media URLs.
	 *
	 * @param int|string $id Stable model or hierarchy identifier.
	 */
	public static function get( $id ) {
		if ( 'demo' === (string) $id ) {
			return self::demo(); }
		$post = get_post( absint( $id ) );
		if ( ! $post || self::TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return null; }
		$data = get_post_meta( $post->ID, '_alh3d_data', true );
		if ( ! is_array( $data ) ) {
			return null; }
		// Existing saved samples retain their original geometry without a database rewrite.
		if ( ! isset( $data['demo_asset'] ) ) {
			$data['demo_asset'] = 'studio-chair';
		}
		$data              = array_merge(
			self::demo(),
			$data,
			array(
				'id'    => $post->ID,
				'title' => $post->post_title,
			)
		);
		$sample            = 'studio-camera' === $data['demo_asset'] ? 'studio-camera' : 'studio-chair';
		$data['url']       = 'demo' === $data['source'] ? ALH3D_URL . 'assets/demo/' . $sample . '.glb' : wp_get_attachment_url( $data['attachment'] );
		$data['posterUrl'] = $data['poster'] ? wp_get_attachment_image_url( $data['poster'], 'large' ) : ALH3D_URL . 'assets/demo/model-placeholder.png';
		if ( ! $data['posterUrl'] ) {
			$data['posterUrl'] = ALH3D_URL . 'assets/demo/model-placeholder.png'; }
		if ( 'demo' === $data['source'] && ! $data['poster'] ) {
			$data['posterUrl'] = ALH3D_URL . 'assets/demo/' . ( 'studio-camera' === $sample ? 'camera-poster.png' : 'chair-poster.png' ); }
		return $data;
	}
	/**
	 * Return a bounded, searchable page of private model records.
	 *
	 * @param \WP_REST_Request|array|null $request Authenticated request or trusted internal settings.
	 */
	public static function listing( $request = null ) {
		$page  = $request ? max( 1, absint( $request->get_param( 'page' ) ) ) : 1;
		$query = new \WP_Query(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => 'private',
				's'              => $request && is_string( $request->get_param( 'search' ) ) ? sanitize_text_field( $request->get_param( 'search' ) ) : '',
				'posts_per_page' => 100,
				'paged'          => $page,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		return array(
			'models' => array_map(
				static function ( $post ) {
					return self::get( $post->ID );
				},
				$query->posts
			),
			'total'  => (int) $query->found_posts,
			'pages'  => (int) $query->max_num_pages,
		);
	}
	/**
	 * Validate and persist model settings with idempotent creation and a write lock.
	 *
	 * @param \WP_REST_Request|array|null $request Authenticated request or trusted internal settings.
	 */
	public static function save( $request ) {
		if ( ! self::allowed() ) {
			return new \WP_Error( 'alh3d_forbidden', __( 'You cannot edit this model library.', 'alharthiweb-3d-product-viewer' ), array( 'status' => 403 ) ); }
		$input = $request instanceof \WP_REST_Request ? $request->get_json_params() : $request;
		if ( ! is_array( $input ) ) {
			return Files::error( __( 'The model settings could not be read. Refresh and try again.', 'alharthiweb-3d-product-viewer' ) ); }
		foreach ( array( 'id', 'title', 'attachment', 'source', 'demo_asset', 'poster', 'background', 'angle', 'elevation', 'rotate', 'height', 'preset', 'operation' ) as $field ) {
			if ( isset( $input[ $field ] ) && ! is_scalar( $input[ $field ] ) ) {
				return Files::error( __( 'A model setting has an invalid format.', 'alharthiweb-3d-product-viewer' ) ); }
		}
		$id  = absint( $input['id'] ?? 0 );
		$old = $id ? self::get( $id ) : null;
		if ( $id && ! $old ) {
			return new \WP_Error( 'alh3d_missing', __( 'This model no longer exists.', 'alharthiweb-3d-product-viewer' ), array( 'status' => 404 ) ); }
		$operation = sanitize_key( (string) ( $input['operation'] ?? '' ) );
		if ( ! $id && ! preg_match( '/^[a-z0-9-]{16,64}$/', $operation ) ) {
			return Files::error( __( 'The save request is incomplete. Refresh and try again.', 'alharthiweb-3d-product-viewer' ) ); }
		if ( ! $id ) {
			$prior = get_posts(
				array(
					'post_type'   => self::TYPE,
					'post_status' => 'private',
					'numberposts' => 1,
					'meta_key'    => '_alh3d_operation', // phpcs:ignore WordPress.DB.SlowDBQuery -- Administrator-only indexed-key lookup, one ID; preserves idempotent saves and upload deduplication.
					'meta_value'  => $operation, // phpcs:ignore WordPress.DB.SlowDBQuery -- Administrator-only indexed-key lookup, one ID; preserves idempotent saves and upload deduplication.
					'fields'      => 'ids',
				)
			);
			if ( $prior ) {
				return self::get( $prior[0] ); }
		}
		$title = sanitize_text_field( (string) ( $input['title'] ?? '' ) );
		if ( '' === $title || preg_match_all( '/./us', $title ) > 160 ) {
			return Files::error( __( 'Enter a model name of 1-160 characters.', 'alharthiweb-3d-product-viewer' ) ); }
		$data   = $old ? $old : self::demo();
		$source = (string) ( $input['source'] ?? $data['source'] );
		if ( ! in_array( $source, array( 'demo', 'upload' ), true ) ) {
			return Files::error( __( 'Choose the bundled sample or a validated upload.', 'alharthiweb-3d-product-viewer' ) ); }
		$sample = (string) ( $input['demo_asset'] ?? $data['demo_asset'] );
		if ( ! in_array( $sample, array( 'studio-camera', 'studio-chair' ), true ) ) {
			return Files::error( __( 'Choose a valid bundled sample.', 'alharthiweb-3d-product-viewer' ) );
		}
		$data['demo_asset'] = $sample;
		$attachment         = absint( $input['attachment'] ?? $data['attachment'] );
		if ( 'upload' === $source ) {
			$file = get_attached_file( $attachment );
			if ( ! get_post_meta( $attachment, '_alh3d_sha256', true ) || ! $file || ! is_file( $file ) ) {
				return Files::error( __( 'Upload and validate the GLB before saving this model.', 'alharthiweb-3d-product-viewer' ) ); }
			$validated = Files::validate( $file );
			if ( is_wp_error( $validated ) ) {
				return $validated; }
		}
		$poster = absint( $input['poster'] ?? $data['poster'] );
		if ( $poster && ( ! wp_attachment_is_image( $poster ) || ! in_array( get_post_mime_type( $poster ), array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) ) {
			return Files::error( __( 'Choose a JPG, PNG or WebP poster from the media library.', 'alharthiweb-3d-product-viewer' ) ); }
		$data['source']     = $source;
		$data['attachment'] = $attachment;
		$data['poster']     = $poster;
		$data['background'] = Files::color( (string) ( $input['background'] ?? $data['background'] ), '#edf3f1' );
		$data['height']     = min( 900, max( 240, absint( $input['height'] ?? $data['height'] ) ) );
		$data['rotate']     = filter_var( $input['rotate'] ?? $data['rotate'], FILTER_VALIDATE_BOOLEAN );
		$data               = apply_filters( 'alh3d_model_settings', $data, $input );
		// Store only this product's known fields. Rendering remains available after edition changes.
		$data = array_intersect_key( $data, array_flip( array( 'source', 'demo_asset', 'attachment', 'poster', 'background', 'angle', 'elevation', 'rotate', 'height', 'preset' ) ) );
		$lock = 'alh3d_save_' . ( $id ? $id : $operation );
		$held = get_option( $lock );
		if ( $held && (int) $held < time() - 60 ) {
			global $wpdb;
			// Compare-and-delete only the expired lock value, never a newer writer's lock.
			$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Atomic compare-and-delete of an expired option lock; Options API cannot match the prior value.
				$wpdb->options,
				array(
					'option_name'  => $lock,
					'option_value' => (string) $held,
				)
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic recovery requires matching the prior value.
			wp_cache_delete( $lock, 'options' );
		}
		if ( ! add_option( $lock, time(), '', false ) ) {
			return new \WP_Error( 'alh3d_busy', __( 'A save is already in progress. Wait a moment and try again.', 'alharthiweb-3d-product-viewer' ), array( 'status' => 409 ) ); }
		try {
			if ( ! $id ) {
				$prior = get_posts(
					array(
						'post_type'   => self::TYPE,
						'post_status' => 'private',
						'numberposts' => 1,
						'meta_key'    => '_alh3d_operation', // phpcs:ignore WordPress.DB.SlowDBQuery -- Administrator-only indexed-key lookup, one ID; preserves idempotent saves and upload deduplication.
						'meta_value'  => $operation, // phpcs:ignore WordPress.DB.SlowDBQuery -- Administrator-only indexed-key lookup, one ID; preserves idempotent saves and upload deduplication.
						'fields'      => 'ids',
					)
				);
				if ( $prior ) {
					return self::get( $prior[0] ); }
			}
			$post_data = array(
				'post_type'   => self::TYPE,
				'post_status' => 'private',
				'post_title'  => $title,
			);
			if ( $id ) {
				$post_data['ID'] = $id; }
			$saved = wp_insert_post( wp_slash( $post_data ), true );
			if ( is_wp_error( $saved ) ) {
				return $saved; }
			update_post_meta( $saved, '_alh3d_data', $data );
			if ( ! $id ) {
				update_post_meta( $saved, '_alh3d_operation', $operation ); }
			return self::get( $saved );
		} finally {
			delete_option( $lock ); }
	}
}
