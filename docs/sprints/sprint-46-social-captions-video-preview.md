# Sprint 46: AI social captions, slideshow videos and a preview before anything is posted

Status: complete (16 Dec 2026). Approved by the owner (15 Dec 2026), with these decisions: music is allowed but off by default (HQ uploads
royalty-free tracks only); hashtags go on Instagram only; the Appraisal QR goes on the video end card.
46.1 built (per-platform captions, tones, alt text, checks, seller copy panel). 46.2 built: vertical, square and
landscape videos; photo choice and order; 15/30/60 seconds; "Digitally altered" in the video; agent and Appraisal QR on
the end card (agency listings, can be turned off); HQ music library at Admin → Templates → Music for listing videos,
each track with a licence note, off by default. 46.3 built: phone-frame previews per post (Facebook, Instagram,
LinkedIn link card) cut at "…more", checklist (words and price rules, length and hashtag limits, image, altered cover
labelled, account connected), leave out or put back one post, choose or move the send time (next 30 days); private
sellers get the same previews with image and video downloads. Social images now say "Digitally altered" when the cover
photo was altered, and a plain listing link in a caption is swapped for the tracked campaign link.

Sub-sprints: 46.1 better AI captions, per platform · 46.2 slideshow videos in every shape · 46.3 see it before it
posts · 46.4 checks and the website.

What already exists (code check): just-listed / new price / open home / under offer / sold campaigns with one AI
caption from the listing facts and the brand voice, agent approval, scheduling and sending to connected Facebook
Pages, Instagram and LinkedIn, plus email and SMS; social images from the brand kit; a vertical listing reel
(1080×1920, no sound) remade when the listing changes.

## What the leaders do

| Who | Strength | Weakness |
| --- | --- | --- |
| Rex, VaultRE, AgentBox, Mantis | Templated "just listed / sold" posts and images | One caption for every platform; no preview of how it looks on each; videos left to outside tools |
| Canva, Realtair, outside video makers | Good-looking designs and videos | A separate tool: copy the listing in by hand, download, upload; nothing checks price rules or altered-photo labels |
| AI writing tools | Fast captions | Invent features ("stunning views") and break state price rules |

## 46.1 Better AI captions, per platform

- For each moment, AI writes a caption **for each platform**: Facebook (friendly, a little longer), Instagram (short,
  line breaks, 3–5 local hashtags such as #ManlyRealEstate), LinkedIn (professional, no emoji), plus a short SMS line.
- **Three tones to choose from** (warm, premium, straightforward) and "Write again"; the agent can edit any of them.
- **Only the facts**: the same rules as the listing writer (no invented features, price only as shown, state price
  rules), checked with the wording checks; problems are flagged before approval.
- **Alt text** for every image, written for screen readers (WCAG).
- Private sellers get the same captions with Copy buttons for posting on their own accounts.

## 46.2 Slideshow videos in every shape

- The listing reel also comes **square (1080×1080)** for feeds and **landscape (1920×1080)** for Facebook and
  YouTube, as well as the current vertical one.
- **Choose photos and order** (cover first by default) and the length (15, 30 or 60 seconds).
- **Captions in the video** (suburb, beds/baths/cars, price as shown, open-home time), readable with the sound off.
- **"Digitally altered" shown on altered photos** inside the video too, so videos stay honest.
- **Optional music** from a small royalty-free library HQ uploads (off by default), and an end card with the agent,
  their Appraisal QR and the agency brand.

## 46.3 See it before it posts

- Before approving, a **preview of each post as it will appear**: Facebook feed, Instagram feed and Reels, LinkedIn,
  on a phone frame, with the real image or video, the caption cut where the platform shows "…more", and the link.
- A short checklist: caption checks, price rules, altered-photo labels, image size and length limits per platform,
  connected account working. Approve one, or all at once; change the time.
- Private sellers see the same previews and download the image or video with the caption ready to paste.

## 46.4 Checks and the website

- Tests: captions per platform (fake AI), fallbacks, wording flags; video plans for each shape, altered labels and
  end card (fake renderer); previews and checklist; approvals.
- FeatureCatalogue: captions per platform, videos in every shape, preview before posting.

## Decisions (owner, 15 Dec 2026)

1. Music: allowed, from tracks HQ uploads with a licence note; off by default.
2. Hashtags: Instagram only.
3. The agent's Appraisal QR goes on the video end card (agency listings; the agent can turn it off).

## Verification (46.4)

| Item | Code | Tests |
| --- | --- | --- |
| Caption per platform, SMS, alt text; tones; rewrite; edit | `SocialCaptions`, `Campaigns::rewrite/update`, `campaigns/show.tsx` | `SocialCaptionsTest`, `show.test.tsx` |
| Facts only, wording and price checks, fallback without AI | `SocialCaptions::write/issues/plain` | `SocialCaptionsTest` |
| Up to 5 local hashtags, Instagram only | `SocialCaptions::cleanHashtags/plain` | `SocialCaptionsTest` |
| Private sellers copy the posts | `marketingCaptions`, `social-captions.tsx` | `SocialCaptionsTest`, `social-captions.test.tsx` |
| Vertical, square and landscape videos | `ListingReels::make`, `FfmpegReelRenderer` | `ListingReelTest` (fake and real ffmpeg) |
| Photos, order, 15/30/60 seconds | `ListingReels::choose/photos`, `reel-settings.tsx` | `ListingReelTest`, `reel-settings.test.tsx` |
| Facts on screen; "Digitally altered" in the video | `FfmpegReelRenderer::render` | `ListingReelTest` |
| Music from HQ's library, off by default | `ReelMusicController`, `reel-music.tsx` | `ListingReelTest`, `reel-music.test.tsx` |
| End card with agent, Appraisal QR and brand | `FfmpegReelRenderer::endCard`, `ListingReels::qrCode` | `ListingReelTest` |
| Previews: Facebook, Instagram feed and Reels, LinkedIn, cut at "…more" | `PostPreviews`, `post-preview.tsx` | `CampaignsTest`, `SocialCaptionsTest`, `post-preview.test.tsx` |
| Checklist: words and price, length, image, altered labels, account | `PostPreviews::one/reels/accountCheck` | `CampaignsTest`, `SocialCaptionsTest` |
| Approve all; leave one out; change the time | `Campaigns::include/update`, `CampaignController::include` | `CampaignsTest`, `show.test.tsx` |
| Private sellers: previews and downloads | `forCaptions`, `social-captions.tsx` | `SocialCaptionsTest` |
| Website | `FeatureCatalogue` (three sprint 46 items) | `FeatureCatalogueTest` |

Not in this sprint: posting videos to Reels automatically (owners download and post from the app); the agency's
connected accounts post the square image as before.

No changes to sending or connected accounts during 18–19 Dec (Real Estate Geelong go-live): 46.1 and 46.3 only add
captions and previews before approval; 46.2 makes extra files.
