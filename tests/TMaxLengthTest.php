<?php

/**
 * TMaxLengthTest class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-compression
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\IO\Compression\Tests;

use Prado\IO\Compression\TBrotliFallbackCompressor;
use Prado\IO\Compression\TBzip2FallbackCompressor;
use Prado\IO\Compression\TFallbackCompressorMode;
use Prado\IO\Compression\TGzipFallbackCompressor;
use Prado\IO\Compression\Tests\Fixtures\TNativeXzCompressor;
use Prado\IO\Compression\TXzFallbackCompressor;
use Prado\IO\Compression\TZstdFallbackCompressor;

/**
 * TMaxLengthTest class.
 *
 * The maximum length of `decompress()` on both backends of every codec, and its precedence
 * over the output limit of the command backend.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 */
class TMaxLengthTest extends CompressorTestCase
{
	private const MIB = 1024 * 1024;

	private string $stage;

	protected function setUp(): void
	{
		parent::setUp();
		$this->stage = sys_get_temp_dir() . '/prado_max_' . bin2hex(random_bytes(6));
		mkdir($this->stage, 0o700);
	}

	protected function tearDown(): void
	{
		foreach ([TBrotliFallbackCompressor::class, TBzip2FallbackCompressor::class, TGzipFallbackCompressor::class, TXzFallbackCompressor::class, TZstdFallbackCompressor::class] as $codec) {
			$codec::setBackendMode(null);
			$codec::setTempDirectory(null);
			$codec::setMaxOutputSize(null);
		}
		array_map('unlink', glob($this->stage . '/*') ?: []);
		rmdir($this->stage);
		parent::tearDown();
	}

	/**
	 * @return array<string, array{0: class-string, 1: string}>
	 */
	public static function backendProvider(): array
	{
		$backends = ['xz extension' => [TNativeXzCompressor::class, TFallbackCompressorMode::PhpOnly]];
		foreach ([TBrotliFallbackCompressor::class, TBzip2FallbackCompressor::class, TGzipFallbackCompressor::class, TXzFallbackCompressor::class, TZstdFallbackCompressor::class] as $codec) {
			$backends[$codec::NAME . ' command'] = [$codec, TFallbackCompressorMode::CliOnly];
			if ($codec !== TXzFallbackCompressor::class) {
				$backends[$codec::NAME . ' extension'] = [$codec, TFallbackCompressorMode::PhpOnly];
			}
		}
		return $backends;
	}

	/**
	 * @param class-string $codec
	 * @param string $mode
	 */
	private function useBackend(string $codec, string $mode): void
	{
		$codec::setBackendMode($mode);
		if (!$codec::isAvailable() || ($codec === TNativeXzCompressor::class && !$this->onPath('xz'))) {
			self::markTestSkipped("The {$mode} backend of " . $codec::NAME . ' is not available.');
		}
		$codec::setTempDirectory($this->stage);
	}

	/**
	 * @dataProvider backendProvider
	 * @param class-string $codec
	 * @param string $mode
	 */
	public function testDataUpToTheMaximumDecodes(string $codec, string $mode): void
	{
		$this->useBackend($codec, $mode);
		$data = str_repeat('bounded payload ', 500) . random_bytes(2000);
		$packed = $codec::compress($data);
		foreach ([strlen($data), strlen($data) + 1, 0, -1] as $maxLength) {
			self::assertSame($data, $codec::decompress($packed, $maxLength), "A maximum of {$maxLength} accepts the data.");
		}
	}

	/**
	 * @dataProvider backendProvider
	 * @param class-string $codec
	 * @param string $mode
	 */
	public function testLongerDataIsRejected(string $codec, string $mode): void
	{
		$this->useBackend($codec, $mode);
		$data = str_repeat('bounded payload ', 500) . random_bytes(2000);
		$packed = $codec::compress($data);
		foreach ([strlen($data) - 1, 1] as $maxLength) {
			$this->assertThrowsIOCode('compression_output_too_large', fn () => $codec::decompress($packed, $maxLength));
		}
		self::assertSame([], glob($this->stage . '/*'), 'No staging file is left.');
	}

	/**
	 * @dataProvider backendProvider
	 * @param class-string $codec
	 * @param string $mode
	 */
	public function testCorruptDataUnderAMaximumIsReportedAsCorrupt(string $codec, string $mode): void
	{
		$this->useBackend($codec, $mode);
		$code = $mode === TFallbackCompressorMode::PhpOnly ? 'builtincompressor_decompress_failed' : 'clicompressor_command_failed';
		$this->assertThrowsIOCode($code, fn () => $codec::decompress('this is not a compressed stream', 1000));
	}

	/**
	 * The command is stopped while it runs: reading 1 GiB of zeros in full takes far longer than
	 * the interval between checks, and the file never reaches that size.
	 */
	public function testTheCommandStopsAtTheMaximum(): void
	{
		$this->useBackend(TGzipFallbackCompressor::class, TFallbackCompressorMode::CliOnly);
		$context = deflate_init(ZLIB_ENCODING_GZIP);
		$packed = '';
		$zeros = str_repeat("\0", self::MIB);
		for ($i = 0; $i < 1024; $i++) {
			$packed .= deflate_add($context, $zeros, ZLIB_NO_FLUSH);
		}
		$packed .= deflate_add($context, '', ZLIB_FINISH);
		$cut = substr($packed, 0, -100);   // a run to the end fails on the cut stream, so only a stopped run reports the maximum

		$this->assertThrowsIOCode('compression_output_too_large', fn () => TGzipFallbackCompressor::decompress($cut, self::MIB));
		self::assertSame([], glob($this->stage . '/*'), 'No staging file is left.');
	}

	/**
	 * The smaller of the call's maximum and the codec's output limit applies, and the
	 * exception names the one that was passed.
	 */
	public function testTheSmallerLimitApplies(): void
	{
		$this->useBackend(TGzipFallbackCompressor::class, TFallbackCompressorMode::CliOnly);
		$packed = TGzipFallbackCompressor::compress(str_repeat('x', 5000));
		$cases = [
			[1000, 2000, 'compression_output_too_large'],
			[1000, 1000, 'compression_output_too_large'],
			[2000, 1000, 'fallbackcompressor_output_too_large'],
			[0, 1000, 'fallbackcompressor_output_too_large'],
			[1000, null, 'compression_output_too_large'],
			[1000, 0, 'fallbackcompressor_output_too_large'],
		];
		foreach ($cases as [$maxLength, $limit, $code]) {
			TGzipFallbackCompressor::setMaxOutputSize($limit);
			$this->assertThrowsIOCode($code, fn () => TGzipFallbackCompressor::decompress($packed, $maxLength));
		}
		TGzipFallbackCompressor::setMaxOutputSize(null);
		self::assertSame(5000, strlen(TGzipFallbackCompressor::decompress($packed, 5000)));
	}

	public function testTheMessageIsInTheFrameworkFile(): void
	{
		$this->useBackend(TGzipFallbackCompressor::class, TFallbackCompressorMode::CliOnly);
		try {
			TGzipFallbackCompressor::decompress(TGzipFallbackCompressor::compress('longer than four'), 4);
			self::fail('The data is longer than the maximum.');
		} catch (\Prado\Exceptions\TIOException $e) {
			self::assertStringContainsString('gzip', $e->getMessage());
			self::assertStringNotContainsString('compression_output_too_large', $e->getMessage());
		}
	}
}
