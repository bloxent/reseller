<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** What the scheduler of the panel calls every minute. The work itself goes to the queue. */
final class Clock
{
    /** Asked before anything starts. */
    public static function waits(): bool
    {
        try {
            $now = now()->getTimestamp();

            return self::invitations($now)->exists() || Sold::query()->where('try_at', '<=', $now)->exists() || Seller::query()->where('domain_look_at', '<=', $now)->exists() || DB::table('reseller_messages')->whereNotNull('sent_to')->where('at', '<', $now - 300)->exists()
                || ((int) now()->format('i') === 41 && Cache::add('reseller:tidied', 1, 86_000));
        } catch (Throwable) {
            // The tables are not there yet, or not any more.
            return false;
        }
    }

    /** One that cannot be carried out is given up after a day. @return Builder<Invitation> */
    private static function invitations(int $now): Builder
    {
        return Invitation::query()->where('work_at', '<=', $now)->where(fn (Builder $some) => $some->where('withdrawn', true)->orWhere('sent_at', '>', $now - 86_400));
    }

    public static function run(): void
    {
        $now = now()->getTimestamp();
        foreach (Sold::query()->where('try_at', '<=', $now)->orderBy('try_at')->limit(50)->pluck('id') as $id) {
            MakeServer::dispatch((int) $id);
        }
        foreach (Seller::query()->where('domain_look_at', '<=', $now)->limit(30)->pluck('id') as $id) {
            // The look itself says when the next one is due. Until then nobody asks again.
            Seller::query()->whereKey($id)->update(['domain_look_at' => $now + 300]);
            LookAtAddress::dispatch((int) $id);
        }
        foreach (self::invitations($now)->limit(50)->pluck('id') as $id) {
            Invitation::query()->whereKey($id)->update(['work_at' => $now + 600]);
            SendInvitation::dispatch((int) $id);
        }
        // A worker that was stopped in the middle of a message.
        DB::table('reseller_messages')->whereNotNull('sent_to')->where('at', '<', $now - 300)->limit(10)->pluck('id')->each(fn (int $id) => SendLetters::dispatch($id));
        if ((int) now()->format('i') === 41) {
            Pictures::tidy();
            Book::tidy();
            Sold::query()->where('status', Sold::FAILED)->where('changed_at', '<', $now - 30 * 86_400)->delete();
        }
    }
}
