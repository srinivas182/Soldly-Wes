# Sprint 26: fixes from the private seller manual

The private seller manual (v1.0) follows a new seller, Olivia Grant, from a free estimate on SoldSolo's
own storefront to a signed contract, and Kate Wilson, a seller on Northbank's storefront. Each
sub-sprint is one PR.

## 26.1 A seller can always give their street address

**Problems.**
- S-03 (high): the address lookup SoldSolo runs by default (suburbs only) found nothing for "14 Gull
  Street, Seaview"; the seller had to choose "Seaview (whole suburb)".
- S-06 (high): the street address only ever came from the estimate, and Listing Studio had no field
  for it. A seller who started from a suburb could never go live ("Add the full address").
- S-07: someone already signed in couldn't start a listing from an estimate ("Start my free draft
  listing" went to sign-up, which sent them away), and the seller checklist's "Create your listing"
  and Get Help's "start a listing" pointed nowhere (/start did not exist).

**Market leaders.** Mantis, Buymyplace and realestate.com.au's listing forms all take the address as
typed and check it, with Google or G-NAF suggestions when available. Every one lets the address be
corrected before publishing.

**What we build.**
- The suburb lookup understands "14 Gull Street, Seaview" and "2/14 Gull St Seaview": it keeps the
  street as typed (tidied) and matches the suburb.
- Listing Studio's Property step has Unit, Street number and Street name; street number and name are
  needed before going live.
- Signed-in people start a listing straight from an estimate (`/estimate/{id}/start`). "Create your
  listing" and "start a listing" go to the free estimate.

**Tests.** `SellerAddressTest`, `SellerStartTest`.

## 26.2 Paying, the profile and plain words

**Problems.**
- S-08 (high): paying for a package sent the listing straight to approval, even when details were
  still missing, and then locked it ("waiting for approval, so it cannot be changed"). The thank-you
  page still told the seller to "finish your listing" and "submit it", which they no longer could.
- S-10 (medium): the seller checklist says "Add your phone number" and links to Settings, Profile,
  which had no phone field. The step could never be done.
- S-09: once a listing was live, "Buyers for this home" still said matching buyers "are told when it
  lists".
- S-04: the sign-in side panel said "Results come only from real, settled sales", which means
  nothing on a sign-in page and cannot be true for a new seller.
- S-05: the email-confirmation and password-reset emails were the framework's defaults ("Hello!",
  "Verify Email Address", "Regards").
- S-12: an enquiry from a private seller's listing page was labelled "Agency storefront" in the
  seller's inbox.

**Market leaders.** Mantis and Buymyplace take payment at the end of the listing form and then queue
the listing for checking; neither lets a seller pay for an incomplete listing and get stuck. Both
say plainly what happens next on the receipt page. realestate.com.au and Domain keep a mobile
number on the profile for enquiries. Their account emails are branded and short.

**What we build.**
- Paying moves a listing to approval only when every required detail is in. Otherwise it stays a
  draft with its package, and the Listing Studio's Review step shows "Submit for approval".
- The thank-you page says what really happens next: "with a licensed agent to check" when it went
  to approval, or "still to add: …" and a "Finish your listing" button when it did not.
- The package page says, before paying, that a finished listing goes straight to approval.
- Settings, Profile has an optional mobile number (Australian numbers, checked and tidied), which
  completes the checklist step.
- "Buyers for this home" on a live listing says new matching buyers are told as they sign up.
- The sign-in side panel says "Private sale, made professional. Built and hosted in Australia."
- SoldSolo's own wording for the email-confirmation and password-reset emails.
- The enquiry source "Agency storefront" becomes "Storefront website".

**Tests.** `SellerPaymentSubmitTest`, `ProfilePhoneTest`, `AccountEmailsTest`, vitest for the order
page and demand summary.

## 26.3 Buyers' questions, offers and the sale, in accurate words

**Problems.**
- S-11 (high): a buyer asked two things the listing doesn't say (is the solar owned, how old is the
  roof) and asked to come to the open home. The AI assistant answered only the open home, and the
  conversation went to "Waiting on the buyer". The seller was never told, and "To do today" said
  "All done for now".
- S-16 (medium): once an offer was accepted, the seller's Legal and documents page, the buyer's offer
  page and the buyer's dashboard said "Under contract", although nothing is signed and the offers
  page rightly says "Nothing is binding until a contract is signed".
- S-13: sending the offer code too often showed the framework's full-page "429 | TOO MANY REQUESTS".
- S-14: the offers room summary lower-cased the whole condition, so "Commonwealth Bank" became
  "commonwealth bank".
- S-15: the buyer's own offer page said "Countered: waiting for the buyer", the seller's wording.
- S-17: the sale advice showed the buyer's mobile as "+61412555019".

**Market leaders.** Mantis's and Domain's enquiry assistants pass anything they cannot answer to the
agent and keep the enquiry in the agent's "to answer" list; partial answers are flagged. Rex and
VaultRE separate "offer accepted" from "under contract" (exchanged or signed). Every leader shows
Australian mobiles as 04xx xxx xxx.

**What we build.**
- The assistant answers what the listing covers and lists anything else as "unanswered". It then tells
  the buyer the rest has gone to the seller, puts the conversation back in "Needs a reply" with the
  questions still to answer, and tells the seller. The demo assistant does the same, sentence by
  sentence.
- A sale reads "Offer accepted, contract not signed yet" until the contract is signed, and in NSW and
  the ACT "Contract signed, not exchanged yet" until exchange; then "Under contract".
- A rate limit shows a plain notice: "Too many tries in a short time. Please wait a few minutes, then
  try again."
- The summary keeps names as written ("subject to finance (21 days, Commonwealth Bank)").
- Buyers see "Sent: waiting for the seller" and "The seller has countered: your answer is needed".
- Mobiles in the sale advice read "0412 555 019".

**Tests.** `BuyerAssistantTest` (partial answers, demo assistant), `SellerOfferWordsTest`, updated
sale-status tests, vitest `too-many-tries`.

## 26.4 Changing a live listing, dates and the coach

**Problems.**
- S-02 (high): once a private seller's listing was live, the Listing Studio was locked: "Your listing
  is live. To change it, contact the team that approved it", with no way to do so. A seller could not
  fix a typo, add photos or change the price guide.
- S-19 (medium): a finance condition of 21 days from Saturday 12 December was due on Saturday
  2 January. Standard contracts in every state move a date that falls on a weekend or public holiday
  to the next business day.
- S-21: the price and speed coach told a seller under offer to "hold steady ... keep answering
  enquiries", and its chart showed empty weeks from before the home was listed.
- S-20: "You had 1 enquiries last week."
- S-22: on My sale, "Need a hand? Local agents can help ..." linked to "Browse homes for sale" (the
  buyer area) instead of Get Help.
- S-01: in the demo, Kate (a seller on Northbank's storefront) had no receipt to show.

**Market leaders.** Mantis, Buymyplace and Forsalebyowner let sellers edit a live listing at any time;
realestate.com.au and Domain pick up the change within minutes. Mantis keeps the address as approved.
Agents' CRMs (Rex, VaultRE) work dates to business days and say so.

**What we build.**
- Sellers edit their live (for sale or under offer) listings: price guide, text, photos and features.
  The address and property type stay as approved and show "Fixed once your listing is live". New
  text must pass the same contact-details and wording checks as at approval, or nothing is saved and
  the seller is told what to change. A withdrawn listing can be finished and submitted again. A sold
  listing stays locked and says why.
- Condition due dates that fall on a weekend or public holiday move to the next business day.
- The coach has an "Under offer" recommendation (follow it to settlement, keep in touch with other
  buyers) and shows only the weeks a home has been on the market. "1 enquiry", "1 view".
- My sale's "Need a hand?" links to "Get help from an agent".
- The demo world gives Kate a paid Plus package with its tax invoice.

**Tests.** `SellerLiveEditTest`, `SaleTrackerTest` (weekend), `PriceCoachTest` (trend, plural, under
offer), vitest for the studio.

## 26.5 Two small wording fixes from the final run

**Problems.**
- S-23: a locked Listing Studio (waiting for approval) still said "Changes save as you go".
- S-24: the assistant's note read "Still to answer: Is the solar system owned outright?; How old is
  the roof?." with doubled punctuation.
- S-25: SoldSolo Homes' footer ran "My rental application" on from the partner-agency notice, as if
  it were part of it.

**Market leaders.** Not applicable: these are wording fixes.

**What we build.** A locked studio's heading says "Your listing." The note lists the questions as
written: "Still to answer: Is the solar system owned outright? How old is the roof?" The footer puts
"Renting? My rental application" on its own line.

**Tests.** `BuyerAssistantTest`, vitest for the studio.
