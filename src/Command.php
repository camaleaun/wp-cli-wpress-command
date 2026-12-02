<?php

namespace Camaleaun\Wpress;

use WP_CLI;
use WP_CLI\Utils;

/**
 * Imports All-in-One WP Migration backups without the plugin.
 */
class Command {

	const PLACEHOLDER = 'SERVMASK_PREFIX_';

	/**
	 * Root entries that are archive metadata, not wp-content files.
	 */
	const SKIP_ROOT = array( 'package.json', 'database.sql', 'multisite.json', 'blogs.json', 'debug.log' );

	/**
	 * Imports a .wpress file into this site: files into wp-content, then the database.
	 *
	 * Overwrites files in wp-content and the tables present in the backup.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to the .wpress file.
	 *
	 * [--home=<url>]
	 * : URL this site should have afterwards. Default: the current home URL.
	 *
	 * [--keep-prefix]
	 * : Use the backup's own table prefix and set it as $table_prefix in wp-config.php.
	 *   The tables with the current prefix are left in the database.
	 *
	 * [--skip-files]
	 * : Do not extract wp-content.
	 *
	 * [--skip-db]
	 * : Do not import the database.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     # Import a backup into this site, keeping its URL
	 *     $ wp wpress import backup.wpress --yes
	 *
	 *     # Only the files
	 *     $ wp wpress import backup.wpress --skip-db --yes
	 *
	 * @subcommand import
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function import( $args, $assoc_args ) {
		global $wpdb;
		list( $file ) = $args;
		try {
			$archive = new Archive( $file );
		} catch ( \RuntimeException $e ) {
			WP_CLI::error( $e->getMessage() );
		}
		$prefix   = $wpdb->prefix;
		$new_home = rtrim( Utils\get_flag_value( $assoc_args, 'home', home_url() ), '/' );

		$package = self::package( $archive );
		if ( empty( $package['HomeURL'] ) ) {
			WP_CLI::error( 'No package.json with a HomeURL in this file: is it a .wpress?' );
		}
		if ( ! empty( $package['EncryptedSignature'] ) && ! empty( $package['Encrypted'] ) ) {
			WP_CLI::error( 'This backup is password protected; not supported.' );
		}

		if ( Utils\get_flag_value( $assoc_args, 'keep-prefix', false ) ) {
			$prefix = self::source_prefix( $package );
			if ( null === $prefix ) {
				WP_CLI::error( 'The backup does not say which table prefix it had.' );
			}
		}

		// `wp db import` on SQLite hands the dump to the sqlite3 binary, which skips MySQL
		// CREATE TABLE statements and still reports success: refuse before changing anything.
		if ( self::is_sqlite() && ! Utils\get_flag_value( $assoc_args, 'skip-db', false ) ) {
			WP_CLI::error(
				"This site's database is SQLite, where `wp db import` cannot read a MySQL dump. Nothing was changed. Instead:\n"
				. "  wp wpress import <file> --skip-db --yes   (the files)\n"
				. "  wp wpress sql <file>                      (the database, as database.sql)\n"
				. '  then import database.sql with a MySQL-aware importer, e.g. `studio import database.sql` in WordPress Studio.'
			);
		}

		WP_CLI::log(
			sprintf(
				'Backup from %s (All-in-One WP Migration %s, WordPress %s).',
				$package['HomeURL'],
				isset( $package['Plugin']['Version'] ) ? $package['Plugin']['Version'] : '?',
				isset( $package['WordPress']['Version'] ) ? $package['WordPress']['Version'] : '?'
			)
		);
		WP_CLI::log( 'Target: ' . ABSPATH . ', prefix ' . $prefix . ', URL ' . $new_home . '.' );
		WP_CLI::confirm( 'Overwrite wp-content and the database tables of this site?', $assoc_args );

		if ( ! Utils\get_flag_value( $assoc_args, 'skip-files', false ) ) {
			$this->extract_files( $archive );
		}
		if ( ! Utils\get_flag_value( $assoc_args, 'skip-db', false ) ) {
			$this->import_database( $archive, $prefix, $package, $new_home );
		}
		// Best effort and quiet: `rewrite flush` warns on sites without a permalink structure.
		foreach ( array( 'rewrite flush', 'cache flush' ) as $command ) {
			WP_CLI::runcommand(
				$command,
				array(
					'launch'     => true,
					'exit_error' => false,
					'return'     => 'all',
				)
			);
		}
		WP_CLI::success( 'Imported.' );
	}

	/**
	 * Writes every file entry into wp-content, with its full path.
	 *
	 * @param Archive $archive The backup.
	 */
	private function extract_files( Archive $archive ) {
		$base    = rtrim( WP_CONTENT_DIR, '/' );
		$written = 0;
		$bytes   = 0;
		foreach ( $archive->entries() as $entry ) {
			$path = $entry['path'];
			if ( in_array( $path, self::SKIP_ROOT, true ) ) {
				continue;
			}
			if ( '' === $path || '/' === $path[0] || preg_match( '#(^|/)\.\.(/|$)#', $path ) || false !== strpos( $path, "\0" ) ) {
				WP_CLI::warning( "Skipped unsafe path: {$path}" );
				continue;
			}
			$dest = $base . '/' . $path;
			$dir  = dirname( $dest );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- WP_Filesystem is not needed for local files.
			if ( ! is_dir( $dir ) && ! mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) {
				WP_CLI::error( "Cannot create {$dir}." );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streams large files.
			$out = fopen( $dest, 'wb' );
			if ( ! $out ) {
				WP_CLI::error( "Cannot write {$dest}." );
			}
			$archive->copy_to( $out );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See fopen above.
			fclose( $out );
			if ( $entry['mtime'] > 0 ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Keeps the original modification time.
				touch( $dest, $entry['mtime'] );
			}
			++$written;
			$bytes += $entry['size'];
			if ( 0 === $written % 5000 ) {
				WP_CLI::log( "  {$written} files..." );
			}
		}
		WP_CLI::log( sprintf( 'Extracted %d files (%.1f MB) into %s.', $written, $bytes / 1048576, $base ) );
	}

	/**
	 * Imports database.sql and replaces the old URLs with the new home.
	 *
	 * @param Archive $archive  The backup.
	 * @param string  $prefix   Table prefix to write.
	 * @param array   $package  The backup's package.json.
	 * @param string  $new_home URL the site gets, without a trailing slash.
	 */
	private function import_database( Archive $archive, $prefix, array $package, $new_home ) {
		$sql = tempnam( sys_get_temp_dir(), 'wpress-' );
		if ( ! self::write_sql( $archive, $prefix, $sql, $package ) ) {
			unlink( $sql );
			WP_CLI::error( 'No database.sql in this file.' );
		}
		WP_CLI::log( 'Importing database...' );
		WP_CLI::runcommand(
			'db import ' . escapeshellarg( $sql ),
			array(
				'launch'     => true,
				'exit_error' => true,
			)
		);
		unlink( $sql );

		global $wpdb;
		if ( $prefix !== $wpdb->prefix ) {
			WP_CLI::log( "Setting \$table_prefix to {$prefix} in wp-config.php (was {$wpdb->prefix})." );
			WP_CLI::runcommand(
				'config set table_prefix ' . escapeshellarg( $prefix ) . ' --type=variable',
				array(
					'launch'     => true,
					'exit_error' => true,
				)
			);
		}

		$olds = array();
		foreach ( array( 'SiteURL', 'HomeURL', 'InternalSiteURL', 'InternalHomeURL' ) as $key ) {
			if ( ! empty( $package[ $key ] ) && is_string( $package[ $key ] ) ) {
				$olds[] = rtrim( $package[ $key ], '/' );
			}
		}
		foreach ( array_unique( $olds ) as $old ) {
			if ( $old === $new_home ) {
				continue;
			}
			// The second pair covers JSON-escaped URLs (Elementor and block data), which search-replace does not see.
			$pairs = array(
				array( $old, $new_home ),
				array( str_replace( '/', '\/', $old ), str_replace( '/', '\/', $new_home ) ),
			);
			foreach ( $pairs as $pair ) {
				WP_CLI::runcommand(
					'search-replace ' . escapeshellarg( $pair[0] ) . ' ' . escapeshellarg( $pair[1] ) . ' --all-tables-with-prefix --skip-columns=guid --report-changed-only --skip-plugins --skip-themes',
					array(
						'launch'     => true,
						'exit_error' => true,
					)
				);
			}
		}
	}

	/**
	 * Writes the backup's database.sql to $dest with the table prefix placeholder replaced.
	 *
	 * All-in-One WP Migration exports active_plugins, template and stylesheet empty and keeps
	 * them in package.json (Plugins, Template, Stylesheet); they are set back at the end.
	 *
	 * @param Archive $archive The backup.
	 * @param string  $prefix  Table prefix to write.
	 * @param string  $dest    File to write.
	 * @param array   $package The backup's package.json.
	 * @return bool False when the archive has no database.sql.
	 */
	public static function write_sql( Archive $archive, $prefix, $dest, array $package = array() ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streams a large dump.
		$out = fopen( $dest, 'wb' );
		if ( ! $out ) {
			WP_CLI::error( "Cannot write {$dest}." );
		}
		$len   = strlen( self::PLACEHOLDER );
		$found = false;
		foreach ( $archive->entries() as $entry ) {
			if ( 'database.sql' !== $entry['path'] ) {
				continue;
			}
			$found = true;
			$tail  = '';
			for ( $chunk = $archive->read(); '' !== $chunk; $chunk = $archive->read() ) {
				$data = str_replace( self::PLACEHOLDER, $prefix, $tail . $chunk );
				// Hold back an ending that may be the start of a placeholder split across two chunks.
				$tail = '';
				for ( $k = min( $len - 1, strlen( $data ) ); $k > 0; $k-- ) {
					if ( substr( $data, -$k ) === substr( self::PLACEHOLDER, 0, $k ) ) {
						$tail = substr( $data, -$k );
						$data = substr( $data, 0, -$k );
						break;
					}
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- See fopen above.
				fwrite( $out, $data );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- See fopen above.
			fwrite( $out, str_replace( self::PLACEHOLDER, $prefix, $tail ) . self::activation_sql( $prefix, $package ) );
			break;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See fopen above.
		fclose( $out );
		return $found;
	}

	/**
	 * UPDATE statements that set the active plugins and theme recorded in package.json.
	 *
	 * @param string $prefix  Table prefix.
	 * @param array  $package The backup's package.json.
	 * @return string Empty when package.json records none of them.
	 */
	public static function activation_sql( $prefix, array $package ) {
		$values = array();
		if ( isset( $package['Plugins'] ) && is_array( $package['Plugins'] ) ) {
			$values['active_plugins'] = serialize( array_values( $package['Plugins'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- WordPress stores the option serialized.
		}
		foreach ( array(
			'template'   => 'Template',
			'stylesheet' => 'Stylesheet',
		) as $option => $key ) {
			if ( ! empty( $package[ $key ] ) && is_string( $package[ $key ] ) ) {
				$values[ $option ] = $package[ $key ];
			}
		}
		if ( ! $values ) {
			return '';
		}
		$sql = "\n-- Added by wp wpress: All-in-One WP Migration exports these empty and keeps them in package.json.\n";
		foreach ( $values as $option => $value ) {
			$sql .= sprintf( "UPDATE `%soptions` SET `option_value` = %s WHERE `option_name` = %s;\n", $prefix, self::quote( $value ), self::quote( $option ) );
		}
		return $sql;
	}

	/**
	 * A MySQL string literal.
	 *
	 * @param string $value Raw value.
	 * @return string Quoted and escaped.
	 */
	private static function quote( $value ) {
		return "'" . str_replace( array( '\\', "'", "\0", "\n", "\r" ), array( '\\\\', "\\'", '\\0', '\\n', '\\r' ), $value ) . "'";
	}

	/**
	 * The backup's package.json, decoded.
	 *
	 * @param Archive $archive The backup.
	 * @return array Empty when the archive has none.
	 */
	public static function package( Archive $archive ) {
		foreach ( $archive->entries() as $entry ) {
			if ( 'package.json' === $entry['path'] ) {
				$package = json_decode( $archive->contents(), true );
				return is_array( $package ) ? $package : array();
			}
		}
		return array();
	}

	/**
	 * Whether the site runs on the SQLite Database Integration drop-in.
	 *
	 * @return bool
	 */
	private static function is_sqlite() {
		return ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) || defined( 'SQLITE_DB_DROPIN_VERSION' );
	}

	/**
	 * The table prefix the exported site had (package.json Database.Prefix).
	 *
	 * @param array $package The backup's package.json.
	 * @return string|null Null when missing or not a valid prefix.
	 */
	public static function source_prefix( array $package ) {
		$prefix = isset( $package['Database']['Prefix'] ) && is_string( $package['Database']['Prefix'] ) ? $package['Database']['Prefix'] : '';
		return preg_match( '/^[A-Za-z0-9_]+$/', $prefix ) ? $prefix : null;
	}
}
