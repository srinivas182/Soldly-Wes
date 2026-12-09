<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Api\ApiClients;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** OAuth 2.0 client credentials: a client ID and secret for a one-hour access token. */
class TokenController extends Controller
{
    public function __invoke(Request $request, ApiClients $clients): JsonResponse
    {
        if ($request->input('grant_type') !== 'client_credentials') {
            return response()->json(['error' => 'unsupported_grant_type'], 400);
        }
        $id = $request->getUser() ?? (string) $request->input('client_id', '');
        $secret = $request->getPassword() ?? (string) $request->input('client_secret', '');
        $token = $id !== '' && $secret !== '' ? $clients->issueToken($id, $secret, $request->input('scope')) : null;

        return $token === null
            ? response()->json(['error' => 'invalid_client'], 401, ['WWW-Authenticate' => 'Basic'])
            : response()->json($token, 200, ['Cache-Control' => 'no-store']);
    }
}
