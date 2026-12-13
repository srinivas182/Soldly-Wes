<?php

namespace App\Domain\Pdf;

use App\Support\Brand;
use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use RuntimeException;

/**
 * Seals a PDF with a digital signature (ISO 32000 adbe.pkcs7.detached: a CMS signature over the
 * whole file except the signature itself), as an incremental update. Any later change to the file
 * breaks the seal, which PDF readers show.
 */
final class PdfSealer
{
    /** Room for the CMS signature, in hex characters. */
    private const ROOM = 24576;

    private const BYTE_RANGE = '[0 0000000000 0000000000 0000000000]';

    public function seal(string $pdf, OpenSSLCertificate $certificate, OpenSSLAsymmetricKey $key, string $reason, ?string $chain = null): string
    {
        $reader = new PdfReader($pdf);
        $update = new PdfUpdate($reader);
        $pages = $reader->pages();
        $last = end($pages);
        if ($last === false) {
            throw new PdfException('No pages');
        }
        [$pageNum, $page] = $last;

        $signature = $update->add(new PdfDict([
            'Type' => new PdfName('Sig'),
            'Filter' => new PdfName('Adobe.PPKLite'),
            'SubFilter' => new PdfName('adbe.pkcs7.detached'),
            'ByteRange' => new PdfRaw(self::BYTE_RANGE),
            'Contents' => new PdfRaw('<'.str_repeat('0', self::ROOM).'>'),
            'M' => new PdfString('D:'.gmdate('YmdHis').'Z'),
            'Name' => new PdfString(Brand::name()),
            'Reason' => new PdfString($reason),
            'Location' => new PdfString('Australia'),
        ]));
        $field = $update->add(new PdfDict([
            'Type' => new PdfName('Annot'), 'Subtype' => new PdfName('Widget'), 'FT' => new PdfName('Sig'),
            'T' => new PdfString(Brand::name().' seal '.gmdate('YmdHis')), 'V' => $signature, 'Rect' => [0, 0, 0, 0], 'F' => 132, 'P' => new PdfRef($pageNum),
        ]));

        $copy = new PdfDict($page->items);
        $annots = $reader->resolve($page->get('Annots'));
        $copy->set('Annots', [...(is_array($annots) ? $annots : []), $field]);
        $update->set($pageNum, $copy);

        $rootRef = $reader->trailer()->get('Root');
        if (! $rootRef instanceof PdfRef) {
            throw new PdfException('No catalog');
        }
        $catalog = new PdfDict($reader->root()->items);
        $form = $reader->resolve($catalog->get('AcroForm'));
        $form = $form instanceof PdfDict ? new PdfDict($form->items) : new PdfDict;
        $fields = $reader->resolve($form->get('Fields'));
        $form->set('Fields', [...(is_array($fields) ? $fields : []), $field]);
        $form->set('SigFlags', 3);
        $catalog->set('AcroForm', $form);
        $update->set($rootRef->num, $catalog);

        $out = $update->output();
        $placeholder = '<'.str_repeat('0', self::ROOM).'>';
        $start = strpos($out, $placeholder, strlen($pdf));
        $rangeAt = strpos($out, self::BYTE_RANGE, strlen($pdf));
        if ($start === false || $rangeAt === false) {
            throw new PdfException('Could not lay out the signature');
        }
        $end = $start + strlen($placeholder);
        $range = sprintf('[0 %010d %010d %010d]', $start, $end, strlen($out) - $end);
        $out = substr_replace($out, $range, $rangeAt, strlen(self::BYTE_RANGE));

        $hex = bin2hex(self::cms(substr($out, 0, $start).substr($out, $end), $certificate, $key, $chain));
        if (strlen($hex) > self::ROOM) {
            throw new RuntimeException('The signature is too large for the space left for it.');
        }

        return substr_replace($out, '<'.str_pad($hex, self::ROOM, '0').'>', $start, strlen($placeholder));
    }

    /** A detached CMS (PKCS#7) signature, DER encoded, made by OpenSSL. */
    private static function cms(string $data, OpenSSLCertificate $certificate, OpenSSLAsymmetricKey $key, ?string $chain): string
    {
        $in = (string) tempnam(sys_get_temp_dir(), 'seal-in');
        $out = (string) tempnam(sys_get_temp_dir(), 'seal-out');
        $extra = null;
        try {
            file_put_contents($in, $data);
            if ($chain !== null) {
                $extra = (string) tempnam(sys_get_temp_dir(), 'seal-chain');
                file_put_contents($extra, $chain);
            }
            if (! openssl_cms_sign($in, $out, $certificate, $key, null, OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY, OPENSSL_ENCODING_DER, $extra)) {
                throw new RuntimeException('Signing failed: '.openssl_error_string());
            }

            return (string) file_get_contents($out);
        } finally {
            @unlink($in);
            @unlink($out);
            if ($extra !== null) {
                @unlink($extra);
            }
        }
    }
}
