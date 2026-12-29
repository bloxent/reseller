<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Http\Request;
use Pterodactyl\Models\User;

/** Whose panel somebody believes to be on: first by the address they came to, else by whose customer they are. */
final class Brand
{
    private const string MARK = 'reseller.shop';

    private const string HOST = 'reseller.host';

    /** The seller whose address this request came to. */
    public static function shop(?Request $request = null): ?Seller
    {
        return ($request ?? request())->attributes->get(self::MARK);
    }

    /** @param string $host the name of the panel itself, which stands nowhere else while the request lasts */
    public static function at(Request $request, Seller $seller, string $host): void
    {
        $request->attributes->set(self::MARK, $seller);
        self::speaks($request, $host);
    }

    /** This request speaks in the name of a seller: at their address, or because one of their customers asks. */
    public static function speaks(Request $request, string $host): void
    {
        $request->attributes->has(self::HOST) || $request->attributes->set(self::HOST, $host);
    }

    /** The name of the panel itself while a request speaks in the name of a seller, else null. */
    public static function host(): ?string
    {
        return request()->attributes->get(self::HOST);
    }

    /** Whose customer this is. Sellers and administrators are nobody's: what they get speaks for the host and leads to the host. */
    public static function of(?User $user): ?Seller
    {
        return $user === null || $user->root_admin || Seller::query()->where('user_id', $user->id)->exists() ? null : Seller::query()->with('user')->whereIn('id', Person::query()->where('user_id', $user->id)->select('seller_id'))->first();
    }

    /** May this account be signed in at the address of this seller? */
    public static function in(User $user, Seller $shop): bool
    {
        return ! $user->root_admin && ($shop->user_id === $user->id || Person::query()->where(['seller_id' => $shop->id, 'user_id' => $user->id])->exists());
    }

    /** Whom this page is drawn for. */
    public static function now(?User $user): ?Seller
    {
        return self::shop() ?? self::of($user);
    }
}
