<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Database\Seeders;

use Aimeos\Cms\Models\Page;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Utils;
use Aimeos\Cms\Validation;


/**
 * Feast theme demo for the fictional Tafel & Thyme event caterer in Munich.
 */
class FeastDemo extends AbstractDemo
{
    /** @var array<string, string> Meta descriptions keyed by page path */
    protected const DESCRIPTIONS = [
        'menus' => 'Seasonal set menus, bowl food and dessert tables from Tafel & Thyme in Munich, with vegetarian, vegan and gluten-free courses marked on every menu card.',
        'events' => 'Wedding, corporate and private event catering in Munich and Upper Bavaria. Plated dinners, buffets and receptions from 20 to 400 guests, with service staff.',
        'about' => 'Tafel & Thyme is a family-run event caterer in Munich. Meet the kitchen team, see where our produce comes from and visit our tasting room in Haidhausen.',
    ];

    /** Curated Unsplash photos used by the catering demo */
    protected const PHOTOS = [
        'buffet' => ['photo-1555244162-803834f70033', 'Buffet service', [
            'en' => 'Buffet with polished chafing dishes and plated food on a long counter',
            'de' => 'Buffet mit glänzenden Speisewärmern und angerichteten Speisen auf einer langen Theke',
        ], 'height' => 1000],
        'chef' => ['photo-1577219491135-ce391730fb2c', 'Chef in the kitchen', [
            'en' => 'Chef in a white jacket at the pass under warm copper lamps',
            'de' => 'Koch in weißer Jacke am Pass unter warmen Kupferlampen',
        ], 'height' => 2309],
        'dining' => ['photo-1414235077428-338989a2e8c0', 'Plated dinner', [
            'en' => 'Plated fine dining course served on a white table with wine glasses',
            'de' => 'Angerichteter Gang eines feinen Abendessens auf einem weißen Tisch mit Weingläsern',
        ], 'height' => 1000],
        'party' => ['photo-1528605248644-14dd04022da1', 'Company dinner', [
            'en' => 'Colleagues laughing together at a long dinner table',
            'de' => 'Kolleginnen und Kollegen lachen gemeinsam an einer langen Tafel',
        ], 'height' => 1000],
        'plating' => ['photo-1577106263724-2c8e03bfe9cf', 'Chef plating', [
            'en' => 'Chef finishing a plate with tweezers in a professional kitchen',
            'de' => 'Koch vollendet einen Teller mit einer Pinzette in einer Profiküche',
        ], 'height' => 1001],
        'rolls' => ['photo-1541014741259-de529411b96a', 'Rice paper rolls', [
            'en' => 'Fresh rice paper rolls with herbs and dipping sauce',
            'de' => 'Frische Reispapierrollen mit Kräutern und Dip',
        ], 'height' => 1125],
        'salad' => ['photo-1540189549336-e6e99c3679fe', 'Seasonal salad', [
            'en' => 'Bowl of seasonal salad with vegetables, greens and seeds',
            'de' => 'Schale mit saisonalem Salat aus Gemüse, Blattgrün und Kernen',
        ], 'height' => 2250],
        'table' => ['photo-1511795409834-ef04bbd61622', 'Wedding table', [
            'en' => 'Long wedding table set with white flowers, candles and glassware',
            'de' => 'Lange Hochzeitstafel mit weißen Blumen, Kerzen und Gläsern',
        ], 'height' => 1001],
        'toast' => ['photo-1519671482749-fd09be7ccebf', 'Toast', [
            'en' => 'Guests raising their glasses for a toast at a celebration',
            'de' => 'Gäste erheben ihre Gläser zu einem Toast bei einer Feier',
        ], 'height' => 1000],
        'wedding' => ['photo-1519225421980-715cb0215aed', 'White wedding setting', [
            'en' => 'White wedding table setting with flowers and folded napkins',
            'de' => 'Weiß gedeckter Hochzeitstisch mit Blumen und gefalteten Servietten',
        ], 'height' => 1000],
    ];

    private string $element;
    private string $logoFile;


    /**
     * Creates the about page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addAbout( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'About us',
            'title' => 'About Tafel & Thyme | Family-run Caterer in Munich',
            'path' => 'about',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'A kitchen that *travels* well',
                'subtitle' => 'Our story',
                'text' => 'Marie and Jonas Bergmann cooked in Munich restaurants for twelve years before they packed their knives into a van in 2014. Today, a team of 28 cooks, servers and planners runs Tafel & Thyme from a former bakery in Haidhausen.',
                'buttons' => [
                    ['label' => 'Book a tasting', 'url' => '/events#inquiry'],
                ],
                'files' => [['id' => $this->img( 'chef' ), 'type' => 'file']],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Twelve seasons in numbers',
                'layout' => 'figures',
                'cards' => [
                    ['title' => '1,900', 'text' => 'Events catered since 2014'],
                    ['title' => '86 %', 'text' => 'Produce from within 150 km'],
                    ['title' => '400', 'text' => 'Guests at our largest seated dinner'],
                    ['title' => '28', 'text' => 'Cooks, servers and planners'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'salad' ), 'type' => 'file'],
                'position' => 'grid-end',
                'ratio' => '1-1',
                'text' => "## Bavarian produce, open-minded cooking\n\nOur menus follow the market, not a catalogue. Vegetables come from Gut Wiesenhof near Erding, fish from Lake Starnberg and meat from two farms in the Chiemgau that we visit every spring.\n\n- Menus change four times a year\n- Bread and pastries baked in our own kitchen\n- Leftovers go to the Munich food bank Tafel München",
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'plating' ), 'type' => 'file'],
                'position' => 'grid-start',
                'ratio' => '1-1',
                'text' => "## Cooked on site, plated at the table\n\nWe finish every warm course in a mobile kitchen next to your dining room. Sauces are made in Haidhausen, but meat is roasted and fish is seared only minutes before it reaches your guests.\n\nOne head chef and one event manager stay with you from the tasting to the last coffee.",
            ]],
            ['id' => Utils::uid(), 'type' => 'map', 'group' => 'main', 'data' => [
                'title' => 'Visit our tasting room',
                'text' => "**Tafel & Thyme**\nWörthstraße 18 · 81667 Munich-Haidhausen\nTastings Tuesday to Friday by appointment.\n\n**Call**\n+49 89 555 71 30",
                'location' => [
                    'latitude' => 48.130620,
                    'longitude' => 11.601880,
                    'zoom' => 16,
                ],
                'button' => 'Open in OpenStreetMap',
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the events page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addEvents( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Weddings & events',
            'title' => 'Wedding & Event Catering in Munich | Tafel & Thyme',
            'path' => 'events',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Your day, *beautifully* served',
                'subtitle' => 'Weddings & events',
                'text' => 'From a garden wedding for 60 to a gala for 400: we plan the menu with you, bring kitchen, tableware and service staff, and leave the venue as we found it.',
                'buttons' => [
                    ['label' => 'Request a proposal', 'url' => '#inquiry'],
                    ['label' => 'Compare packages', 'url' => '#packages'],
                ],
                'files' => [['id' => $this->img( 'wedding' ), 'type' => 'file']],
            ]],
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'How we plan together',
                'layout' => 'horizontal',
                'items' => [
                    ['label' => 'First call', 'title' => 'Getting to know you', 'text' => 'Date, venue, guest count and the mood you have in mind. You receive a first proposal within two working days.'],
                    ['label' => 'Tasting', 'title' => 'At our table', 'text' => 'Taste your shortlisted courses in our Haidhausen tasting room with up to four people.'],
                    ['label' => 'Final details', 'title' => 'Site visit', 'text' => 'We walk the venue with you, plan the kitchen and service, and confirm allergies and seating.'],
                    ['label' => 'The day', 'title' => 'Dinner is served', 'text' => 'Our team arrives four hours ahead, serves every course and clears up after the last guest.'],
                ],
            ]],
            ['id' => 'packages', 'type' => 'pricing', 'group' => 'main', 'data' => [
                'title' => 'Catering packages',
                'text' => 'Prices per guest including service staff, tableware and linen, plus VAT. Drinks packages are offered separately.',
                'items' => [
                    [
                        'name' => 'Reception',
                        'prices' => [['id' => 'reception', 'amount' => 48, 'label' => '€48']],
                        'text' => 'Canapés and bowl food for standing guests.',
                        'features' => "- From 30 guests\n- Eight canapés per guest\n- Two bowl food rounds\n- Three hours of service",
                        'file' => ['id' => $this->img( 'rolls' ), 'type' => 'file'],
                        'url' => '#inquiry',
                        'button' => 'Ask for this package',
                    ],
                    [
                        'name' => 'Wedding dinner',
                        'prices' => [['id' => 'wedding', 'amount' => 89, 'label' => '€89']],
                        'text' => 'Four plated courses at long tables.',
                        'features' => "- From 50 guests\n- Tasting for four included\n- Wedding cake table\n- Midnight snack",
                        'file' => ['id' => $this->img( 'table' ), 'type' => 'file'],
                        'url' => '#inquiry',
                        'button' => 'Ask for this package',
                        'highlight' => true,
                        'badge' => 'Most booked',
                    ],
                    [
                        'name' => 'Company buffet',
                        'prices' => [['id' => 'buffet', 'amount' => 59, 'label' => '€59']],
                        'text' => 'Warm and cold buffet for team events.',
                        'features' => "- From 40 guests\n- Two warm main dishes\n- Salad and dessert bar\n- Vegan dishes labelled",
                        'file' => ['id' => $this->img( 'buffet' ), 'type' => 'file'],
                        'url' => '#inquiry',
                        'button' => 'Ask for this package',
                    ],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'testimonial', 'group' => 'main', 'data' => [
                'title' => 'From our guests',
                'items' => [
                    ['name' => 'Lea & Daniel', 'role' => 'Wedding at Gut Sonnenhausen', 'text' => 'The team noticed everything: a vegan plate for my aunt, warm milk for the baby and a second slice of cake for my grandfather.'],
                    ['name' => 'Katrin W.', 'role' => 'Office manager, Isar Software', 'text' => 'Our summer party for 220 people ran without a single hitch. Colleagues asked for the risotto recipe the next morning.'],
                ],
            ]],
            ['id' => 'inquiry', 'type' => 'contact', 'group' => 'main', 'data' => [
                'title' => 'Request a proposal',
                'description' => 'Tell us about your event. You receive a menu proposal and a quote within two working days.',
                'inputs' => [
                    ['field' => 'name', 'required' => true, 'input' => 'text'],
                    ['field' => 'email', 'required' => true, 'input' => 'text'],
                    ['field' => 'telephone', 'required' => false, 'input' => 'text'],
                    ['field' => 'Occasion', 'required' => true, 'input' => 'select', 'options' => "Wedding\nCorporate event\nPrivate dinner\nBirthday or anniversary\nOther"],
                    ['field' => 'Date', 'required' => true, 'input' => 'text'],
                    ['field' => 'Number of guests', 'required' => true, 'input' => 'text'],
                    ['field' => 'Venue', 'required' => false, 'input' => 'text'],
                    ['field' => 'Dietary requirements', 'required' => false, 'input' => 'textarea'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'Not sure where to start?',
                'text' => 'Call us for fifteen minutes. We will tell you honestly what your budget can do.',
                'buttons' => [
                    ['label' => 'Call +49 89 555 71 30', 'url' => 'tel:+49895557130'],
                    ['label' => 'See our menus', 'url' => '/menus'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the menus page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addMenus( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Menus',
            'title' => 'Catering Menus | Set Menus, Buffets & Desserts | Tafel & Thyme',
            'path' => 'menus',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Menus for the *winter* season',
                'subtitle' => 'Menus',
                'text' => 'Every menu is a starting point. Swap courses, mix menus or tell us about a dish your family loves, and we will cook it for you.',
                'buttons' => [
                    ['label' => 'Book a tasting', 'url' => '/events#inquiry'],
                ],
                'files' => [['id' => $this->img( 'dining' ), 'type' => 'file']],
            ]],
            ['id' => 'wedding-menu', 'type' => 'feast::menu', 'group' => 'main', 'data' => $this->dinner()],
            ['id' => 'garden-menu', 'type' => 'feast::menu', 'group' => 'main', 'data' => [
                'subtitle' => 'Vegetarian',
                'title' => 'The Garden Menu',
                'text' => 'Four courses without meat or fish, cooked from what our growers harvest that week.',
                'price' => '€74',
                'unit' => 'per guest',
                'guests' => 20,
                'courses' => [
                    ['name' => 'To begin', 'dishes' => [
                        ['name' => 'Roasted beetroot tartare', 'text' => 'Horseradish cream, rye crisp, dill oil', 'vegetarian' => true],
                    ]],
                    ['name' => 'Soup', 'dishes' => [
                        ['name' => 'Jerusalem artichoke velouté', 'text' => 'Hazelnut, brown butter, chives', 'vegetarian' => true, 'glutenfree' => true],
                    ]],
                    ['name' => 'Main course', 'dishes' => [
                        ['name' => 'Celeriac baked in salt crust', 'text' => 'Black truffle jus, kale, potato purée', 'vegan' => true, 'glutenfree' => true],
                        ['name' => 'Ricotta and herb ravioli', 'text' => 'Sage butter, roasted squash, parmesan', 'vegetarian' => true],
                    ]],
                    ['name' => 'Dessert', 'dishes' => [
                        ['name' => 'Pear poached in elderflower', 'text' => 'Oat crumble, vanilla ice cream made with oat milk', 'vegan' => true],
                    ]],
                ],
                'buttons' => [
                    ['label' => 'Request this menu', 'url' => '/events#inquiry'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'feast::menu', 'group' => 'main', 'data' => [
                'subtitle' => 'Standing reception',
                'title' => 'Canapés & Bowl Food',
                'text' => 'For receptions, vernissages and the hour before dinner. Choose six canapés and two bowls.',
                'price' => '€48',
                'unit' => 'per guest',
                'guests' => 30,
                'courses' => [
                    ['name' => 'Canapés', 'dishes' => [
                        ['name' => 'Smoked char on potato rösti', 'text' => 'Crème fraîche, trout roe', 'glutenfree' => true],
                        ['name' => 'Rice paper roll', 'text' => 'Mango, mint, peanut dip', 'vegan' => true, 'glutenfree' => true],
                        ['name' => 'Mini pretzel with Obatzda', 'text' => 'Radish, chive', 'vegetarian' => true],
                    ]],
                    ['name' => 'Bowl food', 'dishes' => [
                        ['name' => 'Braised beef cheek', 'text' => 'Polenta, glazed carrots', 'glutenfree' => true],
                        ['name' => 'Barley risotto', 'text' => 'Wild mushrooms, mountain cheese', 'vegetarian' => true],
                    ]],
                ],
                'note' => 'Served by our staff on trays. Add a cheese or dessert station from €9 per guest.',
            ]],
            ['id' => Utils::uid(), 'type' => 'table', 'group' => 'main', 'data' => [
                'title' => 'Add to any menu',
                'header' => 'row',
                'table' => [
                    ['Addition', 'Details', 'Per guest'],
                    ['Cheese trolley', 'Six Alpine cheeses, fig mustard, nut bread', '€12'],
                    ['Dessert table', 'Five small desserts, fruit and pralines', '€14'],
                    ['Midnight snack', 'Veal sausages, pretzels and sweet mustard', '€9'],
                    ['Children\'s menu', 'Three courses for guests under twelve', '€29'],
                    ['Wine pairing', 'Four glasses chosen by our sommelier', '€38'],
                ],
            ]],
            ['id' => 'diets', 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Allergies and diets',
                'items' => [
                    ['title' => 'Can you cook for allergies?', 'text' => 'Yes. Tell us about allergies with your guest numbers and we prepare and label separate plates. Our kitchen handles all 14 major allergens, so we cannot fully rule out traces.'],
                    ['title' => 'Can the whole menu be vegan?', 'text' => 'Every menu has vegan alternatives for each course, and we gladly cook a fully plant-based dinner at the same price.'],
                    ['title' => 'Do you offer halal or kosher-style menus?', 'text' => 'We cook halal menus with certified meat. For kosher-style dinners, we work with a partner kitchen in Munich.'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Returns the data of the four-course wedding dinner menu.
     *
     * @return array<string, mixed> Menu data
     */
    protected function dinner() : array
    {
        return [
            'subtitle' => 'Four-course dinner',
            'title' => 'The Wedding Menu',
            'text' => 'Our most loved menu for weddings and anniversaries, served at long tables. Choose one main course for all guests or let them decide on the evening.',
            'price' => '€89',
            'unit' => 'per guest',
            'guests' => 50,
            'courses' => [
                ['name' => 'Starter', 'dishes' => [
                    ['name' => 'Lake Starnberg char', 'text' => 'Cured with beetroot, apple, horseradish and rye'],
                    ['name' => 'Burrata with winter citrus', 'text' => 'Blood orange, fennel, pistachio', 'vegetarian' => true, 'glutenfree' => true],
                ]],
                ['name' => 'Soup', 'dishes' => [
                    ['name' => 'Chestnut cream soup', 'text' => 'Roasted chestnuts, thyme oil', 'vegan' => true, 'glutenfree' => true],
                ]],
                ['name' => 'Main course', 'dishes' => [
                    ['name' => 'Chiemgau veal tenderloin', 'text' => 'Morel sauce, potato gratin, glazed carrots', 'glutenfree' => true],
                    ['name' => 'Wild mushroom and chestnut Wellington', 'text' => 'Red wine jus, Brussels sprouts', 'vegan' => true],
                ]],
                ['name' => 'Dessert', 'dishes' => [
                    ['name' => 'Raspberry and white chocolate tart', 'text' => 'Crème fraîche ice cream', 'vegetarian' => true],
                ]],
            ],
            'note' => 'Bread from our bakery and coffee are included. Allergies are noted on your place cards.',
            'buttons' => [
                ['label' => 'Request this menu', 'url' => '/events#inquiry'],
                ['label' => 'All menus', 'url' => '/menus'],
            ],
        ];
    }


    /**
     * Creates the shared Tafel & Thyme footer and returns its ID.
     *
     * @return string Element ID
     */
    protected function element() : string
    {
        return $this->element ??= $this->saveElement( 'cards', 'Tafel & Thyme footer', ['title' => 'We look forward to your table', 'cards' => [
            ['title' => 'Tafel & Thyme', 'text' => 'Event catering for weddings, companies and private dinners in Munich and Upper Bavaria since 2014.'],
            ['title' => 'Menus', 'text' => "- [The Wedding Menu](/menus#wedding-menu)\n- [The Garden Menu](/menus#garden-menu)\n- [Allergies and diets](/menus#diets)"],
            ['title' => 'Plan', 'text' => "- [Catering packages](/events#packages)\n- [Request a proposal](/events#inquiry)\n- +49 89 555 71 30"],
            ['title' => 'Tasting room', 'text' => "Wörthstraße 18\n81667 Munich · Haidhausen\n\nhello@tafel-thyme.example"],
        ]] );
    }


    /**
     * Returns the ID of the primary catering image.
     *
     * @return string File ID
     */
    protected function file() : string
    {
        return $this->img( 'table' );
    }


    /**
     * Creates the Tafel & Thyme home page and returns it.
     *
     * @return PageView Home page
     */
    protected function home() : PageView
    {
        $elementId = $this->element();
        $fileId = $this->file();
        $logoId = $this->logoFile();

        $config = [
            'website' => Validation::entry( 'website', ['title' => 'Tafel & Thyme Catering'], 'config' ),
        ] + $this->logos( $logoId ) + [
            'feast::caterer' => [
                'type' => 'feast::caterer',
                'files' => [],
                'data' => [
                    'name' => 'Tafel & Thyme Catering',
                    'cuisine' => 'Modern European, Bavarian, Seasonal',
                    'telephone' => '+49 89 555 71 30',
                    'email' => 'hello@tafel-thyme.example',
                    'locality' => 'Munich',
                    'country' => 'DE',
                    'area' => 'Munich, Starnberg, Freising, Rosenheim',
                    'menu' => '/menus',
                    'price-range' => '€€€',
                ],
            ],
        ];

        $content = [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Gather around a *beautiful* table',
                'subtitle' => 'Event catering in Munich',
                'text' => 'Seasonal menus, attentive service and every detail taken care of, for weddings, company celebrations and private dinners from 20 to 400 guests.',
                'buttons' => [
                    ['label' => 'Request a proposal', 'url' => '/events#inquiry'],
                    ['label' => 'Discover our menus', 'url' => '/menus'],
                ],
                'files' => [['id' => $this->img( 'table' ), 'type' => 'file']],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Occasions we cater',
                'cards' => [
                    ['title' => 'Weddings', 'text' => 'Plated dinners at long tables, a cake table and a midnight snack when the dancing gets going.', 'url' => '/events', 'file' => ['id' => $this->img( 'wedding' ), 'type' => 'file']],
                    ['title' => 'Corporate events', 'text' => 'Summer parties, product launches and conference lunches with clear budgets and invoices.', 'url' => '/events#packages', 'file' => ['id' => $this->img( 'party' ), 'type' => 'file']],
                    ['title' => 'Private dinners', 'text' => 'A chef and a server in your home for birthdays, anniversaries or a long evening with friends.', 'url' => '/menus', 'file' => ['id' => $this->img( 'toast' ), 'type' => 'file']],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'plating' ), 'type' => 'file'],
                'position' => 'grid-end',
                'ratio' => '1-1',
                'text' => "## Restaurant cooking, wherever you celebrate\n\nWe bring a full mobile kitchen to your venue, so every warm course is cooked on site and served the moment it is ready.\n\n- Produce from farms within 150 km of Munich\n- One event manager from first call to last coffee\n- Tableware, linen and service staff included",
            ]],
            ['id' => Utils::uid(), 'type' => 'feast::menu', 'group' => 'main', 'data' => $this->dinner()],
            ['id' => Utils::uid(), 'type' => 'testimonial', 'group' => 'main', 'data' => [
                'title' => 'Kind words',
                'items' => [
                    ['name' => 'Lea & Daniel', 'role' => 'Wedding at Gut Sonnenhausen', 'text' => 'Our guests still talk about the veal and the chestnut soup. We did not have to think about the food for a single minute that day.'],
                    ['name' => 'Dr. Stefan H.', 'role' => 'Managing partner, Hartl & Partner', 'text' => 'Twelve client dinners in one year and never the same menu twice. Punctual, discreet and always excellent.'],
                    ['name' => 'Anna M.', 'role' => '60th birthday dinner at home', 'text' => 'Jonas cooked in our kitchen for twenty people and left it cleaner than before. My mother cried at dessert.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Frequently asked questions',
                'items' => [
                    ['title' => 'How far ahead should we book?', 'text' => 'For weddings between May and September, nine to twelve months. Corporate events and private dinners are often possible with four weeks notice.'],
                    ['title' => 'Is there a minimum number of guests?', 'text' => 'Plated dinners start at 20 guests, receptions and buffets at 30. For smaller private dinners, we offer a chef at home from €690.'],
                    ['title' => 'Do you supply drinks and staff?', 'text' => 'Service staff are included in all packages. Wine, beer and soft drinks can be added as a package or charged by consumption.'],
                    ['title' => 'Can we taste the menu first?', 'text' => 'Yes. Every wedding and event over 50 guests includes a tasting for up to four people in our Haidhausen tasting room.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'Let us plan your menu',
                'text' => 'Tell us your date and guest count. You receive a menu proposal within two working days.',
                'buttons' => [
                    ['label' => 'Request a proposal', 'url' => '/events#inquiry'],
                    ['label' => 'Call +49 89 555 71 30', 'url' => 'tel:+49895557130'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'reference', 'refid' => $elementId, 'group' => 'footer'],
        ];

        $meta = [
            'meta-tags' => Validation::entry( 'meta-tags', [
                'description' => 'Tafel & Thyme caters weddings, corporate events and private dinners in Munich with seasonal menus, a mobile kitchen and attentive service staff.',
                'keywords' => 'Tafel & Thyme, catering Munich, event catering, wedding catering, corporate catering, private chef, Partyservice München',
            ], 'meta' ),
            'social-media' => Validation::entry( 'social-media', [
                'title' => 'Tafel & Thyme | Event Catering in Munich',
                'description' => 'Seasonal menus and attentive service for weddings, company celebrations and private dinners from 20 to 400 guests.',
                'file' => ['id' => $fileId, 'type' => 'file'],
            ], 'meta' ),
        ];

        $node = new Page( ['source' => 'en'] );
        $node->save();

        $page = $node->variants()->create( [
            'lang' => 'en',
            'name' => 'Home',
            'title' => 'Tafel & Thyme | Wedding & Event Catering in Munich',
            'path' => '',
            'tag' => 'root',
            'theme' => $this->theme,
            'status' => 1,
            'cache' => 1,
            'editor' => 'demo',
            'config' => $config,
            'meta' => $meta,
            'content' => $content,
        ] )->view;

        $data = [
            'lang' => 'en',
            'name' => 'Home',
            'title' => 'Tafel & Thyme | Wedding & Event Catering in Munich',
            'path' => '',
            'tag' => 'root',
            'domain' => '',
            'theme' => $this->theme,
            'status' => 1,
            'cache' => 1,
        ];

        return $this->publishPage( $page, $data, ['config' => $config, 'meta' => $meta, 'content' => $content], $elementId, [$fileId] );
    }


    /**
     * Creates the Tafel & Thyme SVG logo and returns its file ID.
     *
     * @return string File ID
     */
    protected function logoFile() : string
    {
        if( !isset( $this->logoFile ) )
        {
            $svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 380 92" role="img" aria-labelledby="title desc">
  <title id="title">Tafel &amp; Thyme logo</title>
  <desc id="desc">Tafel &amp; Thyme serif wordmark beside a finely drawn serving cloche crowned by two thyme sprigs</desc>
  <style>@media (prefers-color-scheme: dark) { .ink { fill: #F6EFE3 } .gold, .leaf { fill: #D4B57A } .line { stroke: #D4B57A } }</style>
  <g fill="none" fill-rule="evenodd">
    <path class="line" d="M15 63a25 25 0 0 1 50 0" stroke="#A8854A" stroke-width="2.2"/>
    <path class="line" d="M21 58a19 19 0 0 1 9-12" stroke="#A8854A" stroke-width="1.2" stroke-linecap="round"/>
    <circle class="line" cx="40" cy="35" r="2.8" stroke="#A8854A" stroke-width="1.8"/>
    <path class="line" d="M8 66h64M17 71h46" stroke="#A8854A" stroke-width="2" stroke-linecap="round"/>
    <path class="line" d="M40 30Q33 22 23 12" stroke="#A8854A" stroke-width="1.5" stroke-linecap="round"/>
    <ellipse class="leaf" cx="32.43" cy="25.16" rx="3.10" ry="1.35" transform="rotate(-182.6 32.43 25.16)" fill="#A8854A"/>
    <ellipse class="leaf" cx="35.93" cy="21.95" rx="3.10" ry="1.35" transform="rotate(-82.6 35.93 21.95)" fill="#A8854A"/>
    <ellipse class="leaf" cx="29.87" cy="22.02" rx="2.73" ry="1.19" transform="rotate(-183.3 29.87 22.02)" fill="#A8854A"/>
    <ellipse class="leaf" cx="32.91" cy="19.15" rx="2.73" ry="1.19" transform="rotate(-83.3 32.91 19.15)" fill="#A8854A"/>
    <ellipse class="leaf" cx="27.46" cy="19.10" rx="2.36" ry="1.03" transform="rotate(-183.9 27.46 19.10)" fill="#A8854A"/>
    <ellipse class="leaf" cx="30.06" cy="16.60" rx="2.36" ry="1.03" transform="rotate(-83.9 30.06 16.60)" fill="#A8854A"/>
    <ellipse class="leaf" cx="25.28" cy="16.45" rx="1.98" ry="0.86" transform="rotate(-184.3 25.28 16.45)" fill="#A8854A"/>
    <ellipse class="leaf" cx="27.45" cy="14.33" rx="1.98" ry="0.86" transform="rotate(-84.3 27.45 14.33)" fill="#A8854A"/>
    <ellipse class="leaf" cx="23.36" cy="14.11" rx="1.61" ry="0.70" transform="rotate(-184.7 23.36 14.11)" fill="#A8854A"/>
    <ellipse class="leaf" cx="25.12" cy="12.37" rx="1.61" ry="0.70" transform="rotate(-84.7 25.12 12.37)" fill="#A8854A"/>
    <ellipse class="leaf" cx="21.73" cy="10.73" rx="2.4" ry="1.2" transform="rotate(-135.0 21.73 10.73)" fill="#A8854A"/>
    <path class="line" d="M40 30Q47 22 57 12" stroke="#A8854A" stroke-width="1.5" stroke-linecap="round"/>
    <ellipse class="leaf" cx="44.07" cy="21.95" rx="3.10" ry="1.35" transform="rotate(-97.4 44.07 21.95)" fill="#A8854A"/>
    <ellipse class="leaf" cx="47.57" cy="25.16" rx="3.10" ry="1.35" transform="rotate(2.6 47.57 25.16)" fill="#A8854A"/>
    <ellipse class="leaf" cx="47.09" cy="19.15" rx="2.73" ry="1.19" transform="rotate(-96.7 47.09 19.15)" fill="#A8854A"/>
    <ellipse class="leaf" cx="50.13" cy="22.02" rx="2.73" ry="1.19" transform="rotate(3.3 50.13 22.02)" fill="#A8854A"/>
    <ellipse class="leaf" cx="49.94" cy="16.60" rx="2.36" ry="1.03" transform="rotate(-96.1 49.94 16.60)" fill="#A8854A"/>
    <ellipse class="leaf" cx="52.54" cy="19.10" rx="2.36" ry="1.03" transform="rotate(3.9 52.54 19.10)" fill="#A8854A"/>
    <ellipse class="leaf" cx="52.55" cy="14.33" rx="1.98" ry="0.86" transform="rotate(-95.7 52.55 14.33)" fill="#A8854A"/>
    <ellipse class="leaf" cx="54.72" cy="16.45" rx="1.98" ry="0.86" transform="rotate(4.3 54.72 16.45)" fill="#A8854A"/>
    <ellipse class="leaf" cx="54.88" cy="12.37" rx="1.61" ry="0.70" transform="rotate(-95.3 54.88 12.37)" fill="#A8854A"/>
    <ellipse class="leaf" cx="56.64" cy="14.11" rx="1.61" ry="0.70" transform="rotate(4.7 56.64 14.11)" fill="#A8854A"/>
    <ellipse class="leaf" cx="58.27" cy="10.73" rx="2.4" ry="1.2" transform="rotate(-45.0 58.27 10.73)" fill="#A8854A"/>
    <text x="90" y="56" font-size="36" font-family="Didot, Bodoni 72, Georgia, Times New Roman, serif"><tspan class="ink" fill="#2F2620">Tafel</tspan><tspan class="gold" fill="#8A6A30" font-style="italic"> &amp; Thyme</tspan></text>
    <text class="gold" x="92" y="78" fill="#8A6A30" font-family="Gill Sans, Trebuchet MS, sans-serif" font-size="11" font-weight="600" letter-spacing="4.5">EVENT CATERING · MUNICH</text>
  </g>
</svg>
SVG;

            $this->logoFile = $this->svgFile(
                $svg,
                'tafel-thyme-logo.svg',
                'Tafel & Thyme logo',
                'Tafel & Thyme serif wordmark beside a finely drawn serving cloche crowned by two thyme sprigs',
            );
        }

        return $this->logoFile;
    }


    /**
     * Creates a Feast demo page below the given parent and returns it.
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

        return $this->savePage( $data, $content, $parent, $elementId, $fileId, $footer, 'Tafel & Thyme, catering Munich, event catering, wedding catering, corporate catering, menus' );
    }


    /**
     * Builds the Feast catering demo page tree.
     */
    protected function pages() : void
    {
        $home = $this->home();

        $this->addMenus( $home )
            ->addEvents( $home )
            ->addAbout( $home );
    }
}
