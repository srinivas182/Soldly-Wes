<?php

namespace App\Domain\Contact\Import;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $contact_import_id
 * @property int|null $contact_id
 * @property string $action
 * @property array{fields?: array<string, mixed>|null, consent_id?: int|null}|null $previous
 */
class ContactImportItem extends Model
{
    protected $fillable = ['contact_import_id', 'contact_id', 'action', 'previous'];

    protected function casts(): array
    {
        return ['previous' => 'array'];
    }
}
