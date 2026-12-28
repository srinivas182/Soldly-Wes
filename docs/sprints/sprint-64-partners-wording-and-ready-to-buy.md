# Sprint 64: Partners page wording and the Ready to buy checklist

Owner requests, 28 December 2026.

## 64.1 Partners page wording (/partners)

New wording supplied by the owner, word for word, for:

- the heading and intro ("Refer an agency. Earn 20% of every monthly fee." and the paragraph under it);
- the three steps: "Join free and get your link", "Share it and track every referral", "Earn every month";
- the socialrealestate.ai box ("Already on socialrealestate.ai?" plus "Already using Soldly? You're a partner too.");
- the consent line on the join form, with the link now named "Partner Terms".

The figures stay live from Admin → Referral programme, so the page is never wrong if HQ changes them:
the rate (20% today), the term ("for as long as they remain a paying customer", or "for N months" if HQ sets a
term), the hold days (30) and the minimum payout ($50). If agency and agent rates differ, the box says each rate
instead of "both earn".

Market check: Mantis, Rex, VaultRE and AgentBox run no public referral programme for agencies; realestate.com.au and
Domain refer only through sales teams. Nothing to match; the change is wording only.

Tests: `resources/js/pages/platform/partners.test.tsx` checks the new wording and that the figures follow the settings.

## 64.2 Ready to buy checklist (/buyer/ready)

Problem (tester, phone): the checklist shows empty circles that look like options, but tapping does nothing.

Fix:

- Each item is now a button-like row that takes the buyer to the place where they finish it:
  - Mobile confirmed: jumps to "Your mobile" and puts the cursor in the mobile box.
  - Conveyancer chosen: jumps to "Your conveyancer and contact" and puts the cursor in the name box.
  - ID verified and Finance ready: these are done while making an offer, so the row opens Search homes.
- Each unfinished row ends with what to do ("Confirm my mobile", "Add my conveyancer", "Find a home to offer on");
  finished rows show a green tick and "Done" and are no longer actions.
- A line above the list says how many of the four are done.
- Keyboard and screen readers: rows are real links or buttons with clear names; 44px tap targets (WCAG 2.2 AA).

Market check: Domain and realestate.com.au have buyer profiles but no offer-ready checklist; Mantis has none.
The fix keeps ours ahead and makes it usable.

Tests: `resources/js/pages/areas/buyer/ready.test.tsx`.

Nothing new for the website showcase: wording and a fix to an existing page (listed in NOTHING_TO_SHOW).
