# Sprint 63: Connect Soldly for socialrealestate.ai

Owner decisions (24 Dec 2026, Srini; "agreed to all"):

- Every agency's listings should reach socialrealestate.ai (SRE). Agencies and agents connect from
  Integrations in either back office. Once connected, Soldly sends all their listings; SRE keeps them as
  drafts and decides how to list them. Soldly checks nothing about SRE plans or packages.
- Updates go both ways: Soldly pushes each change straight away, and SRE also checks every 15 minutes.
  If the connection fails, SRE offers Reconnect, Retry now and Sync now; nobody waits 15 minutes.
- It must be easy: a guided page in the agency and agent back offices with the steps, and "Connected" on
  both sides, whichever side it was started from.
- Wes questions, agreed as suggested: the SRE member discount is switched off until SRE has paid plans;
  ordering SRE packages from inside Soldly is hidden for agencies (kept for Soldly's own private sellers);
  agencies already fed through Soldly keep flowing until they connect from SRE, then the connection takes over.

Contract for the SRE team: "Soldly to SRE - Connect Soldly plan.pdf" and docs/integrations/socialrealestate-ai.md.

## One link for everyone, or a link per agency?

One common "Connect" address for every agency, like GoHighLevel's marketplace apps: the person signs in to
Soldly, which knows their agency, and SRE gets a token for that agency (or agent) only. Nobody copies keys.
Two fall-backs stay, like Eagle CRM: the agency's own private REAXML feed address (Feeds page, read every
15 minutes), and the agency's own API key (Partners and API page) for anyone who prefers keys.

## Market check

| Who | How listings reach a portal | Where they fall short |
|---|---|---|
| Mantis | Pushes to realestate.com.au and Domain through the agency's portal contracts | No self-serve connect for a new portal; no status per connection |
| Rex, VaultRE, AgentBox (Reapit) | Bulk REAXML feeds per portal | A support ticket or an email to the CRM to add a portal; no "connected" view for the agency |
| MRI Eagle | Files on an FTP server the portal reads | The agency copies FTP details; failures are silent until listings go missing |
| GoHighLevel (outside real estate) | Marketplace OAuth per location, plus location API keys | The model to copy: one Connect button, a token per location, keys as the fall-back |
| realestate.com.au, Domain | Accept feeds from CRMs | One portal each; the agency can't connect or resync itself |

Parity: a REAXML feed address (built in Sprint 13) and partner OAuth (Sprint 13.1).
Additions: one Connect button from either side, a guided page, instant updates plus a 15-minute check,
clear error codes that tell SRE whether to refresh, retry or ask to reconnect, Sync now / Send everything
again, and the connection shown on both sides.

## 63.1 Connect Soldly (API side)

1. `php artisan soldly:sre:connect-install` creates socialrealestate.ai as a trusted partner app (reviewed,
   owned by HQ) with SRE's redirect addresses (`SRE_CONNECT_REDIRECT_URIS`) and webhook address
   (`SRE_CONNECT_WEBHOOK_URL`), and prints its live client ID, client secret and webhook signing secret once.
   Running it again updates the addresses and keeps the secrets.
2. Agency connections use the existing "Connect to Soldly" approval (principal or admin). New:
   **agent connections** (`who=agent`): any active agent approves for the listings they lead; principals and
   admins choose agency or "just my listings".
3. A connection from SRE is a listing destination: SRE's status reports land on the listing's Portals panel.
   It works whatever the agency's plan (the API plan switch doesn't apply to it).
4. `GET /api/v2/listings?status=all` returns every listing of the connection, sold and withdrawn included.
   A full read (first page, no cursor) is allowed once every 5 minutes per connection; 429 says how long to wait.
5. Clear errors on every call: `401 token_expired` (refresh), `401 connection_revoked` (ask to reconnect),
   `403 agency_paused` (the agency's account is suspended).
6. `POST /api/v2/oauth/revoke`: SRE disconnects; Soldly shows it as not connected.
7. Webhooks for every connection: the listing events, plus `connection.revoked` when the agency disconnects
   on Soldly and `connection.resync_requested` when it presses Send everything again.
8. New status `draft` ("On socialrealestate.ai as a draft. Choose a package on SRE to publish.").
9. Soldly's own push to SRE stops for an agency (or agent) connected from SRE, so homes are never sent twice.
10. From SRE's build notes (24 Dec): the token answer also has `connection_id`, `type` and `agency_name` at the
    top level; every webhook has `connection_id` at the top; `GET /api/v2/agents` gives SRE every agent of the
    agency (or just the connected agent) with their email, so SRE matches people without asking; a used
    refresh token gives the same answer again for one minute, so a lost answer doesn't end the connection
    (reused later, every token still ends); a `draft` report keeps SRE's reason ("what is needed").
    SRE's addresses: `/crm/soldly/back` (return) and `/soldly/news` (webhooks).

## 63.2 Guided page and the owner's decisions

1. **Integrations → socialrealestate.ai** in the agency back office (first tab) and **socialrealestate.ai**
   in the agent back office.
   - Not connected: three steps (Connect, sign in to SRE and approve on Soldly, done) and a Connect button.
     The button opens SRE's connect address, which brings the person back to Soldly's approval screen, so
     connecting from Soldly or from SRE ends in the same place. A second option: copy the private feed
     address into SRE (like Eagle), read every 15 minutes.
   - Connected: who connected and when, the last time SRE read the listings, how many were shared, the
     latest SRE status counts (draft, live, refused), the last problem; Send everything again, Open
     socialrealestate.ai, Disconnect.
2. The Portals page points to the new page instead of the old membership card for agencies.
3. Member discount off until SRE has paid plans (HQ can switch it back on in Admin → Pricing).
4. "Order an SRE package" hidden for agencies; private sellers on Soldly's own storefront keep it.

## 63.3 Connection ID on the page

Owner request (24 Dec): each connection card on the socialrealestate.ai page (agency and agent) shows its
connection ID, the same ID SRE sees on every token and webhook, with a Copy button, so either support team
can name the exact connection. It was already on the Partners and API page.

## Tests

Install command; agency and agent approval; agent connections see only their listings (API, changes,
webhooks); plan switch exemption; status=all and the full-read limit; each error code; revoke; resync and
revoked webhooks; draft status; Soldly's push skipped for connected agencies; the guided page in both
states for agency and agent; discount and package switches.
