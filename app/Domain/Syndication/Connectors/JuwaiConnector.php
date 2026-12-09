<?php

namespace App\Domain\Syndication\Connectors;

use App\Domain\Agency\Models\Agency;
use App\Domain\Feeds\ExchangeRates;
use App\Domain\Feeds\Transports\FeedDeliveryFailed;
use App\Domain\Feeds\Transports\FeedTransports;
use App\Domain\Feeds\Writers\JuwaiWriter;
use App\Domain\Listing\Enums\ListingStatus;
use App\Domain\Listing\Models\Listing;
use App\Domain\Syndication\Enums\PortalListingStatus;
use App\Domain\Syndication\Juwai\JuwaiPhotos;
use App\Domain\Syndication\Models\AgencyPortalAccount;
use App\Domain\Syndication\Models\ListingPortalState;
use App\Domain\Syndication\Models\Portal;

/**
 * Juwai (Sprint 13.5): agencies with their own Juwai account send homes for sale to Chinese
 * buyers. Each change uploads the agency's complete Juwai file (Juwai's standard XML, US dollars
 * at the Reserve Bank's rate, 4:3 photos) to its Juwai FTP folder, so Juwai always has every
 * current listing and drops the rest.
 */
class JuwaiConnector implements PortalConnector
{
    public const FILE = 'soldly-juwai.xml';

    public function __construct(private readonly JuwaiWriter $writer, private readonly JuwaiPhotos $photos, private readonly FeedTransports $transports, private readonly ExchangeRates $rates) {}

    public function configured(): bool
    {
        return true;
    }

    public function send(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): DeliveryResult
    {
        /** @var array{host?: string, port?: int, username?: string, password?: string, directory?: string} $ftp */
        $ftp = (array) ($account->settings['ftp'] ?? []);
        if (($ftp['host'] ?? '') === '') {
            return DeliveryResult::rejected('Add your Juwai FTP details on the Portals page. Juwai gives them to agencies with a Juwai account.');
        }
        $going = in_array($listing->status, [ListingStatus::Active, ListingStatus::UnderOffer], true);
        if ($going && ($problems = $this->writer->problems($listing)) !== []) {
            return DeliveryResult::rejected(implode(' ', $problems));
        }
        if ($going) {
            $result = $this->photos->ensure($listing);
            if ($result['made'] === 0) {
                return DeliveryResult::rejected('Juwai needs at least one photo of 800 × 600 or more. Upload the originals from your phone or camera.');
            }
        }
        $agency = Agency::query()->findOrFail($account->agency_id);
        try {
            $this->transports->for('ftps')->upload($ftp, self::FILE, $this->writer->write($this->current($portal, $account, $listing), $agency));
        } catch (FeedDeliveryFailed $e) {
            throw new PortalUnavailable($e->getMessage());
        }

        if (! $going) {
            return DeliveryResult::removed();
        }
        $rate = $this->rates->audUsd();
        $usd = JuwaiWriter::usd($listing, $rate);
        $aud = $listing->price_min ?? $listing->price_max;

        return DeliveryResult::live(null, $listing->public_id, sprintf(
            'Sent to Juwai at US$%s (A$%s at the Reserve Bank rate of %s). Juwai shows it within a day, translated into Chinese.',
            number_format((int) $usd), number_format((int) $aud), rtrim(rtrim(number_format($rate, 4), '0'), '.'),
        ));
    }

    public function report(Listing $listing, Portal $portal, AgencyPortalAccount $account, ListingPortalState $state): ?DeliveryResult
    {
        return null;
    }

    /**
     * Every listing of this agency selected for Juwai that is currently for sale.
     *
     * @return list<Listing>
     */
    private function current(Portal $portal, AgencyPortalAccount $account, Listing $changed): array
    {
        $selected = ListingPortalState::query()->where('portal_id', $portal->id)->where('status', '!=', PortalListingStatus::NotSelected->value)->pluck('listing_id');

        return array_values(Listing::acrossAgencies()->where('agency_id', $account->agency_id)->whereIn('id', $selected)
            ->whereIn('status', [ListingStatus::Active->value, ListingStatus::UnderOffer->value])->with('media')->orderBy('id')->get()
            ->filter(fn (Listing $l) => $this->writer->problems($l) === [] && ($l->id !== $changed->id || in_array($changed->status, [ListingStatus::Active, ListingStatus::UnderOffer], true)))
            ->all());
    }
}
