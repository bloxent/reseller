<?php

// What must not happen, also when two things happen at once or somebody means ill. Each of these was possible once.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Reseller\Address;
use Reseller\Book;
use Reseller\Brand;
use Reseller\Count;
use Reseller\Customers;
use Reseller\Dns;
use Reseller\Host;
use Reseller\Maker;
use Reseller\MakeServer;
use Reseller\Messages;
use Reseller\Options;
use Reseller\Page;
use Reseller\Person;
use Reseller\Seller;
use Reseller\Servers;
use Reseller\Sold;

require __DIR__.'/tools.php';
[$sam, $tom, $root] = [$person('sam'), $person('tom'), $person('root', true)];
[$a, $b] = [$seller($sam), $seller($tom)];
$ask = fn (string $email): array => ['email' => $email, 'first' => 'Cara', 'last' => 'C', 'language' => 'en', 'note' => ''];
Customers::invite($a, $sam, $ask('cara@c.test'));
$cara = $accept('cara@c.test');
$wish = fn (array $more = []): array => $more + ['press' => $press(), 'person' => $cara->user_id, 'egg' => 1, 'plan' => null, 'name' => 'Alpha', 'size' => $size, 'image' => 'img:21', 'fields' => ['VERSION' => '1.21']];

// A wish becomes a server while the share is counted
$real = Queue::getFacadeRoot();
Queue::fake();
$sold = Servers::make($a, $sam, $wish());
Queue::swap($real);
$is('a wish holds its place', [1, 2048], [Count::of($a)['servers'], Count::of($a)['memory']]);
$between('"servers"', function () use ($sold, $cara): void {
    $id = DB::table('servers')->insertGetId(['uuid' => $u = (string) Illuminate\Support\Str::uuid(), 'uuidShort' => substr($u, 0, 8), 'node_id' => 1, 'name' => 'Alpha', 'description' => '', 'owner_id' => $cara->user_id, 'memory' => 2048, 'swap' => 0, 'disk' => 10240, 'io' => 500, 'cpu' => 100, 'egg_id' => 1, 'nest_id' => 1, 'startup' => 'x', 'image' => 'img:21', 'allocation_id' => 1, 'database_limit' => 1, 'backup_limit' => 1, 'allocation_limit' => 1]);
    DB::table('allocations')->where('id', 1)->update(['server_id' => $id]);
    DB::table('reseller_servers')->where('id', $sold->id)->update(['server_id' => $id, 'server_uuid' => $u, 'status' => Sold::READY]);
});
$during = Count::of($a);
$is('counted once, whichever it is at that moment', [1, 2048, 1], [$during['servers'], $during['memory'], Count::of($a)['servers']]);
$sold->refresh();

// Another size: looked and changed under the lock a new server is made under
$held = [];
Server::updating(function (Server $server) use (&$held, &$locks): void {
    $server->isDirty('memory') && $held = $locks;
});
Servers::change($a, $sam, $sold->id, ['name' => 'Alpha', 'before' => $size, 'size' => ['memory' => 3072] + $size]);
$is('changed while nobody else can take the room', [3072, true], [(int) $sold->server()->first()->memory, in_array('making', $held, true)]);

// Letters by pressing a button
$letters();
foreach (range(1, 6) as $n) {
    Servers::pause($a, $sam, $sold->id, '');
    Servers::open($a, $sam, $sold->id);
}
$is('twelve presses are six letters', 6, count(array_filter($letters(), fn (array $one): bool => $one['to'] === 'cara@c.test')));
foreach (range(1, 10) as $n) {
    Messages::drop($a, Messages::send($a, $sam, ['title' => "n$n", 'text' => 'x', 'letter' => false, 'press' => $press()]));
}
$is('a deleted message was sent all the same', 'messages_full', $word(fn () => Messages::send($a, $sam, ['title' => 'x', 'text' => 'x', 'letter' => false, 'press' => $press()])));
$is('and it is the share of this seller only', 'nobody', $word(fn () => Messages::send($b, $tom, ['title' => 'x', 'text' => 'x', 'letter' => false, 'press' => $press()])));

// The node reports that something is over, and the panel takes that for "nothing is paused"
$machine = DB::table('nodes')->where('id', 1)->first();
$report = function (string $path, array $data) use ($machine): int {
    $request = Request::create("http://panel.test/api/remote$path", 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer $machine->daemon_token_id.".decrypt($machine->daemon_token)], json_encode($data));
    $status = app(Kernel::class)->handle($request)->getStatusCode();
    // Whatever is done after that is no word of the node.
    app()->instance('request', Request::create('http://panel.test/'));

    return $status;
};
$server = $sold->server()->first();
$backup = (string) Str::uuid();
DB::table('backups')->insert(['uuid' => $backup, 'server_id' => $server->id, 'name' => 'b', 'ignored_files' => '[]', 'disk' => 'wings', 'is_successful' => true, 'completed_at' => now()]);
$reports = ['a backup is back' => fn (): int => $report("/backups/$backup/restore", ['successful' => true]), 'installed anew' => function () use ($report, $server): int {
    // An administrator lets it be installed anew, also while it is paused.
    Server::query()->findOrFail($server->id)->update(['status' => Server::STATUS_INSTALLING]);

    return $report("/servers/$server->uuid/install", ['successful' => true, 'reinstall' => true]);
}];
$pauses = [
    'of the host' => [fn () => Host::hold($a->refresh(), $root, $sold->id, true), fn () => Host::hold($a->refresh(), $root, $sold->id, false), ['host', true, '']],
    'of the seller' => [fn () => Servers::pause($a->refresh(), $sam, $sold->id, 'Not paid'), fn () => Servers::open($a->refresh(), $sam, $sold->id), ['seller', false, 'Not paid']],
    'of the whole share' => [fn () => Host::state($a->refresh(), $root, Seller::STOPPED, ''), fn () => Host::state($a->refresh(), $root, Seller::OPEN, ''), ['host', false, '']],
];
foreach ($reports as $what => $says) {
    foreach ($pauses as $whose => [$on, $off, $row]) {
        $on();
        $status = $says();
        $sold->refresh();
        $is("$what: a pause $whose stands", [204, true, $row, null], [$status, $server->fresh()->isSuspended(), [$sold->paused_by, $sold->held, $sold->reason], $sold->todo]);
        $off();
        $is("$what: and ends as ever", [false, null], [$server->fresh()->isSuspended(), $sold->refresh()->paused_by]);
    }
}
$node->dead = true;
Queue::fake();
Host::hold($a->refresh(), $root, $sold->id, true);
Queue::swap($real);
$node->dead = false;
Maker::step($sold->id);
Queue::fake();
$reports['a backup is back']();
$sold->refresh();
$is('it is work for the queue, and the clock knows of it', ['pause', 0, true, 1], [$sold->todo, (int) $sold->tries, $sold->try_at !== null && $sold->try_at <= now()->getTimestamp(), Queue::pushed(MakeServer::class)->count()]);
Queue::swap($real);
Maker::step($sold->id);

// The host changes their mind while the node is still being told the opposite
foreach (['the node answers' => false, 'the node is away' => true] as $what => $dead) {
    Queue::fake();
    Host::hold($a->refresh(), $root, $sold->id, false);
    $node->dead = $dead;
    $node->then = fn () => Host::hold(Seller::query()->findOrFail($a->id), $root, $sold->id, true);
    Maker::step($sold->id);
    $node->dead = false;
    $sold->refresh();
    $is("paused again, and $what: the last word stands", ['pause', 0, true], [$sold->todo, (int) $sold->tries, $sold->try_at <= now()->getTimestamp()]);
    Queue::swap($real);
    Maker::step($sold->id);
    $is('and is done', [true, null], [$server->fresh()->isSuspended(), $sold->refresh()->todo]);
}
Host::hold($a->refresh(), $root, $sold->id, false);

// A customer is removed: when the account goes with them, and when only the link to the seller goes
$old = $person('old');
$stray = fn (User $owner): int => DB::table('servers')->insertGetId(['uuid' => $u = (string) Str::uuid(), 'uuidShort' => substr($u, 0, 8), 'node_id' => 2, 'name' => 'stray', 'description' => '', 'owner_id' => $owner->id, 'memory' => 1, 'swap' => 0, 'disk' => 1, 'io' => 500, 'cpu' => 1, 'egg_id' => 1, 'nest_id' => 1, 'startup' => 'x', 'image' => 'x', 'allocation_id' => 24]);
$let = fn (User $u, int $on) => DB::table('subusers')->insert(['user_id' => $u->id, 'server_id' => $on, 'permissions' => '[]']);
$cases = [
    'invited here, signed in and used' => [fn (User $u) => DB::table('activity_logs')->insert(['event' => 'auth:success', 'ip' => '127.0.0.1', 'actor_type' => $u->getMorphClass(), 'actor_id' => $u->id, 'properties' => '{}']), true],
    'let onto a server of this seller' => [fn (User $u) => $let($u, $server->id), true],
    'a guest' => [fn (User $u) => Person::query()->where('user_id', $u->id)->update(['guest' => true]), false],
    'an account nobody here has made' => [fn (User $u) => Person::query()->where('user_id', $u->id)->update(['made' => null]), false],
    'owns a server elsewhere' => [fn (User $u) => $stray($u), false],
    'let onto a server elsewhere' => [fn (User $u) => $let($u, $stray($old)), false],
    'an administrator' => [fn (User $u) => $u->forceFill(['root_admin' => true])->saveQuietly(), false],
    'sells servers' => [fn (User $u) => DB::table('reseller_sellers')->insert(['user_id' => $u->id, 'limits' => '{}', 'eggs' => '[]', 'nodes' => '[]', 'look' => '{}', 'created_at' => 1]), false],
    'the host has connected it with something of theirs' => [fn (User $u) => $u->forceFill(['external_id' => 'billing-7'])->saveQuietly(), false],
];
foreach ($cases as $what => [$then, $goes]) {
    Customers::invite($a->refresh(), $sam, $ask('part@c.test'));
    $one = $accept('part@c.test')->user;
    $then($one);
    $said = collect(Page::people($a))->firstWhere('id', $one->id)['ends'];
    $got = Customers::remove($a, $sam, $one->id, $one->username, true);
    $is("removed: $what", [$goes, $goes, ! $goes, false, $goes ? 'removed' : 'parted'], [$said, $got, User::query()->whereKey($one->id)->exists(), Person::query()->where('user_id', $one->id)->exists(), Book::read($a->id, false)['rows'][0]['what']]);
    Seller::query()->where('user_id', $one->id)->delete();
    DB::table('servers')->where('name', 'stray')->delete();
    DB::table('users')->where('id', $one->id)->delete();
}
Customers::invite($a, $sam, $ask('part@c.test'));
$one = $accept('part@c.test')->user;
$is('the seller has read that the account stays: it stays', [false, true, false], [Customers::remove($a, $sam, $one->id, $one->username, false), User::query()->whereKey($one->id)->exists(), Person::query()->where('user_id', $one->id)->exists()]);
$letters();

// Somebody becomes an administrator
$user = User::query()->findOrFail($cara->user_id);
$user->forceFill(['root_admin' => true])->saveQuietly();
$is('nothing is written to an administrator in the name of a seller', [null, 'person_admin'], [Brand::of($user), $word(fn () => Customers::again($a, $sam, $user->id))]);
$user->forceFill(['root_admin' => false])->saveQuietly();
$is('a customer', $a->id, Brand::of($user->fresh())?->id);
$user = $user->fresh();
$user->forceFill(['root_admin' => true])->save();
$is('and then nobody\'s customer any more, nor their server', [false, false, true, 'taken'], [Person::query()->where('user_id', $user->id)->exists(), Sold::query()->whereKey($sold->id)->exists(), Server::query()->where('owner_id', $user->id)->exists(), Book::read($a->id, false)['rows'][0]['what']]);
DB::table('reseller_people')->insert(['seller_id' => $a->id, 'user_id' => $tom->id, 'joined_at' => 1, 'created_at' => 1]);
$is('a seller is never shown the look of another', null, Brand::of($tom));

// An own address, with name servers that answer as told
$dns = fn (string $said, array $found = ['203.0.113.7'], ?callable $then = null): Dns => new readonly class($said, $found, $then) extends Dns
{
    public function __construct(private string $said, private array $found, private mixed $then)
    {
        parent::__construct();
    }

    public function text(string $host, string $text): string
    {
        $this->then === null || ($this->then)();

        return $this->said;
    }

    public function look(string $host, array $wanted): array
    {
        return ['verdict' => self::judge($this->found, $wanted), 'found' => $this->found, 'sure' => true];
    }
};
Options::save(['target' => ['203.0.113.7', '2001:db8::7']]);
Address::set($a->refresh(), $sam, 'play.shop.test', $a->version);
$look = fn (Dns $dns): array => [Address::look($a->refresh(), $dns), $a->domain_problem];
$is('not proved', ['waiting', 'text'], $look($dns('missing')));
$is('proved, but the host has to say yes', [['proved', 'approval'], null], [$look($dns('right')), $node->opened]);
$is('the yes is for the name that was read', 'newer', $word(fn () => Address::approve($a, $root, 'other.shop.test', true)));
Queue::fake();
Address::approve($a, $root, 'play.shop.test', true);
Queue::swap($real);
$held = [];
$is('open', ['ready', null], $look($dns('right', then: function () use (&$held, &$locks): void {
    $held = $locks;
})));
$is('the whole look is under a lock', ["look-$a->id"], $held);
$is('the address that was judged is opened', 'play.shop.test:443:203.0.113.7', $node->opened);
$look($dns('right', ['2001:db8::7']));
$is('also if it is not the first of the host', 'play.shop.test:443:[2001:db8::7]', $node->opened);
$look($dns('right', ['104.16.1.1']));
$is('or one of Cloudflare', 'play.shop.test:443:104.16.1.1', $node->opened);
$node->opened = null;
$is('one more beside it is not opened at all', ['way_wrong', null], [$look($dns('right', ['8.8.8.8', '104.16.1.1']))[1], $node->opened]);
$look($dns('right'));
$during = $dns('right', then: function () use ($a, $root): void {
    Address::approve(Seller::query()->findOrFail($a->id), $root, 'play.shop.test', false);
});
$look($during);
$is('the yes is taken back during a look: it stays closed', ['proved', false, null], [$a->refresh()->domain_state, $a->domain_ok, Address::seller('play.shop.test')]);
Queue::fake();
Address::approve($a, $root, 'play.shop.test', true);
Queue::swap($real);
$look($dns('right'));

// The TXT record goes away
$start = now()->getTimestamp();
$day = fn (float $n) => Carbon::setTestNow(Carbon::createFromTimestamp($start + (int) ($n * 86_400)));
$look($dns('missing'));
$look($dns('missing'));
$is('missing three times: not in use', ['lost', 'text'], $look($dns('missing')));
$day(2.9);
$look($dns('missing'));
$is('nobody else gets it yet', ['play.shop.test', 'domain_taken'], [$a->refresh()->domain, $word(fn () => Address::set($b->refresh(), $tom, 'play.shop.test', $b->version))]);
$look($dns('right'));
$is('it is back, and the days begin anew', [null, 'ready'], [$a->refresh()->domain_gone_at, $a->domain_state]);
$day(20);
foreach (range(1, 4) as $n) {
    $look($dns('unknown'));
}
$day(40);
$look($dns('unknown'));
$is('silent name servers take nothing away', ['play.shop.test', null], [$a->refresh()->domain, $a->domain_gone_at]);
$look($dns('missing'));
$day(43.1);
$look($dns('missing'));
$is('gone for days: free again', [null, false, 'domain_gone', null], [$a->refresh()->domain, $a->domain_ok, Book::read($a->id, false)['rows'][0]['what'], $word(fn () => Address::set($b->refresh(), $tom, 'play.shop.test', $b->version))]);
Carbon::setTestNow();
$end();
