<?php
/** Local portable backups. @package DigiterMigrationLite */
defined( 'ABSPATH' ) || exit;

final class DGMLT_Backup {

	/** No database writes: enumerate only this site's tables. */
	public static function tables() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A database backup must enumerate the actual schema.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SHOW FULL TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ), ARRAY_N );
		if ( $wpdb->last_error || ! $rows ) {
			throw new RuntimeException( esc_html__( 'Cannot read the database schema. A MySQL or MariaDB WordPress installation is required.', 'digiter-migration-lite' ) );
		}
		$tables = array();
		foreach ( $rows as $row ) {
			if ( 'BASE TABLE' !== $row[1] ) {
				throw new RuntimeException( esc_html__( 'This database includes views. Use a database administration tool to export views and their dependencies.', 'digiter-migration-lite' ) );
			}
			$tables[] = $row[0];
		}
		sort( $tables );
		return $tables;
	}

	/** Require private temporary storage outside all known web roots. */
	public static function root() {
		$base = realpath( sys_get_temp_dir() );
		if ( ! $base || ! self::fs()->is_writable( $base ) ) {
			throw new RuntimeException( esc_html__( 'A writable private system temporary directory is required.', 'digiter-migration-lite' ) );
		}
		$roots = array( ABSPATH, WP_CONTENT_DIR );
		if ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) ) {
			$roots[] = sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) );
		}
		foreach ( $roots as $webroot ) {
			$webroot = realpath( $webroot );
			if ( $webroot && str_starts_with( strtolower( trailingslashit( wp_normalize_path( $base ) ) ), strtolower( trailingslashit( wp_normalize_path( $webroot ) ) ) ) ) {
				throw new RuntimeException( esc_html__( 'The system temporary directory is inside the website. Ask your host to provide private temporary storage outside the web root.', 'digiter-migration-lite' ) );
			}
		}
		$root = trailingslashit( $base ) . 'digiter-migration-lite-' . substr( hash_hmac( 'sha256', ABSPATH, wp_salt() ), 0, 20 );
		if ( is_link( $root ) ) {
			throw new RuntimeException( esc_html__( 'Backup storage must not be a symbolic link.', 'digiter-migration-lite' ) );
		}
		return $root;
	}

	/** Initialize direct local filesystem operations, never an FTP credential flow. */
	private static function fs() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		return new WP_Filesystem_Direct( null );
	}

	/** Paths come from a validated server-generated ID only. */
	public static function directory( $id ) {
		if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{32}$/D', $id ) ) {
			throw new RuntimeException( esc_html__( 'Invalid backup identifier.', 'digiter-migration-lite' ) );
		}
		return self::root() . '/' . $id;
	}

	/** Only the administrator who started the job can operate on it. */
	public static function owned( $id, $allow_expired = false ) {
		self::directory( $id );
		wp_cache_delete( 'dgmlt_jobs', 'options' );
		$jobs = get_option( 'dgmlt_jobs', array() );
		if ( empty( $jobs[ $id ] ) || (int) $jobs[ $id ]['owner'] !== get_current_user_id() ) {
			throw new RuntimeException( esc_html__( 'Backup not found for this account.', 'digiter-migration-lite' ) );
		}
		if ( ! $allow_expired && $jobs[ $id ]['created'] < time() - DAY_IN_SECONDS ) {
			throw new RuntimeException( esc_html__( 'This temporary backup has expired. Create a new backup.', 'digiter-migration-lite' ) );
		}
		return $jobs[ $id ];
	}

	private static function save( $job ) {
		self::update_registry( $job['id'], $job );
	}

	/** Serialize registry writes so concurrent jobs cannot overwrite each other's metadata. */
	private static function update_registry( $id, $job ) {
		$root = self::storage();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- WP_Filesystem does not offer cross-request advisory locks.
		$handle = fopen( $root . '/registry.lock', 'c' );
		if ( ! $handle ) {
			throw new RuntimeException( esc_html__( 'Could not open the backup registry lock.', 'digiter-migration-lite' ) );
		}
		if ( ! flock( $handle, LOCK_EX ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close an unused lock handle.
			fclose( $handle );
			throw new RuntimeException( esc_html__( 'Could not lock the backup registry.', 'digiter-migration-lite' ) );
		}
		try {
			wp_cache_delete( 'dgmlt_jobs', 'options' );
			$jobs = get_option( 'dgmlt_jobs', array() );
			if ( null === $job ) {
				unset( $jobs[ $id ] );
			} else {
				$jobs[ $id ] = $job;
			}
			update_option( 'dgmlt_jobs', $jobs, false );
		} finally {
			self::unlock( $handle );
		}
	}

	/** Hosts may remove temporary directories between requests or cron runs. */
	private static function storage() {
		$root = self::root();
		if ( ! is_dir( $root ) && ! self::fs()->mkdir( $root, 0700 ) ) {
			throw new RuntimeException( esc_html__( 'Could not create private backup storage.', 'digiter-migration-lite' ) );
		}
		return $root;
	}

	/** A single active job per site avoids competing backup loads. */
	public static function create() {
		$root = self::storage();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Atomically serialize job creation; WP_Filesystem has no locking API.
		$lock = fopen( $root . '/create.lock', 'c' );
		if ( ! $lock ) {
			throw new RuntimeException( esc_html__( 'Could not lock backup storage.', 'digiter-migration-lite' ) );
		}
		if ( ! flock( $lock, LOCK_EX | LOCK_NB ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Release an unused advisory-lock handle.
			fclose( $lock );
			throw new RuntimeException( esc_html__( 'Another backup is being created. Reload this page shortly.', 'digiter-migration-lite' ) );
		}
		try {
			return self::create_locked();
		} finally {
			self::unlock( $lock );
		}
	}

	private static function create_locked() {
		if ( is_multisite() || ! class_exists( 'ZipArchive' ) || ! empty( $GLOBALS['@pdo'] ) || ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) ) {
			throw new RuntimeException( esc_html__( 'Lite requires a single-site MySQL/MariaDB installation and the PHP ZIP extension.', 'digiter-migration-lite' ) );
		}
		self::cleanup();
		foreach ( get_option( 'dgmlt_jobs', array() ) as $existing ) {
			if ( in_array( $existing['phase'], array( 'database', 'files' ), true ) ) {
				throw new RuntimeException( esc_html__( 'A backup is already running. Resume it or remove it before starting another.', 'digiter-migration-lite' ) );
			}
		}
		$tables = self::tables();
		$id = str_replace( '-', '', wp_generate_uuid4() );
		$dir = self::directory( $id );
		$fs = self::fs();
		if ( ( ! is_dir( self::root() ) && ! $fs->mkdir( self::root(), 0700 ) ) || ! $fs->mkdir( $dir, 0700 ) ) {
			throw new RuntimeException( esc_html__( 'Could not create private backup storage.', 'digiter-migration-lite' ) );
		}
		$job = array( 'id' => $id, 'owner' => get_current_user_id(), 'created' => time(), 'phase' => 'database', 'tables' => $tables, 'table' => 0, 'offset' => 0, 'rows' => 0, 'files' => 0, 'skipped' => 0, 'dirs' => array( '' ), 'dir_offset' => 0, 'message' => '', 'error' => '' );
		self::save( $job );
		if ( ! wp_next_scheduled( 'dgmlt_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'dgmlt_cleanup' );
		}
		return $job;
	}

	/** Serialize mutations using a file lock shared by step, removal and downloads. */
	public static function lock( $id ) {
		$dir = self::directory( $id );
		if ( ! is_dir( $dir ) || is_link( $dir ) ) {
			throw new RuntimeException( esc_html__( 'Temporary backup storage is unavailable. Remove this entry and create a new backup.', 'digiter-migration-lite' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- WP_Filesystem has no advisory-lock API.
		$handle = fopen( $dir . '/job.lock', 'c' );
		if ( ! $handle || ! flock( $handle, LOCK_EX | LOCK_NB ) ) {
			if ( $handle ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the advisory-lock handle.
				fclose( $handle );
			}
			throw new RuntimeException( esc_html__( 'This backup is busy. Wait for the current request to finish, then resume.', 'digiter-migration-lite' ) );
		}
		return $handle;
	}

	public static function unlock( $handle ) {
		flock( $handle, LOCK_UN );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the advisory-lock handle.
		fclose( $handle );
	}

	/** Every successful request commits a ZIP checkpoint before saving progress. */
	public static function step( $id ) {
		self::owned( $id );
		$lock = self::lock( $id );
		try {
			$job = self::owned( $id );
			if ( ! in_array( $job['phase'], array( 'database', 'files' ), true ) ) {
				return $job;
			}
			$zip = new ZipArchive();
			if ( true !== $zip->open( self::directory( $id ) . '/backup.zip', ZipArchive::CREATE ) ) {
				throw new RuntimeException( esc_html__( 'Could not open the backup ZIP. Check available disk space.', 'digiter-migration-lite' ) );
			}
			try {
				if ( 'database' === $job['phase'] ) {
					self::database_step( $job, $zip );
				} else {
					self::files_step( $job, $zip );
				}
				if ( 'done' === $job['phase'] ) {
					global $wpdb;
					$manifest = array( 'format' => 'Digiter Migration Lite ZIP 1', 'version' => '1.0.2', 'created_utc' => gmdate( 'c', $job['created'] ), 'source_url' => home_url(), 'site_url' => site_url(), 'table_prefix' => $wpdb->prefix, 'wordpress' => get_bloginfo( 'version' ), 'php' => PHP_VERSION, 'tables' => $job['tables'], 'rows' => $job['rows'], 'files' => $job['files'], 'excluded_entries' => $job['skipped'] );
					self::add_string( $zip, 'manifest.json', wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
					self::add_string( $zip, 'RESTORE.txt', self::fs()->get_contents( dirname( __DIR__ ) . '/RESTORE.txt' ) );
				}
			} catch ( Throwable $error ) {
				$zip->close();
				throw $error;
			}
			if ( ! $zip->close() ) {
				throw new RuntimeException( esc_html__( 'Could not finish the ZIP checkpoint. Check disk space and file permissions.', 'digiter-migration-lite' ) );
			}
			self::save( $job );
			return $job;
		} catch ( Throwable $error ) {
			if ( isset( $job ) ) {
				$job['phase'] = 'failed';
				$job['error'] = $error->getMessage();
				self::save( $job );
			}
			throw $error;
		} finally {
			self::unlock( $lock );
		}
	}

	private static function add_string( $zip, $name, $text ) {
		if ( ! is_string( $text ) || ! $zip->addFromString( $name, $text ) ) {
			throw new RuntimeException( esc_html__( 'Could not write backup metadata or database data.', 'digiter-migration-lite' ) );
		}
	}

	/** SQL is split into numbered chunks so a retry overwrites the same ZIP entry. */
	private static function database_step( &$job, $zip ) {
		global $wpdb;
		$table = $job['tables'][ $job['table'] ];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read schema for an administrator-requested backup; table is from SHOW TABLES.
		$columns = $wpdb->get_results( $wpdb->prepare( 'SHOW FULL COLUMNS FROM %i', $table ), ARRAY_A );
		if ( $wpdb->last_error || ! $columns ) {
			throw new RuntimeException( esc_html__( 'A table schema could not be read.', 'digiter-migration-lite' ) );
		}
		$names = array();
		$primary = array();
		$bit_columns = array();
		$text_columns = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Capture the actual connection encoding for portable text literals.
		$result_charset = $wpdb->get_var( 'SELECT @@character_set_results' );
		if ( ! is_string( $result_charset ) || ! preg_match( '/^[a-zA-Z0-9_]+$/D', $result_charset ) || 'binary' === $result_charset ) {
			throw new RuntimeException( esc_html__( 'A supported database text connection encoding is required.', 'digiter-migration-lite' ) );
		}
		foreach ( $columns as $column ) {
			if ( preg_match( '/^(?:geometry|point|linestring|polygon|multipoint|multilinestring|multipolygon|geometrycollection)(?:\b|\()/i', $column['Type'] ) ) {
				throw new RuntimeException( esc_html__( 'Spatial database columns require a database administration tool for a portable export.', 'digiter-migration-lite' ) );
			}
			if ( ! preg_match( '/(?:VIRTUAL|STORED|PERSISTENT) GENERATED/i', $column['Extra'] ) ) {
				$bit_columns[] = str_starts_with( strtolower( $column['Type'] ), 'bit(' );
				$text_columns[] = ! empty( $column['Collation'] );
				$names[] = $column['Field'];
			}
			if ( 'PRI' === $column['Key'] ) {
				$primary[] = $column['Field'];
			}
		}
		$sql = "SET NAMES utf8mb4;\nSET TIME_ZONE='+00:00';\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n";
		if ( 0 === $job['offset'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read the exact table definition for backup.
			$schema = $wpdb->get_row( $wpdb->prepare( 'SHOW CREATE TABLE %i', $table ), ARRAY_N );
			if ( $wpdb->last_error || empty( $schema[1] ) ) {
				throw new RuntimeException( esc_html__( 'Could not export a table definition.', 'digiter-migration-lite' ) );
			}
			$sql .= 'DROP TABLE IF EXISTS ' . self::identifier( $table ) . ";\n" . $schema[1] . ";\n";
		}
		$order = $primary ? $primary : $names;
		$fields = implode( ',', array_map( array( __CLASS__, 'identifier' ), $names ) );
		$ordering = implode( ',', array_map( array( __CLASS__, 'identifier' ), $order ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read this connection's timezone; never change global server settings.
		$previous_zone = $wpdb->get_var( 'SELECT @@session.time_zone' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Export TIMESTAMP values in UTC so moving to a different server timezone preserves instants.
		if ( ! is_string( $previous_zone ) || false === $wpdb->query( "SET SESSION time_zone = '+00:00'" ) ) {
			throw new RuntimeException( esc_html__( 'Could not set a portable database export timezone.', 'digiter-migration-lite' ) );
		}
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Identifiers are exclusively server schema values backtick-quoted by identifier(), which doubles embedded backticks; table and numeric bounds are prepared. No request input reaches this query.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT $fields FROM %i ORDER BY $ordering LIMIT %d OFFSET %d", $table, 100, $job['offset'] ), ARRAY_N );
			$read_failed = (bool) $wpdb->last_error;
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Restore the connection setting before other WordPress code runs.
			$zone_restored = $wpdb->query( $wpdb->prepare( 'SET SESSION time_zone = %s', $previous_zone ) );
		}
		if ( $read_failed || false === $zone_restored ) {
			throw new RuntimeException( esc_html__( 'A database read failed. No completed backup was produced.', 'digiter-migration-lite' ) );
		}
		foreach ( $rows as $row ) {
			$values = array();
			foreach ( $row as $index => $value ) {
				if ( null === $value ) {
					$values[] = 'NULL';
				} elseif ( $bit_columns[ $index ] ) {
					if ( ! ctype_digit( (string) $value ) ) {
						throw new RuntimeException( esc_html__( 'The database driver returned an unsupported BIT value.', 'digiter-migration-lite' ) );
					}
					$values[] = (string) $value;
				} else {
					$literal = "UNHEX('" . bin2hex( (string) $value ) . "')";
					$values[] = $text_columns[ $index ] ? 'CONVERT(' . $literal . ' USING ' . $result_charset . ')' : $literal;
				}
			}
			$sql .= 'INSERT INTO ' . self::identifier( $table ) . ' (' . $fields . ') VALUES (' . implode( ',', $values ) . ");\n";
		}
		$sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
		self::add_string( $zip, sprintf( 'database/%06d-%012d.sql', $job['table'], $job['offset'] ), $sql );
		$job['rows'] += count( $rows );
		$job['offset'] += count( $rows );
		if ( count( $rows ) < 100 ) {
			++$job['table'];
			$job['offset'] = 0;
			if ( $job['table'] === count( $job['tables'] ) ) {
				$job['phase'] = 'files';
			}
		}
	}

	/** Quote schema-provided identifiers without interpreting them as SQL. */
	public static function identifier( $value ) {
		return '`' . str_replace( '`', '``', $value ) . '`';
	}

	/** Skip known backup/cache trees, links and local secrets; never follow symlinks. */
	private static function excluded( $relative ) {
		$parts = explode( '/', strtolower( $relative ) );
		foreach ( $parts as $part ) {
			if ( in_array( $part, array( 'cache', 'upgrade', 'upgrade-temp-backup', '.git', '.svn', '.env', 'debug.log', 'backups', 'backup', 'updraft', 'ai1wm-backups' ), true ) || str_starts_with( $part, 'digiter-migration-' ) ) {
				return true;
			}
		}
		return false;
	}

	private static function files_step( &$job, $zip ) {
		$root = realpath( WP_CONTENT_DIR );
		if ( ! $root ) {
			throw new RuntimeException( esc_html__( 'The wp-content directory is unavailable.', 'digiter-migration-lite' ) );
		}
		$deadline = microtime( true ) + 5;
		$processed = 0;
		while ( $job['dirs'] && $processed < 100 && microtime( true ) < $deadline ) {
			$relative = $job['dirs'][0];
			$directory = $root . ( '' === $relative ? '' : '/' . $relative );
			$resolved = realpath( $directory );
			if ( ! $resolved || is_link( $directory ) || ( $resolved !== $root && ! str_starts_with( wp_normalize_path( $resolved ) . '/', wp_normalize_path( $root ) . '/' ) ) ) {
				throw new RuntimeException( esc_html__( 'A content directory changed during backup. Pause website changes and start a fresh backup.', 'digiter-migration-lite' ) );
			}
			$iterator = new DirectoryIterator( $directory );
			$iterator->seek( $job['dir_offset'] );
			while ( $iterator->valid() && $processed < 100 && microtime( true ) < $deadline ) {
				$entry = $iterator->getFilename();
				$path = $iterator->getPathname();
				$name = ltrim( $relative . '/' . $entry, '/' );
				++$job['dir_offset'];
				++$processed;
				if ( ! $iterator->isDot() ) {
					if ( $iterator->isLink() || self::excluded( $name ) ) {
						++$job['skipped'];
					} elseif ( $iterator->isDir() ) {
						$job['dirs'][] = $name;
						if ( false === $zip->locateName( 'wp-content/' . $name . '/' ) && ! $zip->addEmptyDir( 'wp-content/' . $name ) ) {
							throw new RuntimeException( esc_html__( 'Could not add a content directory to the ZIP.', 'digiter-migration-lite' ) );
						}
					} elseif ( $iterator->isFile() && is_readable( $path ) ) {
						if ( ! $zip->addFile( $path, 'wp-content/' . $name ) ) {
							throw new RuntimeException( esc_html__( 'Could not add a content file to the ZIP.', 'digiter-migration-lite' ) );
						}
						++$job['files'];
					} else {
						throw new RuntimeException( esc_html__( 'An unreadable or unsupported content file was found. Fix permissions before creating a fresh backup.', 'digiter-migration-lite' ) );
					}
				}
				$iterator->next();
			}
			if ( ! $iterator->valid() ) {
				array_shift( $job['dirs'] );
				$job['dir_offset'] = 0;
			}
		}
		if ( ! $job['dirs'] ) {
			$job['phase'] = 'done';
		}
	}

	/** Removal is intentionally limited to this plugin's private job directory. */
	public static function remove( $id ) {
		$dir = self::directory( $id );
		if ( is_dir( $dir ) ) {
			$lock = self::lock( $id );
			try {
				wp_delete_file( $dir . '/backup.zip' );
				if ( is_file( $dir . '/backup.zip' ) ) {
					throw new RuntimeException( esc_html__( 'Could not remove the temporary archive. Check storage permissions.', 'digiter-migration-lite' ) );
				}
				self::update_registry( $id, null );
			} finally {
				self::unlock( $lock );
			}
			wp_delete_file( $dir . '/job.lock' );
			self::fs()->rmdir( $dir );
		} else {
			self::update_registry( $id, null );
		}
	}

	public static function cleanup() {
		foreach ( get_option( 'dgmlt_jobs', array() ) as $id => $job ) {
			if ( $job['created'] < time() - DAY_IN_SECONDS ) {
				try { self::remove( $id ); } catch ( Throwable $error ) { continue; }
			}
		}
	}

	public static function deactivate() {
		foreach ( array_keys( get_option( 'dgmlt_jobs', array() ) ) as $id ) {
			try { self::remove( $id ); } catch ( Throwable $error ) { continue; }
		}
		wp_clear_scheduled_hook( 'dgmlt_cleanup' );
	}
}
