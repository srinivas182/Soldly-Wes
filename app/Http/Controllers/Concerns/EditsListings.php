<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Agency\Models\Agency;
use App\Domain\Ai\ListingWriter;
use App\Domain\Brand\BrandKits;
use App\Domain\Buyer\Matching\DemandCounter;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Campaigns\PostPreviews;
use App\Domain\Campaigns\SocialCaptions;
use App\Domain\Compliance\ComplianceChecklist;
use App\Domain\Copilot\Transcribe\TranscribeFailed;
use App\Domain\Copilot\Transcribe\Transcriber;
use App\Domain\Listing\Enums\ListingType;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Jobs\CoachPhoto;
use App\Domain\Listing\Media\Enhance\PhotoEnhancer;
use App\Domain\Listing\Media\MediaLibrary;
use App\Domain\Listing\Media\PhotoCoach;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Preview\ListingPreview;
use App\Domain\Listing\Public\ListingStatusChanges;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Reels\ListingReel;
use App\Domain\Listing\Reels\ListingReels;
use App\Domain\Listing\Reels\MakeListingReel;
use App\Domain\Listing\Review\ListingApprovals;
use App\Domain\Listing\Review\ListingChecks;
use App\Domain\Listing\Studio\ListingAccess;
use App\Domain\Listing\Studio\ListingStudio;
use App\Domain\Listing\Translations\ListingTranslation;
use App\Domain\Listing\Translations\ListingTranslations;
use App\Domain\Marketing\Models\MarketingTemplate;
use App\Domain\Marketing\PackageJobs;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Marketing\Templates\Layout;
use App\Domain\Marketing\Templates\MarketingAssets;
use App\Domain\Marketing\Templates\MarketingData;
use App\Domain\Marketing\Templates\Templates;
use App\Domain\Seller\Portals\PortalExtras;
use App\Domain\Sre\SreAgentAccounts;
use App\Domain\Sre\SrePackages;
use App\Domain\Sre\SreStripe;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Listing Studio screens, shared by sellers, agencies and the SoldSolo team. The using
 * controller finds the listing within its own scope; access is then checked per area.
 */
trait EditsListings
{
    abstract protected function find(Request $request, string $listing): Listing;

    abstract protected function area(): string;

    public function edit(Request $request, string $listing, ListingStudio $studio, ListingAccess $access, MediaLibrary $library): Response
    {
        $model = $this->find($request, $listing);
        $user = $this->editor($request);
        $canEdit = $access->canEdit($user, $model, $this->area());
        // Sprint 48.11: a sold, leased or archived listing opens read-only for the people who could edit it before,
        // instead of an error page.
        abort_unless($canEdit || $this->area() === 'seller' || $access->canView($user, $model, $this->area()), 403, 'This listing is not yours to open.');

        return Inertia::render('listing/studio', [
            'area' => $this->area(),
            'base' => '/'.$this->area().'/listings/'.$model->public_id,
            'listing' => $studio->state($model),
            'canEdit' => $canEdit,
            // Fixed once a seller's listing is live (Sprint 26.4).
            'fixedFields' => $this->area() === 'seller' && in_array($model->status, ListingAccess::SELLER_LIVE, true) ? ListingAccess::FIXED_WHEN_LIVE : [],
            'lockReason' => $canEdit ? null : ($this->area() === 'seller' ? $access->sellerLockReason($model) : $access->teamLockReason($model)),
            'media' => $library->present($model),
            'mediaLimits' => config('listing.media'),
            'docKinds' => MediaLibrary::DOC_KINDS,
            'legal' => app(ComplianceChecklist::class)->summary($model),
            'demand' => $model->listing_type === ListingType::Sale ? app(DemandCounter::class)->listingDisplay($model) : null,
            'sreAccount' => $this->sreAccount($model, $user),
            // Sprint 15C.3: what the package promises the seller, as the agent's checklist.
            'packageJobs' => in_array($this->area(), ['agent', 'agency'], true) ? app(PackageJobs::class)->forListing($model) : null,
        ]);
    }

    /**
     * Sprint 31.3: the listing is going to socialrealestate.ai but nobody has an SRE account yet.
     * The lead agent is asked once, with exactly what would be shared; anyone else is told who is.
     *
     * @return array<string, mixed>|null
     */
    private function sreAccount(Listing $listing, User $user): ?array
    {
        $accounts = app(SreAgentAccounts::class);
        if (! in_array($this->area(), ['agency', 'agent'], true) || ! $accounts->available() || ! $accounts->needsAccount($listing)) {
            return null;
        }
        if ($listing->lead_agent_id !== $user->id) {
            return ['mine' => false, 'agent' => (string) $listing->leadAgent?->name];
        }

        return ['mine' => true, ...$accounts->panel($user, Agency::query()->find($listing->agency_id))];
    }

    /** Autosave: only the fields that changed. */
    public function update(Request $request, string $listing, ListingStudio $studio, ListingAccess $access): JsonResponse
    {
        $model = $this->find($request, $listing);
        $user = $this->editor($request);
        abort_unless($access->canEdit($user, $model, $this->area()), 403, 'This listing cannot be changed right now.');

        $before = $studio->state($model)['sections'];
        if ($this->area() === 'seller' && in_array($model->status, ListingAccess::SELLER_LIVE, true)) {
            $this->saveLiveSellerChange($model, $request->all(), $user, $studio);
        } else {
            $studio->save($model, $request->all(), $user);
        }
        $state = $studio->state($model->refresh());

        return response()->json([
            'saved_at' => now()->toIso8601String(),
            'listing' => $state,
            'form_changed' => $before !== $state['sections'],
        ]);
    }

    /**
     * A seller changing their live listing (Sprint 26.4). The address and property type stay as
     * approved; new text must pass the same contact-details and wording checks as at approval,
     * or nothing is saved and the seller is told what to change. Price guides still follow the
     * underquoting rules in the studio's own validation.
     *
     * @param  array<string, mixed>  $input
     */
    private function saveLiveSellerChange(Listing $model, array $input, User $user, ListingStudio $studio): void
    {
        foreach (ListingAccess::FIXED_WHEN_LIVE as $key) {
            if (array_key_exists($key, $input) && (string) ($input[$key] ?? '') !== (string) ($model->getAttribute($key) instanceof \BackedEnum ? $model->getAttribute($key)->value : $model->getAttribute($key) ?? '')) {
                throw ValidationException::withMessages([$key => 'The address and property type can\'t change once your listing is live. Contact us if they are wrong.']);
            }
        }

        DB::transaction(function () use ($model, $input, $user, $studio): void {
            $studio->save($model, $input, $user);
            $problems = array_key_exists('headline', $input) || array_key_exists('description', $input)
                ? app(ListingChecks::class)->textProblems($model->refresh())
                : [];
            if ($problems !== []) {
                throw ValidationException::withMessages([array_key_exists('description', $input) ? 'description' : 'headline' => implode(' ', $problems)]);
            }
        });
    }

    /** The listing in other languages (Sprint 18.5): AI drafts, checked and approved by a person. */
    public function languages(Request $request, string $listing, ListingAccess $access, ListingTranslations $translations): Response
    {
        $model = $this->editable($request, $listing, $access);

        return Inertia::render('listing/languages', [
            'listing' => ['id' => $model->public_id, 'address' => $model->displayAddress(), 'headline' => $model->headline, 'description' => $model->description],
            'locales' => ListingTranslations::LOCALES,
            'translations' => ListingTranslation::query()->where('listing_id', $model->id)->get()->map(fn (ListingTranslation $t) => [
                'locale' => $t->locale, 'headline' => $t->headline, 'description' => $t->description, 'status' => $t->status, 'updated_at' => $t->updated_at?->toIso8601String(),
            ])->values(),
            'available' => $translations->available(),
            'base' => '/'.$this->area().'/listings/'.$model->public_id,
        ]);
    }

    public function translate(Request $request, string $listing, ListingAccess $access, ListingTranslations $translations): RedirectResponse
    {
        $model = $this->editable($request, $listing, $access);
        $translations->translate($model, (string) $request->validate(['locale' => ['required', Rule::in(array_keys(ListingTranslations::LOCALES))]])['locale'], $this->editor($request));

        return back()->with('status', 'Translated. Check it, then approve it.');
    }

    public function approveTranslation(Request $request, string $listing, string $locale, ListingAccess $access, ListingTranslations $translations): RedirectResponse
    {
        $model = $this->editable($request, $listing, $access);
        $data = $request->validate(['headline' => ['nullable', 'string', 'max:200'], 'description' => ['required', 'string', 'max:10000'], 'checked' => ['accepted']],
            ['checked.accepted' => 'Confirm someone who reads the language has checked it.']);
        $translations->approve($model, $locale, $data['headline'] ?? null, $data['description'], $this->editor($request));

        return back()->with('status', 'Approved. Buyers can read it on the property page, and overseas portals get it.');
    }

    public function removeTranslation(Request $request, string $listing, string $locale, ListingAccess $access, ListingTranslations $translations): RedirectResponse
    {
        $translations->remove($this->editable($request, $listing, $access), $locale, $this->editor($request));

        return back()->with('status', 'Translation removed.');
    }

    /** Routes for the languages page, in each area that edits listings. */
    /** The Studio's routes for one area (the agency's and, from Sprint 24.2, the agent's). */
    public static function studioRoutes(string $controller): void
    {
        Route::get('listings/{listing}/edit', [$controller, 'edit'])->name('listings.edit');
        Route::post('listings/{listing}/sre-order', [$controller, 'sreOrder'])->middleware('throttle:20,60')->name('listings.sre-order'); // Sprint 31.2
        Route::put('listings/{listing}/package-jobs', [$controller, 'packageJob'])->middleware('throttle:60,1')->name('listings.package-jobs'); // Sprint 15C.3
        Route::post('listings/{listing}/media', [$controller, 'mediaStore'])->middleware('throttle:studio')->name('listings.media.store');
        Route::post('listings/{listing}/media/links', [$controller, 'mediaLink'])->middleware('throttle:studio')->name('listings.media.link');
        Route::put('listings/{listing}/media/order', [$controller, 'mediaOrder'])->middleware('throttle:studio')->name('listings.media.order');
        Route::get('listings/{listing}/media', [$controller, 'mediaIndex'])->name('listings.media.index');
        Route::post('listings/{listing}/media/recommended-order', [$controller, 'mediaRecommendedOrder'])->middleware('throttle:studio')->name('listings.media.recommended');
        Route::patch('listings/{listing}/media/{media}', [$controller, 'mediaUpdate'])->middleware('throttle:studio')->name('listings.media.update');
        Route::delete('listings/{listing}/media/{media}', [$controller, 'mediaDestroy'])->middleware('throttle:studio')->name('listings.media.destroy');
        Route::post('listings/{listing}/media/{media}/enhance', [$controller, 'mediaEnhance'])->middleware('throttle:studio')->name('listings.media.enhance'); // Sprint 44.1
        Route::post('listings/{listing}/media/{media}/original', [$controller, 'mediaOriginal'])->middleware('throttle:studio')->name('listings.media.original');
        Route::post('listings/{listing}/ai/photos', [$controller, 'aiPhotos'])->middleware('throttle:checkout')->name('listings.ai.photos');
        Route::post('listings/{listing}/ai/suggestions/{suggestion}', [$controller, 'aiAnswer'])->middleware('throttle:studio')->name('listings.ai.answer');
        Route::post('listings/{listing}/ai/write', [$controller, 'aiWrite'])->middleware('throttle:checkout')->name('listings.ai.write');
        Route::get('listings/{listing}/preview', [$controller, 'preview'])->name('listings.preview'); // Sprint 44.3
        Route::get('listings/{listing}/preview/photos', [$controller, 'previewPhotos'])->name('listings.preview.photos'); // Sprint 71.9
        Route::post('listings/{listing}/preview-link', [$controller, 'previewLink'])->middleware('throttle:20,60')->name('listings.preview-link');
        Route::post('listings/{listing}/ai/voice', [$controller, 'aiVoice'])->middleware('throttle:10,1')->name('listings.ai.voice'); // Sprint 44.2
        Route::get('listings/{listing}/ai/voice/{job}', [$controller, 'aiVoiceResult'])->where('job', '[A-Za-z0-9_-]{1,120}')->middleware('throttle:60,1')->name('listings.ai.voice.result');
        Route::patch('listings/{listing}', [$controller, 'update'])->middleware('throttle:studio')->name('listings.update');
        Route::post('listings/{listing}/status', [$controller, 'changeStatus'])->middleware('throttle:studio')->name('listings.status');
        Route::post('listings/{listing}/submit', [$controller, 'submitForApproval'])->middleware('throttle:studio')->name('listings.submit'); // Sprint 48.25
        Route::get('listings/{listing}/marketing', [$controller, 'marketing'])->name('listings.marketing');
        Route::post('listings/{listing}/marketing', [$controller, 'marketingGenerate'])->middleware('throttle:checkout')->name('listings.marketing.generate');
        Route::post('listings/{listing}/marketing/captions', [$controller, 'marketingCaptions'])->middleware('throttle:10,60')->name('listings.marketing.captions'); // Sprint 46.1
        Route::post('listings/{listing}/marketing/reel', [$controller, 'marketingReel'])->middleware('throttle:10,60')->name('listings.marketing.reel'); // Sprint 16.4
        Route::put('listings/{listing}/marketing/reel', [$controller, 'marketingReelSettings'])->middleware('throttle:20,60')->name('listings.marketing.reel.settings'); // Sprint 46.2
        self::languageRoutes($controller); // other languages (Sprint 18.5)
        Route::post('listings/{listing}/marketing/templates', [$controller, 'marketingTemplate'])->middleware('throttle:30,1')->name('listings.marketing.templates');
    }

    public static function languageRoutes(string $controller): void
    {
        Route::get('listings/{listing}/languages', [$controller, 'languages'])->name('listings.languages');
        Route::post('listings/{listing}/languages', [$controller, 'translate'])->middleware('throttle:20,60')->name('listings.languages.translate');
        Route::put('listings/{listing}/languages/{locale}', [$controller, 'approveTranslation'])->where('locale', '[a-zA-Z-]{2,8}')->name('listings.languages.approve');
        Route::delete('listings/{listing}/languages/{locale}', [$controller, 'removeTranslation'])->where('locale', '[a-zA-Z-]{2,8}')->name('listings.languages.remove');
    }

    private function editor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function mediaStore(Request $request, string $listing, MediaLibrary $library, ListingAccess $access, ListingStudio $studio): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $data = $request->validate([
            'type' => ['required', Rule::in(['photo', 'floor_plan', 'document'])],
            'file' => ['required', 'file', 'max:'.(int) config('listing.media.max_upload_kb'),
                match ($request->input('type')) {
                    'photo' => 'mimes:jpg,jpeg,png,webp',
                    'floor_plan' => 'mimes:jpg,jpeg,png,webp,pdf',
                    default => 'mimes:pdf,jpg,jpeg,png,docx',
                }],
            'visibility' => ['nullable', Rule::in(['private', 'on_request'])],
            'doc_kind' => ['nullable', Rule::in(array_keys(MediaLibrary::DOC_KINDS))],
        ], ['file.mimes' => 'Photos must be JPEG, PNG or WebP; floor plans can also be PDF; documents PDF, Word or an image.']);
        // Buyers open the price guide on the listing page, so it must be a PDF (Sprint 67.1).
        if (($data['doc_kind'] ?? null) === 'price_guide' && strtolower((string) $request->file('file')?->getClientOriginalExtension()) !== 'pdf') {
            throw ValidationException::withMessages(['file' => 'The agent price guide must be a PDF.']);
        }

        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        $media = $library->add($model, $file, MediaType::from($data['type']), $this->editor($request), $data['visibility'] ?? null, $data['doc_kind'] ?? null, refuseRepeats: true);
        if ($media->type === MediaType::Photo) {
            CoachPhoto::dispatch($media->id);
        }

        return $this->mediaResponse($model, $library, $studio);
    }

    /** Media and coaching, for the studio to refresh while photo coaching finishes. */
    public function mediaIndex(Request $request, string $listing, MediaLibrary $library, ListingAccess $access, ListingStudio $studio): JsonResponse
    {
        return $this->mediaResponse($this->editable($request, $listing, $access), $library, $studio);
    }

    /** Put the photos in the order the coach recommends. */
    public function mediaRecommendedOrder(Request $request, string $listing, MediaLibrary $library, PhotoCoach $coach, ListingAccess $access, ListingStudio $studio): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $library->reorder($model, MediaType::Photo, $coach->recommendedOrder($model));

        return $this->mediaResponse($model, $library, $studio);
    }

    public function mediaLink(Request $request, string $listing, MediaLibrary $library, ListingAccess $access, ListingStudio $studio): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $data = $request->validate([
            'type' => ['required', Rule::in(['video', 'virtual_tour'])],
            'url' => ['required', 'url', 'max:2048'],
        ]);
        $library->addLink($model, MediaType::from($data['type']), $data['url'], $this->editor($request));

        return $this->mediaResponse($model, $library, $studio);
    }

    /** Tick one of the package's jobs on or off for this listing (Sprint 15C.3). */
    public function packageJob(Request $request, string $listing, PackageJobs $jobs): RedirectResponse
    {
        abort_unless(in_array($this->area(), ['agent', 'agency'], true), 404);
        $model = $this->find($request, $listing);
        $data = $request->validate(['job' => ['required', 'string', 'max:40'], 'done' => ['required', 'boolean']]);
        $jobs->mark($model, $data['job'], (bool) $data['done']);

        return back();
    }

    public function mediaOrder(Request $request, string $listing, MediaLibrary $library, ListingAccess $access, ListingStudio $studio): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $data = $request->validate([
            'type' => ['required', Rule::in(['photo', 'floor_plan'])],
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
        ]);
        $library->reorder($model, MediaType::from($data['type']), array_values(array_map('intval', $data['ids'])));
        if ($data['type'] === 'photo') {
            $model->forceFill(['photos_arranged' => true])->save(); // Sprint 71.2: their order, their cover, from now on
        }

        return $this->mediaResponse($model, $library, $studio);
    }

    /** Sprint 71.3: the extra portals a private seller wants, priced from HQ's table. */
    public function extraPortals(Request $request, string $listing, ListingAccess $access, PortalExtras $extras): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        abort_unless($extras->applies($model), 404);
        $data = $request->validate(['portals' => ['present', 'array', 'max:10'], 'portals.*' => ['string', 'max:40']]);
        $extras->choose($model, array_values($data['portals']));

        return response()->json(['portal_extras' => [...$extras->choices($model->refresh()), 'pending' => $extras->pending($model)]]);
    }

    public function mediaUpdate(Request $request, string $listing, int $media, MediaLibrary $library, ListingAccess $access, ListingStudio $studio): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $item = $model->media()->findOrFail($media);
        $data = $request->validate([
            'caption' => ['sometimes', 'nullable', 'string', 'max:120'],
            'is_digitally_altered' => ['sometimes', 'boolean'],
            'visibility' => ['sometimes', Rule::in(['private', 'on_request'])],
            'doc_kind' => ['sometimes', Rule::in(array_keys(MediaLibrary::DOC_KINDS))],
            'room' => ['sometimes', 'nullable', Rule::in(array_keys(PhotoCoach::ROOMS))],
        ]);
        if (($data['is_digitally_altered'] ?? null) === false && $item->enhance_status === 'done' && $item->enhance_mode === 'change') {
            throw ValidationException::withMessages(['is_digitally_altered' => 'This photo was changed by AI (a new sky), so it must say "Digitally altered". Use the original to remove the label.']);
        }
        $library->update($item, $data, $this->editor($request));

        return $this->mediaResponse($model, $library, $studio);
    }

    /** AI enhancement of one photo (Sprint 44.1): touch-ups, or changes that are labelled. */
    public function mediaEnhance(Request $request, string $listing, int $media, PhotoEnhancer $enhancer, MediaLibrary $library, ListingAccess $access, ListingStudio $studio): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $data = $request->validate(['mode' => ['required', Rule::in(PhotoEnhancer::MODES)]]);
        $enhancer->start($model->media()->findOrFail($media), $data['mode'], $this->editor($request));

        return $this->mediaResponse($model->refresh(), $library, $studio);
    }

    public function mediaOriginal(Request $request, string $listing, int $media, PhotoEnhancer $enhancer, MediaLibrary $library, ListingAccess $access, ListingStudio $studio): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $enhancer->revert($model->media()->findOrFail($media), $this->editor($request));

        return $this->mediaResponse($model->refresh(), $library, $studio);
    }

    public function mediaDestroy(Request $request, string $listing, int $media, MediaLibrary $library, ListingAccess $access, ListingStudio $studio): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $library->remove($model->media()->findOrFail($media), $this->editor($request));

        return $this->mediaResponse($model, $library, $studio);
    }

    public function aiPhotos(Request $request, string $listing, ListingWriter $writer, ListingAccess $access, ListingStudio $studio): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $new = $writer->suggestFromPhotos($model, $this->editor($request));

        return response()->json(['new' => $new, 'listing' => $studio->state($model->refresh())]);
    }

    public function aiAnswer(Request $request, string $listing, int $suggestion, ListingWriter $writer, ListingAccess $access, ListingStudio $studio): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $data = $request->validate(['confirmed' => ['required', 'boolean']]);
        $writer->answer($model, $suggestion, (bool) $data['confirmed']);
        $state = $studio->state($model->refresh());

        return response()->json(['listing' => $state, 'values' => $state['values']]);
    }

    public function aiWrite(Request $request, string $listing, ListingWriter $writer, ListingAccess $access, ListingStudio $studio): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $data = $request->validate([
            'tone' => ['required', Rule::in(array_keys(ListingWriter::TONES))],
            'change' => ['nullable', Rule::in(array_keys(ListingWriter::CHANGES))],
            'own_words' => ['nullable', 'string', 'max:4000'], // Sprint 44.2
        ]);
        $draft = $writer->write($model, $this->editor($request), $data['tone'], $data['change'] ?? null, $data['own_words'] ?? null);

        return response()->json(['draft' => $draft, 'listing' => $studio->state($model->refresh())]);
    }

    /** "Draft my listing with AI" from the photos (Sprint 74): fills in and saves everything, for the seller to check. */
    public function aiDraft(Request $request, string $listing, ListingWriter $writer, ListingAccess $access, ListingStudio $studio, MediaLibrary $library): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $data = $request->validate(['tone' => ['nullable', Rule::in(array_keys(ListingWriter::TONES))]]);
        $draft = $writer->draftListing($model, $this->editor($request), $data['tone'] ?? 'warm');
        $model->refresh();

        return response()->json(['draft' => $draft, 'listing' => $studio->state($model), 'media' => $library->present($model)]);
    }

    /** Keep or remove one thing the AI took from the photos (Sprint 74). */
    public function aiDraftCheck(Request $request, string $listing, ListingWriter $writer, ListingAccess $access, ListingStudio $studio): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $data = $request->validate(['phrase' => ['required', 'string', 'max:120'], 'keep' => ['required', 'boolean']]);
        $writer->checkDraft($model, $this->editor($request), $data['phrase'], (bool) $data['keep']);

        return response()->json(['listing' => $studio->state($model->refresh())]);
    }

    /** "Warmer", "Shorter", "More about the kitchen": rewrite the saved headline and description (Sprint 74). */
    public function aiDraftChange(Request $request, string $listing, ListingWriter $writer, ListingAccess $access, ListingStudio $studio): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $data = $request->validate(['instruction' => ['required', 'string', 'max:300']]);
        $issues = $writer->revise($model, $this->editor($request), $data['instruction']);

        return response()->json(['issues' => $issues, 'listing' => $studio->state($model->refresh())]);
    }

    /** See it as buyers will (Sprint 44.3): the real public page with the checks beside it. */
    public function preview(Request $request, string $listing, ListingPreview $preview, ListingAccess $access, Seo $seo): Response
    {
        $model = $this->find($request, $listing);
        abort_unless($access->canView($this->editor($request), $model, $this->area()), 403);
        $seo->set(['title' => 'Preview', 'indexable' => false]);

        return Inertia::render('storefront/property', [
            // Parul, 31 Dec set 3 (Sprint 71.9): photos and floor plans open on their own page in a new tab, as for buyers.
            'listing' => [...$preview->page($model), 'photos_url' => "/{$this->area()}/listings/{$model->public_id}/preview/photos"],
            // Inside the preview's phone or tablet view, the page alone (Sprint 51.4).
            'preview' => $request->boolean('frame') ? ['mode' => 'frame', 'back' => "/{$this->area()}/listings/{$model->public_id}/edit"] : [
                'mode' => 'studio', 'back' => "/{$this->area()}/listings/{$model->public_id}/edit", 'shareUrl' => "/{$this->area()}/listings/{$model->public_id}/preview-link",
                'card' => $preview->card($model), 'checks' => $preview->checklist($model), 'approval' => $preview->approval($model),
                'vendorCanApprove' => $model->agency_id !== null, 'live' => in_array($model->status, PublicListings::VISIBLE, true),
            ],
        ]);
    }

    /** The full-size photos page for the preview (Sprint 71.9): the same page buyers get, before the listing is live. */
    public function previewPhotos(Request $request, string $listing, ListingPreview $preview, ListingAccess $access, Seo $seo): Response
    {
        $model = $this->find($request, $listing);
        abort_unless($access->canView($this->editor($request), $model, $this->area()), 403);
        $seo->set(['title' => 'Photos: '.$model->displayAddress(), 'indexable' => false]);
        $page = $preview->page($model);

        return Inertia::render('storefront/property-photos', [
            'address' => $page['address'],
            'listingUrl' => "/{$this->area()}/listings/{$model->public_id}/preview",
            'photos' => $page['photos'],
            'floorPlans' => $page['floor_plans'],
        ]);
    }

    public function previewLink(Request $request, string $listing, ListingPreview $preview, ListingAccess $access): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $made = $preview->share($model, $this->editor($request));

        return response()->json(['url' => $made['url'], 'expires' => $made['link']->expires_at->copy()->setTimezone('Australia/Sydney')->format('j M Y'), 'can_approve' => $made['link']->can_approve]);
    }

    /** Speak the listing (Sprint 44.2): up to 3 minutes of audio, typed out in Sydney; the audio is then deleted. */
    public function aiVoice(Request $request, string $listing, Transcriber $transcriber, ListingAccess $access): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $request->validate(['audio' => ['required', 'file', 'max:10240', 'mimetypes:audio/webm,audio/ogg,audio/mp4,audio/mpeg,audio/wav,audio/x-wav,audio/x-m4a,video/webm']]);
        if (! $transcriber->available()) {
            throw ValidationException::withMessages(['audio' => 'Speaking isn’t switched on yet. Please type instead.']);
        }
        $file = $request->file('audio');
        abort_unless($file instanceof UploadedFile, 422);
        try {
            $job = $transcriber->start((string) $file->get(), (string) $file->getMimeType(), 'listing-'.$model->public_id.'-'.Str::lower((string) Str::ulid()));
        } catch (TranscribeFailed) {
            throw ValidationException::withMessages(['audio' => 'We couldn’t start typing that out. Please try again or type instead.']);
        }
        Cache::put('listing-voice:'.$job, ['listing' => $model->id, 'user' => $this->editor($request)->id], now()->addHour());

        return response()->json(['job' => $job]);
    }

    public function aiVoiceResult(Request $request, string $listing, string $job, Transcriber $transcriber, ListingAccess $access): JsonResponse
    {
        $model = $this->editable($request, $listing, $access);
        $owner = Cache::get('listing-voice:'.$job);
        abort_unless(is_array($owner) && $owner['listing'] === $model->id && $owner['user'] === $this->editor($request)->id, 404);
        try {
            $text = $transcriber->result($job);
        } catch (TranscribeFailed) {
            Cache::forget('listing-voice:'.$job);

            return response()->json(['status' => 'failed', 'message' => 'We couldn’t make out the recording. Please try again or type instead.']);
        }
        if ($text === null) {
            return response()->json(['status' => 'working']);
        }
        Cache::forget('listing-voice:'.$job);

        return response()->json(['status' => 'done', 'text' => Str::limit(trim($text), 4000, '')]);
    }

    /** Brochures, signboard artwork and social images, with download links. */
    public function marketing(Request $request, string $listing, MarketingAssets $assets, ListingAccess $access): JsonResponse
    {
        $model = $this->find($request, $listing);
        abort_unless($access->canView($this->editor($request), $model, $this->area()), 403);

        // A share kit for the listing once it's live (Sprint 12.5): link and words to post anywhere.
        $share = null;
        if (in_array($model->status, PublicListings::VISIBLE, true)) {
            $d = app(MarketingData::class)->for($model)['listing'];
            $share = ['url' => $d['url'], 'text' => MarketingData::banner(MarketingData::moments($model)[0], $d['rental']).' in '.$d['suburb'].': '.$d['headline'].'. '.implode(' · ', $d['facts']).'. '.$d['price'].'.'];
        }

        return response()->json(['assets' => $assets->present($model), 'templates' => $this->listingTemplates($model), 'share' => $share,
            'reel' => app(ListingReels::class)->present($model)]); // Sprint 16.4
    }

    /** Social captions for each platform, to copy and post anywhere (Sprint 46.1). */
    public function marketingCaptions(Request $request, string $listing, ListingAccess $access, SocialCaptions $captions): JsonResponse
    {
        $model = $this->find($request, $listing);
        abort_unless($access->canView($this->editor($request), $model, $this->area()), 403);
        $data = $request->validate(['moment' => ['required', Rule::in(array_keys(Campaign::MOMENTS))], 'tone' => ['required', Rule::in(array_keys(SocialCaptions::TONES))]]);
        $written = $captions->write($model, $data['moment'], $data['tone']);

        return response()->json(['captions' => $written, 'issues' => $captions->issues($model, $written),
            'previews' => app(PostPreviews::class)->forCaptions($model, $written, $data['moment'])]); // Sprint 46.3
    }

    /** Choose the video's photos, order, length, music and end-card QR, then remake it (Sprint 46.2). */
    public function marketingReelSettings(Request $request, string $listing, ListingAccess $access): JsonResponse
    {
        $model = $this->find($request, $listing);
        abort_unless($access->canEdit($this->editor($request), $model, $this->area()), 403);
        $data = $request->validate([
            'photo_ids' => ['present', 'array', 'max:30'], 'photo_ids.*' => ['integer'],
            'length' => ['required', Rule::in(array_keys(ListingReels::LENGTHS))],
            'music' => ['nullable', 'integer'],
            'qr' => ['boolean'],
        ]);
        $reels = app(ListingReels::class);
        $reels->choose($model, [
            'photo_ids' => array_values(array_map('intval', (array) $data['photo_ids'])),
            'length' => (int) $data['length'],
            'music' => isset($data['music']) ? (int) $data['music'] : null,
            'qr' => (bool) ($data['qr'] ?? true),
        ]);
        if ($reels->fingerprint($model) !== null && $reels->available()) {
            MakeListingReel::dispatch($model->id);
        }

        return response()->json(['reel' => $reels->present($model)]);
    }

    /** Make the listing's reel now instead of waiting for the hourly run (Sprint 16.4). */
    public function marketingReel(Request $request, string $listing, ListingAccess $access): JsonResponse
    {
        $model = $this->find($request, $listing);
        abort_unless($access->canView($this->editor($request), $model, $this->area()), 403);
        $reels = app(ListingReels::class);
        if ($reels->fingerprint($model) === null) {
            return response()->json(['message' => 'A reel needs a live listing with at least two photos.'], 422);
        }
        if (! $reels->available()) {
            return response()->json(['message' => 'Reels can\'t be made just now. Please try again later.'], 503);
        }
        ListingReel::query()->firstOrCreate(['listing_id' => $model->id], ['status' => 'pending']);
        MakeListingReel::dispatch($model->id);

        return response()->json(['reel' => $reels->present($model)]);
    }

    /** This listing's own template for a kind of piece, or back to the agency's (Sprint 12.2). */
    public function marketingTemplate(Request $request, string $listing, Templates $templates, ListingAccess $access): JsonResponse
    {
        $model = $this->find($request, $listing);
        abort_unless($access->canView($this->editor($request), $model, $this->area()) && $model->agency_id !== null, 403);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Layout::KINDS))],
            'template_id' => ['nullable', 'integer'],
        ]);
        $agency = Agency::query()->findOrFail($model->agency_id);
        $template = isset($data['template_id']) ? $templates->usable($agency, (int) $data['template_id']) : null;
        $templates->chooseForListing($model, $data['kind'], $template, $this->editor($request));

        return response()->json(['templates' => $this->listingTemplates($model)]);
    }

    /**
     * For an agency listing whose agency lets agents switch: each kind's template and choices.
     *
     * @return list<array{kind: string, label: string, current: int, own: int|null, options: list<array{id: int, name: string}>}>|null
     */
    private function listingTemplates(Listing $listing): ?array
    {
        if ($listing->agency_id === null || ($agency = Agency::query()->find($listing->agency_id)) === null
            || ! app(BrandKits::class)->agencyKit($agency)->templates_per_listing) {
            return null;
        }
        $templates = app(Templates::class);
        $own = DB::table('listing_template_choices')->where('listing_id', $listing->id)->pluck('marketing_template_id', 'kind');
        $out = [];
        foreach (['brochure', 'window_card', 'sign', 'postcard', 'dl_flyer'] as $kind) {
            $out[] = [
                'kind' => $kind,
                'label' => Layout::spec($kind)['label'],
                'current' => $templates->resolve($listing, $kind)->id,
                'own' => isset($own[$kind]) ? (int) $own[$kind] : null,
                'options' => array_values($templates->available($agency)->where('kind', $kind)->orderBy('owner')->orderBy('name')->get(['id', 'name'])
                    ->map(fn (MarketingTemplate $t) => ['id' => $t->id, 'name' => $t->name])->all()),
            ];
        }

        return $out;
    }

    /** Make the pieces now (they are also remade automatically when a live listing changes). */
    public function marketingGenerate(Request $request, string $listing, MarketingAssets $assets, ListingAccess $access): JsonResponse
    {
        $model = $this->find($request, $listing);
        abort_unless($access->canView($this->editor($request), $model, $this->area()), 403);
        if (! $assets->generate($model)) {
            throw ValidationException::withMessages(['marketing' => 'Add at least one photo first.']);
        }

        return response()->json(['assets' => $assets->present($model)]);
    }

    /** Under offer, back on the market, sold or leased, or withdrawn. */
    public function changeStatus(Request $request, string $listing, ListingStatusChanges $changes, ListingAccess $access): RedirectResponse
    {
        $model = $this->find($request, $listing);
        abort_unless($access->canChangeStatus($this->editor($request), $model, $this->area()), 403, 'This listing cannot be changed right now.');
        $data = $request->validate([
            'status' => ['required', 'string'],
            'sold_price' => ['nullable', 'integer', 'min:1000', 'max:1000000000'],
            'disclose_price' => ['boolean'],
        ]);
        $changes->change($model, $data['status'], $this->editor($request), isset($data['sold_price']) ? (int) $data['sold_price'] : null, (bool) ($data['disclose_price'] ?? false));

        return back()->with('status', 'Listing updated: '.$model->status->label().'.');
    }

    /**
     * An agent's or the agency's own listing goes to the agency's approvers (principal and admin),
     * who approve it in Approvals (Sprint 48.25). Before, a draft started in the back office had no
     * way to go live.
     */
    public function submitForApproval(Request $request, string $listing, ListingAccess $access, ListingApprovals $approvals): RedirectResponse
    {
        $model = $this->editable($request, $listing, $access);
        abort_if($model->seller_id !== null, 403, 'The seller sends this listing for approval.');
        // Complete before it can be sent (Sprint 51.2): details, photos, cover photo and floor plan.
        $missing = app(ListingChecks::class)->stillNeededText($model);
        if ($missing !== null) {
            throw ValidationException::withMessages(['listing' => $missing]);
        }
        $review = $approvals->submit($model, $this->editor($request));

        // A solo agent approves their own listings (story test, 29 Dec 2026): there is nobody else to send it to, and
        // the Approvals page isn't in a one-person back office, so it is published straight away.
        $agency = $model->agency_id !== null ? Agency::query()->find($model->agency_id) : null;
        if ($agency?->isSolo() === true) {
            $approvals->approve($review, $this->editor($request));

            return back()->with('status', 'Published. Your listing is live and on its way to the portals.');
        }

        return back()->with('status', 'Sent for approval. Your principal or admin approves it in Approvals.');
    }

    private function editable(Request $request, string $listing, ListingAccess $access): Listing
    {
        $model = $this->find($request, $listing);
        abort_unless($access->canEdit($this->editor($request), $model, $this->area()), 403, 'This listing cannot be changed right now.');

        return $model;
    }

    private function mediaResponse(Listing $listing, MediaLibrary $library, ListingStudio $studio): JsonResponse
    {
        $listing->refresh();

        return response()->json(['media' => $library->present($listing), 'listing' => $studio->state($listing)]);
    }

    /** Orders an SRE package for the listing; SRE invoices the agent (Sprint 31.2). */
    public function sreOrder(Request $request, string $listing, SrePackages $packages): RedirectResponse
    {
        $model = $this->find($request, $listing);
        abort_if($model->agency_id === null, 404);
        $data = $request->validate(['package' => ['required', 'string', 'max:64']]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $order = $packages->order($model, (string) $data['package'], $user);

        return back()->with('status', match ($order->status) {
            // Sprint 48.2: charged in SRE's name to the saved card, or waiting for the Pay now link.
            'awaiting_payment' => "{$order->name} is waiting to be paid. We've emailed a Pay now link; it goes to socialrealestate.ai once paid.",
            'paid' => "{$order->name} is paid and will reach socialrealestate.ai shortly.",
            default => app(SreStripe::class)->enabled() ? "{$order->name} ordered on socialrealestate.ai and charged to the saved card." : "{$order->name} ordered on socialrealestate.ai. They will invoice you directly.",
        });
    }
}
