# The agent copilot (Sprint 14.5)

The copilot drafts, summarises and suggests. **It never sends anything and never decides anything.**
The agent reads every draft, edits it if needed and sends it themselves (decision 3). The only thing
the copilot produces on its own is the morning brief, which goes to the agent alone.

## What it does

| Where | What | Counts towards the allowance |
|---|---|---|
| Inbox reply box | **Draft a reply** in the agency's tone (brand kit `tone`), from the listing and the conversation | Yes |
| Inspection page | **Who to follow up first**: buyers ranked by interest rating, price questions and repeat visits, each with a draft text or email | Yes |
| Offers room | **Summary for the vendor**: every current offer side by side in plain words; never recommends one | Yes |
| Prospect page and My day | **Notes after a call or appraisal**, typed or spoken: tidy note, tasks with dates, suggested stage and next step. Nothing is saved until the agent ticks it | Yes |
| Copilot panel (every agent and agency page) | Questions about the page being viewed | Yes |
| Copilot panel | **Plain-language searches** of the agent's own records ("who inspected 12 Smith St but hasn't made an offer?"), which can be saved | No |
| My day and 7am email | **Morning brief**: the five things that matter most today, each with its reason and link, and a paragraph per appointment | No |

## Guard rails (`App\Domain\Copilot\Guard`)

- **Sources**: every answer lists the Soldly records it was written from, with links.
- **Permissions**: the copilot reads only what the agent's role allows: `ActionDashboard::listingIds`,
  `InboxAccess`, `InspectionAccess` and the pipeline's agent scope. Searches are run by Soldly, not by
  the model; the model only picks one of six fixed search types.
- **Figures**: dollar figures in an answer that don't match the records (price guide, offers,
  deposits) are replaced with "[check the figure in Soldly]", and the agent is told.
- **Advice**: legal, tax and finance questions (contracts, stamp duty, loans, cooling-off and similar)
  aren't sent to the model; the answer points to a conveyancer or adviser.
- **No underquoting**: the system prompt forbids prices below the advertised guide.

## Allowance and top-ups (decision 4)

Per agent per month: Starter 100, Pro 500, Network 1,500 (`config/copilot.php`). Searches and the
brief don't count. When an agent runs out, the agency's top-up pool is used. A principal buys a
top-up (500 requests for $25) on **Team → Copilot use**; it is added to the next Stripe invoice as an
invoice item, and is removed again if Stripe refuses it. The same page shows each agent's use and how
often drafts were used, edited or thrown away.

## Voice notes (decision 8)

Only the agent's own summary after a call, never a recorded call. The browser records the note; Soldly
puts it in an S3 bucket in Sydney (`ap-southeast-2`), starts an Amazon Transcribe job (`en-AU`),
polls it (`CheckVoiceNote`, every 5 seconds, up to about 3 minutes), then deletes the audio and the
job. Set `TRANSCRIBE_DRIVER=aws`, `TRANSCRIBE_BUCKET`, `TRANSCRIBE_ACCESS_KEY_ID` and `TRANSCRIBE_SECRET_ACCESS_KEY`. Give the
bucket a 1-day lifecycle rule and default encryption. Until then, voice notes are hidden and agents type.

## Retention

`soldly:copilot` (daily, 3:20am Sydney) clears prompts, answers and details older than 30 days; the
counts stay for usage. `soldly:copilot --brief` runs at 7am Sydney and emails a brief only to agents
with something on that day, once a day.

## Before launch

- Bedrock model access in Sydney for `copilot.model` and `copilot.fast_model`.
- Transcribe bucket, IAM user limited to that bucket and Transcribe, lifecycle rule.
- Stripe price check for the top-up pack with Wes.
- Lawyer review of the privacy wording (already published under "Computer programs that help make decisions").
