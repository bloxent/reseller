<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Support\Facades\RateLimiter;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/** Who hears of what. Customers get letters in the name of their seller, and never a word through the bot of the host. */
final class Tell
{
    public static function ready(Sold $sold, Server $server): void
    {
        self::customer($sold->user, 'ready', ['server' => (string) $server->name], "/server/$server->uuidShort");
    }

    public static function paused(Sold $sold, Server $server): void
    {
        self::few($sold) && self::customer($sold->user, 'paused', ['server' => (string) $server->name, 'reason' => $sold->reason], "/server/$server->uuidShort");
    }

    public static function opened(Sold $sold, Server $server): void
    {
        self::few($sold) && self::customer($sold->user, 'opened', ['server' => (string) $server->name], "/server/$server->uuidShort");
    }

    /** Pausing and opening is a button. Six letters a day for one server say enough; the page of the customer always says how it is. */
    private static function few(Sold $sold): bool
    {
        return RateLimiter::attempt("reseller:pause:$sold->id", 6, fn (): bool => true, 86_400);
    }

    public static function deleted(Seller $seller, ?User $user, string $name): void
    {
        self::customer($user, 'deleted', ['server' => $name], '/');
    }

    public static function failed(Sold $sold): void
    {
        self::seller($sold->seller, 'failed', ['server' => $sold->name, 'why' => (string) $sold->problem], '/account/customers?tab=servers');
    }

    public static function share(Seller $seller): void
    {
        self::seller($seller, 'share', []);
    }

    public static function held(Seller $seller): void
    {
        self::seller($seller, "held_$seller->state", ['reason' => $seller->reason === '' ? '-' : $seller->reason]);
    }

    /** One server the host keeps paused (kept), or does not any more: it is open (let) or as the seller had paused it (yours). */
    public static function one(Seller $seller, string $kind, string $server): void
    {
        self::seller($seller, $kind, ['server' => $server], '/account/customers?tab=servers');
    }

    public static function address(Seller $seller): void
    {
        self::seller($seller, 'address', ['domain' => (string) $seller->domain], '/account/customers?tab=look');
    }

    public static function lost(Seller $seller): void
    {
        self::seller($seller, 'lost', ['domain' => (string) $seller->domain], '/account/customers?tab=look');
        Zrzur::event('lost', null, ['domain' => (string) $seller->domain, 'user' => (string) $seller->user?->username], Words::page('/panel/reseller'));
    }

    /** @param array<string, string> $names */
    private static function customer(?User $user, string $kind, array $names, string $path): void
    {
        // A server of the seller needs no letter to the seller.
        if ($user !== null && Person::query()->where('user_id', $user->id)->exists()) {
            rescue(fn () => $user->notify(new Letter($kind, $names, $path)));
        }
    }

    /** @param array<string, string> $names */
    private static function seller(?Seller $seller, string $kind, array $names, string $path = '/account/customers'): void
    {
        $user = $seller?->user;
        if ($user === null) {
            return;
        }
        try {
            $language = Words::known($user->language);
            $words = isset($names['why']) ? ['why' => Words::why($names['why'], $language)] + $names : $names;
            Zrzur::person($user, str_starts_with($kind, 'held') ? 'held' : (in_array($kind, ['kept', 'let', 'yours'], true) ? 'one' : $kind), $words, Words::page($path)) || $user->notify(new Letter($kind, $names, $path));
        } catch (Throwable $trouble) {
            report($trouble);
        }
    }
}
