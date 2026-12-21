<?php

namespace App\Domain\Site\Templates;

/**
 * The content of the six ready-made websites (Sprint 30.7b). Each has its own layout and photos and
 * complete wording; {agency}, {about}, {phone} and {email} are filled in with the agency's details.
 * Photos are free-to-use Pexels photos kept on Soldly at /images/site-templates/library.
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
                'order' => ['hero', 'numbers', 'listings', 'services', 'story', 'featured', 'quote', 'gallery', 'how', 'faq', 'appraisal', 'band'],
            ]),
            self::site('modern', 'Modern', 'Big bold type, high contrast and a single strong accent colour.', [
                'hero' => ['eyebrow' => 'Real estate, made simple', 'heading' => 'Sell smarter. Move sooner.', 'text' => '{agency} combines local expertise with modern tools, so you always know where your sale stands.', 'style' => 'banner', 'image' => 'house-contemporary', 'search' => true],
                'photos' => ['house-white-modern', 'living-loft', 'kitchen-pendants', 'house-timber-modern', 'bathroom', 'stairs'],
                'band' => 'pool-night',
                'split' => 'house-white-gable',
                'quote' => 'living-loft',
                'order' => ['hero', 'numbers', 'services', 'listings', 'how', 'featured', 'quote', 'story', 'gallery', 'appraisal', 'band'],
            ]),
            self::site('coastal', 'Coastal', 'Sand and ocean blues, soft shapes and an easy, relaxed feel.', [
                'hero' => ['eyebrow' => '{agency}', 'heading' => 'Life is better by the water', 'text' => 'Beach houses, family homes and apartments along the coast, sold by people who live here.', 'style' => 'banner', 'image' => 'houses-waterfront', 'search' => true],
                'photos' => ['beach-palms', 'house-bungalow', 'dining-garden', 'beach-clear', 'bedroom-soft', 'house-sunset'],
                'band' => 'sunset-sea',
                'split' => 'house-white-gable',
                'quote' => 'beach-clear',
                'order' => ['hero', 'places', 'listings', 'story', 'numbers', 'gallery', 'quote', 'services', 'faq', 'appraisal', 'band'],
            ]),
            self::site('prestige', 'Prestige', 'Black and champagne, serif type and generous space, like a luxury magazine.', [
                'hero' => ['eyebrow' => '{agency} · Prestige', 'heading' => 'Exceptional homes, handled with discretion', 'text' => 'A considered campaign for every home, and a private, personal service from first meeting to settlement.', 'style' => 'banner', 'image' => 'house-stone-estate', 'search' => false],
                'photos' => ['living-loft', 'pool-night', 'kitchen-island', 'bathroom', 'stairs', 'house-sunset'],
                'band' => 'pool-night',
                'split' => 'living-curved',
                'quote' => 'house-stone-estate',
                'order' => ['hero', 'featured', 'story', 'numbers', 'listings', 'gallery', 'quote', 'services', 'appraisal', 'band'],
            ]),
            self::site('rural', 'Rural', 'Earthy greens and warm tones, wide landscapes and lifestyle property.', [
                'hero' => ['eyebrow' => '{agency}', 'heading' => 'Room to breathe', 'text' => 'Acreage, farms and country homes, sold by agents who know the land, the water and the roads.', 'style' => 'banner', 'image' => 'house-lawn-long', 'search' => true],
                'photos' => ['house-green-roof', 'forest', 'cabin-view', 'dining-rustic', 'kitchen-brick', 'house-lawn-wide'],
                'band' => 'cabin-view',
                'split' => 'house-single-storey',
                'quote' => 'forest',
                'order' => ['hero', 'story', 'places', 'listings', 'numbers', 'featured', 'quote', 'how', 'gallery', 'appraisal', 'band'],
            ]),
            self::site('rentals', 'Rentals first', 'Fresh and friendly, for agencies that lead with property management.', [
                'hero' => ['eyebrow' => '{agency} · Property management', 'heading' => 'Your investment, in good hands', 'text' => 'Careful tenant selection, fast repairs and clear statements. Homes to rent, and peace of mind for owners.', 'style' => 'banner', 'image' => 'apartments', 'search' => true],
                'photos' => ['kitchen-white', 'bedroom-hotel', 'living-bright', 'kitchen-open', 'bedroom-twin', 'house-garden'],
                'band' => 'handshake',
                'split' => 'kitchen-open',
                'quote' => 'living-bright',
                'order' => ['hero', 'numbers', 'services', 'listings', 'story', 'how', 'quote', 'faq', 'appraisal', 'band'],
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
