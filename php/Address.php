<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Throwable;

/**
 * The own address of a seller. Three things have to be so before anybody is sent there: the domain is theirs (a TXT record only they can
 * make), it leads to the panel, and it opens with a good certificate. And the owner of the panel has said yes: whoever has
 * the domain can put something in between and read what is typed there, and no program can see that from here.
 */
final class Address
{
    private const string PATH = '/look-files/hello';

    /** Proved: whoever comes to such a name never sees the host, also before the certificate is there and after it is lost. */
    public const array PROVED = ['proved', 'ready', 'lost'];

    /** The TXT record of a proved name is gone for so long: the domain is somebody else's by now, or the seller has done with it. */
    private const int GONE = 3 * 86_400;

    private const array NONE = ['domain' => null, 'domain_code' => null, 'domain_state' => null, 'domain_problem' => null, 'domain_since' => null, 'domain_look_at' => null, 'domain_misses' => 0, 'domain_ok' => false, 'domain_gone_at' => null];

    /** The seller whose address this is. Asked with every request that does not come to the address of the panel itself. */
    public static function seller(string $host): ?Seller
    {
        $host = strtolower(rtrim($host, '.'));
        if ($host === self::main() || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false || ! str_contains($host, '.')) {
            return null;
        }

        $seller = Seller::query()->where('domain', $host)->whereIn('domain_state', self::PROVED)->first();

        return $seller !== null && self::allowed($seller) ? $seller->load('user') : null;
    }

    /** Has the owner of the panel said yes to this name, or to all of them? */
    public static function allowed(Seller $seller): bool
    {
        return $seller->domain_ok || ! Options::get('approve');
    }

    /** The owner says yes or no to a name. It is the one they have read: the seller may have typed another one since. */
    public static function approve(Seller $seller, User $by, string $name, bool $yes): void
    {
        $open = $seller->domain_state === 'ready';
        $new = $yes ? ['domain_ok' => true, 'domain_look_at' => now()->getTimestamp()] : ['domain_ok' => false, 'domain_state' => 'proved', 'domain_problem' => 'approval', 'domain_misses' => 0];
        Seller::query()->whereKey($seller->id)->where('domain', $name)->whereIn('domain_state', self::PROVED)->where('domain_ok', ! $yes)->update($new) === 1 || throw new Refused('newer');
        $seller->refresh();
        Book::write($seller->id, Book::HOST, $by, $yes ? 'domain_ok' : 'domain_no', ['domain' => $name]);
        $yes ? LookAtAddress::dispatch($seller->id) : ($open && Tell::lost($seller));
    }

    /** The owner has settled whether names need a yes. Without one, what is open closes at once; the other way round it is looked at again. */
    public static function settled(): void
    {
        $some = Seller::query()->where('domain_ok', false)->whereIn('domain_state', self::PROVED);
        Options::fresh()['approve'] ? $some->update(['domain_state' => 'proved', 'domain_problem' => 'approval', 'domain_misses' => 0]) : $some->where('domain_problem', 'approval')->update(['domain_look_at' => now()->getTimestamp()]);
    }

    public static function main(): string
    {
        return strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    /** "https://Panel.Example.com/" becomes "panel.example.com". */
    public static function read(string $typed): string
    {
        $name = strtolower(rtrim((string) preg_replace('~^https?://~i', '', trim($typed)), './'));
        $name = str_contains($name, '/') || str_contains($name, ':') ? '' : $name;
        if (preg_match('/[^\x00-\x7f]/', $name) === 1) {
            $name = function_exists('idn_to_ascii') ? (string) idn_to_ascii($name, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46) : '';
        }
        strlen($name) <= 190 && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/D', $name) === 1 || throw new Refused('domain');

        return $name;
    }

    public static function set(Seller $seller, User $by, string $typed, int $version): void
    {
        Customers::may($seller);
        $name = self::read($typed);
        $main = self::main();
        // The names of the host and of its machines are not for giving away, nor is a domain above them.
        foreach ([$main, ...Node::query()->pluck('fqdn')->map(fn (mixed $one): string => strtolower((string) $one))->all()] as $taken) {
            $name === $taken || ($taken !== '' && str_ends_with($taken, ".$name")) ? throw new Refused('domain_host') : null;
        }
        Seller::query()->where('domain', $name)->whereKeyNot($seller->id)->first() !== null && self::free($name);
        if ($seller->domain === $name) {
            return;
        }
        $seller->put(['domain' => $name, 'domain_code' => bin2hex(random_bytes(12)), 'domain_state' => 'waiting', 'domain_problem' => null, 'domain_since' => now()->getTimestamp(), 'domain_look_at' => now()->getTimestamp() + 60, 'domain_misses' => 0, 'domain_ok' => false, 'domain_gone_at' => null], $version);
        Book::write($seller->id, Book::SELLER, $by, 'domain', ['domain' => $name]);
    }

    /** Somebody has typed this name and never proved it: after two days it is no longer in the way. */
    private static function free(string $name): void
    {
        Seller::query()->where('domain', $name)->where('domain_state', 'waiting')->where('domain_since', '<', now()->getTimestamp() - 172_800)
            ->update(self::NONE) === 1 || throw new Refused('domain_taken');
    }

    public static function drop(Seller $seller, User $by, int $version): void
    {
        $old = $seller->domain;
        if ($old === null) {
            return;
        }
        $seller->put(self::NONE, $version);
        Book::write($seller->id, Book::SELLER, $by, 'domain_off', ['domain' => $old]);
    }

    /** What the seller has to enter where they have the domain. @return array<string, mixed>|null */
    public static function show(Seller $seller): ?array
    {
        if ($seller->domain === null) {
            return null;
        }
        $alias = (string) Options::get('alias');

        return ['name' => $seller->domain, 'looking' => Cache::has(self::looking($seller->id)), 'state' => $seller->domain_state, 'problem' => $seller->domain_problem, 'since' => $seller->domain_since, 'text' => ['name' => "_bloxent.$seller->domain", 'value' => "bloxent=$seller->domain_code"],
            'alias' => $alias === '' ? null : $alias, 'addresses' => self::targets(), 'nodes' => $seller->domain_state === 'ready' ? array_sum(array_map(fn (array $one): int => $one['open'] === false ? 1 : 0, self::nodes($seller))) : 0];
    }

    /** Where a record has to lead. @return list<string> */
    public static function targets(): array
    {
        $typed = array_values((array) Options::get('target'));
        if ($typed !== []) {
            return array_map(Dns::tidy(...), $typed);
        }

        return Cache::remember('reseller:target:'.sha1(self::main()), 300, fn (): array => filter_var(self::main(), FILTER_VALIDATE_IP) ? [self::main()] : ((new Dns)->addresses(self::main()) ?? []));
    }

    /** While somebody waits for a look. */
    public static function looking(int $seller): string
    {
        return "reseller:looking:$seller";
    }

    /** Looks at everything again, once at a time for each seller: whoever comes while it lasts hears "busy". @return string the state after it */
    public static function look(Seller $seller, ?Dns $dns = null): string
    {
        return Lock::with("look-$seller->id", 0, fn (): string => self::see($seller, $dns ?? new Dns));
    }

    private static function see(Seller $seller, Dns $dns): string
    {
        if ($seller->domain === null) {
            return '';
        }
        [$state, $problem] = self::judge($seller, $dns);
        $was = $seller->domain_state;
        $misses = $problem === null ? 0 : min(200, $seller->domain_misses + 1);
        // Silence says nothing. Only a name server in charge that answers without the record starts the days, and any other finding ends them.
        $gone = match ($problem) {
            'text' => $was === 'waiting' ? null : ($seller->domain_gone_at ?? now()->getTimestamp()), 'dns_silent' => $seller->domain_gone_at, default => null,
        };
        if ($problem === 'text' && $gone !== null && $gone <= now()->getTimestamp() - self::GONE) {
            $name = (string) $seller->domain;
            if (Seller::query()->whereKey($seller->id)->where(['domain' => $name, 'domain_code' => $seller->domain_code])->update(self::NONE + ['version' => DB::raw('version + 1')]) === 1) {
                Book::write($seller->id, Book::SELF, null, 'domain_gone', ['domain' => $name]);
            }

            return (string) $seller->refresh()->domain_state;
        }
        // One bad moment of a name server takes nobody off their address: three in a row do.
        if ($problem === 'approval') {
            $misses = 0;
        } elseif ($was === 'ready' && $state !== 'ready') {
            $state = $misses >= 3 ? 'lost' : 'ready';
        } elseif ($was === 'lost' && $state !== 'ready') {
            $state = 'lost';
        } elseif ($was === 'proved' && $state === 'waiting') {
            $state = 'proved';
        }
        $age = now()->getTimestamp() - (int) $seller->domain_since;
        $next = match (true) {
            $was === 'ready' && $problem !== null => 120, $state === 'ready' => 21_600, $age < 3600 => 60, $age < 86_400 => 600, default => 3600,
        };
        // Only if it is still the same name, and the same yes or no: either may have changed meanwhile.
        $done = Seller::query()->whereKey($seller->id)->where(['domain' => $seller->domain, 'domain_code' => $seller->domain_code, 'domain_ok' => $seller->domain_ok])->update(['domain_state' => $state, 'domain_problem' => $problem, 'domain_misses' => $misses, 'domain_gone_at' => $gone, 'domain_look_at' => now()->getTimestamp() + $next]);
        $seller->refresh();
        if ($done === 1 && $was !== $state) {
            in_array($state, ['ready', 'lost'], true) && Book::write($seller->id, Book::SELF, null, "domain_$state", ['domain' => (string) $seller->domain]);
            $state === 'ready' && Tell::address($seller);
            $state === 'lost' && Tell::lost($seller);
        }

        return $state;
    }

    /** @return array{string, string|null} the state, and what stands in the way */
    private static function judge(Seller $seller, Dns $dns): array
    {
        $said = $dns->text("_bloxent.$seller->domain", "bloxent=$seller->domain_code");
        if ($said !== 'right') {
            return ['waiting', $said === 'unknown' ? 'dns_silent' : 'text'];
        }
        if (! self::allowed($seller)) {
            return ['proved', 'approval'];
        }
        $way = $dns->look((string) $seller->domain, self::targets());
        if (! in_array($way['verdict'], ['right', 'spreading', 'cdn'], true)) {
            return ['proved', "way_{$way['verdict']}"];
        }
        // Only what leads to the panel, or to a public address in front of it, is ever opened from here: never something inside the network.
        // And exactly one that was judged a line before, not just any the name has.
        $address = match ($way['verdict']) {
            'right' => $way['found'][0] ?? null, 'cdn' => array_find($way['found'], fn (string $one): bool => Dns::isCloudflare($one) && Dns::isPublic($one)), default => self::targets()[0] ?? null,
        };

        return $address === null ? ['proved', 'way_unknown'] : self::open((string) $seller->domain, $address);
    }

    /** @return array{string, string|null} */
    private static function open(string $name, string $address): array
    {
        $word = bin2hex(random_bytes(8));
        try {
            $answer = Http::timeout(6)->connectTimeout(4)->withoutRedirecting()->withOptions(['proxy' => '', 'curl' => [CURLOPT_RESOLVE => ["$name:443:".(str_contains($address, ':') ? "[$address]" : $address)]]])->get("https://$name".self::PATH, ['word' => $word]);
        } catch (Throwable $trouble) {
            return ['proved', preg_match('/cURL error (35|51|58|60|77)\b/', $trouble->getMessage()) === 1 ? 'certificate' : 'closed'];
        }

        return trim($answer->body()) === self::answer($name, $word) ? ['ready', null] : ['proved', 'elsewhere'];
    }

    /** What only this panel can answer. */
    public static function answer(string $name, string $word): string
    {
        return hash_hmac('sha256', "reseller\n$name\n$word", (string) config('app.key'));
    }

    /** May a web server get a certificate for this name? Asked by the web server of the owner. */
    public static function known(string $name): bool
    {
        $seller = Seller::query()->where('domain', strtolower($name))->whereIn('domain_state', self::PROVED)->first(['id', 'domain_ok']);

        return $seller !== null && self::allowed($seller);
    }

    /** @return list<int> the machines the servers of a seller are on, or may be */
    private static function machines(Seller $seller): array
    {
        return array_values(array_unique([...$seller->nodes, ...Count::servers($seller)->pluck('node_id')->map(intval(...))->all()]));
    }

    /**
     * Wings lets a page of another address open the console and send files only if that address stands in its settings (allowed_origins).
     *
     * @return list<array{id: int, name: string, open: bool|null}> null: the node says nothing
     */
    public static function nodes(Seller $seller): array
    {
        $origin = "https://$seller->domain";

        return Node::query()->whereIn('id', self::machines($seller))->orderBy('name')->get()->map(fn (Node $node): array => ['id' => $node->id, 'name' => (string) $node->name, 'open' => Cache::remember('reseller:origin:'.$node->id.':'.sha1($origin), 120, fn (): ?bool => self::lets($node, $origin))])->values()->all();
    }

    private static function lets(Node $node, string $origin): ?bool
    {
        try {
            // The same question a browser asks. Nothing secret is in it.
            $answer = Http::timeout(3)->connectTimeout(2)->withHeaders(['Origin' => $origin, 'Access-Control-Request-Method' => 'GET'])->send('OPTIONS', $node->getConnectionAddress().'/api/system');

            return in_array($answer->header('Access-Control-Allow-Origin'), [$origin, '*'], true);
        } catch (Throwable) {
            return null;
        }
    }
}
