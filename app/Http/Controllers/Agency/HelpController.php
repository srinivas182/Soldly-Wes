<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Marketplace\MarketplaceDirectory;
use App\Domain\Marketplace\Models\AgencyMarketplace;
use App\Domain\Marketplace\Models\AgencyService;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The agency's Get Help settings (Sprint 10.1): the tasks it sells and their fixed prices, the
 * suburbs it covers and when, which agents do the work, and the marketplace terms. Principals and
 * admins edit; only a principal accepts the terms.
 */
class HelpController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly MarketplaceDirectory $directory, private readonly AuditLogger $audit) {}

    public function show(): Response
    {
        $agency = $this->agency();
        $settings = $this->settings($agency);
        $services = AgencyService::query()->where('agency_id', $agency->id)->get()->keyBy('task_type');

        return Inertia::render('areas/agency/help', [
            'tab' => 'settings',
            'settings' => [
                'active' => $settings->active,
                'terms_accepted_at' => $settings->terms_accepted_at?->setTimezone('Australia/Sydney')->format('j M Y'),
                'base_suburb' => $settings->baseSuburb === null ? null : ['id' => $settings->baseSuburb->id, 'label' => $settings->baseSuburb->label()],
                'radius_km' => $settings->radius_km,
                'suburbs' => $settings->suburbs->map(fn (Suburb $s) => ['id' => $s->id, 'label' => $s->label()])->values(),
                'availability' => $settings->availability ?? AgencyMarketplace::defaultHours(),
                'blocked_dates' => $settings->blocked_dates ?? [],
                'full_service_terms' => (string) $settings->full_service_terms,
            ],
            'services' => collect((array) config('marketplace.tasks'))->map(fn (array $task, string $key) => [
                'task' => $key,
                'label' => $task['label'],
                'help' => $task['help'],
                'licensed' => (bool) $task['licensed'],
                'price' => ($s = $services->get($key)) !== null ? round($s->price_cents / 100, 2) : null,
                'includes' => $s->includes ?? $task['includes'],
                'active' => $s->active ?? false,
            ])->values(),
            'agents' => AgentProfile::query()->with('user')->orderBy('position')->get()->map(fn (AgentProfile $p) => [
                'id' => $p->id,
                'name' => $p->user->name ?? '',
                'licence' => $p->licence_number !== null && $p->licence_number !== '' ? trim("{$p->licence_state} {$p->licence_number}") : null, // not just the state (Sprint 24.3)
                'marketplace' => $p->marketplace,
            ])->values(),
            'checks' => [
                'licence_verified' => $agency->isLicenceVerified(),
                'payments_connected' => $agency->storefront?->paymentAccount->charges_enabled ?? false,
                'has_service' => $services->where('active', true)->isNotEmpty(),
                'has_agent' => AgentProfile::query()->where('marketplace', true)->whereNotNull('licence_number')->exists(),
                'has_area' => $settings->suburbs->isNotEmpty() || ($settings->base_suburb_id !== null && $settings->radius_km !== null),
            ],
            'card' => $this->directory->card($agency),
            'fee_percent' => (int) config('marketplace.fee_bps') / 100,
            'can_edit' => $this->role()?->canManageSettings() ?? false,
            'is_principal' => $this->role() === AgencyRole::Principal,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $agency = $this->agency();
        $time = 'regex:/^([01]\d|2[0-3]):[0-5]\d$/';
        $data = $request->validate([
            'base_suburb_id' => ['nullable', 'integer', Rule::exists('suburbs', 'id')],
            'radius_km' => ['nullable', 'integer', 'min:1', 'max:100'],
            'suburb_ids' => ['array', 'max:100'],
            'suburb_ids.*' => ['integer', Rule::exists('suburbs', 'id')],
            'availability' => ['required', 'array'],
            'availability.*' => ['nullable', 'array', 'size:2'],
            'availability.*.*' => ['string', $time],
            'blocked_dates' => ['array', 'max:60'],
            'blocked_dates.*' => ['date_format:Y-m-d'],
            'full_service_terms' => ['nullable', 'string', 'max:300'],
            'active' => ['required', 'boolean'],
        ]);
        $settings = $this->settings($agency);
        $hours = [];
        foreach (AgencyMarketplace::DAYS as $day) {
            $h = $data['availability'][$day] ?? null;
            if (is_array($h) && $h[0] >= $h[1]) {
                throw ValidationException::withMessages(["availability.{$day}" => 'The finish time must be after the start time.']);
            }
            $hours[$day] = is_array($h) ? [(string) $h[0], (string) $h[1]] : null;
        }
        // A radius is measured from the office suburb (Sprint 24.3: it saved without one).
        if (($data['radius_km'] ?? null) !== null && ($data['base_suburb_id'] ?? null) === null) {
            throw ValidationException::withMessages(['base_suburb_id' => 'Choose your office suburb, so we know where the radius starts.']);
        }
        if ($data['active'] && $settings->terms_accepted_at === null) {
            throw ValidationException::withMessages(['active' => 'A principal needs to accept the marketplace terms first.']);
        }

        DB::transaction(function () use ($settings, $data, $hours): void {
            $settings->fill([
                'base_suburb_id' => $data['base_suburb_id'] ?? null,
                'radius_km' => $data['radius_km'] ?? null,
                'availability' => $hours,
                'blocked_dates' => array_values(array_unique((array) ($data['blocked_dates'] ?? []))),
                'full_service_terms' => $data['full_service_terms'] ?? null,
                'active' => (bool) $data['active'],
            ])->save();
            $settings->suburbs()->sync(array_values(array_unique(array_map('intval', (array) ($data['suburb_ids'] ?? [])))));
        });
        $this->audit->log('marketplace.settings_updated', $agency, [], ['active' => (bool) $data['active']]);

        return back()->with('status', 'Saved.');
    }

    public function services(Request $request): RedirectResponse
    {
        $agency = $this->agency();
        $types = array_keys((array) config('marketplace.tasks'));
        $data = $request->validate([
            'services' => ['required', 'array'],
            'services.*.task' => ['required', Rule::in($types)],
            'services.*.price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'services.*.includes' => ['nullable', 'string', 'max:500'],
            'services.*.active' => ['required', 'boolean'],
        ]);
        foreach ($data['services'] as $i => $row) {
            if ($row['active'] && ($row['price'] ?? null) === null) {
                throw ValidationException::withMessages(["services.{$i}.price" => 'Set a price before you offer this task.']);
            }
        }
        DB::transaction(function () use ($agency, $data): void {
            foreach ($data['services'] as $row) {
                if (($row['price'] ?? null) === null && ! $row['active']) {
                    AgencyService::query()->where('agency_id', $agency->id)->where('task_type', $row['task'])->update(['active' => false]);

                    continue;
                }
                AgencyService::query()->updateOrCreate(['agency_id' => $agency->id, 'task_type' => $row['task']], [
                    'price_cents' => (int) round(((float) $row['price']) * 100),
                    'includes' => $row['includes'] ?? null,
                    'minutes' => config("marketplace.tasks.{$row['task']}.minutes"),
                    'active' => (bool) $row['active'],
                ]);
            }
        });
        $this->audit->log('marketplace.services_updated', $agency);

        return back()->with('status', 'Your prices are saved.');
    }

    public function agent(Request $request, int $profile): RedirectResponse
    {
        $data = $request->validate(['marketplace' => ['required', 'boolean']]);
        $agent = AgentProfile::query()->findOrFail($profile);
        if ($data['marketplace'] && ($agent->licence_number === null || $agent->licence_number === '')) {
            $name = $agent->user->name ?? 'This agent';
            throw ValidationException::withMessages(['marketplace' => "{$name} needs a licence number first. They add it under My brand."]);
        }
        $agent->forceFill(['marketplace' => (bool) $data['marketplace']])->save();

        return back()->with('status', 'Saved.');
    }

    public function terms(Request $request): RedirectResponse
    {
        abort_unless($this->role() === AgencyRole::Principal, 403);
        $request->validate(['accept' => ['accepted']]);
        $agency = $this->agency();
        $this->settings($agency)->forceFill(['terms_accepted_at' => now(), 'terms_accepted_by' => $request->user()?->getAuthIdentifier()])->save();
        $this->audit->log('marketplace.terms_accepted', $agency);

        return back()->with('status', 'Thanks. You can now take Get Help jobs.');
    }

    private function settings(Agency $agency): AgencyMarketplace
    {
        return AgencyMarketplace::query()->firstOrCreate(['agency_id' => $agency->id], ['active' => false])->load(['baseSuburb', 'suburbs']);
    }

    private function agency(): Agency
    {
        return Agency::query()->findOrFail($this->current->id());
    }

    private function role(): ?AgencyRole
    {
        return $this->current->role();
    }
}
