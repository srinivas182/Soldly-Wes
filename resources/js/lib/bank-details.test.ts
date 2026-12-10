import { describe, expect, it } from 'vitest';

import { hasBankDetails } from './bank-details';

describe('bank details', () => {
    it('spots bank details like the server does', () => {
        expect(hasBankDetails('Please pay the deposit to BSB 062-000 account 12345678')).toBe(true);
        expect(hasBankDetails('Acc no: 1234 5678')).toBe(true);
        expect(hasBankDetails('Use my PayID')).toBe(true);
        expect(hasBankDetails('Call me on 0412 345 678 to pay a visit')).toBe(false);
        expect(hasBankDetails('We offer $1,250,000 with a 10% deposit')).toBe(false);
    });
});
