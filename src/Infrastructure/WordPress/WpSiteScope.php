<?php
/**
 * Apply plugin lifecycle changes within each affected site's context.
 * @package KilobyteImageOptimizer
 */

declare(strict_types=1);

namespace Kilobyte\ImageOptimizer\Infrastructure\WordPress;

/** Keeps network plugin operations scoped to the owning site's options and cron. */
final class WpSiteScope {

	private const NETWORK_CLEANUP_SECONDS = 5;

	/**
	 * Visit the current site, or clean up a small network within a time budget.
	 * @param callable $operation  Site-level work.
	 * @param int|null $network_id Network ID, zero for all networks, or null for the current site.
	 * @return void
	 */
	public static function run( callable $operation, ?int $network_id = null ): void {
		if ( null === $network_id || ! is_multisite() || wp_is_large_network( 'sites', $network_id ) ) {
			$operation();
			return;
		}

		$deadline = microtime( true ) + self::NETWORK_CLEANUP_SECONDS;
		$offset   = 0;
		do {
			$site_ids = get_sites(
				array(
					'network_id'        => $network_id,
					'fields'            => 'ids',
					'number'            => 100,
					'offset'            => $offset,
					'orderby'           => 'id',
					'order'             => 'ASC',
					'update_site_cache' => false,
				)
			);
			foreach ( $site_ids as $site_id ) {
				if ( microtime( true ) >= $deadline ) {
					return;
				}
				switch_to_blog( (int) $site_id );
				try {
					$operation();
				} finally {
					restore_current_blog();
				}
			}
			$count   = count( $site_ids );
			$offset += $count;
		} while ( 100 === $count && microtime( true ) < $deadline );
	}
}
