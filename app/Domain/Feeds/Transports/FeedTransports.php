<?php

namespace App\Domain\Feeds\Transports;

/** Picks the transport for a delivery method; tests swap in a fake. */
class FeedTransports
{
    /** @var array<string, FeedTransport> */
    private array $overrides = [];

    public function for(string $delivery): FeedTransport
    {
        return $this->overrides[$delivery] ?? match ($delivery) {
            'sftp' => new SftpTransport,
            default => new FtpsTransport,
        };
    }

    public function fake(string $delivery, FeedTransport $transport): void
    {
        $this->overrides[$delivery] = $transport;
    }
}
