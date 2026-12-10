<?php

namespace App\Domain\Trust;

/**
 * Spots bank details in a message (Sprint 17.5): a BSB with an account number, an account number
 * labelled as one, a PayID, or an overseas IBAN or SWIFT code. Deposit-redirection scams start
 * with a message like this, so the sender is warned and the reader sees a banner.
 */
class BankDetails
{
    public const BANNER = 'Never pay a deposit to bank details sent in a message. Call your conveyancer on a number you already know.';

    public static function found(string $text): bool
    {
        $t = mb_strtolower($text);
        $bsb = preg_match('/\b(?:bsb\D{0,5})?\d{3}[\s-]?\d{3}\b/', $t, $m) === 1;
        $labelledBsb = preg_match('/\bbsb\b\D{0,10}\d{3}[\s-]?\d{3}\b/', $t) === 1;
        $account = preg_match('/\b(?:account|acct|acc|a\/c)(?:\s*(?:no|number|#))?\.?\s*:?\s*\d[\d\s-]{4,12}\d\b/', $t) === 1;
        $longNumber = preg_match('/\b\d{6,10}\b/', $t) === 1;
        $payId = preg_match('/\bpay\s?id\b/', $t) === 1;
        $overseas = preg_match('/\b(?:iban|swift|bic)\b/', $t) === 1;

        return $labelledBsb || $account || $payId || $overseas || ($bsb && $longNumber && preg_match('/\b(?:bank|deposit|transfer|pay|account)\b/', $t) === 1);
    }
}
