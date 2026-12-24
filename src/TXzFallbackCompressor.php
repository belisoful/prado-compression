<?php

/**
 * TXzFallbackCompressor class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-compression
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\IO\Compression;

/**
 * TXzFallbackCompressor class.
 *
 * A working xz/LZMA {@see ICompressor} codec that prefers the native PHP `xz` extension and
 * falls back to the `xz` system command when the extension is absent.  It replaces the inert core
 * {@see TXzCompressor} stub for callers that install `belisoful/prado-compression`.
 *
 * The codec extends {@see TBuiltinCompressor} for the native path and mixes in
 * {@see TFallbackCompressorTrait} for the command path and the backend selection.
 * {@see TFallbackCompressorTrait::setBackendMode() setBackendMode()} selects the backends,
 * per {@see TFallbackCompressorMode}; the default prefers the extension and falls back to
 * the command, {@see isAvailable()} is true when a permitted backend is present, and
 * {@see TFallbackCompressorTrait::setTempDirectory() setTempDirectory()} redirects the
 * command backend's staging files to a private directory.
 *
 * The native backend is the `xz` extension of `codemasher/php-ext-xz` or its fork
 * `mateuszanella/php-ext-xz`, installed with PIE and loaded as `extension=xz.so`.  Both provide
 * `xzencode()` and `xzdecode()`; {@see encode()} passes only the data and an in-range preset,
 * the arguments the two share.  The native backend counts as available only when the extension
 * is loaded and both functions exist, so an `xz` extension without them leaves the codec on
 * the command instead of failing every call.
 *
 * ```php
 * if (TXzFallbackCompressor::isAvailable()) {
 *     $packed = TXzFallbackCompressor::compress($data);
 *     $data = TXzFallbackCompressor::decompress($packed);
 * }
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 1.0.0
 */
class TXzFallbackCompressor extends TBuiltinCompressor
{
	use TFallbackCompressorTrait;

	/** The wire-format name. */
	public const NAME = 'xz';

	/** The native PHP extension, preferred when present. */
	protected const EXTENSION = 'xz';

	/** The lowest xz preset level. */
	public const MIN_LEVEL = 0;

	/** The highest xz preset level. */
	public const MAX_LEVEL = 9;

	/** The native compression function of the `xz` extension. */
	protected const ENCODE_FUNCTION = 'xzencode';

	/** The native decompression function of the `xz` extension. */
	protected const DECODE_FUNCTION = 'xzdecode';

	/**
	 * Compresses with the backend the {@see getBackendMode() BackendMode} selects.
	 * @param string $data The raw bytes.
	 * @param int $level The xz preset 0..9, or -1 for the default.
	 * @throws \Prado\Exceptions\TIOException When the selected backend cannot compress the data.
	 * @return string The compressed bytes.
	 */
	public static function compress(string $data, int $level = -1): string
	{
		return static::usePhpBackend() ? parent::compress($data, $level) : static::cliCompress($data, $level);
	}

	/**
	 * Decompresses with the backend the {@see getBackendMode() BackendMode} selects.
	 * @param string $data The compressed bytes.
	 * @param int $maxLength The largest decompressed length in bytes, or 0 or less for no limit.
	 * @throws \Prado\Exceptions\TIOException When the selected backend cannot decompress the data,
	 *   or it decompresses to more than $maxLength bytes.
	 * @return string The decompressed bytes.
	 */
	public static function decompress(string $data, int $maxLength = 0): string
	{
		return static::usePhpBackend() ? parent::decompress($data, $maxLength) : static::cliDecompress($data, $maxLength);
	}

	/**
	 * Returns whether the native backend is available: the `xz` extension is loaded and
	 * provides both {@see ENCODE_FUNCTION} and {@see DECODE_FUNCTION}.
	 * @return bool Whether the native backend can run.
	 */
	protected static function phpAvailable(): bool
	{
		return parent::isAvailable() && is_callable(static::ENCODE_FUNCTION) && is_callable(static::DECODE_FUNCTION);
	}

	/**
	 * The native compression backend, `xzencode()` of the `xz` extension.  An out-of-range
	 * level is left to the extension's default, its `xz.compression_level` setting.
	 * @param string $data The raw bytes.
	 * @param int $level The xz preset 0..9, or -1 for the default.
	 * @return false|int|string The compressed bytes, or a non-string on failure.
	 */
	protected static function encode(string $data, int $level): string|int|false
	{
		$encode = static::ENCODE_FUNCTION;
		if ($level >= self::MIN_LEVEL && $level <= self::MAX_LEVEL) {
			return @$encode($data, $level);
		}
		return @$encode($data);
	}

	/**
	 * The native decompression backend, `xzdecode()` of the `xz` extension.  The function
	 * takes no output limit, so {@see decompress()} checks the maximum length after the
	 * whole stream is decoded: it bounds the result, not the memory the decode takes.
	 * @param string $data The compressed bytes.
	 * @param int $maxLength The largest decompressed length in bytes (checked by the caller).
	 * @return false|int|string The decompressed bytes, or a non-string on failure.
	 */
	protected static function decode(string $data, int $maxLength): string|int|false
	{
		$decode = static::DECODE_FUNCTION;
		return @$decode($data);
	}

	/**
	 * The command that backs the fallback path.
	 * @return string[] The candidate command names.
	 */
	protected static function commands(): array
	{
		return ['xz'];
	}

	/**
	 * The arguments that compress standard input to standard output.
	 * @param int $level The xz preset 0..9, or -1 for the xz default.
	 * @return string[] The argument vector.
	 */
	protected static function compressArgs(int $level): array
	{
		$args = ['-z', '-c', '-q', '-T', '1', '--format=xz'];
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
