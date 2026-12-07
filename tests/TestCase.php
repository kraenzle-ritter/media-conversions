<?php

declare(strict_types=1);

namespace KraenzleRitter\MediaConversions\Tests;

use KraenzleRitter\FormatValidation\Tools;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Process\ExecutableFinder;

/**
 * A working folder for a test, removed afterwards; tools found on the PATH
 * only. A test that needs a tool is incomplete without it.
 */
abstract class TestCase extends PHPUnitTestCase
{
    protected string $workDir;

    protected function setUp(): void
    {
        parent::setUp();
        Tools::reset();
        $this->workDir = sys_get_temp_dir().'/media-conversions-'.uniqid();
        mkdir($this->workDir, 0777, true);
    }

    protected function tearDown(): void
    {
        Tools::reset();
        $this->remove($this->workDir);
        parent::tearDown();
    }

    protected function requireTool(string $name): void
    {
        if ((new ExecutableFinder)->find($name) === null) {
            $this->markTestIncomplete("{$name} not installed");
        }
    }

    protected function file(string $name, string $content): string
    {
        $path = $this->workDir.'/'.$name;
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);

        return $path;
    }

    /** @return list<string> the entries of a folder */
    protected function entries(string $directory): array
    {
        return array_values(array_diff(scandir($directory) ?: [], ['.', '..']));
    }

    private function remove(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            /** @var SplFileInfo $entry */
            $entry->isDir() && ! $entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($directory);
    }
}
