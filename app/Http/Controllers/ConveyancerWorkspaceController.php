<?php

namespace App\Http\Controllers;

use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Compliance\Models\ComplianceItem;
use App\Domain\Listing\Public\ListingEnquiries;
use App\Domain\Sale\Conveyancers;
use App\Domain\Sale\EmailCode;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\Models\SaleMessage;
use App\Domain\Sale\Models\SaleMilestone;
use App\Domain\Sale\Models\SaleParty;
use App\Domain\Sale\Notifications\ConveyancerWrote;
use App\Domain\Sale\SaleAdvice;
use App\Domain\Sale\Sales;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Vault\Disclosure;
use App\Domain\Vault\Models\DisclosureLink;
use App\Domain\Vault\Models\Document;
use App\Domain\Vault\Models\DocumentShare;
use App\Domain\Vault\Models\DocumentVersion;
use App\Domain\Vault\Vault;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A conveyancer's workspace for one sale, by private link with an emailed code and no account:
 * the sale advice, the documents they may see, uploads to the vault, the steps to settlement and
 * messages with the seller or agent. Before an offer is accepted, the seller's conveyancer sees
 * what the state checklist still needs and uploads against it.
 */
class ConveyancerWorkspaceController extends Controller
{
    public function __construct(private readonly Sales $sales, private readonly Vault $vault) {}

    public static function routes(): void
    {
        $token = '[A-Za-z0-9]{40}';
        Route::get('conveyancer/{token}', [self::class, 'show'])->where('token', $token)->middleware('throttle:60,1')->name('conveyancer.show');
        Route::post('conveyancer/{token}/code', [self::class, 'code'])->where('token', $token)->middleware('throttle:public-forms')->name('conveyancer.code');
        Route::post('conveyancer/{token}/verify', [self::class, 'verify'])->where('token', $token)->middleware('throttle:10,1')->name('conveyancer.verify');
        Route::post('conveyancer/{token}/documents', [self::class, 'upload'])->where('token', $token)->middleware('throttle:30,1')->name('conveyancer.upload');
        Route::get('conveyancer/{token}/versions/{version}', [self::class, 'download'])->where('token', $token)->whereNumber('version')->middleware('throttle:60,1')->name('conveyancer.download');
        Route::put('conveyancer/{token}/milestones/{key}', [self::class, 'milestone'])->where('token', $token)->where('key', '[a-z_]+')->middleware('throttle:60,1')->name('conveyancer.milestone');
        Route::post('conveyancer/{token}/messages', [self::class, 'message'])->where('token', $token)->middleware('throttle:30,1')->name('conveyancer.message');
        Route::get('conveyancer/{token}/advice.pdf', [self::class, 'advice'])->where('token', $token)->middleware('throttle:30,1')->name('conveyancer.advice');
    }

    public function show(Request $request, string $token): Response
    {
        $party = $this->party($token);
        $verified = $this->verified($request, $party);
        $listing = $party->listing;
        $sale = $party->sale_id !== null ? $party->sale : null;
        if ($verified) {
            $party->forceFill(['last_seen_at' => now()])->save();
        }

        return Inertia::render('conveyancer/show', [
            'token' => $token,
            'verified' => $verified,
            'party' => ['name' => $party->name, 'firm' => $party->firm, 'side' => $party->side, 'email' => self::mask($party->email)],
            'address' => $listing->displayAddress(),
            'state' => strtoupper((string) $listing->state),
            'sale' => ! $verified || $sale === null ? null : [
                'status' => $sale->status,
                'status_label' => Sale::STATUSES[$sale->status] ?? $sale->status,
                'advice' => app(SaleAdvice::class)->fields($sale),
                'milestones' => self::milestones($sale->milestones()->get(), Sales::steps($sale)),
            ],
            'outstanding' => $verified && $party->side === 'seller' ? app(Conveyancers::class)->outstanding($listing) : [],
            'documents' => $verified ? $this->documents($party)->map(fn (DocumentVersion $v) => [
                'id' => $v->id,
                'title' => $v->document->title,
                'kind' => $v->document->kindLabel(),
                'version' => $v->version,
                'name' => $v->original_name,
                'at' => $v->created_at?->toIso8601String(),
            ])->values() : [],
            'messages' => $verified ? SaleMessage::query()->where('sale_party_id', $party->id)->orderBy('id')->get()
                ->map(fn (SaleMessage $m) => ['id' => $m->id, 'role' => $m->author_role, 'name' => $m->author_name, 'body' => $m->body, 'at' => $m->created_at?->toIso8601String()])->values() : [],
            'kinds' => config('compliance.kinds'),
        ]);
    }

    public function code(string $token, EmailCode $codes): RedirectResponse
    {
        $party = $this->party($token);
        $codes->send($party->email, 'conveyancer-'.$party->id);

        return back()->with('status', 'We have emailed a code to '.self::mask($party->email).'.');
    }

    public function verify(Request $request, string $token, EmailCode $codes): RedirectResponse
    {
        $party = $this->party($token);
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        if (! $codes->check($party->email, 'conveyancer-'.$party->id, (string) $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it has expired. Ask for a new one.']);
        }
        $request->session()->put($this->key($party), true);
        $party->forceFill(['email_confirmed_at' => $party->email_confirmed_at ?? now(), 'last_seen_at' => now()])->save();
        app(AuditLogger::class)->log('conveyancer.opened', $party->listing, [], ['party' => $party->id]);

        return back();
    }

    public function upload(Request $request, string $token, Disclosure $disclosure): RedirectResponse
    {
        $party = $this->verifiedParty($request, $token);
        $listing = $party->listing;
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.(int) config('compliance.vault.max_kb'), 'mimes:'.implode(',', (array) config('compliance.vault.mimes'))],
            'kind' => ['required', Rule::in(array_keys((array) config('compliance.kinds')))],
            'title' => ['nullable', 'string', 'max:190'],
            'issued_on' => ['nullable', 'date', 'before_or_equal:today'],
            'item' => ['nullable', 'integer'],
        ], ['file.mimes' => 'Upload a PDF, Word document, JPEG or PNG.']);

        // Only the seller's conveyancer files against the seller's checklist (and replaces its documents).
        $item = $party->side === 'seller' && isset($data['item']) ? ComplianceItem::query()->where('listing_id', $listing->id)->findOrFail((int) $data['item']) : null;
        $document = $item?->document_id !== null ? Document::query()->where('listing_id', $listing->id)->find($item->document_id) : null;
        $file = $request->file('file');
        abort_unless($file !== null && ! is_array($file), 422);
        $version = $this->vault->upload($listing, $file, $document->kind ?? (string) $data['kind'], $document, null, [
            'title' => $data['title'] ?? ($party->side === 'buyer' ? 'From the buyer\'s conveyancer' : null),
            'issued_on' => $data['issued_on'] ?? null,
            'role' => 'conveyancer',
            'name' => $party->label().' ('.$party->side.'\'s conveyancer)',
        ]);
        if ($item !== null) {
            app(ComplianceChecklist::class)->attach($item, $version, null);
        }
        if ($document !== null) {
            $disclosure->reshare($version);
        }

        return back()->with('status', 'Uploaded to the seller\'s vault.');
    }

    public function download(Request $request, string $token, int $version): HttpResponse
    {
        $party = $this->verifiedParty($request, $token);
        $row = $this->documents($party)->firstWhere('id', $version);
        abort_if($row === null, 404);
        app(AuditLogger::class)->log('document.downloaded_by_conveyancer', $party->listing, [], ['party' => $party->id, 'version' => $row->id]);

        return response($this->vault->read($row), 200, [
            'Content-Type' => $row->mime,
            'Content-Disposition' => 'attachment; filename="'.Vault::fileName($row).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function milestone(Request $request, string $token, string $key): RedirectResponse
    {
        $party = $this->verifiedParty($request, $token);
        abort_if($party->sale === null, 404);
        $data = $request->validate([
            'done' => ['sometimes', 'boolean'],
            'done_at' => ['nullable', 'date'],
            'due_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $this->sales->update($party->sale, $key, $data, $party->label(), 'conveyancer');

        return back()->with('status', 'Updated. Everyone on the sale can see it.');
    }

    public function message(Request $request, string $token, Conveyancers $conveyancers): RedirectResponse
    {
        $party = $this->verifiedParty($request, $token);
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $conveyancers->message($party->listing, (string) $data['body'], 'conveyancer', $party->label(), null, $party);
        $listing = $party->listing;
        Notification::send(app(ListingEnquiries::class)->recipients($listing), new ConveyancerWrote($party, $listing->seller_id !== null ? 'seller' : 'agency'));

        return back()->with('status', 'Message sent.');
    }

    public function advice(Request $request, string $token): HttpResponse
    {
        $party = $this->verifiedParty($request, $token);
        abort_if($party->sale === null, 404);

        return response(app(SaleAdvice::class)->pdf($party->sale), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="sale-advice.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @param  Collection<int, SaleMilestone>  $rows
     * @param  array<string, string>  $steps
     * @return list<array{key: string, label: string, due_at: string|null, done_at: string|null, done_by: string|null, source: string, note: string|null}>
     */
    public static function milestones(Collection $rows, array $steps): array
    {
        $byKey = $rows->keyBy('key');
        $out = [];
        foreach ($steps as $key => $label) {
            $m = $byKey->get($key);
            $out[] = [
                'key' => $key,
                'label' => $label,
                'due_at' => $m?->due_at?->toIso8601String(),
                'done_at' => $m?->done_at?->toIso8601String(),
                'done_by' => $m?->done_by,
                'source' => $m->source ?? 'worked_out',
                'note' => $m?->note,
            ];
        }

        return $out;
    }

    /**
     * The seller's conveyancer sees every current document; the buyer's sees what was given to the
     * buyer, plus anything the seller lets every buyer have, plus their own uploads.
     *
     * @return Collection<int, DocumentVersion>
     */
    private function documents(SaleParty $party): Collection
    {
        $documents = Document::query()->with('current.document')->where('listing_id', $party->listing_id)->whereNotNull('current_version_id')->get();
        if ($party->side === 'seller') {
            return $documents->map(fn (Document $d) => $d->current)->filter()->values();
        }
        $buyer = $party->sale?->buyer_contact_id;
        $link = $buyer === null ? null : DisclosureLink::query()->where('listing_id', $party->listing_id)->where('contact_id', $buyer)->latest('id')->first();
        $given = $link === null ? collect() : DocumentShare::query()->where('disclosure_link_id', $link->id)->whereNull('superseded_at')->pluck('document_version_id');

        return $documents->filter(fn (Document $d) => $d->sharing !== 'private' || $given->contains($d->current_version_id)
            || $d->current?->uploaded_role === 'conveyancer' && str_contains((string) $d->current->uploaded_name, $party->label()))
            ->map(fn (Document $d) => $d->current)->filter()->values();
    }

    private function party(string $token): SaleParty
    {
        $party = SaleParty::findByToken($token);
        abort_if($party === null || ! $party->usable(), 404);

        return $party;
    }

    private function verifiedParty(Request $request, string $token): SaleParty
    {
        $party = $this->party($token);
        abort_unless($this->verified($request, $party), 403, 'Open your link and enter the emailed code first.');

        return $party;
    }

    private function verified(Request $request, SaleParty $party): bool
    {
        return $request->session()->get($this->key($party)) === true;
    }

    private function key(SaleParty $party): string
    {
        return 'conveyancer.verified.'.$party->id;
    }

    private static function mask(string $email): string
    {
        [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($user, 0, 2).'•••@'.$domain;
    }
}
