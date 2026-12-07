<?php

declare(strict_types=1);

namespace KraenzleRitter\MediaConversions\Tests;

use InvalidArgumentException;
use KraenzleRitter\MediaConversions\ConversionOption;
use KraenzleRitter\MediaConversions\Converter;

final class ConversionOptionTest extends TestCase
{
    public function test_an_entry_becomes_an_option_with_defaults(): void
    {
        $option = ConversionOption::fromArray(['binary' => 'cp', 'command' => '{binary} {source} {target}']);

        $this->assertSame('cp', $option->binary);
        $this->assertSame('{binary} {source} {target}', $option->command);
        $this->assertNull($option->extension);
        $this->assertNull($option->mimeTypes);
        $this->assertSame('', $option->options);
        $this->assertSame(Converter::DefaultTimeout, $option->timeout);
        $this->assertSame(0.0, $option->timeoutPerSecond);
        $this->assertTrue($option->takes('image/png'));
    }

    public function test_an_option_with_types_takes_only_those(): void
    {
        $option = ConversionOption::fromArray(['binary' => 'gs', 'command' => '{binary}', 'mime_types' => ['application/pdf'], 'timeout' => 30, 'timeout_per_second' => 1.5, 'options' => '-ss 2', 'extension' => 'pdf']);

        $this->assertTrue($option->takes('application/pdf'));
        $this->assertFalse($option->takes('application/msword'));
        $this->assertFalse($option->takes(null));
        $this->assertSame([30, 1.5, '-ss 2', 'pdf'], [$option->timeout, $option->timeoutPerSecond, $option->options, $option->extension]);
    }

    public function test_an_entry_without_binary_or_command_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ConversionOption::fromArray(['binary' => 'cp']);
    }
}
