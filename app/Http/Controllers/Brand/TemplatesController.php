<?php

namespace App\Http\Controllers\Brand;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\Office;
use App\Domain\Brand\BrandKits;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Marketplace\TemplateLibrary;
use App\Domain\Marketing\Models\MarketingTemplate;
use App\Domain\Marketing\Templates\BrochureRenderer;
use App\Domain\Marketing\Templates\EmailLayoutRenderer;
use App\Domain\Marketing\Templates\Layout;
use App\Domain\Marketing\Templates\MarketingData;
use App\Domain\Marketing\Templates\PrintCardRenderer;
use App\Domain\Marketing\Templates\SignRenderer;
use App\Domain\Marketing\Templates\SocialImageRenderer;
use App\Domain\Marketing\Templates\Templates;
use App\Domain\Marketing\Templates\WindowCardRenderer;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Brand and marketing" → Templates (Sprint 12.2): the agency's default template for each kind of
 * piece and moment, its own templates in a guided editor with a live preview on its listings, and
 * whether agents can switch a listing's templates. Principals and admins only.
 */
class TemplatesController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly Templates $templates, private readonly BrandKits $kits) {}

    public function index(Request $request): Response
    {
        $agency = $this->agency();
        $office = $this->office($request, $agency);
        $available = $this->templates->available($agency)->orderBy('kind')->orderByRaw("case when owner = 'agency' then 0 else 1 end")->orderBy('name')->get();
        $choices = [];
        foreach (array_keys(Layout::KINDS) as $kind) {
            foreach (in_array($kind, Templates::BY_MOMENT, true) ? Templates::MOMENTS : ['any'] as $moment) {
                $choices[] = [
                    'kind' => $kind, 'moment' => $moment,
                    'template_id' => $this->templates->forAgency($agency, $office?->id, $kind, $moment)->id,
                    'locked' => DB::table('agency_template_choices')->where('agency_id', $agency->id)->whereNull('office_id')->where('kind', $kind)->where('locked', true)->exists(),
                ];
            }
        }

        return Inertia::render('areas/agency/marketing/templates', [
            'kinds' => collect(Layout::KINDS)->map(fn (array $k, string $key) => ['key' => $key, 'label' => $k['label'], 'by_moment' => in_array($key, Templates::BY_MOMENT, true)])->values(),
            'moments' => collect(Templates::MOMENTS)->map(fn (string $m) => ['key' => $m, 'label' => MarketingData::banner($m, false)])->values(),
            'templates' => $available->map(fn (MarketingTemplate $t) => $this->present($t))->values(),
            'choices' => $choices,
            'office' => $office !== null ? ['id' => $office->id, 'name' => $office->name] : null,
            'offices' => $this->kits->officesAllowed($agency) ? $agency->offices()->orderBy('name')->get(['id', 'name'])->map(fn (Office $o) => ['id' => $o->id, 'name' => $o->name])->values() : [],
            'perListing' => $this->kits->agencyKit($agency)->templates_per_listing,
            'editor' => $this->templates->editorAllowed($agency),
        ]);
    }

    public function choose(Request $request): RedirectResponse
    {
        $agency = $this->agency();
        $office = $this->office($request, $agency);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Layout::KINDS))],
            'moment' => ['required', Rule::in([...Templates::MOMENTS, 'any'])],
            'template_id' => ['required', 'integer'],
            'locked' => ['boolean'],
        ]);
        $template = $this->templates->usable($agency, (int) $data['template_id']);
        $this->templates->choose($agency, $office?->id, $data['kind'], $data['moment'], $template, (bool) ($data['locked'] ?? false), $this->user($request));

        return back()->with('status', 'Saved. Your live listings\' pieces are being remade.');
    }

    public function settings(Request $request): RedirectResponse
    {
        $agency = $this->agency();
        $data = $request->validate(['templates_per_listing' => ['required', 'boolean']]);
        $this->kits->agencyKit($agency)->forceFill(['templates_per_listing' => (bool) $data['templates_per_listing']])->save();
        if (! $data['templates_per_listing']) {
            DB::table('listing_template_choices')->whereIn('listing_id', Listing::acrossAgencies()->where('agency_id', $agency->id)->select('id'))->delete();
            $this->kits->remake($agency);
        }

        return back()->with('status', 'Saved.');
    }

    public function copy(Request $request, int $template): RedirectResponse
    {
        $agency = $this->agency();
        $this->assertEditor($agency);
        $copy = $this->templates->copy($agency, $this->templates->usable($agency, $template), $this->user($request));

        return redirect("/agency/marketing/templates/{$copy->id}")->with('status', 'This copy is yours to change.');
    }

    public function edit(int $template): Response
    {
        $agency = $this->agency();
        $this->assertEditor($agency);
        $t = $this->own($agency, $template);
        $listings = Listing::acrossAgencies()->where('agency_id', $agency->id)->whereHas('media', fn ($q) => $q->where('type', MediaType::Photo->value))
            ->latest('updated_at')->limit(10)->get()->map(fn (Listing $l) => ['id' => $l->public_id, 'label' => $l->displayAddress()])->values();

        return Inertia::render('areas/agency/marketing/template-editor', [
            'template' => $this->present($t),
            'spec' => Layout::spec($t->kind),
            'colours' => Layout::COLOURS,
            'brand' => $this->kits->resolve($agency)->toArray(),
            'listings' => $listings,
            'moments' => collect(in_array($t->kind, ['postcard', 'dl_flyer'], true) ? ['just_listed', 'sold'] : Templates::MOMENTS)
                ->map(fn (string $m) => ['key' => $m, 'label' => MarketingData::banner($m, false)])->values(),
            'sizes' => $this->sizes($t->kind),
            'canLock' => $this->kits->officesAllowed($agency),
        ]);
    }

    public function update(Request $request, int $template): RedirectResponse
    {
        $agency = $this->agency();
        $this->assertEditor($agency);
        $t = $this->own($agency, $template);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'layout' => ['required', 'array'],
            'locked' => ['boolean'],
        ]);
        $this->templates->update($t, $data['name'], $data['layout'], (bool) ($data['locked'] ?? false) && $this->kits->officesAllowed($agency), $this->user($request));

        return back()->with('status', 'Template saved. Listings using it are being remade.');
    }

    public function destroy(Request $request, int $template): RedirectResponse
    {
        $agency = $this->agency();
        $t = $this->own($agency, $template);
        DB::transaction(function () use ($t): void {
            DB::table('agency_template_choices')->where('marketing_template_id', $t->id)->delete();
            DB::table('listing_template_choices')->where('marketing_template_id', $t->id)->delete();
            $t->forceFill(['status' => 'removed'])->save();
        });
        $this->kits->remake($agency);

        return redirect('/agency/marketing/templates')->with('status', "\"{$t->name}\" is deleted. Pieces that used it go back to your other choices.");
    }

    /**
     * A live preview of a layout on one of the agency's listings, before saving.
     */
    public function preview(Request $request, int $template, MarketingData $data, BrochureRenderer $brochures, SignRenderer $signs, SocialImageRenderer $social,
        WindowCardRenderer $windows, PrintCardRenderer $cards, EmailLayoutRenderer $emails): HttpResponse
    {
        $agency = $this->agency();
        // The agency's templates, or a library template it is thinking of adding (Sprint 12.3).
        $t = $this->templates->available($agency)->whereKey($template)->first() ?? app(TemplateLibrary::class)->find($template);
        $request->validate(['layout' => ['nullable', 'string', 'max:4000'], 'listing' => ['nullable', 'string', 'size:26'], 'moment' => ['nullable', Rule::in(Templates::MOMENTS)], 'size' => ['nullable', 'string', 'max:20']]);
        $input = $request->filled('layout') ? json_decode((string) $request->input('layout'), true) : $t->layout;
        try {
            $options = Layout::fromArray($t->kind, is_array($input) ? $input : [], strict: true);
        } catch (ValidationException $e) {
            return response($e->getMessage(), 422);
        }
        $listing = Listing::acrossAgencies()->where('agency_id', $agency->id)
            ->when($request->filled('listing'), fn ($q) => $q->where('public_id', $request->string('listing')))
            ->whereHas('media', fn ($q) => $q->where('type', MediaType::Photo->value))->latest('updated_at')->first();
        if ($listing === null) {
            return response('Add a listing with photos to see a preview.', 404);
        }
        $moment = (string) ($request->input('moment') ?? MarketingData::moments($listing)[0]);
        $sizes = $this->sizes($t->kind);
        $size = in_array($request->input('size'), $sizes, true) ? (string) $request->input('size') : ($sizes[0] ?? '');
        $d = $data->for($listing);
        $headers = ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'];

        return match ($t->kind) {
            'brochure' => response($brochures->render($d, $options->preset, $options), 200, ['Content-Type' => 'application/pdf', ...$headers]),
            'sign' => response($signs->render($d, $size, $moment, $options), 200, ['Content-Type' => 'application/pdf', ...$headers]),
            'window_card' => response($windows->render($d, $size, $moment, $options), 200, ['Content-Type' => 'application/pdf', ...$headers]),
            'postcard', 'dl_flyer' => response($cards->render($d, $t->kind, $moment === 'sold' ? 'sold' : 'just_listed', $options), 200, ['Content-Type' => 'application/pdf', ...$headers]),
            'social' => response($social->render($d, $size, $moment, $options), 200, ['Content-Type' => 'image/jpeg', ...$headers]),
            default => response($emails->render($listing, $moment, $options), 200, ['Content-Type' => 'text/html; charset=utf-8', 'Content-Security-Policy' => "default-src 'none'; img-src * data:; style-src 'unsafe-inline'", ...$headers]),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function present(MarketingTemplate $t): array
    {
        return ['id' => $t->id, 'kind' => $t->kind, 'name' => $t->name, 'owner' => $t->owner, 'style' => $t->style, 'description' => $t->description,
            'built_in' => $t->isBuiltIn(), 'layout' => $t->options()->toArray(), 'locked' => $t->locked, 'preset' => Layout::spec($t->kind)['presets'][$t->options()->preset] ?? ''];
    }

    /**
     * @return list<string>
     */
    private function sizes(string $kind): array
    {
        return match ($kind) {
            'sign' => array_keys(SignRenderer::SIZES),
            'window_card' => array_keys(WindowCardRenderer::SIZES),
            'social' => array_keys(SocialImageRenderer::SIZES),
            default => [],
        };
    }

    private function own(Agency $agency, int $id): MarketingTemplate
    {
        return MarketingTemplate::query()->where('owner', 'agency')->where('agency_id', $agency->id)->where('status', '!=', 'removed')->whereKey($id)->firstOrFail();
    }

    /** @throws ValidationException */
    private function assertEditor(Agency $agency): void
    {
        abort_unless($this->templates->editorAllowed($agency), 403, 'The template editor is part of the Pro and Network plans.');
    }

    private function office(Request $request, Agency $agency): ?Office
    {
        $id = $request->integer('office');
        if ($id === 0) {
            return null;
        }
        abort_unless($this->kits->officesAllowed($agency), 403, 'Office templates are part of the Network plan.');

        return Office::query()->where('agency_id', $agency->id)->whereKey($id)->firstOrFail();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function agency(): Agency
    {
        return Agency::query()->findOrFail($this->current->id());
    }
}
