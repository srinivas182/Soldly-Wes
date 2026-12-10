<?php

namespace App\Http\Controllers\Rental;

use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Rental\Models\RentalApplicant;
use App\Domain\Rental\Models\RentalApplication;
use App\Domain\Rental\Models\RentalApplicationDocument;
use App\Domain\Rental\RentalApplications;
use App\Domain\Sale\EmailCode;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Verification\BuyerIdentity;
use App\Domain\Verification\DocumentCheck;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The renter's side of rental applications (Sprint 17.3), on the storefront: sign in with a code
 * emailed to them (no password), keep one application up to date, and apply for homes with it.
 */
class RenterController extends Controller
{
    private const SESSION = 'renter.applicant';

    public function __construct(private readonly RentalApplications $applications) {}

    public static function routes(): void
    {
        Route::get('renter', [self::class, 'show'])->name('renter.show');
        Route::post('renter/code', [self::class, 'code'])->middleware('throttle:public-forms')->name('renter.code');
        Route::post('renter/verify', [self::class, 'verify'])->middleware('throttle:10,1')->name('renter.verify');
        Route::post('renter/sign-out', [self::class, 'signOut'])->name('renter.sign-out');
        Route::put('renter/profile', [self::class, 'profile'])->middleware('throttle:30,1')->name('renter.profile');
        Route::post('renter/documents', [self::class, 'upload'])->middleware('throttle:30,1')->name('renter.documents.store');
        Route::get('renter/documents/{document}', [self::class, 'download'])->whereNumber('document')->name('renter.documents.show');
        Route::delete('renter/documents/{document}', [self::class, 'removeDocument'])->whereNumber('document')->name('renter.documents.destroy');
        Route::post('renter/id-check', [self::class, 'idCheck'])->middleware('throttle:5,10')->name('renter.id-check');
        Route::post('renter/applications/{application}/withdraw', [self::class, 'withdraw'])->whereNumber('application')->name('renter.applications.withdraw');
        Route::get('property/{slug}/apply', [self::class, 'show'])->where('slug', '[a-z0-9-]+')->name('properties.apply');
        Route::post('property/{slug}/apply', [self::class, 'apply'])->where('slug', '[a-z0-9-]+')->middleware('throttle:20,60')->name('properties.apply.store');
    }

    public function show(Request $request, PublicListings $public, DocumentCheck $documents, ?string $slug = null): Response
    {
        $listing = $slug !== null ? $this->listing($slug) : null;
        $applicant = $this->applicant($request);
        if ($applicant !== null) {
            $this->applications->linkVerification($applicant);
            $applicant->forceFill(['last_seen_at' => now()])->save();
        }

        return Inertia::render('renter/application', [
            'listing' => $listing === null ? null : [...$public->card($listing), 'rent_per_week' => $listing->rent_per_week, 'available_from' => $listing->available_from?->toDateString(),
                'slug' => $slug, 'applied' => $applicant !== null && RentalApplication::query()->where('listing_id', $listing->id)->where('rental_applicant_id', $applicant->id)->where('status', '!=', 'withdrawn')->exists()],
            'signed_in' => $applicant !== null,
            'pending_email' => $request->session()->get('renter.pending_email'),
            'applicant' => $applicant === null ? null : [
                'email' => $applicant->email, 'name' => $applicant->name, 'mobile' => $applicant->mobile, 'profile' => $applicant->profile ?? (object) [],
                'id_verified' => $applicant->idVerified(), 'id_check_available' => $documents->available(), 'missing' => $this->applications->missing($applicant),
                'documents' => $applicant->documents()->latest('id')->get()->map(fn (RentalApplicationDocument $d) => ['id' => $d->id, 'kind' => $d->kind, 'label' => $d->label(), 'name' => $d->original_name])->values(),
                'applications' => $applicant->applications()->with('listing')->latest('submitted_at')->get()->map(fn (RentalApplication $a) => [
                    'id' => $a->id, 'address' => $a->listing?->displayAddress(), 'status' => $a->status, 'label' => $a->label(), 'submitted_at' => $a->submitted_at?->toIso8601String(),
                    'can_withdraw' => in_array($a->status, RentalApplication::OPEN, true),
                ])->values(),
            ],
            'kinds' => RentalApplicationDocument::KINDS,
        ]);
    }

    public function code(Request $request, EmailCode $codes): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);
        $email = Str::lower(trim((string) $data['email']));
        $codes->send($email, 'renter');
        $request->session()->put('renter.pending_email', $email);

        return back()->with('status', 'We have emailed you a 6-digit code.');
    }

    public function verify(Request $request, EmailCode $codes): RedirectResponse
    {
        $email = (string) $request->session()->get('renter.pending_email', '');
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        if ($email === '' || ! $codes->check($email, 'renter', (string) $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is not right, or it has expired. Ask for a new one.']);
        }
        $applicant = $this->applications->applicant($email);
        $request->session()->forget('renter.pending_email');
        $request->session()->put(self::SESSION, $applicant->id);
        $request->session()->regenerate();

        return back();
    }

    public function signOut(Request $request): RedirectResponse
    {
        $request->session()->forget([self::SESSION, 'renter.pending_email']);

        return back();
    }

    public function profile(Request $request): RedirectResponse
    {
        $applicant = $this->signedIn($request);
        $this->applications->saveProfile($applicant, $request->validate(RentalApplications::rules(), [
            'adults.required' => 'Add everyone over 18 who will live there.', 'income_per_week.required' => 'Add your household income per week (before tax).',
        ]));

        return back()->with('status', 'Saved. You can use these details for any rental home.');
    }

    public function upload(Request $request): RedirectResponse
    {
        $applicant = $this->signedIn($request);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.(int) config('compliance.vault.max_kb')],
            'kind' => ['required', Rule::in(array_keys(RentalApplicationDocument::KINDS))],
        ]);
        $file = $request->file('file');
        abort_unless($file !== null && ! is_array($file), 422);
        $this->applications->addDocument($applicant, $file, (string) $data['kind']);

        return back()->with('status', 'Document added.');
    }

    public function download(Request $request, int $document): HttpResponse
    {
        $doc = $this->signedIn($request)->documents()->findOrFail($document);

        return response($this->applications->read($doc), 200, ['Content-Type' => $doc->mime, 'Content-Disposition' => 'attachment; filename="'.Str::slug($doc->label()).'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function removeDocument(Request $request, int $document): RedirectResponse
    {
        $this->applications->removeDocument($this->signedIn($request)->documents()->findOrFail($document));

        return back()->with('status', 'Document removed.');
    }

    public function idCheck(Request $request, BuyerIdentity $identity): SymfonyResponse
    {
        $applicant = $this->signedIn($request);
        abort_if(blank($applicant->name), 422, 'Add your name first.');

        return Inertia::location($identity->startRenterDocument($applicant->id, url()->previous()));
    }

    public function apply(Request $request, string $slug): RedirectResponse
    {
        $applicant = $this->signedIn($request);
        $listing = $this->listing($slug);
        $data = $request->validate([
            'move_in_on' => ['required', 'date', 'after_or_equal:today'],
            'lease_months' => ['required', 'integer', Rule::in([3, 6, 12, 18, 24, 36])],
            'rent_per_week' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'message' => ['nullable', 'string', 'max:2000'],
            'document_ids' => ['array', 'max:15'],
            'document_ids.*' => ['integer'],
        ]);
        /** @var array{move_in_on: string, lease_months: int, rent_per_week?: int|null, message?: string|null, document_ids?: list<int>} $data */
        $this->applications->apply($applicant, $listing, $data);

        return back()->with('status', 'Your application has been sent. We\'ll email you when there\'s news.');
    }

    public function withdraw(Request $request, int $application): RedirectResponse
    {
        $this->applications->withdraw($this->signedIn($request)->applications()->findOrFail($application));

        return back()->with('status', 'Application withdrawn.');
    }

    private function listing(string $slug): Listing
    {
        $storefront = app(CurrentStorefront::class)->get();
        abort_if($storefront === null, 404);
        $listing = app(PublicListings::class)->find($storefront, $slug);
        abort_if($listing === null || $listing->listing_type !== ListingType::Rental, 404);

        return $listing;
    }

    private function applicant(Request $request): ?RentalApplicant
    {
        $id = $request->session()->get(self::SESSION);

        return is_int($id) ? RentalApplicant::query()->find($id) : null;
    }

    private function signedIn(Request $request): RentalApplicant
    {
        $applicant = $this->applicant($request);
        abort_if($applicant === null, 403, 'Sign in with your email first.');

        return $applicant;
    }
}
