# Sprint 65: Home page wording (owner, 28 December 2026)

Source: "Soldly wording home page and scroll sections 28122026" (owner document). Wording only, plus the small
fixes the document asks for. Every number still comes from Admin, so nothing goes out of date.

## 65.1 What changes

- Hero slides: Platform (with the line "The modern agency model" above the heading), New income, Portals,
  Buyers, Ask Soldly and Websites take the owner's headings and text.
- Platform section: "One platform for every way your sellers want to sell.", nine cards with new names, text and
  link labels ("Sales packages for every seller", "Switch for free" and so on). Why Soldly's packages section is
  renamed to match.
- "Sound familiar?" moves above the demo band, loses the quotation marks (they read as customer quotes), and gains
  a fifth problem for people starting their own agency.
- Demo band: "See how your agency could run on Soldly.", new bullets, "Book my free demo", "20 minutes. No
  obligation." The "Live demo" label moves to the top right so it no longer covers the logo.
- Income section: new heading, intro and three points. The calculator gets a title, the new labels, a yearly
  total, an "Income if those sellers go elsewhere: $0" line and the owner's "Example only" note (Stripe fees,
  portal and marketing costs, agent pay and tax not included; package prices include GST; plan prices exclude GST).
  It starts at 2 sellers and 2 agents, which is more believable than 6 and 5.
- Designs: "10 designs. Your website live within 3 days." (also on /designs).
- Switching steps: "About ten minutes" removed from step 1.
- Pricing: "Simple pricing that grows with your agency.", the owner's sub-heading, plan summaries and feature lines,
  "Recommended" instead of "Most popular" (also on /pricing), a total under each price (solo agent on Starter,
  3 agents on Pro, 10 on Network, worked out from Admin → Pricing), AI credits marked as per agency, and "No credit
  card required to start your trial." (the trial is card-free).
- Plan wording already saved in the database is updated by a migration, line by line, so lines HQ wrote are kept.
- Questions: the owner's 15 answers. Prices, trial days and the referral rate are filled in from Admin by
  `AgencyFaqs`, which the home page, help centre, structured data and the website assistant all use.
- Final call to action: "Your agency. Your way. Live within 3 days.", "Start my free trial", "Book a free demo",
  "No setup fee. No lock-in contract."
- SEO title and description follow the new heading.

Partners page follow-ups from the same document: the socialrealestate.ai box now says agencies "can publish"
automatically (connecting is a step since Sprint 63), and "Partner Terms" links to /partner-terms.

## Checks from the owner's document, and what we did

- Ask Soldly "every change": true in the back office. The website assistant answers visitors and books calls by
  itself, so the FAQ answer says so.
- "Updates your prospects": it moves them between stages, so the copy says "moves prospects through your pipeline".
- Portal listings during a switch: the "Sound familiar?" line says "we plan the change so your portal listings can
  stay live", as the document suggests.
- Imported data: the agency checks it, so the card says "Check everything before you go live."
- Own domain: Pro and Network only; the FAQ says Starter uses a Soldly web address.
- Agent websites: on every plan.
- Data ownership: the answer follows the terms (agencies give Soldly permission to store and send their listings).
  The owner should confirm the terms say agencies own their data.

Not done here (needs the owner): a new demo screenshot (the current one shows an overdue cooling-off task and is
hard to read at that size); lines on portals during the trial and cancelling a yearly plan.

Market check: Mantis, Rex, VaultRE and AgentBox sell on features and price per user; none offers agencies a way to
sell fixed-fee packages, so the "say yes to every seller" message is ours alone.

Tests: `platform-pages.test.tsx`, `partners.test.tsx`, `tests/Feature/Platform/HomeWordingTest.php`, `SeoTest`,
`AgentPricingTest`.

## 65.2 How it works page (owner, 28 December 2026)

Source: "How it works page 28122026". Wes's note: agents' sites can't be live in 10 minutes. The new wording keeps
"about 10 minutes" only for filling in the sign-up (plan, web address, design and team) and promises the agency live
within 3 days, matching the home page.

- Heading "From sign-up to live within 3 days." and the new sub-heading.
- The three steps and their four points each, in the owner's words. "Nothing is lost" and the repeated "buyers
  never see a gap" are gone; the report before go-live is the proof.
- CRM sync names the systems it works with (Rex, VaultRE, AgentBox and MRI Eagle); Mantis and spreadsheets are
  imported, not synced.
- Under the buttons: "Already have listings online? We'll help you plan the switch so they stay live."
- Its own closing section: "Ready to say yes to every seller?", "No card needed. No setup fee. No lock-in contract."
- Home page: the FAQ says "We'll bring your data across" and adds spreadsheets; the pricing note says "No card
  needed for your free trial."

Tests: `resources/js/pages/platform/how-it-works.test.tsx`.
