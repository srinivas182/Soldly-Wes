<?php

namespace App\Http\Controllers\Partners;

use App\Domain\Partners\Models\Partner;
use App\Domain\Partners\Models\PartnerReferral;
use App\Domain\Partners\PartnerCommissions;
use App\Domain\Partners\Partners;
use App\Domain\Partners\PartnerSettings;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** "Refer and earn" (Sprint 40): every agency and agent's partner page, with their link, code and numbers. */
class PartnerDashboardController extends Controller
{
    public function __construct(private readonly Partners $partners, private readonly PartnerSettings $settings, private readonly CurrentAgency $current) {}

    public static function routes(string $area): void
    {
        Route::get('partner', [self::class, 'show'])->defaults('area', $area)->name('partner.show');
    }

    public function show(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $area = (string) $request->route('area');
        $agencyId = (int) $this->current->id();
        $partner = $area === 'agency' ? $this->partners->forPerson($user, $agencyId, $this->current->role()) : $this->partners->forAgent($user, $agencyId);

        return Inertia::render('partners/dashboard', $this->page($partner, $area));
    }

    /** @return array<string, mixed> */
    public function page(Partner $partner, string $area): array
    {
        $config = $this->settings->all();

        return [
            'area' => $area,
            'enabled' => $config['enabled'],
            'partner' => ['code' => $partner->code, 'link' => $partner->link(), 'kind' => $partner->kind, 'name' => $partner->displayName(), 'status' => $partner->status],
            'rate' => $this->partners->rateFor($partner),
            'term' => $config['term_months'],
            'funnel' => $this->partners->funnel($partner),
            'wallet' => app(PartnerCommissions::class)->wallet($partner), // Sprint 40.2
            'referrals' => PartnerReferral::query()->with('agency')->where('partner_id', $partner->id)->latest('id')->limit(50)->get()->map(fn (PartnerReferral $r) => [
                'id' => $r->id, 'name' => $r->agency->name ?? $r->lead_name ?? 'Lead', 'stage' => $r->stage(), 'source' => $r->source,
                'rate' => $r->rate_percent, 'since' => $r->created_at->toIso8601String(),
            ])->values(),
        ];
    }
}
