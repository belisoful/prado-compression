<?php

/**
 * TZstdFallbackCompressor class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-compression
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\IO\Compression;

/**
 * TZstdFallbackCompressor class.
 *
 * A zstd codec with two backends: the native {@see TZstdCompressor} (the `zstd` extension)
 * and the `zstd` system command.  The zstd frame format is the same either way, so bytes
 * compressed by one backend decompress with the other.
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
class TZstdFallbackCompressor extends TZstdCompressor
{
	use TFallbackCompressorTrait;

	/** The highest level the `zstd` command accepts without `--ultra`. */
	public const MAX_CLI_LEVEL = 19;

	/**
	 * Compresses with the backend the {@see getBackendMode() BackendMode} selects.
	 * @param string $data The raw bytes.
	 * @param int $level The compression level 1..22, or -1 for the default.
	 * @throws \Prado\Exceptions\TIOException When the selected backend cannot compress the data.
	 * @return string The zstd bytes.
	 */
	public static function compress(string $data, int $level = -1): string
	{
		return static::usePhpBackend() ? parent::compress($data, $level) : static::cliCompress($data, $level);
	}

	/**
	 * Decompresses with the backend the {@see getBackendMode() BackendMode} selects.
	 * @param string $data The zstd bytes.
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
		return ['zstd'];
	}

	/**
	 * The arguments that compress standard input to standard output.  The command accepts a
	 * level above {@see MAX_CLI_LEVEL} only with `--ultra`, so that flag precedes levels 20..22,
	 * and every level the extension accepts is honored.
	 * @param int $level The compression level 1..22, or -1 for the zstd default.
	 * @return string[] The argument vector.
	 */
	protected static function compressArgs(int $level): array
	{
		$args = ['-c', '-q'];
		if ($level > self::MAX_CLI_LEVEL && $level <= self::MAX_LEVEL) {
			$args[] = '--ultra';
		}
		if ($level >= self::MIN_LEVEL && $level <= self::MAX_LEVEL) {
			$args[] = '-' . $level;
		}
		return $args;
	}

	/**
	 * The arguments that decompress standard input to standard output.
	 * @return string[] The argument vector.
	 */
	protected static function decompressArgs(): array
	{
		return ['-d', '-c', '-q'];
	}
}
