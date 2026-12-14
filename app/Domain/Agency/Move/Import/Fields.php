<?php

namespace App\Domain\Agency\Move\Import;

use App\Domain\Contact\Import\ContactImports;

/** What each kind of file can hold, and the column names old systems use for each (Sprint 34.2). */
final class Fields
{
    public const KINDS = ['contacts', 'listings', 'notes', 'open_homes', 'enquiries'];

    /** Kinds that become history on a contact's timeline (Sprint 34.3). */
    public const HISTORY = ['open_homes', 'enquiries'];

    private const PERSON = [
        'email' => ['email', 'contact email', 'email address', 'e mail', 'attendee email', 'buyer email', 'enquirer email'],
        'mobile' => ['mobile', 'phone', 'contact mobile', 'mobile number', 'phone number', 'contact phone', 'attendee mobile', 'attendee phone', 'buyer mobile', 'enquirer phone'],
        'name' => ['name', 'full name', 'contact', 'contact name', 'attendee', 'attendee name', 'buyer', 'buyer name', 'enquirer', 'enquirer name', 'person'],
        'first_name' => ['first name', 'firstname', 'given name'],
        'last_name' => ['last name', 'lastname', 'surname'],
    ];

    private const HOME = ['address', 'property', 'property address', 'listing', 'listing address', 'home', 'open home', 'inspection address', 'enquiry property', 'property enquired', 'listing title'];

    public const LISTINGS = [
        'id' => ['id', 'listing id', 'property id', 'unique id', 'uniqueid', 'reference', 'ref', 'listing ref', 'property ref', 'listing number', 'record id', 'listing no'],
        'status' => ['status', 'listing status', 'stage', 'sale status', 'property status'],
        'kind' => ['listing type', 'sale or rent', 'sale type', 'sale lease', 'for sale or lease', 'method', 'category', 'property category', 'listing category'],
        'property_type' => ['property type', 'type', 'building type', 'dwelling type', 'property style', 'property class'],
        'address' => ['address', 'property address', 'full address', 'street address', 'listing address', 'display address'],
        'unit' => ['unit', 'unit number', 'unit no', 'sub number', 'subnumber', 'lot'],
        'street_number' => ['street number', 'street no', 'number', 'house number', 'street num', 'streetnumber'],
        'street' => ['street', 'street name', 'road', 'streetname'],
        'suburb' => ['suburb', 'locality', 'town', 'city', 'suburb name'],
        'state' => ['state', 'region'],
        'postcode' => ['postcode', 'post code', 'postal code', 'zip', 'zip code', 'pcode'],
        'price' => ['price', 'list price', 'asking price', 'search price', 'price from', 'listed price', 'price min'],
        'price_text' => ['price text', 'display price', 'price view', 'price display', 'advertised price', 'price advertised', 'priceview'],
        'rent' => ['rent', 'weekly rent', 'rent per week', 'rent pw', 'price per week'],
        'bedrooms' => ['bedrooms', 'beds', 'bed', 'bedroom'],
        'bathrooms' => ['bathrooms', 'baths', 'bath', 'bathroom'],
        'cars' => ['car spaces', 'cars', 'car', 'parking', 'garages', 'car parks', 'carparks', 'garage', 'carspaces'],
        'land' => ['land size', 'land area', 'land', 'block size', 'land sqm', 'land m2', 'landarea'],
        'headline' => ['headline', 'title', 'heading', 'ad headline', 'advert headline'],
        'description' => ['description', 'body', 'ad copy', 'advert text', 'property description', 'advert body'],
        'sold_price' => ['sold price', 'sale price', 'price sold', 'selling price', 'sold for', 'soldprice'],
        'sold_date' => ['sold date', 'sale date', 'date sold', 'settlement date', 'contract date', 'unconditional date', 'exchange date', 'solddate'],
        'agent' => ['agent', 'listing agent', 'agent name', 'salesperson', 'lead agent', 'primary agent', 'assigned agent', 'agent 1'],
        'agent_email' => ['agent email', 'listing agent email', 'salesperson email', 'agent 1 email'],
        'photos' => ['photos', 'images', 'image urls', 'photo urls', 'pictures', 'image url', 'photo url'],
    ];

    public const NOTES = [
        'note' => ['note', 'notes', 'body', 'comment', 'comments', 'details', 'text', 'activity', 'activity notes', 'message', 'summary', 'note text', 'description'],
        'date' => ['date', 'created', 'created at', 'date created', 'activity date', 'note date', 'when', 'timestamp', 'logged', 'date time', 'datetime'],
        'email' => ['email', 'contact email', 'email address', 'e mail'],
        'mobile' => ['mobile', 'phone', 'contact mobile', 'mobile number', 'phone number', 'contact phone'],
        'name' => ['contact', 'contact name', 'name', 'full name', 'person'],
        'first_name' => ['first name', 'firstname', 'given name'],
        'last_name' => ['last name', 'lastname', 'surname'],
        'type' => ['type', 'activity type', 'note type', 'kind', 'category'],
        'agent' => ['agent', 'user', 'staff', 'created by', 'author', 'logged by', 'owner', 'entered by'],
    ];

    public const OPEN_HOMES = [
        ...self::PERSON,
        'address' => self::HOME,
        'date' => ['date', 'open home date', 'inspection date', 'attended', 'attended on', 'date attended', 'check in', 'checked in', 'inspection time', 'open home time', 'time'],
        'interest' => ['interest', 'interest level', 'rating', 'buyer rating', 'temperature', 'buyer interest'],
        'notes' => ['notes', 'comments', 'feedback', 'comment', 'note'],
    ];

    public const ENQUIRIES = [
        ...self::PERSON,
        'address' => self::HOME,
        'date' => ['date', 'enquiry date', 'received', 'received at', 'created', 'created at', 'date received', 'time'],
        'message' => ['message', 'enquiry', 'comments', 'body', 'enquiry message', 'question', 'text', 'comment'],
        'source' => ['source', 'channel', 'portal', 'lead source', 'via', 'enquiry source'],
    ];

    /** Plain names for the "match this column" choices. */
    public const LABELS = [
        'name' => 'Name', 'first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'mobile' => 'Mobile', 'kind' => 'Type',
        'marketing' => 'Marketing consent', 'notes' => 'Notes', 'phone' => 'Other phone', 'address' => 'Address', 'tags' => 'Tags or groups',
        'agent' => 'Agent', 'created' => 'Date added', 'id' => 'Listing ID', 'status' => 'Status', 'property_type' => 'Property type',
        'unit' => 'Unit', 'street_number' => 'Street number', 'street' => 'Street', 'suburb' => 'Suburb', 'state' => 'State', 'postcode' => 'Postcode',
        'price' => 'Price', 'price_text' => 'Price shown', 'rent' => 'Rent per week', 'bedrooms' => 'Bedrooms', 'bathrooms' => 'Bathrooms', 'cars' => 'Car spaces',
        'land' => 'Land size', 'headline' => 'Headline', 'description' => 'Description', 'sold_price' => 'Sold price', 'sold_date' => 'Sold date',
        'agent_email' => 'Agent email', 'photos' => 'Photo links', 'note' => 'Note', 'date' => 'Date', 'type' => 'Activity type',
        'interest' => 'Interest (hot, warm, cold)', 'message' => 'Their message', 'source' => 'Where it came from',
    ];

    /** @return array<string, list<string>> */
    public static function for(string $kind): array
    {
        return match ($kind) {
            'contacts' => ContactImports::FIELDS,
            'listings' => self::LISTINGS,
            'notes' => self::NOTES,
            'open_homes' => self::OPEN_HOMES,
            'enquiries' => self::ENQUIRIES,
            default => [],
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function choices(string $kind): array
    {
        $fields = array_keys(self::for($kind));
        if ($kind === 'listings') {
            $fields = array_values(array_unique([...$fields, 'kind']));
        }

        return array_map(fn (string $f) => ['value' => $f, 'label' => $kind === 'listings' && $f === 'kind' ? 'Sale or rent' : (self::LABELS[$f] ?? $f)], $fields);
    }
}
