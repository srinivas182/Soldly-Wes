# Sprint 15: HQ revenue and analytics, phone apps, and agency-run packages

Status: complete (16 Dec 2026). Approved by the owner (Srini, 16 Dec 2026): "Complete sprint 15 items in sequence", with 15C added the same
day ("fix this gap as well; HQ no need to set any min prices, it's up to agencies to create and manage their
packages; it should be easier for agencies to manage their own business"). Built in order 15A, 15B, 15C. Nothing is
merged on 18–19 Dec (Real Estate Geelong go-live).
15A.1 built: `platform_metrics` (one row per Sydney day), `PlatformMetrics`, `soldly:metrics:snapshot` at 00:20 Sydney
(yesterday plus today's "now" figures; the first run fills 12 months of history, "now" figures left empty there).
AI credit packs are counted from the paid subscription invoices they sit on and taken out of the subscription figure.
15A.2 built: Admin → Revenue and growth (`/admin/revenue`, super admins; linked from Platform overview): 3, 6 or 12 months; net
revenue columns; a month-by-month table (plans, packages, websites, AI packs, refunds without GST, net, MRR, new
agencies, agents and sellers, trial conversion, churn, listed, sold, enquiries, offers); plans, packages and states;
CSV of each (formula-safe). Months before the nightly snapshot show "–" for MRR and active people.
15A.3 built: on the same page, the marketplace (homes sold, median days from listed to sold, enquiries per home listed,
offers per sale), the ten agencies with most homes listed (sold, and what they paid Soldly without GST; CSV), and the
monthly summary email (`soldly:metrics:monthly-summary`, 07:30 Sydney on the 1st, to super admins: last month against
the month before, "not recorded" rather than a guess) with an on/off switch (audited).
15B.1 built: `mobile/` (Capacitor 9): opens `<site>/dashboard` (each person's own home after sign-in), only the site
and its sub-domains open inside the app, an offline page with Try again, brand green splash, app id, name and site
from build variables. The app adds `SoldlyApp/1` to the user agent; `App\Support\NativeApp` reads it and every page
gets `nativeApp` ('ios', 'android' or null). GitHub Actions → Phone apps builds a test APK on every change, the
signed Play Store bundle when the signing secrets are set, and an iPhone simulator build on request (Mac runner).
The native projects are generated in the workflow (`npx cap add`), so nothing native is hand-edited.
15B.2 built: `device_tokens`, `users.push_preferences`; the bell (14.7) passes each new item to `PhonePush`, which
queues `SendPhonePush` for enquiries and leads, inspections, offers and messages (17 notification types mapped) when
the kind is on, the person has a phone and FCM is set up (`FCM_SERVICE_ACCOUNT`); 9pm–7am Sydney waits until 7am
except offers. `FcmClient` signs in with the service account (JWT, token cached 50 min) and uses FCM HTTP v1;
phones Firebase says are gone are forgotten. The app asks once after sign-in, sends its token (`POST /app/devices`,
only from the app; a phone moves to whoever signs in on it), opens the notification's page on tap (site paths only).
Signing out forgets that phone. Settings → Phone notifications: kinds on/off and "Stop notifications" per phone.
15B.3 built: `PurchasesOnTheWebsite` (web middleware): inside the app, the 13 purchase routes (seller checkout,
package credits, plan checkout and changes, SRE feed, AI credit top-ups, template library, website add-ons and change
requests, letterbox drops, SRE orders and payments, network joining) go back to the page with a note and no link; the
website is unchanged. `AppLinks` serves `/.well-known/assetlinks.json` and `/.well-known/apple-app-site-association`
(also at the root) from the app id, Android signing fingerprints and Apple Team ID (settings, or .env until 15B.4),
404 until set; payment and API paths stay out of the app. The Android build adds a verified App Links filter; the app
opens tapped site links (and agency sub-domains) on the right page. iPhone camera and photo wording is set in the
build. Account deletion was already in Settings → Profile.
15B.4 built: Admin → Phone apps (`/admin/phone-apps`, super admins, linked from Platform overview): set-up checks (app
id, Android links, iPhone links, Firebase), phones with notifications by platform, the ids form (app id, Android
SHA-256 fingerprints, Apple Team ID; validated, audited), owner steps, and the store listing kit (name, subtitle,
description, keywords, category, support and privacy addresses, reviewer notes, privacy answers for both stores,
screenshots to take). Keys and signing files are never entered here.
15C.1 built: HQ's minimum package price is gone: `PackageRules` keeps only where packages publish; the price check,
the "below minimum" flags and email (`PackagesBelowMinimum`), the Admin → Pricing card and its route are removed.
Agencies price any package as they like; the form says "You set the price". Existing packages are unchanged.
15C.2 built: `seller_packages.service_level` (diy, assisted, full; agencies' existing packages "assisted" with no jobs,
Soldly's own "diy") and `agent_jobs`; `PackageServices` (9 jobs, fixed order; full = all, diy = none). The agency's
package form asks "Who does the work" and, for agent-assisted, which jobs; the list shows the level and job count.
Sellers read the jobs on every package card through `PackageIncludes` ("Your agent hosts the open homes"); an
agency's "You sell it" package says "You run the inspections and talk to buyers; we list and market your home".
15C.3 built: `InspectionSlots::sellerManages` — a listing's own setting still wins; otherwise, when its package has
the agent hosting open homes or private inspections, the agency runs the times (then the agency default). When the
package has the agent negotiating, `OfferAlerts` also tells the listing's lead agent about every offer (the seller
still hears). Listing Studio (agency area, which opens private-sale listings) shows the package's jobs as a checklist
(`listings.package_jobs_done`, `PUT listings/{listing}/package-jobs`; only the package's jobs can be ticked).
15C.4 built: agency packages can carry a success fee (none, a set amount, or a percentage of the sale price with an
optional cap; GST included), shown on the card ("Plus 1.5% of the sale price when your home sells (up to $10,000)").
The seller ticks "I agree to the success fee" before paying (checked on the server too). When the listing is sold
(outbox: status change or the sale price saved), `SuccessFees` raises one `success_fee` order on the agency's own
Stripe account (percentages wait for the sale price), and emails the seller; the seller pays from the order page
(`POST /seller/orders/{order}/pay`, a website purchase, not in the app). Agency → Payments lists success fees with
Waive (audited).
15C.5 built: the package form is in numbered steps (name and price, who does the work, success fee, where it's
published, anything else) with a live preview beside it, worked out by the server (`POST /agency/packages/preview`,
nothing saved), so it shows exactly the lines sellers get. Three ready-made starters (one per service level) and
Duplicate add hidden packages to check first; Move up and Move down save the order (keyboard-friendly, instead of
drag); each package shows what sold this month. Typed lines are optional now that jobs and settings write lines.

Sprint 15 was planned after Wes's beta review (mobile apps, super admin analytics and revenue) and skipped when work
moved to Sprint 16. Trust and safety, also once listed for 15, was built in Sprints 16–17 (Admin → Trust).

## What already exists (code check, 16 Dec)

- Admin → Platform overview: MRR, paying and trialling agencies, trial conversion (90 days), churn (30 days),
  revenue collected this month (subscriptions, seller packages), refunds, and what needs attention.
- Admin → Public site funnel, Payments report (48.4), SRE statement, AI credit report (39.4), partner statements.
- Nothing shows a trend: every figure is "this month" or "now". MRR has no history (it is worked out from today's
  subscriptions). No growth view (sign-ups, active agencies and agents, sellers), no marketplace view (listings, days
  to sell, enquiries, offers), no revenue by plan or package, nothing by state, no export.
- Phones: the site is mobile-first and works as a Home Screen web app with web push, but push is only used for two
  buyer alerts; agents get emails. There is no app in the App Store or Google Play.
- Packages: agencies create and edit their own seller packages and add-ons (Packages page), copy HQ's, set channels,
  SRE, phone line, photo enhancements, refund policy and promo codes, and switch private selling on. HQ sets a
  minimum price ($695) for packages that reach the big portals; packages below it are flagged and agencies emailed.
  A package can't say what the agency does for the seller (hosts opens, negotiates, prepares the contract), and
  there is no success fee on sale.

## What the leaders do

| Who | Strength | Weakness |
| --- | --- | --- |
| Mantis | Agencies set their own private-sale prices and options; marketing packages with mandatory items and upgrades in proposals; Mantis Sales and Mantis PM apps on iOS and Android | Apps are a view of the CRM; private-sale packages are price lists, not service levels; no HQ revenue view for its private-sale customers |
| Rex (Pocket by Rex) | Full CRM app: buyer matching, open-home check-in, feedback and follow-up, contracts; live dashboards and custom reports | Many admin actions only on desktop; reporting is per agency, priced separately |
| VaultRE, AgentBox | Mobile apps for contacts, appointments and open homes; agency reports | Separate app logins; no push for portal enquiries in real time on every plan |
| realestate.com.au (Ignite), Domain | Agent apps with listing performance and enquiry push | Only for their own portal's data |
| Buymyplace, SaleByHomeOwner | Fixed packages, some with "agent help" add-ons (photos, contract) | One company's packages; no agency can sell its own; no service levels |
| Purplebricks (UK/AU model) | One package with add-ons, a local agent who hosts viewings and negotiates | Fixed by the company; fee due whether or not it sells, or a success fee only on some plans |

## 15A HQ revenue and analytics

**15A.1 Daily snapshot.** A `platform_metrics` table, one row per day, written at 00:20 Sydney by
`soldly:metrics:snapshot`: MRR, paying and trialling agencies, agents, active agencies and agents (signed in within 30
days), sellers, live listings, and that day's sign-ups, listings, sales, enquiries, offers and revenue by stream.
On first run it fills the past 12 months from records that carry dates (orders, refunds, sign-ups, listings, enquiries,
offers); MRR and active counts start from the first snapshot (marked "from 17 Dec" on the page, never guessed).

**15A.2 Revenue and growth page** (Admin → Revenue and growth, super admin):
- 12-month revenue by stream, ex GST: agency subscriptions, seller packages, website work, AI credit packs; refunds;
  net. MRR trend. Revenue by plan (Starter, Pro, Network) and by package; by state.
- Growth: new agencies, agents and sellers per month; active agencies and agents; trial conversion and churn per month.
- Choose 3, 6 or 12 months; CSV download of every table (formula-safe).
**15A.3 Marketplace and summary**: listings added, live, sold and withdrawn per month; median days to sell; enquiries
and offers per listing; the top 10 agencies by listings, sales and revenue. A monthly summary email to super admins on
the 1st (last month against the month before), with a switch in Admin.

Additions over the leaders: one HQ view across subscriptions, private sellers and add-ons; true history from a daily
snapshot rather than "now" figures; downloads; nothing estimated.

## 15B Phone apps (iOS and Android)

**Approach: one app shell (Capacitor) around the live site, with native features**, rather than a separate React
Native app. Recommended because every feature built so far works in the app on day one, one codebase stays the
source of truth, and the app updates when the site deploys. Apple rejects plain website wrappers (guideline 4.2), so
the app adds native push, camera, deep links and offline pages.

- **15B.1 App shell.** `mobile/` (Capacitor 7): app name and icons from the brand, splash, opens the agent or seller
  home after sign-in, offline page, links to other sites open in the browser. Signed builds for Google Play (Android
  App Bundle) in CI; iOS project ready for Xcode on a Mac (Apple builds need a Mac). The app id and team ids come from
  settings.
- **15B.2 Native push.** `device_tokens` table; the app registers with Firebase Cloud Messaging (FCM sends to both
  iPhone and Android); a `NativePushChannel` sends with FCM's HTTP v1 API (service account JSON in the server .env,
  encrypted at rest; off until set). Agents get push for: new enquiry, inspection booked or cancelled, offer
  received or updated, message received, seller changed inspection times; sellers for: enquiry, offer, booking.
  Each person chooses which in Settings → Notifications; quiet hours 9pm–7am Sydney (held until morning, except
  offers). Web push keeps working in browsers.
- **15B.3 Deep links and app rules.** `/.well-known/assetlinks.json` and `/.well-known/apple-app-site-association`
  served from settings, so email links open in the app. In the app, nothing is bought: package, plan and credit
  purchases show "Manage this on the website" with a link that opens the browser (Apple and Google rules for apps
  that sell outside the store; revisit when the Australian Epic orders take effect). Account deletion already exists in
  Settings (Apple requirement). Camera and photo library permission text for listing photos.
- **15B.4 Store listing kit.** Admin → Phone apps: status, the ids and keys needed (Apple Developer team, App Store
  Connect app, Google Play app, Firebase project), privacy answers for both stores, and screenshots list. Submitting
  needs Wes's Apple ($149 AUD a year) and Google ($25 once) developer accounts: the owner's step.

Additions over the leaders: the whole platform in the app (not a cut-down CRM); push for every portal and SRE enquiry
in real time; one app for agents, principals and private sellers, each seeing their own home.

## 15C Agencies run their own packages

- **15C.1 No HQ minimum.** HQ's minimum package price is removed (setting, price check, flag, "below minimum" email
  and the Admin → Pricing card). Agencies set any price. Existing packages stay as they are.
- **15C.2 Service levels.** Each package says who does the work: **You sell it** (the agency lists and markets, the
  seller runs inspections and talks to buyers), **Agent-assisted** (the seller picks which jobs the agent does), or
  **Agent sells it** (the agent does everything). Jobs to tick: price appraisal, professional photos, write the ad,
  host open homes, host private inspections, follow up buyers, negotiate offers, prepare the contract, attend to
  settlement. The seller sees the jobs as plain lines on the package card ("Your agent hosts the open homes").
- **15C.3 The listing follows the package.** If the agent hosts inspections, the agency manages inspection times (the
  Sprint 47 seller-times switch is set from the package); if the agent negotiates, offers go to the agent first and the
  seller is copied; the agent sees the package's jobs as a checklist on the listing.
- **15C.4 Success fee (optional).** A package can add a fee on sale: a fixed amount or a percentage of the sale price,
  with an optional cap, shown on the package card and in the checkout terms the seller accepts. When the listing is
  marked sold, the seller is sent an invoice payable to the agency's Stripe account (or pay at settlement, Sprint 48),
  and the agency sees it on Payments.
- **15C.5 Easier to run.** A step-by-step package builder (who does the work → jobs → price and success fee →
  portals → preview exactly as sellers see it), three ready-made starters (one per service level) to copy and change,
  duplicate, drag to reorder, and per-package sales this month on the Packages page.

Additions over the leaders: agencies, not the platform, decide price and service; service levels that change how the
listing runs, not just a description; success fees collected through the same Stripe account.

## Decisions taken with the recommended defaults

1. Capacitor app shell, not React Native (above). 2. FCM for both platforms. 3. No in-app purchases; purchases on the
website. 4. Monthly HQ summary email on by default. 5. Success fee invoiced when sold, payable by card or at settlement;
the agency can waive it. 6. Existing packages default to "Agent-assisted" with no jobs ticked, so nothing changes for
sellers until the agency edits them.

## Order

15A.1 → 15A.2 → 15A.3 → 15B.1 → 15B.2 → 15B.3 → 15B.4 → 15C.1 → 15C.2 → 15C.3 → 15C.4 → 15C.5, each its own branch and
PR, green in CI and merged before the next. Owner steps: Firebase project, Apple and Google developer accounts, app
signing keys (in the server .env or CI secrets, never in chat).

## Verification

| Item | Code | Tests |
| --- | --- | --- |
| 15A.1 Daily snapshot, 12-month history, no guessed "now" figures | `PlatformMetrics`, `soldly:metrics:snapshot` | `PlatformMetricsTest` |
| 15A.2 Revenue and growth page, CSV | `RevenueReport`, `Admin\RevenueController`, `admin/revenue.tsx` | `RevenueReportTest`, `revenue.test.tsx` |
| 15A.3 Marketplace, top agencies, monthly email with switch | `RevenueReport::marketplace/topAgencies`, `MonthlySummary` | `MarketplaceAndSummaryTest` |
| 15B.1 App shell, app detection, Android build in CI | `mobile/`, `NativeApp`, `.github/workflows/mobile.yml` | `NativeAppTest`; Phone apps workflow (Android build passes) |
| 15B.2 Phone notifications (FCM), quiet hours, settings | `PhonePush`, `FcmClient`, `SendPhonePush`, `PhoneNotificationsController` | `PhonePushTest`, `native-push.test.ts`, `notifications.test.tsx` |
| 15B.3 No purchases in the app; links open the app | `PurchasesOnTheWebsite`, `AppLinks`, `scripts/android-app-links.mjs` | `AppRulesTest`, `native-push.test.ts` |
| 15B.4 Admin → Phone apps | `Admin\PhoneAppsController`, `admin/phone-apps.tsx` | `PhoneAppsAdminTest`, `phone-apps.test.tsx` |
| 15C.1 No HQ minimum | `PackageRules`, agency and admin pages | `PrivateSellingSwitchTest`, `agency-billing.test.tsx` |
| 15C.2 Service levels and jobs on cards | `PackageServices`, `PackageIncludes` | `PackageServiceLevelsTest`, `packages-service-level.test.tsx` |
| 15C.3 Listing follows the package | `InspectionSlots`, `OfferAlerts`, `PackageJobs` | `PackageFollowsListingTest`, `package-jobs.test.tsx` |
| 15C.4 Success fee | `SuccessFees`, `SuccessFeeConsumer`, seller and agency pages | `SuccessFeeTest`, `success-fee.test.tsx` |
| 15C.5 Builder, preview, starters, duplicate, order, sales | `PackageController`, `PackageStarters`, `packages.tsx` | `EasierPackagesTest`, `packages-easier.test.tsx` |

Website (FeatureCatalogue): agency lines for service levels, own prices and success fees, and the package builder;
a seller line for knowing who does what. The phone apps are not on the website until they are in the App Store and
Google Play (owner steps: Apple and Google developer accounts, Firebase, signing key; listed on Admin → Phone apps).

Not in this sprint: in-app purchases (store rules; revisit when the Australian Epic orders take effect); agents opening
private-sale listings in their own Listing Studio (the agency's team does, as before); drag-and-drop ordering (Move
up and Move down instead, for keyboard and screen-reader users).
