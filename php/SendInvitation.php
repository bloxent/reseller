<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** The part of an invitation that depends on whether the address has an account. In the queue, so that no answer is slower or faster for it. */
final class SendInvitation implements ShouldQueue
{
    use Queueable;

    // What broke off is told again by the clock.
    public int $tries = 1;

    public int $timeout = 80;

    public function __construct(public int $invitation)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        Options::fresh();
        try {
            Customers::carry($this->invitation);
        } catch (Refused $no) {
            $no->word === 'busy' || throw $no;
        }
    }
}
