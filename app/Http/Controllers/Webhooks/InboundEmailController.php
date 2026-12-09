<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Inbox\Email\InboundEmail;
use App\Domain\Inbox\Email\SnsVerifier;
use App\Domain\Shared\Aws\SignatureV4;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Emails received by Amazon SES (Sydney) for the inbox domain, delivered through SNS. Small emails
 * come inside the notification; larger ones are read from SES's S3 bucket (also in Sydney).
 */
class InboundEmailController extends Controller
{
    public function __invoke(Request $request, SnsVerifier $sns, InboundEmail $inbound): JsonResponse
    {
        /** @var array<string, mixed> $message */
        $message = (array) json_decode($request->getContent(), true);
        if (! $sns->verify($message) || (string) ($message['TopicArn'] ?? '') !== (string) config('inbox.sns_topic_arn')) {
            return response()->json(['error' => 'invalid_signature'], 403);
        }
        if (($message['Type'] ?? '') === 'SubscriptionConfirmation') {
            $url = (string) ($message['SubscribeURL'] ?? '');
            if (SnsVerifier::isAmazonUrl($url)) {
                Http::timeout(10)->get($url);
            }

            return response()->json(['result' => 'subscribed']);
        }
        if (($message['Type'] ?? '') !== 'Notification') {
            return response()->json(['result' => 'ignored']);
        }

        /** @var array<string, mixed> $notice */
        $notice = (array) json_decode((string) ($message['Message'] ?? ''), true);
        if (($notice['notificationType'] ?? '') !== 'Received') {
            return response()->json(['result' => 'ignored']);
        }
        $mailId = (string) ($notice['mail']['messageId'] ?? $message['MessageId'] ?? '');
        if ($mailId === '' || DB::table('partner_inbound_events')->where('partner', 'ses')->where('event_id', $mailId)->exists()) {
            return response()->json(['result' => 'duplicate']);
        }

        $raw = $this->content($notice);
        if ($raw === null) {
            return response()->json(['error' => 'no_content'], 422);
        }
        /** @var list<string> $recipients */
        $recipients = array_values(array_map('strval', (array) ($notice['receipt']['recipients'] ?? $notice['mail']['destination'] ?? [])));
        $results = $inbound->handle($raw, $recipients);
        DB::table('partner_inbound_events')->insertOrIgnore(['partner' => 'ses', 'event_id' => mb_substr($mailId, 0, 80), 'type' => 'email', 'created_at' => now()]);

        return response()->json(['result' => $results]);
    }

    /**
     * @param  array<string, mixed>  $notice
     */
    private function content(array $notice): ?string
    {
        /** @var array<string, mixed> $action */
        $action = (array) ($notice['receipt']['action'] ?? []);
        if (isset($notice['content']) && is_string($notice['content'])) {
            return strtoupper((string) ($action['encoding'] ?? 'UTF8')) === 'BASE64' ? (base64_decode($notice['content'], true) ?: null) : $notice['content'];
        }
        if (($action['type'] ?? '') !== 'S3' || ! is_string($action['bucketName'] ?? null) || ! is_string($action['objectKey'] ?? null)) {
            return null;
        }
        $region = (string) config('inbox.s3.region');
        $url = 'https://'.$action['bucketName'].'.s3.'.$region.'.amazonaws.com/'.implode('/', array_map('rawurlencode', explode('/', $action['objectKey'])));
        $signer = new SignatureV4((string) config('inbox.s3.key'), (string) config('inbox.s3.secret'), $region, 's3');
        $response = Http::timeout(20)->withHeaders($signer->headers('GET', $url, [], ''))->get($url);

        return $response->successful() ? $response->body() : null;
    }
}
