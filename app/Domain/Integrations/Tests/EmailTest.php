<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Demo\Demo;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Checks the Brevo key, then sends a short email to the signed-in admin. */
class EmailTest implements IntegrationTest
{
    public function run(array $input, User $by): array
    {
        $mailer = (string) config('mail.default');
        if (! in_array($mailer, ['brevo', 'smtp', 'demo'], true)) {
            return ['ok' => false, 'message' => 'Choose Brevo or SMTP first, and save.'];
        }
        if ($mailer === 'brevo' || (Demo::enabled() && filled(config('mail.mailers.brevo.key')))) {
            $account = Http::timeout(15)->withHeaders(['api-key' => (string) config('mail.mailers.brevo.key')])->acceptJson()->get('https://api.brevo.com/v3/account');
            if (! $account->successful()) {
                return ['ok' => false, 'message' => 'Brevo did not accept the API key ('.$account->status().'). Copy it again from SMTP and API › API keys.'];
            }
        }
        try {
            Mail::raw('This is a test email from '.Brand::name()."'s Integrations page. If you can read it, email sending works.", function ($message) use ($by): void {
                $message->to($by->email)->subject(Brand::name().' test email');
            });
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'The test email was not sent: '.mb_substr($e->getMessage(), 0, 200)];
        }

        return Demo::enabled()
            ? ['ok' => true, 'message' => "Demo mode: the test email to {$by->email} is in Messages sent, not delivered. Real emails go out once demo mode is off."]
            : ['ok' => true, 'message' => "Sent a test email to {$by->email}. Check the inbox (and spam)."];
    }
}
