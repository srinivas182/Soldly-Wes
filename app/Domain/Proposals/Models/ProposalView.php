<?php

namespace App\Domain\Proposals\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Time spent on one section of a proposal. No IP address or location is kept (decision 6).
 *
 * @property int $id
 * @property int $proposal_id
 * @property string $section
 * @property int $seconds
 * @property string $device
 * @property Carbon|null $created_at
 */
class ProposalView extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['proposal_id', 'section', 'seconds', 'device'];
}
