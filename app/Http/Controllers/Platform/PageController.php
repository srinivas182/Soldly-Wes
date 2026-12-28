<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Ai\WhereProcessed;
use App\Domain\Api\ApiClients;
use App\Domain\Api\PartnerEvents;
use App\Domain\Developer\WebhookTester;
use App\Domain\Marketing\Seo\Seo;
use App\Domain\Marketing\Showcase\AgencyFaqs;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateApiClient;
use App\Support\Brand;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Plain content pages shared by the public sites: about, help, contact and legal pages.
 */
class PageController extends Controller
{
    public function __construct(private readonly Seo $seo) {}

    public function about(): Response
    {
        $this->seo->set(['title' => 'About '.Brand::name(), 'description' => Brand::name().' is Australian private-sale software that lets agencies run their own branded private-sale service and helps owners sell with confidence.', 'indexable' => true]);

        return Inertia::render('platform/about');
    }

    public function help(): Response
    {
        /** @var list<array{question: string, answer: string}> $agency */
        $agency = app(AgencyFaqs::class)->all();
        /** @var list<array{question: string, answer: string}> $account */
        $account = (array) config('content.faqs.account');

        $this->seo->set(['title' => 'Help centre', 'description' => 'Answers about '.Brand::name().' plans, publishing to realestate.com.au and Domain, payments and your account.', 'indexable' => true])
            ->addFaqs([...$agency, ...$account]);

        return Inertia::render('platform/help', ['faqs' => ['agency' => $agency, 'account' => $account]]);
    }

    /** The Listings API and webhooks guide for partners' developers (Sprint 5.3). */
    public function developers(): Response
    {
        $this->seo->set(['title' => 'Listings API for partners', 'description' => 'How partner websites and apps read '.Brand::name().' listings with the Listings API and webhooks.', 'indexable' => true]);

        return Inertia::render('platform/developers', [
            'baseUrl' => url('/api/v1'),
            'scopes' => ApiClients::SCOPES,
            'events' => PartnerEvents::TYPES,
            'rate' => AuthenticateApiClient::RATE_PER_MINUTE,
            'developersUrl' => WebhookTester::portalUrl('/'),
        ]);
    }

    public function contact(): Response
    {
        $this->seo->set(['title' => 'Contact', 'description' => 'Contact '.Brand::name().' about plans, your account or privacy. We reply within one business day.', 'indexable' => true]);

        return Inertia::render('platform/contact', ['contact' => $this->contactDetails()]);
    }

    public function privacy(): Response
    {
        $this->legalSeo('Privacy policy', 'How '.Brand::name().' collects, uses, stores and shares personal information.');

        return Inertia::render('legal/privacy', ['legal' => $this->legal(), 'contact' => $this->contactDetails(), 'processing' => WhereProcessed::now()]);
    }

    public function terms(): Response
    {
        $this->legalSeo('Terms of use', 'The terms that apply when you use '.Brand::name().'.');

        return Inertia::render('legal/terms', ['legal' => $this->legal(), 'contact' => $this->contactDetails()]);
    }

    public function partnerTerms(): Response
    {
        $this->legalSeo('Partner terms', 'The terms for developers and partners who use '.Brand::name().'’s API, widgets and feeds.');

        return Inertia::render('legal/partner-terms', ['legal' => $this->legal(), 'contact' => $this->contactDetails()]);
    }

    public function collectionNotice(): Response
    {
        $this->legalSeo('Collection notice', 'What we do with the details you give us in '.Brand::name().' forms.');

        return Inertia::render('legal/collection-notice', ['legal' => $this->legal(), 'contact' => $this->contactDetails(), 'processing' => WhereProcessed::now()]);
    }

    private function legalSeo(string $title, string $description): void
    {
        // Drafts are kept out of search results until a lawyer has approved them.
        $this->seo->set(['title' => $title, 'description' => $description, 'indexable' => (bool) config('soldly.legal.reviewed')]);
    }

    /**
     * @return array{entity_name: string, abn: string|null, reviewed: bool, updated: string}
     */
    private function legal(): array
    {
        $abn = config('soldly.legal.abn');

        return [
            'entity_name' => (string) config('soldly.legal.entity_name'),
            'abn' => is_string($abn) && $abn !== '' ? $abn : null,
            'reviewed' => (bool) config('soldly.legal.reviewed'),
            'updated' => (string) config('soldly.legal.updated'),
        ];
    }

    /**
     * @return array{support_email: string, privacy_email: string, enquiries_email: string}
     */
    private function contactDetails(): array
    {
        return [
            'support_email' => (string) config('soldly.contact.support_email'),
            'privacy_email' => (string) config('soldly.contact.privacy_email'),
            'enquiries_email' => (string) config('soldly.contact.enquiries_email'),
        ];
    }
}
