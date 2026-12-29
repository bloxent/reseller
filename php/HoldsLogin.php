<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Http\Request;
use Pterodactyl\Contracts\Users\CompletesLogins;
use Pterodactyl\Data\LoginCheckpoint;
use Pterodactyl\Data\LoginResult;
use Pterodactyl\Http\Controllers\Auth\AbstractLoginController;
use Pterodactyl\Models\User;

/** At the address of a seller only they and their customers can sign in. Everybody else hears what a wrong password hears. */
final readonly class HoldsLogin implements CompletesLogins
{
    public function __construct(private CompletesLogins $inner) {}

    public function complete(User $user): LoginResult
    {
        $this->check($user);

        return $this->inner->complete($user);
    }

    public function establish(User $user): LoginResult
    {
        $this->check($user);

        return $this->inner->establish($user);
    }

    public function pendingCheckpoint(): ?LoginCheckpoint
    {
        return $this->inner->pendingCheckpoint();
    }

    private function check(User $user): void
    {
        $shop = Brand::shop();
        if ($shop === null || Brand::in($user, $shop)) {
            return;
        }
        // The panel's own "no": it counts the try and tells the log, so that a right password looks like a wrong one in every way.
        (new class extends AbstractLoginController
        {
            public function no(Request $request, User $user): never
            {
                $this->sendFailedLoginResponse($request, $user);
            }
        })->no(request(), $user);
    }
}
