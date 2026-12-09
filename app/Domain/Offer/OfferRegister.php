<?php

namespace App\Domain\Offer;

use App\Domain\Listing\Models\Listing;
use App\Domain\Marketing\Templates\PdfDocument;
use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Models\OfferResponse;
use App\Domain\Offer\Models\OfferVersion;
use App\Domain\Verification\BuyerIdentity;
use Illuminate\Support\Carbon;

/**
 * The offers register: every offer on a listing, every version and every answer, with the time it
 * happened, as a PDF. The agency's record of the negotiation, and what settles "I offered first".
 */
class OfferRegister
{
    private const W = 595.28;

    private const H = 841.89;

    private const M = 48;

    private PdfDocument $pdf;

    private float $y = 0;

    public function pdf(Listing $listing): string
    {
        $this->pdf = new PdfDocument('Offers register');
        $this->page();
        $this->line('Offers register', 18, true);
        $this->line($listing->displayAddress(), 12, true);
        $this->line('Made '.self::when(now()).' (Sydney time). Nothing in this register is a contract.', 9);
        $this->y += 8;

        $offers = Offer::query()->visible()->with(['contact', 'versions', 'responses.user'])->where('listing_id', $listing->id)->orderBy('id')->get();
        if ($offers->isEmpty()) {
            $this->line('No offers have been made.', 11);
        }
        foreach ($offers as $i => $offer) {
            $this->y += 6;
            $this->line(($i + 1).'. '.($offer->contact?->displayName() ?? 'Buyer').' · '.$offer->statusLabel(), 12, true);
            $this->line(implode(' · ', array_filter([
                'Received '.self::when($offer->created_at),
                $offer->source === 'entered' ? 'entered for the buyer'.($offer->buyer_confirmed_at !== null ? ', confirmed '.self::when($offer->buyer_confirmed_at) : ', not confirmed') : 'made online',
                $offer->mobile_verified_at !== null ? 'mobile verified' : null,
                ($id = BuyerIdentity::current($offer->contact)) !== null ? $id->label().' on '.$id->verified_at?->setTimezone('Australia/Sydney')->format('j M Y').' ('.$id->name().')' : null,
            ])), 9);
            $events = [];
            foreach ($offer->versions as $v) {
                /** @var OfferVersion $v */
                $who = ['buyer' => 'Buyer', 'seller' => 'Seller', 'agent' => 'Agent', 'vendor' => 'Vendor'][$v->made_by] ?? 'Someone';
                $events[] = [$v->created_at, "{$who}: ".implode(' · ', array_filter([$v->priceText(), $v->depositText() !== null ? 'deposit '.$v->depositText() : null, $v->settlement_days !== null ? $v->settlement_days.'-day settlement' : null, $v->conditionsText()]))];
            }
            foreach ($offer->responses as $r) {
                /** @var OfferResponse $r */
                $by = $r->role === 'buyer' ? 'buyer' : ($r->role === 'vendor' ? 'vendor' : ($r->user->name ?? $r->role));
                $events[] = [$r->created_at, (OfferResponse::ACTIONS[$r->action] ?? $r->action)." by {$by}".($r->reason !== null && trim($r->reason) !== '' ? ': '.trim($r->reason) : '')];
            }
            usort($events, fn (array $a, array $b) => $a[0] <=> $b[0]);
            foreach ($events as [$at, $text]) {
                foreach ($this->pdf->wrap(self::when($at).'  '.$text, self::W - 2 * self::M - 12, 9.5) as $wrapped) {
                    $this->line($wrapped, 9.5, false, 12);
                }
            }
        }

        return $this->pdf->output();
    }

    private function line(string $text, float $size, bool $bold = false, float $indent = 0): void
    {
        if ($this->y + $size * 1.5 > self::H - self::M) {
            $this->page();
        }
        $this->pdf->text(self::M + $indent, $this->y, $text, $size, $bold, '#10241F', maxWidth: self::W - 2 * self::M - $indent);
        $this->y += $size * 1.45;
    }

    private function page(): void
    {
        $this->pdf->addPage(self::W, self::H);
        $this->y = self::M;
    }

    private static function when(Carbon $at): string
    {
        return $at->copy()->setTimezone('Australia/Sydney')->format('j M Y, g:ia');
    }
}
