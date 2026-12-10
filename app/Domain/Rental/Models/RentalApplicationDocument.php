<?php

namespace App\Domain\Rental\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A file a renter attached to their application (Sprint 17.3), stored encrypted and deleted 90
 * days after the last decision on an application that used it.
 *
 * @property int $id
 * @property int $rental_applicant_id
 * @property string $kind
 * @property string $original_name
 * @property string $mime
 * @property int $size_bytes
 * @property string $disk
 * @property string $path
 * @property Carbon|null $delete_after
 * @property Carbon|null $removed_at
 * @property Carbon|null $file_deleted_at
 * @property Carbon $created_at
 * @property-read RentalApplicant $applicant
 */
class RentalApplicationDocument extends Model
{
    public const KINDS = ['payslip' => 'Payslip', 'bank_statement' => 'Bank statement', 'reference' => 'Rental reference', 'employment' => 'Employment letter',
        'id_supporting' => 'Supporting ID (Medicare, student card)', 'other' => 'Other'];

    protected $fillable = ['rental_applicant_id', 'kind', 'original_name', 'mime', 'size_bytes', 'disk', 'path', 'delete_after', 'removed_at', 'file_deleted_at'];

    protected $hidden = ['path', 'disk'];

    protected function casts(): array
    {
        return ['delete_after' => 'datetime', 'removed_at' => 'datetime', 'file_deleted_at' => 'datetime', 'size_bytes' => 'integer'];
    }

    /** @return BelongsTo<RentalApplicant, $this> */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(RentalApplicant::class, 'rental_applicant_id');
    }

    public function label(): string
    {
        return self::KINDS[$this->kind] ?? 'Document';
    }
}
