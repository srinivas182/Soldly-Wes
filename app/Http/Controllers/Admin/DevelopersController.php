<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Api\ApiScopes;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Developer\DeveloperApps;
use App\Domain\Developer\Models\DeveloperApp;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Developers and apps for the SoldSolo team (Sprint 13.1): review apps that reach personal
 * information before agencies can connect them, and suspend an app across every agency.
 */
class DevelopersController extends Controller
{
    public function __construct(private readonly DeveloperApps $apps) {}

    public function index(): Response
    {
        $counts = ApiClient::query()->whereNotNull('developer_app_id')->where('status', 'active')->whereHas('agency', fn ($q) => $q->where('is_sandbox', false))
            ->selectRaw('developer_app_id, count(*) as n')->groupBy('developer_app_id')->pluck('n', 'developer_app_id');

        return Inertia::render('areas/admin/developers', [
            'apps' => DeveloperApp::query()->with('developer.user')->latest('id')->limit(200)->get()->map(fn (DeveloperApp $a) => [
                'id' => $a->id, 'name' => $a->name, 'description' => $a->description, 'website' => $a->website,
                'developer' => $a->developer->business_name ?? '', 'email' => $a->developer->user->email ?? '', 'country' => $a->developer->country ?? '', 'abn' => $a->developer->abn ?? null,
                'privacy_email' => $a->developer->privacy_email ?? null,
                'scopes' => ApiScopes::describe($a->scopes), 'review_status' => $a->review_status, 'review_note' => $a->review_note,
                'suspended' => $a->suspended_at !== null, 'suspended_reason' => $a->suspended_reason, 'agencies' => (int) ($counts[$a->id] ?? 0),
                'created_at' => $a->created_at?->toDateString(),
            ])->values(),
        ]);
    }

    public function review(Request $request, int $app): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:500', 'required_if:approve,false']], ['note.required_if' => 'Say why, so the developer can fix it.']);
        $this->apps->review(DeveloperApp::query()->findOrFail($app), (bool) $data['approve'], $data['note'] ?? null, $this->user($request));

        return back()->with('status', $data['approve'] ? 'Approved. Agencies can connect it now.' : 'Declined. The developer sees your note.');
    }

    public function suspend(Request $request, int $app): RedirectResponse
    {
        $data = $request->validate(['suspend' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:300', 'required_if:suspend,true']], ['reason.required_if' => 'Say why.']);
        $this->apps->suspend(DeveloperApp::query()->findOrFail($app), (bool) $data['suspend'], $data['reason'] ?? null, $this->user($request));

        return back()->with('status', $data['suspend'] ? 'Suspended for every agency. Its tokens no longer work.' : 'Back on.');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
