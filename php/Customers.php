<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Users\CreatesUsers;
use Pterodactyl\Contracts\Users\DeletesUsers;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Notifications\AccountCreated;

/** The customers of a seller. Everything here asks first whether the person is one of theirs. */
final class Customers
{
    /** While an account is made: for which invitation, and so whose customer it becomes. It is theirs from its first moment, or its letter would speak for the host. */
    public static ?Invitation $making = null;

    /** And the language of its letters, if the panel does not have it. */
    private static ?string $speaks = null;

    public static function find(Seller $seller, int $user): Person
    {
        // Somebody else's customer, one who has not accepted yet and nobody at all are the same answer.
        return Person::joined($seller)->with('user')->where('user_id', $user)->first() ?? throw new Refused('person_gone');
    }

    /**
     * The answer, the list and the log are the same whether the address has an account or not: what differs happens in the queue.
     *
     * @param array{email: string, first: string, last: string, language: string, note?: string|null} $asked
     */
    public static function invite(Seller $seller, User $by, array $asked): Invitation
    {
        self::may($seller);
        self::slow($seller);
        $email = mb_strtolower(trim($asked['email']));
        $one = Lock::seller($seller->id, function () use ($seller, $by, $asked, $email): Invitation {
            // These two are in the list of the seller anyhow.
            Person::joined($seller)->whereRelation('user', 'email', $email)->exists() && throw new Refused('is_yours');
            $old = Invitation::query()->where(['seller_id' => $seller->id, 'email' => $email])->first();
            $old !== null && ! $old->withdrawn && throw new Refused('is_invited');
            self::many($seller) < (int) Options::get('people') || throw new Refused('people_full');
            $now = now()->getTimestamp();
            $one = Invitation::query()->updateOrCreate(['seller_id' => $seller->id, 'email' => $email], ['first' => trim($asked['first']), 'last' => trim($asked['last']), 'language' => Words::known($asked['language']), 'note' => trim((string) ($asked['note'] ?? '')), 'withdrawn' => false, 'work_at' => $now + 120, 'sent_at' => $now, 'created_at' => $now]);
            Book::write($seller->id, Book::SELLER, $by, 'invited', ['name' => $one->name(), 'email' => $email]);

            return $one;
        });
        self::later($one->id);

        return $one;
    }

    /** Not at once: while it runs it takes strength from the machine, more for one address than for another, and the answer to the seller would still be on its way. */
    private static function later(int $id): void
    {
        SendInvitation::dispatch($id)->delay(random_int(3, 8));
    }

    /** All a seller sees in their list. */
    public static function many(Seller $seller): int
    {
        return Person::joined($seller)->count() + Invitation::query()->where(['seller_id' => $seller->id, 'withdrawn' => false])->count();
    }

    private static function invitation(Seller $seller, int $id): Invitation
    {
        return Invitation::query()->where(['seller_id' => $seller->id, 'withdrawn' => false])->find($id) ?? throw new Refused('invitation_gone');
    }

    public static function remind(Seller $seller, User $by, int $id): void
    {
        self::may($seller);
        self::invitation($seller, $id);
        self::slow($seller);
        Lock::seller($seller->id, function () use ($seller, $by, $id): void {
            $one = self::invitation($seller, $id);
            $one->forceFill(['work_at' => now()->getTimestamp() + 120, 'sent_at' => now()->getTimestamp()])->save();
            Book::write($seller->id, Book::SELLER, $by, 'invited_again', ['name' => $one->name()]);
        });
        self::later($id);
    }

    public static function withdraw(Seller $seller, User $by, int $id): void
    {
        self::may($seller);
        Lock::seller($seller->id, function () use ($seller, $by, $id): void {
            $one = self::invitation($seller, $id);
            $one->forceFill(['withdrawn' => true, 'work_at' => now()->getTimestamp() + 120])->save();
            Book::write($seller->id, Book::SELLER, $by, 'withdrawn', ['name' => $one->name(), 'email' => $one->email]);
        });
        self::later($id);
    }

    /**
     * What an invitation comes to, in the queue. Whatever happens here is never told to the seller. That is also why it runs under a lock of the
     * invitation alone: the work is long for one address and short for another, and whoever waits for the lock of the share could measure it.
     */
    public static function carry(int $id): void
    {
        Lock::with("invitation-$id", 5, function () use ($id): void {
            $one = Invitation::query()->whereNotNull('work_at')->find($id);
            if ($one === null) {
                return;
            }
            // Withdrawn, or invited again, while we were at it: then the row says something new, and the next job does that.
            $same = Invitation::query()->whereKey($id)->where(['withdrawn' => $one->withdrawn, 'work_at' => $one->work_at]);
            if ($one->withdrawn) {
                self::undo($one) ? $same->delete() : $same->update(['work_at' => now()->getTimestamp() + 120]);

                return;
            }
            $user = ($one->user_id === null ? null : User::query()->find($one->user_id)) ?? User::query()->where('email', $one->email)->first();
            $person = $user === null ? null : Person::query()->where(['seller_id' => $one->seller_id, 'user_id' => $user->id])->first();
            if ($person?->joined_at !== null) {
                $same->delete();

                return;
            }
            if ($user === null) {
                $user = self::account($one);
            } elseif ($person !== null) {
                $person->forceFill(['invited_at' => now()->getTimestamp()])->save();
                $user->notify(new AccountCreated($user, Password::broker()->createToken($user)));
            } else {
                // Somebody with an account of their own hears that it does not work this way, and at most once a day.
                Cache::add("reseller:taken:$user->id", 1, 86_400) && $user->notify(new Letter('taken', [], '/'));
                $user = null;
            }
            $same->update(['user_id' => $user?->id, 'work_at' => null]);
        });
    }

    /**
     * What is left of a withdrawn invitation. The account and the row of the person are held meanwhile, so nobody can accept in the middle of it
     * (see joined). Whoever holds several of these rows takes them in this order: account, person, invitation.
     *
     * @return bool false: somebody is choosing a password at this moment. The panel writes it first and says so later, after it has told every node.
     *              Whoever is that far has accepted, so nothing is taken from them until it is clear.
     */
    private static function undo(Invitation $one): bool
    {
        return DB::transaction(function () use ($one): bool {
            $user = User::query()->when($one->user_id !== null, fn ($some) => $some->whereKey($one->user_id), fn ($some) => $some->where('email', $one->email))->lockForUpdate()->first();
            $person = $user === null ? null : Person::query()->where(['seller_id' => $one->seller_id, 'user_id' => $user->id])->whereNull('joined_at')->lockForUpdate()->first();
            if ($user === null || $person === null) {
                return true;
            }
            if ($person->made !== null && ! hash_equals($person->made, Person::print($user)) && $user->updated_at?->getTimestamp() > now()->getTimestamp() - 90) {
                return false;
            }
            if (self::unused($user, $person)) {
                app(DeletesUsers::class)->delete($user);
            } elseif (! $person->guest && ! Sold::query()->where('seller_id', $one->seller_id)->whereIn('server_id', self::reaches($user))->exists()) {
                // Somebody has a use for the account by now. It stays, and is no customer of this seller.
                $person->delete();
            }

            return true;
        }, 3);
    }

    /** Only an account an invitation of this seller has made, and that is still exactly as it was made: every doubt keeps it. */
    private static function unused(User $user, Person $person): bool
    {
        return $person->made !== null && hash_equals($person->made, Person::print($user)) && ! $person->guest && ! $user->root_admin && ! self::reaches($user)->exists()
            && ! Sold::query()->where('user_id', $user->id)->exists() && ! Seller::query()->where('user_id', $user->id)->exists()
            && ! DB::table('api_keys')->where('user_id', $user->id)->exists() && ! DB::table('activity_logs')->where(['actor_type' => $user->getMorphClass(), 'actor_id' => $user->id])->exists();
    }

    /**
     * Customers whose account goes with them when their seller removes them: an invitation of this seller made it, and it has no use elsewhere.
     * Why another one stays is nothing the seller is told.
     *
     * @return list<int>
     */
    public static function ending(Seller $seller): array
    {
        return Person::joined($seller)->where('guest', false)->whereNotNull('made')->whereIn('user_id', User::query()->select('id')->where('root_admin', false)->whereNull('external_id')
            ->whereNotIn('id', Seller::query()->select('user_id'))->whereNotIn('id', DB::table('servers')->select('owner_id'))
            ->whereNotIn('id', DB::table('subusers')->whereNotIn('server_id', Sold::query()->where('seller_id', $seller->id)->whereNotNull('server_id')->select('server_id'))->select('user_id')))->pluck('user_id')->map(intval(...))->all();
    }

    /** Servers this account owns or was let onto. */
    private static function reaches(User $user): Builder
    {
        return DB::table('servers')->where(fn (Builder $any) => $any->where('owner_id', $user->id)->orWhereIn('id', DB::table('subusers')->where('user_id', $user->id)->select('server_id')))->select('id');
    }

    private static function account(Invitation $one): User
    {
        self::$making = $one;
        $language = self::language($one->language);
        self::$speaks = Words::known($language) === $one->language ? null : $one->language;
        try {
            return app(CreatesUsers::class)->create(['email' => $one->email, 'username' => self::username($one->email), 'name_first' => $one->first, 'name_last' => $one->last, 'language' => $language, 'root_admin' => false]);
        } finally {
            self::$making = self::$speaks = null;
        }
    }

    /** Somebody has chosen a password or signed in: from now on the seller sees them. Where a withdrawn invitation was faster, there is nothing left to do. */
    public static function joined(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $person = Person::query()->where('user_id', $user->id)->whereNull('joined_at')->lockForUpdate()->first();
            if ($person === null) {
                return;
            }
            // By the address, too: the number of the account is written a moment after the account is made.
            $one = Invitation::query()->where('seller_id', $person->seller_id)->where(fn ($any) => $any->where('user_id', $user->id)->orWhere('email', $user->email))->first();
            $person->forceFill(['joined_at' => now()->getTimestamp(), 'created_at' => now()->getTimestamp()] + ($one === null || $one->withdrawn ? [] : ['note' => $one->note, 'guest' => false]))->save();
            $one?->delete();
            Book::write($person->seller_id, Book::SELF, null, 'joined', ['name' => $user->username]);
        }, 3);
    }

    /** The same letter once more, with a new link. */
    public static function again(Seller $seller, User $by, int $id): void
    {
        self::may($seller);
        $person = self::find($seller, $id);
        self::slow($seller);
        $user = $person->user ?? throw new Refused('person_gone');
        $user->root_admin && throw new Refused('person_admin');
        $user->notify(new AccountCreated($user, Password::broker()->createToken($user)));
        $person->forceFill(['invited_at' => now()->getTimestamp()])->save();
        Book::write($seller->id, Book::SELLER, $by, 'invited_again', ['name' => $user->username]);
    }

    public static function note(Seller $seller, int $id, string $note): void
    {
        self::find($seller, $id)->forceFill(['note' => trim($note)])->save();
    }

    /**
     * The end of a customer. The account goes only if the seller has read that it does and it still may; in every other case only the link to
     * the seller goes.
     *
     * @return bool the account is deleted
     */
    public static function remove(Seller $seller, User $by, int $id, string $name, bool $account): bool
    {
        self::may($seller);

        return Lock::seller($seller->id, fn (): bool => DB::transaction(function () use ($seller, $by, $id, $name, $account): bool {
            self::find($seller, $id);
            $user = User::query()->lockForUpdate()->find($id) ?? throw new Refused('person_gone');
            $person = Person::joined($seller)->where('user_id', $id)->lockForUpdate()->first() ?? throw new Refused('person_gone');
            trim($name) === $user->username || throw new Refused('name');
            // Only the servers of this seller are spoken of. Others are none of their business.
            Sold::query()->where(['seller_id' => $seller->id, 'user_id' => $id])->whereNotIn('status', [Sold::FAILED, Sold::CLEARING])->exists() && throw new Refused('person_servers');
            $goes = $account && in_array($id, self::ending($seller), true);
            $goes ? app(DeletesUsers::class)->delete($user) : $person->delete();
            Book::write($seller->id, Book::SELLER, $by, $goes ? 'removed' : 'parted', ['name' => $user->username]);

            return $goes;
        }, 3));
    }

    /** A new account belongs to a seller when they invited it, or when one of their customers let somebody onto a server. */
    public static function made(User $user): void
    {
        $guest = self::$making === null;
        $seller = self::$making?->seller_id ?? self::through();
        if ($seller !== null && ! $user->root_admin) {
            // The mark is written in the same breath as the account: it is never there without it, and nothing else ever sets it. The row of the
            // invitation is left alone here. It would stay locked while the panel makes the account, and the seller could time that.
            DB::table('reseller_people')->insertOrIgnore(['seller_id' => $seller, 'user_id' => $user->id, 'guest' => $guest, 'made' => $guest ? null : Person::print($user), 'note' => '', 'language' => self::$speaks, 'invited_at' => now()->getTimestamp(), 'created_at' => now()->getTimestamp()]);
        }
    }

    /** Somebody of the host now. They leave the seller, and their servers leave the share, as if the host had taken them. */
    public static function raised(User $user): void
    {
        $person = Person::query()->where('user_id', $user->id)->first();
        if ($person === null) {
            return;
        }
        $person->delete();
        Invitation::query()->where(['seller_id' => $person->seller_id, 'user_id' => $user->id])->update(['user_id' => null]);
        foreach (Sold::query()->where(['seller_id' => $person->seller_id, 'user_id' => $user->id])->where('status', '!=', Sold::CLEARING)->get() as $sold) {
            $sold->delete();
            Book::write($sold->seller_id, Book::HOST, null, 'taken', ['server' => $sold->name]);
        }
    }

    private static function through(): ?int
    {
        $server = request()->route('server');
        if ($server instanceof Server && ($seller = Sold::query()->where('server_id', $server->id)->value('seller_id')) !== null) {
            return (int) $seller;
        }
        $user = auth()->user();

        return $user instanceof User ? (Brand::shop() ?? Brand::of($user))?->id : null;
    }

    public static function may(Seller $seller): void
    {
        $seller->state === Seller::OPEN || throw new Refused('paused');
    }

    /** Letters go out from the address of the host: nobody may fill the world with them. */
    private static function slow(Seller $seller): void
    {
        RateLimiter::attempt("reseller:invite:$seller->id", 60, fn (): bool => true, 3600) || throw new Refused('slow');
    }

    private static function language(string $language): string
    {
        $all = (new User)->getAvailableLanguages();

        // The panel may know fewer languages than we do, and it writes them in its own way.
        return isset($all[$language]) ? $language : (array_find(array_keys($all), fn (string $one): bool => substr($one, 0, 2) === substr($language, 0, 2)) ?? 'en');
    }

    /** Like the panel does it for people who are let onto a server, always with an ending: a name without one would say that it was not taken. */
    private static function username(string $email): string
    {
        $base = mb_substr(trim((string) preg_replace('/[^\w.-]+/', '', (string) strstr($email, '@', true)), '_.-'), 0, 60);
        do {
            $name = ($base === '' ? 'user' : $base).Str::lower(Str::random(4));
        } while (User::query()->where('username', $name)->exists());

        return $name;
    }
}
