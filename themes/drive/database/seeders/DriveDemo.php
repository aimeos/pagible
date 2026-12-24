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
        'cars' => 'Browse the inspected used and nearly new cars at Halden Automobile in Munich: sports cars, SUVs, estates and electric cars with warranty and transparent prices.',
        'financing' => 'Car leasing, financing and trade-in at Halden Automobile in Munich: compare plans, example rates and get a fair offer for your current car.',
        'service' => 'Inspection, tyres, bodywork and EV service at the Halden Automobile workshop in Munich, with a free courtesy car and online booking.',
        'visit' => 'Visit the Halden Automobile showroom in Munich-Freimann: opening hours, directions and test drive booking.',
    ];

    /** Curated Unsplash photos used by the car dealer demo */
    protected const PHOTOS = [
        'amg' => ['photo-1553440569-bcc63803a83d', 'Mercedes-AMG GT', [
            'en' => 'Red Mercedes-AMG GT sports car on a forest road',
            'de' => 'Roter Mercedes-AMG GT Sportwagen auf einer Waldstraße',
        ], 'height' => 1055],
        'amgcity' => ['photo-1616788494672-ec7ca25fdda9', 'Mercedes-AMG GT in the city', [
            'en' => 'Silver Mercedes-AMG GT parked on a city street',
            'de' => 'Silberner Mercedes-AMG GT in einer Stadtstraße',
        ], 'height' => 2250],
        'bmw4' => ['photo-1502877338535-766e1452684a', 'BMW coupé', [
            'en' => 'Blue BMW coupé seen from the front quarter',
            'de' => 'Blaues BMW Coupé in Dreiviertelansicht von vorne',
        ], 'height' => 999],
        'bmw7' => ['photo-1601362840469-51e4d8d58785', 'BMW luxury saloon', [
            'en' => 'BMW luxury saloon with its large kidney grille',
            'de' => 'BMW Oberklasse-Limousine mit großer Niere',
        ], 'height' => 1000],
        'charging' => ['photo-1593941707882-a5bba14938c7', 'EV charging', [
            'en' => 'Charging cable plugged into an electric car',
            'de' => 'Ladekabel an einem Elektroauto',
        ], 'height' => 998],
        'dashboard' => ['photo-1610647752706-3bb12232b3ab', 'Cockpit', [
            'en' => 'Modern car cockpit with steering wheel and digital displays',
            'de' => 'Modernes Auto-Cockpit mit Lenkrad und digitalen Anzeigen',
        ], 'height' => 1200],
        'engine' => ['photo-1486262715619-67b85e0b08d3', 'Workshop', [
            'en' => 'Mechanic working under a car in the workshop',
            'de' => 'Mechaniker arbeitet in der Werkstatt unter einem Auto',
        ], 'height' => 844],
        'ftype' => ['photo-1507136566006-cfc505b114fc', 'Jaguar F-Type', [
            'en' => 'Jaguar F-Type sports car on the road',
            'de' => 'Jaguar F-Type Sportwagen auf der Straße',
        ], 'height' => 2068],
        'gle' => ['photo-1590362891991-f776e747a588', 'Mercedes-Benz SUV', [
            'en' => 'Mercedes-Benz SUV in a garage lit in red',
            'de' => 'Mercedes-Benz SUV in einer rot beleuchteten Garage',
        ], 'height' => 1001],
        'gt3' => ['photo-1614162692292-7ac56d7f7f1e', 'Porsche 911 GT3', [
            'en' => 'Porsche 911 GT3 with rear wing in a snowy landscape',
            'de' => 'Porsche 911 GT3 mit Heckflügel in einer Schneelandschaft',
        ], 'height' => 1000],
        'handshake' => ['photo-1521791136064-7986c2920216', 'Handshake', [
            'en' => 'Two people shaking hands across a desk',
            'de' => 'Zwei Personen geben sich über einen Tisch die Hand',
        ], 'height' => 1001],
        'headlight' => ['photo-1606577924006-27d39b132ae2', 'Headlight', [
            'en' => 'Close-up of a modern LED car headlight',
            'de' => 'Nahaufnahme eines modernen LED-Scheinwerfers',
        ], 'height' => 2247],
        'm4' => ['photo-1580273916550-e323be2ae537', 'BMW M4', [
            'en' => 'Grey BMW M4 coupé from the front',
            'de' => 'Grauer BMW M4 Coupé von vorne',
        ], 'height' => 1875],
        'm5' => ['photo-1555215695-3004980ad54e', 'BMW M5', [
            'en' => 'White BMW M5 saloon in front of a modern building',
            'de' => 'Weißer BMW M5 vor einem modernen Gebäude',
        ], 'height' => 1000],
        'mechanic' => ['photo-1619642751034-765dfdf7c58e', 'Mechanic', [
            'en' => 'Mechanic checking a car in a bright workshop',
            'de' => 'Mechaniker prüft ein Auto in einer hellen Werkstatt',
        ], 'height' => 1125],
        'model3' => ['photo-1560958089-b8a1929cea89', 'Tesla Model 3', [
            'en' => 'Red Tesla Model 3 on a road between hills',
            'de' => 'Roter Tesla Model 3 auf einer Straße zwischen Hügeln',
        ], 'height' => 1000],
        'models' => ['photo-1620891549027-942fdc95d3f5', 'Tesla Model S', [
            'en' => 'Tesla Model S parked at dusk',
            'de' => 'Tesla Model S in der Abenddämmerung',
        ], 'height' => 2250],
        'modely' => ['photo-1600661653561-629509216228', 'Tesla Model Y', [
            'en' => 'Tesla Model Y electric SUV',
            'de' => 'Tesla Model Y Elektro-SUV',
        ], 'height' => 1002],
        'mustang' => ['photo-1597404294360-feeeda04612e', 'Ford Mustang', [
            'en' => 'Red Ford Mustang muscle car',
            'de' => 'Roter Ford Mustang',
        ], 'height' => 1000],
        'night' => ['photo-1449965408869-eaa3f722e40d', 'Night drive', [
            'en' => 'Driver at the wheel on a city road at night',
            'de' => 'Fahrer am Steuer auf einer nächtlichen Stadtstraße',
        ], 'height' => 1000],
        'office' => ['photo-1600880292203-757bb62b4baf', 'Advice', [
            'en' => 'Team discussing an offer at a bright office table',
            'de' => 'Team bespricht ein Angebot an einem hellen Bürotisch',
        ], 'height' => 1000],
        'panamera' => ['photo-1503376780353-7e6692767b70', 'Porsche on the road', [
            'en' => 'Black Porsche driving fast on an open road',
            'de' => 'Schwarzer Porsche fährt schnell auf einer offenen Straße',
        ], 'height' => 1000],
        'polo' => ['photo-1541899481282-d53bffe3c35d', 'Volkswagen Polo', [
            'en' => 'Compact Volkswagen Polo parked on a street',
            'de' => 'Kompakter Volkswagen Polo am Straßenrand',
        ], 'height' => 1000],
        'q5' => ['photo-1517524008697-84bbe3c3fd98', 'Audi SUV', [
            'en' => 'Audi SUV driving on a snowy road',
            'de' => 'Audi SUV auf einer verschneiten Straße',
        ], 'height' => 1875],
        'rangerover' => ['photo-1563720223185-11003d516935', 'Range Rover Sport', [
            'en' => 'Range Rover Sport SUV on the road',
            'de' => 'Range Rover Sport SUV auf der Straße',
        ], 'height' => 1000],
        'rs6' => ['photo-1606664515524-ed2f786a0bd6', 'Audi RS 6 Avant', [
            'en' => 'Audi RS 6 Avant performance estate',
            'de' => 'Audi RS 6 Avant Performance-Kombi',
        ], 'height' => 2247],
        'spyder' => ['photo-1632245889029-e406faaa34cd', 'Porsche 718 Spyder', [
            'en' => 'Porsche 718 Spyder roadster',
            'de' => 'Porsche 718 Spyder Roadster',
        ], 'height' => 1875],
        'studio' => ['photo-1485291571150-772bcfc10da5', 'Showroom', [
            'en' => 'Mercedes-Benz in a dark showroom under spotlights',
            'de' => 'Mercedes-Benz in einem dunklen Showroom unter Spots',
        ], 'height' => 938],
        'xc60' => ['photo-1629897048514-3dd7414fe72a', 'Volvo XC60', [
            'en' => 'Volvo XC60 SUV parked outdoors',
            'de' => 'Volvo XC60 SUV im Freien',
        ], 'height' => 996],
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
     * Creates the cars page with the vehicle detail pages below the home page.
     *
     * @param PageView $home Home page
     * @param string $carsId Pre-assigned ID of the cars page
     * @return static Same object for fluent calls
     */
    protected function addCars( PageView $home, string $carsId ) : static
    {
        $cars = $this->page( [
            'id' => $carsId,
            'lang' => 'en',
            'name' => 'Cars',
            'title' => 'Used Cars & Nearly New Cars in Munich | Halden Automobile',
            'path' => 'cars',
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
            ['id' => 'stock', 'type' => 'drive::vehicles', 'group' => 'main', 'data' => [
                'subtitle' => 'In stock',
                'title' => 'Find your *next car*',
                'layout' => 'grid',
                'filters' => true,
                'parent-page' => ['value' => $carsId, 'label' => 'Cars'],
                'order' => '_lft',
                'limit' => 12,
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

        foreach( $this->vehicles() as $slug => $vehicle ) {
            $this->vehicle( $slug, $vehicle, $cars );
        }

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
            ['title' => 'Cars', 'text' => "- [Sports cars](/cars?body=coupe#stock)\n- [SUVs](/cars?body=suv#stock)\n- [Electric cars](/cars?fuel=electric#stock)"],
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
     * @param string $carsId Pre-assigned ID of the cars page
     * @return PageView Home page
     */
    protected function home( string $carsId ) : PageView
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
                    ['label' => 'Browse cars', 'url' => '/cars'],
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
                'parent-page' => ['value' => $carsId, 'label' => 'Cars'],
                'order' => '_lft',
                'limit' => 6,
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Everything for your car',
                'cards' => [
                    ['title' => 'Buy', 'text' => '64 inspected cars with warranty and full service history.', 'url' => '/cars', 'file' => ['id' => $this->img( 'amgcity' ), 'type' => 'file']],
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
        $carsId = ( new PageView() )->newUniqueId();
        $home = $this->home( $carsId );

        $this->addCars( $home, $carsId )
            ->addFinancing( $home )
            ->addService( $home )
            ->addVisit( $home );
    }


    /**
     * Creates a hidden vehicle detail page below the cars page.
     *
     * @param string $slug URL segment of the vehicle below the cars path
     * @param array<string, mixed> $vehicle Vehicle data incl. the photo keys in "photos"
     * @param PageView $cars Cars page
     * @return PageView Created vehicle page
     */
    protected function vehicle( string $slug, array $vehicle, PageView $cars ) : PageView
    {
        $name = $vehicle['make'] . ' ' . $vehicle['model'];
        $fileIds = array_map( fn( $key ) => $this->img( $key ), $vehicle['photos'] );
        $title = $name . ' ' . $vehicle['year'] . ' for sale in Munich | Halden Automobile';
        $description = $name . ' ' . $vehicle['trim'] . ', ' . $vehicle['year'] . ', '
            . number_format( $vehicle['mileage'] ) . ' km, ' . $vehicle['power'] . '. ' . $vehicle['text'];

        $data = array_diff_key( $vehicle, ['photos' => 1] ) + [
            'files' => array_map( fn( $id ) => ['id' => $id, 'type' => 'file'], $fileIds ),
            'currency' => 'EUR',
            'distance' => 'km',
        ];

        return $this->page( [
            'lang' => 'en',
            'name' => $name,
            'title' => $title,
            'path' => 'cars/' . $slug,
            'type' => 'vehicle',
            'status' => 2,
            'meta' => [
                'meta-tags' => Validation::entry( 'meta-tags', [
                    'description' => mb_strimwidth( $description, 0, 160, '…' ),
                    'keywords' => $name . ', used ' . $vehicle['make'] . ', car dealer Munich',
                ], 'meta' ),
                'social-media' => Validation::entry( 'social-media', [
                    'title' => $title,
                    'description' => mb_strimwidth( $description, 0, 160, '…' ),
                    'file' => ['id' => $fileIds[0], 'type' => 'file'],
                ], 'meta' ),
            ],
        ], [
            ['id' => Utils::uid(), 'type' => 'drive::vehicle', 'group' => 'main', 'data' => $data],
        ], $cars );
    }


    /**
     * Returns the vehicles in stock keyed by their URL segment.
     *
     * @return array<string, array<string, mixed>> Vehicle data incl. the photo keys in "photos"
     */
    protected function vehicles() : array
    {
        return [
            'mercedes-amg-gt-r' => [
                'photos' => ['amg', 'amgcity'], 'make' => 'Mercedes-AMG', 'model' => 'GT R', 'trim' => 'Green Hell Magno, carbon package', 'body' => 'coupe',
                'year' => 2020, 'mileage' => 18900, 'fuel' => 'petrol', 'transmission' => 'automatic', 'power' => '430 kW (585 hp)', 'color' => 'Green Hell Magno', 'owners' => 1,
                'price' => 149900, 'rate' => 1690, 'badge' => 'Just arrived', 'reference' => 'HA-24017',
                'text' => 'One owner, garaged in Munich and serviced at Mercedes-AMG only. The car has never seen a race track and comes with new Michelin Pilot Sport Cup 2 tyres.',
                'features' => "- AMG Track Pace and AMG Performance seats\n- Carbon-fibre exterior package\n- Burmester surround sound system\n- Rear-axle steering\n- Reversing camera and parking sensors",
                'values' => [['Engine', '4.0 V8 biturbo'], ['Drive', 'Rear-wheel drive'], ['0–100 km/h', '3.6 s'], ['Top speed', '318 km/h']],
                'consumption' => '12.4 l/100 km', 'emissions' => '284 g/km',
            ],
            'porsche-911-gt3' => [
                'photos' => ['gt3'], 'make' => 'Porsche', 'model' => '911 GT3', 'trim' => 'Clubsport package, lift system', 'body' => 'coupe',
                'year' => 2022, 'mileage' => 9800, 'fuel' => 'petrol', 'transmission' => 'automatic', 'power' => '375 kW (510 hp)', 'color' => 'Shark Blue', 'owners' => 1,
                'price' => 219900, 'reference' => 'HA-24021',
                'text' => 'A 992 GT3 with the Clubsport package and front axle lift. Porsche Approved warranty until 2026 and full Porsche Centre service history.',
                'features' => "- Clubsport package with roll cage\n- Front axle lift system\n- Full bucket seats in carbon\n- LED matrix headlights\n- Chrono package",
                'values' => [['Engine', '4.0 flat six'], ['Drive', 'Rear-wheel drive'], ['0–100 km/h', '3.4 s'], ['Top speed', '318 km/h']],
                'consumption' => '13.0 l/100 km', 'emissions' => '294 g/km',
            ],
            'bmw-m5-competition' => [
                'photos' => ['m5'], 'make' => 'BMW', 'model' => 'M5 Competition', 'trim' => 'M Driver\'s Package, Bowers & Wilkins', 'body' => 'saloon',
                'year' => 2021, 'mileage' => 36400, 'fuel' => 'petrol', 'transmission' => 'automatic', 'power' => '460 kW (625 hp)', 'color' => 'Marina Bay Blue', 'owners' => 2,
                'price' => 89900, 'regular' => 94500, 'rate' => 990, 'reference' => 'HA-23988',
                'text' => 'Four doors, five seats and 625 hp. This M5 Competition has the M Driver\'s Package and the Bowers & Wilkins diamond sound system.',
                'features' => "- M Driver's Package, 305 km/h\n- Bowers & Wilkins Diamond surround sound\n- Soft-close doors\n- Heated and ventilated seats\n- Driving Assistant Professional",
                'values' => [['Engine', '4.4 V8 biturbo'], ['Drive', 'All-wheel drive'], ['0–100 km/h', '3.3 s'], ['Top speed', '305 km/h']],
                'consumption' => '10.8 l/100 km', 'emissions' => '246 g/km',
            ],
            'bmw-430i-coupe' => [
                'photos' => ['bmw4'], 'make' => 'BMW', 'model' => '430i Coupé', 'trim' => 'M Sport, Portimao Blue', 'body' => 'coupe',
                'year' => 2023, 'mileage' => 11200, 'fuel' => 'petrol', 'transmission' => 'automatic', 'power' => '180 kW (245 hp)', 'color' => 'Portimao Blue metallic', 'owners' => 1,
                'price' => 48900, 'rate' => 549, 'reference' => 'HA-24009',
                'text' => 'Nearly new 4 Series Coupé in M Sport trim with the remaining BMW manufacturer warranty.',
                'features' => "- M Sport package\n- Live Cockpit Professional\n- Harman Kardon sound system\n- Comfort access\n- Parking Assistant",
                'values' => [['Engine', '2.0 four-cylinder turbo'], ['Drive', 'Rear-wheel drive'], ['0–100 km/h', '5.8 s']],
                'consumption' => '6.9 l/100 km', 'emissions' => '157 g/km',
            ],
            'porsche-718-spyder' => [
                'photos' => ['spyder'], 'make' => 'Porsche', 'model' => '718 Spyder', 'trim' => '4.0 six-cylinder, manual', 'body' => 'convertible',
                'year' => 2021, 'mileage' => 14700, 'fuel' => 'petrol', 'transmission' => 'manual', 'power' => '309 kW (420 hp)', 'color' => 'Racing Yellow', 'owners' => 1,
                'price' => 109900, 'status' => 'reserved', 'reference' => 'HA-24002',
                'text' => 'The naturally aspirated flat six with a six-speed manual gearbox. Reserved at the moment, ask us for similar cars.',
                'features' => "- Six-speed manual gearbox\n- Sports exhaust system\n- Sport Chrono package\n- Bose surround sound",
                'values' => [['Engine', '4.0 flat six'], ['Drive', 'Rear-wheel drive'], ['0–100 km/h', '4.4 s']],
                'consumption' => '11.1 l/100 km', 'emissions' => '252 g/km',
            ],
            'bmw-m4-competition' => [
                'photos' => ['m4'], 'make' => 'BMW', 'model' => 'M4 Competition', 'trim' => 'xDrive, carbon bucket seats', 'body' => 'coupe',
                'year' => 2022, 'mileage' => 22300, 'fuel' => 'petrol', 'transmission' => 'automatic', 'power' => '375 kW (510 hp)', 'color' => 'Isle of Man Green', 'owners' => 1,
                'price' => 84900, 'rate' => 949, 'reference' => 'HA-24013',
                'text' => 'M4 Competition with xDrive and M carbon bucket seats, serviced at BMW and with BMW Premium Selection warranty.',
                'features' => "- M carbon bucket seats\n- M xDrive all-wheel drive\n- Laser lights\n- Head-up display\n- Harman Kardon sound system",
                'values' => [['Engine', '3.0 six-cylinder biturbo'], ['Drive', 'All-wheel drive'], ['0–100 km/h', '3.5 s']],
                'consumption' => '10.0 l/100 km', 'emissions' => '227 g/km',
            ],
            'jaguar-f-type-r' => [
                'photos' => ['ftype'], 'make' => 'Jaguar', 'model' => 'F-Type R', 'trim' => 'AWD Coupé, panoramic roof', 'body' => 'coupe',
                'year' => 2020, 'mileage' => 41800, 'fuel' => 'petrol', 'transmission' => 'automatic', 'power' => '423 kW (575 hp)', 'color' => 'Firenze Red', 'owners' => 2,
                'price' => 69900, 'regular' => 74900, 'badge' => 'Price drop', 'reference' => 'HA-23941',
                'text' => 'The supercharged V8 with all-wheel drive and the switchable active exhaust. New brakes and tyres at the last service.',
                'features' => "- Panoramic glass roof\n- Active sports exhaust\n- Meridian sound system\n- Performance seats with memory",
                'values' => [['Engine', '5.0 V8 supercharged'], ['Drive', 'All-wheel drive'], ['0–100 km/h', '3.7 s']],
                'consumption' => '11.1 l/100 km', 'emissions' => '254 g/km',
            ],
            'ford-mustang-gt' => [
                'photos' => ['mustang'], 'make' => 'Ford', 'model' => 'Mustang GT', 'trim' => '5.0 V8 Fastback', 'body' => 'coupe',
                'year' => 2019, 'mileage' => 52600, 'fuel' => 'petrol', 'transmission' => 'manual', 'power' => '331 kW (450 hp)', 'color' => 'Kona Blue', 'owners' => 2,
                'price' => 42900, 'status' => 'sold', 'reference' => 'HA-23877',
                'text' => 'The Mustang GT with the V8 and the six-speed manual gearbox has found a new owner. Ask us and we search a similar car for you.',
                'features' => "- Six-speed manual gearbox\n- Active valve exhaust\n- Recaro seats\n- SYNC 3 navigation",
                'values' => [['Engine', '5.0 V8'], ['Drive', 'Rear-wheel drive']],
                'consumption' => '12.4 l/100 km', 'emissions' => '281 g/km',
            ],
            'bmw-740d-xdrive' => [
                'photos' => ['bmw7'], 'make' => 'BMW', 'model' => '740d xDrive', 'trim' => 'Executive Lounge, rear entertainment', 'body' => 'saloon',
                'year' => 2021, 'mileage' => 58900, 'fuel' => 'diesel', 'transmission' => 'automatic', 'power' => '250 kW (340 hp)', 'color' => 'Carbon Black metallic', 'owners' => 1,
                'price' => 64900, 'rate' => 729, 'reference' => 'HA-23965',
                'text' => 'Former company car with full BMW service history. The Executive Lounge rear seats turn every motorway trip into business class.',
                'features' => "- Executive Lounge rear seating\n- Rear-seat entertainment\n- Massage seats front and rear\n- Sky Lounge panoramic roof\n- Night Vision",
                'values' => [['Engine', '3.0 six-cylinder diesel'], ['Drive', 'All-wheel drive'], ['Seats', '4']],
                'consumption' => '6.4 l/100 km', 'emissions' => '168 g/km',
            ],
            'range-rover-sport' => [
                'photos' => ['rangerover'], 'make' => 'Land Rover', 'model' => 'Range Rover Sport', 'trim' => 'P440e Dynamic SE', 'body' => 'suv',
                'year' => 2023, 'mileage' => 21500, 'fuel' => 'plugin', 'transmission' => 'automatic', 'power' => '324 kW (440 hp)', 'color' => 'Santorini Black', 'owners' => 1,
                'price' => 92900, 'rate' => 1090, 'reference' => 'HA-24005',
                'text' => 'Plug-in hybrid with up to 113 km electric range, so you drive to the office without fuel and to the mountains without compromise.',
                'features' => "- Air suspension with terrain response\n- Meridian 3D surround sound\n- Pixel LED headlights\n- Towing hitch, electrically deployable\n- Heated steering wheel",
                'values' => [['Electric range', '113 km'], ['Drive', 'All-wheel drive'], ['Towing capacity', '2,500 kg']],
                'consumption' => '0.8 l/100 km + 23.2 kWh/100 km', 'emissions' => '18 g/km',
            ],
            'volvo-xc60' => [
                'photos' => ['xc60'], 'make' => 'Volvo', 'model' => 'XC60', 'trim' => 'B5 AWD Plus Dark', 'body' => 'suv',
                'year' => 2022, 'mileage' => 38900, 'fuel' => 'hybrid', 'transmission' => 'automatic', 'power' => '184 kW (250 hp)', 'color' => 'Denim Blue', 'owners' => 1,
                'price' => 46900, 'rate' => 519, 'reference' => 'HA-23990',
                'text' => 'Mild hybrid family SUV with all-wheel drive, Google built-in and the full Volvo safety package.',
                'features' => "- Pilot Assist\n- Google built-in with navigation\n- Harman Kardon sound system\n- 360° camera\n- Towing hitch",
                'values' => [['Drive', 'All-wheel drive'], ['Seats', '5'], ['Boot capacity', '483 l']],
                'consumption' => '7.8 l/100 km', 'emissions' => '178 g/km',
            ],
            'mercedes-benz-gle-450' => [
                'photos' => ['gle'], 'make' => 'Mercedes-Benz', 'model' => 'GLE 450', 'trim' => '4MATIC AMG Line', 'body' => 'suv',
                'year' => 2021, 'mileage' => 54200, 'fuel' => 'hybrid', 'transmission' => 'automatic', 'power' => '270 kW (367 hp)', 'color' => 'Obsidian Black', 'owners' => 1,
                'price' => 61900, 'status' => 'reserved', 'reference' => 'HA-23959',
                'text' => 'Six-cylinder GLE with EQ Boost and AMG Line, reserved for a customer at the moment.',
                'features' => "- AIRMATIC air suspension\n- MBUX with augmented reality navigation\n- Burmester surround sound\n- Panoramic sunroof",
                'values' => [['Drive', 'All-wheel drive'], ['Seats', '5'], ['Towing capacity', '3,500 kg']],
                'consumption' => '9.4 l/100 km', 'emissions' => '214 g/km',
            ],
            'audi-q5' => [
                'photos' => ['q5'], 'make' => 'Audi', 'model' => 'Q5', 'trim' => '40 TDI quattro S line', 'body' => 'suv',
                'year' => 2021, 'mileage' => 61300, 'fuel' => 'diesel', 'transmission' => 'automatic', 'power' => '150 kW (204 hp)', 'color' => 'Navarra Blue', 'owners' => 1,
                'price' => 38900, 'regular' => 41500, 'rate' => 429, 'badge' => 'Price drop', 'reference' => 'HA-23921',
                'text' => 'Economical quattro diesel with S line package, ideal for long distances and winter trips to the Alps.',
                'features' => "- S line exterior and interior\n- Virtual cockpit plus\n- Matrix LED headlights\n- Towing hitch\n- Heated seats front",
                'values' => [['Drive', 'All-wheel drive'], ['Seats', '5'], ['Towing capacity', '2,400 kg']],
                'consumption' => '6.1 l/100 km', 'emissions' => '160 g/km',
            ],
            'audi-rs-6-avant' => [
                'photos' => ['rs6'], 'make' => 'Audi', 'model' => 'RS 6 Avant', 'trim' => 'performance, ceramic brakes', 'body' => 'estate',
                'year' => 2023, 'mileage' => 12400, 'fuel' => 'petrol', 'transmission' => 'automatic', 'power' => '463 kW (630 hp)', 'color' => 'Nardo Grey', 'owners' => 1,
                'price' => 139900, 'reference' => 'HA-24019',
                'text' => 'The fastest way to take the family and the dog on holiday. RS 6 performance with ceramic brakes and the 305 km/h top speed.',
                'features' => "- RS ceramic brakes\n- Dynamic package plus\n- Bang & Olufsen 3D sound\n- RS sport seats with massage\n- Panoramic glass roof",
                'values' => [['Engine', '4.0 V8 biturbo'], ['Drive', 'All-wheel drive'], ['0–100 km/h', '3.4 s'], ['Boot capacity', '565 l']],
                'consumption' => '12.2 l/100 km', 'emissions' => '277 g/km',
            ],
            'volkswagen-polo' => [
                'photos' => ['polo'], 'make' => 'Volkswagen', 'model' => 'Polo', 'trim' => '1.0 TSI Life', 'body' => 'hatchback',
                'year' => 2022, 'mileage' => 24800, 'fuel' => 'petrol', 'transmission' => 'manual', 'power' => '70 kW (95 hp)', 'color' => 'Reflex Silver', 'owners' => 1,
                'price' => 17490, 'rate' => 189, 'badge' => 'First car', 'reference' => 'HA-23997',
                'text' => 'Reliable first car with low running costs, App-Connect and assistance systems that make the driving test feel easy.',
                'features' => "- App-Connect for Apple CarPlay and Android Auto\n- Front Assist with emergency braking\n- Lane Assist\n- Air conditioning",
                'values' => [['Engine', '1.0 three-cylinder turbo'], ['Drive', 'Front-wheel drive'], ['Seats', '5']],
                'consumption' => '5.4 l/100 km', 'emissions' => '123 g/km',
            ],
            'tesla-model-s' => [
                'photos' => ['models', 'charging'], 'make' => 'Tesla', 'model' => 'Model S', 'trim' => 'Plaid, 96% battery health', 'body' => 'saloon',
                'year' => 2022, 'mileage' => 33600, 'fuel' => 'electric', 'transmission' => 'automatic', 'power' => '750 kW (1,020 hp)', 'color' => 'Pearl White', 'owners' => 1,
                'price' => 79900, 'rate' => 899, 'reference' => 'HA-23982',
                'text' => 'Tri-motor Model S Plaid with a certified battery health of 96%. Free Supercharging was transferred with the car.',
                'features' => "- Yoke and round steering wheel\n- Full self-driving capability\n- 22-speaker premium audio\n- Rear-seat display",
                'values' => [['Range (WLTP)', '600 km'], ['Battery health', '96%'], ['Drive', 'All-wheel drive'], ['0–100 km/h', '2.1 s']],
                'consumption' => '18.7 kWh/100 km', 'emissions' => '0 g/km',
            ],
            'tesla-model-y' => [
                'photos' => ['modely'], 'make' => 'Tesla', 'model' => 'Model Y', 'trim' => 'Long Range AWD, tow bar', 'body' => 'suv',
                'year' => 2023, 'mileage' => 18200, 'fuel' => 'electric', 'transmission' => 'automatic', 'power' => '378 kW (514 hp)', 'color' => 'Midnight Silver', 'owners' => 1,
                'price' => 39900, 'regular' => 42900, 'rate' => 459, 'badge' => 'Price drop', 'reference' => 'HA-24011',
                'text' => 'Long Range Model Y with tow bar and a battery health certificate. The remaining battery warranty runs until 2031.',
                'features' => "- Tow bar, 1,600 kg\n- Enhanced Autopilot\n- Heated seats front and rear\n- Glass roof",
                'values' => [['Range (WLTP)', '533 km'], ['Battery health', '98%'], ['Drive', 'All-wheel drive'], ['Boot capacity', '854 l']],
                'consumption' => '16.9 kWh/100 km', 'emissions' => '0 g/km',
            ],
            'tesla-model-3' => [
                'photos' => ['model3'], 'make' => 'Tesla', 'model' => 'Model 3', 'trim' => 'Performance, red multi-coat', 'body' => 'saloon',
                'year' => 2021, 'mileage' => 47100, 'fuel' => 'electric', 'transmission' => 'automatic', 'power' => '377 kW (513 hp)', 'color' => 'Red Multi-Coat', 'owners' => 1,
                'price' => 31900, 'status' => 'sold', 'reference' => 'HA-23902',
                'text' => 'This Model 3 Performance has been sold. We regularly get electric cars from leasing returns, ask us for the next one.',
                'features' => "- Performance brakes and 20-inch wheels\n- Autopilot\n- Premium audio\n- Heated seats",
                'values' => [['Range (WLTP)', '547 km'], ['Drive', 'All-wheel drive'], ['0–100 km/h', '3.3 s']],
                'consumption' => '16.1 kWh/100 km', 'emissions' => '0 g/km',
            ],
        ];
    }
}
