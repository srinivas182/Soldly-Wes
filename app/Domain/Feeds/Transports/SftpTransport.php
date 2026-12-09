<?php

namespace App\Domain\Feeds\Transports;

/** SFTP with PHP's ssh2 extension (Sprint 13 decision 10). */
class SftpTransport implements FeedTransport
{
    public function upload(array $settings, string $name, string $content): string
    {
        if (! function_exists('ssh2_connect')) {
            throw new FeedDeliveryFailed('SFTP isn’t switched on for this server yet. Use FTPS or the pull address for now.');
        }
        $host = (string) ($settings['host'] ?? '');
        $session = @ssh2_connect($host, (int) ($settings['port'] ?? 22));
        if ($session === false) {
            throw new FeedDeliveryFailed("Couldn't connect to {$host} over SFTP.");
        }
        if (! @ssh2_auth_password($session, (string) ($settings['username'] ?? ''), (string) ($settings['password'] ?? ''))) {
            throw new FeedDeliveryFailed("{$host} refused the username or password.");
        }
        $sftp = @ssh2_sftp($session);
        if ($sftp === false) {
            throw new FeedDeliveryFailed("{$host} didn’t start an SFTP session.");
        }
        $path = rtrim((string) ($settings['directory'] ?? ''), '/');
        $target = ($path !== '' ? $path.'/' : '/').$name;
        $base = 'ssh2.sftp://'.intval($sftp);
        if (@file_put_contents($base.$target.'.part', $content) === false || ! @ssh2_sftp_rename($sftp, $target.'.part', $target)) {
            throw new FeedDeliveryFailed("{$host} didn’t accept the file. Check the folder and that the account can write to it.");
        }

        return "Uploaded {$name} to {$host}.";
    }
}
