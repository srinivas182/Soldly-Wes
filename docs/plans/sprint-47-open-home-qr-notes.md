# Sprint 47 (Open Home QR and buyer leads): owner notes before the plan

Wes, 15 Dec 2026:

- When an agent is selling the home, the agent coordinates inspection times with the seller.
- Private sellers set their own open inspections and private inspections.
- Many people can attend an open. Several agents can attend the same open, and each can register the people
  attending (each registration is credited to the agent who took it).
- Everyone who attends an open or a private inspection is added to that property as an enquiry, marked
  "Open inspection attendee" or "Private inspection attendee", visible in the property's admin and back office.

Today (code check, 15 Dec): check-in creates a CRM contact and an attendance record, but no enquiry, and does not
record which agent registered the person. Sprint 47 adds both.

Srini, 15 Dec 2026: keep "which agent" on every attendee and enquiry (never removed), so the agency can see which
agents are active and what each brings in (attendees registered, opens run, enquiries, scores). Fix the gaps found
above (attendee enquiries, agent credit) as part of Sprint 47.
