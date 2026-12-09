# Buyer ID and finance proof (Sprint 7.3)

Buyers can prove who they are before or after making an offer. Sellers can require it: before an
offer reaches them, or before they accept one. Soldly keeps **results only**:

- the name the bank or document confirmed;
- the year of birth;
- the method and provider;
- a hash of the provider's reference.

Soldly never stores ID numbers or images. A verification is reused for the same buyer's offers for
12 months. Buyers are recognised by a keyed hash of their mobile or email (`BuyerIdentity::keys`).

## ConnectID (verify with your bank)

ConnectID is run by Australian Payments Plus. It is live with CommBank, NAB, ANZ Plus and Westpac.

**Soldly's role:** Soldly is the relying party (`App\Domain\Verification\ConnectIdClient`).

**Steps in the flow:**

1. The buyer picks their bank from the participants list (`CONNECTID_PARTICIPANTS_URI`, cached for
   an hour).
2. Soldly reads the bank's OpenID discovery document. It then pushes a signed request object
   (**PS256**, `typ: oauth-authz-req+jwt`) to the bank's PAR endpoint over **mutual TLS**, with a
   **private_key_jwt** client assertion. The request also carries:
   - PKCE (S256);
   - `nonce` and `state`;
   - a `purpose`;
   - essential claims `given_name`, `family_name`, `birthdate` and `txn`.
3. The buyer approves at their bank and comes back to `/verification/connectid/callback`.
4. Soldly swaps the code at the token endpoint (mutual TLS, client assertion, PKCE verifier) for the
   ID token. It verifies the token against the bank's JWKS (PS256, RS256 or ES256) and checks the
   issuer, audience, nonce and expiry.

**PS256 signing:** this is written in-house (`Pss`, RFC 8017 9.1), because PHP's OpenSSL functions
only sign with PKCS#1 v1.5. The tests cross-check it against OpenSSL's own PSS in both directions.

**Before launch (Wes and the ConnectID onboarding team):**
- Sign the ConnectID relying party agreement and complete onboarding.
- Register Soldly's redirect URI.
- Get these issued, and set the environment values:
  - the client ID;
  - the signing key and its `kid`: `CONNECTID_SIGNING_KEY`, `CONNECTID_SIGNING_KID`;
  - the transport certificate and key: `CONNECTID_TRANSPORT_CERT`, `CONNECTID_TRANSPORT_KEY`;
  - the ConnectID CA: `CONNECTID_CA_CERT`.
- Run the ConnectID conformance tests in the sandbox, then switch to production.

## Document check (driver licence or passport)

This is for buyers whose bank isn't on ConnectID. It works through a hosted provider connected to
the government Document Verification Service. The provider is still to be chosen on price
(decision 4: for example GBG greenID or IDVerse).

`HostedDocumentCheck` implements the `DocumentCheck` contract:

- **Start:** `POST {SOLDLY_DOCUMENT_CHECK_URL}/sessions` with a bearer key. The body is
  `{reference, documents, country: AU, return_url, callback_url, retain_images: false}`, and the
  response is `{url}`. The buyer is sent to `url`.
- **Result:** the provider posts to `/webhooks/verification/document` with an `X-Signature` header
  (HMAC-SHA256 of the body with `SOLDLY_DOCUMENT_CHECK_SECRET`). The body is
  `{reference, result: verified|failed, given_name, family_name, date_of_birth, id}`.

When the provider is chosen, map its request and result fields in this one class (or add a second
driver and bind it in `AppServiceProvider`). Ask the provider not to keep images after the check.

## Finance proof

The buyer uploads a pre-approval letter or proof of funds (PDF, JPG or PNG, up to 10 MB). Amazon
Bedrock in Sydney (`AI_MODEL_FINANCE`) reads the lender, amount, expiry and names.

**Name check:** the name must match the verified ID, or the names on the offer. Matching ignores
titles and initials.

**What the seller sees:** only a badge that says exactly what was checked, for example "Pre-approval
letter seen: Westpac, covers this offer, expires 3 Mar. Not confirmed with the lender." The amount
is shown only if the buyer chooses.

**When things are removed:**
- The badge disappears when the pre-approval expires.
- Files are deleted after 90 days (`soldly:inbox:retention`, daily), or whenever the buyer
  deletes them.

## Cost

ID checks are free for buyers.

- **Agencies:** each check counts against the agency's monthly allowance. The defaults are Pro 20
  and Network 60, set in `id_checks` settings. Checks beyond the allowance are billed at $2.50 on
  the next invoice, by `soldly:messaging:bill` on the 1st.
- **Private sellers:** checks are included in the package and recorded per listing.
- **Repeat checks:** a buyer who is already verified is not charged again.
