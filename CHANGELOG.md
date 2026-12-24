# Changelog

All notable changes to `belisoful/prado-compression` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this
project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- `decompress()` takes a maximum output length on every codec, as Prado's `ICompressor` now
  declares ([pradosoft/prado#1701](https://github.com/pradosoft/prado/pull/1701)). The command
  backend stops the command when its output passes the maximum or `setMaxOutputSize()`, whichever
  is smaller.

### Changed

- Requires a Prado 4.4 that includes
  [pradosoft/prado#1773](https://github.com/pradosoft/prado/pull/1773).
- `TBzip2FallbackCompressor` uses the bzip2 decoder of Prado on the native backend. It rejects a
  truncated stream, as the command does, and rejects trailing data after a single stream, which
  it ignored.

### Fixed

- The codecs load with the current Prado 4.4. Their `decompress()` and `decode()` lacked the
  maximum length parameter, which is a fatal error in PHP.
- `TBzip2FallbackCompressor` no longer loses the data after an empty stream on the native backend.

## [1.2.0] - 2026-11-08

### Added

- `setMaxOutputSize()` and `getMaxOutputSize()` on every codec: a per-class limit in bytes on
  the command backend's output. A command that passes it is stopped and the call raises a
  `TIOException`, so a decompression bomb cannot fill the staging disk. The default is no limit.
- `composer.json` suggests `ext-xz`.
- `config/errorMessages.txt` defines `fallbackcompressor_maxoutputsize_invalid`,
  `fallbackcompressor_output_too_large`, `fallbackcompressor_stagefile_write_failed`, and
  `fallbackcompressor_stagefile_read_failed`.
- README notes on what php-fpm's `clear_env` does to command lookup, on a subclass sharing the
  settings of its parent codec, and in "Input acceptance across backends" on the remaining
  bzip2 differences and the Prado revision they assume
  ([pradosoft/prado#1453](https://github.com/pradosoft/prado/pull/1453)).
- `ConfigTest` checks that every package message is an ICU pattern rendering each of its
  arguments, and that `extra.prado` names the files in `config/`.

### Changed

- Requires PHP 8.2, the floor of Prado 4.4; CI tests PHP 8.2–8.5.
- `config/errorMessages.txt` messages are ICU MessageFormat patterns. Prado now formats every
  file message with `MessageFormatter`, where `'{0}'` is quoted literal text, so the quoted
  placeholders are written `''{0}''`; before this change the two package exceptions rendered
  `{0}` instead of the codec name and paths.
- `composer.json` declares `extra.prado.error-messages` and `extra.prado.class-map`, so Prado
  registers `config/errorMessages.txt` and `config/classMap.json` for every application without
  start-up wiring.
- The message file and README describe Prado's message precedence: a registered file is read
  after the framework's `messages.txt` and overrides it.
- `TFallbackCompressorTrait` replaces `cliRun()` of Prado's `TCliCompressorTrait` for the
  fixes below.

### Fixed

- `TXzFallbackCompressor` works with the `xz` PHP extension (`codemasher/php-ext-xz` or its
  fork `mateuszanella/php-ext-xz`). Its native backend was a placeholder that returned false,
  so with the extension loaded every call in the default `PhpFirst` mode threw
  `builtincompressor_compress_failed` or `builtincompressor_decompress_failed`, even with the
  `xz` command installed. The native backend now calls `xzencode()` and `xzdecode()`, and
  counts as available only when the extension provides both, so it falls back to the command
  otherwise. This is tested through a stand-in for the extension, not the extension itself.
- `TZstdFallbackCompressor` honors levels 20..22 on the command backend by passing `--ultra`;
  it used zstd's default level 3 instead.
- The commands run without `BZIP`, `BZIP2`, `GZIP`, `XZ_DEFAULTS`, `XZ_OPT`, `ZSTD_CLEVEL`, and
  `ZSTD_NBTHREADS` in their environment, and xz is pinned to `--format=xz`. These variables
  could change the output format and level, as `XZ_OPT=--format=lzma` writing a legacy stream.
- A failed or short write of the input staging file raises a `TIOException`. On a full disk the
  command compressed what was written and the call returned a valid stream of the wrong data.
  A failed read of the output staging file raises one too, where it returned an empty string.
- A fatal error during a command run no longer leaves the staging files and their plaintext on
  disk: a shutdown function removes them, in the process that created them only.
- `TBzip2FallbackCompressor` reads every stream of concatenated input on the native backend.
  `bzdecompress()` stops after the first stream, silently losing the rest of a `pbzip2` or
  `lbzip2` file.
- `TGzipFallbackCompressor` runs the command with `-n`, so equal input gives equal bytes; the
  staging file's time in the header made each call's output differ.

## [1.1.1] - 2026-09-24

### Changed

- The `pradosoft/prado` constraint is now `^4.4@dev`. Prado's `dev-master` carries the
  `4.4.x-dev` branch alias, so the `|| dev-master` alternative is no longer needed, and the
  constraint keeps resolving once 4.4.0 is tagged.
- CI tests PHP 8.5 alongside 8.1–8.4, matching Prado's own matrix, and validates
  `composer.json`.
- CI loads the `zstd` and `brotli` extensions, so the native zstd and brotli backends and
  their interoperability with the commands are tested instead of skipped.

## [1.1.0] - 2026-08-25

### Added

- `TFallbackCompressorMode` — the backend selection modes: `PhpOnly`, `CliOnly`, `PhpFirst`,
  and `CliFirst`.
- `TFallbackCompressorTrait` — the backend selection shared by the codecs. The static
  `BackendMode` property holds a `TFallbackCompressorMode` value per codec class, set through
  `setBackendMode()` and read through `getBackendMode()`; `setBackendMode(null)` restores the
  default. An "only" mode names its backend unconditionally; a "first" mode yields to the
  other backend when its preferred one is absent. `isAvailable()` reports only the backends
  the mode permits.
- A static `TempDirectory` property per codec class, on the same trait: `setTempDirectory()`
  redirects the command backend's staging files from the system temporary directory to a
  private one, `getTempDirectory()` reads the canonical path, and `setTempDirectory(null)`
  restores the default. The setting is fail-closed: the directory must exist and be writable
  when set (`TInvalidDataValueException` otherwise) and is validated again at every use, an
  unusable directory raises a `TIOException` at the call instead of falling back to the
  shared system directory, and a staging file that lands outside the directory — the silent
  fallback `tempnam()` performs when its argument is unusable — is removed and rejected.
- `config/errorMessages.txt` defines its first keys, raised by the staging-directory
  validation: `fallbackcompressor_tempdirectory_invalid` and
  `fallbackcompressor_tempdirectory_escaped`.
- README section "Securing the command backend" — the command backend stages data through
  temporary files, which on a shared or misconfigured system can expose the data to other
  local users; the section documents the safe setup (a private staging directory per codec
  via `setTempDirectory()`, a private `sys_temp_dir`, one system user per application, a
  root-owned `PATH` or absolute command paths, and `PhpOnly` for data that must never touch
  disk).
- `config/classMap.json` gains the two new names.

### Changed

- Every codec now routes `compress()`, `decompress()`, and `isAvailable()` through its
  `BackendMode`. The default mode is `PhpFirst` — the extension when loaded, otherwise the
  command — which is the fixed selection of 1.0, so existing callers see no change.

## [1.0.0] - 2026-08-19

Initial release.

### Added

- `TXzFallbackCompressor` — a working xz/LZMA (`.xz`) codec, backed by the `xz` command. Prado
  core ships only an inert `TXzCompressor` stub that throws `TNotSupportedException`, because
  PHP has no xz extension; installing this package provides the working codec. The native hooks
  are in place for the day an xz extension is published.
- `TGzipFallbackCompressor` — gzip (`.gz`), preferring the `zlib` extension and falling back to
  the `gzip` command.
- `TBzip2FallbackCompressor` — bzip2 (`.bz2`), preferring the `bz2` extension and falling back
  to the `bzip2` command. The block size is passed to the command explicitly, so both backends
  resolve a level identically and produce byte-identical output, including for the default.
- `TZstdFallbackCompressor` — zstd (`.zst`), preferring the `zstd` extension and falling back to
  the `zstd` command.
- `TBrotliFallbackCompressor` — brotli (`.br`), preferring the `brotli` extension and falling
  back to the `brotli` command.

Every codec implements `Prado\IO\Compression\ICompressor` and reports `isAvailable()` as true
when *either* backend is present. The compressed bytes are the standard stream of the format
whichever backend produced them, so data compressed on a machine with the extension decompresses
on a machine with only the command, and the reverse.

- `config/classMap.json` — a Prado3-style short-name to fully-qualified-name map for the five
  codecs, ready for `Prado::registerClassMap()` (added in Prado 4.4).
- `config/errorMessages.txt` — a registerable message file for `TException::addMessageFile()`.
  It defines no messages yet: the codecs raise `TIOException` only from the core base class and
  trait, so every key they surface is already defined by the framework.

### Notes

- Requires PHP 8.1+ and `pradosoft/prado` 4.4, where the `Prado\IO\Compression` codecs and
  `TCliCompressorTrait` were introduced. Until 4.4 is tagged, the `^4.4 || dev-master`
  constraint installs `dev-master`.
- The two backends of a codec always produce a valid, interoperable stream, but they do not
  always agree on how hard to compress, because a command does not expose every level its
  library does. Known divergences, documented in the README:
  - `TGzipFallbackCompressor` at level `0` stores uncompressed natively, but the `gzip` command
    has no `-0` and compresses at its default level 6.
  - `TZstdFallbackCompressor` above level 19 needs `--ultra` on the command, so the command
    backend uses zstd's default level 3 instead.

[1.2.0]: https://github.com/belisoful/prado-compression/compare/v1.1.1...v1.2.0
[1.1.1]: https://github.com/belisoful/prado-compression/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/belisoful/prado-compression/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/belisoful/prado-compression/releases/tag/v1.0.0
