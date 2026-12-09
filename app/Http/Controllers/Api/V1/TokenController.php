<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Api\ApiClients;
use App\Domain\Developer\OAuthServer;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The OAuth 2.0 token endpoint.
 * - Clients an agency made (Sprint 5.3): client credentials for a one-hour token.
 * - Developer apps (Sprint 13.1): authorisation code with PKCE and refresh tokens for each
 *   agency that approved the app, and client credentials with the sandbox client.
 */
class TokenController extends Controller
{
    public function __invoke(Request $request, ApiClients $clients, OAuthServer $oauth): JsonResponse
    {
        $id = $request->getUser() ?? (string) $request->input('client_id', '');
        $secret = $request->getPassword() ?? (string) $request->input('client_secret', '');
        $headers = ['Cache-Control' => 'no-store'];

        if ($id !== '' && $oauth->appClient($id) !== null) {
            $result = $oauth->token($id, $secret, $request->only(['grant_type', 'code', 'redirect_uri', 'code_verifier', 'refresh_token', 'scope']));

            return response()->json($result['body'], $result['status'], $headers + ($result['status'] === 401 ? ['WWW-Authenticate' => 'Basic'] : []));
        }
        if ($request->input('grant_type') !== 'client_credentials') {
            return response()->json(['error' => 'unsupported_grant_type'], 400, $headers);
        }
        $token = $id !== '' && $secret !== '' ? $clients->issueToken($id, $secret, $request->input('scope')) : null;

        return $token === null
            ? response()->json(['error' => 'invalid_client'], 401, ['WWW-Authenticate' => 'Basic'] + $headers)
            : response()->json($token, 200, $headers);
    }
}
