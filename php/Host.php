<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;

/** What the owner of the panel does with sellers: gives a share, changes it, and takes it back. */
final class Host
{
    /** @return array<string, list<mixed>> */
    private static function rules(): array
    {
        $rules = ['limits' => ['required', 'array:'.implode(',', Seller::AMOUNTS)], 'eggs' => ['required', 'array', 'min:1', 'max:1000'], 'eggs.*' => ['integer'], 'nodes' => ['present', 'array', 'max:1000'], 'nodes.*' => ['integer'], 'sender' => ['nullable', 'email:strict', 'max:191']];
        foreach (Seller::AMOUNTS as $what) {
            $rules["limits.$what"] = ['present', 'nullable', 'integer', 'min:0', 'max:1000000000'];
        }

        return $rules;
    }

    /** @param array<string, mixed> $asked @return array<string, mixed> */
    private static function read(array $asked): array
    {
        $asked = Validator::make($asked, self::rules())->validate();
        $eggs = array_values(array_unique(array_map(intval(...), $asked['eggs'])));
        $nodes = array_values(array_unique(array_map(intval(...), $asked['nodes'])));
        Egg::query()->whereIn('id', $eggs)->count() === count($eggs) && Node::query()->whereIn('id', $nodes)->count() === count($nodes) || throw new Refused('changed');

        return ['limits' => array_map(fn (mixed $one): ?int => $one === null ? null : (int) $one, $asked['limits']), 'eggs' => $eggs, 'nodes' => $nodes, 'sender' => ($asked['sender'] ?? null) ?: null];
    }

    /** @param array<string, mixed> $asked */
    public static function give(User $to, ?User $by, array $asked, ?string $source = null): Seller
    {
        $new = self::read($asked);
        // An administrator sees everything, and would never be served at an address of their own.
        $to->root_admin && throw new Refused('admin');
        Person::query()->where('user_id', $to->id)->exists() && throw new Refused('is_customer');

        return Lock::with("give-$to->id", 10, function () use ($to, $by, $new, $source): Seller {
            Seller::query()->where('user_id', $to->id)->exists() && throw new Refused('is_seller');
            $seller = Seller::query()->create($new + ['user_id' => $to->id, 'state' => Seller::OPEN, 'look' => [], 'source' => $source, 'created_at' => now()->getTimestamp()])->refresh();
            Book::write($seller->id, Book::HOST, $by, 'given');
            $by === null || Activity::event('user:reseller.give')->actor($by)->subject($to)->log();
            Tell::share($seller);

            return $seller;
        });
    }

    /** @param array<string, mixed> $asked */
    public static function change(Seller $seller, ?User $by, array $asked, ?int $version): void
    {
        $new = self::read($asked);
        Lock::seller($seller->id, function () use ($seller, $by, $new, $version): void {
            $seller->refresh();
            $old = $seller->only('limits', 'eggs', 'nodes');
            $seller->put($new, $version);
            if ($old != $seller->only('limits', 'eggs', 'nodes')) {
                Book::write($seller->id, Book::HOST, $by, 'share');
                Tell::share($seller);
            }
        });
    }

    /** open, paused or stopped. With "stopped" the servers are paused one by one, also those whose node is away at the moment. */
    public static function state(Seller $seller, ?User $by, string $state, string $reason): void
    {
        in_array($state, [Seller::OPEN, Seller::PAUSED, Seller::STOPPED], true) || throw new Refused('changed');
        Lock::seller($seller->id, function () use ($seller, $by, $state, $reason): void {
            $seller->refresh();
            if ($seller->state === $state) {
                return;
            }
            DB::transaction(function () use ($seller, $state, $reason): void {
                $was = $seller->state;
                $seller->put(['state' => $state, 'reason' => $state === Seller::OPEN ? '' : mb_substr(trim($reason), 0, 300)]);
                $now = now()->getTimestamp();
                if ($state === Seller::STOPPED) {
                    // What the seller has paused stays theirs, and what the host has paused by hand is not opened later.
                    foreach (Sold::query()->with('server')->where('seller_id', $seller->id)->whereNotIn('status', [Sold::FAILED, Sold::CLEARING])->get() as $sold) {
                        if ($sold->paused_by === null && ! ($sold->server?->isSuspended() ?? false)) {
                            $sold->forceFill(['paused_by' => 'host', 'paused_at' => $now, 'reason' => '', 'todo' => 'pause', 'tries' => 0, 'try_at' => $now])->save();
                        }
                    }
                } elseif ($was === Seller::STOPPED) {
                    Sold::query()->where(['seller_id' => $seller->id, 'paused_by' => 'host', 'held' => false])->update(['paused_by' => null, 'paused_at' => null, 'todo' => 'open', 'tries' => 0, 'try_at' => $now]);
                }
            });
            Book::write($seller->id, Book::HOST, $by, "state_$state", ['reason' => $seller->reason]);
            Tell::held($seller);
            Sold::query()->where('seller_id', $seller->id)->whereNotNull('todo')->pluck('id')->each(fn (int $id) => MakeServer::dispatch($id));
        });
    }

    /**
     * One server that stays paused until the host says otherwise. It goes over a pause of the seller, which is there again afterwards, and over
     * the opening of the whole share.
     */
    public static function hold(Seller $seller, ?User $by, int $id, bool $on): void
    {
        $told = Lock::seller($seller->id, function () use ($seller, $by, $id, $on): bool {
            $seller->refresh();
            $sold = Servers::find($seller, $id);
            in_array($sold->status, [Sold::FAILED, Sold::CLEARING], true) && throw new Refused('server_gone');
            if ($sold->held === $on) {
                return false;
            }
            $now = now()->getTimestamp();
            $new = ['held' => $on];
            // An opening that is still on its way to the node counts as open.
            if ($on && $sold->paused_by === null && (! ($sold->server?->isSuspended() ?? false) || $sold->todo === 'open')) {
                $new += ['paused_by' => 'host', 'paused_at' => $now, 'todo' => 'pause', 'tries' => 0, 'try_at' => $now];
            }
            if (! $on && $sold->paused_by === 'host' && $seller->state !== Seller::STOPPED) {
                $new += ['paused_by' => null, 'paused_at' => null, 'todo' => 'open', 'tries' => 0, 'try_at' => $now];
            }
            $sold->forceFill($new)->save();
            Book::write($seller->id, Book::HOST, $by, $on ? 'held' : 'let_go', ['server' => $name = (string) ($sold->server->name ?? $sold->name)]);
            // Said only as it is: with the share stopped, or closed by hand in the panel, it is not open yet.
            $kind = match (true) {
                $on => 'kept', $sold->paused_by === 'seller' => 'yours', $sold->todo === 'open' => 'let', default => null,
            };
            $kind === null || Tell::one($seller, $kind, $name);

            return $sold->todo !== null;
        });
        $told && MakeServer::dispatch($id);
    }

    /**
     * The end of a share. Servers and accounts stay as they are and belong to the host from now on: their people see the host's name again.
     */
    public static function end(Seller $seller, ?User $by): void
    {
        Lock::seller($seller->id, function () use ($seller, $by): void {
            Sold::query()->where('seller_id', $seller->id)->whereIn('status', [Sold::MAKING, Sold::INSTALLING, Sold::CLEARING])->exists() && throw new Refused('still_making');
            Sold::query()->where('seller_id', $seller->id)->whereNotNull('todo')->exists() && throw new Refused('still_making');
            self::forget($seller);
            $by === null || $seller->user === null || Activity::event('user:reseller.end')->actor($by)->subject($seller->user)->log();
        });
    }

    public static function forget(Seller $seller): void
    {
        DB::transaction(function () use ($seller): void {
            // Persons before invitations, as everywhere (see Customers::undo).
            foreach (['people', 'invitations', 'servers', 'plans', 'pictures', 'messages', 'log'] as $table) {
                DB::table("reseller_$table")->where('seller_id', $seller->id)->delete();
            }
            $seller->delete();
        });
    }
}
