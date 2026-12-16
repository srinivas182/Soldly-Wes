<?php

namespace App\Domain\Billing\PayLater;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A pay-at-settlement partner connected by HQ (agency_id null, for Soldly's own packages) or by an
 * agency for its storefront (Sprint 48.3). The partner's key is kept encrypted.
 *
 * @property int $id
 * @property int|null $agency_id
 * @property string $partner property_credit or campaignagent
 * @property bool $enabled
 * @property string|null $integration_key
 * @property string $application_url
 * @property string $fee_note
 * @property string $notify_email
 * @property Carbon|null $updated_at
 */
class PayLaterPartner extends Model
{
    protected $fillable = ['agency_id', 'partner', 'enabled', 'integration_key', 'application_url', 'fee_note', 'notify_email'];

    protected $hidden = ['integration_key'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'integration_key' => 'encrypted'];
    }

    public function name(): string
    {
        return PayLater::PARTNERS[$this->partner]['name'] ?? $this->partner;
    }
}
