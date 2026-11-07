<?php
/**
 * Files component for local 3D models.
 *
 * @package Alharthi3D
 */

namespace Alharthi\Viewer3D;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/** Validates and persists local model uploads. */
final class Files {
	const MAX_BYTES = 20971520;

	/**
	 * Return a validated hex color or the caller's fixed fallback.
	 *
	 * @param string $value Candidate color.
	 * @param string $fallback Fixed default color.
	 * @return string
	 */
	public static function color( $value, $fallback ) {
		$color = sanitize_hex_color( $value );
		return $color ? $color : $fallback;
	}


	/**
	 * Create a controlled model validation error for the REST response.
	 *
	 * @param string $message Translated validation message.
	 */
	public static function error( $message ) {
		return new \WP_Error( 'alh3d_invalid_model', $message, array( 'status' => 400 ) ); }

	/**
	 * Validate GLB structure, embedded resources and mobile resource bounds.
	 *
	 * @param string $path Bounded local model path.
	 */
	public static function validate( $path ) {
		$size = is_file( $path ) ? filesize( $path ) : 0;
		if ( $size < 28 || $size > self::MAX_BYTES ) {
			return self::error( __( 'Choose a complete GLB file no larger than 20 MB.', 'alharthiweb-3d-product-viewer' ) );
		}
		// Read a bounded administrator-supplied file; never execute its contents.
		$bytes = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local validated file, not a remote request.
		if ( false === $bytes || 'glTF' !== substr( $bytes, 0, 4 ) ) {
			return self::error( __( 'This file is not a GLB model. Renaming a file does not convert it.', 'alharthiweb-3d-product-viewer' ) );
		}
		$head = unpack( 'Vversion/Vlength/Vjson_length/Vjson_type', substr( $bytes, 4, 16 ) );
		if ( 2 !== $head['version'] || $size !== $head['length'] || 0x4E4F534A !== $head['json_type'] || $head['json_length'] > 2097152 || $head['json_length'] % 4 || 20 + $head['json_length'] + 8 > $size ) {
			return self::error( __( 'The GLB header is incomplete or unsupported. Export a glTF 2.0 binary model.', 'alharthiweb-3d-product-viewer' ) );
		}
		$json   = json_decode( substr( $bytes, 20, $head['json_length'] ), true, 64 );
		$offset = 20 + $head['json_length'];
		$chunk  = unpack( 'Vlength/Vtype', substr( $bytes, $offset, 8 ) );
		if ( ! is_array( $json ) || ! is_array( $json['asset'] ?? null ) || '2.0' !== ( $json['asset']['version'] ?? '' ) || 0x004E4942 !== $chunk['type'] || $chunk['length'] % 4 || $offset + 8 + $chunk['length'] !== $size ) {
			return self::error( __( 'The GLB model structure is invalid. Re-export it with embedded geometry and textures.', 'alharthiweb-3d-product-viewer' ) );
		}
		foreach ( array( 'buffers', 'bufferViews', 'accessors', 'meshes', 'nodes', 'images', 'extensionsUsed', 'extensionsRequired' ) as $field ) {
			if ( isset( $json[ $field ] ) && ! is_array( $json[ $field ] ) ) {
				return self::error( __( 'A GLB section has an invalid structure.', 'alharthiweb-3d-product-viewer' ) ); }
		}
		foreach ( array( 'buffers', 'bufferViews', 'accessors', 'meshes', 'nodes', 'images' ) as $field ) {
			foreach ( $json[ $field ] ?? array() as $entry ) {
				if ( ! is_array( $entry ) ) {
					return self::error( __( 'A GLB record has an invalid structure.', 'alharthiweb-3d-product-viewer' ) ); }
			}
		}
		foreach ( $json['nodes'] ?? array() as $node ) {
			if ( isset( $node['children'] ) && ! is_array( $node['children'] ) ) {
				return self::error( __( 'The model object hierarchy is invalid.', 'alharthiweb-3d-product-viewer' ) ); }
		}
		$scan = self::scan_json( $json );
		if ( is_wp_error( $scan ) ) {
			return $scan; }
		if ( count( $json['buffers'] ?? array() ) !== 1 || ! isset( $json['buffers'][0]['byteLength'] ) || ! is_int( $json['buffers'][0]['byteLength'] ) || $json['buffers'][0]['byteLength'] < 1 || $json['buffers'][0]['byteLength'] > $chunk['length'] ) {
			return self::error( __( 'Export a single self-contained GLB buffer.', 'alharthiweb-3d-product-viewer' ) );
		}
		$binary_length = $json['buffers'][0]['byteLength'];
		foreach ( $json['bufferViews'] ?? array() as $view ) {
			$start  = $view['byteOffset'] ?? 0;
			$length = $view['byteLength'] ?? 0;
			if ( ! is_int( $start ) || ! is_int( $length ) || $start < 0 || $length < 1 || $start + $length > $binary_length || 0 !== ( $view['buffer'] ?? -1 ) ) {
				return self::error( __( 'A model buffer points outside the uploaded file.', 'alharthiweb-3d-product-viewer' ) );
			}
		}
		$components = array(
			5120 => 1,
			5121 => 1,
			5122 => 2,
			5123 => 2,
			5125 => 4,
			5126 => 4,
		);
		$types      = array(
			'SCALAR' => 1,
			'VEC2'   => 2,
			'VEC3'   => 3,
			'VEC4'   => 4,
			'MAT2'   => 4,
			'MAT3'   => 9,
			'MAT4'   => 16,
		);
		foreach ( $json['accessors'] ?? array() as $accessor ) {
			if ( ! is_string( $accessor['type'] ?? null ) || ! is_int( $accessor['componentType'] ?? null ) || ! is_int( $accessor['bufferView'] ?? null ) ) {
				return self::error( __( 'The model geometry has invalid references.', 'alharthiweb-3d-product-viewer' ) ); }
			$count     = $accessor['count'] ?? 0;
			$type      = $types[ $accessor['type'] ?? '' ] ?? 0;
			$component = $components[ $accessor['componentType'] ?? 0 ] ?? 0;
			$view      = $json['bufferViews'][ $accessor['bufferView'] ?? -1 ] ?? null;
			$start     = $accessor['byteOffset'] ?? 0;
			if ( ! is_int( $count ) || $count < 1 || $count > 2000000 || ! $type || ! $component || ! is_array( $view ) || isset( $accessor['sparse'] ) || ! is_int( $start ) || $start < 0 ) {
				return self::error( __( 'This model uses unsupported or excessive geometry. Export a simplified model without sparse accessors.', 'alharthiweb-3d-product-viewer' ) );
			}
			$stride = $view['byteStride'] ?? $type * $component;
			if ( ! is_int( $stride ) || $stride < $type * $component || $stride > 252 || $start + ( $count - 1 ) * $stride + $type * $component > $view['byteLength'] ) {
				return self::error( __( 'The model geometry has invalid buffer lengths.', 'alharthiweb-3d-product-viewer' ) );
			}
		}
		if ( empty( $json['meshes'] ) || empty( $json['nodes'] ) || count( $json['nodes'] ) > 2000 || count( $json['meshes'] ) > 1000 || count( $json['images'] ?? array() ) > 32 ) {
			return self::error( __( 'Choose a model with visible geometry and fewer objects or textures.', 'alharthiweb-3d-product-viewer' ) );
		}
		foreach ( $json['meshes'] as $mesh ) {
			if ( empty( $mesh['primitives'] ) || ! is_array( $mesh['primitives'] ) ) {
				return self::error( __( 'A model mesh has no usable geometry.', 'alharthiweb-3d-product-viewer' ) ); }
			foreach ( $mesh['primitives'] ?? array() as $primitive ) {
				if ( ! is_array( $primitive ) || ! is_array( $primitive['attributes'] ?? null ) ) {
					return self::error( __( 'A model mesh has invalid attributes.', 'alharthiweb-3d-product-viewer' ) ); }
				$position = $primitive['attributes']['POSITION'] ?? -1;
				if ( ! is_int( $position ) || ! isset( $json['accessors'][ $position ] ) ) {
					return self::error( __( 'A model mesh is missing its position data.', 'alharthiweb-3d-product-viewer' ) ); }
			}
		}
		$visited  = array();
		$visiting = array();
		foreach ( array_keys( $json['nodes'] ) as $index ) {
			if ( ! self::node( $index, $json['nodes'], $visited, $visiting, 0 ) ) {
				return self::error( __( 'The model contains an invalid or circular object hierarchy.', 'alharthiweb-3d-product-viewer' ) ); }
		}
		$pixels = 0;
		foreach ( $json['images'] ?? array() as $image ) {
			if ( ! is_int( $image['bufferView'] ?? null ) ) {
				return self::error( __( 'A texture has an invalid buffer reference.', 'alharthiweb-3d-product-viewer' ) ); }
			$view = $json['bufferViews'][ $image['bufferView'] ?? -1 ] ?? null;
			if ( ! is_array( $view ) || ! in_array( $image['mimeType'] ?? '', array( 'image/png', 'image/jpeg' ), true ) ) {
				return self::error( __( 'Use PNG or JPEG textures embedded in the GLB file.', 'alharthiweb-3d-product-viewer' ) );
			}
			$texture    = substr( $bytes, $offset + 8 + ( $view['byteOffset'] ?? 0 ), $view['byteLength'] );
			$dimensions = @getimagesizefromstring( $texture ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid image input is returned as a controlled error below.
			if ( ! $dimensions || $dimensions[0] > 4096 || $dimensions[1] > 4096 || ( $dimensions['mime'] ?? '' ) !== $image['mimeType'] ) {
				return self::error( __( 'A texture is invalid or exceeds 4096 pixels per side. Resize it before uploading.', 'alharthiweb-3d-product-viewer' ) );
			}
			$pixels += $dimensions[0] * $dimensions[1];
		}
		if ( $pixels > 33554432 ) {
			return self::error( __( 'The textures use too much memory for a mobile preview. Reduce their size or number.', 'alharthiweb-3d-product-viewer' ) ); }
		return array(
			'bytes'    => $size,
			'nodes'    => count( $json['nodes'] ),
			'textures' => count( $json['images'] ?? array() ),
			'sha256'   => hash( 'sha256', $bytes ),
		);
	}

	/**
	 * Validate a node hierarchy with cycle and depth protection.
	 *
	 * @param int|string $id Stable model or hierarchy identifier.
	 * @param array      $nodes Decoded model hierarchy.
	 * @param array      $visited Previously validated node IDs.
	 * @param array      $visiting Node IDs in the active recursion path.
	 * @param int        $depth Current traversal depth.
	 */
	private static function node( $id, $nodes, &$visited, &$visiting, $depth ) {
		if ( ! is_int( $id ) || ! isset( $nodes[ $id ] ) || isset( $visiting[ $id ] ) || $depth > 64 ) {
			return false; }
		if ( isset( $visited[ $id ] ) ) {
			return true; }
		$visiting[ $id ] = true;
		foreach ( $nodes[ $id ]['children'] ?? array() as $child ) {
			if ( ! self::node( $child, $nodes, $visited, $visiting, $depth + 1 ) ) {
				return false; }
		}
		unset( $visiting[ $id ] );
		$visited[ $id ] = true;
		return true;
	}

	/**
	 * Reject remote resources and unsupported embedded extensions.
	 *
	 * @param array $json Decoded GLB document.
	 */
	private static function scan_json( $json ) {
		$allowed = array( 'KHR_materials_unlit', 'KHR_materials_clearcoat', 'KHR_materials_ior', 'KHR_materials_sheen', 'KHR_materials_specular', 'KHR_materials_transmission', 'KHR_materials_volume', 'KHR_texture_transform', 'KHR_mesh_quantization', 'KHR_lights_punctual', 'KHR_materials_emissive_strength' );
		foreach ( array_merge( $json['extensionsUsed'] ?? array(), $json['extensionsRequired'] ?? array() ) as $extension ) {
			if ( ! in_array( $extension, $allowed, true ) ) {
				return self::error( __( 'This model uses an unsupported extension or compressed texture. Export a standard GLB with PNG/JPEG textures and without Draco, Meshopt or KTX2 compression.', 'alharthiweb-3d-product-viewer' ) );
			}
		}
		$stack = array( $json );
		while ( $stack ) {
			foreach ( array_pop( $stack ) as $key => $value ) {
				if ( 'uri' === $key && is_string( $value ) && '' !== $value ) {
					return self::error( __( 'The model references another file or website. Embed all geometry and textures in one GLB before uploading.', 'alharthiweb-3d-product-viewer' ) );
				}
				if ( 'extensions' === $key && is_array( $value ) ) {
					foreach ( array_keys( $value ) as $extension ) {
						if ( ! in_array( $extension, $allowed, true ) ) {
							return self::error( __( 'The model contains an unsupported embedded extension.', 'alharthiweb-3d-product-viewer' ) ); }
					}
				}
				if ( is_array( $value ) ) {
					$stack[] = $value; }
			}
		}
		return true;
	}

	/**
	 * Validate an administrator upload before persisting it.
	 *
	 * @param array $file Validated PHP upload metadata.
	 */
	public static function upload( $file ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'alh3d_forbidden', __( 'Only an administrator can upload models.', 'alharthiweb-3d-product-viewer' ), array( 'status' => 403 ) );
		}
		if ( ! is_array( $file ) || ! is_string( $file['tmp_name'] ?? null ) || ! is_string( $file['name'] ?? null ) || UPLOAD_ERR_OK !== ( $file['error'] ?? -1 ) ) {
			return self::error( __( 'The upload is incomplete. Choose a GLB, embedded GLTF or a ZIP with GLTF resources.', 'alharthiweb-3d-product-viewer' ) );
		}
		$extension = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		if ( 'glb' === $extension ) {
			return self::store( $file ); }
		if ( ! in_array( $extension, array( 'gltf', 'zip' ), true ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return self::error( __( 'Choose GLB, embedded GLTF or GLTF with resources in ZIP. OBJ, FBX, USDZ and photographs are not supported.', 'alharthiweb-3d-product-viewer' ) );
		}
		$bytes = Gltf::convert( $file['tmp_name'], $extension );
		if ( is_wp_error( $bytes ) ) {
			return $bytes; }
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$temporary = wp_tempnam( 'alh3d-normalized.glb' );
		if ( ! $temporary || strlen( $bytes ) !== file_put_contents( $temporary, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Unique WordPress temporary file, deleted in finally.
			if ( $temporary ) {
				wp_delete_file( $temporary ); }
			return self::error( __( 'The server could not prepare this model. Check temporary storage permissions.', 'alharthiweb-3d-product-viewer' ) );
		}
		try {
			return self::store(
				array(
					'tmp_name' => $temporary,
					'name'     => sanitize_file_name( pathinfo( $file['name'], PATHINFO_FILENAME ) ) . '.glb',
					'size'     => strlen( $bytes ),
					'error'    => UPLOAD_ERR_OK,
				),
				true
			);
		} finally {
			wp_delete_file( $temporary ); }
	}

	/**
	 * Store only a validated model with a narrowly scoped MIME override.
	 *
	 * @param array $file Validated PHP upload metadata.
	 * @param bool  $normalized Whether this is a locally normalized temporary GLB.
	 */
	private static function store( $file, $normalized = false ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'alh3d_forbidden', __( 'Only an administrator can upload models.', 'alharthiweb-3d-product-viewer' ), array( 'status' => 403 ) ); }
		if ( ! is_array( $file ) || ! isset( $file['tmp_name'], $file['name'], $file['error'] ) || ! is_string( $file['tmp_name'] ) || ! is_string( $file['name'] ) || UPLOAD_ERR_OK !== (int) $file['error'] || 'glb' !== strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
			return self::error( __( 'Choose a GLB file. JPG, PNG, GLTF and ZIP are not supported by the new model uploader.', 'alharthiweb-3d-product-viewer' ) );
		}
		$valid = self::validate( $file['tmp_name'] );
		if ( is_wp_error( $valid ) ) {
			return $valid; }
		$existing = get_posts(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				'numberposts' => 1,
				'meta_key'    => '_alh3d_sha256', // phpcs:ignore WordPress.DB.SlowDBQuery -- Administrator-only indexed-key lookup, one ID; preserves idempotent saves and upload deduplication.
				'meta_value'  => $valid['sha256'], // phpcs:ignore WordPress.DB.SlowDBQuery -- Administrator-only indexed-key lookup, one ID; preserves idempotent saves and upload deduplication.
				'fields'      => 'ids',
			)
		);
		if ( $existing && is_file( get_attached_file( $existing[0] ) ) ) {
			return array(
				'id'      => $existing[0],
				'url'     => wp_get_attachment_url( $existing[0] ),
				'details' => $valid,
			); }
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$verified_path = $file['tmp_name'];
		$filter        = static function ( $data, $path, $filename ) use ( $verified_path ) {
			if ( $path === $verified_path && 'glb' === strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) ) {
				return array(
					'ext'             => 'glb',
					'type'            => 'model/gltf-binary',
					'proper_filename' => false,
				); }
			return $data;
		};
		add_filter( 'wp_check_filetype_and_ext', $filter, 10, 3 );
		try {
			$handler  = $normalized ? 'wp_handle_sideload' : 'wp_handle_upload';
			$uploaded = $handler(
				$file,
				array(
					'test_form' => false,
					'mimes'     => array( 'glb' => 'model/gltf-binary' ),
				)
			); } finally {
			remove_filter( 'wp_check_filetype_and_ext', $filter, 10 ); }
			if ( isset( $uploaded['error'] ) ) {
				return self::error( __( 'The server could not store this upload. Check its upload limit and directory permissions.', 'alharthiweb-3d-product-viewer' ) ); }
			$id = wp_insert_attachment(
				array(
					'post_mime_type' => 'model/gltf-binary',
					'post_title'     => sanitize_text_field( pathinfo( $file['name'], PATHINFO_FILENAME ) ),
					'post_status'    => 'inherit',
				),
				$uploaded['file'],
				0,
				true
			);
		if ( is_wp_error( $id ) ) {
			return $id; }
		update_post_meta( $id, '_alh3d_sha256', $valid['sha256'] );
		return array(
			'id'      => $id,
			'url'     => $uploaded['url'],
			'details' => $valid,
		);
	}
}
