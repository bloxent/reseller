<?php

// What every part of the tests needs: people, machines, a node that answers as told, and a way to ask.
declare(strict_types=1);

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Reseller\Host;
use Reseller\Person;
use Reseller\Refused;
use Reseller\Seller;
use Reseller\Sold;

require __DIR__.'/base.php';

/** The node: what it answers can be changed at any time. */
$node = (object) ['dead' => false, 'asked' => [], 'disk' => 100, 'origins' => [], 'opened' => null, 'then' => null];
Http::preventStrayRequests();
Http::fake(function ($request, array $options) use ($node) {
    $path = (string) parse_url($request->url(), PHP_URL_PATH);
    if ($path === '/look-files/hello') {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $asked);
        $node->opened = $options['curl'][CURLOPT_RESOLVE][0] ?? null;

        return Http::response(Reseller\Address::answer((string) parse_url($request->url(), PHP_URL_HOST), $asked['word']));
    }
    $node->asked[] = $request->method().' '.preg_replace('/[0-9a-f-]{36}/', '*', $path);
    if (($then = $node->then) !== null) {
        $node->then = null;
        $then();
    }
    if ($node->dead) {
        return Http::response('', 502);
    }
    if ($request->method() === 'OPTIONS') {
        $origin = $request->header('Origin')[0] ?? '';

        return Http::response('', 204, ['Access-Control-Allow-Origin' => in_array($origin, $node->origins, true) ? $origin : 'http://panel.test']);
    }
    if ($request->method() === 'GET' && preg_match('~/api/servers/[0-9a-f-]{36}$~', $path) === 1) {
        return Http::response(['state' => 'running', 'is_suspended' => false, 'utilization' => ['memory_bytes' => 512 * 1048576, 'cpu_absolute' => 12.4, 'disk_bytes' => $node->disk * 1048576, 'uptime' => 1, 'network' => ['rx_bytes' => 1, 'tx_bytes' => 1]]]);
    }

    return Http::response([]);
});

$asked = $wrong = 0;
set_exception_handler(function (Throwable $trouble) use (&$asked): void {
    $here = collect($trouble->getTrace())->first(fn (array $step): bool => str_contains($step['file'] ?? '', '/tests/'));
    echo "STOPPED after $asked, at line ", $here['line'] ?? '?', ': ', $trouble::class, ' ', mb_substr($trouble->getMessage(), 0, 600), ' in ', $trouble->getFile(), ':', $trouble->getLine(), "\n";
    exit(1);
});
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what\n  want ", mb_substr((string) json_encode($want, JSON_UNESCAPED_UNICODE), 0, 700), "\n  got  ", mb_substr((string) json_encode($got, JSON_UNESCAPED_UNICODE), 0, 700), "\n";
    }
};
$word = function (callable $do): ?string {
    try {
        $do();

        return null;
    } catch (Refused $no) {
        return $no->word;
    } catch (Illuminate\Validation\ValidationException) {
        return 'invalid';
    }
};
$person = function (string $name, bool $admin = false): User {
    $user = new User;
    $user->forceFill(['uuid' => (string) Str::uuid(), 'username' => $name, 'email' => "$name@people.test", 'name_first' => $name, 'name_last' => 'x', 'password' => bcrypt('password'), 'language' => 'en', 'root_admin' => $admin])->saveQuietly();

    return $user->fresh();
};
/** Somebody accepts: the event the panel sends when a password is chosen. */
$accept = function (string $email): Person {
    $user = User::query()->where('email', $email)->firstOrFail();
    event(new PasswordReset($user));

    return Person::query()->with('user')->where('user_id', $user->id)->firstOrFail();
};
DB::table('locations')->insert(['id' => 1, 'short' => 'x', 'long' => 'x']);
foreach ([1 => 'hosts-node', 2 => 'hosts-other'] as $id => $name) {
    DB::table('nodes')->insert(['id' => $id, 'uuid' => (string) Str::uuid(), 'public' => 1, 'name' => $name, 'location_id' => 1, 'fqdn' => "n$id.host.test", 'scheme' => 'http', 'behind_proxy' => 0, 'maintenance_mode' => 0, 'memory' => 32768, 'memory_overallocate' => 0, 'disk' => 200000, 'disk_overallocate' => 0, 'upload_size' => 100, 'daemon_token_id' => Str::random(16), 'daemon_token' => encrypt(Str::random(64)), 'daemonListen' => 8080, 'daemonSFTP' => 2022, 'daemonBase' => '/x']);
    foreach (range(1, 12) as $n) {
        DB::table('allocations')->insert(['node_id' => $id, 'ip' => '10.0.0.'.$id, 'port' => 25000 + $n]);
    }
}
DB::table('nests')->insert(['id' => 1, 'uuid' => (string) Str::uuid(), 'author' => 'a@b.test', 'name' => 'n']);
foreach ([1 => 'Paper', 2 => 'Rust'] as $id => $name) {
    DB::table('eggs')->insert(['id' => $id, 'uuid' => (string) Str::uuid(), 'nest_id' => 1, 'author' => 'a@b.test', 'name' => $name, 'features' => null, 'docker_images' => '{"Java 21":"img:21","Java 17":"img:17"}', 'startup' => 'run', 'config_files' => '{}', 'config_startup' => '{}', 'config_stop' => 'stop', 'script_is_privileged' => 1, 'script_entry' => 'x', 'script_container' => 'x', 'force_outgoing_ip' => 0]);
}
DB::table('egg_variables')->insert(['egg_id' => 1, 'name' => 'Version', 'description' => 'd', 'env_variable' => 'VERSION', 'default_value' => 'latest', 'user_viewable' => 1, 'user_editable' => 1, 'rules' => 'required|string|max:20']);
DB::table('egg_variables')->insert(['egg_id' => 1, 'name' => 'Secret', 'description' => 'd', 'env_variable' => 'HOSTKEY', 'default_value' => 'hosts-secret', 'user_viewable' => 0, 'user_editable' => 0, 'rules' => 'required|string']);

$limits = ['memory' => 8192, 'cpu' => 400, 'disk' => 40960, 'servers' => 3, 'ports' => 2, 'databases' => 2, 'backups' => 4];
$size = ['memory' => 2048, 'cpu' => 100, 'disk' => 10240, 'ports' => 0, 'databases' => 1, 'backups' => 1];
$seller = fn (User $user, array $more = []): Seller => Host::give($user, null, $more + ['limits' => $limits, 'eggs' => [1], 'nodes' => [1], 'sender' => null]);
$press = fn (): string => bin2hex(random_bytes(16));
/** The node says that the installation is over. */
$installed = function (Sold $sold): Sold {
    $sold->refresh();
    Server::query()->whereKey($sold->server_id)->update(['status' => null, 'installed_at' => now()]);
    Reseller\Maker::step($sold->id);

    return $sold->refresh();
};
/** Something happens right after the next question about this table: another request at the same moment. */
$between = function (string $table, callable $do): void {
    $done = false;
    DB::listen(function ($query) use (&$done, $table, $do): void {
        if (! $done && str_starts_with($query->sql, 'select') && str_contains($query->sql, $table)) {
            $done = true;
            $do();
        }
    });
};
/** Letters that have left, and forget them. @return list<array{to: string, from: string, name: string, subject: string, html: string, text: string}> */
$letters = function (): array {
    $transport = app('mailer')->getSymfonyTransport();
    $all = $transport->messages()->map(fn ($one): array => ['to' => $one->getOriginalMessage()->getTo()[0]->getAddress(), 'from' => $one->getOriginalMessage()->getFrom()[0]->getAddress(), 'name' => $one->getOriginalMessage()->getFrom()[0]->getName(), 'subject' => (string) $one->getOriginalMessage()->getSubject(), 'html' => (string) $one->getOriginalMessage()->getHtmlBody(), 'text' => (string) $one->getOriginalMessage()->getTextBody()])->values()->all();
    $transport->flush();

    return $all;
};
$end = function () use (&$asked, &$wrong): never {
    echo basename($GLOBALS['argv'][0], '.php').": $asked asked, $wrong wrong\n";
    exit($wrong ? 1 : 0);
};
