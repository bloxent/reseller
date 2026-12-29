<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\User;

/**
 * Somebody who sells servers to customers of their own, and the share they do it with.
 *
 * @property int $id
 * @property int $user_id
 * @property string $state
 * @property string $reason
 * @property array<string, int|null> $limits
 * @property list<int> $eggs
 * @property list<int> $nodes
 * @property array<string, mixed> $look
 * @property string|null $sender
 * @property string|null $domain
 * @property string|null $domain_code
 * @property string|null $domain_state
 * @property string|null $domain_problem
 * @property int|null $domain_since
 * @property int|null $domain_look_at
 * @property int $domain_misses
 * @property bool $domain_ok
 * @property int|null $domain_gone_at
 * @property string|null $source
 * @property int $version
 * @property int $created_at
 * @property-read User|null $user
 */
final class Seller extends Model
{
    public const string OPEN = 'open';

    public const string PAUSED = 'paused';

    public const string STOPPED = 'stopped';

    public const array AMOUNTS = ['memory', 'cpu', 'disk', 'servers', 'ports', 'databases', 'backups'];

    public const array SIZES = ['memory', 'cpu', 'disk'];

    public const array EXTRAS = ['ports', 'databases', 'backups'];

    /** Nothing below that: 0 would mean "no limit" to the panel, and that is more than any share. */
    public const array LEAST = ['memory' => 128, 'cpu' => 10, 'disk' => 256, 'ports' => 0, 'databases' => 0, 'backups' => 0];

    protected $table = 'reseller_sellers';

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'limits' => 'array', 'eggs' => 'array', 'nodes' => 'array', 'look' => 'array', 'domain_since' => 'integer', 'domain_look_at' => 'integer', 'domain_misses' => 'integer', 'domain_ok' => 'boolean', 'domain_gone_at' => 'integer', 'version' => 'integer', 'created_at' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function limit(string $what): ?int
    {
        $limit = $this->limits[$what] ?? null;

        return $limit === null ? null : (int) $limit;
    }

    /** The name everything goes by that their customers see. */
    public function title(): string
    {
        $name = trim((string) ($this->look['name'] ?? ''));

        // Never the name of the host, and never an empty line.
        return $name !== '' ? $name : (string) ($this->user?->username ?? 'Panel');
    }

    /** Where their customers go: the own address once it works, else the one of the panel. */
    public function address(string $path = ''): string
    {
        return ($this->domain_state === 'ready' && Address::allowed($this) ? "https://$this->domain" : rtrim((string) config('app.url'), '/')).$path;
    }

    /** Raised with every change, so that two people who change the same thing do not undo each other. @param array<string, mixed> $new */
    public function put(array $new, ?int $seen = null): void
    {
        $rows = array_map(fn (mixed $one): mixed => is_array($one) ? json_encode($one, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : $one, $new);
        $done = self::query()->whereKey($this->id)->when($seen !== null, fn ($some) => $some->where('version', $seen))->update($rows + ['version' => \Illuminate\Support\Facades\DB::raw('version + 1')]);
        $done === 1 || throw new Refused('newer');
        $this->refresh();
    }
}
