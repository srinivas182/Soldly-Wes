<?php

namespace App\Domain\Feeds\Writers;

use App\Domain\Agency\Models\Agency;
use App\Domain\Feeds\ExchangeRates;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Listing\Translations\ListingTranslations;
use DOMDocument;
use DOMElement;

/**
 * A plain overseas XML feed (Sprint 18.5), used for Rightmove Overseas, PropertyGuru and any other
 * overseas portal set up in config/feeds.php (`overseas`): each profile sets the currency and the
 * languages to include. The price goes in the portal's currency and in AUD.
 */
class OverseasXmlWriter extends OverseasWriter
{
    /** @param  array{name: string, currency: string, languages: list<string>}  $profile */
    public function __construct(ExchangeRates $rates, ListingTranslations $translations, PublicListings $public, private readonly array $profile)
    {
        parent::__construct($rates, $translations, $public);
    }

    public function currency(): string
    {
        return $this->profile['currency'];
    }

    protected function render(array $items, Agency $agency): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $root = $doc->createElement('properties');
        $root->setAttribute('generated', now()->toIso8601String());
        $root->setAttribute('portal', $this->profile['name']);
        $root->setAttribute('rate', (string) $this->rates->rate($this->currency()));
        $doc->appendChild($root);
        foreach ($items as $item) {
            $p = $doc->createElement('property');
            $p->setAttribute('id', (string) $item['id']);
            $p->setAttribute('status', (string) $item['status']);
            $this->add($doc, $p, 'updated', (string) $item['updated']);
            $this->add($doc, $p, 'type', (string) $item['type']);
            $this->add($doc, $p, 'new_build', $item['new_build'] ? 'yes' : 'no');
            $price = $this->add($doc, $p, 'price', (string) $item['price']);
            $price->setAttribute('currency', $this->currency());
            $this->add($doc, $p, 'price_aud', (string) $item['aud'])->setAttribute('currency', 'AUD');
            foreach (['beds' => 'bedrooms', 'baths' => 'bathrooms', 'cars' => 'parking', 'built_m2' => 'floor_area_sqm', 'land_m2' => 'land_area_sqm'] as $key => $name) {
                if ($item[$key] !== null) {
                    $this->add($doc, $p, $name, (string) $item[$key]);
                }
            }
            $address = $p->appendChild($doc->createElement('address'));
            $this->add($doc, $address, 'locality', (string) $item['town']);
            $this->add($doc, $address, 'region', (string) $item['region']);
            $this->add($doc, $address, 'postcode', (string) $item['postcode']);
            $this->add($doc, $address, 'country', 'AU');
            if ($item['lat'] !== null) {
                $this->add($doc, $address, 'latitude', (string) $item['lat']);
                $this->add($doc, $address, 'longitude', (string) $item['lng']);
            }
            foreach (['title', 'description'] as $field) {
                foreach ((array) $item[$field] as $locale => $text) {
                    if (($locale === 'en' || in_array($locale, $this->profile['languages'], true)) && $text !== '') {
                        $el = $p->appendChild($doc->createElement($field));
                        $el->setAttribute('lang', (string) $locale);
                        $el->appendChild($doc->createCDATASection(str_replace(']]>', ']]]]><![CDATA[>', (string) $text)));
                    }
                }
            }
            $images = $p->appendChild($doc->createElement('images'));
            foreach ((array) $item['images'] as $src) {
                $this->add($doc, $images, 'image', (string) $src);
            }
            $this->add($doc, $p, 'url', (string) $item['url']);
            $contact = $p->appendChild($doc->createElement('agent'));
            $this->add($doc, $contact, 'name', $agency->name);
            $this->add($doc, $contact, 'email', (string) $agency->email);
            $this->add($doc, $contact, 'phone', (string) $agency->phone);
            $root->appendChild($p);
        }

        return (string) $doc->saveXML();
    }

    private function add(DOMDocument $doc, DOMElement|\DOMNode $parent, string $name, string $value): DOMElement
    {
        $el = $doc->createElement($name);
        $el->appendChild($doc->createTextNode($value));
        $parent->appendChild($el);

        return $el;
    }
}
