<?php

namespace App\Domain\Marketing\Templates;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Subscriptions\PlanLimits;
use App\Domain\Brand\BrandKits;
use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Jobs\RegenerateMarketingAssets;
use App\Domain\Marketing\Models\MarketingTemplate;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Which template each piece uses (Sprint 12.2), and agencies' own templates.
 *
 * A listing's piece uses, in order: the listing's own choice (when the agency lets agents
 * switch), its office's choice (Network plan, unless head office locked it), the agency's choice
 * for that moment, the agency's choice for any moment, then Soldly's built-in default.
 */
class Templates
{
    /** Kinds whose choice can differ by moment. */
    public const BY_MOMENT = ['social', 'postcard', 'dl_flyer', 'email'];

    /** Moments a choice can be made for. */
    public const MOMENTS = ['just_listed', 'price_update', 'under_offer', 'sold'];

    /** Plans with the template editor (Pro already promises "brand templates"). */
    public const EDITOR_PLANS = ['pro', 'network'];

    public function __construct(private readonly BrandKits $kits, private readonly AuditLogger $audit, private readonly PlanLimits $plans) {}

    public function editorAllowed(Agency $agency): bool
    {
        return $this->plans->onPlan($agency, self::EDITOR_PLANS);
    }

    public function builtIn(string $kind, ?string $preset = null): MarketingTemplate
    {
        $preset ??= (string) array_key_first(Layout::spec($kind)['presets']);

        return MarketingTemplate::query()->where('key', "{$kind}.{$preset}")->first()
            ?? MarketingTemplate::query()->where('owner', 'soldly')->where('kind', $kind)->whereNotNull('key')->orderBy('id')->firstOrFail();
    }

    /**
     * Templates an agency can use: Soldly's published ones, its own, and (Sprint 12.3) the ones
     * it has added from the library.
     *
     * @return Builder<MarketingTemplate>
     */
    public function available(Agency $agency): Builder
    {
        return MarketingTemplate::query()->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->where('owner', 'soldly')->where('status', 'published')->where('price_cents', 0))
            ->orWhere(fn (Builder $q) => $q->where('owner', 'agency')->where('agency_id', $agency->id)->where('status', '!=', 'removed'))
            ->orWhereIn('id', DB::table('agency_template_installs')->where('agency_id', $agency->id)->select('marketing_template_id')));
    }

    public function usable(Agency $agency, int $templateId): MarketingTemplate
    {
        return $this->available($agency)->whereKey($templateId)->firstOrFail();
    }

    /** The template a listing's piece uses for a moment. */
    public function resolve(Listing $listing, string $kind, string $moment = 'any'): MarketingTemplate
    {
        if ($listing->agency_id === null) {
            return $this->houseDefault($kind);
        }
        $agency = Agency::query()->find($listing->agency_id);
        if ($agency === null) {
            return $this->houseDefault($kind);
        }

        if ($this->kits->agencyKit($agency)->templates_per_listing) {
            $own = DB::table('listing_template_choices')->where('listing_id', $listing->id)->where('kind', $kind)->value('marketing_template_id');
            if ($own !== null && ($t = $this->available($agency)->whereKey((int) $own)->first()) !== null) {
                return $t;
            }
        }

        return $this->forAgency($agency, $listing->office_id, $kind, $moment);
    }

    /** The agency's (or office's) template for a kind and moment. */
    public function forAgency(Agency $agency, ?int $officeId, string $kind, string $moment = 'any'): MarketingTemplate
    {
        $moments = in_array($kind, self::BY_MOMENT, true) && $moment !== 'any' ? [$moment, 'any'] : ['any'];
        $choices = DB::table('agency_template_choices')->where('agency_id', $agency->id)->where('kind', $kind)->whereIn('moment', $moments)->get();

        $pick = function (?int $office) use ($choices, $moments): ?int {
            foreach ($moments as $m) {
                $row = $choices->first(fn ($c) => $c->moment === $m && ($office === null ? $c->office_id === null : (int) $c->office_id === $office));
                if ($row !== null) {
                    return (int) $row->marketing_template_id;
                }
            }

            return null;
        };
        $agencyChoice = $pick(null);
        $lockedByAgency = $choices->contains(fn ($c) => $c->office_id === null && (bool) $c->locked);
        $id = null;
        if ($officeId !== null && ! $lockedByAgency && $this->kits->officesAllowed($agency)) {
            $id = $pick($officeId);
        }
        $id ??= $agencyChoice;
        if ($id !== null && ($t = $this->available($agency)->whereKey($id)->first()) !== null) {
            return $t;
        }

        if ($kind === 'brochure') {
            $layout = Storefront::query()->where('agency_id', $agency->id)->value('brochure_layout');

            return $this->builtIn('brochure', is_string($layout) ? $layout : null);
        }

        return $this->builtIn($kind);
    }

    /** Private sellers' pieces use the built-ins, with Soldly's storefront brochure layout. */
    public function houseDefault(string $kind): MarketingTemplate
    {
        if ($kind === 'brochure') {
            $layout = Storefront::query()->where('is_house', true)->value('brochure_layout');

            return $this->builtIn('brochure', is_string($layout) ? $layout : null);
        }

        return $this->builtIn($kind);
    }

    /** A hash of every template the listing's pieces use, so a template change remakes them. */
    public function version(Listing $listing): string
    {
        $parts = [];
        foreach (array_keys(Layout::KINDS) as $kind) {
            foreach (in_array($kind, self::BY_MOMENT, true) ? self::MOMENTS : ['any'] as $moment) {
                $t = $this->resolve($listing, $kind, $moment);
                $parts[] = $t->id.':'.$t->version.':'.md5((string) json_encode($t->layout));
            }
        }

        return md5(implode('|', $parts));
    }

    /** Copy a template into the agency's own, to change it in the editor. */
    public function copy(Agency $agency, MarketingTemplate $source, User $by): MarketingTemplate
    {
        $copy = MarketingTemplate::query()->create([
            'owner' => 'agency', 'agency_id' => $agency->id, 'parent_id' => $source->id, 'kind' => $source->kind,
            'name' => mb_substr('My '.lcfirst($source->name), 0, 80), 'style' => $source->style,
            'layout' => $source->options()->toArray(), 'status' => 'published', 'updated_by' => $by->id,
        ]);
        $this->audit->log('template.copied', $copy, [], ['from' => $source->id], $by);

        return $copy;
    }

    /**
     * Save an agency template's name and layout. Group templates locked by head office can only
     * be changed by the agency's principals (offices pick, they don't edit).
     *
     * @param  array<string, mixed>  $layout
     *
     * @throws ValidationException
     */
    public function update(MarketingTemplate $template, string $name, array $layout, bool $locked, User $by): MarketingTemplate
    {
        abort_unless($template->owner === 'agency', 404);
        $options = Layout::fromArray($template->kind, $layout, strict: true);
        $template->forceFill([
            'name' => trim($name),
            'layout' => $options->toArray(),
            'locked' => $locked,
            'version' => $template->version + 1,
            'updated_by' => $by->id,
        ])->save();
        $this->audit->log('template.updated', $template, [], ['version' => $template->version], $by);
        $this->remakeUsing($template);

        return $template;
    }

    /**
     * The agency's (or an office's) default for a kind and moment.
     *
     * @throws ValidationException
     */
    public function choose(Agency $agency, ?int $officeId, string $kind, string $moment, MarketingTemplate $template, bool $locked, User $by): void
    {
        if ($template->kind !== $kind) {
            throw ValidationException::withMessages(['template' => 'That template is for a different kind of piece.']);
        }
        $moment = in_array($kind, self::BY_MOMENT, true) && in_array($moment, self::MOMENTS, true) ? $moment : 'any';
        if ($officeId !== null) {
            if (! $this->kits->officesAllowed($agency)) {
                throw ValidationException::withMessages(['office' => 'Office templates are part of the Network plan.']);
            }
            $lockedByAgency = DB::table('agency_template_choices')->where('agency_id', $agency->id)->whereNull('office_id')->where('kind', $kind)->where('locked', true)->exists();
            if ($lockedByAgency) {
                throw ValidationException::withMessages(['template' => 'Head office has set this template for every office.']);
            }
            $locked = false;
        }
        $match = ['agency_id' => $agency->id, 'office_id' => $officeId, 'kind' => $kind, 'moment' => $moment];
        $existing = DB::table('agency_template_choices')->where('agency_id', $agency->id)->where('kind', $kind)->where('moment', $moment)
            ->where(fn ($q) => $officeId === null ? $q->whereNull('office_id') : $q->where('office_id', $officeId))->first();
        if ($existing !== null) {
            DB::table('agency_template_choices')->where('id', $existing->id)->update(['marketing_template_id' => $template->id, 'locked' => $locked, 'updated_at' => now()]);
        } else {
            DB::table('agency_template_choices')->insert([...$match, 'marketing_template_id' => $template->id, 'locked' => $locked, 'created_at' => now(), 'updated_at' => now()]);
        }
        if ($kind === 'brochure' && $officeId === null && $template->isBuiltIn()) {
            // Keep the storefront's brochure layout in step: sellers' default and older code read it.
            Storefront::query()->where('agency_id', $agency->id)->update(['brochure_layout' => $template->options()->preset]);
        }
        $this->audit->log('template.chosen', $agency, [], ['kind' => $kind, 'moment' => $moment, 'template' => $template->id, 'office_id' => $officeId], $by);
        $this->kits->remake($agency, $officeId);
    }

    /**
     * A listing's own template for a kind, or null to follow the agency.
     *
     * @throws ValidationException
     */
    public function chooseForListing(Listing $listing, string $kind, ?MarketingTemplate $template, User $by): void
    {
        $agency = Agency::query()->findOrFail($listing->agency_id);
        if (! $this->kits->agencyKit($agency)->templates_per_listing) {
            throw ValidationException::withMessages(['template' => 'Your agency uses the same templates for every listing.']);
        }
        if ($template === null) {
            DB::table('listing_template_choices')->where('listing_id', $listing->id)->where('kind', $kind)->delete();
        } else {
            if ($template->kind !== $kind) {
                throw ValidationException::withMessages(['template' => 'That template is for a different kind of piece.']);
            }
            DB::table('listing_template_choices')->updateOrInsert(['listing_id' => $listing->id, 'kind' => $kind], ['marketing_template_id' => $template->id, 'updated_at' => now(), 'created_at' => now()]);
        }
        $this->audit->log('template.listing_chosen', $listing, [], ['kind' => $kind, 'template' => $template?->id], $by);
        RegenerateMarketingAssets::dispatch($listing->id);
    }

    /** Remake the pieces of live listings that may use this template. */
    private function remakeUsing(MarketingTemplate $template): void
    {
        if ($template->agency_id !== null && ($agency = Agency::query()->find($template->agency_id)) !== null) {
            $this->kits->remake($agency);
        }
    }
}
