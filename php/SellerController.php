<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;
use Pterodactyl\Rules\UserEmail;

/** The pages beside the account. The seller is always the one who asks: no number of a seller is ever taken from a request. */
final class SellerController
{
    use Answers;

    private function me(Request $request): Seller
    {
        /** @var User $user */
        $user = $request->user();

        // For everybody else there is nothing here.
        return Seller::query()->with('user')->where('user_id', $user->id)->first() ?? abort(404);
    }

    public function role(Request $request): JsonResponse
    {
        return new JsonResponse(Page::role($request->user()));
    }

    public function help(Request $request): JsonResponse
    {
        return new JsonResponse(Page::customer(Person::query()->with('seller.user')->where('user_id', $request->user()->id)->first() ?? abort(404)));
    }

    public function front(Request $request): JsonResponse
    {
        return new JsonResponse(Page::seller($this->me($request)));
    }

    /** What the servers use at this moment, a few at a time. */
    public function use(Request $request): JsonResponse
    {
        $seller = $this->me($request);
        $ids = array_slice(array_values(array_filter(array_map(intval(...), explode(',', (string) $request->query('ids'))))), 0, 12);

        return new JsonResponse(['use' => (object) Sold::query()->with('server.node')->where('seller_id', $seller->id)->where('status', Sold::READY)->whereIn('id', $ids)->get()->filter(fn (Sold $one): bool => $one->server !== null)
            ->mapWithKeys(fn (Sold $one): array => [$one->id => Cache::remember("reseller:use:$one->server_id", 10, fn (): array => ['now' => Servers::use($one->server)])['now']])->all()]);
    }

    public function log(Request $request): JsonResponse
    {
        return new JsonResponse(Book::read($this->me($request)->id, false));
    }

    public function messages(Request $request): JsonResponse
    {
        return new JsonResponse(['messages' => Messages::of($this->me($request))]);
    }

    public function invite(Request $request): JsonResponse
    {
        $seller = $this->me($request);
        $asked = $request->validate(['email' => ['required', 'email:strict', 'max:191', new UserEmail], 'first' => ['required', 'string', 'max:100', 'regex:/[^\s]/u'], 'last' => ['required', 'string', 'max:100', 'regex:/[^\s]/u'], 'language' => ['required', 'string', 'max:10'], 'note' => ['nullable', 'string', 'max:300']]);

        return $this->say(fn (): array => ['id' => Customers::invite($seller, $request->user(), $asked)->id]);
    }

    public function remind(Request $request, int $id): JsonResponse
    {
        $seller = $this->me($request);

        return $this->done(fn () => Customers::remind($seller, $request->user(), $id));
    }

    public function withdraw(Request $request, int $id): JsonResponse
    {
        $seller = $this->me($request);

        return $this->done(fn () => Customers::withdraw($seller, $request->user(), $id));
    }

    public function again(Request $request, int $id): JsonResponse
    {
        $seller = $this->me($request);

        return $this->done(fn () => Customers::again($seller, $request->user(), $id));
    }

    public function note(Request $request, int $id): JsonResponse
    {
        $seller = $this->me($request);
        $asked = $request->validate(['note' => ['present', 'nullable', 'string', 'max:300']]);

        return $this->done(fn () => Customers::note($seller, $id, (string) $asked['note']));
    }

    public function remove(Request $request, int $id): JsonResponse
    {
        $seller = $this->me($request);

        return $this->say(fn (): array => ['account' => Customers::remove($seller, $request->user(), $id, (string) $request->input('name'), $request->boolean('account'))]);
    }

    public function make(Request $request): JsonResponse
    {
        $seller = $this->me($request);

        return $this->say(fn (): array => ['id' => Servers::make($seller, $request->user(), $request->all())->id]);
    }

    public function change(Request $request, int $id): JsonResponse
    {
        $seller = $this->me($request);

        return $this->done(fn () => Servers::change($seller, $request->user(), $id, $request->all()));
    }

    public function pause(Request $request, int $id): JsonResponse
    {
        $seller = $this->me($request);
        $asked = $request->validate(['reason' => ['present', 'nullable', 'string', 'max:300']]);

        return $this->done(fn () => Servers::pause($seller, $request->user(), $id, (string) $asked['reason']));
    }

    public function open(Request $request, int $id): JsonResponse
    {
        $seller = $this->me($request);

        return $this->done(fn () => Servers::open($seller, $request->user(), $id));
    }

    public function delete(Request $request, int $id): JsonResponse
    {
        $seller = $this->me($request);

        return $this->done(fn () => $request->boolean('forget') ? Servers::forget($seller, $id) : Servers::delete($seller, $request->user(), $id, (string) $request->input('name')));
    }

    public function plan(Request $request, ?int $id = null): JsonResponse
    {
        $seller = $this->me($request);

        return $this->say(fn (): array => ['id' => Plans::save($seller, $request->user(), $id, $request->all())->id]);
    }

    public function dropPlan(Request $request, int $id): JsonResponse
    {
        $seller = $this->me($request);

        return $this->done(fn () => Plans::drop($seller, $request->user(), $id));
    }

    public function look(Request $request): JsonResponse
    {
        $seller = $this->me($request);

        return $this->done(fn () => Look::save($seller, $request->user(), $request->all()));
    }

    public function picture(Request $request): JsonResponse
    {
        $seller = $this->me($request);

        return $this->say(fn (): array => Pictures::keep($seller, $request->file('file'), $request->boolean('icon')));
    }

    /** The letter as it would go out, drawn by the same code. */
    public function letter(Request $request): JsonResponse
    {
        $seller = $this->me($request);
        $asked = $request->validate(['name' => ['required', 'string', 'max:40'], 'colour' => ['required', 'regex:/^#[0-9a-f]{6}$/D'], 'ground' => ['required', 'regex:/^#[0-9a-f]{6}$/D'], 'logo' => ['nullable', 'regex:/^[a-f0-9]{40}$/D'], 'support' => ['nullable', 'string', 'max:191'], 'scheme' => ['required', 'in:light,dark']]);
        // Not saved: only this one answer knows it.
        $seller->setAttribute('look', array_intersect_key($asked, Look::START) + Look::of($seller));
        $language = Words::known($request->user()->language);
        $say = fn (string $key): string => Words::say($key, ['app' => $seller->title(), 'name' => (string) $request->user()->username], $language, 'mail');
        $logo = $asked['logo'] ?? null;
        $logo === null || Pictures::has($seller, $logo) || $logo = null;

        return new JsonResponse(['html' => Frame::html($seller, ['language' => $language, 'subject' => $say('account_subject'), 'hello' => $say('hello'), 'lines' => [$say('account_text')], 'facts' => [$say('fact_name') => (string) $request->user()->username, $say('fact_email') => (string) $request->user()->email], 'button' => $say('account_button'), 'url' => $seller->address('/')],
            Pictures::url($logo), Frame::wide($logo === null ? null : DB::table('reseller_pictures')->where('id', $logo)->first(['width', 'height'])), $asked['scheme'])]);
    }

    public function domain(Request $request): JsonResponse
    {
        $seller = $this->me($request);
        $asked = $request->validate(['name' => ['required', 'string', 'max:300'], 'version' => ['required', 'integer']]);

        return $this->done(fn () => Address::set($seller, $request->user(), $asked['name'], (int) $asked['version']));
    }

    public function lookAtDomain(Request $request): JsonResponse
    {
        $seller = $this->me($request);

        return $this->done(function () use ($seller): void {
            $seller->domain === null && throw new Refused('changed');
            // The queue does it: name servers can be slow, and a page that waits for them keeps others out.
            // Never beside another one, and at most one a minute.
            ! Cache::has(Address::looking($seller->id)) && Cache::add("reseller:look:$seller->id", 1, 60) || throw new Refused('slow_look');
            Cache::put(Address::looking($seller->id), 1, 300);
            LookAtAddress::dispatch($seller->id);
        });
    }

    public function dropDomain(Request $request): JsonResponse
    {
        $seller = $this->me($request);

        return $this->done(fn () => Address::drop($seller, $request->user(), (int) $request->input('version')));
    }

    public function write(Request $request): JsonResponse
    {
        $seller = $this->me($request);

        return $this->say(fn (): array => ['id' => Messages::send($seller, $request->user(), $request->all())]);
    }

    public function dropMessage(Request $request, int $id): JsonResponse
    {
        $seller = $this->me($request);

        return $this->done(fn () => Messages::drop($seller, $id));
    }

    private function done(callable $work): JsonResponse
    {
        return $this->say(function () use ($work): array {
            $work();

            return ['done' => true];
        });
    }
}
