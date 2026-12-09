<?php

namespace App\Http\Controllers;

use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Offers;
use App\Domain\Verification\BuyerIdentity;
use App\Domain\Verification\DocumentCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/** The bank sends buyers back here after ConnectID; the document provider posts its result here. */
class VerificationController extends Controller
{
    public function connectIdCallback(Request $request, BuyerIdentity $identity): RedirectResponse
    {
        $state = (string) $request->query('state', '');
        $offerId = Cache::get('connectid:session:'.$state)['offer'] ?? null;
        try {
            $offer = $identity->finishBank($state, $request->query('code') !== null ? (string) $request->query('code') : null, $request->query('error') !== null ? (string) $request->query('error') : null);
        } catch (ValidationException $e) {
            $offer = is_int($offerId) ? Offer::query()->whereKey($offerId)->first() : null;
            $message = collect($e->errors())->flatten()->first() ?? 'Verification did not finish.';

            return $offer !== null ? redirect(Offers::link($offer))->with('status', $message) : redirect('/')->with('status', $message);
        }

        return redirect(Offers::link($offer))->with('status', 'Thanks. Your ID is verified, and the seller can see that.');
    }

    public function documentWebhook(Request $request, DocumentCheck $documents, BuyerIdentity $identity): JsonResponse
    {
        $result = $documents->result($request);
        if ($result === null) {
            return response()->json(['error' => 'bad signature'], 401);
        }
        try {
            $identity->documentResult($result);
        } catch (ValidationException) {
            // A failed check is recorded; the buyer sees it on their offer page.
        }

        return response()->json(['ok' => true]);
    }
}
