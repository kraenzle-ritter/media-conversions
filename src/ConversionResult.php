<?php

declare(strict_types=1);

namespace KraenzleRitter\MediaConversions;

/**
 * How a conversion went: made, or why not. The reason is meant for the
 * derivative's failure record and the log.
 */
final class ConversionResult
{
    private function __construct(
        public readonly bool $succeeded,
        public readonly ?string $failure,
        public readonly ?int $timeout,
    ) {}

    public static function made(int $timeout): self
    {
        return new self(true, null, $timeout);
    }

    public static function failed(string $failure, ?int $timeout = null): self
    {
        return new self(false, $failure, $timeout);
    }
}
