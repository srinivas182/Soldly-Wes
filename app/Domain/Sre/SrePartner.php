<?php

namespace App\Domain\Sre;

use App\Support\Brand;

/**
 * socialrealestate.ai as a separate partner business (Sprint 43.1): its name, website, legal name, ABN,
 * support email and logo, set by HQ on the Integrations page. Used by the footer, the Partner badge,
 * the privacy notice, invoices and Ask Soldly so the two businesses are never presented as one.
 */
final class SrePartner
{
    public const NAME = 'socialrealestate.ai';

    /** @return array{name: string, website: string, legalName: string|null, abn: string|null, supportEmail: string|null, logo: string|null} */
    public static function info(): array
    {
        $website = (string) config('sre.partner.website', 'https://socialrealestate.ai');

        return [
            'name' => self::NAME,
            'website' => str_starts_with($website, 'https://') ? $website : 'https://socialrealestate.ai',
            'legalName' => self::text('sre.partner.legal_name'),
            'abn' => self::text('sre.partner.abn'),
            'supportEmail' => filter_var(self::text('sre.partner.support_email'), FILTER_VALIDATE_EMAIL) ?: null,
            'logo' => ($logo = self::text('sre.partner.logo_url')) !== null && str_starts_with($logo, 'https://') ? $logo : null,
        ];
    }

    /** "socialrealestate.ai is run by X (ABN …), a separate business. Soldly is its marketing and listing partner." */
    public static function disclosure(): string
    {
        $i = self::info();
        $who = $i['legalName'] !== null ? ' is run by '.$i['legalName'].($i['abn'] !== null ? ' (ABN '.$i['abn'].')' : '').',' : ' is';

        return $i['name'].$who.' a separate business. '.Brand::name().' is its marketing and listing partner.';
    }

    /** Where questions about SRE accounts, plans and SRE invoices go. */
    public static function supportLine(): string
    {
        $i = self::info();

        return 'Questions about a '.$i['name'].' account, plan or '.$i['name'].' invoice go to '.$i['name']
            .($i['supportEmail'] !== null ? ' at '.$i['supportEmail'] : ' through '.$i['website']).'.';
    }

    private static function text(string $key): ?string
    {
        $v = trim((string) config($key, ''));

        return $v === '' ? null : $v;
    }
}
