/** Spots bank details in a message as it's typed (Sprint 17.5). The server checks again. */
export function hasBankDetails(text: string): boolean {
    const t = text.toLowerCase();
    const labelledBsb = /\bbsb\b\D{0,10}\d{3}[\s-]?\d{3}\b/.test(t);
    const account = /\b(?:account|acct|acc|a\/c)(?:\s*(?:no|number|#))?\.?\s*:?\s*\d[\d\s-]{4,12}\d\b/.test(t);
    const payId = /\bpay\s?id\b/.test(t);
    const overseas = /\b(?:iban|swift|bic)\b/.test(t);
    const bsb = /\b\d{3}[\s-]?\d{3}\b/.test(t);
    const longNumber = /\b\d{6,10}\b/.test(t);

    return labelledBsb || account || payId || overseas || (bsb && longNumber && /\b(?:bank|deposit|transfer|pay|account)\b/.test(t));
}

export const bankBanner = 'Never pay a deposit to bank details sent in a message. Call your conveyancer on a number you already know.';
