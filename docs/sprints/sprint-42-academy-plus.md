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
