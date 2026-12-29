<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Servers\VariableValidatorService;

/** What a seller may make servers of: the eggs they were given, and no others. */
final class Eggs
{
    /** @return Collection<int, Egg> */
    public static function of(Seller $seller): Collection
    {
        return Egg::query()->with('variables')->whereIn('id', $seller->eggs)->orderBy('name')->get()->toBase();
    }

    public static function one(Seller $seller, int $id): Egg
    {
        in_array($id, $seller->eggs, true) || throw new Refused('egg');

        return Egg::query()->with('variables', 'tags')->find($id) ?? throw new Refused('egg');
    }

    /** What the form shows. Values an owner of a server may not see are not in it. @return array<string, mixed> */
    public static function show(Egg $egg): array
    {
        return ['id' => $egg->id, 'name' => trim((string) $egg->name) ?: "#$egg->id",
            'images' => array_map(fn (string $name, string $image): array => ['name' => $name, 'image' => $image], array_map(strval(...), array_keys((array) $egg->docker_images)), array_values((array) $egg->docker_images)),
            'fields' => self::fields($egg)->map(fn (EggVariable $one): array => ['env' => $one->env_variable, 'name' => (string) $one->name, 'help' => mb_substr((string) $one->description, 0, 300), 'value' => (string) $one->default_value, ...self::kind($one->rules)])->values()->all()];
    }

    /** @return Collection<int, EggVariable> */
    private static function fields(Egg $egg): Collection
    {
        return $egg->variables->filter(fn (EggVariable $one): bool => (bool) $one->user_viewable && (bool) $one->user_editable)->toBase();
    }

    /** @param array<string, string> $typed @return array<string, string> */
    public static function values(Egg $egg, array $typed): array
    {
        array_diff(array_keys($typed), self::fields($egg)->pluck('env_variable')->all()) === [] || throw new Refused('changed');
        $values = $typed + $egg->variables->mapWithKeys(fn (EggVariable $one): array => [$one->env_variable => (string) $one->default_value])->all();
        try {
            app(VariableValidatorService::class)->validate($egg, $values, User::USER_LEVEL_ADMIN);
        } catch (ValidationException $problem) {
            throw new Refused('field', ['what' => implode(' ', array_slice($problem->validator->errors()->all(), 0, 3))]);
        }

        return $values;
    }

    /** @return array{kind: string, options?: list<string>, needed: bool} */
    public static function kind(string|array|null $rules): array
    {
        $all = is_array($rules) ? array_map(strval(...), $rules) : explode('|', (string) $rules);
        $needed = in_array('required', $all, true);
        foreach ($all as $rule) {
            if (str_starts_with($rule, 'in:')) {
                return ['kind' => 'choice', 'options' => array_map(fn (string $one): string => trim($one, '"'), explode(',', substr($rule, 3))), 'needed' => $needed];
            }
        }

        return ['kind' => match (true) {
            in_array('boolean', $all, true) => 'switch', array_intersect($all, ['numeric', 'integer', 'int']) !== [] => 'number', default => 'text',
        }, 'needed' => $needed];
    }
}
