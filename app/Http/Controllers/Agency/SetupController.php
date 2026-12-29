<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Enums\AgencyStatus;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Move\AgencyMoves;
use App\Domain\Agency\Onboarding\AbnLookup;
use App\Domain\Brand\BrandKits;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Checklist\ChecklistRegistry;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\SiteBuilder;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agency onboarding: business details and licence, storefront brand, and the setup checklist.
 */
class SetupController extends Controller
{
    public function __construct(private readonly CurrentAgency $current) {}

    public function show(ChecklistRegistry $checklists): Response
    {
        $agency = $this->agency()->load(['storefront', 'subscription.plan']);
        $storefront = $agency->storefront;
        $subscription = $agency->subscription;

        return Inertia::render('areas/agency/setup', [
            'agency' => [
                'name' => $agency->name,
                'legal_name' => $agency->legal_name,
                'abn' => $agency->abn,
                'abn_checked' => $agency->abn_verified_at !== null,
                'abn_lookup' => app(AbnLookup::class)->configured(),
                'gst_registered' => $agency->gst_registered,
                'phone' => $agency->phone,
                'licence_number' => $agency->licence_number,
                'licence_state' => $agency->licence_state,
                'licence_verified' => $agency->isLicenceVerified(),
            ],
            'storefront' => $storefront === null ? null : [
                'name' => $storefront->name,
                'tagline' => $storefront->tagline,
                'primary_color' => $storefront->primary_color,
                'logo_url' => $storefront->logoUrl(),
                'url' => $storefront->url(),
            ],
            'subscription' => $subscription === null ? null : [
                'plan' => $subscription->plan->name,
                'status' => $subscription->status->value,
                'status_label' => $subscription->status->label(),
                'trial_days_left' => $subscription->trialDaysLeft(),
                'has_card' => $subscription->hasCard(),
            ],
            'states' => Suburb::STATES,
            'offices' => OfficeController::list($agency), // Sprint 48.23
            'officeLimit' => $subscription?->plan->max_offices,
            'moving' => [ // "Coming from another system?" (Sprint 34.4)
                'answered' => $agency->move_question_answered_at !== null,
                'source' => app(AgencyMoves::class)->for($agency)?->source,
                'sources' => collect(AgencyMoves::SOURCES)->map(fn (array $s, string $key) => ['key' => $key, 'label' => $s['label'], 'api' => $s['crm'] !== null])->values(),
            ],
            'canEdit' => $this->current->role()?->canManageSettings() === true,
            'checklist' => $checklists->evaluate('agency_onboarding', $agency),
        ]);
    }

    /** The welcome page after sign-up (Sprint 51.6). */
    public function welcome(Request $request): Response
    {
        $agency = $this->agency()->load(['storefront', 'subscription.plan']);
        $subscription = $agency->subscription;
        $user = $request->user();

        return Inertia::render('areas/agency/welcome', [
            'agency' => $agency->name,
            'url' => $agency->storefront?->url(),
            'website' => $agency->storefront !== null && SitePage::query()->where('site', SiteBuilder::forStorefront($agency->storefront))->whereNotNull('published')->exists(),
            'plan' => $subscription?->plan->name,
            'trialEnds' => $subscription?->trial_ends_at?->timezone('Australia/Sydney')->format('j F Y'),
            'agents' => (int) $request->session()->get('signup.agents', 1),
            'emailConfirmed' => $user?->hasVerifiedEmail() === true,
            'email' => $user?->email,
            'support' => (string) config('soldly.contact.support_email'),
            'solo' => $agency->isSolo(), // Sprint 69.2
        ]);
    }

    /**
     * "Coming from another system?" at sign-up: pick it and go straight to bringing the data in,
     * or to connecting its API if the agency already has a key; or skip (Sprint 34.4).
     */
    public function moveFrom(Request $request, AgencyMoves $moves): RedirectResponse
    {
        $agency = $this->agency();
        $data = $request->validate(['source' => ['nullable', Rule::in(array_keys(AgencyMoves::SOURCES))], 'next' => ['required', Rule::in(['import', 'connect', 'skip'])]]);
        $agency->forceFill(['move_question_answered_at' => now()])->save();
        if ($data['next'] === 'skip' || ! is_string($data['source'] ?? null)) {
            return back();
        }
        $moves->save($agency, $data['source'], null, null, $this->authUser($request));

        return $data['next'] === 'connect' && AgencyMoves::SOURCES[$data['source']]['crm'] !== null
            ? redirect('/agency/crm')
            : redirect('/agency/move/import?from='.$data['source']);
    }

    public function updateDetails(Request $request, AuditLogger $audit): RedirectResponse
    {
        $agency = $this->agency();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32', 'regex:/^[0-9 +()\-]{8,}$/'],
            'licence_number' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9\-\/ ]+$/'],
            'licence_state' => ['required', Rule::in(Suburb::STATES)],
        ]);
        $data['licence_number'] = strtoupper(trim($data['licence_number']));

        $old = $agency->only(array_keys($data));
        $agency->fill($data);

        // A changed licence has to be checked again before listings go to the portals.
        if ($agency->isDirty(['licence_number', 'licence_state']) && $agency->isLicenceVerified()) {
            $agency->forceFill(['licence_verified_at' => null, 'licence_verified_by' => null, 'status' => AgencyStatus::Pending]);
        }
        $agency->save();
        $audit->log('agency.details_updated', $agency, $old, $data, $request->user());

        return back()->with('status', 'details-saved');
    }

    /**
     * The legal name, ABN and GST that sellers' tax invoices carry (Sprint 23.3, AO-06). Checked with
     * ABN Lookup when it is set up, which fills the legal name and GST; otherwise saved as entered for
     * the SoldSolo team to check, as at sign-up. Invoices already issued keep the details they had.
     */
    public function updateAbn(Request $request, AbnLookup $lookup, AuditLogger $audit): RedirectResponse
    {
        $agency = $this->agency();
        $data = $request->validate([
            'abn' => ['required', 'string', 'max:20'],
            'legal_name' => ['nullable', 'string', 'max:160'],
            'gst_registered' => ['boolean'],
        ]);
        $digits = AbnLookup::normalise($data['abn']);
        if ($digits === null) {
            throw ValidationException::withMessages(['abn' => 'That ABN is not valid. Check the 11 digits.']);
        }
        $found = $lookup->lookup($digits);
        if ($found !== null && ! $found->active) {
            throw ValidationException::withMessages(['abn' => 'That ABN is cancelled on the Australian Business Register.']);
        }
        $legal = trim((string) ($data['legal_name'] ?? ''));
        if ($found === null && $legal === '') {
            throw ValidationException::withMessages(['legal_name' => 'Enter your legal name as it appears on the ABN register.']);
        }

        $old = $agency->only(['legal_name', 'abn', 'gst_registered']);
        $agency->forceFill([
            'abn' => AbnLookup::format($digits),
            'legal_name' => $found !== null && $found->entityName !== '' ? $found->entityName : $legal,
            'gst_registered' => $found !== null ? $found->gstRegistered : $request->boolean('gst_registered'),
            'abn_verified_at' => $found !== null ? now() : null,
        ])->save();
        $audit->log('agency.abn_updated', $agency, $old, $agency->only(['legal_name', 'abn', 'gst_registered']), $request->user());

        return back()->with('status', $found !== null ? 'abn-checked' : 'abn-saved');
    }

    public function updateBrand(Request $request, AuditLogger $audit): RedirectResponse
    {
        $storefront = $this->agency()->storefront;
        abort_if($storefront === null, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'tagline' => ['nullable', 'string', 'max:140'],
            'primary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            // No SVG: it can carry scripts.
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=64,min_height=64,max_width=4000,max_height=4000'],
            'remove_logo' => ['boolean'],
        ]);

        $attributes = ['name' => $data['name'], 'tagline' => $data['tagline'] ?? null, 'primary_color' => strtoupper($data['primary_color'])];
        $old = $storefront->logo_path;
        $logo = $request->file('logo');
        if ($logo instanceof UploadedFile) {
            $attributes['logo_path'] = $logo->store('storefronts/'.$storefront->id, 'public') ?: null;
        } elseif ($request->boolean('remove_logo')) {
            $attributes['logo_path'] = null;
        }
        if (array_key_exists('logo_path', $attributes) && $old !== null) {
            Storage::disk('public')->delete($old);
        }

        $storefront->update($attributes);
        app(BrandKits::class)->syncFromStorefront($storefront);
        $audit->log('storefront.brand_updated', $storefront, [], array_diff_key($attributes, ['logo_path' => 1]), $request->user());

        return back()->with('status', 'brand-saved');
    }

    private function agency(): Agency
    {
        $agency = $this->current->get();
        abort_if($agency === null, 403);

        return $agency;
    }
}
