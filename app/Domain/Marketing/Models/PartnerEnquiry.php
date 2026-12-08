<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Marketing\Enums\EnquiryStatus;
use App\Domain\Marketing\Enums\EnquiryType;
use App\Domain\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An enquiry from the public site: an agency wanting to join, or a general question.
 *
 * @property int $id
 * @property EnquiryType $type
 * @property EnquiryStatus $status
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $agency_name
 * @property int|null $offices
 * @property string|null $state
 * @property string|null $message
 * @property string|null $ip_address
 * @property Carbon $created_at
 */
class PartnerEnquiry extends Model
{
    use Auditable;

    protected $fillable = ['type', 'status', 'name', 'email', 'phone', 'agency_name', 'offices', 'state', 'message', 'ip_address'];

    protected $attributes = ['status' => 'new'];

    protected function casts(): array
    {
        return [
            'type' => EnquiryType::class,
            'status' => EnquiryStatus::class,
            'offices' => 'integer',
        ];
    }

    /**
     * Contact details are personal information: keep them out of the audit trail.
     *
     * @return list<string>
     */
    protected function auditExcludedAttributes(): array
    {
        return ['email', 'phone', 'message', 'ip_address'];
    }
}
