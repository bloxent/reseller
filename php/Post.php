<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use Pterodactyl\Models\User;
use Pterodactyl\Notifications\AccountCreated;
use Pterodactyl\Notifications\AddedToServer;
use Pterodactyl\Notifications\RemovedFromServer;
use Pterodactyl\Notifications\SendPasswordReset;
use Pterodactyl\Notifications\ServerInstalled;
use Symfony\Component\Mime\Address as Sender;
use Throwable;

/**
 * Whatever is not for a customer speaks for the host, also when it was asked for at the address of a seller: without that, a link with a token in
 * it would lead there. Every letter to a customer of a seller goes out in the name of the seller, whoever writes it: the panel, or another extension. While it is
 * written the panel goes by another name and address; a worker of the queue lives long, so both are put back at once.
 */
final class Post
{
    /** @var array{seller: Seller|null, user: mixed, what: Notification, name: mixed}|null */
    private static ?array $now = null;

    public static function begins(NotificationSending $event): void
    {
        self::ends();
        // Every kind of letter, and every reader: also a plain address without an account.
        if ($event->channel !== 'mail') {
            return;
        }
        $seller = null;
        try {
            $seller = $event->notifiable instanceof User ? Brand::of($event->notifiable) : null;
        } catch (Throwable $trouble) {
            report($trouble);
        }
        if ($seller === null && Brand::host() === null) {
            return;
        }
        self::$now = ['seller' => $seller, 'user' => $event->notifiable, 'what' => $event->notification, 'name' => config('app.name')];
        $address = $seller?->address() ?? rtrim((string) config('app.url'), '/');
        config(['app.name' => $seller?->title() ?? Brand::host()]);
        URL::useOrigin($address);
        URL::forceScheme((string) parse_url($address, PHP_URL_SCHEME));
    }

    /** A letter is being written, and its name is settled: pages are drawn in another one (see Look::paint). */
    public static function writes(): bool
    {
        return self::$now !== null;
    }

    public static function ends(): void
    {
        if (self::$now === null) {
            return;
        }
        config(['app.name' => self::$now['name']]);
        self::$now = null;
        URL::useOrigin(null);
        URL::forceScheme(str_starts_with((string) config('app.url'), 'https:') ? 'https' : null);
    }

    /** Before anybody else has touched it. A letter that cannot be written in the name of the seller does not go out at all: false holds it back. */
    public static function goes(MessageSending $event): ?bool
    {
        if ((self::$now['seller'] ?? null) === null) {
            return null;
        }
        ['seller' => $seller, 'user' => $user, 'what' => $what] = self::$now;
        try {
            $message = $event->message;
            // Our extension Mail leaves letters with this mark as they are: its look and its logo are those of the host.
            $event->data['__mailx'] = true;
            $from = $seller->sender ?: ($message->getFrom()[0] ?? null)?->getAddress() ?: (string) config('mail.from.address');
            $message->from(new Sender($from, $seller->title()));
            $support = (string) Look::of($seller)['support'];
            filter_var($support, FILTER_VALIDATE_EMAIL) === false ? $message->getHeaders()->remove('Reply-To') : $message->replyTo($support);
            $doc = self::doc($seller, $user, $what, $event->data, (string) $message->getSubject());
            $doc === null || Frame::into($message, $seller, $doc);

            return null;
        } catch (Throwable $trouble) {
            report($trouble);

            return false;
        }
    }

    /**
     * What the panel wrote, in the language of the reader. A letter we do not know keeps its words; one that is a finished page of another
     * extension keeps that page.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    public static function doc(Seller $seller, User $user, Notification $what, array $data, string $subject): ?array
    {
        $language = Person::speaks($user);
        $say = fn (string $key, array $names = []): string => Words::say($key, $names + ['app' => $seller->title(), 'name' => $user->username], $language, 'mail');
        $url = is_string($data['actionUrl'] ?? null) ? $data['actionUrl'] : null;
        $doc = fn (string $kind, array $names = [], array $more = []): array => ['language' => $language, 'subject' => $say("{$kind}_subject", $names), 'hello' => $say('hello', $names), 'lines' => [$say("{$kind}_text", $names)]] + $more + ($url === null ? [] : ['button' => $say("{$kind}_button", $names), 'url' => $url]);

        return match (true) {
            $what instanceof Letter => $what->doc($seller, $user),
            $what instanceof AccountCreated => $doc($url === null ? 'account_done' : 'account', [], ['facts' => [$say('fact_name') => $user->username, $say('fact_email') => $user->email]]),
            $what instanceof SendPasswordReset => $doc('reset', [], ['after' => [$say('reset_after')]]),
            $what instanceof AddedToServer => $doc('added', ['server' => (string) ($what->server['name'] ?? '')]),
            $what instanceof RemovedFromServer => $doc('gone', ['server' => (string) ($what->server['name'] ?? '')]),
            $what instanceof ServerInstalled => $doc('installed', ['server' => (string) $what->server->name]),
            isset($data['introLines']) => ['language' => $language, 'subject' => $subject, 'lines' => array_map(strval(...), array_values((array) $data['introLines'])), 'after' => array_map(strval(...), array_values((array) ($data['outroLines'] ?? [])))]
                + (is_string($data['greeting'] ?? null) && $data['greeting'] !== '' ? ['hello' => $data['greeting']] : []) + ($url !== null && is_string($data['actionText'] ?? null) ? ['button' => $data['actionText'], 'url' => $url] : []),
            default => null,
        };
    }
}
