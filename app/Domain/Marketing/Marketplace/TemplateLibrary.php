<?php

namespace App\Domain\Marketing\Marketplace;

use App\Domain\Agency\Models\Agency;
use App\Domain\Billing\Gst;
use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Brand\BrandKits;
use App\Domain\Marketing\Models\MarketingTemplate;
use App\Domain\Marketing\Models\TemplatePurchase;
use App\Domain\Marketing\Notifications\TemplateTaxInvoice;
use App\Domain\Marketing\Templates\Layout;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The template library (Sprint 12.3): SoldSolo's free designs and reviewed designer templates.
 * Free ones are added in a click; paid ones are bought once by card, GST included, with the
 * designer's share paid to their Stripe account at the time of sale.
 */
class TemplateLibrary
{
    public function __construct(private readonly StripeClient $stripe, private readonly AuditLogger $audit, private readonly BrandKits $kits) {}

    /**
     * Published library templates (not the built-ins), from designers who are still approved.
     *
     * @return Builder<MarketingTemplate>
     */
    public function published(): Builder
    {
        return MarketingTemplate::query()->where('status', 'published')->whereNull('key')
            ->where(fn (Builder $q) => $q->where('owner', 'soldly')
                ->orWhere(fn (Builder $q) => $q->where('owner', 'designer')->whereHas('designer', fn (Builder $d) => $d->where('status', 'approved'))));
    }

    /**
     * The library for an agency, with what it already has, ratings and installs.
     *
     * @param  array{kind?: string|null, style?: string|null, price?: string|null, new?: bool}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function browse(Agency $agency, array $filters = []): Collection
    {
        $installed = DB::table('agency_template_installs')->where('agency_id', $agency->id)->pluck('marketing_template_id')->map(fn ($id) => (int) $id)->all();
        $ratings = DB::table('template_reviews')->selectRaw('marketing_template_id, avg(rating) as avg, count(*) as n')->groupBy('marketing_template_id')->get()->keyBy('marketing_template_id');
        $installs = DB::table('agency_template_installs')->selectRaw('marketing_template_id, count(*) as n')->groupBy('marketing_template_id')->pluck('n', 'marketing_template_id');
        $mine = DB::table('template_reviews')->where('agency_id', $agency->id)->pluck('rating', 'marketing_template_id');

        $kind = $filters['kind'] ?? null;
        $style = $filters['style'] ?? null;

        /** @var Collection<int, array<string, mixed>> $out */
        $out = $this->published()->with('designer')
            ->when($kind !== null && $kind !== '', fn (Builder $q) => $q->where('kind', $kind))
            ->when($style !== null && $style !== '', fn (Builder $q) => $q->where('style', $style))
            ->when(($filters['price'] ?? null) === 'free', fn (Builder $q) => $q->where('price_cents', 0))
            ->when(($filters['price'] ?? null) === 'paid', fn (Builder $q) => $q->where('price_cents', '>', 0))
            ->when((bool) ($filters['new'] ?? false), fn (Builder $q) => $q->where('published_at', '>=', now()->subDays(30)))
            ->orderByDesc('published_at')->orderBy('id')->get()
            ->map(fn (MarketingTemplate $t) => [
                'id' => $t->id, 'kind' => $t->kind, 'kind_label' => Layout::spec($t->kind)['label'], 'name' => $t->name, 'description' => $t->description,
                'style' => $t->style, 'by' => $t->owner === 'soldly' ? Brand::name() : ($t->designer->business_name ?? 'Designer'),
                'price_cents' => $t->price_cents, 'installed' => in_array($t->id, $installed, true),
                'rating' => isset($ratings[$t->id]) ? round((float) $ratings[$t->id]->avg, 1) : null, 'ratings' => (int) ($ratings[$t->id]->n ?? 0),
                'installs' => (int) ($installs[$t->id] ?? 0), 'my_rating' => isset($mine[$t->id]) ? (int) $mine[$t->id] : null,
                'new' => $t->published_at !== null && $t->published_at->gte(now()->subDays(30)),
            ]);

        return $out;
    }

    public function find(int $id): MarketingTemplate
    {
        return $this->published()->whereKey($id)->firstOrFail();
    }

    /** Add a free template to the agency's templates. */
    public function add(Agency $agency, MarketingTemplate $template, User $by): void
    {
        if ($template->price_cents > 0) {
            throw ValidationException::withMessages(['template' => 'This template is paid. Buy it to add it.']);
        }
        $this->install($agency, $template, $by);
    }

    /**
     * Stripe Checkout for a paid template. The designer's share goes to their Express account
     * with the payment (a destination charge); SoldSolo keeps the rest as its fee.
     */
    public function checkoutUrl(Agency $agency, MarketingTemplate $template, User $by, string $successUrl, string $cancelUrl): string
    {
        if ($template->price_cents <= 0) {
            throw ValidationException::withMessages(['template' => 'This template is free. Add it instead.']);
        }
        if ($this->owns($agency, $template)) {
            throw ValidationException::withMessages(['template' => 'Your agency already has this template.']);
        }
        $designer = $template->designer;
        if ($designer === null || ! $designer->canSellPaid()) {
            throw ValidationException::withMessages(['template' => 'This template can\'t be bought right now. Please try again later.']);
        }
        $designerCents = intdiv($template->price_cents * $designer->share_percent, 100); // the designer's share of the price before GST
        $charge = Gst::add($template->price_cents); // templates are priced before GST (Sprint 38.5)
        $purchase = TemplatePurchase::query()->create([
            'agency_id' => $agency->id, 'marketing_template_id' => $template->id, 'template_designer_id' => $designer->id, 'user_id' => $by->id,
            'price_cents' => $charge, 'gst_cents' => Gst::on($template->price_cents),
            'designer_cents' => $designerCents,
        ]);
        $session = $this->stripe->post('/v1/checkout/sessions', [
            'mode' => 'payment',
            'currency' => 'aud',
            'customer_email' => $by->email,
            'client_reference_id' => 'template-purchase-'.$purchase->id,
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'aud', 'unit_amount' => $charge,
                'product_data' => ['name' => 'Template: '.$template->name, 'description' => Layout::spec($template->kind)['label'].' by '.$designer->business_name]]]],
            'payment_intent_data' => [
                'application_fee_amount' => $charge - $designerCents, // Soldly keeps the GST it reports
                'transfer_data' => ['destination' => $designer->stripe_account_id],
                'metadata' => ['template_purchase_id' => (string) $purchase->id],
            ],
            'metadata' => ['template_purchase_id' => (string) $purchase->id],
            'success_url' => $successUrl.(str_contains($successUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
        ], null, 'template-purchase-'.$purchase->id);
        $purchase->forceFill(['stripe_session_id' => (string) $session['id']])->save();
        $this->audit->log('template.checkout_started', $purchase, [], ['template' => $template->id], $by);

        return (string) $session['url'];
    }

    /** The agency came back from Stripe: check the session and finish the purchase. */
    public function completeCheckout(Agency $agency, string $sessionId): ?TemplatePurchase
    {
        $session = $this->stripe->get('/v1/checkout/sessions/'.rawurlencode($sessionId));
        $purchase = TemplatePurchase::query()->where('stripe_session_id', (string) ($session['id'] ?? ''))->where('agency_id', $agency->id)->first();
        if ($purchase === null || ($session['payment_status'] ?? null) !== 'paid') {
            return null;
        }

        return $this->paid($purchase, is_string($session['payment_intent'] ?? null) ? $session['payment_intent'] : null);
    }

    /**
     * Mark a purchase paid (from the return or the webhook; safe to call twice): add the
     * template and email the tax invoice.
     */
    public function paid(TemplatePurchase $purchase, ?string $paymentIntent): TemplatePurchase
    {
        $done = DB::transaction(function () use ($purchase, $paymentIntent): bool {
            $locked = TemplatePurchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                return false;
            }
            $locked->forceFill([
                'status' => 'paid', 'paid_at' => now(), 'stripe_payment_intent' => $paymentIntent ?? $locked->stripe_payment_intent,
                'invoice_number' => 'SLD-T'.str_pad((string) $locked->id, 6, '0', STR_PAD_LEFT),
            ])->save();

            return true;
        });
        $purchase->refresh();
        if ($done) {
            $agency = Agency::query()->findOrFail($purchase->agency_id);
            $this->install($agency, MarketingTemplate::query()->findOrFail($purchase->marketing_template_id), $purchase->user);
            $this->audit->log('template.purchased', $purchase, [], ['template' => $purchase->marketing_template_id, 'price' => $purchase->price_cents]);
            $purchase->user?->notify(new TemplateTaxInvoice($purchase));
        }

        return $purchase;
    }

    /**
     * SoldSolo refunds a purchase: the designer's transfer and SoldSolo's fee are both reversed, and
     * the template leaves the agency's templates.
     */
    public function refund(TemplatePurchase $purchase, User $by): void
    {
        if ($purchase->status !== 'paid') {
            throw ValidationException::withMessages(['purchase' => 'Only paid purchases can be refunded.']);
        }
        if ($purchase->stripe_payment_intent !== null) {
            $this->stripe->post('/v1/refunds', ['payment_intent' => $purchase->stripe_payment_intent, 'reverse_transfer' => 'true', 'refund_application_fee' => 'true'],
                null, 'template-refund-'.$purchase->id);
        }
        DB::transaction(function () use ($purchase): void {
            $purchase->forceFill(['status' => 'refunded', 'refunded_at' => now()])->save();
            DB::table('agency_template_installs')->where('agency_id', $purchase->agency_id)->where('marketing_template_id', $purchase->marketing_template_id)->delete();
            DB::table('agency_template_choices')->where('agency_id', $purchase->agency_id)->where('marketing_template_id', $purchase->marketing_template_id)->delete();
        });
        $this->audit->log('template.refunded', $purchase, [], [], $by);
        if (($agency = Agency::query()->find($purchase->agency_id)) !== null) {
            $this->kits->remake($agency);
        }
    }

    /** One rating per agency for a template it has. */
    public function rate(Agency $agency, MarketingTemplate $template, User $by, int $rating, ?string $comment): void
    {
        if (! $this->owns($agency, $template)) {
            throw ValidationException::withMessages(['rating' => 'Add the template before rating it.']);
        }
        DB::table('template_reviews')->updateOrInsert(['marketing_template_id' => $template->id, 'agency_id' => $agency->id], [
            'user_id' => $by->id, 'rating' => max(1, min(5, $rating)), 'comment' => $comment !== null && trim($comment) !== '' ? trim($comment) : null,
            'updated_at' => now(), 'created_at' => now(),
        ]);
    }

    public function owns(Agency $agency, MarketingTemplate $template): bool
    {
        return DB::table('agency_template_installs')->where('agency_id', $agency->id)->where('marketing_template_id', $template->id)->exists();
    }

    private function install(Agency $agency, MarketingTemplate $template, ?User $by): void
    {
        DB::table('agency_template_installs')->insertOrIgnore([
            'agency_id' => $agency->id, 'marketing_template_id' => $template->id, 'installed_by' => $by?->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
