<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Pterodactyl\Models\User;

/** A letter of ours. To a customer it is drawn by Frame, in the look of their seller (see Post); to a seller it is a letter of the panel. */
final class Letter extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    /** @param array<string, string> $names @param string $path a page of the panel; the address is found when the letter is written */
    public function __construct(public string $kind, public array $names, public string $path)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(User $to): MailMessage
    {
        $language = Person::speaks($to);
        $names = $this->names($language) + ['app' => (string) config('app.name'), 'name' => $to->username];
        $say = fn (string $key): string => Words::say($key, $names, $language, 'mail');

        return (new MailMessage)->subject($say("{$this->kind}_subject"))->greeting($say('hello'))->line($say("{$this->kind}_text"))->action($say('open'), url($this->path));
    }

    /** @return array<string, mixed> */
    public function doc(Seller $seller, User $to): array
    {
        $language = Person::speaks($to);
        $names = $this->names($language) + ['app' => $seller->title(), 'name' => $to->username];
        $say = fn (string $key): string => Words::say($key, $names, $language, 'mail');
        // What a seller writes to their customers stands there as they wrote it.
        $own = $this->kind === 'message';
        $reason = trim($this->names['reason'] ?? '');

        return ['language' => $language, 'subject' => $own ? $this->names['title'] : $say("{$this->kind}_subject"), 'hello' => $say('hello'), 'lines' => $own ? [$this->names['text']] : [$say("{$this->kind}_text")], 'button' => $say('open'), 'url' => $seller->address($this->path)]
            + ($reason === '' ? [] : ['facts' => [$say('fact_reason') => $reason]]);
    }

    /** @return array<string, string> */
    private function names(string $language): array
    {
        return ['why' => isset($this->names['why']) ? Words::why($this->names['why'], $language) : ''] + $this->names;
    }
}
