<?php

namespace App\Http\Controllers\Agent;

use App\Domain\Agent\Models\Task;
use App\Domain\Agent\Tasks;
use App\Domain\Shared\Tenancy\CurrentAgency;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

/** Tasks (Sprint 14.4), from "My day" and from contact, listing and prospect pages. */
class TasksController extends Controller
{
    public function __construct(private readonly CurrentAgency $current, private readonly Tasks $tasks) {}

    public static function routes(string $area): void
    {
        Route::post('tasks', [self::class, 'store'])->defaults('area', $area)->middleware('throttle:60,1')->name('tasks.store');
        Route::patch('tasks/{task}', [self::class, 'update'])->defaults('area', $area)->whereNumber('task')->name('tasks.update');
        Route::delete('tasks/{task}', [self::class, 'destroy'])->defaults('area', $area)->whereNumber('task')->name('tasks.destroy');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'due_at' => ['nullable', 'date'],
            'repeat' => ['nullable', Rule::in(array_keys(Task::REPEATS))],
            'about_type' => ['nullable', Rule::in(Task::ABOUT)],
            'about_id' => ['nullable', 'integer'],
        ]);
        $this->tasks->create((int) $this->current->id(), $this->user($request), [
            'title' => (string) $data['title'], 'notes' => $data['notes'] ?? null, 'due_at' => $data['due_at'] ?? null, 'repeat' => $data['repeat'] ?? null,
            'about_type' => $data['about_type'] ?? null, 'about_id' => isset($data['about_id']) ? (int) $data['about_id'] : null,
        ]);

        return back()->with('status', 'Task added.');
    }

    public function update(Request $request, int $task): RedirectResponse
    {
        $model = $this->find($request, $task);
        $data = $request->validate([
            'action' => ['required', Rule::in(['done', 'reopen', 'edit'])],
            'title' => ['required_if:action,edit', 'nullable', 'string', 'max:200'],
            'due_at' => ['nullable', 'date'],
            'repeat' => ['nullable', Rule::in(array_keys(Task::REPEATS))],
        ]);
        if ($data['action'] === 'done') {
            $next = $this->tasks->complete($model);

            return back()->with('status', $next !== null ? 'Done. It’s back on '.$next->due_at?->timezone('Australia/Sydney')->format('D j M').'.' : 'Done.');
        }
        if ($data['action'] === 'reopen') {
            $this->tasks->reopen($model);

            return back()->with('status', 'Back on your list.');
        }
        $model->forceFill([
            'title' => (string) $data['title'],
            'due_at' => isset($data['due_at']) ? Carbon::parse((string) $data['due_at'], 'Australia/Sydney')->utc() : null,
            'repeat' => $data['repeat'] ?? $model->repeat,
        ])->save();

        return back()->with('status', 'Saved.');
    }

    public function destroy(Request $request, int $task): RedirectResponse
    {
        $this->find($request, $task)->delete();

        return back()->with('status', 'Task removed.');
    }

    /** Agents change their own tasks; principals and admins can change anyone's in the agency. */
    private function find(Request $request, int $id): Task
    {
        $query = Task::query()->where('agency_id', (int) $this->current->id())->whereKey($id);
        if ($request->route('area') === 'agent' || $request->route()?->defaults['area'] === 'agent') {
            $query->where('user_id', $this->user($request)->id);
        }

        return $query->firstOrFail();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
