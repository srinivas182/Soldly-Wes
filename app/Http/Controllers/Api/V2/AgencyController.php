<?php

namespace App\Http\Controllers\Api\V2;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Agency\Models\Office;
use App\Domain\Api\V2\Problem;
use App\Domain\Api\Webhooks\WebhookEndpoint;
use App\Domain\Api\Webhooks\Webhooks;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Domain\Sre\SreConnect;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The agency's public team and offices (agency:read), and a contact's marketing consent
 * (contacts:consent) in API v2 (Sprint 13.2). Consent can be checked one person at a time and an
 * unsubscribe recorded; it is never a list to mail.
 */
class AgencyController extends ApiV2Controller
{
    public function agents(Request $request): JsonResponse
    {
        $client = $this->client($request);
        // Sprint 63.1: socialrealestate.ai matches people by email, so its connections get every agent of the
        // agency (or just the agent who connected) with their email. Other partners see the website team only.
        $sre = app(SreConnect::class)->isSre($client);
        $rows = AgentProfile::query()->withoutGlobalScopes()->whereIn('agency_id', $this->agencyIds($client))
            ->when(! $sre, fn ($q) => $q->where('show_on_storefront', true))
            ->when($client->user_id !== null, fn ($q) => $q->where('user_id', $client->user_id))
            ->orderBy('position')->get();
        $emails = $sre ? User::query()->whereIn('id', $rows->pluck('user_id'))->pluck('email', 'id') : collect();

        return response()->json(['data' => $rows->map(fn (AgentProfile $p) => $sre ? [...$this->v2->agent($p), 'email' => $emails[$p->user_id] ?? null] : $this->v2->agent($p))->values()]);
    }

    public function offices(Request $request): JsonResponse
    {
        $rows = Office::query()->withoutGlobalScopes()->whereIn('agency_id', $this->agencyIds($this->client($request)))->with('suburb')->orderByDesc('is_head_office')->orderBy('name')->get();

        return response()->json(['data' => $rows->map(fn (Office $o) => $this->v2->office($o))->values()]);
    }

    /** Which site is each listing's main address (Sprint 13.4), so plugins set canonical links right. */
    public function site(Request $request): JsonResponse
    {
        $storefront = Storefront::query()->whereIn('agency_id', $this->agencyIds($this->client($request)))->first();

        return response()->json(['data' => [
            'main_site' => $storefront->main_site ?? 'storefront',
            'website_listing_url' => $storefront?->website_listing_url,
            'storefront_url' => $storefront?->url('/'),
        ]]);
    }

    /**
     * A partner registers (or moves) its own webhook address (Sprint 13.4): the WordPress plugin
     * does this when it is set up. The signing secret is returned once.
     */
    public function webhook(Request $request, Webhooks $webhooks): JsonResponse
    {
        $client = $this->client($request);
        if ($client->developer_app_id !== null) {
            return Problem::response(409, 'managed_by_app', 'Set webhooks for your app on the developer portal.');
        }
        $data = $request->validate(['url' => ['required', 'string', 'max:300'], 'events' => ['nullable', 'array'], 'events.*' => ['string']]);
        WebhookEndpoint::query()->where('api_client_id', $client->id)->delete();
        ['endpoint' => $endpoint, 'secret' => $secret] = $webhooks->create($client, (string) $data['url'], array_values($data['events'] ?? Webhooks::eventsFor($client)), null);

        return response()->json(['data' => ['id' => (string) $endpoint->id, 'url' => $endpoint->url, 'events' => $endpoint->events, 'secret' => $secret]], 201);
    }

    public function consent(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);
        $contacts = $this->contacts($request, (string) $data['email']);
        $active = $contacts->isNotEmpty() && $contacts->every(fn (Contact $c) => $c->opted_out_at === null)
            ? $contacts->flatMap(fn (Contact $c) => $c->consents()->where('purpose', 'marketing')->whereNull('withdrawn_at')->pluck('channel'))->all() : [];

        return response()->json(['data' => [
            'email' => mb_strtolower((string) $data['email']),
            'marketing' => $active !== [],
            'channels' => $active === [] ? [] : (in_array(null, $active, true) ? ['email', 'sms'] : array_values(array_unique(array_filter($active)))),
            'unsubscribed' => $contacts->contains(fn (Contact $c) => $c->opted_out_at !== null),
        ]]);
    }

    public function unsubscribe(Request $request, Contacts $service): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);
        foreach ($this->contacts($request, (string) $data['email']) as $contact) {
            $service->optOut($contact);
        }

        return response()->json(['data' => ['email' => mb_strtolower((string) $data['email']), 'marketing' => false, 'unsubscribed' => true]]);
    }

    /**
     * @return Collection<int, Contact>
     */
    private function contacts(Request $request, string $email): Collection
    {
        return Contact::query()->withoutGlobalScopes()->whereIn('agency_id', $this->agencyIds($this->client($request)))->whereRaw('lower(email) = ?', [mb_strtolower($email)])->whereNull('merged_into_id')->get();
    }
}
