<?php

// Beside our other extensions, for real: Mail, Creator and Roost are loaded by the same panel. Each of them speaks for the host.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;
use Reseller\Customers;
use Reseller\Hidden;
use Reseller\Options;

require __DIR__.'/tools.php';
config(['app.name' => 'HOSTNAME-INC']);
$is('all of them are there', ['creator', 'mail', 'reseller', 'roost'], app(ExtensionRepository::class)->enabled()->keys()->sort()->values()->all());
[$sam, $root, $old] = [$person('sam'), $person('root', true), $person('old')];
$a = $seller($sam);
$a->put(['look' => ['name' => 'Shop A', 'colour' => '#e08a3c', 'ground' => '#2c2b45', 'support' => 'help@shop-a.test']]);
$letters();
Customers::invite($a, $sam, ['email' => 'cara@c.test', 'first' => 'Cara', 'last' => 'C', 'language' => 'de']);
$all = $letters();
$cara = $accept('cara@c.test');
$is('one letter, the one of the seller', [1, 'Shop A', true, false], [count($all), $all[0]['name'], str_contains($all[0]['html'], 'Shop A'), str_contains($all[0]['html'].$all[0]['text'].$all[0]['subject'], 'HOSTNAME-INC')]);
$is('in the language they were invited in', true, str_contains($all[0]['text'], 'Für dich wurde ein Konto'));
$old->notify(new Pterodactyl\Notifications\AccountCreated($old));
$is('a letter to somebody of the host still goes the way of Mail', [1, false], [count($all = $letters()), str_contains($all[0]['html'], 'Shop A')]);

$ask = function (User $who, string $path, bool $page = false): array {
    app('session')->driver()->flush();
    Auth::forgetGuards();
    Auth::shouldUse('web');
    app()->forgetScopedInstances();
    Auth::guard('web')->setUser($who->fresh());
    $answer = app(Kernel::class)->handle(Request::create($path, 'GET', [], [], [], ['HTTP_ACCEPT' => $page ? 'text/html' : 'application/json', 'HTTP_REFERER' => 'http://panel.test/', 'HTTP_HOST' => 'panel.test']));

    return [$answer->getStatusCode(), (string) $answer->getContent()];
};
$user = $cara->user;
$is('what speaks for the host is hidden, a look is not', [true, true, false, false], [Hidden::is('creator'), Hidden::is('mail'), Hidden::is('roost'), Hidden::is('reseller')]);
$is('Creator is not there for them', [404, 200], [$ask($user, '/api/client/extensions/creator')[0], $ask($old, '/api/client/extensions/creator')[0]]);
[$code, $html] = $ask($user, '/account', true);
$is('the page', [200, true, true, false, false], [$code, str_contains($html, 'Shop A'), str_contains($html, 'roost-dark-background'), str_contains($html, 'HOSTNAME-INC'), preg_match('/"id":"(creator|mail)"/', $html) === 1]);
$is('the colours of the seller come last', true, strrpos($html, '#e08a3c') > strpos($html, '</title>'));
Options::save(['extensions' => ['creator' => true]]);
$is('unless the owner says so', 200, $ask($user, '/api/client/extensions/creator')[0]);
$is('the host is as before', [true, false], [str_contains($html = $ask($old, '/account', true)[1], 'HOSTNAME-INC'), str_contains($html, 'Shop A')]);
$end();
