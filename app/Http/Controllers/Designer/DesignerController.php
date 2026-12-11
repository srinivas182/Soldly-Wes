<?php

namespace App\Http\Controllers\Designer;

use App\Domain\Marketing\Marketplace\SampleListings;
use App\Domain\Marketing\Marketplace\SamplePreview;
use App\Domain\Marketing\Marketplace\TemplateDesigners;
use App\Domain\Marketing\Models\MarketingTemplate;
use App\Domain\Marketing\Models\TemplateDesigner;
use App\Domain\Marketing\Models\TemplatePurchase;
use App\Domain\Marketing\Templates\Layout;
use App\Domain\Marketing\Templates\MarketingData;
use App\Domain\Marketing\Templates\Templates;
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
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The designer area (Sprint 12.3): applying, payouts with Stripe, templates from draft to review,
 * installs, ratings and earnings.
 */
class DesignerController extends Controller
{
    public function __construct(private readonly TemplateDesigners $designers) {}

    public function apply(Request $request): Response|RedirectResponse
    {
        $designer = $this->designers->for($this->user($request));
        if ($designer !== null && $designer->status !== 'rejected') {
            return redirect('/designer');
        }

        return Inertia::render('designer/apply', ['declined' => $designer?->reason]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->designers->apply($this->user($request), $request->validate(TemplateDesigners::applyRules()));

        return redirect('/designer')->with('status', 'Thanks. We\'ll look at your application and email you within two business days.');
    }

    public function home(Request $request): Response
    {
        $designer = $this->designer($request);
        $templates = MarketingTemplate::query()->where('designer_id', $designer->id)->where('status', '!=', 'removed')->latest('updated_at')->get();
        $ids = $templates->pluck('id');
        $installs = DB::table('agency_template_installs')->whereIn('marketing_template_id', $ids)->selectRaw('marketing_template_id, count(*) as n')->groupBy('marketing_template_id')->pluck('n', 'marketing_template_id');
        $ratings = DB::table('template_reviews')->whereIn('marketing_template_id', $ids)->selectRaw('marketing_template_id, avg(rating) as avg, count(*) as n')->groupBy('marketing_template_id')->get()->keyBy('marketing_template_id');
        $sales = TemplatePurchase::query()->where('template_designer_id', $designer->id)->with('template')->latest('id')->limit(50)->get();

        return Inertia::render('designer/home', [
            'designer' => ['business_name' => $designer->business_name, 'status' => $designer->status, 'reason' => $designer->reason, 'share' => $designer->share_percent,
                'stripe_status' => $designer->stripe_status, 'payouts' => $designer->payouts_enabled, 'can_sell_paid' => $designer->canSellPaid()],
            'templates' => $templates->map(fn (MarketingTemplate $t) => [
                'id' => $t->id, 'kind' => Layout::spec($t->kind)['label'], 'name' => $t->name, 'status' => $t->status, 'price_cents' => $t->price_cents, 'note' => $t->review_note,
                'installs' => (int) ($installs[$t->id] ?? 0), 'rating' => isset($ratings[$t->id]) ? round((float) $ratings[$t->id]->avg, 1) : null, 'ratings' => (int) ($ratings[$t->id]->n ?? 0),
            ])->values(),
            'sales' => $sales->map(fn (TemplatePurchase $p) => ['id' => $p->id, 'template' => $p->template->name ?? '', 'status' => $p->status, 'price_cents' => $p->price_cents,
                'earned_cents' => $p->status === 'paid' ? $p->designer_cents : 0, 'date' => ($p->paid_at ?? $p->created_at)?->toDateString()])->values(),
            'earned_cents' => (int) TemplatePurchase::query()->where('template_designer_id', $designer->id)->where('status', 'paid')->sum('designer_cents'),
            'kinds' => collect(TemplateDesigners::KINDS)->map(fn (string $k) => ['key' => $k, 'label' => Layout::spec($k)['label']])->values(),
            'maxPrice' => TemplateDesigners::MAX_PRICE,
        ]);
    }

    public function payouts(Request $request): SymfonyResponse
    {
        $url = $this->designers->onboardingUrl($this->designer($request), url('/designer/payouts/return'), url('/designer/payouts/return'));

        return Inertia::location($url);
    }

    public function payoutsReturn(Request $request): RedirectResponse
    {
        $designer = $this->designer($request);
        $this->designers->refresh($designer);

        return redirect('/designer')->with('status', $designer->refresh()->canSellPaid() ? 'Payouts are set up. You can sell paid templates.' : 'Stripe needs a few more details before payouts can start.');
    }

    public function create(Request $request): RedirectResponse
    {
        $template = $this->designers->create($this->designer($request), $request->validate(TemplateDesigners::templateRules()));

        return redirect("/designer/templates/{$template->id}");
    }

    public function edit(Request $request, int $template): Response
    {
        $t = $this->own($request, $template);

        return Inertia::render('areas/agency/marketing/template-editor', [
            'area' => 'designer',
            'base' => '/designer/templates',
            'template' => ['id' => $t->id, 'kind' => $t->kind, 'name' => $t->name, 'layout' => $t->options()->toArray(), 'locked' => false,
                'status' => $t->status, 'price' => intdiv($t->price_cents, 100), 'description' => $t->description, 'note' => $t->review_note],
            'spec' => Layout::spec($t->kind),
            'colours' => Layout::COLOURS,
            'brand' => ['name' => 'Sample brand', 'primary' => SampleListings::BRANDS['harbour']['colour'], 'secondary' => SampleListings::BRANDS['harbour']['secondary'],
                'accent' => SampleListings::BRANDS['harbour']['accent'], 'colour' => SampleListings::BRANDS['harbour']['colour'], 'text_on' => '#FFFFFF', 'logo_url' => null,
                'logo_reversed_url' => null, 'icon_url' => null, 'heading_font' => 'inter', 'body_font' => 'inter', 'heading_css' => 'Inter', 'body_css' => 'Inter', 'legal' => [], 'disclaimer' => null, 'tagline' => null],
            'listings' => collect(SampleListings::LISTINGS)->map(fn (string $label, string $key) => ['id' => $key, 'label' => $label])->values(),
            'samples' => collect(SampleListings::BRANDS)->map(fn (array $b, string $key) => ['id' => $key, 'label' => $b['name']])->values(),
            'moments' => collect(in_array($t->kind, ['postcard', 'dl_flyer'], true) ? ['just_listed', 'sold'] : Templates::MOMENTS)
                ->map(fn (string $m) => ['key' => $m, 'label' => MarketingData::banner($m, false)])->values(),
            'sizes' => SamplePreview::sizes($t->kind),
            'canLock' => false,
            'maxPrice' => TemplateDesigners::MAX_PRICE,
        ]);
    }

    public function update(Request $request, int $template): RedirectResponse
    {
        $t = $this->own($request, $template);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'layout' => ['required', 'array'],
            'price' => ['nullable', 'integer', 'min:0', 'max:'.TemplateDesigners::MAX_PRICE],
            'description' => ['nullable', 'string', 'max:300'],
        ]);
        $this->designers->save($t, $data['name'], $data['layout'], isset($data['price']) ? (int) $data['price'] : null, $data['description'] ?? null);

        return back()->with('status', 'Draft saved.');
    }

    public function submit(Request $request, int $template): RedirectResponse
    {
        $this->designers->submit($this->own($request, $template));

        return redirect('/designer')->with('status', 'Sent for review. We\'ll email you when it\'s published or if it needs changes.');
    }

    public function copy(Request $request, int $template): RedirectResponse
    {
        $t = $this->own($request, $template);
        $copy = $this->designers->create($this->designer($request), ['kind' => $t->kind, 'name' => mb_substr($t->name.' (new version)', 0, 80), 'description' => (string) $t->description, 'style' => $t->style, 'price' => intdiv($t->price_cents, 100)]);
        $copy->forceFill(['layout' => $t->layout])->save();

        return redirect("/designer/templates/{$copy->id}");
    }

    public function preview(Request $request, int $template, SamplePreview $preview): HttpResponse
    {
        $t = $this->own($request, $template);

        return $this->sample($request, $t, $preview);
    }

    /** Shared with SoldSolo's review. */
    public static function sample(Request $request, MarketingTemplate $t, SamplePreview $preview): HttpResponse
    {
        $request->validate([
            'layout' => ['nullable', 'string', 'max:4000'],
            'listing' => ['nullable', Rule::in(array_keys(SampleListings::LISTINGS))],
            'brand' => ['nullable', Rule::in(array_keys(SampleListings::BRANDS))],
            'moment' => ['nullable', Rule::in(Templates::MOMENTS)],
            'size' => ['nullable', 'string', 'max:20'],
        ]);
        $input = $request->filled('layout') ? json_decode((string) $request->input('layout'), true) : $t->layout;
        try {
            $layout = Layout::fromArray($t->kind, is_array($input) ? $input : [], strict: true);
        } catch (ValidationException $e) {
            return response($e->getMessage(), 422);
        }

        return $preview->render($t->kind, $layout, (string) ($request->input('brand') ?? 'harbour'), (string) ($request->input('listing') ?? 'house'),
            (string) ($request->input('moment') ?? 'just_listed'), $request->input('size') !== null ? (string) $request->input('size') : null);
    }

    private function own(Request $request, int $id): MarketingTemplate
    {
        return MarketingTemplate::query()->where('designer_id', $this->designer($request)->id)->where('status', '!=', 'removed')->whereKey($id)->firstOrFail();
    }

    private function designer(Request $request): TemplateDesigner
    {
        $designer = $this->designers->for($this->user($request));
        abort_if($designer === null, 404);

        return $designer;
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
