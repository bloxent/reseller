<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Support\Facades\Validator;
use Pterodactyl\Models\User;

/** The plans of a seller. A price is not in them: what they take for a server is between them and their customers. */
final class Plans
{
    public static function find(Seller $seller, int $id): Plan
    {
        return Plan::query()->where('seller_id', $seller->id)->find($id) ?? throw new Refused('plan_gone');
    }

    /** @param array<string, mixed> $asked */
    public static function save(Seller $seller, User $by, ?int $id, array $asked): Plan
    {
        Customers::may($seller);
        $asked = Validator::make($asked, ['name' => ['required', 'string', 'max:60', 'regex:/[^\s]/u'], 'text' => ['nullable', 'string', 'max:300'], 'eggs' => ['present', 'array', 'max:200'], 'eggs.*' => ['integer'], 'version' => [$id === null ? 'nullable' : 'required', 'integer'], ...Servers::sizes()])->validate();
        $eggs = array_values(array_unique(array_map(intval(...), $asked['eggs'])));
        array_diff($eggs, $seller->eggs) === [] || throw new Refused('egg');
        $new = ['name' => trim($asked['name']), 'text' => trim((string) ($asked['text'] ?? '')), 'eggs' => $eggs, 'size' => array_map(intval(...), $asked['size'])];
        if ($id === null) {
            Plan::query()->where('seller_id', $seller->id)->count() < 60 || throw new Refused('plans_full');
            $plan = Plan::query()->create($new + ['seller_id' => $seller->id, 'position' => 1 + (int) Plan::query()->where('seller_id', $seller->id)->max('position')])->refresh();
        } else {
            $plan = self::find($seller, $id);
            $done = Plan::query()->whereKey($id)->where('version', (int) $asked['version'])->update(['eggs' => json_encode($eggs), 'size' => json_encode($new['size']), 'version' => $plan->version + 1] + $new);
            $done === 1 || throw new Refused('newer');
            $plan->refresh();
        }
        Book::write($seller->id, Book::SELLER, $by, $id === null ? 'plan_made' : 'plan_changed', ['name' => $plan->name]);

        return $plan;
    }

    /** Servers made with it stay as they are. */
    public static function drop(Seller $seller, User $by, int $id): void
    {
        Customers::may($seller);
        $plan = self::find($seller, $id);
        Sold::query()->where('plan_id', $id)->update(['plan_id' => null]);
        $plan->delete();
        Book::write($seller->id, Book::SELLER, $by, 'plan_dropped', ['name' => $plan->name]);
    }
}
