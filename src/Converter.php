<?php

declare(strict_types=1);

namespace KraenzleRitter\MediaConversions;

use KraenzleRitter\FormatValidation\AvCharacteristics;
use KraenzleRitter\FormatValidation\PdfValidationResult;
use KraenzleRitter\FormatValidation\PdfValidator;
use KraenzleRitter\FormatValidation\TextCharacteristics;
use KraenzleRitter\FormatValidation\Tools;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Makes one derivative of a master by an option of the table. Moved out of
 * Anton (`media:conversions`) and Lotte (`App\Derivatives\Converter`), which
 * had each kept a copy (archive-service D12).
 *
 * The master is never written: each run sees it through a link in a folder
 * of its own, so a tool that puts files beside its input (LibreOffice's lock
 * file) puts them there. An earlier derivative waits as `.bak` and comes back
 * when the new one is missing, empty or, for a PDF, not sound.
 */
final class Converter
{
    /** Seconds a conversion may run when its entry names no `timeout` (anton#738). */
    public const DefaultTimeout = 900;

    /**
     * Added for a recording whose duration neither its characteristics nor
     * ffprobe tell: three hours, the longest recording in any holding.
     */
    public const UnknownDurationTimeout = 10800;

    /** How long ffprobe may take to tell the duration. */
    public const ProbeTimeout = 60;

    public const NoBinary = 'no conversion binary available on this host';

    private readonly string $workDir;

    /**
     * @param  int  $fileMode  the permissions of a derivative made
     * @param  string|null  $workDir  where each run gets its folder; the system's temporary folder without one
     */
    public function __construct(
        private readonly int $fileMode = 0664,
        ?string $workDir = null,
        private readonly TextCharacteristics $text = new TextCharacteristics,
        private readonly AvCharacteristics $av = new AvCharacteristics,
    ) {
        $this->workDir = rtrim($workDir ?? sys_get_temp_dir(), '/');
    }

    /**
     * Make the derivative with the first option whose program is there; when
     * each fails, the reason of the last.
     *
     * @param  list<ConversionOption>  $options  as {@see ConversionTable::options()} gives them
     * @param  array<string, mixed>|null  $characteristics  the master's, as format-validation measured them
     */
    public function make(array $options, string $source, string $target, ?array $characteristics = null, ?string $web = null): ConversionResult
    {
        $result = ConversionResult::failed(self::NoBinary);
        foreach ($options as $option) {
            if (Tools::find($option->binary) === null) {
                continue;
            }
            $result = $this->convert($option, $source, $target, $characteristics, $web);
            if ($result->succeeded) {
                return $result;
            }
        }

        return $result;
    }

    /**
     * Make the derivative with this option.
     *
     * @param  array<string, mixed>|null  $characteristics  the master's: the encoding of plain text, the duration of a recording
     * @param  string|null  $web  the web version made before, for a thumbnail of its first page
     */
    public function convert(ConversionOption $option, string $source, string $target, ?array $characteristics = null, ?string $web = null): ConversionResult
    {
        if (Tools::find($option->binary) === null) {
            return ConversionResult::failed(self::NoBinary);
        }
        if (! is_file($source)) {
            return ConversionResult::failed("source master file is missing ({$source})");
        }

        if (! is_dir(dirname($target))) {
            @mkdir(dirname($target), 0775, true);
        }
        if (is_file($target)) {
            @rename($target, $target.'.bak');
        }

        $work = $this->workDir.'/convert-'.bin2hex(random_bytes(8));
        @mkdir($work, 0770, true);
        $input = $work.'/'.basename($source);
        if (! @symlink($source, $input)) {
            $input = $source;
        }

        $timeout = $this->timeoutFor($option, $characteristics, $source);
        $process = Process::fromShellCommandline($this->command($option, $input, $target, $characteristics, $web), $work);
        $process->setTimeout($timeout);
        try {
            $process->run();
            $output = $process->isSuccessful() ? null : trim($process->getErrorOutput().$process->getOutput());
        } catch (ProcessTimedOutException) {
            $this->restore($target);

            return ConversionResult::failed("timed out after {$timeout} s", $timeout);
        } finally {
            self::remove($work);
        }

        $problem = $this->check($target);
        if ($problem === null) {
            return ConversionResult::made($timeout);
        }
        if ($problem === '' && $output !== null && $output !== '') {
            $problem = 'binary ran but produced no valid output: '.mb_substr($output, -500);
        }

        return ConversionResult::failed($problem === '' ? 'binary ran but produced no valid output' : $problem, $timeout);
    }

    /**
     * The command of the option with its placeholders filled in, each path
     * and option quoted.
     *
     * @param  array<string, mixed>|null  $characteristics
     */
    public function command(ConversionOption $option, string $source, string $target, ?array $characteristics = null, ?string $web = null): string
    {
        return strtr($option->command, [
            '{binary}' => escapeshellarg(Tools::find($option->binary) ?? $option->binary),
            '{options}' => self::quoteOptions($option->options),
            '{source}' => escapeshellarg($source),
            '{target}' => escapeshellarg($target),
            '{srgb_profile}' => escapeshellarg(self::srgbProfilePath()),
            // Plain text only (anton#715); asking libmagic for every image would cost a process each.
            '{encoding}' => str_contains($option->command, '{encoding}') ? escapeshellarg($this->text->iconvName($characteristics, $source)) : '',
            // The access copy made before, for a thumbnail of its first page (anton#714).
            '{web}' => escapeshellarg((string) $web),
        ]);
    }

    /**
     * How long one conversion may run (anton#738): the entry's `timeout`, and
     * for audio and video `timeout_per_second` times the recording's duration
     * on top — from its characteristics, else from ffprobe.
     *
     * @param  array<string, mixed>|null  $characteristics
     */
    public function timeoutFor(ConversionOption $option, ?array $characteristics, string $source): int
    {
        if ($option->timeoutPerSecond <= 0) {
            return $option->timeout;
        }
        $recorded = ($characteristics['command'] ?? null) === AvCharacteristics::Command ? ($characteristics['facts']['duration'] ?? null) : null;
        $duration = is_numeric($recorded) && (float) $recorded > 0 ? (float) $recorded : $this->probeDuration($source);

        return $option->timeout + ($duration === null ? self::UnknownDurationTimeout : (int) ceil($duration * $option->timeoutPerSecond));
    }

    /**
     * The sRGB ICC profile image derivatives are converted to (anton#638):
     * masters often carry eciRGB v2, Adobe RGB or ProPhoto RGB, and a
     * browser reads an untagged JPEG as sRGB. The compact sRGB v4 profile
     * from saucecontrol/Compact-ICC-Profiles (CC0).
     */
    public static function srgbProfilePath(): string
    {
        return dirname(__DIR__).'/resources/icc/sRGB-v4.icc';
    }

    /**
     * The extra options, each word quoted on its own: `-ss 12` still reaches
     * ffmpeg as two arguments, a `;` or `$( )` in a value never reaches the
     * shell (anton v0.129.2).
     */
    public static function quoteOptions(string $options): string
    {
        $words = preg_split('/\s+/', trim($options), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_map(escapeshellarg(...), $words));
    }

    /**
     * Why the result is no derivative: '' when it is missing or empty, the
     * check's reason when a PDF is not sound — Ghostscript can write a PDF
     * of some size with empty content streams (anton#138); null when it is
     * good. A bad result is removed and the earlier one comes back.
     */
    private function check(string $target): ?string
    {
        if (! is_file($target) || filesize($target) === 0) {
            $this->restore($target);

            return '';
        }

        if (strtolower(pathinfo($target, PATHINFO_EXTENSION)) === 'pdf') {
            // The wait grows with the file (anton#869).
            $timeout = PdfValidator::timeoutFor($target);
            $result = PdfValidator::validate($target, PdfValidator::MODE_QUICK, $timeout);
            if (! $result->passed) {
                $this->restore($target);

                return self::checkFailureReason($result, $timeout);
            }
        }

        @chmod($target, $this->fileMode);
        // PHP 8.2 keeps the size and mode read above in its stat cache.
        clearstatcache(true, $target);
        if (is_file($target.'.bak')) {
            @unlink($target.'.bak');
        }

        return null;
    }

    /**
     * Why the check of a result failed (anton#869): a check that ran out of
     * time is no verdict on the PDF and says so; an invalid one names its
     * errors.
     */
    public static function checkFailureReason(PdfValidationResult $result, float $timeout): string
    {
        $timedOut = $result->exitCode === -1 && array_filter($result->errors, fn (string $e): bool => str_contains($e, 'exceeded timeout')) !== [];
        if ($timedOut) {
            return sprintf('the check of the result timed out after %d s (%s)', (int) $timeout, $result->tool);
        }

        return 'the check found the result invalid ('.$result->tool.'): '.mb_substr(implode('; ', $result->errors), 0, 500);
    }

    private function restore(string $target): void
    {
        if (is_file($target)) {
            @unlink($target);
        }
        if (is_file($target.'.bak')) {
            @rename($target.'.bak', $target);
        }
    }

    private function probeDuration(string $source): ?float
    {
        $duration = $this->av->measure($source, self::ProbeTimeout)['facts']['duration'] ?? null;

        return is_numeric($duration) && (float) $duration > 0 ? (float) $duration : null;
    }

    private static function remove(string $directory): void
    {
        foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $entry) {
            $path = $directory.'/'.$entry;
            is_dir($path) && ! is_link($path) ? self::remove($path) : @unlink($path);
        }
        @rmdir($directory);
    }
}
