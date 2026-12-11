<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Contact\ContactPrivacy;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            ],
        ]);
    }

    public function export(Request $request): JsonResponse
    {
        $q = (string) $request->validate(['q' => ['required', 'string', 'max:190']])['q'];

        return response()->json($this->privacy->export($q, $this->authUser($request)), 200, [
            'Content-Disposition' => 'attachment; filename="soldly-privacy-export-'.now()->format('Ymd-His').'.json"',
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
            ->with('status', "Deleted {$done['contacts']} contact records and cleared {$done['enquiries']} older enquiries.");
    }
}
