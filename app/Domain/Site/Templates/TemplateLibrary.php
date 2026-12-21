<?php

namespace App\Domain\Site\Templates;

/**
 * The content of the ten ready-made websites (Sprint 30.7b; four more and a design of their own each in 51.7). Each has its own layout and photos and
 * complete wording; {agency}, {about}, {phone} and {email} are filled in with the agency's details.
 * Photos are free-to-use Pexels and Unsplash photos kept on Soldly at /images/site-templates/library (CREDITS.md).
 */
final class TemplateLibrary
{
    private const P = '/images/site-templates/library/';

    /**
     * @return list<array{key: string, name: string, description: string, pages: list<array{title: string, slug: string, in_menu: bool, sections: list<array<string, mixed>>, look?: string}>}>
     */
    public static function all(): array
    {
        return [
            self::site('classic', 'Classic', 'Timeless navy and brass, elegant serif headings, search front and centre.', [
                'hero' => ['eyebrow' => '{agency}', 'heading' => 'Find the home that fits your life', 'text' => 'Local agents, honest advice and a choice in how you sell: full service, or privately with our help.', 'style' => 'banner', 'image' => 'house-dusk-blue', 'search' => true],
                'photos' => ['living-bright', 'kitchen-island', 'house-garden', 'bedroom-soft', 'dining-garden', 'house-lawn-wide'],
                'band' => 'house-twilight',
                'split' => 'house-dusk-grey',
                'quote' => 'living-curved',
                'order' => ['hero', 'numbers', 'listings', 'services', 'story', 'team', 'featured', 'quote', 'gallery', 'how', 'faq', 'appraisal', 'band'],
            ]),
            self::site('modern', 'Modern', 'Big bold type, high contrast and a single strong accent colour.', [
                'hero' => ['eyebrow' => 'Real estate, made simple', 'heading' => 'Sell smarter. Move sooner.', 'text' => '{agency} combines local expertise with modern tools, so you always know where your sale stands.', 'style' => 'split_photo', 'image' => 'house-contemporary', 'search' => true],
                'photos' => ['house-white-modern', 'living-loft', 'kitchen-pendants', 'house-timber-modern', 'bathroom', 'stairs'],
                'band' => 'pool-night',
                'split' => 'house-white-gable',
                'quote' => 'living-loft',
                'order' => ['hero', 'services', 'listings', 'numbers', 'how', 'featured', 'team', 'quote', 'gallery', 'appraisal', 'band'],
            ]),
            self::site('coastal', 'Coastal', 'Sand and ocean blues, soft shapes and an easy, relaxed feel.', [
                'hero' => ['eyebrow' => '{agency}', 'heading' => 'Life is better by the water', 'text' => 'Beach houses, family homes and apartments along the coast, sold by people who live here.', 'style' => 'fullscreen', 'image' => 'houses-waterfront', 'search' => true],
                'photos' => ['beach-palms', 'house-bungalow', 'dining-garden', 'beach-clear', 'bedroom-soft', 'house-sunset'],
                'band' => 'sunset-sea',
                'split' => 'house-white-gable',
                'quote' => 'beach-clear',
                'order' => ['hero', 'places', 'listings', 'story', 'team', 'gallery', 'quote', 'services', 'faq', 'appraisal', 'band'],
            ]),
            self::site('prestige', 'Prestige', 'Black and champagne, serif type and generous space, like a luxury magazine.', [
                'hero' => ['eyebrow' => '{agency} · Prestige', 'heading' => 'Exceptional homes, handled with discretion', 'text' => 'A considered campaign for every home, and a private, personal service from first meeting to settlement.', 'style' => 'magazine', 'image' => 'house-stone-estate', 'search' => false],
                'photos' => ['living-loft', 'pool-night', 'kitchen-island', 'bathroom', 'stairs', 'house-sunset'],
                'band' => 'pool-night',
                'split' => 'living-curved',
                'quote' => 'house-stone-estate',
                'order' => ['hero', 'featured', 'listings', 'story', 'numbers', 'gallery', 'team', 'quote', 'appraisal', 'band'],
            ]),
            self::site('rural', 'Rural', 'Earthy greens and warm tones, wide landscapes and lifestyle property.', [
                'hero' => ['eyebrow' => '{agency}', 'heading' => 'Room to breathe', 'text' => 'Acreage, farms and country homes, sold by agents who know the land, the water and the roads.', 'style' => 'card', 'image' => 'house-lawn-long', 'search' => true],
                'photos' => ['house-green-roof', 'forest', 'cabin-view', 'dining-rustic', 'kitchen-brick', 'house-lawn-wide'],
                'band' => 'cabin-view',
                'split' => 'house-single-storey',
                'quote' => 'forest',
                'order' => ['hero', 'places', 'listings', 'story', 'numbers', 'featured', 'team', 'quote', 'how', 'appraisal', 'band'],
            ]),
            self::site('rentals', 'Rentals first', 'Fresh and friendly, for agencies that lead with property management.', [
                'hero' => ['eyebrow' => '{agency} · Property management', 'heading' => 'Your investment, in good hands', 'text' => 'Careful tenant selection, fast repairs and clear statements. Homes to rent, and peace of mind for owners.', 'style' => 'dark', 'image' => 'apartments', 'search' => true, 'search_default' => 'rent'],
                'photos' => ['kitchen-white', 'bedroom-hotel', 'living-bright', 'kitchen-open', 'bedroom-twin', 'house-garden'],
                'band' => 'handshake',
                'split' => 'kitchen-open',
                'quote' => 'living-bright',
                'order' => ['hero', 'numbers', 'services', 'listings', 'story', 'how', 'team', 'quote', 'faq', 'appraisal', 'band'],
            ]),
            self::site('urban', 'Urban', 'Inner-city apartments and townhouses: black and white, huge type and one electric accent.', [
                'hero' => ['eyebrow' => '{agency} · City living', 'heading' => 'Live close to everything', 'text' => 'Apartments, townhouses and terraces in the inner city, sold and leased by agents who live around the corner.', 'style' => 'stacked', 'image' => 'city-skyline', 'search' => true],
                'photos' => ['apartment-tower', 'apartment-plants', 'apartment-living', 'living-open-modern', 'apartment-bright', 'newbuild-architect'],
                'band' => 'apartment-tower',
                'split' => 'living-open-modern',
                'quote' => 'apartment-living',
                'order' => ['hero', 'numbers', 'places', 'listings', 'story', 'team', 'gallery', 'quote', 'faq', 'appraisal', 'band'],
                'blocks' => [
                    'places' => ['heading' => 'Find your part of the city', 'text' => 'Every building, every street and what it is really like to live there.', 'items' => [
                        ['image' => '{p0}', 'title' => 'Apartments', 'text' => 'Lifts, views and the city at your door.', 'href' => '/properties'],
                        ['image' => '{p1}', 'title' => 'Townhouses', 'text' => 'Room for a family, minutes from the centre.', 'href' => '/properties'],
                        ['image' => '{p3}', 'title' => 'Investors', 'text' => 'Strong rents and a team to manage them.', 'href' => '/renting'],
                    ]],
                    'story' => ['heading' => 'We know every building', 'text' => "Strata, body corporate fees, parking and the best floor plans: {agency} knows the buildings as well as the people who live in them.\n\nSelling an apartment? We show it at its best and tell you exactly how the campaign is going.", 'button_label' => 'Meet the team', 'button_href' => '/our-story'],
                    'faq' => ['items' => [
                        ['question' => 'What should I check in the strata report?', 'answer' => 'Levies, the sinking fund, planned works and any disputes. We help you read it before you make an offer.'],
                        ['question' => 'How do you sell an apartment well?', 'answer' => 'Professional photos and floor plan, the best time for open homes, and buyers from our own list of people looking in your building.'],
                        ['question' => 'Can I sell privately with your help?', 'answer' => 'Yes. Choose a fixed-price package and we help at the moments that matter, such as inspections and offers.'],
                    ]],
                ],
            ]),
            self::site('boutique', 'Boutique', 'A small family agency: warm cream and terracotta, a serif with character, and photos in soft arches.', [
                'hero' => ['eyebrow' => 'A small agency, by choice', 'heading' => 'Every home, personally looked after', 'text' => '{agency} takes on fewer homes so each one gets our full attention, from the first coffee to the last key.', 'style' => 'arch', 'image' => 'cottage-autumn', 'search' => false],
                'photos' => ['living-styled', 'room-minimal', 'house-red-roof', 'living-classic', 'house-cabin-dusk', 'house-porch'],
                'band' => 'house-cabin-dusk',
                'split' => 'living-styled',
                'quote' => 'room-minimal',
                'order' => ['hero', 'story', 'listings', 'quote', 'team', 'services', 'gallery', 'how', 'appraisal', 'band'],
                'blocks' => [
                    'story' => ['heading' => 'Why we stay small', 'text' => "We are a family business. You deal with the same person from the appraisal to settlement, and they answer their own phone.\n\nWe would rather sell fewer homes well than many homes in a hurry.", 'button_label' => 'Our story', 'button_href' => '/our-story', 'image_side' => 'left'],
                    'quote' => ['style' => 'cards'],
                    'listings' => ['heading' => 'Homes we are looking after'],
                    'gallery' => ['heading' => 'The details matter'],
                ],
            ]),
            self::site('family', 'Family', 'Bright and friendly for family suburbs: schools, parks and room to grow.', [
                'hero' => ['eyebrow' => '{agency}', 'heading' => 'Room for everyone to grow', 'text' => 'Family homes near good schools, parks and sport, sold by local parents who know the area.', 'style' => 'split', 'image' => 'house-porch', 'search' => true],
                'photos' => ['kitchen-couple', 'dining-family', 'family-sofa', 'house-pool-palms', 'family-beach', 'house-garden'],
                'band' => 'family-beach',
                'split' => 'dining-family',
                'quote' => 'house-pool-palms',
                'order' => ['hero', 'numbers', 'listings', 'places', 'team', 'services', 'how', 'quote', 'faq', 'appraisal', 'band'],
                'blocks' => [
                    'places' => ['heading' => 'What families ask us about', 'text' => 'Ask us about any street, school zone or park.', 'items' => [
                        ['image' => '{p1}', 'title' => 'School zones', 'text' => 'Homes inside the zones families ask for most.', 'href' => '/properties'],
                        ['image' => '{p3}', 'title' => 'Big backyards', 'text' => 'Pools, lawns and room for the trampoline.', 'href' => '/properties'],
                        ['image' => '{p4}', 'title' => 'Near parks and the beach', 'text' => 'Weekends sorted, minutes from home.', 'href' => '/properties'],
                    ]],
                    'listings' => ['heading' => 'Family homes for sale'],
                    'team' => ['heading' => 'Local parents, local agents'],
                ],
            ]),
            self::site('newhomes', 'New homes', 'For new estates, house and land and off-the-plan projects: clean, technical and full of facts.', [
                'hero' => ['eyebrow' => 'Now selling', 'heading' => 'Brand new homes, ready when you are', 'text' => 'House and land, townhouses and off-the-plan apartments from builders we trust, with {agency} beside you from contract to keys.', 'style' => 'project', 'image' => 'newbuild-modern', 'search' => false],
                'photos' => ['estate-new', 'newbuild-timber', 'plans', 'newbuild-architect', 'newbuild-brick', 'site-crew'],
                'band' => 'newbuild-timber',
                'split' => 'plans',
                'quote' => 'newbuild-architect',
                'order' => ['hero', 'numbers', 'services', 'listings', 'how', 'story', 'team', 'gallery', 'faq', 'appraisal', 'band'],
                'blocks' => [
                    'services' => ['heading' => 'Three ways to buy new', 'text' => 'Every option comes with plans, inclusions and a clear timeline before you sign.', 'items' => [
                        ['image' => '{p0}', 'title' => 'House and land', 'text' => 'Choose your block and your design, with a fixed-price build contract.', 'href' => '/properties'],
                        ['image' => '{p1}', 'title' => 'Ready to move in', 'text' => 'Finished homes you can walk through today and move into this season.', 'href' => '/properties'],
                        ['image' => '{p3}', 'title' => 'Off the plan', 'text' => 'Secure today’s price with a deposit, and settle when it is built.', 'href' => '/properties'],
                    ]],
                    'how' => ['heading' => 'From deposit to keys', 'items' => [
                        ['title' => 'Choose', 'text' => 'Pick a home or a block and design, and see every inclusion in writing.'],
                        ['title' => 'Secure it', 'text' => 'A small holding deposit, then contracts reviewed by your conveyancer.'],
                        ['title' => 'Build updates', 'text' => 'Photos and dates at every stage, from slab to lock-up.'],
                        ['title' => 'Handover', 'text' => 'A full inspection with you before you take the keys.'],
                    ]],
                    'story' => ['heading' => 'On your side, not the builder’s', 'text' => "{agency} works for buyers of new homes too. We compare builders, read the inclusions with you and make sure the price is fair.\n\nWhen the home is finished, we walk through it with you before handover.", 'button_label' => 'Talk to us', 'button_href' => '/get-in-touch'],
                    'listings' => ['heading' => 'New homes for sale'],
                    'faq' => ['items' => [
                        ['question' => 'What is included in the price?', 'answer' => 'Each listing has the full inclusions list. Ask us and we will go through it line by line.'],
                        ['question' => 'What if the build runs late?', 'answer' => 'Your contract sets out what happens. We read it with you before you sign.'],
                        ['question' => 'Can I see a finished home?', 'answer' => 'Yes. We arrange visits to display homes and finished homes by the same builder.'],
                    ]],
                    'gallery' => ['heading' => 'Finishes and floor plans'],
                ],
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array{key: string, name: string, description: string, pages: list<array{title: string, slug: string, in_menu: bool, sections: list<array<string, mixed>>, look?: string}>}
     */
    private static function site(string $key, string $name, string $description, array $d): array
    {
        $rentals = $key === 'rentals';
        $prestige = $key === 'prestige';
        $photos = array_map(fn (string $p) => self::P.$p.'.jpg', $d['photos']);
        $hero = $d['hero'];

        $blocks = [
            'hero' => ['type' => 'hero', 'data' => [
                'eyebrow' => $hero['eyebrow'], 'heading' => $hero['heading'], 'text' => $hero['text'],
                'primary_label' => $rentals ? 'Rent with us' : 'Book a free appraisal', 'primary_href' => $rentals ? '/get-in-touch' : '/estimate',
                'secondary_label' => $rentals ? 'Homes for rent' : 'Browse homes', 'secondary_href' => $rentals ? '/properties?type=rent' : '/properties',
                'style' => $hero['style'], 'image' => self::P.$hero['image'].'.jpg', 'show_search' => $hero['search'],
                'search_default' => $hero['search_default'] ?? 'buy',
            ]],
            'numbers' => ['type' => 'numbers', 'data' => ['heading' => '', 'style' => 'overlap']],
            'listings' => ['type' => 'listings', 'data' => ['heading' => $rentals ? 'Latest homes' : ($prestige ? 'The collection' : 'Homes for sale'), 'count' => '6']],
            'featured' => ['type' => 'featured_listing', 'data' => ['heading' => $prestige ? 'Signature home' : 'Featured home', 'button_label' => 'View this home']],
            'services' => ['type' => 'image_cards', 'data' => [
                'heading' => $rentals ? 'Everything your property needs' : 'However you want to sell',
                'text' => $rentals ? 'One local team for tenants, repairs, inspections and statements.' : 'Choose the help that suits you. Every option includes your listing on the major property sites.',
                'style' => 'services',
                'items' => $rentals ? [
                    ['image' => $photos[0], 'title' => 'Tenant selection', 'text' => 'Identity, income, references and rental history checked before we recommend anyone.', 'href' => '/get-in-touch'],
                    ['image' => $photos[1], 'title' => 'Repairs and inspections', 'text' => 'Trusted local trades, routine inspections with photos, and you approve anything over your limit.', 'href' => '/get-in-touch'],
                    ['image' => $photos[2], 'title' => 'Statements you can read', 'text' => 'Monthly statements and an end-of-year summary ready for your accountant.', 'href' => '/get-in-touch'],
                ] : [
                    ['image' => $photos[0], 'title' => 'Full service', 'text' => 'We handle everything: price advice, marketing, inspections, offers and settlement.', 'href' => '/estimate'],
                    ['image' => $photos[1], 'title' => 'Sell privately, with our help', 'text' => 'A fixed-price package and our support at the moments that matter, for a fraction of the commission.', 'href' => '/selling'],
                    ['image' => $photos[2], 'title' => 'Free appraisal', 'text' => 'Know what your home is worth, based on recent sales nearby, before you decide anything.', 'href' => '/estimate'],
                ],
            ]],
            'places' => ['type' => 'image_cards', 'data' => [
                'heading' => $key === 'rural' ? 'The lifestyle' : 'Where we sell',
                'text' => $key === 'rural' ? 'From small acreage to working farms, we know what makes each property special.' : 'The suburbs we know best. Ask us about any street.',
                'style' => 'places',
                'items' => $key === 'rural' ? [
                    ['image' => $photos[0], 'title' => 'Acreage', 'text' => 'Space, privacy and room for the horses.', 'href' => '/properties'],
                    ['image' => $photos[1], 'title' => 'Bush and forest', 'text' => 'Quiet retreats among the trees.', 'href' => '/properties'],
                    ['image' => $photos[2], 'title' => 'Views', 'text' => 'Homes that make the most of the land.', 'href' => '/properties'],
                ] : [
                    ['image' => $photos[0], 'title' => 'By the beach', 'text' => 'Walk to the sand and the morning swim.', 'href' => '/properties'],
                    ['image' => $photos[1], 'title' => 'Family streets', 'text' => 'Quiet streets close to schools and parks.', 'href' => '/properties'],
                    ['image' => $photos[3], 'title' => 'On the water', 'text' => 'Waterfront homes and apartments.', 'href' => '/properties'],
                ],
            ]],
            'story' => ['type' => 'image_text', 'data' => [
                'heading' => $rentals ? 'Looking after your investment' : ($prestige ? 'A private, personal service' : 'A local team you can talk to'),
                'text' => $rentals
                    ? "From finding the right tenant to routine inspections and repairs, {agency} looks after your property as if it were our own.\n\nYou get clear statements, quick answers and a property manager who knows your home."
                    : ($prestige
                        ? "Every prestige home deserves a campaign as considered as the home itself. {agency} brings beautiful photography, a carefully chosen buyer list and complete discretion.\n\nWe meet you, listen, and tailor every step to you."
                        : "At {agency} we sell homes in the streets we know. You get honest advice on price, a marketing plan that suits your home, and regular updates until the keys are handed over.\n\nPrefer to sell privately? Choose a fixed-price package and we help at the moments that matter."),
                'button_label' => $rentals ? 'Talk to a property manager' : 'Meet the team',
                'button_href' => $rentals ? '/get-in-touch' : '/our-story',
                'image' => self::P.$d['split'].'.jpg',
                'image_side' => $prestige ? 'left' : 'right',
            ]],
            'quote' => ['type' => 'testimonials', 'data' => ['heading' => 'In our clients\' words', 'count' => '3', 'style' => 'spotlight', 'image' => self::P.$d['quote'].'.jpg']],
            'gallery' => ['type' => 'gallery', 'data' => [
                'heading' => $prestige ? 'Living, beautifully' : 'Homes we love',
                'text' => 'A few of the rooms, gardens and views that make a house a home.',
                'items' => array_map(fn (string $img) => ['image' => $img, 'caption' => self::caption($img)], array_slice($photos, 0, 5)),
            ]],
            'how' => ['type' => 'steps', 'data' => ['heading' => $rentals ? 'Switching to us is easy' : 'How selling with us works', 'items' => $rentals ? [
                ['title' => 'Tell us about your property', 'text' => 'A quick call or message; we look at the rent it could earn.'],
                ['title' => 'We handle the switch', 'text' => 'We contact your current agent and tenants, and transfer the paperwork.'],
                ['title' => 'Relax', 'text' => 'Statements, inspections and repairs, all handled and all visible to you.'],
            ] : [
                ['title' => 'Free appraisal', 'text' => 'We look at your home and recent sales nearby, and agree a plan and a price guide.'],
                ['title' => 'Marketing', 'text' => 'Professional photos, the major property sites, signboard and open homes.'],
                ['title' => 'Offers', 'text' => 'Every offer in writing, with our advice. The final say is always yours.'],
                ['title' => 'Settlement', 'text' => 'We work with your conveyancer right through to handing over the keys.'],
            ]]],
            'faq' => ['type' => 'faq', 'data' => ['heading' => 'Common questions', 'items' => $rentals ? [
                ['question' => 'What does property management cost?', 'answer' => 'Ask us for a quote for your property. Our fees are written in your management agreement, with nothing hidden.'],
                ['question' => 'How do you choose tenants?', 'answer' => 'We check identity, income, references and rental history, and recommend the applicant we think is best. You decide.'],
                ['question' => 'Can I see what is happening?', 'answer' => 'Yes. Statements, inspection reports and repairs are there for you whenever you like.'],
            ] : [
                ['question' => 'How much is my home worth?', 'answer' => 'Start with a free online estimate, then book an appraisal for a price guide based on recent sales nearby.'],
                ['question' => 'Can I sell privately with your help?', 'answer' => 'Yes. Choose a fixed-price package and we help at the moments that matter, such as inspections and offers.'],
                ['question' => 'How long does it take to sell?', 'answer' => 'It depends on the home and the market. We share what similar homes nearby have taken at your appraisal.'],
                ['question' => 'Is there a lock-in contract?', 'answer' => 'We explain the agreement before you sign, including how and when it can end.'],
            ]]],
            'appraisal' => ['type' => 'appraisal_split', 'data' => [
                'heading' => $rentals ? 'What could your property rent for?' : 'What is your home worth?',
                'text' => $rentals ? 'Start with an instant estimate, then a rental appraisal from our team.' : 'Get an instant estimate now, then a price guide from a local agent who knows your street.',
                'image' => $photos[5],
                'items' => [['text' => 'Free and no obligation'], ['text' => 'Based on recent sales nearby'], ['text' => 'A real local agent, not a call centre']],
            ]],
            'band' => ['type' => 'image_band', 'data' => [
                'image' => self::P.$d['band'].'.jpg',
                'heading' => $rentals ? 'Ready to make the switch?' : ($prestige ? 'Begin the conversation' : 'Thinking of selling?'),
                'text' => 'Call {phone}, email {email}, or send us a message. We reply within one business day.',
                'button_label' => 'Get in touch', 'button_href' => '/get-in-touch',
            ]],
        ];

        // Sprint 51.7: every home page shows the team, and each agent's photo links to their own website.
        $blocks['team'] = ['type' => 'team', 'data' => ['heading' => $rentals ? 'Your property managers' : 'Meet the team', 'style' => 'portraits']];
        // A template's own words for a block; {p0}..{p5} are its photos.
        $tokens = [];
        foreach ($photos as $i => $photo) {
            $tokens['{p'.$i.'}'] = $photo;
        }
        $overrides = is_array($d['blocks'] ?? null) ? $d['blocks'] : [];
        foreach ($overrides as $block => $data) {
            if (! is_array($data) || ! isset($blocks[$block])) {
                continue;
            }
            array_walk_recursive($data, function (mixed &$value) use ($tokens): void {
                $value = is_string($value) ? strtr($value, $tokens) : $value;
            });
            $blocks[$block]['data'] = array_merge($blocks[$block]['data'], $data);
        }

        /** @var list<array<string, mixed>> $home */
        $home = array_map(fn (string $b) => $blocks[$b], $d['order']);

        return ['key' => $key, 'name' => $name, 'description' => $description, 'pages' => [
            ['title' => 'Home', 'slug' => '', 'in_menu' => false, 'sections' => $home],
            ['title' => 'Our story', 'slug' => 'our-story', 'in_menu' => true, 'sections' => [
                ['type' => 'hero', 'data' => ['heading' => 'About {agency}', 'text' => 'Local people, selling and looking after homes in the area we live in.', 'style' => 'banner', 'image' => self::P.$d['split'].'.jpg']],
                ['type' => 'image_text', 'data' => ['heading' => 'Our story', 'text' => "{about}\n\nWe believe selling a home should feel clear and calm. You always know what is happening, what it costs and what comes next.", 'image' => $photos[3], 'image_side' => 'right']],
                ['type' => 'numbers', 'data' => ['heading' => '', 'style' => 'band']],
                ['type' => 'team', 'data' => ['heading' => 'Meet the team', 'style' => 'portraits']],
                $blocks['quote'],
                $blocks['band'],
            ]],
            ['title' => 'Selling', 'slug' => 'selling', 'in_menu' => true, 'sections' => [
                ['type' => 'hero', 'data' => ['heading' => 'Selling with {agency}', 'text' => 'Full service, or selling privately with our support. Either way, you are listed on the major property sites.', 'primary_label' => 'Book a free appraisal', 'primary_href' => '/estimate', 'style' => 'banner', 'image' => self::P.'house-twilight.jpg']],
                $blocks['services'],
                $blocks['how'],
                ['type' => 'pricing', 'data' => ['heading' => 'Selling privately with our help', 'text' => 'Fixed prices, including GST. No commission.']],
                ['type' => 'results', 'data' => ['heading' => 'Our results']],
                $blocks['appraisal'],
            ]],
            ['title' => 'Renting', 'slug' => 'renting', 'in_menu' => true, 'sections' => [
                ['type' => 'hero', 'data' => ['heading' => 'Renting with {agency}', 'text' => 'Homes to rent, and a property management service owners recommend.', 'primary_label' => 'Talk to us', 'primary_href' => '/get-in-touch', 'secondary_label' => 'Homes for rent', 'secondary_href' => '/properties?type=rent', 'style' => 'banner', 'image' => self::P.'kitchen-open.jpg']],
                ['type' => 'listings', 'data' => ['heading' => 'Latest homes', 'count' => '6']],
                ['type' => 'image_text', 'data' => ['heading' => 'Own an investment property?', 'text' => 'Careful tenant selection, routine inspections with photos, fast repairs and clear statements. Ask us what your property could earn.', 'button_label' => 'Ask for a rental appraisal', 'button_href' => '/get-in-touch', 'image' => self::P.'bedroom-hotel.jpg', 'image_side' => 'left']],
                $blocks['faq'],
            ]],
            ['title' => 'Get in touch', 'slug' => 'get-in-touch', 'in_menu' => true, 'sections' => [
                ['type' => 'hero', 'data' => ['heading' => 'Get in touch', 'text' => 'Call {phone} or email {email}. Or send a message and we will reply within one business day.', 'style' => 'banner', 'image' => self::P.'coffee.jpg']],
                ['type' => 'contact_form', 'data' => ['heading' => 'Send us a message', 'text' => 'Tell us a little about what you need.', 'button_label' => 'Send']],
                ['type' => 'map', 'data' => ['heading' => 'Find us', 'address' => '', 'text' => '']],
            ]],
        ]];
    }

    /** A short caption that matches what a library photo shows. */
    private static function caption(string $image): string
    {
        $name = basename($image, '.jpg');
        foreach ([
            'living' => 'Living', 'kitchen' => 'Kitchen', 'bedroom' => 'Bedroom', 'dining' => 'Dining', 'bathroom' => 'Bathroom',
            'stairs' => 'Inside', 'pool' => 'Pool', 'beach' => 'The coast', 'sunset' => 'The coast', 'forest' => 'Bush', 'cabin' => 'Views',
            'apartments' => 'Apartments', 'coffee' => 'Local life', 'house' => 'Outside',
        ] as $prefix => $caption) {
            if (str_starts_with($name, $prefix)) {
                return $caption;
            }
        }

        return '';
    }
}
