<?php

namespace App\Domain\Academy\Video;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * HeyGen's API for Academy presenter videos (Sprint 42.4). The key comes from Admin › Integrations.
 * Videos are generated from a script with the presenter and voice HQ chose, then copied into our own storage.
 */
class HeyGen
{
    public function available(): bool
    {
        return (string) config('academy.heygen.key') !== '';
    }

    /**
     * Presenters on the account, cached for an hour.
     *
     * @return list<array{id: string, name: string, gender: string|null, image: string|null, video: string|null}>
     */
    public function avatars(): array
    {
        return Cache::remember('heygen:avatars:'.md5((string) config('academy.heygen.key')), 3600, function (): array {
            $list = (array) $this->http()->get('/v2/avatars')->throw()->json('data.avatars', []);
            $out = [];
            foreach ($list as $a) {
                if (is_array($a) && is_string($a['avatar_id'] ?? null)) {
                    $out[] = ['id' => $a['avatar_id'], 'name' => (string) ($a['avatar_name'] ?? $a['avatar_id']), 'gender' => is_string($a['gender'] ?? null) ? $a['gender'] : null,
                        'image' => is_string($a['preview_image_url'] ?? null) ? $a['preview_image_url'] : null, 'video' => is_string($a['preview_video_url'] ?? null) ? $a['preview_video_url'] : null];
                }
            }

            return $out;
        });
    }

    /**
     * English voices on the account, Australian ones flagged, cached for an hour.
     *
     * @return list<array{id: string, name: string, language: string, gender: string|null, sample: string|null, australian: bool}>
     */
    public function voices(): array
    {
        return Cache::remember('heygen:voices:'.md5((string) config('academy.heygen.key')), 3600, function (): array {
            $list = (array) $this->http()->get('/v2/voices')->throw()->json('data.voices', []);
            $out = [];
            foreach ($list as $v) {
                if (! is_array($v) || ! is_string($v['voice_id'] ?? null)) {
                    continue;
                }
                $language = (string) ($v['language'] ?? '');
                $name = (string) ($v['name'] ?? $v['voice_id']);
                if ($language !== '' && stripos($language, 'english') === false) {
                    continue;
                }
                $out[] = ['id' => $v['voice_id'], 'name' => $name, 'language' => $language, 'gender' => is_string($v['gender'] ?? null) ? $v['gender'] : null,
                    'sample' => is_string($v['preview_audio'] ?? null) ? $v['preview_audio'] : null,
                    'australian' => stripos($language.' '.$name, 'austral') !== false || stripos($language, 'en-au') !== false];
            }
            usort($out, fn (array $a, array $b) => [$b['australian'], $a['name']] <=> [$a['australian'], $b['name']]);

            return $out;
        });
    }

    /** Start a video. Returns HeyGen's video id. */
    public function generate(string $script, string $avatarId, string $voiceId, string $title): string
    {
        $response = $this->http()->post('/v2/video/generate', [
            'title' => mb_substr($title, 0, 100),
            'video_inputs' => [[
                'character' => ['type' => 'avatar', 'avatar_id' => $avatarId, 'avatar_style' => 'normal'],
                'voice' => ['type' => 'text', 'voice_id' => $voiceId, 'input_text' => $script],
                'background' => ['type' => 'color', 'value' => '#F5F3EE'],
            ]],
            'dimension' => ['width' => 1280, 'height' => 720],
        ]);
        $id = $response->json('data.video_id');
        if ($response->failed() || ! is_string($id) || $id === '') {
            throw new RuntimeException('HeyGen did not start the video: '.mb_substr((string) ($response->json('error.message') ?? $response->json('message') ?? $response->body()), 0, 200));
        }

        return $id;
    }

    /**
     * Where a video is: pending, processing, waiting, completed or failed.
     *
     * @return array{status: string, video_url: string|null, thumbnail_url: string|null, duration: float|null, error: string|null}
     */
    public function status(string $videoId): array
    {
        $data = (array) $this->http()->get('/v1/video_status.get', ['video_id' => $videoId])->throw()->json('data', []);
        $error = $data['error'] ?? null;

        return [
            'status' => (string) ($data['status'] ?? 'processing'),
            'video_url' => is_string($data['video_url'] ?? null) ? $data['video_url'] : null,
            'thumbnail_url' => is_string($data['thumbnail_url'] ?? null) ? $data['thumbnail_url'] : null,
            'duration' => is_numeric($data['duration'] ?? null) ? (float) $data['duration'] : null,
            'error' => is_array($error) ? (string) ($error['message'] ?? $error['detail'] ?? 'Failed') : (is_string($error) ? $error : null),
        ];
    }

    /** Download a finished file (video or thumbnail) from HeyGen. */
    public function download(string $url): string
    {
        return Http::timeout(300)->get($url)->throw()->body();
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('academy.heygen.base'), '/'))->timeout(30)
            ->withHeaders(['X-Api-Key' => (string) config('academy.heygen.key'), 'Accept' => 'application/json']);
    }
}
