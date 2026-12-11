<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Contact\ContactPrivacy;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Listing\Models\Listing;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Super admin: a person asks what SoldSolo holds about them, or asks for it to be deleted. Search by
 * the email or mobile they gave, download everything as a file, or delete it.
 */
class PrivacyRequestController extends Controller
{
    public function __construct(private readonly ContactPrivacy $privacy) {}

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $contacts = $q === '' ? collect() : $this->privacy->find($q);
        $account = $q === '' ? null : $this->privacy->account($q);

        return Inertia::render('admin/privacy', [
            'q' => $q,
            'results' => $q === '' ? null : [
                'contacts' => array_values($contacts->map(fn (Contact $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'email' => $c->email,
                    'mobile' => Phone::display($c->mobile),
                    'held_by' => $c->owner_user_id !== null ? 'Private seller' : 'Agency #'.$c->agency_id,
                    'conversations' => $c->conversations()->count(),
                    'created_at' => $c->created_at?->toIso8601String(),
                ])->all()),
                'enquiries' => $this->privacy->enquiries($q)->count(),
                // Sprint 20.2: the person's own account and website enquiries too.
                'account' => $account === null ? null : [
                    'name' => $account->name,
                    'email' => $account->email,
                    'created_at' => $account->created_at?->toIso8601String(),
                    'listings' => Listing::acrossAgencies()->where('seller_id', $account->id)->count(),
                    'saved_searches' => DB::table('buyer_searches')->where('user_id', $account->id)->count(),
                ],
                'payments' => $this->privacy->orders($q, $account)->count(),
                'website_enquiries' => $this->privacy->websiteEnquiries($q)->count(),
                'blocker' => $this->privacy->accountBlocker($account),
            ],
        ]);
    }

    public function export(Request $request): JsonResponse
    {
        $q = (string) $request->validate(['q' => ['required', 'string', 'max:190']])['q'];

        return response()->json($this->privacy->export($q, $this->authUser($request)), 200, [
            'Content-Disposition' => 'attachment; filename="soldsolo-privacy-export-'.now()->format('Ymd-His').'.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'max:190'],
            'confirm' => ['required', 'in:DELETE'],
        ], ['confirm.in' => 'Type DELETE to confirm.']);
        $done = $this->privacy->erase((string) $data['q'], $this->authUser($request));

        return redirect('/admin/privacy?q='.urlencode((string) $data['q']))
            ->with('status', 'Deleted '.implode(', ', array_filter([
                $done['account'] ? 'their account' : null,
                "{$done['contacts']} contact records",
                $done['website_enquiries'] > 0 ? "{$done['website_enquiries']} website enquiries" : null,
            ]))." and cleared {$done['enquiries']} older enquiries."
                .($done['payments_kept'] > 0 ? " {$done['payments_kept']} payment records are kept for five years because tax law requires it." : ''));
    }
}
