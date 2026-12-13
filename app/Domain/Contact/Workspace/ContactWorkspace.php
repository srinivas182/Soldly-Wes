<?php

namespace App\Domain\Contact\Workspace;

use App\Domain\Agency\Models\Agency;
use App\Domain\Contact\Contacts;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Models\ContactActivity;
use App\Domain\Contact\Phone;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\Pipeline;
use App\Domain\Plans\FollowUpPlans;
use App\Domain\Plans\PlanEnrolment;
use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Adding, editing and logging touches with contacts, for agents and principals (Sprint 33.1). */
class ContactWorkspace
{
    /** Outcomes that count as following someone up after an open home. */
    private const REACHED = ['answered', 'left_message', 'booked', 'booked_appraisal', 'not_interested'];

    /** Outcomes that stop the person's follow-up plans (Sprint 33.6). */
    private const STOPS_PLANS = ['booked', 'booked_appraisal', 'not_interested', 'wrong_number'];

    public function __construct(private readonly Contacts $contacts, private readonly AuditLogger $audit) {}

    /**
     * Quick add: matched on email or mobile, so the same person is never added twice.
     *
     * @param  array{name?: string|null, email?: string|null, mobile?: string|null, phone?: string|null, address?: string|null, kind?: string|null, tags?: list<string>|null, notes?: string|null, private?: bool, marketing?: bool}  $data
     * @return array{0: Contact, 1: bool} the contact, and whether it was already there
     */
    public function add(Agency $agency, User $by, array $data): array
    {
        $email = isset($data['email']) && $data['email'] !== '' ? mb_strtolower(trim($data['email'])) : null;
        $mobile = Phone::normalise($data['mobile'] ?? null);
        if ($email === null && $mobile === null) {
            throw ValidationException::withMessages(['mobile' => 'Add a mobile or an email, so you can reach them.']);
        }
        $owner = ['agency_id' => $agency->id, 'owner_user_id' => null];
        $before = Contacts::owned($owner)->where(fn ($q) => $q->when($email !== null, fn ($q) => $q->orWhere('email', $email))->when($mobile !== null, fn ($q) => $q->orWhere('mobile', $mobile)))->first();
        $kind = in_array($data['kind'] ?? null, array_keys(Contact::KINDS), true) ? (string) $data['kind'] : 'buyer';
        $contact = $this->contacts->match($owner, $data['name'] ?? null, $email, $mobile, 'agent', $kind);
        $contact->forceFill([
            'agent_id' => $contact->agent_id ?? $by->id,
            'phone' => $contact->phone ?? Phone::normalise($data['phone'] ?? null),
            'address' => $contact->address ?? $this->clean($data['address'] ?? null, 255),
            'tags' => $this->tags([...($contact->tags ?? []), ...($data['tags'] ?? [])]),
            'notes' => $this->appendNote($contact->notes, $data['notes'] ?? null),
            'private' => $before === null ? (bool) ($data['private'] ?? false) : $contact->private,
        ])->save();
        if (($data['marketing'] ?? false) && $contact->opted_out_at === null) {
            $this->contacts->giveConsent($contact, 'recorded by '.$by->name);
        }
        $this->audit->log($before === null ? 'contact.added' : 'contact.updated', $contact, [], ['by_agent' => $by->id], $by);

        return [$contact, $before !== null];
    }

    /**
     * @param  array{name?: string|null, email?: string|null, mobile?: string|null, phone?: string|null, address?: string|null, kind?: string, tags?: list<string>|null, notes?: string|null, private?: bool, agent_id?: int|null}  $data
     */
    public function update(Contact $contact, User $by, array $data, bool $canAssign): void
    {
        $old = $contact->only(['name', 'email', 'mobile', 'phone', 'address', 'kind', 'tags', 'private', 'agent_id']);
        $values = [
            'name' => $this->clean($data['name'] ?? $contact->name, 160),
            'email' => array_key_exists('email', $data) ? ($data['email'] !== null && $data['email'] !== '' ? mb_strtolower(trim($data['email'])) : null) : $contact->email,
            'mobile' => array_key_exists('mobile', $data) ? Phone::normalise($data['mobile']) : $contact->mobile,
            'phone' => array_key_exists('phone', $data) ? Phone::normalise($data['phone']) : $contact->phone,
            'address' => array_key_exists('address', $data) ? $this->clean($data['address'], 255) : $contact->address,
            'kind' => $data['kind'] ?? $contact->kind,
            'tags' => array_key_exists('tags', $data) ? $this->tags($data['tags'] ?? []) : $contact->tags,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $contact->notes,
            'private' => array_key_exists('private', $data) ? (bool) $data['private'] : $contact->private,
        ];
        if ($canAssign && array_key_exists('agent_id', $data)) {
            $values['agent_id'] = $data['agent_id'];
        }
        if ($values['email'] === null && $values['mobile'] === null) {
            throw ValidationException::withMessages(['mobile' => 'Keep a mobile or an email.']);
        }
        $contact->forceFill($values)->save();
        $this->audit->log('contact.updated', $contact, $old, $contact->only(array_keys($old)), $by);
    }

    /** A call, text, email, meeting or note. Reaching someone after an open home counts as following them up. */
    public function log(Contact $contact, User $by, string $kind, ?string $outcome, ?string $body): ContactActivity
    {
        if (! array_key_exists($kind, ContactActivity::KINDS)) {
            throw ValidationException::withMessages(['kind' => 'Choose call, text, email, meeting or note.']);
        }
        if ($outcome !== null && ! array_key_exists($outcome, ContactActivity::OUTCOMES)) {
            throw ValidationException::withMessages(['outcome' => 'Choose what happened.']);
        }
        if ($kind === 'note' && blank($body)) {
            throw ValidationException::withMessages(['body' => 'Write the note.']);
        }
        $activity = ContactActivity::query()->create([
            'agency_id' => (int) $contact->agency_id, 'contact_id' => $contact->id, 'user_id' => $by->id, 'kind' => $kind,
            'outcome' => $kind === 'note' ? null : $outcome, 'body' => $this->clean($body, 5000), 'happened_at' => now(),
        ]);
        if ($kind !== 'note' && in_array($outcome, self::REACHED, true)) {
            DB::table('inspection_attendances')->where('contact_id', $contact->id)->whereNull('followed_up_at')
                ->whereIn('listing_id', DB::table('listings')->where('agency_id', $contact->agency_id)->select('id'))->update(['followed_up_at' => now()]);
        }
        if ($outcome === 'wrong_number') {
            $this->audit->log('contact.wrong_number', $contact, [], ['mobile' => $contact->mobile], $by);
        }
        // What happened on the call updates the person's plans and the pipeline (Sprint 33.6).
        if ($kind !== 'note' && in_array($outcome, self::STOPS_PLANS, true)) {
            foreach (PlanEnrolment::query()->where('contact_id', $contact->id)->where('status', 'active')->get() as $enrolment) {
                app(FollowUpPlans::class)->stop($enrolment, ContactActivity::OUTCOMES[$outcome].' ('.$by->name.')');
            }
        }
        if ($outcome === 'booked_appraisal') {
            $this->appraisalBooked($contact, $by);
        }

        return $activity;
    }

    /**
     * @param  list<mixed>  $tags
     * @return list<string>|null
     */
    public function tags(array $tags): ?array
    {
        $clean = [];
        foreach ($tags as $tag) {
            $tag = is_string($tag) ? trim(mb_substr($tag, 0, 40)) : '';
            if ($tag !== '' && ! in_array(mb_strtolower($tag), array_map('mb_strtolower', $clean), true)) {
                $clean[] = $tag;
            }
        }

        return $clean === [] ? null : array_slice($clean, 0, 30);
    }

    private function clean(?string $value, int $max): ?string
    {
        $value = $value !== null ? trim($value) : null;

        return $value === null || $value === '' ? null : mb_substr($value, 0, $max);
    }

    private function appendNote(?string $notes, ?string $add): ?string
    {
        $add = $this->clean($add, 2000);
        if ($add === null || str_contains((string) $notes, $add)) {
            return $notes;
        }

        return trim(($notes ?? '')."\n".$add);
    }

    /** Their open deal moves to "appraisal booked", or a new deal starts there. */
    private function appraisalBooked(Contact $contact, User $by): void
    {
        $deal = PipelineDeal::query()->where('agency_id', $contact->agency_id)->where('contact_id', $contact->id)->whereIn('stage', ['new'])->latest('id')->first();
        if ($deal !== null) {
            app(Pipeline::class)->move($deal, 'appraisal_booked', $by);

            return;
        }
        if (PipelineDeal::query()->where('agency_id', $contact->agency_id)->where('contact_id', $contact->id)->where('stage', 'appraisal_booked')->exists()) {
            return;
        }
        (new PipelineDeal(['agency_id' => (int) $contact->agency_id, 'agent_id' => $contact->agent_id ?? $by->id, 'contact_id' => $contact->id, 'name' => $contact->displayName(),
            'email' => $contact->email, 'phone' => $contact->mobile, 'address' => $contact->address ?? 'Address to confirm', 'source' => 'manual', 'stage' => 'appraisal_booked']))->forceFill(['stage_changed_at' => now()])->save();
    }
}
