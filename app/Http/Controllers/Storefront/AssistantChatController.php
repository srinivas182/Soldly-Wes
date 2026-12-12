<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Assistant\BuyerAssistant;
use App\Domain\Contact\Contacts;
use App\Domain\Inbox\Inbox;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\Message;
use App\Domain\Inbox\Notifications\BuyerMessageReceived;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Storefront\CurrentStorefront;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

/**
 * The chat on a listing page. The buyer says who they are, then asks; the AI assistant answers
 * from the listing's facts (when switched on), and the seller or agent sees everything in their
 * inbox and can reply in the same chat.
 */
class AssistantChatController extends Controller
{
    public function __construct(
        private readonly PublicListings $listings,
        private readonly CurrentStorefront $current,
        private readonly Inbox $inbox,
        private readonly BuyerAssistant $assistant,
    ) {}

    public function start(Request $request, string $slug, Contacts $contacts): JsonResponse
    {
        $listing = $this->listing($slug);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()-]{8,}$/'],
            'message' => ['required', 'string', 'max:1000'],
            'website' => ['nullable', 'max:0'],
        ]);
        $owner = Inbox::ownerFor($listing);
        $contact = $contacts->match($owner, (string) $data['name'], (string) $data['email'], $data['phone'] ?? null, 'listing chat');
        $conversation = $this->inbox->conversationFor($owner, $contact, $listing, 'assistant_chat');
        $this->ask($conversation, (string) $data['message']);

        return response()->json(['token' => $conversation->reply_token, 'messages' => $this->messages($conversation)]);
    }

    public function show(string $slug, string $token): JsonResponse
    {
        return response()->json(['messages' => $this->messages($this->conversation($slug, $token))]);
    }

    public function message(Request $request, string $slug, string $token): JsonResponse
    {
        $conversation = $this->conversation($slug, $token);
        $this->ask($conversation, (string) $request->validate(['message' => ['required', 'string', 'max:1000']])['message']);

        return response()->json(['messages' => $this->messages($conversation)]);
    }

    /** The buyer can delete their chat. */
    public function destroy(string $slug, string $token): JsonResponse
    {
        $conversation = $this->conversation($slug, $token);
        $conversation->messages()->where('channel', 'chat')->delete();
        if (! $conversation->messages()->exists()) {
            $conversation->delete();
        }

        return response()->json(['deleted' => true]);
    }

    private function ask(Conversation $conversation, string $text): void
    {
        $this->inbox->receive($conversation, $text, 'chat', 'contact', [], null, notify: false);
        $conversation->refresh();
        if ($this->assistant->shouldAnswer($conversation)) {
            $this->assistant->respond($conversation, 'chat');

            return;
        }
        $last = $conversation->messages()->latest('id')->first();
        $recipients = $this->inbox->recipients($conversation);
        if ($last !== null && $recipients->isNotEmpty()) {
            Notification::send($recipients, new BuyerMessageReceived($conversation, $last));
        }
    }

    /**
     * @return list<array{id: int, from: string, body: string, at: string}>
     */
    private function messages(Conversation $conversation): array
    {
        $who = $conversation->owner_user_id !== null ? 'Seller' : 'Agent';

        return array_values($conversation->messages()->where('direction', '!=', 'note')->where('sender_kind', '!=', 'system')->orderBy('id')->limit(100)->get()
            ->map(fn (Message $m) => [
                'id' => $m->id,
                'from' => $m->direction === 'in' ? 'You' : ($m->sender_kind === 'ai' ? 'AI assistant' : $who),
                'body' => $m->body,
                'at' => $m->created_at->toIso8601String(),
            ])->all());
    }

    private function listing(string $slug): Listing
    {
        $storefront = $this->current->get();
        abort_if($storefront === null, 404);
        $listing = $this->listings->find($storefront, $slug);
        abort_if($listing === null || ! in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true), 404);

        return $listing;
    }

    private function conversation(string $slug, string $token): Conversation
    {
        $listing = $this->listing($slug);

        return Conversation::query()->with(['listing', 'contact'])->where('listing_id', $listing->id)->where('reply_token', $token)->firstOrFail();
    }
}
