=== Kilobyte Image Optimizer ===
Contributors: dunhakdis
Tags: compress-images, optimize-images, webp, avif
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Compress images and serve smaller WebP or AVIF copies. Keep your original Media Library files and links.

== Description ==

**Smaller WebP and AVIF images. Your originals stay.**

Kilobyte compresses your WordPress images in your browser or on your server. Visitors receive smaller WebP or AVIF copies where supported, and your original Media Library files and links stay intact.

**No signup, API key, or monthly quota.** Convert JPEG, PNG, BMP, and still GIF images locally. Try the [browser demo](https://kilobyte.gabi.to/) to see how compression changes a photo.

= Features =

* **Visual Preview:** Compare original photos against WebP and AVIF quality and file size side by side before saving, or preview any local image from your computer.
* **Selective and bulk optimization:** Choose individual Media Library images or process the library in bulk with progress, time estimates, and retries.
* **Automatic optimization on upload:** Convert new images in your browser or with WordPress background tasks.
* **Restore in one click:** Use **Restore** or **Restore all** from the native WordPress interface. Animated GIF, WebP, AVIF, and PNG files keep their animation.
* **WordPress Power Tools:** Resize dimensions, regenerate thumbnails, auto-fill empty alt text, WP-CLI commands, Multisite support, and WordPress 6.9+ [Abilities API](https://developer.wordpress.org/apis/abilities-api/) for AI assistants and MCP.

= Compatibility =

Themes and plugins that use standard WordPress attachment markup can use optimized copies. Images whose markup needs to stay intact keep their originals. Tested on WordPress 7.1.5 with these plugins and image features.

* **WooCommerce 11.3.1** worked with product photos, variation switching, galleries, and lightboxes. Classic galleries keep the original when WooCommerce switches the main image in place. A variation that replaces the whole gallery can use an optimized main photo.
* **Elementor 4.4.2** Image and Basic Gallery served responsive WebP copies and kept their lightboxes working. Atomic Image and the lazy Image Carousel kept their original output.
* **FooGallery 3.1.1** kept lazy loading and its lightbox working with original images.
* **WordPress Image blocks and uncropped Gallery blocks** served responsive WebP copies when the image markup allowed it. Cropped galleries and images with the native lightbox kept their originals.

= CDN and page caching =

Tested behind a local caching reverse proxy with JPEG, WebP, and AVIF. Originals and optimized copies use separate URLs. A developer can enable a separate CDN hostname when it mirrors the local uploads directory, including the optimized copies.

Kilobyte keeps the original markup when a separate uploads hostname is configured with an HTTP URL and WordPress does not detect HTTPS. HTTPS and scheme-relative uploads URLs can serve copies behind a TLS proxy.

After Restore, cached pages can still point to an optimized copy. Clear affected widget, page, and CDN caches or extend copy retention to cover how long old markup can stay cached.

== Installation ==

1. Install and activate **Kilobyte Image Optimizer**.
2. Open **Media > Optimization > Preview** and choose a supported photo.
3. Compare the result, adjust quality if needed, and choose **Optimize now**.
4. Set **Preference** for bulk and future uploads. Use **Selective optimize** or **Bulk optimize** to process more images.

== Frequently Asked Questions ==

= Is Kilobyte really free and unlimited? =

Yes. All features are included, with no compression subscription, monthly image allowance, or per-thumbnail quota. Unlimited refers to image count: individual files must be within 24 MiB and 40 megapixels. Your host or browser may impose lower limits.

= Where are my images processed? =

Browser compression uses Canvas and a Web Worker when supported. WordPress's image editor handles server compression and thumbnail copies.

Local files in **Preview** stay on your device. Media Library images are fetched from your configured media URLs, possibly through a CDN, and optimized copies are saved to WordPress. No external compression service is used.

= What does my site need? =

WordPress 6.6+, PHP 7.4+, and a working WordPress image editor (**GD** or **Imagick**) for saving Media Library copies, server compression, and thumbnail regeneration. Browser compression requires no `exec()` and no extra server binaries such as `gifsicle`, `jpegtran`, or `optipng`. The optional **EXIF** extension helps read camera metadata.

Check **Tools > Site Health > Info > Media Handling** for your editor and supported formats.

= Which images can I optimize? =

JPEG, PNG, BMP, still GIF, and supported WebP and AVIF files. Animated GIFs, APNGs, animated WebPs, and AVIF sequences stay unchanged. Unsupported, unreadable, or oversized files may be skipped; results explain why.

= What if AVIF is not supported? =

Kilobyte can fall back to WebP or use your site's image editor, which may retain the source format. Selecting AVIF does not guarantee AVIF output; support depends on your browser, host, and site settings.

= Will compression affect image quality? =

It can. Compare the result in **Preview**; savings vary by image, format, quality, and dimensions. Preview settings apply to that image, while **Preference** controls bulk and future uploads.

If WordPress cannot save the preview, **Optimize with site settings** may produce a different format or quality.

= Will my original files or image links change? =

Original files and URLs stay in place. Supported post, attachment, and featured images use copies through `<picture>`, with original fallback.

Existing `<picture>` markup and CSS backgrounds stay as they are. Kilobyte serves copies for standard WordPress attachment output when matching variants are available. Some galleries and image widgets keep their original output so they can manage the images themselves. Copies use additional disk space.

= What do the savings numbers mean? =

They compare original main image files with optimized copies, excluding thumbnails. This estimates potential transfer savings; it does not measure freed disk space or page speed.

= Does Kilobyte work with a CDN or offloaded media? =

Kilobyte works with a cache in front of the site's normal URLs. A separate uploads hostname requires the developer opt-in described below. Remote-only media and independent URL rewrites keep their existing output. Browser jobs can use server fallback when the file remains on your site.

= Do I need to keep the browser tab open? =

Yes, for browser bulk jobs. Stopped runs can be continued and failed images retried. Background upload optimization relies on WordPress scheduled tasks.

For a queued upload, choose **Optimize now** in the Media Library. Ask your host to check scheduled tasks if jobs remain overdue.

= How does restore work with cached pages? =

Restore switches new page output to verified originals. Copies retired by Restore or replaced with another optimization remain for at least 24 hours. Clear affected widget, page, and CDN caches after changing an image, or extend retention to cover how long old markup can survive across all cache layers, including stale serving windows. The retention setting applies when copies are retired. Deleting the Media Library attachment follows WordPress's normal deletion behavior.

Single-site cleanup removes eligible copies in background batches after file checks pass. Inconclusive checks leave copies in place. Automatic retirement cleanup is disabled on multisite. Legacy original backups are preserved; after archiving them, `wp kilobyte purge-backups` clears their old records.

= What happens when I uninstall Kilobyte? =

New pages use original Media Library files. Generated copies and recovery records stay in place for cached pages. Uninstall clears preferences and scheduled work on single sites and small networks. Large networks clean up only the current site during uninstall, and other network cleanups may end early to avoid a request timeout.

For cleanup on a single-site install, use **Restore all** and keep Kilobyte active while scheduled tasks remove eligible copies. Pending cleanup resumes after reinstalling and verifying file references. Very large libraries may defer cleanup and recheck daily.

= Can I connect an AI assistant or MCP server? =

Yes. On WordPress 6.9+, connect your assistant through the official [WordPress MCP Adapter](https://wordpress.org/plugins/mcp-adapter/), [Uncanny Automator MCP](https://wordpress.org/plugins/uncanny-automator/), or any integration that supports the [WordPress Abilities API](https://developer.wordpress.org/apis/abilities-api/).

Your assistant can check savings, find queued images, read or update preferences, optimize or restore individual images, and regenerate thumbnails—for example: *"Show me my image optimization stats"* or *"Optimize this image and show me the result."* Kilobyte runs compression on your WordPress server and checks the connected user's permissions. AI and MCP services may have separate accounts or usage limits.

= What developer tools (WP-CLI, Abilities, hooks, source) are included? =

Source code and issue tracking live on [GitHub](https://github.com/JosephGabito/kilobyte-image-optimizer).

* **WP-CLI:** `wp kilobyte optimize` defaults to 100 images per run (`--limit` to change), plus `wp kilobyte restore`, `wp kilobyte stats` (`--reconcile` optional), and `wp kilobyte purge-backups`.
* **WordPress Abilities:** `kilobyte/get-stats`, `kilobyte/get-queue`, `kilobyte/get-settings`, `kilobyte/update-settings`, `kilobyte/optimize-image`, `kilobyte/restore-image`, and `kilobyte/regenerate-thumbnails`. Abilities define JSON schemas and permission checks and operate on one attachment at a time.
* **Hooks:** `kilobyte_io_settings`, `kilobyte_io_should_optimize`, `kilobyte_io_after_optimize`, `kilobyte_io_variant_filename`, and `kilobyte_io_variant_changed` (passes the attachment ID for cache integrations).
* **Uploads on a CDN:** `kilobyte_io_allow_external_upload_base_url` receives `false` and the configured uploads URL with a trailing slash. Return `true` only for the exact public base that mirrors your local uploads. For example, `add_filter( 'kilobyte_io_allow_external_upload_base_url', static fn ( $allow, $base ) => 'https://media.example.com/wp-content/uploads/' === $base, 10, 2 );`
* **Retired copy retention:** `kilobyte_io_retired_variant_retention` receives the default seconds and the attachment ID. The minimum is 24 hours. For example, `add_filter( 'kilobyte_io_retired_variant_retention', static fn () => 3 * DAY_IN_SECONDS );` retains newly retired copies for three days.
* **Build from source:** Build the JavaScript and TypeScript in `src-js/` with Node.js 24.15+ (24.x). Run `npm ci` and `npm run build` in the plugin directory; compiled scripts and dependency manifests are written to `build/`.

== Screenshots ==

1. Preview: compare your original and optimized image, check file sizes, and choose Optimize now.
2. Selective optimize: choose the Media Library photos you want to process.
3. Bulk optimize: progress, results, estimated transfer savings, copyable summary, thumbnails, and Restore all.
4. Preference: format, quality, dimensions, filename-based alt text, and decoding hints.
5. Attachment details: original file, optimization savings, and Restore original.

== Changelog ==

= 1.2.0 =

* Fixed image switching in classic WooCommerce variation galleries, including theme overrides. Improved compatibility with cropped WordPress galleries and the native lightbox.
* Added opt-in support for CDN hostnames that mirror local uploads. Preserved original images when an HTTP mirror could cause a broken thumbnail behind a TLS proxy.
* Added a filter to keep retired optimized copies available for longer when pages are cached.

= 1.1.1 =

* Improved Multisite lifecycle reliability: network activation avoids walking subsites, deactivation and uninstall clean up the invoking site first and enforce time budgets per network, and Network Admin action links appear only when network-active.
* Improved Media Library reliability: enforced per-site upload containment on Multisite, normalized canonical paths on Windows and symlinked upload directories, staged thumbnail writes safely, and handled read-only upload folders without PHP warnings.
* Improved frontend and admin performance: batched cold attachment metadata lookups with ReDoS-safe image parsing, cached supported library totals with coalesced shutdown invalidation, and kept WP-CLI `--limit` scans bounded.
* Enforced WordPress user capability and per-attachment ownership checks when running WP-CLI with `--user`.
* Improved admin screen usability on narrow or slow connections with REST timeouts, retry handling, stale-totals protection, responsive preview/stats grids, and keyboard focus management.

= 1.1.0 =

* Added WordPress Abilities API support on WordPress 6.9 and newer. AI assistants and MCP servers can read optimization stats, list the images still waiting, read and update settings, optimize or restore an image, and regenerate thumbnails. Every ability checks the user's WordPress permissions.

= 1.0.1 =

* Fixed server-side optimization and thumbnail generation ignoring the quality preference when converting formats.
* Fixed Delete backups failing when legacy backup directories use numeric year or month names (such as `2024/01`).
* Fixed failed legacy backup restores leaving behind an uncleaned full-size copy when `_wp_attached_file` cannot be saved.
* Fixed failed attachment deletions holding image and stats locks for the rest of the request.
* Fixed auto alt text keeping a trailing `1` when WordPress appends `-1` to filenames ending in dimensions or `-scaled`.

= 1.0.0 =

* Initial release with image previews, browser compression, server fallback, bulk optimization, restore, and thumbnail regeneration.
