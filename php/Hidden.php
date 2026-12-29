<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Http\Request;
use Pterodactyl\Services\Extensions\ExtensionManifest;
use Pterodactyl\Services\Extensions\ExtensionRepository;

/** What a seller's customers see of the other extensions of the panel. Whatever speaks for the host, or may, is not there for them. */
final class Hidden
{
    /** These sell, write, tell or show something in the name of the host. */
    private const array HOST = ['shop', 'creator', 'support', 'news', 'pages', 'signup', 'signin', 'plans', 'fleet', 'splitter', 'status', 'zrzurbot', 'mail', 'staff', 'network', 'hooks', 'aiaccess', 'helper'];

    /** Also these: what the owner says goes first. */
    public static function is(string $id): bool
    {
        if ($id === 'reseller') {
            return false;
        }
        $said = Options::get('extensions')[$id] ?? null;
        if ($said !== null) {
            return ! $said;
        }
        $one = app(ExtensionRepository::class)->enabled()->get($id);

        return $one instanceof ExtensionManifest && self::usual($one);
    }

    public static function usual(ExtensionManifest $one): bool
    {
        if ($one->isTheme()) {
            return false;
        }

        // One we do not know: with a page beside the servers, or a public one, it may speak for the host.
        return in_array($one->id, self::HOST, true) || $one->rootPrefixes !== [] || array_any($one->screens, fn (mixed $screen): bool => in_array(((array) $screen)['area'] ?? '', ['account', 'dashboard'], true));
    }

    /** The extension this address belongs to. */
    public static function asked(Request $request): ?string
    {
        $path = $request->decodedPath();
        if (preg_match('~^(?:api/client/(?:servers/[^/]+/)?)?extensions/([a-z][a-z0-9-]*)(?:/|$)~D', $path, $found) === 1) {
            return $found[1];
        }
        $first = strtok($path, '/');

        return app(ExtensionRepository::class)->enabled()->first(fn (ExtensionManifest $one): bool => in_array($first, $one->rootPrefixes, true))?->id;
    }

    /** For the page of the administrators. @return list<array<string, mixed>> */
    public static function all(): array
    {
        return app(ExtensionRepository::class)->enabled()->reject(fn (ExtensionManifest $one): bool => $one->id === 'reseller' || $one->isTheme() || ! ($one->hasUi() || $one->rootPrefixes !== []))
            ->map(fn (ExtensionManifest $one): array => ['id' => $one->id, 'name' => $one->name, 'shown' => ! self::is($one->id), 'usual' => ! self::usual($one)])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }
}
