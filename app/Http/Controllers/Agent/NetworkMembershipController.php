<?php

namespace App\Http\Controllers\Agent;

use App\Domain\Network\LicenceRules;
use App\Domain\Network\Models\NetworkMember;
use App\Domain\Network\NetworkMembers;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** An agent's own network membership (Sprint 18.1): status, fee, licence and leaving. */
class NetworkMembershipController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly NetworkMembers $members) {}

    public static function routes(): void
    {
        Route::get('network', [self::class, 'show'])->name('network');
        Route::post('network/licence', [self::class, 'licence'])->middleware('throttle:10,1')->name('network.licence');
        Route::post('network/leave', [self::class, 'leave'])->name('network.leave');
    }

    public function show(Request $request): Response
    {
        $member = $this->find($request);

        return Inertia::render('areas/agent/network', [
            'member' => $member === null ? null : [
                'network' => $member->agency->name, 'type' => $member->type->name, 'can_list' => $member->type->can_list, 'fee_cents' => $member->type->monthly_fee_cents,
                'status' => $member->status, 'status_label' => $member->statusLabel(), 'state' => $member->state,
                'regulator' => LicenceRules::states($member->agency_id)[$member->state]['regulator'] ?? null, 'licence_basis' => $member->licence_basis, 'licence_kind' => $member->licence_kind,
                'licence_number' => $member->licence_number, 'licence_expires_at' => $member->licence_expires_at->toDateString(), 'licence_checked' => $member->licence_checked_at !== null,
                'supervisor' => $member->supervisor?->name, 'joined_at' => $member->joined_at?->toIso8601String(),
                'agreement_signed_at' => $member->agreement_signed_at?->toIso8601String(), 'agreement_version' => $member->agreement_version,
                'subscription_status' => $member->subscription_status,
            ],
        ]);
    }

    public function licence(Request $request): RedirectResponse
    {
        $member = $this->membership($request);
        $data = $request->validate(['licence_number' => ['required', 'string', 'max:40'], 'licence_expires_at' => ['required', 'date', 'after:today']]);
        $this->members->updateLicence($member, $data['licence_number'], $data['licence_expires_at'], $this->user($request));

        return back()->with('status', 'Thanks. The network will check your renewed licence on the register.');
    }

    public function leave(Request $request): RedirectResponse
    {
        $member = $this->membership($request);
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Tick to confirm you want to leave.']);
        $this->members->end($member, $this->user($request));

        return redirect('/dashboard')->with('status', 'You\'ve left '.$member->agency->name.'. Your monthly fee has stopped.');
    }

    private function find(Request $request): ?NetworkMember
    {
        $agency = $this->current->get();

        return $agency === null ? null : $this->members->memberFor($this->user($request), $agency->id);
    }

    private function membership(Request $request): NetworkMember
    {
        $member = $this->find($request);
        abort_if($member === null, 404);

        return $member;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
