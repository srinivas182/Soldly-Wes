<?php

namespace App\Http\Controllers\Api\V2;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Agency\Models\Office;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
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
        $rows = AgentProfile::query()->withoutGlobalScopes()->whereIn('agency_id', $this->agencyIds($this->client($request)))->where('show_on_storefront', true)->orderBy('position')->get();

        return response()->json(['data' => $rows->map(fn (AgentProfile $p) => $this->v2->agent($p))->values()]);
    }

    public function offices(Request $request): JsonResponse
    {
        $rows = Office::query()->withoutGlobalScopes()->whereIn('agency_id', $this->agencyIds($this->client($request)))->with('suburb')->orderByDesc('is_head_office')->orderBy('name')->get();

        return response()->json(['data' => $rows->map(fn (Office $o) => $this->v2->office($o))->values()]);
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
