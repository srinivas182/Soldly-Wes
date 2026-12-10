<?php

namespace App\Domain\Feeds\Writers;

use App\Domain\Agency\Models\Agency;
use DOMDocument;
use DOMElement;

/** Kyero's XML feed, version 3 (Sprint 18.5): prices in euros, descriptions by language. */
class KyeroWriter extends OverseasWriter
{
    private const LANGUAGES = ['en' => 'en', 'zh-Hans' => 'zh', 'vi' => 'vi', 'hi' => 'hi', 'ko' => 'ko'];

    public function currency(): string
    {
        return 'EUR';
    }

    protected function render(array $items, Agency $agency): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $root = $doc->appendChild($doc->createElement('root'));
        $kyero = $root->appendChild($doc->createElement('kyero'));
        $kyero->appendChild($doc->createElement('feed_version', '3'));
        foreach ($items as $item) {
            $p = $doc->createElement('property');
            $this->add($doc, $p, 'id', (string) $item['id']);
            $this->add($doc, $p, 'date', (string) $item['updated'].' 00:00:00');
            $this->add($doc, $p, 'ref', (string) $item['id']);
            $this->add($doc, $p, 'price', (string) $item['price']);
            $this->add($doc, $p, 'currency', 'EUR');
            $this->add($doc, $p, 'price_freq', 'sale');
            $this->add($doc, $p, 'new_build', $item['new_build'] ? '1' : '0');
            $this->add($doc, $p, 'type', (string) $item['type']);
            $this->add($doc, $p, 'town', (string) $item['town']);
            $this->add($doc, $p, 'province', (string) $item['region']);
            $this->add($doc, $p, 'country', 'Australia');
            if ($item['lat'] !== null) {
                $loc = $p->appendChild($doc->createElement('location'));
                $this->add($doc, $loc, 'latitude', (string) $item['lat']);
                $this->add($doc, $loc, 'longitude', (string) $item['lng']);
            }
            foreach (['beds' => 'beds', 'baths' => 'baths'] as $key => $name) {
                if ($item[$key] !== null) {
                    $this->add($doc, $p, $name, (string) $item[$key]);
                }
            }
            $area = $p->appendChild($doc->createElement('surface_area'));
            if ($item['built_m2'] !== null) {
                $this->add($doc, $area, 'built', (string) $item['built_m2']);
            }
            if ($item['land_m2'] !== null) {
                $this->add($doc, $area, 'plot', (string) $item['land_m2']);
            }
            $url = $p->appendChild($doc->createElement('url'));
            $this->add($doc, $url, 'en', (string) $item['url']);
            $desc = $p->appendChild($doc->createElement('desc'));
            foreach ((array) $item['description'] as $locale => $text) {
                if (isset(self::LANGUAGES[$locale]) && $text !== '') {
                    $el = $desc->appendChild($doc->createElement(self::LANGUAGES[$locale]));
                    $el->appendChild($doc->createCDATASection(str_replace(']]>', ']]]]><![CDATA[>', (string) $text)));
                }
            }
            $images = $p->appendChild($doc->createElement('images'));
            foreach (array_values((array) $item['images']) as $i => $src) {
                $image = $doc->createElement('image');
                $image->setAttribute('id', (string) ($i + 1));
                $this->add($doc, $image, 'url', (string) $src);
                $images->appendChild($image);
            }
            $root->appendChild($p);
        }

        return (string) $doc->saveXML();
    }

    private function add(DOMDocument $doc, DOMElement|\DOMNode $parent, string $name, string $value): void
    {
        $el = $doc->createElement($name);
        $el->appendChild($doc->createTextNode($value));
        $parent->appendChild($el);
    }
}
