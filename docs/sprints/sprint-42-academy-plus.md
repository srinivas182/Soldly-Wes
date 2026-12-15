# Sprint 42: Academy that agents love, and a daily coach

Owner decisions (15 Dec 2026): all recommendations agreed. Seven default courses become Australia-specific with
five video lessons each; quizzes and practice get harder as people answer well and never repeat; HQ builds courses
in one click (scripts, HeyGen videos, quizzes, practice); videos are stored in DigitalOcean Spaces (Sydney) behind
its CDN; HeyGen is set up under Integrations with an avatar and voice picker; a daily coach (tip of the day in the
back office, morning phone tip, evening cheer on real wins) and a 15-day recognition modal (Soldly to agencies,
agency to agents), on by default with HQ, agency and personal switches. Sprint 42 goes first, then 43–46.

Sub-sprints: 42.1 Academy home and Australian courses · 42.2 adaptive question bank · 42.3 practice levels and
personas · 42.4 one-click builder with HeyGen · 42.5 the video library · 42.6 daily coach · 42.7 recognition.

## 42.1 Academy home and Australian courses

### What the leaders do

| Who | Strength | Weakness for our agents |
| --- | --- | --- |
| LinkedIn Learning, Coursera | "Continue" at the top, weekly goals, learning paths, certificates on the profile | Generic; nothing about Australian real estate |
| Duolingo | Streaks and small daily goals keep people coming back | Can feel childish if overdone |
| Real Estate Gym, Josh Phegan | Strong Australian real estate video libraries | Long library pages with no sense of progress; separate subscription and login |
| Domain Agent Toolkit | Short videos | No path, no progress, no practice |

### What we build

- **Academy home**: a "Continue where you left off" panel with the next lesson and progress; a strip with courses
  finished, lessons this week against a weekly goal (default 3, the agent can change it), learning streak in days
  (a day counts with a finished lesson or a practice session) and practice average; the "First 30 days" learning
  path as numbered steps; topic chips to filter; course cards with a cover, level, lessons, minutes and progress,
  in a grid that uses the width on desktop and a single column on phones; finished courses show "Certificate".
- **Course page**: progress ring, "What you'll learn" points, lessons with a video badge, minutes and best score.
- **Australian courses**: each starter course now has five lessons written for Australian agents, with state
  differences where they matter (Victoria's Statement of Information, underquoting rules in NSW and Victoria,
  Queensland's auction price rules and seller disclosure, cooling-off periods by state) and Australian buyer types
  and portals. Law points always point people to the current rules from their state's regulator, and the content
  carries a "Last checked" date so a licensed trainer can review it.
- **Safe upgrade of the live courses**: starter courses carry a key and version. The deploy command upgrades a
  starter course in place only if HQ hasn't edited it; lessons keep their IDs (so progress is kept) and the new
  lessons are added. Courses HQ has edited are never overwritten.

## 42.2 Adaptive question bank that never repeats

### What the leaders do

| Who | Strength | Weakness for our agents |
| --- | --- | --- |
| Duolingo, Khan Academy | Questions adapt: right answers move you up, mistakes come back later in a new form | Not real estate |
| Quizlet, Kahoot | Big question banks, quick to play | Same questions again and again; no difficulty path |
| LMS quizzes (LinkedIn Learning, most RTOs) | Fixed end-of-lesson quiz | Learn the answers, not the skill; repeats on retry |

### What we build

- **Three levels per question**: easy, medium and hard. Every lesson has a bank: the starter library ships at
  least 5 questions per lesson across the three levels (175 in all), and the bank grows.
- **Adapts as you answer**: each quiz serves 3 questions at the person's level for that lesson. A right answer
  moves them up a level; a wrong one moves them down, and the point comes back later as a different question.
- **Never the same question twice once answered correctly.** Questions answered wrongly can return after others.
  When someone has answered every question correctly, the lesson shows "Mastered".
- **The served quiz is remembered on the server**, so marking is only against what was actually asked.
- **AI keeps the bank fresh**: when a lesson's unseen questions run low, the AI writes new ones at the levels
  needed from the lesson text. They go into HQ's "Questions to review" list and only go live when HQ approves.
  HQ can also ask for more questions for any lesson and level in one click. Agency courses work the same way for
  the agency's own reviewer.
- Each answer is stored (person, question, right or wrong, when) for mastery, team progress and 42.6's daily tips.

## 42.3 Practice levels, course scenarios and real variety

### What the leaders do

| Who | Strength | Weakness for our agents |
| --- | --- | --- |
| Second Nature, Hyperbound | AI role-play with scoring, custom personas | US sales scripts; personas repeat; priced per seat |
| Yoodli | Speaking practice with feedback | General communication, not real estate situations |
| Real estate coaching (role-play in the office) | Realistic, local | Depends on a coach's time; rarely varied or measured |

### What we build

- **21 scenarios, 3 for each course**, so practice follows what was just learnt: appraisal, fee objection,
  competing agents; campaign update, price conversation, settlement delay; buyer's low offer, passed in at
  auction, several offers; qualifying a buyer, a nervous first-home buyer, an investor; marketing and styling,
  styling objection, premium portal listing; market questions, a buyer worried about rates, a vendor quoting city
  clearance rates; job interview, 90-day review, and the principal interviewing a candidate.
- **Levels you unlock**: easy is open; realistic unlocks after two sessions in a row scoring 75 or more on easy,
  and tough after two in a row on realistic. Each scenario shows its best score and a lock until it's earned.
- **Never the same conversation**: each session mixes a different anonymised real listing, a different kind of
  person (first-home buyer couple, investor, downsizer, separating couple, executor of an estate, busy
  professional, retiree, sceptical engineer, owner living overseas) and a different first name, avoiding the
  person type used last time on that scenario.
- **Conversations handled**: a running count of finished practice sessions on the practice page and Academy home,
  and in team progress.
- The course page's "Practise what you learn" opens that course's scenarios.

## 42.4 One-click course builder with HeyGen videos

### What the leaders do

| Who | Strength | Weakness for our agents |
| --- | --- | --- |
| Synthesia, HeyGen (on their own) | Lifelike presenters from a script | A separate tool: export, upload, link; no quizzes, practice or progress |
| Coursebox, Mindsmith and other AI course tools | Draft courses and quizzes from a prompt | Generic; no video presenter; no practice; another login |
| Agency training libraries | Real trainers on video | Expensive to film; out of date fast; can't be changed |

### What we build

- **HeyGen under Admin → Integrations**: paste the API key (never in chat), test it. Then **Admin → Academy →
  Presenter** shows HeyGen's presenters with their preview pictures and voices with audio samples (filter to
  Australian voices), as in Julo. HQ picks one presenter and voice for every Academy video.
- **Scripts**: every lesson gets a video script. "Write script with AI" drafts a spoken script from the lesson
  (about 140 words a minute, Australian, no headings); HQ edits it in the lesson form.
- **Make video**: per lesson, or "Make all videos" for a course. HeyGen renders in the background; the lesson shows
  Queued, Rendering, Ready or Failed (with the reason). The estimated minutes and cost are shown before starting.
- **Stored in Australia, delivered fast**: finished videos and thumbnails are copied from HeyGen into our
  DigitalOcean Spaces bucket in Sydney and played from the Spaces CDN (a "CDN address" field is added to the
  Spaces integration). On the droplet store they're served locally. Agents watch in our own player, with the
  thumbnail as the poster.
- **One click**: the AI course builder now also writes each lesson's script, its quiz bank at three levels
  (2 easy, 2 medium, 2 hard) and three practice scenarios for the course, in the background, and can make all the
  videos straight away if HQ ticks "Make the videos too". The course stays a draft until HQ publishes it.
- **Course scenarios**: courses can carry their own practice scenarios (shown on the practice page with the
  course), so new courses get practice too. Agencies' AI builder gets scripts, questions and scenarios; videos stay
  HQ-only for now because each one costs real money.

## Between 42.4 and 42.5: "Ask Soldly" everywhere (owner request, 15 Dec 2026)

- One name for the AI assistant: the back-office "Copilot" is now "Ask {brand}" (button, panel, AI credits,
  pricing, plan switches, feature catalogue, guided tour). The brand comes from .env.
- Super admins get Ask {brand} in the admin: answers from a live snapshot (agencies, subscriptions and trials,
  plans, people, listings, enquiries, demos, website chats, referrals and commission, AI credits, Academy) and an
  admin map for "how do I…". Read-only, not charged to any agency, super admins only.
- The website bot: leads with an answer; for "how much could I save?" asks for current monthly costs and team size,
  then compares with real plan prices and shows the working; makes clear agencies set their own private-sale
  packages (Soldly's own seller prices aren't what an agency charges); buttons only at the end (dangling lead-ins
  removed); **bold** and "- " lists rendered as formatting (never HTML); tappable starter questions.

## 42.5 The Australian video library

### What the leaders do

| Who | Strength | Weakness for our agents |
| --- | --- | --- |
| Training libraries (Real Estate Gym etc.) | Polished filmed videos | Slow and costly to update when rules change; no sign-off trail |
| AI video tools (Synthesia, HeyGen apps) | Fast production | Nothing stops unchecked legal content being published |

### What we build

- **Library board** (Admin → Academy → Video library): every starter course with lessons, scripts written, videos
  ready, minutes and estimated HeyGen cost, and its legal sign-off.
- **Prepare the starter library**: one button; the AI writes presenter scripts for every starter lesson that has
  none, in the background (never overwriting a script HQ wrote).
- **Sign-off before filming**: each course records "Checked by <name> on <date>". "Make all videos" (and single
  videos) for starter courses stay locked until the course is signed off; changing a course's content clears the
  sign-off so it's checked again. Every sign-off is in the audit log.
- Videos are then made with the presenter chosen in 42.4 and stored in Sydney (Spaces CDN).

## 42.6 The daily coach

### What the leaders do

| Who | Strength | Weakness for our agents |
| --- | --- | --- |
| Mantis | Clean vendor and listing tools | No coaching or daily nudges for agents at all |
| Rex / VaultRE / AgentBox | Task lists and reminders | Reminders are chores, not coaching; nothing personal, nothing celebrates a win |
| Coaching apps (Tom Panos, Real Estate Gym) | Motivating daily content | Generic: not built from the agent's own day; a separate app to open |
| Habit apps (Duolingo, Strava) | A small daily prompt and visible streaks | Not real estate; we borrow the habit loop |

### What we build

- **Tip of the day in the back office** (agents and agency staff): a pop-up on the first visit each day, or a card
  at the top of the page, or off; chosen per person (the pop-up offers "Show as a card instead"). On the first
  visit, when the guided tour is still to run, the tip waits as a card so the two never clash.
- **Personalised but safe**: the tip is written once a day from the person's own day (open homes today,
  enquiries not yet replied to, quiet listings, the next Academy lesson and streak) on top of a curated library of
  34 Australian tips. No buyer or vendor names are sent to the AI. If the AI is off, fails, gives contact details or
  runs long, the library tip is used: there is always a tip.
- **Morning tip on the phone**: web push at the person's chosen time (default 7:30) in their own state's time zone,
  once a day; weekends off by default.
- **Evening well done** (default 6:30 pm): only when the day had a real win (a listing went live, an offer
  accepted, a sale, an Academy lesson, a practice session or a best practice score). Nothing is invented: no win,
  no message.
- **Switches**: HQ (Admin → Academy), the agency principal (for the team) and each person (Daily coach settings),
  all on by default.
- **Phones**: "Turn on notifications on this device", with Add to Home Screen steps on iPhone.
- Scheduler: `soldly:coach:send` every 15 minutes.

## 42.7 Fortnightly recognition

### What the leaders do

| Who | Strength | Weakness for our agents |
| --- | --- | --- |
| Mantis, Rex, VaultRE, AgentBox | Sales and KPI reports for principals | Reports, not recognition: nothing reaches the agent, nothing personal |
| Leaderboard tools (Rank, Ascent) | Public rankings | Rankings motivate the top few and discourage everyone else |
| Franchise groups | Awards nights and emails | Once or twice a year, generic, and slow |

### What we build

- **Periods**: the 1st–15th and the 16th–end of each month (Sydney). `soldly:recognition:prepare` runs daily at 6:10 am
  and writes notes only on the 1st and the 16th; running it twice changes nothing.
- **From {brand} HQ to the agency**: team totals for the fortnight (new listings and sales counted once per listing,
  offers accepted, open homes, enquiries answered, lessons, AI practice) and how many people had wins. Shown as a
  pop-up to principals and admins the next time they open the back office.
- **From the principal to each agent**: a draft for each agent with real wins, from their own numbers. The principal
  adds an optional personal line (300 characters) and sends it, signed with their name (Agency → Academy →
  Recognition). The agent sees it as a pop-up once. Every send is in the audit log.
- **No rankings and no empty praise**: people with no wins get no note; nothing is compared across people.
- **Switches**: HQ (Admin → Academy) and agency, both on by default.
- The pop-up never clashes with the first-visit guided tour, and today's coach tip stays a card when a recognition shows.
