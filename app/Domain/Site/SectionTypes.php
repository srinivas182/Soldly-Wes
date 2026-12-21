<?php

namespace App\Domain\Site;

/**
 * The building blocks of a builder page (Sprint 19.4). Each type lists its fields (what the
 * editor shows and what is kept) and sensible starting content. Live types (results, listings,
 * team, estimate, pricing) take their figures from SoldSolo itself, so nothing is copied by hand
 * and nothing is made up.
 *
 * Field types: text, textarea, url, image, select, bool, items (a list of small records).
 */
final class SectionTypes
{
    public const SITES_ANY = 'any';

    public const SITES_STOREFRONT = 'storefront';

    /** Library groups in the editor (Sprint 30.5). */
    public const GROUPS = [
        'top' => 'Top of page',
        'selling' => 'Selling',
        'trust' => 'Trust',
        'listings' => 'Listings and people',
        'content' => 'Text and media',
        'contact' => 'Contact',
    ];

    /** Groups for the types made before Sprint 30.5. */
    private const GROUP_OF = [
        'hero' => 'top', 'features' => 'selling', 'steps' => 'selling', 'image_text' => 'content', 'stats' => 'trust',
        'comparison' => 'selling', 'pricing' => 'selling', 'faq' => 'content', 'cta' => 'contact', 'rich_text' => 'content',
        'results' => 'trust', 'listings' => 'listings', 'team' => 'listings', 'estimate' => 'top',
    ];

    /** @var array<string, array{label: string, description: string, sites: string, live?: bool, group?: string, fields: array<string, array<string, mixed>>, defaults: array<string, mixed>}> */
    public const TYPES = [
        'hero' => [
            'label' => 'Hero',
            'description' => 'Big headline at the top of a page, with buttons and an image.',
            'sites' => self::SITES_ANY,
            'fields' => [
                'eyebrow' => ['type' => 'text', 'label' => 'Small line above the headline', 'max' => 60],
                'heading' => ['type' => 'text', 'label' => 'Headline', 'max' => 120, 'required' => true],
                'text' => ['type' => 'textarea', 'label' => 'Text under the headline', 'max' => 400],
                'primary_label' => ['type' => 'text', 'label' => 'Main button', 'max' => 40],
                'primary_href' => ['type' => 'url', 'label' => 'Main button goes to'],
                'secondary_label' => ['type' => 'text', 'label' => 'Second button', 'max' => 40],
                'secondary_href' => ['type' => 'url', 'label' => 'Second button goes to'],
                'image' => ['type' => 'image', 'label' => 'Image'],
                'style' => ['type' => 'select', 'label' => 'Style', 'options' => [
                    'split' => 'Text beside the image', 'centered' => 'Centred text', 'dark' => 'Dark background', 'banner' => 'Photo behind the text',
                    // Sprint 51.7: the agency templates' own designs.
                    'split_photo' => 'Half text, half photo', 'fullscreen' => 'Full-screen photo', 'magazine' => 'Magazine cover',
                    'card' => 'Photo with a card over it', 'stacked' => 'Very large words, then the photo', 'arch' => 'Photo in an arch',
                    'project' => 'Big photo, then the details',
                ]],
                'show_search' => ['type' => 'bool', 'label' => 'Show a property search box (storefronts)'],
                'search_default' => ['type' => 'select', 'label' => 'The search starts on', 'options' => ['buy' => 'Buy', 'rent' => 'Rent']],
            ],
            'defaults' => ['eyebrow' => 'Private sale, made professional', 'heading' => 'Sell your home your way', 'text' => 'Everything you need to sell privately, in one place.', 'primary_label' => 'Get started', 'primary_href' => '/register', 'style' => 'split'],
        ],
        'features' => [
            'label' => 'Features',
            'description' => 'A grid of benefits, each with an icon, a title and a line of text.',
            'sites' => self::SITES_ANY,
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'text' => ['type' => 'textarea', 'label' => 'Intro', 'max' => 300],
                'items' => ['type' => 'items', 'label' => 'Features', 'max_items' => 12, 'fields' => [
                    'icon' => ['type' => 'select', 'label' => 'Icon', 'options' => ['sparkles' => 'Sparkles', 'globe' => 'Globe', 'shield' => 'Shield', 'camera' => 'Camera', 'message' => 'Message', 'chart' => 'Chart', 'file' => 'Document', 'users' => 'People', 'home' => 'Home', 'clock' => 'Clock', 'tag' => 'Price tag', 'check' => 'Tick']],
                    'title' => ['type' => 'text', 'label' => 'Title', 'max' => 80],
                    'text' => ['type' => 'textarea', 'label' => 'Text', 'max' => 240],
                ]],
            ],
            'defaults' => ['heading' => 'Why people choose us', 'items' => [
                ['icon' => 'sparkles', 'title' => 'AI listing studio', 'text' => 'Write and polish your listing from facts you confirm.'],
                ['icon' => 'globe', 'title' => 'Every major portal', 'text' => 'realestate.com.au, Domain and more, kept in step.'],
                ['icon' => 'shield', 'title' => 'Verified buyers', 'text' => 'Written offers with ID and finance checks.'],
            ]],
        ],
        'steps' => [
            'label' => 'Steps',
            'description' => 'How it works, as numbered steps.',
            'sites' => self::SITES_ANY,
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'items' => ['type' => 'items', 'label' => 'Steps', 'max_items' => 8, 'fields' => [
                    'title' => ['type' => 'text', 'label' => 'Title', 'max' => 80],
                    'text' => ['type' => 'textarea', 'label' => 'Text', 'max' => 240],
                ]],
            ],
            'defaults' => ['heading' => 'How it works', 'items' => [
                ['title' => 'Get your estimate', 'text' => 'Enter your address and see what your home could be worth.'],
                ['title' => 'Build your listing', 'text' => 'Photos, words and price, ready for the portals.'],
                ['title' => 'Take offers', 'text' => 'Compare every offer side by side and accept online.'],
            ]],
        ],
        'image_text' => [
            'label' => 'Image and text',
            'description' => 'A picture beside a heading, text and a button.',
            'sites' => self::SITES_ANY,
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120, 'required' => true],
                'text' => ['type' => 'textarea', 'label' => 'Text', 'max' => 1200],
                'image' => ['type' => 'image', 'label' => 'Image'],
                'image_side' => ['type' => 'select', 'label' => 'Image side', 'options' => ['left' => 'Left', 'right' => 'Right']],
                'button_label' => ['type' => 'text', 'label' => 'Button', 'max' => 40],
                'button_href' => ['type' => 'url', 'label' => 'Button goes to'],
            ],
            'defaults' => ['heading' => 'A heading for this section', 'text' => 'Tell visitors something useful here.', 'image_side' => 'right'],
        ],
        'stats' => [
            'label' => 'Figures',
            'description' => 'Up to four numbers with a short label. Use only true figures.',
            'sites' => self::SITES_ANY,
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'items' => ['type' => 'items', 'label' => 'Figures', 'max_items' => 4, 'fields' => [
                    'value' => ['type' => 'text', 'label' => 'Figure', 'max' => 20],
                    'label' => ['type' => 'text', 'label' => 'Label', 'max' => 80],
                ]],
            ],
            'defaults' => ['items' => [['value' => '60+', 'label' => 'Portals and destinations'], ['value' => '8', 'label' => 'States and territories covered']]],
        ],
        'comparison' => [
            'label' => 'Comparison',
            'description' => 'A two-column table comparing you with the usual way.',
            'sites' => self::SITES_ANY,
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'ours_label' => ['type' => 'text', 'label' => 'Your column', 'max' => 40],
                'theirs_label' => ['type' => 'text', 'label' => 'Other column', 'max' => 40],
                'items' => ['type' => 'items', 'label' => 'Rows', 'max_items' => 12, 'fields' => [
                    'label' => ['type' => 'text', 'label' => 'Row', 'max' => 80],
                    'ours' => ['type' => 'text', 'label' => 'Yours', 'max' => 80],
                    'theirs' => ['type' => 'text', 'label' => 'Theirs', 'max' => 80],
                ]],
            ],
            'defaults' => ['heading' => 'How we compare', 'ours_label' => 'Us', 'theirs_label' => 'The usual way', 'items' => [['label' => 'AI listing writing', 'ours' => 'Included', 'theirs' => 'Top plans only']]],
        ],
        'pricing' => [
            'label' => 'Pricing',
            'description' => 'Your real plans or packages, with live prices from the pricing settings.',
            'sites' => self::SITES_ANY,
            'live' => true,
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'text' => ['type' => 'textarea', 'label' => 'Intro', 'max' => 300],
            ],
            'defaults' => ['heading' => 'Simple, honest pricing', 'text' => 'Prices include GST. No lock-in contracts.'],
        ],
        'faq' => [
            'label' => 'Questions',
            'description' => 'Questions and answers; search engines can show them too.',
            'sites' => self::SITES_ANY,
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'items' => ['type' => 'items', 'label' => 'Questions', 'max_items' => 20, 'fields' => [
                    'question' => ['type' => 'text', 'label' => 'Question', 'max' => 160],
                    'answer' => ['type' => 'textarea', 'label' => 'Answer', 'max' => 1200],
                ]],
            ],
            'defaults' => ['heading' => 'Common questions', 'items' => [['question' => 'Is there a lock-in contract?', 'answer' => 'No. You can cancel at any time.']]],
        ],
        'cta' => [
            'label' => 'Call to action',
            'description' => 'A coloured band asking visitors to take the next step.',
            'sites' => self::SITES_ANY,
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120, 'required' => true],
                'text' => ['type' => 'textarea', 'label' => 'Text', 'max' => 300],
                'button_label' => ['type' => 'text', 'label' => 'Button', 'max' => 40],
                'button_href' => ['type' => 'url', 'label' => 'Button goes to'],
            ],
            'defaults' => ['heading' => 'Ready to start?', 'text' => 'It takes a minute to get going.', 'button_label' => 'Get started', 'button_href' => '/register'],
        ],
        'rich_text' => [
            'label' => 'Text',
            'description' => 'Paragraphs of text. Use **bold**, [link text](https://…) and lines starting with "- " for lists.',
            'sites' => self::SITES_ANY,
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'body' => ['type' => 'textarea', 'label' => 'Text', 'max' => 8000, 'rows' => 12],
            ],
            'defaults' => ['heading' => 'About us', 'body' => 'Write your text here.'],
        ],
        'results' => [
            'label' => 'Results',
            'description' => 'Your verified results from real settled sales. Shows only once there are five sales.',
            'sites' => self::SITES_ANY,
            'live' => true,
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
            ],
            'defaults' => ['heading' => 'Our results'],
        ],
        'listings' => [
            'label' => 'Homes for sale',
            'description' => 'Your latest live listings, updated automatically.',
            'sites' => self::SITES_STOREFRONT,
            'live' => true,
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'count' => ['type' => 'select', 'label' => 'How many', 'options' => ['3' => '3', '6' => '6', '9' => '9']],
            ],
            'defaults' => ['heading' => 'Homes for sale', 'count' => '6'],
        ],
        'team' => [
            'label' => 'Team',
            'description' => 'Your agents with photo, title and contact, from the team settings.',
            'sites' => self::SITES_STOREFRONT,
            'live' => true,
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'style' => ['type' => 'select', 'label' => 'Style', 'options' => ['grid' => 'Cards', 'portraits' => 'Large portraits']],
            ],
            'defaults' => ['heading' => 'Meet the team', 'style' => 'grid'],
        ],
        'estimate' => [
            'label' => 'Price estimate',
            'description' => 'An address box that starts a free price estimate.',
            'sites' => self::SITES_STOREFRONT,
            'live' => true,
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'text' => ['type' => 'textarea', 'label' => 'Text', 'max' => 300],
            ],
            'defaults' => ['heading' => 'What is your home worth?', 'text' => 'Free and instant. No email needed.'],
        ],
        // Sprint 30.5: more building blocks.
        'testimonials' => [
            'label' => 'Reviews',
            'description' => 'Verified reviews from sellers and buyers after real sales.',
            'sites' => self::SITES_ANY,
            'live' => true,
            'group' => 'trust',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'count' => ['type' => 'select', 'label' => 'How many', 'options' => ['3' => '3', '6' => '6']],
                'style' => ['type' => 'select', 'label' => 'Style', 'options' => ['cards' => 'Cards', 'spotlight' => 'One big quote over a photo']],
                'image' => ['type' => 'image', 'label' => 'Photo behind a big quote'],
            ],
            'defaults' => ['heading' => 'What our clients say', 'count' => '3', 'style' => 'cards'],
        ],
        'video' => [
            'label' => 'Video',
            'description' => 'A YouTube or Vimeo video, with a heading and a caption.',
            'sites' => self::SITES_ANY,
            'group' => 'content',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'url' => ['type' => 'url', 'label' => 'YouTube or Vimeo link'],
                'caption' => ['type' => 'textarea', 'label' => 'Caption', 'max' => 300],
            ],
            'defaults' => ['heading' => 'See how it works', 'url' => '', 'caption' => ''],
        ],
        'suburb_profile' => [
            'label' => 'Suburb profile',
            'description' => 'A suburb you know well, with your homes for sale and sold there, counted live.',
            'sites' => self::SITES_STOREFRONT,
            'live' => true,
            'group' => 'listings',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'suburb' => ['type' => 'text', 'label' => 'Suburb (for example, Manly NSW 2095)', 'max' => 80],
                'text' => ['type' => 'textarea', 'label' => 'What it is like to live there', 'max' => 1200, 'rows' => 6],
                'image' => ['type' => 'image', 'label' => 'Photo'],
            ],
            'defaults' => ['heading' => 'Living in our suburb', 'suburb' => '', 'text' => 'Parks, cafes and good schools close by.'],
        ],
        'map' => [
            'label' => 'Map',
            'description' => 'A map of your office or any address, with a short note.',
            'sites' => self::SITES_ANY,
            'group' => 'contact',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'address' => ['type' => 'text', 'label' => 'Address', 'max' => 200],
                'text' => ['type' => 'textarea', 'label' => 'Note', 'max' => 300],
            ],
            'defaults' => ['heading' => 'Find us', 'address' => '', 'text' => 'Open Monday to Saturday.'],
        ],
        'contact_form' => [
            'label' => 'Contact form',
            'description' => 'Name, email, phone and message; enquiries go to your inbox.',
            'sites' => self::SITES_STOREFRONT,
            'group' => 'contact',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'text' => ['type' => 'textarea', 'label' => 'Text', 'max' => 300],
                'button_label' => ['type' => 'text', 'label' => 'Button', 'max' => 40],
            ],
            'defaults' => ['heading' => 'Get in touch', 'text' => 'We reply within one business day.', 'button_label' => 'Send'],
        ],
        'logo_strip' => [
            'label' => 'Logos',
            'description' => 'A row of logos: awards, memberships or partners.',
            'sites' => self::SITES_ANY,
            'group' => 'trust',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'items' => ['type' => 'items', 'label' => 'Logos', 'max_items' => 12, 'fields' => [
                    'image' => ['type' => 'image', 'label' => 'Logo'],
                    'name' => ['type' => 'text', 'label' => 'Name (read aloud by screen readers)', 'max' => 80],
                    'href' => ['type' => 'url', 'label' => 'Link'],
                ]],
                'moving' => ['type' => 'bool', 'label' => 'Slowly scroll the logos'],
            ],
            'defaults' => ['heading' => 'Proud members of', 'items' => []],
        ],
        // Sprint 30.7b: sections for the redesigned templates.
        'numbers' => [
            'label' => 'Numbers band',
            'description' => 'Your live numbers in a bold band: homes for sale, sold this year, days on market and reviews.',
            'sites' => self::SITES_STOREFRONT,
            'live' => true,
            'group' => 'trust',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading (optional)', 'max' => 120],
                'style' => ['type' => 'select', 'label' => 'Style', 'options' => ['overlap' => 'Overlapping the section above', 'band' => 'Coloured band']],
            ],
            'defaults' => ['heading' => '', 'style' => 'overlap'],
        ],
        'featured_listing' => [
            'label' => 'Featured home',
            'description' => 'Your newest home for sale, shown large with its photo and details.',
            'sites' => self::SITES_STOREFRONT,
            'live' => true,
            'group' => 'listings',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Small heading', 'max' => 60],
                'button_label' => ['type' => 'text', 'label' => 'Button', 'max' => 40],
            ],
            'defaults' => ['heading' => 'Featured home', 'button_label' => 'View this home'],
        ],
        'gallery' => [
            'label' => 'Photo gallery',
            'description' => 'A mosaic of photos with short captions.',
            'sites' => self::SITES_ANY,
            'group' => 'content',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'text' => ['type' => 'textarea', 'label' => 'Intro', 'max' => 300],
                'items' => ['type' => 'items', 'label' => 'Photos', 'max_items' => 8, 'fields' => [
                    'image' => ['type' => 'image', 'label' => 'Photo'],
                    'caption' => ['type' => 'text', 'label' => 'Caption', 'max' => 80],
                ]],
            ],
            'defaults' => ['heading' => 'Homes we love', 'text' => '', 'items' => []],
        ],
        'image_cards' => [
            'label' => 'Photo cards',
            'description' => 'Cards with a photo, a title and a link: your services, or the suburbs you cover.',
            'sites' => self::SITES_ANY,
            'group' => 'selling',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'text' => ['type' => 'textarea', 'label' => 'Intro', 'max' => 300],
                'style' => ['type' => 'select', 'label' => 'Style', 'options' => ['services' => 'Text under the photo', 'places' => 'Text over the photo']],
                'items' => ['type' => 'items', 'label' => 'Cards', 'max_items' => 6, 'fields' => [
                    'image' => ['type' => 'image', 'label' => 'Photo'],
                    'title' => ['type' => 'text', 'label' => 'Title', 'max' => 60],
                    'text' => ['type' => 'textarea', 'label' => 'Text', 'max' => 200],
                    'href' => ['type' => 'url', 'label' => 'Link'],
                ]],
            ],
            'defaults' => ['heading' => 'How we can help', 'text' => '', 'style' => 'services', 'items' => []],
        ],
        'image_band' => [
            'label' => 'Photo band',
            'description' => 'A full-width photo with a short message and a button.',
            'sites' => self::SITES_ANY,
            'group' => 'contact',
            'fields' => [
                'image' => ['type' => 'image', 'label' => 'Photo'],
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120, 'required' => true],
                'text' => ['type' => 'textarea', 'label' => 'Text', 'max' => 300],
                'button_label' => ['type' => 'text', 'label' => 'Button', 'max' => 40],
                'button_href' => ['type' => 'url', 'label' => 'Button goes to'],
            ],
            'defaults' => ['heading' => 'Ready when you are', 'text' => '', 'button_label' => 'Get in touch', 'button_href' => '/get-in-touch'],
        ],
        'appraisal_split' => [
            'label' => 'Appraisal with photo',
            'description' => 'A photo beside an address box that starts a free appraisal, with reasons to book.',
            'sites' => self::SITES_STOREFRONT,
            'group' => 'top',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'text' => ['type' => 'textarea', 'label' => 'Text', 'max' => 300],
                'image' => ['type' => 'image', 'label' => 'Photo'],
                'items' => ['type' => 'items', 'label' => 'Reasons', 'max_items' => 4, 'fields' => [
                    'text' => ['type' => 'text', 'label' => 'Reason', 'max' => 100],
                ]],
            ],
            'defaults' => ['heading' => 'What is your home worth?', 'text' => 'Get a free estimate now, then a price guide from a local agent.', 'items' => [['text' => 'Free and no obligation'], ['text' => 'Based on recent sales nearby']]],
        ],
        // Sprint 51.8: the agent's own templates.
        'agent_profile' => [
            'label' => 'About the agent (top of page)',
            'description' => 'Your photo, name, title, star rating and numbers, with Call, Email and Book a time. Filled in from your profile and verified reviews.',
            'sites' => self::SITES_STOREFRONT,
            'live' => true,
            'group' => 'top',
            'fields' => [
                'style' => ['type' => 'select', 'label' => 'Design', 'options' => self::AGENT_STYLES],
                'eyebrow' => ['type' => 'text', 'label' => 'Small line above your name', 'max' => 60],
                'text' => ['type' => 'textarea', 'label' => 'A line about you', 'max' => 300],
                'image' => ['type' => 'image', 'label' => 'Background photo'],
                'show_numbers' => ['type' => 'bool', 'label' => 'Show your numbers (sold, days on market, reviews)'],
            ],
            'defaults' => ['style' => 'curve', 'eyebrow' => 'Your local agent', 'text' => 'Honest advice, a clear plan and regular updates, from the first visit to settlement.', 'show_numbers' => true],
        ],
        'recent_sales' => [
            'label' => 'Recently sold',
            'description' => 'Homes you sold in the last year, updated automatically.',
            'sites' => self::SITES_STOREFRONT,
            'live' => true,
            'group' => 'listings',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'text' => ['type' => 'textarea', 'label' => 'Intro', 'max' => 300],
            ],
            'defaults' => ['heading' => 'Recently sold', 'text' => ''],
        ],
        'two_columns' => [
            'label' => 'Two columns',
            'description' => 'Two blocks of text side by side.',
            'sites' => self::SITES_ANY,
            'group' => 'content',
            'fields' => [
                'heading' => ['type' => 'text', 'label' => 'Heading', 'max' => 120],
                'left_heading' => ['type' => 'text', 'label' => 'Left heading', 'max' => 120],
                'left_text' => ['type' => 'textarea', 'label' => 'Left text', 'max' => 2000, 'rows' => 6],
                'right_heading' => ['type' => 'text', 'label' => 'Right heading', 'max' => 120],
                'right_text' => ['type' => 'textarea', 'label' => 'Right text', 'max' => 2000, 'rows' => 6],
            ],
            'defaults' => ['heading' => '', 'left_heading' => 'For sellers', 'left_text' => 'How we help you sell.', 'right_heading' => 'For buyers', 'right_text' => 'How we help you buy.'],
        ],
    ];

    /** The designs of the agent's top section (Sprint 51.8). */
    public const AGENT_STYLES = ['curve' => 'Curve', 'split' => 'Split', 'editorial' => 'Editorial', 'dark' => 'Dark', 'minimal' => 'Minimal', 'card' => 'Profile card'];

    /** Sections only about one agent, left out of the agency's own site (Sprint 51.8). */
    public const AGENTS_ONLY = ['agent_profile'];

    /** Sections about the whole agency, left out of agents' own sites. */
    public const NOT_FOR_AGENTS = ['team', 'pricing', 'comparison'];

    /**
     * The types a site can use, for the editor's "Add section" list.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function forSite(string $site): array
    {
        $storefront = str_starts_with($site, 'storefront:');
        $agent = str_starts_with($site, 'agent:'); // Sprint 33.2: an agent's site has the storefront's sections about them, not the agency's

        $types = array_filter(self::TYPES, fn (array $type, string $key) => ! ($agent && in_array($key, self::NOT_FOR_AGENTS, true)) && ($agent || ! in_array($key, self::AGENTS_ONLY, true))
            && ($type['sites'] === self::SITES_ANY || $storefront || $agent), ARRAY_FILTER_USE_BOTH);
        foreach ($types as $key => $type) {
            $types[$key]['group'] = $type['group'] ?? self::GROUP_OF[$key] ?? 'content';
        }

        return $types;
    }
}
