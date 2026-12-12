<?php

namespace Tests\Unit;

use App\Domain\Offer\Models\Offer;
use App\Domain\Offer\Models\OfferVersion;
use App\Domain\Sale\Models\Sale;
use App\Http\Controllers\OfferRoomController;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** Plain, accurate words for offers and sales (Sprint 26.3). */
class SellerOfferWordsTest extends TestCase
{
    public function test_a_sale_is_under_contract_only_once_the_contract_binds(): void
    {
        $sale = (new Sale)->forceFill(['status' => 'open', 'state' => 'QLD']);
        $this->assertSame('Offer accepted, contract not signed yet', $sale->statusLabel());

        $sale->contract_signed_at = Carbon::parse('2026-12-14 10:00');
        $this->assertSame('Under contract', $sale->statusLabel());

        $nsw = (new Sale)->forceFill(['status' => 'open', 'state' => 'NSW', 'contract_signed_at' => Carbon::parse('2026-12-14 10:00')]);
        $this->assertSame('Contract signed, not exchanged yet', $nsw->statusLabel());
        $nsw->exchanged_at = Carbon::parse('2026-12-15 10:00');
        $this->assertSame('Under contract', $nsw->statusLabel());

        $this->assertSame('Settled', (new Sale)->forceFill(['status' => 'settled', 'state' => 'QLD'])->statusLabel());
    }

    public function test_buyers_see_their_own_words_for_an_offer(): void
    {
        $this->assertSame('The seller has countered: your answer is needed', (new Offer)->forceFill(['status' => 'countered'])->buyerStatusLabel());
        $this->assertSame('Countered: waiting for the buyer', (new Offer)->forceFill(['status' => 'countered'])->statusLabel());
        $this->assertSame('Accepted', (new Offer)->forceFill(['status' => 'accepted'])->buyerStatusLabel());
    }

    public function test_the_offers_summary_keeps_a_lenders_name_as_written(): void
    {
        $offer = (new Offer)->forceFill(['status' => 'submitted']);
        $offer->setRelation('current', (new OfferVersion)->forceFill(['price_cents' => 104000000, 'settlement_days' => 45,
            'conditions' => [['type' => 'finance', 'days' => 21, 'lender' => 'Commonwealth Bank']]]));

        $this->assertSame('1 open offer: $1,040,000, subject to finance (21 days, Commonwealth Bank), 45-day settlement.', OfferRoomController::summary(new Collection([$offer])));
    }
}
