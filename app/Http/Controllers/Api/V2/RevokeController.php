<?php

namespace App\Http\Controllers\Api\V2;

use App\Domain\Api\Models\ApiClient;
use App\Domain\Developer\OAuthServer;
use App\Domain\Sre\SreConnect;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Token revocation (RFC 7009) for partner apps (Sprint 63.1): socialrealestate.ai calls it when an agency
 * disconnects there, so Soldly shows the connection as ended. Answers 200 whether or not the token was
 * known, as the RFC asks; a wrong client is 401.
 */
class RevokeController extends Controller
{
    public function __invoke(Request $request, OAuthServer $oauth, SreConnect $sre): JsonResponse
    {
        $id = $request->getUser() ?? (string) $request->input('client_id', '');
        $secret = $request->getPassword() ?? (string) $request->input('client_secret', '');
        $client = $id !== '' ? $oauth->appClient($id) : null;
        if ($client === null || ! $client->checkSecret($secret)) {
            return response()->json(['error' => 'invalid_client'], 401, ['WWW-Authenticate' => 'Basic']);
        }

        $hash = hash('sha256', (string) $request->input('token', ''));
        $grantId = DB::table('api_refresh_tokens')->where('token_hash', $hash)->value('api_client_id')
            ?? DB::table('api_tokens')->where('token_hash', $hash)->value('api_client_id');
        $grant = $grantId !== null ? ApiClient::query()->whereKey((int) $grantId)->first() : null;

        if ($grant !== null && $grant->developer_app_id === $client->developer_app_id && $grant->isActive()) {
            if ($sre->isSre($grant)) {
                $sre->disconnect($grant, null, 'Disconnected on socialrealestate.ai.');
            } else {
                $grant->forceFill(['status' => 'disabled'])->save();
                DB::table('api_tokens')->where('api_client_id', $grant->id)->delete();
                DB::table('api_refresh_tokens')->where('api_client_id', $grant->id)->delete();
            }
        }

        return response()->json([], 200, ['Cache-Control' => 'no-store']);
    }
}
