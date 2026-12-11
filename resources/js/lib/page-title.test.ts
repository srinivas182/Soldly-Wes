import { describe, expect, it } from 'vitest';

import { pageTitle } from './page-title';

describe('pageTitle', () => {
    it('adds the site name unless a storefront name is already there', () => {
        expect(pageTitle('Help centre')).toBe('Help centre · SoldSolo');
        expect(pageTitle('Free price estimate · Northbank Private Sale')).toBe('Free price estimate · Northbank Private Sale');
    });

    it('escapes markup so names cannot inject HTML into the head', () => {
        expect(pageTitle('Home · Evil </title><script>alert(1)</script>')).toBe('Home · Evil &lt;/title&gt;&lt;script&gt;alert(1)&lt;/script&gt;');
        expect(pageTitle('O\'Brien & Co "Homes"')).toBe('O&#39;Brien &amp; Co &quot;Homes&quot; · SoldSolo');
    });
});
