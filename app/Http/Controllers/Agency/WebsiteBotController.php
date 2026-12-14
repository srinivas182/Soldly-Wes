<?php

namespace App\Http\Controllers\Agency;

use App\Domain\Agency\Enums\AgencyRole;
use App\Domain\Ai\Bot\Models\BotConversation;
use App\Domain\Ai\Bot\TenantBot;
use App\Domain\Ai\Credits\AiCredits;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The agency's website bot (Sprint 39.3): its name, greeting, who gets leads, its own answers, recent chats. */
class WebsiteBotController extends Controller
{
    public function __construct(private readonly TenantBot $bot, private readonly CurrentAgency $current) {}

    public static function routes(): void
    {
        Route::get('website-bot', [self::class, 'show'])->name('website-bot.show');
        Route::put('website-bot', [self::class, 'update'])->name('website-bot.update');
    }

    public function show(): Response
    {
        abort_unless($this->current->role() === AgencyRole::Principal, 403);
        $agency = $this->current->get() ?? abort(404);

        return Inertia::render('areas/agency/website-bot', [
            'settings' => $this->bot->settings($agency->id),
            'team' => $agency->members()->wherePivotIn('role', [AgencyRole::Principal->value, AgencyRole::Agent->value])->orderBy('name')->get(['users.id', 'users.name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'credits' => app(AiCredits::class)->summary($agency->id),
            'chats' => BotConversation::query()->where('agency_id', $agency->id)->latest('id')->limit(20)->get()->map(fn (BotConversation $c) => [
                'id' => $c->public_id, 'at' => $c->created_at->toIso8601String(), 'name' => $c->consent_at !== null ? $c->name : null,
                'outcome' => $c->outcome, 'messages' => count($c->messages ?? []), 'first' => collect($c->messages)->firstWhere('role', 'visitor')['text'] ?? null,
            ])->values(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($this->current->role() === AgencyRole::Principal, 403);
        $agency = $this->current->get() ?? abort(404);
        $team = $agency->members()->pluck('users.id')->all();
        $data = $request->validate([
            'enabled' => ['required', 'boolean'], 'name' => ['nullable', 'string', 'max:40'], 'greeting' => ['nullable', 'string', 'max:300'],
            'lead_user_id' => ['nullable', 'integer', Rule::in($team)], 'faq' => ['nullable', 'string', 'max:8000'],
        ]);
        $this->bot->save($agency->id, ['enabled' => (bool) $data['enabled'], 'name' => $data['name'] ?? null, 'greeting' => $data['greeting'] ?? null,
            'lead_user_id' => isset($data['lead_user_id']) ? (int) $data['lead_user_id'] : null, 'faq' => $data['faq'] ?? null]);

        return back()->with('status', 'Website bot saved.');
    }
}
