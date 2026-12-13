<?php

namespace App\Domain\Esign;

use App\Domain\Esign\Models\Envelope;
use App\Domain\Esign\Models\EnvelopeEvent;
use App\Domain\Esign\Models\EnvelopeSigner;
use App\Domain\Pdf\PageCanvas;
use App\Domain\Pdf\PdfException;
use App\Domain\Pdf\PdfReader;
use App\Domain\Pdf\PdfSealer;
use App\Domain\Pdf\PdfStamper;
use App\Domain\Pdf\PdfUpdate;
use App\Domain\Pdf\TextReport;
use App\Domain\Sale\Models\Sale;
use App\Domain\Sale\SaleAdvice;
use App\Domain\Vault\Vault;
use App\Support\Brand;
use Illuminate\Support\Carbon;

/**
 * The finished, signed PDF: the original document unchanged, then (for documents initialled on
 * every page) a line of initials along each page, a signature page, a signing certificate listing
 * every step, and a digital seal over the whole file.
 */
class SignedDocument
{
    public function __construct(
        private readonly Vault $vault,
        private readonly PdfStamper $stamper,
        private readonly PdfSealer $sealer,
        private readonly SigningKey $keys,
    ) {}

    public function build(Envelope $envelope): string
    {
        $envelope->loadMissing(['version.document', 'signers', 'events', 'listing']);
        $original = $this->vault->read($envelope->version);
        $pdf = $original;
        $signers = $envelope->signers;

        if ($envelope->initial_pages) {
            $initials = $signers->map(fn (EnvelopeSigner $s) => self::initials($s->signature_text ?? $s->name))->implode(' · ');
            try {
                $pdf = $this->stamper->stamp($pdf, 'Initialled: '.$initials, 'right');
            } catch (PdfException) {
                // Unusual PDFs keep their pages as they are; the signature page still covers every page.
            }
        }

        $pageCount = count((new PdfReader($pdf))->pages());
        $update = new PdfUpdate(new PdfReader($pdf));

        // The signature page.
        $page = new PageCanvas;
        $page->line('Signatures', 18, 'F2')->gap(4)
            ->line($envelope->title.' for '.$envelope->listing->displayAddress(), 11, 'F2')
            ->line('This page and the signing certificate after it form part of the document above ('.$pageCount.' page'.($pageCount === 1 ? '' : 's').', version '.$envelope->version->version.', SHA-256 '.$envelope->version->sha256.').', 9)
            ->gap(6);
        if ($envelope->kind === 'offer_acceptance' && $envelope->sale_id !== null && ($sale = Sale::query()->find($envelope->sale_id)) !== null) {
            $page->line('Agreed terms (from the accepted offer on '.Brand::name().')', 11, 'F2');
            foreach (app(SaleAdvice::class)->fields($sale) as $label => $value) {
                if ($value !== null && $value !== '') {
                    $page->line("{$label}: {$value}", 9);
                }
            }
            $page->gap(6);
        }
        foreach ($signers as $signer) {
            if ($page->full(110)) {
                $page->addTo($update);
                $page = new PageCanvas;
            }
            $page->rule()->line($signer->roleLabel().': '.$signer->name, 11, 'F2');
            $jpeg = $signer->signature_type === 'drawn' ? self::jpeg((string) $signer->signature_image) : null;
            if ($jpeg !== null) {
                $page->image($jpeg, 48);
            } else {
                $page->line((string) ($signer->signature_text ?? $signer->name), 22, 'F3');
            }
            $page->line('Signed electronically on '.self::when($signer->signed_at).' (Sydney time). Mobile ending '.substr($signer->mobile, -3).' confirmed with a code.', 9)->gap(4);
        }
        $page->addTo($update);

        // The signing certificate.
        $page = new PageCanvas;
        $page->line('Signing certificate', 18, 'F2')
            ->line('Envelope '.$envelope->id.' · '.$envelope->title.' · '.$envelope->listing->displayAddress(), 9)
            ->line('Original document: '.$envelope->version->original_name.', SHA-256 '.$envelope->version->sha256, 9)
            ->line('Sealed by '.Brand::name().'. Any change to this file after sealing breaks the digital seal.', 9)->gap(6);
        foreach ($signers as $signer) {
            if ($page->full(120)) {
                $page->addTo($update);
                $page = new PageCanvas;
            }
            $page->line($signer->roleLabel().': '.$signer->name.' <'.$signer->email.'>', 10, 'F2')
                ->line('Mobile ending '.substr($signer->mobile, -3).' confirmed '.self::when($signer->mobile_verified_at), 9, 'F1', 12)
                ->line('Document opened '.self::when($signer->viewed_at).'; the version opened had SHA-256 '.($signer->document_sha256 ?? 'unknown'), 9, 'F1', 12)
                ->line('Agreed to sign electronically '.self::when($signer->consented_at).': "'.$signer->consent_text.'"', 9, 'F1', 12)
                ->line('Signed '.self::when($signer->signed_at).' ('.($signer->signature_type === 'drawn' ? 'drawn' : 'typed').') from '.($signer->ip ?? 'unknown address').', '.mb_substr((string) $signer->user_agent, 0, 90), 9, 'F1', 12)
                ->gap(4);
        }
        $page->gap(4)->line('Events', 11, 'F2');
        $names = $signers->keyBy('id');
        foreach ($envelope->events as $event) {
            /** @var EnvelopeEvent $event */
            if ($page->full(14)) {
                $page->addTo($update);
                $page = new PageCanvas;
            }
            $who = $event->envelope_signer_id !== null ? ($names->get($event->envelope_signer_id)->name ?? 'Signer') : Brand::name();
            $page->line(self::when($event->created_at).'  '.$who.': '.str_replace('_', ' ', $event->event).($event->ip !== null ? ' ('.$event->ip.')' : ''), 8.5);
        }
        $page->addTo($update);

        $key = $this->keys->load();

        return $this->sealer->seal($update->output(), $key['certificate'], $key['key'], 'Signed on '.Brand::name().': '.$envelope->title, $key['chain']);
    }

    /** A drawn signature (PNG data URL) as a JPEG on white, for the signature page. */
    public static function jpeg(string $dataUrl): ?string
    {
        if (! str_starts_with($dataUrl, 'data:image/png;base64,')) {
            return null;
        }
        $png = base64_decode(substr($dataUrl, 22), true);
        $image = $png === false ? false : @imagecreatefromstring($png);
        if ($image === false) {
            return null;
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $flat = imagecreatetruecolor($width, $height);
        imagefill($flat, 0, 0, (int) imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $image, 0, 0, 0, 0, $width, $height);
        ob_start();
        imagejpeg($flat, null, 85);

        return (string) ob_get_clean();
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return implode('', array_map(fn (string $p) => mb_strtoupper(mb_substr($p, 0, 1)), $parts));
    }

    private static function when(?Carbon $at): string
    {
        return $at === null ? 'not recorded' : TextReport::when($at);
    }
}
