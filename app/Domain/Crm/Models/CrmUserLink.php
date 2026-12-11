<?php

namespace App\Domain\Crm\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A CRM user matched to a SoldSolo agent.
 *
 * @property int $id
 * @property int $crm_connection_id
 * @property string $remote_id
 * @property string|null $name
 * @property string|null $email
 * @property int|null $user_id
 */
class CrmUserLink extends Model
{
    protected $fillable = ['crm_connection_id', 'remote_id', 'name', 'email', 'user_id'];
}
