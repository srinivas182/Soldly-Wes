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

## 66.2 Why Soldly page (/features)

- Heading "From day one to sold, all in one place." and the owner's sub-heading.
- The road map's nine steps in the owner's words; step 1 says "Choose your plan, design, team and seller
  packages." (no "about 10 minutes").
- Section labels have no numbers, so they don't clash with the road map steps.
- All nine sections take the owner's labels, headings, challenge, "Soldly way" and bullets, with these checks:
  - Pipeline: "Manage appraisals and proposals alongside your pipeline" (they live on the prospect, not the board).
  - Websites: "Use your own domain on Pro and Network." under the list. Editing is on every plan, so no line about it.
  - Marketing: "Newsletters and paid ads are on Pro and Network. You are still responsible for what you advertise."
    (campaigns are on every plan).
  - Ask Soldly: back office needs approval; the website assistant answers buyers and books appraisals day and night.
  - Team: "Schedule clear reports for your vendors" (reports run on a schedule the agency sets).
  - Switch: CRM sync names the systems it works with; "We'll help you plan the switch so your portal listings stay
    live", as in the FAQ; "Starting a new agency? There's nothing to move, so you can start fresh today."
- Pictures:
  - Packages: a new "Example packages" picture with four levels (Full service, Shared service, Agent-assisted, Go it
    alone), no prices or income pop-ups, full service first, "Your packages. Your inclusions. Your prices." It also
    replaces the priced package cards on the home page's New income slide.
  - Listings: an Australian home in the listing picture; the status box is titled "Publishing status".
  - Buyers: sorted highest score first; next step "Call Daniel about his offer before 5pm today"; "asked about the
    building report"; "Enquired on Domain, hasn't replied to follow-up".
  - Pipeline: a new picture of the seller pipeline board (next steps upcoming, no overdue items, the seller renamed so
    it isn't the buyer from the section above).
  - Websites: agency site large with Sam's site in front, the third site dropped; Sam's site no longer says
    "Private Sale" and the yellow preview bar is gone.
  - Marketing: a Facebook post, a Reel and a brochure side by side, each "Ready to approve", and the claim shown as
    an alert: "Check this claim: 'Walk to school'. Confirm the distance before publishing."
  - Ask Soldly: cards moved in from the edge; "Appraisal booked: Thursday 2pm, from your website"; "Buyer contact
    details kept private".
  - Team: results beside each agent, plan as a small label, no "who pays", "2 enquiries need a reply".
  - Switch: sample numbers with ticks, "34 live" for portal listings, labelled as an example from the demo agency.
- Home page FAQ: four levels of service; the Ask Soldly answer in the owner's words ("every chat and booking lands in
  your inbox").

For the owner to confirm: "Shared service" as the name and "set fee + success fee" as its payment; that photo tools
can't hide features (the bullet says "without misrepresenting the property"); upfront and success fees by state
(property law); that the website assistant tells visitors they are chatting with AI.

Tests: `features.test.tsx`.
