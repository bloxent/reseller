<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Database\Eloquent\Model;

/**
 * An invitation, until somebody has accepted it. It looks the same for every address: whether there is an account with it already is known to
 * the queue only, and never to the seller.
 *
 * @property int $id
 * @property int $seller_id
 * @property int|null $user_id the account made for it; nothing a seller reads may tell whether there is one
 * @property string $email
 * @property string $first
 * @property string $last
 * @property string $language
 * @property string $note
 * @property bool $withdrawn
 * @property int|null $work_at the queue still has to do something; from then on it is told again
 * @property int $sent_at
 * @property int $created_at
 */
final class Invitation extends Model
{
    protected $table = 'reseller_invitations';

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['seller_id' => 'integer', 'user_id' => 'integer', 'withdrawn' => 'boolean', 'work_at' => 'integer', 'sent_at' => 'integer', 'created_at' => 'integer'];
    }

    public function name(): string
    {
        return trim("$this->first $this->last");
    }
}
