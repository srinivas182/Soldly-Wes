<?php

namespace App\Domain\Storefront\Branding;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Brand\BrandKits;
use App\Domain\Listing\Media\ImageProcessor;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Jobs\RegenerateMarketingAssets;
use App\Domain\Marketing\Templates\BrochureRenderer;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The branding editor: name, tagline, colour, logo, hero photo, about text, contact details,
 * social links and the default brochure layout, plus which team members appear on the
 * storefront. A brand change remakes the marketing pieces of the storefront's live listings.
 */
class StorefrontEditor
{
    public const SOCIAL = ['facebook' => 'facebook.com', 'instagram' => 'instagram.com', 'linkedin' => 'linkedin.com', 'youtube' => 'youtube.com'];

    public function __construct(private readonly ImageProcessor $images, private readonly AuditLogger $audit, private readonly PublicListings $listings) {}

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        $social = [];
        foreach (array_keys(self::SOCIAL) as $key) {
            $social["social_links.{$key}"] = ['nullable', 'url:https', 'max:300'];
        }

        return [
            'name' => ['required', 'string', 'max:80'],
            'tagline' => ['nullable', 'string', 'max:140'],
            'primary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            // No SVG: it can carry scripts.
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=64,min_height=64,max_width=4000,max_height=4000'],
            'remove_logo' => ['boolean'],
            'hero' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:20480', 'dimensions:min_width=1200,min_height=600'],
            'remove_hero' => ['boolean'],
            'about' => ['nullable', 'string', 'max:3000'],
            'contact.address' => ['nullable', 'string', 'max:200'],
            'contact.phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()\-]{8,}$/'],
            'contact.email' => ['nullable', 'email', 'max:190'],
            'contact.hours' => ['nullable', 'string', 'max:120'],
            'brochure_layout' => ['required', Rule::in(array_keys(BrochureRenderer::LAYOUTS))],
            'show_on_main_site' => ['sometimes', 'boolean'], // agency storefronts only (Sprint 29.1)
            ...$social,
        ];
    }

    /**
     * @param  array<string, mixed>  $data  validated with rules()
     *
     * @throws ValidationException
     */
    public function update(Storefront $storefront, array $data, ?UploadedFile $logo, ?UploadedFile $hero, User $by): void
    {
        $links = [];
        foreach (self::SOCIAL as $key => $host) {
            $url = $data['social_links'][$key] ?? null;
            if (is_string($url) && $url !== '') {
                $h = strtolower((string) parse_url($url, PHP_URL_HOST));
                if ($h !== $host && ! str_ends_with($h, '.'.$host)) {
                    throw ValidationException::withMessages(["social_links.{$key}" => "Use a link to your page on {$host}."]);
                }
                $links[$key] = $url;
            }
        }

        $contact = array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : null, (array) ($data['contact'] ?? [])), fn ($v) => $v !== null && $v !== '');
        $attributes = [
            'name' => (string) $data['name'],
            'tagline' => $data['tagline'] ?? null,
            'primary_color' => strtoupper((string) $data['primary_color']),
            'about' => isset($data['about']) ? trim((string) $data['about']) : null,
            'contact' => $contact === [] ? null : array_intersect_key($contact, array_flip(['address', 'phone', 'email', 'hours'])),
            'social_links' => $links === [] ? null : $links,
            'brochure_layout' => (string) $data['brochure_layout'],
        ];
        if (array_key_exists('show_on_main_site', $data) && ! $storefront->is_house) {
            $attributes['show_on_main_site'] = (bool) $data['show_on_main_site'];
        }

        $replaced = [];
        if ($logo !== null) {
            $attributes['logo_path'] = $logo->store('storefronts/'.$storefront->id, 'public') ?: null;
            $replaced[] = $storefront->logo_path;
        } elseif (($data['remove_logo'] ?? false) === true) {
            $attributes['logo_path'] = null;
            $replaced[] = $storefront->logo_path;
        }
        if ($hero !== null) {
            try {
                // Re-encoded like listing photos: upright, resized, location data removed.
                $processed = $this->images->process((string) file_get_contents((string) $hero->getRealPath()), false);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['hero' => $e->getMessage()]);
            }
            $path = 'storefronts/'.$storefront->id.'/hero-'.Str::lower(Str::random(10)).'.jpg';
            Storage::disk('public')->put($path, $processed['variants']['original']);
            $attributes['hero_path'] = $path;
            $replaced[] = $storefront->hero_path;
        } elseif (($data['remove_hero'] ?? false) === true) {
            $attributes['hero_path'] = null;
            $replaced[] = $storefront->hero_path;
        }

        $before = $storefront->only(['name', 'primary_color', 'logo_path', 'brochure_layout']);
        $storefront->update($attributes);
        app(BrandKits::class)->syncFromStorefront($storefront);
        foreach (array_filter($replaced) as $old) {
            Storage::disk('public')->delete((string) $old);
        }
        $this->audit->log('storefront.updated', $storefront, [], ['fields' => array_keys($attributes)], $by);

        // Marketing pieces carry the brand: remake them for live listings.
        if ($before !== $storefront->only(['name', 'primary_color', 'logo_path', 'brochure_layout'])) {
            foreach ($this->listings->owned($storefront)->whereIn('status', array_map(fn ($s) => $s->value, PublicListings::VISIBLE))->pluck('id') as $id) {
                RegenerateMarketingAssets::dispatch((int) $id);
            }
        }
    }

    /**
     * Team members shown on the storefront, in order.
     *
     * @param  list<array{user_id: int, show: bool, title?: string|null, phone?: string|null}>  $members
     */
    public function updateTeam(Storefront $storefront, array $members, User $by): void
    {
        abort_if($storefront->agency_id === null, 404);
        $agency = $storefront->agency;
        abort_if($agency === null, 404);
        $memberIds = $agency->members()->pluck('users.id')->map(fn ($id) => (int) $id)->all();

        $storefront->forceFill(['team_saved_at' => now()])->save(); // the agency chose its team (Sprint 48.28)
        foreach ($members as $position => $member) {
            if (! in_array($member['user_id'], $memberIds, true)) {
                continue;
            }
            $profile = AgentProfile::query()->withoutGlobalScopes()->firstOrNew(['agency_id' => $agency->id, 'user_id' => $member['user_id']]);
            if (! $profile->exists) {
                $profile->slug = Str::slug((string) User::query()->find($member['user_id'])?->name).'-'.$member['user_id'];
            }
            $profile->fill([
                'show_on_storefront' => $member['show'],
                'title' => $member['title'] ?? $profile->title,
                'phone' => $member['phone'] ?? $profile->phone,
                'position' => $position,
            ])->save();
        }
        $this->audit->log('storefront.team_updated', $storefront, [], ['members' => count($members)], $by);
    }

    /**
     * Team members for the editor and the public team page.
     *
     * @return list<array{user_id: int, name: string, title: string|null, phone: string|null, licence: string|null, photo_url: string|null, show: bool, role: string|null, site: string|null}>
     */
    public function team(Storefront $storefront, bool $publicOnly): array
    {
        $agency = $storefront->agency;
        if ($agency === null) {
            return [];
        }
        $profiles = AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->get()->keyBy('user_id');
        $sites = AgentSite::query()->where('agency_id', $agency->id)->where('published', true)->pluck('slug', 'user_id');
        $team = [];
        foreach ($agency->members()->get() as $user) {
            /** @var AgentProfile|null $profile */
            $profile = $profiles->get($user->id);
            $show = $profile !== null && $profile->show_on_storefront;
            if ($publicOnly && ! $show) {
                continue;
            }
            $team[] = [($profile !== null ? $profile->position : 999), (string) $user->name, [
                'user_id' => (int) $user->id,
                'name' => (string) $user->name,
                'title' => $profile?->title,
                'phone' => $profile?->phone,
                'licence' => $profile?->licence_number,
                'photo_url' => $profile?->photo_path !== null ? Storage::disk('public')->url($profile->photo_path) : null,
                'show' => $show,
                'role' => $publicOnly ? null : $user->roleIn($agency)?->value,
                'site' => isset($sites[$user->id]) ? '/agents/'.$sites[$user->id] : null, // Sprint 18.2
            ]];
        }
        usort($team, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_map(fn (array $m) => $m[2], $team);
    }
}
