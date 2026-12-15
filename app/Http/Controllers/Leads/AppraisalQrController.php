<?php

namespace App\Http\Controllers\Leads;

use App\Domain\Agency\Models\Agency;
use App\Domain\Leads\AppraisalQr\AppraisalQrCode;
use App\Domain\Leads\AppraisalQr\AppraisalQrs;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** Appraisal QR codes in the back office (Sprint 45.1): an agent's own, or the agency's. */
class AppraisalQrController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly AppraisalQrs $qrs) {}

    public static function routes(string $area): void
    {
        Route::get('appraisal-qr', [self::class, 'index'])->defaults('area', $area)->name('appraisal-qr.index');
        Route::post('appraisal-qr', [self::class, 'store'])->defaults('area', $area)->middleware('throttle:20,1')->name('appraisal-qr.store');
        Route::delete('appraisal-qr/{qr}', [self::class, 'archive'])->defaults('area', $area)->whereNumber('qr')->name('appraisal-qr.archive');
        Route::get('appraisal-qr/{qr}/download/{format}', [self::class, 'download'])->defaults('area', $area)->whereNumber('qr')->where('format', 'png|svg|pdf')->name('appraisal-qr.download');
    }

    public function index(Request $request): Response
    {
        $area = (string) $request->route('area');
        $agency = $this->current->get();
        abort_if($agency === null, 403);
        $agent = $area === 'agent' ? $this->user($request) : null;
        abort_if($area === 'agency' && $this->current->role()?->canManageTeam() !== true, 403);

        return Inertia::render('leads/appraisal-qr', [
            'area' => $area,
            'owner' => $agent !== null ? $agent->name : $agency->name,
            'codes' => $this->qrs->for($agency, $agent)->map(fn (AppraisalQrCode $q) => ['id' => $q->id, 'label' => $q->label, 'url' => $this->qrs->url($q), ...$this->qrs->results($q)])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$agency, $agent] = $this->owner($request);
        $data = $request->validate(['label' => ['required', 'string', 'max:80']]);
        $this->qrs->make($agency, $agent, $data['label']);

        return back()->with('status', 'New Appraisal QR made.');
    }

    public function archive(Request $request, int $qr): RedirectResponse
    {
        $this->mine($request, $qr)->forceFill(['archived_at' => now()])->save();

        return back()->with('status', 'Removed. Old prints of it will no longer work.');
    }

    public function download(Request $request, int $qr, string $format): FileResponse
    {
        $code = $this->mine($request, $qr);
        $name = 'appraisal-qr-'.Str::slug($code->label);

        return match ($format) {
            'png' => response($this->qrs->png($code), 200, ['Content-Type' => 'image/png', 'Content-Disposition' => 'attachment; filename="'.$name.'.png"']),
            'svg' => response($this->qrs->svg($code), 200, ['Content-Type' => 'image/svg+xml', 'Content-Disposition' => 'attachment; filename="'.$name.'.svg"']),
            default => response($this->qrs->pdf($code), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'.pdf"']),
        };
    }

    /** @return array{0: Agency, 1: User|null} */
    private function owner(Request $request): array
    {
        $agency = $this->current->get();
        abort_if($agency === null, 403);
        if ((string) $request->route('area') === 'agency') {
            abort_unless($this->current->role()?->canManageTeam() === true, 403);

            return [$agency, null];
        }

        return [$agency, $this->user($request)];
    }

    private function mine(Request $request, int $id): AppraisalQrCode
    {
        [$agency, $agent] = $this->owner($request);

        return AppraisalQrCode::query()->with(['agency', 'user'])->whereKey($id)->where('agency_id', $agency->id)
            ->when($agent !== null, fn ($q) => $q->where('user_id', $agent?->id), fn ($q) => $q->whereNull('user_id'))->whereNull('archived_at')->firstOrFail();
    }

    private function user(Request $request): User
    {
        $u = $request->user();
        abort_unless($u instanceof User, 403);

        return $u;
    }
}
