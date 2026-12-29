<?php

// Everything through the front door, with real requests: who gets in, what they are told, and what the address of a seller shows. Above all that
// one seller never reads a word of another or of the host.
declare(strict_types=1);

use Illuminate\Auth\Events\Failed;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Pterodactyl\Models\User;
use Reseller\Address;
use Reseller\Customers;
use Reseller\Host;
use Reseller\Look;
use Reseller\LookAtAddress;
use Reseller\Person;
use Reseller\Seller;
use Reseller\Servers;
use Reseller\Sold;

require __DIR__.'/tools.php';
config(['app.name' => 'HOSTNAME-INC', 'recaptcha.enabled' => false]);
// The panel lets one address ask for two new passwords a minute. Here everybody comes from the same one.
RateLimiter::for('authentication', fn (): Illuminate\Cache\RateLimiting\Limit => Illuminate\Cache\RateLimiting\Limit::none());
$ask = function (?User $who, string $method, string $path, array $data = [], string $host = 'panel.test', array $files = [], bool $page = false): array {
    app('session')->driver()->flush();
    Auth::forgetGuards();
    Auth::shouldUse('web');
    app()->forgetScopedInstances();
    $who === null || Auth::guard('web')->setUser($who->fresh());
    $scheme = $host === 'panel.test' ? 'http' : 'https';
    $head = ['HTTP_ACCEPT' => $page ? 'text/html' : 'application/json', 'HTTP_REFERER' => "$scheme://$host/", 'HTTP_ORIGIN' => "$scheme://$host"];
    $request = Request::create("$scheme://$host$path", $method, $method === 'GET' || $files !== [] ? $data : [], [], $files, $head + ($files === [] ? ['CONTENT_TYPE' => 'application/json'] : []), $method === 'GET' || $files !== [] ? null : json_encode($data));
    $answer = app(Kernel::class)->handle($request);

    $answer->getStatusCode() >= 500 && fwrite(STDERR, "$method $path: ".substr((string) $answer->getContent(), 0, 300)."\n");

    return [$answer->getStatusCode(), json_decode((string) $answer->getContent(), true), (string) $answer->getContent(), $answer];
};
$mine = '/api/client/extensions/reseller';
$admin = '/api/admin/extensions/reseller';
[$sam, $tom, $root, $old] = [$person('sam'), $person('tom'), $person('root', true), $person('old')];

// Doors
foreach (['', '/role', '/help', '/log', '/messages', '/use'] as $path) {
    $is("nobody: $path", 401, $ask(null, 'GET', $mine.$path)[0]);
}
foreach ([['GET', ''], ['GET', '/log'], ['GET', '/use?ids=1'], ['POST', '/people'], ['POST', '/servers'], ['PUT', '/look'], ['POST', '/plans'], ['PUT', '/domain'], ['POST', '/messages'], ['DELETE', '/servers/1'], ['POST', '/look/letter']] as [$method, $path]) {
    $is("no seller: $method $path", 404, $ask($old, $method, $mine.$path)[0]);
}
foreach ([['GET', ''], ['GET', '/people'], ['GET', '/addresses'], ['GET', '/extensions'], ['GET', '/sellers/1'], ['POST', '/sellers'], ['PUT', '/options'], ['DELETE', '/sellers/1']] as [$method, $path]) {
    $is("no administrator: $method $path", 403, $ask($old, $method, $admin.$path)[0]);
}

// An administrator gives two shares
$give = fn (User $to): array => ['user' => $to->id, 'limits' => $limits, 'eggs' => [1], 'nodes' => [1], 'sender' => null];
$is('given', [200, 200], [$ask($root, 'POST', "$admin/sellers", $give($sam))[0], $ask($root, 'POST', "$admin/sellers", $give($tom))[0]]);
[$a, $b] = [Seller::query()->where('user_id', $sam->id)->first(), Seller::query()->where('user_id', $tom->id)->first()];
$is('bad shares', [422, 422, 409], [$ask($root, 'POST', "$admin/sellers", ['limits' => ['memory' => -1] + $limits] + $give($old))[0], $ask($root, 'POST', "$admin/sellers", ['eggs' => []] + $give($old))[0], $ask($root, 'POST', "$admin/sellers", $give($sam))[0]]);
$is('a word and a sentence', ['is_seller', true], [($x = $ask($root, 'POST', "$admin/sellers", $give($sam)))[1]['word'], strlen($x[1]['message']) > 20]);
$is('the list of people', [true, false, false], (function () use ($ask, $root, $admin): array {
    $names = array_column($ask($root, 'GET', "$admin/people", ['what' => 'people.test'])[1]['people'], 'name');

    return [in_array('old', $names, true), in_array('sam', $names, true), in_array('root', $names, true)];
})());

// The sellers at work
$is('looks', [200, 200], [$ask($sam, 'PUT', "$mine/look", $look = ['version' => $a->version, 'name' => 'Shop A', 'colour' => '#e08a3c', 'ground' => '#2c2b45', 'support' => 'help@shop-a.test', 'help' => ''])[0], $ask($tom, 'PUT', "$mine/look", ['version' => $b->version, 'name' => 'Shop B'] + $look)[0]]);
$is('an old page', ['newer', 409], [($x = $ask($sam, 'PUT', "$mine/look", $look))[1]['word'], $x[0]]);
$a->refresh();
$is('looks that are none', [422, 422, 409], [$ask($sam, 'PUT', "$mine/look", ['colour' => 'red;}body{x:y'] + $look)[0], $ask($sam, 'PUT', "$mine/look", ['name' => '<script>'] + $look)[0], $ask($sam, 'PUT', "$mine/look", ['version' => $a->version, 'support' => 'javascript:alert(1)'] + $look)[0]]);
$ask($sam, 'POST', "$mine/people", ['email' => 'cara@c.test', 'first' => 'Cara', 'last' => 'C', 'language' => 'de', 'note' => 'secret note']);
$ask($tom, 'POST', "$mine/people", ['email' => 'dan@d.test', 'first' => 'Dan', 'last' => 'D', 'language' => 'en']);
[$cid, $did] = [$accept('cara@c.test')->user_id, $accept('dan@d.test')->user_id];
[$cara, $dan] = [User::query()->find($cid), User::query()->find($did)];
$is('no address, no name', [422, 422], [$ask($sam, 'POST', "$mine/people", ['email' => 'x', 'first' => 'x', 'last' => 'x', 'language' => 'en'])[0], $ask($sam, 'POST', "$mine/people", ['email' => 'e@e.test', 'first' => ' ', 'last' => 'x', 'language' => 'en'])[0]]);
$same = array_map(fn (string $email): array => $ask($sam, 'POST', "$mine/people", ['email' => $email, 'first' => 'E', 'last' => 'F', 'language' => 'en']), ['old@people.test', 'nobody@e.test']);
$is('one answer for both', [200, 200, ['id'], ['id']], [$same[0][0], $same[1][0], array_keys($same[0][1]), array_keys($same[1][1])]);
$seen = $ask($sam, 'GET', $mine)[1];
$is('one state for both', [['id', 'full', 'email', 'note', 'since'], ['id', 'full', 'email', 'note', 'since'], [$cara->username]], [array_keys($seen['invited'][0]), array_keys($seen['invited'][1]), array_column($seen['people'], 'name')]);
$is('the invitation of another seller', [409, 409], [$ask($tom, 'POST', "$mine/invitations/{$same[0][1]['id']}/again")[0], $ask($tom, 'DELETE', "$mine/invitations/{$same[1][1]['id']}")[0]]);
$is('withdrawn', [200, 200, 0], [$ask($sam, 'DELETE', "$mine/invitations/{$same[0][1]['id']}")[0], $ask($sam, 'DELETE', "$mine/invitations/{$same[1][1]['id']}")[0], count($ask($sam, 'GET', $mine)[1]['invited'])]);
DB::table('reseller_log')->where('facts', 'like', '%old@people.test%')->delete();
$make = fn (?int $who, string $name): array => ['press' => $press(), 'person' => $who, 'egg' => 1, 'plan' => null, 'name' => $name, 'size' => $size, 'image' => 'img:21', 'fields' => ['VERSION' => '1.21']];
$sa = $installed(Sold::query()->find($ask($sam, 'POST', "$mine/servers", $make($cid, 'Alpha'))[1]['id']));
$sb = $installed(Sold::query()->find($ask($tom, 'POST', "$mine/servers", $make($did, 'Bravo'))[1]['id']));
$far = $server = null;

// What one seller reads
$front = $ask($sam, 'GET', $mine);
$is('their own', [200, ['Alpha'], [$cara->username]], [$front[0], array_column($front[1]['servers'], 'name'), array_column($front[1]['people'], 'name')]);
$everything = $front[2].$ask($sam, 'GET', "$mine/log")[2].$ask($sam, 'GET', "$mine/messages")[2].$ask($sam, 'GET', "$mine/use", ['ids' => "$sa->id,$sb->id"])[2].$ask($sam, 'GET', '/api/client')[2];
$is('nothing of the other seller, of machines or hidden values', [], array_values(array_filter(['Bravo', 'dan@d.test', 'Shop B', 'hosts-node', 'hosts-other', 'hosts-secret', 'HOSTKEY', 'old@people.test', 'root@people.test', 'HOSTNAME-INC'], fn (string $bad): bool => str_contains($everything, $bad))));
$is('the use of others is not told', [(string) $sa->id], array_map(strval(...), array_keys($ask($sam, 'GET', "$mine/use", ['ids' => "$sa->id,$sb->id"])[1]['use'])));
foreach ([['PUT', "/people/$did", ['note' => 'x']], ['DELETE', "/people/$did", ['name' => $dan->username]], ['POST', "/people/$did/again", []], ['POST', "/people/$old->id/again", []], ['POST', "/servers/$sb->id/pause", ['reason' => '']], ['POST', "/servers/$sb->id/open", []], ['DELETE', "/servers/$sb->id", ['name' => 'Bravo']], ['DELETE', "/servers/$sb->id", ['forget' => true]], ['POST', '/servers', $make($did, 'x')], ['POST', '/servers', $make($old->id, 'x')]] as [$method, $path, $data]) {
    $x = $ask($sam, $method, $mine.$path, $data);
    $is("sam at tom's: $method $path", [409, true], [$x[0], in_array($x[1]['word'], ['person_gone', 'server_gone'], true)]);
}
$is('the panel itself keeps them apart', [404, 404], [$ask($sam, 'GET', '/api/client/servers/'.$sb->server->uuid)[0], $ask($dan, 'GET', '/api/client/servers/'.$sa->server->uuid)[0]]);
$is('a seller does not look into the servers of customers', 404, $ask($sam, 'GET', '/api/client/servers/'.$sa->server->uuid)[0]);

// What a customer reads
$is('role', ['customer', 'seller', null], [$ask($cara, 'GET', "$mine/role")[1]['role'], $ask($sam, 'GET', "$mine/role")[1]['role'], $ask($old, 'GET', "$mine/role")[1]['role']]);
$x = $ask($cara, 'GET', '/api/client');
$is('the machine goes by the name of the seller', ['Shop A', false], [$x[1]['data'][0]['attributes']['node'] ?? null, str_contains($x[2], 'hosts-node')]);
$x = $ask($cara, 'GET', '/api/client/servers/'.$sa->server->uuid);
$is('also on its own page', [200, 'Shop A', false], [$x[0], $x[1]['attributes']['node'] ?? null, str_contains($x[2], 'hosts-node')]);
$is('somebody of the host sees the name', true, str_contains($ask($root, 'GET', '/api/client', ['type' => 'admin-all'])[2], 'hosts-node'));
$is('the notes about them are not for them', false, str_contains($ask($cara, 'GET', "$mine/help")[2], 'secret note'));

// Pages: name, colours, nothing of the host
$page = fn (?User $who, string $path, string $host = 'panel.test'): string => $ask($who, 'GET', $path, [], $host, [], true)[2];
$x = $page($cara, '/account');
$is('the page of a customer', [true, true, false], [str_contains($x, 'Shop A'), str_contains($x, '#e08a3c'), str_contains($x, 'HOSTNAME-INC')]);
$is('the page of another customer', [true, false], [str_contains($y = $page($dan, '/account'), 'Shop B'), str_contains($y, 'Shop A')]);
$is('the page of the host is as before', [true, false, false], [str_contains($y = $page($old, '/account'), 'HOSTNAME-INC'), str_contains($y, 'Shop A'), str_contains($y, '#e08a3c')]);
$is('and the seller sees the host outside', true, str_contains($page($sam, '/account'), 'HOSTNAME-INC'));

// The own address
$is('names that are not theirs', ['domain_host', 'domain_host', 'domain_host', 'domain'], array_map(fn (string $name): ?string => $ask($sam, 'PUT', "$mine/domain", ['name' => $name, 'version' => $a->fresh()->version])[1]['word'] ?? null, ['panel.test', 'n1.host.test', 'host.test', '127.0.0.1']));
$is('typed', 200, $ask($sam, 'PUT', "$mine/domain", ['name' => 'https://play.shop-a.test/', 'version' => $a->fresh()->version])[0]);
$is('one name for one seller', 'domain_taken', $ask($tom, 'PUT', "$mine/domain", ['name' => 'play.shop-a.test', 'version' => $b->fresh()->version])[1]['word']);
$is('not proved, not known', [404, null], [$ask(null, 'GET', '/api/client/extensions/reseller/ask', ['domain' => 'play.shop-a.test'])[0], Address::seller('play.shop-a.test')]);
Seller::query()->whereKey($a->id)->update(['domain_state' => 'ready']);
$shop = 'play.shop-a.test';
$real = Queue::getFacadeRoot();
Queue::fake();
$is('proved, and the host has not said yes', [404, null, 'http://panel.test', 1], [$ask(null, 'GET', '/api/client/extensions/reseller/ask', ['domain' => $shop])[0], Address::seller($shop), $a->fresh()->address(), $ask($root, 'GET', $admin)[1]['counts']['addresses']]);
$yes = fn (User $who, string $name, mixed $yes): int => $ask($who, 'PUT', "$admin/sellers/$a->id/domain", ['name' => $name, 'yes' => $yes])[0];
$is('only an administrator says it, and only to the name they read', [403, 403, 409, 422, 200], [$yes($sam, $shop, true), $yes($old, $shop, true), $yes($root, 'other.shop-a.test', true), $yes($root, $shop, 'x'), $yes($root, $shop, true)]);
$x = $ask($sam, 'POST', "$mine/domain/look");
$again = fn (): int => $ask($sam, 'POST', "$mine/domain/look")[0];
$is('a look is work for the queue, and one at a time', [200, 409, 2, true], [$x[0], $again(), Queue::pushed(LookAtAddress::class)->count(), $ask($sam, 'GET', $mine)[1]['address']['looking']]);
Cache::forget("reseller:look:$a->id");
$is('not beside one that is running, however long it takes', 409, $again());
Cache::forget(Address::looking($a->id));
$is('it is over', 200, $again());
Cache::forget(Address::looking($a->id));
Carbon::setTestNow(now()->addSeconds(50));
$is('and not twice in a minute', 409, $again());
Carbon::setTestNow(now()->addSeconds(15));
$is('a minute later', 200, $again());
Carbon::setTestNow();

Queue::swap($real);
DB::enableQueryLog();
DB::flushQueryLog();
Address::known('unknown.test');
$is('a name nobody knows costs one question', 1, count(DB::getQueryLog()));
DB::disableQueryLog();
$public = [$ask(null, 'GET', '/api/client/extensions/reseller/ask', ['domain' => $shop]), $ask(null, 'GET', '/api/client/extensions/reseller/ask', ['domain' => 'x.test']), $ask(null, 'GET', '/look-files/hello', ['word' => str_repeat('a', 16)])];
$is('the answers say nothing but yes and no, and carry no cookie', [['', ''], [[], [], []]], [[$public[0][2], $public[1][2]], array_map(fn (array $one): array => $one[3]->headers->getCookies(), $public)]);
$is('strangers cannot use up the questions of the web server', [], (function (): array {
    $route = app('router')->getRoutes()->match(Request::create('http://panel.test/api/client/extensions/reseller/ask'));

    return array_values(array_filter(app('router')->gatherRouteMiddleware($route), fn (mixed $one): bool => is_string($one) && str_contains(strtolower($one), 'throttle')));
})());
$is('while we are switched off nobody has this route, and the panel says no there, not 200 as on its own pages', [404, 200], [$ask(null, 'GET', '/api/client/extensions/switched-off/ask', ['domain' => 'x.test'])[0], $ask(null, 'GET', '/look-files/nothing-here')[0]]);
$is('known', [200, 404, 404], [$ask(null, 'GET', '/api/client/extensions/reseller/ask', ['domain' => $shop])[0], $ask(null, 'GET', '/api/client/extensions/reseller/ask', ['domain' => 'x.test'])[0], $ask(null, 'GET', '/api/client/extensions/reseller/ask')[0]]);
$x = $page(null, '/auth/login', $shop);
$is('the sign-in page', [true, true, false], [str_contains($x, 'Shop A'), str_contains($x, '#e08a3c'), str_contains($x, 'HOSTNAME-INC')]);
$is('at the usual address it is the host', [true, false], [str_contains($y = $page(null, '/auth/login'), 'HOSTNAME-INC'), str_contains($y, 'Shop A')]);
$is('the answer to ourselves', Address::answer($shop, str_repeat('a', 16)), $ask(null, 'GET', '/look-files/hello', ['word' => str_repeat('a', 16)], $shop)[2]);
$is('not to anything else', '', $ask(null, 'GET', '/look-files/hello', ['word' => 'x'], $shop)[2]);
$is('customers and the seller are let in', [200, 200], [$ask($cara, 'GET', '/api/client', [], $shop)[0], $ask($sam, 'GET', '/api/client', [], $shop)[0]]);
$is('and may change things there', 200, $ask($sam, 'PUT', "$mine/people/$cid", ['note' => 'there'], $shop)[0]);
$is('nobody else', [401, 401, 401], [$ask($dan, 'GET', '/api/client', [], $shop)[0], $ask($old, 'GET', '/api/client', [], $shop)[0], $ask($root, 'GET', '/api/client', [], $shop)[0]]);
$is('nor to the pages of administrators', [404, 404, 404], [$ask($cara, 'GET', '/panel', [], $shop)[0], $ask($cara, 'GET', "$admin", [], $shop)[0], $ask($cara, 'GET', '/api/application/users', [], $shop)[0]]);
$login = fn (string $user, string $host): array => $ask(null, 'POST', '/auth/login', ['user' => $user, 'password' => 'password'], $host);
User::query()->whereKey($cid)->update(['password' => bcrypt('password')]);
$good = $login($cara->username, $shop);
$is('a customer signs in', [200, true], [$good[0], ($good[1]['data']['complete'] ?? null) === true]);
$is('the cookie does not name the host', [], array_values(array_filter(array_map(fn ($one): string => $one->getName(), $good[3]->headers->getCookies()), fn (string $one): bool => str_contains(strtolower($one), 'hostname'))));
[$wrong1, $wrong2] = [$login('old', $shop), $ask(null, 'POST', '/auth/login', ['user' => 'old', 'password' => 'no'], $shop)];
$is('somebody of the host hears what a wrong password hears', [$wrong2[0], $wrong2[1]['errors'][0]['detail'] ?? 'x'], [$wrong1[0], $wrong1[1]['errors'][0]['detail'] ?? 'y']);
$tries = function (callable $do): array {
    RateLimiter::clear('|127.0.0.1');
    [$failed, $rows] = [0, DB::table('activity_logs')->where('event', 'auth:fail')->count()];
    Event::listen(Failed::class, function () use (&$failed): void {
        $failed++;
    });
    $do();

    return [RateLimiter::attempts('|127.0.0.1'), $failed, DB::table('activity_logs')->where('event', 'auth:fail')->count() - $rows];
};
$good = $tries(fn () => $login('old', $shop));
$bad = $tries(fn () => $ask(null, 'POST', '/auth/login', ['user' => 'old', 'password' => 'no'], $shop));
// The second listener counts beside the first, so only what the panel itself keeps is compared, and that there was one at all.
$is('and it counts and is written down like one', [$bad[0], $bad[2], 1, true], [$good[0], $good[2], $good[0], $good[1] > 0]);
RateLimiter::clear('|127.0.0.1');

// Letters asked for at the address of a seller. Here the queue is "sync", so they are written inside the request.
$letters();
DB::table('password_resets')->delete();
$is('a new password for somebody of the host', [200, 1], [$ask(null, 'POST', '/auth/password', ['email' => 'root@people.test'], $shop)[0], count($l = $letters())]);
$is('leads to the panel and speaks for the host', [true, false, true, false], [str_contains($l[0]['text'], 'http://panel.test/auth/password/reset/'), str_contains($l[0]['html'].$l[0]['text'], 'shop-a.test'), str_contains($l[0]['html'], 'HOSTNAME-INC'), str_contains($l[0]['html'].$l[0]['text'], 'Shop A')]);
$ask(null, 'POST', '/auth/password', ['email' => 'sam@people.test'], $shop);
$is('also for the seller', [true, false], [str_contains(($l = $letters())[0]['text'], 'http://panel.test/auth/password/reset/'), str_contains($l[0]['html'].$l[0]['text'], 'shop-a.test')]);
$ask(null, 'POST', '/auth/password', ['email' => $cara->email], $shop);
$is('a customer gets one of the seller', [true, false], [str_contains(($l = $letters())[0]['text'], "https://$shop/auth/password/reset/"), str_contains($l[0]['html'].$l[0]['text'], 'HOSTNAME-INC')]);
Route::get('/try-letter', function (): string {
    Notification::route('mail', 'any@where.test')->notifyNow(new class extends Illuminate\Notifications\Notification
    {
        public function via(): array
        {
            return ['mail'];
        }

        public function toMail(): Illuminate\Notifications\Messages\MailMessage
        {
            return (new Illuminate\Notifications\Messages\MailMessage)->line(config('app.name'))->action('Go', url('/token'));
        }
    });

    return config('app.name').' '.url('/after');
})->middleware('web');
$x = $ask(null, 'GET', '/try-letter', [], $shop);
$is('a letter of another extension to a plain address, too', [true, true], [str_contains(($l = $letters())[0]['text'] ?? '', 'http://panel.test/token'), str_contains($l[0]['text'] ?? '', 'HOSTNAME-INC')]);
$is('and the page itself goes on in the name of the seller', "Shop A https://$shop/after", $x[2]);
$ask($cara, 'GET', '/try-letter');
$is('also at the usual address, when a customer has asked for it', [true, false], [str_contains(($l = $letters())[0]['html'] ?? '', 'HOSTNAME-INC'), str_contains($l[0]['html'] ?? 'Shop A', 'Shop A')]);
$is('an error page names nobody', false, str_contains($page(null, '/nothing/here', $shop), 'HOSTNAME-INC'));

// Pictures
$picture = imagecreatetruecolor(60, 30);
imagepng($picture, '/tmp/logo.png');
file_put_contents('/tmp/evil.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
$x = $ask($sam, 'POST', "$mine/look/picture", [], 'panel.test', ['file' => new UploadedFile('/tmp/logo.png', 'l.png', 'image/png', null, true)]);
$is('a logo', [200, true], [$x[0], preg_match('/^[a-f0-9]{40}$/', $x[1]['id'] ?? '') === 1]);
$id = $x[1]['id'];
$seen = $ask(null, 'GET', "/look-files/$id");
$is('without a cookie, because everybody may keep it', [[], true], [$seen[3]->headers->getCookies(), str_contains((string) $seen[3]->headers->get('Cache-Control'), 'public')]);
$is('for everybody, and it is a picture', [200, 'image/png', "\x89PNG"], [$seen[0], $seen[3]->headers->get('Content-Type'), substr($seen[2], 0, 4)]);
$is('nothing that only says it is one', [409, 'picture'], [($y = $ask($sam, 'POST', "$mine/look/picture", [], 'panel.test', ['file' => new UploadedFile('/tmp/evil.png', 'l.png', 'image/png', null, true)]))[0], $y[1]['word'] ?? null]);
$is('the picture of another', 'picture_gone', $ask($tom, 'PUT', "$mine/look", ['version' => $b->fresh()->version, 'logo' => $id] + $look)[1]['word']);
$x = $ask($sam, 'POST', "$mine/look/letter", ['name' => '<b>New</b>', 'colour' => '#112233', 'ground' => '#445566', 'logo' => $id, 'support' => '', 'scheme' => 'dark']);
$is('the letter to look at', [200, true, false, 'Shop A'], [$x[0], str_contains($x[1]['html'], '#112233'), str_contains($x[1]['html'], '<b>New'), Look::of($a->fresh())['name']]);

// Administrators see all of it
$x = $ask($root, 'GET', $admin);
$x[0] === 200 || print('the administrator gets '.$x[0].' '.substr($x[2], 0, 300)."\n");
$is('both', [2, 2, 2], [count($x[1]['sellers']), $x[1]['counts']['people'], $x[1]['counts']['servers']]);
$is('one of them, and the others', [200, 200, 200], [$ask($root, 'GET', "$admin/sellers/$a->id")[0], $ask($root, 'GET', "$admin/extensions")[0], $ask($root, 'GET', "$admin/people", ['what' => 'o'])[0]]);
$put = fn (User $who, int $seller, int $sold, mixed $held): int => $ask($who, 'PUT', "$admin/sellers/$seller/servers/$sold", ['held' => $held])[0];
$is('one server stays paused: for administrators only, and only in its share', [403, 403, 409, 422, 200], [$put($sam, $a->id, $sa->id, true), $put($old, $a->id, $sa->id, true), $put($root, $b->id, $sa->id, true), $put($root, $a->id, $sa->id, 'x'), $put($root, $a->id, $sa->id, true)]);
$is('the seller reads it and cannot change it', ['host', 409], [$ask($sam, 'GET', $mine)[1]['servers'][0]['state'], $ask($sam, 'POST', "$mine/servers/$sa->id/open")[0]]);
$is('and open again', [200, 'open'], [$put($root, $a->id, $sa->id, false), $ask($sam, 'GET', $mine)[1]['servers'][0]['state']]);
Cache::flush();
$node->origins = ["https://$shop"];
$x = $ask($root, 'GET', "$admin/addresses");
$is('addresses', [$shop, 'panel.test', true], [$x[1]['sellers'][0]['domain'], $x[1]['main'], $x[1]['sellers'][0]['nodes'][0]['open']]);
Queue::fake();
$is('the yes is taken back', [200, 404, 'approval'], [$yes($root, $shop, false), $ask(null, 'GET', '/api/client/extensions/reseller/ask', ['domain' => $shop])[0], $a->fresh()->domain_problem]);
$is('or not needed for anybody', [200, 200], [$ask($root, 'PUT', "$admin/options", ['approve' => false])[0], $ask(null, 'GET', '/api/client/extensions/reseller/ask', ['domain' => $shop])[0]]);
$is('and needed again', [200, 404], [$ask($root, 'PUT', "$admin/options", ['approve' => true])[0], $ask(null, 'GET', '/api/client/extensions/reseller/ask', ['domain' => $shop])[0]]);
$yes($root, $shop, true);
Queue::swap($real);
Customers::invite($a, $sam, ['email' => 'short@c.test', 'first' => 'S', 'last' => 'S', 'language' => 'en']);
$short = $accept('short@c.test');
$x = $ask($sam, 'DELETE', "$mine/people/$short->user_id", ['name' => $short->user->username, 'account' => true]);
$is('a customer is removed, and the answer says what became of the account', [200, true, null], [$x[0], $x[1]['account'], User::query()->find($short->user_id)]);
$is('options', [200, 422, 409], [$ask($root, 'PUT', "$admin/options", ['target' => ['203.0.113.7'], 'people' => 5])[0], $ask($root, 'PUT', "$admin/options", ['target' => ['x']])[0], $ask($root, 'PUT', "$admin/options", ['alias' => 'not a name'])[0]]);
$is('without the name nothing ends', [409, 200, 0], [$ask($root, 'DELETE', "$admin/sellers/$a->id", ['name' => 'x'])[0], $ask($root, 'DELETE', "$admin/sellers/$a->id", ['name' => 'sam'])[0], Person::query()->where('seller_id', $a->id)->count()]);
$is('then the customer sees the host', true, str_contains($page($cara, '/account'), 'HOSTNAME-INC'));
$is('and the address is nobody\'s', null, Address::seller($shop));
$end();
