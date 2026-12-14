<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Move\Assist\SupportAccess;
use App\Domain\Agency\Move\Assist\SupportGrant;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

/** "Ask Soldly to do it": the principal gives, extends and ends the support team's access (Sprint 34.5). */
class SupportAccessController extends Controller
{
    public function __construct(private readonly SupportAccess $access, private readonly CurrentAgency $current) {}

    /** Inside the principal-only group. */
    public static function routes(): void
    {
        Route::post('move/assist', [self::class, 'store'])->middleware('throttle:5,1')->name('move.assist');
        Route::post('move/assist/{grant}/renew', [self::class, 'renew'])->whereNumber('grant')->name('move.assist.renew');
        Route::post('move/assist/{grant}/end', [self::class, 'end'])->whereNumber('grant')->name('move.assist.end');
    }

    public function store(Request $request): RedirectResponse
    {
        $agency = $this->current->get();
        abort_if($agency === null || $request->attributes->get('support_grant') !== null, 403);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:2000'], 'scope' => ['required', 'array', 'min:1'], 'scope.*' => [Rule::in(array_keys(SupportAccess::SCOPE))],
            'agree' => ['accepted']], ['agree.accepted' => ('Tick the box to give '.Brand::name().' access.')]);
        $this->access->request($agency, $this->authUser($request), (string) ($data['notes'] ?? ''), array_values($data['scope']));

        return back()->with('status', ('Thanks. '.Brand::name().'\'s team has access for 7 days and will start shortly. You\'ll see everything they do here.'));
    }

    public function renew(Request $request, int $grant): RedirectResponse
    {
        $this->access->renew($this->find($grant), $this->authUser($request));

        return back()->with('status', (Brand::name().'\'s team has 7 more days.'));
    }

    public function end(Request $request, int $grant): RedirectResponse
    {
        $this->access->end($this->find($grant), $this->authUser($request));

        return back()->with('status', 'Access ended. We\'ve emailed you a summary of what the team did.');
    }

    private function find(int $id): SupportGrant
    {
        $agency = $this->current->get();
        abort_if($agency === null, 404);

        return SupportGrant::query()->where('agency_id', $agency->id)->findOrFail($id);
    }
}
