<?php

namespace App\Domain\Brand;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agency\Models\Office;
use App\Domain\Agency\Subscriptions\PlanLimits;
use App\Domain\Brand\Models\BrandKit;
use App\Domain\Listing\Media\ImageProcessor;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Jobs\RegenerateMarketingAssets;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Outbox\Outbox;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Brand kits: the agency's kit, office kits that change only the unlocked parts (Network plan),
 * and the resolved brand every piece, page and email uses.
 *
 * The agency kit's logo and primary colour are written through to the storefront, so the
 * storefront and everything built before kits keep working unchanged.
 */
class BrandKits
{
    /** Parts of the kit a head office can lock for its offices. */
    public const LOCKABLE = ['logos', 'colours', 'fonts', 'legal', 'voice'];

    /** Plans with office kits and locks. */
    public const OFFICE_PLANS = ['network'];

    public function __construct(
        private readonly ImageProcessor $images,
        private readonly AuditLogger $audit,
        private readonly Outbox $outbox,
        private readonly PlanLimits $plans,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public static function rules(bool $office): array
    {
        $image = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=64,min_height=64,max_width=4000,max_height=4000'];
        $colour = ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'];

        return [
            'logo' => $image,
            'logo_reversed' => $image,
            'icon' => $image,
            'remove' => ['array'],
            'remove.*' => [Rule::in(['logo', 'logo_reversed', 'icon', 'hero'])],
            'colours.primary' => $office ? $colour : ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'colours.secondary' => $colour,
            'colours.accent' => $colour,
            'heading_font' => ['nullable', Rule::in(array_keys(Fonts::LIST))],
            'body_font' => ['nullable', Rule::in(array_keys(Fonts::LIST))],
            'licensee_name' => ['nullable', 'string', 'max:160'],
            'licence_number' => ['nullable', 'string', 'max:64'],
            'abn' => ['nullable', 'regex:/^[0-9 ]{11,14}$/'],
            'disclaimer' => ['nullable', 'string', 'max:400'],
            'tone' => ['nullable', 'string', 'max:160'],
            'avoid_words' => ['nullable', 'string', 'max:300'],
            'tagline' => ['nullable', 'string', 'max:140'],
            'hero' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:20480', 'dimensions:min_width=1200,min_height=600'],
            'locked' => ['array'],
            'locked.*' => [Rule::in(self::LOCKABLE)],
            'approve_headshots' => ['boolean'],
        ];
    }

    /** Office kits and locks are part of the Network plan (agencies set up by SoldSolo aren't limited). */
    public function officesAllowed(Agency $agency): bool
    {
        return $this->plans->onPlan($agency, self::OFFICE_PLANS);
    }

    public function agencyKit(Agency $agency): BrandKit
    {
        $kit = BrandKit::query()->where('agency_id', $agency->id)->whereNull('office_id')->first();
        if ($kit === null) {
            $storefront = Storefront::query()->where('agency_id', $agency->id)->first();
            $kit = BrandKit::query()->create([
                'agency_id' => $agency->id,
                'logo_path' => $storefront?->logo_path,
                'colours' => ['primary' => $storefront->primary_color ?? '#1F5C4A'],
            ]);
        }

        return $kit;
    }

    public function officeKit(Agency $agency, Office $office): BrandKit
    {
        abort_unless($office->agency_id === $agency->id, 404);

        return BrandKit::query()->firstOrCreate(['agency_id' => $agency->id, 'office_id' => $office->id]);
    }

    /** The brand for an agency (and one of its offices), or SoldSolo's house brand. */
    public function resolve(?Agency $agency, ?int $officeId = null): Brand
    {
        if ($agency === null) {
            return $this->house();
        }
        $kit = $this->agencyKit($agency);
        $storefront = Storefront::query()->where('agency_id', $agency->id)->first();
        $office = null;
        if ($officeId !== null && $this->officesAllowed($agency)) {
            $office = BrandKit::query()->where('agency_id', $agency->id)->where('office_id', $officeId)->first();
        }
        $locked = $kit->locked ?? [];
        $pick = function (string $group, ?string $officeValue, ?string $agencyValue) use ($office, $locked): ?string {
            return $office !== null && ! in_array($group, $locked, true) && $officeValue !== null && $officeValue !== '' ? $officeValue : $agencyValue;
        };
        $colours = $kit->colours ?? [];
        $officeColours = $office->colours ?? [];
        $licence = $pick('legal', $office?->licence_number, $kit->licence_number ?? $agency->licence_number);

        return new Brand(
            name: $storefront->name ?? $agency->name,
            primary: (string) $pick('colours', $officeColours['primary'] ?? null, $colours['primary'] ?? $storefront->primary_color ?? '#1F5C4A'),
            secondary: $pick('colours', $officeColours['secondary'] ?? null, $colours['secondary'] ?? null),
            accent: $pick('colours', $officeColours['accent'] ?? null, $colours['accent'] ?? null),
            logoPath: $pick('logos', $office?->logo_path, $kit->logo_path ?? $storefront?->logo_path),
            logoReversedPath: $pick('logos', $office?->logo_reversed_path, $kit->logo_reversed_path),
            iconPath: $pick('logos', $office?->icon_path, $kit->icon_path),
            headingFont: Fonts::valid($pick('fonts', $office?->heading_font, $kit->heading_font)),
            bodyFont: Fonts::valid($pick('fonts', $office?->body_font, $kit->body_font)),
            licensee: $pick('legal', $office?->licensee_name, $kit->licensee_name ?? $agency->legal_name ?? $agency->name),
            licence: $licence !== null ? 'Licence '.$licence.($agency->licence_state !== null ? ' ('.$agency->licence_state.')' : '') : null,
            abn: $pick('legal', $office?->abn, $kit->abn ?? $agency->abn),
            disclaimer: $pick('legal', $office?->disclaimer, $kit->disclaimer),
            tone: $pick('voice', $office?->tone, $kit->tone),
            avoid: $pick('voice', $office?->avoid_words, $kit->avoid_words),
            tagline: $office->tagline ?? $storefront?->tagline,
            heroPath: $office->hero_path ?? $storefront?->hero_path,
            version: md5($kit->id.':'.$kit->updated_at?->timestamp.':'.($office !== null ? $office->id.':'.$office->updated_at?->timestamp : '')),
        );
    }

    public function forListing(Listing $listing): Brand
    {
        $agency = $listing->agency_id !== null ? Agency::query()->find($listing->agency_id) : null;

        return $this->resolve($agency, $listing->office_id);
    }

    /** SoldSolo's own storefront brand, used for private sellers. */
    public function house(): Brand
    {
        $house = Storefront::query()->where('is_house', true)->first();

        return new Brand(
            name: $house->name ?? \App\Support\Brand::name(),
            primary: $house->primary_color ?? '#1F5C4A',
            logoPath: $house?->logo_path,
            tagline: $house?->tagline,
            heroPath: $house?->hero_path,
            version: $house !== null ? md5($house->id.':'.$house->updated_at?->timestamp) : null,
        );
    }

    /**
     * Save a kit. Office kits change only what isn't locked; the agency kit's logo and primary
     * colour go to the storefront too. Live listings' pieces are remade.
     *
     * @param  array<string, mixed>  $data  validated with rules()
     * @param  array<string, UploadedFile|null>  $files  logo, logo_reversed, icon, hero
     *
     * @throws ValidationException
     */
    public function update(BrandKit $kit, array $data, array $files, User $by): BrandKit
    {
        $agency = Agency::query()->findOrFail($kit->agency_id);
        $isOffice = $kit->office_id !== null;
        if ($isOffice && ! $this->officesAllowed($agency)) {
            throw ValidationException::withMessages(['office' => 'Office brand kits are part of the Network plan.']);
        }
        $locked = $isOffice ? ($this->agencyKit($agency)->locked ?? []) : [];
        $open = fn (string $group): bool => ! in_array($group, $locked, true);

        $attributes = [];
        $replaced = [];
        $remove = (array) ($data['remove'] ?? []);
        if ($open('logos')) {
            foreach (['logo' => 'logo_path', 'logo_reversed' => 'logo_reversed_path', 'icon' => 'icon_path'] as $field => $column) {
                $file = $files[$field] ?? null;
                if ($file !== null) {
                    if ($field === 'icon') {
                        [$w, $h] = getimagesize((string) $file->getRealPath()) ?: [1, 2];
                        if ($h === 0 || abs($w / $h - 1) > 0.1) {
                            throw ValidationException::withMessages(['icon' => 'The icon needs to be square.']);
                        }
                    }
                    $attributes[$column] = $file->store('brand/'.$agency->id, 'public') ?: null;
                    $replaced[] = $kit->{$column};
                } elseif (in_array($field, $remove, true)) {
                    $attributes[$column] = null;
                    $replaced[] = $kit->{$column};
                }
            }
        }
        if ($open('colours')) {
            $colours = array_filter(array_map(fn ($c) => is_string($c) && $c !== '' ? strtoupper($c) : null, (array) ($data['colours'] ?? [])));
            $attributes['colours'] = array_intersect_key($colours, array_flip(['primary', 'secondary', 'accent'])) ?: null;
        }
        if ($open('fonts')) {
            $attributes['heading_font'] = $data['heading_font'] ?? null;
            $attributes['body_font'] = $data['body_font'] ?? null;
        }
        if ($open('legal')) {
            foreach (['licensee_name', 'licence_number', 'disclaimer'] as $field) {
                $attributes[$field] = self::clean($data[$field] ?? null);
            }
            $abn = self::clean($data['abn'] ?? null);
            $attributes['abn'] = $abn !== null ? trim(chunk_split(str_replace(' ', '', $abn), 3, ' ')) : null;
        }
        if ($open('voice')) {
            $attributes['tone'] = self::clean($data['tone'] ?? null);
            $attributes['avoid_words'] = self::clean($data['avoid_words'] ?? null);
        }
        if ($isOffice) {
            $attributes['tagline'] = self::clean($data['tagline'] ?? null);
            $hero = $files['hero'] ?? null;
            if ($hero !== null) {
                try {
                    $processed = $this->images->process((string) file_get_contents((string) $hero->getRealPath()), false);
                } catch (InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['hero' => $e->getMessage()]);
                }
                $path = 'brand/'.$agency->id.'/hero-'.Str::lower(Str::random(10)).'.jpg';
                Storage::disk('public')->put($path, $processed['variants']['original']);
                $attributes['hero_path'] = $path;
                $replaced[] = $kit->hero_path;
            } elseif (in_array('hero', $remove, true)) {
                $attributes['hero_path'] = null;
                $replaced[] = $kit->hero_path;
            }
        } else {
            $attributes['locked'] = $this->officesAllowed($agency) ? array_values(array_intersect(self::LOCKABLE, (array) ($data['locked'] ?? []))) : null;
            $attributes['approve_headshots'] = (bool) ($data['approve_headshots'] ?? false);
        }
        $attributes['updated_by'] = $by->id;

        DB::transaction(function () use ($kit, $attributes, $isOffice, $agency): void {
            $kit->forceFill($attributes)->save();
            if (! $isOffice) {
                // The storefront keeps the logo and primary colour, so everything already built on it follows.
                $storefront = ['updated_at' => now()];
                if (array_key_exists('logo_path', $attributes)) {
                    $storefront['logo_path'] = $attributes['logo_path'];
                }
                if (isset($attributes['colours']['primary'])) {
                    $storefront['primary_color'] = $attributes['colours']['primary'];
                }
                Storefront::query()->where('agency_id', $agency->id)->update($storefront);
            }
        });
        foreach (array_filter($replaced) as $old) {
            if (! $this->stillUsed((string) $old)) {
                Storage::disk('public')->delete((string) $old);
            }
        }

        $this->audit->log('brand.updated', $kit, [], ['fields' => array_keys($attributes), 'office_id' => $kit->office_id], $by);
        $this->outbox->record('agency', $agency->id, 'brand.updated', ['office_id' => $kit->office_id], $agency->id);
        $this->remake($agency, $kit->office_id);

        return $kit->refresh();
    }

    /** The storefront editor changed the logo or colour: keep the agency kit the same. */
    public function syncFromStorefront(Storefront $storefront): void
    {
        if ($storefront->agency_id === null) {
            return;
        }
        $agency = Agency::query()->find($storefront->agency_id);
        if ($agency === null) {
            return;
        }
        $kit = $this->agencyKit($agency);
        $colours = $kit->colours ?? [];
        $colours['primary'] = $storefront->primary_color;
        $kit->forceFill(['logo_path' => $storefront->logo_path, 'colours' => $colours])->save();
    }

    /** Remake the pieces of the agency's (or the office's) live listings. */
    public function remake(Agency $agency, ?int $officeId = null): void
    {
        $query = Listing::acrossAgencies()->where('agency_id', $agency->id)
            ->whereIn('status', array_map(fn ($s) => $s->value, PublicListings::VISIBLE));
        if ($officeId !== null) {
            $query->where('office_id', $officeId);
        }
        foreach ($query->pluck('id') as $id) {
            RegenerateMarketingAssets::dispatch((int) $id);
        }
    }

    /**
     * For the editor: the kit's saved values and which parts are locked for this office.
     *
     * @return array<string, mixed>
     */
    public function present(BrandKit $kit): array
    {
        $agencyKit = $kit->office_id !== null ? BrandKit::query()->where('agency_id', $kit->agency_id)->whereNull('office_id')->first() : $kit;
        $url = fn (?string $path): ?string => $path !== null ? Storage::disk('public')->url($path) : null;

        return [
            'id' => $kit->id,
            'office_id' => $kit->office_id,
            'logo_url' => $url($kit->logo_path),
            'logo_reversed_url' => $url($kit->logo_reversed_path),
            'icon_url' => $url($kit->icon_path),
            'hero_url' => $url($kit->hero_path),
            'colours' => ['primary' => $kit->colours['primary'] ?? null, 'secondary' => $kit->colours['secondary'] ?? null, 'accent' => $kit->colours['accent'] ?? null],
            'heading_font' => $kit->heading_font,
            'body_font' => $kit->body_font,
            'licensee_name' => $kit->licensee_name,
            'licence_number' => $kit->licence_number,
            'abn' => $kit->abn,
            'disclaimer' => $kit->disclaimer,
            'tone' => $kit->tone,
            'avoid_words' => $kit->avoid_words,
            'tagline' => $kit->tagline,
            'locked' => $kit->office_id !== null ? ($agencyKit->locked ?? []) : ($kit->locked ?? []),
            'approve_headshots' => $agencyKit->approve_headshots ?? false,
        ];
    }

    private function stillUsed(string $path): bool
    {
        return BrandKit::query()->where(fn ($q) => $q->where('logo_path', $path)->orWhere('logo_reversed_path', $path)->orWhere('icon_path', $path)->orWhere('hero_path', $path))->exists()
            || Storefront::query()->where('logo_path', $path)->exists();
    }

    private static function clean(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
