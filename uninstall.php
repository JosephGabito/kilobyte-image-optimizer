<?php
/**
 * Uninstall cleanup for Kilobyte Image Optimizer.
 *
 * @package KilobyteImageOptimizer
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Infrastructure/WordPress/WpRemovedVariantQueue.php';
require_once __DIR__ . '/src/Infrastructure/WordPress/WpSiteScope.php';

use Kilobyte\ImageOptimizer\Infrastructure\WordPress\WpAttachmentRepository;
use Kilobyte\ImageOptimizer\Infrastructure\WordPress\WpRemovedVariantQueue;
use Kilobyte\ImageOptimizer\Infrastructure\WordPress\WpSiteScope;

/**
 * Remove preferences and stop scheduled cleanup while the plugin is absent.
 *
 * @return void
 */
function kilobyte_io_uninstall(): void {
	// A count invalidation queued earlier in this request must not recreate the options.
	remove_action( 'shutdown', array( WpAttachmentRepository::class, 'flush_library_counts' ), PHP_INT_MAX );

	$clean_site = static function (): void {
		// Keep the state needed by retained optimization records and their files.
		try {
			WpRemovedVariantQueue::retain_legacy_events( null, true );
			wp_unschedule_hook( 'kilobyte_io_clean_retired_variants' );
			wp_unschedule_hook( 'kilobyte_io_optimize_pending_uploads' );
		} catch ( \Throwable $error ) {
			// Stored work can be retried after reinstalling if scheduling is unavailable.
			return;
		} finally {
			delete_option( 'kilobyte_io_resume_cleanup' );
			delete_option( 'kilobyte_io_settings' );
			delete_transient( 'kilobyte_io_library_count' );
			delete_option( 'kilobyte_io_library_count_version' );
		}
	};

	// Try cleanup across the installation within the network time budget.
	WpSiteScope::run_installation(
		$clean_site,
		static function ( int $network_id ): void {
			delete_network_option( $network_id, 'kilobyte_io_network_count_version' );
		}
	);
}

kilobyte_io_uninstall();
