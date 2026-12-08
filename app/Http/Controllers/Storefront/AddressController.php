<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Geo\Address\AddressLookup;
use App\Domain\Geo\Address\AddressSuggestion;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Address suggestions while someone types in the estimate form.
 */
class AddressController extends Controller
{
    public function __invoke(Request $request, AddressLookup $lookup): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        if (mb_strlen($query) < 2 || mb_strlen($query) > 120) {
            return response()->json(['data' => []]);
        }

        return response()->json([
            'data' => array_map(fn (AddressSuggestion $s) => $s->toArray(), $lookup->suggest($query, 8)),
        ]);
    }
}
