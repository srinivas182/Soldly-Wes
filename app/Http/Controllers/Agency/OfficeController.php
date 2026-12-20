<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Agency\Models\Office;
use App\Domain\Agency\Subscriptions\PlanLimits;
use App\Domain\Geo\Models\Suburb;
use App\Domain\Geo\SuburbSearch;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/**
 * The agency's offices: add, change, choose the head office, remove (Sprint 48.23).
 * Plans are sold by number of offices, and brand kits, agents and listings can belong to one.
 */
class OfficeController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly AuditLogger $audit) {}

    public static function routes(): void
    {
        Route::get('offices/suburbs', [self::class, 'suburbs'])->middleware('throttle:address-lookup')->name('offices.suburbs');
        Route::post('offices', [self::class, 'store'])->name('offices.store');
        Route::put('offices/{office}', [self::class, 'update'])->whereNumber('office')->name('offices.update');
        Route::post('offices/{office}/head', [self::class, 'makeHead'])->whereNumber('office')->name('offices.head');
        Route::delete('offices/{office}', [self::class, 'destroy'])->whereNumber('office')->name('offices.destroy');
    }

    /**
     * The offices for the setup page.
     *
     * @return list<array<string, mixed>>
     */
    public static function list(Agency $agency): array
    {
        $members = AgentProfile::query()->withoutGlobalScopes()->whereNotNull('office_id')->where('agency_id', $agency->id)
            ->selectRaw('office_id, count(*) as n')->groupBy('office_id')->pluck('n', 'office_id');
        $listings = Listing::query()->withoutGlobalScopes()->whereNotNull('office_id')->where('agency_id', $agency->id)
            ->selectRaw('office_id, count(*) as n')->groupBy('office_id')->pluck('n', 'office_id');

        return array_values(Office::query()->withoutGlobalScopes()->with('suburb')->where('agency_id', $agency->id)
            ->orderByDesc('is_head_office')->orderBy('name')->get()
            ->map(fn (Office $o): array => [
                'id' => $o->id,
                'name' => $o->name,
                'street_address' => $o->street_address,
                'suburb' => $o->suburb === null ? null : ['id' => $o->suburb->id, 'label' => $o->suburb->label()],
                'phone' => $o->phone,
                'email' => $o->email,
                'is_head_office' => $o->is_head_office,
                'members' => (int) ($members[$o->id] ?? 0),
                'listings' => (int) ($listings[$o->id] ?? 0),
            ])->all());
    }

    /** Suburb suggestions for the office form, on whichever address the back office is open. */
    public function suburbs(Request $request, SuburbSearch $search): JsonResponse
    {
        $this->agency();
        $query = trim((string) $request->query('q', ''));

        return response()->json([
            'data' => mb_strlen($query) > 60 ? [] : $search->search($query, 8)->map(fn (Suburb $s) => ['id' => $s->id, 'label' => $s->label()])->values(),
        ]);
    }

    public function store(Request $request, PlanLimits $limits): RedirectResponse
    {
        $agency = $this->agency();
        $data = $this->validated($request);
        if (! $limits->canAddOffice($agency)) {
            $plan = $agency->subscription?->plan;
            $max = (int) $plan?->max_offices;
            throw ValidationException::withMessages(['name' => "Your {$plan?->name} plan includes {$max} ".($max === 1 ? 'office' : 'offices').'. Move to a bigger plan in Billing for more.']);
        }
        $first = ! $agency->offices()->exists();
        $office = $agency->offices()->create($data + ['is_head_office' => $first]);
        $this->audit->log('agency.office_added', $office, [], $office->only(['name', 'street_address', 'suburb_id', 'phone', 'email', 'is_head_office']), $request->user());

        return back()->with('status', $first ? 'Office added. It is your head office.' : 'Office added.');
    }

    public function update(Request $request, int $office): RedirectResponse
    {
        $model = $this->office($office);
        $data = $this->validated($request);
        $old = $model->only(array_keys($data));
        $model->update($data);
        $this->audit->log('agency.office_updated', $model, $old, $data, $request->user());

        return back()->with('status', 'Office saved.');
    }

    public function makeHead(Request $request, int $office): RedirectResponse
    {
        $model = $this->office($office);
        DB::transaction(function () use ($model): void {
            Office::query()->withoutGlobalScopes()->where('agency_id', $model->agency_id)->where('id', '!=', $model->id)->update(['is_head_office' => false]);
            $model->forceFill(['is_head_office' => true])->save();
        });
        $this->audit->log('agency.head_office_changed', $model, [], ['name' => $model->name], $request->user());

        return back()->with('status', "{$model->name} is now your head office.");
    }

    public function destroy(Request $request, int $office): RedirectResponse
    {
        $model = $this->office($office);
        $others = Office::query()->withoutGlobalScopes()->where('agency_id', $model->agency_id)->where('id', '!=', $model->id)->exists();
        if ($model->is_head_office && $others) {
            throw ValidationException::withMessages(['office' => 'Make another office the head office before removing this one.']);
        }
        $this->audit->log('agency.office_removed', $model, $model->only(['name', 'street_address', 'suburb_id', 'phone', 'email', 'is_head_office']), [], $request->user());
        $model->delete(); // team members and listings keep going without an office; its own brand kit goes

        return back()->with('status', 'Office removed.');
    }

    /** @return array{name: string, street_address: string, suburb_id: int|null, phone: string|null, email: string|null} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'street_address' => ['required', 'string', 'max:160'],
            'suburb_id' => ['required', 'integer', 'exists:suburbs,id'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()\-]{8,}$/'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:190'],
        ], [
            'suburb_id.required' => 'Choose the suburb.',
            'phone.regex' => 'Enter a phone number, for example 03 5222 1234.',
        ]);

        return [
            'name' => trim($data['name']),
            'street_address' => trim($data['street_address']),
            'suburb_id' => (int) $data['suburb_id'],
            'phone' => ($data['phone'] ?? null) ?: null,
            'email' => ($data['email'] ?? null) ? strtolower(trim((string) $data['email'])) : null,
        ];
    }

    private function office(int $id): Office
    {
        $this->agency();

        return Office::query()->withoutGlobalScopes()->where('agency_id', $this->agency()->id)->whereKey($id)->firstOrFail();
    }

    private function agency(): Agency
    {
        abort_unless($this->current->role()?->canManageSettings() === true, 403);
        $agency = $this->current->get();
        abort_if($agency === null, 404);

        return $agency;
    }
}
