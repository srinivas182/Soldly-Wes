<?php

namespace App\Http\Controllers\Leads;

use App\Domain\Agency\Models\Agency;
use App\Domain\Proposals\Models\Proposal;
use App\Domain\Proposals\Models\ProposalView;
use App\Domain\Proposals\Proposals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Building and sending proposals (Sprint 11.3), for the prospect's agent or a principal; and the
 * agency's proposal template.
 */
class ProposalsController extends DealsController
{
    public static function routes(string $area): void
    {
        Route::post('pipeline/{deal}/proposals', [self::class, 'createProposal'])->defaults('area', $area)->whereNumber('deal')->name('proposals.store');
        Route::get('proposals/{proposal}', [self::class, 'editProposal'])->defaults('area', $area)->whereNumber('proposal')->name('proposals.edit');
        Route::put('proposals/{proposal}', [self::class, 'updateProposal'])->defaults('area', $area)->whereNumber('proposal')->name('proposals.update');
        Route::post('proposals/{proposal}/send', [self::class, 'send'])->defaults('area', $area)->whereNumber('proposal')->middleware('throttle:20,1')->name('proposals.send');
        Route::get('proposals/{proposal}/pdf', [self::class, 'pdf'])->defaults('area', $area)->whereNumber('proposal')->name('proposals.pdf');
    }

    public function createProposal(Request $request, int $deal): RedirectResponse
    {
        $proposal = app(Proposals::class)->create($this->deal($request, $deal), $this->user($request));

        return redirect("/{$this->area($request)}/proposals/{$proposal->id}");
    }

    public function editProposal(Request $request, int $proposal): Response
    {
        $model = $this->proposal($request, $proposal);
        $service = app(Proposals::class);
        $views = ProposalView::query()->where('proposal_id', $model->id)->where('section', '!=', 'open')->selectRaw('section, sum(seconds) as seconds')->groupBy('section')->pluck('seconds', 'section');

        return Inertia::render('pipeline/proposal', [
            'area' => $this->area($request),
            'proposal' => [
                'id' => $model->id, 'status' => $model->status, 'intro' => $model->intro, 'about' => $model->about, 'method_of_sale' => $model->method_of_sale,
                'price_low' => $model->price_low, 'price_high' => $model->price_high, 'comparables' => $model->comparables ?? [], 'marketing' => $model->marketing ?? [],
                'commission_percent' => $model->commission_percent, 'fees_note' => $model->fees_note, 'demand' => $model->demand, 'url' => $model->status !== 'draft' ? $model->url() : null,
                'sent_at' => $model->sent_at?->setTimezone('Australia/Sydney')->format('j M g:ia'), 'first_viewed_at' => $model->first_viewed_at?->setTimezone('Australia/Sydney')->format('j M g:ia'),
                'view_count' => $model->view_count, 'accepted' => $model->accepted_at !== null ? "{$model->accepted_name}, ".$model->accepted_at->setTimezone('Australia/Sydney')->format('j M g:ia') : null,
                'sections_read' => collect(Proposal::SECTIONS)->map(fn ($label, $key) => ['label' => $label, 'seconds' => (int) ($views[$key] ?? 0)])->values(),
            ],
            'deal' => $this->present($model->deal),
            'suggestions' => app(Proposals::class)->suggestions($model->deal),
            'problems' => $service->problems($model),
            'methods' => Proposal::METHODS,
        ]);
    }

    public function updateProposal(Request $request, int $proposal): RedirectResponse
    {
        $model = $this->proposal($request, $proposal);
        abort_if(in_array($model->status, ['accepted', 'withdrawn'], true), 409, 'This proposal can no longer change.');
        $data = $request->validate([
            'intro' => ['nullable', 'string', 'max:3000'], 'about' => ['nullable', 'string', 'max:3000'], 'method_of_sale' => ['required', Rule::in(array_keys(Proposal::METHODS))],
            'price_low' => ['nullable', 'integer', 'min:10000'], 'price_high' => ['nullable', 'integer', 'min:10000', 'gte:price_low'],
            'comparables' => ['array', 'max:10'], 'comparables.*.address' => ['required', 'string', 'max:200'], 'comparables.*.price' => ['required', 'integer', 'min:10000'],
            'comparables.*.sold' => ['required', 'date_format:Y-m-d'], 'comparables.*.notes' => ['nullable', 'string', 'max:300'], 'comparables.*.source' => ['nullable', 'string', 'max:20'],
            'marketing' => ['array', 'max:20'], 'marketing.*.item' => ['required', 'string', 'max:120'], 'marketing.*.cost' => ['required', 'numeric', 'min:0', 'max:100000'],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:10'], 'fees_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $model->fill([
            'intro' => $data['intro'] ?? null, 'about' => $data['about'] ?? null, 'method_of_sale' => $data['method_of_sale'], 'price_low' => $data['price_low'] ?? null,
            'price_high' => $data['price_high'] ?? ($data['price_low'] ?? null),
            'comparables' => array_values(array_map(fn ($c) => ['address' => $c['address'], 'price' => (int) $c['price'], 'sold' => $c['sold'], 'notes' => $c['notes'] ?? null, 'source' => $c['source'] ?? 'Agent'], (array) ($data['comparables'] ?? []))),
            'marketing' => array_values(array_map(fn ($m) => ['item' => $m['item'], 'cost_cents' => (int) round((float) $m['cost'] * 100)], (array) ($data['marketing'] ?? []))),
            'commission_percent' => isset($data['commission_percent']) ? number_format((float) $data['commission_percent'], 2, '.', '') : null, 'fees_note' => $data['fees_note'] ?? null,
        ])->save();
        $model->deal->forceFill(['commission_percent' => $model->commission_percent, 'expected_price' => $model->price_high ?? $model->deal->expected_price])->save();

        return back()->with('status', 'Saved.');
    }

    public function send(Request $request, int $proposal): RedirectResponse
    {
        app(Proposals::class)->send($this->proposal($request, $proposal), $this->user($request));

        return back()->with('status', 'Sent. You will be told when the owner opens it.');
    }

    public function pdf(Request $request, int $proposal): HttpResponse
    {
        $model = $this->proposal($request, $proposal);

        return response(app(Proposals::class)->pdf($model), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="proposal-'.$model->id.'.pdf"']);
    }

    /** The agency's proposal template (principals and admins). */
    public function template(): Response
    {
        $template = app(Proposals::class)->template(Agency::query()->findOrFail((int) $this->current->id()));

        return Inertia::render('pipeline/proposal-template', [
            'template' => ['intro' => $template->intro, 'about' => $template->about, 'method_of_sale' => $template->method_of_sale, 'marketing' => $template->marketing ?? [],
                'commission_percent' => $template->commission_percent, 'fees_note' => $template->fees_note],
            'methods' => Proposal::METHODS,
        ]);
    }

    public function saveTemplate(Request $request): RedirectResponse
    {
        $template = app(Proposals::class)->template(Agency::query()->findOrFail((int) $this->current->id()));
        $data = $request->validate([
            'intro' => ['nullable', 'string', 'max:3000'], 'about' => ['nullable', 'string', 'max:3000'], 'method_of_sale' => ['required', Rule::in(array_keys(Proposal::METHODS))],
            'marketing' => ['array', 'max:20'], 'marketing.*.item' => ['required', 'string', 'max:120'], 'marketing.*.cost' => ['required', 'numeric', 'min:0', 'max:100000'],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:10'], 'fees_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $template->fill(['intro' => $data['intro'] ?? null, 'about' => $data['about'] ?? null, 'method_of_sale' => $data['method_of_sale'],
            'marketing' => array_values(array_map(fn ($m) => ['item' => $m['item'], 'cost_cents' => (int) round((float) $m['cost'] * 100)], (array) ($data['marketing'] ?? []))),
            'commission_percent' => isset($data['commission_percent']) ? number_format((float) $data['commission_percent'], 2, '.', '') : null, 'fees_note' => $data['fees_note'] ?? null])->save();

        return back()->with('status', 'Template saved. New proposals start from it.');
    }

    private function proposal(Request $request, int $id): Proposal
    {
        $model = Proposal::query()->where('agency_id', (int) $this->current->id())->findOrFail($id);
        $this->deal($request, $model->pipeline_deal_id); // the person must be able to see the prospect

        return $model;
    }
}
