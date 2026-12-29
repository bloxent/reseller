<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;

/** Finds a machine and a port for a new server, on the machines this seller was given. A seller never hears the name of one. */
final readonly class Place
{
    private function __construct(public int $node, public int $port) {}

    /** @param array<string, int> $size */
    public static function find(Seller $seller, Egg $egg, array $size): self
    {
        $nodes = self::nodes($seller, $egg);
        $nodes->isEmpty() && throw new Refused('no_node');
        $room = $nodes->filter(fn (Node $node): bool => $node->getAttribute('sum_memory') + $size['memory'] <= self::memory($node) && $node->getAttribute('sum_disk') + $size['disk'] <= self::disk($node));
        $room->isEmpty() && throw new Refused('no_room');
        // The emptiest machine first.
        foreach ($room->sortBy(fn (Node $node): float => $node->getAttribute('sum_memory') / max(1, self::memory($node))) as $node) {
            $port = DB::table('allocations')->where('node_id', $node->id)->whereNull('server_id')->orderBy('port')->orderBy('id')->value('id');
            if ($port !== null) {
                return new self($node->id, (int) $port);
            }
        }
        throw new Refused('no_port');
    }

    /** @return Collection<int, Node> */
    private static function nodes(Seller $seller, Egg $egg): Collection
    {
        // Chosen by the owner; else like the panel: public ones, and only those meant for this egg.
        return Node::query()->select('nodes.*')->selectSub(Server::query()->whereColumn('node_id', 'nodes.id')->selectRaw('coalesce(sum(memory), 0)'), 'sum_memory')
            ->selectSub(Server::query()->whereColumn('node_id', 'nodes.id')->selectRaw('coalesce(sum(disk), 0)'), 'sum_disk')
            ->when($seller->nodes !== [], fn ($query) => $query->whereIn('nodes.id', $seller->nodes), fn ($query) => $query->where('nodes.public', true)->forEggTags($egg->tagSlugs())->forDeployTags([]))
            ->get()->where('maintenance_mode', false)->values()->toBase();
    }

    /** Is there room for a bigger server where it stands? @param array<string, int> $before @param array<string, int> $wish */
    public static function holds(Server $server, array $before, array $wish): bool
    {
        $node = Node::query()->findOrFail($server->node_id);
        $sum = Server::query()->where('node_id', $node->id)->whereKeyNot($server->id)->selectRaw('coalesce(sum(memory), 0) as memory, coalesce(sum(disk), 0) as disk')->toBase()->first();

        return ($wish['memory'] <= $before['memory'] || $sum->memory + $wish['memory'] <= self::memory($node)) && ($wish['disk'] <= $before['disk'] || $sum->disk + $wish['disk'] <= self::disk($node));
    }

    /** Megabytes the panel lets this machine give away; PHP_INT_MAX without a limit. */
    private static function memory(Node $node): int
    {
        return (int) $node->memory === 0 || $node->memory_overallocate < 0 ? PHP_INT_MAX : (int) floor($node->memory * (1 + $node->memory_overallocate / 100));
    }

    private static function disk(Node $node): int
    {
        return (int) $node->disk === 0 || $node->disk_overallocate < 0 ? PHP_INT_MAX : (int) floor($node->disk * (1 + $node->disk_overallocate / 100));
    }
}
