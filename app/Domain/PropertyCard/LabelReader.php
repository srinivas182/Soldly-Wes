<?php

namespace App\Domain\PropertyCard;

use App\Domain\Ai\AiClient;
use GdImage;
use InvalidArgumentException;
use RuntimeException;

/**
 * Reads brand and model from the photo of an appliance label (Sprint 72.4). The owner covers the serial number with a
 * black bar on their own device first; we check the bar is there, send only that covered picture to the Claude API,
 * keep nothing, and throw away any answer that looks like a serial number. AI never sees the serial number.
 */
class LabelReader
{
    /** Nine or more digits in a row look like a serial number: such an answer is thrown away. */
    public const SERIAL = '/\d{9,}/';

    private const RULES = <<<'TXT'
        You read the rating label (nameplate) of a household appliance from a photo.
        Part of the label is covered by a black bar on purpose. Never guess what is under it.
        Reply with JSON only, no other words:
        {"name": "the kind of appliance in plain English, such as Dishwasher, or null",
         "brand": "the maker's name as printed, or null",
         "model": "the model number as printed, or null",
         "power": "Electric, Gas, Induction or Dual fuel, or null if the label does not say"}
        Never include a serial number, a batch number or a date code in any field.
        TXT;

    public function __construct(private readonly AiClient $ai) {}

    /**
     * @return array{name: string|null, brand: string|null, model: string|null, power: string|null, dropped: bool}
     */
    public function read(string $bytes): array
    {
        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            throw new InvalidArgumentException('This is not a photo we can read.');
        }
        if (! self::hasBar($image)) {
            throw new InvalidArgumentException('We can\'t see the black bar. Put it over the serial number first.');
        }
        if (! $this->ai->available()) {
            throw new RuntimeException('Reading labels isn\'t available right now. Type it in instead.');
        }
        $jpeg = self::jpeg($image); // re-encoded: nothing but the picture goes, no place or camera
        $result = $this->ai->complete((string) config('ai.models.checker'), self::RULES, [
            ['type' => 'image', 'media_type' => 'image/jpeg', 'data' => base64_encode($jpeg)],
            ['type' => 'text', 'text' => 'Read this label.'],
        ], 300);
        $json = $result->json();
        $dropped = false;
        $out = [];
        foreach (['name', 'brand', 'model', 'power'] as $key) {
            $value = is_string($json[$key] ?? null) ? trim((string) $json[$key]) : '';
            if ($value === '' || strtolower($value) === 'null') {
                $out[$key] = null;

                continue;
            }
            if (preg_match(self::SERIAL, preg_replace('/[\s-]/', '', $value) ?? $value)) {
                $dropped = true;
                $out[$key] = null;

                continue;
            }
            $out[$key] = mb_substr($value, 0, 80);
        }
        if ($out['power'] !== null && ! in_array($out['power'], CardChoices::POWER_SOURCES, true)) {
            $out['power'] = null;
        }

        return ['name' => $out['name'], 'brand' => $out['brand'], 'model' => $out['model'], 'power' => $out['power'], 'dropped' => $dropped];
    }

    /**
     * Is there a solid black bar? At least three rows in a row, each with a black run across a fifth of the picture.
     * A net, not a proof: the bar is drawn on the owner's device.
     */
    public static function hasBar(GdImage $image): bool
    {
        $w = 200;
        $h = max(1, (int) round(imagesy($image) * $w / max(1, imagesx($image))));
        $small = imagecreatetruecolor($w, $h);
        imagecopyresampled($small, $image, 0, 0, 0, 0, $w, $h, imagesx($image), imagesy($image));
        $rows = 0;
        for ($y = 0; $y < $h; $y++) {
            $run = 0;
            $best = 0;
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($small, $x, $y);
                $dark = (($c >> 16) & 0xFF) < 24 && (($c >> 8) & 0xFF) < 24 && ($c & 0xFF) < 24;
                $run = $dark ? $run + 1 : 0;
                $best = max($best, $run);
            }
            $rows = $best >= $w / 5 ? $rows + 1 : 0;
            if ($rows >= 3) {
                return true;
            }
        }

        return false;
    }

    private static function jpeg(GdImage $image): string
    {
        $edge = 1600;
        $w = imagesx($image);
        $h = imagesy($image);
        if (max($w, $h) > $edge) {
            $scale = $edge / max($w, $h);
            $resized = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
            imagecopyresampled($resized, $image, 0, 0, 0, 0, imagesx($resized), imagesy($resized), $w, $h);
            $image = $resized;
        }
        ob_start();
        imagejpeg($image, null, 88);

        return (string) ob_get_clean();
    }
}
