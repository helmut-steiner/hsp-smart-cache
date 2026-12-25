# HSP Smart Cache

Page caching, HTML/CSS/JS minification, CDN rewriting, and file-based object caching for WordPress.

## Features

- Page caching with TTL
- Optional caching for logged-in users
- HTML/CSS/JS minification
- CDN URL rewriting for static assets
- File-based persistent object cache (drop-in)
- One-click cache purge
- Built-in cache tests from the settings screen

## Requirements

- WordPress 7.1.3+
- PHP 8.4+ (PHP 8.5 is also supported)

Install the latest maintenance/security patches for WordPress and your chosen PHP branch. The declared PHP minimum identifies the supported branch; it does not replace ongoing patch updates. This baseline was reviewed on 2026-10-28 using the [WordPress release archive](https://wordpress.org/download/releases/) and [PHP support schedule](https://www.php.net/supported-versions.php).

## Installation

1. Copy the `hsp-smart-cache` folder into `wp-content/plugins/`.
2. Activate **HSP Smart Cache** in WordPress.
3. Go to **Settings → HSP Smart Cache** to configure features.

## Usage

- Open **Settings → HSP Smart Cache**. The **Cache** tab contains cache status, rebuild results, and page/browser/object-cache settings. **Optimization** contains frontend optimizations and CDN settings, **Maintenance** contains database tools and backups, and **Advanced** contains diagnostics and compatibility controls.
- Tab changes preserve unsaved edits. **Save all settings** saves settings from every tab.
- Use **Clear All Caches** to purge.
- Use **Run Cache Tests** under **Advanced** to validate cache routines and permissions.
- Use **Rebuild all public page caches** to rebuild anonymous sitemap pages in the background. Leave **Sitemap URL** empty to discover sitemaps from `robots.txt` with the WordPress index as a fallback. Enter an explicit sitemap URL to override discovery. Progress, verified results, and retry are available in the toolbar notice and settings report; admin and settings pages remain uncached.

## Tagged Releases

Push a stable version tag such as `v0.12.0` after updating the plugin header, `HSPSC_VERSION`, readme stable tag, and matching `## 0.12.0` changelog section. The tag must point to the commit containing those updates and the release workflow.

The release workflow runs the PHP 8.4/8.5 checks, validates matching version metadata, packages only runtime files, and publishes a GitHub Release. Its message is exactly the matching `CHANGELOG.md` bullet list; older entries and the Unreleased section are excluded. A manual rerun can select the same tag. Invalid tags, missing notes, and failed checks prevent publication.

## Documentation

- [Option Reference](docs/options.md) documents every stored plugin option, default value, input type, and maintenance action.

## PHPUnit Tests

Local via wp-env:

1. Run `npm install`.
2. Run `npm run wp-env:start`.
3. Run `npm run wp-env:tests`.

CI runs PHPUnit via GitHub Actions.

For the additional network test, use a disposable WordPress PHPUnit database and run `WP_MULTISITE=1 vendor/bin/phpunit -c phpunit.xml.dist tests/MultisiteObjectCacheTest.php`. This test creates a second site and temporarily installs the plugin's own drop-in.

WPML/WCML, Independent Analytics, Slim SEO, and WebP Express regressions use API fixtures and require no additional plugins, private ZIP files, or license keys in local PHPUnit or CI runs. Optional live integration checks run separately on a local development installation, with tested versions and configurations reported separately.

Compatibility source review covered the supplied Independent Analytics Pro 2.14.10 and Slim SEO Pro 1.11.2 archives, and official WebP Express 0.25.16 source. Fixtures cover the relevant tracking, metadata, and image-representation contracts. Source review and fixtures do not establish live premium-feature validation or certification, and do not bypass license activation.

Local HTTP validation used WPML 5.2.0, String Translation 5.2.0, WCML 5.7.0, and WooCommerce 11.2.1. EN/DE public pages returned the correct content and reached cache hits in directory, query-parameter, and language-domain modes. Translated cart/checkout/account pages and cookie-based or cookie-free multicurrency requests bypassed caching; string translation updates/removals invalidated cached pages. See the [WPML option reference](docs/options.md#wpml) for the tested scope and limits.

## Notes

- Logged-in caching is **disabled by default**. When enabled, eligible frontend HTML is isolated by user and login session in guarded PHP files under `wp-content/cache/hspsc/pages/private/`. WordPress admin and settings pages, login, REST, AJAX, cron, builder, and other private requests always bypass page caching.
- The object cache drop-in is installed/removed automatically when toggled.
- WooCommerce/FluentCart session and currency requests, configured private commerce pages, and recognized dynamic contexts bypass shared page caching. Stock and price changes invalidate cached catalog output.
- Optional WPML integration isolates language variants for directory, domain, and query-parameter URLs, excludes translated WooCommerce/FluentCart private pages, and bypasses unknown/conflicting language contexts. Language-only WPML pages remain cacheable. WPML scripts retain their source URLs and loading behavior; translation, string removal/source changes, and language-setting changes invalidate cached pages.
- WCML currency cookies or its registered multicurrency API bypass page caching and frontend transformations, including first visits before cookies exist, when geolocation may personalize prices.
- Independent Analytics tracking remains enabled on eligible cached pages. Campaign arguments are removed only from cache keys, preserving the browser URL for tracking. Ignore-visitor cookies bypass caching; tracking, Complianz consent-integration, and public-counter configuration changes invalidate page output. A server-rendered public view counter remains a snapshot until the page TTL expires or pages are cleared.
- Slim SEO metadata, JSON-LD, redirects, and public HTML remain under the SEO plugin's control. Output-affecting option, metadata, link, and successful REST mutations invalidate pages without purging object data or generated assets.
- WebP Express picture markup is preserved. Page-cache entries vary by the exact request `Accept` header, and `Vary: Accept` is sent on cache hits and misses. Changes to HTML-rewriting options invalidate all page representations; non-HTML Markdown and XML responses remain uncached.
- Public cache rebuilds preserve XML-escaped language query arguments and accept only exact configured home, site, or currently API-resolvable WPML language origins. Rebuilds may skip other language domains when WPML's full language map is unavailable. Sitemap and page requests do not follow redirects.
- Page-cache namespace 4 and render-cache schema 7 discard older page and asset cache files when the schema changes. Ordinary URL purges clear anonymous and authenticated `Accept` variants; explicit public rebuilds preserve authenticated entries. Rebuilds preserve the initiating browser document's `Accept` header, including settings AJAX starts. Other browser representations can require a separate first request.
- Page capture allows nested plugin buffers and WordPress 6.9+ template enhancements to finish naturally before saving the complete response. Late privacy and representation checks still apply; incomplete or discarded HSP output remains uncached.
- HTML responses are private and revalidated before reuse. Matching gzip/Brotli validators added by server compression can return `304 Not Modified` without downloading the HTML again; private requests still bypass caching. Server-side page caching remains available for eligible public pages.
- Comment moderation previews always bypass caching. Comment visibility changes and changes to the site title or front page invalidate cached output.
- An incomplete page purge disables page hits and writes. Check filesystem permissions and run **Clear All Caches** to restore normal operation. Upgrading discards legacy rebuild reports that could contain excluded URL parameters. Start a new rebuild if needed.
- The GitHub updater requires the stable, version-matched plugin ZIP and the standard plugin folder. Automatic updates stop if this package cannot be verified.
- Persistent object files are guarded and authenticated; legacy plaintext entries are discarded automatically. Keep WordPress auth keys configured for persistent storage.
- Repeated work is reduced through request-local signing-key reuse, completed legacy-migration tracking, bounded object-cache cleanup, generated-asset reuse, and indexed script dependencies. Request privacy and late language/session changes are still rechecked.
- Response diagnostics expose `X-HSPSC-Cache: HIT`, `MISS`, or `BYPASS`. Bypasses include a fixed `X-HSPSC-Cache-Reason` code without exposing cache paths or cookie values; see the [option reference](docs/options.md#cache-diagnostics).
- Before using **Clean Database**, review **Analyze** and create a backup manually. Cleanup permanently removes eligible posts and revisions older than seven days, spam and trashed comments, and expired transients. **Optimize Tables** creates its own backup before it starts.
- Store [database backups](docs/options.md#database-backups) outside every web root. Keep each dump and its matching `.sig` file together. Check older backup locations separately, as changing the directory does not move existing files. New backups require InnoDB tables and a private directory. For CLI runs without a document root, configure a distinct path with `hspsc_db_backup_dir`.

## Support

Open an issue on GitHub with:

- WordPress + PHP version
- Plugin version
- Steps to reproduce

## License

Copyright (c) 2026 Helmut Steiner. Licensed under the **HSP Personal Noncommercial Contribution License 1.0**; see [LICENSE](LICENSE) for the complete terms. Personal noncommercial use is permitted. Commercial, business, and organizational use requires separate written permission from Helmut Steiner.

Substantive modifications, including private changes, must be contributed within **30 calendar days** of each substantive saved change and before redistribution, whichever is earlier, subject to the license's delivery exceptions. Contributors retain their copyright and grant Helmut Steiner the rights in section 5, including commercial and proprietary relicensing rights. Earlier copies retain their previously granted permissions; third-party components retain their own terms.

The Original Project is [helmut-steiner/hsp-smart-cache](https://github.com/helmut-steiner/hsp-smart-cache). Submit modifications by [pull request](https://github.com/helmut-steiner/hsp-smart-cache/pulls) using the [contribution instructions](CONTRIBUTING.md). For commercial permission or a private security delivery channel, open a [non-sensitive contact request](https://github.com/helmut-steiner/hsp-smart-cache/issues); do not include vulnerability details, credentials, or personal data. See the [security policy](SECURITY.md) and section 4 of the license for safe-delivery procedures.

The [reusable license text](docs/license-template.txt) and [reuse guide](docs/license-guide.txt) explain how to use the same license for your other software.
