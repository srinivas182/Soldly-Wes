<?php

namespace App\Domain\Inbox;

use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Listing\Public\PublicListings;
use App\Models\User;
use Illuminate\Support\Str;

/** Saved replies with the buyer's and listing's details filled in. */
class SavedReplies
{
    public function __construct(private readonly PublicListings $public) {}

    /**
     * @param  array{agency_id: int|null, owner_user_id: int|null}  $owner
     * @return list<array{id: int|null, title: string, body: string}>
     */
    public function for(array $owner): array
    {
        $saved = SavedReply::query()
            ->when($owner['owner_user_id'] !== null, fn ($q) => $q->where('owner_user_id', $owner['owner_user_id']), fn ($q) => $q->whereNull('owner_user_id')->where('agency_id', $owner['agency_id']))
            ->orderBy('title')->get();
        if ($saved->isEmpty()) {
            return array_map(fn (array $r) => ['id' => null, ...$r], SavedReply::DEFAULTS);
        }

        return array_values($saved->map(fn (SavedReply $r) => ['id' => $r->id, 'title' => $r->title, 'body' => $r->body])->all());
    }

    public function fill(string $template, Conversation $conversation, User $by): string
    {
        $listing = $conversation->listing;
        $first = Str::before((string) ($conversation->contact->name ?? ''), ' ');

        return strtr($template, [
            '{buyer_first_name}' => $first !== '' ? $first : 'there',
            '{address}' => $listing?->displayAddress() ?? 'the property',
            '{listing_url}' => $listing !== null ? $this->public->absoluteUrl($listing) : '',
            '{sender_name}' => $conversation->owner_user_id !== null ? Str::before($by->name, ' ') : $by->name,
            '{next_inspection}' => app(InspectionText::class)->next($listing),
        ]);
    }
}
