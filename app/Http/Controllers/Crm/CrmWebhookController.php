<?php

namespace App\Http\Controllers\Crm;

use App\Domain\Crm\Connectors\CrmConnectors;
use App\Domain\Crm\Connectors\CrmRejected;
use App\Domain\Crm\Connectors\CrmUnavailable;
use App\Domain\Crm\CrmSync;
use App\Domain\Crm\Models\CrmConnection;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Changes pushed by CRMs (Sprint 14.1). VaultRE sends every agency's events to one address and
 * names the account; other CRMs call an address made for each connection.
 */
class CrmWebhookController extends Controller
{
    public function __invoke(Request $request, CrmConnectors $connectors, CrmSync $sync, string $crm, ?string $uuid = null): JsonResponse
    {
        $query = CrmConnection::query()->where('crm', $crm)->whereIn('status', CrmConnection::LIVE);
        $connection = $uuid !== null
            ? $query->where('uuid', $uuid)->first()
            : $query->where('remote_account_id', (string) $request->input('accountid', $request->input('account_id', '')))->first();
        if ($connection === null) {
            return response()->json(['ok' => true, 'ignored' => 'no connection']); // e.g. an agency that disconnected
        }
        $records = $connectors->for($crm)->webhook($connection, $request);
        if ($records === null) {
            return response()->json(['error' => 'bad signature'], 401);
        }
        foreach ($records as $record) {
            try {
                $sync->apply($connection, $record);
            } catch (CrmUnavailable|CrmRejected $e) {
                $sync->failing($connection, $e->getMessage()); // the hourly check picks it up again
            } catch (Throwable $e) {
                report($e);
            }
        }

        return response()->json(['ok' => true, 'records' => count($records)]);
    }
}
