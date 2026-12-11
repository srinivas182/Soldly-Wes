<?php

namespace App\Http\Controllers;

use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Compliance\Models\ComplianceItem;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Esign\Envelopes;
use App\Domain\Esign\EsignPlans;
use App\Domain\Esign\Models\Envelope;
use App\Domain\Esign\Models\EnvelopeSigner;
use App\Domain\Inspection\InspectionAccess;
use App\Domain\Listing\Models\Listing;
use App\Domain\Offer\Models\ListingOfferSettings;
use App\Domain\Sale\Conveyancers;
use App\Domain\Sale\Models\DirectoryConveyancer;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Models\SaleMessage;
use App\Domain\Sale\Models\SaleParty;
use App\Domain\Sale\NetProceeds;
use App\Domain\Sale\Notifications\SaleMessageReceived;
use App\Domain\Sale\SaleAdvice;
use App\Domain\Sale\SaleRecord;
use App\Domain\Sale\Sales;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Vault\Disclosure;
use App\Domain\Vault\DisclosureRecord;
use App\Domain\Vault\Models\DisclosureLink;
use App\Domain\Vault\Models\Document;
use App\Domain\Vault\Models\DocumentShare;
use App\Domain\Vault\Models\DocumentVersion;
use App\Domain\Vault\Vault;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Legal and documents for one listing: the state compliance checklist and the document vault.
 * For private sellers, agents (their listings) and the agency.
 */
class LegalController extends Controller
{
    public function __construct(
        private readonly InspectionAccess $listings,
        private readonly ComplianceChecklist $checklist,
        private readonly Vault $vault,
        private readonly Disclosure $disclosure,
    ) {}

    /** The same routes in each area. */
    public static function routes(string $area): void
    {
        $id = '[0-9a-z]{26}';
        Route::get('listings/{listing}/legal', [self::class, 'show'])->defaults('area', $area)->where('listing', $id)->name('legal.show');
        Route::post('listings/{listing}/legal/documents', [self::class, 'upload'])->defaults('area', $area)->where('listing', $id)->middleware('throttle:30,1')->name('legal.upload');
        Route::get('listings/{listing}/legal/versions/{version}', [self::class, 'download'])->defaults('area', $area)->where('listing', $id)->whereNumber('version')->middleware('throttle:60,1')->name('legal.download');
        Route::put('listings/{listing}/legal/versions/{version}/issued', [self::class, 'issued'])->defaults('area', $area)->where('listing', $id)->whereNumber('version')->name('legal.issued');
        Route::delete('listings/{listing}/legal/documents/{document}', [self::class, 'remove'])->defaults('area', $area)->where('listing', $id)->whereNumber('document')->name('legal.remove');
        Route::put('listings/{listing}/legal/items/{item}', [self::class, 'mark'])->defaults('area', $area)->where('listing', $id)->whereNumber('item')->name('legal.mark');
        Route::post('listings/{listing}/legal/items/{item}/override', [self::class, 'override'])->defaults('area', $area)->where('listing', $id)->whereNumber('item')->middleware('throttle:20,1')->name('legal.override');
        Route::put('listings/{listing}/legal/documents/{document}/sharing', [self::class, 'sharing'])->defaults('area', $area)->where('listing', $id)->whereNumber('document')->name('legal.sharing');
        Route::post('listings/{listing}/legal/share', [self::class, 'share'])->defaults('area', $area)->where('listing', $id)->middleware('throttle:30,1')->name('legal.share');
        Route::post('listings/{listing}/legal/links/{link}/resend', [self::class, 'resend'])->defaults('area', $area)->where('listing', $id)->whereNumber('link')->middleware('throttle:10,1')->name('legal.resend');
        Route::delete('listings/{listing}/legal/links/{link}', [self::class, 'revoke'])->defaults('area', $area)->where('listing', $id)->whereNumber('link')->name('legal.revoke');
        Route::post('listings/{listing}/legal/conveyancers', [self::class, 'invite'])->defaults('area', $area)->where('listing', $id)->middleware('throttle:10,1')->name('legal.conveyancers.invite');
        Route::post('listings/{listing}/legal/conveyancers/{party}/resend', [self::class, 'resendConveyancer'])->defaults('area', $area)->where('listing', $id)->whereNumber('party')->middleware('throttle:10,1')->name('legal.conveyancers.resend');
        Route::delete('listings/{listing}/legal/conveyancers/{party}', [self::class, 'removeConveyancer'])->defaults('area', $area)->where('listing', $id)->whereNumber('party')->name('legal.conveyancers.remove');
        Route::post('listings/{listing}/legal/conveyancers/{party}/messages', [self::class, 'messageConveyancer'])->defaults('area', $area)->where('listing', $id)->whereNumber('party')->middleware('throttle:30,1')->name('legal.conveyancers.message');
        Route::put('listings/{listing}/legal/sale/milestones/{key}', [self::class, 'milestone'])->defaults('area', $area)->where('listing', $id)->where('key', '[a-z_]+')->name('legal.sale.milestone');
        Route::get('listings/{listing}/legal/sale/advice.pdf', [self::class, 'advice'])->defaults('area', $area)->where('listing', $id)->name('legal.sale.advice');
        Route::post('listings/{listing}/legal/envelopes', [self::class, 'sendForSigning'])->defaults('area', $area)->where('listing', $id)->middleware('throttle:20,1')->name('legal.envelopes.send');
        Route::post('listings/{listing}/legal/envelopes/{envelope}/void', [self::class, 'voidEnvelope'])->defaults('area', $area)->where('listing', $id)->whereNumber('envelope')->name('legal.envelopes.void');
        Route::put('listings/{listing}/legal/proceeds', [self::class, 'proceeds'])->defaults('area', $area)->where('listing', $id)->name('legal.proceeds');
        Route::put('listings/{listing}/legal/sale/show-price', [self::class, 'showPrice'])->defaults('area', $area)->where('listing', $id)->name('legal.sale.show-price');
        Route::get('listings/{listing}/legal/sale/record.zip', [self::class, 'saleRecord'])->defaults('area', $area)->where('listing', $id)->middleware('throttle:10,1')->name('legal.sale.record');
        Route::get('listings/{listing}/legal/links/{link}/record.pdf', [self::class, 'record'])->defaults('area', $area)->where('listing', $id)->whereNumber('link')->name('legal.record');
    }

    public function show(Request $request, string $listing): Response
    {
        $area = $this->area($request);
        $model = $this->listing($request, $listing);
        $documents = Document::query()->with(['current', 'versions'])->where('listing_id', $model->id)->orderBy('kind')->orderBy('id')->get();

        return Inertia::render('listing/legal', [
            'area' => $area,
            'base' => "/{$area}/listings/{$model->public_id}/legal",
            'listing' => [
                'id' => $model->public_id,
                'address' => $model->displayAddress(),
                'state' => strtoupper((string) $model->state),
                'status' => $model->status->label(),
                'live' => in_array($model->status->value, ['active', 'under_offer'], true),
                'agency' => $model->agency_id !== null && $model->seller_id === null,
                'studio' => $area === 'agent' ? null : "/{$area}/listings/{$model->public_id}/edit",
            ],
            'items' => $this->checklist->present($model, $this->authUser($request)),
            'summary' => $this->checklist->summary($model),
            'blocking' => ['live' => $this->checklist->blocking($model, 'live'), 'signing' => $this->checklist->blocking($model, 'signing')],
            'when' => config('compliance.when'),
            'kinds' => config('compliance.kinds'),
            'documents' => $documents->map(fn (Document $d) => [
                'id' => $d->id,
                'kind' => $d->kind,
                'kind_label' => $d->kindLabel(),
                'title' => $d->title,
                'sharing' => $d->sharing,
                'pdf' => $d->current?->mime === 'application/pdf',
                'versions' => $d->versions->map(fn (DocumentVersion $v) => [
                    'id' => $v->id,
                    'version' => $v->version,
                    'name' => $v->original_name,
                    'size' => $v->size_bytes,
                    'sha256' => $v->sha256,
                    'issued_on' => $v->issued_on?->toDateString(),
                    'issued_by_ai' => $v->issued_on_source === 'ai',
                    'by' => $v->uploaded_name,
                    'role' => $v->uploaded_role,
                    'scanned' => $v->scan_result === 'clean',
                    'at' => $v->created_at?->toIso8601String(),
                ])->values(),
            ])->values(),
            'maxKb' => (int) config('compliance.vault.max_kb'),
            'sharingOptions' => Document::SHARING,
            'buyers' => DisclosureLink::query()->with(['shares.document', 'shares.version'])->where('listing_id', $model->id)->orderByDesc('id')->get()
                ->map(fn (DisclosureLink $l) => [
                    'id' => $l->id,
                    'name' => $l->name,
                    'mobile' => '•••• '.substr($l->mobile, -3),
                    'email' => $l->email,
                    'url' => $l->usable() ? $l->url() : null,
                    'revoked' => $l->revoked_at !== null,
                    'first_opened_at' => $l->first_opened_at?->toIso8601String(),
                    'shares' => $l->shares->sortByDesc('id')->map(fn (DocumentShare $s) => [
                        'id' => $s->id,
                        'title' => $s->document->title,
                        'version' => $s->version->version,
                        'given_at' => $s->given_at->toIso8601String(),
                        'opened_at' => $s->opened_at?->toIso8601String(),
                        'downloaded_at' => $s->downloaded_at?->toIso8601String(),
                        'acknowledged_at' => $s->acknowledged_at?->toIso8601String(),
                        'superseded' => $s->superseded_at !== null,
                    ])->values(),
                ])->values(),
            'candidates' => $this->disclosure->candidates($model)->map(fn (Contact $c) => ['id' => $c->id, 'name' => $c->displayName(), 'has_mobile' => Phone::isMobile(Phone::normalise((string) $c->mobile))])->values(),
            'sale' => ($sale = app(Sales::class)->latest($model)) === null ? null : [
                'id' => $sale->id,
                'show_price' => $sale->show_price,
                'status' => $sale->status,
                'status_label' => Sale::STATUSES[$sale->status] ?? $sale->status,
                'active' => $sale->isActive(),
                'advice' => app(SaleAdvice::class)->fields($sale),
                'milestones' => ConveyancerWorkspaceController::milestones($sale->milestones()->get(), Sales::steps($sale)),
            ],
            'conveyancers' => SaleParty::query()->where('listing_id', $model->id)->whereNull('revoked_at')->orderBy('side')->get()
                ->map(fn (SaleParty $p) => [
                    'id' => $p->id,
                    'side' => $p->side,
                    'name' => $p->name,
                    'firm' => $p->firm,
                    'email' => $p->email,
                    'invited_at' => $p->invited_at?->toIso8601String(),
                    'last_seen_at' => $p->last_seen_at?->toIso8601String(),
                    'messages' => SaleMessage::query()->where('sale_party_id', $p->id)->orderBy('id')->get()
                        ->map(fn (SaleMessage $m) => ['id' => $m->id, 'role' => $m->author_role, 'name' => $m->author_name, 'body' => $m->body, 'at' => $m->created_at?->toIso8601String()])->values(),
                ])->values(),
            'directory' => DirectoryConveyancer::query()->where('is_active', true)->orderBy('firm')->get()
                ->filter(fn (DirectoryConveyancer $d) => in_array(strtoupper((string) $model->state), $d->states, true))
                ->map(fn (DirectoryConveyancer $d) => ['id' => $d->id, 'name' => $d->name, 'firm' => $d->firm, 'email' => $d->email, 'phone' => $d->phone, 'website' => $d->website, 'referral_note' => $d->referral_note])->values(),
            'proceeds' => [
                'inputs' => app(NetProceeds::class)->inputs($model),
                'price_cents' => ($price = app(NetProceeds::class)->startingPrice($model)),
                'result' => $price === null ? null : app(NetProceeds::class)->calculate($model, $price),
                'agency' => $model->seller_id === null,
            ],
            'esign' => [
                'allowed' => app(EsignPlans::class)->allowed($model),
                'upgrade' => app(EsignPlans::class)->upgradeUrl($model),
                'kinds' => Envelope::KINDS,
                'roles' => EnvelopeSigner::ROLES,
                'state' => strtoupper((string) $model->state),
                'defaults' => $this->signerDefaults($model),
            ],
            'envelopes' => Envelope::query()->with('signers')->where('listing_id', $model->id)->orderByDesc('id')->get()->map(fn (Envelope $e) => [
                'id' => $e->id,
                'title' => $e->title,
                'kind' => Envelope::KINDS[$e->kind] ?? $e->kind,
                'status' => $e->status,
                'status_label' => Envelope::STATUSES[$e->status] ?? $e->status,
                'sent_at' => $e->sent_at?->toIso8601String(),
                'completed_at' => $e->completed_at?->toIso8601String(),
                'signed_version_id' => $e->signed_version_id,
                'signers' => $e->signers->map(fn (EnvelopeSigner $s) => [
                    'name' => $s->name,
                    'role' => $s->roleLabel(),
                    'signed_at' => $s->signed_at?->toIso8601String(),
                    'viewed_at' => $s->viewed_at?->toIso8601String(),
                    'declined' => $s->decline_reason,
                    'notified' => $s->notified_at !== null,
                ])->values(),
            ])->values(),
            'buyerConveyancerHint' => ($sale ?? null)?->version?->conveyancer,
            'requests' => $this->disclosure->requests($model)->map(fn (Contact $c) => ['id' => $c->id, 'name' => $c->displayName(), 'has_mobile' => Phone::isMobile(Phone::normalise((string) $c->mobile))])->values(),
        ]);
    }

    public function sharing(Request $request, string $listing, int $document): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $row = Document::query()->where('listing_id', $model->id)->findOrFail($document);
        $data = $request->validate(['sharing' => ['required', Rule::in(array_keys(Document::SHARING))]]);
        $row->forceFill(['sharing' => $data['sharing']])->save();
        app(AuditLogger::class)->log('document.sharing_changed', $model, [], ['document' => $row->id, 'sharing' => $data['sharing']], $this->authUser($request));

        // Switching to "every buyer" gives it to everyone who already has a link.
        if ($data['sharing'] === 'buyers') {
            DisclosureLink::query()->with('contact')->where('listing_id', $model->id)->whereNull('revoked_at')->get()
                ->each(fn (DisclosureLink $l) => $l->contact !== null ? $this->disclosure->share($model, $l->contact, [$row], null, $this->authUser($request)) : null);
        }

        return back()->with('status', 'Sharing updated.');
    }

    public function share(Request $request, string $listing): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $data = $request->validate([
            'contact_id' => ['required', 'integer'],
            'documents' => ['required', 'array', 'min:1'],
            'documents.*' => ['integer'],
        ], ['documents.required' => 'Choose at least one document.', 'contact_id.required' => 'Choose a buyer.']);
        $contact = $this->disclosure->candidates($model)->firstWhere('id', (int) $data['contact_id']);
        abort_if($contact === null, 404);
        $documents = Document::query()->where('listing_id', $model->id)->whereIn('id', array_map('intval', $data['documents']))->get();
        $this->disclosure->share($model, $contact, $documents, null, $this->authUser($request));

        return back()->with('status', 'Shared with '.$contact->displayName().'. They have been emailed their private link.');
    }

    public function resend(Request $request, string $listing, int $link): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $row = DisclosureLink::query()->where('listing_id', $model->id)->whereNull('revoked_at')->findOrFail($link);
        $this->disclosure->resend($row, $this->authUser($request));

        return back()->with('status', 'Link sent again to '.$row->name.'.');
    }

    public function revoke(Request $request, string $listing, int $link): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $row = DisclosureLink::query()->where('listing_id', $model->id)->findOrFail($link);
        $this->disclosure->revoke($row, $this->authUser($request));

        return back()->with('status', $row->name.'\'s link no longer works. Their record is kept.');
    }

    public function invite(Request $request, string $listing, Conveyancers $conveyancers): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $data = $request->validate([
            'side' => ['required', Rule::in(['seller', 'buyer'])],
            'name' => ['required', 'string', 'max:190'],
            'firm' => ['nullable', 'string', 'max:190'],
            'email' => ['required', 'email', 'max:190'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'licence' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $party = $conveyancers->invite($model, (string) $data['side'], [
            'name' => (string) $data['name'],
            'firm' => $data['firm'] ?? null,
            'email' => (string) $data['email'],
            'mobile' => $data['mobile'] ?? null,
            'licence' => $data['licence'] ?? null,
            'note' => $data['note'] ?? null,
        ], $this->authUser($request));

        return back()->with('status', $party->name.' has been emailed a private link.');
    }

    public function resendConveyancer(Request $request, string $listing, int $party, Conveyancers $conveyancers): RedirectResponse
    {
        $row = $this->party($request, $listing, $party);
        $conveyancers->send($row, $this->authUser($request));

        return back()->with('status', 'Link sent again to '.$row->name.'.');
    }

    public function removeConveyancer(Request $request, string $listing, int $party, Conveyancers $conveyancers): RedirectResponse
    {
        $row = $this->party($request, $listing, $party);
        $conveyancers->revoke($row, $this->authUser($request));

        return back()->with('status', $row->name.'\'s link no longer works.');
    }

    public function messageConveyancer(Request $request, string $listing, int $party, Conveyancers $conveyancers): RedirectResponse
    {
        $row = $this->party($request, $listing, $party);
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $user = $this->authUser($request);
        $conveyancers->message($row->listing, (string) $data['body'], $this->role($request, $row->listing), $user->name, $user, $row);
        Notification::route('mail', $row->email)->notify(new SaleMessageReceived($row, $user->name));

        return back()->with('status', 'Message sent to '.$row->name.'.');
    }

    public function milestone(Request $request, string $listing, string $key, Sales $sales): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $sale = $sales->current($model);
        abort_if($sale === null, 404);
        $data = $request->validate([
            'done' => ['sometimes', 'boolean'],
            'done_at' => ['nullable', 'date'],
            'due_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $user = $this->authUser($request);
        $sales->update($sale, $key, $data, $user->name, $this->role($request, $model), $user);

        return back()->with('status', 'Updated. Everyone on the sale can see it.');
    }

    public function advice(Request $request, string $listing, Sales $sales): HttpResponse
    {
        $model = $this->listing($request, $listing);
        $sale = $sales->latest($model);
        abort_if($sale === null, 404);

        return response(app(SaleAdvice::class)->pdf($sale), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="sale-advice.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function proceeds(Request $request, string $listing, NetProceeds $proceeds): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $data = $request->validate([
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'marketing_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'conveyancing_cents' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'mortgage_cents' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'discharge_cents' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'lender_fee_cents' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'adjustments_cents' => ['nullable', 'integer', 'min:-10000000', 'max:10000000'],
        ]);
        $proceeds->save($model, $data);

        return back()->with('status', 'Estimate updated.');
    }

    public function showPrice(Request $request, string $listing, Sales $sales): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $sale = $sales->latest($model);
        abort_if($sale === null, 404);
        $data = $request->validate(['show' => ['required', 'boolean']]);
        $sales->showPrice($sale, (bool) $data['show'], $this->authUser($request));

        return back()->with('status', $data['show'] ? 'The sold price will show on SoldSolo and the portals.' : 'The sold price stays private.');
    }

    public function saleRecord(Request $request, string $listing, Sales $sales, SaleRecord $record): BinaryFileResponse
    {
        $model = $this->listing($request, $listing);
        $sale = $sales->latest($model);
        abort_if($sale === null, 404);
        app(AuditLogger::class)->log('sale.record_downloaded', $model, [], ['sale' => $sale->id], $this->authUser($request));

        return response()->download($record->zip($sale), 'sale-record-'.Str::slug($model->displayAddress()).'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    public function sendForSigning(Request $request, string $listing, Envelopes $envelopes): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $data = $request->validate([
            'document_id' => ['required', 'integer'],
            'kind' => ['required', Rule::in(array_keys(Envelope::KINDS))],
            'initial_pages' => ['boolean'],
            'signers' => ['required', 'array', 'min:1', 'max:8'],
            'signers.*.role' => ['required', Rule::in(array_keys(EnvelopeSigner::ROLES))],
            'signers.*.name' => ['required', 'string', 'max:190'],
            'signers.*.email' => ['required', 'email', 'max:190'],
            'signers.*.mobile' => ['required', 'string', 'max:20'],
            'signers.*.contact_id' => ['nullable', 'integer'],
        ], ['signers.*.name.required' => 'Enter each signer\'s name.', 'signers.*.email.required' => 'Enter each signer\'s email.', 'signers.*.mobile.required' => 'Enter each signer\'s mobile.']);
        $document = Document::query()->with('current')->where('listing_id', $model->id)->findOrFail((int) $data['document_id']);
        $candidates = $this->disclosure->candidates($model)->pluck('id')->all();
        $signers = array_map(fn (array $s) => [
            'role' => (string) $s['role'],
            'name' => (string) $s['name'],
            'email' => (string) $s['email'],
            'mobile' => (string) $s['mobile'],
            'contact_id' => isset($s['contact_id']) && in_array((int) $s['contact_id'], $candidates, true) ? (int) $s['contact_id'] : null,
        ], array_values($data['signers']));
        $envelopes->send($model, $document, (string) $data['kind'], $signers, (bool) ($data['initial_pages'] ?? false), $this->authUser($request));

        return back()->with('status', 'Sent for signing. '.$signers[0]['name'].' has been emailed first.');
    }

    public function voidEnvelope(Request $request, string $listing, int $envelope, Envelopes $envelopes): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $row = Envelope::query()->where('listing_id', $model->id)->findOrFail($envelope);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']], ['reason.required' => 'Say why, so the signers know.']);
        $envelopes->void($row, (string) $data['reason'], $this->authUser($request));

        return back()->with('status', 'Cancelled. Anyone already asked to sign has been told.');
    }

    /**
     * Who usually signs: the buyer on the accepted offer first, then the seller (or the vendor).
     *
     * @return list<array{role: string, name: string, email: string, mobile: string, contact_id: int|null}>
     */
    private function signerDefaults(Listing $listing): array
    {
        $out = [];
        $buyer = app(Sales::class)->current($listing)?->buyer;
        if ($buyer !== null) {
            $out[] = ['role' => 'buyer', 'name' => $buyer->displayName(), 'email' => (string) $buyer->email, 'mobile' => (string) $buyer->mobile, 'contact_id' => $buyer->id];
        }
        if ($listing->seller_id !== null && ($seller = $listing->seller) !== null) {
            $out[] = ['role' => 'seller', 'name' => $seller->name, 'email' => $seller->email, 'mobile' => (string) $seller->phone, 'contact_id' => null];
        } elseif (($vendor = ListingOfferSettings::for($listing->id)->vendor) !== null) {
            $out[] = ['role' => 'vendor', 'name' => $vendor->displayName(), 'email' => (string) $vendor->email, 'mobile' => (string) $vendor->mobile, 'contact_id' => null];
        }

        return $out;
    }

    private function party(Request $request, string $listing, int $party): SaleParty
    {
        $model = $this->listing($request, $listing);

        return SaleParty::query()->where('listing_id', $model->id)->whereNull('revoked_at')->findOrFail($party);
    }

    public function record(Request $request, string $listing, int $link): HttpResponse
    {
        $model = $this->listing($request, $listing);
        $row = DisclosureLink::query()->where('listing_id', $model->id)->findOrFail($link);
        app(AuditLogger::class)->log('disclosure.record_downloaded', $model, [], ['link' => $row->id], $this->authUser($request));

        return response(app(DisclosureRecord::class)->pdf($row), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="disclosure-record-'.Str::slug($row->name).'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function upload(Request $request, string $listing): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.(int) config('compliance.vault.max_kb'), 'mimes:'.implode(',', (array) config('compliance.vault.mimes'))],
            'kind' => ['required', Rule::in(array_keys((array) config('compliance.kinds')))],
            'title' => ['nullable', 'string', 'max:190'],
            'issued_on' => ['nullable', 'date', 'before_or_equal:today'],
            'item' => ['nullable', 'integer'],
            'document' => ['nullable', 'integer'],
        ], ['file.mimes' => 'Upload a PDF, Word document, JPEG or PNG.', 'issued_on.before_or_equal' => 'The issue date can\'t be in the future.']);

        $user = $this->authUser($request);
        $item = isset($data['item']) ? ComplianceItem::query()->where('listing_id', $model->id)->findOrFail((int) $data['item']) : null;
        $document = isset($data['document']) ? Document::query()->where('listing_id', $model->id)->findOrFail((int) $data['document'])
            : ($item?->document_id !== null ? Document::query()->where('listing_id', $model->id)->find($item->document_id) : null);

        // Not in one transaction: a rejected (infected) file must still leave its audit record.
        $file = $request->file('file');
        abort_unless($file !== null && ! is_array($file), 422);
        $version = $this->vault->upload($model, $file, $document->kind ?? (string) $data['kind'], $document, $user, [
            'title' => $data['title'] ?? null,
            'issued_on' => $data['issued_on'] ?? null,
            'role' => $this->role($request, $model),
        ]);
        if ($item !== null) {
            $this->checklist->attach($item, $version, $user);
        }
        $reshared = $document !== null ? $this->disclosure->reshare($version) : 0;

        return $reshared > 0 ? back()->with('status', "New version saved and sent to {$reshared} buyer".($reshared === 1 ? '' : 's').' to acknowledge again.') : back()->with('status', $document !== null ? 'New version saved.' : 'Document saved.');
    }

    public function download(Request $request, string $listing, int $version): HttpResponse
    {
        $model = $this->listing($request, $listing);
        $row = DocumentVersion::query()->with('document')->whereHas('document', fn ($q) => $q->where('listing_id', $model->id))->findOrFail($version);
        app(AuditLogger::class)->log('document.downloaded', $model, [], ['document' => $row->document_id, 'version' => $row->version], $this->authUser($request));

        return response($this->vault->read($row), 200, [
            'Content-Type' => $row->mime,
            'Content-Disposition' => 'attachment; filename="'.Vault::fileName($row).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Confirm or correct a document's issue date (for example one read by AI). */
    public function issued(Request $request, string $listing, int $version): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $row = DocumentVersion::query()->whereHas('document', fn ($q) => $q->where('listing_id', $model->id))->findOrFail($version);
        $data = $request->validate(['issued_on' => ['required', 'date', 'before_or_equal:today']]);
        $row->forceFill(['issued_on' => $data['issued_on'], 'issued_on_source' => 'seller'])->save();
        app(AuditLogger::class)->log('document.issued_on', $model, [], ['version' => $row->id, 'issued_on' => $data['issued_on']], $this->authUser($request));

        return back()->with('status', 'Issue date saved.');
    }

    public function remove(Request $request, string $listing, int $document): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $row = Document::query()->where('listing_id', $model->id)->findOrFail($document);
        $user = $this->authUser($request);

        DB::transaction(function () use ($row, $user): void {
            ComplianceItem::query()->where('document_id', $row->id)->where('status', 'done')->get()
                ->each(fn (ComplianceItem $i) => $this->checklist->mark($i, 'todo', $user));
            $this->vault->remove($row, $user);
        });

        return back()->with('status', 'Document removed. Earlier copies stay in the sale record.');
    }

    public function mark(Request $request, string $listing, int $item): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $row = ComplianceItem::query()->where('listing_id', $model->id)->findOrFail($item);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(ComplianceItem::STATUSES))], 'reason' => ['nullable', 'string', 'max:500']]);
        $this->checklist->mark($row, (string) $data['status'], $this->authUser($request), $data['reason'] ?? null);

        return back()->with('status', 'Checklist updated.');
    }

    public function override(Request $request, string $listing, int $item): RedirectResponse
    {
        $model = $this->listing($request, $listing);
        $row = ComplianceItem::query()->where('listing_id', $model->id)->findOrFail($item);
        $data = $request->validate(['override_reason' => ['required', 'string', 'max:500']], ['override_reason.required' => 'Explain why, in a sentence.']);
        $this->checklist->override($row, $this->authUser($request), (string) $data['override_reason']);

        return back()->with('status', 'Recorded. This item no longer holds the listing back.');
    }

    private function listing(Request $request, string $publicId): Listing
    {
        return $this->listings->listings($this->authUser($request), $this->area($request), 'legal')->where('public_id', $publicId)->firstOrFail();
    }

    private function role(Request $request, Listing $listing): string
    {
        return $this->area($request) === 'seller' && $listing->seller_id === $this->authUser($request)->id ? 'seller' : 'agent';
    }

    private function area(Request $request): string
    {
        $area = (string) $request->route('area');
        abort_unless(in_array($area, ['seller', 'agent', 'agency'], true), 404);

        return $area;
    }
}
