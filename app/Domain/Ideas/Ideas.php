<?php

namespace App\Domain\Ideas;

use App\Domain\Shared\Audit\AuditLogger;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Ideas and problems from everyone who uses Soldly, and What's new (Sprint 35.1). There is no
 * upsell layer: what anyone needs is built once and shipped to everyone, and the people who
 * asked are told when it's live.
 */
class Ideas
{
    public const DISK = 'local';

    public function __construct(private readonly AuditLogger $audit, private readonly Rewards $rewards) {}

    public static function audience(string $area): string
    {
        return $area === 'seller' ? 'seller' : 'pro';
    }

    /**
     * @param  array{kind: string, title: string, body: string, page?: string|null, browser?: string|null, screen?: string|null, error?: string|null, share_name?: bool}  $data
     */
    public function submit(User $user, string $area, ?int $agencyId, array $data, ?UploadedFile $screenshot = null): Idea
    {
        $kind = in_array($data['kind'], ['idea', 'problem', 'security'], true) ? $data['kind'] : 'idea';
        $context = $kind === 'idea' ? null : array_filter([
            'browser' => isset($data['browser']) ? mb_substr((string) $data['browser'], 0, 300) : null,
            'screen' => isset($data['screen']) ? mb_substr((string) $data['screen'], 0, 20) : null,
            'error' => isset($data['error']) ? self::redact((string) $data['error']) : null,
        ]);
        $idea = Idea::query()->create([
            'user_id' => $user->id, 'agency_id' => $agencyId, 'area' => $area, 'audience' => self::audience($area), 'kind' => $kind,
            'title' => mb_substr(trim($data['title']), 0, 160), 'body' => mb_substr(trim($data['body']), 0, 5000),
            'page' => $kind === 'idea' ? null : self::path($data['page'] ?? null), 'context' => $context === [] ? null : $context,
            'status' => 'new', 'share_name' => (bool) ($data['share_name'] ?? false),
        ]);
        if ($screenshot !== null) {
            $idea->forceFill(['screenshot_path' => $screenshot->store('ideas/'.$idea->id, self::DISK)])->save();
        }
        $this->follow($idea, $user, true);
        if ($kind === 'idea') {
            $this->vote($idea, $user, true);
        }
        $this->audit->log('idea.submitted', $idea, [], ['kind' => $kind], $user);

        return $idea;
    }

    /**
     * Ideas already on the board that sound like what the person is typing, so they can vote instead.
     *
     * @return Collection<int, Idea>
     */
    public function similar(string $audience, string $text, int $limit = 5): Collection
    {
        $words = self::words($text);
        if ($words === []) {
            return collect();
        }
        $ideas = Idea::query()->where('audience', $audience)->where('kind', 'idea')->whereNull('hidden_at')->where('status', '!=', 'merged')
            ->where(function ($q) use ($words): void {
                foreach ($words as $w) {
                    $q->orWhereRaw('lower(title) like ?', ['%'.$w.'%']);
                }
            })->limit(50)->get();

        return $ideas->map(fn (Idea $i) => [$i, self::overlap($words, self::words($i->title))])->filter(fn ($p) => $p[1] >= 0.34)
            ->sortByDesc(fn ($p) => $p[1] * 1000 + $p[0]->votes_count)->take($limit)->map(fn ($p) => $p[0])->values();
    }

    /** One vote each; voting also follows. */
    public function vote(Idea $idea, User $user, bool $on): void
    {
        if (! $idea->isPublic()) {
            throw ValidationException::withMessages(['idea' => 'This idea can\'t take votes.']);
        }
        DB::transaction(function () use ($idea, $user, $on): void {
            $has = DB::table('idea_votes')->where('idea_id', $idea->id)->where('user_id', $user->id)->exists();
            if ($on && ! $has) {
                DB::table('idea_votes')->insert(['idea_id' => $idea->id, 'user_id' => $user->id, 'created_at' => now()]);
                $this->follow($idea, $user, true);
            } elseif (! $on && $has) {
                DB::table('idea_votes')->where('idea_id', $idea->id)->where('user_id', $user->id)->delete();
            }
            $idea->forceFill(['votes_count' => DB::table('idea_votes')->where('idea_id', $idea->id)->count()])->save();
        });
    }

    public function follow(Idea $idea, User $user, bool $on): void
    {
        if ($on) {
            DB::table('idea_followers')->insertOrIgnore(['idea_id' => $idea->id, 'user_id' => $user->id, 'created_at' => now()]);
        } else {
            DB::table('idea_followers')->where('idea_id', $idea->id)->where('user_id', $user->id)->delete();
        }
    }

    /** HQ moves an idea or problem on; everyone following it is told (shipping is told by What's new). */
    public function setStatus(Idea $idea, string $status, ?string $note, User $by): void
    {
        if (! isset($idea->statuses()[$status]) || $status === 'merged') {
            throw ValidationException::withMessages(['status' => 'Choose a status for this '.($idea->kind === 'idea' ? 'idea' : 'problem').'.']);
        }
        if ($status === 'declined' && trim((string) $note) === '') {
            throw ValidationException::withMessages(['note' => 'Say why, so everyone who asked understands.']);
        }
        $from = $idea->status;
        $idea->forceFill(['status' => $status, 'status_note' => $note !== null ? mb_substr(trim($note), 0, 1000) : $idea->status_note,
            'shipped_at' => in_array($status, ['shipped', 'fixed'], true) ? ($idea->shipped_at ?? now()) : null])->save();
        $this->audit->log('idea.status', $idea, ['status' => $from], ['status' => $status], $by);
        if ($from !== $status && $status !== 'new' && ! ($status === 'shipped' && $idea->releases()->whereNotNull('published_at')->exists())) {
            Notification::send($idea->followers()->get(), new IdeaStatusChanged($idea));
        }
        $this->rewards->earned($idea); // credits for the sender when it ships or is confirmed (Sprint 35.2)
    }

    /** Two ideas that are the same: votes and followers move to one, and the other points to it. */
    public function merge(Idea $from, Idea $into, User $by): void
    {
        if ($from->id === $into->id || $from->kind !== $into->kind || $into->status === 'merged') {
            throw ValidationException::withMessages(['into' => 'Choose a different, open '.($from->kind === 'idea' ? 'idea' : 'problem').' to merge into.']);
        }
        DB::transaction(function () use ($from, $into): void {
            foreach (['idea_votes', 'idea_followers'] as $table) {
                $users = DB::table($table)->where('idea_id', $from->id)->pluck('user_id');
                foreach ($users as $userId) {
                    DB::table($table)->insertOrIgnore(['idea_id' => $into->id, 'user_id' => $userId, 'created_at' => now()]);
                }
            }
            $into->forceFill(['votes_count' => DB::table('idea_votes')->where('idea_id', $into->id)->count()])->save();
            $from->forceFill(['status' => 'merged', 'merged_into_id' => $into->id])->save();
        });
        $this->audit->log('idea.merged', $from, [], ['into' => $into->id], $by);
        Notification::send($from->followers()->get(), new IdeaStatusChanged($from->refresh()));
    }

    public function hide(Idea $idea, bool $hidden, User $by): void
    {
        $idea->forceFill(['hidden_at' => $hidden ? now() : null])->save();
        $this->audit->log($hidden ? 'idea.hidden' : 'idea.shown', $idea, [], [], $by);
    }

    /**
     * Open ideas that look like duplicates, for HQ to merge in one click.
     *
     * @return list<array{from: Idea, into: Idea, score: float}>
     */
    public function mergeSuggestions(int $limit = 20): array
    {
        $open = Idea::query()->where('kind', 'idea')->whereNotIn('status', ['merged', 'shipped', 'declined'])->whereNull('hidden_at')->latest('id')->limit(500)->get();
        $words = $open->mapWithKeys(fn (Idea $i) => [$i->id => self::words($i->title.' '.Str::limit($i->body, 200, ''))]);
        $pairs = [];
        foreach ($open as $a) {
            foreach ($open as $b) {
                if ($a->id >= $b->id || $a->audience !== $b->audience) {
                    continue;
                }
                $score = self::overlap($words[$a->id], $words[$b->id]);
                if ($score >= 0.5) {
                    [$from, $into] = $a->votes_count > $b->votes_count ? [$b, $a] : [$a, $b];
                    $pairs[] = ['from' => $from, 'into' => $into, 'score' => round($score, 2)];
                }
            }
        }
        usort($pairs, fn ($x, $y) => $y['score'] <=> $x['score']);

        return array_slice($pairs, 0, $limit);
    }

    /** HQ publishes What's new: the linked ideas ship, and everyone who asked, voted or followed is told. */
    public function publish(Release $release, User $by): void
    {
        if ($release->published_at !== null) {
            return;
        }
        $release->forceFill(['published_at' => now()])->save();
        $ideas = $release->ideas()->get();
        $people = collect();
        foreach ($ideas as $idea) {
            if ($idea->kind === 'idea' && $idea->status !== 'shipped') {
                $idea->forceFill(['status' => 'shipped', 'shipped_at' => now()])->save();
            }
            $this->rewards->earned($idea);
            $people = $people->merge($idea->followers()->get())->merge($idea->voters()->get());
        }
        Notification::send($people->unique('id')->values(), new IdeaShipped($release));
        $this->audit->log('release.published', $release, [], ['ideas' => $ideas->pluck('id')->all()], $by);
    }

    /**
     * Releases for an audience, newest first.
     *
     * @return Builder<Release>
     */
    public function releasesFor(string $audience): Builder
    {
        return Release::query()->whereNotNull('published_at')->whereIn('audience', ['everyone', $audience])->latest('published_at');
    }

    public function unread(User $user, string $audience): int
    {
        return $this->releasesFor($audience)->when($user->whats_new_read_at !== null, fn ($q) => $q->where('published_at', '>', $user->whats_new_read_at))->count();
    }

    /** Only the path of a page: no query string, which can hold tokens. */
    public static function path(?string $page): ?string
    {
        if ($page === null || $page === '') {
            return null;
        }
        $path = (string) parse_url($page, PHP_URL_PATH);

        return $path !== '' ? mb_substr($path, 0, 300) : null;
    }

    /** An error message without emails, long numbers or tokens. */
    public static function redact(string $text): string
    {
        $text = preg_replace('/[\w.+-]+@[\w-]+\.[\w.-]+/', '[email]', $text) ?? $text;
        $text = preg_replace('/\b[A-Za-z0-9_-]{24,}\b/', '[token]', $text) ?? $text;
        $text = preg_replace('/\+?\d[\d ]{6,}\d/', '[number]', $text) ?? $text;

        return mb_substr($text, 0, 500);
    }

    /** @return list<string> */
    public static function words(string $text): array
    {
        $stop = ['the', 'and', 'for', 'with', 'that', 'this', 'from', 'have', 'would', 'could', 'should', 'please', 'able', 'when', 'into', 'more', 'what', 'your', 'about'];
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text)) ?: [];

        return array_values(array_unique(array_filter($words, fn ($w) => mb_strlen($w) >= 4 && ! in_array($w, $stop, true))));
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    private static function overlap(array $a, array $b): float
    {
        if ($a === [] || $b === []) {
            return 0.0;
        }
        $same = count(array_intersect($a, $b));

        return $same / min(count($a), count($b));
    }

    /** The screenshot, for HQ only. */
    public function screenshot(Idea $idea): ?string
    {
        return $idea->screenshot_path !== null ? Storage::disk(self::DISK)->path($idea->screenshot_path) : null;
    }
}
