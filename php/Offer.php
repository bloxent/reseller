<?php

declare(strict_types=1);

namespace Reseller;

use Pterodactyl\Models\User;

/**
 * For other extensions, for example one that sells shares: give, change, hold and end a share without an administrator. Every call is safe to
 * repeat. `source` names who gave it; only the same source may change it again.
 *
 *     if (class_exists(\Reseller\Offer::class)) { \Reseller\Offer::give($user, ['limits' => [...], 'eggs' => [1], 'nodes' => []], 'shop:42'); }
 */
final class Offer
{
    public const int VERSION = 1;

    /** @param array{limits: array<string, int|null>, eggs: list<int>, nodes: list<int>} $share memory and disk in megabytes, null: no limit; one that is not named is 0 */
    public static function give(User $user, array $share, string $source): int
    {
        $share['limits'] = ($share['limits'] ?? []) + array_fill_keys(Seller::AMOUNTS, 0);
        $seller = Seller::query()->where('user_id', $user->id)->first();
        if ($seller === null) {
            return Host::give($user, null, $share, $source)->id;
        }
        Host::change(self::own($seller, $source), null, $share + ['sender' => $seller->sender], null);

        return $seller->id;
    }

    /** open, paused (nothing new) or stopped (their servers are paused, too) */
    public static function state(User $user, string $state, string $source, string $reason = ''): void
    {
        $seller = Seller::query()->where('user_id', $user->id)->first() ?? throw new Refused('seller_gone');
        Host::state(self::own($seller, $source), null, $state, $reason);
    }

    /** @return array{state: string, limits: array<string, int|null>, taken: array<string, int>, source: string|null}|null */
    public static function of(User $user): ?array
    {
        $seller = Seller::query()->where('user_id', $user->id)->first();

        return $seller === null ? null : ['state' => $seller->state, 'limits' => array_map($seller->limit(...), array_combine(Seller::AMOUNTS, Seller::AMOUNTS)), 'taken' => Count::of($seller), 'source' => $seller->source];
    }

    private static function own(Seller $seller, string $source): Seller
    {
        return $seller->source === $source ? $seller : throw new Refused('not_yours');
    }
}
