<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Contact\Phone;
use App\Domain\Demo\Demo;
use App\Domain\Messaging\TwilioClient;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Checks the Twilio account and (Sprint 71.13) the Australian bundle for private numbers, and sends a text if a mobile is given. */
class SmsTest implements IntegrationTest
{
    public function run(array $input, User $by): array
    {
        $sid = (string) config('messaging.twilio.account_sid');
        if ($sid === '' || ! filled(config('messaging.twilio.auth_token'))) {
            return ['ok' => false, 'message' => 'Add the Account SID and auth token first, and save.'];
        }
        $real = ! str_starts_with($sid, 'ACdemo'); // demo mode fills in a placeholder account when none is saved
        $checked = '';
        if ($real) {
            $auth = [$sid, (string) config('messaging.twilio.auth_token')];
            $account = Http::timeout(15)->withBasicAuth(...$auth)->get("https://api.twilio.com/2010-04-01/Accounts/{$sid}.json");
            if (! $account->successful()) {
                return ['ok' => false, 'message' => 'Twilio did not accept the Account SID and auth token ('.$account->status().').'];
            }
            if ($account->json('status') !== 'active' || $account->json('type') === 'Trial') {
                return ['ok' => false, 'message' => 'The Twilio account is a trial or not active. Upgrade it so texts reach every number.'];
            }
            $bundle = (string) config('messaging.voice.bundle_sid');
            $address = (string) config('messaging.voice.address_sid');
            if ($bundle !== '' || $address !== '') {
                if ($bundle === '' || $address === '') {
                    return ['ok' => false, 'message' => 'Private numbers need both the bundle (BU…) and its address (AD…).'];
                }
                $b = Http::timeout(15)->withBasicAuth(...$auth)->get('https://numbers.twilio.com/v2/RegulatoryCompliance/Bundles/'.rawurlencode($bundle));
                if (! $b->successful()) {
                    return ['ok' => false, 'message' => 'Twilio could not find the bundle '.$bundle.' on this account ('.$b->status().').'];
                }
                if (! in_array($b->json('status'), ['twilio-approved', 'provisionally-approved'], true)) {
                    return ['ok' => false, 'message' => 'The bundle is "'.(string) $b->json('status').'". Private numbers can be bought once Twilio approves it.'];
                }
                $a = Http::timeout(15)->withBasicAuth(...$auth)->get("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Addresses/".rawurlencode($address).'.json');
                if (! $a->successful()) {
                    return ['ok' => false, 'message' => 'Twilio could not find the address '.$address.' on this account ('.$a->status().').'];
                }
                $checked = ' The Australian bundle and address are approved, so private numbers can be bought.';
            } else {
                $checked = ' Add the Australian bundle and address to give private sellers their own numbers.';
            }
        }
        $mobile = Phone::normalise($input['mobile'] ?? null);
        if ($mobile === null) {
            if (Demo::enabled()) {
                return ['ok' => true, 'message' => ($real ? 'The Twilio account is active.'.$checked.' ' : '').'Demo mode: texts, calls and numbers stay in Messages sent until go-live. Add a mobile to send a test text there.'];
            }

            return ['ok' => true, 'message' => 'The Twilio account is active.'.$checked.' Add a mobile to send a test text.'];
        }
        try {
            app(TwilioClient::class)->send(['To' => $mobile, 'From' => (string) config('messaging.twilio.sms_from'), 'Body' => Brand::name().' test text: text messages work.']);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => mb_substr($e->getMessage(), 0, 300)];
        }

        return ['ok' => true, 'message' => Demo::enabled() ? 'Demo mode: the test text is in Messages sent, not delivered.' : 'Sent a test text to '.Phone::display($mobile).'.'];
    }
}
