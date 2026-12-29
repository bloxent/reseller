<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Support\Facades\Validator;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Contracts\Servers\TogglesServerSuspension;
use Pterodactyl\Contracts\Servers\UpdatesServerBuild;
use Pterodactyl\Contracts\Servers\UpdatesServerDetails;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/** What a seller does with servers. All of it only with those they made themselves. */
final class Servers
{
    private const int MB = 1024 * 1024;

    /** While we pause or open one ourselves. Whoever else does it takes the matter out of the hands of the seller. */
    public static bool $own = false;

    public static function find(Seller $seller, int $id): Sold
    {
        return Sold::query()->with('server', 'user')->where('seller_id', $seller->id)->find($id) ?? throw new Refused('server_gone');
    }

    /** @return array<string, list<string>> */
    public static function sizes(): array
    {
        $rules = ['size' => ['required', 'array:memory,cpu,disk,ports,databases,backups']];
        foreach (Seller::LEAST as $what => $least) {
            $rules["size.$what"] = ['required', 'integer', "min:$least", in_array($what, Seller::EXTRAS, true) ? 'max:100' : 'max:100000000'];
        }

        return $rules;
    }

    /** @param array<string, mixed> $asked */
    public static function make(Seller $seller, User $by, array $asked): Sold
    {
        Customers::may($seller);
        $asked = Validator::make($asked, [
            'person' => ['nullable', 'integer'], 'egg' => ['required', 'integer'], 'plan' => ['nullable', 'integer'], 'name' => ['required', 'string', 'max:60', 'regex:/[^\s]/u', 'not_regex:/[\x00-\x1f\x7f]/u'],
            'image' => ['nullable', 'string', 'max:191'], 'press' => ['required', 'string', 'regex:/^[a-f0-9]{32}$/D'], 'fields' => ['sometimes', 'array', 'max:100'], 'fields.*' => ['nullable', 'string', 'max:2000'], ...self::sizes(),
        ])->validate();
        $egg = Eggs::one($seller, (int) $asked['egg']);
        $plan = isset($asked['plan']) ? Plans::find($seller, (int) $asked['plan']) : null;
        $size = array_map(intval(...), $asked['size']);
        // What a plan says holds: a page that was open for long does not sell the old size under the new name.
        $plan === null || ($plan->size == $size && ($plan->eggs === [] || in_array($egg->id, $plan->eggs, true))) || throw new Refused('newer');
        $image = $asked['image'] ?? array_values((array) $egg->docker_images)[0] ?? throw new Refused('egg');
        in_array($image, (array) $egg->docker_images, true) || throw new Refused('changed');
        $values = Eggs::values($egg, array_map(strval(...), (array) ($asked['fields'] ?? [])));
        // Without a customer it is a server of the seller.
        $owner = isset($asked['person']) ? Customers::find($seller, (int) $asked['person'])->user : $by;
        $owner === null && throw new Refused('person_gone');

        return Lock::seller($seller->id, function () use ($seller, $by, $asked, $egg, $plan, $size, $image, $values, $owner): Sold {
            $old = Sold::query()->where('press', $asked['press'])->first();
            if ($old !== null) {
                // The same press again, after a line that broke off.
                return $old->seller_id === $seller->id ? $old : throw new Refused('changed');
            }
            Customers::may($seller->refresh());
            Count::fits($seller, $size);
            $sold = Sold::query()->create(['seller_id' => $seller->id, 'user_id' => $owner->id, 'plan_id' => $plan?->id, 'name' => trim((string) preg_replace('/\s+/u', ' ', $asked['name'])), 'status' => Sold::MAKING,
                'spec' => ['egg' => $egg->id, 'size' => $size, 'image' => $image, 'values' => $values], 'press' => $asked['press'], 'try_at' => now()->getTimestamp() + 60, 'created_at' => now()->getTimestamp(), 'changed_at' => now()->getTimestamp()]);
            Book::write($seller->id, Book::SELLER, $by, 'making', ['server' => $sold->name, 'name' => $owner->username]);
            MakeServer::dispatch($sold->id);

            return $sold;
        });
    }

    /** Away with a wish that came to nothing. */
    public static function forget(Seller $seller, int $id): void
    {
        $sold = self::find($seller, $id);
        $sold->status === Sold::FAILED || throw new Refused('server_busy');
        $sold->delete();
    }

    public static function pause(Seller $seller, User $by, int $id, string $reason): void
    {
        self::toggle($seller, $id, function (Sold $sold, Server $server) use ($seller, $by, $reason): void {
            $server->isSuspended() && throw new Refused($sold->paused_by === 'seller' ? 'changed' : 'held_by_host');
            // Written first: the moment it is closed its page says why.
            $sold->forceFill(['paused_by' => 'seller', 'reason' => trim($reason), 'paused_at' => now()->getTimestamp()])->save();
            try {
                app(TogglesServerSuspension::class)->toggle($server);
            } catch (Throwable $trouble) {
                $sold->forceFill(['paused_by' => null, 'reason' => '', 'paused_at' => null])->save();
                throw $trouble instanceof DaemonConnectionException ? new Refused('node_away') : $trouble;
            }
            Activity::event('server:reseller.pause')->actor($by)->subject($server)->property('reason', trim($reason) ?: '-')->log();
            Book::write($seller->id, Book::SELLER, $by, 'paused', ['server' => $server->name, 'reason' => trim($reason)]);
            Tell::paused($sold, $server);
        });
    }

    public static function open(Seller $seller, User $by, int $id): void
    {
        self::toggle($seller, $id, function (Sold $sold, Server $server) use ($seller, $by): void {
            $server->isSuspended() || throw new Refused('changed');
            // Whatever somebody else has closed stays closed: it may be unpaid, or abuse.
            $sold->paused_by === 'seller' || throw new Refused('held_by_host');
            try {
                app(TogglesServerSuspension::class)->toggle($server, TogglesServerSuspension::ACTION_UNSUSPEND);
            } catch (DaemonConnectionException) {
                throw new Refused('node_away');
            }
            $sold->forceFill(['paused_by' => null, 'reason' => '', 'paused_at' => null])->save();
            Activity::event('server:reseller.open')->actor($by)->subject($server)->log();
            Book::write($seller->id, Book::SELLER, $by, 'opened', ['server' => $server->name]);
            Tell::opened($sold, $server);
        });
    }

    /** @param callable(Sold, Server): void $work */
    private static function toggle(Seller $seller, int $id, callable $work): void
    {
        Customers::may($seller);
        self::find($seller, $id);
        Lock::seller($seller->id, function () use ($seller, $id, $work): void {
            $sold = self::find($seller, $id);
            $server = $sold->server ?? throw new Refused('server_gone');
            $sold->held && throw new Refused('held_by_host');
            $sold->status === Sold::READY && $sold->todo === null && in_array($server->status, [null, Server::STATUS_SUSPENDED], true) && $server->transfer === null || throw new Refused('server_busy');
            self::$own = true;
            try {
                $work($sold, $server);
            } finally {
                self::$own = false;
            }
        });
    }

    /** Another size, another name, another customer. @param array<string, mixed> $asked */
    public static function change(Seller $seller, User $by, int $id, array $asked): void
    {
        Customers::may($seller);
        $asked = Validator::make($asked, ['name' => ['required', 'string', 'max:60', 'regex:/[^\s]/u', 'not_regex:/[\x00-\x1f\x7f]/u'], 'before' => ['required', 'array:memory,cpu,disk,ports,databases,backups'], 'before.*' => ['integer'],
            'size' => ['required', 'array:memory,cpu,disk,ports,databases,backups'], 'size.*' => ['required', 'integer', 'min:0', 'max:100000000']])->validate();
        Lock::seller($seller->id, function () use ($seller, $by, $id, $asked): void {
            $sold = self::find($seller, $id);
            $server = $sold->server ?? throw new Refused('server_gone');
            $sold->status === Sold::READY && in_array($server->status, [null, Server::STATUS_SUSPENDED], true) && $server->transfer === null || throw new Refused('server_busy');
            $before = Count::size($server);
            // Somebody else was here since the page was opened.
            array_map(intval(...), $asked['before']) == $before || throw new Refused('newer');
            $wish = array_map(intval(...), $asked['size']) + $before;
            foreach (Seller::LEAST as $what => $least) {
                $wish[$what] === $before[$what] || $wish[$what] >= $least || throw new Refused("least_$what", ['least' => Words::much($what, $least)]);
                in_array($what, Seller::EXTRAS, true) && $wish[$what] > max(100, $before[$what]) && throw new Refused('changed');
            }
            if ($wish != $before) {
                // What has no limit was made so by the host.
                foreach (Seller::SIZES as $what) {
                    $before[$what] > 0 || $wish[$what] === 0 || throw new Refused('held_by_host');
                }
                Count::fits($seller, $wish, $before, $server->id);
                self::shrinks($server, $before, $wish);
                // The same lock a new server is made under: nobody takes the room on the machine between the look and the change.
                Lock::with('making', 30, function () use ($server, $before, $wish): void {
                    Place::holds($server, $before, $wish) || throw new Refused('no_room');
                    app(UpdatesServerBuild::class)->update($server, ['memory' => $wish['memory'], 'cpu' => $wish['cpu'], 'disk' => $wish['disk'], 'swap' => $server->swap, 'io' => $server->io, 'threads' => $server->threads, 'oom_disabled' => $server->oom_disabled,
                        'database_limit' => $wish['databases'], 'backup_limit' => $wish['backups'], 'allocation_limit' => 1 + $wish['ports']]);
                });
                $sold->forceFill(['plan_id' => null])->save();
                $changed = array_filter($wish, fn (int $much, string $what): bool => $much !== $before[$what], ARRAY_FILTER_USE_BOTH);
                $said = implode(', ', array_map(fn (string $what, int $much): string => "$what: ".Words::much($what, $before[$what]).' > '.Words::much($what, $much), array_keys($changed), $changed));
                Activity::event('server:reseller.size')->actor($by)->subject($server)->property('what', $said)->log();
                Book::write($seller->id, Book::SELLER, $by, 'resized', ['server' => $server->name, 'what' => $said]);
            }
            $name = trim((string) preg_replace('/\s+/u', ' ', $asked['name']));
            if ($name !== $server->name) {
                $old = $server->name;
                app(UpdatesServerDetails::class)->update($server, ['owner_id' => $server->owner_id, 'name' => $name, 'description' => (string) $server->description, 'external_id' => $server->external_id]);
                $sold->forceFill(['name' => $name])->save();
                Book::write($seller->id, Book::SELLER, $by, 'renamed', ['server' => $old, 'name' => $name]);
            }
        });
    }

    public static function delete(Seller $seller, User $by, int $id, string $name): void
    {
        Customers::may($seller);
        self::find($seller, $id);
        Lock::seller($seller->id, function () use ($seller, $by, $id, $name): void {
            $sold = self::find($seller, $id);
            $server = $sold->server ?? throw new Refused('server_gone');
            trim($name) === trim((string) $server->name) || throw new Refused('name');
            ($sold->held || ($server->isSuspended() && $sold->paused_by !== 'seller')) && throw new Refused('held_by_host');
            $sold->status === Sold::READY && $server->transfer === null || throw new Refused('server_busy');
            $owner = $sold->user;
            try {
                app(DeletesServers::class)->delete($server);
            } catch (DaemonConnectionException) {
                throw new Refused('node_away');
            }
            Book::write($seller->id, Book::SELLER, $by, 'deleted', ['server' => $server->name]);
            Tell::deleted($seller, $owner, (string) $server->name);
        });
    }

    /** @param array<string, int> $before @param array<string, int> $wish */
    private static function shrinks(Server $server, array $before, array $wish): void
    {
        if ($wish['disk'] < $before['disk']) {
            $taken = self::use($server)['disk'] ?? throw new Refused('disk_unknown');
            $taken * 1.05 > $wish['disk'] && throw new Refused('disk_full', ['taken' => Words::much('disk', $taken)]);
        }
        foreach (['databases' => $server->databases()->count(), 'backups' => $server->backups()->count(), 'ports' => $server->allocations()->count() - 1] as $what => $has) {
            $wish[$what] < $before[$what] && $has > $wish[$what] && throw new Refused("has_$what", ['count' => $has]);
        }
    }

    /** What it uses at this moment, as its node says it. Null: the node says nothing. @return array{state: string, memory: int, cpu: int, disk: int}|null */
    public static function use(Server $server): ?array
    {
        try {
            $said = Daemon::server($server)->details();
            $now = (array) ($said['utilization'] ?? []);

            return ['state' => (string) ($said['state'] ?? $now['state'] ?? 'offline'), 'memory' => (int) ceil((int) ($now['memory_bytes'] ?? 0) / self::MB), 'cpu' => (int) round((float) ($now['cpu_absolute'] ?? 0)), 'disk' => (int) ceil((int) ($now['disk_bytes'] ?? 0) / self::MB)];
        } catch (Throwable) {
            return null;
        }
    }
}
