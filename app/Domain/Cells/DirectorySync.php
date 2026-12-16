<?php

namespace App\Domain\Cells;

use App\Domain\Agency\Models\Agency;
use App\Domain\Storefront\Domains\StorefrontDomain;
use App\Domain\Storefront\Models\Storefront;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Keeps this cell's entries in the directory as records change (Sprint 49.3), and rebuilds them in full
 * for the nightly repair. Directory writes never break the save that caused them.
 */
class DirectorySync
{
    public function __construct(private readonly Directory $directory) {}

    public function register(): void
    {
        Storefront::saved(function (Storefront $s): void {
            if ($s->wasRecentlyCreated || $s->wasChanged(['slug', 'domain', 'is_house'])) {
                $this->directory->quietly(fn () => $this->storefront($s));
            }
        });
        Storefront::deleted(fn (Storefront $s) => $this->directory->quietly(fn () => $this->forgetStorefront($s)));
        StorefrontDomain::saved(fn (StorefrontDomain $d) => $this->directory->quietly(fn () => $this->domain($d)));
        StorefrontDomain::deleted(fn (StorefrontDomain $d) => $this->directory->quietly(fn () => $this->directory->forgetHost((string) $d->host)));
        // Only when the address that matters changes, not on every save (sign-ins update users often).
        User::saved(function (User $u): void {
            if ($u->wasRecentlyCreated || $u->wasChanged('email')) {
                $this->directory->quietly(fn () => $this->user($u));
            }
        });
        User::deleted(fn (User $u) => $this->directory->quietly(fn () => $this->directory->forgetPerson((string) $u->email)));
        Agency::saved(function (Agency $a): void {
            if ($a->wasRecentlyCreated || $a->wasChanged(['name', 'slug'])) {
                $this->directory->quietly(fn () => $this->directory->putAgency((int) $a->id, (string) $a->name, $a->slug));
            }
        });
        Agency::deleted(fn (Agency $a) => $this->directory->quietly(fn () => $this->directory->forgetAgency((int) $a->id)));
    }

    /**
     * Writes every entry for this cell and removes this cell's entries that no longer exist.
     *
     * @return array{hosts: int, people: int, agencies: int, removed: int}
     */
    public function rebuild(): array
    {
        $db = $this->directory->connection();
        $cell = Cell::id();
        $hosts = [];
        $moved = DB::table('agencies')->where('cell_move_status', 'moved')->pluck('id')->map(fn ($id) => (int) $id)->all();
        Storefront::query()->select(['id', 'slug', 'domain', 'is_house'])->when($moved !== [], fn ($q) => $q->where(fn ($w) => $w->whereNull('agency_id')->orWhereNotIn('agency_id', $moved)))->orderBy('id')->each(function (Storefront $s) use (&$hosts): void {
            foreach ($this->storefrontHosts($s) as $host) {
                $this->directory->putHost($host, 'storefront', (int) $s->id);
                $hosts[] = $host;
            }
        });
        StorefrontDomain::query()->whereIn('status', ['active', 'failing'])
            ->when($moved !== [], fn ($q) => $q->whereIn('storefront_id', Storefront::query()->select('id')->where(fn ($w) => $w->whereNull('agency_id')->orWhereNotIn('agency_id', $moved))))
            ->orderBy('id')->each(function (StorefrontDomain $d) use (&$hosts): void {
                $this->directory->putHost((string) $d->host, 'domain', (int) $d->storefront_id);
                $hosts[] = Str::lower((string) $d->host);
            });
        $removed = $db->table('cell_hosts')->where('cell_id', $cell)->whereNotIn('host', $hosts === [] ? [''] : $hosts)->delete();

        $people = [];
        // People who only belong to agencies that moved away are the other cell's now.
        User::query()->select(['id', 'email'])
            ->when($moved !== [], fn ($q) => $q->whereNotIn('id', DB::table('agency_user')->select('user_id')->whereIn('agency_id', $moved)))
            ->orderBy('id')->each(function (User $u) use (&$people): void {
                $this->directory->putPerson((string) $u->email, touch: false);
                $people[] = Directory::emailHash((string) $u->email);
            });
        $removed += $db->table('cell_people')->where('cell_id', $cell)->whereNotIn('email_hash', $people === [] ? [''] : $people)->delete();

        $agencies = [];
        Agency::query()->select(['id', 'name', 'slug'])->where(fn ($q) => $q->whereNull('cell_move_status')->orWhere('cell_move_status', '!=', 'moved'))->orderBy('id')->each(function (Agency $a) use (&$agencies): void {
            $this->directory->putAgency((int) $a->id, (string) $a->name, $a->slug);
            $agencies[] = (int) $a->id;
        });
        $removed += $db->table('cell_agencies')->where('cell_id', $cell)->whereNotIn('agency_id', $agencies === [] ? [0] : $agencies)->delete();

        return ['hosts' => count($hosts), 'people' => count($people), 'agencies' => count($agencies), 'removed' => $removed];
    }

    /**
     * The site addresses of an agency's storefronts and own domains (for moving it, Sprint 49.4).
     *
     * @return list<array{0: string, 1: string, 2: int}>
     */
    public function hostsForAgency(int $agencyId): array
    {
        $hosts = [];
        foreach (Storefront::query()->where('agency_id', $agencyId)->get() as $s) {
            foreach ($this->storefrontHosts($s) as $host) {
                $hosts[] = [$host, 'storefront', (int) $s->id];
            }
            foreach (StorefrontDomain::query()->where('storefront_id', $s->id)->whereIn('status', ['active', 'failing'])->get() as $d) {
                $hosts[] = [(string) $d->host, 'domain', (int) $s->id];
            }
        }

        return $hosts;
    }

    private function storefront(Storefront $s): void
    {
        foreach (['slug', 'domain'] as $field) {
            $old = $s->getOriginal($field);
            if ($s->wasChanged($field) && is_string($old) && $old !== '') {
                $this->directory->forgetHost($field === 'slug' ? $this->slugHost($old) : $old);
            }
        }
        foreach ($this->storefrontHosts($s) as $host) {
            $this->directory->putHost($host, 'storefront', (int) $s->id);
        }
    }

    private function forgetStorefront(Storefront $s): void
    {
        foreach ($this->storefrontHosts($s) as $host) {
            $this->directory->forgetHost($host);
        }
    }

    private function domain(StorefrontDomain $d): void
    {
        if ($d->wasChanged('host') && is_string($old = $d->getOriginal('host'))) {
            $this->directory->forgetHost($old);
        }
        in_array($d->status, ['active', 'failing'], true)
            ? $this->directory->putHost((string) $d->host, 'domain', (int) $d->storefront_id)
            : $this->directory->forgetHost((string) $d->host);
    }

    private function user(User $u): void
    {
        if ($u->wasChanged('email') && is_string($old = $u->getOriginal('email')) && $old !== '') {
            $this->directory->forgetPerson($old);
        }
        $this->directory->putPerson((string) $u->email);
    }

    /**
     * @return list<string>
     */
    private function storefrontHosts(Storefront $s): array
    {
        $hosts = [];
        if ($s->slug !== '') {
            $hosts[] = $this->slugHost($s->slug);
        }
        if (is_string($s->domain) && $s->domain !== '') {
            $hosts[] = Str::lower($s->domain);
        }
        if ($s->is_house && ($house = (string) config('soldly.domains.house')) !== '') {
            $hosts[] = Str::lower($house);
        }

        return array_values(array_unique(array_filter($hosts, fn ($h) => $h !== '' && $h !== '.')));
    }

    private function slugHost(string $slug): string
    {
        $base = Str::lower((string) config('soldly.domains.storefront_base'));

        return $base === '' ? '' : Str::lower($slug).'.'.$base;
    }
}
