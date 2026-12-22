<?php

namespace App\Domain\Shared\Mail;

use App\Domain\Agency\Models\Agency;
use App\Domain\Storefront\Branding\Colours;
use App\Domain\Storefront\Models\Storefront;
use App\Support\Brand;
use Illuminate\Support\Facades\Storage;

/**
 * Whose look an email carries while it is rendered (Sprint 53.7, owner 22 Dec 2026). Emails to an agency's
 * buyers, sellers and visitors go out in the agency's own name, logo and colour; everything else, including
 * every email to the agency's own team, is in the platform's look.
 */
class MailBrand
{
    public string $name;

    public ?string $logoUrl;

    public string $colour;

    public string $url;

    public string $footer;

    public bool $agency = false;

    /** Where replies go: the agency's own email address. */
    public ?string $replyTo = null;

    public function __construct()
    {
        $this->platform();
    }

    public function platform(): void
    {
        $this->agency = false;
        $this->replyTo = null;
        $this->name = Brand::name();
        $this->url = rtrim((string) config('app.url'), '/');
        $this->logoUrl = $this->url.'/icon-192.png';
        $this->colour = '#1F5C4A';
        $this->footer = Brand::name().' · Private-sale software for Australian agencies · Hosted in Sydney';
    }

    /** The agency's look, from its website. Head office's own storefront keeps the platform look. */
    public function forAgency(Agency $agency): bool
    {
        $storefront = Storefront::query()->where('agency_id', $agency->id)->first();
        if ($storefront === null || $storefront->is_house) {
            return false;
        }
        $this->agency = true;
        $this->replyTo = is_string($agency->email) && $agency->email !== '' ? $agency->email : null;
        $this->name = $agency->name;
        $this->url = $storefront->url();
        $this->logoUrl = $storefront->logo_path !== null && Storage::disk('public')->exists($storefront->logo_path) ? $storefront->logoUrl() : null;
        $this->colour = Colours::accessible($storefront->primary_color ?: '#1F5C4A');
        $licence = $agency->licence_number !== null ? ' · Licence '.$agency->licence_number : '';
        $this->footer = $agency->name.$licence.' · Sent with '.Brand::name();

        return true;
    }

    public function signOff(): string
    {
        return "The {$this->name} team";
    }

    public function initial(): string
    {
        return mb_strtoupper(mb_substr($this->name, 0, 1));
    }
}
