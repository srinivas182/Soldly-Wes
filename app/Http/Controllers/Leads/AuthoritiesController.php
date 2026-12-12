<?php

namespace App\Http\Controllers\Leads;

use App\Domain\Authorities\Authorities;
use App\Domain\Authorities\Models\ListingAuthority;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Online listing authorities (Sprint 11.4): prepare from the prospect, fill in, check the state's
 * rules, send, follow, change the Victorian estimate, and the agency's authority register.
 */
class AuthoritiesController extends DealsController
{
    public static function routes(string $area): void
    {
        Route::post('pipeline/{deal}/authority', [self::class, 'prepare'])->defaults('area', $area)->whereNumber('deal')->name('authorities.prepare');
        Route::get('authorities/{authority}', [self::class, 'editAuthority'])->defaults('area', $area)->whereNumber('authority')->name('authorities.edit');
        Route::put('authorities/{authority}', [self::class, 'updateAuthority'])->defaults('area', $area)->whereNumber('authority')->name('authorities.update');
        Route::post('authorities/{authority}/upload', [self::class, 'upload'])->defaults('area', $area)->whereNumber('authority')->middleware('throttle:20,1')->name('authorities.upload');
        Route::post('authorities/{authority}/send', [self::class, 'send'])->defaults('area', $area)->whereNumber('authority')->middleware('throttle:20,1')->name('authorities.send');
        Route::post('authorities/{authority}/cancel', [self::class, 'cancelAuthority'])->defaults('area', $area)->whereNumber('authority')->name('authorities.cancel');
        Route::post('authorities/{authority}/from-proposal', [self::class, 'fromProposal'])->defaults('area', $area)->whereNumber('authority')->name('authorities.from-proposal'); // Sprint 24.2
        Route::post('authorities/{authority}/price', [self::class, 'price'])->defaults('area', $area)->whereNumber('authority')->name('authorities.price');
        Route::get('authorities/{authority}/pdf', [self::class, 'pdf'])->defaults('area', $area)->whereNumber('authority')->name('authorities.pdf');
    }

    public function prepare(Request $request, int $deal): RedirectResponse
    {
        $authority = app(Authorities::class)->prepare($this->deal($request, $deal), $this->user($request));

        return redirect("/{$this->area($request)}/authorities/{$authority->id}");
    }

    public function editAuthority(Request $request, int $authority): Response
    {
        $a = $this->authority($request, $authority);
        $tz = (string) config('sale.timezones.'.$a->state, 'Australia/Sydney');

        return Inertia::render('pipeline/authority', [
            'area' => $this->area($request),
            'authority' => [
                'id' => $a->id, 'state' => $a->state, 'form' => $a->form, 'authority_type' => $a->authority_type, 'starts_on' => $a->starts_on->toDateString(), 'ends_on' => $a->ends_on->toDateString(),
                'price_low' => $a->price_low, 'price_high' => $a->price_high, 'comparables' => $a->comparables ?? [], 'commission_percent' => $a->commission_percent,
                'commission_note' => $a->commission_note, 'marketing' => $a->marketing ?? [], 'disclosures' => $a->disclosures, 'just_sold_consent' => $a->just_sold_consent, 'owners' => $a->owners, 'title_reference' => $a->title_reference,
                'cooling_off_waived' => $a->cooling_off_waived, 'guide_confirmed' => $a->guide_confirmed, 'uploaded' => $a->upload_path !== null,
                'status' => $a->status, 'status_label' => ListingAuthority::STATUSES[$a->status] ?? $a->status,
                'signing_opens_at' => $a->signing_opens_at?->setTimezone($tz)->format('g:ia l j F'), 'cooling_off_ends_at' => $a->cooling_off_ends_at?->setTimezone($tz)->format('g:ia l j F'),
                'signed_at' => $a->signed_at?->setTimezone($tz)->format('j F Y'), 'listing_id' => $a->listing?->public_id, 'price_changes' => $a->price_changes ?? [],
            ],
            'deal' => $this->present($a->deal),
            'problems' => $a->status === 'draft' ? app(Authorities::class)->problems($a) : [],
            'can_copy_proposal' => $a->status === 'draft' && $a->deal !== null && app(Authorities::class)->proposalFor($a->deal) !== null,
            'types' => ListingAuthority::TYPES,
        ]);
    }

    public function updateAuthority(Request $request, int $authority): RedirectResponse
    {
        $a = $this->authority($request, $authority);
        abort_unless($a->status === 'draft', 409, 'This authority has gone out and can no longer change.');
        $data = $request->validate([
            'form' => ['required', Rule::in(['soldly', 'upload'])], 'authority_type' => ['required', Rule::in(array_keys(ListingAuthority::TYPES))],
            'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on'],
            'price_low' => ['nullable', 'integer', 'min:10000'], 'price_high' => ['nullable', 'integer', 'gte:price_low'],
            'comparables' => ['array', 'max:10'], 'comparables.*.address' => ['required', 'string', 'max:200'], 'comparables.*.price' => ['required', 'integer', 'min:10000'], 'comparables.*.sold' => ['required', 'date_format:Y-m-d'],
            'commission_percent' => ['required', 'numeric', 'min:0', 'max:10'], 'commission_note' => ['nullable', 'string', 'max:300'],
            'marketing' => ['array', 'max:20'], 'marketing.*.item' => ['required', 'string', 'max:120'], 'marketing.*.cost' => ['required', 'numeric', 'min:0', 'max:100000'],
            'disclosures' => ['nullable', 'string', 'max:3000'], 'title_reference' => ['nullable', 'string', 'max:60'],
            'owners' => ['required', 'array', 'min:1', 'max:6'], 'owners.*.name' => ['required', 'string', 'max:120'], 'owners.*.email' => ['required', 'email', 'max:190'], 'owners.*.mobile' => ['required', 'string', 'max:32'],
            'cooling_off_waived' => ['boolean'], 'guide_confirmed' => ['boolean'], 'just_sold_consent' => ['nullable', 'boolean'],
        ]);
        $a->fill([
            ...collect($data)->only(['form', 'authority_type', 'starts_on', 'ends_on', 'commission_note', 'disclosures', 'title_reference'])->all(),
            'price_low' => $data['price_low'] ?? null, 'price_high' => $data['price_high'] ?? null, 'commission_percent' => number_format((float) $data['commission_percent'], 2, '.', ''),
            'comparables' => array_values(array_map(fn ($c) => ['address' => $c['address'], 'price' => (int) $c['price'], 'sold' => $c['sold']], (array) ($data['comparables'] ?? []))),
            'marketing' => array_values(array_map(fn ($m) => ['item' => $m['item'], 'cost_cents' => (int) round((float) $m['cost'] * 100)], (array) ($data['marketing'] ?? []))),
            'owners' => array_values(array_map(fn ($o) => ['name' => trim($o['name']), 'email' => mb_strtolower(trim($o['email'])), 'mobile' => trim($o['mobile'])], (array) $data['owners'])),
            'cooling_off_waived' => (bool) ($data['cooling_off_waived'] ?? false), 'guide_confirmed' => (bool) ($data['guide_confirmed'] ?? false),
        ])->forceFill(['just_sold_consent' => isset($data['just_sold_consent']) ? (bool) $data['just_sold_consent'] : null])->save();

        return back()->with('status', 'Saved.');
    }

    public function upload(Request $request, int $authority): RedirectResponse
    {
        $a = $this->authority($request, $authority);
        abort_unless($a->status === 'draft', 409);
        $request->validate(['file' => ['required', 'file', 'mimes:pdf', 'max:20480']]);
        $path = $request->file('file')?->storeAs('authorities/'.$a->id, Str::random(12).'.pdf', (string) config('compliance.vault.disk', 'local'));
        abort_unless(is_string($path), 500, 'The file could not be saved.');
        $a->forceFill(['upload_path' => $path, 'form' => 'upload'])->save();

        return back()->with('status', 'Uploaded. It is sent as it is, for every owner and you to sign.');
    }

    public function send(Request $request, int $authority): RedirectResponse
    {
        $a = $this->authority($request, $authority);
        app(Authorities::class)->send($a, $this->user($request));

        return back()->with('status', $a->refresh()->status === 'guide_sent' ? 'The guide and the proposed agreement went to the owners. Signing opens on the next business day.' : 'Sent for signing.');
    }

    public function cancelAuthority(Request $request, int $authority): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        app(Authorities::class)->cancel($this->authority($request, $authority), $this->user($request), (string) $data['reason']);

        return back()->with('status', 'Cancelled.');
    }

    public function fromProposal(Request $request, int $authority): RedirectResponse
    {
        $copied = app(Authorities::class)->copyFromProposal($this->authority($request, $authority), $this->user($request));

        return back()->with('status', $copied ? 'Copied the price, comparable sales, commission and marketing from the proposal.' : 'There is no proposal to copy from.');
    }

    public function price(Request $request, int $authority): RedirectResponse
    {
        $data = $request->validate(['price_low' => ['required', 'integer', 'min:10000'], 'price_high' => ['nullable', 'integer', 'gte:price_low']]);
        app(Authorities::class)->changePrice($this->authority($request, $authority), $this->user($request), (int) $data['price_low'], isset($data['price_high']) ? (int) $data['price_high'] : null);

        return back()->with('status', 'Updated. The owners have been told in writing.');
    }

    public function pdf(Request $request, int $authority): HttpResponse
    {
        $a = $this->authority($request, $authority);

        return response(app(Authorities::class)->pdf($a), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="listing-authority-'.$a->id.'.pdf"']);
    }

    /** The agency's authority register, on screen or as a CSV for audits. */
    public function register(Request $request): Response|StreamedResponse
    {
        $rows = ListingAuthority::query()->with(['deal', 'agent'])->where('agency_id', (int) $this->current->id())->latest('id')->get()->map(fn (ListingAuthority $a) => [
            'id' => $a->id, 'address' => $a->deal->address, 'agent' => $a->agent->name, 'state' => $a->state, 'type' => ListingAuthority::TYPES[$a->authority_type] ?? $a->authority_type,
            'starts_on' => $a->starts_on->toDateString(), 'ends_on' => $a->ends_on->toDateString(), 'status' => ListingAuthority::STATUSES[$a->status] ?? $a->status,
            'signed_at' => $a->signed_at?->toDateString(), 'ending_soon' => $a->status === 'signed' && $a->ends_on->lte(now()->addDays(14)),
        ]);
        if ($request->query('format') === 'csv') {
            return response()->streamDownload(function () use ($rows): void {
                $out = fopen('php://output', 'w');
                if ($out === false) {
                    return;
                }
                fputcsv($out, ['Property', 'Agent', 'State', 'Type', 'Starts', 'Ends', 'Status', 'Signed']);
                foreach ($rows as $r) {
                    fputcsv($out, [$r['address'], $r['agent'], $r['state'], $r['type'], $r['starts_on'], $r['ends_on'], $r['status'], $r['signed_at']]);
                }
                fclose($out);
            }, 'authority-register.csv', ['Content-Type' => 'text/csv']);
        }

        return Inertia::render('pipeline/authorities', ['rows' => $rows->values()]);
    }

    private function authority(Request $request, int $id): ListingAuthority
    {
        $a = ListingAuthority::query()->where('agency_id', (int) $this->current->id())->findOrFail($id);
        $this->deal($request, $a->pipeline_deal_id);

        return $a;
    }
}
