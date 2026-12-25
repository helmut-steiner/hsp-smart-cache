<?php

class HSPSC_Rebuild_Test extends WP_UnitTestCase {
	private $original_server;
	private $sitemaps = array();
	private $failing_pages = array();
	private $requests = array();
	private $accept = 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8';

	public function set_up(): void {
		parent::set_up();
		$this->original_server = $_SERVER;
		$_SERVER['HTTP_ACCEPT'] = $this->accept;
		$this->assertTrue( HSPSC_Rebuild::reset() );
		HSPSC_Utils::ensure_cache_dirs();
		$this->configure_sitemap( home_url( '/rebuild-sitemap.xml' ) );
		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		HSPSC_Rebuild::reset();
		HSPSC_Page::clear_public_cache();
		$_SERVER = $this->original_server;
		HSPSC_Settings::reset_cache();
		parent::tear_down();
	}

	private function configure_sitemap( $url ) {
		update_option(
			HSPSC_Settings::OPTION_KEY,
			array_merge(
				HSPSC_Settings::defaults(),
				array( 'page_cache' => true, 'preload_sitemap_url' => $url )
			)
		);
	}

	public function test_full_job_discovers_more_than_fifty_pages_and_survives_object_cache_flush() {
		$root = home_url( '/rebuild-sitemap.xml' );
		$leaf_one = home_url( '/rebuild-pages-one.xml' );
		$leaf_two = home_url( '/rebuild-pages-two.xml' );
		$one = array( untrailingslashit( home_url( '/' ) ) );
		$two = array();
		for ( $index = 0; $index < 60; ++$index ) {
			if ( $index < 30 ) {
				$one[] = home_url( '/rebuild-page-' . $index . '/' );
			} else {
				$two[] = home_url( '/rebuild-page-' . $index . '/' );
			}
		}
		$two[] = $one[1];
		$this->sitemaps = array(
			$root => $this->xml( 'sitemapindex', array( $leaf_one, $leaf_two, $root ) ),
			$leaf_one => $this->xml( 'urlset', $one ),
			$leaf_two => $this->xml( 'urlset', $two ),
		);

		$job = HSPSC_Rebuild::start();
		$this->assertIsArray( $job );
		$this->assertSame( 'discovering', $job['state'] );
		$this->assertSame( 1, $job['total'] );
		$this->assertSame( array(), $this->requests );
		$this->assertArrayNotHasKey( HSPSC_Rebuild::OPTION, wp_load_alloptions() );
		$this->assertNotFalse( wp_next_scheduled( HSPSC_Rebuild::HOOK, array( $job['id'] ) ) );

		$_SERVER['HTTP_ACCEPT'] = '*/*';
		$first = HSPSC_Rebuild::run_batch( $job['id'] );
		$this->assertIsArray( $first );
		$this->assertSame( $root, $this->requests[0]['url'] );
		$this->assertLessThanOrEqual( HSPSC_Rebuild::BATCH_SIZE, count( $this->requests ) );
		wp_cache_flush();
		$this->assertSame( $job['id'], HSPSC_Rebuild::get_status()['id'] );

		$complete = $this->drain( $job['id'] );
		$this->assertSame( 'completed', $complete['state'] );
		$this->assertSame( 61, $complete['total'] );
		$this->assertSame( 61, $complete['processed'] );
		$this->assertSame( 61, $complete['cached'] );
		$this->assertTrue( $complete['discovery_complete'] );
		$this->assertCount( 25, $complete['results'] );
		$this->assertSame( 3, $complete['pages'] );
		$last = HSPSC_Rebuild::get_status( 99 );
		$this->assertSame( 3, $last['page'] );
		$this->assertCount( 11, $last['results'] );
		$this->assertFalse( wp_next_scheduled( HSPSC_Rebuild::HOOK, array( $job['id'] ) ) );
		$this->assertCount( 64, $this->requests );
		foreach ( array_slice( $this->requests, 3 ) as $request ) {
			$this->assertSame( $this->accept, $request['args']['headers']['Accept'] );
			$this->assertSame( array(), $request['args']['cookies'] );
			$this->assertSame( 0, $request['args']['redirection'] );
		}
		$this->assertArrayNotHasKey( 'accept', $complete );
	}

	public function test_admin_rebuild_warms_visible_wpml_roots_across_batches_using_their_internal_codes() {
		$screen  = get_current_screen();
		$visible = array(
			'en-us' => home_url( '/' ),
			'de'    => home_url( '/deutsch/' ),
			'fr'    => home_url( '/francais/' ),
			'it'    => home_url( '/italiano/' ),
			'es'    => home_url( '/espanol/' ),
		);
		$active  = $visible + array( 'pt' => home_url( '/portugues/' ) );
		$default = static function () {
			return 'en-us';
		};
		$hooks   = array(
			'wpml_current_language'   => $default,
			'wpml_default_language'   => $default,
			'wpml_active_languages'   => function () {
				$this->fail( 'An admin worker must not request the frontend language switcher.' );
			},
			'wpml_setting'            => static function ( $fallback, $name ) use ( $active ) {
				$settings = array(
					'active_languages' => array_keys( $active ),
					'hidden_languages' => array( 'pt' ),
				);
				return $settings[ $name ] ?? $fallback;
			},
			'wpml_language_is_active' => static function ( $value, $code ) use ( $active ) {
				return isset( $active[ $code ] );
			},
			'wpml_permalink'          => static function ( $base, $code ) use ( $active ) {
				return $active[ $code ] ?? null;
			},
		);
		$map                    = home_url( '/rebuild-sitemap.xml' );
		$article                = $visible['de'] . 'beispiel/';
		$this->sitemaps[ $map ] = $this->xml( 'urlset', array( $article ) );
		$expected               = array_flip( $visible ) + array( $article => 'de' );

		$GLOBALS['current_screen'] = WP_Screen::get( 'settings_page_hsp-smart-cache' );
		foreach ( $hooks as $hook => $callback ) {
			add_filter( $hook, $callback, 10, 2 );
		}
		try {
			$this->assertTrue( is_admin() );
			$job = HSPSC_Rebuild::start();
			$this->assertIsArray( $job );
			$this->assertSame( count( $visible ), $job['total'] );
			$complete = $this->drain( $job['id'] );
			$this->assertSame( 'completed', $complete['state'] );
			$this->assertSame( count( $expected ), $complete['cached'] );
			$this->assertSame( 0, $complete['skipped'] );
			$this->assertSame( 0, $complete['failed'] );
			$this->assertEqualsCanonicalizing( array_keys( $expected ), array_column( $complete['results'], 'url' ) );
			$this->assertEqualsCanonicalizing( array_merge( array( $map ), array_keys( $expected ) ), array_column( $this->requests, 'url' ) );

			// Compute the expected storage key independently of the worker and the HTTP fixture.
			foreach ( $expected as $url => $code ) {
				$key  = md5( 'v4|' . $url . '|language:' . $code );
				$file = HSPSC_PATH . '/pages/' . $key . '-' . md5( $this->accept ) . '.html';
				$this->assertFileExists( $file, $url );
				$this->assertSame( $this->html(), file_get_contents( $file ), $url );
			}
		} finally {
			foreach ( $hooks as $hook => $callback ) {
				remove_filter( $hook, $callback, 10 );
			}
			$GLOBALS['current_screen'] = $screen;
		}
	}

	public function test_worker_discovers_public_sitemaps_from_robots_only_after_the_purge() {
		$this->configure_sitemap( '' );
		$robots  = home_url( '/robots.txt' );
		$index   = home_url( '/sitemap.xml' );
		$second  = home_url( '/news-sitemap.xml' );
		$child   = home_url( '/post-sitemap.xml' );
		$post    = home_url( '/discovered-post/' );
		$news    = home_url( '/discovered-news/' );
		$private = add_query_arg( 'p', self::factory()->post->create( array( 'post_status' => 'private' ) ), home_url( '/' ) );
		$body    = implode(
			"\r\n",
			array(
				'User-agent: *',
				'# Sitemap: ' . home_url( '/ignored-comment.xml' ),
				'Sitemap: https://ignored-foreign.example/sitemap.xml',
				'Sitemap: ' . home_url( '/ignored-query.xml?token=ignored-secret' ),
				'Sitemap: ' . admin_url( 'ignored-admin.xml' ),
				'Sitemap: ' . $private,
				'Sitemap: ' . $index,
				'Sitemap: ' . $index,
				'sItEmAp: ' . $second . ' # Secondary sitemap',
			)
		);
		$this->sitemaps = array(
			$robots => $this->robots_response( $body ),
			$index  => $this->xml( 'sitemapindex', array( $child ) ),
			$second => $this->xml( 'urlset', array( $news ) ),
			$child  => $this->xml( 'urlset', array( $post ) ),
		);

		$file = HSPSC_Page::get_cache_file_path_for_url( home_url( '/before-discovery/' ) );
		$this->assertTrue( HSPSC_Utils::atomic_write( $file, 'old page' ) );
		$job = HSPSC_Rebuild::start();
		$this->assertIsArray( $job );
		$this->assertSame( 'discovering', HSPSC_Rebuild::get_status()['state'] );
		$this->assertFalse( HSPSC_Rebuild::get_status()['discovery_complete'] );
		$this->assertSame( array(), $this->requests );
		$this->assertFileExists( $file );

		$after_purge = function ( $preempt ) use ( $file ) {
			$this->assertFileDoesNotExist( $file );
			return $preempt;
		};
		$inspect     = function ( $checkpoint ) use ( $private ) {
			$this->assertStringNotContainsString( 'ignored-', wp_json_encode( $checkpoint ) );
			$this->assertNotContains( $private, array_column( $checkpoint['sitemaps'], 'url' ) );
			return $checkpoint;
		};
		add_filter( 'pre_http_request', $after_purge, 5 );
		add_filter( 'pre_update_option_' . HSPSC_Rebuild::OPTION, $inspect );
		try {
			$first = HSPSC_Rebuild::run_batch( $job['id'] );
			$this->assertIsArray( $first );
			$this->assertSame( $robots, $this->requests[0]['url'] );
			$this->assertSame( 0, $this->requests[0]['args']['redirection'] );
			$this->assertSame( array(), $this->requests[0]['args']['cookies'] );
			$this->assertSame( 'identity', $this->requests[0]['args']['headers']['Accept-Encoding'] );
			$this->assertLessThanOrEqual( HSPSC_Rebuild::BATCH_SIZE, count( $this->requests ) );
			$complete = $this->drain( $job['id'] );
		} finally {
			remove_filter( 'pre_update_option_' . HSPSC_Rebuild::OPTION, $inspect );
			remove_filter( 'pre_http_request', $after_purge, 5 );
		}
		$this->assertSame( 'completed', $complete['state'] );
		$this->assertTrue( $complete['discovery_complete'] );
		$this->assertSame( 3, $complete['cached'] );
		$this->assertEqualsCanonicalizing(
			array( $robots, $index, $second, $child, home_url( '/' ), $news, $post ),
			array_column( $this->requests, 'url' )
		);
	}

	/** @dataProvider unavailable_robots */
	public function test_robots_at_home_origin_falls_back_to_core_when_unusable( $status ) {
		$subdirectory = static function () {
			return 'https://rebuild.example:8443/site';
		};
		add_filter( 'pre_option_home', $subdirectory );
		try {
			$this->configure_sitemap( '' );
			$robots         = 'https://rebuild.example:8443/robots.txt';
			$core           = wp_sitemaps_get_server()->index->get_index_url();
			$body           = 200 === $status ? "Sitemap: /relative.xml\nSitemap: https://elsewhere.example/index.xml" : 'Sitemap: ' . home_url( '/ignored.xml' );
			$this->sitemaps = array(
				$robots => null === $status ? new WP_Error( 'fixture_http_error' ) : $this->robots_response( $body, $status ),
				$core   => '<urlset/>',
			);
			$job = HSPSC_Rebuild::start();
			$this->assertIsArray( $job );
			$done = $this->drain( $job['id'] );
			$this->assertSame( 'completed', $done['state'] );
			$this->assertTrue( $done['discovery_complete'] );
			$this->assertSame( array( $robots, $core, home_url( '/' ) ), array_column( $this->requests, 'url' ) );
		} finally {
			remove_filter( 'pre_option_home', $subdirectory );
		}
	}

	public static function unavailable_robots() {
		return array(
			'no usable directives' => array( 200 ),
			'redirect'             => array( 301 ),
			'server error'         => array( 503 ),
			'transport error'      => array( null ),
		);
	}

	public function test_interrupted_robots_lookup_resumes_at_the_core_sitemap() {
		$this->configure_sitemap( '' );
		$core = wp_sitemaps_get_server()->index->get_index_url();
		$this->sitemaps[ $core ] = '<urlset/>';
		$job = HSPSC_Rebuild::start();
		$abort = static function () {
			throw new RuntimeException( 'interrupted robots lookup' );
		};
		add_filter( 'pre_http_request', $abort, 5 );
		try {
			HSPSC_Rebuild::run_batch( $job['id'] );
			$this->fail( 'Expected the robots request to be interrupted.' );
		} catch ( RuntimeException $error ) {
			$this->assertSame( 'interrupted robots lookup', $error->getMessage() );
		} finally {
			remove_filter( 'pre_http_request', $abort, 5 );
		}
		$this->assertFalse( HSPSC_Rebuild::get_status()['discovery_complete'] );
		$done = $this->drain( $job['id'] );
		$this->assertSame( 'completed', $done['state'] );
		$this->assertSame( array( $core, home_url( '/' ) ), array_column( $this->requests, 'url' ) );
	}

	public function test_robots_sitemap_limit_and_discovery_bytes_are_accounted_for() {
		$this->configure_sitemap( '' );
		$robots = home_url( '/robots.txt' );
		$body   = '';
		for ( $i = 0; $i <= HSPSC_Rebuild::MAX_SITEMAPS; ++$i ) {
			$map = home_url( "/index-$i.xml" );
			$body .= "Sitemap: $map\n";
			$this->sitemaps[ $map ] = '<urlset/>';
		}
		$this->sitemaps[ $robots ] = $this->robots_response( $body );
		$job = HSPSC_Rebuild::start();
		$first = HSPSC_Rebuild::run_batch( $job['id'] );
		$stored = get_option( HSPSC_Rebuild::OPTION );
		$this->assertCount( HSPSC_Rebuild::MAX_SITEMAPS, $stored['sitemaps'] );
		$this->assertSame( strlen( $body ) + ( count( $this->requests ) - 1 ) * strlen( '<urlset/>' ), $stored['discovery_bytes'] );
		$this->assertSame( 'sitemap-count-limit', $first['results'][0]['reason'] );
		$this->assertFalse( $first['discovery_complete'] );
	}

	public function test_retry_reuses_the_discovered_sitemap_without_reading_robots_again() {
		$this->configure_sitemap( '' );
		$robots         = home_url( '/robots.txt' );
		$map            = home_url( '/seo-sitemap.xml' );
		$page           = home_url( '/discovered-on-retry/' );
		$this->sitemaps = array(
			$robots => $this->robots_response( 'Sitemap: ' . $map ),
			$map    => new WP_Error( 'fixture_http_error' ),
		);
		$job = HSPSC_Rebuild::start();
		$this->assertIsArray( $job );
		$failed = $this->drain( $job['id'] );
		$this->assertSame( 'failed', $failed['state'] );
		$this->assertTrue( $failed['retryable'] );
		$this->assertSame( array( $robots, $map, home_url( '/' ) ), array_column( $this->requests, 'url' ) );

		$this->requests         = array();
		$this->sitemaps[ $map ] = $this->xml( 'urlset', array( $page ) );
		$retry                  = HSPSC_Rebuild::retry( $job['id'] );
		$this->assertIsArray( $retry );
		$done = $this->drain( $retry['id'] );
		$this->assertSame( 'completed', $done['state'] );
		$this->assertSame( 2, $done['cached'] );
		$this->assertSame( array( $map, $page ), array_column( $this->requests, 'url' ) );
	}

	/** Schema migration discards old reports but never stops a newly redacted job. */
	public function test_upgrade_removes_legacy_unredacted_results_once() {
		update_option( HSPSC_Rebuild::OPTION, array( 'url' => home_url( '/?token=legacy' ) ), false );
		update_option( 'hspsc_cache_schema', 6 );
		HSPSC_Plugin::maybe_upgrade_cache_schema();
		$this->assertFalse( get_option( HSPSC_Rebuild::OPTION ) );
		$job = HSPSC_Rebuild::start();
		$this->assertTrue( HSPSC_Rebuild::reset( true ) );
		$this->assertSame( $job['id'], HSPSC_Rebuild::get_status()['id'] );
	}

	/** Even the first checkpoint must exclude secrets, including sitemap credentials. */
	public function test_excluded_sitemap_query_is_never_saved_or_retried() {
		$this->configure_sitemap( home_url( '/index.xml?token=private-fixture' ) );
		$job = HSPSC_Rebuild::start();
		$this->assertIsArray( $job );
		$stored = get_option( HSPSC_Rebuild::OPTION );
		$this->assertStringNotContainsString( 'private-fixture', wp_json_encode( $stored ) );
		$this->assertSame( 'excluded', reset( $stored['sitemaps'] )['reason'] );
		$done = $this->drain( $job['id'] );
		$this->assertFalse( $done['retryable'] );
		$this->assertSame( array( home_url( '/' ) ), array_column( $this->requests, 'url' ) );
	}

	public function test_retry_processes_failed_sitemap_and_page_only_and_preserves_public_files() {
		$root = home_url( '/rebuild-sitemap.xml' );
		$good_leaf = home_url( '/rebuild-good-leaf.xml' );
		$bad_leaf = add_query_arg( array( 'paged' => 1, 'sitemap' => 'posts', 'sitemap-subtype' => 'post' ), home_url( '/' ) );
		$good_page = add_query_arg( 'cat', 7, home_url( '/' ) );
		$bad_page = add_query_arg( 'author', 8, home_url( '/' ) );
		$new_page = home_url( '/rebuild-newly-discovered-page/' );
		$private = add_query_arg( array( 'token' => 'mock-secret-value', 'cat' => 'not-a-number', 'sitemap' => 'invalid/value' ), home_url( '/private-link/' ) );
		$this->sitemaps = array(
			$root => $this->xml( 'sitemapindex', array( $good_leaf, $bad_leaf ) ),
			$good_leaf => $this->xml( 'urlset', array( $good_page, $bad_page, $private ) ),
			$bad_leaf => new WP_Error( 'fixture_http_error', 'internal HTTP error text' ),
		);
		$this->failing_pages[ $bad_page ] = true;

		$job = HSPSC_Rebuild::start();
		$this->assertIsArray( $job );
		$inspect = function ( $checkpoint ) {
			$this->assertStringNotContainsString( 'mock-secret-value', wp_json_encode( $checkpoint ) );
			return $checkpoint;
		};
		add_filter( 'pre_update_option_' . HSPSC_Rebuild::OPTION, $inspect );
		try {
			$failed = $this->drain( $job['id'] );
		} finally {
			remove_filter( 'pre_update_option_' . HSPSC_Rebuild::OPTION, $inspect );
		}
		$this->assertSame( 'failed', $failed['state'] );
		$this->assertSame( 2, $failed['cached'] );
		$this->assertSame( 1, $failed['failed'] );
		$this->assertSame( 1, $failed['skipped'] );
		$this->assertFalse( $failed['discovery_complete'] );
		$this->assertSame( 1, $failed['discovery_failed'] );
		$this->assertTrue( $failed['retryable'] );
		$this->assertNotContains( $private, array_column( $this->requests, 'url' ) );
		$this->assertStringNotContainsString( 'mock-secret-value', wp_json_encode( $failed ) );
		$this->assertStringNotContainsString( 'mock-secret-value', wp_json_encode( get_option( HSPSC_Rebuild::OPTION ) ) );
		$this->assertStringNotContainsString( 'internal HTTP error text', wp_json_encode( $failed ) );
		$reported = array_column( $failed['results'], 'url' );
		$this->assertContains( $good_page, $reported );
		$this->assertContains( $bad_page, $reported );
		$this->assertContains( $bad_leaf, $reported );
		$this->assertContains( home_url( '/private-link/' ), $reported );
		$good_file = HSPSC_Page::get_cache_file_path_for_url( $good_page );
		$this->assertFileExists( $good_file );
		file_put_contents( $good_file, 'already successful public page' );

		$this->requests = array();
		$this->sitemaps[ $bad_leaf ] = $this->xml( 'urlset', array( $bad_page, $new_page ) );
		$this->failing_pages = array();
		$this->assertTrue( wp_schedule_single_event( time() + 60, HSPSC_Rebuild::HOOK, array( $job['id'] ) ) );
		$retry = HSPSC_Rebuild::retry( $job['id'] );
		$this->assertIsArray( $retry );
		$this->assertNotSame( $job['id'], $retry['id'] );
		$this->assertSame( 'discovering', $retry['state'] );
		$this->assertSame( 2, $retry['cached'] );
		$this->assertFalse( wp_next_scheduled( HSPSC_Rebuild::HOOK, array( $job['id'] ) ) );
		$this->assertNotFalse( wp_next_scheduled( HSPSC_Rebuild::HOOK, array( $retry['id'] ) ) );
		$this->assertSame( 'hspsc_rebuild_stale_job', HSPSC_Rebuild::run_batch( $job['id'] )->get_error_code() );
		$this->assertSame( 'hspsc_rebuild_stale_job', HSPSC_Rebuild::retry( $job['id'] )->get_error_code() );
		$this->assertSame( array(), $this->requests );
		$complete = $this->drain( $retry['id'] );

		$this->assertSame( 'completed', $complete['state'] );
		$this->assertTrue( $complete['discovery_complete'] );
		$this->assertSame( 4, $complete['cached'] );
		$this->assertSame( 1, $complete['skipped'] );
		$this->assertSame( array( $bad_leaf, $bad_page, $new_page ), array_column( $this->requests, 'url' ) );
		$this->assertSame( 'already successful public page', file_get_contents( $good_file ) );
	}

	public function test_explicit_navigation_accept_is_validated_and_used_without_changing_request_state() {
		$url = home_url( '/rebuild-ajax-navigation-accept/' );
		$_SERVER['HTTP_ACCEPT'] = '*/*';
		foreach ( array( array( 'text/html' ), "text/html\r\nInjected: value" ) as $invalid ) {
			$result = HSPSC_Rebuild::start( $url, $invalid );
			$this->assertWPError( $result );
			$this->assertSame( 'hspsc_rebuild_invalid_accept', $result->get_error_code() );
		}
		$this->assertSame( array(), HSPSC_Rebuild::get_status() );
		$job = HSPSC_Rebuild::start( $url, $this->accept );
		$this->assertIsArray( $job );
		$this->assertSame( '*/*', $_SERVER['HTTP_ACCEPT'] );
		$this->assertSame( 'completed', $this->drain( $job['id'] )['state'] );
		$this->assertSame( $this->accept, $this->requests[0]['args']['headers']['Accept'] );
		$this->assertSame( '*/*', $_SERVER['HTTP_ACCEPT'] );
	}

	public function test_targeted_job_removes_all_public_variants_of_only_the_target() {
		$this->configure_sitemap( '' );
		$url = home_url( '/rebuild-target/' );
		$file = HSPSC_Page::get_cache_file_path_for_url( $url );
		$_SERVER['HTTP_ACCEPT'] = 'text/html,image/webp';
		$other_variant = HSPSC_Page::get_cache_file_path_for_url( $url );
		$_SERVER['HTTP_ACCEPT'] = $this->accept;
		$unrelated = HSPSC_Page::get_cache_file_path_for_url( home_url( '/unrelated-rebuild-page/' ) );
		$private = HSPSC_PATH . '/pages/private/rebuild-private-marker.php';
		$asset = HSPSC_PATH . '/assets/rebuild-preserve.min.js';
		$object = HSPSC_PATH . '/object/rebuild-preserve.php';
		wp_mkdir_p( dirname( $private ) );
		foreach ( array( $file, $other_variant, $unrelated, $private, $asset, $object ) as $marker ) {
			file_put_contents( $marker, '<?php exit; // existing file' );
		}

		try {
			$this->assertWPError( HSPSC_Rebuild::start( admin_url( 'options-general.php' ) ) );
			$this->assertWPError( HSPSC_Rebuild::start( 'https://outside.example/rebuild/' ) );
			$this->assertSame( array(), HSPSC_Rebuild::get_status() );
			$this->assertFileExists( $file );
			$job = HSPSC_Rebuild::start( $url );
			$this->assertIsArray( $job );
			$this->assertSame( 'running', $job['state'] );
			$this->assertSame( 'hspsc_rebuild_active', HSPSC_Rebuild::start()->get_error_code() );
			$stale = HSPSC_Rebuild::run_batch( wp_generate_uuid4() );
			$this->assertWPError( $stale );
			$this->assertSame( 'hspsc_rebuild_stale_job', $stale->get_error_code() );
			$this->assertFileExists( $other_variant );
			$this->assertSame( array(), $this->requests );

			$complete = $this->drain( $job['id'] );
			$this->assertSame( 'completed', $complete['state'] );
			$this->assertSame( 1, $complete['cached'] );
			$this->assertSame( array( $url ), array_column( $this->requests, 'url' ) );
			$this->assertFileDoesNotExist( $other_variant );
			$this->assertSame( $this->html(), file_get_contents( $file ) );
			foreach ( array( $unrelated, $private, $asset, $object ) as $marker ) {
				$this->assertFileExists( $marker );
			}
		} finally {
			foreach ( array( $file, $other_variant, $unrelated, $private, $asset, $object ) as $marker ) {
				wp_delete_file( $marker );
			}
		}
	}

	public function test_interrupted_worker_leaves_a_checkpoint_and_scheduled_recovery() {
		$url = home_url( '/rebuild-interrupted/' );
		$job = HSPSC_Rebuild::start( $url );
		$this->assertIsArray( $job );
		$args = array( $job['id'] );
		wp_clear_scheduled_hook( HSPSC_Rebuild::HOOK, $args );
		$abort = function () use ( $args ) {
			$this->assertNotFalse( wp_next_scheduled( HSPSC_Rebuild::HOOK, $args ) );
			$this->assertNotNull( get_option( HSPSC_Rebuild::OPTION )['in_flight'] );
			throw new RuntimeException( 'worker interrupted' );
		};
		add_filter( 'pre_http_request', $abort, 5 );
		try {
			HSPSC_Rebuild::run_batch( $job['id'] );
			$this->fail( 'The simulated interruption was not observed.' );
		} catch ( RuntimeException $error ) {
			$this->assertSame( 'worker interrupted', $error->getMessage() );
		} finally {
			remove_filter( 'pre_http_request', $abort, 5 );
		}

		$recovered = HSPSC_Rebuild::run_batch( $job['id'] );
		$this->assertIsArray( $recovered );
		$this->assertSame( 'failed', $recovered['state'] );
		$this->assertSame( 'worker-interrupted', $recovered['results'][0]['reason'] );
		$this->assertSame( array(), $this->requests );
		$this->assertTrue( $recovered['retryable'] );

		$retry = HSPSC_Rebuild::retry( $job['id'] );
		$this->assertIsArray( $retry );
		$this->assertSame( 'completed', $this->drain( $retry['id'] )['state'] );
		$this->assertSame( array( $url ), array_column( $this->requests, 'url' ) );
	}

	public function test_worker_bypasses_a_stale_negative_option_cache_entry() {
		$url = home_url( '/rebuild-option-refresh/' );
		$job = HSPSC_Rebuild::start( $url );
		$this->assertIsArray( $job );
		$missing = wp_cache_get( 'notoptions', 'options' );
		$missing = is_array( $missing ) ? $missing : array();
		wp_cache_set( 'notoptions', array( HSPSC_Rebuild::OPTION => true ) + $missing, 'options' );
		$this->assertSame( array(), HSPSC_Rebuild::get_status() );
		try {
			$this->assertSame( 'completed', $this->drain( $job['id'] )['state'] );
			$this->assertSame( array( $url ), array_column( $this->requests, 'url' ) );
		} finally {
			wp_cache_delete( 'notoptions', 'options' );
		}
	}

	public function test_sitemap_depth_bound_is_reported_as_incomplete_discovery() {
		$root = home_url( '/rebuild-depth-0.xml' );
		$this->configure_sitemap( $root );
		for ( $level = 0; $level <= HSPSC_Rebuild::MAX_SITEMAP_DEPTH; ++$level ) {
			$this->sitemaps[ home_url( '/rebuild-depth-' . $level . '.xml' ) ] = $this->xml(
				'sitemapindex',
				array( home_url( '/rebuild-depth-' . ( $level + 1 ) . '.xml' ) )
			);
		}
		$job = HSPSC_Rebuild::start();
		$this->assertIsArray( $job );
		$result = $this->drain( $job['id'] );
		$this->assertSame( 'failed', $result['state'] );
		$this->assertSame( 1, $result['discovery_failed'] );
		$this->assertFalse( $result['discovery_complete'] );
		$this->assertFalse( $result['retryable'] );
		$this->assertSame( 'sitemap-depth-limit', $result['results'][0]['reason'] );
		$this->assertSame( 'sitemap', $result['results'][0]['type'] );
		$this->assertCount( HSPSC_Rebuild::MAX_SITEMAP_DEPTH + 2, $this->requests );
	}

	public function test_sitemap_document_cap_reports_omitted_discovery() {
		$root = home_url( '/rebuild-sitemap.xml' );
		$children = array();
		for ( $index = 0; $index <= HSPSC_Rebuild::MAX_SITEMAPS; ++$index ) {
			$url = home_url( '/rebuild-child-' . $index . '.xml' );
			$children[] = $url;
			$this->sitemaps[ $url ] = '<urlset/>';
		}
		$this->sitemaps[ $root ] = $this->xml( 'sitemapindex', $children );
		$job = HSPSC_Rebuild::start();
		$this->assertIsArray( $job );
		$result = HSPSC_Rebuild::run_batch( $job['id'] );
		$this->assertIsArray( $result );
		$this->assertSame( 'discovering', $result['state'] );
		$this->assertSame( 1, $result['discovery_failed'] );
		$this->assertSame( 'sitemap-count-limit', $result['results'][0]['reason'] );
		$this->assertSame( HSPSC_Rebuild::MAX_SITEMAPS, count( get_option( HSPSC_Rebuild::OPTION )['sitemaps'] ) );
	}

	public function test_busy_worker_keeps_a_cron_continuation_without_duplicate_requests() {
		$job = HSPSC_Rebuild::start( home_url( '/rebuild-lock-target/' ) );
		$this->assertIsArray( $job );
		$args = array( $job['id'] );
		wp_clear_scheduled_hook( HSPSC_Rebuild::HOOK, $args );
		$handle = fopen( HSPSC_PATH . '/.rebuild-lock', 'c+b' );
		$this->assertIsResource( $handle );
		try {
			$this->assertTrue( flock( $handle, LOCK_EX ) );
			$busy = HSPSC_Rebuild::run_batch( $job['id'] );
			$this->assertWPError( $busy );
			$this->assertSame( 'hspsc_rebuild_busy', $busy->get_error_code() );
			$this->assertSame( array(), $this->requests );
			$this->assertNotFalse( wp_next_scheduled( HSPSC_Rebuild::HOOK, $args ) );
		} finally {
			flock( $handle, LOCK_UN );
			fclose( $handle );
		}
		$this->assertSame( 'completed', $this->drain( $job['id'] )['state'] );
	}

	public function test_start_saves_the_job_before_scheduling_and_records_scheduler_failure() {
		$url = home_url( '/rebuild-schedule-failure/' );
		$file = HSPSC_Page::get_cache_file_path_for_url( $url );
		file_put_contents( $file, 'existing cached page' );
		$scheduled_id = '';
		$filter = function ( $preempt, $event ) use ( &$scheduled_id ) {
			if ( HSPSC_Rebuild::HOOK !== $event->hook ) {
				return $preempt;
			}
			$scheduled_id = $event->args[0];
			$this->assertSame( $scheduled_id, HSPSC_Rebuild::get_status()['id'] );
			return false;
		};
		add_filter( 'pre_schedule_event', $filter, 10, 2 );
		try {
			$result = HSPSC_Rebuild::start( $url );
			$this->assertWPError( $result );
			$this->assertSame( 'hspsc_rebuild_schedule', $result->get_error_code() );
			$status = HSPSC_Rebuild::get_status();
			$this->assertSame( $scheduled_id, $status['id'] );
			$this->assertSame( 'failed', $status['state'] );
			$this->assertSame( 'schedule-failed', $status['failure'] );
			$this->assertGreaterThan( 0, $status['finished_at'] );
			$this->assertSame( 'existing cached page', file_get_contents( $file ) );
			$this->assertSame( array(), $this->requests );
		} finally {
			remove_filter( 'pre_schedule_event', $filter, 10 );
		}
	}

	public function test_consumed_event_with_failed_successor_preserves_progress_and_releases_the_job() {
		$root = home_url( '/rebuild-sitemap.xml' );
		$pages = array();
		for ( $index = 0; $index < HSPSC_Rebuild::BATCH_SIZE + 1; ++$index ) {
			$pages[] = home_url( '/rebuild-schedule-interrupted-' . $index . '/' );
		}
		$this->sitemaps[ $root ] = $this->xml( 'urlset', $pages );
		$job = HSPSC_Rebuild::start();
		$this->assertIsArray( $job );
		$before = HSPSC_Rebuild::run_batch( $job['id'] );
		$this->assertIsArray( $before );
		$this->assertSame( 'running', $before['state'] );
		$this->assertGreaterThan( 0, $before['cached'] );
		$requests = $this->requests;
		wp_clear_scheduled_hook( HSPSC_Rebuild::HOOK, array( $job['id'] ) );
		$filter = static function ( $preempt, $event ) {
			return HSPSC_Rebuild::HOOK === $event->hook ? false : $preempt;
		};
		add_filter( 'pre_schedule_event', $filter, 10, 2 );
		try {
			$result = HSPSC_Rebuild::run_batch( $job['id'] );
			$this->assertWPError( $result );
			$this->assertSame( 'hspsc_rebuild_schedule', $result->get_error_code() );
			$status = HSPSC_Rebuild::get_status();
			$this->assertSame( 'failed', $status['state'] );
			$this->assertSame( 'schedule-failed', $status['failure'] );
			$this->assertSame( $before['cached'], $status['cached'] );
			$this->assertSame( $before['results'], $status['results'] );
			$this->assertSame( $requests, $this->requests );
			$this->assertFalse( wp_next_scheduled( HSPSC_Rebuild::HOOK, array( $job['id'] ) ) );
		} finally {
			remove_filter( 'pre_schedule_event', $filter, 10 );
		}
		$replacement = HSPSC_Rebuild::start( $pages[0] );
		$this->assertIsArray( $replacement );
		$this->assertNotSame( $job['id'], $replacement['id'] );
	}

	private function drain( $id ) {
		for ( $attempt = 0; $attempt < 100; ++$attempt ) {
			$result = HSPSC_Rebuild::run_batch( $id );
			$this->assertIsArray( $result );
			if ( in_array( $result['state'], array( 'completed', 'failed' ), true ) ) {
				return $result;
			}
		}
		$this->fail( 'The fixture rebuild did not complete within the batch bound.' );
	}

	private function xml( $kind, $urls ) {
		$entry = 'sitemapindex' === $kind ? 'sitemap' : 'url';
		$body = '<' . $kind . '>';
		foreach ( $urls as $url ) {
			$body .= '<' . $entry . '><loc>' . htmlspecialchars( $url, ENT_QUOTES | ENT_XML1, 'UTF-8' ) . '</loc></' . $entry . '>';
		}
		return $body . '</' . $kind . '>';
	}

	private function html() {
		return '<!doctype html><html><body><p>Verified rebuilt page</p></body></html>';
	}

	private function robots_response( $body, $status = 200 ) {
		return array(
			'response' => array( 'code' => $status ),
			'headers'  => array( 'content-type' => 'text/plain; charset=UTF-8' ),
			'body'     => $body,
		);
	}

	public function mock_http( $preempt, $args, $url ) {
		$this->requests[] = array( 'url' => $url, 'args' => $args );
		if ( isset( $this->sitemaps[ $url ] ) ) {
			$fixture = $this->sitemaps[ $url ];
			return is_string( $fixture ) ? array( 'response' => array( 'code' => 200 ), 'body' => $fixture ) : $fixture;
		}
		if ( isset( $this->failing_pages[ $url ] ) ) {
			return new WP_Error( 'fixture_page_error', 'internal HTTP error text' );
		}
		$original_accept = $_SERVER['HTTP_ACCEPT'];
		$_SERVER['HTTP_ACCEPT'] = $args['headers']['Accept'];
		try {
			$file = HSPSC_Page::get_cache_file_path_for_url( $url );
		} finally {
			$_SERVER['HTTP_ACCEPT'] = $original_accept;
		}
		$this->assertIsString( $file );
		$this->assertTrue( HSPSC_Utils::atomic_write( $file, $this->html() ) );
		return array(
			'response' => array( 'code' => 200 ),
			'headers' => array( 'content-type' => 'text/html; charset=UTF-8', 'x-hspsc-cache' => 'MISS' ),
			'body' => $this->html(),
			'cookies' => array(),
		);
	}
}
