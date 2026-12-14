<?php

namespace App\Http\Controllers\Bot;

use App\Domain\Ai\Bot\AskSoldly;
use App\Domain\Ai\Bot\DemoCalendar;
use App\Domain\Ai\Bot\Models\BotConversation;
use App\Domain\Partners\Partners;
use App\Http\Controllers\Controller;
use App\Rules\HumanVerified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;

/** Ask Soldly on soldsolo.com.au (Sprint 39.2). Each visitor only reaches their own chats. */
class AskSoldlyController extends Controller
{
    private const SESSION = 'ask_soldly';

    public function __construct(private readonly AskSoldly $bot, private readonly DemoCalendar $calendar) {}

    public static function routes(): void
    {
        Route::prefix('ask')->name('ask.')->group(function (): void {
            Route::post('start', [self::class, 'start'])->middleware('throttle:10,1')->name('start');
            Route::get('demo-times', [self::class, 'times'])->middleware('throttle:30,1')->name('demo-times');
            Route::post('{conversation}/say', [self::class, 'say'])->middleware('throttle:30,1')->name('say');
            Route::post('{conversation}/demo', [self::class, 'demo'])->middleware('throttle:5,1')->name('demo');
            Route::post('{conversation}/details', [self::class, 'details'])->middleware('throttle:5,1')->name('details');
        });
    }

    public function start(Request $request): JsonResponse
    {
        $request->validate(['cf-turnstile-response' => [new HumanVerified($request->ip())]]);
        $c = $this->bot->start($request->ip());
        $request->session()->put(self::SESSION, [...(array) $request->session()->get(self::SESSION, []), $c->public_id]);

        return response()->json(['id' => $c->public_id, 'name' => $c->bot_name, 'messages' => $c->messages]);
    }

    public function say(Request $request, BotConversation $conversation): JsonResponse
    {
        $this->mine($request, $conversation);
        $data = $request->validate(['text' => ['required', 'string', 'max:1000']]);
        if ($conversation->visitorMessages() >= BotConversation::MAX_VISITOR_MESSAGES) {
            return response()->json(['reply' => 'We’ve covered a lot. To keep going, book a demo or leave your details and a person will get back to you.', 'actions' => ['BOOK_DEMO', 'TALK_TO_PERSON']]);
        }
        $reply = $this->bot->say($conversation, trim($data['text']));

        return response()->json(['reply' => $reply['text'], 'actions' => $reply['actions']]);
    }

    public function times(): JsonResponse
    {
        return response()->json(['days' => $this->calendar->slots(), 'minutes' => $this->calendar->config()['minutes']]);
    }

    public function demo(Request $request, BotConversation $conversation): JsonResponse
    {
        $this->mine($request, $conversation);
        $data = $request->validate([...$this->personRules(), 'starts_at' => ['required', 'date']]);
        $person = $this->person($data);
        $this->bot->bookDemo($conversation, Carbon::parse((string) $data['starts_at']), $person);
        $this->partnerLead($request, 'demo', $person);
        $messages = $conversation->refresh()->messages;

        return response()->json(['reply' => end($messages)['text'] ?? 'Booked.']);
    }

    public function details(Request $request, BotConversation $conversation): JsonResponse
    {
        $this->mine($request, $conversation);
        $person = $this->person($request->validate($this->personRules()));
        $this->bot->leaveDetails($conversation, $person);
        $this->partnerLead($request, 'chat', $person);

        return response()->json(['reply' => 'Thanks, we’ve got your details. A person from our team will get back to you within one business day.']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, email: string, phone: string|null, agency_name: string|null}
     */
    private function person(array $data): array
    {
        $optional = fn (string $k): ?string => isset($data[$k]) && is_string($data[$k]) && trim($data[$k]) !== '' ? trim($data[$k]) : null;

        return ['name' => trim((string) $data['name']), 'email' => trim((string) $data['email']), 'phone' => $optional('phone'), 'agency_name' => $optional('agency_name')];
    }

    /** @param  array{name: string, email: string}  $person */
    private function partnerLead(Request $request, string $source, array $person): void
    {
        $partner = app(Partners::class)->fromRequest($request); // Sprint 40.1
        if ($partner !== null) {
            app(Partners::class)->lead($partner, $source, $person['name'], $person['email']);
        }
    }

    /** @return array<string, list<mixed>> */
    private function personRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:190'], 'phone' => ['nullable', 'string', 'max:40'],
            'agency_name' => ['nullable', 'string', 'max:160'], 'consent' => ['accepted'],
        ];
    }

    private function mine(Request $request, BotConversation $conversation): void
    {
        abort_unless($conversation->site === 'main' && in_array($conversation->public_id, (array) $request->session()->get(self::SESSION, []), true), 404);
    }
}
