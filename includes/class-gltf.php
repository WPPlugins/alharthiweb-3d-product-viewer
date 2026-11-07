<?php
/**
 * Gltf component for local 3D models.
 *
 * @package Alharthi3D
 */

namespace Alharthi\Viewer3D;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Imports supported local model files without fetching remote resources. */
final class Gltf {
	/**
	 * Read a glTF file or a bounded ZIP and return normalized binary bytes.
	 *
	 * @param string $path Temporary local upload.
	 * @param string $extension Verified filename extension.
	 * @return string|\WP_Error
	 */
	public static function convert( $path, $extension ) {
		if ( ! is_file( $path ) || filesize( $path ) > Files::MAX_BYTES ) {
			return Files::error( __( 'Choose a model package no larger than 20 MB.', 'alharthiweb-3d-product-viewer' ) );
		}
		$files = array();
		$entry = '';
		if ( 'zip' === $extension ) {
			$files = self::archive( $path );
			if ( is_wp_error( $files ) ) {
				return $files;
			}
			$models = array_filter(
				array_keys( $files ),
				static function ( $name ) {
					return 'gltf' === strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
				}
			);
			if ( 1 !== count( $models ) ) {
				return Files::error( __( 'The ZIP must contain exactly one .gltf model and its BIN, PNG or JPEG resources.', 'alharthiweb-3d-product-viewer' ) );
			}
			$entry = reset( $models );
			$text  = $files[ $entry ];
		} else {
			if ( filesize( $path ) > 2097152 ) {
				return Files::error( __( 'The GLTF JSON exceeds 2 MB. Use a GLB or a ZIP with separate resources.', 'alharthiweb-3d-product-viewer' ) );
			}
			$text = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded local upload, never a URL.
		}
		if ( ! is_string( $text ) || strlen( $text ) > 2097152 ) {
			return Files::error( __( 'The GLTF JSON exceeds 2 MB or cannot be read.', 'alharthiweb-3d-product-viewer' ) );
		}
		$json = json_decode( $text, true, 64 );
		if ( ! is_array( $json ) || ! is_array( $json['asset'] ?? null ) || '2.0' !== ( $json['asset']['version'] ?? '' ) || ! is_array( $json['buffers'] ?? null ) || ! is_array( $json['bufferViews'] ?? null ) || ( isset( $json['images'] ) && ! is_array( $json['images'] ) ) ) {
			return Files::error( __( 'This is not a supported glTF 2.0 document.', 'alharthiweb-3d-product-viewer' ) );
		}
		$binary  = '';
		$offsets = array();
		$lengths = array();
		foreach ( $json['buffers'] as $id => $buffer ) {
			if ( ! is_array( $buffer ) || ! is_int( $buffer['byteLength'] ?? null ) ) {
				return Files::error( __( 'A GLTF buffer has an invalid length.', 'alharthiweb-3d-product-viewer' ) );
			}
			$bytes = self::resource( $buffer['uri'] ?? null, $files, $entry, false );
			if ( is_wp_error( $bytes ) ) {
				return $bytes;
			}
			if ( strlen( $bytes ) !== $buffer['byteLength'] || $buffer['byteLength'] < 1 || strlen( $binary ) + strlen( $bytes ) > Files::MAX_BYTES ) {
				return Files::error( __( 'The GLTF buffer length does not match its resource or the model exceeds 20 MB.', 'alharthiweb-3d-product-viewer' ) );
			}
			$binary        .= str_repeat( "\0", ( 4 - strlen( $binary ) % 4 ) % 4 );
			$offsets[ $id ] = strlen( $binary );
			$lengths[ $id ] = strlen( $bytes );
			$binary        .= $bytes;
		}
		foreach ( $json['bufferViews'] as &$view ) {
			if ( ! is_array( $view ) || ! is_int( $view['buffer'] ?? null ) || ! isset( $offsets[ $view['buffer'] ] ) || ! is_int( $view['byteLength'] ?? null ) || ! is_int( $view['byteOffset'] ?? 0 ) || ( $view['byteOffset'] ?? 0 ) < 0 || $view['byteLength'] < 1 || ( $view['byteOffset'] ?? 0 ) + $view['byteLength'] > $lengths[ $view['buffer'] ] ) {
				return Files::error( __( 'A GLTF buffer view points outside its resource.', 'alharthiweb-3d-product-viewer' ) );
			}
			$view['byteOffset'] = ( $view['byteOffset'] ?? 0 ) + $offsets[ $view['buffer'] ];
			$view['buffer']     = 0;
		}
		unset( $view );
		foreach ( $json['images'] ?? array() as $id => $image ) {
			if ( ! is_array( $image ) ) {
				return Files::error( __( 'A GLTF texture is invalid.', 'alharthiweb-3d-product-viewer' ) );
			}
			if ( ! isset( $image['uri'] ) ) {
				continue;
			}
			if ( isset( $image['bufferView'] ) ) {
				return Files::error( __( 'A texture cannot use both a URI and a buffer view.', 'alharthiweb-3d-product-viewer' ) );
			}
			$bytes = self::resource( $image['uri'], $files, $entry, true );
			if ( is_wp_error( $bytes ) ) {
				return $bytes;
			}
			$size = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Malformed images become controlled errors.
			if ( ! $size || ! in_array( $size['mime'], array( 'image/png', 'image/jpeg' ), true ) || strlen( $binary ) + strlen( $bytes ) > Files::MAX_BYTES ) {
				return Files::error( __( 'Use valid PNG/JPEG textures and keep the complete model under 20 MB.', 'alharthiweb-3d-product-viewer' ) );
			}
			$binary                             .= str_repeat( "\0", ( 4 - strlen( $binary ) % 4 ) % 4 );
			$json['images'][ $id ]['bufferView'] = count( $json['bufferViews'] );
			$json['images'][ $id ]['mimeType']   = $size['mime'];
			unset( $json['images'][ $id ]['uri'] );
			$json['bufferViews'][] = array(
				'buffer'     => 0,
				'byteOffset' => strlen( $binary ),
				'byteLength' => strlen( $bytes ),
			);
			$binary               .= $bytes;
		}
		$json['buffers'] = array( array( 'byteLength' => strlen( $binary ) ) );
		$text            = wp_json_encode( $json, JSON_UNESCAPED_SLASHES );
		if ( ! $text || strlen( $text ) > 2097152 ) {
			return Files::error( __( 'The normalized model is too complex.', 'alharthiweb-3d-product-viewer' ) );
		}
		$text   .= str_repeat( ' ', ( 4 - strlen( $text ) % 4 ) % 4 );
		$binary .= str_repeat( "\0", ( 4 - strlen( $binary ) % 4 ) % 4 );
		if ( 28 + strlen( $text ) + strlen( $binary ) > Files::MAX_BYTES ) {
			return Files::error( __( 'The complete model exceeds 20 MB.', 'alharthiweb-3d-product-viewer' ) );
		}
		return 'glTF' . pack( 'VVVV', 2, 28 + strlen( $text ) + strlen( $binary ), strlen( $text ), 0x4E4F534A ) . $text . pack( 'VV', strlen( $binary ), 0x004E4942 ) . $binary;
	}

	/**
	 * Resolve an embedded or archive-local resource without network access.
	 *
	 * @param mixed  $uri Resource URI.
	 * @param array  $files Archive data indexed by path.
	 * @param string $entry Model path in archive.
	 * @param bool   $image Whether the resource is an image.
	 * @return string|\WP_Error
	 */
	private static function resource( $uri, $files, $entry, $image ) {
		if ( ! is_string( $uri ) || strlen( $uri ) > Files::MAX_BYTES * 1.4 ) {
			return Files::error( __( 'A model resource URI is invalid.', 'alharthiweb-3d-product-viewer' ) );
		}
		if ( 0 === strpos( $uri, 'data:' ) ) {
			$types = $image ? 'image/(?:png|jpeg)' : 'application/(?:octet-stream|gltf-buffer)';
			if ( ! preg_match( '~^data:' . $types . ';base64,([A-Za-z0-9+/=]+)$~D', $uri, $match ) ) {
				return Files::error( __( 'Use base64 BIN data or PNG/JPEG textures in embedded GLTF files.', 'alharthiweb-3d-product-viewer' ) );
			}
			$bytes = base64_decode( $match[1], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- glTF standard embedded binary/image data, never executed as code.
			return false === $bytes || strlen( $bytes ) > Files::MAX_BYTES ? Files::error( __( 'An embedded resource is invalid or too large.', 'alharthiweb-3d-product-viewer' ) ) : $bytes;
		}
		$name = rawurldecode( $uri );
		if ( ! self::safe_name( $name ) ) {
			return Files::error( __( 'Remote, absolute and parent-directory resource paths are not allowed. Keep resources inside the model folder.', 'alharthiweb-3d-product-viewer' ) );
		}
		$base = dirname( $entry );
		$key  = ( '.' !== $base && '' !== $base ? $base . '/' : '' ) . $name;
		if ( ! isset( $files[ $key ] ) ) {
			return Files::error( __( 'A GLTF resource is missing. Upload a ZIP containing the .gltf file and all its BIN, PNG and JPEG resources.', 'alharthiweb-3d-product-viewer' ) );
		}
		return $files[ $key ];
	}

	/**
	 * Reject paths that could escape or ambiguously reference archive members.
	 *
	 * @param string $name Local resource path.
	 * @return bool
	 */
	private static function safe_name( $name ) {
		return '' !== $name && strlen( $name ) <= 240 && ! preg_match( '~[\\\\:\x00-\x1f?#%]|^/|(?:^|/)\.{1,2}(?:/|$)|//~', $name );
	}

	/**
	 * Read a constrained archive in memory; never extract paths to disk.
	 *
	 * @param string $path Temporary archive.
	 * @return array|\WP_Error
	 */
	private static function archive( $path ) {
		if ( ! class_exists( '\ZipArchive' ) ) {
			return Files::error( __( 'ZIP import requires PHP ZipArchive on your host. You can upload GLB or an embedded GLTF instead.', 'alharthiweb-3d-product-viewer' ) );
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $path, \ZipArchive::RDONLY ) ) {
			return Files::error( __( 'This ZIP cannot be read.', 'alharthiweb-3d-product-viewer' ) );
		}
		try {
			$entry_count = count( $zip );
			if ( $entry_count > 100 ) {
				return Files::error( __( 'Use a ZIP with at most 100 entries and 20 MB of extracted resources.', 'alharthiweb-3d-product-viewer' ) );
			}
			$files = array();
			$seen  = array();
			$total = 0;
			for ( $i = 0; $i < $entry_count; ++$i ) {
				$stat      = $zip->statIndex( $i );
				$name      = $stat['name'];
				$directory = '/' === substr( $name, -1 );
				$zip->getExternalAttributesIndex( $i, $system, $attributes );
				if ( ! self::safe_name( $name ) || isset( $seen[ strtolower( $name ) ] ) || ( ( $attributes >> 16 ) & 0170000 ) === 0120000 || ! empty( $stat['encryption_method'] ) ) {
					return Files::error( __( 'The ZIP has an unsafe, duplicate, encrypted or linked entry.', 'alharthiweb-3d-product-viewer' ) );
				}
				$seen[ strtolower( $name ) ] = true;
				if ( $directory ) {
					continue; }
				$total += $stat['size'];
				if ( $total > Files::MAX_BYTES || ! in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), array( 'gltf', 'bin', 'png', 'jpg', 'jpeg' ), true ) ) {
					return Files::error( __( 'Include only GLTF, BIN, PNG and JPEG files, with a total extracted size under 20 MB.', 'alharthiweb-3d-product-viewer' ) );
				}
				$stream = $zip->getStream( $name );
				if ( ! $stream ) {
					return Files::error( __( 'A ZIP resource cannot be read.', 'alharthiweb-3d-product-viewer' ) ); }
				$bytes = stream_get_contents( $stream, $stat['size'] + 1 );
				fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing a bounded ZipArchive stream, not a filesystem write.
				if ( false === $bytes || strlen( $bytes ) !== $stat['size'] ) {
					return Files::error( __( 'A ZIP resource has an invalid extracted length.', 'alharthiweb-3d-product-viewer' ) ); }
				$files[ $name ] = $bytes;
			}
			return $files;
		} finally {
			$zip->close();
		}
	}
}
