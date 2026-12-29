<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;

/** The page of the administrators. The panel lets nobody else in here. */
final class AdminController
{
    use Answers;

    public function overview(): JsonResponse
    {
        return new JsonResponse(['sellers' => Seller::query()->with('user')->orderByDesc('id')->get()->map(Page::host(...))->all(), 'eggs' => Egg::query()->with('tags')->orderBy('name')->get()->map(fn (Egg $one): array => ['id' => $one->id, 'name' => trim((string) $one->name) ?: "#$one->id", 'group' => $one->tags->pluck('name')->implode(', ')])->all(),
            'nodes' => Node::query()->orderBy('name')->get(['id', 'name', 'public'])->map(fn (Node $one): array => ['id' => $one->id, 'name' => (string) $one->name, 'public' => (bool) $one->public])->all(), 'counts' => Page::counts()]);
    }

    public function seller(int $id): JsonResponse
    {
        $seller = Seller::query()->with('user')->findOrFail($id);

        return new JsonResponse(['seller' => Page::host($seller), 'servers' => Page::servers($seller), 'people' => Page::people($seller), 'invited' => Page::invited($seller), 'log' => Book::read($id, true)]);
    }

    /** Accounts that may become sellers. */
    public function people(Request $request): JsonResponse
    {
        $what = '%'.addcslashes(mb_substr((string) $request->query('what', ''), 0, 60), '%_\\').'%';

        return new JsonResponse(['people' => User::query()->where('root_admin', false)->where(fn ($some) => $some->where('username', 'like', $what)->orWhere('email', 'like', $what))->whereNotIn('id', Seller::query()->select('user_id'))->whereNotIn('id', Person::query()->select('user_id'))->orderBy('username')->limit(20)->get()->map(fn (User $one): array => ['id' => $one->id, 'name' => $one->username, 'email' => $one->email])->all()]);
    }

    public function give(Request $request): JsonResponse
    {
        $user = User::query()->findOrFail((int) $request->input('user'));

        return $this->say(fn (): array => ['id' => Host::give($user, $request->user(), $request->all())->id]);
    }

    public function change(Request $request, int $id): JsonResponse
    {
        $seller = Seller::query()->findOrFail($id);

        return $this->done(fn () => Host::change($seller, $request->user(), $request->all(), (int) $request->input('version')));
    }

    public function state(Request $request, int $id): JsonResponse
    {
        $seller = Seller::query()->findOrFail($id);
        $asked = $request->validate(['state' => ['required', 'in:open,paused,stopped'], 'reason' => ['nullable', 'string', 'max:300']]);

        return $this->done(fn () => Host::state($seller, $request->user(), $asked['state'], (string) ($asked['reason'] ?? '')));
    }

    /** One server stays paused, whatever the seller does. */
    public function hold(Request $request, int $id, int $sold): JsonResponse
    {
        $seller = Seller::query()->findOrFail($id);
        $asked = $request->validate(['held' => ['required', 'boolean']]);

        return $this->done(fn () => Host::hold($seller, $request->user(), $sold, (bool) $asked['held']));
    }

    /** Yes or no to the own address of a seller. */
    public function approve(Request $request, int $id): JsonResponse
    {
        $seller = Seller::query()->findOrFail($id);
        $asked = $request->validate(['name' => ['required', 'string', 'max:191'], 'yes' => ['required', 'boolean']]);

        return $this->done(fn () => Address::approve($seller, $request->user(), $asked['name'], (bool) $asked['yes']));
    }

    public function end(Request $request, int $id): JsonResponse
    {
        $seller = Seller::query()->with('user')->findOrFail($id);

        return $this->say(function () use ($seller, $request): array {
            trim((string) $request->input('name')) === (string) $seller->user?->username || throw new Refused('name');
            Host::end($seller, $request->user());

            return ['done' => true];
        });
    }

    /** Own addresses: what the owner has to do for them, and what still shows the host. */
    public function addresses(): JsonResponse
    {
        $sellers = Seller::query()->with('user')->whereIn('domain_state', Address::PROVED)->get();

        return new JsonResponse(['main' => Address::main(), 'targets' => Address::targets(), 'options' => array_intersect_key(Options::fresh(), ['target' => 1, 'alias' => 1, 'approve' => 1, 'people' => 1]), 'proxy' => app(\Pterodactyl\Services\Extensions\ExtensionRepository::class)->isAvailable('proxy'), 'captcha' => (bool) config('recaptcha.enabled', false),
            'sellers' => $sellers->map(fn (Seller $one): array => ['id' => $one->id, 'name' => $one->title(), 'domain' => $one->domain, 'approved' => $one->domain_ok, 'state' => $one->domain_state, 'problem' => $one->domain_problem, 'nodes' => Address::nodes($one)])->all()]);
    }

    public function extensions(): JsonResponse
    {
        Options::fresh();

        return new JsonResponse(['extensions' => Hidden::all()]);
    }

    public function save(Request $request): JsonResponse
    {
        $asked = $request->validate(['target' => ['sometimes', 'array', 'max:8'], 'target.*' => ['ip'], 'alias' => ['sometimes', 'nullable', 'string', 'max:191'], 'approve' => ['sometimes', 'boolean'], 'people' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'extensions' => ['sometimes', 'array', 'max:500'], 'extensions.*' => ['boolean']]);

        return $this->done(function () use ($asked): void {
            array_key_exists('alias', $asked) && $asked['alias'] = trim((string) $asked['alias']) === '' ? '' : Address::read((string) $asked['alias']);
            isset($asked['extensions']) && $asked['extensions'] = array_map(boolval(...), array_filter($asked['extensions'], fn (string $id): bool => preg_match('/^[a-z][a-z0-9-]{0,47}$/D', $id) === 1, ARRAY_FILTER_USE_KEY)) + (array) Options::get('extensions');
            isset($asked['approve']) && $asked['approve'] = (bool) $asked['approve'];
            Options::save($asked);
            isset($asked['approve']) && Address::settled();
        });
    }

    private function done(callable $work): JsonResponse
    {
        return $this->say(function () use ($work): array {
            $work();

            return ['done' => true];
        });
    }
}
