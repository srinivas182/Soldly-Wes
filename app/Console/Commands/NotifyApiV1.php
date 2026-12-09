<?php

namespace App\Console\Commands;

use App\Domain\Agency\Models\Agency;
use App\Domain\Api\Models\ApiClient;
use App\Domain\Api\V2\Notifications\ApiV1Retiring;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Monthly: partners still calling API v1 are told what to change before it ends (Sprint 13.2). */
class NotifyApiV1 extends Command
{
    protected $signature = 'soldly:api:v1-notice';

    protected $description = 'Remind partners still using API v1 that it is ending';

    public function handle(): int
    {
        $sunset = Carbon::parse((string) config('soldly.api.v1_sunset'))->format('j F Y');
        $calls = DB::table('api_request_logs')->where('path', 'like', '/api/v1/%')->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('api_client_id, count(*) as n')->groupBy('api_client_id')->pluck('n', 'api_client_id');
        $sent = 0;
        foreach (ApiClient::query()->with('developerApp.developer.user')->whereIn('id', $calls->keys())->where('status', 'active')->get() as $client) {
            $n = (int) $calls[$client->id];
            $developer = $client->developerApp?->developer?->user;
            if ($developer instanceof User) {
                $developer->notify(new ApiV1Retiring($client->name, $n, $sunset, false));
                $sent++;
            } elseif ($client->agency_id !== null && ($agency = Agency::query()->whereKey($client->agency_id)->first()) !== null && ! $agency->is_sandbox) {
                Notification::send($agency->principals(), new ApiV1Retiring($client->name, $n, $sunset, true));
                $sent++;
            }
        }
        $this->info("{$sent} reminders sent.");

        return self::SUCCESS;
    }
}
