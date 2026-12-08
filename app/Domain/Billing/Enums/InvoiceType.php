<?php

namespace App\Domain\Billing\Enums;

enum InvoiceType: string
{
    case TaxInvoice = 'tax_invoice';
    /** Issued by a seller that is not registered for GST: no GST, not a tax invoice. */
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';

    public function title(): string
    {
        return match ($this) {
            self::TaxInvoice => 'Tax invoice',
            self::Invoice => 'Invoice',
            self::CreditNote => 'Adjustment note',
        };
    }
}
