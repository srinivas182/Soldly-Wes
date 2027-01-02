# Sprint 75: Listing Studio updates from the minutes of 2 January 2027

Source: "Soldly Minutes of Meeting" (2 January 2027), Listing Studio updates 1 to 4. Srini approved the proposal the same
day: upgrades charge only the difference; AI price checks only suggest changes, which HQ approves against the uploaded rate
cards (Srini agreed with the recommendation).

## 1. What the market does

| Item | Market | Where it falls short |
| --- | --- | --- |
| AI waiting time | AI listing tools commonly show a spinner while they write. | A spinner gives no idea how long to wait. |
| Photo order | realestate.com.au's and Domain's agent tools and most CRMs (Rex, VaultRE, AgentBox) let agents reorder photos; Mantis owners upload and order their photos. | Our studio had arrow buttons only. |
| Package upgrades | Private-sale sites (Mantis, Buymyplace) sell fixed packages per listing. | Upgrading part-way usually means a new purchase or a call. |
| Portal price tables | Resellers keep rate cards by portal and postcode. | Kept by hand; prices go stale unnoticed. |

## 2. Plan

- **75.1** (this PR): the AI waiting time ("This takes 30 seconds to a minute", a progress bar and seconds so far; after a
  minute "Nearly there. It is a busy moment, thanks for waiting."), also on "Write it for me" and "Find features in my
  photos"; drag photos into order (a mouse drags the photo; on touch screens the grip handle, so swiping still scrolls;
  arrows stay for keyboards and screen readers, WCAG 2.2 AA 2.5.7 dragging movements).
- **75.2**: "Your package" on My sale: compare packages and upgrade, paying only the difference; features switch on at once.
- **75.3**: HQ > Private selling > Portals: download a template, upload CSV or Excel (portal, postcode range, asking price
  range, package, price), preview what is new, changed or wrong before saving; "Check latest prices with AI" suggests changes
  with the source and date, HQ accepts or ignores each; each price shows when it was last checked, with a monthly reminder.

## 3. Built

- 75.1: `resources/js/components/soldly/ai-draft.tsx`, `ai-writer.tsx`, `media-manager.tsx`. Tests: `media-drag.test.tsx`,
  `ai-draft.test.tsx`.
- 75.2: the checkout already charged only the difference for an upgrade (SellerCheckout::quote); what was missing was
  choosing it from My sale. `App\Domain\Seller\Checkout\PackageChoices` gives each listing its package, what it includes and
  up to three bigger packages with what each adds and the difference to pay; `package-panel.tsx` shows "Your package" under
  each listing on My sale, and each choice opens the package page with it picked (`?package=slug`), where the seller pays.
  Tests: `SellerCheckoutTest` (My sale panel), `package-panel.test.tsx`.
- 75.3: `PortalPriceSheet` (download the prices as CSV; read an uploaded CSV or Excel file into rows with errors line by
  line; reading saves nothing), `PortalPriceCheck` (reads each portal's public price page, asks the AI, keeps a suggestion
  only when its quote is really on the page, converts prices that include GST; HQ accepts or ignores; `checked_at` on each
  price), `PortalPricesRemind` (1st of the month, 8:10 Sydney, to super admins), `PortalPricesController` (super admins
  change; anyone at HQ downloads), the demo may read the price pages (GET only). Screen: `portal-price-tools.tsx` on HQ >
  Private selling > Portal publishing. Tests: `PortalPriceUploadTest`, `portal-price-tools.test.tsx`.
