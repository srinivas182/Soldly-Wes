# Portal connectors

How Soldly sends listings to each portal (Sprint 5.2). Every connector sends one listing at a time,
straight after a change (the outbox queues a `SendToPortal` job), records each attempt in
`portal_deliveries` and shows the result as the listing's live status. Failures on the portal's
side are retried after 1, 5, 15 and 60 minutes; after the last try the listing shows "Needs a fix"
and the agency's principals are emailed.

| Connector | Portals | How |
| --- | --- | --- |
| `rea` | realestate.com.au, realcommercial.com.au | REAXML uploaded to REA's partner platform with an OAuth client-credentials token; the upload's report gives the ad link or the reason it was refused. Leads are fetched every five minutes. |
| `domain` | Domain, Allhomes, commercialrealestate.com.au | Domain's Listing Management API with an OAuth client-credentials token (`api_listings_write`): `POST /v1/listings/{residential|commercial|business}` by provider ad id, then `GET /v1/listings/processingReports/{id}`; withdrawn listings `POST /v1/listings/{adId}/offmarket`. Enquiries arrive by Domain's webhook at `/webhooks/portals/domain/{token}`. |
| `reaxml` | Homely, view.com.au, REIWA and the directory | REAXML uploaded by FTP (TLS) to the portal's folder for the agency, or collected by the portal from the agency's feed address (`/feeds/reaxml/{token}.xml`). |

## To confirm before launch

The request and response shapes for `rea` and `domain` follow the portals' public descriptions and
are kept in one place in each connector. When Soldly's access is granted:

1. Put the keys in the environment (`REA_CLIENT_ID`, `REA_CLIENT_SECRET`, `DOMAIN_CLIENT_ID`,
   `DOMAIN_CLIENT_SECRET`, `DOMAIN_WEBHOOK_TOKEN`) and, if REA's addresses differ, `REA_*_URL`.
2. Run one listing of each kind through each sandbox and compare the recorded examples in
   `tests/Feature/Syndication/PortalSendingTest.php` with the real responses; adjust the connector
   and the test together.
3. Register the Domain webhook address with Domain.

Until the keys are set, listings for those portals wait with "Waiting for … access for Soldly".
