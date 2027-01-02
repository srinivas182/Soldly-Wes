<?php

namespace App\Domain\Seller\Portals;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Domain\Billing\Gst;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Syndication\Models\Portal;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Check latest prices with AI" (Sprint 75.3, minutes of 2 Jan 2027). The uploaded rate cards stay the prices sellers pay;
 * this only flags when a portal's public price page seems to say something different. For each extra portal with a price
 * page link, the page is read and the AI compares it with HQ's prices. A suggestion is kept only when the page's own words
 * it quotes are really on the page, and it waits for HQ to accept or ignore it: nothing changes by itself.
 */
final class PortalPriceCheck
{
    private const RULES = <<<'TXT'
You compare a property portal's public price page with the prices an Australian private-sale platform charges sellers for
listing on that portal. Report a difference only when the page clearly states a price for the same thing (a private seller's
or standard residential sale listing on that portal, and the same postcode or asking-price band where the page gives one).
Prices on the platform are before GST; say whether the page's price includes GST. Never guess: if the page gives no clear
price, report nothing.

Reply with JSON only:
{"suggestions": [{"row": the id of the platform's price row it applies to, or null for a price the platform has no row for,
  "price": the page's price in dollars as a number, "includes_gst": true or false,
  "covers": "what the page says the price is for, in at most 12 words",
  "quote": "the exact words from the page that state the price, copied character for character, at most 30 words"}],
 "note": "one short sentence on what the page showed"}
TXT;

    public function __construct(private readonly AiClient $ai) {}

    /**
     * Checks every extra portal that has a price page link.
     *
     * @return array{checked: list<string>, skipped: list<string>, suggested: int, problems: list<string>}
     */
    public function run(User $by): array
    {
        $out = ['checked' => [], 'skipped' => [], 'suggested' => 0, 'problems' => []];
        if (! $this->ai->available()) {
            $out['problems'][] = 'The AI is not switched on yet.';

            return $out;
        }
        $portals = Portal::query()->whereIn('key', (array) config('soldly.private_portals.optional'))->orderBy('sort_order')->get();
        foreach ($portals as $portal) {
            /** @var Portal $portal */
            $url = (string) $portal->getAttribute('price_page_url');
            if ($url === '') {
                $out['skipped'][] = $portal->name;

                continue;
            }
            try {
                $out['suggested'] += $this->check($portal, $url);
                $out['checked'][] = $portal->name;
            } catch (Throwable $e) {
                report($e);
                $out['problems'][] = "{$portal->name}: ".($e instanceof AiException ? $e->getMessage() : 'the price page could not be read.');
            }
        }
        app(AuditLogger::class)->log('private_selling.portal_prices_checked', null, [], $out, $by);

        return $out;
    }

    /** One portal: read its page, ask the AI, keep the suggestions the page backs up. Returns how many were added. */
    private function check(Portal $portal, string $url): int
    {
        $response = Http::timeout(20)->withHeaders(['User-Agent' => Brand::name().' price check (HQ)'])->get($url);
        $response->throw();
        $text = $this->text($response->body());
        if (mb_strlen($text) < 40) {
            throw new AiException('the price page had no text to read.');
        }

        $rows = PortalPrice::query()->where('portal_key', $portal->key)->orderBy('id')->get();
        $ours = $rows->map(fn (PortalPrice $p) => [
            'row' => $p->id, 'postcodes' => $p->postcode_from === null && $p->postcode_to === null ? 'all of Australia' : ($p->postcode_from ?? '0200').' to '.($p->postcode_to ?? '9999'),
            'asking_price' => $p->price_from === null && $p->price_to === null ? 'any' : '$'.number_format((int) $p->price_from).' to '.($p->price_to === null ? 'any' : '$'.number_format($p->price_to)),
            'package' => $p->package_slug ?? 'any', 'price_before_gst' => $p->amount_cents / 100,
        ])->values()->all();

        $result = $this->ai->complete((string) config('ai.models.checker'), self::RULES, [[
            'type' => 'text',
            'text' => "Portal: {$portal->name}\nPrice page: {$url}\n\nThe platform's prices for this portal (JSON):\n"
                .json_encode($ours, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n\nText of the price page:\n".$text,
        ]], 1500);
        $json = $result->json();

        $haystack = $this->normal($text);
        $gst = 1 + Gst::percent() / 100;
        $added = 0;
        DB::transaction(function () use ($json, $rows, $portal, $url, $haystack, $gst, &$added): void {
            foreach (array_slice((array) ($json['suggestions'] ?? []), 0, 20) as $s) {
                if (! is_array($s) || ! is_numeric($s['price'] ?? null) || ! is_string($s['quote'] ?? null)) {
                    continue;
                }
                $quote = Str::limit(Str::squish($s['quote']), 390, '');
                if ($quote === '' || ! str_contains($haystack, $this->normal($quote))) {
                    continue; // not the page's own words: dropped
                }
                $cents = (int) round(((float) $s['price'] / (($s['includes_gst'] ?? false) === true ? $gst : 1)) * 100);
                $row = is_numeric($s['row'] ?? null) ? $rows->firstWhere('id', (int) $s['row']) : null;
                if ($cents <= 0 || ($row !== null && $row->amount_cents === $cents)) {
                    continue;
                }
                $already = DB::table('portal_price_suggestions')->where('portal_key', $portal->key)->where('status', 'pending')
                    ->where('portal_price_id', $row?->id)->where('suggested_cents', $cents)->exists();
                if ($already) {
                    continue;
                }
                DB::table('portal_price_suggestions')->insert([
                    'portal_key' => $portal->key, 'portal_price_id' => $row?->id, 'current_cents' => $row?->amount_cents,
                    'suggested_cents' => $cents, 'covers' => is_string($s['covers'] ?? null) ? Str::limit(Str::squish($s['covers']), 190, '') : null,
                    'quote' => $quote, 'source_url' => $url, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
                ]);
                $added++;
            }
            $portal->forceFill(['prices_checked_at' => now()])->save();
            PortalPrice::query()->where('portal_key', $portal->key)->update(['checked_at' => now()]);
        });

        return $added;
    }

    /** Accept a suggestion: the row takes the new price (or a new row is added for all of Australia). */
    public function accept(int $id, User $by): void
    {
        $s = DB::table('portal_price_suggestions')->where('id', $id)->where('status', 'pending')->first();
        abort_if($s === null, 404);
        DB::transaction(function () use ($s, $by): void {
            $row = $s->portal_price_id !== null ? PortalPrice::query()->whereKey((int) $s->portal_price_id)->first() : null;
            if ($row !== null) {
                $row->forceFill(['amount_cents' => $s->suggested_cents, 'checked_at' => now()])->save();
            } else {
                PortalPrice::query()->create(['portal_key' => $s->portal_key, 'amount_cents' => $s->suggested_cents, 'note' => Str::limit('From the price page: '.($s->covers ?? ''), 200, '')])
                    ->forceFill(['checked_at' => now()])->save();
            }
            DB::table('portal_price_suggestions')->where('id', $s->id)->update(['status' => 'accepted', 'decided_by' => $by->id, 'decided_at' => now(), 'updated_at' => now()]);
        });
        app(AuditLogger::class)->log('private_selling.portal_price_suggestion_accepted', null, ['cents' => $s->current_cents], ['cents' => $s->suggested_cents, 'portal' => $s->portal_key], $by);
    }

    public function ignore(int $id, User $by): void
    {
        $updated = DB::table('portal_price_suggestions')->where('id', $id)->where('status', 'pending')
            ->update(['status' => 'ignored', 'decided_by' => $by->id, 'decided_at' => now(), 'updated_at' => now()]);
        abort_if($updated === 0, 404);
    }

    /**
     * The suggestions waiting for HQ.
     *
     * @return list<array{id: int, portal: string, current_cents: int|null, suggested_cents: int, covers: string|null, quote: string, source_url: string, found: string}>
     */
    public function pending(): array
    {
        $names = Portal::query()->pluck('name', 'key');

        return array_values(DB::table('portal_price_suggestions')->where('status', 'pending')->orderBy('id')->get()->map(fn ($s) => [
            'id' => (int) $s->id, 'portal' => (string) ($names[$s->portal_key] ?? $s->portal_key),
            'current_cents' => $s->current_cents === null ? null : (int) $s->current_cents, 'suggested_cents' => (int) $s->suggested_cents,
            'covers' => $s->covers === null ? null : (string) $s->covers, 'quote' => (string) $s->quote, 'source_url' => (string) $s->source_url,
            'found' => Carbon::parse($s->created_at)->setTimezone('Australia/Sydney')->format('j M Y'),
        ])->all());
    }

    /** The readable text of a web page: no scripts, styles or tags, squeezed, at most 40,000 characters. */
    private function text(string $html): string
    {
        $html = preg_replace('#<(script|style|noscript|svg)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
        $text = html_entity_decode(strip_tags(str_replace(['<br', '</p>', '</li>', '</tr>', '</div>'], ["\n<br", "\n</p>", "\n</li>", "\n</tr>", "\n</div>"], $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return mb_substr(trim(preg_replace('/[ \t]+/', ' ', preg_replace("/\n\s*\n+/", "\n", $text) ?? $text) ?? $text), 0, 40000);
    }

    /** Lower case with single spaces and straight quotes, for checking a quote is on the page. */
    private function normal(string $text): string
    {
        return Str::lower(Str::squish(str_replace(['’', '‘', '“', '”', "\u{00A0}"], ["'", "'", '"', '"', ' '], $text)));
    }
}
