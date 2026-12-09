# Sprint 12: Brand and marketing

Status: **complete.** Approved by the owner on 9 December 2026 with all eleven recommendations; built in five sub-sprints (PRs #80 to #84), each green in CI and merged. See the completion record at the end.
Backlog entry: `docs/backlog/sprints-01-15.md`, Sprint 12 (brand kits, template marketplace,
own-domain storefronts, just-listed and just-sold campaigns). Outcome promised there: "Agency brand
on every asset, automatically."

Builds on:
- **Sprint 1:** storefronts, and own domains that already route (`storefronts.domain`,
  `StorefrontResolver`), without certificates.
- **Sprint 2:** agencies, offices, roles and plans; Stripe Connect for storefront payments.
- **Sprint 4:** marketing pieces (`MarketingAssets`: brochures in 3 layouts, social images in 4
  sizes and 4 moments, signboard artwork), the in-house PDF writer and QR encoder, the storefront
  branding editor with its contrast check, and regeneration through the outbox.
- **Sprint 6:** contacts with recorded marketing consent (`contact_consents`), STOP and unsubscribe
  handling, SMS quiet hours (`SmsRules`), outbound email through Amazon SES (Sydney).
- **Sprint 9:** buyer matching and buyer alerts.
- **Sprint 10:** the Get Help marketplace and its partners (signboards today).
- **Sprint 11:** proposals, vendor reports and the vendor page, which use the storefront's logo and
  colour "until Sprint 12"; storefront appraisal requests that become leads.

## Goal

An agency sets its brand once and every piece Soldly makes carries it: storefront, brochures,
window cards, signboards, social posts, proposals, vendor reports and emails. Its website runs on
its own domain with a certificate that renews itself. When a listing goes live or sells, a campaign
is ready across social, email and letterbox in a minute, and the leads it brings in are counted.

The aim is that an agency can drop its separate design tool, print-ordering platform and website
build.

## What the requirement needs

From the scope (sections 7 Agencies, 9 Marketing, 14 Reporting, 16 Security and privacy) and the
backlog:

1. **Brand kits:** logos, colours, fonts, tone of voice and the licensee's details in one place,
   with each agent's own details, applied to everything automatically. Groups keep offices on
   brand.
2. **Templates and the template marketplace:** more kinds of piece, a way for agencies to adjust
   templates without breaking the brand, and a library where agencies get new designs (Soldly's own
   and outside designers').
3. **Own-domain storefronts:** an agency connects its domain, Soldly checks the DNS, issues and
   renews the certificate, and sends the agency's emails from that domain.
4. **Just-listed and just-sold campaigns:** made from the listing the moment it changes, sent to
   social accounts, the agency's contacts who agreed to marketing, and letterboxes near the
   property, with results and leads counted.

## The rules this follows

- **Spam Act 2003 (email and SMS):**
  - Every commercial message needs the person's consent, express or inferred. The sender must be able
    to prove it, recording who gave consent, when and how.
  - Every message must identify the sender and how to contact them.
  - Every message needs an unsubscribe option with clear instructions, free of charge, honoured
    within 5 working days, and still working at least 30 days after the message is sent.
  - Soldly already records consent (`contact_consents`) and handles STOP and unsubscribe (Sprint 6).
    Campaigns go only to contacts with current marketing consent for that channel, and an unsubscribe
    takes effect immediately, well inside the 5 days.
- **Privacy Act (APP 7, direct marketing):** people can ask not to receive direct marketing, and
  Soldly honours that across every agency channel.
- **Advertising and the agent's identity:** each state requires agency advertising to identify the
  agency (licensee name, and in some states the licence number). The brand kit holds these
  details and every template prints them; the lawyer confirms each state's wording before launch.
- **Underquoting (NSW, VIC):** a campaign never shows a price lower than the listing's advertised
  price or price range, and VIC listings keep the estimated selling price rules from Sprint 11.4.
  Campaign prices always come from the listing, never typed in separately.
- **Sold prices and addresses:** a just-sold piece shows the price only when the sale price was
  disclosed (Sprint 4's sold flow), and the street address only when the vendor agreed. That
  agreement is recorded on the listing authority and the sale.
- **Letterbox drops:** households with "No junk mail" signs are skipped. This is the delivery
  partner's duty, written into the partner terms.
- **Meta and LinkedIn:** posting to a Facebook Page, an Instagram professional account or a LinkedIn
  company page needs each platform's app review. Paid housing ads in Meta's special ad category
  apply to advertisers in or targeting the United States, Canada and parts of Europe; Sprint 12
  posts organically and does not run paid ads (decision 8).
- **Fonts:** only fonts under the SIL Open Font Licence are bundled, so they can be embedded in PDFs
  and images.

## What the market leaders do and where they fall short

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| **Mantis** | Window cards and brochures with several layouts and templates. Posts listings to Facebook, Instagram and LinkedIn with a landing page whose enquiries come back in, and schedules posts. Email newsletters with opens, clicks and unsubscribes, included from the Basic plan. Agency websites are a one-off A$3,595 build plus A$30 a month hosting, live in about 30 days. | The website is a separate paid build. Templates are fixed choices, not the agency's own designs. No letterbox campaigns, no automatic just-sold campaign, and no count of the leads a campaign brought in. |
| **Rex** | Print marketing through a Campaigntrack add-on, and brochures and newsletters as another add-on. Rex Websites are templated sites built in about 4 weeks. Rex Reach makes 26+ ad formats for Facebook, Instagram and Google display, priced pay as you reach. | Each piece is a separate add-on or product. Websites are built by Rex's team, not set up by the agency. Paid ads only, with no organic posting or email in the same place. |
| **Campaigntrack, Realhub** | Marketing platforms used by thousands of offices: on-brand artwork for print, signs, digital and social, with suppliers connected for ordering. Campaigntrack's elastic templates cut the number of templates a brand needs by about 90%. | Another subscription beside the CRM, with listing data copied or synced in. Designs are made by the platform's studio for each brand, so changes wait on them. No lead tracking back from the campaign. |
| **Canva** | Real-estate templates and a brand kit for logos, colours and fonts. | Nothing comes from the listing: every price, photo and status change is retyped by hand. No licensee lines or state rules, no posting, email or lead tracking. |
| **Domain (Audience Boost, Social Boost), realestate.com.au (Audience Maximiser)** | Paid listings are promoted automatically on Google, Facebook and Instagram, using the portal's own audience data. | The ads send buyers to the portal, not to the agency, and cover only that portal's listing. The agency's brand and database aren't built, and just-sold prospecting for sellers isn't covered. |
| **Rex Reach, Domain Social Boost** | Paid Facebook and Instagram campaigns for listings and seller prospecting. | Ad spend on top of the subscription. Nothing reaches the agency's own contacts or the letterboxes around the sale. |

## What Soldly builds: parity plus additions

Parity items are marked **P**; items that fix a leader's weakness are marked **A**.

### 12.1 Brand kits

- **P** One brand kit per agency in "Brand and marketing":
  - logos: main, reversed (for dark backgrounds) and a square icon (SVG or PNG, checked for size);
  - colours: primary, secondary and accent, each checked for contrast. A colour too light for text
    gets a darker text shade automatically, as the storefront editor does now;
  - fonts: a heading font and a body font from a list of bundled open-licence fonts (decision 2);
  - the licensee name, licence number, ABN and office addresses, printed on every piece;
  - a disclaimer line for pieces that need one;
  - tone of voice: a few words ("warm, plain, local"), and words to avoid. AI drafts (captions,
    vendor-report notes, proposal text) follow it.
- **A** The storefront's logo and colour move into the kit with no change for the agency.
  Storefront, proposals, the vendor page and vendor reports, brochures, signboards, social images and
  every agency email then read from the kit. Changing the kit regenerates live listings' pieces
  through the outbox, as brand changes do today.
- **P** Each agent's own branding, kept in the kit's frame: headshot, title, mobile, licence number,
  a short line ("Your Seaview specialist") and an email signature. Agents edit their own; the
  principal approves headshots if the agency asks for it.
- **A** Offices and groups (Network plan): the head office sets the kit and locks the parts offices
  can't change (logo, colours, fonts, legal lines). Each office can add its own address, phone,
  hero photo and local tagline. Leaders do this only through the platform's studio.
- **A** A brand preview page shows the kit on a brochure, a social post, a signboard, an email and
  the storefront together, on phone and desktop, before saving.
- **P** Email signatures for every agent, generated from the kit, to copy into Outlook or Gmail.

### 12.2 Templates and the template editor

- **P** More kinds of piece, all made from the listing and the kit:
  - window card (A4 and A3 landscape, for the office window: Mantis parity);
  - letterbox postcard (A6) and DL flyer, double-sided, for just-listed and just-sold drops;
  - email header and listing email layout for campaigns;
  - the existing brochures (A4), social images (4 sizes) and signboards (2 sizes).
- **A** Elastic templates (decision 1): a template is a layout with named slots (photos, headline,
  price, features, agent, QR code, legal lines). Slots grow, shrink or drop out by rules, so one
  template fits a two-bedroom unit and an acreage. Fonts and colours always come from the kit, so a
  template can't break the brand.
- **A** The template editor lets an agency start from any template and change, with a live preview on
  real listings:
  - the layout preset for each part (photo grid, hero, split);
  - which slots show and their order;
  - which kit colour each area uses;
  - the wording of fixed text ("Inspect by appointment").

  Group head offices can lock a template so offices use it unchanged.
- **P** The agency picks its default template for each kind and moment (just listed, price update,
  under offer, sold, open home). Agents can switch per listing if the agency allows it.
- **A** Pieces stay up to date: a change to the price, status, photos or text remakes them in the
  background, as in Sprint 4. Downloads always get the current version.
- **P** Downloads as print-ready PDFs (with bleed and crop marks for print sizes) and PNG or JPEG for
  social, from the listing's marketing panel, "My listings" and the campaign.

### 12.3 Template marketplace

- **P** A library in "Brand and marketing" with Soldly's own templates for every kind and moment,
  free on every plan, each previewed on the agency's own listing and kit before adding.
- **A** Outside designers (decision 3):
  - apply to sell templates, and once approved build them in the same editor, with test listings;
  - submit each template for review. Soldly checks it against a list: works across sample listings,
    readable contrast, legal slots present, no third-party logos or images;
  - set a price (free, or a one-off price per agency), and see installs and earnings.
- **P** Agencies buy a paid template once by card (Stripe), and it's theirs for every listing. GST
  is included and a tax invoice is emailed.
- **A** Designers are paid through Stripe Connect (Express accounts) after each sale, with Soldly's
  share kept (decision 3). Payouts, refunds and disputes appear on the designer's page and in admin.
- **P** Ratings and install counts, filters by kind, style and moment, and "new this month".
- **P** Admin review queue, takedown with a reason, and designer suspension, under "Design system
  and templates".

### 12.4 Own-domain storefronts and sending email from the agency's domain

- **P** The agency adds its domain (for example `harbourrealty.com.au`) under Storefront → Domain
  (Pro and Network, as Pro already promises). Soldly shows the exact DNS records to add, with
  copy buttons and instructions for the common Australian registrars and DNS hosts:
  - `www` as a CNAME to the storefront host;
  - the bare domain as an A record (or ALIAS/ANAME where the DNS host supports it);
  - a TXT record that proves ownership.
- **A** Soldly checks the records itself every few minutes while pending and tells the agency what's
  wrong in plain words ("Your www record points to your old website host"). Once the records are
  right, the certificate is issued automatically on the first visit and renewed without anyone
  doing anything (decision 4).
- **A** Switching is safe: the Soldly address keeps working and redirects (301) to the own domain
  once it's live. Search pages, sitemaps, the listing share links and structured data all use the
  own domain, so search ranking moves with it.
- **A** Daily health check: if the DNS stops pointing to Soldly or a certificate can't renew, the
  principal is emailed with the fix, and the storefront falls back to its Soldly address in links
  until it's repaired.
- **A** Email from the agency's own domain: the agency adds three DKIM records (and optional SPF and
  DMARC guidance) shown on the same page. Once Amazon SES verifies them, campaign emails, proposals,
  vendor reports and replies to buyers come from `harbourrealty.com.au` instead of a Soldly address.
  Leaders leave this to the agency's IT.
- **P** Removing a domain stops the certificate and redirects, after a confirmation.
- Buying a domain stays with the registrar; Soldly links to guidance.

### 12.5 Just-listed and just-sold campaigns

- **P** Social accounts: the agency connects its Facebook Page, Instagram professional account and
  LinkedIn company page (agents can connect their own Page too). Tokens are encrypted, refreshed
  before they expire, and the principal is told if a connection drops.
- **A** Campaigns are made for each moment, from the agency's settings:
  - **just listed** (when the listing goes live), **price update**, **open home** (from the next
    inspection time), **under offer** and **just sold**;
  - each has its channels, audience and send time, and is either automatic or waits for the agent's
    approval (decision 6).
- **P** Social posts: the moment's social image in each platform's size, and a caption drafted by AI
  in the kit's tone (Bedrock, Sydney), which the agent can edit. The link goes to the listing on the
  agency's own storefront, not a portal, so enquiries and leads come back to the agency. Posts can
  be scheduled.
- **A** Email to the agency's contacts:
  - only contacts with current marketing consent for email (decision 6);
  - audiences: past vendors, buyers on the agency's database, people who asked for appraisals,
    filtered by suburbs near the property;
  - buyers who already get Sprint 9 alerts for this listing are left out, so nobody gets two emails;
  - branded with the kit, with the agency's details and a one-click unsubscribe that works at once;
  - opens and clicks are recorded, and the email says so (decision 10).
- **P** SMS for just listed and open home, off by default, to contacts with SMS consent only, inside
  the quiet hours and with STOP handling from Sprint 6.
- **A** Letterbox drops for just listed and just sold:
  - the postcard or DL flyer is made from the listing and kit;
  - the agent picks the area on a map (streets around the property or nearby suburbs) and the
    quantity;
  - the order goes to a print-and-delivery partner through the Get Help marketplace (Sprint 10),
    paid with the agency's card, with proof of delivery uploaded by the partner (decision 9).
- **A** Just sold turns into seller leads: every just-sold piece has a QR code and link to the
  storefront's "What's my home worth?" page with the campaign tagged. Estimates and appraisal
  requests from it become leads in the pipeline (Sprint 11), with the campaign as their source.
- **A** Results in one place: for each campaign, social reach and clicks where the platform reports
  them, emails sent, opened and clicked, unsubscribes, letterboxes delivered, listing views from the
  campaign, enquiries and seller leads. Just-listed reach is added to the vendor's weekly report.
- **P** Private sellers get a share kit for their own listing: social images, a caption, a printable
  flyer, and one-tap sharing to Facebook, WhatsApp and email from their phone (no account
  connection needed).
- Verification against this spec, and the completion record.

## Data and design

- **`brand_kits`:** agency, office (null for the agency's kit), logos (main, reversed, icon), colours
  (JSON: primary, secondary, accent, and their text shades), heading font, body font, licensee name,
  licence number, ABN, disclaimer, tone, words to avoid, locked parts (JSON), updated by.
  The storefront's `logo_path` and `primary_color` are copied into the kit by a migration; the
  storefront then reads from the kit.
- **`agent_profiles`** gains: tagline, signature options, headshot approved at.
- **`marketing_templates`:** owner (Soldly, an agency, or a designer), kind (brochure, window card,
  postcard, DL flyer, social, signboard, email), moments, name, layout (JSON, versioned schema),
  preview images, status (draft, in review, published, rejected, removed), price, version, parent
  template (for agency copies), locked.
- **`agency_template_choices`:** agency or office, kind, moment, template.
- **`template_designers`:** user, business name, ABN, Stripe Connect account, status, share.
- **`template_purchases`:** agency, template, price, GST, Stripe payment, designer transfer, refunded
  at.
- **`template_reviews`:** template, agency, rating, comment.
- **`storefront_domains`:** storefront, host name, kind (bare or www), ownership token, status
  (waiting for DNS, active, failing, removed), last checked, last error, certificate seen at.
- **`email_domains`:** agency, domain, SES identity, DKIM tokens, status, verified at, last checked.
- **`social_accounts`:** agency, user (null for the agency's), provider (Facebook Page, Instagram,
  LinkedIn page), external id, name, encrypted tokens, expires at, status.
- **`campaign_settings`:** agency, moment, channels (JSON), audience (JSON), approval (automatic or
  agent), send time.
- **`campaigns`:** agency, listing, moment, status (draft, waiting for approval, scheduled, sending,
  sent, cancelled), approved by, scheduled at.
- **`campaign_items`:** campaign, channel (Facebook, Instagram, LinkedIn, email, SMS, letterbox),
  content (JSON: caption, subject, asset), status, external id, sent at, metrics (JSON), error.
- **`campaign_recipients`:** item, contact, sent, opened, clicked, unsubscribed, bounced. No IP
  addresses or locations are kept.
- **`listing_authorities`** and **`sales`** gain `just_sold_consent` (show the address and, where
  disclosed, the price in just-sold marketing).
- **Outbox events:** `brand.updated` (regenerates pieces), `domain.activated`,
  `domain.failing`, `campaign.created`, `campaign.sent`. Campaigns themselves start from the
  existing `listing.published`, `listing.status_changed` and price and inspection events.
- **Code:**
  - `app/Domain/Brand/` (kits, locks, agent branding, email signatures);
  - `app/Domain/Marketing/Templates/` grows a layout engine (`Layout`, `Slots`, `LayoutRenderer`)
    that the brochure, sign and social renderers move onto, keeping their current output as the
    built-in templates (tests compare before and after);
  - `PdfDocument` gains embedded TrueType fonts (decision 2) and CMYK-safe bleed and crop marks;
  - `app/Domain/Marketing/Marketplace/` (designers, review, purchases, payouts);
  - `app/Domain/Storefront/Domains/` (DNS checks, the certificate permission endpoint, health check,
    redirects) and `app/Domain/Messaging/EmailDomains.php` (SES identities);
  - `app/Domain/Campaigns/` (settings, builder, channels: `MetaPublisher`, `LinkedInPublisher`,
    `CampaignMailer`, `CampaignSms`, `LetterboxOrders`; metrics; lead attribution).
- **Infrastructure:** `deploy/caddy/Caddyfile` for the edge in Sydney (on-demand certificates, asking
  Soldly's `/internal/tls/allow?domain=` before issuing), and `docs/integrations/own-domains.md`
  with the set-up and the registrar instructions.
- **Menus:**
  - The agency's "Templates & brand kit" (shown as coming soon) becomes **"Brand and marketing"**,
    with tabs: Brand kit, Templates, Library, Campaigns, Social accounts. The menu stays at 16.
  - "Domain" is a tab on the Storefront page.
  - Agents get "My brand" under Me, and campaigns on each listing in "My listings".
  - Admin: "Design system" becomes **"Design system and templates"**, with the review queue and
    designers. The admin menu stays at 16.
  - Designers get their own small area: templates, reviews, earnings.
- **Security:**
  - Social and SES credentials are encrypted at rest and never sent to the browser.
  - The certificate permission endpoint answers only for verified, active domains, is reachable only
    from the edge, and is rate-limited, so certificates can't be requested for other domains.
  - Uploaded logos are re-encoded; SVGs are sanitised (as today).
  - Templates from designers can't run code or load outside resources: layouts are data, rendered by
    Soldly.
  - Only principals and admins change the kit, domains, social accounts and campaign settings;
    agents approve their own listings' campaigns. Every change is audit-logged.

## Decisions needed from the owner

1. **Elastic templates, not a free-form design canvas.** Templates are layouts with slots and rules,
   adjusted in a guided editor. A free-form canvas (like Canva) lets people break the brand and the
   legal lines, and doesn't fit every listing. **Recommendation:** elastic templates.
2. **Fonts:** a curated list of about 12 open-licence fonts, embedded in PDFs and images. Agencies
   with a licensed brand font can ask Soldly to add it once they show the licence allows embedding.
   No font uploads at launch. **Recommendation:** yes.
3. **Template marketplace:**
   - **(a)** Soldly's free library only.
   - **(b)** The library plus outside designers selling templates, paid through Stripe Connect, with
     70% to the designer and 30% to Soldly, every template reviewed by Soldly.

   **Recommendation:** (b), built in this sprint, opening at the beta with the Soldly library and 2–3
   invited designers.
4. **How own-domain certificates are issued:**
   - **(a)** A Caddy edge server in Sydney (DigitalOcean SYD1) that issues free Let's Encrypt
     certificates on demand, after asking Soldly that the domain is verified. Traffic stays in
     Australia; no per-domain fee.
   - **(b)** Cloudflare for SaaS: 100 domains free, then US$0.10 a domain a month. Encryption ends at
     Cloudflare's edge, which isn't always in Australia.
   - **(c)** Certificates added one by one to a load balancer: manual and limited in number.

   **Recommendation:** (a), with a second Caddy node behind DNS for failover at launch.
5. **Which plans include what:**
   - brand kit, the free library, campaigns, social posting and the private seller share kit: every
     paid plan;
   - the template editor, own domain and sending from the agency's domain: Pro and Network (Pro
     already promises "Storefront on your own domain" and "brand templates");
   - office brand locks and locked templates: Network ("Groups and franchises");
   - paid templates: bought separately by any plan;
   - letterbox drops: paid per order to the partner.

   **Recommendation:** yes.
6. **Campaign defaults:**
   - just listed and just sold are on, waiting for the agent's approval; the agency can make them
     automatic;
   - price update, open home and under offer are off until the agency turns them on;
   - email goes only to contacts with current marketing consent; SMS is off by default;
   - a listing's campaign never goes out before the listing is live, and never during quiet hours.

   **Recommendation:** yes.
7. **Just-sold consent:** the listing authority and the sale record ask whether the address and the
   disclosed price can be used in just-sold marketing. Without that, just-sold pieces show "Sold in
   Seaview" and the agent's details only. **Recommendation:** yes.
8. **Paid social ads (boosting posts on Meta)** stay out of Sprint 12. Agencies can add portal
   products such as Domain Social Boost or realestate.com.au Audience Maximiser as marketing items in
   proposals. Paid ads can follow after the beta if agencies ask. **Recommendation:** yes.
9. **Letterbox drops through Get Help partners**, with printing and delivery priced by the partner,
   proof of delivery, and "No junk mail" respected. Soldly takes its usual marketplace fee.
   **Recommendation:** yes, starting with one print-and-delivery partner in each capital city before
   launch.
10. **Email tracking:** opens and clicks are recorded for campaign results; the email footer and
    the privacy policy say so; no IP addresses or locations are kept. **Recommendation:** yes.
11. **Menus:** "Templates & brand kit" becomes "Brand and marketing" with tabs; "Domain" joins the
    Storefront page; admin's "Design system" becomes "Design system and templates".
    **Recommendation:** yes.

## Sub-sprints and branches

| Sub-sprint | Branch | Delivers |
| --- | --- | --- |
| 12.1 | `sprint-12.1-brand-kits` | Brand kits with locks and office kits, agent branding and email signatures, fonts embedded in PDFs, kit applied to the storefront, pieces, proposals, vendor reports, the vendor page and emails, brand preview, "Brand and marketing" menu; this spec |
| 12.2 | `sprint-12.2-template-editor` | Layout engine (current pieces moved onto it unchanged), window cards, postcards, DL flyers, email layout, the template editor with live preview, agency defaults and template locks, print-ready PDFs with bleed and crop marks |
| 12.3 | `sprint-12.3-template-marketplace` | Library, designer applications and area, review queue, paid templates with Stripe and GST invoices, Connect Express payouts and refunds, ratings |
| 12.4 | `sprint-12.4-own-domains` | Domain set-up with DNS checks, certificate permission endpoint, Caddyfile and set-up guide, redirects and canonical addresses, daily health check, SES sending domains |
| 12.5 | `sprint-12.5-campaigns` | Social account connections, campaign settings and builder, social posting, consented email with unsubscribe and tracking, SMS, letterbox orders through Get Help, just-sold leads, campaign results, private seller share kit; verification and completion record |

## Out of scope (later sprints)

- Paid social ads and ad budgets (decision 8).
- The developer portal, Listings API v2, XML feed, widgets and WordPress plugin, Listing Loop and
  Juwai (Sprint 13).
- CRM sync, the AI agent copilot and the agent back office (Sprint 14).
- Newsletters about the market (monthly suburb reports to the database): a natural next step after
  campaigns, offered for the backlog.
- Video pieces (listing reels). Social images stay still images in this sprint.
- Buying domains through Soldly.

## Acceptance checklist

- [x] Agencies set one brand kit (logos, colours with contrast checks, fonts, legal details, tone),
      and every piece, page and email uses it; storefront branding moved over unchanged
- [x] Agents have their own branding and email signature within the kit
- [x] Network groups lock parts of the kit and templates for their offices
- [x] Window cards, postcards, DL flyers and an email layout join brochures, social images and
      signboards; all are elastic templates on one layout engine, and today's pieces look the same
- [x] Agencies adjust templates in a guided editor with a live preview and choose defaults per kind
      and moment
- [x] A library of free templates, plus reviewed designer templates bought once by card, with
      designers paid through Stripe Connect
- [x] Agencies connect their own domain with plain-English DNS checks; certificates are issued and
      renewed automatically; the Soldly address redirects; failures are caught daily
- [x] Agency emails can come from the agency's own domain once DKIM is verified
- [x] Just-listed, price update, open home, under offer and just-sold campaigns are made from the
      listing, approved or sent automatically, posted to connected social accounts, emailed only to
      consenting contacts with a working unsubscribe, and optionally sent by SMS
- [x] Letterbox drops can be ordered through a Get Help partner with proof of delivery
- [x] Just-sold campaigns bring seller leads into the pipeline with the campaign as their source, and
      each campaign shows its results; just-listed reach appears in vendor reports
- [x] Private sellers have a share kit for their listing
- [x] Accessible (WCAG 2.2 AA) and mobile-first; tests for every item (Meta, LinkedIn, SES, DNS and
      Stripe faked); CI green; each sub-sprint merged before the next starts

## Before launch (known now)

- Meta app review for posting to Pages and Instagram, and LinkedIn's approval for company page
  posting. Both take weeks, so apply when 12.5 starts.
- The lawyer confirms each state's advertising identification wording and the just-sold consent
  wording.
- Sign a print-and-letterbox partner in each capital city (decision 9).
- Provision the Caddy edge nodes in SYD1 and point the storefront host at them.
- Commission the first templates for the library (about 6 per kind) and invite 2–3 designers.

## Completion record

Every agreed item was checked against the code and tests before closing the sprint.

| Item | Where it lives | Tests |
| --- | --- | --- |
| Brand kit used everywhere; storefront branding carried over | `app/Domain/Brand/BrandKits.php`, `Brand.php`, `BrandedMail.php`; `/agency/marketing/brand` | `BrandKitTest` |
| Agent branding and email signature | `AgentBranding.php`; `/agent/brand` | `BrandKitTest` |
| Network locks on the kit and templates | `BrandKits::LOCKABLE`, `Templates::editorAllowed` | `BrandKitTest`, `TemplatesTest` |
| Window cards, postcards, DL flyers, email layout on one layout engine; today's pieces unchanged | `Layout.php`, `WindowCardRenderer`, `PrintCardRenderer`, `EmailLayoutRenderer` | `TemplatesTest` (byte-for-byte check of today's pieces) |
| Guided template editor with live preview; defaults per kind and moment | `TemplatesController`; `template-editor.tsx` | `TemplatesTest`, `template-editor.test.tsx` |
| Library, designer templates bought once, designers paid through Stripe Connect | `Marketplace/`; `/agency/marketing/library`, `/designer`, `/admin/templates` | `MarketplaceTest`, `library.test.tsx` |
| Own domains with DNS checks, on-demand certificates, redirects, daily checks | `Storefront/Domains/OwnDomains.php`, `TlsAllowController`, `soldly:domains:check`, `deploy/caddy/Caddyfile` | `OwnDomainsTest`, `StorefrontRoutingTest` |
| Email from the agency's domain once DKIM is verified | `Messaging/SesIdentities.php`, `EmailDomains.php` | `OwnDomainsTest` |
| Campaigns for five moments; approve or automatic; social posts; consented email with one-click unsubscribe, open and click tracking; SMS | `app/Domain/Campaigns/` (`Campaigns`, `Channels`, `SocialConnect`, `CampaignsConsumer`); `/agency/marketing/campaigns`, `/agency/marketing/social`, `/{agency,agent}/campaigns`; `soldly:campaigns:run` every five minutes | `CampaignsTest`, `campaigns/show.test.tsx` |
| Letterbox drops through a partner, paid by card, with photo proof | `LetterboxOrders.php`; `/letterbox/{token}`; `/admin/letterbox-partners` | `CampaignsTest` |
| Just-sold leads traced to the campaign; results per campaign; reach in vendor reports | `IdentifyStorefront` (`?c=`), `AppraisalRequestController`, `Campaigns::results`, `SellerReports`, `VendorWeeklyReport` | `CampaignsTest` |
| Just-sold consent from the authority, changeable on the campaign | `authority.tsx`, `AuthoritiesController`, `MarketingData::soldWithoutConsent` | `CampaignsTest` |
| Private seller share kit | `EditsListings::marketing` (`share`), `marketing-pieces.tsx` | `CampaignsTest` |
| Accessible and mobile-first; services faked in tests | All pages use labelled controls, 44px targets and status messages | 665 PHP tests and 152 frontend tests pass |

Deliberate differences from the plan, all small:

- PDFs keep Helvetica when the kit uses Inter, the default; the other seven fonts are embedded.
- Eight brand fonts rather than about twelve; each has an open licence in `resources/fonts/brand/LICENSES.txt`.
- Logos stay PNG or JPEG (no SVG), as before, for safety.
- Designers can't sell email templates yet; emails need more testing across mail apps first.
- Letterbox partners are a list the Soldly team manages, not Get Help agencies, so prices and proof
  are consistent.
- LinkedIn posts are link shares; LinkedIn shows the listing's own preview image.
- The Soldly storefront address now redirects (301) to the agency's own domain once it's live.
- "Only people near the property" uses the suburbs of the listings people asked about and of
  pipeline deals, because contacts don't store their own address.
- The letterbox partners page is linked from the admin Get Help marketplace page, as the admin
  menu is at its 16-item limit.

## Sources

- Mantis: [website design](https://www.mantisproperty.com.au/website-design-real-estate-agency.aspx),
  [customise CRM](https://www.mantisproperty.com.au/customise-crm.aspx),
  [email marketing](https://www.mantisproperty.com.au/real-estate-email-marketing.aspx),
  [integrations](https://www.mantisproperty.com.au/real-estate-software-integration.aspx)
- Rex: [print marketing and Campaigntrack](https://rexsoftware.com/features/print-marketing-and-campaign-track),
  [Rex Websites](https://help.websites.rexsoftware.com/hc/en-au/articles/51315602759961-Rex-Websites-What-We-Do-and-Don-t-Do),
  [Rex Reach](https://rexsoftware.com/reach)
- [Campaigntrack](https://agent.domain.com.au/agent-solutions/campaigntrack-marketing-platform),
  [Artspeed Evo elastic templates](https://eliteagent.com/can-your-digital-marketing-be-streamlined/),
  [Realhub](https://agent.domain.com.au/residential/realhub/)
- [Canva real estate templates](https://www.canva.com/templates/s/real-estate/)
- Domain [Audience Boost](https://agent.domain.com.au/why-domain/audience-boost),
  realestate.com.au [Audience Maximiser](https://www.realestatebusiness.com.au/sales/30131-target-serious-buyers-no-matter-where-they-are-online)
- ACMA [Avoid sending spam](https://www.acma.gov.au/avoid-sending-spam),
  business.gov.au [email and SMS rules](https://business.gov.au/online/promoting-your-business-by-email-or-text-messages)
- Meta [advertising standards](https://transparency.meta.com/en-gb/policies/ad-standards)
- Caddy [On-Demand TLS](https://caddyserver.com/on-demand-tls),
  Cloudflare for SaaS [plans](https://developers.cloudflare.com/cloudflare-for-platforms/cloudflare-for-saas/plans/)
- Australia Post [letterbox management](https://auspost.com.au/parcels-mail/letterbox-management.html)
