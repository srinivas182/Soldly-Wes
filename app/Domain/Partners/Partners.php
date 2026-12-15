<?php

namespace App\Domain\Partners;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Partners\Models\Partner;
use App\Domain\Partners\Models\PartnerReferral;
use App\Domain\Sre\SreReferrers;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Referral partners (Sprint 40.1): every agency and agent is a partner with a link and code; clicks,
 * leads and trials are tracked; an agency belongs to the first partner whose link or code it used.
 */
class Partners
{
    public const COOKIE = 'soldly_ref';

    public function __construct(private readonly PartnerSettings $settings) {}

    public function forAgency(Agency $agency): Partner
    {
        return $this->ensure('agency', $agency->id, null);
    }

    public function forAgent(User $user, int $agencyId): Partner
    {
        return $this->ensure('agent', $agencyId, $user->id);
    }

    public function forOutsider(User $user): Partner
    {
        return $this->ensure('partner', null, $user->id);
    }

    /** The partner page for whoever is signed in: the agency for its principal, the agent otherwise. */
    public function forPerson(User $user, int $agencyId, ?AgencyRole $role): Partner
    {
        return $role === AgencyRole::Principal ? $this->forAgency(Agency::query()->findOrFail($agencyId)) : $this->forAgent($user, $agencyId);
    }

    public function byCode(?string $code): ?Partner
    {
        if ($code === null || trim($code) === '') {
            return null;
        }

        return Partner::query()->where('code', strtoupper(trim($code)))->where('status', 'active')->first();
    }

    /** The rate a new referral of this partner locks in. */
    public function rateFor(Partner $partner): float
    {
        // socialrealestate.ai members earn the same rate as outside partners (owner decision, 15 Dec 2026).
        return $partner->rate_percent ?? $this->settings->all()['rates'][$partner->kind === 'sre' ? 'partner' : $partner->kind] ?? 0.0;
    }

    /** One click per visitor a day. */
    public function click(Partner $partner, Request $request): void
    {
        $visitor = hash('sha256', ($request->ip() ?? '').'|'.$request->userAgent().'|'.config('app.key'));
        try {
            DB::table('partner_clicks')->insertOrIgnore(['partner_id' => $partner->id, 'visitor' => $visitor, 'landing' => mb_substr((string) $request->query('to', '/'), 0, 200),
                'day' => now('Australia/Sydney')->toDateString(), 'created_at' => now()]);
        } catch (QueryException) {
            // a second click from the same visitor today
        }
    }

    /** The partner from the visitor's referral cookie, or a code they typed. */
    public function fromRequest(Request $request, ?string $typed = null): ?Partner
    {
        if (! $this->settings->all()['enabled']) {
            return null;
        }

        return $this->byCode($typed) ?? $this->byCode(is_string($request->cookie(self::COOKIE)) ? $request->cookie(self::COOKIE) : null);
    }

    /** A lead from a partner's link: a demo, a chat or an enquiry (before they sign up). */
    public function lead(Partner $partner, string $source, string $name, string $email): ?PartnerReferral
    {
        $email = Str::lower(trim($email));
        $existing = PartnerReferral::query()->where('lead_email', $email)->first();
        if ($existing !== null) {
            return $existing; // the first partner keeps them
        }

        $referral = PartnerReferral::query()->create(['partner_id' => $partner->id, 'lead_name' => $name, 'lead_email' => $email, 'source' => $source,
            'rate_percent' => $this->rateFor($partner), 'term_months' => $this->settings->all()['term_months'], 'lead_at' => now()]);
        app(SreReferrers::class)->notify($partner, 'referral.lead', ['referral' => $referral->id]);

        return $referral;
    }

    /**
     * A new agency signed up: tie it to the partner who brought it, by an earlier lead with the
     * same email first, then by the link or code. Never to itself or its own agents.
     */
    public function agencySignedUp(Agency $agency, ?Partner $partner, string $email): ?PartnerReferral
    {
        if (PartnerReferral::query()->where('agency_id', $agency->id)->exists()) {
            return null;
        }
        $email = Str::lower(trim($email));
        $lead = PartnerReferral::query()->whereNull('agency_id')->where('lead_email', $email)->first();
        if ($lead !== null) {
            $partner = $lead->partner;
        }
        if ($partner === null || $partner->status !== 'active' || $partner->agency_id === $agency->id) {
            return null;
        }
        $values = ['agency_id' => $agency->id, 'trial_at' => now()];

        $referral = $lead !== null
            ? tap($lead)->update($values)
            : PartnerReferral::query()->create([...$values, 'partner_id' => $partner->id, 'lead_name' => $agency->name, 'lead_email' => $email, 'source' => 'trial',
                'rate_percent' => $this->rateFor($partner), 'term_months' => $this->settings->all()['term_months'], 'lead_at' => now()]);
        app(SreReferrers::class)->notify($partner, 'referral.trial_started', ['referral' => $referral->id, 'agency' => $agency->name]);

        return $referral;
    }

    /** The referred agency's first payment, and when it stops paying. */
    public function converted(int $agencyId): void
    {
        foreach (PartnerReferral::query()->with('partner', 'agency:id,name')->where('agency_id', $agencyId)->whereNull('converted_at')->get() as $r) {
            $r->forceFill(['converted_at' => now()])->save();
            app(SreReferrers::class)->notify($r->partner, 'referral.converted', ['referral' => $r->id, 'agency' => $r->agency?->name]);
        }
        PartnerReferral::query()->where('agency_id', $agencyId)->whereNotNull('cancelled_at')->update(['cancelled_at' => null]); // paying again
    }

    public function cancelled(int $agencyId): void
    {
        PartnerReferral::query()->where('agency_id', $agencyId)->whereNull('cancelled_at')->update(['cancelled_at' => now()]);
    }

    /** @return array{clicks: int, leads: int, trials: int, converted: int, active: int} */
    public function funnel(Partner $partner): array
    {
        $r = PartnerReferral::query()->where('partner_id', $partner->id);

        return [
            'clicks' => DB::table('partner_clicks')->where('partner_id', $partner->id)->count(),
            'leads' => (clone $r)->count(),
            'trials' => (clone $r)->whereNotNull('trial_at')->count(),
            'converted' => (clone $r)->whereNotNull('converted_at')->count(),
            'active' => (clone $r)->whereNotNull('converted_at')->whereNull('cancelled_at')->count(),
        ];
    }

    private function ensure(string $kind, ?int $agencyId, ?int $userId): Partner
    {
        $existing = Partner::query()->where('kind', $kind)->where('agency_id', $agencyId)->where('user_id', $userId)->first();
        if ($existing !== null) {
            return $existing;
        }
        for ($i = 0; $i < 5; $i++) {
            try {
                return Partner::query()->create(['kind' => $kind, 'agency_id' => $agencyId, 'user_id' => $userId, 'code' => $this->newCode(), 'status' => 'active']);
            } catch (QueryException $e) {
                $again = Partner::query()->where('kind', $kind)->where('agency_id', $agencyId)->where('user_id', $userId)->first();
                if ($again !== null) {
                    return $again;
                }
            }
        }
        throw new \RuntimeException('Could not make a partner code.');
    }

    public function newCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O or 1/I

        return implode('', array_map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)], range(1, 7)));
    }
}
