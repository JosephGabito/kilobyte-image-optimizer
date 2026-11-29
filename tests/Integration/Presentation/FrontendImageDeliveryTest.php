<?php
/**
 * What a visitor's browser receives for images in posts, featured images and theme templates.
 *
 * @package KilobyteImageOptimizer\Tests
 */

declare(strict_types=1);

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Tests fire WordPress core hooks the way WordPress does.
// phpcs:disable WordPressVIPMinimum.Functions.RestrictedFunctions -- Tests change files in the test uploads folder to simulate other tools.

namespace Kilobyte\ImageOptimizer\Tests\Integration\Presentation;

use Kilobyte\ImageOptimizer\Infrastructure\WordPress\WpAttachmentRepository;
use Kilobyte\ImageOptimizer\Presentation\Hooks\FrontendImageDelivery;
use Kilobyte\ImageOptimizer\Tests\Support\Images;
use Kilobyte\ImageOptimizer\Tests\Support\TestCase;

final class FrontendImageDeliveryTest extends TestCase {

	/**
	 * Changes to the uploads location made by a test.
	 *
	 * @var callable[]
	 */
	private array $upload_dir_filters = array();

	/**
	 * Symbolic links a test made in the uploads folder.
	 *
	 * @var string[]
	 */
	private array $links = array();

	public function set_up(): void {
		parent::set_up();
		$this->sign_in_as( 'administrator' );
		// The copy the plugin hooked in when it loaded remembers files for the whole PHP process.
		// Each test starts its own page views instead, so a change on disk is always seen.
		$this->remove_delivery_hooks();
	}

	public function tear_down(): void {
		// The base class empties the real uploads folder, so it must see the real location.
		foreach ( $this->upload_dir_filters as $filter ) {
			remove_filter( 'upload_dir', $filter );
		}
		// The base class cannot remove a link whose target it deleted first.
		foreach ( $this->links as $link ) {
			unlink( $link ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		parent::tear_down();
	}

	public function test_an_image_block_offers_webp_copies_at_each_width_and_keeps_the_original_as_fallback(): void {
		$id    = $this->optimized_jpeg();
		$block = $this->image_block( $id );

		$html = $this->render( $block );

		$offered = $this->offered( $html );
		$this->assertSame( array( '640w', '300w' ), array_values( $offered ) );
		foreach ( array_keys( $offered ) as $url ) {
			$this->assertSame( 'image/webp', wp_get_image_mime( $this->path_of( $url ) ) );
		}
		$this->assertMatchesRegularExpression( '~<picture><source type="image/webp" srcset="[^"]+" sizes="[^"]*640px"><img [^>]*src="' . preg_quote( (string) wp_get_attachment_url( $id ), '~' ) . '"[^>]*></picture>~', $html );
	}

	public function test_an_image_without_srcset_is_offered_one_copy(): void {
		$id  = $this->optimized_jpeg();
		$src = (string) wp_get_attachment_image_url( $id, 'thumbnail' );

		$html = $this->render( '<img src="' . $src . '" class="wp-image-' . $id . ' size-thumbnail" alt="">' );

		$offered = $this->offered( $html );
		$this->assertCount( 1, $offered );
		$this->assertSame( '', current( $offered ) );
		$this->assertSame( array( 150, 150 ), array_slice( (array) wp_getimagesize( $this->path_of( (string) key( $offered ) ) ), 0, 2 ) );
	}

	public function test_density_descriptors_are_kept_on_the_copies(): void {
		$id     = $this->optimized_jpeg();
		$medium = (string) wp_get_attachment_image_url( $id, 'medium' );
		$full   = (string) wp_get_attachment_url( $id );

		$html = $this->deliver( '<img src="' . $medium . '" srcset="' . $medium . ' 1x, ' . $full . ' 2x" class="wp-image-' . $id . '">' );

		$offered = $this->offered( $html );
		$this->assertSame( array( '1x', '2x' ), array_values( $offered ) );
		$this->assertSame( array( 300, 640 ), array_map( fn ( $url ) => wp_getimagesize( $this->path_of( $url ) )[0], array_keys( $offered ) ) );
	}

	public function test_two_srcset_entries_for_the_same_file_become_one_copy(): void {
		$id   = $this->optimized_jpeg();
		$full = (string) wp_get_attachment_url( $id );

		$html = $this->deliver( '<img src="' . $full . '" srcset="' . $full . ' 640w, ' . $full . ' 1280w" class="wp-image-' . $id . '">' );

		$this->assertSame( array( '640w' ), array_values( $this->offered( $html ) ) );
	}

	/**
	 * @dataProvider srcsets_without_a_full_set_of_copies
	 *
	 * @param string $srcset Image srcset, with {full} and {uploads} standing for the attachment URL and the uploads URL.
	 */
	public function test_an_image_is_left_alone_unless_every_srcset_entry_has_a_copy( string $srcset ): void {
		$id      = $this->optimized_jpeg();
		$full    = (string) wp_get_attachment_url( $id );
		$uploads = wp_get_upload_dir()['baseurl'];
		$img     = '<img src="' . $full . '" srcset="' . strtr(
			$srcset,
			array(
				'{full}'    => $full,
				'{uploads}' => $uploads,
			) 
		) . '" class="wp-image-' . $id . '">';

		$this->assertSame( $img, $this->deliver( $img ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function srcsets_without_a_full_set_of_copies(): array {
		return array(
			'an entry on another site'            => array( '{full} 640w, https://cdn.example.net/photo-1280.jpg 1280w' ),
			'an uploads file with no copy'        => array( '{full} 640w, {uploads}/2001/01/unrelated.jpg 1280w' ),
			'an entry with an unknown descriptor' => array( '{full} 640h' ),
		);
	}

	public function test_images_inside_pictures_scripts_templates_and_comments_are_left_alone(): void {
		$id    = $this->optimized_jpeg();
		$img   = '<img src="' . wp_get_attachment_url( $id ) . '" class="wp-image-' . $id . '" alt="">';
		$html  = "<p>{$img}</p>\n";
		$html .= "<picture><source srcset=\"/art.avif\" type=\"image/avif\">{$img}</picture>\n";
		$html .= "<script>document.write('{$img}');</script>\n";
		$html .= "<template>{$img}</template>\n";
		$html .= "<textarea>{$img}</textarea>\n";
		$html .= "<style>/* {$img} */</style>\n";
		$html .= "<!-- {$img} -->\n";
		$html .= "<div title='{$img}'>quoted</div>\n";
		$html .= "<!-- an unclosed comment {$img}";

		$delivered = $this->deliver( $html );

		$this->assertSame( 1, substr_count( $delivered, '<source type="image/webp"' ), 'Only the standalone image may get a copy.' );
		$this->assertStringStartsWith( '<p><picture><source type="image/webp" srcset="', $delivered );
		$this->assertSame( $html, preg_replace( '~<picture><source type="image/webp" srcset="[^"]+">(.*?)</picture>~', '$1', $delivered ) );
	}

	public function test_a_lightbox_image_with_a_load_handler_is_left_alone(): void {
		$id  = $this->optimized_jpeg();
		$img = '<img src="' . wp_get_attachment_url( $id ) . '" class="wp-image-' . $id . '" data-wp-on--load="actions.handleLoad">';

		$this->assertSame( $img, $this->deliver( $img ) );
	}

	public function test_sources_managed_by_the_wordpress_interactivity_api_are_left_alone(): void {
		$id  = $this->optimized_jpeg();
		$img = '<img src="' . wp_get_attachment_url( $id ) . '" class="wp-image-' . $id . '"';
		foreach ( array( 'src', 'srcset', 'sizes' ) as $attribute ) {
			$bound = $img . ' data-wp-bind--' . $attribute . '="state.image">';
			$this->assertSame( $bound, $this->deliver( $bound ) );
		}
	}

	public function test_an_image_hosted_on_another_site_is_left_alone(): void {
		$id  = $this->optimized_jpeg();
		$img = '<img src="https://other.example.net/wp-content/uploads/photo.jpg" class="wp-image-' . $id . '">';

		$this->assertSame( $img, $this->deliver( $img ) );
	}

	public function test_woocommerce_can_change_the_main_variable_product_image_without_a_stale_picture_source(): void {
		$id          = $this->optimized_jpeg();
		$selected    = $this->optimized_jpeg();
		$url         = wp_get_attachment_url( $id );
		$card        = '<img src="' . $url . '" class="wp-image-' . $id . ' wp-post-image">';
		$slide       = '<img src="' . $url . '" class="wp-image-' . $id . '" data-large_image="' . $url . '">';
		$had_product = array_key_exists( 'product', $GLOBALS );
		$old_product = $GLOBALS['product'] ?? null;
		if ( ! class_exists( 'WC_Product_Variable', false ) ) {
			class_alias( get_class( new class() {} ), 'WC_Product_Variable' );
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Simulate WooCommerce's gallery context.
		$GLOBALS['product'] = new \WC_Product_Variable();
		try {
			$this->page_view();
			$attributes = apply_filters( 'woocommerce_gallery_image_html_attachment_image_params', array( 'class' => 'wp-post-image' ), $id, 'full', true );
			$main       = wp_get_attachment_image( $id, 'full', false, $attributes );
			$this->assertStringNotContainsString( '<picture>', $main );
			$this->assertSame( $main, $this->deliver( $main ) );
			$this->assertStringContainsString( '<picture>', wp_get_attachment_image( $id, 'full', false, array( 'class' => 'wp-post-image' ) ) );
			$this->assertStringContainsString( '<picture>', $this->deliver( $card ) );

			do_action( 'woocommerce_before_template_part', 'single-product/product-image.php' );
			try {
				$override    = wp_get_attachment_image( $id, 'full', false, array( 'class' => 'wp-post-image' ) );
				$other_image = wp_get_attachment_image( $selected, 'full' );
			} finally {
				do_action( 'woocommerce_after_template_part', 'single-product/product-image.php' );
			}
			$this->assertStringNotContainsString( '<picture>', $override );
			$this->assertSame( $override, $this->deliver( $override ) );
			$this->assertStringContainsString( '<picture>', $other_image );
			$this->assertStringContainsString( '<picture>', wp_get_attachment_image( $id, 'full', false, array( 'class' => 'wp-post-image' ) ) );
			$this->assertStringContainsString( $override . '</picture>', apply_filters( 'woocommerce_available_variation', array( 'gallery_images_html' => $override ) )['gallery_images_html'] );

			$gallery     = '<div class="woocommerce-product-gallery images">' . $main . $slide . '</div>';
			$variation   = array(
				'image_id'            => $selected,
				'gallery_images_html' => $gallery,
			);
			$replacement = apply_filters( 'woocommerce_available_variation', $variation );
			$this->assertSame( 1, substr_count( $replacement['gallery_images_html'], '<picture>' ) );
			$this->assertStringContainsString( $main . '</picture>' . $slide, $replacement['gallery_images_html'] );
			$variation['gallery_images_html'] = '';
			$this->assertSame( $variation, apply_filters( 'woocommerce_available_variation', $variation ) );
			$this->assertStringContainsString( '<picture>', $this->deliver( $slide ) );
		} finally {
			if ( $had_product ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restore WooCommerce's context.
				$GLOBALS['product'] = $old_product;
			} else {
				unset( $GLOBALS['product'] );
			}
		}
		$this->assertStringContainsString( '<picture>', $this->deliver( $card ) );
	}

	public function test_a_trusted_uploads_host_can_serve_the_same_local_variants(): void {
		$id                         = $this->optimized_jpeg();
		$original                   = wp_get_attachment_url( $id );
		$base                       = 'https://media.example.net';
		$rewrite                    = static function ( array $uploads ) use ( $base ): array {
			$uploads['baseurl'] = $base . wp_parse_url( $uploads['baseurl'], PHP_URL_PATH );
			$uploads['url']     = $uploads['baseurl'] . $uploads['subdir'];
			return $uploads;
		};
		$this->upload_dir_filters[] = $rewrite;
		add_filter( 'upload_dir', $rewrite );
		$cdn_img = '<img src="' . wp_get_attachment_url( $id ) . '" class="wp-image-' . $id . '">';
		$this->assertSame( $cdn_img, $this->deliver( $cdn_img ) );

		$allow = static fn ( bool $same_host, string $url ): bool => 'media.example.net' === wp_parse_url( $url, PHP_URL_HOST );
		add_filter( 'kilobyte_io_allow_external_upload_base_url', $allow, 10, 2 );
		try {
			$this->assertStringContainsString( '<picture><source type="image/webp" srcset="' . $base . '/', $this->deliver( $cdn_img ) );
			$unmapped = '<img src="' . $original . '" class="wp-image-' . $id . '">';
			$this->assertSame( $unmapped, $this->deliver( $unmapped ) );
		} finally {
			remove_filter( 'kilobyte_io_allow_external_upload_base_url', $allow, 10 );
		}
	}

	public function test_an_image_without_an_attachment_id_is_left_alone(): void {
		$id  = $this->optimized_jpeg();
		$img = '<img src="' . wp_get_attachment_url( $id ) . '" class="photo">';

		$this->assertSame( $img, $this->deliver( $img ) );
	}

	public function test_a_mirrored_gallery_retains_the_lightbox_and_its_image_as_siblings(): void {
		if ( ! function_exists( 'block_core_gallery_render_dynamic_image' ) ) {
			$this->markTestSkipped( 'Dynamic Gallery requires WordPress 7.0 or newer.' );
		}
		$post = self::factory()->post->create();
		$id   = $this->upload( Images::jpeg( 1280, 560 ), $post );
		$this->assertRestOk( $this->optimize_on_server( $id ) );
		$this->go_to( get_permalink( $post ) );
		the_post();
		$this->use_mirrored_uploads( 'https://media.example.net/uploads' );
		$allow = static fn ( bool $allowed, string $base ): bool => 'https://media.example.net/uploads/' === $base;
		add_filter( 'kilobyte_io_allow_external_upload_base_url', $allow, 10, 2 );
		try {
			$gallery = '<!-- wp:gallery {"dynamicContent":{"source":"core/attached-media","args":{"orderBy":"title","order":"desc"}},"sizeSlug":"full","linkTo":"%s","imageCrop":%s} /-->';
			$html    = $this->render( sprintf( $gallery, 'lightbox', 'false' ) );
			$this->assertStringContainsString( 'https://media.example.net/uploads/', $html );
			$this->assertStringContainsString( 'class="lightbox-trigger"', $html );
			$this->assertStringNotContainsString( '<picture>', $html );
			$this->assertStringNotContainsString( '<picture>', $this->render( sprintf( $gallery, 'none', 'true' ) ) );
			$this->page_view();
			$this->assertStringContainsString( '<picture>', do_blocks( sprintf( $gallery, 'none', 'false' ) ), 'A template Gallery must be optimized without the_content.' );
		} finally {
			remove_filter( 'kilobyte_io_allow_external_upload_base_url', $allow, 10 );
		}
	}

	public function test_a_saved_cropped_gallery_keeps_its_image_and_caption_markup(): void {
		$id      = $this->optimized_jpeg();
		$img     = '<img class="wp-image-' . $id . '" src="' . wp_get_attachment_url( $id ) . '">';
		$gallery = '<figure class="wp-block-gallery has-nested-images is-cropped"><figure class="wp-block-image">' . $img . '<figcaption>Photo</figcaption></figure></figure>';
		$this->assertSame( $gallery, $this->deliver( $gallery ) );
		$this->assertStringStartsWith( $gallery . '<picture>', $this->deliver( $gallery . $img ) );
	}

	public function test_gallery_decoration_preserves_the_two_argument_api_and_nullable_callback(): void {
		$this->page_view();
		$render = static fn ( array $attributes, string $content ): string => $content . ( $attributes['test'] ?? '' );
		$block  = new \WP_Block_Type( 'core/gallery', array( 'render_callback' => $render ) );
		$this->assertSame( 'gallery body', $block->render( array( 'test' => ' body' ), 'gallery' ) );
		$block = new \WP_Block_Type( 'core/gallery', array( 'render_callback' => static fn () => null ) );
		$this->assertSame( '', $block->render() );
		$this->assertNull( call_user_func( $block->render_callback, array(), '', new \WP_Block( array( 'blockName' => 'core/gallery' ) ) ) );
	}

	/**
	 * @dataProvider mirrored_upload_bases
	 * @param string $base Configured uploads base.
	 * @param bool   $ssl  Whether WordPress sees HTTPS.
	 * @param string $output Expected base URL of the WebP source.
	 */
	public function test_mirrored_sources_match_after_wordpress_upgrades_the_attachment_url( string $base, bool $ssl, string $output ): void {
		$id = $this->optimized_jpeg();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve the original test environment.
		$old_https        = $_SERVER['HTTPS'] ?? null;
		$_SERVER['HTTPS'] = $ssl ? 'on' : 'off';
		$this->use_mirrored_uploads( $base );
		$allow = static fn ( bool $allowed, string $incoming ): bool => $base . '/' === $incoming;
		add_filter( 'kilobyte_io_allow_external_upload_base_url', $allow, 10, 2 );
		try {
			$this->page_view();
			foreach ( array( 'thumbnail', 'full' ) as $size ) {
				$this->assertStringContainsString( '<picture><source type="image/webp" srcset="' . $output . '/', wp_get_attachment_image( $id, $size ) );
			}
			$unmapped = '<img src="https://media.example.net/uploads-other/photo.jpg" class="wp-image-' . $id . '">';
			$this->assertSame( $unmapped, $this->deliver( $unmapped ) );
		} finally {
			remove_filter( 'kilobyte_io_allow_external_upload_base_url', $allow, 10 );
			if ( null === $old_https ) {
				unset( $_SERVER['HTTPS'] );
			} else {
				$_SERVER['HTTPS'] = $old_https;
			}
		}
	}

	/** @return array<string, array{string,bool,string}> */
	public function mirrored_upload_bases(): array {
		return array(
			'protocol relative'         => array( '//media.example.net/uploads', true, '//media.example.net/uploads' ),
			'TLS terminated by a proxy' => array( '//media.example.net/uploads', false, '//media.example.net/uploads' ),
			'http upgraded by Core'     => array( 'http://media.example.net/uploads', true, 'https://media.example.net/uploads' ),
		);
	}

	public function test_an_explicit_http_mirror_keeps_originals_when_wordpress_does_not_see_tls(): void {
		$id   = $this->optimized_jpeg();
		$base = 'http://media.example.net/uploads';
		$this->use_mirrored_uploads( $base );
		$allow = static fn ( bool $allowed, string $incoming ): bool => $base . '/' === $incoming;
		add_filter( 'kilobyte_io_allow_external_upload_base_url', $allow, 10, 2 );
		try {
			$this->assertFalse( is_ssl() );
			$this->page_view();
			foreach ( array( 'thumbnail', 'full' ) as $size ) {
				$html = wp_get_attachment_image( $id, $size );
				$this->assertStringContainsString( 'src="' . $base . '/', $html );
				$this->assertStringNotContainsString( '<picture>', $html );
			}
			$src    = (string) wp_get_attachment_image_url( $id, 'full' );
			$class  = ' class="wp-image-' . $id . '"';
			$https  = set_url_scheme( $src, 'https' );
			$images = array(
				'<img src="' . $https . '"' . $class . '>',
				'<img src="' . $src . '" srcset="' . $https . ' 640w"' . $class . '>',
				'<img src="' . substr( $src, 5 ) . '"' . $class . '>',
			);
			foreach ( $images as $img ) {
				$this->assertSame( $img, $this->deliver( $img ) );
			}
		} finally {
			remove_filter( 'kilobyte_io_allow_external_upload_base_url', $allow, 10 );
		}
	}

	public function test_a_broken_cdn_approval_callback_leaves_the_page_and_hook_stack_intact(): void {
		$id = $this->optimized_jpeg();
		$this->use_mirrored_uploads( 'https://media.example.net/uploads' );
		$hook     = 'kilobyte_io_allow_external_upload_base_url';
		$boom     = static function (): bool {
			throw new \RuntimeException( 'CDN integration failed.' );
		};
		$priority = null;
		$approve  = static function () use ( $hook, &$priority ): bool {
			$priority = $GLOBALS['wp_filter'][ $hook ]->current_priority();
			return true;
		};
		add_filter( $hook, $boom );
		add_filter( $hook, $approve, 15 );
		$previous = $GLOBALS['wp_current_filter'];
		try {
			$img = '<img src="' . wp_get_attachment_url( $id ) . '" class="wp-image-' . $id . '">';
			$this->assertSame( $img, $this->deliver( $img ) );
			$this->assertSame( $previous, $GLOBALS['wp_current_filter'] );
			$this->assertFalse( $GLOBALS['wp_filter'][ $hook ]->current_priority() );
			remove_filter( $hook, $boom );
			$this->assertStringContainsString( '<picture>', $this->deliver( $img ) );
			$this->assertSame( 15, $priority );
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the test environment even if the assertion fails.
			$GLOBALS['wp_current_filter'] = $previous;
			remove_filter( $hook, $boom );
			remove_filter( $hook, $approve, 15 );
		}
	}

	/**
	 * @dataProvider interrupted_nested_callbacks
	 * @param bool $self_removal Whether the callback removes itself before failing.
	 * @param int  $next_priority Priority reported by the remaining callback on retry.
	 */
	public function test_a_nested_filter_failure_leaves_both_dispatchers_ready_for_the_next_call( bool $self_removal, int $next_priority ): void {
		$id = $this->optimized_jpeg();
		$this->use_mirrored_uploads( 'https://media.example.net/uploads' );
		$outer    = 'kilobyte_io_allow_external_upload_base_url';
		$inner    = 'kilobyte_io_nested_mirror_test';
		$allow    = static fn (): bool => apply_filters( $inner, false );
		$boom     = null;
		$boom     = static function () use ( $inner, $self_removal, &$boom ): void {
			if ( $self_removal ) {
				remove_filter( $inner, $boom );
			}
			throw new \RuntimeException( 'Nested integration failed.' );
		};
		$priority = null;
		$approve  = static function () use ( $inner, &$priority ): bool {
			$priority = $GLOBALS['wp_filter'][ $inner ]->current_priority();
			return true;
		};
		add_filter( $outer, $allow );
		add_filter( $inner, $boom );
		add_filter( $inner, $approve, $next_priority );
		try {
			$img = '<img src="' . wp_get_attachment_url( $id ) . '" class="wp-image-' . $id . '">';
			$this->assertSame( $img, $this->deliver( $img ) );
			$this->assertFalse( doing_filter( $inner ) );
			$this->assertFalse( $GLOBALS['wp_filter'][ $inner ]->current_priority() );
			if ( ! $self_removal ) {
				remove_filter( $inner, $boom );
			} else {
				$this->assertFalse( has_filter( $inner, $boom ) );
			}
			$this->assertStringContainsString( '<picture>', $this->deliver( $img ) );
			$this->assertSame( $next_priority, $priority );
		} finally {
			remove_filter( $outer, $allow );
			remove_filter( $inner, $boom );
			remove_filter( $inner, $approve, $next_priority );
		}
	}

	/** @return array<string, array{bool,int}> */
	public function interrupted_nested_callbacks(): array {
		return array(
			'throwing callback remains registered' => array( false, 15 ),
			'throwing callback removes itself'     => array( true, 5 ),
		);
	}

	private function use_mirrored_uploads( string $base ): void {
		$rewrite                    = static function ( array $uploads ) use ( $base ): array {
			$uploads['baseurl'] = $base;
			$uploads['url']     = $base . $uploads['subdir'];
			return $uploads;
		};
		$this->upload_dir_filters[] = $rewrite;
		add_filter( 'upload_dir', $rewrite );
	}

	public function test_an_attachment_whose_address_points_away_from_uploads_is_left_alone(): void {
		$id  = $this->optimized_jpeg();
		$img = '<img src="' . wp_get_attachment_url( $id ) . '" class="wp-image-' . $id . '">';
		add_filter( 'wp_get_attachment_url', static fn () => 'https://cdn.example.net/photo.jpg' );

		$this->assertSame( $img, $this->deliver( $img ) );
	}

	public function test_an_image_without_a_copy_is_left_alone_while_other_images_have_one(): void {
		$this->optimized_jpeg();
		$plain = $this->upload( Images::jpeg( 640, 480, 'plain.jpg' ) );
		$img   = '<img src="' . wp_get_attachment_url( $plain ) . '" class="wp-image-' . $plain . '">';

		$this->assertSame( $img, $this->deliver( $img ) );
	}

	public function test_custom_theme_markup_primes_attachment_metadata_in_one_read(): void {
		global $wpdb;
		$ids  = array( $this->optimized_jpeg(), $this->upload( Images::jpeg() ), $this->upload( Images::jpeg() ) );
		$html = '';
		foreach ( $ids as $id ) {
			$html .= '<IMG src="' . wp_get_attachment_url( $id ) . '" class="wp-image-' . $id . '">';
			clean_post_cache( $id );
		}

		$reads = 0;
		$count = static function ( string $sql ) use ( &$reads, $wpdb ): string {
			if ( 0 === strpos( $sql, 'SELECT post_id, meta_key, meta_value FROM ' . $wpdb->postmeta ) ) {
				++$reads;
			}
			return $sql;
		};
		add_filter( 'query', $count );
		$delivered = $this->deliver( $html );
		remove_filter( 'query', $count );

		$this->assertCount( 1, $this->offered( $delivered ) );
		$this->assertSame( 1, $reads );
	}

	public function test_a_picture_like_custom_element_does_not_hide_its_photo(): void {
		$id    = $this->optimized_jpeg();
		$image = '<img src="' . wp_get_attachment_url( $id ) . '" class="wp-image-' . $id . '">';

		$this->assertCount( 1, $this->offered( $this->deliver( '<picture-frame>' . $image . '</picture-frame>' ) ) );
	}

	public function test_an_image_inside_an_unclosed_template_is_left_alone(): void {
		$id   = $this->optimized_jpeg();
		$html = '<template><img src="' . wp_get_attachment_url( $id ) . '" class="wp-image-' . $id . '">';

		$this->assertSame( $html, $this->deliver( $html ) );
	}

	public function test_pages_are_unchanged_while_no_image_has_a_copy(): void {
		$id    = $this->upload( Images::jpeg() );
		$block = $this->image_block( $id );

		$this->assertSame( $block, $this->deliver( $block ) );
		$this->assertSame( 'No images here.', $this->deliver( 'No images here.' ) );
	}

	public function test_images_are_left_alone_when_uploads_are_served_from_another_host(): void {
		$id  = $this->optimized_jpeg();
		$img = '<img src="' . wp_get_attachment_url( $id ) . '" class="wp-image-' . $id . '">';
		$this->change_uploads_location(
			static function ( array $dir ): array {
				$dir['baseurl'] = 'https://media.example.net/uploads';
				return $dir;
			}
		);

		$this->assertSame( $img, $this->deliver( $img ) );
	}

	public function test_nothing_is_offered_when_the_uploads_folder_cannot_be_found(): void {
		$id = $this->optimized_jpeg();
		$this->change_uploads_location(
			static function ( array $dir ): array {
				$dir['basedir'] .= '-missing';
				return $dir;
			}
		);

		$this->assertSame( array(), $this->copies( $id ) );
	}

	public function test_theme_images_and_featured_images_are_offered_the_copy_once(): void {
		$id   = $this->optimized_jpeg();
		$post = self::factory()->post->create();
		set_post_thumbnail( $post, $id );
		$this->page_view();

		$theme_image    = wp_get_attachment_image( $id, 'thumbnail' );
		$featured_image = get_the_post_thumbnail( $post, 'thumbnail' );

		$this->assertCount( 1, $this->offered( $theme_image ) );
		$this->assertSame( 1, substr_count( $featured_image, '<picture>' ) );
		$this->assertCount( 1, $this->offered( $featured_image ) );
	}

	public function test_a_featured_image_from_a_theme_filter_is_offered_the_copy(): void {
		$id   = $this->optimized_jpeg();
		$post = self::factory()->post->create();
		$img  = '<img src="' . wp_get_attachment_image_url( $id, 'thumbnail' ) . '" alt="">';
		$this->page_view();

		$html = apply_filters( 'post_thumbnail_html', $img, $post, $id, 'thumbnail', '' );

		$this->assertCount( 1, $this->offered( $html ) );
	}

	public function test_a_size_whose_copy_was_deleted_is_no_longer_offered(): void {
		$id     = $this->optimized_jpeg();
		$medium = preg_grep( '/photo-300x225\./', $this->copies( $id, 'medium' ) );
		$this->assertCount( 1, $medium );

		unlink( $this->path_of( current( $medium ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink

		$this->assertSame( array(), $this->copies( $id, 'medium' ) );
		$this->assertSame( array(), $this->copies( $id, 'full' ), 'The full size lists the medium file in its srcset.' );
		$this->assertCount( 1, $this->copies( $id, 'thumbnail' ) );
	}

	public function test_a_copy_replaced_by_a_symbolic_link_is_not_offered(): void {
		$id    = $this->optimized_jpeg();
		$thumb = $this->path_of( $this->copies( $id, 'thumbnail' )[0] );
		$moved = dirname( $thumb ) . '/moved.webp';
		rename( $thumb, $moved ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		symlink( $moved, $thumb );
		$this->links[] = $thumb;

		$this->assertSame( array(), $this->copies( $id, 'thumbnail' ) );
	}

	public function test_a_copy_is_still_offered_after_the_original_goes_missing(): void {
		$id = $this->optimized_jpeg();

		unlink( (string) get_attached_file( $id ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink

		$this->assertCount( 2, $this->copies( $id ) );
	}

	public function test_a_gif_copy_is_not_offered_once_the_original_goes_missing(): void {
		$id = $this->optimized_gif();
		$this->assertNotEmpty( $this->copies( $id, 'thumbnail' ) );

		unlink( (string) get_attached_file( $id ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink

		$this->assertSame( array(), $this->copies( $id, 'thumbnail' ) );
	}

	public function test_a_copy_is_not_offered_once_the_attachment_points_to_a_missing_file(): void {
		$id = $this->optimized_jpeg();

		update_attached_file( $id, dirname( (string) get_attached_file( $id ) ) . '/renamed.jpg' );

		$this->assertSame( array(), $this->copies( $id ) );
	}

	public function test_a_copy_is_not_offered_after_the_original_is_replaced(): void {
		$id       = $this->optimized_jpeg();
		$original = (string) get_attached_file( $id );

		copy( Images::jpeg( 640, 480, 'replacement.jpg' ), $original . '.new' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
		rename( $original . '.new', $original ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename

		$this->assertSame( array(), $this->copies( $id ) );
		$this->assertSame( array(), $this->copies( $id, 'thumbnail' ), 'Thumbnails of a replaced original are no longer trusted either.' );
	}

	public function test_a_gif_copy_is_not_offered_when_the_gif_changed_within_the_same_second(): void {
		$id = $this->optimized_gif();
		$this->assertNotEmpty( $this->copies( $id, 'thumbnail' ) );
		// Another media tool rewrote the GIF without changing its size or timestamps.
		// Only the stored checksum can show that, so the record's checksum is changed instead.
		$record                    = get_post_meta( $id, WpAttachmentRepository::META_KEY, true );
		$record['source_revision'] = explode( '|', $record['source_revision'] )[0] . '|' . hash( 'sha256', 'another gif' );
		update_post_meta( $id, WpAttachmentRepository::META_KEY, $record );

		$this->assertSame( array(), $this->copies( $id, 'thumbnail' ) );
	}

	public function test_a_regenerated_thumbnail_stops_only_its_own_copy(): void {
		$id     = $this->optimized_jpeg();
		$medium = $this->path_of( (string) wp_get_attachment_image_url( $id, 'medium' ) );

		touch( $medium, time() + 120 );

		$this->assertSame( array(), $this->copies( $id, 'medium' ) );
		$this->assertCount( 1, $this->copies( $id, 'thumbnail' ) );
	}

	public function test_a_copy_recorded_by_an_older_version_is_offered_while_the_original_is_unchanged(): void {
		$id = $this->optimized_jpeg();
		$this->make_record_legacy( $id );

		$this->assertCount( 2, $this->copies( $id ) );
	}

	public function test_a_copy_recorded_by_an_older_version_is_not_offered_after_the_original_changes_size(): void {
		$id = $this->optimized_jpeg();
		$this->make_record_legacy( $id );

		copy( Images::jpeg( 320, 240, 'smaller.jpg' ), (string) get_attached_file( $id ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy

		$this->assertSame( array(), $this->copies( $id ) );
	}

	public function test_a_copy_recorded_by_an_older_version_is_not_offered_after_the_original_is_saved_again(): void {
		$id = $this->optimized_jpeg();
		$this->make_record_legacy( $id );

		touch( (string) get_attached_file( $id ), time() + 120 );

		$this->assertSame( array(), $this->copies( $id ) );
	}

	public function test_a_copy_recorded_without_widths_is_offered_at_its_measured_width(): void {
		$id                       = $this->optimized_jpeg();
		$record                   = get_post_meta( $id, WpAttachmentRepository::META_KEY, true );
		$record['variant_widths'] = array();
		update_post_meta( $id, WpAttachmentRepository::META_KEY, $record );

		$html = $this->deliver( $this->plain_image( $id ) );

		$this->assertSame( array( '640w', '300w' ), array_values( $this->offered( $html ) ) );
	}

	public function test_a_copy_recorded_without_widths_is_not_offered_when_it_cannot_be_measured(): void {
		$id                       = $this->optimized_jpeg();
		$record                   = get_post_meta( $id, WpAttachmentRepository::META_KEY, true );
		$record['variant_widths'] = array();
		update_post_meta( $id, WpAttachmentRepository::META_KEY, $record );
		file_put_contents( $this->path_of( current( preg_grep( '/photo-300x225\./', $this->copies( $id, 'medium' ) ) ) ), 'not an image' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$this->assertSame( array(), $this->offered( $this->deliver( $this->plain_image( $id ) ) ) );
	}

	public function test_content_is_not_wrapped_in_wp_admin(): void {
		$id = $this->optimized_jpeg();
		$this->remove_delivery_hooks();
		set_current_screen( 'edit-post' );

		( new FrontendImageDelivery( new WpAttachmentRepository() ) )->register();

		$this->assertStringNotContainsString( '<picture>', apply_filters( 'the_content', $this->image_block( $id ) ) );
	}

	/**
	 * Changes where WordPress says uploads live, until the test ends.
	 *
	 * @param callable $filter `upload_dir` filter.
	 * @return void
	 */
	private function change_uploads_location( callable $filter ): void {
		$this->upload_dir_filters[] = $filter;
		add_filter( 'upload_dir', $filter );
	}

	/**
	 * Uploads a JPEG and makes its WebP copy on the server.
	 *
	 * @return int Attachment ID.
	 */
	private function optimized_jpeg(): int {
		$id = $this->upload( Images::jpeg() );
		$this->assertRestOk( $this->optimize_on_server( $id ) );
		return $id;
	}

	/**
	 * Uploads a still GIF and makes its WebP copy on the server.
	 *
	 * @return int Attachment ID.
	 */
	private function optimized_gif(): int {
		// At WordPress's default WebP quality, GD's copy of this small-palette fixture is a little larger
		// than the GIF. WordPress applies this filter when it converts formats, so it sets the quality here.
		add_filter( 'wp_editor_set_quality', static fn () => 50 );
		$id     = $this->upload( Images::still_gif() );
		$result = $this->assertRestOk( $this->optimize_on_server( $id ) );
		$this->assertFalse( $result['skipped'], 'The GIF fixture got no WebP copy: ' . wp_json_encode( $result ) );
		return $id;
	}

	/**
	 * Block editor markup for a full-size image.
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	private function image_block( int $id ): string {
		$url = wp_get_attachment_url( $id );
		return "<!-- wp:image {\"id\":{$id},\"sizeSlug\":\"full\"} -->\n<figure class=\"wp-block-image size-full\"><img src=\"{$url}\" alt=\"\" class=\"wp-image-{$id}\"/></figure>\n<!-- /wp:image -->";
	}

	/**
	 * Runs post content through the plugin's delivery alone, in a fresh page view.
	 *
	 * Other content filters are removed so the result shows exactly what the plugin changed.
	 *
	 * @param string $html Post content.
	 * @return string
	 */
	private function deliver( string $html ): string {
		remove_all_filters( 'the_content' );
		$this->page_view();
		return apply_filters( 'the_content', $html );
	}

	/**
	 * Renders post content the way a theme does, in a fresh page view.
	 *
	 * @param string $html Post content.
	 * @return string
	 */
	private function render( string $html ): string {
		$this->page_view();
		return apply_filters( 'the_content', $html );
	}

	/**
	 * The copy URLs a theme image offers, in a fresh page view.
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $size Registered image size.
	 * @return string[]
	 */
	private function copies( int $id, string $size = 'full' ): array {
		$this->page_view();
		return array_keys( $this->offered( wp_get_attachment_image( $id, $size ) ) );
	}

	/**
	 * Theme markup for an image, with its srcset, as post content would hold it.
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	private function plain_image( int $id ): string {
		$this->remove_delivery_hooks();
		return wp_get_attachment_image( $id, 'full', false, array( 'class' => "wp-image-{$id}" ) );
	}

	/**
	 * Starts a new front-end page view: delivery hooked in the way the plugin does it, with nothing remembered.
	 *
	 * @return void
	 */
	private function page_view(): void {
		$this->remove_delivery_hooks();
		( new FrontendImageDelivery( new WpAttachmentRepository() ) )->register();
	}

	/**
	 * The copies offered by the first `<picture>` source in the HTML.
	 *
	 * @param string $html Rendered HTML.
	 * @return array<string, string> Copy URL => descriptor ('' when there is none).
	 */
	private function offered( string $html ): array {
		if ( ! preg_match( '~<source type="image/webp" srcset="([^"]+)"~', $html, $match ) ) {
			return array();
		}
		$offered = array();
		foreach ( explode( ',', html_entity_decode( $match[1] ) ) as $candidate ) {
			$parts                = preg_split( '/\s+/', trim( $candidate ) );
			$offered[ $parts[0] ] = $parts[1] ?? '';
		}
		return $offered;
	}

	/**
	 * Rewrites the record as plugin versions before source fingerprints stored it.
	 *
	 * @param int $id Attachment ID.
	 * @return void
	 */
	private function make_record_legacy( int $id ): void {
		$record = get_post_meta( $id, WpAttachmentRepository::META_KEY, true );
		unset( $record['source_revision'], $record['thumbnail_stamps'] );
		update_post_meta( $id, WpAttachmentRepository::META_KEY, $record );
	}

	/**
	 * Removes the delivery hooks the plugin added when it loaded.
	 *
	 * @return void
	 */
	private function remove_delivery_hooks(): void {
		global $wp_filter;
		foreach ( array( 'the_content', 'wp_get_attachment_image', 'post_thumbnail_html', 'woocommerce_available_variation' ) as $hook ) {
			foreach ( $wp_filter[ $hook ]->callbacks ?? array() as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof FrontendImageDelivery ) {
						remove_filter( $hook, $callback['function'], $priority );
					}
				}
			}
		}
	}
}
