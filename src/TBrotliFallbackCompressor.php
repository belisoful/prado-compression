<?php

/**
 * TBrotliFallbackCompressor class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-compression
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\IO\Compression;

/**
 * TBrotliFallbackCompressor class.
 *
 * A brotli codec with two backends: the native {@see TBrotliCompressor} (the `brotli`
 * extension) and the `brotli` system command.  The brotli stream is the same either way, so
 * bytes compressed by one backend decompress with the other.
 *
 * {@see TFallbackCompressorTrait::setBackendMode() setBackendMode()} selects the backends,
 * per {@see TFallbackCompressorMode}; the default prefers the extension and falls back to
 * the command.  {@see isAvailable()} is true when a permitted backend is present, and
 * {@see TFallbackCompressorTrait::setTempDirectory() setTempDirectory()} redirects the
 * command backend's staging files to a private directory.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 1.0.0
 */
class TBrotliFallbackCompressor extends TBrotliCompressor
{
	use TFallbackCompressorTrait;

	/**
	 * Compresses with the backend the {@see getBackendMode() BackendMode} selects.
	 * @param string $data The raw bytes.
	 * @param int $level The quality 0..11, or -1 for the default.
	 * @throws \Prado\Exceptions\TIOException When the selected backend cannot compress the data.
	 * @return string The brotli bytes.
	 */
	public static function compress(string $data, int $level = -1): string
	{
		return static::usePhpBackend() ? parent::compress($data, $level) : static::cliCompress($data, $level);
	}

	/**
	 * Decompresses with the backend the {@see getBackendMode() BackendMode} selects.
	 * @param string $data The brotli bytes.
	 * @param int $maxLength The largest decompressed length in bytes, or 0 or less for no limit.
	 * @throws \Prado\Exceptions\TIOException When the selected backend cannot decompress the data,
	 *   or it decompresses to more than $maxLength bytes.
	 * @return string The raw bytes.
	 */
	public static function decompress(string $data, int $maxLength = 0): string
	{
		return static::usePhpBackend() ? parent::decompress($data, $maxLength) : static::cliDecompress($data, $maxLength);
	}

	/**
	 * The command that backs the fallback path.
	 * @return string[] The candidate command names.
	 */
	protected static function commands(): array
	{
		return ['brotli'];
	}

	/**
	 * The arguments that compress standard input to standard output.
	 * @param int $level The quality 0..11, or -1 for the brotli default.
	 * @return string[] The argument vector.
	 */
	protected static function compressArgs(int $level): array
	{
		$args = ['-c'];
		if ($level >= self::MIN_QUALITY && $level <= self::MAX_QUALITY) {
			$args[] = '-q';
			$args[] = (string) $level;
		}
		return $args;
	}

	/**
	 * The arguments that decompress standard input to standard output.
	 * @return string[] The argument vector.
	 */
	protected static function decompressArgs(): array
	{
		return ['-d', '-c'];
	}
}
