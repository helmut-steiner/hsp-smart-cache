<?php
/**
 * Run separately with WP_MULTISITE=1 via PHPUnit in a disposable test install.
 *
 * @package HSPSC
 */

/** Exercises WordPress network capabilities and switch_to_blog() against real sites. */
class MultisiteObjectCacheTest extends WP_UnitTestCase {
	/** Only an authorized request at the primary site may manage the drop-in. */
	public function test_site_changes_cannot_replace_the_network_dropin() {
		$this->assertTrue( is_multisite(), 'Set WP_MULTISITE=1 for this suite.' );
		$target = WP_CONTENT_DIR . '/object-cache.php';
		$this->assertFileDoesNotExist( $target );
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$site  = self::factory()->blog->create();
		wp_set_current_user( $admin );
		$this->assertFalse( HSPSC_Object::can_manage_dropin() );
		$this->assertFalse( HSPSC_Object::install_dropin() );
		grant_super_admin( $admin );
		try {
			$this->assertTrue( HSPSC_Object::can_manage_dropin() );
			$this->assertTrue( HSPSC_Object::install_dropin() );
			$this->assertFileExists( $target );
			$generation = file_get_contents( HSPSC_PATH . '/.object-cache-generation' );
			switch_to_blog( $site );
			try {
				$this->assertFalse( HSPSC_Object::can_manage_dropin() );
				HSPSC_Settings::ensure_defaults();
				update_option( HSPSC_Settings::OPTION_KEY, array( 'object_cache' => true ) );
				$this->assertFalse( get_option( HSPSC_Settings::OPTION_KEY )['object_cache'] );
				HSPSC_Object::sync_dropin();
				$this->assertFalse( HSPSC_Object::remove_dropin() );
				$this->assertFileExists( $target );
				$this->assertSame( $generation, file_get_contents( HSPSC_PATH . '/.object-cache-generation' ) );
			} finally {
				restore_current_blog();
			}
			$this->assertTrue( HSPSC_Object::remove_dropin() );
			$this->assertFileDoesNotExist( $target );
		} finally {
			HSPSC_Object::remove_dropin();
			revoke_super_admin( $admin );
			wp_set_current_user( 0 );
		}
	}
}
