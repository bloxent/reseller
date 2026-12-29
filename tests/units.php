<?php

// What needs nobody: names of domains, colours, words, sizes, letters.
declare(strict_types=1);

use Reseller\Address;
use Reseller\Frame;
use Reseller\Palette;
use Reseller\Seller;
use Reseller\Words;

require __DIR__.'/tools.php';

foreach (['https://Panel.Example.com/' => 'panel.example.com', 'shop.example.com.' => 'shop.example.com', ' play.example.co.uk ' => 'play.example.co.uk', 'münchen.example.de' => 'xn--mnchen-3ya.example.de'] as $typed => $want) {
    $is("domain $typed", $want, Address::read($typed));
}
foreach (['', 'localhost', '10.0.0.1', 'a..b.com', '-a.example.com', 'example.com/path', 'example.com:8080', 'user@example.com', "a.example.com\nb", '*.example.com', 'exa mple.com', str_repeat('a', 64).'.com'] as $typed) {
    $is('no domain: '.json_encode($typed), 'domain', $word(fn () => Address::read($typed)));
}
$is('the answer of this panel is bound to the name and the word', [true, false, false], [Address::answer('a.test', 'x') === Address::answer('a.test', 'x'), Address::answer('a.test', 'x') === Address::answer('b.test', 'x'), Address::answer('a.test', 'x') === Address::answer('a.test', 'y')]);

// Everything stays readable, whatever is chosen.
$bad = [];
foreach (['#000000', '#ffffff', '#ff0000', '#ffff00', '#00ff00', '#0000ff', '#808080', '#3f7fbf', '#c9a227'] as $colour) {
    foreach (['#000000', '#ffffff', '#ff0000', '#2b3440', '#33301f', '#00ffcc'] as $ground) {
        foreach (Palette::of($colour, $ground) as $scheme => $c) {
            foreach ([['text', 'background', 7], ['text', 'surface', 7], ['text', 'raised', 7], ['quiet', 'surface', 4.5], ['quiet', 'background', 4.5], ['quiet', 'menu', 4.5], ['on', 'main', 4.5], ['mark', 'surface', 4.5]] as [$a, $b, $need]) {
                $much = Palette::contrast($c[$a], $c[$b]);
                $much >= $need || $bad[] = "$colour $ground $scheme $a on $b ".round($much, 2);
            }
        }
    }
}
$is('contrast', [], $bad);
// The page draws the preview with the same colours: tests/page.test.tsx compares with this list.
$pairs = [];
foreach ([['#3f7fbf', '#2b3440'], ['#ffff00', '#000000'], ['#0000ff', '#ffffff'], ['#c2577a', '#3b2a38'], ['#808080', '#00ffcc']] as [$colour, $ground]) {
    $pairs["$colour $ground"] = Palette::of($colour, $ground);
}
$kept = json_decode((string) file_get_contents(__DIR__.'/colours.json'), true);
$is('colours.json is up to date', $kept, json_decode((string) json_encode($pairs), true));
$is('css has only colours in it', 1, preg_match('/^[a-z0-9#:;{}.\-]+$/', Palette::css('#3f7fbf', '#2b3440')));

// Words
foreach (['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'] as $language) {
    $texts = [];
    foreach (['say', 'mail', 'zrzur'] as $group) {
        $flat = Illuminate\Support\Arr::dot(require __DIR__."/../resources/lang/$language/$group.php");
        $first = Illuminate\Support\Arr::dot(require __DIR__."/../resources/lang/en/$group.php");
        $is("$language/$group has every word", [], array_values(array_diff(array_keys($first), array_keys($flat))));
        $names = fn (string $text): array => (function () use ($text): array {
            preg_match_all('/(?<!\w):[a-z]+/', $text, $all);
            $all = array_unique($all[0]);
            sort($all);

            return $all;
        })();
        $is("$language/$group has the same names in every sentence", [], array_values(array_filter(array_keys($first), fn (string $key): bool => $names($first[$key]) !== $names($flat[$key] ?? ''))));
        $texts[] = implode(' ', $flat);
    }
    $is("$language: signs nobody types", 0, preg_match('/[\x{2014}\x{2192}\x{00B7}]/u', implode(' ', $texts)));
    $is("$language: a refusal", false, str_contains(Words::say('no.short_memory', ['missing' => '1 GB'], $language), 'short_memory'));
}
// Every refusal the code knows has its sentence.
$said = (require __DIR__.'/../resources/lang/en/say.php');
$used = [];
foreach (glob(__DIR__.'/../php/*.php') as $file) {
    preg_match_all("/new Refused\((?:[^'()]*\? )?'([a-z_]+)'/", (string) file_get_contents($file), $all);
    $used = [...$used, ...$all[1]];
}
$is('every refusal has a sentence', ['gone'], array_values(array_unique(array_diff($used, array_keys($said['no'])))));
$is('and what goes wrong in the queue', [], array_values(array_diff(['stuck', 'gone', 'egg', 'no_node', 'no_room', 'no_port', 'node', 'panel', 'deleted', 'install', 'install_long'], array_keys($said['why']))));

// A name the panel does not have shows itself only when somebody comes by.
$lost = [];
foreach ([...glob(__DIR__.'/../php/*.php'), ...glob(__DIR__.'/../routes/*.php')] as $file) {
    preg_match_all('/^use ([\w\\\\]+)(?: as \w+)?;/m', (string) file_get_contents($file), $all);
    foreach ($all[1] as $class) {
        class_exists($class) || interface_exists($class) || trait_exists($class) || $lost[] = basename($file).": $class";
    }
}
$is('everything that is used is there', [], $lost);

// Letters: everything a person has typed is text and nothing else.
$one = new Seller;
$one->forceFill(['look' => ['name' => '<b>A&B', 'support' => 'help@shop.test'], 'user_id' => 1]);
$html = Frame::html($one, ['language' => 'ar', 'subject' => '<script>', 'hello' => '"><img src=x>', 'lines' => ["one\ntwo<br>"], 'facts' => ['<i>' => '<u>'], 'button' => '<a>', 'url' => 'https://x.test/?a="b"', 'after' => ['</td>']]);
$is('escaped', [0, 0, 0, 0, 0], array_map(fn (string $bad): int => substr_count($html, $bad), ['<script>', '<img', '<b>', '<u>', '"b"']));
$is('from the right', [true, true], [str_contains($html, 'dir="rtl"'), str_contains($html, 'text-align:right')]);
$end();
