# Sprint 54.1: fixes from Meeting 1 testing

Source: the testers' "Agency Journey Observations" (6 notes) and the "Meeting 1 Test Case Tracker"
(23 cases: 14 passed, 2 failed, 3 blocked, 4 not run), 22 Dec 2026.

## How the market handles these points

- Required fields: Mantis, Rex, VaultRE, Domain and realestate.com.au forms mark required fields
  with `*` and say so once. Several (Mantis, Buymyplace) still rely on the colour of the star only.
  We add a hidden "(required)" for screen readers (WCAG 2.2 AA 3.3.2).
- Enquiry review: Rex and AgentBox open a full record for each enquiry. Our admin list showed only a
  summary. We add a details panel with every field and the demo the person booked.
- Long menus: VaultRE and Rex keep the menu position between pages; ours jumped to the top.
- Agency website menus: Mantis builds the menu from the site's own pages; ours added home-page
  anchors that do nothing on a site made in the builder.
- Lead source: Rex and VaultRE show where each lead came from; ours did not name the QR code.
- Call-backs: Rex and AgentBox need a separate task form. We read "call back Friday" from the note
  and make the follow-up, so nothing extra to fill in.

## Fixes

| Item                                 | Fix                                                                                                                                                         |
| ------------------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Obs 1 (Book a demo: no `*`)          | Shared `Req` mark on the enquiry form; "Fields marked \* are required."                                                                                     |
| Obs 2 (Admin enquiries: no details)  | "View details" with every field, the message and the booked demo time.                                                                                      |
| Obs 3 (menu scroll resets)           | Menu keeps its scroll per area; the current page is scrolled into view.                                                                                     |
| Obs 4 (Geelong menu anchors)         | Sites made in the builder show only their own pages plus Properties and Team; duplicate links removed.                                                      |
| Obs 5 (welcome menu differs)         | Was the old build before the version fix (53.5). Checked: both now match. No change.                                                                        |
| Obs 6 / TC13 (chatbot sample answer) | Needs the Claude API key in Admin, Integrations, AI. The test-mode assistant now gives useful answers from the agency's own facts. Claude API listed first. |
| TC11 (Website assistant not found)   | Added "Website assistant" to the agency Website menu.                                                                                                       |
| TC16 (QR not shown on the lead)      | Lead source reads "Appraisal request · QR: <label>" on New leads and Deals.                                                                                 |
| TC19 (no call-back task)             | "call back Friday" in the quick-add note becomes the follow-up (9am Sydney); new "Coming up this week" on Who to call.                                      |
| TC9                                  | No change: the builder buttons are "Draft with AI" and "Check page". The story script is updated.                                                           |

## Tests

- PHP: AdminEnquiriesTest (details), DemoWebsiteAssistantTest, QuickAddTest (call-back), AppraisalQrTest (source label).
- JS: storefront-nav, platform-pages (required marks), call-list (coming up), back-office-shell (menu scroll), navigation.

## Sprint 54.2: real emails on the test site, checked from Admin (23 Dec 2026)

Owner: the super admin's sign-in address is not a real inbox, and the email test said "in Messages sent, not
delivered" even with "On the test site: Send emails for real" on. With that setting on, emails to real
addresses were already being sent; the test's message was wrong, and there was no way to test another inbox.

Market check: Rex, VaultRE and AgentBox let an admin send a test email to any address; Mantis has no email
test. None shows the email provider's own reason when a key is refused.

- The email test has "Send the test email to (optional)"; blank uses the sign-in email.
- On the test site it says whether the test went out for real, was only kept (made-up address), or the
  setting is off.
- A refused Brevo key shows Brevo's reason (for example an unrecognised IP address) and points to
  Security, Authorised IPs.
- The super admin keeps signing in with the test code 123456 while the site is the test site.

Tests: DemoRealEmailTest (test email to a chosen inbox), IntegrationsTest (Brevo's reason).

## Sprint 54.3: the test site really sends when told to (23 Dec 2026)

Found while checking 54.2: when the server's own setting is `MAIL_MAILER=demo`, the test site overwrote the
mailer chosen in Admin with "demo". Emails were then only kept in Messages sent, the email page showed
"Not set up" and the key box was hidden. The choice of sending for real was also fixed when the site
started, not when each email went out.

- The mailer chosen in Admin is kept whatever the server's MAIL_MAILER says.
- Whether an email goes out for real is decided as it is sent (`Demo::realMailer()`).
- "Off (write to the log only)" never counts as sent for real.

Tests: DemoRealEmailTest (setting applies at once; "demo" is never the real mailer).

## Sprint 54.4: owner's notes from agency testing (23 Dec 2026)

Market check: Rex and VaultRE show the account's usage on a settings page only; AgentBox has no AI
credits. Mantis's assistant answers about the page only; Rex's search finds records but doesn't answer
questions. Most agency websites end a contact form with a one-line "thanks".

- AI credits at the foot of the back-office menu, above the person's name: credits left, used this
  month, amber below 20%. Principals open the AI credits page from it.
- Ask Soldly answers any question: prospects, contacts and homes named in the question are looked up
  across the agency (agents see their own prospects and the contacts they may open), and how-to
  questions get a general answer without invented records.
- "Make a seller prospect" pressed again opens the prospect already made; the server refuses a second
  open prospect for the same contact.
- A contact with a seller prospect, or who books an appraisal, is a Seller in Contacts, even if they
  first came as a buyer.
- "Send us a message" on agency websites ends with a proper thank-you: the person's name, who has the
  message, when to expect a reply, a copy of what they sent, and links to homes for sale and to call.

Tests: ProspectFromContactTest, CopilotTest (named prospect, others' hidden), back-office-shell (credits
strip), sections (thank-you).
