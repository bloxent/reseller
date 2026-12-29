<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Database\Eloquent\Builder;
use Pterodactyl\Models\Server;

/** What is taken from a share. Always from the servers as they are, so nothing can be counted twice or forgotten. */
final class Count
{
    /** @return array<string, int> */
    public static function of(Seller $seller, ?int $without = null): array
    {
        $all = array_fill_keys(Seller::AMOUNTS, 0);
        // Wishes on their way hold their place already. They are read first: one that becomes a server at this moment was a wish a moment ago, and
        // would be seen as neither of the two the other way round.
        $wishes = Sold::query()->where('seller_id', $seller->id)->where('status', Sold::MAKING)->whereNull('server_id')->get(['id', 'spec']);
        foreach ($wishes as $wish) {
            foreach ([...Seller::SIZES, ...Seller::EXTRAS] as $what) {
                $all[$what] += (int) $wish->spec['size'][$what];
            }
            $all['servers']++;
        }
        foreach (self::servers($seller)->whereNotIn('servers.id', Sold::query()->whereKey($wishes->modelKeys())->whereNotNull('server_id')->select('server_id'))->when($without !== null, fn (Builder $some) => $some->whereKeyNot($without))->setEagerLoads([])->get(['id', 'memory', 'cpu', 'disk', 'database_limit', 'backup_limit', 'allocation_limit']) as $server) {
            foreach (self::size($server) as $what => $much) {
                $all[$what] += $much;
            }
            $all['servers']++;
        }

        return $all;
    }

    /** @return Builder<Server> */
    public static function servers(Seller $seller): Builder
    {
        return Server::query()->whereIn('servers.id', Sold::query()->where('seller_id', $seller->id)->where('status', '!=', Sold::CLEARING)->whereNotNull('server_id')->select('server_id'));
    }

    /** The first port belongs to the server itself and takes nothing. @return array<string, int> */
    public static function size(Server $server): array
    {
        return ['memory' => max(0, (int) $server->memory), 'cpu' => max(0, (int) $server->cpu), 'disk' => max(0, (int) $server->disk), 'ports' => max(0, (int) $server->allocation_limit - 1), 'databases' => (int) $server->database_limit, 'backups' => (int) $server->backup_limit];
    }

    /** Is there room for this beside the rest? Only what grows is asked, so whoever is over a smaller share can still make things smaller. @param array<string, int> $size @param array<string, int>|null $before */
    public static function fits(Seller $seller, array $size, ?array $before = null, ?int $server = null): void
    {
        $others = self::of($seller, $server);
        $wish = $size + ['servers' => $before === null ? 1 : 0];
        foreach (Seller::AMOUNTS as $what) {
            $limit = $seller->limit($what);
            if ($limit === null || $wish[$what] <= ($before[$what] ?? 0)) {
                continue;
            }
            $short = $others[$what] + $wish[$what] - $limit;
            $short > 0 && throw new Refused("short_$what", ['missing' => Words::much($what, $short)]);
        }
    }
}
