<?php

// What a seller and an administrator do, on the panel's own actions: shares, customers, servers, plans, pauses, the end.
declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Pterodactyl\Contracts\Servers\TogglesServerSuspension;
use Pterodactyl\Contracts\Subusers\CreatesSubusers;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Reseller\Book;
use Reseller\Clock;
use Reseller\Count;
use Reseller\Customers;
use Reseller\Host;
use Reseller\Invitation;
use Reseller\Maker;
use Reseller\Messages;
use Reseller\Offer;
use Reseller\Options;
use Reseller\Page;
use Reseller\Person;
use Reseller\Plans;
use Reseller\Seller;
use Reseller\SendInvitation;
use Reseller\Servers;
use Reseller\Sold;

require __DIR__.'/tools.php';
[$sam, $tom, $root, $old] = [$person('sam'), $person('tom'), $person('root', true), $person('old')];

// Shares
$is('an administrator cannot be a seller', 'admin', $word(fn () => $seller($root)));
$a = $seller($sam, ['sender' => 'letters@shop-a.test']);
$is('one share for one account', 'is_seller', $word(fn () => $seller($sam)));
$is('a share without eggs is none', 'invalid', $word(fn () => $seller($tom, ['eggs' => []])));
$is('an egg that is not there', 'changed', $word(fn () => $seller($tom, ['eggs' => [99]])));
$b = $seller($tom);
$is('the seller hears of it', ['sam@people.test', 'tom@people.test'], array_column($letters(), 'to'));
$a->put(['look' => ['name' => 'Shop A', 'support' => 'help@shop-a.test']]);
$b->put(['look' => ['name' => 'Shop B']]);

// Customers
$ask = fn (string $email): array => ['email' => $email, 'first' => 'Cara', 'last' => 'C', 'language' => 'ar', 'note' => 'VIP'];
Customers::invite($a, $sam, $ask('cara@c.test'));
[$letter] = $letters();
$is('the letter is the seller', ['cara@c.test', 'letters@shop-a.test', 'Shop A', true, true, false, false], [$letter['to'], $letter['from'], $letter['name'], str_contains($letter['html'], 'Shop A'), str_contains($letter['html'], 'dir="rtl"'), str_contains($letter['html'].$letter['text'], (string) config('app.name')), str_contains(strtolower($letter['html'].$letter['text']), 'pterodactyl')]);
$is('the name of the panel is back', false, config('app.name') === 'Shop A');
// Whether an address has an account: the seller must not be able to tell, by nothing.
$watch = function (callable $do): array {
    Options::fresh();
    $real = Queue::getFacadeRoot();
    DB::flushQueryLog();
    DB::enableQueryLog();
    Queue::fake();
    $said = $do();
    $asked = array_map(fn (array $one): string => $one['query'], DB::getQueryLog());
    DB::disableQueryLog();
    Queue::swap($real);

    return [$said, $asked];
};
$realQueue = Queue::getFacadeRoot();
/** A server of the host that has nothing to do with any share. */
$stray = fn (User $owner): int => DB::table('servers')->insertGetId(['uuid' => $u = (string) Illuminate\Support\Str::uuid(), 'uuidShort' => substr($u, 0, 8), 'node_id' => 2, 'name' => 'stray', 'description' => '', 'owner_id' => $owner->id, 'memory' => 1, 'swap' => 0, 'disk' => 1, 'io' => 500, 'cpu' => 1, 'egg_id' => 1, 'nest_id' => 1, 'startup' => 'x', 'image' => 'x', 'allocation_id' => 24, 'skip_scripts' => 0, 'oom_disabled' => 0]);
/** Away with somebody the tests made, and all that is theirs. */
$drop = function (User $user): void {
    DB::table('servers')->where('name', 'stray')->delete();
    DB::table('reseller_people')->where('user_id', $user->id)->delete();
    DB::table('users')->where('id', $user->id)->delete();
};
$plain = fn (array $rows): array => array_map(fn (array $one): array => array_diff_key($one, ['id' => 0, 'email' => 0]), $rows);
[$one, $first] = $watch(fn () => Customers::invite($a, $sam, $ask('old@people.test')));
[$two, $second] = $watch(fn () => Customers::invite($a, $sam, $ask('new@c.test')));
$is('the same questions to the database, so the same time', [true, true], [$first === $second, count($first) > 3]);
$is('and none of them about accounts of others', [], array_values(array_filter($first, fn (string $one): bool => str_contains($one, 'from "users"') && ! str_contains($one, 'reseller_people'))));
$letters();
Customers::carry($one->id);
[$letter] = $all = $letters();
$is('the owner of the address hears that it does not work', [1, 'old@people.test', true, false], [count($all), $letter['to'], str_contains($letter['text'], 'there is an account with it already'), str_contains($letter['html'].$letter['text'].$letter['name'], 'Shop A')]);
$is('and becomes nothing', [null, 'old@people.test'], [Person::query()->where('user_id', $old->id)->first(), $old->fresh()->email]);
Customers::carry($two->id);
$is('the other one gets the invitation', ['new@c.test', 'Shop A'], [($l = $letters()[0])['to'], $l['name']]);
$list = Page::seller($a)['invited'];
$is('both look the same in the list', [3, true], [count($list), count(array_unique(array_map(serialize(...), $plain(array_slice($list, 0, 2))))) === 1]);
$rows = array_values(array_filter(Book::read($a->id, false)['rows'], fn (array $row): bool => in_array(((array) $row['facts'])['email'] ?? '', ['old@people.test', 'new@c.test'], true)));
$is('and in the log', [2, true], [count($rows), array_diff_key($rows[0]['facts'], ['email' => 0]) === array_diff_key($rows[1]['facts'], ['email' => 0]) && $rows[0]['what'] === $rows[1]['what']]);
$is('nobody is in the list of customers yet', [[], 0], [Page::people($a), Person::joined($a)->count()]);
$new = User::query()->where('email', 'new@c.test')->firstOrFail();
$is('a guess at the number of an account finds nothing', ['person_gone', 'person_gone', 'person_gone'], array_map(fn (callable $do): ?string => $word($do), [fn () => Customers::note($a, $new->id, 'x'), fn () => Customers::note($a, $old->id, 'x'), fn () => Messages::send($a, $sam, ['title' => 'x', 'text' => 'x', 'people' => [$new->id], 'letter' => true, 'press' => $press()])]));
$is('and nobody can be written to', 'nobody', $word(fn () => Messages::send($a, $sam, ['title' => 'x', 'text' => 'x', 'letter' => true, 'press' => $press()])));
$is('the same address twice', ['is_invited', 'is_invited'], [$word(fn () => Customers::invite($a, $sam, $ask('old@people.test'))), $word(fn () => Customers::invite($a, $sam, $ask('new@c.test')))]);
Customers::remind($a, $sam, $one->id);
Customers::remind($a, $sam, $two->id);
$is('again: the owner of an account is told once a day', ['new@c.test'], array_column($letters(), 'to'));
$is('the invitation of another', ['invitation_gone', 'invitation_gone'], [$word(fn () => Customers::remind($b, $tom, $one->id)), $word(fn () => Customers::withdraw($b, $tom, $two->id))]);
Customers::invite($b, $tom, $ask('new@c.test'));
$is('invited by a second seller: no name of either in the letter', [1, false, null], [count($all = $letters()), str_contains($all[0]['html'].$all[0]['text'], 'Shop B'), Person::query()->where('seller_id', $b->id)->first()]);
Customers::withdraw($a, $sam, $one->id);
Customers::withdraw($a, $sam, $two->id);
$is('withdrawn: the account of somebody stays, the one made for it goes', [true, false, 1], [User::query()->whereKey($old->id)->exists(), User::query()->whereKey($new->id)->exists(), count(Page::seller($a)['invited'])]);
// Withdrawing never costs anybody their account
$cases = [
    'nobody has used it' => [fn (User $u) => null, false],
    'a password was set by the host' => [fn (User $u) => $u->forceFill(['password' => bcrypt('password'), 'updated_at' => now()->subHour()])->saveQuietly(), true],
    'an administrator' => [fn (User $u) => $u->forceFill(['root_admin' => true])->saveQuietly(), true],
    'owns a server' => [fn (User $u) => $stray($u), true],
    'was let onto a server' => [function (User $u) use ($stray, $old): void {
        DB::table('subusers')->insert(['user_id' => $u->id, 'server_id' => $stray($old), 'permissions' => '[]']);
    }, true],
    'has signed in some other way' => [fn (User $u) => DB::table('activity_logs')->insert(['event' => 'auth:success', 'ip' => '127.0.0.1', 'actor_type' => $u->getMorphClass(), 'actor_id' => $u->id, 'properties' => '{}']), true],
    'has a key' => [fn (User $u) => DB::table('api_keys')->insert(['user_id' => $u->id, 'key_type' => 1, 'identifier' => Illuminate\Support\Str::random(16), 'token' => 'x', 'allowed_ips' => '[]', 'memo' => '']), true],
    'the host has given it another address' => [fn (User $u) => $u->forceFill(['email' => 'moved@c.test', 'updated_at' => now()->subHour()])->saveQuietly(), true],
    'the host has connected it with something of theirs' => [fn (User $u) => $u->forceFill(['external_id' => 'billing-7', 'updated_at' => now()->subHour()])->saveQuietly(), true],
    'sells servers' => [fn (User $u) => DB::table('reseller_sellers')->insert(['user_id' => $u->id, 'limits' => '{}', 'eggs' => '[]', 'nodes' => '[]', 'look' => '{}', 'created_at' => 1]), true],
    'the mark is missing' => [fn (User $u) => Person::query()->where('user_id', $u->id)->update(['made' => null]), true],
];
foreach ($cases as $what => [$then, $stays]) {
    $one = Customers::invite($a, $sam, $ask('case@c.test'));
    $made = User::query()->where('email', 'case@c.test')->firstOrFail();
    $then($made);
    Customers::withdraw($a, $sam, $one->id);
    $is("withdrawn: $what", [$stays, false, false], [User::query()->whereKey($made->id)->exists(), Invitation::query()->whereKey($one->id)->exists(), Person::query()->where('user_id', $made->id)->exists()]);
    Seller::query()->where('user_id', $made->id)->delete();
    $drop($made);
}
// A guest that a customer has let onto a server: invited, and withdrawn before they came
$guest = $person('guesty');
DB::table('reseller_people')->insert(['seller_id' => $a->id, 'user_id' => $guest->id, 'guest' => true, 'created_at' => 1]);
$one = Customers::invite($a, $sam, $ask('guesty@people.test'));
$is('a guest is invited, and nobody notes that we made the account', [true, null, $guest->id], [($row = Person::query()->where('user_id', $guest->id)->first())->guest, $row->made, $one->fresh()->user_id]);
Customers::withdraw($a, $sam, $one->id);
$is('withdrawn: the guest stays, as a guest', [true, true], [User::query()->whereKey($guest->id)->exists(), Person::query()->where('user_id', $guest->id)->first()?->guest]);
$drop($guest);
// Accepted and withdrawn at the same moment, in both orders
$one = Customers::invite($a, $sam, $ask('case@c.test'));
$made = User::query()->where('email', 'case@c.test')->firstOrFail();
Queue::fake();
Customers::withdraw($a, $sam, $one->id);
Queue::swap($realQueue);
$between('"reseller_invitations"', function () use ($made): void {
    $made->forceFill(['password' => bcrypt('password')])->saveQuietly();
    event(new Illuminate\Auth\Events\PasswordReset($made));
});
Customers::carry($one->id);
$is('accepted a moment before the withdrawal: a customer', [true, true, false], [User::query()->whereKey($made->id)->exists(), Person::joined($a)->where('user_id', $made->id)->exists(), Invitation::query()->whereKey($one->id)->exists()]);
$drop($made);
$one = Customers::invite($a, $sam, $ask('case@c.test'));
$made = User::query()->where('email', 'case@c.test')->firstOrFail();
Customers::withdraw($a, $sam, $one->id);
event(new Illuminate\Auth\Events\PasswordReset($made));
$is('a moment after it: nothing breaks, and nobody comes back', [false, false], [User::query()->whereKey($made->id)->exists(), Person::query()->where('user_id', $made->id)->exists()]);
// The panel writes the new password first, tells every node, and says so only then. A withdrawal in between waits.
$one = Customers::invite($a, $sam, $ask('case@c.test'));
$made = User::query()->where('email', 'case@c.test')->firstOrFail();
$made->forceFill(['password' => bcrypt('password')])->saveQuietly();
Customers::withdraw($a, $sam, $one->id);
$is('a password is being chosen: the withdrawal waits, and the seller sees nothing of it', [true, true, 0], [Person::query()->where('user_id', $made->id)->exists(), $one->fresh()->work_at > now()->getTimestamp() + 60, Page::seller($a)['invited'] === [] ? 0 : count(array_filter(Page::seller($a)['invited'], fn (array $row): bool => $row['id'] === $one->id))]);
event(new Illuminate\Auth\Events\PasswordReset($made));
$is('and they are a customer', [true, false], [Person::joined($a)->where('user_id', $made->id)->exists(), Invitation::query()->whereKey($one->id)->exists()]);
$drop($made);
// Invited again while the withdrawal is carried out
$one = Customers::invite($a, $sam, $ask('case@c.test'));
Queue::fake();
Customers::withdraw($a, $sam, $one->id);
$between('"reseller_people"', function () use ($a, $sam, $ask): void {
    Customers::invite($a, $sam, $ask('case@c.test'));
});
Customers::carry($one->id);
$left = $one->fresh();
Queue::swap($realQueue);
Customers::carry($one->id);
$is('invited again meanwhile: it holds', [false, true, true], [$left?->withdrawn, $left?->work_at !== null, User::query()->where('email', 'case@c.test')->exists()]);
$drop(User::query()->where('email', 'case@c.test')->firstOrFail());
Invitation::query()->where('email', 'case@c.test')->delete();
// What takes longer for one address than for another never holds what the seller can wait for
$held = [];
DB::listen(function ($query) use (&$held): void {
    str_contains($query->sql, 'get_lock') && $held[] = substr((string) $query->bindings[0], 22);
});
Queue::fake();
$one = Customers::invite($a, $sam, $ask('case@c.test'));
Queue::swap($realQueue);
$held = [];
Customers::carry($one->id);
$is('the queue takes the lock of the invitation only', ["invitation-$one->id"], $held);
Customers::withdraw($a, $sam, $one->id);
// Nor does it keep a row for long that the seller writes to
$levels = $tables = [];
DB::listen(function ($query) use (&$levels, &$tables): void {
    str_starts_with($query->sql, 'update "reseller_invitations"') && $levels[] = DB::transactionLevel();
    preg_match('/^(?:select|delete) .*?from "(users|reseller_people|reseller_invitations)"/', $query->sql, $found) === 1 && $tables[] = $found[1];
});
Queue::fake();
$one = Customers::invite($a, $sam, $ask('case@c.test'));
Queue::swap($realQueue);
$levels = [];
Customers::carry($one->id);
$is('the invitation is written to after the account is made, not while', [0], $levels);
Invitation::query()->whereKey($one->id)->update(['user_id' => null]);
$accept('case@c.test');
$is('somebody is faster than that: they are a customer all the same', [true, false], [Person::joined($a)->whereRelation('user', 'email', 'case@c.test')->exists(), Invitation::query()->whereKey($one->id)->exists()]);
$drop(User::query()->where('email', 'case@c.test')->firstOrFail());
Queue::fake();
$one = Customers::invite($a, $sam, $ask('case@c.test'));
Queue::swap($realQueue);
Customers::carry($one->id);
Invitation::query()->whereKey($one->id)->update(['withdrawn' => true, 'work_at' => 1]);
$tables = [];
Customers::carry($one->id);
$is('account, person, invitation: always in this order', ['users', 'reseller_people'], array_slice(array_values(array_diff($tables, ['reseller_invitations'])), 0, 2));
Queue::fake();
$one = Customers::invite($a, $sam, $ask('case@c.test'));
Queue::swap($realQueue);
Customers::carry($one->id);
Customers::withdraw($a, $sam, $one->id);
$letters();

$is('a name always has an ending, so it does not say that one was taken', 1, preg_match('/^cara[a-z0-9]{4}$/D', User::query()->where('email', 'cara@c.test')->value('username')));
$cara = $accept('cara@c.test');
$is('accepted', [1, [], 'VIP', 'joined', 'is_yours'], [count(Page::people($a)), Page::seller($a)['invited'], $cara->note, Book::read($a->id, false)['rows'][0]['what'], $word(fn () => Customers::invite($a, $sam, $ask('cara@c.test')))]);
$is('what the worker missed is told again by the clock', [true, 1], (function () use ($a, $sam, $ask): array {
    $real = Queue::getFacadeRoot();
    Queue::fake();
    $lost = Customers::invite($a, $sam, $ask('lost@c.test'));
    Invitation::query()->whereKey($lost->id)->update(['work_at' => now()->getTimestamp() - 1]);
    $waits = Clock::waits();
    Clock::run();
    $many = Queue::pushed(SendInvitation::class, fn (SendInvitation $job): bool => $job->invitation === $lost->id)->count();
    Queue::swap($real);
    Invitation::query()->whereKey($lost->id)->delete();

    return [$waits, $many - 1];
})());
$letters();
Customers::invite($b, $tom, $ask('dan@c.test'));
$is('without an own sender the letter comes from the address of the panel', [config('mail.from.address'), 'Shop B'], [($l = $letters()[0])['from'], $l['name']]);
$dan = $accept('dan@c.test');
$is('nobody reaches the customers of another', ['person_gone', 'person_gone', 'person_gone', 'person_gone'], [$word(fn () => Customers::find($a, $dan->user_id)), $word(fn () => Customers::note($a, $dan->user_id, 'x')), $word(fn () => Customers::remove($a, $sam, $dan->user_id, 'dan', true)), $word(fn () => Customers::again($a, $sam, $old->id))]);
Customers::again($a, $sam, $cara->user_id);
$is('the letter again', 1, count($letters()));

// Plans
$plan = Plans::save($a, $sam, null, ['name' => 'Small', 'text' => '', 'size' => $size, 'eggs' => [1]]);
$is('a plan of another', 'plan_gone', $word(fn () => Plans::find($b, $plan->id)));
$is('an egg that was not given', 'egg', $word(fn () => Plans::save($a, $sam, null, ['name' => 'Rust', 'size' => $size, 'eggs' => [2]])));

// Servers
$wish = fn (array $more = []): array => $more + ['press' => $press(), 'person' => $cara->user_id, 'egg' => 1, 'plan' => $plan->id, 'name' => "  Cara's  server ", 'size' => $size, 'image' => 'img:21', 'fields' => ['VERSION' => '1.21']];
$sold = Servers::make($a, $sam, $first = $wish());
$sold->refresh();
$server = $sold->server;
$is('the panel has it', [$cara->user_id, "Cara's server", 1, 2048, 1, 1, 1, 'img:21', Sold::INSTALLING], [$server->owner_id, $server->name, $server->node_id, $server->memory, $server->allocation_limit, $server->database_limit, $server->backup_limit, $server->image, $sold->status]);
$is('the fields', ['1.21', 'hosts-secret'], DB::table('server_variables')->where('server_id', $server->id)->orderBy('variable_id')->pluck('variable_value')->all());
$is('the same press is the same server', $sold->id, Servers::make($a, $sam, $first)->id);
$is('the press of another', 'changed', $word(fn () => Servers::make($b, $tom, ['person' => $dan->user_id, 'plan' => null] + $first)));
$is('for the customer of another', 'person_gone', $word(fn () => Servers::make($a, $sam, $wish(['person' => $dan->user_id]))));
$is('an egg that was not given', 'egg', $word(fn () => Servers::make($a, $sam, $wish(['egg' => 2, 'plan' => null]))));
$is('a picture that is not of the egg', 'changed', $word(fn () => Servers::make($a, $sam, $wish(['image' => 'evil:1']))));
$is('a value the egg does not take', 'field', $word(fn () => Servers::make($a, $sam, $wish(['fields' => ['VERSION' => str_repeat('x', 30)]]))));
$is('the plan with another size', 'newer', $word(fn () => Servers::make($a, $sam, $wish(['size' => ['memory' => 4096] + $size]))));
$is('no limit is not for sale', ['invalid', 'invalid', 'invalid'], array_map(fn (string $what): ?string => $word(fn () => Servers::make($a, $sam, $wish(['plan' => null, 'size' => [$what => 0] + $size]))), ['memory', 'cpu', 'disk']));
$is('and never less than nothing', 'invalid', $word(fn () => Servers::make($a, $sam, $wish(['plan' => null, 'size' => ['backups' => -5] + $size]))));
$letters();
$installed($sold);
$is('ready, and the customer hears of it', [Sold::READY, ['cara@c.test'], true], [$sold->status, array_column($l = $letters(), 'to'), str_contains($l[0]['subject'], "Cara's server")]);
$is('what is taken', ['memory' => 2048, 'cpu' => 100, 'disk' => 10240, 'servers' => 1, 'ports' => 0, 'databases' => 1, 'backups' => 1], Count::of($a));
$is('more than there is', ['short_memory', 'short_cpu', 'short_disk', 'short_ports', 'short_databases', 'short_backups'], array_map(fn (string $what, int $much): ?string => $word(fn () => Servers::make($a, $sam, $wish(['plan' => null, 'size' => [$what => $much] + $size]))), ['memory', 'cpu', 'disk', 'ports', 'databases', 'backups'], [6145, 301, 30721, 3, 2, 4]));
$is('to the last one', null, $word(fn () => Count::fits($a, ['memory' => 6144, 'cpu' => 300, 'disk' => 30720, 'ports' => 2, 'databases' => 1, 'backups' => 3])));
$own = $installed(Servers::make($a, $sam, $wish(['person' => null, 'plan' => null, 'name' => 'Mine'])));
$is('one for the seller', [$sam->id, true], [$own->server->owner_id, collect(Page::servers($a))->firstWhere('name', 'Mine')['mine']]);
$is('and no letter about it', [], $letters());

// Another size
$node->disk = 5000;
$to = fn (array $more, ?array $before = null): array => ['name' => $server->fresh()->name, 'size' => $more + Count::size($server->fresh()), 'before' => $before ?? Count::size($server->fresh())];
Servers::change($a, $sam, $sold->id, $to(['memory' => 3072, 'ports' => 1, 'backups' => 2]));
$is('bigger', [3072, 2, 2, 10240], [($s = $server->fresh())->memory, $s->allocation_limit, $s->backup_limit, $s->disk]);
$is('an old page', 'newer', $word(fn () => Servers::change($a, $sam, $sold->id, $to([], $size))));
$is('beyond the share', 'short_memory', $word(fn () => Servers::change($a, $sam, $sold->id, $to(['memory' => 7000]))));
$is('no limit by the back door', ['least_memory', 'least_cpu', 'least_disk'], array_map(fn (string $what): ?string => $word(fn () => Servers::change($a, $sam, $sold->id, $to([$what => 0]))), ['memory', 'cpu', 'disk']));
$is('smaller than what is on it', 'disk_full', $word(fn () => Servers::change($a, $sam, $sold->id, $to(['disk' => 4000]))));
$node->dead = true;
$is('nobody knows what is on it', 'disk_unknown', $word(fn () => Servers::change($a, $sam, $sold->id, $to(['disk' => 6000]))));
$node->dead = false;
Servers::change($a, $sam, $sold->id, $to(['disk' => 6000]));
$is('smaller', 6000, $server->fresh()->disk);
$is('the server of another', ['server_gone', 'server_gone', 'server_gone', 'server_gone'], array_map(fn (callable $do): ?string => $word($do), [fn () => Servers::change($b, $tom, $sold->id, $to([])), fn () => Servers::pause($b, $tom, $sold->id, ''), fn () => Servers::delete($b, $tom, $sold->id, "Cara's server"), fn () => Servers::forget($b, $sold->id)]));

// Pausing
$letters();
Servers::pause($a, $sam, $sold->id, 'Not paid <b>');
$is('paused', [true, 'seller', 'Not paid <b>'], [$server->fresh()->isSuspended(), $sold->refresh()->paused_by, $sold->reason]);
$is('the customer reads why', [true, 0], [str_contains(($l = $letters()[0])['text'], 'Not paid <b>'), substr_count($l['html'], 'Not paid <b>')]);
$is('on their page', 'Not paid <b>', Page::customer(Person::query()->where('user_id', $cara->user_id)->first())['paused'][0]['reason']);
$is('twice', 'changed', $word(fn () => Servers::pause($a, $sam, $sold->id, '')));
$node->dead = true;
$is('the node is away', 'node_away', $word(fn () => Servers::open($a, $sam, $sold->id)));
$is('nothing is lost', [true, 'seller', 'Not paid <b>'], [$server->fresh()->isSuspended(), $sold->refresh()->paused_by, $sold->reason]);
$node->dead = false;
Servers::open($a, $sam, $sold->id);
$is('open', [false, null, ''], [$server->fresh()->isSuspended(), $sold->refresh()->paused_by, $sold->reason]);
$node->dead = true;
$is('a pause that does not reach the node', ['node_away', false, null], [$word(fn () => Servers::pause($a, $sam, $sold->id, 'x')), $server->fresh()->isSuspended(), $sold->refresh()->paused_by]);
$node->dead = false;
app(TogglesServerSuspension::class)->toggle($server->fresh(), TogglesServerSuspension::ACTION_SUSPEND);
$is('what the host has paused stays paused', ['held_by_host', 'held_by_host', 'held_by_host', 'host'], [$word(fn () => Servers::open($a, $sam, $sold->id)), $word(fn () => Servers::pause($a, $sam, $sold->id, '')), $word(fn () => Servers::delete($a, $sam, $sold->id, "Cara's server")), collect(Page::servers($a))->firstWhere('id', $sold->id)['state']]);
app(TogglesServerSuspension::class)->toggle($server->fresh(), TogglesServerSuspension::ACTION_UNSUSPEND);
Servers::pause($a, $sam, $sold->id, 'again');
app(TogglesServerSuspension::class)->toggle($server->fresh(), TogglesServerSuspension::ACTION_UNSUSPEND);
$is('the host opens what the seller has paused', [null, ''], [$sold->refresh()->paused_by, $sold->reason]);

// The host keeps one paused
$letters();
$state = fn (): string => collect(Page::servers($a))->firstWhere('id', $sold->id)['state'];
$tries = fn (): array => [$word(fn () => Servers::open($a, $sam, $sold->id)), $word(fn () => Servers::pause($a, $sam, $sold->id, 'x')), $word(fn () => Servers::delete($a, $sam, $sold->id, "Cara's server"))];
Host::hold($a, $root, $sold->id, true);
$is('kept paused', [true, 'host', 'host', ['held_by_host', 'held_by_host', 'held_by_host']], [$server->fresh()->isSuspended(), $sold->refresh()->paused_by, $state(), $tries()]);
$is('the seller is told so', ['sam@people.test', true], [($l = $letters())[0]['to'] ?? null, str_contains($l[0]['text'] ?? '', 'Only they can open it again')]);
Host::state($a, $root, Seller::STOPPED, '');
Host::state($a->refresh(), $root, Seller::OPEN, '');
$a->refresh();
$is('also when the share is stopped and opened again', [true, 'host', true], [$server->fresh()->isSuspended(), $state(), $sold->refresh()->held]);
$letters();
Host::hold($a, $root, $sold->id, false);
$is('let go', [false, null, 'open', true], [$server->fresh()->isSuspended(), $sold->refresh()->paused_by, $state(), str_contains($letters()[0]['text'] ?? '', 'can be used again')]);
Servers::pause($a, $sam, $sold->id, 'Not paid');
Host::hold($a, $root, $sold->id, true);
$is('the seller paused first, and still cannot open it', ['host', '', ['held_by_host', 'held_by_host', 'held_by_host'], ''], [$state(), collect(Page::servers($a))->firstWhere('id', $sold->id)['reason'], $tries(), Page::customer(Person::query()->where('user_id', $cara->user_id)->first())['paused'][0]['reason']]);
$letters();
Host::hold($a, $root, $sold->id, false);
$is('afterwards it is the pause of the seller again', ['seller', 'Not paid', true, true], [$state(), $sold->refresh()->reason, $server->fresh()->isSuspended(), str_contains($letters()[0]['text'] ?? '', 'still paused by you')]);
Servers::open($a, $sam, $sold->id);
$node->dead = true;
Host::hold($a, $root, $sold->id, true);
$is('the node is away: the seller cannot open it all the same', ['host', 'pause', 'held_by_host'], [$state(), $sold->refresh()->todo, $word(fn () => Servers::open($a, $sam, $sold->id))]);
$node->dead = false;
Maker::step($sold->id);
$is('then the node knows', [true, null], [$server->fresh()->isSuspended(), $sold->refresh()->todo]);
app(TogglesServerSuspension::class)->toggle($server->fresh(), TogglesServerSuspension::ACTION_UNSUSPEND);
$is('opened by the host in the panel: the switch goes with it', [false, null, 'open'], [$sold->refresh()->held, $sold->paused_by, $state()]);
$is('the server of another share', 'server_gone', $word(fn () => Host::hold($b, $root, $sold->id, true)));
$a->refresh();

// The whole share is paused
Servers::pause($a, $sam, $own->id, 'mine');
Host::state($a, $root, Seller::PAUSED, 'invoice');
$a->refresh();
$is('nothing new', ['paused', 'paused', 'paused', 'paused', 'paused'], array_map(fn (callable $do): ?string => $word($do), [fn () => Servers::make($a, $sam, $wish()), fn () => Servers::pause($a, $sam, $sold->id, ''), fn () => Customers::invite($a, $sam, $ask('x@c.test')), fn () => Plans::save($a, $sam, null, ['name' => 'x', 'size' => $size, 'eggs' => []]), fn () => Messages::send($a, $sam, ['title' => 'x', 'text' => 'x', 'letter' => false, 'press' => $press()])]));
$is('but the servers go on', false, $server->fresh()->isSuspended());
$node->dead = true;
Host::state($a, $root, Seller::STOPPED, 'invoice');
$is('the node is away: still to do', ['pause', false], [$sold->refresh()->todo, $server->fresh()->isSuspended()]);
$node->dead = false;
Maker::step($sold->id);
$is('then it is done', [null, true, 'host'], [$sold->refresh()->todo, $server->fresh()->isSuspended(), $sold->paused_by]);
$is('the reason of the host is not for customers', '', Page::customer(Person::query()->where('user_id', $cara->user_id)->first())['paused'][0]['reason']);
Host::state($a->refresh(), $root, Seller::OPEN, '');
$is('open again, but not what the seller has paused', [false, true, 'seller'], [$server->fresh()->isSuspended(), $own->server->fresh()->isSuspended(), $own->refresh()->paused_by]);
$a->refresh();

// Things that break off
$node->dead = true;
$small = ['databases' => 0, 'backups' => 0] + $size;
$broken = Servers::make($a, $sam, $wish(['plan' => null, 'size' => $small]));
$broken->refresh();
$is('a node that is dead makes nothing', [true, true], [in_array($broken->status, [Sold::FAILED, Sold::CLEARING], true), $broken->problem !== null]);
$node->dead = false;
Maker::step($broken->id);
$is('and nothing stays behind', [Sold::FAILED, null, 2], [$broken->refresh()->status, $broken->server_id, Server::query()->whereIn('owner_id', [$sam->id, $cara->user_id])->count()]);
$is('the share is as before', 2, Count::of($a)['servers']);
Servers::forget($a, $broken->id);
$is('forgotten', null, Sold::query()->find($broken->id));
$late = Servers::make($a, $sam, $wish(['plan' => null, 'name' => 'Late', 'size' => $small]));
Server::query()->whereKey($late->refresh()->server_id)->update(['status' => Server::STATUS_INSTALL_FAILED]);
Maker::step($late->id);
$is('an installation that failed is cleared away', [Sold::FAILED, 'install', 2], [$late->refresh()->status, $late->problem, Count::of($a)['servers']]);

// Somebody a customer lets in
$letters();
auth()->guard('web')->setUser(User::query()->find($cara->user_id));
app(CreatesSubusers::class)->create($server->fresh(), 'guest@g.test', ['control.console', 'websocket.connect']);
$guest = User::query()->where('email', 'guest@g.test')->first();
$accept('guest@g.test');
$is('becomes a guest of the same seller', [$a->id, true], [($p = Person::query()->where('user_id', $guest?->id)->first())?->seller_id, $p?->guest]);
$is('and reads only of them', [true, 0], [count($l = $letters()) >= 1, count(array_filter($l, fn (array $one): bool => $one['name'] !== 'Shop A'))]);
auth()->guard('web')->forgetUser();

// Letters to all
Messages::send($a, $sam, ['title' => 'News', 'text' => 'We move.', 'letter' => true, 'press' => $p = $press()]);
$is('each of their customers, nobody else', ['cara@c.test', 'guest@g.test'], collect($letters())->pluck('to')->sort()->values()->all());
Messages::send($a, $sam, ['title' => 'News', 'text' => 'We move.', 'letter' => true, 'press' => $p]);
$is('the same press is the same message', [], $letters());
$is('to the customer of another', 'person_gone', $word(fn () => Messages::send($a, $sam, ['title' => 'x', 'text' => 'x', 'people' => [$dan->user_id], 'letter' => true, 'press' => $press()])));
$is('the other customer reads nothing of it', [], Page::customer($dan)['messages']);

// A smaller share
Host::change($a, $root, ['limits' => ['memory' => 1024] + $limits, 'eggs' => [1], 'nodes' => [1], 'sender' => null], null);
$a->refresh();
$is('what is there stays, and may shrink', ['short_memory', null], [$word(fn () => Servers::change($a, $sam, $sold->id, $to(['memory' => 3073]))), $word(fn () => Servers::change($a, $sam, $sold->id, $to(['memory' => 2900])))]);
$is('two administrators at once', 'newer', $word(fn () => Host::change($a, $root, ['limits' => $limits, 'eggs' => [1], 'nodes' => [1]], 1)));

// Others give a share
$pia = $person('pia');
Offer::give($pia, ['limits' => ['memory' => 1024, 'servers' => 1], 'eggs' => [1], 'nodes' => []], 'shop:1');
$is('what is not named is nothing, not everything', [1024, 0, 1], [($o = Offer::of($pia))['limits']['memory'], $o['limits']['disk'], $o['limits']['servers']]);
$is('only who gave it changes it', ['not_yours', 'not_yours'], [$word(fn () => Offer::state($sam, 'paused', 'shop:1')), $word(fn () => Offer::give($pia, ['limits' => [], 'eggs' => [1], 'nodes' => []], 'shop:2'))]);
Offer::state($pia, 'paused', 'shop:1', 'late');
$is('held', 'paused', Offer::of($pia)['state']);

// Deleting
$is('a wrong name', 'name', $word(fn () => Servers::delete($a, $sam, $sold->id, 'x')));
$is('a customer with servers', 'person_servers', $word(fn () => Customers::remove($a, $sam, $cara->user_id, $cara->user->username, true)));
Servers::delete($a, $sam, $sold->id, "Cara's server");
$is('gone', [null, null, 1], [Server::query()->find($server->id), Sold::query()->find($sold->id), Count::of($a)['servers']]);
$is('the page says that the account goes', true, collect(Page::people($a))->firstWhere('id', $cara->user_id)['ends']);
Customers::remove($a, $sam, $cara->user_id, $cara->user->username, true);
$is('the account, too', [null, null], [User::query()->find($cara->user_id), Person::query()->where('user_id', $cara->user_id)->first()]);
$is('the book', [true, true], [in_array('deleted', array_column(Book::read($a->id, false)['rows'], 'what'), true), DB::table('activity_logs')->where('event', 'server:reseller.pause')->exists()]);

// The end
$tables = [];
Host::end($a->refresh(), $root);
$is('persons before invitations here, too', true, array_search('reseller_people', $tables, true) < array_search('reseller_invitations', $tables, true));
$is('servers and accounts stay', [true, true, null, 0], [Server::query()->whereKey($own->server_id)->exists(), User::query()->whereKey($guest->id)->exists(), Seller::query()->find($a->id), Person::query()->where('seller_id', $a->id)->count()]);
event(new Pterodactyl\Events\Extensions\ExtensionRemoved('reseller'));
$is('removal leaves nothing of ours', [], array_values(array_filter(array_map(fn (array $one): string => $one['name'], Illuminate\Support\Facades\Schema::getTables()), fn (string $one): bool => str_starts_with($one, 'reseller_'))));
$is('and everything of the panel', true, Server::query()->whereKey($own->server_id)->exists());
$end();
