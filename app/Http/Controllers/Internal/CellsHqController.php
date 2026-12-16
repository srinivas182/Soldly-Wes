<?php

namespace App\Http\Controllers\Internal;

use App\Domain\Cells\Cell;
use App\Domain\Cells\HqSync;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Receives HQ settings from the home cell (Sprint 49.5). Signed with the shared key; never in the home cell. */
class CellsHqController extends Controller
{
    public function __invoke(Request $request, HqSync $sync): JsonResponse
    {
        $key = (string) config('cell.shared_key');
        $signature = (string) $request->header('X-Cell-Signature', '');
        abort_if($key === '' || Cell::id() === Cell::home() || ! hash_equals(HqSync::sign($request->getContent()), $signature), 403);
        $tables = $request->json('tables');
        abort_unless(is_array($tables), 422);

        return response()->json(['updated' => $sync->receive($tables)]);
    }
}
