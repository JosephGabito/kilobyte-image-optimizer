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

use Kilobyte\ImageOptimizer\Infrastructure\WordPress\WpRemovedVariantQueue;
use Kilobyte\ImageOptimizer\Infrastructure\WordPress\WpSiteScope;

/**
 * Remove preferences and stop scheduled cleanup while the plugin is absent.
 *
 * @return void
 */
function kilobyte_io_uninstall(): void {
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
	WpSiteScope::run( $clean_site, 0 );
	if ( is_multisite() ) {
		delete_site_option( 'kilobyte_io_network_count_version' );
	}
}

kilobyte_io_uninstall();
