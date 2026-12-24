<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Database\Seeders;

use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Utils;
use Aimeos\Cms\Validation;
use Illuminate\Support\Str;


/**
 * Fade theme demo for the fictional Kingsley Barber Co. barbershop in Cologne.
 */
class FadeDemo extends AbstractDemo
{
    /** @var array<string, string> Meta descriptions keyed by page path */
    protected const DESCRIPTIONS = [
        'barbers' => 'Meet the barbers of Kingsley Barber Co. in Cologne-Ehrenfeld: fade, beard and straight razor specialists with their own booking calendars.',
        'beard-care' => 'How to grow and care for a beard: washing, oiling, trimming and the tools our barbers recommend between two visits.',
        'book' => 'Book your haircut, beard trim or hot towel shave at Kingsley Barber Co. in Cologne-Ehrenfeld online. We confirm within one hour.',
        'careers' => 'Barber jobs in Cologne: work at Kingsley Barber Co. with a fixed salary, paid education days and your own regulars.',
        'first-cut' => 'Kids haircuts in Cologne: a calm first cut with certificate and a lock of hair to take home, plus cuts for kids up to 12.',
        'gift-cards' => 'Kingsley Barber Co. gift cards for haircuts, hot towel shaves and grooming products in Cologne, valid for three years.',
        'how-to-ask-for-a-fade' => 'Low, mid, high, skin or taper? How to ask your barber for the right fade and what the clipper numbers mean.',
        'hot-towel-shave' => 'What happens during a traditional hot towel shave with a straight razor, how long it lasts and who it is for.',
        'imprint' => 'Legal notice of Kingsley Barber Co. GmbH, Cologne.',
        'journal' => 'The Kingsley journal: haircut guides, beard care and grooming advice from our barbers in Cologne.',
        'privacy' => 'Privacy policy of Kingsley Barber Co. GmbH, Cologne.',
        'services' => 'Services and prices at Kingsley Barber Co. in Cologne: haircuts, skin fades, beard trims, hot towel shaves and grooming packages.',
        'shaves' => 'Hot towel shaves and beard trims in Cologne: straight razor shaves, beard sculpting and line-ups by Kingsley Barber Co.',
        'visit' => 'Visit Kingsley Barber Co. on Venloer Straße in Cologne-Ehrenfeld: opening hours, walk-ins, directions and parking.',
    ];

    /** Curated Unsplash photos used by the barbershop demo */
    protected const PHOTOS = [
        'barber-1' => ['photo-1553521041-d168abd31de3', 'Dean Kingsley', 'Black and white portrait of a barber holding his scissors', 'faces', 'height' => 1875],
        'barber-2' => ['photo-1635273051937-a0ddef9573b6', 'Mateo Ruiz', 'Barber in a straw hat and braces styling a client\'s hair', 'left', 'height' => 2250],
        'barber-3' => ['photo-1598524374912-6b0b0bab43dd', 'Lukas Brandt', 'Barber with glasses finishing a fade with hairspray', 'top', 'height' => 2250],
        'barber-4' => ['photo-1787008543379-91aaa64b0003', 'Omar Haddad', 'Barber with a beard cutting curly hair', 'top', 'height' => 2252],
        'beard-profile' => ['photo-1630827020718-3433092696e7', 'Sculpted beard', 'Profile of a man with a full, sculpted beard and a fade', 'height' => 2250],
        'beard-scissors' => ['photo-1599011176306-4a96f1516d4d', 'Beard trim', 'Barber shaping a beard with scissors and comb', 'height' => 2250],
        'beard-trim' => ['photo-1705976062088-5433328c2dcd', 'Beard detailing', 'Barber trimming a beard with a trimmer in a dark barbershop', 'height' => 1000],
        'chair' => ['photo-1621645582931-d1d3e6564943', 'Vintage barber chair', 'Vintage chrome barber chair in a dark barbershop', 'height' => 1875],
        'clipper-fade' => ['photo-1648221122323-572c13a31663', 'Clipper fade', 'Barber blending a fade with clippers', 'height' => 2250],
        'clipper-gloves' => ['photo-1788328155052-e02abe9ba983', 'Line-up', 'Barber lining up a hairline with a trimmer', 'height' => 2266],
        'crop' => ['photo-1640301133543-41fe25ad6450', 'Textured crop', 'Barber finishing a short textured crop with clippers', 'height' => 1875],
        'floor' => ['photo-1759134198561-e2041049419c', 'Barbershop floor', 'Barbers at work on a long industrial barbershop floor', 'height' => 1875],
        'gold-lounge' => ['photo-1773904215697-e6c21fc27ac2', 'Golden barbershop', 'Rows of leather barber chairs under warm golden lights', 'height' => 2242],
        'hot-towel' => ['photo-1503951914875-452162b0f3f1', 'Straight razor shave', 'Barber shaving a reclining client with a straight razor', 'height' => 1000],
        'interior' => ['photo-1781455793310-8427c96454c7', 'The shop at night', 'Empty barbershop with leather chairs and warm lights', 'height' => 1028],
        'kid' => ['photo-1704072650662-76df3af134a7', 'First haircut', 'Boy in a barber cape during his haircut', 'faces', 'height' => 2250],
        'lather' => ['photo-1532710093739-9470acff878f', 'Lather', 'Barber applying shaving lather with a brush', 'height' => 1000],
        'pompadour' => ['photo-1582771498000-8ad44e6c84db', 'Pompadour', 'Barber finishing a pompadour with a brush', 'height' => 2250],
        'pompadour-portrait' => ['photo-1618049049816-43a00d5b0c3d', 'Modern quiff', 'Man with a textured quiff, short sides and a trimmed beard', 'height' => 2290],
        'razor-fade' => ['photo-1735150949874-ec9c9c82b2c4', 'Razor detail', 'Barber detailing a fade with a straight razor', 'height' => 1875],
        'razor-line' => ['photo-1599351431202-1e0f0137899a', 'Razor line', 'Tattooed barber cutting a sharp line with a straight razor', 'height' => 2247],
        'red-chair' => ['photo-1592647420148-bfcc177e2117', 'Vintage room', 'Red vintage barber chair in a room full of framed pictures', 'height' => 1038],
        'scissors-fade' => ['photo-1647140655214-e4a2d914971f', 'Scissor work', 'Barber cutting the top of a fade with scissors', 'height' => 1875],
        'shave' => ['photo-1739302493888-6f96cbc37105', 'Classic shave', 'Barber shaving a client with a straight razor', 'height' => 1125],
        'shave-foam' => ['photo-1733995471058-3d6ff2013de3', 'Hot towel shave', 'Smiling client with shaving foam during a hot towel shave', 'height' => 2250],
        'shop' => ['photo-1585747860715-2ba37e788b70', 'The barbershop', 'Black leather barber chairs in front of a brick wall with warm lights', 'height' => 996],
        'team-at-work' => ['photo-1512864084360-7c0c4d0a0845', 'Barber at work', 'Barber cutting a client\'s hair in a dark barbershop', 'height' => 1000],
        'textured' => ['photo-1567894340315-735d7c361db0', 'Curly top', 'Barber cutting a curly top with clippers', 'height' => 1995],
        'tools-slate' => ['photo-1621605815971-fbc98d665033', 'Tools of the trade', 'Clippers, scissors, comb and pomade on a slate board', 'height' => 1000],
        'tools-wood' => ['photo-1675599193741-e6f078a65fbd', 'Barber tools', 'Scissors, razor and clippers on a wooden counter', 'height' => 1000],
    ];

    private string $element;
    private string $journalId;
    /** @var array<string, string> */
    private array $icons = [];
    private string $logoFile;


    /**
     * Creates the hidden appointment booking page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addBook( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Book now',
            'title' => 'Book a Haircut or Shave | Kingsley Barber Co. Cologne',
            'path' => 'book',
            'type' => 'page',
            'status' => 2,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Take a *seat*',
                'subtitle' => 'Book an appointment',
                'text' => 'Choose your service, your barber and a time that suits you. We confirm your appointment within one hour during opening times.',
                'background' => ['id' => $this->wide( 'chair' ), 'type' => 'file'],
            ]],
            ['id' => 'booking-form', 'type' => 'contact', 'group' => 'main', 'data' => [
                'title' => 'Your appointment',
                'description' => 'In a hurry? Walk-ins are welcome Tuesday to Friday until 17:00 whenever a chair is free.',
                'inputs' => [
                    ['field' => 'name', 'required' => true, 'input' => 'text'],
                    ['field' => 'email', 'required' => true, 'input' => 'text'],
                    ['field' => 'telephone', 'required' => true, 'input' => 'text'],
                    ['field' => 'Service', 'required' => true, 'input' => 'select', 'options' => "Haircut\nSkin fade\nBuzz cut\nBeard trim\nHot towel shave\nCut & beard\nThe full Kingsley\nKids cut"],
                    ['field' => 'Barber', 'required' => false, 'input' => 'select', 'options' => "No preference\nDean\nMateo\nLukas\nOmar"],
                    ['field' => 'Preferred date and time', 'required' => true, 'input' => 'text'],
                    ['field' => 'Anything we should know?', 'required' => false, 'input' => 'textarea'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Booking questions',
                'items' => [
                    ['title' => 'Can I cancel or move my appointment?', 'text' => 'Yes, free of charge up to 12 hours before. Please give us a call if something comes up later.'],
                    ['title' => 'How long does a haircut take?', 'text' => 'Plan 30 minutes for a haircut, 45 for a skin fade and an hour for cut and beard.'],
                    ['title' => 'Should I come with clean hair?', 'text' => 'No need. Every cut starts with a wash, and we finish with styling products of your choice.'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the team page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addBarbers( PageView $home ) : static
    {
        $team = $this->page( [
            'lang' => 'en',
            'name' => 'Barbers',
            'title' => 'Our Barbers: Fade, Beard and Razor Specialists | Kingsley Barber Co. Cologne',
            'path' => 'barbers',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Steady hands, *sharp lines*',
                'subtitle' => 'Our barbers',
                'text' => 'Seven barbers and one apprentice, each with a speciality and a loyal following. Since 2011, Dean Kingsley has built a crew that cares about the details.',
                'buttons' => [
                    ['label' => 'Book with your barber', 'url' => '/book'],
                ],
                'background' => ['id' => $this->wide( 'team-at-work' ), 'type' => 'file'],
            ]],
            $this->team(),
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'Our story',
                'layout' => 'vertical',
                'items' => [
                    ['label' => '2011', 'title' => 'One chair', 'text' => 'Dean opens a single-chair shop in a backyard on Körnerstraße.'],
                    ['label' => '2014', 'title' => 'Venloer Straße', 'text' => 'Four chairs, a brick wall and the first hot towel cabinet.'],
                    ['label' => '2018', 'title' => 'The shave room', 'text' => 'A quiet room in the back, only for straight razor shaves.'],
                    ['label' => '2022', 'title' => 'Academy', 'text' => 'We start training our own apprentices and host fade workshops.'],
                    ['label' => '2025', 'title' => 'Recognised', 'text' => 'Voted best barbershop in Cologne by the readers of a city magazine.'],
                ],
            ]],
            $this->ethos(),
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'Got a *steady hand?*',
                'text' => 'We are always looking for barbers who care about their craft and their regulars.',
                'buttons' => [
                    ['label' => 'Open positions', 'url' => '/careers'],
                    ['label' => 'Visit the shop', 'url' => '/visit'],
                ],
            ]],
        ], $home );

        return $this->addCareers( $team );
    }


    /**
     * Creates the careers page below the team page.
     *
     * @param PageView $parent Team page
     * @return static Same object for fluent calls
     */
    protected function addCareers( PageView $parent ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Careers',
            'title' => 'Barber Jobs in Cologne | Kingsley Barber Co.',
            'path' => 'careers',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Join the *crew*',
                'subtitle' => 'Careers',
                'text' => 'Fixed salary, your own regulars and a team that shares what it knows. Everyone works four or five days a week, and Sundays and Mondays are always off.',
                'buttons' => [
                    ['label' => 'Send your application', 'url' => 'mailto:jobs@kingsleybarber.example'],
                ],
                'background' => ['id' => $this->wide( 'gold-lounge' ), 'type' => 'file'],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'tools-slate' ), 'type' => 'file'],
                'position' => 'grid-end',
                'ratio' => '1-1',
                'text' => "## What you get\n\n- A fixed salary above the tariff plus 10 percent of your product sales\n- Sundays and Mondays off, always\n- Ten paid education days a year, in Cologne, London or Amsterdam\n- Your own booking calendar from day one\n- New clippers and shears every two years, on us",
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Open positions',
                'columns' => '3',
                'cards' => [
                    ['title' => 'Senior barber (m/f/d)', 'text' => "**Full time**\nAt least four years in the chair, clean fades and a calm hand with the razor."],
                    ['title' => 'Barber (m/f/d)', 'text' => "**Full or part time**\nYou cut fades and classic styles and want to learn straight razor shaving with us."],
                    ['title' => 'Apprentice (m/f/d)', 'text' => "**Start in August**\nThree years of training with a mentor at your side and your first regulars in year two."],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'Come by for a *trial day*',
                'text' => 'Send us a few lines and photos of your work. A CV is welcome but not required, and every application gets an answer within a week.',
                'buttons' => [
                    ['label' => 'Send your application', 'url' => 'mailto:jobs@kingsleybarber.example'],
                    ['label' => 'Meet the barbers', 'url' => '/barbers'],
                ],
            ]],
        ], $parent );

        return $this;
    }


    /**
     * Creates the kids haircut page below the services page.
     *
     * @param PageView $parent Services page
     * @return static Same object for fluent calls
     */
    protected function addFirstCut( PageView $parent ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Kids & first cut',
            'title' => 'Kids Haircuts and First Haircut in Cologne | Kingsley Barber Co.',
            'path' => 'first-cut',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Their first cut, *done right*',
                'subtitle' => 'Kids & first cut',
                'text' => 'No rush, no tears, a lollipop at the end. Our barbers take their time with young clients, and the first haircut comes with a certificate and a lock of hair to keep.',
                'buttons' => [
                    ['label' => 'Book a kids cut', 'url' => '/book'],
                ],
                'background' => ['id' => $this->wide( 'kid' ), 'type' => 'file'],
            ]],
            ['id' => Utils::uid(), 'type' => 'pricing', 'group' => 'main', 'data' => [
                'title' => 'Kids prices',
                'text' => 'For children up to 12 years. Teenagers get the regular cut at the student price.',
                'items' => [
                    [
                        'name' => 'First haircut',
                        'prices' => [['id' => 'first', 'amount' => 25, 'label' => '€25']],
                        'text' => 'The big day.',
                        'features' => "- Extra time, no rush\n- Certificate with photo\n- A lock of hair to take home\n- Parent can sit right beside",
                        'url' => '/book',
                        'button' => 'Book the first cut',
                        'highlight' => true,
                        'badge' => 'With certificate',
                    ],
                    [
                        'name' => 'Kids cut',
                        'prices' => [['id' => 'kids', 'amount' => 22, 'label' => '€22']],
                        'text' => 'Up to 12 years.',
                        'features' => "- Any style, short or long\n- Booster seat for little ones\n- Styling product if wanted",
                        'url' => '/book',
                        'button' => 'Book a kids cut',
                    ],
                    [
                        'name' => 'Father & son',
                        'prices' => [['id' => 'duo', 'amount' => 55, 'label' => '€55']],
                        'text' => 'Two chairs, side by side.',
                        'features' => "- Haircut for both\n- Booked at the same time\n- Hot towel finish for dad",
                        'url' => '/book',
                        'button' => 'Book side by side',
                    ],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Questions from parents',
                'items' => [
                    ['title' => 'When is the best time to come?', 'text' => 'Mornings on weekdays are calmest. Saturdays are busy, so please book ahead.'],
                    ['title' => 'What if my child doesn\'t want to sit still?', 'text' => 'We take breaks, cut on your lap if needed and never force anything.'],
                    ['title' => 'Do you use clippers on small children?', 'text' => 'Only if your child is fine with the sound. Otherwise we cut with scissors only.'],
                ],
            ]],
        ], $parent );

        return $this;
    }


    /**
     * Creates the gift cards page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addGifts( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Gift cards',
            'title' => 'Gift Cards for Haircuts and Shaves | Kingsley Barber Co. Cologne',
            'path' => 'gift-cards',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'pricing', 'group' => 'main', 'data' => [
                'title' => 'Give him a *proper shave*',
                'text' => 'Our gift cards come in a black envelope sealed with brass wax, by post or to pick up at the shop. They are valid for three years and can be used for every service and product.',
                'items' => [
                    [
                        'name' => 'The haircut',
                        'file' => ['id' => $this->img( 'scissors-fade' ), 'type' => 'file'],
                        'prices' => [['id' => 'cut', 'kind' => 'once', 'currency' => 'EUR', 'amount' => 38, 'label' => '€38']],
                        'text' => 'A fresh cut, any style.',
                        'features' => "- Consultation and wash\n- Haircut or skin fade\n- Hot towel and styling\n- Valid for three years",
                        'url' => 'mailto:hello@kingsleybarber.example?subject=Gift%20card',
                        'button' => 'Order the haircut',
                    ],
                    [
                        'name' => 'The full Kingsley',
                        'file' => ['id' => $this->img( 'shave-foam' ), 'type' => 'file'],
                        'prices' => [['id' => 'full', 'kind' => 'once', 'currency' => 'EUR', 'amount' => 89, 'label' => '€89']],
                        'text' => 'Ninety minutes of downtime.',
                        'features' => "- Haircut and wash\n- Hot towel shave or beard sculpt\n- Face mask and massage\n- A drink of your choice",
                        'url' => 'mailto:hello@kingsleybarber.example?subject=Gift%20card',
                        'button' => 'Order the full Kingsley',
                        'highlight' => true,
                        'badge' => 'Most given',
                    ],
                    [
                        'name' => 'Open value',
                        'file' => ['id' => $this->img( 'tools-wood' ), 'type' => 'file'],
                        'prices' => [['id' => 'value', 'kind' => 'once', 'currency' => 'EUR', 'amount' => 20, 'label' => 'from €20']],
                        'text' => 'You choose the amount.',
                        'features' => "- In steps of €10\n- For services and products\n- Partial use possible\n- Valid for three years",
                        'url' => 'mailto:hello@kingsleybarber.example?subject=Gift%20card',
                        'button' => 'Order a gift card',
                    ],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Gift card questions',
                'items' => [
                    ['title' => 'How fast do you send them?', 'text' => 'Orders before noon go out the same day. You can also pick them up at the shop.'],
                    ['title' => 'Is there a digital version?', 'text' => 'Yes. We email you a PDF that you can print or forward.'],
                    ['title' => 'Can the gift card be used with any barber?', 'text' => 'Of course. The value is simply deducted from the bill, whoever is behind the chair.'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the imprint page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addImprint( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Imprint',
            'title' => 'Imprint | Kingsley Barber Co.',
            'path' => 'imprint',
            'type' => 'page',
            'status' => 2,
        ], [
            ['id' => Utils::uid(), 'type' => 'text', 'group' => 'main', 'data' => [
                'text' => "# Imprint\n\n**Kingsley Barber Co. GmbH**\nVenloer Straße 312\n50823 Köln\nGermany\n\nTelephone: +49 221 9876 5430\nEmail: hello@kingsleybarber.example\n\nManaging director: Dean Kingsley\nCommercial register: Cologne Local Court, HRB 00000\nVAT ID: DE000000000\n\nMaster craftsman in the hairdressing trade, entered in the register of crafts of the Cologne Chamber of Crafts.\n\n## Consumer dispute resolution\n\nWe are neither willing nor obliged to take part in dispute resolution proceedings before a consumer arbitration board.\n\nThis is a demo website for the Fade theme. Kingsley Barber Co. is a fictional barbershop and the people named are not real.",
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the journal page and its posts below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addJournal( PageView $home ) : static
    {
        $journal = $this->journal( $home );

        $this->post( $journal, [
            'name' => 'How to ask for a fade',
            'title' => 'Low, Mid, High or Skin? How to Ask Your Barber for the Right Fade',
            'path' => 'how-to-ask-for-a-fade',
        ], 'How to ask for the fade you want',
            "\"Short on the sides\" can mean a dozen different haircuts. A fade is defined by where it starts, how short it gets and how fast it blends into the length on top. Once you know the words, your barber knows exactly what you mean.\n\nHere is the short guide we give every new client who sits down and says: just a fade, please.",
            'clipper-fade',
            [
                ['title' => '0', 'text' => 'Clipper guard for a skin fade'],
                ['title' => '3 wks', 'text' => 'Until a skin fade needs a refresh'],
                ['title' => '45 min', 'text' => 'For a clean, blended fade'],
            ],
            [
                ['label' => 'Step 1', 'title' => 'Choose the height', 'text' => 'Low starts just above the ear, mid at the temple, high near the crown.'],
                ['label' => 'Step 2', 'title' => 'Choose the length', 'text' => 'Skin, a zero or a number one at the shortest point.'],
                ['label' => 'Step 3', 'title' => 'Decide on the top', 'text' => 'Crop, quiff, curls or slicked back, the fade frames it.'],
                ['label' => 'Step 4', 'title' => 'Bring a photo', 'text' => 'One picture says more than any clipper number.'],
            ],
            [
                ['title' => 'What is the difference between a taper and a fade?', 'text' => 'A taper only shortens the hairline at the neck and sideburns, a fade blends all the way around the head.'],
                ['title' => 'Does a skin fade suit everyone?', 'text' => 'Most head shapes, yes. If your skin is sensitive, a zero or half guard is gentler.'],
                ['title' => 'How do I keep a fade sharp?', 'text' => 'Book every two to three weeks. In between, leave the neckline to us.'],
            ],
        );

        $this->post( $journal, [
            'name' => 'Beard care',
            'title' => 'How to Grow and Care for a Beard: The Routine Our Barbers Use',
            'path' => 'beard-care',
        ], 'Five habits for a better beard',
            "A great beard isn't only a matter of genetics. Most beards look patchy or wiry because they are dry, uneven and trimmed at the wrong moment. The skin underneath matters just as much as the hair on top.\n\nOur beard specialist Mateo sculpts dozens of beards a week, and he gives his clients the same advice for the weeks in between. These five habits make the biggest difference.",
            'beard-profile',
            [
                ['title' => '6 wks', 'text' => 'Growing before the first shape'],
                ['title' => '3 drops', 'text' => 'Of beard oil per day'],
                ['title' => '4 wks', 'text' => 'Between two beard sculpts'],
            ],
            [
                ['label' => 'Wash', 'title' => 'Gentle cleansing', 'text' => 'Beard wash two or three times a week, never regular shampoo.'],
                ['label' => 'Oil', 'title' => 'Feed the skin', 'text' => 'A few drops of oil on damp skin stop the itch and the flakes.'],
                ['label' => 'Brush', 'title' => 'Train the direction', 'text' => 'A boar bristle brush every morning tames stray hairs.'],
                ['label' => 'Trim', 'title' => 'Leave the shape to us', 'text' => 'At home only the moustache line, the neckline is ours.'],
            ],
            [
                ['title' => 'Why does my beard itch?', 'text' => 'New hair grows with sharp tips, and the skin underneath dries out. Oil helps in both cases.'],
                ['title' => 'Where should my neckline be?', 'text' => 'About two fingers above the Adam\'s apple, following a soft curve to the ears.'],
                ['title' => 'Can you fix a patchy beard?', 'text' => 'Often, yes. The right shape and length hide most gaps better than you would think.'],
            ],
        );

        $this->post( $journal, [
            'name' => 'Hot towel shave',
            'title' => 'The Hot Towel Shave: What Happens in the Chair and Who It Is For',
            'path' => 'hot-towel-shave',
        ], 'Forty minutes, one razor, no rush',
            "A traditional wet shave is the oldest service of the barber trade and still the closest shave you can get. Hot towels open the pores and soften the hair, a rich lather protects the skin, and a freshly honed straight razor does the rest.\n\nMany clients book it once as a gift and come back every few weeks. Here is what happens when you lean back in our shave room.",
            'hot-towel',
            [
                ['title' => '40 min', 'text' => 'For the full shave ritual'],
                ['title' => '3', 'text' => 'Hot towels during one shave'],
                ['title' => '2', 'text' => 'Passes with the straight razor'],
            ],
            [
                ['label' => '1', 'title' => 'Hot towel', 'text' => 'Steaming towels soften the beard and relax the face.'],
                ['label' => '2', 'title' => 'Pre-shave oil & lather', 'text' => 'Warm lather, worked in with a badger brush.'],
                ['label' => '3', 'title' => 'Two passes', 'text' => 'With the grain first, then across for a smooth finish.'],
                ['label' => '4', 'title' => 'Cold towel & balm', 'text' => 'Closes the pores and calms the skin.'],
            ],
            [
                ['title' => 'Is a straight razor shave safe?', 'text' => 'Yes. We use a fresh blade for every client and work slowly and with a steady hand.'],
                ['title' => 'I have sensitive skin. Can I still book?', 'text' => 'Especially then. A professional wet shave causes less irritation than daily shaving at home.'],
                ['title' => 'How many days of beard do I need?', 'text' => 'Two to three days of growth is ideal for the smoothest result.'],
            ],
        );

        return $this;
    }


    /**
     * Creates the privacy page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addPrivacy( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Privacy',
            'title' => 'Privacy Policy | Kingsley Barber Co.',
            'path' => 'privacy',
            'type' => 'page',
            'status' => 2,
        ], [
            ['id' => Utils::uid(), 'type' => 'text', 'group' => 'main', 'data' => [
                'text' => "# Privacy policy\n\n## Who is responsible\n\nKingsley Barber Co. GmbH, Venloer Straße 312, 50823 Köln, privacy@kingsleybarber.example.\n\n## Appointments\n\nWhen you book an appointment, we use your name and contact details to plan and carry out the service (Art. 6 (1) (b) GDPR). Notes about your usual cut are stored in your client card so every barber can repeat it. You can ask us to delete your client card at any time.\n\n## This website\n\nThe website doesn't use tracking or advertising cookies. Our server stores technical access data such as the IP address for seven days to protect against attacks. The map is loaded from OpenStreetMap only after you open it.\n\n## Your rights\n\nYou have the right to access, rectification, erasure, restriction of processing and data portability, and you can lodge a complaint with the State Commissioner for Data Protection of North Rhine-Westphalia.\n\nThis is a demo website for the Fade theme. Kingsley Barber Co. is a fictional barbershop.",
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the services and prices page and its sub-pages below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addServices( PageView $home ) : static
    {
        $services = $this->page( [
            'lang' => 'en',
            'name' => 'Services',
            'title' => 'Services and Prices: Haircuts, Fades, Beards and Shaves | Kingsley Barber Co. Cologne',
            'path' => 'services',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Services & *prices*',
                'subtitle' => 'The menu',
                'text' => 'Honest prices, no surprises. Every haircut includes a wash, a hot towel and styling. Every beard service ends with oil and balm.',
                'buttons' => [
                    ['label' => 'Book now', 'url' => '/book'],
                    ['label' => 'Shaves & beards', 'url' => '/shaves'],
                ],
                'background' => ['id' => $this->wide( 'tools-slate' ), 'type' => 'file'],
            ]],
            ['id' => Utils::uid(), 'type' => 'pricing', 'group' => 'main', 'data' => [
                'title' => 'The full menu',
                'text' => 'All prices in euros. Students and seniors get €5 off every haircut from Tuesday to Thursday.',
                'items' => [
                    [
                        'name' => 'Haircuts',
                        'prices' => [['id' => 'cut', 'label' => 'From €25']],
                        'text' => 'Clippers, scissors and a steady hand.',
                        'features' => "- Haircut **38**\n- Skin fade `bestseller` **42**\n- Scissor cut `long hair` **45**\n- Buzz cut **25**\n- Line-up **15**\n- Kids cut `under 12` **22**",
                        'highlight' => true,
                        'badge' => 'Our speciality',
                    ],
                    [
                        'name' => 'Beards & shaves',
                        'prices' => [['id' => 'beard', 'label' => 'From €18']],
                        'text' => 'Hot towels and straight razors.',
                        'features' => "- Beard trim **18**\n- Beard sculpt `razor line` **28**\n- Hot towel shave **42**\n- Head shave **35**\n- Moustache shaping **12**",
                    ],
                    [
                        'name' => 'Packages & extras',
                        'prices' => [['id' => 'extras', 'label' => 'From €10']],
                        'text' => 'Take your time.',
                        'features' => "- Cut & beard **55**\n- The full Kingsley `90 min` **89**\n- Grey blending **25**\n- Face mask **15**\n- Nose & ear wax **10**",
                    ],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'table', 'group' => 'main', 'data' => [
                'title' => 'How long it takes',
                'header' => 'row+col',
                'table' => [
                    ['', 'Time', 'Refresh after'],
                    ['Haircut', '30 min', '4–5 weeks'],
                    ['Skin fade', '45 min', '2–3 weeks'],
                    ['Beard sculpt', '30 min', '3–4 weeks'],
                    ['Hot towel shave', '40 min', 'as you like'],
                    ['The full Kingsley', '90 min', 'once a month'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Styles we cut every day',
                'columns' => '4',
                'cards' => $this->styles(),
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Good to know',
                'items' => [
                    ['title' => 'Do you take walk-ins?', 'text' => 'Yes, Tuesday to Friday until 17:00 whenever a chair is free. Saturdays by appointment only.'],
                    ['title' => 'Do you cut women\'s short hair?', 'text' => 'Absolutely. Pixie cuts, undercuts and fades for everyone, at the same prices.'],
                    ['title' => 'Can I pay by card?', 'text' => 'Cards, phones and cash. Tips can be added to the card payment.'],
                ],
            ]],
        ], $home );

        return $this->addShaves( $services )
            ->addFirstCut( $services );
    }


    /**
     * Creates the shaves and beards page below the services page.
     *
     * @param PageView $parent Services page
     * @return static Same object for fluent calls
     */
    protected function addShaves( PageView $parent ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Shaves & beards',
            'title' => 'Hot Towel Shaves and Beard Trims in Cologne | Kingsley Barber Co.',
            'path' => 'shaves',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Hot towels, *cold steel*',
                'subtitle' => 'Shaves & beards',
                'text' => 'Lean back in our shave room and let the hot towels do their work. A straight razor shave or a sculpted beard is the best forty minutes of your week.',
                'buttons' => [
                    ['label' => 'Book a shave', 'url' => '/book'],
                    ['label' => 'See shave prices', 'url' => '#shave-prices'],
                ],
                'background' => ['id' => $this->wide( 'hot-towel' ), 'type' => 'file'],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Beard and shave services',
                'columns' => '3',
                'cards' => [
                    ['title' => 'Hot towel shave', 'text' => "**€42**\nThree hot towels, warm lather and two passes with the straight razor.", 'file' => ['id' => $this->img( 'shave' ), 'type' => 'file']],
                    ['title' => 'Beard sculpt', 'text' => "**€28**\nShape, length and a crisp razor line on the cheeks and neck.", 'file' => ['id' => $this->img( 'beard-trim' ), 'type' => 'file']],
                    ['title' => 'Line-up', 'text' => "**€15**\nSharp edges at the hairline and beard, between two visits.", 'file' => ['id' => $this->img( 'clipper-gloves' ), 'type' => 'file']],
                ],
            ]],
            ['id' => 'shave-prices', 'type' => 'pricing', 'group' => 'main', 'data' => [
                'title' => 'Shave packages',
                'text' => 'Every package includes hot towels, a face massage and our own beard oil or aftershave balm.',
                'items' => [
                    [
                        'name' => 'Classic shave',
                        'prices' => [['id' => 'classic', 'amount' => 42, 'label' => '€42']],
                        'text' => '40 minutes.',
                        'features' => "- Three hot towels\n- Pre-shave oil and lather\n- Straight razor shave\n- Cold towel and balm",
                        'url' => '/book',
                        'button' => 'Book the classic shave',
                    ],
                    [
                        'name' => 'Cut & shave',
                        'prices' => [['id' => 'cutshave', 'amount' => 72, 'label' => '€72']],
                        'text' => '75 minutes.',
                        'features' => "- Haircut or skin fade\n- Classic hot towel shave\n- Face massage\n- Styling to finish",
                        'url' => '/book',
                        'button' => 'Book cut & shave',
                        'highlight' => true,
                        'badge' => 'Most booked',
                    ],
                    [
                        'name' => 'Groom package',
                        'prices' => [['id' => 'groom', 'amount' => 120, 'label' => '€120']],
                        'text' => 'For the big day.',
                        'features' => "- Cut a week before\n- Shave on the wedding morning\n- Champagne in the shop\n- Groomsmen €45 each",
                        'url' => '/book',
                        'button' => 'Book the groom package',
                    ],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'lather' ), 'type' => 'file'],
                'position' => 'grid-start',
                'ratio' => '1-1',
                'text' => "## The shave room\n\nA quiet room in the back of the shop with one chair, a hot towel cabinet and no hair dryers. Only for shaves and beard work.\n\n- **Fresh blade** for every client\n- **Badger brushes** and warm lather\n- **Our own oils**, made in Cologne\n\n[Read about the hot towel shave](/hot-towel-shave)",
            ]],
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'Your shave, step by step',
                'layout' => 'horizontal',
                'items' => [
                    ['label' => '5 min', 'title' => 'Hot towel', 'text' => 'Softens the beard and opens the pores.'],
                    ['label' => '5 min', 'title' => 'Lather', 'text' => 'Pre-shave oil and warm lather, worked in by brush.'],
                    ['label' => '20 min', 'title' => 'Razor', 'text' => 'Two slow passes for a close, smooth shave.'],
                    ['label' => '10 min', 'title' => 'Finish', 'text' => 'Cold towel, massage and balm.'],
                ],
            ]],
        ], $parent );

        return $this;
    }


    /**
     * Creates the visit page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addVisit( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Visit',
            'title' => 'Visit Us: Opening Hours, Walk-ins and Directions | Kingsley Barber Co. Cologne',
            'path' => 'visit',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Brick, leather and *good music*',
                'subtitle' => 'Visit us',
                'text' => 'Our shop is on Venloer Straße in the heart of Ehrenfeld, two minutes from the station. Four chairs, a shave room in the back and coffee on the house.',
                'buttons' => [
                    ['label' => 'Get directions', 'url' => 'https://www.openstreetmap.org/?mlat=50.9497&mlon=6.9228#map=17/50.9497/6.9228'],
                    ['label' => 'Call us', 'url' => 'tel:+4922198765430'],
                ],
                'background' => ['id' => $this->wide( 'interior' ), 'type' => 'file'],
            ]],
            ['id' => Utils::uid(), 'type' => 'table', 'group' => 'main', 'data' => [
                'title' => 'Opening hours',
                'header' => 'row+col',
                'table' => [
                    ['', 'Shop', 'Walk-ins'],
                    ['Tuesday – Wednesday', '10:00 – 19:00', 'until 17:00'],
                    ['Thursday – Friday', '10:00 – 20:00', 'until 17:00'],
                    ['Saturday', '09:00 – 16:00', 'by appointment'],
                    ['Sunday – Monday', 'closed', '–'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Inside the shop',
                'columns' => '3',
                'cards' => [
                    ['title' => 'The floor', 'text' => 'Four vintage chairs in front of the old brick wall.', 'file' => ['id' => $this->img( 'shop' ), 'type' => 'file']],
                    ['title' => 'The shave room', 'text' => 'One chair, hot towels and silence for your shave.', 'file' => ['id' => $this->img( 'red-chair' ), 'type' => 'file']],
                    ['title' => 'The bench', 'text' => 'Every tool cleaned and disinfected after each client.', 'file' => ['id' => $this->img( 'tools-wood' ), 'type' => 'file']],
                ],
            ]],
            $this->map( 'Find us' ),
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Before you come',
                'items' => [
                    ['title' => 'Where can I park?', 'text' => 'Street parking on the side streets, or the car park at Ehrenfeld station, four minutes on foot.'],
                    ['title' => 'How do I get there by public transport?', 'text' => 'Tram 3 or 4 to Körnerstraße, or S-Bahn to Köln-Ehrenfeld, both about two minutes on foot.'],
                    ['title' => 'Is the shop accessible?', 'text' => 'Yes. The shop is on the ground floor without steps, and our chairs can be lowered.'],
                    ['title' => 'Can I bring my dog?', 'text' => 'Calm dogs are welcome, and there is a water bowl by the door.'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the shared Kingsley footer and returns its ID.
     *
     * @return string Element ID
     */
    protected function element() : string
    {
        return $this->element ??= $this->saveElement( 'cards', 'Kingsley footer', ['columns' => '4', 'cards' => [
            ['title' => 'Shop', 'text' => "- [Services & prices](/services)\n- [Shaves & beards](/shaves)\n- [Kids & first cut](/first-cut)\n- [Book now](/book)"],
            ['title' => 'Clients', 'text' => "- [Gift cards](/gift-cards)\n- [Visit us](/visit)\n- [Journal](/journal)\n- [How to ask for a fade](/how-to-ask-for-a-fade)"],
            ['title' => 'Kingsley', 'text' => "- [Our barbers](/barbers)\n- [Careers](/careers)\n- [Imprint](/imprint)\n- [Privacy](/privacy)"],
            ['title' => 'Newsletter', 'text' => "Free chairs, new products and fade workshops, once a month.\n\n[Sign up by email](mailto:hello@kingsleybarber.example?subject=Newsletter)"],
        ]] );
    }


    /**
     * Returns the shop promise badges element.
     *
     * @return array<string, mixed> Cards content element
     */
    protected function ethos() : array
    {
        return ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
            'title' => 'The house rules',
            'layout' => 'badges',
            'cards' => [
                ['title' => 'Walk-ins welcome', 'text' => 'Tuesday to Friday until 17:00', 'file' => $this->icon( 'clock' )],
                ['title' => 'Hot towel finish', 'text' => 'With every haircut', 'file' => $this->icon( 'razor' )],
                ['title' => 'Coffee on the house', 'text' => 'Or a cold beer after 17:00', 'file' => $this->icon( 'cup' )],
                ['title' => 'Honest prices', 'text' => 'What you see is what you pay', 'file' => $this->icon( 'tag' )],
                ['title' => '7-day promise', 'text' => 'Not happy? We fix it for free', 'file' => $this->icon( 'scissors' )],
            ],
        ]];
    }


    /**
     * Returns the ID of the primary shop image.
     *
     * @return string File ID
     */
    protected function file() : string
    {
        return $this->img( 'shop' );
    }


    /**
     * Returns the Kingsley Barber Co. home page.
     *
     * @return PageView Home page
     */
    protected function home() : PageView
    {
        $elementId = $this->element();
        $fileId = $this->file();

        $config = [
            'website' => Validation::entry( 'website', ['title' => 'Kingsley Barber Co.'], 'config' ),
        ] + $this->logos( $this->logoFile() ) + [
            'fade::shop' => [
                'type' => 'fade::shop',
                'files' => [],
                'data' => [
                    'name' => 'Kingsley Barber Co.',
                    'business-type' => 'BarberShop',
                    'street-address' => 'Venloer Straße 312',
                    'postal-code' => '50823',
                    'locality' => 'Köln',
                    'country' => 'DE',
                    'telephone' => '+49 221 9876 5430',
                    'email' => 'hello@kingsleybarber.example',
                    'announcement' => 'Walk-ins welcome Tuesday to Friday until 17:00',
                    'booking' => '/book',
                    'prices' => '/services',
                    'price-range' => '€€',
                    'notice' => 'Can\'t make it? Please cancel at least 12 hours before your appointment.',
                    'action-bar' => true,
                    'hours' => [
                        ['id' => 'tue', 'day' => 'Tuesday', 'opens' => '10:00', 'closes' => '19:00'],
                        ['id' => 'wed', 'day' => 'Wednesday', 'opens' => '10:00', 'closes' => '19:00'],
                        ['id' => 'thu', 'day' => 'Thursday', 'opens' => '10:00', 'closes' => '20:00'],
                        ['id' => 'fri', 'day' => 'Friday', 'opens' => '10:00', 'closes' => '20:00'],
                        ['id' => 'sat', 'day' => 'Saturday', 'opens' => '09:00', 'closes' => '16:00'],
                    ],
                ],
            ],
        ];

        $content = [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Sharp cuts, *classic shaves*',
                'subtitle' => 'Barbershop in Cologne-Ehrenfeld',
                'text' => 'Skin fades, scissor cuts and hot towel shaves in an old brick shop on Venloer Straße. Pull up a chair, grab a coffee and leave looking your best.',
                'buttons' => [
                    ['label' => 'Book now', 'url' => '/book'],
                    ['label' => 'Services & prices', 'url' => '/services'],
                ],
                'background' => ['id' => $this->wide( 'shop' ), 'type' => 'file'],
                'background-animation' => 'zoom',
                'main' => true,
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'layout' => 'figures',
                'cards' => [
                    ['title' => '2011', 'text' => 'Cutting hair in Ehrenfeld'],
                    ['title' => '4.9', 'text' => 'Average rating from 2,300 reviews'],
                    ['title' => '8', 'text' => 'Barbers behind the chair'],
                    ['title' => '40k', 'text' => 'Fades and counting'],
                ],
            ]],
            $this->signatures(),
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'razor-line' ), 'type' => 'file'],
                'position' => 'grid-end',
                'ratio' => '1-1',
                'text' => "## Fades, blended *by hand*\n\nA good fade has no lines, only a smooth shift from skin to length. Our barbers blend with clippers, finish with scissors and set the edges with a straight razor.\n\n- **Skin, low, mid or high:** your fade, your height\n- **Razor finish:** crisp hairline and neckline\n- **Hot towel:** to cool down after the cut\n\n[How to ask for the right fade](/how-to-ask-for-a-fade)",
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Styles we cut every day',
                'columns' => '4',
                'cards' => $this->styles(),
            ]],
            $this->team(),
            $this->ethos(),
            ['id' => Utils::uid(), 'type' => 'testimonial', 'group' => 'main', 'data' => [
                'title' => 'What our regulars say',
                'items' => $this->reviews(),
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'shave-foam' ), 'type' => 'file'],
                'position' => 'grid-start',
                'ratio' => '1-1',
                'text' => "## The hot towel shave, *done the old way*\n\nThree hot towels, warm lather and a freshly honed straight razor in our quiet shave room. Forty minutes that feel like a weekend.\n\n[Discover shaves & beards](/shaves)",
            ]],
            ['id' => Utils::uid(), 'type' => 'blog', 'group' => 'main', 'data' => [
                'title' => 'From the journal',
                'layout' => 'cards',
                'parent-page' => ['value' => $this->journalId, 'label' => 'Journal'],
                'order' => '_lft',
                'limit' => 3,
            ]],
            $this->map( 'Visit the shop' ),
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'Time for a *fresh cut?*',
                'text' => 'Book online in under a minute, or simply walk in from Tuesday to Friday until 17:00.',
                'buttons' => [
                    ['label' => 'Book now', 'url' => '/book'],
                    ['label' => 'Gift cards', 'url' => '/gift-cards'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'reference', 'refid' => $elementId, 'group' => 'footer'],
        ];

        $meta = [
            'meta-tags' => Validation::entry( 'meta-tags', [
                'description' => 'Kingsley Barber Co. in Cologne-Ehrenfeld: skin fades, scissor cuts, beard sculpting and hot towel shaves. Walk-ins welcome, book online.',
                'keywords' => 'barber Cologne, barbershop Ehrenfeld, skin fade Cologne, hot towel shave Cologne, beard trim Cologne',
            ], 'meta' ),
            'social-media' => Validation::entry( 'social-media', [
                'title' => 'Kingsley Barber Co. | Barbershop in Cologne-Ehrenfeld',
                'description' => 'Sharp cuts, classic shaves.',
                'file' => ['id' => $fileId, 'type' => 'file'],
            ], 'meta' ),
        ];

        return $this->saveRoot( 'Kingsley Barber Co. | Barbershop in Cologne-Ehrenfeld', $config, $meta, $content, $elementId, $fileId );
    }


    /**
     * Creates a brass line icon once and returns its file reference.
     *
     * @param string $name Icon name: clock, cup, razor, scissors or tag
     * @return array<string, string> File reference
     */
    protected function icon( string $name ) : array
    {
        $paths = [
            'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3.5 2"/>',
            'cup' => '<path d="M4 9h12v5a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5z"/><path d="M16 11h1.5a2.5 2.5 0 0 1 0 5H16"/><path d="M8 3c-1 1.2 1 2 0 3.5M12 3c-1 1.2 1 2 0 3.5"/>',
            'razor' => '<path d="M3 15 15 3l3 3L8.5 15.5"/><path d="M8.5 15.5 13 20"/><path d="M15 3l2.5-.5"/><path d="M11 17.5 21 21"/>',
            'scissors' => '<circle cx="6" cy="6" r="2.5"/><circle cx="6" cy="18" r="2.5"/><path d="M8 7.5 20 17"/><path d="M8 16.5 20 7"/>',
            'tag' => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.2"/>',
        ];

        $this->icons[$name] ??= $this->svgFile(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#C9A25E" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">' . $paths[$name] . '</svg>',
            'icon-' . $name . '.svg',
            ucfirst( $name ) . ' icon',
            'Brass line icon: ' . $name,
        );

        return ['id' => $this->icons[$name], 'type' => 'file'];
    }


    /**
     * Creates the journal overview page and returns it.
     *
     * @param PageView $home Home page
     * @return PageView Journal page
     */
    protected function journal( PageView $home ) : PageView
    {
        return $this->page( [
            'id' => $this->journalId,
            'lang' => 'en',
            'name' => 'Journal',
            'title' => 'Journal: Haircut Guides, Beard Care and Shaving | Kingsley Barber Co.',
            'path' => 'journal',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Talk from *the chair*',
                'subtitle' => 'Journal',
                'text' => 'Haircut guides, beard care and shaving advice from our barbers, for the weeks between two visits.',
                'background' => ['id' => $this->wide( 'tools-wood' ), 'type' => 'file'],
            ]],
            ['id' => 'journal-list', 'type' => 'blog', 'group' => 'main', 'data' => [
                'layout' => 'cards',
                'parent-page' => ['value' => $this->journalId, 'label' => 'Journal'],
                'order' => '_lft',
                'limit' => 12,
            ]],
        ], $home );
    }


    /**
     * Creates the Kingsley Barber Co. SVG logo and returns its file ID.
     *
     * @return string File ID
     */
    protected function logoFile() : string
    {
        if( !isset( $this->logoFile ) )
        {
            $svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 64" role="img" aria-labelledby="title desc">
  <title id="title">Kingsley Barber Co. logo</title>
  <desc id="desc">Brass-capped barber pole with red, white and blue stripes beside the Kingsley Barber Co. wordmark</desc>
  <defs>
    <clipPath id="pole"><rect x="12" y="12" width="20" height="40" rx="3"/></clipPath>
  </defs>
  <rect x="9" y="4" width="26" height="8" rx="4" fill="#C9A25E"/>
  <rect x="9" y="52" width="26" height="8" rx="4" fill="#C9A25E"/>
  <g clip-path="url(#pole)">
    <rect x="12" y="12" width="20" height="40" fill="#F4EEE3"/>
    <path d="M0 22 32 4v8L0 30zM0 38 32 20v8L0 46zM0 54 32 36v8L0 62z" fill="#A3302A"/>
    <path d="M0 30 32 12v4L0 34zM0 46 32 28v4L0 50zM0 62 32 44v4L0 66z" fill="#1F3A5F"/>
  </g>
  <text x="50" y="38" fill="#F4EEE3" font-family="Oswald, 'Bebas Neue', 'Barlow Condensed', 'Roboto Condensed', 'Arial Narrow', Arial, sans-serif" font-size="34" font-weight="700" letter-spacing="5">KINGSLEY</text>
  <text x="52" y="56" fill="#C9A25E" font-family="system-ui, -apple-system, 'Segoe UI', sans-serif" font-size="11" font-weight="600" letter-spacing="4.6">BARBER CO. · KÖLN</text>
</svg>
SVG;

            $this->logoFile = $this->svgFile(
                $svg,
                'kingsley-barber-logo.svg',
                'Kingsley Barber Co. logo',
                'Brass-capped barber pole with red, white and blue stripes beside the Kingsley Barber Co. wordmark',
            );
        }

        return $this->logoFile;
    }


    /**
     * Returns the map element with address, opening hours and directions.
     *
     * @param string $title Map headline
     * @return array<string, mixed> Map content element
     */
    protected function map( string $title ) : array
    {
        return ['id' => Utils::uid(), 'type' => 'map', 'group' => 'main', 'data' => [
            'title' => $title,
            'text' => "**Kingsley Barber Co.**\nVenloer Straße 312 · 50823 Köln-Ehrenfeld\n\n**Opening hours**\nTuesday and Wednesday 10:00–19:00\nThursday and Friday 10:00–20:00\nSaturday 09:00–16:00\n\n**Call**\n+49 221 9876 5430\n\n**Getting here**\nTram 3 or 4 to Körnerstraße, two minutes on foot.",
            'location' => [
                'latitude' => 50.9497,
                'longitude' => 6.9228,
                'zoom' => 16,
            ],
            'button' => 'Open in OpenStreetMap',
        ]];
    }


    /**
     * Creates a Fade demo page below the given parent and returns it.
     *
     * @param array<string, mixed> $data Page attributes
     * @param array<int, array<string, mixed>> $content Content elements
     * @param PageView $parent Parent page
     * @return PageView Created page
     */
    protected function page( array $data, array $content, PageView $parent ) : PageView
    {
        $elementId = $this->element();
        $fileId = $this->ids( $content )[0] ?? $this->file();

        $footer = [
            ['id' => Utils::uid(), 'type' => 'reference', 'refid' => $elementId, 'group' => 'footer'],
        ];

        return $this->savePage( $data, $content, $parent, $elementId, $fileId, $footer, 'Kingsley Barber Co., barber Cologne, barbershop Ehrenfeld, skin fade, beard trim, hot towel shave' );
    }


    /**
     * Builds the Fade demo page tree.
     */
    protected function pages() : void
    {
        $this->journalId = (string) Str::uuid7();
        $home = $this->home();

        $this->addServices( $home )
            ->addBarbers( $home )
            ->addGifts( $home )
            ->addJournal( $home )
            ->addVisit( $home )
            ->addBook( $home )
            ->addImprint( $home )
            ->addPrivacy( $home );
    }


    /**
     * Creates a post below the journal page.
     *
     * @param PageView $parent Journal page
     * @param array<string, string> $data Page name, title and path
     * @param string $title Article headline
     * @param string $text Article text
     * @param string $cover PHOTOS key of the cover image
     * @param array<int, array<string, string>> $facts Key facts as figure cards
     * @param array<int, array<string, string>> $steps Steps of the routine
     * @param array<int, array<string, string>> $questions Frequently asked questions
     * @return PageView Created page
     */
    protected function post( PageView $parent, array $data, string $title, string $text, string $cover,
        array $facts, array $steps, array $questions ) : PageView
    {
        return $this->page( $data + [
            'lang' => 'en',
            'type' => 'blog',
            'status' => 2,
        ], [
            $this->article( $title, $text, $this->img( $cover ) ),
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'layout' => 'figures',
                'columns' => '3',
                'cards' => $facts,
            ]],
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'Step by step',
                'layout' => 'vertical',
                'items' => $steps,
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Questions from the chair',
                'items' => $questions,
            ]],
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'Leave it to *the pros*',
                'text' => 'Book your next cut, beard sculpt or shave and let our barbers take care of the details.',
                'buttons' => [
                    ['label' => 'Book now', 'url' => '/book'],
                    ['label' => 'Services & prices', 'url' => '/services'],
                ],
            ]],
        ], $parent );
    }


    /**
     * Returns the client reviews.
     *
     * @return array<int, array<string, string>> Testimonial items
     */
    protected function reviews() : array
    {
        return [
            ['name' => 'Tobias', 'role' => 'Skin fade with Lukas', 'text' => 'Best fade in Cologne, and I have tried most of them. Lukas remembers exactly how I like it, every three weeks.'],
            ['name' => 'Yusuf', 'role' => 'Beard sculpt with Mateo', 'text' => 'Mateo turned my patchy beard into something I am actually proud of. The razor line is unreal.'],
            ['name' => 'Jan', 'role' => 'Hot towel shave with Dean', 'text' => 'Got it as a birthday gift and now I treat myself every month. Forty minutes of pure calm.'],
        ];
    }


    /**
     * Returns the signature services element.
     *
     * @return array<string, mixed> Pricing content element
     */
    protected function signatures() : array
    {
        return ['id' => Utils::uid(), 'type' => 'pricing', 'group' => 'main', 'data' => [
            'title' => 'Signature services',
            'text' => 'Every haircut includes a wash, a hot towel and styling. Every beard service ends with our own oil and balm.',
            'items' => [
                [
                    'name' => 'Haircut',
                    'file' => ['id' => $this->img( 'scissors-fade' ), 'type' => 'file'],
                    'prices' => [['id' => 'cut', 'amount' => 38, 'label' => 'from €38']],
                    'text' => 'Clippers, scissors, razor finish.',
                    'features' => "- Consultation and wash\n- Fade or scissor cut\n- Hot towel and styling",
                    'url' => '/services',
                    'button' => 'All haircut prices',
                ],
                [
                    'name' => 'Cut & beard',
                    'file' => ['id' => $this->img( 'beard-scissors' ), 'type' => 'file'],
                    'prices' => [['id' => 'cutbeard', 'amount' => 55, 'label' => 'from €55']],
                    'text' => 'The full refresh.',
                    'features' => "- Haircut or skin fade\n- Beard sculpt with razor line\n- Hot towel, oil and balm",
                    'url' => '/services',
                    'button' => 'See the menu',
                    'highlight' => true,
                    'badge' => 'Most booked',
                ],
                [
                    'name' => 'Hot towel shave',
                    'file' => ['id' => $this->img( 'shave' ), 'type' => 'file'],
                    'prices' => [['id' => 'shave', 'amount' => 42, 'label' => 'from €42']],
                    'text' => 'Straight razor, the old way.',
                    'features' => "- Three hot towels\n- Lather and two razor passes\n- Cold towel and balm",
                    'url' => '/shaves',
                    'button' => 'Discover shaves',
                ],
            ],
        ]];
    }


    /**
     * Returns the haircut style cards.
     *
     * @return array<int, array<string, mixed>> Card items
     */
    protected function styles() : array
    {
        return [
            ['title' => 'Skin fade', 'text' => 'Down to the skin and blended up seamlessly.', 'file' => ['id' => $this->img( 'clipper-fade' ), 'type' => 'file']],
            ['title' => 'Textured crop', 'text' => 'Short, messy on top and easy every morning.', 'file' => ['id' => $this->img( 'crop' ), 'type' => 'file']],
            ['title' => 'Pompadour', 'text' => 'Volume up front, slicked back with pomade.', 'file' => ['id' => $this->img( 'pompadour' ), 'type' => 'file']],
            ['title' => 'Curly top', 'text' => 'Defined curls on top with a tight taper.', 'file' => ['id' => $this->img( 'textured' ), 'type' => 'file']],
        ];
    }


    /**
     * Returns the barber card element.
     *
     * @return array<string, mixed> Cards content element
     */
    protected function team() : array
    {
        $people = [
            ['Dean Kingsley', 'barber-1', "**Founder & master barber**\nScissor cuts and straight razor shaves. Trained in London, cutting since 2004."],
            ['Mateo Ruiz', 'barber-2', "**Beard specialist**\nBeard sculpting, razor lines and classic gentleman's styles."],
            ['Lukas Brandt', 'barber-3', "**Senior barber**\nSkin fades and textured crops, with a famously clean blend."],
            ['Omar Haddad', 'barber-4', "**Barber & curl expert**\nCurly tops, tapers and line-ups for every hair type."],
        ];

        return ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
            'title' => 'Meet your barbers',
            'columns' => '4',
            'cards' => array_map( fn( $person ) => [
                'title' => $person[0],
                'text' => $person[2],
                'file' => ['id' => $this->cropped( $person[1], 800, 1000 ), 'type' => 'file'],
            ], $people ),
        ]];
    }


    /**
     * Creates (once) a 16:9 full width hero image and returns its file ID.
     *
     * @param string $key PHOTOS key
     * @return string File ID
     */
    protected function wide( string $key ) : string
    {
        return $this->cropped( $key, 1920, 1080, [960, 1920] );
    }
}
