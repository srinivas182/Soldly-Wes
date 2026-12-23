<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Integrations\IntegrationCatalog;
use App\Domain\Integrations\IntegrationSettings;
use App\Domain\Integrations\Models\IntegrationSetting;
use App\Domain\Integrations\Tests\IntegrationTest;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin › Integrations (Sprint 28.1): every outside service, its status, how to set it up, and a
 * test. Staff see it; only super admins change or test it, after confirming their password.
 * Secrets never reach the browser: a set secret shows as "•••• 1a2b".
 */
class IntegrationsController extends Controller
{
    public function __construct(private readonly IntegrationSettings $settings) {}

    public function index(): Response
    {
        $rows = IntegrationSetting::query()->get()->keyBy('key');

        return Inertia::render('admin/integrations/index', [
            'groups' => IntegrationCatalog::GROUPS,
            'integrations' => collect(IntegrationCatalog::all())->map(fn (array $i) => [
                'key' => $i['key'], 'name' => $i['name'], 'group' => $i['group'], 'summary' => $i['summary'],
                'status' => $this->status($i['key'], $rows->get($i['key'])),
                'tested_at' => $rows->get($i['key'])?->tested_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function show(Request $request, string $integration): Response
    {
        $definition = IntegrationCatalog::find($integration);
        abort_if($definition === null, 404);
        $row = IntegrationSetting::query()->with('editor:id,name')->where('key', $integration)->first();
        $user = $request->user();

        return Inertia::render('admin/integrations/show', [
            'integration' => [
                'key' => $definition['key'], 'name' => $definition['name'], 'summary' => $definition['summary'], 'link' => $definition['link'],
                'steps' => $definition['steps'], 'tips' => $definition['tips'], 'switch' => $definition['switch'], 'test_input' => $definition['test_input'],
                'has_test' => $definition['test'] !== null,
                'status' => $this->status($integration, $row),
                // Saved with an old server key: shown so the admin knows to enter the values again.
                'unreadable' => $this->settings->unreadable($integration),
                'fields' => array_map(fn (array $f) => [
                    'name' => $f['name'], 'label' => $f['label'], 'type' => $f['type'], 'secret' => $f['secret'], 'help' => $f['help'], 'readonly' => $f['readonly'],
                    'options' => $f['options'], 'show_when' => $f['showWhen'],
                    'source' => $this->settings->source($integration, $f['name']),
                    // Never a secret: only whether it's set and its last four characters.
                    'value' => $f['secret'] ? null : $this->settings->current($integration, $f['name']),
                    'masked' => $f['secret'] ? IntegrationSettings::mask($this->settings->current($integration, $f['name'])) : null,
                ], $definition['fields']),
                'updated_at' => $row?->updated_at?->toIso8601String(),
                'updated_by' => $row?->editor?->name,
                'test' => $row?->tested_at === null ? null : ['at' => $row->tested_at->toIso8601String(), 'ok' => (bool) $row->test_ok, 'message' => $row->test_message],
            ],
            'canEdit' => $user instanceof User && $user->isSuperAdmin(),
        ]);
    }

    public function update(Request $request, string $integration): RedirectResponse
    {
        $definition = IntegrationCatalog::find($integration);
        abort_if($definition === null, 404);
        $rules = ['clear' => ['array'], 'clear.*' => ['string']];
        foreach ($definition['fields'] as $field) {
            $rules[$field['name']] = array_filter(['nullable', 'string', 'max:2000', $field['options'] !== null ? 'in:'.implode(',', array_keys($field['options'])) : null, $field['type'] === 'email' ? 'email' : null]);
        }
        $data = $request->validate($rules);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $clear = array_values(array_filter((array) ($data['clear'] ?? []), 'is_string'));
        $changed = $this->settings->save($integration, $data, $clear, $user);

        return back()->with('status', $changed === [] ? 'Nothing changed.' : 'Saved. It is in use now. Select "Test connection" to check it.');
    }

    public function test(Request $request, string $integration): RedirectResponse
    {
        $definition = IntegrationCatalog::find($integration);
        abort_if($definition === null || $definition['test'] === null, 404);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $input = $request->validate(['mobile' => ['nullable', 'string', 'max:32'], 'to' => ['nullable', 'email', 'max:190']]);

        /** @var IntegrationTest $test */
        $test = app($definition['test']);
        $result = $test->run(array_filter($input, 'is_string'), $user);
        $this->settings->recordTest($integration, $result, $user);

        return back()->with('status', ($result['ok'] ? 'Test passed. ' : 'Test failed. ').$result['message']);
    }

    /** connected | server | not_set | failed */
    private function status(string $integration, ?IntegrationSetting $row): string
    {
        if ($row?->test_ok === false) {
            return 'failed';
        }
        if (! $this->settings->connected($integration)) {
            return 'not_set';
        }
        $definition = IntegrationCatalog::find($integration);
        $fromPage = collect($definition['fields'] ?? [])->contains(fn (array $f) => $this->settings->source($integration, $f['name']) === 'page');

        return $fromPage ? 'connected' : 'server';
    }
}
