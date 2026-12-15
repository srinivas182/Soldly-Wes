<?php

namespace App\Domain\Enquiry\Enums;

use App\Support\Brand;

enum EnquirySource: string
{
    case SoldSolo = 'soldly';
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
    case Partner = 'partner'; // a partner's own form, through the API (Sprint 13.2)
    case Widget = 'widget';
    case Juwai = 'juwai'; // Juwai's enquiry emails, often in Chinese (Sprint 13.5)
    case ListingLoop = 'listing_loop'; // Listing Loop (Sprint 13.5) // the website widget or WordPress plugin (Sprint 13.4)
    case OpenInspection = 'open_inspection'; // checked in at an open home (Sprint 45.2)
    case PrivateInspection = 'private_inspection'; // checked in at a private inspection (Sprint 45.2)
    case AiAssistant = 'ai_assistant'; // ChatGPT, Claude and other assistants through /mcp (Sprint 16.3)

    public function label(): string
    {
        return match ($this) {
            self::SoldSolo => Brand::name(),
            self::Storefront => 'Storefront website', // the agency's or SoldSolo's own website (Sprint 26.2)
            self::RealEstateComAu => 'realestate.com.au',
            self::Domain => 'Domain',
            self::Homely => 'Homely',
            self::SocialRealEstate => 'socialrealestate.ai',
            self::OtherPortal => 'Portal (by email)',
            self::Email => 'Email',
            self::Sms => 'SMS',
            self::WhatsApp => 'WhatsApp',
            self::Phone => 'Phone',
            self::Partner => 'Partner website',
            self::Widget => 'Website widget',
            self::Juwai => 'Juwai',
            self::ListingLoop => 'Listing Loop',
            self::AiAssistant => 'AI assistant (ChatGPT, Claude)',
            self::OpenInspection => 'Open inspection attendee',
            self::PrivateInspection => 'Private inspection attendee',
        };
    }
}
