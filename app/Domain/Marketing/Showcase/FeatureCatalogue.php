<?php

namespace App\Domain\Marketing\Showcase;

use App\Support\Brand;

/**
 * Everything SoldSolo does, in one place (Sprint 36.2). The main site's home page, /features,
 * /agencies and /agents all read from this list, so a feature is described once.
 *
 * Keeping it up to date is part of finishing a sprint (CLAUDE.md): add what the sprint built
 * here, with the sprint that built it, or list the sprint in NOTHING_TO_SHOW with the reason.
 * FeatureCatalogueTest fails when a sprint document has neither.
 *
 * Every line must be true of the code today. No prices here: prices come from Admin → Pricing.
 */
final class FeatureCatalogue
{
    /**
     * Audience → groups → features. `top` marks the few shown on the home page; `tool` names the
     * agent tool (AgentTools::TOOLS) that HQ can switch off per plan, which the pricing table
     * follows (Sprint 37.2); `plans` lists the only plans that include it, where the code limits it
     * by plan. Features with neither are in every plan. `every_package` (private sellers only) marks
     * tools every private seller has whatever package they buy, listed as "Every package includes"
     * next to the packages (Sprint 47.0).
     *
     * @var array<string, array{title: string, intro: string, groups: list<array{name: string, items: list<array{title: string, body: string, sprint: string, top?: bool, tool?: string, plans?: list<string>, every_package?: bool}>}>}>
     */
    public const AREAS = [
        'agencies' => [
            'title' => 'For agencies',
            'intro' => 'Run your whole agency on one system, with seller leads from home owners near you.',
            'groups' => [
                ['name' => 'Your brand and seller leads', 'items' => [
                    ['title' => 'Your own branded site', 'body' => 'Your own sub-domain (or your own domain on Pro and Network), your colours and logo, built with the website builder.', 'sprint' => '4', 'top' => true],
                    ['title' => 'Seller leads near you', 'body' => 'Home owners selling privately with {brand} who want an expert are matched with verified agencies nearby. You see the suburb, home and timing first. The first agency to accept and pay a small lead fee gets the seller to itself, and the fee is credited if the seller can’t be reached. Private selling stays with {brand}, so it never competes with you.', 'sprint' => '70', 'top' => true],
                    ['title' => 'Free price estimate', 'body' => 'Sellers get an instant price estimate on your site, which brings them to you.', 'sprint' => '3'],
                    ['title' => 'AI listing studio', 'body' => 'AI writes the headline and description from facts the seller confirms, and checks the photos.', 'sprint' => '3'],
                    ['title' => 'Speak or type your listing', 'body' => 'Tell us about the home in your own words, typed or spoken. AI turns them into a listing, shows your words and its version side by side, and flags any claim you should check.', 'sprint' => '44'],
                    ['title' => 'See every post before it goes', 'body' => 'Each Facebook, Instagram and LinkedIn post, and the Instagram Reel, is shown the way the feed will show it, cut where the app says "…more", with a checklist: wording and price rules, length, the image, altered-photo labels and whether the account is still connected. Leave out any post, choose the send time, then approve.', 'sprint' => '46'],
                    ['title' => 'Listing videos in every shape', 'body' => 'Every live listing gets a video in vertical, square and landscape, made from your photos with the key facts on screen. Choose the photos, their order and 15, 30 or 60 seconds. Altered photos say so in the video, agency videos end with the agent and their Appraisal QR, and music is off unless you pick a licensed track.', 'sprint' => '46'],
                    ['title' => 'Buyer leads dashboard and reports', 'body' => 'Every buyer across your listings on one page, one row per buyer and home: search by name, email or mobile, filter by home, agent, source, score, date, tag or follow-up, and see the next step. Download a vendor report (PDF, never with contact details) or the full buyer list for your team (CSV). The seller only sees buyers\' names if you switch it on.', 'sprint' => '47', 'top' => true],
                    ['title' => 'Likelihood score with the reasons', 'body' => 'Each buyer gets a score from 0 to 100 for each listing, banded hot, warm or cold, from visits, feedback, your notes and offers, with every reason and its points shown. AI never sets it, and buyers and sellers never see it.', 'sprint' => '47'],
                    ['title' => 'Every booking is a lead', 'body' => 'Buyers who book an open home or a private time, ask for a private inspection, or check in are one enquiry each on the listing, moved on as they go from asked to booked to came, with the agent who hosted or signed them in kept.', 'sprint' => '47'],
                    ['title' => 'Sellers can manage inspection times', 'body' => 'Let the seller add open homes and private times from their own page, or keep it with your team, per listing or as your default. You are emailed every change, and the seller never sees buyers\' details.', 'sprint' => '47'],
                    ['title' => 'Private times buyers book online', 'body' => 'Offer a window, say Saturday 9 to 12, cut into 15 to 45 minute times with a gap between buyers. Each time is for one buyer and locks when booked. Open homes stay open to any number unless you set a cap.', 'sprint' => '47'],
                    ['title' => 'Social posts written for each platform', 'body' => 'AI writes a separate post for Facebook, Instagram and LinkedIn, plus a text message and photo alt text, from the listing facts only. Pick a warm, premium or straightforward tone, edit any word, and risky claims are flagged before anything goes out. Private sellers get the same posts to copy.', 'sprint' => '46'],
                    ['title' => 'Voice notes at open homes', 'body' => 'Tap a buyer and say what they thought. It is typed out for you, AI suggests hot, warm or cold and the topics they raised, and you confirm. Notes stay with the buyer and their enquiry.', 'sprint' => '45'],
                    ['title' => 'Every open-home visitor is an enquiry', 'body' => 'People who check in at an open home or private inspection become enquiries on the listing, credited to the agent who met them. Several agents at one open each have their own sign-in QR.', 'sprint' => '45'],
                    ['title' => 'Appraisal QR', 'body' => 'Every agent and agency gets a QR for signboards, letterbox flyers and business cards. Owners scan it, get a free price estimate and ask for an appraisal; you see which sign or flyer brings in sellers.', 'sprint' => '45'],
                    ['title' => 'See it as buyers will', 'body' => 'Preview the real listing page and search card before it goes live, with a checklist of anything to fix. Send a private link to the vendor, who can approve it from their phone.', 'sprint' => '44'],
                    ['title' => 'AI photo enhancement, honestly labelled', 'body' => 'Touch up photos with AI (light, colour, straight walls, privacy blur) or add a clear sky. Anything that changes what buyers see is labelled "Digitally altered" automatically, and the original is always kept.', 'sprint' => '44'],
                    ['title' => 'socialrealestate.ai packages paid automatically', 'body' => 'When SRE is paid through Stripe, an SRE package ordered from a listing is charged straight away in SRE\'s name to your agency\'s card, or each agent\'s own, and sent to SRE once paid. No card or a decline: a Pay now link by email; unpaid orders are cancelled after 7 days.', 'sprint' => '48'],
                    ['title' => 'Connect socialrealestate.ai in one step', 'body' => 'Connect your agency, or just your own listings as an agent, from your back office or from socialrealestate.ai. Every listing goes across as a draft there, each change follows within moments, and both sides show it as connected.', 'sprint' => '63'],
                    ['title' => 'Auto-publish to socialrealestate.ai', 'body' => 'Every listing goes to socialrealestate.ai automatically, plus realestate.com.au and Domain in one click, with each portal\'s status shown live. realestate.com.au and Domain through your accounts or ours.', 'sprint' => '38', 'top' => true],
                    ['title' => 'Buyer matching', 'body' => 'Buyers set what they want once and hear first when a home matches.', 'sprint' => '9'],
                    ['title' => 'Enquiries, inspections and offers', 'body' => 'Buyer questions, open homes, private inspections and offers handled online.', 'sprint' => '7'],
                    ['title' => 'Contract before listing', 'body' => 'The contract of sale is ready before the home goes live, so a buyer can sign quickly.', 'sprint' => '17'],
                    ['title' => 'Agent price guide on the listing', 'body' => 'Upload your price guide as a PDF (the Statement of Information in Victoria). Buyers open it from a link beside the price, read it on the page and can download it.', 'sprint' => '67'],
                    ['title' => 'Full-size photos page', 'body' => 'All photos and the floor plan open on their own page in a new tab: every photo at full size, one under the other, then the floor plans. You choose whether the repayments guide shows on each listing.', 'sprint' => '68'],
                    ['title' => 'Rentals', 'body' => 'Lease homes and help private landlords rent out their place.', 'sprint' => '30'],
                ]],
                ['name' => 'Running the agency', 'items' => [
                    ['title' => 'Team, offices and lead routing', 'body' => 'Every enquiry goes to the right agent, with roles and permissions for each person.', 'sprint' => '11', 'top' => true],
                    ['title' => 'Pipeline and appraisals', 'body' => 'Every seller from first contact to sold, with appraisals, proposals and an online listing authority.', 'sprint' => '11'],
                    ['title' => 'Website leads straight into the pipeline', 'body' => 'Appraisal requests from your website and every agent’s own site go into the right agent’s pipeline. Turn any contact or message into a seller prospect in one click, filled in for you, on a board that uses the full width of the screen. Compact cards show the value, the agent and the next step (red when overdue); drag them, or press Move, and add a prospect straight into any column.', 'sprint' => '50'],
                    ['title' => 'Prospects open beside the board', 'body' => 'Click a card and the prospect opens in a panel: call, text, email, book an appraisal or create a proposal in one tap, change the stage and next step, add a note, and see one timeline of every call, message, appraisal and proposal. The board stays where it was.', 'sprint' => '50'],
                    ['title' => 'New leads, in one place', 'body' => 'Every new buyer enquiry, seller prospect and website message in one list at the top of the menu, most urgent first, with a countdown to the reply deadline and one-tap Call, Text, Reply, Make a seller prospect, Not a lead and Spam. Principals see the whole team and each agent’s typical reply time.', 'sprint' => '50'],
                    ['title' => 'A board for buyers too', 'body' => 'See every buyer as New, Contacted, Inspected, Offer made or Bought. Buyers move on their own when they get a reply, come through an inspection or make an offer, and you can drag or move a card yourself.', 'sprint' => '50'],
                    ['title' => 'The next step, set for you', 'body' => 'Each stage sets the next step and when it is due, in your agency’s own words and timing. The prospect panel suggests the step to take next, and steps that are due or overdue go straight onto Who to call.', 'sprint' => '50'],
                    ['title' => 'Quick add, from anywhere', 'body' => 'Press Add at the top of any back-office page to add a seller or buyer in one line, or type a few words, or say them, and the form fills itself in for you to check. The same person is matched to their existing contact, a seller goes straight into your pipeline, and a follow-up becomes a task.', 'sprint' => '50'],
                    ['title' => 'Built for your phone', 'body' => 'On a phone the pipeline shows one stage at a time: swipe a card to move it (with Undo), tap to call, and after the call log how it went in one tap, which sets the next step for you. Quick add sits at the bottom, within reach of your thumb.', 'sprint' => '50'],
                    ['title' => 'Saved views', 'body' => 'One click for Hot sellers, Overdue, This week’s appraisals, New this week or Proposals waiting. Save any filters as your own view, and principals can share a view with the whole agency.', 'sprint' => '50'],
                    ['title' => 'Ask {brand} does it for you', 'body' => 'Type or say “Move Kim and Lee to Appraised”, “Make Alex a seller prospect for 12 Smith Street”, “Mark Daniel lost, went with another agent”, “Add a task to call Sophie on Friday” or “Who’s overdue today?”. Ask {brand} shows what will change and does it only when you press Do it. Agents act on their own prospects and principals on the agency’s, and every change shows on the timeline as made through Ask {brand}.', 'sprint' => '50'],
                    ['title' => 'Every listing complete before it goes for approval', 'body' => 'A listing can be sent for approval only when buyers have everything: the headline and description, the price guide, enough photos for the gallery, a sharp landscape cover photo and, for homes for sale, a floor plan. Anything missing is listed with a Fix button that opens the right step.', 'sprint' => '51'],
                    ['title' => 'Vendor reports', 'body' => 'Sellers see views, enquiries and inspections for their home without ringing you.', 'sprint' => '11'],
                    ['title' => 'Brand kits and campaigns', 'body' => 'Templates, brochures and social posts in your brand, sent as campaigns.', 'sprint' => '12'],
                    ['title' => 'Website builder with AI', 'body' => 'Build and edit your pages on the page itself, with an AI first draft and an AI review.', 'sprint' => '30', 'top' => true],
                    ['title' => 'Listing pages in your website’s design', 'body' => 'Every listing page has the sections buyers expect: photos with a full-screen viewer, price and key facts, inspections, property details, features, floor plan, video, location, documents and similar homes. It uses your website’s fonts and colours, and each of the ten designs has its own way of showing the photos. The preview you approve is exactly what buyers see.', 'sprint' => '51'],
                    ['title' => 'Sign up in four clear steps', 'body' => 'See your fees add up as you choose a plan and how many agents, pick your web address with a live check, preview every website design full page with your name and choose one, and start a free trial with no card. Your website is live the moment you finish.', 'sprint' => '51'],
                    ['title' => 'A plan for each agent, and you choose who pays', 'body' => 'Your agency pays a small office fee, and each agent is on the plan that suits them, with the tools of that plan. For each agent, choose whether the agency pays on its bill or the agent pays with their own card.', 'sprint' => '51'],
                    ['title' => 'Approve with the buyer page in front of you', 'body' => 'Every listing waiting for approval shows who approves it and why, and opens the page exactly as buyers will see it, on a phone, tablet or desktop, with Approve and Send back beside it.', 'sprint' => '51'],
                    ['title' => 'Right-size photos, with a crop tool', 'body' => 'Photos are checked before they upload: too small ones are refused with the reason, and portrait or odd-shaped ones open a crop tool framed at the 4:3 shape the portals use.', 'sprint' => '51'],
                    ['title' => 'Map, suburb insights and repayments on every listing', 'body' => 'Buyers see the map with schools and transport nearby, the suburb at a glance (median price, days to sell, recent sales), a repayments guide, add-to-calendar for open homes, and a Call and Enquire bar on phones.', 'sprint' => '51'],
                    ['title' => 'Ten professional website designs', 'body' => 'Classic, Modern, Coastal, Prestige, Rural, Rentals first, Urban, Boutique, Family and New homes, each with its own layout, fonts, colours and photos, and complete wording filled in with your agency’s details. Your team is on the home page, and each agent’s photo opens their own website. Preview any design, then change anything in the website builder.', 'sprint' => '51'],
                    ['title' => 'Agency and HQ controls', 'body' => 'Decide which tools your agents use, and see how each one is doing.', 'sprint' => '33'],
                    ['title' => 'Agent activity', 'body' => 'See what each agent brings in: opens run, private inspections held, people they signed in, enquiries, how many were answered, and offers on their listings.', 'sprint' => '47'],
                    ['title' => 'Fortnightly recognition', 'body' => 'Every fortnight {brand} sends your agency a short note on what the team achieved, and writes a well done for each person with real wins, from their own numbers. Add your own line and send it, signed by you. No wins, no note, so every one means something.', 'sprint' => '42'],
                    ['title' => 'Team training progress', 'body' => 'See what each person has finished in the Academy, their quiz scores and their AI practice. Agents get a certificate for each course they finish. HQ can also let your agency add its own courses.', 'sprint' => '41'],
                    ['title' => '{brand} Academy', 'body' => 'Short courses for your team on selling, negotiation, buyers, upselling, market conditions and interviews, with videos, quizzes and progress. Included in every package.', 'sprint' => '41'],
                    ['title' => 'Refer and earn', 'body' => 'Every agency and agent has a link, a code and a QR code. When an agency joins through it, you earn a share of every monthly fee it pays.', 'sprint' => '40'],
                    ['title' => 'Refer and earn from socialrealestate.ai', 'body' => 'socialrealestate.ai members get their own {brand} referral link inside socialrealestate.ai, see their results there, and are paid their commission straight to their bank. Agencies on {brand} can join socialrealestate.ai in one click.', 'sprint' => '43'],
                    ['title' => '{brand} AI credits', 'body' => 'One balance for Ask {brand}, your website bot and the AI phone line. Credits come with every plan each month; top-ups never expire.', 'sprint' => '39'],
                    ['title' => 'Networks and referrals', 'body' => 'Groups of agencies share project stock and referrals, with the revenue split recorded.', 'plans' => ['network'], 'sprint' => '18'],
                ]],
            ],
        ],
        'agents' => [
            'title' => 'For agents',
            'intro' => 'Everything an agent needs in one back office, whether part of an agency or on their own.',
            'groups' => [
                ['name' => 'Win more listings', 'items' => [
                    ['title' => 'Plans for solo agents', 'body' => 'Licensed to trade in your own name? Solo plans give you your own website and web address, contacts, listings and portal publishing for one person, with no team or office costs. Sign up in four guided steps; move up to an agency plan any time and keep everything.', 'sprint' => '69', 'top' => true],
                    ['title' => 'Your own website, in six designs', 'body' => 'Pick from six modern designs, see each with your own photo and details, and edit it in the website builder. Every design shows your photo, your star rating from verified reviews, homes sold, days to sell, your suburbs and buttons to call, email or book a time. The agency’s Our team page links to it.', 'sprint' => '51'],
                    ['title' => 'Australian courses, built for agents', 'body' => 'Seven courses of five lessons written for Australian agents, with state rules where they differ. Quizzes adapt as you answer and never repeat a question you got right. Pick up where you left off, set a weekly goal, keep your streak and follow the First 30 days path.', 'sprint' => '42'],
                    ['title' => 'A daily coach', 'body' => 'A short, practical tip each morning built from your own day, in the back office and on your phone at the time you choose, plus a quick well done in the evening when you have had a real win. Weekends are off unless you want them, and you can turn it off at any time.', 'sprint' => '42'],
                    ['title' => 'Practise with AI', 'body' => '21 real situations, three for every course: appraisals, fee objections, price talks, auctions, buyers, upsells, market questions and interviews, with an AI vendor, buyer or principal based on a real local home. Unlock harder levels as you improve; every conversation is different. 1 AI credit a session.', 'sprint' => '41'],
                    ['title' => '{brand} Academy', 'body' => 'Learn on the job: short courses with videos and quizzes on appraisals, vendor care, negotiation, buyers, upselling, market conditions and interviews.', 'sprint' => '41'],
                    ['title' => 'AI website bot', 'body' => 'An AI assistant on your website and every agent’s site. It answers from your homes for sale and your own answers, books calls and appraisals into the right calendar, and passes people to your team. You choose its name.', 'sprint' => '39', 'top' => true],
                    ['title' => 'Your own website', 'body' => 'A website for every agent, with their listings, sold results, verified reviews and a booking button.', 'tool' => 'website', 'sprint' => '33', 'top' => true],
                    ['title' => 'Contacts and who to call today', 'body' => 'Your own contact list, with the people worth calling today at the top.', 'tool' => 'contacts', 'sprint' => '33', 'top' => true],
                    ['title' => 'Book a call or appraisal', 'body' => 'Sellers book a phone call, video call or appraisal straight into your calendar.', 'tool' => 'booking', 'sprint' => '33'],
                    ['title' => 'Follow-up plans', 'body' => 'Set a plan once and the emails and reminders go out on time.', 'tool' => 'plans', 'sprint' => '33'],
                    ['title' => 'Newsletters and market updates', 'body' => 'Regular updates to your contacts, filled with your sales and your suburb.', 'tool' => 'newsletters', 'sprint' => '33'],
                    ['title' => 'Paid ads', 'body' => 'Promote a listing or yourself on Meta and Google from your back office.', 'tool' => 'ads', 'sprint' => '33'],
                    ['title' => 'Services and fees for verified sellers', 'body' => 'Sellers confirm their mobile to see your fees, and you get the lead.', 'sprint' => '35', 'top' => true],
                ]],
                ['name' => 'Work faster', 'items' => [
                    ['title' => 'My day', 'body' => 'Today\'s inspections, calls and next steps on one screen.', 'sprint' => '14'],
                    ['title' => 'Mailbox and number', 'body' => 'Your email and text conversations with each contact in one place.', 'tool' => 'mailbox', 'sprint' => '33'],
                    ['title' => 'Ask {brand}', 'body' => 'Your AI assistant on every page: ask for a listing, an email or a summary, or search your own records, and get a draft to check.', 'tool' => 'copilot', 'sprint' => '14', 'top' => true],
                    ['title' => 'Project stock', 'body' => 'Off-the-plan projects with live lot availability. Hold or reserve a lot for a buyer.', 'tool' => 'projects', 'sprint' => '18'],
                    ['title' => 'AI phone line', 'body' => 'Each listing can have its own number, answered by an AI voice, so the seller\'s number stays private.', 'plans' => ['pro', 'network'], 'sprint' => '16'],
                    ['title' => 'Goals and AI lead briefs', 'body' => 'Track your goals, and read a short brief on each lead before you call.', 'tool' => 'briefs', 'sprint' => '33'],
                ]],
                ['name' => 'Going independent', 'items' => [
                    ['title' => 'Plans for independent agents', 'body' => 'Run your own business on {brand}, billed to you.', 'sprint' => '18', 'top' => true],
                    ['title' => 'What you would keep', 'body' => 'A calculator that compares what you keep today with running your own business.', 'sprint' => '35'],
                ]],
            ],
        ],
        'sellers' => [
            'title' => 'For private sellers',
            'intro' => 'Sell your own home with the same tools agents use, and pay a package fee instead of commission.',
            'groups' => [
                ['name' => 'Selling privately', 'items' => [
                    ['title' => 'Packages instead of commission', 'body' => 'Choose a package and pay once. Nothing is taken from your sale price.', 'sprint' => '2', 'top' => true],
                    ['title' => 'Listed on the big portals', 'body' => 'Your home on socialrealestate.ai, realestate.com.au and Domain, with the package you choose.', 'sprint' => '5', 'top' => true],
                    ['title' => 'Help when you want it', 'body' => 'Book a local agent or professional for one job, such as photos or an open home.', 'sprint' => '10', 'top' => true],
                    ['title' => 'Upgrade your package from My sale', 'body' => 'My sale shows the package each listing is on and what it includes, with the bigger packages beside it. Upgrade in a tap and pay only the difference; the new features switch on as soon as you pay.', 'sprint' => '75'],
                    ['title' => 'Put your photos in order by dragging', 'body' => 'Drag a photo to where you want it, with a mouse or with the handle on a phone or tablet. The first photo is your cover. Arrow buttons do the same for keyboards and screen readers.', 'sprint' => '75'],
                    ['title' => 'Your listing, drafted from your photos', 'body' => 'Add your photos and tap "Draft my listing with AI". In about half a minute it fills in three headlines to pick from, the description room by room, the features it can see, each photo\'s room and the best cover photo, and the bedrooms, bathrooms and car spaces if you have not entered them. It describes the home, not the furniture. Up to five things it took from the photos are listed to check: keep it or remove it in one tap and the text is fixed for you. Ask for changes in your own words, such as "More about the kitchen", then see it as buyers will and tap "Looks good".', 'sprint' => '74'],
                    ['title' => 'Features buyers search for', 'body' => 'Pick what your home has under General, Indoor, Outdoor, Heating and cooling, Accessibility, Nearby and Services. Each accessibility item says what it means, and the ones you choose are written into your description for the portals, so your home shows up when buyers filter for accessible homes.', 'sprint' => '71'],
                    ['title' => 'Choose your portals, see the price first', 'body' => 'socialrealestate.ai and realestate.com.au are included. Tick Domain, Homely, Allhomes or View.com.au to add them and see the extra cost for your suburb, price and package. We check your listing and confirm the price before you pay for any extra.', 'sprint' => '71'],
                    ['title' => 'Know the moment you are live', 'body' => 'When your listing is approved you see "Your listing is live" with your photo, where buyers can see it and a link to each portal as it confirms, plus your next three steps: share it, set an open home and print your QR sign. We email you, and text you if you added a mobile.', 'sprint' => '71'],
                    ['title' => 'A private number for calls and texts', 'body' => 'Your own mobile is never shown. Buyers call and text your private number with your listing\'s code, and a buyer who has been in touch before goes straight through. You hear the address and press 1 to take a call. Buyer texts arrive in your inbox, where you reply from the same number, or on your mobile too if you choose. Want no code? Add a number of your own. When you can\'t answer, our assistant does. Need more in a busy month? Add more calls and texts in a tap.', 'sprint' => '71'],
                    ['title' => 'Choose the agents who hear from you', 'body' => 'Asking for a local agent? See the agents who cover your suburb, with their sales and reviews, and choose the ones you want. Only they get your request, the first to accept helps you, and if none does in time we ask you to choose more.', 'sprint' => '71'],
                    ['title' => 'Coach for price and speed', 'body' => 'Advice on your price and what to change if the home isn\'t moving.', 'sprint' => '16'],
                    ['title' => 'Protection from scams', 'body' => 'Fake buyers and suspicious messages are flagged before they reach you.', 'sprint' => '17'],
                    ['title' => 'Speak or type your listing', 'body' => 'Describe your home in your own words, typed or spoken. AI turns them into a listing and shows anything you should check.', 'sprint' => '44', 'every_package' => true],
                    ['title' => 'Check it before it goes live', 'body' => 'See your listing page as buyers will, with a list of anything to fix first.', 'sprint' => '44', 'every_package' => true],
                    ['title' => 'Open-home QR check-in', 'body' => 'Visitors sign in by scanning a QR at the door and become enquiries on your listing, so you can follow them up.', 'sprint' => '45', 'every_package' => true],
                    ['title' => 'Videos and social posts', 'body' => 'A video of your home in vertical, square and landscape, and a post written for Facebook, Instagram and LinkedIn, each shown as it will look before you post it.', 'sprint' => '46', 'every_package' => true],
                    ['title' => 'Private times buyers book online', 'body' => 'Offer a window of private inspection times. Each is for one buyer and locks when booked, with an optional gap so buyers don\'t meet at the door. Open homes take any number unless you set a cap.', 'sprint' => '47', 'every_package' => true],
                    ['title' => 'Your buyers in one place', 'body' => 'Everyone who enquired, booked or came through, with how likely they are to buy and why, the next step, and a report to download.', 'sprint' => '47', 'every_package' => true],
                    ['title' => 'Know who does what', 'body' => 'Your package tells you which jobs a local agent does for you, such as hosting the open homes or negotiating offers, and any success fee before you pay. The fee is due only if your home sells.', 'sprint' => '15'],
                    ['title' => 'Pay at settlement', 'body' => 'Where it is offered, choose to pay for your package at settlement through a finance partner instead of now, with the partner\'s cost and terms shown before you apply.', 'sprint' => '48'],
                    ['title' => 'One card for your package and socialrealestate.ai', 'body' => 'When your package includes socialrealestate.ai, one card payment covers both and SRE is paid its part. You can remove a saved card at any time from your settings.', 'sprint' => '48'],
                    ['title' => 'Packages that list what they include', 'body' => 'Each package shows what it really includes, taken from the package itself, so nothing is left out or overstated.', 'sprint' => '47'],
                ]],
            ],
        ],
        'connect' => [
            'title' => 'Connects to what you use',
            'intro' => 'Bring your data in free, keep your other systems in step, and reach buyers wherever they look.',
            'groups' => [
                ['name' => 'Moving and integrations', 'items' => [
                    ['title' => 'Move in free', 'body' => 'Bring contacts, listings and history from MRI Eagle, VaultRE, Rex, AgentBox, Mantis or any export, checked before anything goes live.', 'sprint' => '34', 'top' => true],
                    ['title' => 'Two-way CRM sync', 'body' => 'Keep VaultRE, Rex, AgentBox or MRI Eagle in step while you switch.', 'tool' => 'crm', 'sprint' => '14', 'top' => true],
                    ['title' => 'socialrealestate.ai', 'body' => 'Listings auto-published to socialrealestate.ai, with any cost included in the package price.', 'sprint' => '31'],
                    ['title' => 'More places to list', 'body' => 'Listing Loop and Juwai, for buyers in Australia and overseas.', 'sprint' => '13'],
                    ['title' => 'ChatGPT and Claude', 'body' => 'Buyers can find your listings from inside ChatGPT and Claude.', 'sprint' => '16', 'top' => true],
                    ['title' => 'API and webhooks', 'body' => 'A listings API and webhooks for your own systems and partners.', 'tool' => 'api', 'sprint' => '13'],
                    ['title' => 'Feed and website widget', 'body' => 'A scheduled XML feed, and a widget and WordPress plugin for any site.', 'sprint' => '13'],
                ]],
                ['name' => 'Trust', 'items' => [
                    ['title' => 'Verified results', 'body' => 'Sales results checked before they are published, so buyers and sellers can rely on them.', 'sprint' => '17'],
                    ['title' => 'Australian hosting', 'body' => 'Data kept in Sydney, with security and accessibility built in.', 'sprint' => '22'],
                    ['title' => 'Every upload checked', 'body' => 'Every photo and document uploaded is checked before it is stored. Programs, scripts and hidden code are blocked.', 'sprint' => '62'],
                    ['title' => 'Know where you are signed in', 'body' => 'See every browser and phone signed in to your account, and sign out any of them or all at once. A new device sends you an email with a button to secure your account if it wasn\'t you.', 'sprint' => '62'],
                    ['title' => 'You shape what comes next', 'body' => 'Send an idea or a problem, vote on others, and see what shipped in What\'s new.', 'sprint' => '35'],
                ]],
            ],
        ],
    ];

    /** Sprint documents with nothing new to show on the website, and why. */
    public const NOTHING_TO_SHOW = [
        '0' => 'Foundations, architecture and the design system.',
        '0.2' => 'Architecture.', '0.3' => 'Data model.', '0.4' => 'Design system.', '0.5' => 'Event backbone.',
        '1' => 'The first public site, since replaced.',
        '72' => 'Property Card: off on the real site until Wes approves it (on in the demo for testing); the website gets it then.',
        '76' => 'Property Card updates from the minutes of 2 January 2027 (all photos at once sorted by AI, appliance values, the photographer link): behind the Property Card switch, like sprint 72; the website gets them when Wes approves the card.',
        '73' => 'Private numbers for less: which phone provider (Twilio or Plivo) is an HQ setting; what sellers see about their private number stays on the site under sprint 71 and is updated there.',
        '6' => 'Enquiries and inspections, shown under sprint 7.',
        '8' => 'Compliance and settlement, part of the sale flow under sprint 17.',
        '12' => 'Covered by brand kits and campaigns.',
        '14x' => 'Demo readiness.',
        '18.7' => 'Docker deployment.', '18.8' => 'Agency sites on the main domain.',
        '19' => 'Look and feel.', '20' => 'Fixes.', '21' => 'Menu items.', '23' => 'Fixes.', '24' => 'Fixes.', '25' => 'Fixes.', '26' => 'Fixes.', '27' => 'Beta set-up.',
        '28' => 'Integrations page for HQ.', '29' => 'The listings home, since replaced by sprint 36.',
        '30-32' => 'A plan, not a build.', '32' => 'Statements and the move, for HQ.',
        '36' => 'This website.',
        '37' => 'The brand setting; the pricing pages show plans from the admin.',
        '49' => 'Cells: how the platform scales and stays isolated; nothing new on screen.',
        '52' => 'This website: agencies only, the new home page and the Why page.',
        '53' => 'Fixes from testing to sign-up, the menu and alerts; the features themselves are already listed.',
        '54' => 'Fixes from the first round of agency testing (required marks, menus, lead sources, call-backs); the features themselves are already listed.',
        '55' => 'A redesign of the back-office pages; the features themselves are already listed.',
        '56' => 'Polish of the back-office redesign; the features themselves are already listed.',
        '57' => 'Back-office redesign, wave 2; the features themselves are already listed.',
        '58' => 'Back-office redesign, wave 3; the features themselves are already listed.',
        '59' => 'HQ back office redesign: pages for head office staff, not something agencies or agents use.',
        '60' => 'Wrap-up: logo guidance, What\'s new drafts for HQ to publish, and head office page polish.',
        '61' => 'QA round (v13): fixes to existing pages, nothing new to show on the website.',
        '64' => 'Partners page wording and a fix to the Ready to buy checklist: changes to existing pages.',
        '65' => 'Home page wording from the owner: changes to existing pages.',
        '66' => 'Pricing and Why choose us pages from the owner: wording and pictures on existing pages.',
    ];

    /** @return list<string> every sprint the catalogue describes */
    public static function sprints(): array
    {
        $out = [];
        foreach (self::AREAS as $area) {
            foreach ($area['groups'] as $group) {
                foreach ($group['items'] as $item) {
                    $out[] = $item['sprint'];
                }
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * For the pages: every area, or one.
     *
     * @return array<string, array{title: string, intro: string, groups: list<array{name: string, items: list<array{title: string, body: string, sprint: string, top?: bool, tool?: string, plans?: list<string>, every_package?: bool}>}>}>
     */
    public static function areas(?string $only = null): array
    {
        return Brand::deep($only === null ? self::AREAS : array_intersect_key(self::AREAS, [$only => true])); // Sprint 37.1: the brand from .env
    }

    /**
     * Which plans include each agency and agent feature, from HQ's per-plan tool switches.
     *
     * @param  list<string>  $plans  plan slugs, in order
     * @param  array<string, list<string>>  $offByPlan
     * @return list<array{area: string, title: string, ai: bool, plans: array<string, bool>}>
     */
    public static function comparison(array $plans, array $offByPlan): array
    {
        $rows = [];
        foreach (['agents', 'agencies', 'connect'] as $area) {
            foreach (self::areas($area)[$area]['groups'] as $group) {
                if ($group['name'] === 'Going independent') {
                    continue; // about choosing a plan, not something a plan includes
                }
                foreach ($group['items'] as $item) {
                    $tool = $item['tool'] ?? null;
                    $only = $item['plans'] ?? null; // features the code limits to some plans (PlanLimits::onPlan)
                    $rows[] = ['area' => self::AREAS[$area]['title'], 'title' => $item['title'], 'ai' => preg_match('/\bAI\b/', $item['title'].' '.$item['body']) === 1,
                        'plans' => array_combine($plans, array_map(fn (string $slug) => ($tool === null || ! in_array($tool, $offByPlan[$slug] ?? [], true))
                            && ($only === null || in_array($slug, $only, true)), $plans))];
                }
            }
        }

        return $rows;
    }

    /** @return int how many features in all */
    /**
     * What every private seller gets whatever package they buy (Sprint 47.0).
     *
     * @return list<array{title: string, body: string}>
     */
    public static function everyPackage(): array
    {
        $out = [];
        foreach (self::areas('sellers')['sellers']['groups'] as $group) {
            foreach ($group['items'] as $item) {
                if (($item['every_package'] ?? false) === true) {
                    $out[] = ['title' => $item['title'], 'body' => $item['body']];
                }
            }
        }

        return $out;
    }

    public static function count(): int
    {
        return array_sum(array_map(fn (array $a) => array_sum(array_map(fn (array $g) => count($g['items']), $a['groups'])), self::AREAS));
    }
}
