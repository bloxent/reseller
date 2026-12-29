<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Contracts\Users\CompletesLogins;
use Pterodactyl\Events\Auth\DirectLogin;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Events\Server\OperationCompleted;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

final class ResellerProvider extends ExtensionProvider
{
    private const array TABLES = ['log', 'messages', 'pictures', 'servers', 'plans', 'invitations', 'people', 'sellers', 'options'];

    public function boot(): void
    {
        Named::orStop($this->id(), $this->extensionPath());
        $this->loadExtensionTranslations();
        // What the activity log says. The panel reads its own words from files, so ours are files beside them.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        $this->registerRootRoutes($this->extensionPath('routes', 'files.php'), 'look-files');
        $this->registerSchedule(fn (Schedule $schedule) => $schedule->call(Clock::run(...))->name('reseller')->everyMinute()->when(Clock::waits(...)));

        // Whose panel is this? First the address, then the person.
        $this->app->make(Kernel::class)->pushMiddleware(Welcome::class);
        $router = $this->app->make(Router::class);
        $router->pushMiddlewareToGroup('web', Gate::class);
        $router->pushMiddlewareToGroup('api', Gate::class);
        $this->wrapAction(CompletesLogins::class, fn (CompletesLogins $inner): CompletesLogins => new HoldsLogin($inner));

        $this->app->booted(function (): void {
            // After everybody else has booted, so that this comes after the look of the panel and of Roost.
            View::composer('*', static function (\Illuminate\Contracts\View\View $view): void {
                Look::paint($view);
            });
            // And before everybody else: our extension Mail would put the look of the host on the letter.
            $others = Event::getRawListeners()[MessageSending::class] ?? [];
            Event::forget(MessageSending::class);
            Event::listen(MessageSending::class, static fn (MessageSending $event): ?bool => Post::goes($event));
            foreach ($others as $one) {
                Event::listen(MessageSending::class, $one);
            }
        });
        Event::listen(static function (NotificationSending $event): void {
            Post::begins($event);
        });
        foreach ([NotificationSent::class, NotificationFailed::class, JobProcessed::class, JobExceptionOccurred::class] as $end) {
            Event::listen($end, static function (): void {
                Post::ends();
            });
        }

        // These run inside the panel's own transaction: a wish knows its server from the moment it exists, and forgets it when it goes.
        Server::created(static function (Server $server): void {
            if (Maker::$making !== null) {
                Sold::query()->whereKey(Maker::$making)->where('status', Sold::MAKING)->update(['server_id' => $server->id, 'server_uuid' => $server->uuid, 'status' => Sold::INSTALLING, 'tries' => 0, 'try_at' => now()->getTimestamp() + 120, 'changed_at' => now()->getTimestamp()]);
            }
        });
        Server::deleted(static function (Server $server): void {
            Sold::query()->where('server_id', $server->id)->where('status', Sold::READY)->delete();
            // One that is being made: whoever makes it hears why, and says it.
            Sold::query()->where('server_id', $server->id)->update(['server_id' => null]);
        });
        Server::updated(static function (Server $server): void {
            if ($server->wasChanged('owner_id') && ($sold = Sold::query()->with('seller')->where('server_id', $server->id)->first()) !== null) {
                // The host gave it to somebody. It stays in the share only while it is a server of the seller or of one of their customers.
                $theirs = $sold->seller?->user_id === $server->owner_id || Person::query()->where(['seller_id' => $sold->seller_id, 'user_id' => $server->owner_id])->exists();
                $theirs ? $sold->forceFill(['user_id' => $server->owner_id])->save() : $sold->delete();
                Book::write($sold->seller_id, Book::HOST, null, $theirs ? 'moved' : 'taken', ['server' => (string) $server->name]);
            }
        });
        Server::updated(static function (Server $server): void {
            if (Servers::$own || ! $server->wasChanged('status') || $server->status !== null) {
                return;
            }
            $sold = Sold::query()->where('server_id', $server->id)->where('status', Sold::READY);
            // The host has opened it: from then on it is not a pause of the seller.
            if ($server->getOriginal('status') === Server::STATUS_SUSPENDED && ! request()->is('api/remote/*')) {
                $sold->where(fn (Builder $any) => $any->where('paused_by', 'seller')->orWhere('held', true))->update(['paused_by' => null, 'held' => false, 'reason' => '', 'paused_at' => null]);

                return;
            }
            // A node reports that something is over (a backup is back, an installation is done), and the panel forgets the pause with it. Nobody
            // has opened anything: it is paused again.
            $id = $sold->where(fn (Builder $any) => $any->whereNotNull('paused_by')->orWhere('held', true))->value('id');
            if ($id !== null) {
                Sold::query()->whereKey($id)->where(fn (Builder $any) => $any->whereNotNull('paused_by')->orWhere('held', true))->update(['todo' => 'pause', 'tries' => 0, 'try_at' => now()->getTimestamp()]);
                MakeServer::dispatch((int) $id)->delay(2);
            }
        });
        User::created(static function (User $user): void {
            Customers::made($user);
        });
        User::updated(static function (User $user): void {
            $user->wasChanged('root_admin') && $user->root_admin && Customers::raised($user);
        });
        // Whoever chooses a password or signs in has accepted.
        Event::listen(static function (PasswordReset $done): void {
            // A sign-in never fails because of us: the next one says it again.
            $done->user instanceof User && rescue(fn () => Customers::joined($done->user));
        });
        Event::listen(static function (DirectLogin $done): void {
            rescue(fn () => Customers::joined($done->user));
        });
        User::deleted(static function (User $user): void {
            Person::query()->where('user_id', $user->id)->delete();
            Sold::query()->where('user_id', $user->id)->update(['user_id' => null]);
            $seller = Seller::query()->where('user_id', $user->id)->first();
            $seller === null || Host::forget($seller);
        });
        Event::listen(static function (OperationCompleted $done): void {
            if ($done->operation === 'install' && ($id = Sold::query()->where('server_uuid', $done->serverUuid)->where('status', Sold::INSTALLING)->value('id')) !== null) {
                // A moment later: the node is still busy with its own end of the installation.
                MakeServer::dispatch($id)->delay(2);
            }
        });
        // Servers and accounts stay as they are. The book goes with the extension.
        Event::listen(static function (ExtensionRemoved $removed): void {
            if ($removed->identifier === 'reseller') {
                foreach (self::TABLES as $table) {
                    Schema::dropIfExists("reseller_$table");
                }
                DB::table('migrations')->where('migration', '2026_12_28_200000_create_reseller_tables')->delete();
            }
        });
    }
}
