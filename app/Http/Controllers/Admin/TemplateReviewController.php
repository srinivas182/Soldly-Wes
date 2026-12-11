<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Marketing\Marketplace\SampleListings;
use App\Domain\Marketing\Marketplace\SamplePreview;
use App\Domain\Marketing\Marketplace\TemplateDesigners;
use App\Domain\Marketing\Marketplace\TemplateLibrary;
use App\Domain\Marketing\Models\MarketingTemplate;
use App\Domain\Marketing\Models\TemplateDesigner;
use App\Domain\Marketing\Models\TemplatePurchase;
use App\Domain\Marketing\Templates\Layout;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Designer\DesignerController;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Design system and templates" for the SoldSolo team (Sprint 12.3): the review queue, published
 * designer templates with takedown, designers, and template sales with refunds.
 */
class TemplateReviewController extends Controller
{
    public function __construct(private readonly TemplateDesigners $designers, private readonly TemplateLibrary $library) {}

    public function index(): Response
    {
        $present = fn (MarketingTemplate $t) => ['id' => $t->id, 'kind' => Layout::spec($t->kind)['label'], 'kind_key' => $t->kind, 'name' => $t->name, 'description' => $t->description,
            'designer' => $t->designer->business_name ?? '', 'price_cents' => $t->price_cents, 'status' => $t->status, 'submitted_at' => $t->submitted_at?->toDateTimeString(), 'note' => $t->review_note];

        return Inertia::render('areas/admin/templates', [
            'queue' => MarketingTemplate::query()->with('designer')->where('owner', 'designer')->where('status', 'in_review')->orderBy('submitted_at')->get()->map($present)->values(),
            'published' => MarketingTemplate::query()->with('designer')->where('owner', 'designer')->where('status', 'published')->latest('published_at')->limit(100)->get()->map($present)->values(),
            'designers' => TemplateDesigner::query()->with('user')->orderByRaw("case status when 'applied' then 0 when 'approved' then 1 else 2 end")->latest('id')->limit(200)->get()
                ->map(fn (TemplateDesigner $d) => ['id' => $d->id, 'business_name' => $d->business_name, 'email' => $d->user->email ?? '', 'website' => $d->website, 'about' => $d->about,
                    'status' => $d->status, 'stripe_status' => $d->stripe_status, 'reason' => $d->reason])->values(),
            'sales' => TemplatePurchase::query()->with(['template', 'agency'])->latest('id')->limit(100)->get()
                ->map(fn (TemplatePurchase $p) => ['id' => $p->id, 'template' => $p->template->name ?? '', 'agency' => $p->agency->name ?? '', 'price_cents' => $p->price_cents,
                    'designer_cents' => $p->designer_cents, 'status' => $p->status, 'invoice' => $p->invoice_number, 'date' => ($p->paid_at ?? $p->created_at)?->toDateString()])->values(),
            'samples' => ['brands' => collect(SampleListings::BRANDS)->map(fn (array $b, string $k) => ['id' => $k, 'label' => $b['name']])->values(),
                'listings' => collect(SampleListings::LISTINGS)->map(fn (string $l, string $k) => ['id' => $k, 'label' => $l])->values()],
            'checks' => [
                'Looks right on every sample brand, including the pale one',
                'Looks right on the house with lots of detail and the unit with little',
                'Legal lines and the QR code are present where the kind needs them',
                'Name and description are plain and accurate; the price is fair',
                'No other company\'s name, logo or design is copied',
            ],
        ]);
    }

    public function preview(Request $request, int $template, SamplePreview $preview): HttpResponse
    {
        return DesignerController::sample($request, MarketingTemplate::query()->where('owner', 'designer')->whereKey($template)->firstOrFail(), $preview);
    }

    public function review(Request $request, int $template): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['publish', 'decline', 'take_down'])], 'note' => ['nullable', 'string', 'max:400']]);
        $t = MarketingTemplate::query()->where('owner', 'designer')->whereKey($template)->firstOrFail();
        $this->designers->review($t, $data['decision'], $data['note'] ?? null, $this->user($request));

        return back()->with('status', match ($data['decision']) {
            'publish' => "\"{$t->name}\" is in the library.",
            'decline' => "\"{$t->name}\" went back to the designer with your note.",
            default => "\"{$t->name}\" is taken down.",
        });
    }

    public function designer(Request $request, int $designer): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['approved', 'rejected', 'suspended'])], 'reason' => ['nullable', 'string', 'max:400']]);
        $d = TemplateDesigner::query()->findOrFail($designer);
        $this->designers->decide($d, $data['status'], $data['reason'] ?? null, $this->user($request));

        return back()->with('status', "{$d->business_name}: {$data['status']}.");
    }

    public function refund(Request $request, int $purchase): RedirectResponse
    {
        $this->library->refund(TemplatePurchase::query()->findOrFail($purchase), $this->user($request));

        return back()->with('status', 'Refunded. The designer\'s share was reversed and the template removed from the agency.');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
