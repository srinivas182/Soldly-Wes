<?php

namespace App\Domain\Inbox\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $agency_id
 * @property int|null $owner_user_id
 * @property string $title
 * @property string $body
 */
class SavedReply extends Model
{
    protected $fillable = ['agency_id', 'owner_user_id', 'title', 'body'];

    /** Starting replies when an agency or seller has saved none of their own. */
    public const DEFAULTS = [
        ['title' => 'Still available', 'body' => "Hi {buyer_first_name},\n\nThanks for asking about {address}. Yes, it's still available. {next_inspection}\n\nYou can see the photos and details here: {listing_url}\n\n{sender_name}"],
        ['title' => 'Book an inspection', 'body' => "Hi {buyer_first_name},\n\nHappy to show you through {address}. {next_inspection} If none of those times suit, reply with a time that does and we'll try to fit you in.\n\n{sender_name}"],
        ['title' => 'Contract and documents', 'body' => "Hi {buyer_first_name},\n\nThe contract and disclosure documents for {address} are available on request. I'll send them through shortly.\n\n{sender_name}"],
    ];
}
