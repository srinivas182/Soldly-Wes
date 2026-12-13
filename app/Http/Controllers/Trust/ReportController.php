<?php

namespace App\Http\Controllers\Trust;

use App\Domain\Agency\Models\AgentProfile;
use App\Domain\Inbox\InboxAccess;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Trust\Models\TrustReport;
use App\Domain\Trust\TrustReports;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

/**
 * The report button (Sprint 17.6): on listings and agent profiles (anyone, on the storefront), on
 * an agency's storefront, and on messages in the inbox. Reports go to SoldSolo's trust team.
 */
class ReportController extends Controller
{
    public function __construct(private readonly TrustReports $reports) {}

    public static function storefrontRoutes(): void
    {
        Route::post('property/{slug}/report', [self::class, 'listing'])->where('slug', '[a-z0-9-]+')->middleware('throttle:public-forms')->name('properties.report');
        Route::post('our-team/{user}/report', [self::class, 'agent'])->whereNumber('user')->middleware('throttle:public-forms')->name('storefront.team.report');
        Route::post('report-agency', [self::class, 'agency'])->middleware('throttle:public-forms')->name('storefront.report');
    }

    public static function inboxRoutes(string $area): void
    {
        Route::post('inbox/{conversation}/messages/{message}/report', [self::class, 'message'])->defaults('area', $area)
            ->whereNumber(['conversation', 'message'])->middleware('throttle:20,1')->name('inbox.messages.report');
    }

    public function listing(Request $request, string $slug, CurrentStorefront $current, PublicListings $public): RedirectResponse
    {
        $storefront = $current->get();
        abort_if($storefront === null, 404);
        $listing = $public->find($storefront, $slug);
        abort_if($listing === null, 404);
        $data = $this->validated($request);
        $this->reports->report('listing', 'listing', $listing->id, $listing->id, $data['reason'], $data['details'] ?? null, $this->user($request), $data['email'] ?? null, (string) $request->ip());

        return back()->with('status', 'Thank you. '.Brand::name().'\'s trust team will look at this listing.');
    }

    public function agent(Request $request, int $user, CurrentStorefront $current): RedirectResponse
    {
        $storefront = $current->get();
        abort_if($storefront === null || $storefront->agency_id === null, 404);
        abort_unless(AgentProfile::query()->withoutGlobalScopes()->where('agency_id', $storefront->agency_id)->where('user_id', $user)->where('show_on_storefront', true)->exists(), 404);
        $data = $this->validated($request);
        $this->reports->report('profile', 'agent', $user, null, $data['reason'], $data['details'] ?? null, $this->user($request), $data['email'] ?? null, (string) $request->ip());

        return back()->with('status', 'Thank you. '.Brand::name().'\'s trust team will look at this profile.');
    }

    public function agency(Request $request, CurrentStorefront $current): RedirectResponse
    {
        $storefront = $current->get();
        abort_if($storefront === null || $storefront->agency_id === null, 404);
        $data = $this->validated($request);
        $this->reports->report('profile', 'agency', (int) $storefront->agency_id, null, $data['reason'], $data['details'] ?? null, $this->user($request), $data['email'] ?? null, (string) $request->ip());

        return back()->with('status', 'Thank you. '.Brand::name().'\'s trust team will look at this agency.');
    }

    public function message(Request $request, int $conversation, int $message, InboxAccess $access): RedirectResponse
    {
        $user = $this->user($request);
        abort_if($user === null, 403);
        $model = $access->find($user, (string) $request->route('area'), $conversation);
        $msg = $model->messages()->where('direction', 'in')->findOrFail($message);
        $data = $request->validate(['reason' => ['required', Rule::in(array_keys(TrustReports::REASONS))], 'details' => ['nullable', 'string', 'max:2000']]);
        abort_if(TrustReport::query()->where('subject_type', 'message')->where('subject_id', $msg->id)->where('reporter_user_id', $user->id)->exists(), 422, 'You have already reported this message.');
        $this->reports->report('message', 'message', $msg->id, $model->listing_id, (string) $data['reason'], $data['details'] ?? null, $user, null, (string) $request->ip());

        return back()->with('status', 'Reported. '.Brand::name().'\'s trust team will look at it. Don\'t reply with personal or bank details.');
    }

    /** @return array{reason: string, details?: string|null, email?: string|null} */
    private function validated(Request $request): array
    {
        /** @var array{reason: string, details?: string|null, email?: string|null} */
        return $request->validate([
            'reason' => ['required', Rule::in(array_keys(TrustReports::REASONS))],
            'details' => ['nullable', 'string', 'max:2000'],
            'email' => [$this->user($request) === null ? 'required' : 'nullable', 'email', 'max:190'],
        ], ['email.required' => 'Add your email, so we can follow up if we need to.']);
    }

    private function user(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User ? $user : null;
    }
}
