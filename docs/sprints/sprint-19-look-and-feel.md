# Sprint 19: super admin access and a modern look

Status: 19.1 built; 19.2 built (11 December 2026); 19.3 to 19.7 specified below, built in order.

The owner asked (11 December 2026): how the super admin signs in, and for every page to look
modern and professional like the market leaders, with a proper footer, favicon and brand, and
for the admin to have a website builder to manage the website and its sections easily.

Owner decisions (11 December 2026):
- The super admin is private (no demo button), `admin@soldsolo.com.au`; on the test site staff
  sign in with a fixed code instead of an authenticator app.
- The brand is **SoldSolo** (the domain is soldsolo.com.au). Code and command names keep "soldly".
- A website builder for the super admin **and** agencies, managing sections on each page, new
  pages and menus, drafts and history, and theme settings (logo, favicon, colours, fonts).
- The sign-in look was approved from a mockup before building: split layout with a green brand
  panel and proof points, the form on the right, a full footer underneath.
- Every password field gets a show/hide eye button.

| Sub-sprint | Scope |
| --- | --- |
| 19.1 | Super admin access: set-up command, no printed passwords, staff kept through demo rebuilds; test sign-in code |
| 19.2 | Brand: SoldSolo name, logo mark and wordmark, favicons and app icons, full site footer, eye button on every password field |
| 19.3 | Sign-in pages: sign-in, sign-up, forgot and reset password, email check, two-step code, confirm password, invitation |
| 19.4 | Website builder engine for the super admin: SoldSolo's site and its own storefront |
| 19.5 | The builder for agencies' storefronts, within their brand kit |
| 19.6 | Marketing pages rebuilt as builder pages with a modern design |
| 19.7 | Back offices: header, navigation, dashboard cards for every role, slim footer |

## What the market leaders do and where they fall short

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| Mantis | Custom-designed agency websites, one-off fee (about $3,595 on its site), live in about 30 days, "what's my property worth" tool | Built by Mantis's designers; changes go through them; no self-serve page builder; the software screens themselves are dated |
| Rex Websites (Siteloft) | Templates and flexible designs, landing pages and blogs, form builder, SEO titles and descriptions, CRM listing sync | A separate product and subscription from the CRM; many changes are done "for you" by Rex's team |
| Agentpoint (Reapit, with AgentBox) | Off-the-shelf themes or custom designs; edit text, images and rearrange widgets | Standard packages are themes the vendor fills in; separate product from the CRM |
| MRI Agency Studio | Web builder focused on simplicity, about ten pre-built templates | Template-bound; separate from private-sale tools |
| Wix, Squarespace, Elementor | Drag-and-drop builders with templates, SEO and forms | Not connected to listings, portals, leads or the agency's brand kit; agencies glue listings in with widgets |
| realestate.com.au, Domain | Polished sign-in and account pages with social sign-in | Not website builders; agency profiles are fixed layouts on the portal's brand |

**Soldly's approach:** parity with the agency website providers (templates, sections, landing
pages, SEO fields, forms, listings synced automatically), plus what they lack: the builder is
part of the same platform at no extra fee, sections are live-data aware (listings, results,
team, estimate, matched buyers) so nothing is copied by hand, every change is a draft with a
phone and desktop preview and a version history with roll-back, and one engine serves Soldly's
own site, its storefront and every agency.

## 19.1 Super admin access

Found while checking: the seeder printed the generated super admin password, and seeding runs
inside the GitHub deploy, so the password appeared in public Actions logs. The account was
given a new random password on the server, and the owner deletes those logs.

- `php artisan soldly:admin <email>` creates or promotes a super admin (`--support` for
  read-only support staff), marks the email verified and prints a one-time set-password link
  (valid 60 minutes). Two-step login is then required at first sign-in, as before.
  `--reset-two-factor` for a lost phone; `--revoke` removes staff access and the password.
- The seeder never prints a password; it prints the command to run instead.
- The nightly demo rebuild keeps staff accounts' password and two-step login
  (`PlatformStaffSnapshot`), so the admin isn't locked out every morning.
- `SOLDLY_ADMIN_EMAIL` in the production `.env` template (`admin@<domain>`).

Checks: `PlatformAdminCommandTest` (create and link works, promote, support, two-step reset,
revoke, bad email, seeder output has no password, staff survive a rebuild).

### 19.1 addition: test sign-in code (owner's request, 11 December 2026)

The owner asked that, while testing, staff sign in with email, password and the code 123456
instead of setting up an authenticator app.

- `SOLDLY_TEST_TWO_FACTOR_CODE` (six digits) works only when demo mode is on. Staff are then
  asked for a code after their password and the fixed code is accepted; no authenticator set-up
  is forced (admin area, developer portal). Real authenticator codes still work.
- With demo mode off it is ignored, and real two-step login is required as before.
- Must be removed, with demo mode, before real customers use the site.

Checks: `TestTwoFactorCodeTest` (6 tests, including that the code does nothing on the live site).

## 19.2 Brand

- User-facing "Soldly" renamed to **SoldSolo** across pages, emails, invoices, PDFs, the WordPress
  plugin's labels and help text, and `soldly.com.au` addresses to `soldsolo.com.au`. Code
  identifiers, config keys, command names, the `SoldlyWidget` JavaScript global and the plugin's
  PHP class names are unchanged, so nothing that partners call breaks. HTTP header names stay
  `Soldly-Signature`, `Soldly-Event-Id`, `Soldly-Event-Type` and `X-Soldly-Conversation`: they
  are a protocol the WordPress plugin, socialrealestate.ai and API partners rely on.
- `soldly.brand.name` (`SOLDLY_BRAND_NAME`, default SoldSolo) and `soldly.brand.tagline` drive
  the shared `name` and a new shared `brand` prop (name, tagline, ABN, contact email, platform,
  house and developer addresses, social links).
- Logo: a house with a gold tick on the brand green (`BrandMark`), with the SoldSolo wordmark.
  Theme settings in 19.4 let the owner upload a designer's logo instead.
- Icons: `favicon.ico` (16, 32, 48), `favicon.svg`, `apple-touch-icon.png`, 192 and 512 app icons
  and a maskable icon; the web app manifest is renamed SoldSolo with the brand colour.
- Full site footer (`SiteFooter`): brand and contact, Sellers, Agencies, Company and Legal
  columns, ABN, social accounts, "your data stays in Australia". Used on the platform site and
  SoldSolo's own storefront (seller links stay on the storefront, agency links go to the
  platform). Agency storefronts keep their own footer (redesigned in 19.5).
- `PasswordInput`: every password field (sign-in, sign-up, reset, confirm, invitation, settings,
  delete account, agency and network joining, storefront start, feed passwords) has a show/hide
  eye button with an accessible label and pressed state.

Checks: `BrandTest` (brand prop, icons, manifest, configurable name), `brand.test.tsx` (eye
button, footer links on the platform and the house storefront), the full suites after the rename.

## 19.3 Sign-in pages

Market check: realestate.com.au and Domain use clean, single-purpose account pages with social
sign-in first; Mantis, Rex and VaultRE sign-in pages are plain forms with no brand story and no
footer. SoldSolo matches the clean form and adds a brand panel that says why to use the product,
the full footer, and the agency's own brand when signing in on an agency storefront.

- `AuthBrandLayout` for every account page (sign-in, sign-up, forgot and reset password, email
  check, two-step code, confirm password, invitation, plus network joining and the project
  partner join): a brand panel (headline, three proof points, a trust note) beside a white form
  card, and the full site footer below. On a phone the panel shrinks to a header with the logo.
- Three panel messages: `sign-in`, `sign-up` (why join) and `secure` (how accounts are kept safe).
- On an agency storefront the panel uses the agency's colour (with readable text), logo or name,
  "Private sale service by … Powered by SoldSolo", and a slim agency footer instead of SoldSolo's.
- Sign-in: Google first when set up, then email and password with the eye button, "Keep me signed
  in on this device", and "Email me a sign-in link instead" in place (no second form below);
  demo buttons below a divider on the demo site only.
- Fixed: "Remember me" was not sent with the form; it now is.
- Sign-up: Google ("Sign up with Google") when set up, a password hint, and links to the terms of
  use and privacy policy.
- Plainer titles: "Welcome back", "Create your account", "Reset your password", "Choose a new
  password", "Check your email", "Confirm it's you".

Checks: `auth-pages.test.tsx` (brand panel, Google, eye button, footer, remember me sent, email
link switch, agency storefront variant, sign-up details), the existing authentication tests.

## 19.4 Website builder (super admin)

One engine for every site: `platform` (soldsolo.com.au) and `storefront:<id>` (SoldSolo's
storefront now; agencies in 19.5).

- **Pages** (`site_pages`): a draft and a published copy of `{sections, seo}`. The home page is
  created with starter sections the first time the builder opens; it replaces the built-in home
  page only once published. New pages get their own address (reserved addresses that SoldSolo
  already uses are refused) and can be shown in the header menu. Pages are served by a fallback
  route, so existing pages always win.
- **Sections** (14 types, `SectionTypes`): hero, features, steps, image and text, figures,
  comparison, pricing, questions, call to action, text, results, homes for sale, team and price
  estimate. Pricing, results, listings and team are live: figures come from SoldSolo when the
  page is shown (real plans and packages, verified results only after five sales, the latest
  listings, the team). Listings, team and estimate are for storefronts only.
- **Safety** (`Sections::clean`): only known types and fields are kept; text is cut to its limit;
  links must be a page on the site, an anchor, https, mailto or tel; images must be uploaded to
  SoldSolo or https; required fields are checked. The page never renders editor text as HTML:
  the text section supports **bold**, links and lists through a small parser that builds React
  elements.
- **Editor**: sections list with drag and drop and up/down buttons, add (with a description of
  each type), hide, duplicate and delete; a form built from each type's fields (including lists
  of items and image upload); page name, menu choice, search title and description with counts;
  a preview frame of the saved draft at desktop (scaled) or phone width; "not saved yet" warning
  and a leave-page warning.
- **Publishing**: save draft, publish (keeps the last 30 published versions), discard changes,
  take off the site, delete (not the home page), and "use as draft" from any earlier version.
  Every change is in the audit log.
- **Theme and menus** (`site_settings`, draft and published): logo, browser icon, main and accent
  colours (made readable automatically), heading and text fonts, header menu (up to 8 links) and
  up to 3 footer columns (legal links always stay). Applied to the platform header, footer, fonts
  and favicon once published.
- **SEO**: page title and description, canonical address, and question sections become FAQPage
  structured data. Previews are not indexed.
- **Access**: super admins only (support staff can't edit); the admin can reach SoldSolo's own
  site and storefront, not agencies' pages.

Checks: `WebsiteBuilderTest` (8: access, draft-preview-publish, cleaning and refusals, new pages
and menu, history and roll-back, storefront sections and live data, agency pages out of reach,
theme, menus, logo and image upload), `sections.test.tsx` (3), `website.test.tsx` (3).

## 19.5 Agency storefront builder

- Agency principals and admins get the same builder at **Storefront → Pages and menus**
  (`/agency/website-builder`), reaching only their own storefront. Agents and assistants can't
  change it; a page from another agency or the platform answers "not found".
- The storefront's look stays with the agency's brand settings (logo, colours and fonts in the
  brand kit), so brochures, emails and pages always match: on storefronts the builder edits pages
  and menus only, and builder pages use the storefront's own colours and heading font.
- Storefront-only sections (homes for sale, team, price estimate) plus every shared section;
  pricing shows the agency's own seller packages, results the agency's verified results.
- A published home page replaces the built-in storefront home; extra pages get their own address
  and can join the header menu; header links and up to three footer columns are the agency's own.
- **New agency footer**: the agency's logo or name, licence, address, phone, email, hours and
  social links; an Explore column (properties, sell privately, results, team, about, contact,
  rental application, network links); the agency's own column from the builder; legal and safety
  links; "Private sale service by … Powered by SoldSolo" and the report button.
- The agency menu is at its 16-item limit, so the builder is a tab on the Storefront page.

Checks: `AgencyWebsiteBuilderTest` (5: build and publish in the agency's brand with live
listings and team, menus only with the brand kit kept, own storefront only, agents refused, no
storefront), `agency-footer.test.tsx`.

## 19.6 Marketing pages

**Goal.** Every public SoldSolo page looks like one modern, professional site, and the owner can edit the home page in the website builder.

**Market leaders.** Mantis's marketing site uses a strong coloured hero, feature grid, proof figures and a clear trial button on every page, but its content is hand-coded, so changes need a developer. Rex and VaultRE have polished marketing sites with searchable help centres. Buymyplace puts the price and a "start now" button above the fold on every page. The weak points: help centres are separate products with their own look, figures are often unsourced ("thousands of happy sellers"), and none let a non-technical owner change the home page.

**What we built (parity plus fixes).**
- `PageHero`: one brand-green top band (label, title, intro, buttons, optional search) used on About, Help, Contact, Demo/Trial and Developers.
- About: why SoldSolo exists, four values cards (Australian hosting, agency-owned data, nothing made up, WCAG 2.2 AA) and a demo call to action.
- Help: instant search across every answer (all words must match), live result count for screen readers, an empty state, and a "still need help" card.
- Contact: one card for each reason to contact us, next to the question form.
- Demo/Trial and Developers: the shared hero, the rest unchanged.
- Home page as a builder page: `SiteStarter::platformHome()` holds the same message as the built-in landing page (hero, true figures only, six features, comparison, three steps, live pricing, the agency FAQs, call to action) with its own search title and description. It is published by `php artisan soldly:site:starter`. This runs from the seeder and on every deploy, but only when no home page has been published, so the owner's own page is never replaced.
- The section wrapper id is now the section id, so the header links /#features, /#pricing and /#questions still land on their sections.
- The builder home page on the platform also gets the `SoftwareApplication` schema with each plan as an offer, as the built-in home page had.

**Tests.** `SiteStarterTest` (published with SEO and schema, anchors kept, the owner's page is never replaced, an unpublished draft gets filled); the existing platform page tests and the seeder and admin-command tests still pass.

## 19.7 Back offices refresh

**Goal.** Every signed-in area (admin, agency, agent, seller, buyer, designer) feels like the same modern product as the public site.

**Market leaders.** Mantis's back office is functional but dated: dense tables, no sense of where you are, no footer. Rex and VaultRE have a modern top bar with search, notifications and help, plus dashboard tiles with icons. Their weak points are crowded headers and help that sits behind a separate login. AgentBox and Domain's agent tools hide the legal links.

**What we built.**
- A sticky desktop top bar showing where you are (area, and the agency for agency staff), search, notifications and a Help link to the public help centre.
- The current menu item gets a gold edge marker as well as its colour, so it does not rely on colour alone.
- Content is held to a comfortable maximum width on very wide screens.
- A slim footer: © year, "Hosted in Australia", and Help centre, Privacy and Terms links.
- Dashboard tiles (`KpiTile`) take an optional icon, and the admin and agency dashboards use them. Tiles and section cards get a soft shadow, and page titles are slightly larger and tighter.
- Shared components only: all 100+ back-office pages pick this up with no per-page changes.

**Tests.** back-office-shell.test.tsx covers the area label, the Help link and the footer. All existing shell tests still pass.
