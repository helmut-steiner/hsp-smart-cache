<?php

class HSPSC_Updater_FS_Mock {
	public $files = array();

	public function is_file( $path ) {
		return isset( $this->files[ $path ] );
	}

	public function get_contents( $path ) {
		return $this->files[ $path ];
	}

	public function delete( $path ) {
		throw new RuntimeException( 'The updater must never delete extracted directories.' );
	}

	public function move( $path ) {
		throw new RuntimeException( 'The updater must never move extracted directories.' );
	}
}

class HSPSC_Updater_Test extends WP_UnitTestCase {
	private $original_wp_filesystem;

	public function set_up(): void {
		parent::set_up();
		global $wp_filesystem;
		$this->original_wp_filesystem = $wp_filesystem;
	}

	public function tear_down(): void {
		global $wp_filesystem;
		$wp_filesystem = $this->original_wp_filesystem;
		delete_site_transient( HSPSC_Updater::RELEASE_TRANSIENT );
		delete_site_transient( HSPSC_Updater::README_TRANSIENT );
		parent::tear_down();
	}

	private function release( $version = '9.9.9' ) {
		$name = 'hsp-smart-cache-v' . $version . '.zip';
		return array(
			'tag_name'    => 'v' . $version,
			'draft'       => false,
			'prerelease'  => false,
			'zipball_url' => 'https://api.github.com/repos/helmut-steiner/hsp-smart-cache/zipball/v' . $version,
			'assets'      => array(
				array(
					'name'                 => $name,
					'state'                => 'uploaded',
					'size'                 => 412574,
					'browser_download_url' => 'https://github.com/helmut-steiner/hsp-smart-cache/releases/download/v' . $version . '/' . $name,
				),
			),
		);
	}

	/**
	 * WordPress reads requirements from the main header during ZIP replacement.
	 */
	public function test_wordpress_recognizes_the_supported_runtime_requirements() {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugin_data = get_plugin_data( dirname( __DIR__ ) . '/hsp-smart-cache.php', false, false );
		$readme_data = get_file_data(
			dirname( __DIR__ ) . '/readme.txt',
			array(
				'RequiresWP'  => 'Requires at least',
				'RequiresPHP' => 'Requires PHP',
				'Tested'      => 'Tested up to',
			)
		);

		$this->assertSame( '7.1.3', $plugin_data['RequiresWP'] );
		$this->assertSame( '8.4', $plugin_data['RequiresPHP'] );
		$this->assertSame( $plugin_data['RequiresWP'], $readme_data['RequiresWP'] );
		$this->assertSame( $plugin_data['RequiresPHP'], $readme_data['RequiresPHP'] );
		$this->assertSame( '7.1.3', $readme_data['Tested'] );
	}

	/**
	 * Checks the runtime policy exposed by every custom updater response.
	 *
	 * @param object $metadata Update or plugin-information metadata.
	 * @return void
	 */
	private function assert_supported_requirements( $metadata ) {
		$this->assertSame( '7.1.3', $metadata->requires );
		$this->assertSame( '8.4', $metadata->requires_php );
		$this->assertSame( '7.1.3', $metadata->tested );
	}

	public function test_filter_update_transient_selects_the_matching_release_asset() {
		$release = $this->release();
		array_unshift(
			$release['assets'],
			array(
				'name'                 => 'other.zip',
				'state'                => 'uploaded',
				'browser_download_url' => 'https://example.com/other.zip',
			)
		);
		set_site_transient( HSPSC_Updater::RELEASE_TRANSIENT, $release );
		$transient = (object) array( 'checked' => array( HSPSC_BASENAME => HSPSC_VERSION ) );
		$result    = HSPSC_Updater::filter_update_transient( $transient );
		$offer     = $result->response[ HSPSC_BASENAME ];
		$this->assertSame( '9.9.9', $offer->new_version );
		$this->assertSame( $release['assets'][1]['browser_download_url'], $offer->package );
		$this->assert_supported_requirements( $offer );
		$this->assertSame( $offer, apply_filters( 'site_transient_update_plugins', $result )->response[ HSPSC_BASENAME ] );

		$offer->package = $release['zipball_url'];
		$this->assertArrayNotHasKey( HSPSC_BASENAME, apply_filters( 'site_transient_update_plugins', $result )->response );
	}

	public function test_filter_update_transient_clears_stale_response_for_same_version() {
		set_site_transient( HSPSC_Updater::RELEASE_TRANSIENT, $this->release( HSPSC_VERSION ) );
		$transient = (object) array(
			'checked'  => array( HSPSC_BASENAME => HSPSC_VERSION ),
			'response' => array( HSPSC_BASENAME => (object) array( 'new_version' => '9.9.9' ) ),
		);

		$result = HSPSC_Updater::filter_update_transient( $transient );
		$this->assertArrayNotHasKey( HSPSC_BASENAME, $result->response );
		$this->assertSame( HSPSC_VERSION, $result->no_update[ HSPSC_BASENAME ]->new_version );
		$this->assert_supported_requirements( $result->no_update[ HSPSC_BASENAME ] );
	}

	public function test_invalid_or_unavailable_releases_remove_only_the_plugins_old_offer() {
		$valid    = $this->release();
		$releases = array(
			'cached failure'  => array(),
			'source only'     => array_merge( $valid, array( 'assets' => array() ) ),
			'draft'           => array_merge( $valid, array( 'draft' => true ) ),
			'prerelease'      => array_merge( $valid, array( 'prerelease' => true ) ),
			'wrong tag'       => array_merge( $valid, array( 'tag_name' => 'v9.9.8' ) ),
			'unstable tag'    => $this->release( '9.9.9-beta' ),
			'leading zero'    => $this->release( '09.9.9' ),
			'unverified flag' => array_diff_key( $valid, array( 'draft' => true ) ),
		);
		foreach ( array( 'name' => 'other.zip', 'state' => 'starter', 'size' => 0, 'browser_download_url' => 'https://example.com/hsp-smart-cache-v9.9.9.zip' ) as $key => $value ) {
			$releases[ $key ]                        = $valid;
			$releases[ $key ]['assets'][0][ $key ] = $value;
		}
		$foreign = (object) array( 'package' => 'other.zip' );
		foreach ( $releases as $case => $release ) {
			set_site_transient( HSPSC_Updater::RELEASE_TRANSIENT, $release );
			$transient = (object) array(
				'checked'  => array( HSPSC_BASENAME => HSPSC_VERSION ),
				'response' => array(
					HSPSC_BASENAME => (object) array(
						'new_version' => '9.9.9',
						'package'     => $valid['zipball_url'],
					),
					'other'        => $foreign,
				),
			);
			$this->assertArrayNotHasKey( HSPSC_BASENAME, HSPSC_Updater::filter_cached_offer( clone $transient )->response, $case );
			$result = HSPSC_Updater::filter_update_transient( $transient );
			$this->assertSame( array( 'other' => $foreign ), $result->response, $case );
			$this->assertSame( '', $result->no_update[ HSPSC_BASENAME ]->package, $case );
			$args = (object) array( 'slug' => HSPSC_Updater::SLUG );
			$this->assertFalse( HSPSC_Updater::filter_plugins_api( false, 'plugin_information', $args ), $case );
		}
	}

	public function test_filter_plugins_api_returns_plugin_information() {
		$release                 = $this->release( '1.2.3' );
		$release['body']         = "Line 1\nLine 2";
		$release['published_at'] = '2026-01-05T00:00:00Z';
		set_site_transient( HSPSC_Updater::RELEASE_TRANSIENT, $release );
		set_site_transient(
			HSPSC_Updater::README_TRANSIENT,
			array(
				'1.2.3' => "=== HSP Smart Cache ===\n\n== Description ==\nRemote GitHub release description.\n\n== Changelog ==\n= 1.2.3 =\n* Remote GitHub changelog entry.\n",
			)
		);

		$args = (object) array( 'slug' => HSPSC_Updater::SLUG );

		$result = HSPSC_Updater::filter_plugins_api( false, 'plugin_information', $args );

		$this->assertIsObject( $result );
		$this->assertSame( HSPSC_Updater::SLUG, $result->slug );
		$this->assertSame( '1.2.3', $result->version );
		$this->assertSame( $release['assets'][0]['browser_download_url'], $result->download_link );
		$this->assertStringContainsString( 'Remote GitHub release description', $result->sections['description'] );
		$this->assertStringContainsString( '1.2.3', $result->sections['changelog'] );
		$this->assertStringContainsString( 'Remote GitHub changelog entry', $result->sections['changelog'] );
		$this->assert_supported_requirements( $result );
	}

	/** @dataProvider core_update_arguments */
	public function test_source_selection_requires_the_expected_folder_main_file_and_version( $bulk ) {
		global $wp_filesystem;
		$wp_filesystem = new HSPSC_Updater_FS_Mock();
		$root          = '/tmp/upgrade/package/';
		$source        = $root . 'hsp-smart-cache/';
		$main          = $source . 'hsp-smart-cache.php';
		$extra         = array(
			'plugin'      => HSPSC_BASENAME,
			'temp_backup' => array(
				'slug' => 'hsp-smart-cache',
				'src'  => WP_PLUGIN_DIR,
				'dir'  => 'plugins',
			),
		);
		if ( ! $bulk ) {
			$extra['action'] = 'update';
			$extra['type']   = 'plugin';
		}
		set_site_transient( HSPSC_Updater::RELEASE_TRANSIENT, $this->release() );
		$updates = HSPSC_Updater::filter_update_transient( (object) array( 'checked' => array( HSPSC_BASENAME => HSPSC_VERSION ) ) );
		$fixture = static function () use ( $updates ) {
			return $updates;
		};
		add_filter( 'pre_site_transient_update_plugins', $fixture );
		try {
			$this->assertWPError( HSPSC_Updater::filter_upgrader_source_selection( $source, $root, null, $extra ) );
			$wp_filesystem->files[ $main ] = "<?php\n/**\n * Plugin Name: HSP Smart Cache\n * Version: 9.9.8\n */";
			$this->assertWPError( HSPSC_Updater::filter_upgrader_source_selection( $source, $root, null, $extra ) );
			$wp_filesystem->files[ $main ] = str_replace( '9.9.8', '9.9.9', $wp_filesystem->files[ $main ] );
			$this->assertSame( $source, HSPSC_Updater::filter_upgrader_source_selection( $source, $root, null, $extra ) );
			foreach ( array( $root, $root . 'hsp-smart-cache-abcdef/', '/tmp/other/hsp-smart-cache/' ) as $wrong ) {
				$this->assertWPError( HSPSC_Updater::filter_upgrader_source_selection( $wrong, $root, null, $extra ) );
			}
			$extra['temp_backup']['slug'] = 'other';
			$this->assertWPError( HSPSC_Updater::filter_upgrader_source_selection( $source, $root, null, $extra ) );
			$extra['plugin'] = 'other/other.php';
			$this->assertSame( $root, HSPSC_Updater::filter_upgrader_source_selection( $root, $root, null, $extra ) );
		} finally {
			remove_filter( 'pre_site_transient_update_plugins', $fixture );
		}
	}

	public static function core_update_arguments() {
		return array( 'single' => array( false ), 'bulk' => array( true ) );
	}
}
