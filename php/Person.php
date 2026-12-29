<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\User;

/**
 * A customer of a seller.
 *
 * @property int $id
 * @property int $seller_id
 * @property int $user_id
 * @property bool $guest
 * @property string|null $made the account as it was when an invitation of this seller made it (see print); null: none has made it
 * @property string $note
 * @property string|null $language
 * @property int|null $invited_at
 * @property int $created_at
 * @property-read User|null $user
 * @property-read Seller|null $seller
 */
final class Person extends Model
{
    protected $table = 'reseller_people';

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['seller_id' => 'integer', 'user_id' => 'integer', 'guest' => 'boolean', 'invited_at' => 'integer', 'joined_at' => 'integer', 'created_at' => 'integer'];
    }

    /** Those a seller sees. Whoever has not signed in yet is none of them: only the queue knows that there is an account. @return Builder<self> */
    public static function joined(Seller $seller): Builder
    {
        return self::query()->where('seller_id', $seller->id)->whereNotNull('joined_at');
    }

    /** The language of letters to somebody: their own choice in the panel, or the one they were invited in as long as the panel does not have it. */
    public static function speaks(User $user): string
    {
        $asked = $user->language === 'en' ? self::query()->where('user_id', $user->id)->value('language') : null;

        return Words::known($asked ?? $user->language);
    }

    /** Changes as soon as somebody chooses a password, or the host changes the address or connects the account with something of theirs. */
    public static function print(User $user): string
    {
        $row = $user->getAttributes();

        return sha1(json_encode([$row['uuid'] ?? '', $row['password'] ?? '', $row['email'] ?? '', $row['external_id'] ?? null], JSON_THROW_ON_ERROR));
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
}
