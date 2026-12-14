<?php

namespace App\Http\Controllers\Bot;

use App\Domain\Ai\Bot\Models\BotConversation;
use App\Domain\Ai\Bot\TenantBot;
use App\Domain\Network\Models\AgentSite;
use App\Domain\Storefront\CurrentStorefront;
use App\Domain\Storefront\Models\Storefront;
use App\Http\Controllers\Controller;
use App\Rules\HumanVerified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

/** The bot on agency and agent websites (Sprint 39.3). Each visitor only reaches their own chats. */
class TenantBotController extends Controller
{
    private const SESSION = 'tenant_bot';

    public function __construct(private readonly TenantBot $bot, private readonly CurrentStorefront $current) {}

    public static function routes(): void
    {
        Route::prefix('bot')->name('bot.')->group(function (): void {
            Route::post('start', [self::class, 'start'])->middleware('throttle:10,1')->name('start');
            Route::post('{conversation}/say', [self::class, 'say'])->middleware('throttle:30,1')->name('say');
            Route::get('{conversation}/times', [self::class, 'times'])->middleware('throttle:30,1')->name('times');
            Route::post('{conversation}/book', [self::class, 'book'])->middleware('throttle:5,1')->name('book');
            Route::post('{conversation}/details', [self::class, 'details'])->middleware('throttle:5,1')->name('details');
        });
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate(['cf-turnstile-response' => [new HumanVerified($request->ip())], 'agent' => ['nullable', 'string', 'max:80']]);
        $storefront = $this->storefront();
        abort_unless($this->bot->settings((int) $storefront->agency_id)['enabled'], 404);
        $site = $request->attributes->get('agent_site');
        if (! $site instanceof AgentSite && filled($data['agent'] ?? null)) {
            $site = AgentSite::query()->where('agency_id', $storefront->agency_id)->where('slug', $data['agent'])->where('published', true)->first();
        }
        $c = $this->bot->start($storefront, $site instanceof AgentSite ? $site : null, $request->ip());
        $request->session()->put(self::SESSION, [...(array) $request->session()->get(self::SESSION, []), $c->public_id]);

        return response()->json(['id' => $c->public_id, 'name' => $c->bot_name, 'messages' => $c->messages]);
    }

    public function say(Request $request, BotConversation $conversation): JsonResponse
    {
        $this->mine($request, $conversation);
        $data = $request->validate(['text' => ['required', 'string', 'max:1000']]);
        if ($conversation->visitorMessages() >= BotConversation::MAX_VISITOR_MESSAGES) {
            return response()->json(['reply' => 'We’ve covered a lot. Book a time or leave your details and a person will get back to you.', 'actions' => TenantBot::ACTIONS]);
        }
        $reply = $this->bot->say($conversation, trim($data['text']));

        return response()->json(['reply' => $reply['text'], 'actions' => $reply['actions']]);
    }

    public function times(Request $request, BotConversation $conversation): JsonResponse
    {
        $this->mine($request, $conversation);
        $kind = $request->validate(['kind' => ['required', Rule::in(['call', 'appraisal'])]])['kind'];

        return response()->json(['days' => $this->bot->times($conversation, (string) $kind)]);
    }

    public function book(Request $request, BotConversation $conversation): JsonResponse
    {
        $this->mine($request, $conversation);
        $data = $request->validate([...$this->personRules(), 'kind' => ['required', Rule::in(['call', 'appraisal'])], 'starts_at' => ['required', 'date']]);
        $this->bot->book($conversation, (string) $data['kind'], Carbon::parse((string) $data['starts_at']), $this->person($data));
        $messages = $conversation->refresh()->messages;

        return response()->json(['reply' => end($messages)['text'] ?? 'Booked.']);
    }

    public function details(Request $request, BotConversation $conversation): JsonResponse
    {
        $this->mine($request, $conversation);
        $this->bot->handOver($conversation, $this->person($request->validate($this->personRules())));
        $messages = $conversation->refresh()->messages;

        return response()->json(['reply' => end($messages)['text'] ?? 'Thanks.']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, email: string, phone: string|null, address: string|null}
     */
    private function person(array $data): array
    {
        $optional = fn (string $k): ?string => isset($data[$k]) && is_string($data[$k]) && trim($data[$k]) !== '' ? trim($data[$k]) : null;

        return ['name' => trim((string) $data['name']), 'email' => trim((string) $data['email']), 'phone' => $optional('phone'), 'address' => $optional('address')];
    }

    /** @return array<string, list<mixed>> */
    private function personRules(): array
    {
        return ['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:190'], 'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:200'], 'consent' => ['accepted']];
    }

    private function storefront(): Storefront
    {
        $storefront = $this->current->get();
        abort_unless($storefront instanceof Storefront && $storefront->agency_id !== null, 404);

        return $storefront;
    }

    private function mine(Request $request, BotConversation $conversation): void
    {
        abort_unless($conversation->site === 'agency' && $conversation->agency_id === $this->storefront()->agency_id
            && in_array($conversation->public_id, (array) $request->session()->get(self::SESSION, []), true), 404);
    }
}
