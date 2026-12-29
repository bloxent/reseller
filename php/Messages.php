<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Models\User;

/** What a seller writes to their customers: on their page, and as a letter if wanted. */
final class Messages
{
    private const int DAILY = 10;

    /** @param array<string, mixed> $asked */
    public static function send(Seller $seller, User $by, array $asked): int
    {
        Customers::may($seller);
        $asked = Validator::make($asked, ['title' => ['required', 'string', 'max:150', 'regex:/[^\s]/u', 'not_regex:/[\r\n]/'], 'text' => ['required', 'string', 'max:5000', 'regex:/[^\s]/u'], 'people' => ['nullable', 'array', 'min:1', 'max:1000'], 'people.*' => ['integer'], 'letter' => ['required', 'boolean'], 'press' => ['required', 'string', 'regex:/^[a-f0-9]{32}$/D']])->validate();

        return Lock::seller($seller->id, function () use ($seller, $by, $asked): int {
            $old = DB::table('reseller_messages')->where('press', $asked['press'])->first(['id', 'seller_id']);
            if ($old !== null) {
                return (int) $old->seller_id === $seller->id ? (int) $old->id : throw new Refused('changed');
            }
            // Counted in the log: a message can be deleted, and has been sent all the same.
            DB::table('reseller_log')->where(['seller_id' => $seller->id, 'what' => 'wrote'])->where('at', '>', now()->getTimestamp() - 86_400)->count() < self::DAILY || throw new Refused('messages_full');
            $people = isset($asked['people']) ? array_values(array_unique(array_map(intval(...), $asked['people']))) : null;
            $to = Person::joined($seller)->when($people !== null, fn ($some) => $some->whereIn('user_id', $people));
            $many = $to->count();
            $people === null || $many === count($people) || throw new Refused('person_gone');
            $many === 0 && throw new Refused('nobody');
            $id = DB::table('reseller_messages')->insertGetId(['seller_id' => $seller->id, 'title' => trim($asked['title']), 'text' => trim($asked['text']), 'people' => $people === null ? null : json_encode($people), 'letter' => $asked['letter'], 'many' => $many, 'sent_to' => $asked['letter'] ? 0 : null, 'press' => $asked['press'], 'at' => now()->getTimestamp()]);
            Book::write($seller->id, Book::SELLER, $by, 'wrote', ['title' => trim($asked['title']), 'count' => $many]);
            $asked['letter'] && SendLetters::dispatch($id);

            return $id;
        });
    }

    /** A handful of letters into the queue. True: there are more. */
    public static function some(int $id): bool
    {
        $row = DB::table('reseller_messages')->where('id', $id)->whereNotNull('sent_to')->first();
        if ($row === null) {
            return false;
        }
        $people = $row->people === null ? null : json_decode((string) $row->people, true);
        $next = Person::query()->with('user')->where('seller_id', $row->seller_id)->whereNotNull('joined_at')->where('user_id', '>', $row->sent_to)->where('created_at', '<=', $row->at)->when($people !== null, fn ($some) => $some->whereIn('user_id', $people))->orderBy('user_id')->limit(50)->get();
        foreach ($next as $person) {
            // Written down first: whoever is cut off here leaves one out rather than writing twice.
            DB::table('reseller_messages')->where('id', $id)->update(['sent_to' => $person->user_id]);
            $person->user === null || $person->user->root_admin || $person->user->notify(new Letter('message', ['title' => (string) $row->title, 'text' => (string) $row->text], '/account/help'));
        }
        if ($next->count() < 50) {
            DB::table('reseller_messages')->where('id', $id)->update(['sent_to' => null]);

            return false;
        }

        return true;
    }

    /** For the page of the seller. @return list<array<string, mixed>> */
    public static function of(Seller $seller): array
    {
        return DB::table('reseller_messages')->where('seller_id', $seller->id)->orderByDesc('id')->limit(50)->get()->map(fn (object $row): array => ['id' => $row->id, 'title' => $row->title, 'text' => $row->text, 'many' => $row->many, 'all' => $row->people === null, 'letter' => (bool) $row->letter, 'going' => $row->sent_to !== null, 'at' => $row->at])->all();
    }

    /** For the page of a customer: what was written to them, and nothing from before they came. @return list<array<string, mixed>> */
    public static function to(Person $person): array
    {
        return DB::table('reseller_messages')->where('seller_id', $person->seller_id)->where('at', '>=', $person->created_at)->orderByDesc('id')->limit(100)->get()
            ->filter(fn (object $row): bool => $row->people === null || in_array($person->user_id, json_decode((string) $row->people, true), true))->take(30)->map(fn (object $row): array => ['id' => $row->id, 'title' => $row->title, 'text' => $row->text, 'at' => $row->at])->values()->all();
    }

    /** It disappears from the pages. Letters that are out are out. */
    public static function drop(Seller $seller, int $id): void
    {
        DB::table('reseller_messages')->where(['id' => $id, 'seller_id' => $seller->id])->whereNull('sent_to')->delete() === 1 || throw new Refused('changed');
    }
}
