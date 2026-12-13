<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Inbox\Email\SnsVerifier;
use App\Domain\Messaging\DeliveryReports;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Amazon SES bounces and complaints, delivered through SNS (Sprint 33.6). Signed by AWS. */
class SesEventsController extends Controller
{
    public function __invoke(Request $request, SnsVerifier $sns, DeliveryReports $reports): JsonResponse
    {
        /** @var array<string, mixed> $message */
        $message = (array) json_decode($request->getContent(), true);
        $topic = (string) config('inbox.ses_events_topic_arn');
        if ($topic === '' || ! $sns->verify($message) || (string) ($message['TopicArn'] ?? '') !== $topic) {
            return response()->json(['error' => 'invalid_signature'], 403);
        }
        if (($message['Type'] ?? '') === 'SubscriptionConfirmation') {
            $url = (string) ($message['SubscribeURL'] ?? '');
            if (SnsVerifier::isAmazonUrl($url)) {
                Http::timeout(10)->get($url);
            }

            return response()->json(['result' => 'subscribed']);
        }
        $id = (string) ($message['MessageId'] ?? '');
        if (($message['Type'] ?? '') !== 'Notification' || $id === '') {
            return response()->json(['result' => 'ignored']);
        }
        if (DB::table('partner_inbound_events')->where('partner', 'ses-events')->where('event_id', $id)->exists()) {
            return response()->json(['result' => 'duplicate']);
        }
        /** @var array<string, mixed> $notice */
        $notice = (array) json_decode((string) ($message['Message'] ?? ''), true);
        $result = $reports->handle($notice);
        DB::table('partner_inbound_events')->insertOrIgnore(['partner' => 'ses-events', 'event_id' => mb_substr($id, 0, 80), 'type' => $result, 'created_at' => now()]);

        return response()->json(['result' => $result]);
    }
}
