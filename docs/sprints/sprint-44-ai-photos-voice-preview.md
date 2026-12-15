# Sprint 44: AI photo enhancement, speak-or-type listing text, and a buyer-view preview

Status: approved by the owner on 15 Dec 2026 with the proposed defaults.

Sub-sprints: 44.1 AI photo enhancement with honest labels · 44.2 speak or type the listing, with an AI version ·
44.3 see it as buyers will, before submitting · 44.4 checks and the website.

What already exists (code check, 15 Dec): photos carry a "digitally altered" flag that the public listing shows; the
photo coach labels rooms and privacy problems; the AI writer drafts from facts the seller confirms; voice notes are
transcribed by Amazon Transcribe in Sydney and the audio deleted; listing checks and approvals run before publishing.

## What the leaders do

| Who | Strength | Weakness |
| --- | --- | --- |
| Mantis, Rex, VaultRE, AgentBox | Photos and copy managed in the listing | Enhancement is left to the photographer or an outside editor; no help for private sellers' phone photos |
| Autoenhance, Imagen, BoxBrownie (editing services) | Good automatic lighting, perspective and sky edits | Outside the listing tool; disclosure of altered photos is the agent's problem |
| realestate.com.au / Domain | Listing preview in their own upload tools | Preview only of their own site; nothing checks wording or altered photos before going live |
| AI writers in CRMs | Fast drafts | Often invent features ("stunning ocean views") the home doesn't have, which is a misleading-advertising risk |

Rules we design to: Australian Consumer Law (misleading or deceptive conduct), state fair-trading rules on altered
images (NSW penalties for undisclosed alterations), and REA's rule against misleading AI images.

## 44.1 AI photo enhancement with honest labels

- **Autoenhance** connected by HQ on the Integrations page (API key; Sydney storage for results).
- In the Listing Studio, "Enhance" on one photo or all: two kinds, shown plainly:
  - **Touch-ups** (brightness, colour, straight walls, privacy blur of faces and number plates): no label needed.
  - **Changes to what is there** (a clear sky in place of the real one): the photo is marked
    "Digitally altered" automatically and the label shows on the listing, the window card, brochures and the feed to
    portals that take it. The seller can't untick it on a changed photo.
- The original is always kept. A before/after slider; "Use original" undoes it.
- Cost and limits: each enhanced photo uses AI credits (proposed 4 credits, as Autoenhance charges about $0.32 a
  photo); private-seller packages include a set number (HQ sets it per package). HQ sees usage and cost.
- Runs in the background; the photo shows "Enhancing…" and updates when ready. Failures leave the original untouched.

## 44.2 Speak or type the listing, with an AI version

- "Tell us about your home": type, or press and talk for up to 3 minutes (phone or computer). Audio goes to Amazon
  Transcribe in Sydney and is deleted once typed out, as voice notes already are.
- The AI turns the seller's or agent's own words plus the confirmed facts into a headline and description. It shows
  **"Your words"** and **"AI version"** side by side; keep either, or edit and mix.
- The AI only uses what was said or confirmed. Claims it can't support (views, distances, "renovated", price
  guidance outside the state's rules) are flagged for the person to confirm or remove, using the existing wording and
  price checks.
- Uses the listing's AI requests as today (no extra charge for agents on plans with Ask Soldly credits: 1 credit).

## 44.3 See it as buyers will, before submitting

- **Preview** button in the Studio and a final preview step before "Submit for review" or "Publish": the real public
  page on a phone frame and a desktop frame, plus how the card looks in search results and on socialrealestate.ai.
- A short checklist next to it from the existing listing checks (missing photos, no cover, wording flags, altered
  photos labelled, price rules) with "Fix" links. Draft photos are shown through short-lived private links (the public
  photo addresses only serve live listings). Buttons on the preview page don't send anything.
- **Share preview**: a private link (expires in 7 days, not indexed) so an agent can send it to the vendor, or a
  seller to a family member, before it goes live. For agency listings the vendor can approve from the link, using the
  existing approval flow.

## 44.4 Checks and the website

- Tests: enhancement jobs (fake Autoenhance), label rules, credits, originals kept; transcription and AI version
  (fake clients), claim flags; preview pages, private links expire, approvals.
- FeatureCatalogue: "AI photo enhancement, honestly labelled", "Speak your listing", "See it as buyers will".

## Owner decisions (15 Dec 2026: "continue with the defaults")

1. 4 AI credits per enhanced photo for agencies; the top Soldly seller package includes 20 enhanced photos, others
   none until HQ sets them (Admin › Pricing, per package).
2. Virtual furniture: later. Autoenhance's API offers restaging of skies, grass and similar, not furniture; 44.1
   offers touch-ups and a clear sky.
3. Vendors may approve from the share-preview link for agency listings.

Timing: no risky changes on 18–19 Dec (Real Estate Geelong go-live). 44.1 sits behind the Integrations switch, so it
stays off until HQ adds the Autoenhance key.
