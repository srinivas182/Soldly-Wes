<?php

namespace App\Domain\Vault;

use RuntimeException;

/**
 * Scans with a ClamAV daemon over its INSTREAM command (unix socket or host:port). The daemon runs
 * beside the app in Sydney, so files never leave Australia to be scanned.
 */
class ClamdScanner implements DocumentScanner
{
    private const CHUNK = 65536;

    public function __construct(private readonly string $address) {}

    public function scan(string $bytes): string
    {
        $target = str_starts_with($this->address, '/') ? 'unix://'.$this->address : 'tcp://'.$this->address;
        $socket = @stream_socket_client($target, $errno, $error, 10);
        if ($socket === false) {
            throw new RuntimeException("The virus scanner is not reachable ({$error}).");
        }
        stream_set_timeout($socket, 60);

        try {
            fwrite($socket, "zINSTREAM\0");
            foreach (str_split($bytes, self::CHUNK) as $chunk) {
                fwrite($socket, pack('N', strlen($chunk)).$chunk);
            }
            fwrite($socket, pack('N', 0));
            $reply = trim((string) stream_get_contents($socket), "\0\r\n ");
        } finally {
            fclose($socket);
        }

        return self::verdict($reply);
    }

    /** "stream: OK" is clean; "stream: Eicar-Test-Signature FOUND" is not. */
    public static function verdict(string $reply): string
    {
        if (str_ends_with($reply, 'OK')) {
            return 'clean';
        }
        if (str_ends_with($reply, 'FOUND')) {
            throw new InfectedFile(trim(str_replace(['stream:', 'FOUND'], '', $reply)));
        }

        throw new RuntimeException('The virus scanner could not check this file: '.$reply);
    }
}
