<?php

namespace App\Domain\Listing\Reels;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Makes a reel with ffmpeg (Sprint 16.4): each photo gets a slow zoom (alternately in and out) with
 * a caption on a dark band, then an end card in the brand colour with the logo and the key facts.
 * Segments are encoded the same way and joined without re-encoding. No audio track at all.
 */
class FfmpegReelRenderer implements ReelRenderer
{
    public function available(): bool
    {
        return (bool) config('reels.enabled', true) && Process::timeout(10)->run([(string) config('reels.ffmpeg', 'ffmpeg'), '-hide_banner', '-version'])->successful();
    }

    public function render(array $plan): array
    {
        $dir = storage_path('app/tmp/reel-'.Str::random(12));
        File::ensureDirectoryExists($dir);
        try {
            $font = resource_path('fonts/Inter-Bold.otf');
            [$w, $h, $fps] = [$plan['width'], $plan['height'], $plan['fps']];
            $frames = max(1, (int) round($plan['seconds_per_photo'] * $fps));
            $segments = [];

            foreach ($plan['photos'] as $i => $bytes) {
                file_put_contents("{$dir}/p{$i}.jpg", $bytes);
                // Work on a frame 20% bigger than the reel so the zoom never shows an edge.
                $bw = (int) (round($w * 1.2 / 2) * 2);
                $bh = (int) (round($h * 1.2 / 2) * 2);
                $zoom = $i % 2 === 0 ? "min(1+0.12*on/{$frames},1.12)" : "max(1.12-0.12*on/{$frames},1)";
                $filter = "scale={$bw}:{$bh}:force_original_aspect_ratio=increase,crop={$bw}:{$bh},"
                    ."zoompan=z='{$zoom}':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)':d={$frames}:s={$w}x{$h}:fps={$fps}";
                $caption = trim($plan['captions'][$i] ?? '');
                if ($caption !== '') {
                    file_put_contents("{$dir}/c{$i}.txt", $this->wrap($caption, $w));
                    $size = (int) round($w * 0.058);
                    $filter .= ",drawtext=fontfile={$font}:textfile={$dir}/c{$i}.txt:expansion=none:fontsize={$size}:fontcolor=white:line_spacing=".(int) round($size * 0.3)
                        .':x=(w-text_w)/2:y=h-text_h-'.(int) round($h * 0.14).':box=1:boxcolor=black@0.55:boxborderw='.(int) round($size * 0.5);
                }
                $this->ffmpeg(['-i', "{$dir}/p{$i}.jpg", '-vf', $filter.',format=yuv420p', '-frames:v', (string) $frames, ...$this->encode($fps), "{$dir}/s{$i}.mp4"]);
                $segments[] = "s{$i}.mp4";
            }

            // The end card: brand colour, logo, then the facts, each line centred.
            $end = (int) round($plan['end_seconds'] * $fps);
            $size = (int) round($w * 0.05);
            $step = (int) round($size * 1.45);
            $lines = [];
            foreach (array_slice($plan['end'], 0, 5) as $line) {
                array_push($lines, ...explode("\n", $this->wrap($line, $w)));
            }
            $lines = array_slice($lines, 0, 8);
            $png = $plan['logo'] !== null ? $this->png($plan['logo']) : null;
            $hasLogo = $png !== null;
            $top = $hasLogo ? (int) round($h * 0.5) : (int) round(($h - count($lines) * $step) / 2);
            $colour = '0x'.ltrim($plan['colour'], '#');
            $text = str_starts_with($plan['text'], '#') ? '0x'.ltrim($plan['text'], '#') : $plan['text'];
            $draws = [];
            foreach ($lines as $n => $line) {
                file_put_contents("{$dir}/e{$n}.txt", $line);
                $draws[] = "drawtext=fontfile={$font}:textfile={$dir}/e{$n}.txt:expansion=none:fontsize={$size}:fontcolor={$text}:x=(w-text_w)/2:y=".($top + $n * $step);
            }
            $draw = $draws === [] ? 'null' : implode(',', $draws);
            $inputs = ['-f', 'lavfi', '-i', "color=c={$colour}:s={$w}x{$h}:r={$fps}:d=".$plan['end_seconds']];
            if ($png !== null) {
                file_put_contents("{$dir}/logo.png", $png);
                $inputs = [...$inputs, '-i', "{$dir}/logo.png"];
                $graph = '[1:v]scale=w=\'min(iw,'.(int) round($w * 0.55).')\':h=\'min(ih,'.(int) round($h * 0.16).')\':force_original_aspect_ratio=decrease[l];'
                    ."[0:v][l]overlay=x=(W-w)/2:y=H*0.24,{$draw},format=yuv420p[v]";
            } else {
                $graph = "[0:v]{$draw},format=yuv420p[v]";
            }
            $this->ffmpeg([...$inputs, '-filter_complex', $graph, '-map', '[v]', '-frames:v', (string) $end, ...$this->encode($fps), "{$dir}/end.mp4"]);
            $segments[] = 'end.mp4';

            file_put_contents("{$dir}/list.txt", implode("\n", array_map(fn (string $s) => "file '{$s}'", $segments))."\n");
            $this->ffmpeg(['-f', 'concat', '-safe', '0', '-i', "{$dir}/list.txt", '-c', 'copy', '-movflags', '+faststart', "{$dir}/reel.mp4"]);
            $this->ffmpeg(['-ss', '0.5', '-i', "{$dir}/s0.mp4", '-frames:v', '1', '-q:v', '3', "{$dir}/poster.jpg"]);

            return [
                'video' => (string) file_get_contents("{$dir}/reel.mp4"),
                'poster' => (string) file_get_contents("{$dir}/poster.jpg"),
                'seconds' => round(count($plan['photos']) * $frames / $fps + $end / $fps, 1),
            ];
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /** @return list<string> */
    private function encode(int $fps): array
    {
        return ['-r', (string) $fps, '-an', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-pix_fmt', 'yuv420p', '-video_track_timescale', '15360'];
    }

    /** @param  list<string>  $args */
    private function ffmpeg(array $args): void
    {
        $result = Process::timeout((int) config('reels.timeout', 240))->run([(string) config('reels.ffmpeg', 'ffmpeg'), '-y', '-hide_banner', '-loglevel', 'error', ...$args]);
        if (! $result->successful()) {
            throw new RuntimeException('ffmpeg failed: '.Str::limit(trim($result->errorOutput()), 300));
        }
    }

    /** Lines short enough to fit across the reel, at most three. */
    private function wrap(string $text, int $width): string
    {
        $chars = max(12, (int) floor(26 * $width / 1080));
        $lines = explode("\n", wordwrap(Str::squish($text), $chars, "\n", true));

        return implode("\n", array_slice($lines, 0, 3));
    }

    /** The logo as PNG (PNG, JPEG, WebP and GIF logos; others are left off). */
    private function png(string $bytes): ?string
    {
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }
        imagesavealpha($image, true);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
