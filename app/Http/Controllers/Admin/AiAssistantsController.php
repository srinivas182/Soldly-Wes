<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Enquiry\Enums\EnquirySource;
use App\Domain\Enquiry\Models\Enquiry;
use App\Domain\Mcp\Models\McpRequest;
use App\Domain\Shared\Settings\Settings;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Super admin: SoldSolo homes in ChatGPT, Claude and other AI assistants (Sprint 16.3). Switch the
 * connection on or off, and see how often each tool is used and how many enquiries came from it.
 */
class AiAssistantsController extends Controller
{
    public function __construct(private readonly Settings $settings) {}

    public function index(Request $request): Response
    {
        $days = in_array($request->integer('days'), [7, 30, 90], true) ? $request->integer('days') : 30;
        $since = now()->subDays($days);
        $base = McpRequest::query()->where('created_at', '>=', $since);

        $tools = [];
        foreach (['search_homes' => 'Searches', 'get_home' => 'Homes opened', 'inspection_times' => 'Open home times', 'send_enquiry' => 'Enquiry steps'] as $tool => $label) {
            $tools[] = ['tool' => $tool, 'label' => $label, 'calls' => (clone $base)->where('tool', $tool)->count(), 'failed' => (clone $base)->where('tool', $tool)->where('ok', false)->count()];
        }
        $clients = (clone $base)->selectRaw('client, COUNT(*) as calls')->groupBy('client')->orderByDesc('calls')->limit(10)->get()
            ->map(fn (McpRequest $r) => ['client' => $r->client, 'calls' => (int) $r->getAttribute('calls')])->values()->all();

        return Inertia::render('admin/ai-assistants', [
            'days' => $days,
            'enabled' => (bool) $this->settings->get('mcp.enabled', true),
            'endpoint' => url('/mcp'),
            'tools' => $tools,
            'clients' => $clients,
            'enquiries' => Enquiry::acrossAgencies()->where('source', EnquirySource::AiAssistant->value)->where('received_at', '>=', $since)->count(),
            'empty_searches' => (clone $base)->where('tool', 'search_homes')->where('ok', true)->where('results', 0)->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $this->settings->set('mcp.enabled', (bool) $data['enabled']);

        return back()->with('success', $data['enabled'] ? 'AI assistants can find '.Brand::name().' homes again.' : 'AI assistants are switched off.');
    }
}
