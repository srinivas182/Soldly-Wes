# Inbox email: sending and receiving (Sprint 6.1)

Soldly sends replies to buyers from its own address in the agency's or seller's name, and receives
emails for two kinds of address on the inbound domain (for example `in.soldly.com.au`):

| Address | Used for |
| --- | --- |
| `c-<token>@in.soldly.com.au` | Reply-To on every message to a buyer and on every enquiry email to a seller or agent. A buyer's answer joins the conversation; a seller's or agent's answer (from the email address on their Soldly account) is sent on to the buyer. |
| `listing-<id>@in.soldly.com.au` | The contact email in Soldly's REAXML (`SOLDLY_ENQUIRY_RELAY_DOMAIN`). Portals that only send enquiry emails (view.com.au, REIWA and others) send them here; they become enquiries and conversations. |

## Amazon SES set-up (Sydney, ap-southeast-2)

1. Verify the inbound domain in SES (ap-southeast-2) and set its MX record to
   `10 inbound-smtp.ap-southeast-2.amazonaws.com`.
2. Create an SNS topic in ap-southeast-2 and an HTTPS subscription to
   `https://soldly.com.au/webhooks/inbound/email`. Soldly confirms the subscription itself.
3. Receipt rule for the domain, in this order:
   - S3 action to a bucket in ap-southeast-2 (prefix `in/`), with the SNS topic, so emails of any
     size are kept and Soldly reads them with `SOLDLY_INBOUND_S3_KEY` and `SOLDLY_INBOUND_S3_SECRET`
     (read-only on that bucket);
   - or, for a simpler start, an SNS action with Base64 encoding (emails up to 150 KB arrive inside
     the notification).
   - Turn on spam and virus scanning in the rule.
4. Environment: `SOLDLY_INBOUND_DOMAIN`, `SOLDLY_ENQUIRY_RELAY_DOMAIN` (same domain),
   `SOLDLY_INBOUND_SNS_TOPIC` (the topic ARN), and the S3 keys if the S3 action is used.
5. Lifecycle rule on the bucket: delete objects after 30 days (the conversation keeps the text).

## What Soldly checks

- The SNS signature, using a certificate served by `sns.<region>.amazonaws.com` only, and that the
  topic is Soldly's.
- Each SES message is handled once.
- Automatic replies (`Auto-Submitted`, `Precedence: bulk/auto_reply`, `X-Autoreply`) and Soldly's
  own emails are ignored, so out-of-office replies never loop.
- A reply from an address other than the buyer's is kept, marked "sent from a different email
  address", and not trusted as the buyer.
