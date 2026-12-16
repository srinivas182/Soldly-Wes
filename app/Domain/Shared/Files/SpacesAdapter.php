<?php

namespace App\Domain\Shared\Files;

use App\Domain\Shared\Aws\SignatureV4;
use DateTimeInterface;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\PathPrefixer;
use League\Flysystem\UnableToCheckExistence;
use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToSetVisibility;
use League\Flysystem\UnableToWriteFile;
use League\Flysystem\Visibility;
use SimpleXMLElement;

/**
 * Sprint 49.1: a Flysystem adapter for DigitalOcean Spaces (the S3 protocol), so the app's 'local'
 * and 'public' disks can live on Spaces when there are several app servers. Signed with the
 * in-house SignatureV4 (Composer packages can't be installed in the build environment), the same
 * signer the listing media store and Bedrock use. Each cell keeps its files under its own prefix.
 */
class SpacesAdapter implements FilesystemAdapter
{
    private readonly SignatureV4 $signer;

    private readonly PathPrefixer $prefixer;

    public function __construct(
        private readonly string $bucket,
        string $key,
        string $secret,
        private readonly string $region = 'syd1',
        string $root = '',
        private readonly string $endpoint = '',
        private readonly string $publicUrl = '',
        private readonly string $defaultVisibility = Visibility::PRIVATE,
    ) {
        $this->signer = new SignatureV4($key, $secret, $region, 's3');
        $this->prefixer = new PathPrefixer($root);
    }

    public function fileExists(string $path): bool
    {
        $response = $this->send('HEAD', $this->objectUrl($path));
        if ($response->status() === 404) {
            return false;
        }
        if (! $response->successful()) {
            throw UnableToCheckExistence::forLocation($path);
        }

        return true;
    }

    public function directoryExists(string $path): bool
    {
        $prefix = rtrim($this->prefixer->prefixPath($path), '/').'/';

        return $this->listPage($prefix, null, 1)['keys'] !== [];
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $visibility = (string) $config->get(Config::OPTION_VISIBILITY, $this->defaultVisibility);
        $headers = [
            'content-type' => (string) ($config->get('ContentType') ?? $config->get('mimetype') ?? $this->guessMime($path, $contents)),
            'x-amz-acl' => $visibility === Visibility::PUBLIC ? 'public-read' : 'private',
        ];
        if ($visibility === Visibility::PUBLIC) {
            $headers['cache-control'] = 'public, max-age=31536000';
        }
        $response = $this->send('PUT', $this->objectUrl($path), $headers, $contents);
        if (! $response->successful()) {
            throw UnableToWriteFile::atLocation($path, 'Spaces answered '.$response->status());
        }
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->write($path, (string) stream_get_contents($contents), $config);
    }

    public function read(string $path): string
    {
        $response = $this->send('GET', $this->objectUrl($path));
        if (! $response->successful()) {
            throw UnableToReadFile::fromLocation($path, 'Spaces answered '.$response->status());
        }

        return $response->body();
    }

    public function readStream(string $path)
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw UnableToReadFile::fromLocation($path, 'No temporary stream.');
        }
        fwrite($stream, $this->read($path));
        rewind($stream);

        return $stream;
    }

    public function delete(string $path): void
    {
        $response = $this->send('DELETE', $this->objectUrl($path));
        if (! $response->successful() && $response->status() !== 404) {
            throw UnableToDeleteFile::atLocation($path, 'Spaces answered '.$response->status());
        }
    }

    public function deleteDirectory(string $path): void
    {
        foreach ($this->listContents($path, true) as $item) {
            if ($item->isFile()) {
                $this->delete($item->path());
            }
        }
    }

    public function createDirectory(string $path, Config $config): void
    {
        // Spaces has no real directories: a "directory" exists once a file is in it.
    }

    public function setVisibility(string $path, string $visibility): void
    {
        $response = $this->send('PUT', $this->objectUrl($path).'?acl', ['x-amz-acl' => $visibility === Visibility::PUBLIC ? 'public-read' : 'private']);
        if (! $response->successful()) {
            throw UnableToSetVisibility::atLocation($path, 'Spaces answered '.$response->status());
        }
    }

    public function visibility(string $path): FileAttributes
    {
        $response = $this->send('GET', $this->objectUrl($path).'?acl');
        if (! $response->successful()) {
            throw UnableToRetrieveMetadata::visibility($path, 'Spaces answered '.$response->status());
        }
        $public = str_contains($response->body(), 'http://acs.amazonaws.com/groups/global/AllUsers');

        return new FileAttributes($path, null, $public ? Visibility::PUBLIC : Visibility::PRIVATE);
    }

    public function mimeType(string $path): FileAttributes
    {
        return new FileAttributes($path, null, null, null, $this->head($path)->header('Content-Type') ?: null);
    }

    public function lastModified(string $path): FileAttributes
    {
        $modified = $this->head($path)->header('Last-Modified');

        return new FileAttributes($path, null, null, $modified !== '' ? Carbon::parse($modified)->getTimestamp() : null);
    }

    public function fileSize(string $path): FileAttributes
    {
        return new FileAttributes($path, (int) $this->head($path)->header('Content-Length'));
    }

    public function listContents(string $path, bool $deep): iterable
    {
        $prefix = trim($this->prefixer->prefixPath($path), '/');
        $prefix = $prefix === '' ? '' : $prefix.'/';
        $token = null;
        do {
            $page = $this->listPage($prefix, $deep ? null : '/', 1000, $token);
            foreach ($page['dirs'] as $dir) {
                yield new DirectoryAttributes(rtrim($this->prefixer->stripPrefix($dir), '/'));
            }
            foreach ($page['keys'] as [$key, $size, $modified]) {
                yield new FileAttributes($this->prefixer->stripPrefix($key), $size, null, $modified);
            }
            $token = $page['next'];
        } while ($token !== null);
    }

    public function move(string $source, string $destination, Config $config): void
    {
        $this->copy($source, $destination, $config);
        $this->delete($source);
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        $from = '/'.$this->bucket.'/'.$this->encode($this->prefixer->prefixPath($source));
        $visibility = (string) $config->get(Config::OPTION_VISIBILITY, $this->defaultVisibility);
        $response = $this->send('PUT', $this->objectUrl($destination), [
            'x-amz-copy-source' => $from,
            'x-amz-acl' => $visibility === Visibility::PUBLIC ? 'public-read' : 'private',
        ]);
        if (! $response->successful()) {
            throw UnableToCopyFile::fromLocationTo($source, $destination);
        }
    }

    /** Laravel's Storage::url(): the CDN address for public files. */
    public function getUrl(string $path): string
    {
        $base = $this->publicUrl !== '' ? rtrim($this->publicUrl, '/') : $this->baseUrl().'/'.$this->encode(trim($this->prefixer->prefixPath(''), '/'));

        return rtrim($base, '/').'/'.$this->encode(ltrim($path, '/'));
    }

    /**
     * Laravel's Storage::temporaryUrl(): a signed link for private files.
     *
     * @param  array<string, mixed>  $options
     */
    public function getTemporaryUrl(string $path, DateTimeInterface $expiration, array $options = []): string
    {
        $seconds = max(1, $expiration->getTimestamp() - time());

        return $this->signer->presign($this->objectUrl($path), min($seconds, 604800));
    }

    private function head(string $path): Response
    {
        $response = $this->send('HEAD', $this->objectUrl($path));
        if (! $response->successful()) {
            throw UnableToRetrieveMetadata::create($path, 'metadata', 'Spaces answered '.$response->status());
        }

        return $response;
    }

    /**
     * One page of ListObjectsV2.
     *
     * @return array{keys: list<array{0: string, 1: int, 2: int|null}>, dirs: list<string>, next: string|null}
     */
    private function listPage(string $prefix, ?string $delimiter, int $max, ?string $token = null): array
    {
        $query = ['list-type' => '2', 'prefix' => $prefix, 'max-keys' => (string) $max];
        if ($delimiter !== null) {
            $query['delimiter'] = $delimiter;
        }
        if ($token !== null) {
            $query['continuation-token'] = $token;
        }
        $response = $this->send('GET', $this->baseUrl().'/?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986));
        if (! $response->successful()) {
            throw UnableToCheckExistence::forLocation($prefix);
        }
        $xml = new SimpleXMLElement($response->body());
        $keys = [];
        foreach ($xml->Contents ?? [] as $item) {
            $modified = (string) $item->LastModified;
            $keys[] = [(string) $item->Key, (int) $item->Size, $modified !== '' ? Carbon::parse($modified)->getTimestamp() : null];
        }
        $dirs = [];
        foreach ($xml->CommonPrefixes ?? [] as $item) {
            $dirs[] = (string) $item->Prefix;
        }
        $next = (string) ($xml->NextContinuationToken ?? '');

        return ['keys' => $keys, 'dirs' => $dirs, 'next' => (string) $xml->IsTruncated === 'true' && $next !== '' ? $next : null];
    }

    /** @param  array<string, string>  $headers */
    private function send(string $method, string $url, array $headers = [], string $body = ''): Response
    {
        $signed = $this->signer->headers($method, $url, $headers, $body);
        $request = Http::withHeaders($signed)->timeout(120);

        return match ($method) {
            'PUT' => $request->withBody($body, $headers['content-type'] ?? 'application/octet-stream')->put($url),
            'DELETE' => $request->delete($url),
            'HEAD' => $request->head($url),
            default => $request->get($url),
        };
    }

    private function baseUrl(): string
    {
        return $this->endpoint !== ''
            ? rtrim($this->endpoint, '/').'/'.$this->bucket
            : "https://{$this->bucket}.{$this->region}.digitaloceanspaces.com";
    }

    private function objectUrl(string $path): string
    {
        return $this->baseUrl().'/'.$this->encode($this->prefixer->prefixPath($path));
    }

    private function encode(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));
    }

    private function guessMime(string $path, string $contents): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($contents);

        return is_string($mime) && $mime !== '' ? $mime : 'application/octet-stream';
    }
}
