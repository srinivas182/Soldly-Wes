<?php

namespace App\Domain\Enquiry\Enums;

enum EnquirySource: string
{
    case Soldly = 'soldly';
    case Storefront = 'storefront';
    case RealEstateComAu = 'realestate_com_au';
    case Domain = 'domain';
    case Homely = 'homely';
    case SocialRealEstate = 'socialrealestate';
    case OtherPortal = 'portal_email';
    case Email = 'email';
    case Sms = 'sms';
    case WhatsApp = 'whatsapp';
    case Phone = 'phone';

    public function label(): string
    {
        return match ($this) {
            self::Soldly => 'Soldly',
            self::Storefront => 'Agency storefront',
            self::RealEstateComAu => 'realestate.com.au',
            self::Domain => 'Domain',
            self::Homely => 'Homely',
            self::SocialRealEstate => 'socialrealestate.ai',
            self::OtherPortal => 'Portal (by email)',
            self::Email => 'Email',
            self::Sms => 'SMS',
            self::WhatsApp => 'WhatsApp',
            self::Phone => 'Phone',
        };
    }
}
