<?php
/**
 * Activating and deactivating the plugin for every site of a multisite network.
 *
 * These tests run only when the suite runs as multisite (WP_MULTISITE=1).
 *
 * @package KilobyteImageOptimizer\Tests
 */

declare(strict_types=1);

namespace Kilobyte\ImageOptimizer\Tests\Integration\Uploads;

use Kilobyte\ImageOptimizer\Presentation\Hooks\AutomaticUploadOptimization;
use Kilobyte\ImageOptimizer\Tests\Support\Images;
use Kilobyte\ImageOptimizer\Tests\Support\InfrastructureRuntime;

require_once __DIR__ . '/UploadTestCase.php';

final class NetworkLifecycleTest extends UploadTestCase {

	/**
	 * A second site in the network.
	 *
	 * @var int
	 */
	private int $other_site;

	public function set_up(): void {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Network activation needs a multisite run (WP_MULTISITE=1).' );
		}
		$this->other_site = (int) self::factory()->blog->create();
	}

	public function test_network_activation_restarts_the_current_site_and_subsites_resume_on_visit(): void {
		$this->queue_an_upload_and_lose_the_worker( get_current_blog_id() );
		$this->queue_an_upload_and_lose_the_worker( $this->other_site );

		$switches = 0;
		$observe  = static function () use ( &$switches ): void {
			++$switches;
		};
		add_action( 'switch_blog', $observe );
		kilobyte_io_activate( true );
		remove_action( 'switch_blog', $observe );

		$this->assertSame( 0, $switches, 'Activation must not iterate over subsites.' );
		$this->assertNotNull( $this->seconds_until_worker_runs(), 'The main site must get its worker back.' );
		switch_to_blog( $this->other_site );
		try {
			$this->assertNull( $this->seconds_until_worker_runs() );
			// Core also uses admin_init to send headers. Run the plugin's callback only.
			$recover = array( AutomaticUploadOptimization::class, 'resume_if_needed' );
			$this->assertSame( 10, has_action( 'admin_init', $recover ) );
			call_user_func( $recover );
			$scheduled = $this->seconds_until_worker_runs();
		} finally {
			restore_current_blog();
		}
		$this->assertNotNull( $scheduled, 'The second site must get its worker back on its own admin visit.' );
	}

	public function test_network_deactivation_stops_the_worker_on_every_site(): void {
		$this->upload( Images::jpeg() );
		switch_to_blog( $this->other_site );
		$this->upload( Images::jpeg() );
		restore_current_blog();

		kilobyte_io_deactivate( true );

		$this->assertNull( $this->seconds_until_worker_runs() );
		switch_to_blog( $this->other_site );
		$scheduled = $this->seconds_until_worker_runs();
		restore_current_blog();
		$this->assertNull( $scheduled );
	}

	public function test_large_network_deactivation_does_not_visit_subsites(): void {
		$this->upload( Images::jpeg() );
		switch_to_blog( $this->other_site );
		$this->upload( Images::jpeg() );
		restore_current_blog();

		add_filter( 'wp_is_large_network', '__return_true' );
		kilobyte_io_deactivate( true );
		remove_filter( 'wp_is_large_network', '__return_true' );

		$this->assertNull( $this->seconds_until_worker_runs() );
		switch_to_blog( $this->other_site );
		$scheduled = $this->seconds_until_worker_runs();
		restore_current_blog();
		$this->assertNotNull( $scheduled, 'The large-network path must leave remote site state alone.' );
	}

	public function test_network_deactivation_cleans_the_invoking_site_even_if_the_site_lookup_uses_the_budget(): void {
		switch_to_blog( $this->other_site );
		$expire_budget = static function ( $sites ) {
			InfrastructureRuntime::$clock_offset = 6.0;
			return $sites;
		};
		try {
			$this->upload( Images::jpeg() );
			$this->assertNotNull( $this->seconds_until_worker_runs() );
			add_filter( 'sites_pre_query', $expire_budget );
			kilobyte_io_deactivate( true );
			$this->assertSame( 6.0, InfrastructureRuntime::$clock_offset );
			$this->assertSame( $this->other_site, get_current_blog_id() );
			$this->assertNull( $this->seconds_until_worker_runs() );
		} finally {
			remove_filter( 'sites_pre_query', $expire_budget );
			InfrastructureRuntime::$clock_offset = 0.0;
			restore_current_blog();
		}
	}

	/**
	 * Uploads an image on a site, then drops its worker event as a cron reset would.
	 *
	 * @param int $site Site ID.
	 * @return void
	 */
	private function queue_an_upload_and_lose_the_worker( int $site ): void {
		switch_to_blog( $site );
		$this->upload( Images::jpeg() );
		wp_unschedule_hook( AutomaticUploadOptimization::EVENT );
		$this->assertNull( $this->seconds_until_worker_runs() );
		restore_current_blog();
	}
}
