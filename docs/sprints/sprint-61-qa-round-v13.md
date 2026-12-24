# Sprint 61: QA round v13 (Agency Journey Observations, 24 Dec 2026)

23 observations (number 4 appears twice). Each is checked against the code; the status is in the retest report.

## 61.1 New leads
- Obs 12: the person filter shows names, with the role when it isn't agent ("Priya Shah (principal)"); "Everyone".
- Obs 13: filtering to someone with no leads keeps the numbers, tabs and filters, with "No leads waiting for …" and "Show everyone".
- Obs 14: both sorts are worked out on the page: Due first (overdue, nearest reply time, newest) and Newest first.
- Obs 20: menu counts also refresh the moment you come back to the tab (they already refreshed every minute).
- Obs 21: someone already on the pipeline shows "Open seller prospect" instead of "Make a seller prospect".
- Obs 23: the message is read for buying or selling. Buyers get "Save as a buyer" (saved in Contacts as a buyer) and no seller action; sellers get "Make a seller prospect"; unclear messages get both.
  Market check: Rex and VaultRE make the agent classify every web enquiry by hand; Mantis has no buyer/seller split on enquiries. Reading intent and offering the right button removes a step.

## 61.2 Navigation and layout
- Obs 7: the little up/down arrows beside tab rows (a scrollbar on Windows) are hidden; the tabs still scroll sideways on small screens.
- Obs 11: Portals and integrations uses the same underline tabs as Brand and marketing; Switch to Soldly sits apart as a link.
- Obs 16: Ads keeps the Brand and marketing heading and tabs.
- Obs 10: AI credits move from the sidebar to a small pill in the top bar.
- Obs 15: Buyer leads' "Clear" shows only when a filter is set.
- Obs 17: package actions sit in the same row on every package.
- Obs 18: Invite people opens in a focused dialog.

## 61.3 Agent dashboard, chat and the demo banner
- Obs 19: My day gets a clear order: what needs you now (leads, today's bookings, tasks), then the week (inspections, pipeline), then results.
- Obs 22: after one booking, the chat's contact form says it is using the details from before, with "Not you? Clear".
- Obs 6: the demo banner only says AI answers are samples when AI is actually off; HQ's platform health shows which.

## Already fixed before this round (retest)
Obs 1 (Sprint 54.1), 2 (54.1), 3 (54.1), 4 (54.1), 5 (58.3: the menu is the same everywhere; groups open for the page you're on), 8 and 9 (58.3).
