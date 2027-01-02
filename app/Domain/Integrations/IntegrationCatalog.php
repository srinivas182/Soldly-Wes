<?php

namespace App\Domain\Integrations;

use App\Domain\Integrations\Tests\AbrTest;
use App\Domain\Integrations\Tests\AddressTest;
use App\Domain\Integrations\Tests\AiTest;
use App\Domain\Integrations\Tests\AutoenhanceTest;
use App\Domain\Integrations\Tests\DomainApiTest;
use App\Domain\Integrations\Tests\EmailTest;
use App\Domain\Integrations\Tests\HeyGenTest;
use App\Domain\Integrations\Tests\MetaTest;
use App\Domain\Integrations\Tests\PrivateNumbersTest;
use App\Domain\Integrations\Tests\SmsTest;
use App\Domain\Integrations\Tests\SpacesTest;
use App\Domain\Integrations\Tests\SreTest;
use App\Domain\Integrations\Tests\StripeTest;
use App\Domain\Integrations\Tests\TurnstileTest;
use App\Domain\Voice\Providers\PhoneProviders;
use App\Support\Brand;

/**
 * Every outside service the super admin connects in Admin › Integrations (Sprint 28.1): what it
 * does, where to get the keys, its fields (each mapped to the config value it sets), when it
 * counts as connected, and how to test it.
 *
 * A field: name, label, config (the config key it sets), secret, type (text, password, email,
 * select), options, help, showWhen (other field => allowed values).
 *
 * @phpstan-type Field array{name: string, label: string, config: string, type: string, secret: bool, help: string|null, options: array<string, string>|null, showWhen: array<string, list<string>>|null, cast: string|null, readonly: bool}
 * @phpstan-type Integration array{key: string, name: string, group: string, summary: string, link: string|null, steps: list<string>, tips: list<string>, fields: list<Field>, required: array<string, list<string>>, switch: string|null, test: class-string|null, test_input: array{name: string, label: string, placeholder: string}|null}
 */
final class IntegrationCatalog
{
    public const GROUPS = [
        'ai' => 'AI',
        'messages' => 'Email and text messages',
        'payments' => 'Payments',
        'security' => 'Sign-in and security',
        'property' => 'Property data',
        'storage' => 'Storage and backups',
        'marketing' => 'Marketing',
        'calendars' => 'Calendars and CRMs',
        'partners' => 'Partners',
    ];

    /**
     * @return array<string, Integration>
     */
    public static function all(): array
    {
        $items = [
            [
                'key' => 'ai',
                'name' => 'AI: writer, buyer assistant and Ask '.Brand::name(),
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
                    'Bedrock with Australian inference profiles keeps every AI request in Sydney and Melbourne. With the Claude API, requests are processed overseas (mainly the United States); the privacy policy and collection notice say which, automatically.',
                    'The Claude API (direct) offers only worldwide or US processing. Using it sends listing details and buyer messages overseas: check the privacy policy says so (APP 8) before switching.',
                    'Expect a few cents per listing. Set a budget alert in AWS Billing or the Claude Console.',
                ],
                'fields' => [
                    ['name' => 'driver', 'label' => 'Provider', 'config' => 'ai.driver', 'type' => 'select',
                        'options' => ['anthropic' => 'Claude API (recommended)', 'bedrock' => 'Amazon Bedrock, Sydney', 'none' => 'Off']], // owner decision 13 Dec 2026: Claude API directly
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
                'summary' => 'Every email '.Brand::name().' sends: sign-in links, receipts, buyer messages, offers, reports.',
                'link' => 'https://app.brevo.com/settings/keys/api',
                'steps' => [
                    'Recommended: Brevo. Sign in at app.brevo.com (or create a free account).',
                    'Open Senders, domains and dedicated IPs › Domains, add '.Brand::domain().' and add the DNS records Brevo shows (DKIM, DMARC) in Cloudflare. Wait until the domain shows "Authenticated".',
                    'Open SMTP and API › API keys, select Generate a new API key, name it '.Brand::name().' and paste it below.',
                    'Set the sender address on the authenticated domain, for example noreply@'.Brand::domain().', and save. Then send a test email.',
                ],
                'tips' => [
                    'Brevo\'s free plan sends 300 emails a day; the beta needs more once agencies join, so choose a paid plan before launch.',
                    'Use an address on your own domain as the sender. Gmail and Outlook senders are rejected.',
                    'On the test site (demo mode) emails are kept in "Messages sent" unless "On the test site" is set to send them for real.',
                ],
                'fields' => [
                    ['name' => 'mailer', 'label' => 'Service', 'config' => 'mail.default', 'type' => 'select',
                        'options' => ['brevo' => 'Brevo (API)', 'smtp' => 'SMTP (any provider)', 'log' => 'Off (write to the log only)']],
                    ['name' => 'brevo_key', 'label' => 'Brevo API key', 'config' => 'mail.mailers.brevo.key', 'secret' => true, 'help' => 'Starts with xkeysib-.', 'showWhen' => ['mailer' => ['brevo']]],
                    ['name' => 'smtp_host', 'label' => 'SMTP host', 'config' => 'mail.mailers.smtp.host', 'showWhen' => ['mailer' => ['smtp']]],
                    ['name' => 'smtp_port', 'label' => 'SMTP port', 'config' => 'mail.mailers.smtp.port', 'help' => 'Usually 587.', 'showWhen' => ['mailer' => ['smtp']]],
                    ['name' => 'smtp_username', 'label' => 'SMTP username', 'config' => 'mail.mailers.smtp.username', 'showWhen' => ['mailer' => ['smtp']]],
                    ['name' => 'smtp_password', 'label' => 'SMTP password', 'config' => 'mail.mailers.smtp.password', 'secret' => true, 'showWhen' => ['mailer' => ['smtp']]],
                    ['name' => 'from_address', 'label' => 'Sender address', 'config' => 'mail.from.address', 'type' => 'email', 'help' => 'For example noreply@'.Brand::domain().'.'],
                    ['name' => 'from_name', 'label' => 'Sender name', 'config' => 'mail.from.name', 'help' => 'For example '.Brand::name().'.'],
                    // Sprint 53.2 (owner, 22 Dec 2026): real emails on the test site, set here instead of the server.
                    ['name' => 'demo_real_email', 'label' => 'On the test site', 'config' => 'soldly.demo.real_email', 'type' => 'select', 'cast' => 'bool',
                        'options' => ['no' => 'Keep emails in Messages sent only', 'yes' => 'Send emails for real (to real addresses)'],
                        'help' => 'Only used while the site is the test site (demo mode). Made-up .test addresses are never emailed.'],
                ],
                'required' => ['brevo' => ['brevo_key', 'from_address'], 'smtp' => ['smtp_host', 'smtp_username', 'smtp_password', 'from_address']],
                'switch' => 'mailer',
                'test' => EmailTest::class,
                'test_input' => ['name' => 'to', 'label' => 'Send the test email to (optional)', 'placeholder' => 'Your own inbox; blank sends to your sign-in email'],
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
                    'For private numbers (one per private seller\'s listing): open Phone Numbers › Regulatory Compliance › Bundles, copy the approved Australian mobile bundle (BU…) and its address (AD…), and paste both below. Test checks that Twilio has approved them.',
                ],
                'tips' => [
                    Brand::name().' uses Twilio\'s Australian region (Sydney) for messages.',
                    'Without text messages buyers can\'t make an offer or ask for a private inspection, because both need a texted code.',
                    'In demo mode every text is captured in "Messages sent" and never sent.',
                ],
                'fields' => [
                    ['name' => 'account_sid', 'label' => 'Account SID', 'config' => 'messaging.twilio.account_sid', 'help' => 'Starts with AC.'],
                    ['name' => 'auth_token', 'label' => 'Auth token', 'config' => 'messaging.twilio.auth_token', 'secret' => true],
                    ['name' => 'sms_from', 'label' => 'SMS number', 'config' => 'messaging.twilio.sms_from', 'help' => 'For example +61480000000.'],
                    ['name' => 'whatsapp_from', 'label' => 'WhatsApp number (optional)', 'config' => 'messaging.twilio.whatsapp_from'],
                    // Sprint 71.13: private numbers need Twilio's Australian bundle; set here instead of the server file
                    ['name' => 'bundle_sid', 'label' => 'Australian regulatory bundle (for private numbers)', 'config' => 'messaging.voice.bundle_sid', 'help' => 'Starts with BU.'],
                    ['name' => 'address_sid', 'label' => 'Bundle address (for private numbers)', 'config' => 'messaging.voice.address_sid', 'help' => 'Starts with AD.'],
                ],
                'required' => ['*' => ['account_sid', 'auth_token', 'sms_from']],
                'switch' => null,
                'test' => SmsTest::class,
                'test_input' => ['name' => 'mobile', 'label' => 'Send a test text to (optional)', 'placeholder' => '0412 345 678'],
            ],
            [
                // Sprint 73.1: private sellers' numbers from Twilio or Plivo; Wes chooses which one is on.
                'key' => 'private_numbers',
                'name' => 'Private numbers',
                'group' => 'messages',
                'summary' => 'Private sellers\' phone numbers: one shared number with a code for every listing, or a listing\'s own number. From Twilio or Plivo.',
                'link' => 'https://console.plivo.com',
                'steps' => [
                    'Choose who supplies private sellers\' numbers. Numbers already set up stay with their provider.',
                    'Twilio: the keys are under Text messages. Buy one Australian mobile number for all private listings (the shared number), set "A call comes in" to '.url('/webhooks/twilio/voice').' and "A message comes in" to '.url('/webhooks/twilio/messages').', and paste it below.',
                    'Plivo: sign in at console.plivo.com and copy the Auth ID and Auth token from the overview page.',
                    'Plivo: under Voice > Applications create an application with the answer URL '.url('/webhooks/plivo/voice').', the hangup URL '.url('/webhooks/plivo/voice/status').' and the message URL '.url('/webhooks/plivo/messages').' (all POST). Paste its ID below.',
                    'Plivo: buy one Australian mobile number (Phone Numbers > Buy), link it to that application, and paste it below as the shared number. Australian numbers need Plivo\'s compliance approval first.',
                    'Save, then Test. Test checks every provider that has keys, so both can be tried before Wes chooses.',
                ],
                'tips' => [
                    'List prices (US$, 2 Jan 2027): a number is 8.25 a month at Twilio and 5.00 at Plivo; putting a call through to a mobile is about 0.075 and 0.073 a minute; a text out 0.0515 and 0.0451.',
                    'With the shared number, a listing costs only its calls and texts: about US$2.40 in a typical month.',
                    'In demo mode calls and texts are captured and never sent; Test only reads the accounts.',
                ],
                'fields' => [
                    ['name' => 'provider', 'label' => 'Provider for new private numbers', 'config' => 'messaging.voice.provider', 'type' => 'select', 'options' => PhoneProviders::options()],
                    ['name' => 'twilio_shared', 'label' => 'Twilio shared number', 'config' => 'messaging.voice.shared_number', 'help' => 'For example +61480000000.'],
                    ['name' => 'plivo_auth_id', 'label' => 'Plivo Auth ID', 'config' => 'messaging.plivo.auth_id', 'help' => 'Starts with MA or SA.'],
                    ['name' => 'plivo_auth_token', 'label' => 'Plivo Auth token', 'config' => 'messaging.plivo.auth_token', 'secret' => true],
                    ['name' => 'plivo_app_id', 'label' => 'Plivo application ID', 'config' => 'messaging.plivo.app_id'],
                    ['name' => 'plivo_shared', 'label' => 'Plivo shared number', 'config' => 'messaging.plivo.shared_number', 'help' => 'For example +61480000000.'],
                    ['name' => 'plivo_compliance', 'label' => 'Plivo Australian compliance ID (for a listing\'s own number)', 'config' => 'messaging.plivo.compliance_id'],
                ],
                'required' => ['twilio' => ['twilio_shared'], 'plivo' => ['plivo_auth_id', 'plivo_auth_token', 'plivo_app_id', 'plivo_shared']],
                'switch' => 'provider',
                'test' => PrivateNumbersTest::class,
                'test_input' => null,
            ],
            [
                'key' => 'address',
                'name' => 'Address lookup',
                'group' => 'property',
                'summary' => 'Address suggestions as sellers and agents type, on the price estimate and in Listing Studio.',
                'link' => 'https://addressfinder.com.au',
                'steps' => [
                    Brand::name().'\'s own suburb lookup works without any keys: it suggests suburbs and understands a typed street address.',
                    'For suggestions from the national address file, sign up at addressfinder.com.au and open Account › Credentials.',
                    'Paste the key and secret below, choose Addressfinder and save. Then test.',
                ],
                'tips' => [
                    'If Addressfinder is ever unavailable, '.Brand::name().' falls back to the suburb lookup on its own.',
                    'Addressfinder charges per lookup. The free trial is enough for the beta.',
                ],
                'fields' => [
                    ['name' => 'driver', 'label' => 'Lookup', 'config' => 'valuation.address.driver', 'type' => 'select',
                        'options' => ['suburbs' => Brand::name().' suburb lookup (no keys)', 'addressfinder' => 'Addressfinder']],
                    ['name' => 'addressfinder_key', 'label' => 'Addressfinder key', 'config' => 'valuation.address.addressfinder.key', 'showWhen' => ['driver' => ['addressfinder']]],
                    ['name' => 'addressfinder_secret', 'label' => 'Addressfinder secret', 'config' => 'valuation.address.addressfinder.secret', 'secret' => true, 'showWhen' => ['driver' => ['addressfinder']]],
                ],
                'required' => ['addressfinder' => ['addressfinder_key', 'addressfinder_secret'], 'suburbs' => []],
                'switch' => 'driver',
                'test' => AddressTest::class,
                'test_input' => null,
            ],
            [
                'key' => 'sre',
                'name' => 'socialrealestate.ai',
                'group' => 'partners',
                'summary' => 'Listings to socialrealestate.ai, '.Brand::name().'\'s marketing and listing partner; members\' plans and enquiries back from SRE.',
                'link' => 'https://socialrealestate.ai',
                'steps' => [
                    'On socialrealestate.ai, open the partner settings for '.Brand::name().' and copy '.Brand::name().'\'s client ID and client secret.',
                    'Copy the signing secret SRE uses for the events it sends to '.Brand::name().'.',
                    'Paste them below, save, and press Test connection.',
                    'If the test says SRE has no access to '.Brand::name().'\'s listings yet, run php artisan soldly:sre:install once on the server and give SRE the secrets it prints (shown once).',
                ],
                'tips' => [
                    (Brand::name().' and socialrealestate.ai are separate businesses; this only connects the two systems.'),
                    'Super admins are emailed (at most once a day) if listing updates to SRE keep failing.',
                    'In demo mode '.Brand::name().' does not contact socialrealestate.ai.',
                ],
                'fields' => [
                    ['name' => 'base_url', 'label' => 'SRE address', 'config' => 'sre.base_url', 'help' => 'Usually https://socialrealestate.ai'],
                    ['name' => 'client_id', 'label' => Brand::name().'\'s client ID on SRE', 'config' => 'sre.client_id'],
                    ['name' => 'client_secret', 'label' => Brand::name().'\'s client secret on SRE', 'config' => 'sre.client_secret', 'secret' => true],
                    ['name' => 'events_secret', 'label' => 'Signing secret for SRE\'s events', 'config' => 'sre.events_secret', 'secret' => true],
                    ['name' => 'website', 'label' => 'SRE\'s public website', 'config' => 'sre.partner.website', 'help' => 'Where the Partner badge links. Usually https://socialrealestate.ai'],
                    ['name' => 'legal_name', 'label' => 'SRE\'s legal business name', 'config' => 'sre.partner.legal_name', 'help' => 'Shown in the footer and privacy notice, so everyone can see SRE is a separate business.'],
                    ['name' => 'abn', 'label' => 'SRE\'s ABN', 'config' => 'sre.partner.abn'],
                    ['name' => 'support_email', 'label' => 'SRE\'s support email', 'config' => 'sre.partner.support_email', 'help' => 'Where questions about SRE accounts, plans and SRE invoices go.'],
                    ['name' => 'logo_url', 'label' => 'SRE\'s logo (https link)', 'config' => 'sre.partner.logo_url', 'help' => 'Shown in the Partner badge. Leave empty to show the name instead.'],
                ],
                'required' => ['*' => ['base_url', 'client_id', 'client_secret', 'events_secret']],
                'switch' => null,
                'test' => SreTest::class,
                'test_input' => null,
            ],
            [
                'key' => 'stripe',
                'name' => 'Stripe payments',
                'group' => 'payments',
                'summary' => 'Seller packages, agency plans, Get Help jobs, refunds, and payouts to agencies through Stripe Connect.',
                'link' => 'https://dashboard.stripe.com/apikeys',
                'steps' => [
                    'Sign in at dashboard.stripe.com. For the beta keep "Test mode" on (top right); switch to live keys only at launch.',
                    'Open Developers › API keys. Copy the publishable key (pk_…) and reveal and copy the secret key (sk_…).',
                    'Open Developers › Webhooks › Add endpoint: https://'.Brand::domain().'/webhooks/stripe. Select the events checkout.session.completed, checkout.session.async_payment_succeeded, charge.refunded, customer.subscription.created, customer.subscription.updated, customer.subscription.deleted, invoice.paid, invoice.payment_failed, account.updated and account.application.deauthorized. Also tick "Listen to events on Connected accounts".',
                    'Copy the endpoint\'s signing secret (whsec_…) and paste all three below. Then test.',
                    'For agency payouts, open Settings › Connect and finish the platform profile.',
                ],
                'tips' => [
                    'Test card: 4242 4242 4242 4242, any future date, any CVC.',
                    'Several webhook secrets can be pasted, separated by commas (for example the platform and Connect endpoints).',
                    'In demo mode only test keys (sk_test_…) reach Stripe; anything else is captured.',
                ],
                'fields' => [
                    ['name' => 'key', 'label' => 'Publishable key', 'config' => 'services.stripe.key', 'help' => 'Starts with pk_test_ or pk_live_.'],
                    ['name' => 'secret', 'label' => 'Secret key', 'config' => 'services.stripe.secret', 'secret' => true, 'help' => 'Starts with sk_test_ or sk_live_.'],
                    ['name' => 'webhook_secrets', 'label' => 'Webhook signing secrets', 'config' => 'services.stripe.webhook_secrets', 'secret' => true, 'cast' => 'csv', 'help' => 'whsec_…, separated by commas.'],
                ],
                'required' => ['*' => ['key', 'secret', 'webhook_secrets']],
                'switch' => null,
                'test' => StripeTest::class,
                'test_input' => null,
            ],
            [
                'key' => 'google',
                'name' => 'Google sign-in',
                'group' => 'security',
                'summary' => '"Continue with Google" on the sign-in and sign-up pages.',
                'link' => 'https://console.cloud.google.com/apis/credentials',
                'steps' => [
                    'Sign in at console.cloud.google.com and create (or choose) a project for '.Brand::name().'.',
                    'Open APIs and services › OAuth consent screen: app name '.Brand::name().', support email, the domain '.Brand::domain().', and publish it.',
                    'Open Credentials › Create credentials › OAuth client ID › Web application. Add the authorised redirect URI https://'.Brand::domain().'/auth/google/callback.',
                    'Paste the client ID and secret below and save. Then sign out and try "Continue with Google".',
                ],
                'tips' => ['Google has no test call for this: signing in with Google is the test.'],
                'fields' => [
                    ['name' => 'client_id', 'label' => 'Client ID', 'config' => 'services.google.client_id', 'help' => 'Ends with .apps.googleusercontent.com.'],
                    ['name' => 'client_secret', 'label' => 'Client secret', 'config' => 'services.google.client_secret', 'secret' => true],
                ],
                'required' => ['*' => ['client_id', 'client_secret']],
                'switch' => null,
                'test' => null,
                'test_input' => null,
            ],
            [
                'key' => 'turnstile',
                'name' => 'Bot protection (Cloudflare Turnstile)',
                'group' => 'security',
                'summary' => 'Stops bots on public forms: enquiries, estimates, sign-up and sign-in links.',
                'link' => 'https://dash.cloudflare.com/?to=/:account/turnstile',
                'steps' => [
                    'Sign in at dash.cloudflare.com and open Turnstile › Add widget.',
                    'Name it '.Brand::name().', add the hostnames '.Brand::domain().', homes.'.Brand::domain().' and the storefront domains, and choose "Managed".',
                    'Copy the site key and secret key and paste them below. Then test.',
                ],
                'tips' => ['Needed before going live; optional for the beta.'],
                'fields' => [
                    ['name' => 'site_key', 'label' => 'Site key', 'config' => 'services.turnstile.site_key'],
                    ['name' => 'secret_key', 'label' => 'Secret key', 'config' => 'services.turnstile.secret_key', 'secret' => true],
                ],
                'required' => ['*' => ['site_key', 'secret_key']],
                'switch' => null,
                'test' => TurnstileTest::class,
                'test_input' => null,
            ],
            [
                'key' => 'domain_api',
                'name' => 'Domain API (price estimates)',
                'group' => 'property',
                'summary' => 'Property price estimates from Domain\'s data on the free estimate. Without it, estimates use suburb medians.',
                'link' => 'https://developer.domain.com.au',
                'steps' => [
                    'Sign in at developer.domain.com.au and create a project for '.Brand::name().'.',
                    'Add the Properties and Locations API (and price estimates, if Domain has approved it for the project).',
                    'Open Credentials, create an OAuth client (client credentials) and paste the client ID and secret below. Then test.',
                ],
                'tips' => ['Domain approves price-estimate access per project; until then the estimate uses suburb medians.'],
                'fields' => [
                    ['name' => 'client_id', 'label' => 'Client ID', 'config' => 'valuation.domain.client_id'],
                    ['name' => 'client_secret', 'label' => 'Client secret', 'config' => 'valuation.domain.client_secret', 'secret' => true],
                ],
                'required' => ['*' => ['client_id', 'client_secret']],
                'switch' => null,
                'test' => DomainApiTest::class,
                'test_input' => null,
            ],
            [
                'key' => 'abr',
                'name' => 'ABN Lookup',
                'group' => 'property',
                'summary' => 'Checks agencies\' ABNs and business names when they sign up.',
                'link' => 'https://abr.business.gov.au/Tools/WebServices',
                'steps' => [
                    'Open abr.business.gov.au › Tools › Web services and register for the ABN Lookup web services (free).',
                    'The Australian Business Register emails a GUID. Paste it below and test.',
                ],
                'tips' => ['Free. Without it, agencies type their business name and '.Brand::name().' checks the ABN\'s format only.'],
                'fields' => [
                    ['name' => 'guid', 'label' => 'GUID', 'config' => 'services.abr.guid', 'secret' => true],
                ],
                'required' => ['*' => ['guid']],
                'switch' => null,
                'test' => AbrTest::class,
                'test_input' => null,
            ],
            [
                'key' => 'spaces',
                'name' => 'Photo and document storage',
                'group' => 'storage',
                'summary' => 'Where photos, floor plans and documents are kept. DigitalOcean Spaces in Sydney keeps them off the droplet and in Australia.',
                'link' => 'https://cloud.digitalocean.com/spaces',
                'steps' => [
                    'In DigitalOcean open Spaces Object Storage › Create a Spaces bucket, region Sydney (SYD1), named for example soldsolo-media. Keep "Restrict file listing" on.',
                    'Open API › Spaces keys › Generate new key, name it '.Brand::name().', and copy the key and secret.',
                    'Paste the bucket, region (syd1), key and secret below, choose Spaces and save. Then test.',
                ],
                'tips' => [
                    'Switch to Spaces before real photos are uploaded: files already on the droplet are not moved, and would no longer show.',
                    'Files stay private; '.Brand::name().' gives short-lived links when they are viewed.',
                ],
                'fields' => [
                    ['name' => 'store', 'label' => 'Store files', 'config' => 'listing.store', 'type' => 'select', 'options' => ['local' => 'On the droplet', 'spaces' => 'DigitalOcean Spaces (Sydney)']],
                    ['name' => 'bucket', 'label' => 'Bucket', 'config' => 'listing.spaces.bucket', 'showWhen' => ['store' => ['spaces']]],
                    ['name' => 'region', 'label' => 'Region', 'config' => 'listing.spaces.region', 'help' => 'syd1.', 'showWhen' => ['store' => ['spaces']]],
                    ['name' => 'key', 'label' => 'Spaces key', 'config' => 'listing.spaces.key', 'showWhen' => ['store' => ['spaces']]],
                    ['name' => 'secret', 'label' => 'Spaces secret', 'config' => 'listing.spaces.secret', 'secret' => true, 'showWhen' => ['store' => ['spaces']]],
                    ['name' => 'cdn', 'label' => 'CDN address (Academy videos)', 'config' => 'listing.spaces.cdn', 'help' => 'Turn on the CDN for the bucket in DigitalOcean, then paste its address, for example https://soldly-media.syd1.cdn.digitaloceanspaces.com. Leave empty to use the bucket\'s standard CDN address.', 'showWhen' => ['store' => ['spaces']]],
                ],
                'required' => ['spaces' => ['bucket', 'key', 'secret'], 'local' => []],
                'switch' => 'store',
                'test' => SpacesTest::class,
                'test_input' => null,
            ],
            [
                'key' => 'backups',
                'name' => 'Off-site backups',
                'group' => 'storage',
                'summary' => 'Copies the nightly database and file backups off the droplet. Set on the server, because the backup script runs on the droplet itself.',
                'link' => 'https://cloud.digitalocean.com/spaces',
                'steps' => [
                    'Create a second Spaces bucket in Sydney (SYD1), for example soldsolo-backups, and a Spaces key for it.',
                    'On the droplet add BACKUP_S3_BUCKET, BACKUP_S3_ENDPOINT (https://syd1.digitaloceanspaces.com), BACKUP_S3_KEY and BACKUP_S3_SECRET to /opt/soldly/.env.',
                    'Run ./backup.sh, then ./restore.sh --test. The status here shows the bucket once it is set.',
                ],
                'tips' => ['Keep backups in a different bucket (and key) from photos, so one leaked key can\'t remove both.'],
                'fields' => [
                    ['name' => 'bucket', 'label' => 'Backup bucket', 'config' => 'soldly.backups.offsite_bucket', 'readonly' => true],
                ],
                'required' => ['*' => ['bucket']],
                'switch' => null,
                'test' => null,
                'test_input' => null,
            ],
            [
                'key' => 'autoenhance',
                'name' => 'Autoenhance: AI photo enhancement',
                'group' => 'ai',
                'summary' => 'Lets agents and sellers improve listing photos (light, colour, straight walls, privacy blur, clear skies) from the Listing Studio. Photos that change what is really there are labelled "Digitally altered" automatically.',
                'link' => 'https://app.autoenhance.ai/api-keys',
                'steps' => [
                    'Sign in to Autoenhance and open API keys. Add credits to the account (pay as you go).',
                    'Create an API key and paste it below, then save and test.',
                    'Then set how many enhanced photos each private-seller package includes in Admin › Pricing.',
                ],
                'tips' => [
                    'Each enhanced photo costs Autoenhance credits; agencies use AI credits for it, sellers use their package allowance.',
                    'The original photo is always kept, and every enhanced photo can go back to it.',
                    'Keep the key only here. Never send it by chat or email.',
                ],
                'fields' => [
                    ['name' => 'autoenhance_key', 'label' => 'Autoenhance API key', 'config' => 'listing.autoenhance.key', 'secret' => true],
                ],
                'required' => ['*' => ['autoenhance_key']],
                'switch' => null,
                'test' => AutoenhanceTest::class,
                'test_input' => null,
            ],
            [
                'key' => 'heygen',
                'name' => 'HeyGen: Academy presenter videos',
                'group' => 'ai',
                'summary' => 'Turns Academy lesson scripts into presenter videos. Videos are copied into your own storage in Sydney and played from there.',
                'link' => 'https://app.heygen.com/settings?nav=API',
                'steps' => [
                    'Sign in to HeyGen and open Settings › API. Buy API credits (pay as you go).',
                    'Create an API key and paste it below, then save and test.',
                    'Then open Admin › Academy › Presenter to choose the presenter and voice for every lesson video.',
                ],
                'tips' => [
                    'Each minute of video costs HeyGen credits, so the Academy shows the estimated minutes and cost before making videos.',
                    'Keep the key only here. Never send it by chat or email.',
                ],
                'fields' => [
                    ['name' => 'heygen_key', 'label' => 'HeyGen API key', 'config' => 'academy.heygen.key', 'secret' => true],
                ],
                'required' => ['*' => ['heygen_key']],
                'switch' => null,
                'test' => HeyGenTest::class,
                'test_input' => null,
            ],
            [
                'key' => 'meta',
                'name' => 'Facebook and Instagram',
                'group' => 'marketing',
                'summary' => 'Agencies connect their Facebook pages and Instagram accounts so campaigns (just listed, open home, sold) post for them.',
                'link' => 'https://developers.facebook.com/apps',
                'steps' => [
                    'Sign in at developers.facebook.com › My apps › Create app, type Business, named '.Brand::name().'.',
                    'Add the Facebook Login for Business and Instagram products. Valid OAuth redirect URI: https://'.Brand::domain().'/agency/marketing/social/meta/callback.',
                    'Open App settings › Basic, copy the App ID and App secret and paste them below. Then test.',
                    'Submit the app for review for pages_manage_posts and instagram_content_publish before agencies post for real.',
                ],
                'tips' => ['Until Meta\'s review is approved, only people with a role on the app can connect pages.'],
                'fields' => [
                    ['name' => 'app_id', 'label' => 'App ID', 'config' => 'campaigns.meta.app_id'],
                    ['name' => 'app_secret', 'label' => 'App secret', 'config' => 'campaigns.meta.app_secret', 'secret' => true],
                ],
                'required' => ['*' => ['app_id', 'app_secret']],
                'switch' => null,
                'test' => MetaTest::class,
                'test_input' => null,
            ],
            [
                'key' => 'linkedin',
                'name' => 'LinkedIn',
                'group' => 'marketing',
                'summary' => 'Agencies connect their LinkedIn company page so campaigns post there too.',
                'link' => 'https://www.linkedin.com/developers/apps',
                'steps' => [
                    'Sign in at linkedin.com/developers › Create app, linked to '.Brand::name().'\'s LinkedIn page.',
                    'Request the Community Management API product. Redirect URL: https://'.Brand::domain().'/agency/marketing/social/linkedin/callback.',
                    'Open Auth, copy the client ID and secret and paste them below.',
                ],
                'tips' => ['LinkedIn has no test call for this: connecting a company page from an agency is the test.'],
                'fields' => [
                    ['name' => 'client_id', 'label' => 'Client ID', 'config' => 'campaigns.linkedin.client_id'],
                    ['name' => 'client_secret', 'label' => 'Client secret', 'config' => 'campaigns.linkedin.client_secret', 'secret' => true],
                ],
                'required' => ['*' => ['client_id', 'client_secret']],
                'switch' => null,
                'test' => null,
                'test_input' => null,
            ],
            [
                'key' => 'calendars',
                'name' => 'Google and Microsoft calendars',
                'group' => 'calendars',
                'summary' => 'Agents connect their own calendars, so appraisals, open homes and jobs appear there, and busy times block bookings.',
                'link' => 'https://console.cloud.google.com/apis/credentials',
                'steps' => [
                    'Google: in the same Google Cloud project, enable the Google Calendar API, create an OAuth client (web) with the redirect https://'.Brand::domain().'/calendar/google/callback, and paste its ID and secret below. Calendar access needs Google\'s app verification.',
                    'Microsoft: at entra.microsoft.com › App registrations › New registration (any organisation and personal accounts), redirect https://'.Brand::domain().'/calendar/microsoft/callback, add the Calendars.ReadWrite permission, create a client secret and paste both below.',
                ],
                'tips' => ['Connecting a calendar from an agent\'s My day is the test.'],
                'fields' => [
                    ['name' => 'google_client_id', 'label' => 'Google client ID', 'config' => 'calendar.google.client_id'],
                    ['name' => 'google_client_secret', 'label' => 'Google client secret', 'config' => 'calendar.google.client_secret', 'secret' => true],
                    ['name' => 'microsoft_client_id', 'label' => 'Microsoft application (client) ID', 'config' => 'calendar.microsoft.client_id'],
                    ['name' => 'microsoft_client_secret', 'label' => 'Microsoft client secret', 'config' => 'calendar.microsoft.client_secret', 'secret' => true],
                ],
                'required' => ['*' => ['google_client_id', 'google_client_secret']],
                'switch' => null,
                'test' => null,
                'test_input' => null,
            ],
            [
                'key' => 'crm',
                'name' => 'Agency CRMs (VaultRE, Eagle)',
                'group' => 'calendars',
                'summary' => Brand::name().'\'s partner keys for syncing listings, contacts and enquiries with agencies\' own CRMs. Agencies then connect their own account.',
                'link' => 'https://www.vaultre.com.au/integrations',
                'steps' => [
                    'VaultRE: apply to VaultRE\'s integration partner programme. They issue '.Brand::name().'\'s integrator API key: paste it below.',
                    'Eagle: apply to MRI\'s partner programme for Eagle; paste the partner client ID and secret below.',
                    'Rex and AgentBox are switched on by the team once their partner terms are signed.',
                ],
                'tips' => ['An agency connecting its CRM from Portals, API & CRM is the test.'],
                'fields' => [
                    ['name' => 'vaultre_key', 'label' => 'VaultRE integrator key', 'config' => 'crm.vaultre.api_key', 'secret' => true],
                    ['name' => 'eagle_client_id', 'label' => 'Eagle client ID', 'config' => 'crm.eagle.client_id'],
                    ['name' => 'eagle_client_secret', 'label' => 'Eagle client secret', 'config' => 'crm.eagle.client_secret', 'secret' => true],
                ],
                'required' => ['*' => ['vaultre_key']],
                'switch' => null,
                'test' => null,
                'test_input' => null,
            ],
        ];

        $out = [];
        foreach ($items as $item) {
            $fields = [];
            foreach ((array) $item['fields'] as $f) {
                $fields[] = self::field((array) $f);
            }
            $item['fields'] = $fields;
            $out[$item['key']] = $item;
        }

        return $out;
    }

    /**
     * A field with its defaults filled in.
     *
     * @param  array<mixed>  $f
     * @return Field
     */
    private static function field(array $f): array
    {
        $secret = ($f['secret'] ?? false) === true;
        $options = null;
        if (is_array($f['options'] ?? null)) {
            $options = [];
            foreach ($f['options'] as $value => $label) {
                $options[(string) $value] = is_string($label) ? $label : '';
            }
        }
        $showWhen = null;
        if (is_array($f['showWhen'] ?? null)) {
            $showWhen = [];
            foreach ($f['showWhen'] as $other => $allowed) {
                $showWhen[(string) $other] = array_values(array_filter((array) $allowed, 'is_string'));
            }
        }

        return [
            'name' => is_string($f['name'] ?? null) ? $f['name'] : '',
            'label' => is_string($f['label'] ?? null) ? $f['label'] : '',
            'config' => is_string($f['config'] ?? null) ? $f['config'] : '',
            'type' => is_string($f['type'] ?? null) ? $f['type'] : ($secret ? 'password' : 'text'),
            'secret' => $secret,
            'help' => is_string($f['help'] ?? null) ? $f['help'] : null,
            'options' => $options,
            'showWhen' => $showWhen,
            'cast' => is_string($f['cast'] ?? null) ? $f['cast'] : null, // "csv": a comma-separated list in config
            'readonly' => ($f['readonly'] ?? false) === true, // set on the server only (Sprint 28.2)
        ];
    }

    /** @return Integration|null */
    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }
}
