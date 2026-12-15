<?php

namespace App\Domain\Listing\Reels;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Makes a reel with ffmpeg (Sprint 16.4): each photo gets a slow zoom (alternately in and out) with
 * a caption on a dark band, then an end card in the brand colour with the logo and the key facts.
 * Segments are encoded the same way and joined without re-encoding. Sprint 46.2: any shape (vertical,
 * square, landscape), "Digitally altered" on altered photos, the Appraisal QR on the end card, and an
 * optional music track; with no music there is no audio track at all.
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
            // Sizes follow the short side, so square and landscape videos read the same as vertical ones.
            $unit = min($w, $h);
            $landscape = $w >= $h * 1.3;
            $frames = max(1, (int) round($plan['seconds_per_photo'] * $fps));
            $segments = [];
            file_put_contents("{$dir}/altered.txt", 'Digitally altered');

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
                    file_put_contents("{$dir}/c{$i}.txt", $this->wrap($caption, $w, $unit));
                    $size = (int) round($unit * 0.058);
                    $filter .= ",drawtext=fontfile={$font}:textfile={$dir}/c{$i}.txt:expansion=none:fontsize={$size}:fontcolor=white:line_spacing=".(int) round($size * 0.3)
                        .':x=(w-text_w)/2:y=h-text_h-'.(int) round($h * ($landscape ? 0.1 : 0.14)).':box=1:boxcolor=black@0.55:boxborderw='.(int) round($size * 0.5);
                }
                if (($plan['altered'][$i] ?? false) === true) {
                    // The same honesty as the listing page: altered photos say so (Sprint 46.2).
                    $tag = max(10, (int) round($unit * 0.032));
                    $pad = (int) round($unit * 0.04);
                    $filter .= ",drawtext=fontfile={$font}:textfile={$dir}/altered.txt:expansion=none:fontsize={$tag}:fontcolor=white:x={$pad}:y={$pad}"
                        .':box=1:boxcolor=black@0.6:boxborderw='.(int) round($tag * 0.45);
                }
                $this->ffmpeg(['-i', "{$dir}/p{$i}.jpg", '-vf', $filter.',format=yuv420p', '-frames:v', (string) $frames, ...$this->encode($fps), "{$dir}/s{$i}.mp4"]);
                $segments[] = "s{$i}.mp4";
            }

            $end = (int) round($plan['end_seconds'] * $fps);
            $this->endCard($plan, $dir, $font, $w, $h, $unit, $landscape, $end);
            $segments[] = 'end.mp4';

            file_put_contents("{$dir}/list.txt", implode("\n", array_map(fn (string $s) => "file '{$s}'", $segments))."\n");
            $seconds = round(count($plan['photos']) * $frames / $fps + $end / $fps, 1);
            $music = $plan['music'] ?? null;
            if ($music !== null && $music !== '') {
                $this->ffmpeg(['-f', 'concat', '-safe', '0', '-i', "{$dir}/list.txt", '-c', 'copy', "{$dir}/silent.mp4"]);
                file_put_contents("{$dir}/music", $music);
                $fade = max(0.0, $seconds - 2.0);
                $this->ffmpeg(['-i', "{$dir}/silent.mp4", '-stream_loop', '-1', '-i', "{$dir}/music", '-map', '0:v', '-map', '1:a', '-c:v', 'copy',
                    '-af', "afade=t=in:d=0.5,afade=t=out:st={$fade}:d=2", '-c:a', 'aac', '-b:a', '128k', '-t', (string) $seconds, '-movflags', '+faststart', "{$dir}/reel.mp4"]);
            } else {
                $this->ffmpeg(['-f', 'concat', '-safe', '0', '-i', "{$dir}/list.txt", '-c', 'copy', '-movflags', '+faststart', "{$dir}/reel.mp4"]);
            }
            $this->ffmpeg(['-ss', '0.5', '-i', "{$dir}/s0.mp4", '-frames:v', '1', '-q:v', '3', "{$dir}/poster.jpg"]);

            return [
                'video' => (string) file_get_contents("{$dir}/reel.mp4"),
                'poster' => (string) file_get_contents("{$dir}/poster.jpg"),
                'seconds' => $seconds,
            ];
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /**
     * The end card: brand colour, logo, the facts each line centred, and (when given) the agent's
     * Appraisal QR with a short label. Landscape puts the QR in a column on the right.
     *
     * @param  array<string, mixed>  $plan
     */
    private function endCard(array $plan, string $dir, string $font, int $w, int $h, int $unit, bool $landscape, int $frames): void
    {
        $qr = isset($plan['qr']) && is_string($plan['qr']) && $plan['qr'] !== '' ? $plan['qr'] : null;
        $square = ! $landscape && $h < $w * 1.3;
        $size = (int) round($unit * ($square && $qr !== null ? 0.042 : 0.05));
        $step = (int) round($size * 1.45);
        // Text sits in the whole width, or the left 62% when the landscape QR takes the right.
        $col = $landscape && $qr !== null ? 0.62 : 1.0;
        $lines = [];
        foreach (array_slice((array) $plan['end'], 0, 5) as $line) {
            array_push($lines, ...explode("\n", $this->wrap((string) $line, (int) round($w * $col), $unit, $unit * 0.05 / max(1, $size))));
        }
        $lines = array_slice($lines, 0, $qr === null ? 8 : ($square ? 5 : ($landscape ? 6 : 7)));
        $png = $plan['logo'] !== null ? $this->png((string) $plan['logo']) : null;

        if ($qr === null) {
            [$logoY, $logoH] = [0.24, 0.16];
            $top = $png !== null ? (int) round($h * 0.5) : (int) round(($h - count($lines) * $step) / 2);
        } elseif ($landscape) {
            [$logoY, $logoH] = [0.1, 0.16];
            $top = (int) round($h * 0.34);
        } elseif ($square) {
            [$logoY, $logoH] = [0.06, 0.12];
            $top = (int) round($h * 0.22);
        } else {
            [$logoY, $logoH] = [0.1, 0.1];
            $top = (int) round($h * 0.25);
        }
        if ($png === null && $qr !== null) {
            $top = (int) round($top - $h * 0.08);
        }
        $colour = '0x'.ltrim((string) $plan['colour'], '#');
        $text = str_starts_with((string) $plan['text'], '#') ? '0x'.ltrim((string) $plan['text'], '#') : (string) $plan['text'];
        $x = $col < 1.0 ? "(w*{$col}-text_w)/2" : '(w-text_w)/2';
        $draws = [];
        foreach ($lines as $n => $line) {
            file_put_contents("{$dir}/e{$n}.txt", $line);
            $draws[] = "drawtext=fontfile={$font}:textfile={$dir}/e{$n}.txt:expansion=none:fontsize={$size}:fontcolor={$text}:x={$x}:y=".($top + $n * $step);
        }

        $inputs = ['-f', 'lavfi', '-i', "color=c={$colour}:s={$w}x{$h}:r={$plan['fps']}:d=".$plan['end_seconds']];
        $chain = [];
        $last = '0:v';
        $n = 1;
        if ($png !== null) {
            file_put_contents("{$dir}/logo.png", $png);
            $inputs = [...$inputs, '-i', "{$dir}/logo.png"];
            $lx = $col < 1.0 ? "(W*{$col}-w)/2" : '(W-w)/2';
            $chain[] = "[{$n}:v]scale=w='min(iw,".(int) round($w * $col * 0.55).")':h='min(ih,".(int) round($h * $logoH).")':force_original_aspect_ratio=decrease[l]";
            $chain[] = "[{$last}][l]overlay=x={$lx}:y=H*{$logoY}[a{$n}]";
            $last = "a{$n}";
            $n++;
        }
        if ($qr !== null) {
            file_put_contents("{$dir}/qr.png", $qr);
            $inputs = [...$inputs, '-i', "{$dir}/qr.png"];
            $qs = (int) round($unit * ($landscape ? 0.42 : 0.3));
            if ($landscape) {
                $qx = (int) round($w * 0.62 + ($w * 0.38 - $qs) / 2);
                $qy = (int) round(($h - $qs) / 2 + $h * 0.04);
            } else {
                $qx = (int) round(($w - $qs) / 2);
                $qy = (int) round($h * 0.62);
            }
            $chain[] = "[{$n}:v]scale={$qs}:{$qs}:flags=neighbor[q]";
            $chain[] = "[{$last}][q]overlay=x={$qx}:y={$qy}[a{$n}]";
            $last = "a{$n}";
            file_put_contents("{$dir}/qrl.txt", (string) ($plan['qr_label'] ?? 'Scan for a free appraisal'));
            $ls = (int) round($unit * 0.036);
            $lx = $landscape ? "{$qx}+({$qs}-text_w)/2" : '(w-text_w)/2';
            $draws[] = "drawtext=fontfile={$font}:textfile={$dir}/qrl.txt:expansion=none:fontsize={$ls}:fontcolor={$text}:x={$lx}:y=".($qy - (int) round($ls * 1.8));
        }
        $chain[] = "[{$last}]".($draws === [] ? 'null' : implode(',', $draws)).',format=yuv420p[v]';
        $this->ffmpeg([...$inputs, '-filter_complex', implode(';', $chain), '-map', '[v]', '-frames:v', (string) $frames, ...$this->encode((int) $plan['fps']), "{$dir}/end.mp4"]);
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

    /** Lines short enough to fit across the reel (or its text column), at most three. */
    private function wrap(string $text, int $width, int $unit, float $scale = 1.0): string
    {
        $chars = max(12, min(44, (int) floor(26 * $width / max(1, $unit) * $scale)));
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
