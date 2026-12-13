<?php

namespace App\Http\Controllers\Campaigns;

use App\Domain\Campaigns\Channels;
use App\Domain\Campaigns\LetterboxOrders;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Campaigns\Models\CampaignItem;
use App\Domain\Campaigns\Models\LetterboxOrder;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Models\Listing;
use App\Domain\Newsletter\Engagement;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public campaign addresses (Sprint 12.5): email clicks and opens, one-click unsubscribe, the
 * images platforms fetch for posts, and the letterbox partner's job page. All by unguessable
 * tokens; nothing here shows a contact's details.
 */
class CampaignPublicController extends Controller
{
    public function click(string $token, Channels $channels): RedirectResponse
    {
        $r = DB::table('campaign_recipients')->where('token', $token)->first();
        abort_if($r === null, 404);
        if (DB::table('campaign_recipients')->where('id', $r->id)->whereNull('clicked_at')->update(['clicked_at' => now(), 'opened_at' => DB::raw('coalesce(opened_at, now())')]) > 0) {
            self::engage((int) $r->contact_id, 'click'); // Sprint 33.5
        }
        $item = CampaignItem::query()->whereKey((int) $r->campaign_item_id)->firstOrFail();
        $campaign = Campaign::query()->findOrFail($item->campaign_id);

        return redirect()->away($channels->link($campaign, Listing::acrossAgencies()->findOrFail($campaign->listing_id)));
    }

    public function open(string $token): HttpResponse
    {
        if (DB::table('campaign_recipients')->where('token', $token)->whereNull('opened_at')->update(['opened_at' => now()]) > 0) {
            self::engage((int) DB::table('campaign_recipients')->where('token', $token)->value('contact_id'), 'open'); // Sprint 33.5
        }

        return response((string) base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'), 200, ['Content-Type' => 'image/gif', 'Cache-Control' => 'no-store']);
    }

    /** One click stops all marketing from this agency to this person, at once (Spam Act 2003). */
    public function unsubscribe(Request $request, string $token, Contacts $contacts): Response|HttpResponse
    {
        $r = DB::table('campaign_recipients')->where('token', $token)->first();
        abort_if($r === null, 404);
        $contact = Contact::query()->withoutGlobalScopes()->whereKey((int) $r->contact_id)->firstOrFail();
        $contacts->optOut($contact);
        DB::table('campaign_recipients')->where('id', $r->id)->update(['unsubscribed_at' => DB::raw('coalesce(unsubscribed_at, now())')]);
        if ($request->isMethod('post')) {
            return response('', 200); // mail apps' one-click unsubscribe
        }
        $agency = DB::table('agencies')->where('id', $contact->agency_id)->value('name');

        return Inertia::render('campaigns/unsubscribed', ['agency' => $agency]);
    }

    public function image(string $token, MediaStore $store): HttpResponse
    {
        $path = CampaignItem::query()->where('image_token', $token)->value('image_path');
        $bytes = is_string($path) ? $store->get($path) : null;
        abort_if($bytes === null, 404);

        return response($bytes, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=86400']);
    }

    public function partner(string $token, LetterboxOrders $orders): Response
    {
        $order = LetterboxOrder::query()->where('partner_token', $token)->firstOrFail();

        return Inertia::render('campaigns/letterbox-job', [
            'token' => $token,
            'order' => ['piece' => $order->piece === 'postcard' ? 'A6 postcards, two-sided' : 'DL flyers, two-sided', 'quantity' => $order->quantity, 'area' => $order->area,
                'status' => $order->status, 'file' => in_array($order->status, ['paid', 'printing'], true) ? $orders->printFile($order) : null, 'proof' => count($order->proof ?? [])],
        ]);
    }

    public function progress(Request $request, string $token, LetterboxOrders $orders): RedirectResponse
    {
        $order = LetterboxOrder::query()->where('partner_token', $token)->firstOrFail();
        $data = $request->validate(['status' => ['required', 'in:printing,delivered'], 'photos' => ['array', 'max:10'], 'photos.*' => ['image', 'mimes:jpg,jpeg', 'max:10240']]);
        $orders->progress($order, (string) $data['status'], array_values($request->file('photos', [])));

        return back()->with('status', $data['status'] === 'delivered' ? 'Thanks. The agency can see the drop is done.' : 'Marked as printing.');
    }

    /** Opens and clicks build the contact's engagement score (Sprint 33.5); never breaks the redirect or pixel. */
    private static function engage(int $contactId, string $kind): void
    {
        try {
            $contact = Contact::query()->find($contactId);
            if ($contact !== null) {
                app(Engagement::class)->record($contact, $kind);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
