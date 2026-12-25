<?php
/**
 * Object-cache drop-in installation and storage migration.
 *
 * @package HSPSC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages the owned object-cache drop-in without touching another provider.
 */
class HSPSC_Object {
	const SECURITY_REVISION        = 1;
	const SECURITY_REVISION_OPTION = 'hspsc_object_cache_security_revision';

	/**
	 * Synchronizes the owned drop-in when its configuration or security revision changes.
	 *
	 * @return void
	 */
	public static function init() {
		if ( is_multisite() ) {
			// A subsite's local options must never install or remove the shared drop-in during bootstrap.
			add_filter( 'pre_update_option_' . HSPSC_Settings::OPTION_KEY, array( __CLASS__, 'protect_network_setting' ), 10, 2 );
			return;
		}
		// Refresh an owned installed template after a plugin update, including security fixes.
		if ( ! HSPSC_Settings::get( 'object_cache' ) && (int) get_option( self::SECURITY_REVISION_OPTION, 0 ) >= self::SECURITY_REVISION ) {
			$target = WP_CONTENT_DIR . '/object-cache.php';
			if ( is_link( $target ) || ! file_exists( $target ) || ! self::is_own_dropin( $target ) ) {
				return;
			}
		}
		self::sync_dropin();
	}

	/**
	 * Limits installation-wide drop-in changes to one network administrator context.
	 *
	 * @return bool Whether this site and user can change the shared drop-in.
	 */
	public static function can_manage_dropin() {
		return ! is_multisite() || ( is_main_network() && is_main_site() && current_user_can( 'manage_network_options' ) );
	}

	/**
	 * Preserves the network administrator's choice when a site administrator saves other settings.
	 *
	 * @param array       $settings Incoming settings.
	 * @param array|false $previous Stored settings, or false before the initial save.
	 * @return array Settings with unauthorized drop-in changes discarded.
	 */
	public static function protect_network_setting( $settings, $previous ) {
		if ( ! self::can_manage_dropin() && is_array( $settings ) ) {
			$settings['object_cache'] = ! empty( $previous['object_cache'] );
		}
		return $settings;
	}

	/**
	 * Installs or removes the owned drop-in according to the object-cache setting.
	 *
	 * @return void
	 */
	public static function sync_dropin() {
		if ( HSPSC_Settings::get( 'object_cache' ) ) {
			self::install_dropin();
		} else {
			self::remove_dropin();
		}
	}

	/**
	 * Installs the current template without replacing another plugin's drop-in.
	 *
	 * @return bool Whether the template is installed or already current.
	 */
	public static function install_dropin() {
		if ( ! self::can_manage_dropin() ) {
			return false;
		}
		$source = trailingslashit( dirname( __DIR__ ) ) . 'dropins/object-cache.php';
		$target = WP_CONTENT_DIR . '/object-cache.php';
		if ( is_link( $target ) || ( file_exists( $target ) && ! self::is_own_dropin( $target ) ) ) {
			return false;
		}
		if ( ! is_readable( $source ) ) {
			return false;
		}
		// Keep the marker outside /object so even an older drop-in's flush preserves it.
		$generation = HSPSC_PATH . '/.object-cache-generation';
		if ( is_link( HSPSC_PATH ) || is_link( $generation ) ) {
			return false;
		}
		if ( is_file( $generation ) && file_exists( $target ) && hash_file( 'sha256', $source ) === hash_file( 'sha256', $target ) ) {
			return true;
		}
		// Rotate before publishing the drop-in. Requests already running retain their old namespace.
		if ( ! self::secure_legacy_cache() || ! HSPSC_Utils::atomic_write( $generation, str_replace( '-', '', wp_generate_uuid4() ) ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the bundled local PHP template as exact bytes for an atomic copy; this is not an HTTP request.
		$installed = HSPSC_Utils::atomic_write( $target, file_get_contents( $source ) );
		if ( $installed ) {
			// An older class may already be loaded for this request and write old-format files.
			add_action( 'shutdown', array( __CLASS__, 'secure_legacy_cache' ), PHP_INT_MAX, 0 );
		}
		return $installed;
	}

	/**
	 * Removes only the owned drop-in and secures any remaining object-cache files.
	 *
	 * @return bool Whether an owned drop-in was removed.
	 */
	public static function remove_dropin() {
		if ( ! self::can_manage_dropin() ) {
			return false;
		}
		$target = WP_CONTENT_DIR . '/object-cache.php';
		if ( is_dir( WP_CONTENT_DIR . '/cache/hspsc/object' ) ) {
			self::secure_legacy_cache();
		}
		if ( ! is_link( $target ) && file_exists( $target ) && self::is_own_dropin( $target ) ) {
			add_action( 'shutdown', array( __CLASS__, 'secure_legacy_cache' ), PHP_INT_MAX, 0 );
			// WordPress versions before 6.7 do not return a deletion status.
			wp_delete_file( $target );
			return ! file_exists( $target );
		}
		return false;
	}

	/**
	 * Flushes object entries while preserving storage protections and stable locks.
	 *
	 * @return bool Whether the applicable cache was cleared safely.
	 */
	public static function flush_cache() {
		global $wp_object_cache;
		if ( ! self::can_manage_dropin() ) {
			return true;
		}
		// Never dispatch a global flush to another provider or a shared external cache.
		if ( $wp_object_cache instanceof HSPSC_File_Object_Cache ) {
			$complete = $wp_object_cache->flush();
		} else {
			// WordPress core keeps a request-local cache, including after database restores.
			if ( ! wp_using_ext_object_cache() && is_object( $wp_object_cache ) && WP_Object_Cache::class === get_class( $wp_object_cache ) ) {
				$wp_object_cache->flush();
			}
			$complete = self::clear_cache_files( HSPSC_PATH . '/object', false );
		}
		return self::secure_legacy_cache( false ) && $complete;
	}

	/**
	 * Protects storage and removes legacy entries without following symlinks.
	 *
	 * @param bool $record_completion Whether a successful migration updates its trusted marker.
	 * @return bool Whether protection and legacy cleanup completed successfully.
	 */
	public static function secure_legacy_cache( $record_completion = true ) {
		$dir = WP_CONTENT_DIR . '/cache/hspsc/object';
		if ( is_link( $dir ) || ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) ) {
			delete_option( self::SECURITY_REVISION_OPTION );
			return false;
		}
		$files     = array(
			'index.php'  => "<?php exit;\n",
			'.htaccess'  => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?><configuration><system.webServer><security><authorization><remove users=\"*\" roles=\"\" verbs=\"\" /><add accessType=\"Deny\" users=\"*\" /></authorization></security></system.webServer></configuration>\n",
		);
		$protected = true;
		foreach ( $files as $name => $contents ) {
			$path = $dir . '/' . $name;
			if ( is_link( $path ) || is_dir( $path ) ) {
				$protected = false;
			} elseif ( ! file_exists( $path ) && ! HSPSC_Utils::atomic_write( $path, $contents ) ) {
				$protected = false;
			}
		}
		$complete = self::clear_cache_files( $dir, true );
		if ( $protected && $complete ) {
			if ( $record_completion ) {
				// This tiny trusted marker is needed on each disabled-cache request.
				update_option( self::SECURITY_REVISION_OPTION, self::SECURITY_REVISION, true );
			}
			return true;
		}
		delete_option( self::SECURITY_REVISION_OPTION );
		return false;
	}

	/**
	 * Removes recognized cache files without following symbolic links.
	 *
	 * @param string $dir Absolute cache directory path.
	 * @param bool   $legacy_only Whether to delete only legacy .cache files.
	 * @return bool Whether every eligible file was removed safely.
	 */
	protected static function clear_cache_files( $dir, $legacy_only ) {
		if ( ! is_dir( $dir ) || is_link( $dir ) ) {
			return false;
		}
		$items = scandir( $dir );
		if ( false === $items ) {
			return false;
		}
		$complete = true;
		foreach ( $items as $item ) {
			if ( in_array( $item, array( '.', '..', '.locks' ), true ) ) {
				continue;
			}
			$path = $dir . '/' . $item;
			if ( is_link( $path ) ) {
				$complete = false;
				continue;
			}
			if ( is_dir( $path ) ) {
				$complete = self::clear_cache_files( $path, $legacy_only ) && $complete;
			} elseif ( substr( $item, -6 ) === '.cache' || ( ! $legacy_only && preg_match( '/^[a-f0-9]{32}\.php$/D', $item ) ) ) {
				wp_delete_file( $path );
				if ( file_exists( $path ) ) {
					$complete = false;
				}
			}
		}
		return $complete;
	}

	/**
	 * Checks a readable, regular drop-in file for the plugin's ownership markers.
	 *
	 * @param string $path Absolute filesystem path.
	 * @return bool Whether the file belongs to this plugin.
	 */
	protected static function is_own_dropin( $path ) {
		if ( ! is_readable( $path ) || is_link( $path ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Inspects only the prefix of a readable, non-symlink local drop-in for ownership markers.
		$contents = file_get_contents( $path, false, null, 0, 4096 );
		return is_string( $contents ) && ( strpos( $contents, 'HSPSC_File_Object_Cache' ) !== false
			|| strpos( $contents, 'Drop-in object cache for HSP Smart Cache' ) !== false );
	}
}
