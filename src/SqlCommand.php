<?php

namespace Camaleaun\Wpress;

use WP_CLI;
use WP_CLI\Utils;

/**
 * Takes database.sql out of a .wpress file without importing it.
 */
class SqlCommand {

	/**
	 * Writes the database of a .wpress backup to a .sql file. Does not touch any site or database.
	 *
	 * The All-in-One WP Migration table prefix placeholder (SERVMASK_PREFIX_) is replaced
	 * everywhere, including option and user meta keys, with the prefix the exported site
	 * had (package.json Database.Prefix), or with --prefix.
	 *
	 * The active plugins and theme, which the plugin exports empty and keeps in
	 * package.json, are set back by UPDATE statements at the end of the file.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to the .wpress file.
	 *
	 * [<output>]
	 * : Where to write the SQL. Default: database.sql (its name inside the .wpress), in the current directory.
	 *
	 * [--prefix=<prefix>]
	 * : Table prefix to write. Default: the exported site's prefix.
	 *
	 * [--force]
	 * : Overwrite the output file if it exists.
	 *
	 * ## EXAMPLES
	 *
	 *     # database.sql with the exported site's prefix
	 *     $ wp wpress sql backup.wpress
	 *
	 *     # Another file and prefix
	 *     $ wp wpress sql backup.wpress /tmp/site.sql --prefix=wp_
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 */
	public function __invoke( $args, $assoc_args ) {
		$file   = $args[0];
		$output = isset( $args[1] ) ? $args[1] : 'database.sql';
		if ( file_exists( $output ) && ! Utils\get_flag_value( $assoc_args, 'force', false ) ) {
			WP_CLI::error( "{$output} exists; use --force to overwrite it." );
		}
		$prefix = Utils\get_flag_value( $assoc_args, 'prefix', null );
		if ( null !== $prefix && ! preg_match( '/^[A-Za-z0-9_]+$/', $prefix ) ) {
			WP_CLI::error( "Invalid prefix: {$prefix}" );
		}
		try {
			$archive = new Archive( $file );
		} catch ( \RuntimeException $e ) {
			WP_CLI::error( $e->getMessage() );
		}
		$package = Command::package( $archive );
		if ( ! $package ) {
			WP_CLI::error( 'No package.json in this file: is it a .wpress?' );
		}
		if ( null === $prefix ) {
			$prefix = Command::source_prefix( $package );
			if ( null === $prefix ) {
				WP_CLI::error( 'The backup does not say which table prefix it had; pass --prefix.' );
			}
		}
		if ( ! Command::write_sql( $archive, $prefix, $output, $package ) ) {
			unlink( $output );
			WP_CLI::error( 'No database.sql in this file.' );
		}
		WP_CLI::success( sprintf( 'Wrote %s (%.1f MB, prefix %s).', $output, filesize( $output ) / 1048576, $prefix ) );
	}
}
