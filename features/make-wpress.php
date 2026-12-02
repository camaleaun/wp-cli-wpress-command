<?php
/**
 * Builds a small .wpress archive for the Behat scenarios.
 *
 * Usage: php make-wpress.php <out.wpress> <entry>=<source file> ...
 *
 * Every entry is a 4377-byte header (name 255, size 14, mtime 12, path 4096) followed by
 * the content; 4377 NUL bytes end the archive, as All-in-One WP Migration writes it.
 */

if ( $argc < 2 ) {
	fwrite( STDERR, "Usage: php make-wpress.php <out.wpress> <entry>=<source file> ...\n" );
	exit( 1 );
}

$out = fopen( $argv[1], 'wb' );
foreach ( array_slice( $argv, 2 ) as $pair ) {
	list( $entry, $source ) = explode( '=', $pair, 2 );
	$content                = file_get_contents( $source );
	$dir                    = dirname( $entry );
	fwrite( $out, pack( 'a255a14a12a4096', basename( $entry ), (string) strlen( $content ), (string) time(), $dir ) );
	fwrite( $out, $content );
}
fwrite( $out, str_repeat( "\0", 4377 ) );
fclose( $out );
