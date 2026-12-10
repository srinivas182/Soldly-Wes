# Sprint 18: agent networks

Status: **approved by the owner on 10 December 2026; to be built after Sprints 16 and 17.**
A detailed specification, with the market comparison refreshed, is written at the start of the
sprint, as with every sprint.

## Why

Wes pointed to Oxbridge Global Real Estate (Milton, Queensland) as a model. Dave Mason at Mantis
says Oxbridge runs about 700 agents on MantisProperty and has spread into the US. Wes likes the
principle but not their website. Oxbridge works as a network, or "cloud brokerage", like eXp:

- agents join as members, associates or partners, and can stay with their current agency;
- they earn extra income by selling and referring buyers to shared development projects;
- everyone works from one CRM, and each agent has their own website and login;
- Oxbridge says its platform sends listings to more than 225 international portals, and it also
  offers finance, migration and insurance.

Soldly's Network plan already covers groups and franchises: unlimited offices and team, group
reporting, the Feed API, and CRM sync. Sprint 18 adds what a network of independent agents needs,
with private sellers as the extra that neither Oxbridge nor Mantis has.

## Scope

1. **Independent agents.**
   - Agents join a network and pay their own monthly fee by Stripe, instead of the agency paying
     for every seat.
   - A licence check for each agent: the agent's own licence, or working under the network's
     licence where the state allows it.
   - Agents can keep their own agency for other work.
2. **A personal website for every agent,** under the network's brand:
   - their listings, sold results, reviews (Sprint 17.2), contact form and appraisal request;
   - on the network's domain, such as `network.com.au/jane-smith`, or the agent's own domain.
3. **Referrals and revenue share.**
   - Agents refer buyers, sellers and new agents.
   - Each referral is tracked to the sale or the agent's fees, and pays out a share by the
     network's rules, through Stripe Connect.
   - Agents get a dashboard of their referrals and earnings, and the network gets a statement.
4. **Shared project stock.**
   - Off-the-plan and new developments, loaded by the network or a developer partner.
   - Any agent in the network can sell them, with commission rules for each project.
   - Lot availability, holds and reservations.
   - Developers have their own login to see sales progress.
5. **International reach.**
   - Feeds to overseas portals, building on Juwai (Sprint 13) and the scheduled XML feeds.
   - Listings in more than one currency and language.
   - Settings for the United States (states, licensing and units), so a network can work in
     both countries.
6. **Network admin.**
   - Recruiting and onboarding new agents, with agreements signed online (Sprint 8 e-sign).
   - Each agent's compliance and licence expiry.
   - Performance across the network: listings, sales, response times and reviews.
   - Fees owed, and suspending or offboarding an agent.

## Sub-sprints (proposed)

| Sub-sprint | Branch | Scope |
| --- | --- | --- |
| 18.1 | `sprint-18.1-independent-agents` | Network membership, agent billing, licence checks |
| 18.2 | `sprint-18.2-agent-websites` | Agent websites under the network brand |
| 18.3 | `sprint-18.3-referrals-revenue-share` | Referrals, revenue share, Stripe Connect payouts |
| 18.4 | `sprint-18.4-projects` | Shared project stock, lots, reservations, developer login |
| 18.5 | `sprint-18.5-international` | Overseas portals, currencies and languages, US settings |
| 18.6 | `sprint-18.6-network-admin` | Recruiting, onboarding, compliance, performance, fees |

## Questions for the start of the sprint

- Revenue-share rules: how many levels, and paid from the network's share or the agent's.
  Multi-level revenue share needs legal review, so that it is a referral program and not a
  pyramid scheme under the Competition and Consumer Act.
- Licensing: which states allow agents to work under a network's licence, and the network's
  supervision duties.
- Which overseas portals come first, and whether the US launch needs MLS access through a partner.
- Whether a prospect like Oxbridge would move from Mantis. If so, the Mantis import tool
  ("Switch to Soldly", Sprint 5) needs network-wide imports.
