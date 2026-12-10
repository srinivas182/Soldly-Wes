<?php

namespace App\Domain\Trust\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One fact that makes a buyer riskier (Sprint 17.5), keyed by email and mobile like ID checks.
 *
 * @property int $id
 * @property string|null $email_hash
 * @property string|null $mobile_hash
 * @property string $kind
 * @property string|null $detail
 * @property int|null $listing_id
 * @property Carbon $created_at
 */
class TrustSignal extends Model
{
    public const UPDATED_AT = null;

    /** What sellers read: plain, factual, never an accusation. */
    public const WORDS = [
        'disposable_email' => 'Their email address is from a throwaway email service.',
        'virtual_number' => 'Their phone number is a virtual (internet) number, not a mobile.',
        'overseas_number' => 'Their phone number is from overseas.',
        'offers_far_apart' => 'They have made offers on several homes far apart in the last week.',
        'id_failed' => 'An ID check for them did not pass.',
        'copied_messages' => 'They have sent the same message to several homes.',
    ];

    protected $fillable = ['email_hash', 'mobile_hash', 'kind', 'detail', 'listing_id'];
}
