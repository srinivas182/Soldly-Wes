<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Agency\Models\Agency;
use App\Domain\Messaging\EmailDomains;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Domain\Storefront\Domains\OwnDomains;
use App\Domain\Storefront\Domains\StorefrontDomain;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Storefront → Domain (Sprint 12.4): the agency's own domain and its own sending domain. */
class DomainController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly OwnDomains $domains, private readonly EmailDomains $email) {}

    public function show(): Response
    {
        [$agency, $storefront] = $this->context();
        $hosts = $this->domains->hosts($storefront);
        $email = $this->email->for($agency);

        return Inertia::render('areas/agency/storefront-domain', [
            'allowed' => $this->domains->allowed($agency),
            'soldlyAddress' => $storefront->slug.'.'.config('soldly.domains.storefront_base'),
            'live' => $storefront->domain,
            'hosts' => $hosts->map(fn (StorefrontDomain $d) => ['host' => $d->host, 'kind' => $d->kind, 'status' => $d->status, 'error' => $d->last_error,
                'checked_at' => $d->last_checked_at?->toIso8601String()])->values(),
            'records' => $this->domains->records($storefront),
            'email' => $email !== null ? ['domain' => $email->domain, 'local_part' => $email->local_part, 'status' => $email->status, 'error' => $email->last_error,
                'from' => $email->local_part.'@'.$email->domain] : null,
            'emailRecords' => $this->email->records($agency),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [, $storefront] = $this->context();
        $data = $request->validate(['domain' => ['required', 'string', 'max:200']]);
        $this->domains->add($storefront, $data['domain'], $this->user($request));

        return back()->with('status', 'Domain added. Add the records below at your domain provider, and we\'ll keep checking.');
    }

    public function check(): RedirectResponse
    {
        [, $storefront] = $this->context();
        $problems = $this->domains->check($storefront);

        return back()->with('status', $problems === [] ? 'Everything is right. Your storefront is live on your domain.' : 'Not quite yet. See what to fix below.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        [, $storefront] = $this->context();
        $this->domains->remove($storefront, $this->user($request));

        return back()->with('status', 'Domain removed. Your storefront is back on its '.Brand::name().' address.');
    }

    public function emailStore(Request $request): RedirectResponse
    {
        [$agency] = $this->context();
        $data = $request->validate(['email_domain' => ['required', 'string', 'max:200'], 'local_part' => ['required', 'string', 'max:64']]);
        $this->email->add($agency, $data['email_domain'], $data['local_part'], $this->user($request));

        return back()->with('status', 'Add the three records below. We\'ll start sending from your domain as soon as they\'re verified.');
    }

    public function emailCheck(): RedirectResponse
    {
        [$agency] = $this->context();

        return back()->with('status', $this->email->check($agency) ? 'Verified. Your emails now come from your domain.' : 'Not verified yet. Records can take up to an hour to show.');
    }

    public function emailDestroy(Request $request): RedirectResponse
    {
        [$agency] = $this->context();
        $this->email->remove($agency, $this->user($request));

        return back()->with('status', 'Your emails come from '.Brand::name().'\'s address again.');
    }

    /**
     * @return array{0: Agency, 1: Storefront}
     */
    private function context(): array
    {
        $agency = Agency::query()->findOrFail($this->current->id());

        return [$agency, Storefront::query()->where('agency_id', $agency->id)->firstOrFail()];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
