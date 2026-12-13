<?php

namespace App\Domain\Marketing\Marketplace;

use App\Domain\Billing\Stripe\StripeClient;
use App\Domain\Marketing\Models\MarketingTemplate;
use App\Domain\Marketing\Models\TemplateDesigner;
use App\Domain\Marketing\Notifications\DesignerNews;
use App\Domain\Marketing\Templates\Layout;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Designers in the template marketplace (Sprint 12.3): applying, SoldSolo's decision, Stripe
 * Connect (Express) for payouts, and their templates from draft to review.
 */
class TemplateDesigners
{
    /** Kinds designers can sell (the listing email needs a real listing to preview, so it stays SoldSolo's). */
    public const KINDS = ['brochure', 'window_card', 'sign', 'social', 'postcard', 'dl_flyer'];

    /** Prices in whole dollars, GST included. */
    public const MAX_PRICE = 500;

    public function __construct(private readonly StripeClient $stripe, private readonly AuditLogger $audit) {}

    /**
     * @return array<string, mixed>
     */
    public static function applyRules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:120'],
            'abn' => ['nullable', 'regex:/^[0-9 ]{11,14}$/'],
            'website' => ['nullable', 'url:https', 'max:300'],
            'about' => ['required', 'string', 'min:20', 'max:2000'],
            'agree' => ['accepted'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function templateRules(): array
    {
        return [
            'kind' => ['required', Rule::in(self::KINDS)],
            'name' => ['required', 'string', 'max:80'],
            'description' => ['required', 'string', 'max:300'],
            'style' => ['nullable', 'string', 'max:40'],
            'price' => ['required', 'integer', 'min:0', 'max:'.self::MAX_PRICE],
        ];
    }

    public function for(User $user): ?TemplateDesigner
    {
        return TemplateDesigner::query()->where('user_id', $user->id)->first();
    }

    /**
     * @param  array<string, mixed>  $data  validated with applyRules()
     */
    public function apply(User $user, array $data): TemplateDesigner
    {
        $existing = $this->for($user);
        if ($existing !== null && $existing->status !== 'rejected') {
            throw ValidationException::withMessages(['business_name' => 'You have already applied.']);
        }
        $designer = TemplateDesigner::query()->updateOrCreate(['user_id' => $user->id], [
            'business_name' => trim((string) $data['business_name']),
            'abn' => isset($data['abn']) ? str_replace(' ', '', (string) $data['abn']) : null,
            'website' => $data['website'] ?? null,
            'about' => trim((string) $data['about']),
            'status' => 'applied', 'reason' => null, 'decided_at' => null, 'decided_by' => null,
        ]);
        $this->audit->log('designer.applied', $designer, [], [], $user);

        return $designer;
    }

    /** SoldSolo approves, declines or suspends a designer. Suspended designers' templates leave the library. */
    public function decide(TemplateDesigner $designer, string $status, ?string $reason, User $by): void
    {
        if (! in_array($status, ['approved', 'rejected', 'suspended'], true)) {
            throw ValidationException::withMessages(['status' => 'Choose approve, decline or suspend.']);
        }
        if ($status !== 'approved' && ($reason === null || trim($reason) === '')) {
            throw ValidationException::withMessages(['reason' => 'Say why, so the designer knows.']);
        }
        $before = $designer->status;
        $designer->forceFill(['status' => $status, 'reason' => $reason, 'decided_by' => $by->id, 'decided_at' => now()])->save();
        $this->audit->log('designer.'.$status, $designer, ['status' => $before], ['reason' => $reason], $by);
        $designer->user?->notify(new DesignerNews(match ($status) {
            'approved' => 'You can now sell templates on '.Brand::name(),
            'rejected' => 'Your '.Brand::name().' designer application',
            default => 'Your '.Brand::name().' designer account is suspended',
        }, self::lines(
            match ($status) {
                'approved' => 'Your application is approved. Start a template, check it on the sample brands and send it for review.',
                'rejected' => 'Your application wasn\'t approved this time.',
                default => 'Your templates have left the library. Agencies that already have them can keep using them.',
            },
            $reason !== null ? 'Note from '.Brand::name().': '.$reason : null,
        )));
    }

    /** Stripe's hosted onboarding for the designer's Express account, creating it first if needed. */
    public function onboardingUrl(TemplateDesigner $designer, string $returnUrl, string $refreshUrl): string
    {
        if ($designer->status !== 'approved') {
            throw ValidationException::withMessages(['stripe' => 'Set up payouts once '.Brand::name().' has approved your application.']);
        }
        if ($designer->stripe_account_id === null) {
            $user = $designer->user;
            $account = $this->stripe->post('/v1/accounts', [
                'type' => 'express',
                'email' => $user->email ?? null,
                'business_profile' => ['name' => $designer->business_name, 'url' => $designer->website, 'product_description' => 'Real estate marketing templates sold on '.Brand::name()],
                'capabilities' => ['transfers' => ['requested' => 'true']],
                'metadata' => ['template_designer_id' => (string) $designer->id],
            ], idempotencyKey: 'soldly-designer-'.$designer->id);
            $designer->forceFill(['stripe_account_id' => (string) $account['id'], 'stripe_status' => 'pending'])->save();
            $this->audit->log('designer.stripe_account_created', $designer, [], ['account' => $designer->stripe_account_id], $user);
        }
        $link = $this->stripe->post('/v1/account_links', [
            'account' => $designer->stripe_account_id, 'type' => 'account_onboarding', 'return_url' => $returnUrl, 'refresh_url' => $refreshUrl,
        ]);

        return (string) $link['url'];
    }

    /**
     * Mirror a Stripe account object (account.updated, or a refresh on return).
     *
     * @param  array<string, mixed>  $object
     */
    public function sync(array $object): void
    {
        $designer = TemplateDesigner::query()->where('stripe_account_id', $object['id'] ?? '')->first();
        if ($designer === null) {
            return;
        }
        $payouts = (bool) ($object['payouts_enabled'] ?? false);
        $details = (bool) ($object['details_submitted'] ?? false);
        $transfers = ($object['capabilities']['transfers'] ?? null) === 'active';
        $designer->forceFill([
            'payouts_enabled' => $payouts,
            'stripe_status' => $payouts && $transfers ? 'active' : ($details ? 'restricted' : 'pending'),
        ])->save();
    }

    public function refresh(TemplateDesigner $designer): void
    {
        if ($designer->stripe_account_id !== null) {
            $this->sync($this->stripe->get('/v1/accounts/'.$designer->stripe_account_id));
        }
    }

    /**
     * A new template, starting from the built-in layout for its kind.
     *
     * @param  array<string, mixed>  $data  validated with templateRules()
     */
    public function create(TemplateDesigner $designer, array $data): MarketingTemplate
    {
        $this->assertApproved($designer);
        $template = MarketingTemplate::query()->create([
            'owner' => 'designer', 'designer_id' => $designer->id, 'kind' => $data['kind'], 'name' => trim((string) $data['name']),
            'description' => trim((string) $data['description']), 'style' => $data['style'] ?? null,
            'layout' => Layout::defaults((string) $data['kind'])->toArray(), 'status' => 'draft', 'price_cents' => (int) $data['price'] * 100,
        ]);
        $this->audit->log('designer.template_created', $template, [], [], $designer->user);

        return $template;
    }

    /**
     * Save a draft (or a declined template, which goes back to draft).
     *
     * @param  array<string, mixed>  $layout
     *
     * @throws ValidationException
     */
    public function save(MarketingTemplate $template, string $name, array $layout, ?int $price, ?string $description): MarketingTemplate
    {
        $this->assertEditable($template);
        $template->forceFill([
            'name' => trim($name),
            'layout' => Layout::fromArray($template->kind, $layout, strict: true)->toArray(),
            'price_cents' => $price !== null ? max(0, min(self::MAX_PRICE, $price)) * 100 : $template->price_cents,
            'description' => $description !== null ? trim($description) : $template->description,
            'status' => 'draft',
        ])->save();

        return $template;
    }

    /** Send a draft to SoldSolo for review. Paid templates need payouts set up first. */
    public function submit(MarketingTemplate $template): void
    {
        $this->assertEditable($template);
        $designer = $template->designer;
        if ($designer === null || $designer->status !== 'approved') {
            throw ValidationException::withMessages(['designer' => 'Your designer account isn\'t approved.']);
        }
        if ($template->price_cents > 0 && ! $designer->canSellPaid()) {
            throw ValidationException::withMessages(['price' => 'Set up payouts with Stripe before submitting a paid template, or make it free.']);
        }
        $template->forceFill(['status' => 'in_review', 'submitted_at' => now(), 'review_note' => null])->save();
        $this->audit->log('designer.template_submitted', $template, [], [], $designer->user);
    }

    /**
     * SoldSolo's review: publish, decline with a note, or take down a published template (it leaves
     * the library and agencies' choices, so pieces go back to their other templates).
     */
    public function review(MarketingTemplate $template, string $decision, ?string $note, User $by): void
    {
        abort_unless($template->owner === 'designer', 404);
        if ($decision !== 'publish' && ($note === null || trim($note) === '')) {
            throw ValidationException::withMessages(['note' => 'Add a note for the designer.']);
        }
        if ($decision === 'publish') {
            $template->forceFill(['status' => 'published', 'published_at' => $template->published_at ?? now(), 'review_note' => $note])->save();
        } elseif ($decision === 'decline') {
            $template->forceFill(['status' => 'rejected', 'review_note' => $note])->save();
        } elseif ($decision === 'take_down') {
            DB::transaction(function () use ($template, $note): void {
                DB::table('agency_template_choices')->where('marketing_template_id', $template->id)->delete();
                DB::table('listing_template_choices')->where('marketing_template_id', $template->id)->delete();
                $template->forceFill(['status' => 'removed', 'review_note' => $note])->save();
            });
        } else {
            throw ValidationException::withMessages(['decision' => 'Choose publish, decline or take down.']);
        }
        $this->audit->log('template.'.$decision, $template, [], ['note' => $note], $by);
        $template->designer?->user?->notify(new DesignerNews(match ($decision) {
            'publish' => "\"{$template->name}\" is in the ".Brand::name().' library',
            'decline' => "\"{$template->name}\" needs changes",
            default => "\"{$template->name}\" was taken down",
        }, self::lines(
            match ($decision) {
                'publish' => 'Agencies can now find it in their library.',
                'decline' => 'Make the changes below and send it for review again.',
                default => 'It has left the library and agencies\' choices.',
            },
            $note !== null ? 'Note from '.Brand::name().': '.$note : null,
        )));
    }

    /**
     * @return list<string>
     */
    private static function lines(string $first, ?string $note): array
    {
        return $note !== null ? [$first, $note] : [$first];
    }

    private function assertApproved(?TemplateDesigner $designer): void
    {
        if ($designer === null || $designer->status !== 'approved') {
            throw ValidationException::withMessages(['designer' => 'Your designer account isn\'t approved.']);
        }
    }

    private function assertEditable(MarketingTemplate $template): void
    {
        if (! in_array($template->status, ['draft', 'rejected'], true)) {
            throw ValidationException::withMessages(['template' => 'Published templates and templates in review can\'t be changed. Make a copy to start a new version.']);
        }
    }
}
