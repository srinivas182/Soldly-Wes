<?php

namespace App\Http\Controllers;

use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Compliance\Models\ComplianceItem;
use App\Domain\Inspection\InspectionAccess;
use App\Domain\Listing\Models\Listing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Vault\Models\Document;
use App\Domain\Vault\Models\DocumentVersion;
use App\Domain\Vault\Vault;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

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
    ) {}

    /** The same routes in each area. */
    public static function routes(string $area): void
    {
        $id = '[0-9a-z]{26}';
        Route::get('listings/{listing}/legal', [self::class, 'show'])->defaults('area', $area)->where('listing', $id)->name('legal.show');
        Route::post('listings/{listing}/legal/documents', [self::class, 'upload'])->defaults('area', $area)->where('listing', $id)->middleware('throttle:30,1')->name('legal.upload');
        Route::get('listings/{listing}/legal/versions/{version}', [self::class, 'download'])->defaults('area', $area)->where('listing', $id)->whereNumber('version')->middleware('throttle:60,1')->name('legal.download');
        Route::delete('listings/{listing}/legal/documents/{document}', [self::class, 'remove'])->defaults('area', $area)->where('listing', $id)->whereNumber('document')->name('legal.remove');
        Route::put('listings/{listing}/legal/items/{item}', [self::class, 'mark'])->defaults('area', $area)->where('listing', $id)->whereNumber('item')->name('legal.mark');
        Route::post('listings/{listing}/legal/items/{item}/override', [self::class, 'override'])->defaults('area', $area)->where('listing', $id)->whereNumber('item')->middleware('throttle:20,1')->name('legal.override');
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
                'versions' => $d->versions->map(fn (DocumentVersion $v) => [
                    'id' => $v->id,
                    'version' => $v->version,
                    'name' => $v->original_name,
                    'size' => $v->size_bytes,
                    'sha256' => $v->sha256,
                    'issued_on' => $v->issued_on?->toDateString(),
                    'by' => $v->uploaded_name,
                    'role' => $v->uploaded_role,
                    'scanned' => $v->scan_result === 'clean',
                    'at' => $v->created_at?->toIso8601String(),
                ])->values(),
            ])->values(),
            'maxKb' => (int) config('compliance.vault.max_kb'),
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

        return back()->with('status', $document !== null ? 'New version saved.' : 'Document saved.');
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
        return $this->listings->listings($this->authUser($request), $this->area($request))->where('public_id', $publicId)->firstOrFail();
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
