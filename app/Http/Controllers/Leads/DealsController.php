<?php

namespace App\Http\Controllers\Leads;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Leads\Models\LeadAssignment;
use App\Domain\Leads\Models\LeadContext;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\SellerLeads;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A seller prospect in the pipeline, for its agent (or any principal or admin). Sprint 11.1 adds
 * the prospect and "I've been in touch"; Sprint 11.2 adds the board, stages and activities.
 */
class DealsController extends Controller
{
    public function __construct(protected readonly CurrentAgency $current, protected readonly SellerLeads $leads) {}

    public static function routes(string $area): void
    {
        Route::get('pipeline/{deal}', [static::class, 'show'])->defaults('area', $area)->whereNumber('deal')->name('pipeline.show');
        Route::post('pipeline/{deal}/contacted', [static::class, 'contacted'])->defaults('area', $area)->whereNumber('deal')->name('pipeline.contacted');
    }

    public function show(Request $request, int $deal): Response
    {
        $model = $this->deal($request, $deal);
        $model->load(['agent', 'suburb']);

        return Inertia::render('pipeline/deal', [
            'area' => $this->area($request),
            'deal' => $this->present($model),
            'assignments' => LeadAssignment::query()->with('user')->where('lead_type', 'deal')->where('lead_id', $model->id)->orderBy('id')->get()->map(fn (LeadAssignment $a) => [
                'agent' => $a->user->name, 'reason' => $a->reason, 'at' => $a->assigned_at->setTimezone('Australia/Sydney')->format('j M g:ia'),
                'moved' => $a->moved_at !== null ? ($a->move_reason ?? 'Moved on') : null,
            ])->values(),
        ]);
    }

    public function contacted(Request $request, int $deal): RedirectResponse
    {
        $this->leads->contacted($this->deal($request, $deal), $this->user($request));

        return back()->with('status', 'Noted. The lead is yours.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function present(PipelineDeal $d): array
    {
        return [
            'id' => $d->id, 'name' => $d->name, 'email' => $d->email, 'phone' => $d->phone, 'address' => $d->address, 'suburb' => $d->suburb?->label(),
            'property_type' => $d->property_type, 'source' => LeadContext::SOURCES[$d->source] ?? $d->source, 'stage' => $d->stage, 'stage_label' => $d->stageLabel(),
            'expected_price' => $d->expected_price, 'commission_percent' => $d->commission_percent, 'next_action' => $d->next_action,
            'next_action_at' => $d->next_action_at?->setTimezone('Australia/Sydney')->format('Y-m-d\TH:i'), 'lost_reason' => $d->lost_reason, 'message' => $d->message,
            'agent' => $d->agent?->name, 'agent_id' => $d->agent_id, 'contacted' => $d->first_contacted_at !== null, 'listing_id' => $d->listing?->public_id,
            'created' => $d->created_at->setTimezone('Australia/Sydney')->format('j M Y'),
        ];
    }

    /**
     * Deals this person can see: their own, or the agency's for principals and admins.
     *
     * @return Builder<PipelineDeal>
     */
    protected function scope(Request $request): Builder
    {
        $query = PipelineDeal::query()->where('agency_id', (int) $this->current->id());
        if ($this->area($request) === 'agent' || $this->current->role() === AgencyRole::Agent) {
            $query->where('agent_id', $this->user($request)->id);
        }

        return $query;
    }

    protected function deal(Request $request, int $id): PipelineDeal
    {
        return $this->scope($request)->findOrFail($id);
    }

    protected function area(Request $request): string
    {
        return $request->route('area') === 'agent' ? 'agent' : 'agency';
    }

    protected function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
