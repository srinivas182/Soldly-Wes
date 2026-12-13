<?php

namespace App\Domain\Newsletter;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Agency\Models\Agency;
use App\Domain\AgentTools\AgentTools;
use App\Domain\Brand\BrandKits;
use App\Domain\Campaigns\Mail\CampaignEmail;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Domain\Listing\Enums\MediaType;
use App\Domain\Listing\Models\Listing;
use App\Domain\Listing\Models\ListingMedia;
use App\Domain\Listing\Public\PublicListings;
use App\Domain\Marketing\Templates\MarketingData;
use App\Domain\Messaging\EmailDomains;
use App\Domain\Newsletter\Jobs\SendNewsletter;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mime\Message;
use Throwable;

/**
 * Newsletters (Sprint 33.5): one-offs from the template library, and the monthly market update.
 * Only people who agreed to marketing email get them; every email carries one-click unsubscribe,
 * and opens and clicks feed the contact's engagement score.
 */
class Newsletters
{
    public const MAX_BLOCKS = 20;

    public function __construct(
        private readonly BrandKits $brands,
        private readonly MarketingData $data,
        private readonly PublicListings $public,
        private readonly Engagement $engagement,
        private readonly AuditLogger $audit,
    ) {}

    public function canManage(User $user, int $agencyId): bool
    {
        return in_array($user->roleIn($agencyId), [AgencyRole::Principal, AgencyRole::Admin], true);
    }

    /** A new one-off from the template library. */
    public function start(Agency $agency, User $by, string $template): Newsletter
    {
        $t = NewsletterTemplates::all()[$template] ?? abort(404);

        return Newsletter::query()->create(['agency_id' => $agency->id, 'user_id' => $by->id, 'created_by' => $by->id, 'kind' => 'one_off', 'subject' => $t['subject'],
            'blocks' => $t['blocks'], 'audience' => ['groups' => array_keys(Newsletter::GROUPS), 'tag' => null, 'everyone' => false], 'status' => 'draft']);
    }

    /**
     * @param  array{subject: string, blocks: list<array<string, mixed>>, audience: array{groups?: list<string>, tag?: string|null, everyone?: bool}}  $data
     */
    public function update(Newsletter $newsletter, User $by, array $data): void
    {
        if (! $newsletter->editable()) {
            throw ValidationException::withMessages(['subject' => 'This newsletter has already gone.']);
        }
        $everyone = (bool) ($data['audience']['everyone'] ?? false) && $this->canManage($by, $newsletter->agency_id); // only principals send to the whole agency
        $newsletter->forceFill([
            'subject' => mb_substr(trim($data['subject']), 0, 150),
            'blocks' => $this->cleanBlocks($newsletter->agency_id, $data['blocks']),
            'audience' => ['groups' => array_values(array_intersect($data['audience']['groups'] ?? [], array_keys(Newsletter::GROUPS))), 'tag' => ($t = trim((string) ($data['audience']['tag'] ?? ''))) !== '' ? mb_substr($t, 0, 40) : null, 'everyone' => $everyone],
        ])->save();
    }

    /** Send now (queued) or at a time. */
    public function send(Newsletter $newsletter, User $by, ?\DateTimeInterface $at = null): void
    {
        if (! $newsletter->editable()) {
            throw ValidationException::withMessages(['send' => 'This newsletter has already gone.']);
        }
        if ($this->audience($newsletter)->count() === 0) {
            throw ValidationException::withMessages(['send' => 'Nobody in this audience has agreed to marketing email yet.']);
        }
        // Sprint 33.9: HQ may have paused sending, and the agency may want to approve agents' newsletters.
        $tools = app(AgentTools::class);
        if (($paused = $tools->sendingPaused($newsletter->agency_id)) !== null) {
            throw ValidationException::withMessages(['send' => 'Email marketing is paused for your agency: '.$paused]);
        }
        if ($newsletter->kind === 'one_off' && ! $this->canManage($by, $newsletter->agency_id) && $tools->controls($newsletter->agency_id)->newsletter_approval && $newsletter->approved_by === null) {
            $newsletter->forceFill(['status' => 'waiting', 'scheduled_at' => $at ?? now()])->save();

            return;
        }
        $newsletter->forceFill(['status' => 'scheduled', 'scheduled_at' => $at ?? now()])->save();
        $this->audit->log('newsletter.scheduled', Agency::query()->find($newsletter->agency_id), [], ['newsletter' => $newsletter->id, 'at' => $newsletter->scheduled_at?->toIso8601String()], $by);
        if ($at === null || $at <= now()) {
            SendNewsletter::dispatch($newsletter->id);
        }
    }

    /** A principal approves an agent's newsletter (Sprint 33.9). */
    public function approve(Newsletter $newsletter, User $by): void
    {
        abort_unless($this->canManage($by, $newsletter->agency_id) && $newsletter->status === 'waiting', 403);
        $newsletter->forceFill(['approved_by' => $by->id, 'status' => 'draft'])->save();
        $this->send($newsletter, $by, $newsletter->scheduled_at !== null && $newsletter->scheduled_at->isFuture() ? $newsletter->scheduled_at : null);
    }

    public function cancel(Newsletter $newsletter): void
    {
        if (in_array($newsletter->status, ['scheduled', 'waiting'], true)) {
            $newsletter->forceFill(['status' => 'cancelled'])->save();
        }
    }

    /** Every few minutes: newsletters whose time has come. */
    public function tick(): int
    {
        $due = Newsletter::query()->where('status', 'scheduled')->where('scheduled_at', '<=', now())->pluck('id');
        foreach ($due as $id) {
            SendNewsletter::dispatch((int) $id);
        }

        return $due->count();
    }

    /** Sends to everyone in the audience not sent to yet (safe to run again after a failure). */
    public function deliver(Newsletter $newsletter): int
    {
        if (! in_array($newsletter->status, ['scheduled', 'sending'], true)) {
            return 0;
        }
        if (app(AgentTools::class)->sendingPaused($newsletter->agency_id) !== null) {
            return 0; // HQ paused this agency's email marketing (Sprint 33.9); it stays scheduled
        }
        $newsletter->forceFill(['status' => 'sending'])->save();
        $agency = Agency::query()->findOrFail($newsletter->agency_id);
        $sender = $newsletter->user_id !== null ? User::query()->find($newsletter->user_id) : null;
        $brand = $this->brands->resolve($agency);
        $from = EmailDomains::fromAddress($agency);
        $fromName = $sender !== null ? $sender->name.' at '.$brand->name : $brand->name;
        $sent = 0;
        foreach ($this->audience($newsletter)->lazyById(200) as $contact) {
            if (DB::table('newsletter_recipients')->where('newsletter_id', $newsletter->id)->where('contact_id', $contact->id)->exists()) {
                continue;
            }
            $token = Str::lower(Str::random(40));
            DB::table('newsletter_recipients')->insert(['newsletter_id' => $newsletter->id, 'contact_id' => $contact->id, 'token' => $token, 'created_at' => now(), 'updated_at' => now()]);
            $unsubscribe = url("/n/{$token}/unsubscribe");
            $html = $this->render($newsletter, $contact, $token, $unsubscribe);
            $sentMail = Mail::to((string) $contact->email)->send(new CampaignEmail($this->merge($newsletter->subject, $contact, $sender, $agency), $html, $from, $fromName, $unsubscribe, $sender?->email, $token));
            $original = $sentMail?->getOriginalMessage();
            $sesId = $original instanceof Message ? $original->getHeaders()->get('X-SES-Message-ID')?->getBodyAsString() : null;
            DB::table('newsletter_recipients')->where('token', $token)->update(['sent_at' => now(), 'ses_message_id' => is_string($sesId) && $sesId !== '' ? mb_substr($sesId, 0, 120) : null, 'updated_at' => now()]);
            $sent++;
        }
        $newsletter->forceFill(['status' => 'sent', 'sent_at' => now(), 'metrics' => ['sent' => (int) DB::table('newsletter_recipients')->where('newsletter_id', $newsletter->id)->whereNotNull('sent_at')->count()]])->save();

        return $sent;
    }

    /**
     * Who gets it: the agency's contacts who agreed to marketing email and haven't unsubscribed.
     * An agent's newsletter goes to the people they look after; a principal can send to everyone.
     *
     * @return Builder<Contact>
     */
    public function audience(Newsletter $newsletter): Builder
    {
        $a = $newsletter->audience ?? [];
        $groups = $a['groups'] ?? array_keys(Newsletter::GROUPS);
        $tag = $a['tag'] ?? null;

        return Contact::query()->where('agency_id', $newsletter->agency_id)->whereNull('merged_into_id')->whereNotNull('email')->whereNull('opted_out_at')->whereNull('email_bounced_at')
            ->whereHas('consents', fn (Builder $q) => $q->where('purpose', 'marketing')->whereNull('withdrawn_at')->where(fn (Builder $q) => $q->whereNull('channel')->orWhere('channel', 'email')))
            ->when(! ($a['everyone'] ?? false) && $newsletter->user_id !== null, fn (Builder $q) => $q->where('agent_id', $newsletter->user_id))
            ->whereIn('kind', $groups === [] ? ['none'] : $groups)
            ->when($tag !== null, fn (Builder $q) => $q->whereJsonContains('tags', $tag));
    }

    /**
     * Sent, opened, clicked, unsubscribed, bounced and complaints for one newsletter.
     *
     * @return array{sent: int, delivered: int, opened: int, clicked: int, unsubscribed: int, bounced: int, complaints: int}
     */
    public function report(Newsletter $newsletter): array
    {
        $r = DB::table('newsletter_recipients')->where('newsletter_id', $newsletter->id)->whereNotNull('sent_at')
            ->selectRaw('count(*) as sent, count(opened_at) as opened, count(clicked_at) as clicked, count(unsubscribed_at) as unsubscribed, count(bounced_at) as bounced, count(complained_at) as complaints')->first();
        $n = fn (string $k): int => (int) ($r->{$k} ?? 0);

        return ['sent' => $n('sent'), 'delivered' => $n('sent') - $n('bounced'), 'opened' => $n('opened'), 'clicked' => $n('clicked'), 'unsubscribed' => $n('unsubscribed'), 'bounced' => $n('bounced'), 'complaints' => $n('complaints')];
    }

    /** The open pixel: once per person. */
    public function opened(string $token): void
    {
        $row = $this->recipient($token);
        if ($row !== null && $row['opened_at'] === null) {
            DB::table('newsletter_recipients')->where('id', $row['id'])->update(['opened_at' => now(), 'updated_at' => now()]);
            $this->engage((int) $row['contact_id'], 'open');
        }
    }

    /** A tracked link: counted, then on to the page (with the visitor key for the agency's own site). */
    public function clicked(string $token, string $target): string
    {
        $row = $this->recipient($token);
        if ($row === null) {
            return $target;
        }
        DB::table('newsletter_recipients')->where('id', $row['id'])->update(['clicked_at' => DB::raw('coalesce(clicked_at, now())'), 'opened_at' => DB::raw('coalesce(opened_at, now())'), 'updated_at' => now()]);
        $this->engage((int) $row['contact_id'], 'click');
        $storefront = Storefront::query()->where('agency_id', (int) $row['agency_id'])->first();
        if ($storefront !== null && str_starts_with($target, rtrim($storefront->url('/'), '/'))) {
            return $target.(str_contains($target, '?') ? '&' : '?').'k='.$token;
        }

        return $target;
    }

    /** One click stops all marketing from this agency to this person, at once (Spam Act 2003). */
    public function unsubscribe(string $token): ?string
    {
        $row = $this->recipient($token);
        if ($row === null) {
            return null;
        }
        DB::table('newsletter_recipients')->where('id', $row['id'])->update(['unsubscribed_at' => DB::raw('coalesce(unsubscribed_at, now())'), 'updated_at' => now()]);
        $contact = Contact::query()->find((int) $row['contact_id']);
        if ($contact !== null) {
            app(Contacts::class)->optOut($contact);
        }
        $name = Agency::query()->whereKey((int) $row['agency_id'])->value('name');

        return is_string($name) ? $name : null;
    }

    /** The email itself, for one person (or for a preview, with no token). */
    public function render(Newsletter $newsletter, ?Contact $contact, ?string $token, ?string $unsubscribe): string
    {
        $agency = Agency::query()->findOrFail($newsletter->agency_id);
        $sender = $newsletter->user_id !== null ? User::query()->find($newsletter->user_id) : null;
        $brand = $this->brands->resolve($agency);
        $link = fn (string $url): string => $token !== null && $url !== '' ? URL::signedRoute('newsletters.click', ['token' => $token, 'u' => $url]) : $url;
        $merge = fn (string $text): string => $this->merge($text, $contact, $sender, $agency);
        $blocks = [];
        foreach ($newsletter->blocks as $b) {
            $type = (string) ($b['type'] ?? '');
            $blocks[] = match ($type) {
                'listings' => ['type' => 'listings', 'title' => $merge((string) ($b['title'] ?? '')), 'items' => $this->listingCards($agency, array_values(array_map('intval', (array) ($b['ids'] ?? []))), $link)],
                'button' => ['type' => 'button', 'label' => $merge((string) ($b['label'] ?? '')), 'url' => $link((string) ($b['url'] ?? ''))],
                'market' => ['type' => 'market', 'title' => (string) ($b['title'] ?? ''), 'rows' => (array) ($b['rows'] ?? [])],
                'article' => ['type' => 'article', 'title' => $merge((string) ($b['title'] ?? '')), 'text' => $merge((string) ($b['text'] ?? ''))],
                default => ['type' => $type === 'heading' ? 'heading' : 'text', 'text' => $merge((string) ($b['text'] ?? ''))],
            };
        }
        $profile = $sender !== null ? DB::table('agent_profiles')->where('agency_id', $agency->id)->where('user_id', $sender->id)->first(['phone', 'title']) : null;
        $title = $profile !== null && is_string($profile->title) ? $profile->title : null;
        $phone = $profile !== null && is_string($profile->phone) ? $profile->phone : null;
        $html = view('mail.newsletter', [
            'subject' => $merge($newsletter->subject),
            'blocks' => array_values(array_filter($blocks, fn (array $b) => $b['type'] !== 'listings' || $b['items'] !== [])),
            'brand' => ['name' => $brand->name, 'colour' => $brand->colour(), 'text_on' => $brand->textOn(), 'logo_url' => $brand->logoUrl() !== null ? url($brand->logoUrl()) : null, 'legal' => $brand->legalLines()],
            'agent' => $sender !== null ? ['name' => $sender->name, 'title' => $title, 'phone' => $phone, 'email' => $sender->email] : null,
            'unsubscribeUrl' => $unsubscribe,
        ])->render();
        if ($token !== null) {
            $html = str_replace('</body>', '<img src="'.e(url("/n/{$token}.gif")).'" width="1" height="1" alt="" style="display:block;border:0;"></body>', $html);
        }

        return $html;
    }

    public function merge(string $text, ?Contact $contact, ?User $sender, Agency $agency): string
    {
        $first = $contact !== null ? Str::before(trim((string) $contact->name), ' ') : 'Alex';

        return strtr($text, ['{first_name}' => $first !== '' ? $first : 'there', '{agent_name}' => $sender !== null ? $sender->name : $agency->name, '{agency}' => $agency->name]);
    }

    private function engage(int $contactId, string $kind): void
    {
        try {
            $contact = Contact::query()->find($contactId);
            if ($contact !== null) {
                $this->engagement->record($contact, $kind);
            }
        } catch (Throwable $e) {
            report($e); // never break the redirect or the pixel
        }
    }

    /** @return array{id: int, contact_id: int, opened_at: string|null, agency_id: int}|null */
    private function recipient(string $token): ?array
    {
        $row = DB::table('newsletter_recipients')->join('newsletters', 'newsletters.id', '=', 'newsletter_recipients.newsletter_id')
            ->where('newsletter_recipients.token', $token)->first(['newsletter_recipients.id', 'newsletter_recipients.contact_id', 'newsletter_recipients.opened_at', 'newsletters.agency_id']);

        return $row === null ? null : ['id' => (int) $row->id, 'contact_id' => (int) $row->contact_id, 'opened_at' => is_string($row->opened_at) ? $row->opened_at : null, 'agency_id' => (int) $row->agency_id];
    }

    /**
     * @param  list<int>  $ids
     * @param  callable(string): string  $link
     * @return list<array{headline: string, address: string, price: string, facts: string, url: string, photo: string|null}>
     */
    private function listingCards(Agency $agency, array $ids, callable $link): array
    {
        $out = [];
        foreach (Listing::acrossAgencies()->where('agency_id', $agency->id)->whereIn('id', array_slice($ids, 0, 6))->get()->sortBy(fn (Listing $l) => array_search($l->id, $ids, true)) as $listing) {
            $l = $this->data->for($listing)['listing'];
            $storefront = $this->data->storefrontFor($listing);
            $media = $listing->media()->where('type', MediaType::Photo->value)->orderBy('position')->first();
            $photo = $media instanceof ListingMedia ? $this->public->photoUrl($listing, $media, 'medium') : null;
            $out[] = ['headline' => $l['headline'], 'address' => $l['address'], 'price' => $l['price'], 'facts' => implode(' · ', $l['facts']), 'url' => $link($l['url']),
                'photo' => $photo !== null ? ($storefront !== null ? $storefront->url($photo) : url($photo)) : null];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    private function cleanBlocks(int $agencyId, array $blocks): array
    {
        if ($blocks === [] || count($blocks) > self::MAX_BLOCKS) {
            throw ValidationException::withMessages(['blocks' => 'A newsletter has 1 to '.self::MAX_BLOCKS.' blocks.']);
        }
        $out = [];
        foreach ($blocks as $i => $b) {
            $text = fn (string $k, int $max): string => mb_substr(trim((string) ($b[$k] ?? '')), 0, $max);
            $out[] = match ((string) ($b['type'] ?? '')) {
                'heading' => ['type' => 'heading', 'text' => $text('text', 150)],
                'text' => ['type' => 'text', 'text' => $text('text', 5000)],
                'listings' => ['type' => 'listings', 'title' => $text('title', 100), 'ids' => DB::table('listings')->where('agency_id', $agencyId)->whereIn('id', array_slice(array_map('intval', (array) ($b['ids'] ?? [])), 0, 6))->pluck('id')->map(fn ($id) => (int) $id)->all()],
                'button' => ['type' => 'button', 'label' => $text('label', 60), 'url' => preg_match('#^https://#', $text('url', 500)) === 1 ? $text('url', 500) : throw ValidationException::withMessages(["blocks.$i" => 'Button links start with https://'])],
                'article' => ['type' => 'article', 'title' => $text('title', 150), 'text' => $text('text', 5000)],
                'market' => ['type' => 'market', 'title' => $text('title', 100), 'rows' => array_slice((array) ($b['rows'] ?? []), 0, 6)],
                default => throw ValidationException::withMessages(["blocks.$i" => 'Unknown block.']),
            };
        }

        return $out;
    }
}
