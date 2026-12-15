<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Listing\Media\MediaStore;
use App\Domain\Listing\Reels\ReelMusicTrack;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ's royalty-free music for listing videos (Sprint 46.2). Only tracks HQ has the right to use go
 * here, each with a note of where it came from and its licence. Owners choose one per video; music
 * is off unless they do.
 */
class ReelMusicController extends Controller
{
    public function __construct(private readonly MediaStore $store) {}

    public function index(): Response
    {
        return Inertia::render('areas/admin/reel-music', [
            'tracks' => ReelMusicTrack::query()->orderBy('name')->get()->map(fn (ReelMusicTrack $t) => [
                'id' => $t->id, 'name' => $t->name, 'artist' => $t->artist, 'licence' => $t->licence, 'active' => $t->active,
                'size' => round($t->size_bytes / 1048576, 1), 'listen' => $this->store->url($t->path), 'added' => $t->created_at?->toDateString(),
            ])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'artist' => ['nullable', 'string', 'max:80'], 'licence' => ['required', 'string', 'min:10', 'max:255'],
            'file' => ['required', 'file', 'max:15360', 'mimes:mp3,m4a,aac', 'mimetypes:audio/mpeg,audio/mp4,audio/x-m4a,audio/aac,video/mp4'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => 'Please confirm HQ has the right to use this track in listing videos.']);
        $file = $request->file('file');
        abort_if($file === null, 422);
        $ext = strtolower($file->getClientOriginalExtension()) === 'mp3' ? 'mp3' : 'm4a';
        $path = 'reel-music/'.Str::random(24).'.'.$ext;
        $bytes = (string) file_get_contents($file->getRealPath());
        $this->store->put($path, $bytes, $ext === 'mp3' ? 'audio/mpeg' : 'audio/mp4');
        ReelMusicTrack::query()->create(['name' => trim($data['name']), 'artist' => isset($data['artist']) ? trim($data['artist']) : null, 'licence' => trim($data['licence']),
            'path' => $path, 'mime_type' => $ext === 'mp3' ? 'audio/mpeg' : 'audio/mp4', 'size_bytes' => strlen($bytes), 'active' => true, 'uploaded_by' => $request->user()?->id]);

        return back()->with('status', 'Track added. Owners can now choose it for their videos.');
    }

    /** Turning a track off stops new videos using it; videos already made keep their sound until remade. */
    public function update(Request $request, int $track): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'artist' => ['nullable', 'string', 'max:80'], 'licence' => ['required', 'string', 'min:10', 'max:255'], 'active' => ['boolean']]);
        ReelMusicTrack::query()->findOrFail($track)->update([...$data, 'active' => (bool) ($data['active'] ?? false)]);

        return back()->with('status', 'Saved.');
    }
}
