<?php

// What only a real database and a real node can show: many at the same moment. Called by run.sh, with the short id of a server that shows which egg
// and which node to use. Everything made here is called reselr- and is taken away again; what is changed at the node is put back.
declare(strict_types=1);

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Contracts\Servers\ReinstallsServers;
use Pterodactyl\Contracts\Users\UpdatesUserPasswords;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Reseller\Count;
use Reseller\Customers;
use Reseller\Host;
use Reseller\Invitation;
use Reseller\Maker;
use Reseller\MakeServer;
use Reseller\Person;
use Reseller\Refused;
use Reseller\Seller;
use Reseller\Servers;
use Reseller\Sold;

require '/app/vendor/autoload.php';
(require '/app/bootstrap/app.php')->make(Kernel::class)->bootstrap();
$worker = config('queue.default');
$worker === 'sync' && exit("did not run: this panel has no queue\n");
config(['mail.default' => 'array', 'queue.default' => 'sync', 'hashing.bcrypt.rounds' => 4]);
$like = Server::query()->where('uuidShort', $argv[1] ?? '')->firstOrFail();
$asked = $wrong = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    $want === $got || ++$wrong && print("WRONG $what: want ".json_encode($want).', got '.json_encode($got)."\n");
};
$until = function (callable $good, int $seconds): bool {
    for ($end = microtime(true) + $seconds; microtime(true) < $end; usleep(500_000)) {
        if ($good()) {
            return true;
        }
    }

    return false;
};
// All at the same moment, each in a process of its own. What each one says comes back, a refusal as its word.
$together = function (array $all): array {
    $files = [];
    $start = microtime(true) + 0.15;
    foreach ($all as $key => [$late, $do]) {
        $files[$key] = $file = tempnam('/tmp', 'reselr');
        if (pcntl_fork() === 0) {
            DB::purge();
            app('redis')->purge('default');
            app('redis')->purge('cache');
            app()->forgetInstance('cache');
            app()->forgetInstance('cache.store');
            try {
                DB::select('select 1');
                usleep((int) max(0, ($start + $late - microtime(true)) * 1e6));
                $said = $do();
            } catch (Refused $no) {
                $said = "no:$no->word";
            } catch (Throwable $trouble) {
                $said = 'TROUBLE '.$trouble::class.' '.substr($trouble->getMessage(), 0, 200);
            }
            file_put_contents($file, json_encode($said));
            posix_kill(getmypid(), SIGKILL);
        }
    }
    foreach ($all as $_) {
        pcntl_wait($status);
    }

    return array_map(function (string $file): mixed {
        $said = json_decode((string) file_get_contents($file), true);
        unlink($file);

        return $said;
    }, $files);
};
$clean = function (): void {
    foreach (User::query()->where('email', 'like', 'reselr-%@example.test')->get() as $user) {
        Server::query()->where('owner_id', $user->id)->get()->each(fn (Server $one) => app(DeletesServers::class)->withForce()->delete($one));
        $user->delete();
    }
};
$clean();
$node = $like->node;
$room = $node->only('memory', 'memory_overallocate');
$ports = [];
$limits = ['memory' => 4096, 'cpu' => 400, 'disk' => 8192, 'servers' => 5, 'ports' => 0, 'databases' => 0, 'backups' => 2];
$size = ['memory' => 128, 'cpu' => 20, 'disk' => 256, 'ports' => 0, 'databases' => 0, 'backups' => 1];
$people = [];
$sellers = [];
foreach (['one', 'two'] as $who) {
    $people[$who] = User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => "reselr-$who", 'email' => "reselr-$who@example.test", 'name_first' => $who, 'name_last' => 'x', 'password' => Str::random(60), 'language' => 'en', 'root_admin' => false]);
    $sellers[$who] = Host::give($people[$who], null, ['limits' => $limits, 'eggs' => [$like->egg_id], 'nodes' => [$node->id], 'sender' => null]);
}
$ask = fn (string $name, array $size, ?string $press = null): array => ['press' => $press ?? bin2hex(random_bytes(16)), 'person' => null, 'egg' => $like->egg_id, 'plan' => null, 'name' => $name, 'size' => $size, 'image' => null, 'fields' => []];
$gone = function () use ($sellers, $people): void {
    foreach ($sellers as $who => $seller) {
        foreach (Sold::query()->where('seller_id', $seller->id)->get() as $sold) {
            $sold->server === null ? $sold->delete() : app(DeletesServers::class)->withForce()->delete($sold->server);
        }
        Sold::query()->where('seller_id', $seller->id)->delete();
    }
};
try {
    // Accepting and withdrawing at the same moment. The way of the panel itself: the same three steps its page for a new password takes.
    $what = ['customer' => 0, 'nobody' => 0];
    $seller = $sellers['one'];
    for ($n = 0; $n < 100; $n++) {
        RateLimiter::clear("reseller:invite:$seller->id");
        $email = "reselr-p$n@example.test";
        $one = Customers::invite($seller, $people['one'], ['email' => $email, 'first' => 'P', 'last' => (string) $n, 'language' => 'en']);
        $user = User::query()->where('email', $email)->firstOrFail();
        $id = $user->id;
        $token = Password::broker()->createToken($user);
        $said = $together([
            [random_int(0, 40) / 1000, fn (): string => Password::broker()->reset(['email' => $email, 'token' => $token, 'password' => 'reselr-new-word', 'password_confirmation' => 'reselr-new-word'], function (User $user, string $word): void {
                event(new PasswordReset(app(UpdatesUserPasswords::class)->update($user, $word)));
            })],
            [random_int(0, 40) / 1000, function () use ($seller, $people, $one): string {
                Customers::withdraw($seller, $people['one'], $one->id);

                return 'withdrawn';
            }],
        ]);
        $user = User::query()->where('email', $email)->first();
        $person = Person::query()->where('user_id', $user->id ?? 0)->first();
        $left = Invitation::query()->where('email', $email)->exists();
        $state = match (true) {
            $left => 'an invitation is left',
            $user === null => Person::query()->where('user_id', $id)->exists() ? 'a row without an account' : 'nobody',
            ! Hash::check('reselr-new-word', $user->password) => 'an account nobody can use',
            $person === null => 'an account nobody asked for', $person->joined_at !== null => 'customer', default => 'a customer nobody sees',
        };
        isset($what[$state]) ? $what[$state]++ : $is("pair $n", 'customer or nobody', [$state, $said]);
        foreach ($said as $word) {
            str_starts_with((string) $word, 'TROUBLE') && $is("pair $n, no trouble", '', $word);
        }
        $state === 'nobody' || Person::query()->where('user_id', $user->id)->delete();
        $user?->delete();
    }
    $is('100 pairs', 100, array_sum($what));
    echo 'accepted and withdrawn at once: '.json_encode($what)."\n";

    // The last room of a machine, and then its last port, for two sellers at the same moment.
    $made = [];
    for ($n = 0; $n < 20; $n++) {
        $byPort = $n >= 10;
        $sum = (int) Server::query()->where('node_id', $node->id)->sum('memory');
        $node->newQuery()->whereKey($node->id)->update(['memory' => $byPort ? $sum + 4096 : $sum + 128, 'memory_overallocate' => 0]);
        if ($byPort && $ports === []) {
            $ports = DB::table('allocations')->where('node_id', $node->id)->whereNull('server_id')->orderBy('id')->pluck('id')->slice(1)->values()->all();
            DB::table('allocations')->whereIn('id', $ports)->update(['server_id' => $like->id]);
        }
        $said = $together(array_map(fn (string $who): array => [0, fn (): int => Servers::make($sellers[$who], $people[$who], $ask("reselr $who", $size))->id], ['one', 'two']));
        $rows = Sold::query()->whereIn('seller_id', [$sellers['one']->id, $sellers['two']->id])->get();
        $states = $rows->map(fn (Sold $one): string => $one->server_id === null ? "$one->status $one->problem" : 'made')->sort()->values()->all();
        $made[] = $rows->firstWhere('server_id', '!=', null)?->seller_id === $sellers['one']->id;
        $is(($byPort ? 'the last port' : 'the last room')." $n", [$byPort ? 'failed no_port' : 'failed no_room', 'made'], $states);
        $is("the machine is not over its room $n", true, (int) Server::query()->where('node_id', $node->id)->sum('memory') <= (int) $node->fresh()->memory);
        $gone();
    }
    DB::table('allocations')->whereIn('id', $ports)->update(['server_id' => null]);
    $ports = [];
    $node->newQuery()->whereKey($node->id)->update($room);
    echo 'the last room went to the first seller '.count(array_filter($made)).' times of '.count($made)."\n";

    // One seller, twice at the same moment.
    $press = bin2hex(random_bytes(16));
    $said = $together(array_fill(0, 4, [0, fn (): int => Servers::make($seller, $people['one'], $ask('reselr press', $size, $press))->id]));
    $is('one press, sent four times, is one server', [1, 1], [count(array_unique($said)), Sold::query()->where('seller_id', $seller->id)->count()]);
    $is('and one at the node', 1, Server::query()->where('owner_id', $people['one']->id)->count());
    $sold = Sold::query()->where('seller_id', $seller->id)->firstOrFail();
    $is('it is installed', true, $until(function () use ($sold): bool {
        Maker::step($sold->id);

        return $sold->refresh()->status === Sold::READY;
    }, 120));
    for ($n = 0; $n < 5; $n++) {
        $was = Count::of($seller->refresh())['memory'];
        Host::change($seller, null, ['limits' => ['memory' => $was + 256] + $limits, 'eggs' => [$like->egg_id], 'nodes' => [$node->id], 'sender' => null], null);
        $now = ['memory' => $sold->server->refresh()->memory] + $size;
        $said = $together([
            [0, fn () => Servers::change($seller, $people['one'], $sold->id, ['name' => 'reselr press', 'before' => $now, 'size' => ['memory' => $now['memory'] + 256] + $size])],
            [0, fn (): int => Servers::make($seller, $people['one'], $ask("reselr beside $n", ['memory' => 256] + $size))->id],
        ]);
        $is("bigger and another one at once $n: one of them", 1, count(array_filter($said, fn (mixed $one): bool => $one === 'no:short_memory')));
        $is("never more than the share $n", $was + 256, Count::of($seller->refresh())['memory']);
        Sold::query()->where('seller_id', $seller->id)->whereKeyNot($sold->id)->get()->each(fn (Sold $one) => app(DeletesServers::class)->withForce()->delete($one->server));
    }

    // The host's word, faster than the node: what was said last is what the node does. With the queue of the panel.
    $held = fn (): array => [(bool) $sold->refresh()->held, $sold->todo, $sold->server->refresh()->isSuspended(), (bool) (Daemon::server($sold->server)->details()['is_suspended'] ?? false)];
    config(['queue.default' => $worker]);
    foreach ([[true, false, true], [false, true, false], [true, false, true, false, true], [false, true, false, true, false]] as $words) {
        foreach ($words as $word) {
            Host::hold($seller->refresh(), null, $sold->id, $word);
        }
        $is('the last word stands '.json_encode($words), true, $until(fn (): bool => $held() === [$word, null, $word, $word], 45));
        $held() === [$word, null, $word, $word] || print(json_encode($held())."\n");
    }
    $all = $together(array_map(fn (int $n): array => [$n / 100, function () use ($seller, $sold, $n): bool {
        Host::hold($seller, null, $sold->id, $n % 2 === 0);

        return true;
    }], range(0, 9)));
    $last = (bool) $sold->refresh()->held;
    $is('ten words at once', true, $until(fn (): bool => $held() === [$last, null, $last, $last], 60));

    // An installation anew of a paused server: the node says "done", and that opens nothing.
    Host::hold($seller->refresh(), null, $sold->id, true);
    $is('paused', true, $until(fn (): bool => $held() === [true, null, true, true], 45));
    app(ReinstallsServers::class)->reinstall($sold->server->refresh());
    $is('it is installed anew', false, $sold->server->refresh()->isSuspended());
    $from = microtime(true);
    $is('and is paused again', true, $until(fn (): bool => $held() === [true, null, true, true] && $sold->server->installed_at !== null, 90));
    echo 'paused again after an installation anew: '.round(microtime(true) - $from, 1)." s\n";
    Host::hold($seller->refresh(), null, $sold->id, false);
    $is('and open again', true, $until(fn (): bool => $held() === [false, null, false, false], 45));
    config(['queue.default' => 'sync']);

    // Removing: the account goes only when it was said, and only when nothing else hangs on it.
    foreach ([['goes', true, false, true], ['asked to stay', false, false, false], ['has a server of the host', true, true, false]] as $n => [$what, $yes, $server, $want]) {
        RateLimiter::clear("reseller:invite:$seller->id");
        Customers::invite($seller, $people['one'], ['email' => "reselr-r$n@example.test", 'first' => 'R', 'last' => 'x', 'language' => 'en']);
        $user = User::query()->where('email', "reselr-r$n@example.test")->firstOrFail();
        event(new PasswordReset(app(UpdatesUserPasswords::class)->update($user, 'reselr-new-word')));
        $server && DB::table('subusers')->insert(['user_id' => $user->id, 'server_id' => $like->id, 'permissions' => json_encode(['websocket.connect']), 'created_at' => now(), 'updated_at' => now()]);
        $is("removing: $what", [$want, ! $want, 0], [Customers::remove($seller, $people['one'], $user->id, $user->username, $yes), User::query()->whereKey($user->id)->exists(), Person::query()->where('user_id', $user->id)->count()]);
        DB::table('subusers')->where('user_id', $user->id)->delete();
    }
} finally {
    config(['queue.default' => 'sync']);
    $ports === [] || DB::table('allocations')->whereIn('id', $ports)->update(['server_id' => null]);
    $node->newQuery()->whereKey($node->id)->update($room);
    $clean();
    DB::table('failed_jobs')->where('payload', 'like', '%reselr%')->delete();
}
$is('nothing is left', [0, 0, 0], [User::query()->where('email', 'like', 'reselr-%')->count(), Seller::query()->whereIn('user_id', array_map(fn (User $one): int => $one->id, array_values($people)))->count(), Server::query()->where('name', 'like', 'reselr%')->count()]);
echo "real: $asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
