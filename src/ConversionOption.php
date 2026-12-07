<?php

declare(strict_types=1);

namespace KraenzleRitter\MediaConversions;

use InvalidArgumentException;

/**
 * One way to make a conversion: an entry of the table, with the program it
 * needs, the command, the types it takes and how long it may run.
 */
final class ConversionOption
{
    /**
     * @param  list<string>|null  $mimeTypes  the types it takes; null: every type of its group
     */
    public function __construct(
        public readonly string $binary,
        public readonly string $command,
        public readonly ?string $extension = null,
        public readonly ?array $mimeTypes = null,
        public readonly string $options = '',
        public readonly int $timeout = Converter::DefaultTimeout,
        public readonly float $timeoutPerSecond = 0.0,
    ) {}

    /**
     * @param  array<string, mixed>  $entry  an entry of the table: binary, command, and optionally extension, mime_types, options, timeout, timeout_per_second
     */
    public static function fromArray(array $entry): self
    {
        $binary = $entry['binary'] ?? null;
        $command = $entry['command'] ?? null;
        if (! is_string($binary) || $binary === '' || ! is_string($command) || $command === '') {
            throw new InvalidArgumentException('A conversion needs a binary and a command.');
        }

        return new self(
            binary: $binary,
            command: $command,
            extension: isset($entry['extension']) ? (string) $entry['extension'] : null,
            mimeTypes: isset($entry['mime_types']) ? array_values(array_map(strval(...), (array) $entry['mime_types'])) : null,
            options: (string) ($entry['options'] ?? ''),
            timeout: (int) ($entry['timeout'] ?? Converter::DefaultTimeout),
            timeoutPerSecond: (float) ($entry['timeout_per_second'] ?? 0),
        );
    }

    /** Whether it takes a master of this type. */
    public function takes(?string $mimeType): bool
    {
        if ($this->mimeTypes === null) {
            return true;
        }

        return $mimeType !== null && in_array($mimeType, $this->mimeTypes, true);
    }
}
