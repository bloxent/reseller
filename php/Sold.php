<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * A server a seller has made, from the wish until it is gone.
 *
 * @property int $id
 * @property int $seller_id
 * @property int|null $user_id
 * @property int|null $server_id
 * @property string|null $server_uuid
 * @property int|null $plan_id
 * @property string $name
 * @property string $status
 * @property array<string, mixed> $spec
 * @property string|null $problem
 * @property string|null $paused_by
 * @property bool $held
 * @property string $reason
 * @property int|null $paused_at
 * @property string|null $todo
 * @property int $tries
 * @property int|null $try_at
 * @property string $press
 * @property int $created_at
 * @property int $changed_at
 * @property-read Server|null $server
 * @property-read User|null $user
 * @property-read Seller|null $seller
 */
final class Sold extends Model
{
    public const string MAKING = 'making';

    /** The node installs it. */
    public const string INSTALLING = 'installing';

    public const string READY = 'ready';

    /** Broken off, and its rest still has to be taken from a node that does not answer. It takes nothing from the share any more. */
    public const string CLEARING = 'clearing';

    public const string FAILED = 'failed';

    protected $table = 'reseller_servers';

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['seller_id' => 'integer', 'user_id' => 'integer', 'server_id' => 'integer', 'plan_id' => 'integer', 'spec' => 'array', 'held' => 'boolean', 'paused_at' => 'integer', 'tries' => 'integer', 'try_at' => 'integer', 'created_at' => 'integer', 'changed_at' => 'integer'];
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Seller, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    /** From one state to the next, and only if nobody else was faster. @param list<string>|string $from @param array<string, mixed> $more */
    public function go(array|string $from, string $to, array $more = []): bool
    {
        $done = self::query()->whereKey($this->id)->whereIn('status', (array) $from)->update(['status' => $to, 'changed_at' => now()->getTimestamp()] + $more) === 1;
        $done && $this->refresh();

        return $done;
    }
}
