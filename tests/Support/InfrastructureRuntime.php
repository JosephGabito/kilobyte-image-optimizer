<?php
/**
 * Control how the WordPress adapters see the clock and canonical paths in tests.
 *
 * @package KilobyteImageOptimizer\Tests
 */

declare(strict_types=1);

namespace Kilobyte\ImageOptimizer\Tests\Support {

	final class InfrastructureRuntime {
		public static float $clock_offset = 0.0;
		public static int $wall_offset = 0;
		public static bool $windows_separators = false;
	}
}

namespace Kilobyte\ImageOptimizer\Infrastructure\WordPress {

	use Kilobyte\ImageOptimizer\Tests\Support\InfrastructureRuntime;

	/** @return int Unix time as seen by the WordPress adapters. */
	function time(): int {
		return \time() + InfrastructureRuntime::$wall_offset;
	}

	/**
	 * @param bool $as_float Whether to return seconds as a float.
	 * @return string|float
	 */
	function microtime( bool $as_float = false ) {
		return $as_float ? \microtime( true ) + InfrastructureRuntime::$clock_offset : \microtime( false );
	}

	/**
	 * @param string $path Local path to resolve.
	 * @return string|false
	 */
	function realpath( string $path ) {
		$resolved = \realpath( $path );
		return false !== $resolved && InfrastructureRuntime::$windows_separators ? str_replace( '/', '\\', $resolved ) : $resolved;
	}
}
