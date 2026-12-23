<?php

namespace App\Domain\Integrations\Tests;

use App\Domain\Demo\Demo;
use App\Domain\Demo\DemoMailTransport;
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
                return ['ok' => false, 'message' => 'Brevo did not accept the API key ('.$account->status().self::reason($account->json('message')).'). Copy it again from SMTP and API › API keys, and check Security › Authorised IPs in Brevo.'];
            }
        }
        // Sprint 54.2 (owner, 23 Dec 2026): the admin's sign-in email may not be a real inbox, so the test can go anywhere.
        $to = is_string($input['to'] ?? null) && $input['to'] !== '' ? $input['to'] : $by->email;
        try {
            Mail::raw('This is a test email from '.Brand::name()."'s Integrations page. If you can read it, email sending works.", function ($message) use ($to): void {
                $message->to($to)->subject(Brand::name().' test email');
            });
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'The test email was not sent: '.mb_substr($e->getMessage(), 0, 200)];
        }

        if (! Demo::enabled()) {
            return ['ok' => true, 'message' => "Sent a test email to {$to}. Check the inbox (and spam)."];
        }
        $real = filled(config('mail.mailers.demo.real'));
        $madeUp = ! DemoMailTransport::isReal($to);

        return ['ok' => true, 'message' => match (true) {
            $real && ! $madeUp => "Test site: sent a test email for real to {$to}, with a copy in Messages sent. Check the inbox (and spam).",
            $real => "Test site: {$to} is a made-up address, so the test email is only in Messages sent. Enter a real inbox above.",
            default => "Test site: the test email to {$to} is only in Messages sent. Set \"On the test site\" to send emails for real and save.",
        }];
    }

    /** Brevo's own reason, such as an unrecognised IP address (Sprint 54.2). */
    private static function reason(mixed $message): string
    {
        return is_string($message) && $message !== '' ? ': '.mb_substr($message, 0, 160) : '';
    }
}
