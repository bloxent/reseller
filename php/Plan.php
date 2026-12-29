<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Database\Eloquent\Model;

/**
 * A size with a name, made by a seller for their own servers. It changes nothing by itself.
 *
 * @property int $id
 * @property int $seller_id
 * @property string $name
 * @property string $text
 * @property array<string, int> $size
 * @property list<int> $eggs
 * @property int $position
 * @property int $version
 */
final class Plan extends Model
{
    protected $table = 'reseller_plans';

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['seller_id' => 'integer', 'size' => 'array', 'eggs' => 'array', 'position' => 'integer', 'version' => 'integer'];
    }
}
