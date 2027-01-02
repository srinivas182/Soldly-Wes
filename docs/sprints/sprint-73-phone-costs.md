# Sprint 73: private numbers for less (Twilio and Plivo, shared number, texts in the inbox)

Asked by Wes, 2 January 2027: a private listing's number costs about US$17 a month on Twilio, which would price
Soldly out of the private-sale market. PropertyNow (as Wes describes it) advertises one number with a property code.
Owner decision (Srini, 2 Jan): build both Twilio and Plivo, test both, and Wes decides which one is on.

## 1. Why it costs about $17 now

Each private listing rents its own Australian mobile number (Twilio US$8.25 a month). A buyer's call is two legs:
received (US$0.01/min) and put through to the seller's mobile (US$0.075/min). Each buyer text is received
(US$0.0075) and sent on to the seller (US$0.0515). At the package limit (60 minutes, 100 texts): about US$17-19.

## 2. What the market does

| | Number shown to buyers | Texts | Where it falls short |
|---|---|---|---|
| PropertyNow (as Wes describes it) | One 1300 number and a 4-digit property code | Not over the 1300 number | A 1300 number cannot take texts; 1300 calls are not included on every mobile plan (ACMA); a code every call |
| Soldly today | The listing's own 04 mobile number | Forwarded to the seller's phone | A number per listing (US$8.25) and two text charges per buyer text |

## 3. What we build (parity plus fixes)

- One shared **04** mobile number for all private listings, with a 4-digit code per listing, for calls **and texts**
  (PropertyNow's model, but an 04 number: it takes texts, and calls to it are in every mobile plan).
- A buyer who has called or texted a listing before goes straight through: no code again (fixes the code every call).
- Buyer texts go to the seller's Soldly inbox and the seller is told by email and in the app (free); the seller
  replies from the inbox and we pay for that one text. Seller's choice: also forward texts to my phone.
- The listing's own 04 number stays, as a paid upgrade for sellers who want no code.
- Two providers behind one choice in HQ > Integrations > Private numbers: Twilio and Plivo, each with its own Test.
  New numbers and the shared number use the chosen provider; numbers already set up stay on their provider.

## 4. Cost per listing afterwards (US$ list prices, 2 Jan 2027)

| | Twilio | Plivo |
|---|---|---|
| Call in / put through to the seller | 0.0100 / 0.0750 per min | 0.0075 / 0.0730 per min |
| Text in / out | 0.0075 / 0.0515 | 0.0030 / 0.0451 |
| Typical month (20 min, 20 texts in, 10 replies) | about 2.37 | about 2.12 |
| Package limit (60 min, 100 texts in, 50 replies) | about 8.43 | about 7.39 |
| The shared number (whole platform) | 8.25 a month | 5.00 a month |
| Own-number upgrade, per listing | 8.25 a month | 5.00 a month |

## 5. Sub-sprints

- **73.1 Providers.** `PhoneProvider` (Twilio, Plivo): buy and release a number, send a text, check a webhook's
  signature (Twilio HMAC-SHA1; Plivo V3: URL "." sorted fields "." nonce, HMAC-SHA256, several signatures allowed),
  read a call's length. Call instructions in either dialect (TwiML, Plivo XML: Speak, GetDigits, GetInput, Dial with
  confirmSound/confirmKey for "press 1"). Plivo webhooks at /webhooks/plivo/voice... and /webhooks/plivo/messages.
  HQ > Integrations > Private numbers: provider, the shared number of each, Plivo keys and application; Test checks
  every provider that has keys (account, shared number, where its calls and texts go). Each line records its provider.
- **73.2 Shared number with a code, for calls and texts.** Texts to the shared number: "4821 Is it still for sale?";
  without a code, the buyer's last listing on that number, else a reply asking for the code. Buyer texts to the
  inbox; forward to the phone only if the seller turns it on. Inbox replies go from the listing's number. Returning
  callers skip the code. Costs per provider in HQ.
- **73.3 Own number as a paid upgrade.** Add-on "Own phone number" in Admin > Pricing; new private listings get the
  shared number unless the add-on is bought. Live test on soldsolo.com.au, and a short PDF for Wes with both
  providers' results and costs so he can choose.

## 6. Tests to run with real accounts (Wes or Srini enters the keys)

Twilio and Plivo each: Test in HQ; call the shared number, key the code, the seller presses 1; call again (no code);
text with the code; reply from the inbox; buy and release an own number. Plivo's call length comes from its call
record (DialStatus has no duration).

## 7. Built

**73.1.** `PhoneProvider` with `TwilioProvider` and `PlivoProvider`; `PhoneProviders` picks the chosen one for new
numbers and each line's own (`listing_phone_lines.provider`, Twilio for every line before). `PlivoClient`: search,
buy (linked to the application), release, send, call record, V3 and V2 signatures. `Twiml` writes either dialect;
`voice.dialect` middleware sets it per webhook; links to the next step of a call go back to the same provider. Plivo
webhooks: `/webhooks/plivo/voice` (incoming, code, turn, whisper, after, status) and `/webhooks/plivo/messages`.
Seller's minutes on Plivo come from the seller's leg's call record. HQ > Integrations > Private numbers: provider,
both shared numbers, Plivo keys, application and compliance ID; Test checks every provider with keys. The demo lets
HQ's Test read Plivo's account (GET only). HQ's costs use each line's provider's prices. Agencies' AI lines and
agents' own numbers stay on Twilio. Tests: PlivoProviderTest (6), IntegrationsTest (private numbers).

**73.2.** Texts to a provider's shared number: "4821 ..." (also "4821: ...") goes to that listing; without a code, the
listing this buyer last called or texted on that number in the last 60 days (`phone_line_buyers`); the seller's own
text goes to their listing's last buyer; anyone else is asked once a day to start with the code. Returning callers
skip the code on the shared number. Buyer texts go to the seller's inbox (email and app notice) and to their mobile
only if they tick "Also send buyer texts to my mobile" (`forward_texts`, off by default). Inbox replies go from the
listing's number at its provider. Texts in and out are counted apart for HQ's cost. The listing page's "Text" button
fills in the code. A seller over their monthly texts is told whether or not texts go to their mobile. Website line
(sprint 71) updated. Tests: SharedNumberTest (6); PrivateNumberTest and PlivoProviderTest updated.

**73.3.** Every private listing gets its provider's shared number with a code; nothing is bought. Add-on "Your own
phone number" (`own-number`, HQ's, A$29 until sold as a starting price; HQ changes it in Plans and pricing): bought
before going live, the listing starts with its own number; bought later, the line moves to a new number of its own
(the seller is emailed the number; buyers who used the shared number with the code still reach it). The seller's
panel and checkout offer it only while the listing has no number of its own; checkout refuses it after. The demo's
shared number is one of ACMA's fictional mobile numbers. Not a template for agencies' storefronts. Website line
(sprint 71) says "Add a number of your own". Tests: OwnNumberTest (4); PrivateNumberTest, PlivoProviderTest,
SellerCheckoutTest updated; private-number.test.tsx.
