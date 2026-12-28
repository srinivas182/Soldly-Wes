# Sprint 66: Pricing page and Why Soldly page (owner documents, 28 December 2026)

## 66.1 Pricing

Problem from the owner: every plan showed $100 (the agency fee) in large type, so the plans looked the same price.

- The large price is now the agency fee and the first agent together ($199, $249 and $349 a month + GST today), with
  "Includes your first agent", "Extra agents $99 each a month" and the yearly price at the same size as the feature
  list ("Yearly: $1,990, plus $990 per extra agent + GST"). Worked out from Admin → Pricing; the amounts charged
  don't change. The home page pricing section uses the same layout (the example totals from 65.1 are gone).
- Heading "Simple pricing that grows with your agency." and the owner's sub-heading; "Pay yearly and get 12 months
  for the price of 10." above the cards.
- "Recommended" on the highlighted plan; buttons say "Start my free trial" and line up at the bottom of each card.
- "Contacts, seller pipeline and a daily call list" (database updated line by line, HQ edits kept).
- AI credits marked "shared by the agency" (they are: one balance per agency).
- Below the cards: "Portal fees may apply." and "Mix and match plans across your team... Agency features, such as
  your own domain and the number of offices, follow the agency's plan." (true: PlanLimits and OwnDomains read the
  agency's subscription plan; agents have their own plan for their tools).
- Website editing line: both pages read the same plan lines, so they now match ("Use your own domain name"); the
  editor itself is on every plan (65.3).

Not changed, needs a decision: the owner notes the agency fee is per office location. Billing today charges one
agency fee per agency, with offices limited by plan. Charging per office is a billing change, not wording.

Tests: `components/soldly/plan-cards.test.tsx`, `platform-pages.test.tsx`.
