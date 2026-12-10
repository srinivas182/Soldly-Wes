<?php

namespace App\Domain\Copilot\Transcribe;

use App\Domain\Shared\Aws\SignatureV4;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Amazon Transcribe in Sydney (Sprint 14.5). The audio waits briefly in an S3 bucket in
 * ap-southeast-2 (Transcribe reads only from S3); it and the job are deleted as soon as the text
 * is back. Australian English, with the language model's defaults.
 */
class AwsTranscribe implements Transcriber
{
    public function __construct(private readonly string $region, private readonly string $bucket, private readonly string $key, private readonly string $secret) {}

    public function available(): bool
    {
        return $this->bucket !== '' && $this->key !== '';
    }

    public function start(string $audio, string $mime, string $name): string
    {
        $object = "voice-notes/{$name}";
        $s3 = new SignatureV4($this->key, $this->secret, $this->region, 's3');
        $url = "https://{$this->bucket}.s3.{$this->region}.amazonaws.com/{$object}";
        $this->send($s3, 'PUT', $url, ['content-type' => $mime, 'x-amz-server-side-encryption' => 'AES256'], $audio);
        $format = str_contains($mime, 'ogg') ? 'ogg' : (str_contains($mime, 'mp4') || str_contains($mime, 'm4a') ? 'mp4' : (str_contains($mime, 'wav') ? 'wav' : 'webm'));
        $this->api('StartTranscriptionJob', ['TranscriptionJobName' => $name, 'LanguageCode' => 'en-AU', 'MediaFormat' => $format, 'Media' => ['MediaFileUri' => "s3://{$this->bucket}/{$object}"]]);

        return $name;
    }

    public function result(string $job): ?string
    {
        $status = (array) ($this->api('GetTranscriptionJob', ['TranscriptionJobName' => $job])['TranscriptionJob'] ?? []);
        $state = (string) ($status['TranscriptionJobStatus'] ?? '');
        if (in_array($state, ['QUEUED', 'IN_PROGRESS'], true)) {
            return null;
        }
        try {
            if ($state !== 'COMPLETED') {
                throw new TranscribeFailed('That voice note couldn’t be turned into text. Try again, or type it.');
            }
            $transcript = Http::timeout(20)->get((string) ($status['Transcript']['TranscriptFileUri'] ?? ''))->json('results.transcripts.0.transcript');

            return is_string($transcript) ? $transcript : '';
        } finally {
            $this->cleanUp($job);
        }
    }

    private function cleanUp(string $job): void
    {
        try {
            $s3 = new SignatureV4($this->key, $this->secret, $this->region, 's3');
            $this->send($s3, 'DELETE', "https://{$this->bucket}.s3.{$this->region}.amazonaws.com/voice-notes/{$job}", [], '');
            $this->api('DeleteTranscriptionJob', ['TranscriptionJobName' => $job]);
        } catch (TranscribeFailed) {
            // the bucket's 1-day lifecycle rule removes anything left behind
        }
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function api(string $action, array $body): array
    {
        $signer = new SignatureV4($this->key, $this->secret, $this->region, 'transcribe');
        $response = $this->send($signer, 'POST', "https://transcribe.{$this->region}.amazonaws.com/", ['content-type' => 'application/x-amz-json-1.1', 'x-amz-target' => "Transcribe.{$action}"], (string) json_encode($body));

        return (array) (json_decode($response, true) ?? []);
    }

    /** @param  array<string, string>  $headers */
    private function send(SignatureV4 $signer, string $method, string $url, array $headers, string $body): string
    {
        try {
            $response = Http::withHeaders($signer->headers($method, $url, $headers, $body))->withBody($body, $headers['content-type'] ?? 'application/octet-stream')->timeout(30)->send($method, $url);
        } catch (Throwable $e) {
            throw new TranscribeFailed('Couldn’t reach Amazon Transcribe: '.mb_substr($e->getMessage(), 0, 120));
        }
        if ($response->failed()) {
            throw new TranscribeFailed('Amazon Transcribe refused the voice note ('.$response->status().'). Try again, or type it.');
        }

        return $response->body();
    }
}
