=== HSP Smart Cache ===
Contributors: Helmut Steiner
Tags: cache, caching, performance, minify, cdn
Requires at least: 7.1.3
Tested up to: 7.1.3
Requires PHP: 8.4
Stable tag: 0.12.1
License: HSP Personal Noncommercial Contribution License 1.0
License URI: https://github.com/helmut-steiner/hsp-smart-cache/blob/main/LICENSE
Fast page caching and asset optimization for WordPress with simple controls.

== Description ==
HSP Smart Cache is an all-in-one performance plugin for WordPress with practical controls for caching, frontend optimization, and maintenance.

It includes the following functionality:

* **Page caching** with configurable TTL and optional caching for logged-in users.
* **Optional WPML integration** with language-isolated page output and translated private commerce page exclusions.
* **Optional analytics, SEO, and image compatibility** with targeted Independent Analytics, Slim SEO, and WebP Express output invalidation and negotiated HTML variants.
* **Automatic cache invalidation** when posts, comments, terms, themes, customizer settings, plugins, or core updates change site output.
* **HTML/CSS/JS optimization** that preserves inline CSS/JS payloads and sensitive markup.
* **Asset minification cache** with generated minified files served from the plugin cache directory.
* **CDN URL rewriting** for static assets (CSS, JS, images, fonts).
* **File-based object cache drop-in** with automatic install/remove syncing based on settings.
* **Browser cache headers** for pages and assets with configurable TTL values.
* **Static asset caching rules** for Apache (.htaccess), including optional immutable directives and gzip/deflate compression.
* **Render-blocking optimization** controls: defer/async for scripts, handle exclusions, preconnect hints, preload for fonts/CSS, and inline critical CSS.
* **Additional frontend performance controls**: lazy loading for images/iframes, decoding=async for images, disable emojis/embeds/dashicons-for-guests, and custom DNS prefetch hints.
* **Public page cache rebuilds** with automatic sitemap discovery from robots.txt, a manual sitemap override, background progress, verified results, and retry for failed pages.
* **Built-in cache diagnostics** from the settings page.
* **Database maintenance tools**: cleanup (revisions, trashed content, expired transients), optimization analysis summary, table optimization, automatic timestamped backup before optimization, and backup management (list, restore, delete).
* **GitHub release updater integration** for plugin update checks and release changelog display.

The settings page groups these features into clear sections and provides one-click maintenance actions for day-to-day operations.

== Documentation ==
See the [Option Reference](https://github.com/helmut-steiner/hsp-smart-cache/blob/main/docs/options.md) for every stored plugin option, default value, input type, and maintenance action.

== Installation ==
1. Upload the `hsp-smart-cache` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Configure settings under Settings → HSP Smart Cache.

== License and Contributions ==
Copyright (c) 2026 Helmut Steiner. HSP Smart Cache uses the HSP Personal Noncommercial Contribution License 1.0; the complete terms are included in LICENSE. Personal noncommercial use is permitted. Commercial, business, and organizational activity requires separate written permission from Helmut Steiner.

The Original Project is [helmut-steiner/hsp-smart-cache](https://github.com/helmut-steiner/hsp-smart-cache). Submit substantive modifications by [pull request](https://github.com/helmut-steiner/hsp-smart-cache/pulls) within 30 calendar days of first saving each substantive change, or before distributing a copy containing it, whichever comes first. This includes private, experimental, unfinished, and later abandoned changes. Follow the [contribution instructions](https://github.com/helmut-steiner/hsp-smart-cache/blob/main/CONTRIBUTING.md), including the section 5 rights acknowledgment. Contributors retain their copyright while granting Helmut Steiner rights to incorporate their contributions and distribute them under commercial or proprietary licenses.

For commercial permission or a private security delivery channel, open a [non-sensitive contact request](https://github.com/helmut-steiner/hsp-smart-cache/issues) for Helmut Steiner. Do not publish vulnerability details, exploit code, credentials, signing keys, or private site data. If safe delivery is unavailable, follow section 4 of LICENSE: retain a dated record and submission-ready copy, check the documented contact locations at least every 30 days, and deliver within 14 days after you learn, or would learn through those checks, that safe delivery is available. Do not disclose sensitive details publicly merely to meet the deadline. Earlier copies retain their previously granted permissions, and third-party material retains its own terms.

== Frequently Asked Questions ==
= Which languages are included? =
The interface is available in English and includes complete translations for German (de_DE), Spanish (es_ES), French (fr_FR), Italian (it_IT), Brazilian Portuguese (pt_BR), Dutch (nl_NL), Polish (pl_PL), Russian (ru_RU), Japanese (ja), Simplified Chinese (zh_CN), and Arabic (ar). WordPress selects the translation from the site language or the signed-in user's profile language. Other locales fall back to English unless a matching WordPress language pack is installed. Bundled PO sources, compiled MO files, and the POT template are in the languages directory.

= Does it cache logged-in users by default? =
No. When enabled, only eligible frontend HTML is cached, separately for each user and login session. WordPress admin and settings pages always bypass page caching, as do other private request contexts.

= How do I clear the cache? =
Use the **Clear All Caches** button on the settings page.

= How do I test the cache? =
Use the **Run Cache Tests** button on the settings page.

= What does Clean Database remove? =
Use Analyze first and create a backup manually. Clean Database permanently deletes unlocked revisions, auto-drafts and trashed posts last modified more than seven days ago. It also removes spam and trashed comments regardless of age and clears expired transients. Only Optimize Tables creates a backup automatically.

= Where should database backups go? =
Choose a private directory outside all web roots. Use the `hspsc_db_backup_dir` filter to set a separate path per site. This is required for CLI runs without a document root. Move old dumps and their matching `.sig` files together when changing paths. Neither a signature nor gzip compression hides the data. New backups require InnoDB tables. See the [backup guide](https://github.com/helmut-steiner/hsp-smart-cache/blob/main/docs/options.md#database-backups) for storage checks, multisite scope and restore limits.

= How does WPML integration work? =
When WPML is active, documented APIs isolate page output for language directories, separate domains, and query URLs such as `?lang=de`. Unknown or conflicting language contexts bypass caching and frontend transformations. Language-only WPML pages remain cacheable. Translated WooCommerce/FluentCart private pages stay excluded. WCML currency cookies or its registered multicurrency API bypass page caching and frontend transformations, including first visits before cookies exist, when geolocation may personalize prices. WPML scripts keep their source URLs, localization data, and loading behavior; visitor-language redirect opt-outs remain under WPML's control. Translation, string removal, source-language/source-string edits, and language-setting changes invalidate cached pages. Ordinary frontend string registration leaves cached pages intact.

Public cache rebuilds preserve XML-escaped language query arguments and fetch only exact configured home, site, or currently API-resolvable WPML language origins, without following redirects. Rebuilds may skip other language domains when WPML's full active-language map is unavailable. Page-cache namespace 4 and render-cache schema 7 purge older page and asset cache files when the schema changes.

Normal PHPUnit and CI coverage uses API fixtures without requiring WPML/WCML, Independent Analytics, Slim SEO, or WebP Express plugins, private ZIP files, or license keys. Optional live integration checks run separately on a local development installation, with tested versions and configurations reported separately. These checks do not establish WPML certification.

= Does it work with Independent Analytics, Slim SEO, and WebP Express? =
Optional integrations clear cached pages when tracking, Complianz consent-integration, counter, SEO, or image-rewriting configuration changes. Inline tracking scripts, consent attributes, campaign URLs, JSON-LD, and picture markup are preserved. Independent Analytics ignore-visitor cookies bypass page caching and frontend transformations, while ordinary tracked public pages remain eligible. Server-rendered public view counters are snapshots until the page TTL expires or pages are cleared.

HTML cache variants use the exact request Accept header and send Vary: Accept on hits and misses. URL purges clear every variant, and warming forwards the initiating request's Accept header. Preloading warms only that representation; an admin AJAX Accept: */* request does not warm a different browser-navigation header. Markdown, XML, REST tracking, and POST responses remain uncached. HTML browser responses remain private and require revalidation.

Source review covered supplied Independent Analytics Pro 2.14.10 and Slim SEO Pro 1.11.2 archives and official WebP Express 0.25.16 source. API-shaped fixtures cover relevant contracts without those plugins. This is not live premium-feature validation or certification, and license activation is not bypassed.

= How can I diagnose a page-cache bypass? =
When headers can still be sent, X-HSPSC-Cache reports HIT, MISS, or BYPASS. X-HSPSC-Cache-Reason uses fixed codes: private-request, response-headers, request-key, buffer-conflict, late-private-response, or write-failed. These headers reveal no cookie values, signing secrets, or filesystem paths. The option reference explains each code. Absence of a header alone does not identify the source of a slow request.

== Changelog ==

= 0.12.1 =

* Keep page and asset caches intact when the Bricks indexer toggles its running flag. Continue invalidating on changes to rendered content, settings and generated CSS.
* Discover visible WPML language roots for admin, cron and WP-CLI rebuilds using WPML settings and verified language URLs. Keep the loopback check for ambiguous pages.
* Normalize Windows paths so the web server and WP-CLI verify the same cached HTML variant.

= 0.12.0 =

* Discover public sitemaps from robots.txt during full cache rebuilds when the Sitemap URL field is empty. Use the WordPress sitemap if robots.txt is unavailable or has no eligible entries.
* Keep manual sitemap URLs and single-page rebuilds independent of robots.txt. Retry failed sitemaps directly without repeating discovery.

= 0.11.1 =

* Bypass caching on comment moderation links and refresh cached pages when comment visibility or site display settings change.
* Block page cache reads and writes after an incomplete purge until a full purge succeeds. Remove legacy rebuild reports and keep excluded query parameters out of new reports.
* Start a fresh object cache when reinstalling the drop-in, restrict multisite management to network administrators on the primary site, and preserve third-party object caches during purges.
* Require private storage and a consistent InnoDB snapshot for new database backups. Keep row values out of restore errors and protect recent or actively edited content during cleanup.
* Preserve image paths in stylesheets using image-set() and leave unrelated Apache directives intact when updating cache rules.
* Check the GitHub release ZIP, plugin folder and version before installing an update.

= 0.11.0 =

* Organize settings into Cache, Optimization, Maintenance, and Advanced tabs, with rebuild controls and results together and unsaved edits preserved across tabs.
* Rebuild public sitemap pages in persistent background batches with progress, verified cache files, paginated results, and retry for failed pages. Public rebuilds preserve authenticated entries, generated assets, and object data.
* Replace the preload checkbox and overall page limit with explicit rebuild actions for the site or current public page. Preserve the initiating browser's requested HTML variant and keep admin, settings, and private pages excluded.
* Publish GitHub Releases from validated version tags after automated checks pass, using the matching changelog bullets as the release message.

= 0.10.0 =

* Fix opt-in logged-in frontend caching with per-user and login-session isolation in guarded private storage. Admin, settings, login, REST, AJAX, cron, builder, and private session requests remain uncached. Upgrade render-cache schema to 6.
* Bind HTML validators to response content and serve validated immutable snapshots to prevent incorrect revalidation and incomplete cache hits during file replacement.
* Correct toolbar diagnostics for the current login session and explain that cached toolbar text records the page-generation state.
* Retain generated assets referenced by fresh cached pages, preserve critical CSS syntax, and safely neutralize closing style tags.
* Traverse sitemap indexes with origin checks and bounded limits, using WordPress's core sitemap by default.
* Reject incomplete database backups and invalidate caches when a restore fails after changing tables.
* Isolate multisite backup storage, signatures, and tables. Signed single-site backups remain compatible; ambiguous legacy multisite backups are not automatically adopted.
* Keep uninstall within the cache tree without following symbolic links or junctions, and cache failed update lookups.
* Add regression tests for authentication boundaries, private storage, concurrent file replacement, maintenance failures, asset retention, sitemap traversal, and diagnostics.

= 0.9.1 =

* Apply WordPress coding standards to shipped PHP, document intentional cache/storage operations, and add automated standards checks.
* Enqueue scoped admin scripts and styles with translated configuration and retain frontend cache-action feedback.
* Add complete bundled translations in eleven languages, compiled MO files, and a current POT template.
* Load bundled translations on init, translate cache diagnostics, and support locale-aware plural forms for preload, cleanup, and restore counts.
* Translate stored cache diagnostics for the administrator viewing them, wrap long action labels, and support right-to-left spacing while keeping technical inputs left-to-right.
* Preserve WordPress RTL stylesheets during asset optimization and late URL restoration.
* Fix the Apache preview field's accessible label and safely serialize translated script configuration through WordPress.

= 0.9.0 =

* Adopt the reusable HSP Personal Noncommercial Contribution License 1.0, permitting personal noncommercial use and requiring modifications to be contributed back; preserve earlier grants and third-party terms, and document contribution and safe security-reporting channels.
* Add a Settings shortcut on the WordPress Plugins page.
* Invalidate pages after final WordPress publishing and shared-template, synced-block, navigation, global-style, and custom-CSS changes.
* Cover Bricks metadata-only saves and shared templates with inline or external CSS; source reviewed against Bricks 2.4.4, with local HTTP publishing/revalidation checks on Bricks 2.4.5 and independent regression fixtures.
* Prevent pre-purge requests from restoring stale HTML through coordinated page-cache generations and writes.
* Preserve asset query versions in generated filenames while retaining warm-hit source-I/O savings.
* Revalidate mutable static URLs; reserve long-lived Apache caching for HSP-generated CSS/JS. Upgrade render-cache schema to 5 and refresh opted-in automatic rules. Replace manually installed rules with the new snippet.
* Add configurable exact-path page-cache exclusions before lookup and final storage; asset optimization remains independent.
* Preserve encoded literal percent signs when saving exclusions again, and show BYPASS for excluded paths in the frontend toolbar.
* Fix Amelia-style late module and stylesheet opt-outs when integrations make asset URLs root-relative; preserve original URLs, module attributes, inline configuration, and unrelated tags.
* Add plugin-independent coverage for booking chunks, relative icon fonts, inline scripts, escaped stylesheet URLs, and late module loading strategies. Live Amelia booking flows were not tested.
* Include only plugin runtime files in release ZIPs, excluding development dependencies and local artifacts.

= 0.8.1 =
* Require WordPress 7.1.3+ and PHP 8.4+; align the main plugin header, update information, readme and test environments with the supported baseline.
* Preserve nginx-style weak validators and validate accepted codings; cache misses and private or different negotiated responses never return a cached 304.
* Fix compressed HTML revalidation for server-added gzip/Brotli ETag suffixes; preserve matching 304 metadata and keep privacy and representation checks ahead of conditional responses.

= 0.8.0 =
* Fix the logged-in toolbar status: show BYPASS when logged-in page caching is disabled and list the public cache status separately.
* Fix page-cache buffer conflicts with WordPress 6.9+ template enhancements and nested plugin output. Capture completed output without closing foreign buffers; preserve late privacy checks and reject incomplete or discarded HSP output.
* Prevent recursive object-cache settings lookups after a flush that could stall requests or exhaust memory.
* Reduce repeated object signing-key work and completed legacy-migration scans; prevent full scans when garbage-collection scheduling fails.
* Reuse generated assets without rereading source contents on warm hits, index script dependencies, and skip disabled features and known private requests early.
* Resolve WPML checks with one fresh language catalog while retaining late privacy and language checks.
* Add targeted Independent Analytics, Slim SEO, and WebP Express invalidation; preserve tracker consent gating, campaign URLs, JSON-LD, and picture markup. Honor ignore-visitor cookies, invalidate Complianz integration changes, and document public-counter TTL limits.
* Isolate exact Accept-header HTML variants, replay Vary: Accept, invalidate all variants per URL, and forward Accept during warming. Keep Markdown/XML uncached.
* Add fixed cache-bypass reason headers without exposing visitor data or cache paths.
* Add plugin-independent integration fixtures and source review for Independent Analytics Pro 2.14.10, Slim SEO Pro 1.11.2, and WebP Express 0.25.16 without activation bypass or live premium certification claims.
* List the exact native Bricks Performance settings in both preset confirmation paths.
* Replace the project license with a proprietary copyright notice; earlier copies retain their previously granted permissions.
* Add optional WPML language isolation, translated private commerce pages, and WCML currency bypasses.
* Bypass registered WCML multicurrency contexts before first-visitor cookies exist, including geolocated prices; language-only WPML remains cacheable.
* Preserve WPML scripts and sitemap language query arguments; invalidate translated output and bypass unknown/conflicting language contexts.
* Restrict warming to exact configured home/site/API-resolvable WPML origins without redirects; early/admin preload may skip other domains. Purge older render caches under cache schema 4.
* Invalidate cached translations after string removal, source-language changes, and source-string edits while preserving cache during ordinary frontend registration.
* Keep WPML/WCML API-contract fixtures independent of plugins, private ZIP files, and license keys; optional live integration checks remain separate.
* Protect object-cache files with guarded, authenticated storage and legacy cleanup.
* Add WooCommerce/FluentCart dynamic-request exclusions and catalog invalidation.
* Harden page-cache keys, response handling, revalidation, and late privacy checks.
* Preserve asset dependencies, inline payloads, optimization opt-outs, and script loading order.
* Require signed database backups and complete SQL preflight for built-in restore.
* Add security, commerce, asset, and cache regression coverage.
* Preserve SQL backup percentage values, translate restore warnings, and handle deletion results on older supported WordPress versions.

= 0.7.2 =
* Fix frontend cache writes by safely loading WordPress file helpers before using temporary files.
* Harden lazy CSS/JS minification with realpath resolution, allowed asset roots, extension checks, and a filterable source-size limit.
* Skip JSX assets by default while allowing extensions, asset roots, and max minify size to be customized with filters.
* Add regression coverage for minify asset extension, root, and size-limit handling.

= 0.7.1 =
* Scope database backups to a site-specific directory so multiple WordPress installs on one server do not list, delete, or restore each other's backups.
* Remove legacy shared backup directory lookup for database backup restore and delete operations.
* Add regression coverage for site-scoped database backup listing and deletion behavior.
* Document follow-up security hardening tasks for object-cache deserialization and database backup integrity checks.

= 0.7.0 =
* Add admin-bar cache status diagnostics for the current URL, including HIT, MISS, STALE, BYPASS, and OFF states.
* Show topbar cache reasons plus cache age, TTL, and size details when available.
* Harden page-cache eligibility for sensitive cookies, sensitive routes, search/404/password pages, unsafe status codes, `Set-Cookie`, and no-cache response headers.
* Use atomic writes for page-cache files, minified assets, object-cache payloads, and database backup protection files.
* Fix object-cache key collisions, falsey `wp_cache_add()` handling, and multisite blog context isolation.
* Broaden page-cache invalidation for public post changes and Bricks-related render changes.
* Prefer database backup storage outside the WordPress root when writable, while preserving legacy backup lookup.
* Flush object-cache contents when settings change so TTL and object-cache configuration changes take effect cleanly.
* Add regression coverage for object-cache falsey values and raw-key collisions.

= 0.6.1 =
* Fix object-cache drop-in bootstrap fatal by avoiding hard dependency on HSPSC_Settings before plugin classes are loaded.
* Keep object-cache TTL defaults and max-cap behavior via safe fallback values during early WordPress bootstrap.

= 0.6.0 =
* Add bounded object-cache lifetimes so entries without an explicit expiration get a default TTL and longer writes are capped.
* Add throttled garbage collection for object-cache files plus legacy cleanup for unlimited entries written before the cap.
* Add admin settings for object-cache default TTL and maximum TTL cap.
* Add test coverage for object-cache TTL normalization and expired-file cleanup.

= 0.5.6 =
* Add detailed database restore diagnostics for skipped SQL, failed queries, restored table coverage, and prefix mismatches.
* Surface restore diagnostics in redirected admin notices and AJAX feedback.
* Make database analysis reclaimable-space estimates more realistic across storage engines.
* Improve spacing above the cleanup candidates section in the database analysis UI.

= 0.5.5 =
* Harden logged-in page caching by varying cache files per user with site salt.
* Restrict cache preload and warm requests to same-site URLs and keep SSL verification enabled.
* Add randomized database backup filenames while preserving restore/delete support for existing backup names.
* Preserve third-party object-cache drop-ins during install, disable, and uninstall flows.
* Link the option reference from the WordPress readme.

= 0.5.4 =
* Add a complete option reference documenting every stored plugin option, default value, input type, and maintenance action.
* Link the option reference from the project README.
* Fix backup restore/delete handling for `.sql.gz` files by preserving the posted backup filename instead of passing it through WordPress filename sanitization, which rewrote `.sql.gz` to `.sql_.gz`.

= 0.5.3 =
* Add detailed database backup deletion diagnostics for invalid filenames, missing files, path validation failures, filesystem visibility, permissions, and failed delete attempts.
* Show backup deletion diagnostics in AJAX errors and redirected admin notices to make host/path issues easier to troubleshoot.

= 0.5.2 =
* Fix database backup deletion on hosts where `realpath()` cannot resolve the backup directory or backup file before deletion.
* Preserve strict backup filename validation while allowing the existing filesystem deletion fallbacks to run.

= 0.5.1 =
* Fix database backup deletion by hardening backup path validation and adding filesystem deletion fallbacks.
* Support listing and deleting HSPSC-prefixed database backup files.
* Keep admin bar "Rebuild all caches" users on the current page and show a completion or failure notice instead of redirecting to the settings page.
* Add regression coverage for backup deletion and admin bar rebuild redirects.

= 0.5.0 =
* Add a Bricks compatibility preset that disables overlapping HSP Smart Cache frontend optimizations so Bricks can handle its native performance toggles.
* Add Bricks detection messaging to the settings quick actions area.
* Add admin-post and AJAX handling for applying compatibility presets without a page refresh.
* Add test coverage for the Bricks preset hooks, settings updates, and admin UI output.

= 0.4.0 =
* Modernize the settings-page action area with cleaner database maintenance and cache operation controls.
* Add AJAX handling for saving settings and long-running maintenance actions so the page no longer refreshes after completion.
* Add loading/disabled button states and accessible live feedback for admin actions.
* Add cleanup candidate reporting for revisions, auto-drafts, trashed posts, spam/trashed comments, and expired transients.
* Improve database cleanup by removing related post/comment metadata and term relationships.
* Restrict database optimization and backups to WordPress-prefixed tables and quote table identifiers.
* Replace JSON database backups with streamed SQL/SQL.GZ backups, protected backup storage, and SQL restore handling.
* Add a manual database backup action separate from table optimization.
* Expand database maintenance, backup, restore, and admin action test coverage.

= 0.3.3 =
* Clear stale plugin update responses when the installed version already matches the latest GitHub release.
* Load plugin update details from the GitHub release readme so the modal shows the release description and full changelog.

= 0.3.2 =
* Renamed internal PHP prefixes, hooks, actions, options, transients, and cache paths to the HSPSC prefix.
* Renamed include files to use the HSPSC prefix.
* Updated tests for the HSPSC prefix rename.

= 0.3.1 =
* Fixed test pipeline
* Fixed npm security vulnerabilities

= 0.3.0 =
* Add database optimization analysis summary before running optimize.
* Create automatic timestamped database backups before optimization.
* Add backup management in settings: list, restore, and delete backups.
* Expand automated test coverage across maintenance/admin flows and core feature modules.

= 0.2.1 =
* Add native WordPress plugin update integration via GitHub Releases.
* Show release details/changelog in the plugin update modal.
* Handle GitHub ZIP extraction folder renaming during update installs.

= 0.2.0 =
* Disable frontend optimizations for logged-in users by default.
* Add new option to allow frontend optimizations for logged-in users.
* Apply logged-in optimization guard consistently across minify, render, CDN rewrite, and performance tweaks.

= 0.1.9 =
* Skip cache/minify/render optimizations on Bricks builder and preview requests.
* Avoid adding defer/async to scripts with inline before/after/data extras to prevent editor JS errors.

= 0.1.8 =
* Never cache backend and login requests (`/wp-admin/`, `wp-login.php`, `wp-register.php`, AJAX).
* Clear all cache layers after WordPress core, plugin, and theme updates.

= 0.1.7 =
* Avoid caching redirect responses to prevent blank cached pages.

= 0.1.6 =
* Avoid WP_Filesystem usage in object cache to prevent early-load errors and chown warnings.

= 0.1.5 =
* Minify inline CSS and JS inside HTML output.
* Standardize internal class references to HSP_Smart_Cache_*.
* Add test coverage for inline minification.

= 0.1.4 =
* Maintenance and security fixes.

= 0.1.3 =
* Maintenance and security fixes.

= 0.1.2 =
* Maintenance and security fixes.

= 0.1.0 =
* Initial release.
