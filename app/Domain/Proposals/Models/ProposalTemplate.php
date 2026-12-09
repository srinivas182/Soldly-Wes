<?php

namespace App\Domain\Proposals\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The agency's starting point for every proposal: an introduction, about the agency, the usual
 * method of sale, the usual marketing items with costs, commission and a note on fees.
 *
 * @property int $id
 * @property int $agency_id
 * @property string|null $intro
 * @property string|null $about
 * @property string $method_of_sale
 * @property list<array{item: string, cost_cents: int}>|null $marketing
 * @property string|null $commission_percent
 * @property string|null $fees_note
 */
class ProposalTemplate extends Model
{
    protected $fillable = ['agency_id', 'intro', 'about', 'method_of_sale', 'marketing', 'commission_percent', 'fees_note'];

    protected function casts(): array
    {
        return ['marketing' => 'array'];
    }
}
