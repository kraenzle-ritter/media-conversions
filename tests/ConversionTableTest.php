<?php

declare(strict_types=1);

namespace KraenzleRitter\MediaConversions\Tests;

use KraenzleRitter\MediaConversions\ConversionOption;
use KraenzleRitter\MediaConversions\ConversionTable;

final class ConversionTableTest extends TestCase
{
    public function test_a_mime_type_falls_into_the_group_anton_files_it_under(): void
    {
        $this->assertSame('image', ConversionTable::group('image/tiff'));
        $this->assertSame('image', ConversionTable::group('image/x-nikon-nef'), 'camera raw');
        $this->assertSame('video', ConversionTable::group('video/mp4'));
        $this->assertSame('video', ConversionTable::group('application/mxf'), 'MXF is a video');
        $this->assertSame('audio', ConversionTable::group('audio/x-wav'));
        $this->assertSame('application', ConversionTable::group('application/pdf'));
        $this->assertSame('text', ConversionTable::group('text/plain'));
        $this->assertSame('model', ConversionTable::group('model/gltf+json'), 'a group without conversions');
        $this->assertNull(ConversionTable::group(null));
        $this->assertNull(ConversionTable::group(''));
    }

    public function test_the_conversions_of_a_group_come_in_the_order_of_the_table(): void
    {
        $table = new ConversionTable;

        $this->assertSame(['web', 'poster', 'thumb'], $table->conversions('video'));
        $this->assertSame(['web', 'thumb'], $table->conversions('application'));
        $this->assertSame(['web'], $table->conversions('audio'));
        $this->assertSame([], $table->conversions('model'));
        $this->assertSame([], $table->conversions(null));
    }

    public function test_the_options_are_those_that_take_the_type(): void
    {
        $table = new ConversionTable;

        $pdf = $table->options('application/pdf', 'web');
        $this->assertCount(1, $pdf);
        $this->assertSame('gs', $pdf[0]->binary);
        $this->assertSame('pdf', $pdf[0]->extension);
        $this->assertSame(1800, $pdf[0]->timeout);

        $docx = $table->options('application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'web');
        $this->assertSame(['soffice'], array_map(fn (ConversionOption $o): string => $o->binary, $docx));

        $this->assertSame(['magick', 'convert'], array_map(fn (ConversionOption $o): string => $o->binary, $table->options('image/jpeg', 'thumb')));
        $this->assertSame([], $table->options('application/vnd.ms-excel', 'web'), 'a spreadsheet gets no access copy');
        $this->assertSame([], $table->options('image/jpeg', 'poster'));
        $this->assertSame([], $table->options(null, 'web'));
    }

    public function test_every_option_of_the_default_table_names_its_extension(): void
    {
        foreach (ConversionTable::defaults() as $group => $conversions) {
            foreach ($conversions as $conversion => $options) {
                foreach ($options as $option) {
                    $this->assertMatchesRegularExpression('/^[a-z0-9]+$/', (string) ($option['extension'] ?? ''), "{$group}.{$conversion}");
                }
            }
        }
    }

    public function test_an_application_may_bring_its_own_table(): void
    {
        $table = new ConversionTable(['image' => ['web' => [['binary' => 'vips', 'command' => '{binary} copy {source} {target}', 'extension' => 'webp']]]]);

        $options = $table->options('image/png', 'web');
        $this->assertSame('vips', $options[0]->binary);
        $this->assertNull($options[0]->mimeTypes, 'without mime_types an option takes every type of its group');
        $this->assertSame([], $table->conversions('video'));
    }

    public function test_the_tools_a_server_lacks_are_named_with_the_conversions_that_need_them(): void
    {
        $table = new ConversionTable([
            'image' => [
                'web' => [
                    ['binary' => 'no-such-tool-a', 'command' => '{binary}'],
                    ['binary' => 'sh', 'command' => '{binary}'],
                ],
                'thumb' => [['binary' => 'no-such-tool-a', 'command' => '{binary}']],
            ],
            'video' => ['web' => [['binary' => 'no-such-tool-b', 'command' => '{binary}']]],
        ]);

        $this->assertSame(['no-such-tool-a' => ['image.thumb'], 'no-such-tool-b' => ['video.web']], $table->missingTools());
    }
}
