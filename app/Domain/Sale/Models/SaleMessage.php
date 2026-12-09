<?php

namespace App\Domain\Sale\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A message between the seller or agent and a conveyancer, kept with the sale.
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $sale_party_id
 * @property int|null $user_id
 * @property string $author_role
 * @property string $author_name
 * @property string $body
 * @property Carbon|null $created_at
 */
class SaleMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['listing_id', 'sale_party_id', 'user_id', 'author_role', 'author_name', 'body'];
}
