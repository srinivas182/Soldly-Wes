<?php

namespace App\Domain\Demo;

use App\Domain\Demo\Models\DemoMessage;
use App\Domain\Feeds\Transports\FeedTransport;

/** In demo mode, feed files are kept for "Messages sent" instead of being uploaded (Sprint 14.6). */
class DemoFeedTransport implements FeedTransport
{
    public function upload(array $settings, string $name, string $content): string
    {
        DemoMessage::query()->create(['kind' => 'feed', 'to' => $settings['host'] ?? null, 'subject' => "Feed file {$name}", 'body' => mb_substr($content, 0, 20000),
            'host' => $settings['host'] ?? null, 'method' => 'PUT', 'path' => ($settings['directory'] ?? '').'/'.$name]);

        return 'Demo: the file was kept in "Messages sent" instead of being uploaded.';
    }
}
