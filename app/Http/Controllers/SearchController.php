<?php

namespace App\Http\Controllers;

use App\Domain\Identity\Area;
use App\Domain\Identity\AreaResolver;
use App\Domain\Shared\Search\GlobalSearch;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/** Search from anywhere in the back office (Sprint 14.7). */
class SearchController extends Controller
{
    public function __invoke(Request $request, GlobalSearch $search, AreaResolver $areas): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:120'], 'area' => ['required', Rule::in(GlobalSearch::AREAS)]]);
        $user = $request->user();
        abort_unless($user instanceof User && $areas->canUse($user, Area::from((string) $data['area'])), 403);
        $groups = $search->search($user, (string) $data['area'], (string) $data['q']);
        Log::info('Search', ['user' => $user->id, 'area' => $data['area'], 'length' => mb_strlen((string) $data['q']), 'results' => array_sum(array_map(fn ($g) => count($g['items']), $groups))]); // never the words searched

        return response()->json(['groups' => $groups]);
    }
}
