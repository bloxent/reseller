<?php

// On a real panel with a real database and a real node: a customer, a server from the first press to its end. Called by run.sh. The server that is
// named only shows which egg and which node to use; nothing is done to it. Everything made here is called reselx- and is taken away again.
declare(strict_types=1);

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Reseller\Count;
use Reseller\Customers;
use Reseller\Host;
use Reseller\Maker;
use Reseller\Page;
use Reseller\Person;
use Reseller\Refused;
use Reseller\Seller;
use Reseller\Servers;
use Reseller\Sold;

require '/app/vendor/autoload.php';
(require '/app/bootstrap/app.php')->make(Kernel::class)->bootstrap();
in_array(config('mail.default'), ['log', 'array', 'null'], true) || config('mail.mailers.smtp.host') === 'catcher' || exit("did not run: this panel sends real letters\n");
config(['mail.default' => 'array', 'queue.default' => 'sync']);
$like = Server::query()->with('egg.variables')->where('uuidShort', $argv[1] ?? '')->firstOrFail();
$asked = $wrong = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    $want === $got || ++$wrong && print("WRONG $what: want ".json_encode($want).', got '.json_encode($got)."\n");
};
$word = function (callable $do): ?string {
    try {
        $do();

        return null;
    } catch (Refused $no) {
        return $no->word;
    }
};
$until = function (callable $good, int $seconds): bool {
    for ($end = time() + $seconds; time() < $end; sleep(3)) {
        if ($good()) {
            return true;
        }
    }

    return false;
};
$clean = function (): void {
    foreach (User::query()->where('email', 'like', 'reselx-%@example.test')->get() as $user) {
        Server::query()->where('owner_id', $user->id)->get()->each(fn (Server $one) => app(DeletesServers::class)->withForce()->delete($one));
        $user->delete();
    }
};
$clean();
$user = User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => 'reselx-sam', 'email' => 'reselx-sam@example.test', 'name_first' => 'Sam', 'name_last' => 'x', 'password' => Str::random(60), 'language' => 'en', 'root_admin' => false]);
$size = ['memory' => 512, 'cpu' => 50, 'disk' => 1024, 'ports' => 0, 'databases' => 0, 'backups' => 0];
try {
    $seller = Host::give($user, null, ['limits' => ['memory' => 1024, 'cpu' => 100, 'disk' => 2048, 'servers' => 2, 'ports' => 0, 'databases' => 0, 'backups' => 0], 'eggs' => [$like->egg_id], 'nodes' => [$like->node_id], 'sender' => null]);
    Customers::invite($seller, $user, ['email' => 'reselx-cara@example.test', 'first' => 'Cara', 'last' => 'x', 'language' => 'ar']);
    $invited = User::query()->where('email', 'reselx-cara@example.test')->firstOrFail();
    event(new PasswordReset($invited));
    $person = Person::query()->where('user_id', $invited->id)->firstOrFail();
    $image = array_values((array) $like->egg->docker_images)[0];
    $fields = $like->egg->variables->where('user_viewable', true)->mapWithKeys(fn ($one): array => [$one->env_variable => (string) $one->default_value])->all();
    $sold = Servers::make($seller, $user, ['press' => bin2hex(random_bytes(16)), 'person' => $person->user_id, 'egg' => $like->egg_id, 'plan' => null, 'name' => 'reselx one', 'size' => $size, 'image' => $image, 'fields' => $fields]);
    $is('it is installed', true, $until(function () use ($sold): bool {
        Maker::step($sold->id);

        return in_array($sold->refresh()->status, [Sold::READY, Sold::FAILED], true);
    }, 1200));
    $is('and ready', [Sold::READY, null], [$sold->status, $sold->problem]);
    $server = $sold->server;
    $is('the node has it, and it is not held', false, Daemon::server($server)->details()['is_suspended'] ?? null);
    $is('counted', [512, 1], [Count::of($seller)['memory'], Count::of($seller)['servers']]);
    $is('too much', 'short_memory', $word(fn () => Servers::change($seller, $user, $sold->id, ['name' => 'reselx one', 'before' => $size, 'size' => ['memory' => 1025] + $size])));
    Servers::change($seller, $user, $sold->id, ['name' => 'reselx two', 'before' => $size, 'size' => ['memory' => 768] + $size]);
    $is('bigger', [768, 'reselx two'], [$server->refresh()->memory, $server->name]);
    Servers::pause($seller, $user, $sold->id, 'test');
    $is('the node holds it', true, (bool) (Daemon::server($server->refresh())->details()['is_suspended'] ?? false));
    $is('the customer reads why', 'test', Page::customer($person->refresh())['paused'][0]['reason'] ?? null);
    Servers::open($seller, $user, $sold->id);
    $is('and lets it go', false, (bool) (Daemon::server($server->refresh())->details()['is_suspended'] ?? true));
    Servers::pause($seller, $user, $sold->id, 'first');
    Host::hold($seller, null, $sold->id, true);
    $is('the host keeps it paused', 'held_by_host', $word(fn () => Servers::open($seller, $user, $sold->id)));
    Host::hold($seller, null, $sold->id, false);
    Servers::open($seller, $user, $sold->id);
    $is('and lets the seller again', false, $server->refresh()->isSuspended());
    Host::state($seller, null, Seller::STOPPED, 'invoice');
    $is('all are paused with the share', true, $server->refresh()->isSuspended());
    Host::state($seller->refresh(), null, Seller::OPEN, '');
    $is('and opened with it', false, $server->refresh()->isSuspended());
    Servers::delete($seller->refresh(), $user, $sold->id, 'reselx two');
    $is('gone', [false, 0], [Server::query()->whereKey($server->id)->exists(), Count::of($seller)['servers']]);
    // MySQL's own locks: a second connection waits for the first.
    $is('one after the other', 'busy', $word(function () use ($seller): void {
        config(['database.connections.second' => config('database.connections.'.config('database.default'))]);
        $name = Reseller\Lock::name("seller-$seller->id");
        DB::connection('second')->select('select get_lock(?, 0)', [$name]);
        try {
            Reseller\Lock::seller($seller->id, fn (): bool => true);
        } finally {
            DB::connection('second')->select('select release_lock(?)', [$name]);
        }
    }));
} finally {
    $clean();
}
$is('nothing is left', [0, 0], [User::query()->where('email', 'like', 'reselx-%@example.test')->count(), Seller::query()->where('user_id', $user->id)->count()]);
echo "live: $asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
