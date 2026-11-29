<?php
/**
 * Direct filesystem adapter for paths already known to be local.
 *
 * @package KilobyteImageOptimizer
 */

declare(strict_types=1);

namespace Kilobyte\ImageOptimizer\Infrastructure\WordPress;

use WP_Filesystem_Direct;

/**
 * Uses the permissions of the upload path rather than the core directory.
 */
final class WpLocalFilesystem {

	/**
	 * @return WP_Filesystem_Direct
	 */
	public static function get(): WP_Filesystem_Direct {
		static $filesystem;
		if ( ! $filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			$filesystem = new WP_Filesystem_Direct( null );
		}

		return $filesystem;
	}

	/**
	 * Resolve an existing path with WordPress's forward-slash separators.
	 *
	 * @param string $path Local file or directory.
	 * @return string|null Canonical path, or null when it could not be resolved.
	 */
	public static function canonical_path( string $path ): ?string {
		$resolved = realpath( $path );
		// In a Unix path, a backslash belongs to the filename itself.
		if ( false === $resolved || ( '/' === $resolved[0] && false !== strpos( $resolved, '\\' ) ) ) {
			return null;
		}
		return wp_normalize_path( $resolved );
	}
}
