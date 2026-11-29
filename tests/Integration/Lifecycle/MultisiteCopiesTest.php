<?php
/**
 * On multisite, Kilobyte keeps copies on disk instead of cleaning them up.
 *
 * Run with WP_MULTISITE=1. As a single site these tests are skipped.
 *
 * @package KilobyteImageOptimizer\Tests
 */

declare(strict_types=1);

namespace Kilobyte\ImageOptimizer\Tests\Integration\Lifecycle;

use Kilobyte\ImageOptimizer\Infrastructure\WordPress\WpAttachmentRepository;
use Kilobyte\ImageOptimizer\Infrastructure\WordPress\WpVariantRetirement;
use Kilobyte\ImageOptimizer\Tests\Support\Images;

require_once __DIR__ . '/LifecycleTestCase.php';

final class MultisiteCopiesTest extends LifecycleTestCase {

	public function set_up(): void {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'These tests describe multisite behaviour.' );
		}
	}

	public function test_restoring_keeps_the_copies_on_disk(): void {
		$id     = $this->optimized_jpeg();
		$copies = $this->copies_on_disk( $id );

		$restored = $this->assertRestOk( $this->restore( $id ) );
		$this->run_cleanup_cron();

		$this->assertTrue( $restored['copy_retained'] );
		$this->assertNotEmpty( $copies );
		$this->assertFilesExist( $copies );
		$this->assertFalse( wp_next_scheduled( WpVariantRetirement::EVENT ), 'Multisite must not keep an hourly cleanup scheduled.' );
	}

	public function test_deleting_an_optimized_image_leaves_its_copies_on_disk(): void {
		$id     = $this->optimized_jpeg();
		$copies = $this->copies_on_disk( $id );

		$this->assertNotFalse( wp_delete_attachment( $id, true ) );
		$this->make_cleanup_batches_due();
		$this->run_cleanup_cron();

		$this->assertNotEmpty( $copies );
		$this->assertFilesExist( $copies );
	}

	public function test_only_the_upload_owner_can_resolve_a_file_in_a_nested_site_directory(): void {
		$repository = new WpAttachmentRepository();
		$primary = $this->upload( Images::jpeg() );
		$primary_file = realpath( (string) get_attached_file( $primary ) );
		$site = (int) self::factory()->blog->create();
		switch_to_blog( $site );
		try {
			$photo = $this->upload( Images::jpeg() );
			$photo_file = realpath( (string) get_attached_file( $photo ) );
			$this->assertSame( $photo_file, $repository->resolve_safe_upload_file( $photo_file ) );
			$this->assertNull( $repository->resolve_safe_upload_file( $primary_file ) );
		} finally {
			restore_current_blog();
		}

		$this->assertSame( $primary_file, $repository->resolve_safe_upload_file( $primary_file ) );
		$this->assertNull( $repository->resolve_safe_upload_file( $photo_file ) );
	}
}
