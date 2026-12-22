<?php

namespace App\Http\Controllers\Leads;

use App\Domain\Agent\Tasks;
use App\Domain\Contact\Models\Contact;
use App\Domain\Contact\Phone;
use App\Domain\Contact\Workspace\ContactAccess;
use App\Domain\Contact\Workspace\ContactWorkspace;
use App\Domain\Leads\FollowUpWords;
use App\Domain\Leads\Models\PipelineDeal;
use App\Domain\Leads\NextSteps;
use App\Domain\Leads\Pipeline;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Quick add from anywhere in the back office (Sprint 50.7): one line for a new seller or buyer. The same person is
 * matched to their existing contact before anything is saved; a seller becomes a pipeline prospect with the stage's
 * next step, a buyer a contact with a note, and a follow-up becomes a task.
 */
class QuickAddController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly ContactAccess $access, private readonly ContactWorkspace $workspace) {}

    public static function routes(string $area): void
    {
        Route::get('quick-add/match', [static::class, 'match'])->defaults('area', $area)->middleware('throttle:60,1')->name('quick-add.match');
        Route::post('quick-add', [static::class, 'store'])->defaults('area', $area)->middleware('throttle:60,1')->name('quick-add.store');
    }

    /** People already in the agency's contacts with this email or mobile, that this person can see. */
    public function match(Request $request): JsonResponse
    {
        $email = mb_strtolower(trim((string) $request->query('email', '')));
        $mobile = Phone::normalise((string) $request->query('phone', ''));
        if ($email === '' && $mobile === null) {
            return response()->json(['matches' => []]);
        }
        $agency = $this->current->get() ?? abort(404);
        $matches = $this->access->visible($this->user($request), $agency)->whereNull('merged_into_id')
            ->where(fn ($q) => $q->when($email !== '', fn ($w) => $w->orWhereRaw('lower(email) = ?', [$email]))->when($mobile !== null, fn ($w) => $w->orWhere('mobile', $mobile)))
            ->limit(3)->get()->map(fn (Contact $c) => ['id' => $c->id, 'name' => $c->displayName(), 'email' => $c->email, 'mobile' => Phone::display($c->mobile), 'kind' => Contact::KINDS[$c->kind] ?? $c->kind]);

        return response()->json(['matches' => $matches->values()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['seller', 'buyer'])],
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['required_if:type,seller', 'nullable', 'string', 'max:200'],
            'note' => ['nullable', 'string', 'max:2000'],
            'follow_up' => ['nullable', 'string', 'max:190'],
            'due' => ['nullable', 'date_format:Y-m-d'],
        ], ['address.required_if' => 'Add the address of the home they might sell.']);
        $agency = $this->current->get() ?? abort(404);
        $user = $this->user($request);
        $area = $request->route('area') === 'agent' ? 'agent' : 'agency';
        if (($data['email'] ?? '') === '' && Phone::normalise($data['phone'] ?? null) === null) {
            throw ValidationException::withMessages(['phone' => 'Add a mobile or an email, so you can reach them.']);
        }
        [$contact] = $this->workspace->add($agency, $user, [
            'name' => $data['name'], 'email' => $data['email'] ?? null, 'mobile' => $data['phone'] ?? null,
            'address' => $data['type'] === 'seller' ? ($data['address'] ?? null) : null, 'kind' => $data['type'] === 'seller' ? 'vendor' : 'buyer',
        ]);
        if (! $this->access->visible($user, $agency)->whereKey($contact->id)->exists()) {
            throw ValidationException::withMessages(['name' => 'This person is already looked after by another agent. Ask them, or your principal, to share the contact.']);
        }
        $due = isset($data['due']) ? Carbon::parse($data['due'].' 09:00', 'Australia/Sydney')->utc() : null;
        // Sprint 54.1 (QA): "call back Friday" written in the note becomes the follow-up when none was set.
        if (($data['follow_up'] ?? '') === '' && ($said = FollowUpWords::fromNote($data['note'] ?? null)) !== null) {
            $data['follow_up'] = $said['text'];
            $due ??= $said['due'];
        }

        if ($data['type'] === 'seller') {
            $deal = PipelineDeal::query()->create(['agency_id' => $agency->id, 'agent_id' => $user->id, 'contact_id' => $contact->id, 'name' => trim($data['name']),
                'email' => isset($data['email']) ? mb_strtolower((string) $data['email']) : null, 'phone' => $data['phone'] ?? null, 'address' => trim((string) $data['address']),
                'source' => 'manual', 'stage' => 'new']); // the note goes on the timeline once, below
            $step = ($data['follow_up'] ?? '') !== '' ? ['text' => (string) $data['follow_up'], 'at' => $due ?? now()->addHours(2)] : app(NextSteps::class)->suggest($deal, $agency);
            $deal->forceFill(['stage_changed_at' => now(), 'first_contacted_at' => now(), 'next_action' => $step['text'] ?? null, 'next_action_at' => $step['at'] ?? null])->save();
            app(Pipeline::class)->activity($deal, $user, 'note', ($data['note'] ?? '') !== '' ? (string) $data['note'] : 'Added with quick add');

            return redirect("/{$area}/pipeline?deal={$deal->id}")->with('status', "{$deal->name} added to your pipeline.");
        }

        if (($data['note'] ?? '') !== '') {
            $contact->forceFill(['notes' => trim(($contact->notes ? $contact->notes."\n\n" : '').now('Australia/Sydney')->format('j M').': '.$data['note'])])->save();
        }
        if (($data['follow_up'] ?? '') !== '') {
            app(Tasks::class)->create($agency->id, $user, ['title' => (string) $data['follow_up'], 'due_at' => ($due ?? now()->addDay())->copy()->setTimezone('Australia/Sydney')->format('Y-m-d H:i'),
                'about_type' => 'contact', 'about_id' => $contact->id], 'quick_add');
        }

        return back()->with('status', "{$contact->displayName()} added to your contacts.");
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
