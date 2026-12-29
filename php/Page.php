<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** What the pages show. What a seller reads never names a machine, another seller, or anybody of the host. */
final class Page
{
    /** @return array<string, mixed> */
    public static function share(Seller $seller): array
    {
        return ['limits' => array_combine(Seller::AMOUNTS, array_map($seller->limit(...), Seller::AMOUNTS)), 'taken' => Count::of($seller)];
    }

    /** @return array<string, mixed> */
    public static function seller(Seller $seller): array
    {
        return ['state' => $seller->state, 'reason' => $seller->reason, 'version' => $seller->version, 'share' => self::share($seller), 'look' => Look::show($seller), 'address' => Address::show($seller), 'main' => rtrim((string) config('app.url'), '/'),
            'eggs' => Eggs::of($seller)->map(Eggs::show(...))->values()->all(), 'plans' => Plan::query()->where('seller_id', $seller->id)->orderBy('position')->get()->map(fn (Plan $one): array => ['id' => $one->id, 'name' => $one->name, 'text' => $one->text, 'size' => $one->size, 'eggs' => $one->eggs, 'version' => $one->version])->all(),
            'servers' => self::servers($seller), 'people' => self::people($seller), 'invited' => self::invited($seller)];
    }

    /** @return list<array<string, mixed>> */
    public static function servers(Seller $seller): array
    {
        return Sold::query()->with(['server.allocation', 'server.egg', 'server.transfer', 'user'])->where('seller_id', $seller->id)->where(fn ($any) => $any->where('status', '!=', Sold::READY)->orWhereNotNull('server_id'))->orderByDesc('id')->get()->map(function (Sold $sold) use ($seller): array {
            $server = $sold->server;

            return ['id' => $sold->id, 'short' => $server?->uuidShort, 'name' => $server->name ?? $sold->name, 'person' => $sold->user_id, 'owner' => trim("{$sold->user?->name_first} {$sold->user?->name_last}") ?: $sold->user?->username, 'mine' => $sold->user_id === $seller->user_id, 'plan' => $sold->plan_id, 'egg' => $server?->egg?->name,
                'size' => $server === null ? $sold->spec['size'] : Count::size($server), 'step' => $sold->status === Sold::CLEARING ? Sold::FAILED : $sold->status, 'state' => self::state($sold, $server), 'held' => $sold->held, 'reason' => $sold->paused_by === 'seller' && ! $sold->held ? $sold->reason : '', 'since' => $sold->paused_at,
                'problem' => $sold->problem === null || $sold->status === Sold::READY ? null : Words::why($sold->problem), 'address' => self::address($server), 'made' => $sold->created_at];
        })->all();
    }

    /** open, seller (paused by the seller), host (closed by somebody else), busy. */
    public static function state(Sold $sold, ?Server $server): string
    {
        return match (true) {
            $server === null => 'busy', $sold->held && $sold->status === Sold::READY => 'host', $server->isSuspended() => $sold->paused_by === 'seller' ? 'seller' : 'host', $server->status !== null || $server->transfer !== null => 'busy', default => 'open',
        };
    }

    private static function address(?Server $server): ?string
    {
        return $server?->allocation === null ? null : ($server->allocation->ip_alias ?: $server->allocation->ip).':'.$server->allocation->port;
    }

    /** @return list<array<string, mixed>> */
    public static function people(Seller $seller): array
    {
        $many = Sold::query()->where('seller_id', $seller->id)->whereNotNull('server_id')->groupBy('user_id')->selectRaw('user_id, count(*) as many')->pluck('many', 'user_id');
        $ending = array_flip(Customers::ending($seller));

        return Person::joined($seller)->with('user')->orderByDesc('id')->get()->filter(fn (Person $one): bool => $one->user !== null)->map(fn (Person $one): array => ['id' => $one->user_id, 'name' => $one->user->username, 'full' => trim("{$one->user->name_first} {$one->user->name_last}"),
            'email' => $one->user->email, 'guest' => $one->guest, 'ends' => isset($ending[$one->user_id]), 'note' => $one->note, 'servers' => (int) ($many[$one->user_id] ?? 0), 'since' => $one->created_at])->values()->all();
    }

    /** Nothing here differs between an address that has an account and one that has none. @return list<array<string, mixed>> */
    public static function invited(Seller $seller): array
    {
        return Invitation::query()->where(['seller_id' => $seller->id, 'withdrawn' => false])->orderByDesc('id')->get()->map(fn (Invitation $one): array => ['id' => $one->id, 'full' => $one->name(), 'email' => $one->email, 'note' => $one->note, 'since' => $one->sent_at])->all();
    }

    /** The page of a customer. @return array<string, mixed> */
    public static function customer(Person $person): array
    {
        $seller = $person->seller ?? throw new Refused('person_gone');
        $look = Look::of($seller);

        return ['name' => $seller->title(), 'support' => $look['support'], 'help' => $look['help'], 'messages' => Messages::to($person),
            'paused' => Sold::query()->with('server')->where('user_id', $person->user_id)->whereNotNull('server_id')->get()->filter(fn (Sold $one): bool => $one->server?->isSuspended() ?? false)->map(fn (Sold $one): array => ['id' => $one->server->uuidShort, 'name' => $one->server->name, 'reason' => $one->paused_by === 'seller' && ! $one->held ? $one->reason : '', 'at' => $one->paused_at])->values()->all()];
    }

    /** For the administrators. @return array<string, mixed> */
    public static function host(Seller $seller): array
    {
        return ['id' => $seller->id, 'user' => ['id' => $seller->user_id, 'name' => (string) $seller->user?->username, 'email' => (string) $seller->user?->email], 'name' => $seller->title(), 'logo' => Pictures::url(Look::of($seller)['logo']), 'state' => $seller->state, 'reason' => $seller->reason, 'version' => $seller->version,
            'eggs' => $seller->eggs, 'nodes' => $seller->nodes, 'sender' => $seller->sender, 'domain' => $seller->domain, 'domain_state' => $seller->domain_state, 'source' => $seller->source, 'share' => self::share($seller), 'people' => Customers::many($seller), 'since' => $seller->created_at];
    }

    /** @return array{role: string|null, seller?: string} */
    public static function role(User $user): array
    {
        if (Seller::query()->where('user_id', $user->id)->exists()) {
            return ['role' => 'seller'];
        }

        return ['role' => Person::query()->where('user_id', $user->id)->exists() ? 'customer' : null];
    }

    /** @return array<string, int> */
    public static function counts(): array
    {
        return ['sellers' => Seller::query()->count(), 'people' => Person::query()->whereNotNull('joined_at')->count() + Invitation::query()->where('withdrawn', false)->count(), 'servers' => Sold::query()->whereNotNull('server_id')->count(), 'waiting' => DB::table('reseller_servers')->whereNotNull('todo')->count(),
            'addresses' => Options::get('approve') ? Seller::query()->whereIn('domain_state', Address::PROVED)->where('domain_ok', false)->count() : 0];
    }
}
