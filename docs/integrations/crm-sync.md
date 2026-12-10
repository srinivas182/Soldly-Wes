# CRM sync (Sprint 14)

Agencies connect their own CRM on **Your CRM** (`/agency/crm`, principals and admins). One engine
serves every CRM; each CRM is a connector (`app/Domain/Crm/Connectors/`).

## How it works

- **Directions** (decision 1, changeable per agency):
  - contacts, appraisals and prospects, and notes: both ways;
  - listings: "Soldly is where listings start" (default) or "My CRM is where listings start";
  - enquiries, open-home visits, offers and sale dates: into the CRM, as notes.
- **Into the CRM:** the `crm` outbox consumer (`CrmConsumer`). Contacts, prospects and pipeline
  notes have outbox events only for agencies that sync (`CrmEvents`).
- **From the CRM:** webhooks at `/crm/webhooks/{crm}` (VaultRE, one address that names the
  account) or `/crm/webhooks/{crm}/{uuid}` (per connection). Otherwise `soldly:crm:sync` asks
  for changes every 5 minutes, or hourly as a safety net for CRMs with webhooks.
- **Links** (`crm_links`) remember what both sides held at the last sync. The engine compares
  each field with them, so it knows which side changed what:
  - different fields changed on each side: both kept;
  - the same field changed on both sides: the newest wins, and the other value is kept in
    `crm_conflicts`, with "Use the other value";
  - an unsubscribe on either side always wins, and a CRM saying "subscribed" never undoes it;
  - sync never creates marketing consent.
- **Matching people:** same email, then same mobile (as +61). A name-only match goes to review and
  is never merged by itself.
- **Deletions:**
  - deleted in the CRM: the contact is archived in Soldly (it can be restored) and listed for
    review;
  - deleted in Soldly: listed for review, so the agency deletes it in the CRM too (APP 13).
- **First sync:**
  - a preview counts new, merged and to-review records without changing anything;
  - the sync runs in the background and resumes if the CRM's limits stop it;
  - it can be undone for 7 days: records it added to Soldly are removed, and fields it changed are
    put back. Records Soldly added to the CRM stay there and are listed in the log.
- **Listings from the CRM** arrive as drafts. Once a listing is published in Soldly, only its
  words, price and rooms follow the CRM. The address, type and status are changed in Soldly
  (approvals and compliance, Sprints 2 and 8).
- **Limits:**
  - each agency has an hourly allowance per CRM (`crm.agency_hourly`, and the connector's own);
  - VaultRE's key allowance (10 a second, 10,000 a day) is shared by every agency, so VaultRE is
    webhook-first.
- **Health:**
  - each CRM shows "In step", "Catching up (n to go)" or "Needs attention";
  - every change is logged for 12 months, with plain-English reasons and "Fix it" or "Send again";
  - "Re-check everything" compares the counts on both sides;
  - principals are emailed once when a CRM has been failing for an hour.

## CRMs

| CRM | Status | Access | Changes |
| --- | --- | --- | --- |
| VaultRE (MRI Vault CRM) | Built (14.1) | Soldly's integrator key (`VAULTRE_API_KEY`) plus the agency's own token and scopes | Signed webhooks (HMAC-SHA512 over `timestamp.body`) |
| Rex | Built (14.2); on when `REX_ENABLED` is set after Rex's API terms | A Rex user the agency creates for Soldly (email and password, token kept encrypted and renewed when it expires). The Rex API is a paid add-on for agencies | Webhooks added on connect, to the connection's own address with a private key; Soldly reads the named record. 3,600 calls an hour |
| AgentBox (Reapit Sales) | Built (14.2); on when `AGENTBOX_ENABLED` is set after Reapit approves Soldly | API key, client ID and office ID per office from Reapit support (the page has a ready-made email); each office connects separately | Every 5 minutes (`filter[modifiedAfter]`), no webhooks |
| MRI Eagle | Built (14.3); on when `EAGLE_CLIENT_ID` and `EAGLE_CLIENT_SECRET` are set under MRI's partner agreement | Soldly's partner client (24-hour token, kept); Eagle links each agency's account to Soldly, and the agency enters its account ID (the page has a ready-made email) | Eagle's webhooks cover compliance checks only and its lists have no "changed since" filter, so Soldly reads the lists (50 a page) and keeps what changed. Contacts and listings only; Eagle's partner API has no notes yet |

VaultRE's field names follow its published Swagger documents (v1.3). Rex's and AgentBox's follow
the formats their integrators publish. All are checked against the live APIs with a test agency
before launch.

## Privacy

Soldly's privacy policy has a section on automated decisions (APP 1.7 to 1.9, from 10 December
2026) covering matching, lead routing, AI listing checks and the copilot, plus a note on CRM sync.
Agencies get suggested wording on "Your CRM" (`docs/legal/agency-automated-decisions-wording.md`).

## Listing Loop and Eagle

Eagle sends off-market listings to Listing Loop itself, and so does Soldly (Sprint 13.5). When an
agency has both Eagle and Listing Loop connected, "Your CRM" asks which one sends. If the agency
chooses Eagle, Soldly sends nothing to Listing Loop for that agency, previews included.
