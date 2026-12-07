# kraenzle-ritter/media-conversions

[![CI](https://github.com/kraenzle-ritter/media-conversions/actions/workflows/ci.yml/badge.svg)](https://github.com/kraenzle-ritter/media-conversions/actions/workflows/ci.yml)
[![Latest Version](https://img.shields.io/packagist/v/kraenzle-ritter/media-conversions)](https://packagist.org/packages/kraenzle-ritter/media-conversions)
[![Downloads](https://img.shields.io/packagist/dt/kraenzle-ritter/media-conversions)](https://packagist.org/packages/kraenzle-ritter/media-conversions)
[![License](https://img.shields.io/github/license/kraenzle-ritter/media-conversions)](LICENSE)
[![PHP Version](https://img.shields.io/badge/PHP-8.2%2B-blue)](https://www.php.net/)

Access copies and thumbnails of archival masters: one table of conversions by format group, run with a timeout, the master read only, the result checked before it replaces the earlier one. Used by Anton and Lotte (Kraenzle & Ritter), which kept a copy each before (archive-service D12). Format validation and characteristics come from [kraenzle-ritter/format-validation](https://github.com/kraenzle-ritter/format-validation).

| Group | web | thumb, poster |
|---|---|---|
| image (JPEG, PNG, TIFF, HEIC, JPEG 2000, BMP, camera raw …) | JPEG 1200 px, sRGB (ImageMagick) | JPEG 430 px |
| application: PDF | PDF /ebook (Ghostscript), checked with qpdf | first page (pdftoppm) |
| application, text: DOC(X), ODT, RTF, PPT(X), ODP | PDF (LibreOffice) | first page of the PDF |
| video | H.264 MP4 (ffmpeg) | frame at 2 s |
| audio | MP3 (ffmpeg) | |
| text: plain | UTF-8 (iconv, from the recorded encoding) | |

Spreadsheets get no access copy: a PDF of a table loses formulas and hidden rows.

```php
use KraenzleRitter\MediaConversions\ConversionTable;
use KraenzleRitter\MediaConversions\Converter;

$table = new ConversionTable;                                  // or new ConversionTable(config('conversions'))
$converter = new Converter(fileMode: 0660, workDir: '/srv/work');

foreach ($table->conversions(ConversionTable::group($mimeType)) as $conversion) {   // web before thumb
    $result = $converter->make($table->options($mimeType, $conversion), $master, "/srv/derivatives/{$uuid}/{$conversion}.jpg", $characteristics, web: $webPath);
    $result->succeeded;                                        // or $result->failure: why not
}

$table->missingTools();                                        // ['soffice' => ['application.web', …]]
```

The MIME type is the caller's, corrected for camera raw and audio/video with format-validation's `CameraRaw::refine()` and `AvFormats::refine()`; so is the decision which formats get derivatives at all (a customer's format scope). `$characteristics` are the master's as format-validation measured them: the encoding of plain text, the duration of a recording (else ffprobe is asked).

An application may bring its own table: `ConversionTable::defaults()` gives the package's to start from. Each option names `binary`, `command` and `extension`, and optionally `mime_types`, `options`, `timeout` (seconds, 900 without) and `timeout_per_second` (audio and video, times the duration). Placeholders: `{binary}`, `{options}` (each word quoted), `{source}`, `{target}`, `{srgb_profile}`, `{encoding}`, `{web}`. Programs are found by format-validation's `Tools`, so a configured path counts.

## How a run goes

- The master is linked into a folder of its own for the run, which is removed afterwards: a tool that writes beside its input (LibreOffice's lock file) never writes beside the master.
- An earlier derivative waits as `.bak`. A result that is missing, empty or, for a PDF, not sound (Ghostscript can write empty content streams, anton#138) is removed and the earlier one comes back; the check's wait grows with the file (anton#869).
- A run that takes too long is stopped (anton#738).
- `make()` takes the first option whose program is installed; the reason of the last failure is returned.

## Testing

The tests call the real tools and are incomplete where one is missing; the CI installs them (see `.github/workflows/ci.yml`).

```bash
composer test
composer analyse
```
