<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Http\Client\RequestException;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Contracts\Servers\TogglesServerSuspension;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Throwable;

/** Brings a wish to its end, step by step, in the queue. Whatever breaks off in the middle goes on from there or is cleared away. */
final class Maker
{
    private const int TRIES = 5;

    /** Minutes an installation may take. */
    private const int INSTALL = 120;

    /** While the panel makes a server: which wish it is for. */
    public static ?int $making = null;

    public static function step(int $id): void
    {
        $sold = Sold::query()->find($id);
        if ($sold === null) {
            return;
        }
        match ($sold->status) {
            Sold::MAKING => self::make($sold),
            Sold::INSTALLING => self::installed($sold),
            Sold::CLEARING => self::clear($sold),
            default => null,
        };
        $sold->refresh()->todo === null || self::hold($sold);
    }

    private static function make(Sold $sold): void
    {
        // Written before it is tried: whoever is killed in the middle every time stops after a few.
        if ($sold->tries >= self::TRIES) {
            self::fail($sold, 'stuck');

            return;
        }
        $sold->forceFill(['tries' => $sold->tries + 1, 'try_at' => now()->getTimestamp() + 90])->save();
        try {
            $seller = $sold->seller ?? throw new Refused('gone');
            $user = $sold->user ?? throw new Refused('gone');
            $egg = Egg::query()->with('variables', 'tags')->find($sold->spec['egg']) ?? throw new Refused('egg');
            // One after the other: two at the same moment would both see the last port and the last room on a machine.
            Lock::with('making', 30, function () use ($sold, $seller, $egg, $user): void {
                $size = $sold->spec['size'];
                $place = Place::find($seller, $egg, $size);
                self::$making = $sold->id;
                try {
                    app(CreatesServers::class)->create([
                        'name' => $sold->name, 'description' => '', 'owner_id' => $user->id, 'egg_id' => $egg->id, 'image' => $sold->spec['image'], 'startup' => $egg->startup, 'environment' => $sold->spec['values'],
                        'memory' => $size['memory'], 'disk' => $size['disk'], 'cpu' => $size['cpu'], 'swap' => 0, 'io' => 500, 'oom_disabled' => false, 'database_limit' => $size['databases'], 'backup_limit' => $size['backups'],
                        'allocation_limit' => 1 + $size['ports'], 'allocation_id' => $place->port, 'allocation_additional' => [], 'start_on_completion' => true,
                    ]);
                } finally {
                    self::$making = null;
                }
            });
        } catch (Refused $no) {
            // Somebody else makes one at this moment: the clock comes by again, and this was no try.
            $no->word === 'busy' ? $sold->forceFill(['tries' => $sold->tries - 1, 'try_at' => now()->getTimestamp()])->save() : self::fail($sold, $no->word);
        } catch (DaemonConnectionException) {
            self::fail($sold, 'node');
        } catch (Throwable $problem) {
            report($problem);
            self::fail($sold, 'panel');
        }
    }

    /** The node is done, one way or the other, or it has been silent for a while. */
    private static function installed(Sold $sold): void
    {
        $server = $sold->server;
        if ($server === null) {
            self::fail($sold, 'deleted');

            return;
        }
        if (in_array($server->status, [Server::STATUS_INSTALL_FAILED, Server::STATUS_REINSTALL_FAILED], true)) {
            self::fail($sold, 'install');

            return;
        }
        if ($server->status === null || $server->isSuspended()) {
            if ($sold->go(Sold::INSTALLING, Sold::READY, ['tries' => 0, 'try_at' => null])) {
                Book::write($sold->seller_id, Book::SELF, null, 'made', ['server' => $server->name]);
                Tell::ready($sold, $server);
            }

            return;
        }
        // Still at it. Does the node know this server at all? Whoever was cut off between the panel and the node left it only here.
        try {
            Daemon::server($server)->details();
        } catch (DaemonConnectionException $trouble) {
            if ($trouble->getPrevious() instanceof RequestException && $trouble->getPrevious()->response->status() === 404) {
                self::fail($sold, 'node');

                return;
            }
        }
        if ($sold->changed_at < now()->getTimestamp() - 60 * self::INSTALL) {
            self::fail($sold, 'install_long');

            return;
        }
        $sold->forceFill(['try_at' => now()->getTimestamp() + 120])->save();
    }

    /** No server: what was begun is taken away, and the share is as before. */
    private static function fail(Sold $sold, string $why): void
    {
        $sold->refresh();
        $to = $sold->server_id === null ? Sold::FAILED : Sold::CLEARING;
        if (! $sold->go([Sold::MAKING, Sold::INSTALLING], $to, ['problem' => $why, 'tries' => 0, 'todo' => null, 'try_at' => $to === Sold::CLEARING ? now()->getTimestamp() : null])) {
            return;
        }
        Book::write($sold->seller_id, Book::SELF, null, 'failed', ['server' => $sold->name, 'why' => $why]);
        $to === Sold::CLEARING && self::clear($sold);
        Tell::failed($sold);
    }

    /** Takes the rest from its node. As long as the node does not answer it is tried again, for a day; then only the panel forgets it. */
    private static function clear(Sold $sold): void
    {
        $server = $sold->server()->first();
        if ($server !== null) {
            try {
                app(DeletesServers::class)->withForce($sold->changed_at < now()->getTimestamp() - 86_400)->delete($server);
            } catch (Throwable $trouble) {
                $trouble instanceof DaemonConnectionException || report($trouble);
                $sold->forceFill(['try_at' => now()->getTimestamp() + 300])->save();

                return;
            }
        }
        $sold->go(Sold::CLEARING, Sold::FAILED, ['server_id' => null, 'try_at' => null]);
    }

    /** Pausing or opening that the host has ordered for all servers of a seller. A node that is away is asked again until it answers. */
    private static function hold(Sold $sold): void
    {
        $server = $sold->server()->first();
        if ($server === null || $sold->status !== Sold::READY) {
            // One that is not ready yet is paused as soon as it is.
            $sold->status === Sold::READY || in_array($sold->status, [Sold::MAKING, Sold::INSTALLING], true) || $sold->forceFill(['todo' => null, 'try_at' => null])->save();

            return;
        }
        // The host may order the opposite while the node is being asked. Then their word stands, and what was finished here says nothing any more.
        $todo = $sold->todo;
        $same = Sold::query()->whereKey($sold->id)->where('todo', $todo);
        Servers::$own = true;
        try {
            app(TogglesServerSuspension::class)->toggle($server, $todo === 'pause' ? TogglesServerSuspension::ACTION_SUSPEND : TogglesServerSuspension::ACTION_UNSUSPEND);
            $same->update(['todo' => null, 'try_at' => null, 'tries' => 0]) === 1 || MakeServer::dispatch($sold->id)->delay(2);
        } catch (Throwable $trouble) {
            $trouble instanceof DaemonConnectionException || report($trouble);
            $same->update(['try_at' => now()->getTimestamp() + min(3600, 120 * (1 + $sold->tries)), 'tries' => min(100, $sold->tries + 1)]);
        } finally {
            Servers::$own = false;
        }
    }
}
