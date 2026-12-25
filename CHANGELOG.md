# Changelog

## 0.12.1

- Keep page and asset caches intact when the Bricks indexer toggles its running flag. Continue invalidating on changes to rendered content, settings and generated CSS.
- Discover visible WPML language roots for admin, cron and WP-CLI rebuilds using WPML settings and verified language URLs. Keep the loopback check for ambiguous pages.
- Normalize Windows paths so the web server and WP-CLI verify the same cached HTML variant.

## 0.12.0

- Discover public sitemaps from robots.txt during full cache rebuilds when the Sitemap URL field is empty. Use the WordPress sitemap if robots.txt is unavailable or has no eligible entries.
- Keep manual sitemap URLs and single-page rebuilds independent of robots.txt. Retry failed sitemaps directly without repeating discovery.

## 0.11.1

- Bypass caching on comment moderation links and refresh cached pages when comment visibility or site display settings change.
- Block page cache reads and writes after an incomplete purge until a full purge succeeds. Remove legacy rebuild reports and keep excluded query parameters out of new reports.
- Start a fresh object cache when reinstalling the drop-in, restrict multisite management to network administrators on the primary site, and preserve third-party object caches during purges.
- Require private storage and a consistent InnoDB snapshot for new database backups. Keep row values out of restore errors and protect recent or actively edited content during cleanup.
- Preserve image paths in stylesheets using image-set() and leave unrelated Apache directives intact when updating cache rules.
- Check the GitHub release ZIP, plugin folder and version before installing an update.

## 0.11.0

- Organize the admin screen into Cache, Optimization, Maintenance, and Advanced tabs, keeping rebuild controls beside results and preserving unsaved settings across tabs.
- Rebuild public sitemap pages in persistent background batches with progress, verified cache files, paginated results, and retry for failed pages. Public rebuilds preserve authenticated entries, generated assets, and object data.
- Replace the preload checkbox and overall page limit with explicit rebuild actions for the site or current public page. Preserve the initiating browser's requested HTML variant and keep admin, settings, and private pages excluded.
- Publish GitHub Releases from validated version tags after automated checks pass, using the matching changelog bullets as the release message.

## 0.10.0

- Fix opt-in logged-in page caching while keeping admin, settings, login, REST, AJAX, cron, builder, and private session requests uncached. Isolate eligible frontend entries by user and login session in guarded private storage, and upgrade render-cache schema to 6.
- Derive HTML validators from response content and serve validated immutable snapshots, preventing incorrect revalidation and incomplete cache hits during concurrent file replacement.
- Report the current login session's cache state in the frontend toolbar, retain separate anonymous diagnostics when logged-in caching is disabled, and clarify cached toolbar snapshot behavior.
- Preserve generated CSS/JS referenced by fresh page caches, retain valid critical CSS syntax, and neutralize closing style tags safely.
- Traverse sitemap indexes with origin validation, deduplication, and bounded requests, depth, and response sizes; use WordPress's core sitemap when no custom URL is configured.
- Abort incomplete database backups on read or write failures and invalidate caches after partially executed restores fail.
- Isolate multisite backup storage, signatures, and table ownership. Existing signed single-site backups remain compatible; ambiguous legacy multisite backups are not automatically adopted.
- Prevent uninstall from following symbolic links or Windows junctions outside the cache tree, and cache failed update lookups to avoid repeated remote requests.
- Add regression coverage for frontend-only authentication, storage races, maintenance failures, asset retention, sitemap traversal, and cache diagnostics.

## 0.9.1

- Apply WordPress coding standards across shipped PHP, document cache/storage boundaries, and add a Composer/CI standards check with explicit exceptions for required WordPress APIs and low-level cache operations.
- Enqueue scoped admin JavaScript and styles through WordPress, preserving translated feedback, AJAX actions, and frontend cache-action notices.
- Add complete bundled translations for German, Spanish, French, Italian, Brazilian Portuguese, Dutch, Polish, Russian, Japanese, Simplified Chinese, and Arabic, including compiled MO files and an updated POT template.
- Register the bundled text domain on `init`, translate cache diagnostics, and use locale-aware plural forms for preload, cleanup, and restore counts.
- Translate stored diagnostic results at render time so administrators with different languages see their own locale, without rerunning tests or changing saved results.
- Wrap long translated action labels and support right-to-left spacing while preserving left-to-right technical inputs.
- Preserve WordPress RTL stylesheet selection during asset optimization and late URL restoration.
- Associate the Apache preview field with its visible label and safely serialize translated script configuration through WordPress.

## 0.9.0

- Adopt the reusable HSP Personal Noncommercial Contribution License 1.0, permitting personal noncommercial use and requiring modifications to be contributed back; preserve earlier grants and third-party terms, and document contribution and safe security-reporting channels.
- Add a Settings shortcut to the plugin's row on the WordPress Plugins page.
- Invalidate consuming pages after native shared-template, synced-block, navigation, global-style, and custom-CSS changes, and after final WordPress post persistence.
- Observe Bricks content/settings metadata saves and shared-template changes in both inline and external CSS modes. Save ordering was reviewed against Bricks 2.4.4; local HTTP publishing/revalidation checks passed with Bricks 2.4.5 on WordPress 7.1.4/PHP 8.4.27, alongside plugin-independent regression fixtures.
- Coordinate page purges and writes with a persistent generation and stable lock, preventing requests started before invalidation from restoring stale HTML.
- Preserve source asset query versions in generated CSS/JS filenames without rereading source contents on warm hits.
- Restrict long-lived Apache asset caching to existing HSP-generated CSS/JS; other static URLs revalidate. Upgrade render-cache schema to 5 and refresh server rules only for existing auto-write opt-ins. Manually installed rules require replacement.

- Add native exact-path page-cache exclusions, checked before cache hits and again before storing HTML, with independent asset optimization and reusable settings UI.
- Preserve literal percent escapes across repeated exclusion saves and URL matching, and show BYPASS for excluded paths in the frontend toolbar even when cached files exist.
- Fix Amelia-style late module and stylesheet opt-outs when integrations make asset URLs root-relative; restore the original asset URL while preserving module attributes, inline configuration, and unrelated tags.
- Cover booking module chunks, relative icon fonts, WordPress inline-script output, escaped stylesheet URLs, and late module loading strategies with plugin-independent regression fixtures. Live Amelia booking flows were not tested.
- Package only plugin runtime files in release ZIPs, excluding development dependencies, local artifacts, and nested distribution directories.

## 0.8.1

- Raise the supported baseline to WordPress 7.1.3+ and PHP 8.4+; keep plugin headers, updater metadata, documentation and test environments aligned. Use current maintenance/security patches within supported PHP branches.
- Preserve weak validators used by nginx and require acceptable compression codings before returning 304; keep cache misses, private responses, and other negotiated variants on the normal response path.
- Fix compressed HTML revalidation by recognizing Apache gzip/Brotli validators, preserving matching 304 metadata, and validating conditional header lists without bypassing privacy or representation checks.

## 0.8.0

- Show BYPASS in the logged-in toolbar when authenticated page caching is disabled, and report the anonymous URL cache separately in the details.
- Capture completed nested output buffers, including WordPress 6.9+ template enhancements, without consuming another component's buffer. Recheck final privacy and representation, and reject incomplete or discarded HSP output.
- Prevent recursive settings lookups after flushing the file object cache, which could stall requests and exhaust memory.
- Reduce repeated object-cache signing-key derivation and idle legacy-storage scans; require a writable garbage-collection marker before scanning.
- Reuse generated assets without rereading source contents on warm hits, index script dependencies once per render pass, and skip disabled features and known private requests before optional integration discovery.
- Resolve each WPML request check from one fresh language catalog while retaining late language, cookie, currency, and privacy checks.
- Add optional Independent Analytics, Slim SEO, and WebP Express output invalidation while preserving inline trackers, campaign URLs, JSON-LD, and picture markup. Invalidate pages after Complianz integration changes to preserve tracker consent gating. Ignore-visitor cookies bypass caching; public server-rendered view counts retain page-cache TTL limits.
- Isolate negotiated HTML by the exact request `Accept` header, replay `Vary: Accept`, clear all representations per URL, and forward `Accept` when warming. Keep Markdown/XML responses uncached.
- Expose fixed page-cache bypass reason headers for diagnosis without revealing visitor data or cache paths.
- Cover integration contracts with plugin-independent fixtures; review supplied Independent Analytics Pro 2.14.10 and Slim SEO Pro 1.11.2 archives and official WebP Express 0.25.16 source without bypassing activation or claiming live premium certification.
- List the exact native Bricks Performance settings in both preset confirmation paths, including the lazy-loading checkbox state.
- Replace the project license with a proprietary copyright notice; earlier copies retain their previously granted permissions.
- Add optional WPML language isolation for directory, domain, and query URLs, translated WooCommerce/FluentCart private-page exclusions, and WCML currency bypasses.
- Bypass registered WCML multicurrency contexts before first-visitor cookies exist, including geolocated prices; language-only WPML remains cacheable.
- Preserve WPML scripts and sitemap language query arguments; invalidate pages after translation and language-setting changes and bypass unknown or conflicting language contexts.
- Restrict sitemap/page warming to exact configured home, site, or currently API-resolvable WPML origins without following redirects; early/admin preload may skip other language domains. Move page-cache namespace and render-cache schema to 4 and purge older render files.
- Invalidate cached translations after string removal, source-language changes, and source-string edits while preserving cache during ordinary frontend registration.
- Keep WPML/WCML API-contract regression fixtures independent of plugins, private ZIP files, and license keys; optional live integration checks remain separate.
- Validate local HTTP integration with WPML 5.2.0, String Translation 5.2.0, WCML 5.7.0, and WooCommerce 11.2.1 for EN/DE URL modes, translated private pages, currency isolation, and string update/removal invalidation.
- Protect persistent object files with PHP guards, authenticated payloads, legacy cleanup, and safer atomic cache operations.
- Add WooCommerce/FluentCart session, currency, private-page, and catalog invalidation integration.
- Recheck dynamic requests before page-cache writes, preserve encoded URL keys, honor response metadata, and require HTML revalidation.
- Preserve module/relative asset dependencies, inline payloads, optimization opt-outs, and native script loading order.
- Authenticate database backups and preflight all restore statements before executing SQL; unsigned older backups require a new signed backup for built-in restore.
- Add security, commerce, response, asset, object-cache API, and concurrency regression coverage.
- Preserve percentage values in SQL backups through public WordPress database APIs, translate restore warnings, and support deletion results on WordPress versions before 6.7.

## 0.7.2

- Fix frontend cache writes by safely loading WordPress file helpers before using temporary files.
- Harden lazy CSS/JS minification with realpath resolution, allowed asset roots, extension checks, and a filterable source-size limit.
- Skip JSX assets by default while allowing extensions, asset roots, and max minify size to be customized with filters.
- Add regression coverage for minify asset extension, root, and size-limit handling.

## 0.7.1

- Scope database backups to a site-specific directory so multiple WordPress installs on one server do not list, delete, or restore each other's backups.
- Remove legacy shared backup directory lookup for database backup restore and delete operations.
- Add regression coverage for site-scoped database backup listing and deletion behavior.
- Document follow-up security hardening tasks for object-cache deserialization and database backup integrity checks.

## 0.7.0

- Add admin-bar cache status diagnostics for the current URL, including HIT, MISS, STALE, BYPASS, and OFF states.
- Show topbar cache reasons plus cache age, TTL, and size details when available.
- Harden page-cache eligibility for sensitive cookies, sensitive routes, search/404/password pages, unsafe status codes, `Set-Cookie`, and no-cache response headers.
- Use atomic writes for page-cache files, minified assets, object-cache payloads, and database backup protection files.
- Fix object-cache key collisions, falsey `wp_cache_add()` handling, and multisite blog context isolation.
- Broaden page-cache invalidation for public post changes and Bricks-related render changes.
- Prefer database backup storage outside the WordPress root when writable, while preserving legacy backup lookup.
- Flush object-cache contents when settings change so TTL and object-cache configuration changes take effect cleanly.
- Add regression coverage for object-cache falsey values and raw-key collisions.

## 0.6.1

- Fix object-cache drop-in bootstrap fatal by avoiding hard dependency on HSPSC_Settings before plugin classes are loaded.
- Keep object-cache TTL defaults and max-cap behavior via safe fallback values during early WordPress bootstrap.

## 0.6.0

- Add bounded object-cache lifetimes so entries without an explicit expiration get a default TTL and longer writes are capped.
- Add throttled garbage collection for object-cache files plus legacy cleanup for unlimited entries written before the cap.
- Add admin settings for object-cache default TTL and maximum TTL cap.
- Add test coverage for object-cache TTL normalization and expired-file cleanup.

## 0.5.6

- Add detailed database restore diagnostics for skipped SQL, failed queries, restored table coverage, and prefix mismatches.
- Surface restore diagnostics in redirected admin notices and AJAX feedback.
- Make database analysis reclaimable-space estimates more realistic across storage engines.
- Improve spacing above the cleanup candidates section in the database analysis UI.

## 0.5.5

- Harden logged-in page caching by varying cache files per user with site salt.
- Restrict cache preload and warm requests to same-site URLs and keep SSL verification enabled.
- Add randomized database backup filenames while preserving restore/delete support for existing backup names.
- Preserve third-party object-cache drop-ins during install, disable, and uninstall flows.
- Link the option reference from the WordPress readme.

## 0.5.4

- Add a complete option reference documenting every stored plugin option, default value, input type, and maintenance action.
- Link the option reference from the project README.
- Fix backup restore/delete handling for `.sql.gz` files by preserving the posted backup filename instead of passing it through WordPress filename sanitization, which rewrote `.sql.gz` to `.sql_.gz`.

## 0.5.3

- Add detailed database backup deletion diagnostics for invalid filenames, missing files, path validation failures, filesystem visibility, permissions, and failed delete attempts.
- Show backup deletion diagnostics in AJAX errors and redirected admin notices to make host/path issues easier to troubleshoot.

## 0.5.2

- Fix database backup deletion on hosts where `realpath()` cannot resolve the backup directory or backup file before deletion.
- Preserve strict backup filename validation while allowing the existing filesystem deletion fallbacks to run.

## 0.5.1

- Fix database backup deletion by hardening backup path validation and adding filesystem deletion fallbacks.
- Support listing and deleting HSPSC-prefixed database backup files.
- Keep admin bar "Rebuild all caches" users on the current page and show a completion or failure notice instead of redirecting to the settings page.
- Add regression coverage for backup deletion and admin bar rebuild redirects.

## 0.5.0

- Add a Bricks compatibility preset that disables overlapping HSP Smart Cache frontend optimizations so Bricks can handle its native performance toggles.
- Add Bricks detection messaging to the settings quick actions area.
- Add admin-post and AJAX handling for applying compatibility presets without a page refresh.
- Add test coverage for the Bricks preset hooks, settings updates, and admin UI output.

## 0.4.0

- Modernize the settings-page action area with cleaner database maintenance and cache operation controls.
- Add AJAX handling for saving settings and long-running maintenance actions so the page no longer refreshes after completion.
- Add loading/disabled button states and accessible live feedback for admin actions.
- Add cleanup candidate reporting for revisions, auto-drafts, trashed posts, spam/trashed comments, and expired transients.
- Improve database cleanup by removing related post/comment metadata and term relationships.
- Restrict database optimization and backups to WordPress-prefixed tables and quote table identifiers.
- Replace JSON database backups with streamed SQL/SQL.GZ backups, protected backup storage, and SQL restore handling.
- Add a manual database backup action separate from table optimization.
- Expand database maintenance, backup, restore, and admin action test coverage.

## 0.3.3

- Clear stale plugin update responses when the installed version already matches the latest GitHub release.
- Load plugin update details from the GitHub release readme so the modal shows the release description and full changelog.

## 0.3.2

- Rename internal PHP prefixes, hooks, actions, options, transients, and cache paths to the HSPSC prefix.
- Rename include files to use the HSPSC prefix.
- Update tests for the HSPSC prefix rename.

## 0.3.1

- Fixed test pipeline
- Fixed npm security vulnerabilities

## 0.3.0

- Add database optimization analysis summary before running optimize.
- Create automatic timestamped database backups before optimization.
- Add backup management in settings: list, restore, and delete backups.
- Expand automated test coverage across maintenance/admin flows and core feature modules.

## 0.2.1

- Add native WordPress plugin update integration via GitHub Releases.
- Show release details and changelog in the plugin update modal.
- Handle GitHub ZIP extraction folder renaming during update installs.

## 0.2.0

- Disable frontend optimizations for logged-in users by default.
- Add new option to allow frontend optimizations for logged-in users.
- Apply logged-in optimization guard consistently across minify, render, CDN rewrite, and performance tweaks.

## 0.1.9

- Skip cache/minify/render optimizations on Bricks builder and preview requests.
- Avoid adding defer/async to scripts with inline before/after/data extras to prevent editor JS errors.

## 0.1.8

- Never cache backend and login requests (`/wp-admin/`, `wp-login.php`, `wp-register.php`, AJAX).
- Clear all cache layers after WordPress core, plugin, and theme updates.

## 0.1.7

- Avoid caching redirect responses to prevent blank cached pages.

## 0.1.6

- Avoid WP_Filesystem usage in object cache to prevent early-load errors and chown warnings.

## 0.1.5

- Minify inline CSS and JS inside HTML output.
- Standardize internal class references to HSP_Smart_Cache_* (remove legacy aliases).
- Add test coverage for inline minification.

## 0.1.4

- Maintenance and security fixes.

## 0.1.3

- Maintenance and security fixes.

## 0.1.2

- Maintenance and security fixes.

## 0.1.0

- Initial release with page cache, minification, CDN rewriting, object cache drop-in, and settings UI.
