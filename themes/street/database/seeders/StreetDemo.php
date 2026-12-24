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
 * Street theme demo for the fictional Brasa taco truck and event catering in Cologne.
 */
class StreetDemo extends AbstractDemo
{
    /** @var array<string, string> Meta descriptions keyed by page path */
    protected const DESCRIPTIONS = [
        'menu' => 'Charcoal-grilled tacos, loaded nachos, skewers and agua fresca from the Brasa truck in Cologne, with vegan options and allergen notes for every dish.',
        'catering' => 'Book the Brasa taco truck or a live grill station for weddings, company parties and festivals in Cologne, Bonn and Düsseldorf. Packages from 80 guests.',
        'stops' => 'Weekly lunch stops and upcoming markets, brewery nights and festivals where the Brasa taco truck parks in Cologne, updated every Monday morning.',
    ];

    /** Curated Unsplash photos used by the food truck demo */
    protected const PHOTOS = [
        'board' => ['photo-1760322328049-91bb196d41d9', 'Taco board', [
            'en' => 'Four blue corn tacos with grilled meat, radish and pickled chili on a wooden board',
            'de' => 'Vier Tacos aus blauem Mais mit gegrilltem Fleisch, Radieschen und eingelegter Chili auf einem Holzbrett',
        ], 'height' => 844],
        'canapes' => ['photo-1763376360111-3597e5877517', 'Finger food service', [
            'en' => 'Hands arranging small plates of finger food on a dark serving counter',
            'de' => 'Hände richten kleine Teller mit Fingerfood auf einer dunklen Ausgabetheke an',
        ], 'height' => 1001],
        'cook' => ['photo-1784717520641-5eec149f2c0e', 'Cook at the truck', [
            'en' => 'Cook in a cap preparing food at the open hatch of a food truck',
            'de' => 'Koch mit Kappe bereitet Essen an der offenen Klappe eines Foodtrucks zu',
        ], 'height' => 1074],
        'crowd' => ['photo-1786296701425-2b4a3775cf89', 'Evening food truck event', [
            'en' => 'Crowd gathered on a lawn at an evening food truck event with a white tent',
            'de' => 'Menschenmenge auf einer Wiese bei einem abendlichen Foodtruck-Event mit weißem Zelt',
        ], 'height' => 1001],
        'lights' => ['photo-1574482211311-45a2169db57c', 'Party under string lights', [
            'en' => 'Long tables under trees hung with string lights at an outdoor evening party',
            'de' => 'Lange Tische unter Bäumen mit Lichterketten bei einer abendlichen Feier im Freien',
        ], 'height' => 996],
        'nachos' => ['photo-1556403806-90f55c9db1e1', 'Loaded nachos', [
            'en' => 'Loaded nachos with lime, sour cream and fresh salsa in a paper tray',
            'de' => 'Beladene Nachos mit Limette, Sauerrahm und frischer Salsa in einer Papierschale',
        ], 'height' => 1000],
        'park' => ['photo-1765850259234-9f93380dc29d', 'Truck in the park', [
            'en' => 'Vintage food truck with folding chairs and outdoor seating under shady trees',
            'de' => 'Alter Foodtruck mit Klappstühlen und Sitzplätzen im Schatten von Bäumen',
        ], 'height' => 1000],
        'plate' => ['photo-1683062332605-4e1209d75346', 'Tacos and a cold beer', [
            'en' => 'Three tacos on a plate with salsa and a glass of beer on a wooden table',
            'de' => 'Drei Tacos auf einem Teller mit Salsa und einem Glas Bier auf einem Holztisch',
        ], 'height' => 930],
        'skewers' => ['photo-1603088549155-6ae9395b928f', 'Charcoal skewers', [
            'en' => 'Meat skewers sizzling over glowing charcoal on a street grill',
            'de' => 'Fleischspieße brutzeln über glühender Holzkohle auf einem Straßengrill',
        ], 'height' => 1000],
        'tacos' => ['photo-1599974579688-8dbdd335c77f', 'Beef tacos', [
            'en' => 'Row of beef tacos topped with chopped white onion and fresh cilantro',
            'de' => 'Reihe von Rindfleisch-Tacos mit gehackter weißer Zwiebel und frischem Koriander',
        ], 'height' => 974],
        'truck' => ['photo-1763314789319-9f5775de1bed', 'Brasa truck', [
            'en' => 'Yellow food truck with an open serving hatch and menu boards parked on a sunny street',
            'de' => 'Gelber Foodtruck mit offener Ausgabeklappe und Menütafeln auf einer sonnigen Straße',
        ], 'height' => 2250],
    ];

    private string $element;
    private string $logoFile;


    /**
     * Creates the catering page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addCatering( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Catering',
            'title' => 'Food Truck & Grill Catering in Cologne | Brasa',
            'path' => 'catering',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Your party, our charcoal',
                'subtitle' => 'Live catering',
                'text' => 'We park the truck or set up a grill station at your wedding, summer party or festival and cook every taco while your guests watch. No chafing dishes, no lukewarm trays.',
                'buttons' => [
                    ['label' => 'Ask for a date', 'url' => '#catering-request'],
                    ['label' => 'Compare packages', 'url' => '#packages'],
                ],
                'files' => [['id' => $this->img( 'lights' ), 'type' => 'file']],
            ]],
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'From first message to last taco',
                'items' => [
                    ['label' => 'Day 1', 'title' => 'You send the basics', 'text' => 'Date, place, rough guest count. We answer within one working day and tell you if the truck is still free.'],
                    ['label' => 'Week 1', 'title' => 'Tasting at the truck', 'text' => 'Come to one of our stops, eat on the house and pick four fillings for your menu.'],
                    ['label' => '2 weeks before', 'title' => 'Site check', 'text' => 'We confirm access, parking space, power and the serving times with you or your venue.'],
                    ['label' => 'Event day', 'title' => 'Hatch up', 'text' => 'We arrive two hours early, light the charcoal and serve until the last guest is full. Clean-up included.'],
                ],
            ]],
            ['id' => 'packages', 'type' => 'pricing', 'group' => 'main', 'data' => [
                'title' => 'Catering packages',
                'text' => 'Prices per event in the Cologne area, plus VAT. Travel to Bonn or Düsseldorf is €90.',
                'items' => [
                    [
                        'name' => 'Street Party',
                        'prices' => [['id' => 'party', 'amount' => 1450, 'label' => 'from €1,450']],
                        'text' => 'The truck, three hours of service.',
                        'features' => "- Up to 80 guests\n- Three taco fillings\n- Nachos and salsas\n- Agua fresca",
                        'file' => ['id' => $this->img( 'park' ), 'type' => 'file'],
                        'url' => '#catering-request',
                        'button' => 'Ask for this package',
                    ],
                    [
                        'name' => 'Wedding Night',
                        'prices' => [['id' => 'wedding', 'amount' => 2900, 'label' => 'from €2,900']],
                        'text' => 'Truck plus grill station, five hours.',
                        'features' => "- Up to 150 guests\n- Four taco fillings\n- Skewers from the grill\n- Late-night snack round",
                        'file' => ['id' => $this->img( 'lights' ), 'type' => 'file'],
                        'url' => '#catering-request',
                        'button' => 'Ask for this package',
                        'highlight' => true,
                        'badge' => 'Most booked',
                    ],
                    [
                        'name' => 'Festival',
                        'prices' => [['id' => 'festival', 'amount' => 0, 'label' => 'on request']],
                        'text' => 'Sold to your visitors, or prepaid.',
                        'features' => "- 300 guests and more\n- Second serving hatch\n- Own power and water\n- Card payment on board",
                        'file' => ['id' => $this->img( 'crowd' ), 'type' => 'file'],
                        'url' => '#catering-request',
                        'button' => 'Ask for this package',
                    ],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'canapes' ), 'type' => 'file'],
                'position' => 'grid-start',
                'ratio' => '1-1',
                'text' => "## Without the truck, too\n\nSome venues have no access for a 7-meter vehicle. Then we bring the grill station: two charcoal grills, a prep counter and the same team.\n\n- Fits courtyards, rooftops and lofts\n- Finger food rounds for receptions\n- Vegan menu at no extra cost",
            ]],
            ['id' => 'catering-request', 'type' => 'contact', 'group' => 'main', 'data' => [
                'title' => 'Check your date',
                'description' => 'Tell us about your event. You get an answer and a first offer within one working day.',
                'inputs' => [
                    ['field' => 'name', 'required' => true, 'input' => 'text'],
                    ['field' => 'email', 'required' => true, 'input' => 'text'],
                    ['field' => 'telephone', 'required' => false, 'input' => 'text'],
                    ['field' => 'Type of event', 'required' => true, 'input' => 'select', 'options' => "Wedding\nCompany party\nPrivate party\nFestival or market\nOther"],
                    ['field' => 'Date', 'required' => true, 'input' => 'text'],
                    ['field' => 'Number of guests', 'required' => true, 'input' => 'text'],
                    ['field' => 'Location', 'required' => true, 'input' => 'text'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the menu page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addMenu( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Menu',
            'title' => 'Brasa Menu | Tacos, Nachos & Skewers',
            'path' => 'menu',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Short menu, hot grill',
                'subtitle' => 'Menu',
                'text' => 'Corn tortillas pressed on board, fillings cooked over charcoal and salsas made each morning. Everything fits in one hand.',
                'buttons' => [
                    ['label' => 'Find the truck', 'url' => '/stops'],
                    ['label' => 'Book us', 'url' => '/catering'],
                ],
                'files' => [['id' => $this->img( 'board' ), 'type' => 'file']],
            ]],
            ['id' => 'tacos', 'type' => 'pricing', 'group' => 'main', 'data' => [
                'title' => 'Tacos',
                'text' => 'Three tacos per portion. Mix two fillings for €1 extra.',
                'items' => $this->tacos(),
            ]],
            ['id' => Utils::uid(), 'type' => 'table', 'group' => 'main', 'data' => [
                'title' => 'On the side',
                'header' => 'row',
                'table' => [
                    ['Dish', 'What is in it', 'Price'],
                    ['Loaded nachos', 'Black beans, pickled jalapeño, lime crema, salsa roja', '€7'],
                    ['Elote', 'Grilled corn, chipotle mayo, cotija, chili salt', '€5'],
                    ['Skewer', 'Chicken thigh or halloumi with salsa verde', '€6'],
                    ['Guacamole & chips', 'Avocado, lime, coriander, corn chips', '€6'],
                    ['Agua fresca', 'Hibiscus or watermelon, 0.4 l', '€4'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Truck favorites',
                'cards' => [
                    ['title' => 'Loaded nachos · €7', 'text' => 'The tray that every table shares, even when nobody planned to.', 'file' => ['id' => $this->img( 'nachos' ), 'type' => 'file']],
                    ['title' => 'Charcoal skewers · €6', 'text' => 'Chicken thigh or halloumi, brushed with salsa verde right off the grill.', 'file' => ['id' => $this->img( 'skewers' ), 'type' => 'file']],
                    ['title' => 'Taco & beer · €14', 'text' => 'Any portion of tacos with a local Kölsch at brewery nights and markets.', 'file' => ['id' => $this->img( 'plate' ), 'type' => 'file']],
                ],
            ]],
            ['id' => 'allergens', 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Allergens and diets',
                'items' => [
                    ['title' => 'What is vegan on the menu?', 'text' => 'The Coliflor tacos, the elote without cheese and crema, guacamole and both aguas frescas. Ask at the hatch and we leave off the dairy.'],
                    ['title' => 'Are the tortillas gluten-free?', 'text' => 'Yes, they are made from pure corn masa. The truck kitchen is small and also handles wheat, so we cannot guarantee a coeliac-safe meal.'],
                    ['title' => 'How spicy are the salsas?', 'text' => 'Salsa verde is mild, salsa roja is medium. The habanero salsa stays in a squeeze bottle at the hatch for those who want it.'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the truck stops page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addStops( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Find us',
            'title' => 'Where the Brasa Truck Parks This Week | Cologne',
            'path' => 'stops',
            'type' => 'page',
            'status' => 1,
            'cache' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'street::stops', 'group' => 'main', 'data' => [
                'title' => 'Where to find the truck',
                'text' => 'Weekly lunch spots plus markets and events. We update the plan every Monday morning and mark cancelled stops here first.',
                'items' => $this->stops( true ),
            ]],
            ['id' => Utils::uid(), 'type' => 'map', 'group' => 'main', 'data' => [
                'title' => 'Home base',
                'text' => "**Commissary kitchen**\nHeliosstraße 6a · 50825 Cologne-Ehrenfeld\nPick-up for pre-orders, Tuesday to Friday from 10:00.\n\n**Call**\n+49 221 555 02 47",
                'location' => [
                    'latitude' => 50.950810,
                    'longitude' => 6.917450,
                    'zoom' => 16,
                ],
                'button' => 'Open in OpenStreetMap',
            ]],
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'Want the truck at your place?',
                'text' => 'Office courtyards, birthdays, street parties: if there is room for the truck, we come.',
                'buttons' => [
                    ['label' => 'Book the truck', 'url' => '/catering#catering-request'],
                    ['label' => 'See packages', 'url' => '/catering#packages'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the shared Brasa footer and returns its ID.
     *
     * @return string Element ID
     */
    protected function element() : string
    {
        return $this->element ??= $this->saveElement( 'cards', 'Brasa footer', ['title' => 'Hungry yet?', 'cards' => [
            ['title' => 'Brasa', 'text' => 'Charcoal tacos from a yellow truck. On Cologne streets since 2019, at weddings and festivals all over the Rhineland.'],
            ['title' => 'Eat', 'text' => "- [Menu](/menu)\n- [Allergens and diets](/menu#allergens)\n- [This week's stops](/stops)"],
            ['title' => 'Book', 'text' => "- [Catering packages](/catering#packages)\n- [Check your date](/catering#catering-request)\n- +49 221 555 02 47"],
            ['title' => 'Kitchen', 'text' => "Heliosstraße 6a\n50825 Cologne · Ehrenfeld\n\nhola@brasa-truck.example"],
        ]] );
    }


    /**
     * Returns the ID of the primary food truck image.
     *
     * @return string File ID
     */
    protected function file() : string
    {
        return $this->img( 'tacos' );
    }


    /**
     * Creates the Brasa home page and returns it.
     *
     * @return PageView Home page
     */
    protected function home() : PageView
    {
        $elementId = $this->element();
        $fileId = $this->file();
        $logoId = $this->logoFile();

        $config = [
            'website' => Validation::entry( 'website', ['title' => 'Brasa Taco Truck'], 'config' ),
        ] + $this->logos( $logoId ) + [
            'street::truck' => [
                'type' => 'street::truck',
                'files' => [],
                'data' => [
                    'name' => 'Brasa Taco Truck',
                    'cuisine' => 'Mexican, Tacos, Street food',
                    'telephone' => '+49 221 555 02 47',
                    'email' => 'hola@brasa-truck.example',
                    'locality' => 'Cologne',
                    'country' => 'DE',
                    'area' => 'Cologne, Bonn, Düsseldorf, Leverkusen',
                    'menu' => '/menu',
                    'price-range' => '€',
                ],
            ],
        ];

        $content = [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Tacos off the charcoal',
                'subtitle' => 'Cologne street food',
                'text' => 'A yellow truck, a charcoal grill and corn tortillas pressed to order. Find us at lunch around town or book us for your party.',
                'buttons' => [
                    ['label' => "This week's stops", 'url' => '/stops'],
                    ['label' => 'Book the truck', 'url' => '/catering'],
                ],
                'files' => [['id' => $this->img( 'truck' ), 'type' => 'file']],
            ]],
            ['id' => Utils::uid(), 'type' => 'street::stops', 'group' => 'main', 'data' => [
                'title' => 'Next stops',
                'items' => $this->stops( false ),
            ]],
            ['id' => Utils::uid(), 'type' => 'pricing', 'group' => 'main', 'data' => [
                'title' => 'Three tacos, one hand',
                'text' => 'Every portion comes with salsa verde, pickled onion and lime. All tortillas are corn.',
                'items' => $this->tacos(),
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'cook' ), 'type' => 'file'],
                'position' => 'grid-end',
                'ratio' => '1-1',
                'text' => "## Cooked in the hatch, not reheated\n\nLena and Tomás started Brasa with a second-hand bread van and a grill they welded themselves. The van is gone, the grill is still on board.\n\nMeat and vegetables marinate overnight in our Ehrenfeld kitchen. At the stop, everything goes over charcoal only when you order.\n\n- Beef and chicken from farms in the Eifel\n- Masa from heirloom corn, pressed fresh\n- Compostable trays, no plastic cutlery",
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Three ways to eat with us',
                'cards' => [
                    ['title' => 'Lunch on the street', 'text' => 'Weekly stops at Mediapark, Rheinauhafen and the Ehrenfeld market. Queue moves fast, we take cards.', 'url' => '/stops', 'file' => ['id' => $this->img( 'park' ), 'type' => 'file']],
                    ['title' => 'Truck at your party', 'text' => 'Weddings, birthdays and company summer parties from 80 guests. We bring power, water and the grill.', 'url' => '/catering', 'file' => ['id' => $this->img( 'lights' ), 'type' => 'file']],
                    ['title' => 'Festivals & markets', 'text' => 'Two hatches, card terminals and a crew that serves 300 portions an hour when the line gets long.', 'url' => '/catering#packages', 'file' => ['id' => $this->img( 'crowd' ), 'type' => 'file']],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'testimonial', 'group' => 'main', 'data' => [
                'title' => 'Overheard in the queue',
                'items' => [
                    ['name' => 'Jana P.', 'role' => 'Wedding in Bergisch Gladbach', 'text' => 'At midnight the truck opened again for a snack round. Our guests still talk about those tacos more than about the cake.'],
                    ['name' => 'Murat O.', 'role' => 'Mediapark regular', 'text' => 'Every Tuesday, al pastor with extra pineapple. Lena has my order ready before I reach the hatch.'],
                    ['name' => 'Sophie R.', 'role' => 'Event lead, Rheinpark Festival', 'text' => 'Three days, 4,000 portions, no breakdown and no complaint. They are on the list for next year.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Good to know',
                'items' => [
                    ['title' => 'Can I pay by card?', 'text' => 'Yes, card and phone payments at every stop. Cash works too.'],
                    ['title' => 'How far ahead should we book catering?', 'text' => 'For summer weekends, three to six months. Weekdays and winter dates are often free with two weeks notice.'],
                    ['title' => 'What does the truck need on site?', 'text' => 'A flat space of 9 × 4 meters and access for a vehicle of 3.2 meters height. Power and water are on board.'],
                    ['title' => 'Do you have vegan tacos?', 'text' => 'Always. The Coliflor tacos are vegan, and the whole catering menu can be cooked plant-based.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'reference', 'refid' => $elementId, 'group' => 'footer'],
        ];

        $meta = [
            'meta-tags' => Validation::entry( 'meta-tags', [
                'description' => 'Brasa is a charcoal taco truck in Cologne. Find our weekly lunch stops or book the truck and grill station for weddings, parties and festivals.',
                'keywords' => 'Brasa, taco truck Cologne, food truck Köln, street food, food truck catering, wedding catering, festival catering, vegan tacos',
            ], 'meta' ),
            'social-media' => Validation::entry( 'social-media', [
                'title' => 'Brasa Taco Truck | Cologne Street Food & Catering',
                'description' => 'Charcoal tacos from a yellow truck. Weekly stops in Cologne and live catering for weddings, parties and festivals.',
                'file' => ['id' => $fileId, 'type' => 'file'],
            ], 'meta' ),
        ];

        $node = new Page( ['source' => 'en'] );
        $node->save();

        $page = $node->variants()->create( [
            'lang' => 'en',
            'name' => 'Home',
            'title' => 'Brasa Taco Truck | Street Food & Catering in Cologne',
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
            'title' => 'Brasa Taco Truck | Street Food & Catering in Cologne',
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
     * Creates the Brasa SVG logo and returns its file ID.
     *
     * @return string File ID
     */
    protected function logoFile() : string
    {
        if( !isset( $this->logoFile ) )
        {
            $svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 360 92" role="img" aria-labelledby="title desc">
  <title id="title">Brasa logo</title>
  <desc id="desc">Brasa wordmark beside a small truck with a flame on its roof</desc>
  <g fill="none" fill-rule="evenodd">
    <path d="M10 34h52l14 14v20H10Z" fill="#FFB81C" stroke="#1C1410" stroke-width="4" stroke-linejoin="round"/>
    <path d="M18 42h26v12H18Z" fill="#1C1410"/>
    <circle cx="24" cy="70" r="8" fill="#1C1410"/>
    <circle cx="60" cy="70" r="8" fill="#1C1410"/>
    <path d="M36 30c-8-6-2-14 2-20 1 6 8 7 7 14-1 4-5 7-9 6Z" fill="#C8281A"/>
    <text x="92" y="66" fill="#C8281A" font-family="Impact, Haettenschweiler, Arial Narrow Bold, sans-serif" font-size="56" font-weight="900" letter-spacing="4">BRASA</text>
  </g>
</svg>
SVG;

            $this->logoFile = $this->svgFile(
                $svg,
                'brasa-logo.svg',
                'Brasa logo',
                'Brasa wordmark beside a small truck with a flame on its roof',
            );
        }

        return $this->logoFile;
    }


    /**
     * Creates a Street demo page below the given parent and returns it.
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

        return $this->savePage( $data, $content, $parent, $elementId, $fileId, $footer, 'Brasa, taco truck, food truck Cologne, street food, catering, tacos, events' );
    }


    /**
     * Builds the Street food truck demo page tree.
     */
    protected function pages() : void
    {
        $home = $this->home();

        $this->addMenu( $home )
            ->addStops( $home )
            ->addCatering( $home );
    }


    /**
     * Returns the truck stops, weekly ones first and dated ones relative to today.
     *
     * @param bool $all TRUE for all stops, FALSE for the next few only
     * @return array<int, array<string, mixed>> Stop items
     */
    protected function stops( bool $all ) : array
    {
        $osm = fn( string $query ) => 'https://www.openstreetmap.org/search?query=' . rawurlencode( $query );

        $stops = [
            [
                'place' => 'Ehrenfeld Street Market',
                'address' => 'Heliosstraße 6a, 50825 Cologne',
                'date' => now()->toDateString(),
                'opens' => '11:00',
                'closes' => '20:00',
                'note' => 'Al pastor special with grilled pineapple',
                'url' => $osm( 'Heliosstraße 6a, Köln' ),
            ],
            [
                'place' => 'Mediapark',
                'address' => 'Im Mediapark 5, 50670 Cologne',
                'day' => 'Tuesday',
                'opens' => '11:30',
                'closes' => '14:30',
                'url' => $osm( 'Im Mediapark 5, Köln' ),
            ],
            [
                'place' => 'Rheinauhafen',
                'address' => 'Agrippinawerft 30, 50678 Cologne',
                'day' => 'Thursday',
                'opens' => '11:30',
                'closes' => '14:30',
                'url' => $osm( 'Agrippinawerft 30, Köln' ),
            ],
            [
                'place' => 'Brewery Night at Braustelle',
                'address' => 'Christianstraße 2, 50825 Cologne',
                'date' => now()->addDays( 3 )->toDateString(),
                'opens' => '18:00',
                'closes' => '23:00',
                'note' => 'Taco & Kölsch for €14',
                'url' => $osm( 'Christianstraße 2, Köln' ),
                'cancelled' => true,
            ],
            [
                'place' => 'Rheinpark Food Festival',
                'address' => 'Auenweg 17, 50679 Cologne',
                'date' => now()->addDays( 9 )->toDateString(),
                'opens' => '12:00',
                'closes' => '22:00',
                'note' => 'Both hatches open, card payment only',
                'url' => $osm( 'Rheinpark, Köln' ),
            ],
            [
                'place' => 'Night Market Belgisches Viertel',
                'address' => 'Brüsseler Platz, 50672 Cologne',
                'date' => now()->addDays( 16 )->toDateString(),
                'opens' => '17:00',
                'closes' => '23:00',
                'url' => $osm( 'Brüsseler Platz, Köln' ),
            ],
        ];

        return $all ? $stops : array_slice( $stops, 0, 3 );
    }


    /**
     * Returns the three taco portions.
     *
     * @return array<int, array<string, mixed>> Pricing items
     */
    protected function tacos() : array
    {
        return [
            [
                'name' => 'Carne Asada',
                'prices' => [['id' => 'asada', 'amount' => 11, 'label' => '€11']],
                'text' => 'Flank steak from the charcoal, sliced at the hatch.',
                'features' => "- Eifel beef\n- Salsa roja\n- White onion, coriander\n- Lime",
                'file' => ['id' => $this->img( 'tacos' ), 'type' => 'file'],
                'url' => '/menu#tacos',
                'button' => 'See the menu',
            ],
            [
                'name' => 'Al Pastor',
                'prices' => [['id' => 'pastor', 'amount' => 10, 'label' => '€10']],
                'text' => 'Achiote pork with grilled pineapple. Our best seller.',
                'features' => "- Pork shoulder\n- Grilled pineapple\n- Salsa verde\n- Pickled onion",
                'file' => ['id' => $this->img( 'plate' ), 'type' => 'file'],
                'url' => '/menu#tacos',
                'button' => 'See the menu',
                'highlight' => true,
                'badge' => 'Best seller',
            ],
            [
                'name' => 'Coliflor',
                'prices' => [['id' => 'coliflor', 'amount' => 9, 'label' => '€9']],
                'text' => 'Charred cauliflower with pumpkin seed salsa.',
                'features' => "- Charred cauliflower\n- Pumpkin seed salsa\n- Radish, chili\n- Lime crema on request",
                'file' => ['id' => $this->img( 'board' ), 'type' => 'file'],
                'url' => '/menu#tacos',
                'button' => 'See the menu',
                'badge' => 'Vegan',
            ],
        ];
    }
}
