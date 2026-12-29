<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Support\Facades\DB;

/** What the owner has settled for all sellers. One row. */
final class Options
{
    public const array START = [
        // Extensions that a seller's customers see or do not see, where it differs from what we think: [id => bool].
        'extensions' => [],
        // Where the records of an own address have to lead. Empty: where the address of the panel itself leads.
        'target' => [],
        // A name for CNAME records that says nothing about the host. Empty: only addresses are shown.
        'alias' => '',
        // An own address opens only after the owner has said yes to it.
        'approve' => true,
        // The most customers one seller may have.
        'people' => 500,
    ];

    /** @var array<string, mixed>|null */
    private static ?array $read = null;

    private static float $at = 0;

    /** @return array<string, mixed> */
    public static function all(): array
    {
        if (self::$read === null || microtime(true) - self::$at > 2) {
            $row = json_decode((string) DB::table('reseller_options')->where('id', 1)->value('value'), true) ?: [];
            self::$read = array_intersect_key($row, self::START) + self::START;
            self::$at = microtime(true);
        }

        return self::$read;
    }

    /** @return array<string, mixed> */
    public static function fresh(): array
    {
        self::$read = null;

        return self::all();
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key];
    }

    /** @param array<string, mixed> $new */
    public static function save(array $new): void
    {
        DB::transaction(function () use ($new): void {
            $now = json_decode((string) DB::table('reseller_options')->where('id', 1)->lockForUpdate()->value('value'), true) ?: [];
            DB::table('reseller_options')->where('id', 1)->update(['value' => json_encode(array_intersect_key($new, self::START) + $now, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        });
        self::$read = null;
    }
}
