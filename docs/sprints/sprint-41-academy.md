# Sprint 41: Academy (courses, AI course builder, AI simulator)

Owner decisions (15 Dec 2026):

- The Academy is on by default for every agency package. It covers videos and training on all aspects of selling,
  negotiation, upselling services, market conditions and interviews.
- Videos are YouTube or Vimeo links (no video hosting).
- Courses are written by HQ. HQ has an AI course builder.
- If HQ switches it on for an agency, that agency can add its own courses. Its agents see HQ's common courses plus
  their own agency's courses. Agencies never see other agencies' courses.
- The simulator role-plays with AI-generated, real-time examples. One session costs 1 AI credit from the agency's
  balance (Sprint 39).

## What the market does

| Who | What they offer | Where it falls short for our agents |
| --- | --- | --- |
| Mantis | No training. The vendor guides are for sellers only. | Agents learn somewhere else. |
| Rex, VaultRE, AgentBox | No built-in training, only CRM help centres. | Training sits outside the tools agents use every day. |
| Domain Agent Toolkit | Short videos with Josh Phegan, mostly about selling Domain's products. | No path, quizzes or progress; it's a marketing channel. |
| Real Estate Gym (Tom Panos), Josh Phegan, Real Estate Club | Strong coaching video libraries and live coaching, by subscription. | Separate subscription; principals can't see team progress inside their CRM; no practice. |
| LJ Hooker, Ray White networks | Structured programmes, coaching and mentoring for their own network. | Only for franchise members. |
| Entry Education | Accredited licensing courses (CPP41419 etc.). | Compliance-focused; no ongoing sales skills or practice. |
| Second Nature, Hyperbound, Yoodli | AI role-play with scoring for sales teams. | Built for SaaS sales, US-priced per seat, not real estate; no listings context. |

## What we build: parity plus

Parity: video lessons, written lessons, quizzes, progress tracking, certificates, team progress for principals.

Additions that fix the gaps:

1. **Inside the back office**: no second login or subscription. Included in every agency package.
2. **Australian real estate syllabus out of the box**: six HQ starter courses (prospecting and appraisals,
   vendor conversations, buyer handling, negotiation, upselling services such as styling and marketing packages,
   market conditions, and recruitment interviews). HQ edits them like any course.
3. **AI course builder for HQ (and agencies HQ allows)**: give a topic, audience and number of lessons; AI drafts the
   outline, lesson text and quiz. Nothing goes live until a person reviews and publishes it. Drafts are marked "AI
   draft" until edited. It uses the same AI client and wording checks as the listing writer.
4. **AI simulator with real examples**: an agent picks a scenario (vendor appraisal, price objection, buyer
   negotiation, upselling, job interview) and a difficulty. The AI plays the vendor, buyer or interviewer, built from
   an anonymised, real listing in the agent's own area when one exists (suburb, type, bedrooms, price guide;
   never names, addresses or contact details). After 6–12 turns, or when the agent ends it, the AI scores the session
   out of 100 on rapport, discovery, value, objection handling and closing, with three specific things to do better.
   1 AI credit per session; if there are no credits, the agent is told plainly and offered the top-up link (principal).
5. **Team progress for principals**: who has finished what, quiz scores, simulator scores and practice count.
   Agents see their own progress only.
6. **Agency courses**: HQ switch per agency ("Can add own courses"). Agency courses are scoped by `agency_id` and
   shown in a separate "From your agency" section.

## Sub-sprints

- **41.1 Courses and lessons**: tables `academy_courses` (agency_id nullable = HQ, title, slug, summary, topic,
  level, status draft/published, ai_draft flag, position), `academy_lessons` (course_id, title, body markdown,
  video_url YouTube/Vimeo only, minutes, position), `academy_quiz_questions` (lesson_id, question, options json,
  answer index, explanation), `academy_progress` (user_id, lesson_id, completed_at, quiz_score). Agent and agency
  Academy pages (course list, course, lesson with privacy-friendly embeds via youtube-nocookie.com and Vimeo
  dnt=1, quiz, mark complete). HQ Admin → Academy editor. Starter courses seeded by a command. Setting
  `academy.enabled` (default on).
- **41.2 AI course builder**: HQ form (topic, audience, lessons 3–8, level). AI returns JSON; validated; saved as
  a draft course with `ai_draft`. Wording checks applied. HQ edits and publishes. HQ AI use is not charged to
  agencies.
- **41.3 AI simulator**: table `academy_sim_sessions` (agency_id, user_id, scenario, difficulty, persona json, turns
  json, score, feedback json, status). 1 AI credit on start (given back if the AI fails before the first reply).
  Up to 12 agent turns. Scoring on finish.
- **41.4 Team progress, certificates, agency courses**: principal Team progress page; printable certificate per
  completed course; HQ per-agency switch `academy_own_courses` on agencies; agency course editor (and AI builder,
  charged at 1 credit per draft, for agencies HQ allows); FeatureCatalogue lines.

## Rules

- Agency data is always scoped by `agency_id`; HQ courses have `agency_id` null.
- Only YouTube and Vimeo URLs are accepted; they are stored as the video ID and embedded with privacy settings.
- AI never sees personal data: simulator listings are reduced to suburb, property type, beds/baths, price guide
  and features.
- WCAG 2.2 AA: lesson videos have titles; quizzes are keyboard operable with visible results; the simulator is a
  plain chat with a live region.

## 41.2 delivered: AI course builder

- Admin → Academy → "Build a course with AI": what it should teach, topic, audience (new, experienced,
  principals), level, 3–8 lessons, optional notes. Uses the writer model through the Claude API.
- The reply is checked: malformed lessons and questions (answer out of range, too few options) are dropped; phone
  numbers, emails and links are taken out; minutes are kept between 2 and 30. Nothing is saved when the reply
  can't be used, and the person sees a plain error.
- The course is saved as a draft marked "AI draft". Editing it clears the mark; only a person can publish it.
- HQ's use isn't charged to any agency. Agencies get the same builder in 41.4 at 1 AI credit per draft.

## 41.3 delivered: AI simulator

- Academy → "Practise with AI" (agents and principals): six scenarios (listing appraisal, fee objection, price
  conversation, buyer negotiation, marketing and styling, job interview) at easy, realistic or tough.
- The AI plays the vendor, buyer or principal using an anonymised listing: the agency's own active, under-offer or
  sold homes first, then any live listing, then a typical home. Only suburb, state, type, rooms and price guide are
  used. Contact details are removed from AI lines.
- 1 AI credit is taken at the start and given back if the AI doesn't answer. No credits: a plain message and no
  session. Up to 12 messages; the session is scored automatically at the limit or when the agent finishes.
- The score is five areas out of 20 (rapport, questions and listening, showing value, handling concerns, next
  step), with what went well, three things to do better and a better line to try. Sessions are private to the
  person (principals see team results in 41.4). Credit use shows as "Academy practice".

## 41.4 delivered: team progress, certificates, agency courses

- Principals and admins: Academy → Team progress shows each active member's lessons and courses finished, quiz
  average, practice sessions and practice average, and when they last learnt. Agents can't open it.
- A certificate (printable, with a reference) once every lesson in a course is finished.
- HQ: Admin → Academy → "Agencies that can add their own courses" switches an agency on or off. Switching off
  takes the agency's published courses back to draft (nothing is deleted).
- Agencies HQ allows: Academy → "Your agency's courses" with the same editor as HQ and the AI builder at 1 AI
  credit per draft (given back if the AI fails). Their agents see HQ's courses plus the agency's own, under "From
  your agency". Other agencies never see them. "practice", "team" and "manage" are never used as course slugs.
