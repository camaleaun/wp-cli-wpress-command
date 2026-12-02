<?php

namespace Camaleaun\Wpress;

/**
 * Sequential reader of an All-in-One WP Migration .wpress archive.
 *
 * Every entry is a 4377-byte header (name 255, size 14, mtime 12, path 4096)
 * followed by the content. An all-zero header ends the archive.
 */
class Archive {

	const HEADER = 4377;

	/**
	 * Path to the .wpress file.
	 *
	 * @var string
	 */
	private $file;

	/**
	 * Open handle while entries() runs.
	 *
	 * @var resource|null
	 */
	private $handle;

	/**
	 * Bytes of the current entry not yet read.
	 *
	 * @var int
	 */
	private $remaining = 0;

	/**
	 * Opens nothing yet: entries() reads the file.
	 *
	 * @param string $file Path to the .wpress file.
	 *
	 * @throws \RuntimeException When the file cannot be read.
	 */
	public function __construct( $file ) {
		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			throw new \RuntimeException( "Cannot read {$file}." );
		}
		$this->file = $file;
	}

	/**
	 * Yields [ 'path' => relative path, 'size' => int, 'mtime' => int ] for each entry.
	 *
	 * Read the content with read(), copy_to() or contents() before advancing; what is left
	 * unread is skipped. The file is closed when the loop ends, also when it is left early.
	 *
	 * @return \Generator
	 */
	public function entries() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streams a multi-GB archive.
		$this->handle = fopen( $this->file, 'rb' );
		try {
			while ( true ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- See fopen above.
				$header = fread( $this->handle, self::HEADER );
				if ( false === $header || strlen( $header ) < self::HEADER || '' === trim( $header, "\0" ) ) {
					break;
				}
				$name            = self::field( $header, 0, 255 );
				$path            = self::field( $header, 281, 4096 );
				$size            = (int) self::field( $header, 255, 14 );
				$this->remaining = $size;
				yield array(
					'path'  => ( '' === $path || '.' === $path ) ? $name : $path . '/' . $name,
					'size'  => $size,
					'mtime' => (int) self::field( $header, 269, 12 ),
				);
				if ( $this->remaining > 0 ) {
					fseek( $this->handle, $this->remaining, SEEK_CUR );
				}
			}
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See fopen above.
			fclose( $this->handle );
			$this->handle    = null;
			$this->remaining = 0;
		}
	}

	/**
	 * Reads up to $length bytes of the current entry's content.
	 *
	 * @param int $length Most bytes to read.
	 * @return string Empty string at the end of the entry.
	 *
	 * @throws \RuntimeException When the archive ends inside the entry.
	 */
	public function read( $length = 1048576 ) {
		if ( $this->remaining <= 0 ) {
			return '';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- See entries().
		$chunk = fread( $this->handle, min( $length, $this->remaining ) );
		if ( false === $chunk || '' === $chunk ) {
			throw new \RuntimeException( 'Unexpected end of the .wpress file.' );
		}
		$this->remaining -= strlen( $chunk );
		return $chunk;
	}

	/**
	 * Copies the rest of the current entry's content to an open handle.
	 *
	 * @param resource $out Handle to write to.
	 */
	public function copy_to( $out ) {
		for ( $chunk = $this->read(); '' !== $chunk; $chunk = $this->read() ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- See entries().
			fwrite( $out, $chunk );
		}
	}

	/**
	 * The rest of the current entry's content as a string, for small entries.
	 *
	 * @return string
	 */
	public function contents() {
		$data = '';
		for ( $chunk = $this->read(); '' !== $chunk; $chunk = $this->read() ) {
			$data .= $chunk;
		}
		return $data;
	}

	/**
	 * A NUL-padded header field.
	 *
	 * @param string $header The 4377-byte header.
	 * @param int    $offset Where the field starts.
	 * @param int    $length Field length.
	 * @return string
	 */
	private static function field( $header, $offset, $length ) {
		$value = substr( $header, $offset, $length );
		$nul   = strpos( $value, "\0" );
		return false === $nul ? $value : substr( $value, 0, $nul );
	}
}
