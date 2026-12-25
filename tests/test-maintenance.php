<?php

class HSPSC_Maintenance_WPDB_Mock {
    public $prefix = 'wp_';
    public $base_prefix = 'wp_';
    public $last_error = '';
    public $posts = 'wp_posts';
    public $comments = 'wp_comments';
    public $commentmeta = 'wp_commentmeta';
    public $options = 'wp_options';
    public $postmeta = 'wp_postmeta';
    public $term_relationships = 'wp_term_relationships';
    public $queries = array();
    public $tables = array( 'wp_posts', 'wp_comments', 'wp_options', 'other_logs' );
    public $status_rows = array();
    public $table_rows = array();
    public $create_sql = array();
    public $inserted = array();
    public $counts = array();
    public $query_fail_patterns = array();
    public $engine = 'InnoDB';
    public $primary_key = true;
    public $connection_ids = array( '17', '17' );
    public $after_first_batch;
    private $snapshot;

    public function query( $sql ) {
        $this->queries[] = $sql;
        if ( $this->query_fails( $sql ) ) {
            return false;
        }
        if ( 'START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY' === $sql ) {
            $this->snapshot = $this->table_rows;
        } elseif ( 'ROLLBACK' === $sql ) {
            $this->snapshot = null;
        }
        return 1;
    }

    private function query_fails( $sql ) {
        $this->last_error = '';
        foreach ( $this->query_fail_patterns as $pattern ) {
            if ( stripos( $sql, $pattern ) !== false ) {
                $this->last_error = 'Simulated database query failure.';
                return true;
            }
        }
        return false;
    }

    public function tables( $scope = 'all', $prefix = true ) {
        return array_map(
            function ( $table ) use ( $prefix ) {
                return ( $prefix ? $this->base_prefix : '' ) . $table;
            },
            array( 'users', 'usermeta', 'blogs', 'blogmeta', 'site', 'sitemeta', 'signups', 'registration_log' )
        );
    }

    public function esc_like( $text ) {
        return addcslashes( $text, '_%\\' );
    }

    public function prepare( $query, ...$args ) {
        // wpdb supports a single array of placeholder values as well as variadic values.
        if ( 1 === count( $args ) && is_array( $args[0] ) ) {
            $args = $args[0];
        }
        $parts = explode( '%', $query );
        $built = array_shift( $parts );

        foreach ( $parts as $index => $part ) {
            $specifier = substr( $part, 0, 1 );
            $rest = substr( $part, 1 );
            $value = isset( $args[ $index ] ) ? $args[ $index ] : '';

            if ( 'i' === $specifier ) {
                $built .= '`' . str_replace( '`', '``', (string) $value ) . '`';
            } elseif ( $specifier === 'd' ) {
                $built .= (string) intval( $value );
            } else {
                $built .= "'" . addslashes( (string) $value ) . "'";
            }

            $built .= $rest;
        }

        return $built;
    }

    public function remove_placeholder_escape( $query ) {
        return $query;
    }

    public function get_col( $sql ) {
        $this->queries[] = $sql;
        if ( stripos( $sql, 'SHOW TABLES' ) !== false ) {
            return $this->tables;
        }
        return array();
    }

    public function get_var( $sql ) {
        $this->queries[] = $sql;
        if ( 'SELECT CONNECTION_ID()' === $sql ) {
            return array_shift( $this->connection_ids ) ?? '17';
        }
        if ( str_starts_with( $sql, 'SELECT ENGINE FROM information_schema.TABLES' ) ) {
            return $this->engine;
        }
        if ( stripos( $sql, "comment_approved IN ('spam','trash')" ) !== false ) {
            return isset( $this->counts['spam_trash_comments'] ) ? $this->counts['spam_trash_comments'] : 0;
        }

        if ( stripos( $sql, 'COUNT(o.option_id)' ) !== false && stripos( $sql, 'site' ) !== false && stripos( $sql, 'transient' ) !== false ) {
            return isset( $this->counts['expired_site_transient_values'] ) ? $this->counts['expired_site_transient_values'] : 0;
        }

        if ( stripos( $sql, 'COUNT(o.option_id)' ) !== false ) {
            return isset( $this->counts['expired_transient_values'] ) ? $this->counts['expired_transient_values'] : 0;
        }

        if ( stripos( $sql, 'option_name LIKE' ) !== false && stripos( $sql, 'option_value <' ) !== false && stripos( $sql, 'site' ) !== false && stripos( $sql, 'transient' ) !== false ) {
            return isset( $this->counts['expired_site_transient_timeouts'] ) ? $this->counts['expired_site_transient_timeouts'] : 0;
        }

        if ( stripos( $sql, 'option_name LIKE' ) !== false && stripos( $sql, 'option_value <' ) !== false ) {
            return isset( $this->counts['expired_transient_timeouts'] ) ? $this->counts['expired_transient_timeouts'] : 0;
        }

        return 0;
    }

    public function get_results( $sql, $output = OBJECT ) {
        $this->queries[] = $sql;
        if ( $this->query_fails( $sql ) ) {
            return array();
        }
        if ( str_contains( $sql, 'GROUP BY cleanup_type' ) ) {
            $rows = array();
            foreach ( array( 'revisions', 'auto_drafts', 'trashed_posts' ) as $type ) {
                $rows[] = array( 'cleanup_type' => $type, 'total' => $this->counts[ $type ] ?? 0 );
            }
            return $rows;
        }
        if ( stripos( $sql, 'SHOW TABLE STATUS' ) !== false ) {
            return $this->status_rows;
        }

        if ( str_starts_with( $sql, 'SHOW COLUMNS FROM' ) ) {
            return array( array( 'Key' => $this->primary_key ? 'PRI' : '', 'Field' => 'ID', 'Extra' => '' ) );
        }
        if ( preg_match( '/SELECT\s+\*\s+FROM\s+`([^`]+)`(?: ORDER BY `ID`)?\s+LIMIT\s+(\d+)\s*,\s*(\d+)/i', $sql, $matches ) ) {
            $table = $matches[1];
            $data = $this->snapshot ?? $this->table_rows;
            $rows = $data[ $table ] ?? array();
            if ( '0' === $matches[2] && $this->after_first_batch ) {
                ( $this->after_first_batch )( $this );
            }
            if ( isset( $matches[2], $matches[3] ) ) {
                return array_slice( $rows, intval( $matches[2] ), intval( $matches[3] ) );
            }

            return $rows;
        }

        return array();
    }

    public function get_row( $sql, $output = OBJECT ) {
        $this->queries[] = $sql;
        if ( $this->query_fails( $sql ) ) {
            return null;
        }
        if ( preg_match( '/SHOW\s+CREATE\s+TABLE\s+`([^`]+)`/i', $sql, $matches ) ) {
            $table = $matches[1];
            return array(
                'Table' => $table,
                'Create Table' => isset( $this->create_sql[ $table ] )
                    ? $this->create_sql[ $table ]
                    : 'CREATE TABLE `' . $table . '` (`id` int(11) NOT NULL)',
            );
        }

        return null;
    }

    public function insert( $table, $data ) {
        if ( ! isset( $this->inserted[ $table ] ) ) {
            $this->inserted[ $table ] = array();
        }

        $this->inserted[ $table ][] = $data;
        return true;
    }

    public function suppress_errors( $suppress = null ) {
        return false;
    }
}

class HSPSC_Maintenance_Failed_Write extends HSPSC_Maintenance {
    protected static function write_backup_line( $handle, $line, $compressed ) {
        return strpos( $line, 'INSERT INTO ' ) === 0 ? false : parent::write_backup_line( $handle, $line, $compressed );
    }
}

class HSPSC_Maintenance_Short_Write_Stream {
    public $context;
    private $remaining = 2;

    public function stream_open( $path, $mode, $options, &$opened_path ) {
        return true;
    }

    public function stream_write( $data ) {
        $written = min( strlen( $data ), $this->remaining );
        $this->remaining -= $written;
        return $written;
    }
}

class HSPSC_Maintenance_Test extends WP_UnitTestCase {
    private $wpdb_original;
    private $backup_dir;

    public function set_up(): void {
        parent::set_up();
        global $wpdb;
        $this->wpdb_original = $wpdb;
        $this->backup_dir = trailingslashit( sys_get_temp_dir() ) . 'hspsc-export-' . wp_generate_uuid4();
        add_filter( 'hspsc_db_backup_dir', array( $this, 'private_test_backup_dir' ) );

        $this->delete_dir_recursively( $this->backup_dir );
        $this->delete_dir_recursively( HSPSC_PATH . '/db-backups' );

        // Prime site URL and timezone options through WordPress before substituting the table mock.
        wp_load_alloptions();
        wp_salt( 'auth' );
        __( 'Settings', 'hsp-smart-cache' );
    }

    public function private_test_backup_dir() {
        return $this->backup_dir;
    }

    public function tear_down(): void {
        remove_filter( 'hspsc_db_backup_dir', array( $this, 'private_test_backup_dir' ) );
        global $wpdb;
        $wpdb = $this->wpdb_original;

        $this->delete_dir_recursively( $this->backup_dir );
        $this->delete_dir_recursively( HSPSC_PATH . '/db-backups' );

        parent::tear_down();
    }

    public function test_run_db_cleanup_executes_expected_cleanup_queries() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();

        $result = HSPSC_Maintenance::run_db_cleanup();

        $this->assertIsArray( $result );
        $this->assertTrue( $result['ok'] );
        $this->assertStringContainsString( 'wp_postmeta', implode( "\n", $wpdb->queries ) );
        $this->assertStringContainsString( "m.meta_key = '_edit_lock'", implode( "\n", $wpdb->queries ) );
        $this->assertStringContainsString( 'DELETE t, o FROM wp_options', implode( "\n", $wpdb->queries ) );
        $this->assertStringNotContainsString( 'DELETE FROM wp_posts', implode( "\n", $wpdb->queries ) );
        $this->assertStringContainsString( "option_name LIKE '\\\\_site\\\\_transient\\\\_timeout\\\\_%'", implode( "\n", $wpdb->queries ) );
    }

    public function test_cleanup_respects_fresh_posts_revisions_and_active_locks() {
        global $wpdb;
        $stale = self::factory()->post->create( array( 'post_status' => 'auto-draft' ) );
        $fresh = self::factory()->post->create( array( 'post_status' => 'auto-draft' ) );
        $locked = self::factory()->post->create( array( 'post_status' => 'auto-draft' ) );
        $parent = self::factory()->post->create();
        $revision = _wp_put_post_revision( $parent );
        $recent = _wp_put_post_revision( $parent );
        $this->assertIsInt( $revision );
        $this->assertIsInt( $recent );
        foreach ( array( $stale, $locked, $revision ) as $id ) {
            $wpdb->update( $wpdb->posts, array( 'post_modified' => '2020-01-01 10:00:00' ), array( 'ID' => $id ) );
            clean_post_cache( $id );
        }
        foreach ( array( $locked, $parent ) as $id ) {
            update_post_meta( $id, '_edit_lock', time() . ':1' );
        }
        update_post_meta( $stale, 'sample', 'cached' );
        $this->assertSame( 'cached', get_post_meta( $stale, 'sample', true ) );
        $this->assertSame( 1, HSPSC_Maintenance::analyze_cleanup_candidates()['auto_drafts'] );
        $result = HSPSC_Maintenance::run_db_cleanup();
        $this->assertTrue( $result['ok'] );
        $this->assertNull( get_post( $stale ) );
        $this->assertSame( '', get_post_meta( $stale, 'sample', true ) );
        foreach ( array( $fresh, $locked, $revision, $recent ) as $id ) {
            $this->assertNotNull( get_post( $id ) );
        }
        delete_post_meta( $parent, '_edit_lock' );
        $this->assertTrue( HSPSC_Maintenance::run_db_cleanup()['ok'] );
        $this->assertNull( get_post( $revision ) );
        $this->assertNotNull( get_post( $recent ) );
    }

    public function test_cleanup_removes_only_the_expired_timeout_pair() {
        global $wpdb;
        foreach ( array( '_transient_', '_site_transient_' ) as $prefix ) {
            foreach ( array( 'sync' => time() + 3600, 'sync_timeout' => time() - 3600 ) as $key => $expires ) {
                update_option( $prefix . $key, 'value', false );
                update_option( $prefix . 'timeout_' . $key, $expires, false );
            }
        }
        $result = HSPSC_Maintenance::run_db_cleanup();
        $this->assertTrue( $result['ok'] );
        foreach ( array( '_transient_', '_site_transient_' ) as $prefix ) {
            foreach ( array( 'sync', 'timeout_sync', 'sync_timeout', 'timeout_sync_timeout' ) as $key ) {
                $found = $wpdb->get_var( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name = %s", $prefix . $key ) );
                $this->assertSame( ! str_ends_with( $key, 'sync_timeout' ), null !== $found, $prefix . $key );
            }
        }
    }

    public function test_optimize_tables_returns_true_and_runs_optimize_per_table() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_posts', 'wp_options', 'other_logs' );

        $result = HSPSC_Maintenance::optimize_tables();

        $this->assertTrue( $result['ok'] );
        $this->assertSame( 2, $result['optimized_tables'] );
        $this->assertContains( 'OPTIMIZE TABLE `wp_posts`', $wpdb->queries );
        $this->assertContains( 'OPTIMIZE TABLE `wp_options`', $wpdb->queries );
        $this->assertNotContains( 'OPTIMIZE TABLE `other_logs`', $wpdb->queries );
    }

    public function test_optimize_tables_returns_false_when_no_tables_found() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array();

        $result = HSPSC_Maintenance::optimize_tables();

        $this->assertFalse( $result['ok'] );
        $this->assertSame( array( 'no_tables' ), $result['errors'] );
    }

    public function test_optimize_tables_reports_query_failures() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_posts', 'wp_options' );
        $wpdb->query_fail_patterns = array( 'OPTIMIZE TABLE `wp_options`' );

        $result = HSPSC_Maintenance::optimize_tables();

        $this->assertFalse( $result['ok'] );
        $this->assertSame( 1, $result['optimized_tables'] );
        $this->assertSame( array( 'wp_options' ), $result['errors'] );
    }

    public function test_analyze_optimization_returns_summary() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->counts = array(
            'revisions' => 7,
            'auto_drafts' => 2,
            'trashed_posts' => 3,
            'spam_trash_comments' => 5,
            'expired_transient_timeouts' => 11,
            'expired_transient_values' => 10,
            'expired_site_transient_timeouts' => 4,
            'expired_site_transient_values' => 3,
        );
        $wpdb->status_rows = array(
            array(
                'Name' => 'wp_posts',
                'Rows' => 120,
                'Data_length' => 1000,
                'Index_length' => 500,
                'Data_free' => 250,
            ),
            array(
                'Name' => 'wp_options',
                'Rows' => 35,
                'Data_length' => 200,
                'Index_length' => 100,
                'Data_free' => 0,
            ),
            array(
                'Name' => 'other_logs',
                'Rows' => 500,
                'Data_length' => 10000,
                'Index_length' => 1000,
                'Data_free' => 1000,
            ),
        );

        $analysis = HSPSC_Maintenance::analyze_optimization();

        $this->assertTrue( $analysis['ok'] );
        $this->assertSame( 2, $analysis['table_count'] );
        $this->assertSame( 1, $analysis['optimizable_tables'] );
        $this->assertSame( 1800, $analysis['total_size_bytes'] );
        $this->assertSame( 250, $analysis['total_overhead_bytes'] );
        $this->assertSame( 7, $analysis['cleanup']['revisions'] );
        $this->assertSame( 15, $analysis['cleanup']['expired_transient_timeouts'] );
        $this->assertSame( 45, $analysis['cleanup']['total_items'] );
    }

    public function test_analyze_optimization_caps_reclaimable_bytes_to_table_size() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->status_rows = array(
            array(
                'Name' => 'wp_posts',
                'Engine' => 'InnoDB',
                'Rows' => 10,
                'Data_length' => 1024,
                'Index_length' => 512,
                'Data_free' => 4096,
            ),
            array(
                'Name' => 'wp_options',
                'Rows' => 10,
                'Data_length' => 2048,
                'Index_length' => 1024,
                'Data_free' => 128,
            ),
        );

        $analysis = HSPSC_Maintenance::analyze_optimization();

        $this->assertTrue( $analysis['ok'] );
        $this->assertSame( 4608, $analysis['total_size_bytes'] );
        $this->assertSame( 128, $analysis['total_overhead_bytes'] );
        $this->assertSame( 0, $analysis['tables'][0]['overhead_bytes'] );
    }

    public function test_analyze_optimization_counts_large_innodb_reclaimable_estimates_only() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->status_rows = array(
            array(
                'Name' => 'wp_posts',
                'Engine' => 'InnoDB',
                'Rows' => 10,
                'Data_length' => 16 * 1024 * 1024,
                'Index_length' => 4 * 1024 * 1024,
                'Data_free' => 3 * 1024 * 1024,
            ),
            array(
                'Name' => 'wp_options',
                'Engine' => 'InnoDB',
                'Rows' => 10,
                'Data_length' => 16 * 1024 * 1024,
                'Index_length' => 4 * 1024 * 1024,
                'Data_free' => 512 * 1024,
            ),
        );

        $analysis = HSPSC_Maintenance::analyze_optimization();

        $this->assertTrue( $analysis['ok'] );
        $this->assertSame( 3 * 1024 * 1024, $analysis['total_overhead_bytes'] );
        $this->assertSame( 1, $analysis['optimizable_tables'] );
    }

    public function test_analyze_optimization_counts_myisam_data_free_as_reclaimable() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->status_rows = array(
            array(
                'Name' => 'wp_posts',
                'Engine' => 'MyISAM',
                'Rows' => 10,
                'Data_length' => 1024,
                'Index_length' => 512,
                'Data_free' => 4096,
            ),
        );

        $analysis = HSPSC_Maintenance::analyze_optimization();

        $this->assertTrue( $analysis['ok'] );
        $this->assertSame( 1536, $analysis['total_overhead_bytes'] );
        $this->assertSame( 1, $analysis['optimizable_tables'] );
    }

    public function test_create_backup_generates_timestamped_file() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_posts' );
        $wpdb->table_rows = array(
            'wp_posts' => array(
                array( 'ID' => 1, 'post_title' => 'Hello' ),
            ),
        );
        $wpdb->create_sql = array(
            'wp_posts' => 'CREATE TABLE `wp_posts` (`ID` int(11) NOT NULL, `post_title` text)',
        );

        $backup = HSPSC_Maintenance::create_backup();

        $this->assertTrue( $backup['ok'] );
        $this->assertMatchesRegularExpression( '/^hsp-db-backup-\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}-[A-Za-z0-9]{12}\.sql(?:\.gz)?$/', $backup['file'] );
        $this->assertFileExists( $backup['path'] );
        $this->assertSame( 1, $backup['tables'] );
        $this->assertSame( 1, $backup['rows'] );

        $contents = $this->read_backup_contents( $backup['path'] );
        $this->assertStringContainsString( 'CREATE TABLE `wp_posts`', $contents );
        $this->assertStringContainsString( 'INSERT INTO `wp_posts`', $contents );
        $this->assertStringContainsString( "'Hello'", $contents );
    }

    public function test_create_backup_streams_rows_in_batches_and_escapes_semicolons() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_posts' );
        $wpdb->table_rows = array( 'wp_posts' => array() );
        $wpdb->create_sql = array(
            'wp_posts' => 'CREATE TABLE `wp_posts` (`ID` int(11) NOT NULL, `post_title` text, `post_content` text)',
        );

        for ( $i = 1; $i <= 501; $i++ ) {
            $wpdb->table_rows['wp_posts'][] = array(
                'ID' => $i,
                'post_title' => 'Post ' . $i,
                'post_content' => $i === 501 ? "Semi; colon and 'quote'" : 'Body ' . $i,
            );
        }

        $backup = HSPSC_Maintenance::create_backup();
        $contents = $this->read_backup_contents( $backup['path'] );

        $this->assertTrue( $backup['ok'] );
        $this->assertSame( 501, $backup['rows'] );
        $this->assertStringContainsString( 'LIMIT 0, 500', implode( "\n", $wpdb->queries ) );
        $this->assertStringContainsString( 'LIMIT 500, 500', implode( "\n", $wpdb->queries ) );
        $this->assertStringContainsString( "Semi; colon and \\'quote\\'", $contents );
    }

    public function test_large_literals_and_escaped_values_pass_generated_and_restore_validation() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_posts' );
        $value = str_repeat( "A normal post with 'quotes'; and \\ characters\n", 7000 );
        $wpdb->table_rows['wp_posts'] = array( array( 'ID' => 1, 'post_content' => $value ) );
        $wpdb->create_sql['wp_posts'] = 'CREATE TABLE `wp_posts` (`ID` int, `post_content` longtext)';
        $backup = HSPSC_Maintenance::create_backup();
        $this->assertTrue( $backup['ok'] );
        $result = HSPSC_Maintenance::restore_backup( $backup['file'] );
        $this->assertTrue( $result['ok'] );
        $this->assertContains( "INSERT INTO `wp_posts` (`ID`, `post_content`) VALUES ('1', '" . addslashes( $value ) . "');", $wpdb->queries );
    }

    public function test_snapshot_preserves_rows_across_concurrent_deletion_between_batches() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_posts' );
        foreach ( range( 1, 501 ) as $id ) {
            $wpdb->table_rows['wp_posts'][] = array( 'ID' => $id );
        }
        $wpdb->after_first_batch = static function ( $db ) {
            array_shift( $db->table_rows['wp_posts'] );
        };
        $backup = HSPSC_Maintenance::create_backup();
        $this->assertTrue( $backup['ok'] );
        $this->assertCount( 500, $wpdb->table_rows['wp_posts'] );
        $this->assertSame( 501, $backup['rows'] );
        $this->assertContains( 'SELECT * FROM `wp_posts` ORDER BY `ID` LIMIT 500, 500', $wpdb->queries );
        $this->assertContains( 'ROLLBACK', $wpdb->queries );
        $this->assertStringContainsString( "VALUES ('501');", $this->read_backup_contents( $backup['path'] ) );
    }

    public function test_unsupported_engine_and_connection_changes_abort_the_backup() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->engine = 'MyISAM';
        $this->assertSame( 'unsupported_engine', HSPSC_Maintenance::create_backup()['error'] );
        $this->assertContains( 'ROLLBACK', $wpdb->queries );
        $wpdb->engine = 'InnoDB';
        $wpdb->connection_ids = array( '12', '13' );
        $this->assertSame( 'snapshot_lost', HSPSC_Maintenance::create_backup()['error'] );
        $wpdb->primary_key = false;
        $wpdb->table_rows['wp_posts'] = array_fill( 0, 501, array( 'ID' => 1 ) );
        $this->assertSame( 'missing_primary_key', HSPSC_Maintenance::create_backup()['error'] );
        $this->assertSame( array(), glob( $this->backup_dir . '/*.sql*' ) );
    }

    public function test_no_dump_is_created_in_public_or_incompletely_protected_directory() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $previous_root = $_SERVER['DOCUMENT_ROOT'] ?? null;
        wp_mkdir_p( $this->backup_dir );
        try {
            $_SERVER['DOCUMENT_ROOT'] = dirname( $this->backup_dir );
            $this->assertSame( 'unsafe_backup_dir', HSPSC_Maintenance::create_backup()['error'] );
        } finally {
            if ( null === $previous_root ) {
                unset( $_SERVER['DOCUMENT_ROOT'] );
            } else {
                $_SERVER['DOCUMENT_ROOT'] = $previous_root;
            }
        }
        file_put_contents( $this->backup_dir . '/.htaccess', 'custom rules' );
        $this->assertSame( 'unsafe_backup_dir', HSPSC_Maintenance::create_backup()['error'] );
        $this->assertSame( 'custom rules', file_get_contents( $this->backup_dir . '/.htaccess' ) );
        $this->assertSame( array(), glob( $this->backup_dir . '/*.sql*' ) );
    }

    public function test_restore_diagnostics_never_include_row_contents() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->query_fail_patterns = array( 'INSERT INTO' );
        $file = 'hsp-db-backup-2026-04-25_10-20-32.sql';
        wp_mkdir_p( $this->backup_dir );
        foreach ( array( 'query_failed' => '', 'unsafe_statement' => ', 2' ) as $error => $tail ) {
            $sql = "INSERT INTO `wp_users` (`user_email`) VALUES ('contact@example.test'{$tail});";
            file_put_contents( $this->backup_dir . '/' . $file, $sql );
            $result = $this->restore_signed_fixture( $file );
            $this->assertSame( $error, $result['error'] );
            $this->assertStringNotContainsString( 'contact@example.test', wp_json_encode( $result ) );
            $details = ( new ReflectionMethod( 'HSPSC_Admin', 'get_restore_backup_error_details' ) )->invoke( null, $result );
            $this->assertStringNotContainsString( 'contact@example.test', implode( ' ', $details ) );
            $this->assertStringContainsString( 'INSERT wp_users', implode( ' ', $details ) );
        }
    }

    /** @dataProvider failed_backup_reads */
    public function test_failed_database_reads_remove_the_incomplete_unsigned_backup( $pattern, $error ) {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_posts', 'wp_options' );
        for ( $i = 1; $i <= 501; ++$i ) {
            $wpdb->table_rows['wp_posts'][] = array( 'ID' => $i );
        }
        $wpdb->query_fail_patterns = array( $pattern );

        $backup = HSPSC_Maintenance::create_backup();

        $this->assertFalse( $backup['ok'] );
        $this->assertSame( $error, $backup['error'] );
        $this->assertSame( array(), glob( $this->backup_dir . '/*.sql*' ) );
    }

    public static function failed_backup_reads() {
        return array(
            'transaction failed' => array( 'START TRANSACTION', 'snapshot_failed' ),
            'schema after one completed table' => array( 'SHOW CREATE TABLE `wp_options`', 'schema_read_failed' ),
            'second row batch' => array( 'SELECT * FROM `wp_posts` ORDER BY `ID` LIMIT 500, 500', 'rows_read_failed' ),
        );
    }

    public function test_failed_backup_line_write_removes_the_partial_dump_and_signature() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_posts' );
        $wpdb->table_rows['wp_posts'] = array( array( 'ID' => 1 ) );

        $backup = HSPSC_Maintenance_Failed_Write::create_backup();

        $this->assertFalse( $backup['ok'] );
        $this->assertSame( 'write_failed', $backup['error'] );
        $this->assertSame( array(), glob( $this->backup_dir . '/*.sql*' ) );
    }

    public function test_short_backup_line_writes_are_reported_as_failures() {
        $scheme = 'hspsc-short-write';
        $this->assertTrue( stream_wrapper_register( $scheme, 'HSPSC_Maintenance_Short_Write_Stream' ) );
        $handle = fopen( $scheme . '://backup', 'wb' );
        try {
            $writer = new ReflectionMethod( 'HSPSC_Maintenance', 'write_backup_line' );
            $this->assertFalse( $writer->invoke( null, $handle, 'A complete backup line', false ) );
        } finally {
            fclose( $handle );
            stream_wrapper_unregister( $scheme );
        }
    }

    /**
     * Checks SQL dump replay without the writer's placeholder-unescape filters.
     */
    public function test_real_database_backup_preserves_snapshot_and_percent_values_in_another_query_context() {
        global $wpdb;

        $original = $wpdb;
        $database = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
        $prefix = $original->prefix . 'hspsc_export_' . wp_rand( 10000, 99999 ) . '_';
        $database->set_prefix( $prefix );
        $table = $prefix . 'items';
        $value = "Sale 50% _item_ and 'quote' with \\ backslash";
        $original_callback = array( $original, 'remove_placeholder_escape' );
        $writer_callback = array( $database, 'remove_placeholder_escape' );
        $original_priority = false;
        $reader_context_installed = false;
        $reader_filter = static function ( $query ) {
            return str_replace( '{hspsc-different-reader-placeholder}', '%', $query );
        };
        $writer = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
        $deleted = null;
        $concurrent_delete = static function ( $query ) use ( $table, $writer, &$deleted ) {
            if ( str_contains( $query, "FROM `{$table}` ORDER BY `id` LIMIT 500, 500" ) ) {
                $deleted = $writer->query( "DELETE FROM `{$table}` WHERE `id` = 1" );
            }
            return $query;
        };
        $temporary_table_filters = array(
            '_create_temporary_tables' => has_filter( 'query', array( $this, '_create_temporary_tables' ) ),
            '_drop_temporary_tables' => has_filter( 'query', array( $this, '_drop_temporary_tables' ) ),
        );

        // Prime normal site state before temporarily narrowing the active table prefix.
        wp_salt( 'auth' );
        HSPSC_Settings::get_all();
        HSPSC_Utils::get_filesystem();

        try {
            // This independent connection owns one permanent fixture table; the test
            // framework's temporary-table rewrites would change SHOW CREATE output.
            foreach ( $temporary_table_filters as $callback => $priority ) {
                if ( false !== $priority ) {
                    remove_filter( 'query', array( $this, $callback ), $priority );
                }
            }
            $this->assertNotFalse( $database->query( "CREATE TABLE `{$table}` (`id` bigint NOT NULL PRIMARY KEY, `value` longtext) ENGINE=InnoDB" ) );
            $this->assertSame( 1, $database->insert( $table, array( 'id' => 1, 'value' => $value ) ) );
            $extra = implode( ',', array_map( static fn ( $id ) => "($id, 'batch')", range( 2, 501 ) ) );
            $this->assertSame( 500, $database->query( "INSERT INTO `{$table}` VALUES {$extra}" ) );
            $schema = $database->get_row( 'SHOW CREATE TABLE ' . $table, ARRAY_A );
            $this->assertStringStartsWith( 'CREATE TABLE ', $schema['Create Table'] );
            $wpdb = $database;
            add_filter( 'query', $concurrent_delete );
            $backup = HSPSC_Maintenance::create_backup();
            remove_filter( 'query', $concurrent_delete );
            $this->assertTrue( $backup['ok'], $backup['error'] ?? '' );
            $this->assertSame( 1, $deleted );
            $this->assertSame( 501, $backup['rows'] );
            $this->assertSame( '500', $database->get_var( "SELECT COUNT(*) FROM `{$table}`" ) );
            $this->assertSame( 1, $backup['tables'] );
            $contents = $this->read_backup_contents( $backup['path'] );
            $this->assertStringContainsString( '50% _item_', $contents );
            $this->assertStringNotContainsString( $database->placeholder_escape(), $contents );
            $this->assertNotFalse( $database->query( "DELETE FROM `{$table}`" ) );

            // Another request has a different placeholder marker and cannot repair old tokens.
            $original_priority = has_filter( 'query', $original_callback );
            if ( false !== $original_priority ) {
                remove_filter( 'query', $original_callback, $original_priority );
            }
            remove_filter( 'query', $writer_callback, 0 );
            add_filter( 'query', $reader_filter, 0 );
            $reader_context_installed = true;

            $result = HSPSC_Maintenance::restore_backup( $backup['file'] );
            $this->assertTrue( $result['ok'] );
            $this->assertSame( $value, $database->get_var( "SELECT `value` FROM `{$table}` WHERE `id` = 1" ) );
            $this->assertSame( '501', $database->get_var( "SELECT COUNT(*) FROM `{$table}`" ) );
            $this->assertSame( 'batch', $database->get_var( "SELECT `value` FROM `{$table}` WHERE `id` = 501" ) );
        } finally {
            remove_filter( 'query', $concurrent_delete );
            remove_filter( 'query', array( $writer, 'remove_placeholder_escape' ), 0 );
            $writer->close();
            $database->query( "DROP TABLE IF EXISTS `{$table}`" );
            foreach ( $temporary_table_filters as $callback => $priority ) {
                if ( false !== $priority ) {
                    add_filter( 'query', array( $this, $callback ), $priority );
                }
            }
            if ( $reader_context_installed ) {
                remove_filter( 'query', $reader_filter, 0 );
                if ( false !== $original_priority ) {
                    add_filter( 'query', $original_callback, $original_priority );
                }
            }
            remove_filter( 'query', $writer_callback, 0 );
            $database->close();
            $wpdb = $original;
            HSPSC_Settings::reset_cache();
        }
    }

    public function test_restore_backup_reinserts_rows() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_posts' );
        $wpdb->table_rows = array(
            'wp_posts' => array(
                array( 'ID' => 1, 'post_title' => 'Hello' ),
                array( 'ID' => 2, 'post_title' => 'World' ),
            ),
        );
        $wpdb->create_sql = array(
            'wp_posts' => 'CREATE TABLE `wp_posts` (`ID` int(11) NOT NULL, `post_title` text)',
        );

        $backup = HSPSC_Maintenance::create_backup();
        $this->assertTrue( $backup['ok'] );

        $restore = HSPSC_Maintenance::restore_backup( $backup['file'] );

        $this->assertTrue( $restore['ok'] );
        $this->assertGreaterThanOrEqual( 5, $restore['statements'] );
        $this->assertStringContainsString( 'DROP TABLE IF EXISTS `wp_posts`', implode( "\n", $wpdb->queries ) );
        $this->assertStringContainsString( 'INSERT INTO `wp_posts`', implode( "\n", $wpdb->queries ) );
    }

    public function test_restore_backup_handles_semicolons_inside_values() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();

        $file = 'hsp-db-backup-2026-04-25_10-20-30.sql';
        $path = $this->backup_dir . '/' . $file;
        wp_mkdir_p( $this->backup_dir );
        file_put_contents(
            $path,
            "SET FOREIGN_KEY_CHECKS=0;\n"
            . "INSERT INTO `wp_posts` (`ID`, `post_title`) VALUES ('1', 'A title; with semicolon');\n"
            . "SET FOREIGN_KEY_CHECKS=1;\n"
        );

        $restore = $this->restore_signed_fixture( $file );

        $this->assertTrue( $restore['ok'] );
        $this->assertSame( 3, $restore['statements'] );
        $this->assertSame( 1, $restore['tables']['wp_posts']['insert'] );
        $this->assertNotEmpty( $restore['warnings'] );
        $this->assertContains( "INSERT INTO `wp_posts` (`ID`, `post_title`) VALUES ('1', 'A title; with semicolon');", $wpdb->queries );
    }

    public function test_restore_backup_accepts_randomized_backup_names() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();

        $file = 'hsp-db-backup-2026-04-25_10-20-30-AbCdEf123456.sql';
        $path = $this->backup_dir . '/' . $file;
        wp_mkdir_p( $this->backup_dir );
        file_put_contents( $path, "INSERT INTO `wp_posts` (`ID`) VALUES ('1');\n" );

        $restore = $this->restore_signed_fixture( $file );

        $this->assertTrue( $restore['ok'] );
        $this->assertSame( 1, $restore['statements'] );
        $this->assertSame( 1, $restore['tables']['wp_posts']['insert'] );
        $this->assertNotEmpty( $restore['warnings'] );
    }

    public function test_restore_backup_rejects_non_wordpress_tables_before_any_query() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();

        $file = 'hsp-db-backup-2026-04-25_10-20-31.sql';
        $path = $this->backup_dir . '/' . $file;
        wp_mkdir_p( $this->backup_dir );
        file_put_contents(
            $path,
            "DROP TABLE IF EXISTS `other_logs`;\n"
            . "CREATE TABLE `other_logs` (`id` int(11) NOT NULL);\n"
            . "INSERT INTO `other_logs` (`id`) VALUES ('1');\n"
            . "INSERT INTO `wp_posts` (`ID`) VALUES ('2');\n"
        );

        $restore = $this->restore_signed_fixture( $file );

        $this->assertFalse( $restore['ok'] );
        $this->assertSame( 'unsafe_statement', $restore['error'] );
        $this->assertSame( 0, $restore['executed'] );
        $this->assertSame( 3, $restore['skipped'] );
        $this->assertCount( 3, $restore['skipped_statements'] );
        $this->assertSame( 'non_wordpress_table', $restore['skipped_statements'][0]['reason'] );
        $this->assertSame( array(), $wpdb->queries );
    }

    public function test_restore_backup_fails_when_no_wordpress_tables_are_restored() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();

        $file = 'hsp-db-backup-2026-04-25_10-20-34.sql';
        $path = $this->backup_dir . '/' . $file;
        wp_mkdir_p( $this->backup_dir );
        file_put_contents(
            $path,
            "SET FOREIGN_KEY_CHECKS=0;\n"
            . "DROP TABLE IF EXISTS `old_posts`;\n"
            . "CREATE TABLE `old_posts` (`ID` int(11) NOT NULL);\n"
            . "INSERT INTO `old_posts` (`ID`) VALUES ('1');\n"
            . "SET FOREIGN_KEY_CHECKS=1;\n"
        );

        $restore = $this->restore_signed_fixture( $file );

        $this->assertFalse( $restore['ok'] );
        $this->assertSame( 'unsafe_statement', $restore['error'] );
        $this->assertSame( 0, $restore['executed'] );
        $this->assertSame( 3, $restore['skipped'] );
        $this->assertNotEmpty( $restore['skipped_statements'] );
        $this->assertSame( array(), $wpdb->queries );
    }

    public function test_restore_backup_reports_query_failures() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->query_fail_patterns = array( 'INSERT INTO `wp_posts`' );

        $file = 'hsp-db-backup-2026-04-25_10-20-32.sql';
        $path = $this->backup_dir . '/' . $file;
        wp_mkdir_p( $this->backup_dir );
        file_put_contents( $path, "INSERT INTO `wp_posts` (`ID`) VALUES ('1');\n" );

        $restore = $this->restore_signed_fixture( $file );

        $this->assertFalse( $restore['ok'] );
        $this->assertSame( 'query_failed', $restore['error'] );
        $this->assertSame( 1, $restore['statement'] );
    }

    public function test_partially_executed_restore_invalidates_page_asset_and_object_caches_on_failure() {
        global $wpdb;
        HSPSC_Utils::ensure_cache_dirs();
        $page = HSPSC_PATH . '/pages/partial-restore.html';
        $asset = HSPSC_PATH . '/assets/partial-restore.min.js';
        file_put_contents( $page, 'old database page' );
        file_put_contents( $asset, 'old database asset' );
        wp_cache_set( 'partial-restore', 'old database value', 'hspsc-tests' );
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->query_fail_patterns = array( "VALUES ('2')" );
        $file = 'hsp-db-backup-2026-04-25_10-20-44.sql';
        wp_mkdir_p( $this->backup_dir );
        file_put_contents(
            $this->backup_dir . '/' . $file,
            "SET FOREIGN_KEY_CHECKS=0;\nDROP TABLE IF EXISTS `wp_posts`;\nCREATE TABLE `wp_posts` (`ID` bigint NOT NULL);\nINSERT INTO `wp_posts` (`ID`) VALUES ('1');\nINSERT INTO `wp_posts` (`ID`) VALUES ('2');\nSET FOREIGN_KEY_CHECKS=1;"
        );
        try {
            $restore = $this->restore_signed_fixture( $file );

            $this->assertFalse( $restore['ok'] );
            $this->assertSame( 'query_failed', $restore['error'] );
            $this->assertSame( 4, $restore['executed'] );
            $this->assertFileDoesNotExist( $page );
            $this->assertFileDoesNotExist( $asset );
            $this->assertFalse( wp_cache_get( 'partial-restore', 'hspsc-tests', false, $found ) );
            $this->assertFalse( $found );
            $this->assertContains( 'SET FOREIGN_KEY_CHECKS=1', $wpdb->queries );
        } finally {
            wp_delete_file( $page );
            wp_delete_file( $asset );
        }
    }

    public function test_list_and_delete_backups_work() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_options' );
        $wpdb->table_rows = array( 'wp_options' => array() );
        $wpdb->create_sql = array( 'wp_options' => 'CREATE TABLE `wp_options` (`option_id` int(11) NOT NULL)' );

        $backup = HSPSC_Maintenance::create_backup();
        $this->assertTrue( $backup['ok'] );

        $backups = HSPSC_Maintenance::list_backups();
        $this->assertNotEmpty( $backups );
        $this->assertSame( $backup['file'], $backups[0]['file'] );

        $deleted = HSPSC_Maintenance::delete_backup( $backup['file'] );
        $this->assertTrue( $deleted );
        $this->assertFileDoesNotExist( $backup['path'] );
    }

    public function test_delete_backup_falls_back_when_wp_delete_file_is_blocked() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_options' );
        $wpdb->table_rows = array( 'wp_options' => array() );
        $wpdb->create_sql = array( 'wp_options' => 'CREATE TABLE `wp_options` (`option_id` int(11) NOT NULL)' );

        $backup = HSPSC_Maintenance::create_backup();
        $this->assertTrue( $backup['ok'] );

        add_filter(
            'wp_delete_file',
            static function () {
                return '';
            }
        );

        $deleted = HSPSC_Maintenance::delete_backup( $backup['file'] );

        remove_all_filters( 'wp_delete_file' );

        $this->assertTrue( $deleted );
        $this->assertFileDoesNotExist( $backup['path'] );
    }

    public function test_list_and_delete_hspsc_prefixed_backup_files() {
        wp_mkdir_p( $this->backup_dir );

        $file = 'hspsc-db-backup-2026-04-25_10-20-33.sql';
        $path = $this->backup_dir . '/' . $file;
        file_put_contents( $path, '-- backup' );

        $backups = HSPSC_Maintenance::list_backups();
        $this->assertNotEmpty( $backups );
        $this->assertSame( $file, $backups[0]['file'] );

        $this->assertTrue( HSPSC_Maintenance::delete_backup( $file ) );
        $this->assertFileDoesNotExist( $path );
    }

    public function test_default_backup_dir_is_scoped_to_this_wordpress_install() {
        $dir = ( new ReflectionMethod( 'HSPSC_Maintenance', 'get_default_backup_dir' ) )->invoke( null );
        $site_dir = $this->get_backup_site_dir_name();

        $this->assertStringEndsWith( '/' . $site_dir, wp_normalize_path( $dir ) );
        $this->assertNotSame( wp_normalize_path( dirname( untrailingslashit( $dir ) ) ), wp_normalize_path( $dir ) );
    }

    public function test_list_backups_ignores_files_in_shared_parent_backup_directory() {
        $shared_parent = dirname( untrailingslashit( $this->backup_dir ) );
        wp_mkdir_p( $shared_parent );

        $file = 'hsp-db-backup-2026-04-25_10-20-35.sql';
        $path = $shared_parent . '/' . $file;
        file_put_contents( $path, '-- backup from another site' );

        $backups = HSPSC_Maintenance::list_backups();

        $this->assertNotContains( $file, wp_list_pluck( $backups, 'file' ) );
        $this->assertFalse( HSPSC_Maintenance::delete_backup( $file ) );
        $this->assertFileExists( $path );

        wp_delete_file( $path );
    }

    public function test_list_backups_includes_current_site_backup_directory() {
        wp_mkdir_p( $this->backup_dir );

        $file = 'hsp-db-backup-2026-04-25_10-20-36.sql';
        $path = $this->backup_dir . '/' . $file;
        file_put_contents( $path, '-- current site backup' );

        $backups = HSPSC_Maintenance::list_backups();

        $this->assertContains( $file, wp_list_pluck( $backups, 'file' ) );
        $this->assertTrue( HSPSC_Maintenance::delete_backup( $file ) );
        $this->assertFileDoesNotExist( $path );
    }

    public function test_create_backup_writes_directory_protection_files() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_options' );
        $wpdb->table_rows = array( 'wp_options' => array() );
        $wpdb->create_sql = array( 'wp_options' => 'CREATE TABLE `wp_options` (`option_id` int(11) NOT NULL)' );

        $backup = HSPSC_Maintenance::create_backup();

        $this->assertTrue( $backup['ok'] );
        $this->assertFileExists( $this->backup_dir . '/index.php' );
        $this->assertFileExists( $this->backup_dir . '/.htaccess' );
        $this->assertFileExists( $this->backup_dir . '/web.config' );
        $this->assertStringContainsString( 'Require all denied', file_get_contents( $this->backup_dir . '/.htaccess' ) );
        $this->assertStringContainsString( '<authorization>', file_get_contents( $this->backup_dir . '/web.config' ) );
    }

    public function test_backup_has_a_signature_and_modified_bytes_are_rejected() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_posts' );
        $backup = HSPSC_Maintenance::create_backup();
        $this->assertTrue( $backup['ok'] );
        $this->assertFileExists( $backup['path'] . '.sig' );
        file_put_contents( $backup['path'], 'modified bytes', FILE_APPEND );
        $wpdb->queries = array();
        $result = HSPSC_Maintenance::restore_backup( $backup['file'] );
        $this->assertFalse( $result['ok'] );
        $this->assertSame( 'integrity_failed', $result['error'] );
        $this->assertSame( array(), $wpdb->queries );
    }

    public function test_unsigned_legacy_backup_is_rejected_before_sql() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        wp_mkdir_p( $this->backup_dir );
        $file = 'hsp-db-backup-2026-04-25_10-20-40.sql';
        file_put_contents( $this->backup_dir . '/' . $file, "DROP TABLE IF EXISTS `wp_posts`;" );
        $result = HSPSC_Maintenance::restore_backup( $file );
        $this->assertSame( 'missing_signature', $result['error'] );
        $this->assertSame( array(), $wpdb->queries );
    }

    public function test_signature_is_bound_to_filename_and_site() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_posts' );
        $backup = HSPSC_Maintenance::create_backup();
        $file = 'hsp-db-backup-2026-04-25_10-20-41.sql' . ( $backup['compressed'] ? '.gz' : '' );
        copy( $backup['path'], $this->backup_dir . '/' . $file );
        copy( $backup['path'] . '.sig', $this->backup_dir . '/' . $file . '.sig' );
        $wpdb->queries = array();
        $this->assertSame( 'integrity_failed', HSPSC_Maintenance::restore_backup( $file )['error'] );
        $this->assertSame( array(), $wpdb->queries );
    }

    public function test_generated_boolean_null_and_reserved_column_values_restore() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_flags' );
        $wpdb->create_sql = array( 'wp_flags' => 'CREATE TABLE `wp_flags` (`select` tinyint, `connection` tinyint, `note` text)' );
        $wpdb->table_rows = array( 'wp_flags' => array( array( 'select' => true, 'connection' => false, 'note' => null ) ) );
        $backup = HSPSC_Maintenance::create_backup();
        $this->assertTrue( $backup['ok'] );
        $result = HSPSC_Maintenance::restore_backup( $backup['file'] );
        $this->assertTrue( $result['ok'] );
        $this->assertSame( 1, $result['tables']['wp_flags']['insert'] );
    }

    public function test_a_different_site_cannot_restore_the_same_signed_bytes() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        $wpdb->tables = array( 'wp_posts' );
        $backup = HSPSC_Maintenance::create_backup();
        $directory = $this->backup_dir;
        $same_directory = static function () use ( $directory ) {
            return $directory;
        };
        $different_site = static function () {
            return 'https://another-store.example';
        };
        add_filter( 'hspsc_db_backup_dir', $same_directory );
        add_filter( 'home_url', $different_site );
        $wpdb->queries = array();
        try {
            $result = HSPSC_Maintenance::restore_backup( $backup['file'] );
            $this->assertSame( 'integrity_failed', $result['error'] );
            $this->assertSame( array(), $wpdb->queries );
        } finally {
            remove_filter( 'hspsc_db_backup_dir', $same_directory );
            remove_filter( 'home_url', $different_site );
        }
    }

    public function test_multisite_backup_scope_and_table_ownership_fail_closed() {
        if ( ! function_exists( 'proc_open' ) ) {
            $this->markTestSkipped( 'PHP process execution unavailable.' );
        }
        $directory = trailingslashit( sys_get_temp_dir() ) . 'hspsc-multisite-backups-' . wp_generate_uuid4();
        wp_mkdir_p( $directory . '/wordpress/wp-content' );
        $script = tempnam( sys_get_temp_dir(), 'hspsc-multisite-test-' );
        $body = <<<'PHP'
define( 'ARRAY_A', 'ARRAY_A' );
define( 'OBJECT', 'OBJECT' );
$blog_id = 2;
$backup_override = null;
function is_multisite() { return true; }
function get_current_blog_id() { global $blog_id; return $blog_id; }
function get_current_network_id() { return 1; }
function home_url() { return 'https://example.test/site-' . get_current_blog_id() . '/'; }
function site_url() { return home_url(); }
function untrailingslashit( $path ) { return rtrim( $path, '/\\' ); }
function trailingslashit( $path ) { return untrailingslashit( $path ) . '/'; }
function wp_unslash( $path ) { return stripslashes( $path ); }
function wp_normalize_path( $path ) { return str_replace( '\\', '/', $path ); }
function wp_parse_url( $url, $part = -1 ) { return parse_url( $url, $part ); }
function wp_is_writable( $path ) { return is_writable( $path ); }
function wp_mkdir_p( $path ) { return is_dir( $path ) || mkdir( $path, 0777, true ); }
function wp_generate_password( $length, $special, $extra ) { return substr( bin2hex( random_bytes( 12 ) ), 0, $length ); }
function wp_salt( $scheme ) { return 'isolated-multisite-backup-test-key'; }
function wp_delete_file( $path ) { return ! file_exists( $path ) || unlink( $path ); }
function apply_filters( $name, $value ) { global $backup_override; return 'hspsc_db_backup_dir' === $name && null !== $backup_override ? $backup_override : $value; }
class WP_UnitTestCase {}
class HSPSC_Utils {
    public static function atomic_write( $path, $contents ) { return strlen( $contents ) === file_put_contents( $path, $contents ); }
}
require HSPSC_TEST_REPOSITORY . '/includes/class-hspsc-maintenance.php';
require HSPSC_TEST_REPOSITORY . '/tests/test-maintenance.php';
$scope_method = new ReflectionMethod( 'HSPSC_Maintenance', 'get_backup_site_dir_name' );
$scope_two = $scope_method->invoke( null );
$blog_id = 3;
$scope_three = $scope_method->invoke( null );
$data = array( 'scopes_differ' => $scope_two !== $scope_three );
$backup_override = HSPSC_TEST_DIRECTORY . '/shared-backups';
$wpdb = new HSPSC_Maintenance_WPDB_Mock();
$blog_id = 2;
$wpdb->prefix = 'wp_2_';
$wpdb->tables = array( 'wp_2_posts' );
$backup_two = HSPSC_Maintenance::create_backup();
$blog_id = 3;
$wpdb->prefix = 'wp_3_';
$wpdb->tables = array( 'wp_3_posts' );
$backup_three = HSPSC_Maintenance::create_backup();
$blog_id = 2;
$wpdb->prefix = 'wp_2_';
$data['created'] = $backup_two['ok'] && $backup_three['ok'];
$data['visible_files'] = array_column( HSPSC_Maintenance::list_backups(), 'file' );
$data['own_file'] = $backup_two['file'];
$data['foreign_delete'] = HSPSC_Maintenance::delete_backup( $backup_three['file'] );
$data['foreign_exists'] = file_exists( $backup_three['path'] );
$data['foreign_restore_error'] = HSPSC_Maintenance::restore_backup( $backup_three['file'] )['error'];
$legacy_file = 'hsp-db-backup-2026-11-05_20-00-00-ABCDEF123456.sql';
$legacy_sql = 'DROP TABLE IF EXISTS `wp_2_posts`;';
$legacy_scope = 'example-test-wordpress-' . substr( md5( wp_normalize_path( ABSPATH ) ), 0, 12 );
file_put_contents( $backup_override . '/' . $legacy_file, $legacy_sql );
file_put_contents( $backup_override . '/' . $legacy_file . '.sig', hash_hmac( 'sha256', 'hspsc-backup-v1|' . $legacy_scope . '|' . $legacy_file . '|' . $legacy_sql, wp_salt( 'auth' ) ) );
$data['legacy_visible'] = in_array( $legacy_file, array_column( HSPSC_Maintenance::list_backups(), 'file' ), true );
$data['legacy_delete'] = HSPSC_Maintenance::delete_backup( $legacy_file );
$data['legacy_restore_error'] = HSPSC_Maintenance::restore_backup( $legacy_file )['error'];
$blog_id = 1;
$wpdb->prefix = 'wp_';
$wpdb->tables = array( 'wp_posts', 'wp_2_posts', 'wp_users', 'wp_usermeta', 'wp_sitemeta', 'other_logs' );
$tables_method = new ReflectionMethod( 'HSPSC_Maintenance', 'get_tables' );
$data['main_site_tables'] = $tables_method->invoke( null );
$blog_id = 2;
$wpdb->prefix = 'wp_2_';
$wpdb->tables = array( 'wp_posts', 'wp_2_posts', 'wp_3_posts', 'wp_users', 'wp_sitemeta', 'other_logs' );
$data['subsite_tables'] = $tables_method->invoke( null );
echo json_encode( $data );
PHP;
        file_put_contents(
            $script,
            '<?php define( "ABSPATH", ' . var_export( $directory . '/wordpress/', true ) . ' );'
            . 'define( "WP_CONTENT_DIR", ' . var_export( $directory . '/wordpress/wp-content', true ) . ' );'
            . 'define( "HSPSC_TEST_DIRECTORY", ' . var_export( $directory, true ) . ' );'
            . 'define( "HSPSC_TEST_REPOSITORY", ' . var_export( dirname( __DIR__ ), true ) . ' );' . $body
        );
        try {
            $process = proc_open( array( PHP_BINARY, $script ), array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
            $this->assertIsResource( $process );
            fclose( $pipes[0] );
            $stdout = stream_get_contents( $pipes[1] );
            $stderr = stream_get_contents( $pipes[2] );
            fclose( $pipes[1] );
            fclose( $pipes[2] );
            $this->assertSame( 0, proc_close( $process ), $stderr );
            $result = json_decode( $stdout, true );
            $this->assertIsArray( $result, $stdout . $stderr );
            $this->assertTrue( $result['scopes_differ'] );
            $this->assertTrue( $result['created'] );
            $this->assertSame( array( $result['own_file'] ), $result['visible_files'] );
            $this->assertFalse( $result['foreign_delete'] );
            $this->assertTrue( $result['foreign_exists'] );
            $this->assertSame( 'integrity_failed', $result['foreign_restore_error'] );
            $this->assertFalse( $result['legacy_visible'] );
            $this->assertFalse( $result['legacy_delete'] );
            $this->assertSame( 'integrity_failed', $result['legacy_restore_error'] );
            $this->assertSame( array( 'wp_posts' ), $result['main_site_tables'] );
            $this->assertSame( array( 'wp_2_posts' ), $result['subsite_tables'] );
        } finally {
            unlink( $script );
            $this->delete_dir_recursively( $directory );
        }
    }

    /** @dataProvider unsafe_restore_statements */
    public function test_sql_preflight_rejects_secondary_table_targets_and_expressions( $sql ) {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        wp_mkdir_p( $this->backup_dir );
        $file = 'hsp-db-backup-2026-04-25_10-20-42.sql';
        file_put_contents( $this->backup_dir . '/' . $file, "DROP TABLE IF EXISTS `wp_posts`;\n" . $sql );
        $result = $this->restore_signed_fixture( $file );
        $this->assertFalse( $result['ok'] );
        $this->assertSame( 'unsafe_statement', $result['error'] );
        $this->assertSame( array(), $wpdb->queries );
    }

    public function unsafe_restore_statements() {
        return array(
            array( 'DROP TABLE IF EXISTS `wp_posts`, `other_logs`;' ),
            array( 'INSERT INTO `wp_posts` (`ID`) SELECT `id` FROM `other_logs`;' ),
            array( 'INSERT INTO `wp_posts` (`ID`) VALUES (SLEEP(1));' ),
            array( 'CREATE TABLE `wp_posts` AS SELECT * FROM `other_logs`;' ),
            array( 'CREATE TABLE `wp_posts` (`ID` int, FOREIGN KEY (`ID`) REFERENCES `other_logs` (`id`));' ),
            array( 'CREATE TABLE `wp_posts` (`ID` int, FOREIGN KEY (`ID`) REFERENCES `wp_other`.`secret` (`id`));' ),
        );
    }

    public function test_restore_rejects_symlink_to_another_directory() {
        global $wpdb;
        $wpdb = new HSPSC_Maintenance_WPDB_Mock();
        wp_mkdir_p( $this->backup_dir );
        $outside = tempnam( sys_get_temp_dir(), 'hspsc-backup-' );
        $file = 'hsp-db-backup-2026-04-25_10-20-43.sql';
        $path = $this->backup_dir . '/' . $file;
        try {
            file_put_contents( $outside, 'DROP TABLE IF EXISTS `wp_posts`;' );
            if ( ! function_exists( 'symlink' ) || ! @symlink( $outside, $path ) ) {
                $this->markTestSkipped( 'Symlinks are unavailable.' );
            }
            $this->assertSame( 'path_outside_backup_dir', HSPSC_Maintenance::restore_backup( $file )['error'] );
            $this->assertSame( array(), $wpdb->queries );
        } finally {
            if ( is_link( $path ) ) {
                unlink( $path );
            }
            unlink( $outside );
        }
    }

    private function restore_signed_fixture( $file ) {
        $method = new ReflectionMethod( 'HSPSC_Maintenance', 'sign_backup' );
        $this->assertTrue( $method->invoke( null, $this->backup_dir . '/' . $file ) );
        return HSPSC_Maintenance::restore_backup( $file );
    }

    private function read_backup_contents( $path ) {
        $contents = file_get_contents( $path );
        if ( substr( $path, -3 ) === '.gz' ) {
            $decoded = gzdecode( $contents );
            return is_string( $decoded ) ? $decoded : '';
        }

        return (string) $contents;
    }

    private function get_backup_site_dir_name() {
        $ref = new ReflectionClass( 'HSPSC_Maintenance' );
        $method = $ref->getMethod( 'get_backup_site_dir_name' );

        return $method->invoke( null );
    }

    private function delete_dir_recursively( $dir ) {
        if ( ! is_dir( $dir ) ) {
            return;
        }

        $items = scandir( $dir );
        if ( ! is_array( $items ) ) {
            return;
        }

        foreach ( $items as $item ) {
            if ( $item === '.' || $item === '..' ) {
                continue;
            }

            $path = $dir . '/' . $item;
            if ( is_dir( $path ) ) {
                $this->delete_dir_recursively( $path );
                @rmdir( $path );
            } else {
                @unlink( $path );
            }
        }

        @rmdir( $dir );
    }
}
