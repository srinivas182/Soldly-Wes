<?php

namespace App\Domain\PropertyCard;

use App\Domain\Api\Webhooks\Webhooks;
use App\Domain\PropertyCard\Models\PropertyCard;
use App\Domain\PropertyCard\Models\PropertyCardFile;
use App\Domain\PropertyCard\Models\PropertyCardRoom;
use App\Domain\PropertyCard\Models\PropertyCardThing;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Shared\Features\FeatureManager;
use App\Domain\Sre\SreConnect;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sprint 72.9: "Keep my card on SRE too". With the owner's yes, the card goes to Social Real Estate's door
 * (`POST /soldly/cards`), then every photo one at a time (`POST /soldly/cards/{id}/photos`, 60 at most), signed
 * like the listing news (`Soldly-Signature`, SRE's partner-app secret). Only after the last photo is in does the
 * owner see the link. Receipts and label photos are never sent (label photos are not even kept). What a helper
 * added and the owner has not kept is not sent either. SRE off or down: the card here is untouched.
 */
class CardToSre
{
    public const FEATURE = 'property_card_sre';

    public const MAX_PHOTOS = 60;

    public const AGREEMENT = 'Send my Property Card, with photos and prices, to Social Real Estate. I open it there with my own sign-in.';

    public function __construct(private readonly CardFiles $files, private readonly SreConnect $sre, private readonly AuditLogger $audit) {}

    public static function on(): bool
    {
        return PropertyCards::on() && app(FeatureManager::class)->enabled(self::FEATURE);
    }

    /** Homes and commercial places of the types SRE takes (Srini's correction 4): every type on the card is one of them. */
    public static function takes(PropertyCard $card): bool
    {
        return array_key_exists((string) $card->property_type, CardChoices::types($card->category));
    }

    /**
     * What goes in the first call.
     *
     * @return array<string, mixed>
     */
    public function payload(PropertyCard $card, string $email): array
    {
        $rooms = $card->rooms()->get()->values();
        $index = $rooms->pluck('id')->flip();

        return [
            'id' => $card->id,
            'email' => $email,
            'agreed_at' => $card->sre_agreed_at?->timezone('Australia/Sydney')->toIso8601String(),
            'home' => [
                'unit' => $card->unit_number, 'street_number' => $card->street_number, 'street' => $card->street_name, 'suburb' => $card->suburb,
                'state' => $card->state, 'postcode' => $card->postcode, 'category' => CardChoices::typeLabel($card->category, (string) $card->property_type),
                'beds' => $card->beds, 'baths' => $card->baths, 'cars' => $card->cars, 'land_m2' => $card->land_m2, 'house_m2' => $card->house_m2,
            ],
            'rooms' => $rooms->map(fn (PropertyCardRoom $r) => array_filter([
                'kind' => $r->kind, 'name' => $r->name, 'long_m' => $r->long_m, 'wide_m' => $r->wide_m, 'ceiling_m' => $r->ceiling_m, 'area_m2' => $r->area_m2,
                'floor' => $this->own($r, 'floor'), 'walls' => $this->own($r, 'walls'), 'bench' => $this->own($r, 'bench'),
                'ceiling' => $r->ceiling, 'heating' => $r->heating !== null && $r->heating !== [] ? implode(', ', $r->heating) : null,
                'window_type' => $r->window_type, 'window_cover' => $r->window_cover, 'window_size' => $r->window_size, 'window_locks' => $r->window_locks,
                'storage' => $r->storage, 'notes' => $r->notes,
                'extras' => array_slice($r->extras ?? [], 0, CardChoices::MAX_EXTRAS),
            ], fn ($v) => $v !== null && $v !== [] && $v !== ''))->all(),
            'things' => PropertyCardThing::query()->where('property_card_id', $card->id)->whereNull('added_by_link_id')->orderBy('id')->get()->map(fn (PropertyCardThing $t) => [
                'room' => $t->property_card_room_id !== null && $index->has($t->property_card_room_id) ? (int) $index[$t->property_card_room_id] : null,
                'name' => $t->name, 'brand' => $t->brand, 'model' => $t->model, 'power' => $t->power, 'serial' => $t->serial,
                'paid' => $t->price !== null && $t->price !== '' ? (float) $t->price : null,
                'bought_on' => $t->bought_on?->format('Y-m-d'), 'warranty_until' => $t->warranty_until?->format('Y-m-d'), 'stays' => (bool) $t->stays,
            ])->values()->all(),
        ];
    }

    /** A field a helper filled in and the owner has not kept yet stays behind. */
    private function own(PropertyCardRoom $room, string $field): ?string
    {
        return array_key_exists($field, $room->helper_fields ?? []) ? null : $room->{$field};
    }

    /**
     * The photos that go: the front first, then each room's, the owner's own only, 60 at most.
     *
     * @return list<array{file: PropertyCardFile, room: int|null}>
     */
    public function photos(PropertyCard $card): array
    {
        $index = $card->rooms()->pluck('id')->flip();
        $list = [];
        if ($card->front_file_id !== null && ($front = PropertyCardFile::query()->whereKey($card->front_file_id)->whereNull('added_by_link_id')->first()) !== null) {
            $list[] = ['file' => $front, 'room' => null];
        }
        $rooms = PropertyCardFile::query()->where('property_card_id', $card->id)->where('kind', 'photo')->whereNull('added_by_link_id')->whereNotNull('property_card_room_id')->orderBy('position')->orderBy('created_at')->get()
            ->sortBy(fn (PropertyCardFile $f) => $index[$f->property_card_room_id] ?? 999)->values();
        foreach ($rooms as $f) {
            $list[] = ['file' => $f, 'room' => isset($index[$f->property_card_room_id]) ? (int) $index[$f->property_card_room_id] : null];
        }

        return array_slice($list, 0, self::MAX_PHOTOS);
    }

    /** Sends the card, then every photo; only then is the link kept for the owner to see. */
    public function send(PropertyCard $card): void
    {
        $secret = $this->sre->app()?->webhook_secret;
        $owner = $card->owner;
        if ($secret === null || $secret === '' || $owner === null) {
            $this->fail($card, 'closed', 'no partner app or owner');

            return;
        }
        $base = rtrim((string) config('sre.base_url'), '/');
        try {
            $answer = $this->post($base.'/soldly/cards', $this->payload($card, (string) $owner->email), $secret);
            if ($answer->status() !== 201 || ! is_string($answer->json('link')) || ! is_numeric($answer->json('id'))) {
                $this->fail($card, $answer->status() === 422 ? 'refused' : 'closed', 'card '.$answer->status());

                return;
            }
            $id = (int) $answer->json('id');
            $sent = 0;
            foreach ($this->photos($card) as $photo) {
                $reply = $this->post($base.'/soldly/cards/'.$id.'/photos', ['room' => $photo['room'], 'photo' => base64_encode($this->files->read($photo['file'], 'large'))], $secret);
                if (! $reply->successful()) {
                    $this->fail($card, $reply->status() === 422 ? 'refused' : 'closed', 'photo '.$reply->status());

                    return;
                }
                $sent++;
            }
        } catch (ConnectionException $e) {
            $this->fail($card, 'closed', 'connection: '.$e->getMessage());

            return;
        }
        $ends = $answer->json('ends_at');
        $card->forceFill([
            'sre_status' => 'sent', 'sre_problem' => null, 'sre_card_id' => $id, 'sre_link' => encrypt((string) $answer->json('link')),
            'sre_link_ends_at' => is_string($ends) ? now()->parse($ends) : now()->addDays(30), 'sre_photos' => $sent, 'sre_sent_at' => now(),
        ])->save();
        $this->audit->log('property_card.sent_to_sre', null, [], ['card' => $card->id, 'photos' => $sent], $owner);
    }

    /** The link, only once every photo is in. */
    public static function link(PropertyCard $card): ?string
    {
        if ($card->sre_status !== 'sent' || $card->sre_link === null || ($card->sre_link_ends_at !== null && $card->sre_link_ends_at->isPast())) {
            return null;
        }

        return decrypt($card->sre_link);
    }

    /** @param array<string, mixed> $body */
    private function post(string $url, array $body, string $secret): Response
    {
        $json = (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return Http::timeout(30)->connectTimeout(10)->acceptJson()
            ->withHeaders(['Soldly-Signature' => Webhooks::signature($secret, now()->getTimestamp(), $json)])
            ->withBody($json, 'application/json')->post($url);
    }

    private function fail(PropertyCard $card, string $problem, string $why): void
    {
        Log::warning('Property Card to SRE did not go through', ['card' => $card->id, 'why' => $why]);
        $card->forceFill(['sre_status' => 'failed', 'sre_problem' => $problem])->save();
    }
}
