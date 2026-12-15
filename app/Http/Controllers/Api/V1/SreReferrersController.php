<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Api\Models\ApiClient;
use App\Domain\Partners\Models\Partner;
use App\Domain\Partners\PartnerPayouts;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Sre\SreMemberships;
use App\Domain\Sre\SrePartner;
use App\Domain\Sre\SreReferrers;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Referral links for socialrealestate.ai's own members (Sprint 43.2). Only SRE's API client, with the
 * "referrers" scope, may use it; members never need a Soldly login.
 */
class SreReferrersController extends Controller
{
    public function __construct(private readonly SreReferrers $referrers) {}

    /** Creates (or returns) the member's partner record: link, code and results. */
    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        $this->sre($request);
        $data = $request->validate([
            'account_id' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'consented_at' => ['required', 'date', 'before_or_equal:now'],
            'consent_version' => ['required', 'string', 'max:20'],
            'abn' => ['nullable', 'string', 'regex:/^\d{2}\s?\d{3}\s?\d{3}\s?\d{3}$/'],
            'gst_registered' => ['nullable', 'boolean'],
        ]);
        $partner = $this->referrers->forMember($data['account_id'], $data['name'], $data['email'], (string) $data['consented_at'], $data['consent_version']);
        if (isset($data['abn'])) {
            $partner->forceFill(['abn' => preg_replace('/\s+/', '', $data['abn']), 'gst_registered' => (bool) ($data['gst_registered'] ?? false)])->save();
        }
        if ($partner->wasRecentlyCreated) {
            $audit->log('partners.sre_member_added', $partner, [], ['account' => $partner->sre_account_id]);
        }

        return response()->json(['data' => $this->referrers->present($partner)], $partner->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, string $account): JsonResponse
    {
        $this->sre($request);

        return response()->json(['data' => $this->referrers->present($this->member($account))]);
    }

    /** A one-time Stripe link where the member adds their own bank details for payouts. */
    public function payoutSetup(Request $request, string $account, PartnerPayouts $payouts): JsonResponse
    {
        $this->sre($request);
        $partner = $this->member($account);
        $host = parse_url(SrePartner::info()['website'], PHP_URL_HOST);
        $data = $request->validate([
            'return_url' => ['nullable', 'url:https', 'max:300', function (string $attr, mixed $value, \Closure $fail) use ($host): void {
                $h = parse_url((string) $value, PHP_URL_HOST);
                if (! is_string($h) || ! is_string($host) || ($h !== $host && ! str_ends_with($h, '.'.$host))) {
                    $fail('The return address must be on '.$host.'.');
                }
            }],
        ]);
        if ($partner->email === null) {
            return response()->json(['error' => 'no_email', 'message' => 'Send the member\'s email first.'], 422);
        }
        $back = $data['return_url'] ?? SrePartner::info()['website'];
        try {
            $url = $payouts->onboardingUrl($partner, $partner->email, $back, $back);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'payouts_unavailable', 'message' => 'Payout set-up is not available right now. Try again later.'], 503);
        }

        return response()->json(['data' => ['url' => $url, 'expires_in_minutes' => 5]]);
    }

    private function member(string $account): Partner
    {
        return Partner::query()->where('kind', 'sre')->where('sre_account_id', $account)->firstOr(fn () => abort(404));
    }

    /** Only socialrealestate.ai's own client may manage its members. */
    private function sre(Request $request): void
    {
        $client = $request->attributes->get('api_client');
        $sre = SreMemberships::apiClient();
        abort_unless($client instanceof ApiClient && $sre !== null && $client->id === $sre->id, 403);
    }
}
