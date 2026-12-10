<?php

namespace App\Http\Controllers\Agent;

use App\Domain\Agency\Models\Agency;
use App\Domain\Agent\Earnings;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Principals see every agent's commission by stage and set splits (Sprint 14.4, decision 6). */
class EarningsController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly Earnings $earnings) {}

    public function index(): Response
    {
        return Inertia::render('areas/agency/earnings', ['agents' => $this->rows(), 'financial_year_from' => Earnings::financialYearStart()->timezone('Australia/Sydney')->toDateString()]);
    }

    public function split(Request $request, int $user): RedirectResponse
    {
        $data = $request->validate(['percent' => ['required', 'numeric', 'min:0', 'max:100']]);
        $member = $this->agency()->members()->where('users.id', $user)->firstOrFail();
        /** @var User $by */
        $by = $request->user();
        $this->earnings->setSplit($this->agency()->id, $member->id, (float) $data['percent'], $by);

        return back()->with('status', "{$member->name}’s split is now {$data['percent']}% from today.");
    }

    public function export(): StreamedResponse
    {
        $rows = $this->rows();

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Agent', 'Split %', 'Forecast (weighted)', 'Under contract', 'Unconditional', 'Settled this financial year', 'Take-home settled']);
            foreach ($rows as $r) {
                fputcsv($out, [$r['name'], $r['split'] ?? '', $r['forecast'] / 100, $r['under_contract'] / 100, $r['unconditional'] / 100, $r['settled'] / 100, $r['take_home'] !== null ? $r['take_home']['settled'] / 100 : '']);
            }
            fclose($out);
        }, 'soldly-earnings-'.now('Australia/Sydney')->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        $agency = $this->agency();

        return array_values($agency->members()->orderBy('name')->get(['users.id', 'users.name'])->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name] + $this->earnings->forAgent($agency->id, $u->id))->all());
    }

    private function agency(): Agency
    {
        return Agency::query()->findOrFail($this->current->id());
    }
}
