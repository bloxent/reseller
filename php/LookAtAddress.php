<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Looks at the address of one seller. Name servers can be slow, so it is no work for a page. */
final class LookAtAddress implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    public function __construct(public int $seller) {}

    public function handle(): void
    {
        $seller = Seller::query()->with('user')->find($this->seller);
        Options::fresh();
        Cache::put(Address::looking($this->seller), 1, 90);
        try {
            $seller === null || Address::look($seller);
        } catch (Refused $no) {
            // Another worker is looking at this moment.
            $no->word === 'busy' || throw $no;
        } finally {
            Cache::forget(Address::looking($this->seller));
        }
    }
}
