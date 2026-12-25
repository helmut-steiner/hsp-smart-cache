<?php
/**
 * Integrates GitHub release metadata with the WordPress updater.
 *
 * @package HSPSC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Integrates GitHub release metadata with the WordPress updater.
 */
class HSPSC_Updater {
	const OWNER             = 'helmut-steiner';
	const REPO              = 'hsp-smart-cache';
	const SLUG              = 'hsp-smart-cache';
	const RELEASE_TRANSIENT = 'hspsc_github_release';
	const README_TRANSIENT  = 'hspsc_github_readme';

	/**
	 * Registers update metadata, plugin information, and package-directory filters.
	 */
	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'filter_update_transient' ) );
		add_filter( 'site_transient_update_plugins', array( __CLASS__, 'filter_cached_offer' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'filter_plugins_api' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'filter_upgrader_source_selection' ), 99, 4 );
	}

	/**
	 * Discards old source-archive offers before a core upgrader can download them.
	 *
	 * @param mixed $transient Cached WordPress plugin updates.
	 * @return mixed Filtered update list without triggering HTTP requests on reads.
	 */
	public static function filter_cached_offer( $transient ) {
		if ( ! is_object( $transient ) || ! is_array( $transient->response ?? null ) || ! isset( $transient->response[ HSPSC_BASENAME ] ) ) {
			return $transient;
		}
		$offer   = $transient->response[ HSPSC_BASENAME ];
		$version = $offer->new_version ?? '';
		if ( ! self::has_standard_installation() || true !== ( $offer->hspsc_verified_package ?? false )
			|| ! is_string( $version ) || ! self::is_stable_version( $version )
			|| ! version_compare( $version, HSPSC_VERSION, '>' )
			|| self::package_url( $version ) !== ( $offer->package ?? '' ) ) {
			unset( $transient->response[ HSPSC_BASENAME ] );
		}
		return $transient;
	}

	/**
	 * Adds the latest GitHub release to the plugin update response when newer.
	 *
	 * @param object $transient WordPress plugin-update transient.
	 * @return object Filtered update transient.
	 */
	public static function filter_update_transient( $transient ) {
		$transient = self::filter_cached_offer( $transient );
		if ( ! is_object( $transient ) || empty( $transient->checked ) || ! is_array( $transient->checked ) ) {
			return $transient;
		}

		$plugin_file = HSPSC_BASENAME;
		if ( ! is_string( $transient->checked[ $plugin_file ] ?? null ) ) {
			return $transient;
		}

		$release           = self::has_standard_installation() ? self::get_latest_release() : array();
		$latest_version    = $release ? substr( $release['tag_name'], 1 ) : '';
		$installed_version = $transient->checked[ $plugin_file ];

		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}

		if ( ! isset( $transient->no_update ) || ! is_array( $transient->no_update ) ) {
			$transient->no_update = array();
		}

		if ( '' !== $latest_version && version_compare( $latest_version, $installed_version, '>' ) ) {
			unset( $transient->no_update[ $plugin_file ] );
			$transient->response[ $plugin_file ] = (object) array(
				'id'                     => self::repo_url(),
				'slug'                   => self::SLUG,
				'plugin'                 => $plugin_file,
				'new_version'            => $latest_version,
				'url'                    => self::repo_url(),
				'package'                => self::package_url( $latest_version ),
				'requires'               => '7.1.3',
				'tested'                 => '7.1.3',
				'requires_php'           => '8.4',
				'hspsc_verified_package' => true,
			);
		} else {
			unset( $transient->response[ $plugin_file ] );
			$transient->no_update[ $plugin_file ] = (object) array(
				'id'           => self::repo_url(),
				'slug'         => self::SLUG,
				'plugin'       => $plugin_file,
				'new_version'  => HSPSC_VERSION,
				'url'          => self::repo_url(),
				'package'      => '',
				'requires'     => '7.1.3',
				'tested'       => '7.1.3',
				'requires_php' => '8.4',
			);
		}

		return $transient;
	}

	/**
	 * Supplies plugin details using the tagged readme and release metadata.
	 *
	 * @param mixed  $result Existing plugin-information result.
	 * @param string $action Requested plugin API action.
	 * @param object $args Requested plugin-information arguments.
	 * @return mixed Existing result or plugin-information object.
	 */
	public static function filter_plugins_api( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}

		$release = self::get_latest_release();
		if ( empty( $release ) ) {
			return $result;
		}

		$version       = substr( $release['tag_name'], 1 );
		$body          = is_string( $release['body'] ?? null ) ? $release['body'] : '';
		$published_at  = is_string( $release['published_at'] ?? null ) ? $release['published_at'] : '';
		$remote_readme = self::get_release_readme( $version );
		$description   = self::read_readme_description( $remote_readme );
		$changelog     = self::read_readme_changelog( $remote_readme );

		if ( '' === $description ) {
			$description = self::read_readme_description( self::read_plugin_file( 'readme.txt' ) );
		}

		if ( '' === $changelog ) {
			$changelog = self::read_readme_changelog( self::read_plugin_file( 'readme.txt' ) );
		}

		return (object) array(
			'name'           => 'HSP Smart Cache',
			'slug'           => self::SLUG,
			'version'        => $version,
			'author'         => '<a href="https://github.com/' . esc_attr( self::OWNER ) . '">Helmut Steiner</a>',
			'author_profile' => 'https://github.com/' . self::OWNER,
			'requires'       => '7.1.3',
			'tested'         => '7.1.3',
			'requires_php'   => '8.4',
			'last_updated'   => '' !== $published_at ? gmdate( 'Y-m-d', strtotime( $published_at ) ) : '',
			'homepage'       => self::repo_url(),
			'download_link'  => self::package_url( $version ),
			'sections'       => array(
				'description' => self::format_plugin_info_section(
					'' !== $description ? $description : 'Page caching, minification, CDN rewriting, and file-based object caching with settings UI.'
				),
				'changelog'   => self::format_plugin_info_section( '' !== $changelog ? $changelog : $body ),
			),
		);
	}

	/**
	 * Only update an installation whose directory matches the shipped ZIP root.
	 *
	 * @return bool Whether WordPress can replace this plugin in place.
	 */
	private static function has_standard_installation() {
		return self::SLUG . '/' . self::SLUG . '.php' === HSPSC_BASENAME && ! is_link( WP_PLUGIN_DIR . '/' . self::SLUG );
	}

	/**
	 * Checks extracted contents before core moves the current installation or clears its destination.
	 *
	 * @param string|WP_Error $source Extracted package source.
	 * @param string          $remote_source Temporary package root.
	 * @param WP_Upgrader     $upgrader WordPress upgrader instance.
	 * @param array           $hook_extra Update operation metadata.
	 * @return string|WP_Error Original source, or a validation error.
	 */
	public static function filter_upgrader_source_selection( $source, $remote_source, $upgrader, $hook_extra ) {
		// Both single and bulk updates use "plugin". Bulk updates omit "action" and "type".
		if ( is_wp_error( $source ) || ! is_array( $hook_extra ) || HSPSC_BASENAME !== ( $hook_extra['plugin'] ?? '' )
			|| 'plugin' !== ( $hook_extra['type'] ?? 'plugin' ) || 'update' !== ( $hook_extra['action'] ?? 'update' ) ) {
			return $source;
		}

		global $wp_filesystem;
		if ( self::has_standard_installation() && is_string( $source ) && is_string( $remote_source ) && '' !== $remote_source
			&& trailingslashit( $remote_source ) . self::SLUG . '/' === trailingslashit( $source )
			&& self::SLUG === ( $hook_extra['temp_backup']['slug'] ?? self::SLUG ) && $wp_filesystem ) {
			$main    = trailingslashit( $source ) . self::SLUG . '.php';
			$plugin  = $wp_filesystem->is_file( $main ) ? $wp_filesystem->get_contents( $main ) : false;
			$updates = self::filter_cached_offer( get_site_transient( 'update_plugins' ) );
			$version = $updates->response[ HSPSC_BASENAME ]->new_version ?? '';
			if ( is_string( $plugin ) && is_string( $version ) && self::is_stable_version( $version ) ) {
				$header = substr( $plugin, 0, 8192 );
				if ( preg_match( '/^[ \t*]*Plugin Name:[ \t]*HSP Smart Cache[ \t]*\r?$/mi', $header )
					&& preg_match( '/^[ \t*]*Version:[ \t]*([^\s]+)[ \t]*\r?$/mi', $header, $match )
					&& $version === $match[1] ) {
					return $source;
				}
			}
		}

		return new WP_Error(
			'hspsc_updater_invalid_package',
			__( 'Could not prepare the GitHub release package for installation.', 'hsp-smart-cache' )
		);
	}

	/**
	 * Fetches and caches the latest valid GitHub release metadata.
	 *
	 * @return array Release metadata, or an empty array on failure.
	 */
	protected static function get_latest_release() {
		$cached = get_site_transient( self::RELEASE_TRANSIENT );
		// An empty array is the cached failure result, distinct from an expired transient.
		if ( is_array( $cached ) ) {
			return self::has_release_package( $cached ) ? $cached : array();
		}

		$response = wp_remote_get(
			self::api_url(),
			array(
				'timeout'             => 15,
				'headers'             => self::request_headers(),
				'redirection'         => 0,
				'limit_response_size' => 262144,
			)
		);

		if ( is_wp_error( $response ) ) {
			set_site_transient( self::RELEASE_TRANSIENT, array(), 10 * MINUTE_IN_SECONDS );
			return array();
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			set_site_transient( self::RELEASE_TRANSIENT, array(), 10 * MINUTE_IN_SECONDS );
			return array();
		}

		$release = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! self::has_release_package( $release ) ) {
			set_site_transient( self::RELEASE_TRANSIENT, array(), 10 * MINUTE_IN_SECONDS );
			return array();
		}

		set_site_transient( self::RELEASE_TRANSIENT, $release, HOUR_IN_SECONDS );

		return $release;
	}

	/**
	 * Checks stable releases against the exact asset created by the release workflow.
	 *
	 * @param mixed $release Decoded GitHub response or cached metadata.
	 * @return bool Whether the runtime archive is fully uploaded to the expected repository.
	 */
	private static function has_release_package( $release ) {
		if ( ! is_array( $release ) || false !== ( $release['draft'] ?? null ) || false !== ( $release['prerelease'] ?? null )
			|| ! is_array( $release['assets'] ?? null ) || ! is_string( $release['tag_name'] ?? null )
			|| ! str_starts_with( $release['tag_name'], 'v' ) || ! self::is_stable_version( substr( $release['tag_name'], 1 ) ) ) {
			return false;
		}

		$url  = self::package_url( substr( $release['tag_name'], 1 ) );
		$name = basename( $url );
		foreach ( $release['assets'] as $asset ) {
			if ( is_array( $asset ) && isset( $asset['name'], $asset['browser_download_url'] ) && 'uploaded' === ( $asset['state'] ?? null )
				&& $name === $asset['name'] && $url === $asset['browser_download_url']
				&& ( ! isset( $asset['size'] ) || ( is_int( $asset['size'] ) && $asset['size'] > 0 ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Matches the three numeric version components accepted by release-notes.py.
	 *
	 * @param string $version Version without the tag prefix.
	 * @return bool Whether the version is stable.
	 */
	private static function is_stable_version( $version ) {
		return 1 === preg_match( '/\A(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\z/', $version );
	}

	/**
	 * Builds the only accepted download URL for a validated version.
	 *
	 * @param string $version Stable version without the tag prefix.
	 * @return string Canonical repository asset URL.
	 */
	private static function package_url( $version ) {
		return self::repo_url() . '/releases/download/v' . $version . '/' . self::SLUG . '-v' . $version . '.zip';
	}

	/**
	 * Fetches and caches the readme from the exact released version tag.
	 *
	 * @param string $version Release version.
	 * @return string Tagged readme contents or an empty string.
	 */
	protected static function get_release_readme( $version ) {
		if ( ! self::is_stable_version( $version ) ) {
			return '';
		}

		$cached = get_site_transient( self::README_TRANSIENT );
		if ( is_array( $cached ) && isset( $cached[ $version ] ) ) {
			return (string) $cached[ $version ];
		}

		$response = wp_remote_get(
			self::raw_readme_url( $version ),
			array(
				'timeout'             => 15,
				'headers'             => self::request_headers(),
				'redirection'         => 0,
				'limit_response_size' => 262144,
			)
		);

		if ( is_wp_error( $response ) ) {
			return '';
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return '';
		}

		$readme = wp_remote_retrieve_body( $response );
		if ( ! is_string( $readme ) || trim( $readme ) === '' ) {
			return '';
		}

		if ( ! is_array( $cached ) ) {
			$cached = array();
		}

		$cached[ $version ] = $readme;
		set_site_transient( self::README_TRANSIENT, $cached, HOUR_IN_SECONDS );

		return $readme;
	}

	/**
	 * Extracts the description section from WordPress readme text.
	 *
	 * @param string $readme Full readme contents.
	 * @return string Description section or an empty string.
	 */
	protected static function read_readme_description( $readme ) {
		if ( '' === $readme ) {
			return '';
		}

		if ( preg_match( '/^== Description ==\s*(.*?)(?=^==\s)/ms', $readme, $matches ) ) {
			return trim( $matches[1] );
		}

		return '';
	}

	/**
	 * Extracts the changelog section from WordPress readme text.
	 *
	 * @param string $readme Full readme contents.
	 * @return string Changelog section or an empty string.
	 */
	protected static function read_readme_changelog( $readme ) {
		if ( '' === $readme ) {
			return '';
		}

		if ( preg_match( '/^== Changelog ==\s*(.*)$/ms', $readme, $matches ) ) {
			return trim( $matches[1] );
		}

		return '';
	}

	/**
	 * Reads a bundled plugin information file without requiring filesystem credentials.
	 *
	 * @param string $filename Internally selected plugin-relative filename.
	 * @return string File contents or an empty string.
	 */
	protected static function read_plugin_file( $filename ) {
		$path = dirname( __DIR__ ) . '/' . ltrim( $filename, '/\\' );
		if ( ! is_readable( $path ) ) {
			return '';
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read an internally selected bundled metadata file without filesystem credential prompts.
		$contents = file_get_contents( $path );
		return is_string( $contents ) ? $contents : '';
	}

	/**
	 * Converts a readme section to escaped, allowlisted plugin-information markup.
	 *
	 * @param string $text Plain readme section.
	 * @return string Safe HTML paragraphs, headings, and lists.
	 */
	protected static function format_plugin_info_section( $text ) {
		$text = trim( str_replace( array( "\r\n", "\r" ), "\n", (string) $text ) );
		if ( '' === $text ) {
			return '';
		}

		$html    = '';
		$in_list = false;
		$lines   = preg_split( '/\n/', $text );

		foreach ( $lines as $line ) {
			$line = trim( $line );

			if ( '' === $line ) {
				if ( $in_list ) {
					$html   .= '</ul>';
					$in_list = false;
				}
				continue;
			}

			if ( preg_match( '/^(?:#{2,4}\s+|=\s*)(.+?)(?:\s*=)?$/', $line, $matches ) ) {
				if ( $in_list ) {
					$html   .= '</ul>';
					$in_list = false;
				}
				$html .= '<h4>' . self::format_inline_text( $matches[1] ) . '</h4>';
				continue;
			}

			if ( preg_match( '/^[*-]\s+(.+)$/', $line, $matches ) ) {
				if ( ! $in_list ) {
					$html   .= '<ul>';
					$in_list = true;
				}
				$html .= '<li>' . self::format_inline_text( $matches[1] ) . '</li>';
				continue;
			}

			if ( $in_list ) {
				$html   .= '</ul>';
				$in_list = false;
			}

			$html .= '<p>' . self::format_inline_text( $line ) . '</p>';
		}

		if ( $in_list ) {
			$html .= '</ul>';
		}

		return wp_kses_post( $html );
	}

	/**
	 * Escapes readme text and preserves supported bold emphasis.
	 *
	 * @param string $text Plain inline text.
	 * @return string Escaped inline markup.
	 */
	protected static function format_inline_text( $text ) {
		$text = esc_html( (string) $text );
		$text = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text );

		return $text;
	}

	/**
	 * Builds GitHub API request headers with optional configured authentication.
	 *
	 * @return array HTTP request headers.
	 */
	protected static function request_headers() {
		$headers = array(
			'Accept'     => 'application/vnd.github+json',
			'User-Agent' => 'HSP-Smart-Cache-Updater',
		);

		$token = self::github_token();
		if ( '' !== $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}

		return $headers;
	}

	/**
	 * Reads an optional server-configured GitHub authentication token.
	 *
	 * @return string Configured token or an empty string.
	 */
	protected static function github_token() {
		$token = defined( 'HSPSC_GITHUB_TOKEN' ) ? (string) HSPSC_GITHUB_TOKEN : '';

		return trim( (string) apply_filters( 'hspsc_github_token', $token ) );
	}

	/**
	 * Returns the canonical GitHub repository URL.
	 *
	 * @return string Repository URL.
	 */
	protected static function repo_url() {
		return 'https://github.com/' . self::OWNER . '/' . self::REPO;
	}

	/**
	 * Returns the GitHub latest-release API endpoint.
	 *
	 * @return string Release API URL.
	 */
	protected static function api_url() {
		return 'https://api.github.com/repos/' . self::OWNER . '/' . self::REPO . '/releases/latest';
	}

	/**
	 * Builds the readme URL for the exact version tag.
	 *
	 * @param string $version Normalized release version.
	 * @return string Tagged raw readme URL.
	 */
	protected static function raw_readme_url( $version ) {
		return 'https://raw.githubusercontent.com/' . self::OWNER . '/' . self::REPO . '/v' . rawurlencode( $version ) . '/readme.txt';
	}
}
