<?php

namespace App\Http\Controllers\Brand;

use App\Domain\Agency\Models\Agency;
use App\Domain\Marketing\Marketplace\TemplateLibrary;
use App\Domain\Marketing\Templates\Layout;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * "Brand and marketing" → Library (Sprint 12.3): SoldSolo's free designs and reviewed designer
 * templates, previewed on the agency's own listing and brand before adding or buying.
 */
class LibraryController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly TemplateLibrary $library) {}

    public function index(Request $request): Response
    {
        $agency = $this->agency();
        $filters = $request->validate([
            'kind' => ['nullable', Rule::in(array_keys(Layout::KINDS))],
            'style' => ['nullable', 'string', 'max:40'],
            'price' => ['nullable', Rule::in(['free', 'paid'])],
            'new' => ['nullable', 'boolean'],
        ]);

        return Inertia::render('areas/agency/marketing/library', [
            'templates' => $this->library->browse($agency, ['kind' => $filters['kind'] ?? null, 'style' => $filters['style'] ?? null, 'price' => $filters['price'] ?? null, 'new' => (bool) ($filters['new'] ?? false)])->values(),
            'filters' => ['kind' => $filters['kind'] ?? '', 'style' => $filters['style'] ?? '', 'price' => $filters['price'] ?? '', 'new' => (bool) ($filters['new'] ?? false)],
            'kinds' => collect(Layout::KINDS)->map(fn (array $k, string $key) => ['key' => $key, 'label' => $k['label']])->values(),
            'styles' => $this->library->published()->whereNotNull('style')->distinct()->orderBy('style')->pluck('style')->values(),
            'hasListing' => DB::table('listings')->where('agency_id', $agency->id)->exists(),
        ]);
    }

    public function add(Request $request, int $template): RedirectResponse
    {
        $t = $this->library->find($template);
        $this->library->add($this->agency(), $t, $this->user($request));

        return back()->with('status', "\"{$t->name}\" is added. Choose it under Templates.");
    }

    public function buy(Request $request, int $template): SymfonyResponse
    {
        $url = $this->library->checkoutUrl($this->agency(), $this->library->find($template), $this->user($request),
            url('/agency/marketing/library/return'), url('/agency/marketing/library'));

        return Inertia::location($url);
    }

    public function returned(Request $request): RedirectResponse
    {
        $session = (string) $request->query('session_id', '');
        $purchase = $session !== '' ? $this->library->completeCheckout($this->agency(), $session) : null;

        return redirect('/agency/marketing/library')->with('status', $purchase !== null && $purchase->status === 'paid'
            ? 'Thanks. "'.($purchase->template->name ?? 'Your template').'" is yours, and the tax invoice is in your email.'
            : 'The payment didn\'t go through, so nothing was charged.');
    }

    public function rate(Request $request, int $template): RedirectResponse
    {
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:500']]);
        $this->library->rate($this->agency(), $this->library->find($template), $this->user($request), (int) $data['rating'], $data['comment'] ?? null);

        return back()->with('status', 'Thanks for rating this template.');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function agency(): Agency
    {
        return Agency::query()->findOrFail($this->current->id());
    }
}
