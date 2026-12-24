<?php

namespace App\Domain\Shared\Security;

/**
 * Streams an upload from disk to ClamAV's clamd with the INSTREAM command (Sprint 62.1). Uses the same
 * CLAMD_SOCKET address as the document vault ("clamav:3310" or a unix socket path).
 *
 * The protocol: "zINSTREAM\0", then chunks each prefixed with a 4-byte big-endian length, then a
 * zero-length chunk. clamd answers "stream: OK", "stream: <signature> FOUND" or "... ERROR".
 */
class ClamAvScanner implements VirusScanner
{
    private const CHUNK = 65536;

    public function __construct(private readonly string $address, private readonly int $timeout = 30) {}

    public function enabled(): bool
    {
        return true;
    }

    public function scan(string $path): VirusVerdict
    {
        $file = @fopen($path, 'rb');
        if ($file === false) {
            return VirusVerdict::unavailable('The file could not be read.');
        }

        $socket = $this->connect();
        if ($socket === null) {
            fclose($file);

            return VirusVerdict::unavailable("The virus scanner at {$this->address} could not be reached.");
        }

        try {
            stream_set_timeout($socket, $this->timeout);
            if (! $this->write($socket, "zINSTREAM\0")) {
                return VirusVerdict::unavailable('The virus scanner closed the connection.');
            }
            while (! feof($file)) {
                $chunk = fread($file, self::CHUNK);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                if (! $this->write($socket, pack('N', strlen($chunk)).$chunk)) {
                    return VirusVerdict::unavailable('The virus scanner stopped reading the file.');
                }
            }
            $this->write($socket, pack('N', 0));

            return self::parse((string) stream_get_contents($socket));
        } finally {
            fclose($file);
            fclose($socket);
        }
    }

    /** Turns clamd's reply into a verdict. Public so the reply handling can be tested without a scanner. */
    public static function parse(string $reply): VirusVerdict
    {
        $reply = trim($reply, "\0\r\n ");
        if (preg_match('/^stream: OK$/', $reply) === 1) {
            return VirusVerdict::clean();
        }
        if (preg_match('/^stream: (.+) FOUND$/', $reply, $m) === 1) {
            return VirusVerdict::infected($m[1]);
        }

        return VirusVerdict::unavailable($reply === '' ? 'The virus scanner gave no answer.' : 'The virus scanner said: '.mb_substr($reply, 0, 200));
    }

    /** @return resource|null */
    protected function connect()
    {
        $target = str_starts_with($this->address, '/') ? 'unix://'.$this->address : 'tcp://'.$this->address;
        $socket = @stream_socket_client($target, $code, $message, $this->timeout);

        return $socket === false ? null : $socket;
    }

    /** @param resource $socket */
    private function write($socket, string $data): bool
    {
        $length = strlen($data);
        $sent = 0;
        while ($sent < $length) {
            $written = @fwrite($socket, substr($data, $sent));
            if ($written === false || $written === 0) {
                return false;
            }
            $sent += $written;
        }

        return true;
    }
}
