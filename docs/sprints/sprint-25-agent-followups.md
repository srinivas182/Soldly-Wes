# Sprint 25: the open points from the agent manual

The agent manual (v1.0) ended with three small open points. This sprint closes them before the
private seller manual.

## 25.1 Next steps, today's inspections and demo data

**Problems.**
- G-25: a prospect's "Next step" stayed "Call to book an appraisal" after the appraisal was booked and
  the proposal sent; the agent had to change it by hand.
- G-26: "Today's inspections" on My day left out an open home the agent hosts on someone else's
  listing (a Get Help job), although the Today timeline showed it.
- G-27 (demo): no demo buyer had agreed to marketing, so a demo campaign reached nobody; and the
  morning brief opened a fixed sample instead of being made from the day.

**Market leaders.** Rex and VaultRE suggest the next activity from each pipeline stage; AgentBox moves
the follow-up date on with the stage. Diaries in all of them show every appointment the agent hosts.

**What we build.**
- Each stage has a usual next step (for example "Prepare comparable sales for the appraisal", "Follow
  up the proposal"). When the stage changes, the next step moves on, due tomorrow, unless the agent
  wrote their own.
- Today's inspections includes inspections the agent hosts, whoever's listing it is.
- Demo: most demo buyers agreed to marketing at an open home; the demo no longer seeds today's brief,
  so "Show my brief" builds it from the day.

**Tests.** `AgentFollowupsTest`.
