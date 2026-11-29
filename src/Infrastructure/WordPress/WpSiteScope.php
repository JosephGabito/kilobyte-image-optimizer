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
	private const PAGE_SIZE               = 100;

	/**
	 * Clean up the invoking site first, then any other sites on a small network.
	 * @param callable $operation  Site-level work.
	 * @param int|null $network_id Network ID, or null for the current site only.
	 * @return void
	 */
	public static function run( callable $operation, ?int $network_id = null ): void {
		$deadline = microtime( true ) + self::NETWORK_CLEANUP_SECONDS;
		$site_id  = get_current_blog_id();
		$operation();
		if ( null !== $network_id && is_multisite() ) {
			self::run_network( $operation, $network_id, $site_id, $deadline );
		}
	}

	/**
	 * Clean up the invoking site and its network, then visit other sites within the same time budget.
	 * @param callable $operation         Site-level work.
	 * @param callable $network_operation Network-level work, given the network ID.
	 * @return void
	 */
	public static function run_installation( callable $operation, callable $network_operation ): void {
		$deadline = microtime( true ) + self::NETWORK_CLEANUP_SECONDS;
		$site_id  = get_current_blog_id();
		$operation();
		if ( ! is_multisite() ) {
			return;
		}

		$current_network = (int) ( get_site( $site_id )->network_id ?? get_current_network_id() );
		$network_operation( $current_network );
		self::run_network( $operation, $current_network, $site_id, $deadline );

		$offset = 0;
		while ( microtime( true ) < $deadline ) {
			$network_ids = get_networks(
				array(
					'network__not_in'      => array( $current_network ),
					'fields'               => 'ids',
					'number'               => self::PAGE_SIZE,
					'offset'               => $offset,
					'orderby'              => 'id',
					'order'                => 'ASC',
					'update_network_cache' => false,
				)
			);
			foreach ( $network_ids as $network_id ) {
				if ( microtime( true ) >= $deadline ) {
					return;
				}
				$network_operation( (int) $network_id );
				self::run_network( $operation, (int) $network_id, $site_id, $deadline );
			}
			if ( count( $network_ids ) < self::PAGE_SIZE ) {
				return;
			}
			$offset += self::PAGE_SIZE;
		}
	}

	/**
	 * Visit the remaining sites of one small network within the shared budget.
	 * @param callable $operation       Site-level work.
	 * @param int      $network_id      Network to visit.
	 * @param int      $current_site_id Site already visited.
	 * @param float    $deadline        End of the cleanup window.
	 * @return void
	 */
	private static function run_network( callable $operation, int $network_id, int $current_site_id, float $deadline ): void {
		if ( microtime( true ) >= $deadline || wp_is_large_network( 'sites', $network_id ) ) {
			return;
		}

		$offset = 0;
		while ( microtime( true ) < $deadline ) {
			$site_ids = get_sites(
				array(
					'network_id'        => $network_id,
					'site__not_in'      => array( $current_site_id ),
					'fields'            => 'ids',
					'number'            => self::PAGE_SIZE,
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
			if ( count( $site_ids ) < self::PAGE_SIZE ) {
				return;
			}
			$offset += self::PAGE_SIZE;
		}
	}
}
