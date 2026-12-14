<?php

namespace App\Domain\Agency\Move\Import;

use Illuminate\Database\Eloquent\Model;

/**
 * A column name one old system uses, and what it holds (Sprint 34.2).
 *
 * @property int $id
 * @property string $vendor
 * @property string $kind
 * @property string $header
 * @property string|null $field
 * @property int $uses
 */
class ImportTemplate extends Model
{
    protected $fillable = ['vendor', 'kind', 'header', 'field', 'uses'];
}
