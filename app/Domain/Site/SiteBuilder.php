<?php

namespace App\Domain\Site;

use App\Domain\Brand\Fonts;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Site\Models\SitePage;
use App\Domain\Site\Models\SitePageVersion;
use App\Domain\Site\Models\SiteSettings;
use App\Domain\Storefront\Branding\Colours;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The website builder (Sprint 19.4): pages of sections with drafts, publishing, history and
 * roll-back, and each site's theme and menus. One engine for SoldSolo's own site
 * ("platform"), its storefront and every agency storefront ("storefront:<id>").
 */
class SiteBuilder
{
    /** Versions kept per page. */
    public const HISTORY = 30;

    /** Paths a builder page may not take, because the platform already answers them. */
    public const RESERVED = ['admin', 'agency', 'agent', 'seller', 'buyer', 'login', 'logout', 'register', 'dashboard', 'settings', 'api', 'webhooks', 'storage', 'build',
        'demo', 'up', 'health', 'internal', 'feeds', 'developers', 'password', 'reset-password', 'forgot-password', 'verify-email', 'two-factor-challenge', 'auth',
        'invitations', 'join', 'about', 'help', 'contact', 'privacy', 'terms', 'collection-notice', 'properties', 'property', 'estimate', 'guides', 'results', 'team',
        'about-us', 'contact-us', 'renter', 'staying-safe', 'refer', 'join-our-network', 'projects', 'agents', 'mcp', 'site-preview', 'start', 'checkout'];

    public function __construct(private readonly AuditLogger $audit) {}

    public static function platform(): string
    {
        return 'platform';
    }

    public static function forStorefront(Storefront|int $storefront): string
    {
        return 'storefront:'.($storefront instanceof Storefront ? $storefront->id : $storefront);
    }

    /** An agent's own website (Sprint 33.2). */
    public static function forAgent(AgentSite|int $site): string
    {
        return 'agent:'.($site instanceof AgentSite ? $site->id : $site);
    }

    /** The agent site behind a site key, or null for other sites. */
    public static function agentSite(string $site): ?AgentSite
    {
        return str_starts_with($site, 'agent:') ? AgentSite::query()->find((int) substr($site, 6)) : null;
    }

    /** @return Collection<int, SitePage> */
    public function pages(string $site): Collection
    {
        return SitePage::query()->where('site', $site)->orderByRaw("slug = '' desc")->orderBy('title')->get();
    }

    /** The home page, made with starter sections the first time. */
    public function home(string $site, ?User $user = null): SitePage
    {
        return SitePage::query()->firstOrCreate(['site' => $site, 'slug' => ''], [
            'title' => 'Home',
            'draft' => $site === self::platform()
                ? ['sections' => Sections::clean(SiteStarter::platformHome(), $site), 'seo' => SiteStarter::platformSeo()] // Sprint 36.1: the software page
                : ['sections' => Sections::clean($this->starter($site), $site), 'seo' => ['title' => '', 'description' => '']],
            'updated_by' => $user?->id,
        ]);
    }

    public function create(string $site, string $title, string $slug, User $user): SitePage
    {
        $slug = Str::slug($slug !== '' ? $slug : $title);
        if ($slug === '' || in_array(Str::before($slug, '/'), self::RESERVED, true)) {
            throw ValidationException::withMessages(['slug' => 'Choose another web address: that one is already used by '.Brand::name().'.']);
        }
        if (SitePage::query()->where('site', $site)->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['slug' => 'A page already has that web address.']);
        }
        $page = SitePage::query()->create([
            'site' => $site, 'slug' => $slug, 'title' => Str::limit(trim($title), 160, ''), 'updated_by' => $user->id,
            'draft' => ['sections' => [['id' => Str::lower(Str::random(10)), 'type' => 'rich_text', 'hidden' => false, 'data' => ['heading' => trim($title), 'body' => '']]], 'seo' => ['title' => '', 'description' => '']],
        ]);
        $this->audit->log('site.page_created', $page, [], ['site' => $site, 'slug' => $slug], $user);

        return $page;
    }

    /**
     * Saves the editor's work as the draft. Visitors still see the published page.
     *
     * @param  array<mixed>  $sections
     * @param  array<mixed>  $seo
     */
    public function saveDraft(SitePage $page, string $title, array $sections, array $seo, bool $inMenu, User $user, ?string $look = null): SitePage
    {
        // The page's design (Sprint 30.7b) stays as it is unless the editor changes it.
        $look = $look === null ? SiteLooks::valid($page->draft['look'] ?? null) : SiteLooks::valid($look);
        $page->forceFill([
            'title' => Str::limit(trim($title), 160, '') ?: $page->title,
            'in_menu' => $page->isHome() ? false : $inMenu,
            'draft' => ['sections' => Sections::clean($sections, $page->site), 'seo' => $this->seo($seo), ...($look !== '' ? ['look' => $look] : [])],
            'updated_by' => $user->id,
        ])->save();

        return $page;
    }

    public function publish(SitePage $page, User $user): SitePage
    {
        return $this->publishAs($page, $user);
    }

    /** Publishes as a person, or as SoldSolo itself (no user) for starter content. */
    public function publishAs(SitePage $page, ?User $user): SitePage
    {
        DB::transaction(function () use ($page, $user) {
            $page->forceFill(['published' => $page->draft, 'published_at' => now(), 'updated_by' => $user?->id])->save();
            SitePageVersion::query()->create(['site_page_id' => $page->id, 'content' => $page->draft, 'published_by' => $user?->id, 'created_at' => now()]);
            $old = SitePageVersion::query()->where('site_page_id', $page->id)->orderByDesc('id')->skip(self::HISTORY)->take(1000)->pluck('id');
            SitePageVersion::query()->whereIn('id', $old)->delete();
        });
        $this->audit->log('site.page_published', $page, [], ['site' => $page->site, 'slug' => $page->slug], $user);

        return $page;
    }

    /** Throws the draft away and goes back to what is live. */
    public function discard(SitePage $page, User $user): SitePage
    {
        if ($page->published !== null) {
            $page->forceFill(['draft' => $page->published, 'updated_by' => $user->id])->save();
        }

        return $page;
    }

    /** Puts an earlier published version into the draft, to check and publish again. */
    public function restore(SitePage $page, SitePageVersion $version, User $user): SitePage
    {
        abort_unless($version->site_page_id === $page->id, 404);
        $page->forceFill(['draft' => $version->content, 'updated_by' => $user->id])->save();
        $this->audit->log('site.page_restored', $page, [], ['version' => $version->id], $user);

        return $page;
    }

    public function unpublish(SitePage $page, User $user): SitePage
    {
        $page->forceFill(['published' => null, 'published_at' => null, 'updated_by' => $user->id])->save();
        $this->audit->log('site.page_unpublished', $page, [], ['site' => $page->site, 'slug' => $page->slug], $user);

        return $page;
    }

    public function delete(SitePage $page, User $user): void
    {
        if ($page->isHome()) {
            throw ValidationException::withMessages(['page' => 'The home page can be changed but not deleted.']);
        }
        $this->audit->log('site.page_deleted', $page, ['site' => $page->site, 'slug' => $page->slug], [], $user);
        $page->delete();
    }

    /** The published page visitors see at this path, if any. */
    public function live(string $site, string $slug): ?SitePage
    {
        return SitePage::query()->where('site', $site)->where('slug', trim($slug, '/'))->whereNotNull('published')->first();
    }

    /** @return list<array{label: string, href: string}> Published pages shown in the header menu. */
    public function menuPages(string $site): array
    {
        return array_values(SitePage::query()->where('site', $site)->where('in_menu', true)->whereNotNull('published')->orderBy('title')->get()
            ->map(fn (SitePage $p) => ['label' => $p->title, 'href' => $p->path()])->all());
    }

    public function settings(string $site): SiteSettings
    {
        return SiteSettings::query()->firstOrCreate(['site' => $site], ['draft' => $this->defaultSettings()]);
    }

    /**
     * @param  array<mixed>  $theme
     * @param  array<mixed>  $menus
     */
    public function saveSettings(string $site, array $theme, array $menus, ?UploadedFile $logo, ?UploadedFile $favicon, User $user): SiteSettings
    {
        $settings = $this->settings($site);
        $current = $settings->draft['theme'] ?? [];
        $clean = [
            'logo_path' => $logo !== null ? $this->upload($site, $logo, 'logo') : ((bool) ($theme['remove_logo'] ?? false) ? null : ($current['logo_path'] ?? null)),
            'favicon_path' => $favicon !== null ? $this->upload($site, $favicon, 'favicon') : ((bool) ($theme['remove_favicon'] ?? false) ? null : ($current['favicon_path'] ?? null)),
            'primary' => $this->colour($theme['primary'] ?? null) ?? '#1F5C4A',
            'accent' => $this->colour($theme['accent'] ?? null) ?? '#C8A24A',
            'heading_font' => is_string($theme['heading_font'] ?? null) && isset(Fonts::LIST[$theme['heading_font']]) ? $theme['heading_font'] : 'inter',
            'body_font' => is_string($theme['body_font'] ?? null) && isset(Fonts::LIST[$theme['body_font']]) ? $theme['body_font'] : 'inter',
        ];
        $settings->forceFill(['draft' => ['theme' => $clean, 'menus' => $this->menus($menus)]])->save();
        $this->audit->log('site.settings_saved', $settings, [], ['site' => $site], $user);

        return $settings;
    }

    public function publishSettings(string $site, User $user): SiteSettings
    {
        $settings = $this->settings($site);
        $settings->forceFill(['published' => $settings->draft, 'published_at' => now()])->save();
        $this->audit->log('site.settings_published', $settings, [], ['site' => $site], $user);

        return $settings;
    }

    /**
     * What visitors get: the published theme and menus, ready for the page.
     *
     * @return array{logo_url: string|null, favicon_url: string|null, primary: string, accent: string, primary_text: string, heading_font: string, body_font: string, heading_css: string, body_css: string, header: list<array{label: string, href: string}>, footer: list<array{title: string, links: list<array{label: string, href: string}>}>}|null
     */
    public function liveTheme(string $site, bool $draft = false): ?array
    {
        $settings = SiteSettings::query()->where('site', $site)->first();
        $data = $draft ? $settings?->draft : $settings?->published;
        if (! is_array($data)) {
            return null;
        }
        $theme = $data['theme'] ?? [];
        $primary = is_string($theme['primary'] ?? null) ? $theme['primary'] : '#1F5C4A';
        $heading = is_string($theme['heading_font'] ?? null) && isset(Fonts::LIST[$theme['heading_font']]) ? $theme['heading_font'] : 'inter';
        $body = is_string($theme['body_font'] ?? null) && isset(Fonts::LIST[$theme['body_font']]) ? $theme['body_font'] : 'inter';
        $menus = $data['menus'] ?? [];

        return [
            'logo_url' => is_string($theme['logo_path'] ?? null) ? Storage::disk('public')->url($theme['logo_path']) : null,
            'favicon_url' => is_string($theme['favicon_path'] ?? null) ? Storage::disk('public')->url($theme['favicon_path']) : null,
            'primary' => Colours::accessible($primary),
            'accent' => is_string($theme['accent'] ?? null) ? $theme['accent'] : '#C8A24A',
            'primary_text' => Colours::textOn(Colours::accessible($primary)),
            'heading_font' => $heading,
            'body_font' => $body,
            'heading_css' => Fonts::LIST[$heading]['css'],
            'body_css' => Fonts::LIST[$body]['css'],
            'header' => array_values($menus['header'] ?? []),
            'footer' => array_values($menus['footer'] ?? []),
        ];
    }

    /** Stores an image for a section and returns its path on this site. */
    public function image(string $site, UploadedFile $file): string
    {
        return '/storage/'.$this->upload($site, $file, 'images');
    }

    private function upload(string $site, UploadedFile $file, string $kind): string
    {
        $folder = 'site/'.Str::slug(str_replace(':', '-', $site)).'/'.$kind;
        $name = Str::lower(Str::random(24)).'.'.strtolower($file->extension() ?: 'png');

        return (string) $file->storeAs($folder, $name, 'public');
    }

    private function colour(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? strtoupper($value) : null;
    }

    /**
     * @param  array<mixed>  $seo
     * @return array{title: string, description: string}
     */
    private function seo(array $seo): array
    {
        return [
            'title' => is_scalar($seo['title'] ?? null) ? Str::limit(trim((string) $seo['title']), 70, '') : '',
            'description' => is_scalar($seo['description'] ?? null) ? Str::limit(trim((string) $seo['description']), 170, '') : '',
        ];
    }

    /**
     * @param  array<mixed>  $menus
     * @return array{header: list<array{label: string, href: string}>, footer: list<array{title: string, links: list<array{label: string, href: string}>}>}
     */
    private function menus(array $menus): array
    {
        $link = fn (mixed $l): ?array => is_array($l) && is_scalar($l['label'] ?? null) && trim((string) $l['label']) !== '' && Sections::url($l['href'] ?? null) !== ''
            ? ['label' => Str::limit(trim((string) $l['label']), 40, ''), 'href' => Sections::url($l['href'])] : null;
        $header = array_values(array_filter(array_map($link, array_slice(is_array($menus['header'] ?? null) ? $menus['header'] : [], 0, 8))));
        $footer = [];
        foreach (array_slice(is_array($menus['footer'] ?? null) ? $menus['footer'] : [], 0, 5) as $column) {
            if (! is_array($column) || ! is_scalar($column['title'] ?? null) || trim((string) $column['title']) === '') {
                continue;
            }
            $links = array_values(array_filter(array_map($link, array_slice(is_array($column['links'] ?? null) ? $column['links'] : [], 0, 10))));
            $footer[] = ['title' => Str::limit(trim((string) $column['title']), 40, ''), 'links' => $links];
        }

        return ['header' => $header, 'footer' => $footer];
    }

    /** @return array<string, mixed> */
    private function defaultSettings(): array
    {
        return ['theme' => ['logo_path' => null, 'favicon_path' => null, 'primary' => '#1F5C4A', 'accent' => '#C8A24A', 'heading_font' => 'inter', 'body_font' => 'inter'], 'menus' => ['header' => [], 'footer' => []]];
    }

    /** @return list<array<string, mixed>> */
    private function starter(string $site): array
    {
        if (($agent = self::agentSite($site)) !== null) {
            return AgentSiteStarter::home($agent);
        }
        $types = str_starts_with($site, 'storefront:') ? ['hero', 'estimate', 'listings', 'steps', 'results', 'cta'] : ['hero', 'features', 'steps', 'pricing', 'faq', 'cta'];

        return array_values(array_map(fn (string $type): array => ['id' => Str::lower(Str::random(10)), 'type' => $type, 'hidden' => false, 'data' => (array) SectionTypes::TYPES[$type]['defaults']], $types));
    }
}
