<?php

namespace App\Domain\Integrations;

use App\Domain\Integrations\Tests\AddressTest;
use App\Domain\Integrations\Tests\AiTest;
use App\Domain\Integrations\Tests\EmailTest;
use App\Domain\Integrations\Tests\SmsTest;

/**
 * Every outside service the super admin connects in Admin › Integrations (Sprint 28.1): what it
 * does, where to get the keys, its fields (each mapped to the config value it sets), when it
 * counts as connected, and how to test it.
 *
 * A field: name, label, config (the config key it sets), secret, type (text, password, email,
 * select), options, help, showWhen (other field => allowed values).
 *
 * @phpstan-type Field array{name: string, label: string, config: string, type: string, secret: bool, help: string|null, options: array<string, string>|null, showWhen: array<string, list<string>>|null}
 * @phpstan-type Integration array{key: string, name: string, group: string, summary: string, link: string|null, steps: list<string>, tips: list<string>, fields: list<Field>, required: array<string, list<string>>, switch: string|null, test: class-string|null, test_input: array{name: string, label: string, placeholder: string}|null}
 */
final class IntegrationCatalog
{
    public const GROUPS = [
        'ai' => 'AI',
        'messages' => 'Email and text messages',
        'property' => 'Property data',
    ];

    /**
     * @return array<string, Integration>
     */
    public static function all(): array
    {
        $items = [
            [
                'key' => 'ai',
                'name' => 'AI: writer, buyer assistant and copilot',
                'group' => 'ai',
                'summary' => 'Writes listing headlines and descriptions, answers buyers at any hour, checks wording and photos, and powers the copilot. Without it these are switched off (the demo uses sample answers).',
                'link' => 'https://console.aws.amazon.com/bedrock/home?region=ap-southeast-2',
                'steps' => [
                    'Recommended: Amazon Bedrock, Sydney. Sign in to the AWS console and switch the region to Asia Pacific (Sydney), ap-southeast-2.',
                    'Open Amazon Bedrock › Model access and request Anthropic Claude Sonnet 4.5 and Claude Haiku 4.5. Anthropic asks for a short use-case form the first time.',
                    'Open IAM › Users › Create user (for example soldsolo-bedrock), with no console access. Attach the AmazonBedrockLimitedAccess policy.',
                    'On that user, create an access key ("Application running outside AWS") and paste the key ID and secret below.',
                    'Or Claude API (direct): sign in at platform.claude.com, open API keys, create a key and paste it below. Requests are then processed outside Australia.',
                ],
                'tips' => [
                    'Bedrock with Australian inference profiles keeps every AI request in Sydney and Melbourne, which matches "Your data stays in Australia".',
                    'The Claude API (direct) offers only worldwide or US processing. Using it sends listing details and buyer messages overseas: check the privacy policy says so (APP 8) before switching.',
                    'Expect a few cents per listing. Set a budget alert in AWS Billing or the Claude Console.',
                ],
                'fields' => [
                    ['name' => 'driver', 'label' => 'Provider', 'config' => 'ai.driver', 'type' => 'select',
                        'options' => ['bedrock' => 'Amazon Bedrock, Sydney (recommended)', 'anthropic' => 'Claude API (direct, outside Australia)', 'none' => 'Off']],
                    ['name' => 'bedrock_key', 'label' => 'AWS access key ID', 'config' => 'ai.bedrock.key', 'showWhen' => ['driver' => ['bedrock']]],
                    ['name' => 'bedrock_secret', 'label' => 'AWS secret access key', 'config' => 'ai.bedrock.secret', 'secret' => true, 'showWhen' => ['driver' => ['bedrock']]],
                    ['name' => 'bedrock_region', 'label' => 'AWS region', 'config' => 'ai.bedrock.region', 'help' => 'ap-southeast-2 (Sydney).', 'showWhen' => ['driver' => ['bedrock']]],
                    ['name' => 'anthropic_key', 'label' => 'Claude API key', 'config' => 'ai.anthropic.key', 'secret' => true, 'help' => 'Starts with sk-ant-.', 'showWhen' => ['driver' => ['anthropic']]],
                ],
                'required' => ['bedrock' => ['bedrock_key', 'bedrock_secret'], 'anthropic' => ['anthropic_key']],
                'switch' => 'driver',
                'test' => AiTest::class,
                'test_input' => null,
            ],
            [
                'key' => 'email',
                'name' => 'Email sending',
                'group' => 'messages',
                'summary' => 'Every email SoldSolo sends: sign-in links, receipts, buyer messages, offers, reports.',
                'link' => 'https://app.brevo.com/settings/keys/api',
                'steps' => [
                    'Recommended: Brevo. Sign in at app.brevo.com (or create a free account).',
                    'Open Senders, domains and dedicated IPs › Domains, add soldsolo.com.au and add the DNS records Brevo shows (DKIM, DMARC) in Cloudflare. Wait until the domain shows "Authenticated".',
                    'Open SMTP and API › API keys, select Generate a new API key, name it SoldSolo and paste it below.',
                    'Set the sender address on the authenticated domain, for example noreply@soldsolo.com.au, and save. Then send a test email.',
                ],
                'tips' => [
                    'Brevo\'s free plan sends 300 emails a day; the beta needs more once agencies join, so choose a paid plan before launch.',
                    'Use an address on your own domain as the sender. Gmail and Outlook senders are rejected.',
                    'In demo mode every email is captured in "Messages sent" and never sent, whatever is set here.',
                ],
                'fields' => [
                    ['name' => 'mailer', 'label' => 'Service', 'config' => 'mail.default', 'type' => 'select',
                        'options' => ['brevo' => 'Brevo (API)', 'smtp' => 'SMTP (any provider)', 'log' => 'Off (write to the log only)']],
                    ['name' => 'brevo_key', 'label' => 'Brevo API key', 'config' => 'mail.mailers.brevo.key', 'secret' => true, 'help' => 'Starts with xkeysib-.', 'showWhen' => ['mailer' => ['brevo']]],
                    ['name' => 'smtp_host', 'label' => 'SMTP host', 'config' => 'mail.mailers.smtp.host', 'showWhen' => ['mailer' => ['smtp']]],
                    ['name' => 'smtp_port', 'label' => 'SMTP port', 'config' => 'mail.mailers.smtp.port', 'help' => 'Usually 587.', 'showWhen' => ['mailer' => ['smtp']]],
                    ['name' => 'smtp_username', 'label' => 'SMTP username', 'config' => 'mail.mailers.smtp.username', 'showWhen' => ['mailer' => ['smtp']]],
                    ['name' => 'smtp_password', 'label' => 'SMTP password', 'config' => 'mail.mailers.smtp.password', 'secret' => true, 'showWhen' => ['mailer' => ['smtp']]],
                    ['name' => 'from_address', 'label' => 'Sender address', 'config' => 'mail.from.address', 'type' => 'email', 'help' => 'For example noreply@soldsolo.com.au.'],
                    ['name' => 'from_name', 'label' => 'Sender name', 'config' => 'mail.from.name', 'help' => 'For example SoldSolo.'],
                ],
                'required' => ['brevo' => ['brevo_key', 'from_address'], 'smtp' => ['smtp_host', 'smtp_username', 'smtp_password', 'from_address']],
                'switch' => 'mailer',
                'test' => EmailTest::class,
                'test_input' => null,
            ],
            [
                'key' => 'sms',
                'name' => 'Text messages and WhatsApp',
                'group' => 'messages',
                'summary' => 'Offer and inspection codes, open-home reminders, buyer replies by SMS and WhatsApp, and listing phone lines.',
                'link' => 'https://console.twilio.com',
                'steps' => [
                    'Sign in at console.twilio.com (or create an account) and upgrade it from trial, so texts reach any number.',
                    'Buy an Australian mobile number (Phone Numbers › Buy a number, country Australia, SMS capable). Australia needs a regulatory bundle with the business\'s details first.',
                    'On the console\'s home page copy the Account SID and Auth Token and paste them below with the number in +61 format.',
                    'For WhatsApp, register the same number as a WhatsApp sender in Messaging › Senders and add it below.',
                ],
                'tips' => [
                    'SoldSolo uses Twilio\'s Australian region (Sydney) for messages.',
                    'Without text messages buyers can\'t make an offer or ask for a private inspection, because both need a texted code.',
                    'In demo mode every text is captured in "Messages sent" and never sent.',
                ],
                'fields' => [
                    ['name' => 'account_sid', 'label' => 'Account SID', 'config' => 'messaging.twilio.account_sid', 'help' => 'Starts with AC.'],
                    ['name' => 'auth_token', 'label' => 'Auth token', 'config' => 'messaging.twilio.auth_token', 'secret' => true],
                    ['name' => 'sms_from', 'label' => 'SMS number', 'config' => 'messaging.twilio.sms_from', 'help' => 'For example +61480000000.'],
                    ['name' => 'whatsapp_from', 'label' => 'WhatsApp number (optional)', 'config' => 'messaging.twilio.whatsapp_from'],
                ],
                'required' => ['*' => ['account_sid', 'auth_token', 'sms_from']],
                'switch' => null,
                'test' => SmsTest::class,
                'test_input' => ['name' => 'mobile', 'label' => 'Send a test text to (optional)', 'placeholder' => '0412 345 678'],
            ],
            [
                'key' => 'address',
                'name' => 'Address lookup',
                'group' => 'property',
                'summary' => 'Address suggestions as sellers and agents type, on the price estimate and in Listing Studio.',
                'link' => 'https://addressfinder.com.au',
                'steps' => [
                    'SoldSolo\'s own suburb lookup works without any keys: it suggests suburbs and understands a typed street address.',
                    'For suggestions from the national address file, sign up at addressfinder.com.au and open Account › Credentials.',
                    'Paste the key and secret below, choose Addressfinder and save. Then test.',
                ],
                'tips' => [
                    'If Addressfinder is ever unavailable, SoldSolo falls back to the suburb lookup on its own.',
                    'Addressfinder charges per lookup. The free trial is enough for the beta.',
                ],
                'fields' => [
                    ['name' => 'driver', 'label' => 'Lookup', 'config' => 'valuation.address.driver', 'type' => 'select',
                        'options' => ['suburbs' => 'SoldSolo suburb lookup (no keys)', 'addressfinder' => 'Addressfinder']],
                    ['name' => 'addressfinder_key', 'label' => 'Addressfinder key', 'config' => 'valuation.address.addressfinder.key', 'showWhen' => ['driver' => ['addressfinder']]],
                    ['name' => 'addressfinder_secret', 'label' => 'Addressfinder secret', 'config' => 'valuation.address.addressfinder.secret', 'secret' => true, 'showWhen' => ['driver' => ['addressfinder']]],
                ],
                'required' => ['addressfinder' => ['addressfinder_key', 'addressfinder_secret'], 'suburbs' => []],
                'switch' => 'driver',
                'test' => AddressTest::class,
                'test_input' => null,
            ],
        ];

        $out = [];
        foreach ($items as $item) {
            $item['fields'] = array_values(array_map(fn (array $f) => self::field($f), $item['fields']));
            $out[$item['key']] = $item;
        }

        return $out;
    }

    /**
     * A field with its defaults filled in.
     *
     * @param  array<string, mixed>  $f
     * @return Field
     */
    private static function field(array $f): array
    {
        $secret = ($f['secret'] ?? false) === true;
        $options = is_array($f['options'] ?? null) ? array_map('strval', $f['options']) : null;
        $showWhen = null;
        if (is_array($f['showWhen'] ?? null)) {
            $showWhen = [];
            foreach ($f['showWhen'] as $other => $allowed) {
                $showWhen[(string) $other] = array_values(array_map('strval', (array) $allowed));
            }
        }

        return [
            'name' => (string) $f['name'],
            'label' => (string) $f['label'],
            'config' => (string) $f['config'],
            'type' => is_string($f['type'] ?? null) ? $f['type'] : ($secret ? 'password' : 'text'),
            'secret' => $secret,
            'help' => is_string($f['help'] ?? null) ? $f['help'] : null,
            'options' => $options,
            'showWhen' => $showWhen,
        ];
    }

    /** @return Integration|null */
    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }
}
