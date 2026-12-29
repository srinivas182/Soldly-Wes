<?php

namespace App\Domain\Messaging;

use App\Domain\Agency\Models\Agency;
use App\Domain\Shared\Audit\AuditLogger;
use App\Domain\Storefront\Domains\OwnDomains;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Agencies' own domain for sending email (Sprint 12.4): the agency adds three DKIM records,
 * Amazon SES verifies them, and from then on its campaign emails, proposals, vendor reports and
 * replies to buyers come from its domain instead of SoldSolo's.
 */
class EmailDomains
{
    public function __construct(private readonly SesIdentities $ses, private readonly AuditLogger $audit, private readonly OwnDomains $domains) {}

    /**
     * @return object{id: int, agency_id: int, domain: string, local_part: string, dkim_tokens: string|null, status: string, verified_at: string|null, last_error: string|null}|null
     */
    public function for(Agency $agency): ?object
    {
        /** @var object{id: int, agency_id: int, domain: string, local_part: string, dkim_tokens: string|null, status: string, verified_at: string|null, last_error: string|null}|null $row */
        $row = DB::table('email_domains')->where('agency_id', $agency->id)->first();

        return $row;
    }

    /** @throws ValidationException */
    public function add(Agency $agency, string $input, string $local, User $by): void
    {
        if (! $this->domains->allowed($agency)) {
            throw ValidationException::withMessages(['email_domain' => 'Sending from your own domain is part of the Pro, Network, Solo Pro and Solo Max plans.']);
        }
        if (! $this->ses->configured()) {
            throw ValidationException::withMessages(['email_domain' => 'Sending from your own domain isn\'t switched on yet. Please try again soon.']);
        }
        $domain = OwnDomains::normalise($input);
        $local = strtolower(trim($local));
        if (! preg_match('/^[a-z0-9][a-z0-9._-]{0,62}$/', $local)) {
            throw ValidationException::withMessages(['local_part' => 'Use letters, numbers, dots or dashes, like hello or sales.']);
        }
        if (DB::table('email_domains')->where('domain', $domain)->where('agency_id', '!=', $agency->id)->exists()) {
            throw ValidationException::withMessages(['email_domain' => 'That domain is already used by another agency on '.Brand::name().'.']);
        }
        try {
            $tokens = $this->ses->create($domain);
        } catch (Throwable) {
            throw ValidationException::withMessages(['email_domain' => 'We couldn\'t set this up with our email service. Please try again in a few minutes.']);
        }
        DB::table('email_domains')->updateOrInsert(['agency_id' => $agency->id], [
            'domain' => $domain, 'local_part' => $local, 'dkim_tokens' => json_encode($tokens), 'status' => 'pending',
            'verified_at' => null, 'last_error' => null, 'updated_at' => now(), 'created_at' => now(),
        ]);
        $this->audit->log('email_domain.added', $agency, [], ['domain' => $domain], $by);
    }

    /**
     * The DKIM records to add.
     *
     * @return list<array{type: string, name: string, value: string}>
     */
    public function records(Agency $agency): array
    {
        $row = $this->for($agency);
        if ($row === null) {
            return [];
        }
        $tokens = json_decode((string) $row->dkim_tokens, true);

        return array_values(array_map(fn (string $t) => ['type' => 'CNAME', 'name' => "{$t}._domainkey", 'value' => "{$t}.dkim.amazonses.com"], is_array($tokens) ? array_filter($tokens, 'is_string') : []));
    }

    /** Ask SES whether the records are in place. Returns true once verified. */
    public function check(Agency $agency): bool
    {
        $row = $this->for($agency);
        if ($row === null) {
            return false;
        }
        try {
            $identity = $this->ses->get($row->domain);
        } catch (Throwable) {
            return $row->status === 'verified';
        }
        $ok = $identity !== null && $this->ses->verified($identity);
        DB::table('email_domains')->where('id', $row->id)->update([
            'status' => $ok ? 'verified' : ($row->status === 'verified' ? 'failing' : 'pending'),
            'verified_at' => $ok ? ($row->verified_at ?? now()) : $row->verified_at,
            'last_checked_at' => now(),
            'last_error' => $ok ? null : 'Amazon SES can\'t see all three DKIM records yet. They can take up to 72 hours, but usually under an hour.',
            'updated_at' => now(),
        ]);

        return $ok;
    }

    public function remove(Agency $agency, User $by): void
    {
        $row = $this->for($agency);
        if ($row === null) {
            return;
        }
        try {
            $this->ses->delete($row->domain);
        } catch (Throwable) {
            // Removing it here matters most; SES clean-up can be retried by the SoldSolo team.
        }
        DB::table('email_domains')->where('id', $row->id)->delete();
        $this->audit->log('email_domain.removed', $agency, [], ['domain' => $row->domain], $by);
    }

    /** The address an agency's emails come from: its own domain once verified, otherwise SoldSolo's. */
    public static function fromAddress(?Agency $agency): string
    {
        if ($agency !== null) {
            $row = DB::table('email_domains')->where('agency_id', $agency->id)->where('status', 'verified')->first(['domain', 'local_part']);
            if ($row !== null) {
                return $row->local_part.'@'.$row->domain;
            }
        }

        return (string) config('mail.from.address');
    }
}
