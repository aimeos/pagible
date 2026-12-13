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
 * Drive theme demo for the fictional Halden Automobile car dealer in Munich.
 */
class DriveDemo extends AbstractDemo
{
    /** @var array<string, string> Meta descriptions keyed by page path */
    protected const DESCRIPTIONS = [
        'inventory' => 'Browse the inspected used and nearly new cars at Halden Automobile in Munich: sports cars, SUVs, estates and electric cars with warranty and transparent prices.',
        'financing' => 'Car leasing, financing and trade-in at Halden Automobile in Munich: compare plans, example rates and get a fair offer for your current car.',
        'service' => 'Inspection, tyres, bodywork and EV service at the Halden Automobile workshop in Munich, with a free courtesy car and online booking.',
        'visit' => 'Visit the Halden Automobile showroom in Munich-Freimann: opening hours, directions and test drive booking.',
    ];

    /**
     * Curated Unsplash photos used by the car dealer demo.
     *
     * @var array<string, array{0: string, 1: string, 2: array{en: string, de: string}}>
     */
    protected const PHOTOS = [
        'amg' => ['photo-1553440569-bcc63803a83d', 'Mercedes-AMG GT', [
            'en' => 'Red Mercedes-AMG GT sports car on a forest road',
            'de' => 'Roter Mercedes-AMG GT Sportwagen auf einer Waldstraße',
        ]],
        'amgcity' => ['photo-1616788494672-ec7ca25fdda9', 'Mercedes-AMG GT in the city', [
            'en' => 'Silver Mercedes-AMG GT parked on a city street',
            'de' => 'Silberner Mercedes-AMG GT in einer Stadtstraße',
        ]],
        'bmw4' => ['photo-1502877338535-766e1452684a', 'BMW coupé', [
            'en' => 'Blue BMW coupé seen from the front quarter',
            'de' => 'Blaues BMW Coupé in Dreiviertelansicht von vorne',
        ]],
        'bmw7' => ['photo-1601362840469-51e4d8d58785', 'BMW luxury saloon', [
            'en' => 'BMW luxury saloon with its large kidney grille',
            'de' => 'BMW Oberklasse-Limousine mit großer Niere',
        ]],
        'charging' => ['photo-1593941707882-a5bba14938c7', 'EV charging', [
            'en' => 'Charging cable plugged into an electric car',
            'de' => 'Ladekabel an einem Elektroauto',
        ]],
        'dashboard' => ['photo-1610647752706-3bb12232b3ab', 'Cockpit', [
            'en' => 'Modern car cockpit with steering wheel and digital displays',
            'de' => 'Modernes Auto-Cockpit mit Lenkrad und digitalen Anzeigen',
        ]],
        'engine' => ['photo-1486262715619-67b85e0b08d3', 'Workshop', [
            'en' => 'Mechanic working under a car in the workshop',
            'de' => 'Mechaniker arbeitet in der Werkstatt unter einem Auto',
        ]],
        'ftype' => ['photo-1507136566006-cfc505b114fc', 'Jaguar F-Type', [
            'en' => 'Jaguar F-Type sports car on the road',
            'de' => 'Jaguar F-Type Sportwagen auf der Straße',
        ]],
        'gle' => ['photo-1590362891991-f776e747a588', 'Mercedes-Benz SUV', [
            'en' => 'Mercedes-Benz SUV in a garage lit in red',
            'de' => 'Mercedes-Benz SUV in einer rot beleuchteten Garage',
        ]],
        'gt3' => ['photo-1614162692292-7ac56d7f7f1e', 'Porsche 911 GT3', [
            'en' => 'Porsche 911 GT3 with rear wing in a snowy landscape',
            'de' => 'Porsche 911 GT3 mit Heckflügel in einer Schneelandschaft',
        ]],
        'handshake' => ['photo-1521791136064-7986c2920216', 'Handshake', [
            'en' => 'Two people shaking hands across a desk',
            'de' => 'Zwei Personen geben sich über einen Tisch die Hand',
        ]],
        'headlight' => ['photo-1606577924006-27d39b132ae2', 'Headlight', [
            'en' => 'Close-up of a modern LED car headlight',
            'de' => 'Nahaufnahme eines modernen LED-Scheinwerfers',
        ]],
        'm4' => ['photo-1580273916550-e323be2ae537', 'BMW M4', [
            'en' => 'Grey BMW M4 coupé from the front',
            'de' => 'Grauer BMW M4 Coupé von vorne',
        ]],
        'm5' => ['photo-1555215695-3004980ad54e', 'BMW M5', [
            'en' => 'White BMW M5 saloon in front of a modern building',
            'de' => 'Weißer BMW M5 vor einem modernen Gebäude',
        ]],
        'mechanic' => ['photo-1619642751034-765dfdf7c58e', 'Mechanic', [
            'en' => 'Mechanic checking a car in a bright workshop',
            'de' => 'Mechaniker prüft ein Auto in einer hellen Werkstatt',
        ]],
        'model3' => ['photo-1560958089-b8a1929cea89', 'Tesla Model 3', [
            'en' => 'Red Tesla Model 3 on a road between hills',
            'de' => 'Roter Tesla Model 3 auf einer Straße zwischen Hügeln',
        ]],
        'models' => ['photo-1620891549027-942fdc95d3f5', 'Tesla Model S', [
            'en' => 'Tesla Model S parked at dusk',
            'de' => 'Tesla Model S in der Abenddämmerung',
        ]],
        'modely' => ['photo-1600661653561-629509216228', 'Tesla Model Y', [
            'en' => 'Tesla Model Y electric SUV',
            'de' => 'Tesla Model Y Elektro-SUV',
        ]],
        'mustang' => ['photo-1597404294360-feeeda04612e', 'Ford Mustang', [
            'en' => 'Red Ford Mustang muscle car',
            'de' => 'Roter Ford Mustang',
        ]],
        'night' => ['photo-1449965408869-eaa3f722e40d', 'Night drive', [
            'en' => 'Driver at the wheel on a city road at night',
            'de' => 'Fahrer am Steuer auf einer nächtlichen Stadtstraße',
        ]],
        'office' => ['photo-1600880292203-757bb62b4baf', 'Advice', [
            'en' => 'Team discussing an offer at a bright office table',
            'de' => 'Team bespricht ein Angebot an einem hellen Bürotisch',
        ]],
        'panamera' => ['photo-1503376780353-7e6692767b70', 'Porsche on the road', [
            'en' => 'Black Porsche driving fast on an open road',
            'de' => 'Schwarzer Porsche fährt schnell auf einer offenen Straße',
        ]],
        'polo' => ['photo-1541899481282-d53bffe3c35d', 'Volkswagen Polo', [
            'en' => 'Compact Volkswagen Polo parked on a street',
            'de' => 'Kompakter Volkswagen Polo am Straßenrand',
        ]],
        'q5' => ['photo-1517524008697-84bbe3c3fd98', 'Audi SUV', [
            'en' => 'Audi SUV driving on a snowy road',
            'de' => 'Audi SUV auf einer verschneiten Straße',
        ]],
        'rangerover' => ['photo-1563720223185-11003d516935', 'Range Rover Sport', [
            'en' => 'Range Rover Sport SUV on the road',
            'de' => 'Range Rover Sport SUV auf der Straße',
        ]],
        'rs6' => ['photo-1606664515524-ed2f786a0bd6', 'Audi RS 6 Avant', [
            'en' => 'Audi RS 6 Avant performance estate',
            'de' => 'Audi RS 6 Avant Performance-Kombi',
        ]],
        'spyder' => ['photo-1632245889029-e406faaa34cd', 'Porsche 718 Spyder', [
            'en' => 'Porsche 718 Spyder roadster',
            'de' => 'Porsche 718 Spyder Roadster',
        ]],
        'studio' => ['photo-1485291571150-772bcfc10da5', 'Showroom', [
            'en' => 'Mercedes-Benz in a dark showroom under spotlights',
            'de' => 'Mercedes-Benz in einem dunklen Showroom unter Spots',
        ]],
        'xc60' => ['photo-1629897048514-3dd7414fe72a', 'Volvo XC60', [
            'en' => 'Volvo XC60 SUV parked outdoors',
            'de' => 'Volvo XC60 SUV im Freien',
        ]],
    ];

    private string $element;
    private string $logoFile;


    /**
     * Creates the financing page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addFinancing( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Financing',
            'title' => 'Car Leasing, Financing & Trade-in in Munich | Halden Automobile',
            'path' => 'financing',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Drive now, pay the way that *suits you*',
                'subtitle' => 'Leasing & financing',
                'text' => 'Lease, finance or buy outright: we compare offers from six banks for you and show every cost on one page. Your current car counts as down payment.',
                'buttons' => [
                    ['label' => 'Compare plans', 'url' => '#plans'],
                    ['label' => 'Value my car', 'url' => '#trade-in'],
                ],
                'files' => [['id' => $this->img( 'handshake' ), 'type' => 'file']],
            ]],
            ['id' => 'plans', 'type' => 'pricing', 'group' => 'main', 'data' => [
                'title' => 'Three ways to your next car',
                'text' => 'Example rates for a BMW 330e Touring at €42,900 with 48 months and 10,000 km per year.',
                'items' => [
                    [
                        'name' => 'Leasing',
                        'prices' => [['id' => 'lease', 'amount' => 449, 'label' => '€449', 'unit' => 'per month']],
                        'text' => 'Low monthly rate, return the car at the end.',
                        'features' => "- €3,000 down payment\n- Insurance and service optional\n- New car every few years\n- Return at our showroom",
                        'url' => '#trade-in',
                        'button' => 'Request a lease offer',
                    ],
                    [
                        'name' => 'Balloon financing',
                        'prices' => [['id' => 'balloon', 'amount' => 389, 'label' => '€389', 'unit' => 'per month']],
                        'text' => 'Small rates, decide at the end: keep, return or refinance.',
                        'features' => "- 3.99% effective interest\n- Final rate €18,600\n- Return guarantee\n- Extra payments at any time",
                        'url' => '#trade-in',
                        'button' => 'Request a financing offer',
                        'highlight' => true,
                        'badge' => 'Most chosen',
                    ],
                    [
                        'name' => 'Classic financing',
                        'prices' => [['id' => 'classic', 'amount' => 899, 'label' => '€899', 'unit' => 'per month']],
                        'text' => 'Fixed rates until the car belongs to you.',
                        'features' => "- 3.49% effective interest\n- No final rate\n- Early repayment without fee\n- Registration in your name",
                        'url' => '#trade-in',
                        'button' => 'Request a financing offer',
                    ],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'table', 'group' => 'main', 'data' => [
                'title' => 'Example rates',
                'header' => 'row',
                'table' => [
                    ['Vehicle', 'Price', 'Leasing, 48 months', 'Financing, 48 months'],
                    ['Volkswagen Polo 1.0 TSI', '€17,490', '€189', '€249'],
                    ['Volvo XC60 B5 AWD', '€46,900', '€519', '€649'],
                    ['Tesla Model Y Long Range', '€39,900', '€459', '€559'],
                    ['Porsche 911 Carrera S', '€124,900', '€1,390', '€1,790'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Financing questions',
                'items' => [
                    ['title' => 'Can I finance a used car?', 'text' => 'Yes. Every car in our inventory up to eight years old can be leased or financed, with terms from 12 to 84 months.'],
                    ['title' => 'How fast do I get a decision?', 'text' => 'Usually within an hour during opening hours. You sign digitally and can pick up the car once it is registered.'],
                    ['title' => 'What happens at the end of a lease?', 'text' => 'You return the car at our showroom. An independent expert checks it with you, and we offer you your next car straight away.'],
                ],
            ]],
            ['id' => 'trade-in', 'type' => 'contact', 'group' => 'main', 'data' => [
                'title' => 'Get an offer for your current car',
                'description' => 'Tell us about your car. We reply within one working day with a binding offer that you can count against your next car.',
                'inputs' => [
                    ['field' => 'name', 'required' => true, 'input' => 'text'],
                    ['field' => 'email', 'required' => true, 'input' => 'text'],
                    ['field' => 'telephone', 'required' => false, 'input' => 'text'],
                    ['field' => 'Make and model', 'required' => true, 'input' => 'text'],
                    ['field' => 'First registration', 'required' => true, 'input' => 'text'],
                    ['field' => 'Mileage in km', 'required' => true, 'input' => 'text'],
                    ['field' => 'I am interested in', 'required' => false, 'input' => 'select', 'options' => "Leasing\nFinancing\nCash purchase\nTrade-in only"],
                    ['field' => 'Condition and extras', 'required' => false, 'input' => 'textarea'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the inventory page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addInventory( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Inventory',
            'title' => 'Used Cars & Nearly New Cars in Munich | Halden Automobile',
            'path' => 'inventory',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => '64 cars, *inspected* and ready to drive',
                'subtitle' => 'Our inventory',
                'text' => 'Every car passes our 160-point check, comes with at least 12 months warranty and a full service history. Prices include registration and a full tank.',
                'buttons' => [
                    ['label' => 'Book a test drive', 'url' => '/visit#test-drive'],
                    ['label' => 'Financing', 'url' => '/financing'],
                ],
                'files' => [['id' => $this->img( 'studio' ), 'type' => 'file']],
            ]],
            ['id' => 'sports', 'type' => 'drive::vehicles', 'group' => 'main', 'data' => [
                'subtitle' => 'Sports cars & coupés',
                'title' => 'Made for the *open road*',
                'layout' => 'grid',
                'currency' => 'EUR',
                'distance' => 'km',
                'items' => $this->sports(),
            ]],
            ['id' => 'suv', 'type' => 'drive::vehicles', 'group' => 'main', 'data' => [
                'subtitle' => 'SUVs & estates',
                'title' => 'Room for *everything*',
                'layout' => 'grid',
                'currency' => 'EUR',
                'distance' => 'km',
                'items' => [
                    ['file' => ['id' => $this->img( 'rangerover' ), 'type' => 'file'], 'name' => 'Range Rover Sport', 'trim' => 'P440e Dynamic SE', 'year' => 2023, 'mileage' => 21500, 'fuel' => 'plugin', 'transmission' => 'automatic', 'power' => '324 kW (440 hp)', 'price' => 92900, 'rate' => 1090, 'url' => 'mailto:sales@halden-automobile.example?subject=Range%20Rover%20Sport'],
                    ['file' => ['id' => $this->img( 'xc60' ), 'type' => 'file'], 'name' => 'Volvo XC60', 'trim' => 'B5 AWD Plus Dark', 'year' => 2022, 'mileage' => 38900, 'fuel' => 'hybrid', 'transmission' => 'automatic', 'power' => '184 kW (250 hp)', 'price' => 46900, 'rate' => 519, 'url' => 'mailto:sales@halden-automobile.example?subject=Volvo%20XC60'],
                    ['file' => ['id' => $this->img( 'gle' ), 'type' => 'file'], 'name' => 'Mercedes-Benz GLE 450', 'trim' => '4MATIC AMG Line', 'year' => 2021, 'mileage' => 54200, 'fuel' => 'hybrid', 'transmission' => 'automatic', 'power' => '270 kW (367 hp)', 'price' => 61900, 'status' => 'reserved', 'url' => 'mailto:sales@halden-automobile.example?subject=Mercedes-Benz%20GLE'],
                    ['file' => ['id' => $this->img( 'q5' ), 'type' => 'file'], 'name' => 'Audi Q5', 'trim' => '40 TDI quattro S line', 'year' => 2021, 'mileage' => 61300, 'fuel' => 'diesel', 'transmission' => 'automatic', 'power' => '150 kW (204 hp)', 'price' => 38900, 'regular' => 41500, 'badge' => 'Price drop', 'rate' => 429, 'url' => 'mailto:sales@halden-automobile.example?subject=Audi%20Q5'],
                    ['file' => ['id' => $this->img( 'rs6' ), 'type' => 'file'], 'name' => 'Audi RS 6 Avant', 'trim' => 'performance, ceramic brakes', 'year' => 2023, 'mileage' => 12400, 'fuel' => 'petrol', 'transmission' => 'automatic', 'power' => '463 kW (630 hp)', 'price' => 139900, 'url' => 'mailto:sales@halden-automobile.example?subject=Audi%20RS%206'],
                    ['file' => ['id' => $this->img( 'polo' ), 'type' => 'file'], 'name' => 'Volkswagen Polo', 'trim' => '1.0 TSI Life', 'year' => 2022, 'mileage' => 24800, 'fuel' => 'petrol', 'transmission' => 'manual', 'power' => '70 kW (95 hp)', 'price' => 17490, 'rate' => 189, 'badge' => 'First car', 'url' => 'mailto:sales@halden-automobile.example?subject=Volkswagen%20Polo'],
                ],
            ]],
            ['id' => 'electric', 'type' => 'drive::vehicles', 'group' => 'main', 'data' => [
                'subtitle' => 'Electric',
                'title' => 'Silent and *quick*',
                'text' => 'Every electric car comes with a battery health certificate and a free home charger consultation.',
                'layout' => 'list',
                'currency' => 'EUR',
                'distance' => 'km',
                'items' => [
                    ['file' => ['id' => $this->img( 'models' ), 'type' => 'file'], 'name' => 'Tesla Model S', 'trim' => 'Plaid, 96% battery health', 'year' => 2022, 'mileage' => 33600, 'fuel' => 'electric', 'transmission' => 'automatic', 'power' => '750 kW (1,020 hp)', 'price' => 79900, 'rate' => 899, 'url' => 'mailto:sales@halden-automobile.example?subject=Tesla%20Model%20S'],
                    ['file' => ['id' => $this->img( 'modely' ), 'type' => 'file'], 'name' => 'Tesla Model Y', 'trim' => 'Long Range AWD, tow bar', 'year' => 2023, 'mileage' => 18200, 'fuel' => 'electric', 'transmission' => 'automatic', 'power' => '378 kW (514 hp)', 'price' => 39900, 'regular' => 42900, 'rate' => 459, 'badge' => 'Price drop', 'url' => 'mailto:sales@halden-automobile.example?subject=Tesla%20Model%20Y'],
                    ['file' => ['id' => $this->img( 'model3' ), 'type' => 'file'], 'name' => 'Tesla Model 3', 'trim' => 'Performance, red multi-coat', 'year' => 2021, 'mileage' => 47100, 'fuel' => 'electric', 'transmission' => 'automatic', 'power' => '377 kW (513 hp)', 'price' => 31900, 'status' => 'sold'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'Your car isn\'t *listed*?',
                'text' => 'We find it for you. Tell us make, model and budget, and we search our dealer network across Germany and send you matching offers within 48 hours.',
                'buttons' => [
                    ['label' => 'Call +49 89 555 72 40', 'url' => 'tel:+49895557240'],
                    ['label' => 'Send a search request', 'url' => 'mailto:sales@halden-automobile.example?subject=Car%20search'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the service page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addService( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Service',
            'title' => 'Car Service & Workshop in Munich | Inspection, Tyres, EV | Halden Automobile',
            'path' => 'service',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'A workshop that *explains* what it does',
                'subtitle' => 'Service & workshop',
                'text' => 'Inspection, tyres, brakes, bodywork and high-voltage service for all makes. You get a fixed price before we start and a free courtesy car while we work.',
                'buttons' => [
                    ['label' => 'Book a service', 'url' => 'tel:+49895557240'],
                    ['label' => 'Our prices', 'url' => '#prices'],
                ],
                'files' => [['id' => $this->img( 'mechanic' ), 'type' => 'file']],
            ]],
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'Your service in four steps',
                'layout' => 'horizontal',
                'items' => [
                    ['label' => 'Book', 'title' => 'Pick a date', 'text' => 'Call us or send a message. Most services are possible within the same week.'],
                    ['label' => 'Check', 'title' => 'Fixed price', 'text' => 'We check your car and send you photos and a fixed price before any work starts.'],
                    ['label' => 'Repair', 'title' => 'Manufacturer standards', 'text' => 'Original or equal quality parts, your warranty stays intact.'],
                    ['label' => 'Drive', 'title' => 'Washed and ready', 'text' => 'Pick up your car cleaned inside and out, with every invoice item explained.'],
                ],
            ]],
            ['id' => 'prices', 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Workshop services',
                'cards' => [
                    ['title' => 'Inspection', 'text' => 'Service according to manufacturer plan, stamp in the service book, from €189.'],
                    ['title' => 'Tyres & wheels', 'text' => 'Tyre change, balancing and storage for a season, from €49.'],
                    ['title' => 'Brakes', 'text' => 'Pads and discs for all makes, fixed price after the free check.'],
                    ['title' => 'EV & hybrid', 'text' => 'Certified high-voltage technicians, battery health report for €79.'],
                    ['title' => 'Bodywork', 'text' => 'Paint and dent repair in our own body shop, insurance claims handled for you.'],
                    ['title' => 'Inspection & emissions', 'text' => 'Official MOT and emissions test by an independent inspector twice a week.'],
                    ['title' => 'Air conditioning', 'text' => 'Refill, disinfection and leak test before summer, from €89.'],
                    ['title' => 'Glass repair', 'text' => 'Stone chip repair in 30 minutes, new windscreens with camera calibration.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'charging' ), 'type' => 'file'],
                'position' => 'grid-start',
                'ratio' => '1-1',
                'text' => "## Ready for electric cars\n\nThree of our technicians are certified for high-voltage systems. We service electric cars and plug-in hybrids of all makes and test the battery with the manufacturer tools.\n\n- Battery health certificate in 30 minutes\n- 22 kW charging while you wait\n- Wallbox advice and installation partner",
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'engine' ), 'type' => 'file'],
                'position' => 'grid-end',
                'ratio' => '1-1',
                'text' => "## Free courtesy car\n\nBook your service at least three days in advance, and a courtesy car waits for you at no cost. Prefer to stay? Our lounge has coffee, Wi-Fi and a view into the workshop.",
            ]],
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'Service due *soon*?',
                'text' => 'Call us and we find a date this week, courtesy car included.',
                'buttons' => [
                    ['label' => 'Call +49 89 555 72 40', 'url' => 'tel:+49895557240'],
                    ['label' => 'Opening hours', 'url' => '/visit'],
                ],
            ]],
        ], $home );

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
            'name' => 'Visit us',
            'title' => 'Visit the Halden Automobile Showroom in Munich | Test Drive',
            'path' => 'visit',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Come by, *take the keys*',
                'subtitle' => 'Showroom Munich-Freimann',
                'text' => 'Four generations of the Halden family have sold cars in Munich since 1962. Today, 34 people look after your car in our showroom and workshop on Ingolstädter Straße.',
                'buttons' => [
                    ['label' => 'Book a test drive', 'url' => '#test-drive'],
                    ['label' => 'Directions', 'url' => '#map'],
                ],
                'files' => [['id' => $this->img( 'office' ), 'type' => 'file']],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Halden Automobile in numbers',
                'layout' => 'figures',
                'cards' => [
                    ['title' => '1962', 'text' => 'Family business in its fourth generation'],
                    ['title' => '1,400', 'text' => 'Cars sold every year'],
                    ['title' => '4.9', 'text' => 'Average rating from 2,300 reviews'],
                    ['title' => '24 h', 'text' => 'Test drives, also over the weekend'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'night' ), 'type' => 'file'],
                'position' => 'grid-end',
                'ratio' => '1-1',
                'text' => "## Test drive for a whole day\n\nShort laps around the block don't tell you much. Take your favourite home for 24 hours, drive your daily route and park it in your own garage.\n\n- Fully insured, full tank\n- Also on Saturdays and Sundays\n- No obligation to buy",
            ]],
            ['id' => 'map', 'type' => 'map', 'group' => 'main', 'data' => [
                'title' => 'Find our showroom',
                'text' => "**Halden Automobile**\nIngolstädter Straße 88 · 80939 München\nTwo minutes from the A9 exit Freimann, 300 parking spaces, U6 Kieferngarten.\n\n**Call**\n[+49 89 555 72 40](tel:+49895557240)",
                'location' => [
                    'latitude' => 48.199870,
                    'longitude' => 11.592770,
                    'zoom' => 15,
                ],
                'button' => 'Open in OpenStreetMap',
            ]],
            ['id' => 'test-drive', 'type' => 'contact', 'group' => 'main', 'data' => [
                'title' => 'Book a test drive',
                'description' => 'Choose a car and a date. We confirm within two hours during opening hours and have the car washed and ready for you.',
                'inputs' => [
                    ['field' => 'name', 'required' => true, 'input' => 'text'],
                    ['field' => 'email', 'required' => true, 'input' => 'text'],
                    ['field' => 'telephone', 'required' => true, 'input' => 'text'],
                    ['field' => 'Vehicle', 'required' => true, 'input' => 'text'],
                    ['field' => 'Test drive', 'required' => true, 'input' => 'select', 'options' => "One hour\nHalf a day\n24 hours"],
                    ['field' => 'Preferred date', 'required' => true, 'input' => 'text'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the shared Halden Automobile footer and returns its ID.
     *
     * @return string Element ID
     */
    protected function element() : string
    {
        return $this->element ??= $this->saveElement( 'cards', 'Halden Automobile footer', ['title' => 'Drive with us', 'cards' => [
            ['title' => 'Halden Automobile', 'text' => 'Inspected used cars, leasing and an all-makes workshop from our family business in Munich since 1962.'],
            ['title' => 'Cars', 'text' => "- [Sports cars](/inventory#sports)\n- [SUVs & estates](/inventory#suv)\n- [Electric](/inventory#electric)"],
            ['title' => 'Services', 'text' => "- [Leasing & financing](/financing)\n- [Trade-in](/financing#trade-in)\n- [Workshop](/service)"],
            ['title' => 'Showroom', 'text' => "Ingolstädter Straße 88\n80939 München\n\nhello@halden-automobile.example"],
        ]] );
    }


    /**
     * Returns the ID of the primary car dealer image.
     *
     * @return string File ID
     */
    protected function file() : string
    {
        return $this->img( 'panamera' );
    }


    /**
     * Creates the Halden Automobile home page and returns it.
     *
     * @return PageView Home page
     */
    protected function home() : PageView
    {
        $elementId = $this->element();
        $fileId = $this->file();
        $logoId = $this->logoFile();

        $config = [
            'website' => Validation::entry( 'website', ['title' => 'Halden Automobile'], 'config' ),
        ] + $this->logos( $logoId ) + [
            'drive::dealer' => [
                'type' => 'drive::dealer',
                'files' => [],
                'data' => [
                    'name' => 'Halden Automobile',
                    'street-address' => 'Ingolstädter Straße 88',
                    'postal-code' => '80939',
                    'locality' => 'München',
                    'country' => 'DE',
                    'telephone' => '+49 89 555 72 40',
                    'email' => 'hello@halden-automobile.example',
                    'announcement' => '24-hour test drives, also on weekends',
                    'booking' => '/visit#test-drive',
                    'brands' => 'Porsche, BMW, Mercedes-Benz, Audi, Volvo, Tesla',
                    'price-range' => '€€€',
                    'notice' => 'Workshop open from 7 am, courtesy cars available on request.',
                    'action-bar' => true,
                    'hours' => [
                        ['id' => 'mon', 'day' => 'Monday', 'opens' => '08:00', 'closes' => '19:00'],
                        ['id' => 'tue', 'day' => 'Tuesday', 'opens' => '08:00', 'closes' => '19:00'],
                        ['id' => 'wed', 'day' => 'Wednesday', 'opens' => '08:00', 'closes' => '19:00'],
                        ['id' => 'thu', 'day' => 'Thursday', 'opens' => '08:00', 'closes' => '19:00'],
                        ['id' => 'fri', 'day' => 'Friday', 'opens' => '08:00', 'closes' => '19:00'],
                        ['id' => 'sat', 'day' => 'Saturday', 'opens' => '09:00', 'closes' => '16:00'],
                    ],
                ],
            ],
        ];

        $content = [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Your next car is *already here*',
                'subtitle' => 'Car dealer in Munich since 1962',
                'text' => '64 inspected sports cars, SUVs and electric cars with warranty, fair trade-in prices and financing in one afternoon.',
                'buttons' => [
                    ['label' => 'Browse inventory', 'url' => '/inventory'],
                    ['label' => 'Book a test drive', 'url' => '/visit#test-drive'],
                ],
                'background' => ['id' => $this->img( 'panamera' ), 'type' => 'file'],
                'background-animation' => 'zoom',
            ]],
            ['id' => Utils::uid(), 'type' => 'drive::vehicles', 'group' => 'main', 'data' => [
                'subtitle' => 'Just arrived',
                'title' => 'Fresh in the *showroom*',
                'text' => 'Inspected, detailed and ready for a test drive this week.',
                'layout' => 'feature',
                'currency' => 'EUR',
                'distance' => 'km',
                'items' => array_slice( $this->sports(), 0, 6 ),
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Everything for your car',
                'cards' => [
                    ['title' => 'Buy', 'text' => '64 inspected cars with warranty and full service history.', 'url' => '/inventory', 'file' => ['id' => $this->img( 'amgcity' ), 'type' => 'file']],
                    ['title' => 'Finance & lease', 'text' => 'Offers from six banks compared for you, decision within an hour.', 'url' => '/financing', 'file' => ['id' => $this->img( 'dashboard' ), 'type' => 'file']],
                    ['title' => 'Service', 'text' => 'All-makes workshop with fixed prices and a free courtesy car.', 'url' => '/service', 'file' => ['id' => $this->img( 'mechanic' ), 'type' => 'file']],
                    ['title' => 'Trade-in', 'text' => 'A binding offer for your current car within one working day.', 'url' => '/financing#trade-in', 'file' => ['id' => $this->img( 'handshake' ), 'type' => 'file']],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'headlight' ), 'type' => 'file'],
                'position' => 'grid-end',
                'ratio' => '1-1',
                'text' => "## 160 points before a car goes on sale\n\nOur master technicians check every car from tyres to software before it gets a price tag. What doesn't pass gets fixed or doesn't get sold.\n\n- At least 12 months warranty\n- Full service history and no accident damage\n- Free return within 14 days",
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Why drivers choose us',
                'layout' => 'figures',
                'cards' => [
                    ['title' => '64', 'text' => 'Cars in stock right now'],
                    ['title' => '160', 'text' => 'Checkpoints for every car'],
                    ['title' => '4.9', 'text' => 'Average rating from 2,300 reviews'],
                    ['title' => '1 h', 'text' => 'To your financing decision'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'testimonial', 'group' => 'main', 'data' => [
                'title' => 'What our customers say',
                'items' => [
                    ['name' => 'Markus B.', 'role' => 'Bought a Porsche 911', 'text' => 'They let me drive the car to Lake Starnberg and back for a whole day. No pressure, just honest answers.'],
                    ['name' => 'Aylin S.', 'role' => 'Leases a Tesla Model Y', 'text' => 'Trade-in, leasing and registration in one afternoon. I came with my old car and left with the new one.'],
                    ['name' => 'Thomas & Eva K.', 'role' => 'Service customers since 2009', 'text' => 'Fixed prices, photos of every worn part and a courtesy car. We don\'t take our cars anywhere else.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Frequently asked questions',
                'items' => [
                    ['title' => 'Can I reserve a car online?', 'text' => 'Yes. Call or write to us and we reserve the car for 48 hours free of charge, so nobody buys it before your test drive.'],
                    ['title' => 'Do you take my old car in part exchange?', 'text' => 'We buy cars of all makes and ages. You get a binding offer within one working day, also if you don\'t buy from us.'],
                    ['title' => 'Do you deliver cars outside Munich?', 'text' => 'We deliver across Germany on a covered transporter. Within 50 km of Munich, delivery is free of charge.'],
                    ['title' => 'Which warranty do I get?', 'text' => 'At least 12 months on every used car, extendable to 36 months. Cars under manufacturer warranty keep it in full.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'Ready for a *test drive*?',
                'text' => 'Pick a car and take it home for 24 hours, fully insured and with a full tank, also on weekends.',
                'buttons' => [
                    ['label' => 'Book a test drive', 'url' => '/visit#test-drive'],
                    ['label' => 'Call +49 89 555 72 40', 'url' => 'tel:+49895557240'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'reference', 'refid' => $elementId, 'group' => 'footer'],
        ];

        $meta = [
            'meta-tags' => Validation::entry( 'meta-tags', [
                'description' => 'Halden Automobile is a family-owned car dealer in Munich with inspected used cars, leasing, financing, trade-in and an all-makes workshop.',
                'keywords' => 'Halden Automobile, car dealer Munich, used cars Munich, Autohaus München, car leasing, trade-in, car service',
            ], 'meta' ),
            'social-media' => Validation::entry( 'social-media', [
                'title' => 'Halden Automobile | Car Dealer in Munich',
                'description' => 'Inspected sports cars, SUVs and electric cars with warranty, financing and 24-hour test drives.',
                'file' => ['id' => $fileId, 'type' => 'file'],
            ], 'meta' ),
        ];

        $node = new Page( ['source' => 'en'] );
        $node->save();

        $page = $node->variants()->create( [
            'lang' => 'en',
            'name' => 'Home',
            'title' => 'Halden Automobile | Used Cars, Leasing & Service in Munich',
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
            'title' => 'Halden Automobile | Used Cars, Leasing & Service in Munich',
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
     * Creates the Halden Automobile SVG logo and returns its file ID.
     *
     * @return string File ID
     */
    protected function logoFile() : string
    {
        if( !isset( $this->logoFile ) )
        {
            $svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 360 80" role="img" aria-labelledby="title desc">
  <title id="title">Halden Automobile logo</title>
  <desc id="desc">Slanted H monogram with an orange speed stripe beside the HALDEN wordmark</desc>
  <g fill-rule="evenodd">
    <path d="M14 64 26 16h12l-4.5 18h14L52 16h12L52 64H40l5-20H31l-5 20z" fill="#F2F3F5"/>
    <path d="M58 64 70 16h8L66 64z" fill="#FF4D1A"/>
    <text x="92" y="49" fill="#F2F3F5" font-family="Helvetica Neue, Inter, Segoe UI, Arial, sans-serif" font-size="34" font-style="italic" font-weight="800" letter-spacing="1">HALDEN</text>
    <text x="94" y="68" fill="#FF4D1A" font-family="Helvetica Neue, Inter, Segoe UI, Arial, sans-serif" font-size="10.5" font-weight="700" letter-spacing="6.4">AUTOMOBILE · MÜNCHEN</text>
  </g>
</svg>
SVG;

            $this->logoFile = $this->svgFile(
                $svg,
                'halden-automobile-logo.svg',
                'Halden Automobile logo',
                'Slanted H monogram with an orange speed stripe beside the HALDEN wordmark',
                true,
            );
        }

        return $this->logoFile;
    }


    /**
     * Creates a Drive demo page below the given parent and returns it.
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

        return $this->savePage( $data, $content, $parent, $elementId, $fileId, $footer, 'Halden Automobile, car dealer Munich, used cars, leasing, financing, car service' );
    }


    /**
     * Builds the Drive car dealer demo page tree.
     */
    protected function pages() : void
    {
        $home = $this->home();

        $this->addInventory( $home )
            ->addFinancing( $home )
            ->addService( $home )
            ->addVisit( $home );
    }


    /**
     * Returns the sports cars and coupés in stock.
     *
     * @return array<int, array<string, mixed>> Vehicle items
     */
    protected function sports() : array
    {
        return [
            ['file' => ['id' => $this->img( 'amg' ), 'type' => 'file'], 'name' => 'Mercedes-AMG GT R', 'trim' => 'Green Hell Magno, carbon package', 'year' => 2020, 'mileage' => 18900, 'fuel' => 'petrol', 'transmission' => 'automatic', 'power' => '430 kW (585 hp)', 'price' => 149900, 'rate' => 1690, 'badge' => 'Just arrived', 'url' => 'mailto:sales@halden-automobile.example?subject=Mercedes-AMG%20GT%20R'],
            ['file' => ['id' => $this->img( 'gt3' ), 'type' => 'file'], 'name' => 'Porsche 911 GT3', 'trim' => 'Clubsport package, lift system', 'year' => 2022, 'mileage' => 9800, 'fuel' => 'petrol', 'transmission' => 'automatic', 'power' => '375 kW (510 hp)', 'price' => 219900, 'url' => 'mailto:sales@halden-automobile.example?subject=Porsche%20911%20GT3'],
            ['file' => ['id' => $this->img( 'm5' ), 'type' => 'file'], 'name' => 'BMW M5 Competition', 'trim' => 'M Driver\'s Package, Bowers & Wilkins', 'year' => 2021, 'mileage' => 36400, 'fuel' => 'petrol', 'transmission' => 'automatic', 'power' => '460 kW (625 hp)', 'price' => 89900, 'regular' => 94500, 'rate' => 990, 'url' => 'mailto:sales@halden-automobile.example?subject=BMW%20M5'],
            ['file' => ['id' => $this->img( 'bmw4' ), 'type' => 'file'], 'name' => 'BMW 430i Coupé', 'trim' => 'M Sport, Portimao Blue', 'year' => 2023, 'mileage' => 11200, 'fuel' => 'petrol', 'transmission' => 'automatic', 'power' => '180 kW (245 hp)', 'price' => 48900, 'rate' => 549, 'url' => 'mailto:sales@halden-automobile.example?subject=BMW%20430i'],
            ['file' => ['id' => $this->img( 'spyder' ), 'type' => 'file'], 'name' => 'Porsche 718 Spyder', 'trim' => '4.0 six-cylinder, manual', 'year' => 2021, 'mileage' => 14700, 'fuel' => 'petrol', 'transmission' => 'manual', 'power' => '309 kW (420 hp)', 'price' => 109900, 'status' => 'reserved', 'url' => 'mailto:sales@halden-automobile.example?subject=Porsche%20718%20Spyder'],
            ['file' => ['id' => $this->img( 'm4' ), 'type' => 'file'], 'name' => 'BMW M4 Competition', 'trim' => 'xDrive, carbon bucket seats', 'year' => 2022, 'mileage' => 22300, 'fuel' => 'petrol', 'transmission' => 'automatic', 'power' => '375 kW (510 hp)', 'price' => 84900, 'rate' => 949, 'url' => 'mailto:sales@halden-automobile.example?subject=BMW%20M4'],
            ['file' => ['id' => $this->img( 'ftype' ), 'type' => 'file'], 'name' => 'Jaguar F-Type R', 'trim' => 'AWD Coupé, panoramic roof', 'year' => 2020, 'mileage' => 41800, 'fuel' => 'petrol', 'transmission' => 'automatic', 'power' => '423 kW (575 hp)', 'price' => 69900, 'regular' => 74900, 'badge' => 'Price drop', 'url' => 'mailto:sales@halden-automobile.example?subject=Jaguar%20F-Type'],
            ['file' => ['id' => $this->img( 'mustang' ), 'type' => 'file'], 'name' => 'Ford Mustang GT', 'trim' => '5.0 V8 Fastback', 'year' => 2019, 'mileage' => 52600, 'fuel' => 'petrol', 'transmission' => 'manual', 'power' => '331 kW (450 hp)', 'price' => 42900, 'status' => 'sold'],
            ['file' => ['id' => $this->img( 'bmw7' ), 'type' => 'file'], 'name' => 'BMW 740d xDrive', 'trim' => 'Executive Lounge, rear entertainment', 'year' => 2021, 'mileage' => 58900, 'fuel' => 'diesel', 'transmission' => 'automatic', 'power' => '250 kW (340 hp)', 'price' => 64900, 'rate' => 729, 'url' => 'mailto:sales@halden-automobile.example?subject=BMW%20740d'],
        ];
    }
}
