=== Kilobyte Image Optimizer – Image Compression, WebP & AVIF ===
Contributors: dunhakdis
Tags: image optimizer, image compression, compress images, webp, avif
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free image optimizer: compress images to WebP or AVIF and keep your originals. No signup, API key, or monthly quota.

== Description ==

Kilobyte is a free image optimizer for WordPress. It runs image compression in your browser or on your server, then serves the smaller WebP or AVIF copies while your original Media Library files and links stay in place. Preview the result on one photo, compress images you select or optimize images in bulk, and use Restore to serve the original again.

**Free image compression with no signup, API key, external service, or monthly quota.** The image optimizer runs in your browser or on your server, and works as an image compressor and an image converter in one plugin.

Try the [WordPress Live Preview](https://wordpress.org/plugins/kilobyte-image-optimizer/?preview=1) or the separate [browser demo](https://kilobyte.gabi.to/).

= Image optimizer features =

* **Preview before saving:** Compare image quality and file size side by side. Save a Media Library copy, or preview a local file and download the result.
* **WebP converter and AVIF converter:** Convert images to WebP or AVIF from JPEG (JPG), PNG, BMP, and still GIF, or compress images in their original format.
* **Selective image optimization:** Choose the Media Library images you want to compress.
* **Bulk image optimizer:** Run bulk image compression across your library with progress, time estimates, skip reasons, and retries.
* **Automatic image optimization:** Optimize images after WordPress saves an upload, in your browser or through scheduled tasks.
* **Restore:** Switch one image back to its original or choose **Restore all**.
* **Native WordPress tools:** Resize images, regenerate thumbnails, and optionally fill empty alt text from filenames. No upgrade banners.

WebP and AVIF support depends on your browser and host. The image optimizer leaves animated images unchanged. Copies use extra disk space.

== Installation ==

1. Install and activate **Kilobyte Image Optimizer**.
2. Open **Media > Optimization > Preview** and choose a supported photo.
3. Compare, then choose **Optimize now**. Use **Restore original** in the Media Library to undo.
4. Set **Preference**, then use **Selective optimize** or **Bulk optimize** for more images.

== Frequently Asked Questions ==

= Is Kilobyte free? Are there any limits? =

All features are free, without image or thumbnail quotas. Files must be within 24 MiB and 40 megapixels. Your host or browser may impose lower limits.

= Which image formats can I optimize? =

JPEG, PNG, BMP, still GIF, and supported WebP and AVIF files. Animated GIFs, APNGs, animated WebPs, and AVIF sequences stay unchanged. Results explain skipped files.

AVIF selection may fall back to WebP or the source format. Browser and server support determines the output; your site must also accept and read browser-made copies.

= What does my site need? =

WordPress 6.6+, PHP 7.4+, and GD or Imagick supporting your formats, even for browser-made copies. No extra compression binaries or `exec()` are required.

Check **Tools > Site Health > Info > Media Handling** for format support.

= Where does image compression happen? =

In browser Canvas and a Web Worker when supported, or in WordPress's server image editor. Thumbnail copies use the server editor.

Local Preview files stay on your device. Library images are fetched from your media URLs, possibly through a CDN, and copies are saved to WordPress.

= Can I check quality before optimizing? =

Yes. Compression can change quality; compare it in **Preview**. By default, copies no smaller than the source are skipped.

Preview settings affect that image; **Preference** controls bulk and future uploads. **Optimize with site settings** may produce a different format or quality if the preview cannot be saved.

= Will every image on my site use an optimized copy? =

No. Supported output uses `<picture>` with original fallback. Existing `<picture>` markup, CSS backgrounds, and unsupported widgets stay unchanged. Responsive images retain originals if any size lacks a suitable copy.

Supported WordPress Image and uncropped Gallery blocks can use copies. Cropped galleries and native lightbox images retain their originals.

Classic WooCommerce variation galleries keep the original main image when it changes in place. Supported output replacing the whole gallery can use copies.

= How much does Kilobyte reduce image file size? =

It depends on the photo, the format, and the quality you choose; check one image in **Preview**. The savings numbers compare main images with their copies, excluding thumbnails. This estimates transfer savings, not freed disk space or measured page speed.

= Can I close the tab during bulk optimization? =

Keep the tab open. Continue stopped runs or retry failures later. Background upload jobs use WordPress scheduling. For overdue uploads, use **Optimize now** or ask your host to check scheduling.

= Does Kilobyte work with a CDN or offloaded media? =

A cache can serve originals and copies at separate site URLs. Other uploads hostnames need developer opt-in and must mirror local files, including copies. Remote-only media and independent URL rewrites keep their existing output.

External HTTP uploads URLs stay unchanged if WordPress does not detect HTTPS. HTTPS and scheme-relative URLs can serve copies behind a TLS proxy.

= How does Restore work with cached pages? =

Restore switches new page output to verified originals. Retired copies remain for at least 24 hours. Clear widget, page, and CDN caches, or extend retention beyond their full lifetime, including stale serving windows.

Scheduled cleanup removes eligible copies after file checks pass. Inconclusive checks preserve them. Automatic retirement cleanup is disabled on multisite.

= What happens when I uninstall Kilobyte? =

New page output uses originals. Copies and recovery records remain for caches. Preferences and scheduled work are removed within a time limit; large networks are not traversed.

For single-site cleanup, use **Restore all** and keep Kilobyte active. Pending cleanup can resume after reinstalling and checking references. Large libraries may defer cleanup. Legacy backups are preserved.

= Can I use WP-CLI or connect an AI assistant? =

WP-CLI includes `wp kilobyte optimize` (100 images by default; change with `--limit`), `wp kilobyte restore`, and `wp kilobyte stats`.

On WordPress 6.9+, seven [WordPress Abilities](https://developer.wordpress.org/apis/abilities-api/) expose stats, queues, settings, optimization, Restore, and thumbnail regeneration.

AI assistants need a compatible integration. Operations check permissions and run on your server. External services may have accounts or limits.

= Where are the source and developer settings? =

Source: [GitHub](https://github.com/JosephGabito/kilobyte-image-optimizer). Build `src-js/` with Node.js 24.15+ (24.x), `npm ci`, and `npm run build`. Output: `build/`.

`kilobyte_io_variant_changed` passes the attachment ID for cache integrations.

`kilobyte_io_allow_external_upload_base_url` receives `false` and the uploads base URL. Return `true` only for the exact base mirroring local files and copies.

`kilobyte_io_retired_variant_retention` receives seconds and attachment ID, with a 24-hour minimum. It applies when copies are retired.

== Screenshots ==

1. Preview: compare quality and file size before saving.
2. Selective optimize: choose Media Library photos.
3. Bulk optimize: progress, estimated transfer savings, and Restore all.
4. Preference: format, quality, dimensions, alt text, and decoding hints.
5. Attachment details: original file, savings, and Restore original.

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
