<?php

namespace App\Domain\Contact\Workspace;

use App\Domain\Ai\AiClient;
use App\Domain\Ai\AiException;
use App\Domain\Contact\Phone;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Reads a business card photo into contact details with the Claude API (Sprint 33.1). The agent
 * checks the details before anything is saved; the photo itself is not kept.
 */
class CardReader
{
    private const RULES = 'You read Australian business cards. Reply with JSON only: {"name": string|null, "email": string|null, "mobile": string|null, "phone": string|null, "company": string|null, "title": string|null, "address": string|null}. Copy text exactly as printed. A mobile starts with 04 or +614; any other number is "phone". Use null for anything not on the card. Never guess.';

    public function __construct(private readonly AiClient $ai) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    /**
     * @return array{name: string|null, email: string|null, mobile: string|null, phone: string|null, company: string|null, title: string|null, address: string|null}
     *
     * @throws ValidationException
     */
    public function read(UploadedFile $photo): array
    {
        if (! $this->available()) {
            throw ValidationException::withMessages(['card' => 'Reading cards needs the AI features, which are switched off. Type the details instead.']);
        }
        $mime = (string) $photo->getMimeType();
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw ValidationException::withMessages(['card' => 'Take a photo of the card (JPEG, PNG or WebP).']);
        }
        try {
            $json = $this->ai->complete((string) config('ai.models.checker'), self::RULES, [
                ['type' => 'image', 'media_type' => $mime, 'data' => base64_encode((string) $photo->get())],
                ['type' => 'text', 'text' => 'Read this card.'],
            ], 400)->json();
        } catch (AiException) {
            throw ValidationException::withMessages(['card' => 'We couldn’t read that card. Try a sharper photo, or type the details.']);
        }
        $text = fn (string $key, int $max): ?string => is_string($json[$key] ?? null) && trim((string) $json[$key]) !== '' ? mb_substr(trim((string) $json[$key]), 0, $max) : null;
        $email = $text('email', 190);

        return [
            'name' => $text('name', 160),
            'email' => $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? mb_strtolower($email) : null,
            'mobile' => Phone::normalise($text('mobile', 30)),
            'phone' => Phone::normalise($text('phone', 30)),
            'company' => $text('company', 120),
            'title' => $text('title', 120),
            'address' => $text('address', 255),
        ];
    }
}
