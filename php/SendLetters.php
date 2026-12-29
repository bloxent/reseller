<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Fifty letters of one message, then the next fifty. */
final class SendLetters implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    public function __construct(public int $message)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        try {
            Lock::with("message-$this->message", 0, fn (): bool => Messages::some($this->message)) && self::dispatch($this->message);
        } catch (Refused $no) {
            // Somebody else is at it.
            $no->word === 'busy' || throw $no;
        }
    }
}
