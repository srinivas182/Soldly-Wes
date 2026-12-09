# Listing Loop and Juwai (Sprint 13.5)

Both are in the agency's Portals page, like every other portal. They use the Sprint 5 connector
framework: live status, plain-English problems, delivery history, retries with backoff, and fake
connectors in tests. Both are for agencies only (decision 9); private sellers' listings never go
to either.

## Listing Loop

Listing Loop shows homes before or instead of the portals, so it works the other way round from
the main portals.

| Listing | What happens on Listing Loop |
| --- | --- |
| Off market (agency listing) | Sent as `off_market`; changes update it |
| Draft or awaiting approval, with a pre-market preview sent (Sprint 9) | Sent as `pre_market` when the preview goes out |
| Draft without a preview | Nothing; it stays private |
| For sale, under offer, sold, withdrawn, archived | Taken off Listing Loop |

- **Connector:** `app/Domain/Syndication/Connectors/ListingLoopConnector.php`. `PUT
  /listings/soldly-{public_id}` sends or updates a listing and `DELETE` takes it off. The agency's
  Listing Loop ID goes in the `X-Agency-Id` header.
- **Previews:** `Invitations::send` calls `ListingLoopPreviews::queue` for every preview. A
  draft has no portal list yet, so this adds the Listing Loop entry only. The main portals are
  untouched until the listing is approved, as the Sprint 9 rules require.
- **Checks:** the Sprint 8 checks (licence, connection, photos, address, price, words) still run
  before anything goes up. `SendToPortal` treats Listing Loop's "removing" the other way round.
- **Errors:** 400 and 422 become "Listing Loop refused it: …". 401 and 403 ask the agency to check
  its ID. 429 and 5xx are retried.
- **Enquiries:** Listing Loop's enquiry emails (from listingloop.com.au) to the listing's relay
  address become enquiries tagged "Listing Loop". If Listing Loop offers an enquiry API under the
  agreement, it replaces this.
- **Configuration:** `LISTING_LOOP_API_URL` and `LISTING_LOOP_API_KEY`. Until the key is set, the
  connector reports "not configured" and listings wait with "Waiting for Listing Loop access for
  Soldly." The portal stays "available" in the directory until the Soldly team marks it ready.
- **Before launch:** sign the provider agreement, then check the request shapes against Listing
  Loop's documentation. The connector is built against recorded examples.

## Juwai

- **Turning it on:** the agency connects Juwai on the Portals page and enters the FTP details Juwai
  gives it (server, user name, password, folder).
- **Connector:** `app/Domain/Syndication/Connectors/JuwaiConnector.php`. Every change uploads the
  agency's complete Juwai file (`soldly-juwai.xml`) by FTPS. Juwai always has every current
  listing, and anything left out is dropped. The file uses the Sprint 13.3 `JuwaiWriter`.
- **Prices:** US dollars at the Reserve Bank's daily rate, rounded to the nearest $100. The
  delivery history shows the conversion, for example "Sent to Juwai at US$975,000 (A$1,500,000
  at the Reserve Bank rate of 0.65)". `soldly:juwai:refresh` sends each agency's file again every
  day at 5:40 pm Sydney time, after the rate is refreshed at 5:10 pm.
- **Photos:** `JuwaiPhotos` crops the middle 4:3 of each photo, at least 800 × 600 and at most
  1600 × 1200, and stores it as the `juwai` variant. The original is kept as it is. Photos that are
  too small are skipped. A listing with no usable photo is refused, with a message asking for the
  originals.
- **Checks:** a hidden or "contact agent" price is held, with the message "Show a price range
  instead" linking to the price step. A missing map location is held too.
- **Enquiries:** Juwai's enquiry emails (juwai.com, juwai.asia) become enquiries tagged "Juwai".
  The email parser reads Chinese labels (姓名, 邮箱, 电话, 留言 and others) and full-width colons.
  When a message is mostly not in Latin script, Soldly's assistant adds an English translation
  under the original, which is always kept.
- **Before launch:** confirm the XML element names and photo rules with Juwai using a test agency.
