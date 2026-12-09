# SMS and WhatsApp (Sprint 6.2)

Soldly texts and WhatsApps buyers through Twilio's Australian region (AU1). Requests go to the
Sydney edge (`https://api.sydney.au1.twilio.com`), so message data is processed and stored in
Australia.

## Set-up

1. Create the Twilio account and an **AU1** API region; buy an Australian mobile number that can
   send and receive SMS. Register a WhatsApp sender for Soldly (Meta business verification).
2. Environment: `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN` (the AU1 credentials),
   `TWILIO_SMS_FROM` (+614…), `TWILIO_WHATSAPP_FROM` (+614…), and
   `TWILIO_WHATSAPP_REOPEN_TEMPLATE` (the Content SID of the approved template below).
3. On the number and the WhatsApp sender, set the incoming message webhook to
   `https://soldly.com.au/webhooks/twilio/messages` (POST). Delivery reports go to
   `/webhooks/twilio/status` automatically. Both check Twilio's signature.
4. WhatsApp template (utility category) for replies sent more than 24 hours after the buyer's last
   WhatsApp message: "{{1}} has replied to your enquiry about {{2}}. Reply to this message to read
   it." Soldly sends the reply itself as soon as the buyer answers.
5. **Sender ID:** register "Soldly" on the ACMA SMS Sender ID Register through Twilio (Soldly's ABN
   and an authorised person). Until `SOLDLY_SMS_SENDER_ID_REGISTERED=true`, one-way messages
   (inspection reminders) go from the Soldly number so they are not shown as "Unverified".

## Rules Soldly applies

- Only Australian mobiles are texted. A buyer who replies STOP (or UNSUBSCRIBE, CANCEL, END, QUIT)
  gets no more texts or WhatsApp messages from anyone on Soldly; START turns them back on.
- Every text ends with who sent it, for example "– Seller of 12 Harbour St (Soldly)".
- Automated messages (reminders, follow-ups) wait outside 8pm–8am Sydney time; replies typed by a
  person go straight away.
- Texts back to Soldly's number join the most recent conversation that texted that mobile (or the
  most recent conversation with that buyer) from the last 30 days.

## Allowances and billing

- Agency plans include messages each month (defaults: Starter 500, Pro 2,000, Network 5,000).
  Each SMS part and each WhatsApp message counts as one. On the 1st, the previous month's messages
  beyond the allowance are added to the agency's next Stripe invoice (defaults 8c per SMS part,
  10c per WhatsApp, including GST).
- A private sale includes up to 300 messages (fair use); after that the seller is asked to reply
  by email.
- The Soldly team changes all of these in Admin → Plans and pricing.
