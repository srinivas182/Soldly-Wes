<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Contact\Phone;
use App\Domain\Demo\Demo;
use App\Domain\Messaging\TwilioClient;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Checks the Twilio account, and sends a text if a mobile is given. */
class SmsTest implements IntegrationTest
{
    public function run(array $input, User $by): array
    {
        $sid = (string) config('messaging.twilio.account_sid');
        if ($sid === '' || ! filled(config('messaging.twilio.auth_token'))) {
            return ['ok' => false, 'message' => 'Add the Account SID and auth token first, and save.'];
        }
        if (! Demo::enabled()) {
            $account = Http::timeout(15)->withBasicAuth($sid, (string) config('messaging.twilio.auth_token'))->get("https://api.twilio.com/2010-04-01/Accounts/{$sid}.json");
            if (! $account->successful()) {
                return ['ok' => false, 'message' => 'Twilio did not accept the Account SID and auth token ('.$account->status().').'];
            }
            if ($account->json('status') !== 'active' || $account->json('type') === 'Trial') {
                return ['ok' => false, 'message' => 'The Twilio account is a trial or not active. Upgrade it so texts reach every number.'];
            }
        }
        $mobile = Phone::normalise($input['mobile'] ?? null);
        if ($mobile === null) {
            return ['ok' => true, 'message' => Demo::enabled() ? 'Demo mode: texts are captured in Messages sent. Add a mobile to send a test text there.' : 'The Twilio account is active. Add a mobile to send a test text.'];
        }
        try {
            app(TwilioClient::class)->send(['To' => $mobile, 'From' => (string) config('messaging.twilio.sms_from'), 'Body' => Brand::name().' test text: text messages work.']);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => mb_substr($e->getMessage(), 0, 300)];
        }

        return ['ok' => true, 'message' => Demo::enabled() ? 'Demo mode: the test text is in Messages sent, not delivered.' : 'Sent a test text to '.Phone::display($mobile).'.'];
    }
}
