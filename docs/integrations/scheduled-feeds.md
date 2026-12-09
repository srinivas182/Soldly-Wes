# Scheduled feeds (Sprint 13.3)

Agencies set feeds up at `/agency/feeds`. Each feed is a complete file of the agency's listings,
made on a schedule (every 15 minutes, hourly or daily) by `soldly:feeds:run`, which runs every
five minutes.

- **Formats:** REAXML (the portal exporter), Juwai XML (US dollars at the Reserve Bank rate,
  homes for sale only) and JSON (the API v2 listing shape).
- **Delivery:** a private pull address (`/feeds/<token>.xml|json`, which serves the last file
  made), FTPS (PHP `ftp`), or SFTP (PHP `ssh2`, which must be installed on the servers first).
  Uploads go under a `.part` name and are then renamed, so receivers never read half a file. An
  optional ZIP of photos goes alongside.
- **Checks:** listings that fail Sprint 5's checks (for example, no photo, no address or no
  headline) or the format's own rules are left out. Each run logs them in plain English.
  Withdrawn listings stay in for 30 days, marked withdrawn, and so do sold ones if the agency
  ticks that option.
- **Failures:** after three failures in a row the principals are emailed. The next good run
  sets the feed back to normal.
- **Exchange rate:** `soldly:feeds:run --rates` reads the Reserve Bank's daily rates feed at
  17:10 Sydney time. Until the first rate is stored, `FEEDS_FALLBACK_AUD_USD` is used.
- **Juwai's element names:** these follow Juwai's published guide. Juwai confirms the feed with a
  test agency before launch.
