<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Syndication\Enums\PortalMethod;
use App\Domain\Syndication\Models\Portal;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The portal directory: every destination SoldSolo can send to. The SoldSolo team adds a portal,
 * marks it ready once it confirms SoldSolo's feed, and chooses whether new listings go to it by
 * default, without a developer.
 */
class PortalDirectoryController extends Controller
{
    private const KINDS = ['residential', 'rental', 'land', 'rural', 'commercial', 'business'];

    public function index(): Response
    {
        return Inertia::render('admin/portal-directory', [
            'portals' => Portal::query()->orderBy('sort_order')->get()->map(fn (Portal $p) => [
                'key' => $p->key,
                'name' => $p->name,
                'website' => $p->website,
                'group' => $p->group,
                'connector' => $p->connector,
                'kinds' => $p->kinds ?? [],
                'states' => $p->states ?? [],
                'ready' => $p->isReady(),
                'default_on' => $p->default_on,
                'is_active' => $p->is_active,
                'ftp_host' => $p->settings['ftp']['host'] ?? '',
                'ftp_directory' => $p->settings['ftp']['directory'] ?? '',
            ])->values(),
            'groups' => Portal::GROUPS,
            'kinds' => self::KINDS,
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $this->validated($request, null);
        $portal = Portal::query()->create([
            ...$data,
            'key' => $this->key($data['name']),
            'method' => PortalMethod::Reaxml,
            'connector' => 'reaxml',
            'sort_order' => (int) Portal::query()->max('sort_order') + 1,
        ]);
        $audit->log('portal.added', $portal, [], ['name' => $portal->name], $this->authUser($request));

        return back()->with('status', $portal->name.' added to the directory.');
    }

    public function update(Request $request, string $portal, AuditLogger $audit): RedirectResponse
    {
        $model = Portal::query()->where('key', $portal)->firstOrFail();
        $model->update($this->validated($request, $model));
        $audit->log('portal.updated', $model, [], ['ready' => $model->isReady(), 'default_on' => $model->default_on], $this->authUser($request));

        return back()->with('status', $model->name.' saved.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Portal $portal): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'website' => ['nullable', 'url:https,http', 'max:200'],
            'group' => ['required', Rule::in(array_keys(Portal::GROUPS))],
            'kinds' => ['required', 'array', 'min:1'],
            'kinds.*' => [Rule::in(self::KINDS)],
            'states' => ['array'],
            'states.*' => [Rule::in(['NSW', 'VIC', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT', 'NZ'])],
            'ready' => ['boolean'],
            'default_on' => ['boolean'],
            'is_active' => ['boolean'],
            'ftp_host' => ['nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.-]*$/'],
            'ftp_directory' => ['nullable', 'string', 'max:190'],
        ]);
        $settings = (array) ($portal->settings ?? []);
        $settings['ftp'] = array_filter(['host' => $data['ftp_host'] ?? null, 'directory' => $data['ftp_directory'] ?? null]);

        return [
            'name' => $data['name'],
            'website' => $data['website'] ?? null,
            'group' => $data['group'],
            'kinds' => array_values($data['kinds']),
            'states' => ($data['states'] ?? []) === [] ? null : array_values($data['states']),
            'directory_status' => ($data['ready'] ?? false) ? 'ready' : 'available',
            'default_on' => (bool) ($data['default_on'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'settings' => $settings,
        ];
    }

    private function key(string $name): string
    {
        $base = Str::of($name)->lower()->replaceMatches('/[^a-z0-9]+/', '')->limit(30, '')->toString() ?: 'portal';
        $key = $base;
        for ($i = 2; Portal::query()->where('key', $key)->exists(); $i++) {
            $key = $base.$i;
        }

        return $key;
    }
}
