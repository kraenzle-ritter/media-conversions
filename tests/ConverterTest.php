<?php

declare(strict_types=1);

namespace KraenzleRitter\MediaConversions\Tests;

use KraenzleRitter\FormatValidation\AvCharacteristics;
use KraenzleRitter\FormatValidation\TextCharacteristics;
use KraenzleRitter\FormatValidation\Tools;
use KraenzleRitter\MediaConversions\ConversionOption;
use KraenzleRitter\MediaConversions\Converter;

final class ConverterTest extends TestCase
{
    private function option(string $binary, string $command, array $more = []): ConversionOption
    {
        return ConversionOption::fromArray(['binary' => $binary, 'command' => $command, ...$more]);
    }

    private function converter(int $fileMode = 0664): Converter
    {
        return new Converter(fileMode: $fileMode, workDir: $this->workDir.'/work');
    }

    public function test_options_reach_the_program_word_by_word_and_never_the_shell(): void
    {
        $this->assertSame("'-ss' '2'", Converter::quoteOptions(' -ss   2 '));
        $this->assertSame("'-ss' '2;' 'rm' '-rf' '\$(id)'", Converter::quoteOptions('-ss 2; rm -rf $(id)'));
        $this->assertSame('', Converter::quoteOptions(''));
    }

    public function test_an_extra_option_never_runs_as_a_command(): void
    {
        $source = $this->file('a.txt', "x\n");
        $marker = $this->workDir.'/injected';
        $target = $this->workDir.'/out.txt';

        $this->converter()->convert($this->option('printf', "{binary} '[%s]' {options} > {target}", ['options' => "-ss 12;touch {$marker}"]), $source, $target);

        $this->assertFileDoesNotExist($marker);
        $this->assertSame("[-ss][12;touch][{$marker}]", file_get_contents($target));
    }

    public function test_the_command_quotes_every_path(): void
    {
        $source = $this->file("it's; \$(id).txt", "x\n");
        $command = $this->converter()->command(
            $this->option('cp', '{binary} {options} {source} {target} {srgb_profile} {web}', ['options' => '-p']),
            $source,
            $this->workDir.'/out put.txt',
            web: $this->workDir.'/web.pdf',
        );

        $this->assertSame(
            implode(' ', [escapeshellarg((string) Tools::find('cp')), "'-p'", escapeshellarg($source), escapeshellarg($this->workDir.'/out put.txt'), escapeshellarg(Converter::srgbProfilePath()), escapeshellarg($this->workDir.'/web.pdf')]),
            $command,
        );
    }

    public function test_the_encoding_is_the_recorded_one(): void
    {
        $source = $this->file('a.txt', "x\n");
        $characteristics = ['command' => TextCharacteristics::Command, 'facts' => ['encoding' => 'iso-8859-1']];

        $command = $this->converter()->command($this->option('iconv', '{binary} -f {encoding}'), $source, '/t', $characteristics);

        $this->assertStringEndsWith(' -f '.escapeshellarg((new TextCharacteristics)->iconvName($characteristics, $source)), $command);
        $this->assertStringNotContainsString('UTF-8', $command);
    }

    public function test_a_conversion_writes_the_target_and_leaves_the_master_and_no_work_files(): void
    {
        $source = $this->file('master/a.txt', "hello\n");
        $target = $this->workDir.'/derivatives/x/web.txt';

        $result = $this->converter(0660)->convert($this->option('cp', '{binary} {source} {target}'), $source, $target);

        $this->assertTrue($result->succeeded, (string) $result->failure);
        $this->assertNull($result->failure);
        $this->assertSame("hello\n", file_get_contents($target));
        $this->assertSame(0660, fileperms($target) & 0777);
        $this->assertSame(['a.txt'], $this->entries($this->workDir.'/master'));
        $this->assertSame([], $this->entries($this->workDir.'/work'), 'the run\'s folder is gone');
    }

    public function test_a_tool_that_writes_beside_its_input_writes_into_the_work_folder_not_beside_the_master(): void
    {
        $source = $this->file('master/a.txt', "hello\n");

        $result = $this->converter()->convert($this->option('sh', '{binary} -c "touch \"\$(dirname \"\$0\")/.~lock\" && cp \"\$0\" \"\$1\"" {source} {target}'), $source, $this->workDir.'/web.txt');

        $this->assertTrue($result->succeeded, (string) $result->failure);
        $this->assertSame(['a.txt'], $this->entries($this->workDir.'/master'));
    }

    public function test_a_failed_run_brings_back_the_earlier_derivative(): void
    {
        $source = $this->file('a.txt', "new\n");
        $target = $this->file('web.txt', "earlier\n");

        $result = $this->converter()->convert($this->option('sh', '{binary} -c "echo broken >&2; exit 3"'), $source, $target);

        $this->assertFalse($result->succeeded);
        $this->assertSame('binary ran but produced no valid output: broken', $result->failure);
        $this->assertSame("earlier\n", file_get_contents($target));
        $this->assertFileDoesNotExist($target.'.bak');
    }

    public function test_an_empty_result_is_no_derivative(): void
    {
        $source = $this->file('a.txt', "new\n");
        $target = $this->file('web.txt', "earlier\n");

        $result = $this->converter()->convert($this->option('sh', '{binary} -c ": > \"\$0\"" {target}'), $source, $target);

        $this->assertFalse($result->succeeded);
        $this->assertSame('binary ran but produced no valid output', $result->failure);
        $this->assertSame("earlier\n", file_get_contents($target));
    }

    public function test_a_new_derivative_replaces_the_earlier_one(): void
    {
        $source = $this->file('a.txt', "new\n");
        $target = $this->file('web.txt', "earlier\n");

        $this->assertTrue($this->converter()->convert($this->option('cp', '{binary} {source} {target}'), $source, $target)->succeeded);
        $this->assertSame("new\n", file_get_contents($target));
        $this->assertFileDoesNotExist($target.'.bak');
    }

    public function test_a_conversion_that_runs_too_long_is_stopped(): void
    {
        $source = $this->file('a.txt', "x\n");

        $result = $this->converter()->convert($this->option('sleep', '{binary} 5', ['timeout' => 1]), $source, $this->workDir.'/web.txt');

        $this->assertFalse($result->succeeded);
        $this->assertSame('timed out after 1 s', $result->failure);
        $this->assertSame(1, $result->timeout);
    }

    public function test_a_missing_program_or_master_is_said_so(): void
    {
        $source = $this->file('a.txt', "x\n");

        $this->assertSame('no conversion binary available on this host', $this->converter()->convert($this->option('no-such-tool', '{binary}'), $source, $this->workDir.'/t')->failure);
        $this->assertSame("source master file is missing ({$this->workDir}/gone.txt)", $this->converter()->convert($this->option('cp', '{binary}'), $this->workDir.'/gone.txt', $this->workDir.'/t')->failure);
    }

    public function test_the_first_option_whose_program_is_there_makes_it(): void
    {
        $source = $this->file('a.txt', "x\n");
        $target = $this->workDir.'/web.txt';

        $result = $this->converter()->make([$this->option('no-such-tool', '{binary}'), $this->option('cp', '{binary} {source} {target}')], $source, $target);
        $this->assertTrue($result->succeeded);

        $this->assertSame('no conversion binary available on this host', $this->converter()->make([$this->option('no-such-tool', '{binary}')], $source, $target)->failure);
        $this->assertSame('no conversion binary available on this host', $this->converter()->make([], $source, $target)->failure);
    }

    public function test_when_every_option_fails_the_last_reason_is_given(): void
    {
        $source = $this->file('a.txt', "x\n");

        $result = $this->converter()->make([$this->option('false', '{binary}'), $this->option('sh', '{binary} -c "echo second >&2; exit 1"')], $source, $this->workDir.'/web.txt');

        $this->assertSame('binary ran but produced no valid output: second', $result->failure);
    }

    public function test_a_pdf_that_is_not_sound_is_thrown_away(): void
    {
        $source = $this->file('a.pdf', "x\n");
        $target = $this->file('web.pdf', "earlier\n");

        $result = $this->converter()->convert($this->option('sh', '{binary} -c "echo not a pdf > \"\$0\"" {target}'), $source, $target);

        $this->assertFalse($result->succeeded);
        $this->assertStringStartsWith('the check found the result invalid (', (string) $result->failure);
        $this->assertSame("earlier\n", file_get_contents($target));
    }

    public function test_the_time_allowed_grows_with_the_recording(): void
    {
        $source = $this->file('a.txt', "x\n");
        $converter = $this->converter();
        $av = ['command' => AvCharacteristics::Command, 'facts' => ['duration' => 99.2]];

        $this->assertSame(Converter::DefaultTimeout, $converter->timeoutFor($this->option('cp', '{binary}'), null, $source));
        $this->assertSame(300, $converter->timeoutFor($this->option('cp', '{binary}', ['timeout' => 300]), $av, $source));
        $this->assertSame(700, $converter->timeoutFor($this->option('ffmpeg', '{binary}', ['timeout' => 600, 'timeout_per_second' => 1]), $av, $source));
        $this->assertSame(600 + Converter::UnknownDurationTimeout, $converter->timeoutFor($this->option('ffmpeg', '{binary}', ['timeout' => 600, 'timeout_per_second' => 1]), ['command' => 'other', 'facts' => ['duration' => 5]], $source), 'not a recording ffprobe can read');
    }

    public function test_the_srgb_profile_comes_with_the_package(): void
    {
        $this->assertFileExists(Converter::srgbProfilePath());
        $this->assertSame('acsp', substr((string) file_get_contents(Converter::srgbProfilePath()), 36, 4), 'an ICC profile');
    }
}
