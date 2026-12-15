# Sprint 45: Appraisal QR, open-home sign-in that syncs to the listing, and voice notes at open homes

Status: approved by the owner on 15 Dec 2026 with the recommended defaults (agency QR leads follow the agency's
appraisal routing; voice notes up to 60 seconds with AI tags the agent confirms; agent sign-in links shown to every
agent on the day). The owner asked for all of Sprint 45 now.

Sub-sprints: 45.1 Appraisal QR for every agent and agency · 45.2 open-home sign-in that syncs to the listing ·
45.3 voice notes at open homes · 45.4 checks and the website. Sprint 47 then adds bookable slots and the owner's
calendar, the likelihood-to-buy score, the Buyer leads dashboard and reports, and the seller privacy switch.

What already exists (code check): a sign-in QR per listing (scan, check in, consent, CRM contact), host kiosk and
host entry, bookings with capacity, hot/warm/cold and notes per attendee, same-day follow-up and feedback; a free price
estimate and "book an appraisal" with agency routing; QR rendering on print templates; voice notes typed out in
Sydney (Ask Soldly).

## What the leaders do

| Who | Strength | Weakness |
| --- | --- | --- |
| Rex, VaultRE, AgentBox open-home apps; OpenHome.Pro, Inspect Real Estate | Sign-in on a tablet or by QR, contacts into the CRM | One shared sign-in per open: no credit to the agent who met the buyer; attendees are contacts, not enquiries on the listing; notes typed at the door, so often skipped |
| Mantis | Private-sale listings and seller tools | No agent appraisal QR or open-home capture of note |
| Generic QR tools (Linktree, business-card QRs) | Easy | No tracking of which sign or flyer brought the appraisal, no estimate, no booking |

## 45.1 Appraisal QR

- Every agent and every agency gets an **Appraisal QR** (Agent/Agency → Marketing → Appraisal QR), and can make more
  for each place they use it: "Sold sign 12 Ocean Pde", "Letterbox drop Manly", "Business card".
- Scanning opens a short mobile page in the agency's branding: "Thinking of selling? Get a free appraisal from Wes".
  The owner enters the address and gets the instant price estimate, then books an appraisal or asks for a call.
- The lead goes to that agent (or, for an agency QR, through the agency's existing appraisal routing), tagged with the
  QR's place, so the agency sees which sign or flyer works: scans, appraisal requests and listings won per QR.
- Download as PNG, SVG or print-ready PDF; already placed on window cards, signboards and flyers.

## 45.2 Open-home sign-in that syncs to the listing

- **Every person who checks in becomes an enquiry on the listing**, marked "Open inspection attendee" or "Private
  inspection attendee", visible to HQ, the agency and the agent (repeat visits update the same enquiry).
- **Credit to the agent who met them**: each agent at an open has their own sign-in link and QR for that open, or uses
  the kiosk or types the person in; several agents can register people at the same open. Which agent is always kept.
- The existing consent, CRM contact, same-day follow-up and feedback stay as they are.
- Attendee enquiries count as already answered (the agent met them), so they don't sit in "not replied".
- Agents helping at an open that isn't their listing see it under "Helping at today's opens" (the agency's opens
  that day, and any they host) to get their own QR, and can add notes to the people they signed in.

## 45.3 Voice notes at open homes

- In the attendee list on their phone, the agent taps a person and records 10–60 seconds ("liked the backyard,
  worried about the price"). It is typed out in Sydney and the audio deleted.
- AI suggests hot / warm / cold and short tags (price, backyard, layout, location, finance) from the note; the agent
  confirms. Notes and tags go on the attendee and their enquiry, credited to the agent.
- Recorded with no signal? It is kept on the page and sent when the phone is back online (keep the page open).
- Typed notes and tag buttons work the same way, for people who'd rather not speak.
- Sellers never see these notes unless the seller privacy switch in Sprint 47 allows it.

## 45.4 Checks and the website

- Tests for QR placements and attribution, attendee enquiries and agent credit (several agents at one open), voice
  notes (fake transcriber and AI), offline retry in the browser.
- FeatureCatalogue: Appraisal QR; open-home attendees as enquiries with agent credit; voice notes at open homes.

## Decisions needed from the owner

1. Appraisal QR leads from an agency QR follow the agency's appraisal routing (recommended), or always go to the
   principal?
2. Voice notes up to 60 seconds (recommended) and AI tags on, confirmed by the agent?
3. Agent sign-in links per open: shown automatically to every agent of the agency on the day (recommended)?

Timing: 18–19 Dec go-live (Real Estate Geelong): 45.1 is new pages only; 45.2 changes check-in, so it merges after
19 Dec unless the owner says otherwise.
