<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Models\User;

/** The shop window of a seller, and how it gets into the pages of the panel. */
final class Look
{
    public const array START = ['name' => '', 'colour' => Palette::COLOUR, 'ground' => Palette::GROUND, 'logo' => null, 'icon' => null, 'support' => '', 'help' => ''];

    /** What Roost says for the host, by the names of its settings. */
    private const array ROOST = ['signinTitle', 'signinText', 'signinHello', 'signinButton', 'signinPicture', 'footer', 'picture'];

    /** The shape of Roost's lists without anything in them. */
    private const array LISTS = ['alerts' => [], 'links' => [], 'icons' => [], 'worlds' => [], 'boards' => ['home' => [], 'server' => []], 'order' => [], 'hidden' => [], 'rules' => [], 'words' => [], 'folders' => []];

    /** @return array<string, mixed> */
    public static function of(Seller $seller): array
    {
        return array_intersect_key($seller->look, self::START) + self::START;
    }

    /** @param array<string, mixed> $asked */
    public static function save(Seller $seller, User $by, array $asked): void
    {
        Customers::may($seller);
        $asked = Validator::make($asked, ['version' => ['required', 'integer'], 'name' => ['required', 'string', 'max:40', 'regex:/[^\s]/u', 'not_regex:/[\x00-\x1f\x7f<>]/u'], 'colour' => ['required', 'string', 'regex:/^#[0-9a-f]{6}$/D'], 'ground' => ['required', 'string', 'regex:/^#[0-9a-f]{6}$/D'],
            'logo' => ['nullable', 'string', 'regex:/^[a-f0-9]{40}$/D'], 'icon' => ['nullable', 'string', 'regex:/^[a-f0-9]{40}$/D'], 'support' => ['nullable', 'string', 'max:191'], 'help' => ['nullable', 'string', 'max:2000']])->validate();
        $new = array_map(fn (mixed $one): mixed => is_string($one) ? trim($one) : $one, array_intersect_key($asked, self::START)) + ['logo' => null, 'icon' => null];
        $new['support'] = (string) ($new['support'] ?? '');
        $new['help'] = (string) ($new['help'] ?? '');
        self::support($new['support']);
        foreach (['logo', 'icon'] as $one) {
            $new[$one] === null || Pictures::has($seller, $new[$one]) || throw new Refused('picture_gone');
        }
        $seller->put(['look' => $new], (int) $asked['version']);
        Book::write($seller->id, Book::SELLER, $by, 'look', ['name' => $new['name']]);
    }

    /** An e-mail address or a web page, nothing that runs. */
    private static function support(string $typed): void
    {
        $typed === '' || filter_var($typed, FILTER_VALIDATE_EMAIL) !== false || (preg_match('~^https?://~i', $typed) === 1 && filter_var($typed, FILTER_VALIDATE_URL) !== false) || throw new Refused('support');
    }

    /** What pages may know about it. @return array<string, mixed> */
    public static function show(Seller $seller): array
    {
        $look = self::of($seller);

        return ['logo' => Pictures::url($look['logo']), 'icon' => Pictures::url($look['icon']), 'name' => $seller->title()] + ['logo_id' => $look['logo'], 'icon_id' => $look['icon']] + $look;
    }

    /** After the panel and its theme have said how the page looks. */
    public static function paint(View $view): void
    {
        $data = $view->getData();
        // The panel gives this to every view, also to those of letters.
        if (Post::writes() || ! isset($data['siteConfiguration'], $data['theme'])) {
            return;
        }
        $user = auth()->user();
        $seller = Brand::now($user instanceof User ? $user : null);
        if ($seller === null) {
            return;
        }
        $look = self::of($seller);
        $site = $data['siteConfiguration'];
        $site['name'] = $seller->title();
        $site['logo'] = Pictures::url($look['logo']);
        $site['extensions'] = array_values(array_map(self::blank(...), array_filter((array) ($site['extensions'] ?? []), fn (array $one): bool => ! Hidden::is((string) $one['id']))));
        if (is_array($site['theme'] ?? null)) {
            $site['theme']['settings'] = (object) self::roost((array) $site['theme']['settings']);
        }
        config(['app.name' => $seller->title()]);
        $view->with('siteConfiguration', $site)->with('extensionHead', self::head($look));
    }

    /** What the owner has written into Roost speaks for the host. @param array<string, mixed> $settings @return array<string, mixed> */
    private static function roost(array $settings): array
    {
        $usual = class_exists(\Roost\Look::class) ? rescue(fn (): array => \Roost\Look::declared(), [], false) : [];
        foreach (self::ROOST as $one) {
            if (array_key_exists($one, $settings)) {
                $settings[$one] = $usual[$one]['default'] ?? (is_string($settings[$one]) ? '' : $settings[$one]);
            }
        }

        return $settings;
    }

    /** @param array<string, mixed> $one @return array<string, mixed> */
    private static function blank(array $one): array
    {
        if ($one['id'] === 'roost') {
            $config = (array) ($one['config'] ?? []);
            foreach (['content', 'guest'] as $list) {
                isset($config[$list]) && $config[$list] = self::LISTS;
            }
            $one['config'] = (object) $config;
        }

        return $one;
    }

    /** @param array<string, mixed> $look */
    private static function head(array $look): Htmlable
    {
        $icon = Pictures::url($look['icon'] ?? $look['logo']);

        return new class($icon, Palette::css($look['colour'], $look['ground'])) implements Htmlable
        {
            public function __construct(private readonly ?string $icon, private readonly string $css) {}

            /** The layout asks before it draws its own ones. */
            public function replaces(string $tag, string $key): bool
            {
                return in_array("$tag:$key", ['link:manifest', 'link:mask-icon', 'meta:msapplication-config'], true) || ($this->icon !== null && in_array("$tag:$key", ['link:icon', 'link:shortcut icon', 'link:apple-touch-icon'], true));
            }

            public function toHtml(): string
            {
                $icon = $this->icon === null ? '' : '<link rel="icon" href="'.e($this->icon).'"><link rel="shortcut icon" href="'.e($this->icon).'"><link rel="apple-touch-icon" href="'.e($this->icon).'">';

                return "$icon<style id=\"shop-look\">$this->css</style>";
            }
        };
    }
}
