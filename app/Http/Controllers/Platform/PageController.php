<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Plain content pages shared by the public sites: about, help, contact and legal pages.
 */
class PageController extends Controller
{
    public function about(): Response
    {
        return Inertia::render('platform/about');
    }

    public function help(): Response
    {
        return Inertia::render('platform/help');
    }

    public function contact(): Response
    {
        return Inertia::render('platform/contact', ['contact' => $this->contactDetails()]);
    }

    public function privacy(): Response
    {
        return Inertia::render('legal/privacy', ['legal' => $this->legal(), 'contact' => $this->contactDetails()]);
    }

    public function terms(): Response
    {
        return Inertia::render('legal/terms', ['legal' => $this->legal(), 'contact' => $this->contactDetails()]);
    }

    public function collectionNotice(): Response
    {
        return Inertia::render('legal/collection-notice', ['legal' => $this->legal(), 'contact' => $this->contactDetails()]);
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
