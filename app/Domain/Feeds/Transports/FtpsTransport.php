<?php

namespace App\Domain\Feeds\Transports;

use FTP\Connection;

/** FTP over TLS (explicit FTPS), with PHP's own ftp extension. */
class FtpsTransport implements FeedTransport
{
    public function upload(array $settings, string $name, string $content): string
    {
        $host = (string) ($settings['host'] ?? '');
        $conn = @ftp_ssl_connect($host, (int) ($settings['port'] ?? 21), 20);
        if (! $conn instanceof Connection) {
            throw new FeedDeliveryFailed("Couldn't connect to {$host} over FTPS.");
        }
        try {
            if (! @ftp_login($conn, (string) ($settings['username'] ?? ''), (string) ($settings['password'] ?? ''))) {
                throw new FeedDeliveryFailed("{$host} refused the username or password.");
            }
            ftp_pasv($conn, true);
            $stream = fopen('php://temp', 'r+');
            if ($stream === false) {
                throw new FeedDeliveryFailed('Couldn’t prepare the upload.');
            }
            fwrite($stream, $content);
            rewind($stream);
            $path = rtrim((string) ($settings['directory'] ?? ''), '/');
            // Upload under a temporary name, then rename, so the receiver never reads half a file.
            $target = ($path !== '' ? $path.'/' : '').$name;
            if (! @ftp_fput($conn, $target.'.part', $stream, FTP_BINARY) || ! @ftp_rename($conn, $target.'.part', $target)) {
                throw new FeedDeliveryFailed("{$host} didn’t accept the file. Check the folder and that the account can write to it.");
            }
        } finally {
            ftp_close($conn);
        }

        return "Uploaded {$name} to {$host}.";
    }
}
