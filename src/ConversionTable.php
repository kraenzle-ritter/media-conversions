<?php

declare(strict_types=1);

namespace KraenzleRitter\MediaConversions;

use KraenzleRitter\FormatValidation\AvFormats;
use KraenzleRitter\FormatValidation\CameraRaw;
use KraenzleRitter\FormatValidation\Tools;

/**
 * Which conversions a master has, by its format group, and the options that
 * make each: the table in `resources/conversions.php`, or one the
 * application brings. The group comes from the MIME type as Anton files a
 * medium into its collection (audio and video by {@see AvFormats}, camera
 * raw an image, else the part before the slash).
 *
 * The type is the caller's: corrected for camera raw and audio/video by
 * `CameraRaw::refine()` and `AvFormats::refine()` where it comes from
 * libmagic. What a customer's format scope leaves without derivatives is the
 * caller's too.
 */
final class ConversionTable
{
    /** @var array<string, array<string, list<array<string, mixed>>>> */
    private readonly array $table;

    /**
     * @param  array<string, mixed>|null  $table  group => conversion => options; null: the package's table
     */
    public function __construct(?array $table = null)
    {
        /** @var array<string, array<string, list<array<string, mixed>>>> $table */
        $table = $table ?? self::defaults();
        $this->table = $table;
    }

    /**
     * The package's table, to use as it is or as the start of an
     * application's own (`config/conversions.php`).
     *
     * @return array<string, array<string, list<array<string, mixed>>>>
     */
    public static function defaults(): array
    {
        return require dirname(__DIR__).'/resources/conversions.php';
    }

    /**
     * The group of a MIME type: `image`, `application`, `video`, `text`,
     * `audio`, or another top-level type that has no conversions; null
     * without a type.
     */
    public static function group(?string $mimeType): ?string
    {
        if ($mimeType === null || $mimeType === '') {
            return null;
        }

        return AvFormats::collection($mimeType)
            ?? (CameraRaw::isRaw($mimeType) ? 'image' : null)
            ?? strtolower((string) preg_replace('|/.*|', '', $mimeType));
    }

    /**
     * The conversions of a group in the order of the table (web before
     * thumb: a thumbnail may be made from the web version).
     *
     * @return list<string>
     */
    public function conversions(?string $group): array
    {
        return array_map(strval(...), array_keys($this->table[$group ?? ''] ?? []));
    }

    /**
     * The options of a conversion that take the type, in the order of the
     * table; none where the conversion does not apply.
     *
     * @return list<ConversionOption>
     */
    public function options(?string $mimeType, string $conversion): array
    {
        $entries = $this->table[self::group($mimeType) ?? ''][$conversion] ?? [];
        $options = array_map(fn (array $entry): ConversionOption => ConversionOption::fromArray($entry), array_values(array_filter($entries, is_array(...))));

        return array_values(array_filter($options, fn (ConversionOption $option): bool => $option->takes($mimeType)));
    }

    /**
     * The programs the table names that this server lacks, each with the
     * conversions that need it (`group.conversion`). A conversion with
     * another option whose program is there is not listed.
     *
     * @return array<string, list<string>>
     */
    public function missingTools(): array
    {
        $missing = [];
        foreach ($this->table as $group => $conversions) {
            foreach ($conversions as $conversion => $entries) {
                $binaries = array_values(array_unique(array_filter(array_map(
                    fn (array $entry): ?string => is_string($entry['binary'] ?? null) ? $entry['binary'] : null,
                    $entries,
                ))));
                if ($binaries === [] || array_filter($binaries, fn (string $binary): bool => Tools::find($binary) !== null) !== []) {
                    continue;
                }
                foreach ($binaries as $binary) {
                    $missing[$binary][] = $group.'.'.$conversion;
                }
            }
        }
        ksort($missing);

        return $missing;
    }
}
