<?php

namespace App\Domain\Ai;

final readonly class AiResult
{
    public function __construct(
        public string $text,
        public string $model,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
    ) {}

    /**
     * The first JSON object in the reply (models sometimes wrap JSON in a sentence or code fence).
     * Jan 2 observation ("The AI reply could not be read" for new sellers): models often put real line breaks inside a
     * long text value (a description's paragraphs), which strict JSON refuses. Those are escaped and it is read again.
     *
     * @return array<string, mixed>
     */
    public function json(): array
    {
        $start = strpos($this->text, '{');
        $end = strrpos($this->text, '}');
        if ($start === false || $end === false || $end < $start) {
            throw new AiException('The AI reply could not be read. Please try again.');
        }
        $raw = substr($this->text, $start, $end - $start + 1);
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            $decoded = json_decode(self::escapeInStrings($raw), true);
        }
        if (! is_array($decoded)) {
            throw new AiException('The AI reply could not be read. Please try again.');
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /** Escapes line breaks and tabs that sit inside JSON strings, leaving the rest as it is. */
    public static function escapeInStrings(string $json): string
    {
        $out = '';
        $inString = false;
        $escaped = false;
        $length = strlen($json);
        for ($i = 0; $i < $length; $i++) {
            $c = $json[$i];
            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($c === '\\') {
                    $escaped = true;
                } elseif ($c === '"') {
                    $inString = false;
                } elseif ($c === "\n") {
                    $out .= '\\n';

                    continue;
                } elseif ($c === "\r") {
                    continue;
                } elseif ($c === "\t") {
                    $out .= '\\t';

                    continue;
                }
            } elseif ($c === '"') {
                $inString = true;
            }
            $out .= $c;
        }

        return $out;
    }
}
