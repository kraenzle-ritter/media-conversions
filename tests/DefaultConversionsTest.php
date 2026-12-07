<?php

declare(strict_types=1);

namespace KraenzleRitter\MediaConversions\Tests;

use KraenzleRitter\MediaConversions\ConversionTable;
use KraenzleRitter\MediaConversions\Converter;
use Symfony\Component\Process\Process;

/**
 * The default table with the real tools, where they are installed.
 */
final class DefaultConversionsTest extends TestCase
{
    public function test_an_image_gets_a_jpeg_access_copy_and_thumbnail(): void
    {
        $this->requireTool('magick');
        $source = $this->workDir.'/master.png';
        (new Process(['magick', '-size', '1600x900', 'xc:#336699', $source]))->mustRun();
        $table = new ConversionTable;
        $converter = new Converter(workDir: $this->workDir.'/work');

        foreach (['web' => 1200, 'thumb' => 430] as $conversion => $width) {
            $target = $this->workDir."/derivatives/{$conversion}.jpg";
            $result = $converter->make($table->options('image/png', $conversion), $source, $target);
            $this->assertTrue($result->succeeded, (string) $result->failure);
            $this->assertSame([$width, IMAGETYPE_JPEG], [getimagesize($target)[0] ?? null, getimagesize($target)[2] ?? null]);
        }
    }

    public function test_a_pdf_gets_a_sound_web_version_and_a_thumbnail_of_its_first_page(): void
    {
        $this->requireTool('gs');
        $this->requireTool('pdftoppm');
        $this->requireTool('magick');
        $source = $this->workDir.'/master.pdf';
        (new Process(['magick', '-size', '600x800', 'xc:white', $source]))->mustRun();
        $table = new ConversionTable;
        $converter = new Converter(workDir: $this->workDir.'/work');

        $web = $converter->make($table->options('application/pdf', 'web'), $source, $this->workDir.'/web.pdf');
        $this->assertTrue($web->succeeded, (string) $web->failure);
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($this->workDir.'/web.pdf', length: 4));

        $thumb = $converter->make($table->options('application/pdf', 'thumb'), $source, $this->workDir.'/thumb.jpg');
        $this->assertTrue($thumb->succeeded, (string) $thumb->failure);
        $this->assertSame(IMAGETYPE_JPEG, getimagesize($this->workDir.'/thumb.jpg')[2] ?? null);
    }

    public function test_plain_text_in_windows_1252_becomes_utf_8(): void
    {
        $this->requireTool('iconv');
        if (! str_contains((string) shell_exec('iconv --version 2>&1'), 'GNU') && ! str_contains((string) shell_exec('iconv --version 2>&1'), 'glibc')) {
            $this->markTestIncomplete('the table writes with GNU iconv\'s -o');
        }
        $source = $this->file('a.txt', "Gr\xFC\xDFe\n");
        $characteristics = ['command' => 'text_characteristics', 'facts' => ['encoding' => 'iso-8859-1']];

        $result = (new Converter(workDir: $this->workDir.'/work'))->make((new ConversionTable)->options('text/plain', 'web'), $source, $this->workDir.'/web.txt', $characteristics);

        $this->assertTrue($result->succeeded, (string) $result->failure);
        $this->assertSame("Grüße\n", file_get_contents($this->workDir.'/web.txt'));
    }
}
