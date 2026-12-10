<?php

namespace App\Domain\Mcp\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One tool call from an AI assistant (Sprint 16.3), counted for the admin usage page. No search
 * words, messages or personal details are kept.
 *
 * @property int $id
 * @property string $tool
 * @property string $client
 * @property int $results
 * @property bool $ok
 * @property bool $enquiry_sent
 * @property Carbon $created_at
 */
class McpRequest extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['tool', 'client', 'results', 'ok', 'enquiry_sent'];

    protected function casts(): array
    {
        return ['ok' => 'boolean', 'enquiry_sent' => 'boolean', 'results' => 'integer'];
    }
}
