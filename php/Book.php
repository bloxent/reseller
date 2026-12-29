<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;

/** The log of a seller: what they did, and what was done to them. The host stands in it as "the host", without a name. */
final class Book
{
    public const string SELLER = 'seller';

    public const string HOST = 'host';

    public const string SELF = 'self';

    /** @param array<string, string|int> $facts */
    public static function write(int $seller, string $side, ?User $by, string $what, array $facts = []): void
    {
        DB::table('reseller_log')->insert(['seller_id' => $seller, 'side' => $side, 'by' => $by?->username, 'what' => $what,
            'facts' => json_encode((object) array_map(fn (string|int $one): string|int => is_string($one) ? mb_substr($one, 0, 300) : $one, $facts), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'at' => now()->getTimestamp()]);
    }

    /** @return array{rows: list<array<string, mixed>>, page: int, pages: int} */
    public static function read(int $seller, bool $host): array
    {
        $page = DB::table('reseller_log')->where('seller_id', $seller)->orderByDesc('id')->paginate(30);

        return ['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'rows' => array_map(fn (object $row): array => ['id' => $row->id, 'side' => $row->side, 'by' => $host || $row->side === self::SELLER ? $row->by : null, 'what' => $row->what, 'facts' => json_decode((string) $row->facts, true) ?: (object) [], 'at' => $row->at], $page->items())];
    }

    public static function tidy(): void
    {
        DB::table('reseller_log')->where('at', '<', now()->getTimestamp() - 400 * 86_400)->delete();
    }
}
