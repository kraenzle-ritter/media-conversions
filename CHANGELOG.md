# Changelog

All notable changes to this package are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.1.2] - 2026-12-17

### Fixed
- The web version of a video failed when its height at a width of 1280 came out odd (1440x1072 gives 953): libx264 stopped with «height not divisible by 2». The height is rounded to an even number now. Such a video needs its web version made again.

## [0.1.1] - 2026-12-07

### Fixed
- On PHP 8.2 the mode of a derivative read right after a conversion was the one before `chmod()` (stat cache).

### Changed
- README: badges for CI, version, downloads, license and PHP.

## [0.1.0] - 2026-12-07

### Added
- Conversions moved out of Anton (`media:conversions`, `config/conversions.php`, `ConversionTools`) and Lotte (`App\Derivatives\Converter`, `config/conversions.php`), which had each kept a copy (archive-service D12): `ConversionTable` (the table by format group, `group()`, `conversions()`, `options()`, `missingTools()`, `defaults()`), `ConversionOption`, `Converter` (`make()`, `convert()`, `command()`, `timeoutFor()`, `quoteOptions()`, `checkFailureReason()`, `srgbProfilePath()`), `ConversionResult`.
- The sRGB v4 ICC profile (saucecontrol/Compact-ICC-Profiles, CC0).
