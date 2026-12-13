<?php

namespace App\Http\Controllers;

use App\Domain\Marketing\Templates\BrochureRenderer;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Storefront\Branding\Colours;
use App\Domain\Storefront\Branding\StorefrontEditor;
use App\Domain\Storefront\Models\Storefront;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The storefront branding editor: agencies edit their own storefront, the SoldSolo team edits
 * SoldSolo's own storefront. Same page, same rules.
 */
class StorefrontEditorController extends Controller
{
    public function __construct(private readonly StorefrontEditor $editor, private readonly CurrentAgency $current) {}

    public function agencyShow(): Response
    {
        return $this->show($this->agencyStorefront(), 'agency');
    }

    public function agencyUpdate(Request $request): RedirectResponse
    {
        return $this->update($request, $this->agencyStorefront());
    }

    public function agencyTeam(Request $request): RedirectResponse
    {
        $storefront = $this->agencyStorefront();
        $data = $request->validate([
            'members' => ['present', 'array', 'max:200'],
            'members.*.user_id' => ['required', 'integer'],
            'members.*.show' => ['required', 'boolean'],
            'members.*.title' => ['nullable', 'string', 'max:80'],
            'members.*.phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +()\-]{8,}$/'],
        ]);
        $members = [];
        foreach ((array) $data['members'] as $m) {
            $members[] = ['user_id' => (int) $m['user_id'], 'show' => (bool) $m['show'], 'title' => $m['title'] ?? null, 'phone' => $m['phone'] ?? null];
        }
        $this->editor->updateTeam($storefront, $members, $this->authUser($request));

        return back()->with('status', 'team-saved');
    }

    public function adminShow(): Response
    {
        return $this->show($this->houseStorefront(), 'admin');
    }

    public function adminUpdate(Request $request): RedirectResponse
    {
        return $this->update($request, $this->houseStorefront());
    }

    private function show(Storefront $storefront, string $area): Response
    {
        return Inertia::render('storefront-editor', [
            'area' => $area,
            'storefront' => [
                'name' => $storefront->name,
                'tagline' => $storefront->tagline,
                'primary_color' => $storefront->primary_color,
                'logo_url' => $storefront->logoUrl(),
                'hero_url' => $storefront->heroUrl(),
                'about' => $storefront->about,
                'contact' => (object) ($storefront->contact ?? []),
                'social_links' => (object) ($storefront->social_links ?? []),
                'brochure_layout' => $storefront->brochure_layout,
                'url' => $storefront->url(),
                'is_house' => $storefront->is_house,
                'show_on_main_site' => $storefront->show_on_main_site,
            ],
            'mainSiteUrl' => rtrim((string) config('app.url'), '/').'/buy',
            'accent' => Colours::accessible($storefront->primary_color),
            'layouts' => BrochureRenderer::LAYOUTS,
            'social' => array_keys(StorefrontEditor::SOCIAL),
            'team' => $this->editor->team($storefront, false),
        ]);
    }

    private function update(Request $request, Storefront $storefront): RedirectResponse
    {
        $data = $request->validate(StorefrontEditor::rules(), [
            'hero.dimensions' => 'Use a photo at least 1200 × 600 pixels.',
            'social_links.*.url' => 'Use a full link starting with https://.',
        ]);
        $logo = $request->file('logo');
        $hero = $request->file('hero');
        $this->editor->update($storefront, $data, $logo instanceof UploadedFile ? $logo : null, $hero instanceof UploadedFile ? $hero : null, $this->authUser($request));

        return back()->with('status', 'storefront-saved');
    }

    private function agencyStorefront(): Storefront
    {
        $storefront = $this->current->get()?->storefront;
        abort_if($storefront === null, 404);

        return $storefront;
    }

    private function houseStorefront(): Storefront
    {
        $storefront = Storefront::query()->where('is_house', true)->first();
        abort_if($storefront === null, 404);

        return $storefront;
    }
}
