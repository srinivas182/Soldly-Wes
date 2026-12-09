<?php

namespace App\Domain\Feeds\Transports;

/** Sends a finished feed file to the receiving server (Sprint 13.3). */
interface FeedTransport
{
    /**
     * @param  array{host?: string, port?: int, username?: string, password?: string, directory?: string}  $settings
     * @return string what the server said, in plain words
     *
     * @throws FeedDeliveryFailed
     */
    public function upload(array $settings, string $name, string $content): string;
}
