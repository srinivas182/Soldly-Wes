<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Hq\HqSearch;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** "Find anything" in HQ (Sprint 59.1): agencies, people and invoices. */
class HqSearchController extends Controller
{
    public function __invoke(Request $request, HqSearch $search): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:120']]);
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPlatformStaff(), 403);
        $groups = $search->search((string) $data['q']);
        Log::info('HQ search', ['user' => $user->id, 'length' => mb_strlen((string) $data['q']), 'results' => array_sum(array_map(fn ($g) => count($g['items']), $groups))]); // never the words searched

        return response()->json(['groups' => $groups]);
    }
}
