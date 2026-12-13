<?php

namespace App\Domain\Newsletter;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The agency's monthly market update settings (Sprint 33.5).
 *
 * @property int $id
 * @property int $agency_id
 * @property bool $market_update
 * @property int $day_of_month
 * @property string|null $intro
 * @property array<string, bool>|null $sections
 * @property Carbon|null $approved_at
 * @property int|null $approved_by
 */
class NewsletterSetting extends Model
{
    public const SECTIONS = ['listed' => 'Your new listings', 'sold' => 'What you sold', 'market' => 'Prices in their suburbs', 'article' => 'A short article (drafted by AI)'];

    public const DEFAULT_INTRO = "Hi {first_name},\n\nHere’s what happened in the property market around you this month.";

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['market_update' => 'boolean', 'sections' => 'array', 'approved_at' => 'datetime'];
    }

    /** @return array<string, bool> */
    public function sectionsOn(): array
    {
        $saved = $this->sections ?? [];

        return array_map(fn (string $k) => (bool) ($saved[$k] ?? true), array_combine(array_keys(self::SECTIONS), array_keys(self::SECTIONS)));
    }
}
