<?php

namespace App\Http\Controllers\Widget;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Storefront\Models\Storefront;
use App\Domain\Widget\WidgetKeys;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * "Storefront" → Your website (Sprint 13.4): widget keys and the snippet, the WordPress plugin
 * and its key, and which site is each listing's main address.
 */
class WebsiteController extends Controller
{
    public const PLUGIN_DIR = 'integrations/wordpress/soldly-listings';

    public function __construct(private readonly CurrentAgency $current, private readonly WidgetKeys $keys) {}

    public function index(Request $request): Response
    {
        $agency = $this->agency();
        $storefront = Storefront::query()->where('agency_id', $agency->id)->first();

        return Inertia::render('areas/agency/website', [
            'keys' => DB::table('widget_keys')->where('agency_id', $agency->id)->whereNull('revoked_at')->orderBy('id')->get()->map(fn ($k) => [
                'id' => (int) $k->id, 'key' => (string) $k->key, 'domains' => (array) json_decode((string) $k->domains, true), 'last_used_at' => $k->last_used_at,
            ])->values(),
            'scriptUrl' => url('/widget/v1/soldly.js'),
            'apiUrl' => url('/api/widget/v1'),
            'mainSite' => ['main_site' => $storefront->main_site ?? 'storefront', 'website_listing_url' => $storefront?->website_listing_url, 'storefront_url' => $storefront?->url('/')],
            'wordpressKey' => $request->session()->get('wordpress_key'),
            'pluginUrl' => url('/agency/website/wordpress-plugin.zip'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['domains' => ['required', 'array', 'min:1', 'max:10'], 'domains.*' => ['nullable', 'string', 'max:190']]);
        $this->keys->create($this->agency(), array_values(array_map('strval', array_filter($data['domains']))), $this->user($request));

        return back()->with('status', 'Widget key made. Copy the snippet below onto your site.');
    }

    public function update(Request $request, int $key): RedirectResponse
    {
        $data = $request->validate(['domains' => ['required', 'array', 'min:1', 'max:10'], 'domains.*' => ['nullable', 'string', 'max:190']]);
        $this->keys->update($this->agency(), $key, array_values(array_map('strval', array_filter($data['domains']))), $this->user($request));

        return back()->with('status', 'Saved.');
    }

    public function destroy(Request $request, int $key): RedirectResponse
    {
        $this->keys->revoke($this->agency(), $key, $this->user($request));

        return back()->with('status', 'Key switched off. The widget stops showing on sites that used it.');
    }

    public function mainSite(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'main_site' => ['required', 'in:storefront,website'],
            'website_listing_url' => ['nullable', 'required_if:main_site,website', 'string', 'max:300', 'regex:/^https:\/\/[a-z0-9.-]+\.[a-z]{2,}(\/[^\s]*)?$/i', 'regex:/\{id\}/'],
        ], ['website_listing_url.regex' => 'Use a full https address with {id} where the listing id goes, like https://harbour.com.au/listings/{id}.', 'website_listing_url.required_if' => 'Add your website’s listing address.']);
        $storefront = Storefront::query()->where('agency_id', $this->agency()->id)->firstOrFail();
        $storefront->forceFill(['main_site' => $data['main_site'], 'website_listing_url' => $data['website_listing_url'] ?? $storefront->website_listing_url])->save();

        return back()->with('status', $data['main_site'] === 'website' ? 'Your website is now each listing’s main address. Your '.Brand::name().' pages point search engines to it.' : 'Your '.Brand::name().' storefront is each listing’s main address.');
    }

    public function wordpressKey(Request $request): RedirectResponse
    {
        return back()->with('wordpress_key', $this->keys->wordpress($this->agency(), $this->user($request)))->with('status', 'Copy the key now. It won’t be shown again.');
    }

    /** The plugin, zipped from the repository, ready to upload in WordPress. */
    public function plugin(): BinaryFileResponse
    {
        $dir = base_path(self::PLUGIN_DIR);
        $file = tempnam(sys_get_temp_dir(), 'wp').'.zip';
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $f) {
            /** @var \SplFileInfo $f */
            $relative = substr($f->getPathname(), strlen($dir) + 1);
            if (! str_starts_with($relative, 'tests')) {
                $zip->addFile($f->getPathname(), 'soldly-listings/'.$relative);
            }
        }
        $zip->close();

        return response()->download($file, 'soldly-listings.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    private function agency(): Agency
    {
        return Agency::query()->findOrFail($this->current->id());
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
