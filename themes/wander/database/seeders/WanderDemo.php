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
 * Wander theme demo for the fictional Far & Wide travel blog of Lena and Jonas.
 */
class WanderDemo extends AbstractDemo
{
    /** @var array<string, string> Meta descriptions keyed by page path */
    protected const DESCRIPTIONS = [
        'about' => 'Meet Lena and Jonas, the couple behind Far & Wide: why we travel slowly, how we fund it and what we pack for months on the road.',
        'destinations' => 'All destinations of the Far & Wide travel blog: itineraries, budgets and honest tips for Japan, Iceland, Southeast Asia, the American Southwest and more.',
        'imprint' => 'Legal notice of the Far & Wide travel blog.',
        'iceland-ring-road' => 'Ten days on Iceland\'s Ring Road: our route with waterfalls, black beaches and northern lights, plus costs, car hire and when to go.',
        'japan-in-two-weeks' => 'Two slow weeks in Japan: our Tokyo, Kyoto and Mount Fuji itinerary with rail pass tips, budget and where we stayed.',
        'journal' => 'The Far & Wide journal: travel stories, itineraries and practical tips from two slow travellers.',
        'newsletter' => 'Get the Far & Wide postcard: one email a month with our newest stories, route ideas and cheap travel tricks.',
        'privacy' => 'Privacy policy of the Far & Wide travel blog.',
        'southeast-asia-islands' => 'Island hopping in Southeast Asia: Ha Long Bay, the Thai Andaman coast and Bali in three weeks, with ferries, budget and best season.',
        'southwest-road-trip' => 'A campervan road trip through the American Southwest: red rock canyons, desert roads and campfires, with route, costs and camping tips.',
    ];

    /** Curated Unsplash photos used by the travel blog demo */
    protected const PHOTOS = [
        'alley' => ['photo-1515859005217-8a1f08870f59', 'Italian alley', 'Narrow alley with colourful houses and a parked scooter in an Italian village', 'height' => 1074],
        'aurora' => ['photo-1531366936337-7c912a4589a7', 'Northern lights', 'Green and violet northern lights over a snowy landscape', 'height' => 1000],
        'backpacker-lake' => ['photo-1503220317375-aaad61436b1b', 'Glacial lake', 'Backpacker with a red rucksack looking over a calm lake between mountains', 'height' => 1000],
        'beach' => ['photo-1507525428034-b723cf961d3e', 'Beach at sunrise', 'Turquoise waves rolling onto a sandy beach at sunrise', 'height' => 997],
        'campfire' => ['photo-1478131143081-80f7f84ca84d', 'Campfire evening', 'Friends sitting around a campfire under pine trees at dusk', 'height' => 1000],
        'cappadocia' => ['photo-1530789253388-582c481c54b0', 'Lena and Jonas', 'Two travellers watching hot air balloons rise over the valleys of Cappadocia', 'entropy', 'height' => 1000],
        'desert-road' => ['photo-1500530855697-b586d89ba3ee', 'Desert road', 'Empty road winding through red rock canyons', 'height' => 2250],
        'elephant' => ['photo-1535941339077-2dd1c7963098', 'Elephant', 'Elephant walking through golden savanna grass', 'height' => 992],
        'flatlay' => ['photo-1488646953014-85cb44e25828', 'Planning the route', 'Map, notebook, camera lens and leather bag spread out on a table', 'height' => 1185],
        'fuji' => ['photo-1490806843957-31f4c9a91c65', 'Mount Fuji', 'Snow-capped Mount Fuji framed by pink cherry blossoms', 'height' => 1000],
        'fushimi' => ['photo-1478436127897-769e1b3f0f36', 'Fushimi Inari', 'Path through rows of vermilion torii gates at Fushimi Inari in Kyoto', 'height' => 1000],
        'halong' => ['photo-1528127269322-539801943592', 'Ha Long Bay', 'Boats between limestone karsts in Ha Long Bay, Vietnam', 'height' => 1000],
        'hiker' => ['photo-1501555088652-021faa106b9b', 'Hiking the valley', 'Hiker with a yellow backpack walking through a green mountain valley', 'height' => 997],
        'journal' => ['photo-1452421822248-d4c2b47f0c81', 'Travel journal', 'Open notebook, vintage camera, magnifier and glasses on an old map', 'height' => 1125],
        'kyoto' => ['photo-1493976040374-85c8e12f0c0e', 'Kyoto old town', 'Yasaka pagoda above a lane of wooden houses in Kyoto at dusk', 'height' => 1001],
        'lake-boat' => ['photo-1476514525535-07fb3b4ae5f1', 'Mountain lake', 'Bow of a wooden boat on a turquoise lake surrounded by mountains', 'height' => 1000],
        'machu-picchu' => ['photo-1526392060635-9d6019884377', 'Machu Picchu', 'Clouds drifting over the ruins of Machu Picchu in Peru', 'height' => 1000],
        'manarola' => ['photo-1516483638261-f4dbaf036963', 'Manarola', 'Colourful houses of Manarola on the cliffs of the Cinque Terre', 'height' => 2258],
        'marrakech' => ['photo-1597212618440-806262de4f6b', 'Marrakech', 'Koutoubia minaret in Marrakech with the snowy Atlas mountains behind', 'height' => 997],
        'morocco-tiles' => ['photo-1539020140153-e479b8c22e70', 'Moroccan fountain', 'Fountain with intricate zellige tiles and carved arches in Morocco', 'height' => 1000],
        'porto' => ['photo-1555881400-74d7acaacd8b', 'Porto', 'Colourful houses and boats along the Douro river in Porto', 'height' => 1000],
        'safari' => ['photo-1516426122078-c23e76319801', 'Safari sunset', 'Safari jeep in the savanna under acacia trees at sunset', 'height' => 1003],
        'santorini' => ['photo-1570077188670-e3a8d69ac5ff', 'Santorini', 'White houses of Oia on the cliffs of Santorini at golden hour', 'height' => 1039],
        'santorini-sea' => ['photo-1533105079780-92b9be482077', 'Aegean view', 'Whitewashed stairs leading down to the deep blue Aegean Sea', 'height' => 2250],
        'seljalandsfoss' => ['photo-1476610182048-b716b8518aae', 'Seljalandsfoss', 'Seljalandsfoss waterfall falling over green cliffs at sunset', 'height' => 908],
        'tanah-lot' => ['photo-1518548419970-58e3b4079ab2', 'Tanah Lot', 'Tanah Lot sea temple on a rock in Bali at sunset', 'height' => 1000],
        'thai-bay' => ['photo-1534008897995-27a23e859048', 'Andaman bay', 'Long-tail boats in a turquoise bay between limestone cliffs in Thailand', 'height' => 1124],
        'van' => ['photo-1469854523086-cc02fe5d8800', 'Campervan', 'Yellow campervan on a desert road between red rock formations', 'height' => 1060],
        'venice' => ['photo-1514890547357-a9ee288728e0', 'Venice', 'Grand Canal and the dome of Santa Maria della Salute in Venice', 'height' => 1000],
    ];

    /**
     * Mixkit stock videos used by the travel blog demo (ID, name, description).
     *
     * @var array<string, array{0: int, 1: string, 2: string}>
     */
    protected const VIDEOS = [
        'coast' => [5363, 'Island bay from above', 'Boat crossing a turquoise bay along a palm-lined island coast'],
        'karsts' => [4999, 'Karst bay at sunset', 'Limestone islands rising from a calm bay at sunset'],
        'forest-road' => [50267, 'Open road', 'Car driving along a straight road through dry bushland at sunset'],
        'resort' => [5371, 'Beach from above', 'Aerial view of a tropical beach with palm trees and clear water'],
    ];

    private string $element;
    private string $journalId;
    private string $logoFile;
    /** @var array<string, string> */
    private array $videos = [];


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
            'title' => 'About Lena & Jonas | Far & Wide Travel Blog',
            'path' => 'about',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Two backpacks, *one long detour*',
                'subtitle' => 'About us',
                'text' => 'We are Lena and Jonas. In 2019 we quit our office jobs in Hamburg for a six month trip. We never really came back.',
                'background' => ['id' => $this->wide( 'lake-boat' ), 'type' => 'file'],
                'background-animation' => 'zoom',
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'cappadocia' ), 'type' => 'file'],
                'position' => 'grid-start',
                'ratio' => '1-1',
                'text' => "## Why we travel *slowly*\n\nWe stay at least a week in every place, rent rooms from locals and take the train whenever we can. Slow travel is cheaper, kinder to the places we visit and gives us the stories we actually want to tell.\n\nLena writes and plans the routes, Jonas takes the photos and films. Everything on this blog is paid for by us, and we only recommend places we would go back to.",
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'layout' => 'figures',
                'cards' => [
                    ['title' => '41', 'text' => 'Countries visited together'],
                    ['title' => '6', 'text' => 'Continents, Antarctica is next'],
                    ['title' => '1,900', 'text' => 'Nights in shared kitchens and tents'],
                    ['title' => '0', 'text' => 'Sponsored posts, ever'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'How we got here',
                'layout' => 'vertical',
                'items' => [
                    ['label' => '2016', 'title' => 'A hostel kitchen in Porto', 'text' => 'We met over a burnt pot of rice and a shared bottle of vinho verde.'],
                    ['label' => '2019', 'title' => 'The six month trip', 'text' => 'Overland from Lisbon to Istanbul, then on to Southeast Asia.'],
                    ['label' => '2020', 'title' => 'Far & Wide goes online', 'text' => 'Friends kept asking for our routes, so we wrote them down.'],
                    ['label' => 'Today', 'title' => 'Half the year on the road', 'text' => 'Winters travelling, summers writing from our flat in Hamburg.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'What is in our bags',
                'columns' => '3',
                'cards' => [
                    ['title' => 'One camera, two lenses', 'text' => 'A mirrorless body with a 24-70 and a small 35mm prime for evenings.', 'file' => ['id' => $this->img( 'flatlay' ), 'type' => 'file']],
                    ['title' => 'A paper notebook', 'text' => 'Lena writes every evening. Most posts start as three scribbled lines.', 'file' => ['id' => $this->img( 'journal' ), 'type' => 'file']],
                    ['title' => '40 litre backpacks', 'text' => 'Carry-on size, so we never wait at the baggage belt.', 'file' => ['id' => $this->img( 'backpacker-lake' ), 'type' => 'file']],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'What readers ask us',
                'items' => [
                    ['title' => 'How do you pay for all this?', 'text' => 'Freelance writing and photography, plus the occasional photo print sale. We travel on about 1,800 euros a month for two.'],
                    ['title' => 'Do you accept press trips?', 'text' => 'No. We pay for every bed, meal and ticket ourselves, so we can write honestly about it.'],
                    ['title' => 'Can we use your photos?', 'text' => 'Please write to us first. We are happy to license them to small businesses and non-profits.'],
                ],
            ]],
            $this->newsletter(),
        ], $home );

        return $this;
    }


    /**
     * Creates the destinations page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addDestinations( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Destinations',
            'title' => 'Destinations: Itineraries and Travel Guides | Far & Wide',
            'path' => 'destinations',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Where we have *wandered*',
                'subtitle' => 'Destinations',
                'text' => 'Forty-one countries on six continents, each with an honest itinerary, a realistic budget and the places we would happily go back to.',
                'buttons' => [
                    ['label' => 'Read the journal', 'url' => '/journal'],
                ],
                'files' => [
                    ['id' => $this->img( 'santorini-sea' ), 'type' => 'file'],
                    ['id' => $this->img( 'alley' ), 'type' => 'file'],
                    ['id' => $this->img( 'elephant' ), 'type' => 'file'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Asia',
                'columns' => '3',
                'cards' => [
                    ['title' => 'Japan', 'text' => 'Temples, trains and the best convenience store food on earth.', 'url' => '/japan-in-two-weeks', 'file' => ['id' => $this->img( 'kyoto' ), 'type' => 'file']],
                    ['title' => 'Vietnam & Thailand', 'text' => 'Island hopping between limestone karsts and quiet beaches.', 'url' => '/southeast-asia-islands', 'file' => ['id' => $this->img( 'thai-bay' ), 'type' => 'file']],
                    ['title' => 'Bali', 'text' => 'Sea temples, rice terraces and surf at sunrise.', 'url' => '/southeast-asia-islands', 'file' => ['id' => $this->img( 'tanah-lot' ), 'type' => 'file']],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Europe',
                'columns' => '3',
                'cards' => [
                    ['title' => 'Iceland', 'text' => 'Waterfalls, black beaches and the northern lights on the Ring Road.', 'url' => '/iceland-ring-road', 'file' => ['id' => $this->img( 'seljalandsfoss' ), 'type' => 'file']],
                    ['title' => 'Italy', 'text' => 'The Cinque Terre by train and Venice before breakfast.', 'file' => ['id' => $this->img( 'manarola' ), 'type' => 'file']],
                    ['title' => 'Portugal', 'text' => 'Where it all started: Porto, port wine and the Douro valley.', 'file' => ['id' => $this->img( 'porto' ), 'type' => 'file']],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Africa & the Americas',
                'columns' => '3',
                'cards' => [
                    ['title' => 'Morocco', 'text' => 'Souks, tiled riads and a night under the Sahara stars.', 'file' => ['id' => $this->img( 'marrakech' ), 'type' => 'file']],
                    ['title' => 'Tanzania', 'text' => 'Our first safari, and the elephant that blocked the road.', 'file' => ['id' => $this->img( 'safari' ), 'type' => 'file']],
                    ['title' => 'American Southwest', 'text' => 'Three weeks in a campervan through red rock country.', 'url' => '/southwest-road-trip', 'file' => ['id' => $this->img( 'desert-road' ), 'type' => 'file']],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'wander::gallery', 'group' => 'main', 'data' => [
                'title' => 'Still on our list',
                'text' => 'Places we keep dreaming about. Tell us which one should be next.',
                'layout' => 'masonry',
                'files' => [
                    ['id' => $this->img( 'machu-picchu' ), 'type' => 'file'],
                    ['id' => $this->img( 'santorini' ), 'type' => 'file'],
                    ['id' => $this->img( 'venice' ), 'type' => 'file'],
                    ['id' => $this->img( 'morocco-tiles' ), 'type' => 'file'],
                    ['id' => $this->img( 'aurora' ), 'type' => 'file'],
                    ['id' => $this->img( 'lake-boat' ), 'type' => 'file'],
                ],
            ]],
            $this->newsletter(),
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
            'title' => 'Imprint | Far & Wide',
            'path' => 'imprint',
            'type' => 'page',
            'status' => 2,
        ], [
            ['id' => Utils::uid(), 'type' => 'text', 'group' => 'main', 'data' => [
                'text' => "# Imprint\n\n**Far & Wide**\nLena Hartmann and Jonas Berg\nSchanzenstraße 41\n20357 Hamburg\nGermany\n\nEmail: hello@farandwide.example\n\nResponsible for the content according to § 18 (2) MStV: Lena Hartmann, address as above.\n\n## Consumer dispute resolution\n\nWe are neither willing nor obliged to take part in dispute resolution proceedings before a consumer arbitration board.\n\nThis is a demo website for the Wander theme. Far & Wide is a fictional travel blog and the people named are not real.",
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
            'name' => 'Japan in two weeks',
            'title' => 'Japan in Two Weeks: Our Slow Itinerary for Tokyo, Kyoto and Mount Fuji',
            'path' => 'japan-in-two-weeks',
        ], 'Two slow weeks in Japan',
            "We almost didn't go. Japan looked expensive, crowded and impossible to understand without speaking a word of Japanese. Two weeks later we were planning our return.\n\nThis is the route we took in late March: three cities, one mountain, far too many train snacks and a lot less money than we expected. Here is everything we would tell a friend.",
            'kyoto',
            [
                'destination' => 'Tokyo, Kyoto and Mount Fuji',
                'country' => 'Japan',
                'duration' => '14 days',
                'season' => 'Late March to mid April, October and November',
                'budget' => 'About 130 € per person and day',
                'transport' => 'Shinkansen, local trains and our feet',
                'text' => "- Buy an IC card like Suica on day one, it works on almost every train, bus and in shops\n- The national rail pass only pays off for long trips, compare first\n- Book ryokans in Kyoto three months ahead for cherry blossom season\n- Visit Fushimi Inari before 7am and you will have the gates to yourself",
            ],
            ['fushimi', 'fuji', 'kyoto'],
            'masonry',
            [
                ['label' => 'Days 1–4', 'title' => 'Tokyo', 'text' => 'Shibuya at night, the fish market at dawn and a quiet afternoon in Yanaka.'],
                ['label' => 'Days 5–6', 'title' => 'Lake Kawaguchi', 'text' => 'Mount Fuji from our ryokan window and an onsen with a view.'],
                ['label' => 'Days 7–12', 'title' => 'Kyoto', 'text' => 'Temples, tea houses and a day trip to the deer of Nara.'],
                ['label' => 'Days 13–14', 'title' => 'Osaka', 'text' => 'Street food in Dotonbori before the flight home from Kansai.'],
            ],
            [
                ['title' => 'Is Japan really that expensive?', 'text' => 'Not if you eat where locals eat. Lunch sets cost 8 to 12 euros and convenience store breakfasts are excellent.'],
                ['title' => 'Do you need to speak Japanese?', 'text' => 'No. Station signs are in English and a translation app covered everything else.'],
                ['title' => 'Is two weeks enough?', 'text' => 'For a first visit, yes. Resist adding Hiroshima and the Alps, you will want to come back anyway.'],
            ],
        );

        $this->post( $journal, [
            'name' => 'Iceland Ring Road',
            'title' => 'Iceland\'s Ring Road in Ten Days: Waterfalls, Black Beaches and Northern Lights',
            'path' => 'iceland-ring-road',
        ], 'Ten days around Iceland',
            "Iceland's Ring Road runs 1,332 kilometres around the whole island. We drove it in September, slept in guesthouses and a tiny cabin, and stopped at every waterfall that made us gasp. That was a lot of waterfalls.\n\nOn our second to last night the sky turned green above the cabin. We stood outside in our socks until we couldn't feel our toes.",
            'seljalandsfoss',
            [
                'destination' => 'Ring Road and Snæfellsnes',
                'country' => 'Iceland',
                'duration' => '10 days',
                'season' => 'June to September, northern lights from September',
                'budget' => 'About 160 € per person and day',
                'transport' => 'Rental car with gravel insurance',
                'text' => "- Drive clockwise if you want the south coast at the end, counter-clockwise for the east fjords in good weather\n- Fill the tank whenever you see a station in the east and north\n- Supermarkets like Bónus save you a fortune on lunch\n- Check road.is and the aurora forecast every evening",
            ],
            ['aurora', 'backpacker-lake', 'video:forest-road', 'lake-boat'],
            'masonry',
            [
                ['label' => 'Days 1–3', 'title' => 'The south coast', 'text' => 'Seljalandsfoss, Skógafoss and the black sand of Reynisfjara.'],
                ['label' => 'Days 4–5', 'title' => 'Glacier lagoon', 'text' => 'Icebergs in Jökulsárlón and a glacier hike on Vatnajökull.'],
                ['label' => 'Days 6–8', 'title' => 'East fjords and Mývatn', 'text' => 'Empty roads, steaming lava fields and a hot spring by the lake.'],
                ['label' => 'Days 9–10', 'title' => 'Snæfellsnes', 'text' => 'The northern lights above our cabin and a last walk on the cliffs.'],
            ],
            [
                ['title' => 'Do you need a 4x4?', 'text' => 'Not for the Ring Road in summer. You do for the highland F-roads, which are closed until late June.'],
                ['title' => 'When can you see the northern lights?', 'text' => 'From September to March, on clear and dark nights. Nothing is guaranteed, so plan at least a week.'],
                ['title' => 'Is ten days enough?', 'text' => 'It is enough for the loop if you drive three to four hours a day. Seven days means more car than countryside.'],
            ],
        );

        $this->post( $journal, [
            'name' => 'Southeast Asia islands',
            'title' => 'Island Hopping in Southeast Asia: Ha Long Bay, Thailand and Bali in Three Weeks',
            'path' => 'southeast-asia-islands',
        ], 'Three weeks between the islands',
            "Some trips are about seeing as much as possible. This one was about seeing a lot of water. We slept on a junk boat in Ha Long Bay, swam in hidden lagoons in Thailand and watched the sun set behind a sea temple in Bali.\n\nIt was also the trip where we learned to love slow ferries, cheap noodle soups and having no plan at all for the afternoon.",
            'halong',
            [
                'destination' => 'Ha Long Bay, Krabi and Bali',
                'country' => 'Vietnam, Thailand and Indonesia',
                'duration' => '21 days',
                'season' => 'November to March',
                'budget' => 'About 55 € per person and day',
                'transport' => 'Overnight boats, ferries and two short flights',
                'text' => "- Book Ha Long cruises directly with a smaller operator, not through hotel desks\n- In Krabi, take the first long-tail boat of the day to beat the crowds\n- Carry cash, card payments are rare on the smaller islands\n- Pack reef-safe sunscreen, some beaches already require it",
            ],
            ['thai-bay', 'tanah-lot', 'video:resort', 'beach', 'halong', 'video:karsts'],
            'mosaic',
            [
                ['label' => 'Days 1–5', 'title' => 'Hanoi and Ha Long Bay', 'text' => 'Egg coffee in the old quarter, then two nights on a junk boat.'],
                ['label' => 'Days 6–13', 'title' => 'Krabi and the islands', 'text' => 'Kayaking through mangroves and swimming in the Andaman Sea.'],
                ['label' => 'Days 14–21', 'title' => 'Bali', 'text' => 'Rice terraces in Ubud, surfing lessons and Tanah Lot at sunset.'],
            ],
            [
                ['title' => 'Isn\'t it too hot?', 'text' => 'From November to March it is warm, but the humidity is bearable and the sea is calm.'],
                ['title' => 'How did you get between countries?', 'text' => 'Two short flights with budget airlines. Overland would have taken a week longer.'],
                ['title' => 'Is island hopping expensive?', 'text' => 'Ferries cost 10 to 30 euros. Rooms with a sea view start around 25 euros a night.'],
            ],
        );

        $this->post( $journal, [
            'name' => 'Southwest road trip',
            'title' => 'Red Rock Country: Our Campervan Road Trip Through the American Southwest',
            'path' => 'southwest-road-trip',
        ], 'Three weeks in a yellow van',
            "We had wanted to do this since we were kids: a campervan, an empty desert road and nowhere to be until the sun went down. In May we finally rented a yellow van in Las Vegas and drove it through Utah and Arizona.\n\nWe cooked on a two-burner stove, slept under more stars than we had ever seen and learned that a canyon can look completely different every hour of the day.",
            'van',
            [
                'destination' => 'Utah and Arizona',
                'country' => 'United States',
                'duration' => '21 days',
                'season' => 'April to May and September to October',
                'budget' => 'About 120 € per person and day',
                'transport' => 'Rented campervan, 3,100 km',
                'text' => "- The America the Beautiful pass covers all national parks for 80 dollars\n- Reserve campsites in Zion and Arches as soon as booking opens\n- Free dispersed camping on public land is allowed in many places, check the rules\n- Carry at least four litres of water per person and day",
            ],
            ['desert-road', 'campfire', 'hiker'],
            'masonry',
            [
                ['label' => 'Days 1–4', 'title' => 'Las Vegas to Zion', 'text' => 'Picking up the van and hiking the Narrows in the river.'],
                ['label' => 'Days 5–9', 'title' => 'Bryce and Capitol Reef', 'text' => 'Hoodoos at sunrise and homemade pie in an old orchard.'],
                ['label' => 'Days 10–15', 'title' => 'Moab', 'text' => 'Delicate Arch at sunset and a night drive under the Milky Way.'],
                ['label' => 'Days 16–21', 'title' => 'Monument Valley and the Grand Canyon', 'text' => 'The famous road, then the canyon rim at dawn.'],
            ],
            [
                ['title' => 'Is a campervan cheaper than motels?', 'text' => 'Slightly, once you count cooking yourself. The real win is waking up right next to the trails.'],
                ['title' => 'Is it safe to camp in the desert?', 'text' => 'Yes, with enough water and an eye on the weather. Flash floods are the real danger in slot canyons.'],
                ['title' => 'What did you miss most?', 'text' => 'A real shower. Campsites with showers are worth the extra ten dollars.'],
            ],
        );

        return $this;
    }


    /**
     * Creates the newsletter sign-up page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addNewsletter( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Newsletter',
            'title' => 'The Far & Wide Postcard: Our Monthly Travel Newsletter',
            'path' => 'newsletter',
            'type' => 'page',
            'status' => 2,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'A postcard *from the road*',
                'subtitle' => 'Newsletter',
                'text' => 'Once a month we send you our newest stories, a route idea for your next trip and the travel tricks we only share by email. No spam, no sponsors.',
                'files' => [
                    ['id' => $this->img( 'flatlay' ), 'type' => 'file'],
                ],
            ]],
            ['id' => 'newsletter-form', 'type' => 'contact', 'group' => 'main', 'data' => [
                'title' => 'Sign up',
                'description' => 'You can unsubscribe with one click at the end of every email.',
                'inputs' => [
                    ['field' => 'name', 'required' => false, 'input' => 'text'],
                    ['field' => 'email', 'required' => true, 'input' => 'text'],
                    ['field' => 'Which places would you like to read about?', 'required' => false, 'input' => 'textarea'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'testimonial', 'group' => 'main', 'data' => [
                'title' => 'What readers say',
                'items' => $this->reviews(),
            ]],
        ], $home );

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
            'title' => 'Privacy Policy | Far & Wide',
            'path' => 'privacy',
            'type' => 'page',
            'status' => 2,
        ], [
            ['id' => Utils::uid(), 'type' => 'text', 'group' => 'main', 'data' => [
                'text' => "# Privacy policy\n\nWe take the protection of your personal data seriously and process it only in accordance with the General Data Protection Regulation (GDPR).\n\n## Who is responsible\n\nLena Hartmann and Jonas Berg, Schanzenstraße 41, 20357 Hamburg, hello@farandwide.example\n\n## Newsletter\n\nIf you sign up for our newsletter, we store your email address and, if given, your name to send you one email a month. You can unsubscribe at any time using the link in every email, and we delete your data afterwards.\n\n## Server log files\n\nOur hosting provider stores technical access data such as IP address, date and time of access and browser type for up to seven days to keep the website secure.\n\n## Videos and photos\n\nSome videos are loaded from an external media server. Your IP address is transmitted to it when a video plays.\n\n## Your rights\n\nYou have the right to information, correction, deletion and restriction of processing of your data, as well as the right to object and to data portability. You can also complain to a data protection supervisory authority.",
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the shared Far & Wide footer and returns its ID.
     *
     * @return string Element ID
     */
    protected function element() : string
    {
        return $this->element ??= $this->saveElement( 'cards', 'Far & Wide footer', ['columns' => '4', 'cards' => [
            ['title' => 'Stories', 'text' => "- [Japan in two weeks](/japan-in-two-weeks)\n- [Iceland's Ring Road](/iceland-ring-road)\n- [Southeast Asia islands](/southeast-asia-islands)\n- [Southwest road trip](/southwest-road-trip)"],
            ['title' => 'Explore', 'text' => "- [All destinations](/destinations)\n- [The journal](/journal)\n- [About us](/about)"],
            ['title' => 'Legal', 'text' => "- [Imprint](/imprint)\n- [Privacy](/privacy)"],
            ['title' => 'The postcard', 'text' => "New stories and route ideas, once a month.\n\n[Get the newsletter](/newsletter)"],
        ]] );
    }


    /**
     * Returns the ID of the primary image.
     *
     * @return string File ID
     */
    protected function file() : string
    {
        return $this->img( 'beach' );
    }


    /**
     * Returns the Far & Wide home page.
     *
     * @return PageView Home page
     */
    protected function home() : PageView
    {
        $elementId = $this->element();
        $fileId = $this->file();
        $photoId = $this->cropped( 'cappadocia', 600, 600 );

        $config = [
            'website' => Validation::entry( 'website', ['title' => 'Far & Wide'], 'config' ),
        ] + $this->logos( $this->logoFile() ) + [
            'wander::blog' => [
                'type' => 'wander::blog',
                'files' => [$photoId],
                'data' => [
                    'name' => 'Lena & Jonas',
                    'photo' => ['id' => $photoId, 'type' => 'file'],
                    'bio' => 'Two slow travellers from Hamburg, writing about the places we would happily go back to since 2020.',
                    'newsletter' => '/newsletter',
                    'profiles' => [
                        ['label' => 'Instagram', 'url' => 'https://www.instagram.com/'],
                        ['label' => 'YouTube', 'url' => 'https://www.youtube.com/'],
                        ['label' => 'Pinterest', 'url' => 'https://www.pinterest.com/'],
                    ],
                ],
            ],
        ];

        $content = [
            ['id' => Utils::uid(), 'type' => 'wander::cover', 'group' => 'main', 'data' => [
                'subtitle' => 'A travel journal by Lena & Jonas',
                'title' => 'Slow travel, *far and wide*',
                'text' => 'Honest itineraries, real budgets and the photos to prove it, from forty-one countries and counting.',
                'buttons' => [
                    ['label' => 'Read the journal', 'url' => '/journal'],
                    ['label' => 'Destinations', 'url' => '/destinations'],
                ],
                'video' => ['id' => $this->video( 'coast' ), 'type' => 'file'],
                'image' => ['id' => $this->wide( 'beach' ), 'type' => 'file'],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'cappadocia' ), 'type' => 'file'],
                'position' => 'grid-start',
                'ratio' => '1-1',
                'text' => "## Hi, we are *Lena & Jonas*\n\nIn 2019 we swapped our desks in Hamburg for two backpacks. Since then we spend half of every year on the road, as slowly as we can: trains instead of planes, kitchens instead of hotels, a week instead of a weekend.\n\nThis blog is where we share the routes, the costs and the moments in between.\n\n[More about us](/about)",
            ]],
            ['id' => Utils::uid(), 'type' => 'blog', 'group' => 'main', 'data' => [
                'title' => 'Latest stories',
                'layout' => 'cards',
                'parent-page' => ['value' => $this->journalId, 'label' => 'Journal'],
                'order' => '_lft',
                'limit' => 3,
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Where to next?',
                'columns' => '4',
                'cards' => [
                    ['title' => 'Japan', 'text' => 'Temples, trains and cherry blossoms.', 'url' => '/japan-in-two-weeks', 'file' => ['id' => $this->img( 'fuji' ), 'type' => 'file']],
                    ['title' => 'Iceland', 'text' => 'Ten days on the Ring Road.', 'url' => '/iceland-ring-road', 'file' => ['id' => $this->img( 'seljalandsfoss' ), 'type' => 'file']],
                    ['title' => 'Southeast Asia', 'text' => 'Island hopping for three weeks.', 'url' => '/southeast-asia-islands', 'file' => ['id' => $this->img( 'halong' ), 'type' => 'file']],
                    ['title' => 'American Southwest', 'text' => 'Red rocks from a campervan.', 'url' => '/southwest-road-trip', 'file' => ['id' => $this->img( 'desert-road' ), 'type' => 'file']],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'wander::gallery', 'group' => 'main', 'data' => [
                'title' => 'Postcards from the road',
                'text' => 'A few of our favourite frames. Tap a photo to see it full size.',
                'layout' => 'mosaic',
                'files' => [
                    ['id' => $this->img( 'santorini' ), 'type' => 'file'],
                    ['id' => $this->img( 'manarola' ), 'type' => 'file'],
                    ['id' => $this->img( 'fushimi' ), 'type' => 'file'],
                    ['id' => $this->img( 'machu-picchu' ), 'type' => 'file'],
                    ['id' => $this->img( 'safari' ), 'type' => 'file'],
                    ['id' => $this->img( 'venice' ), 'type' => 'file'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'layout' => 'figures',
                'cards' => [
                    ['title' => '41', 'text' => 'Countries'],
                    ['title' => '6', 'text' => 'Continents'],
                    ['title' => '220k', 'text' => 'Kilometres, mostly by train'],
                    ['title' => '38k', 'text' => 'Newsletter readers'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'video', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->video( 'karsts' ), 'type' => 'file'],
            ]],
            ['id' => Utils::uid(), 'type' => 'testimonial', 'group' => 'main', 'data' => [
                'title' => 'Postcards from our readers',
                'items' => $this->reviews(),
            ]],
            $this->newsletter(),
            ['id' => Utils::uid(), 'type' => 'reference', 'refid' => $elementId, 'group' => 'footer'],
        ];

        $meta = [
            'meta-tags' => Validation::entry( 'meta-tags', [
                'description' => 'Far & Wide is the slow travel blog of Lena and Jonas: honest itineraries, real budgets and photo stories from 41 countries.',
                'keywords' => 'travel blog, slow travel, itinerary, travel budget, couple travel blog, road trip, backpacking',
            ], 'meta' ),
            'social-media' => Validation::entry( 'social-media', [
                'title' => 'Far & Wide | Slow Travel Blog',
                'description' => 'Slow travel, far and wide.',
                'file' => ['id' => $fileId, 'type' => 'file'],
            ], 'meta' ),
        ];

        return $this->saveRoot( 'Far & Wide | Slow Travel Blog by Lena & Jonas', $config, $meta, $content, $elementId, $fileId );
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
            'title' => 'Journal: Travel Stories and Itineraries | Far & Wide',
            'path' => 'journal',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Stories *from the road*',
                'subtitle' => 'Journal',
                'text' => 'Itineraries, budgets and the small moments in between, written down while the sand is still in our shoes.',
                'background' => ['id' => $this->wide( 'journal' ), 'type' => 'file'],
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
     * Creates the Far & Wide SVG logo and returns its file ID.
     *
     * @return string File ID
     */
    protected function logoFile() : string
    {
        if( !isset( $this->logoFile ) )
        {
            $svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 260 64" role="img" aria-labelledby="title desc">
  <title id="title">Far &amp; Wide logo</title>
  <desc id="desc">Map pin at the end of a dotted route beside the Far &amp; Wide wordmark</desc>
  <path d="M6 54c8-2 12-8 18-12s12-2 16-8" fill="none" stroke="#2A8C8F" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="1 6"/>
  <path d="M42 6a13 13 0 0 0-13 13c0 10 13 23 13 23s13-13 13-23A13 13 0 0 0 42 6z" fill="#C0572F"/>
  <circle cx="42" cy="19" r="5" fill="#F7F3EC"/>
  <text x="66" y="38" fill="#C0572F" font-family="Georgia, 'Iowan Old Style', 'Palatino Linotype', serif" font-size="30" font-weight="600" font-style="italic">Far &amp; Wide</text>
  <text x="67" y="55" fill="#2A8C8F" font-family="system-ui, -apple-system, 'Segoe UI', sans-serif" font-size="10" font-weight="600" letter-spacing="3.4">SLOW TRAVEL JOURNAL</text>
</svg>
SVG;

            $this->logoFile = $this->svgFile(
                $svg,
                'far-and-wide-logo.svg',
                'Far & Wide logo',
                'Map pin at the end of a dotted route beside the Far & Wide wordmark',
            );
        }

        return $this->logoFile;
    }


    /**
     * Returns the newsletter call to action element.
     *
     * @return array<string, mixed> CTA content element
     */
    protected function newsletter() : array
    {
        return ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
            'title' => 'Get our *postcard* every month',
            'text' => 'New stories, a route idea for your next trip and the travel tricks we only share by email. Join 38,000 readers.',
            'buttons' => [
                ['label' => 'Get the newsletter', 'url' => '/newsletter'],
                ['label' => 'Read the journal', 'url' => '/journal'],
            ],
        ]];
    }


    /**
     * Creates a Wander demo page below the given parent and returns it.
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

        return $this->savePage( $data, $content, $parent, $elementId, $fileId, $footer, 'Far & Wide, travel blog, slow travel, itinerary, travel budget, travel tips' );
    }


    /**
     * Builds the Wander demo page tree.
     */
    protected function pages() : void
    {
        $this->journalId = (string) Str::uuid7();
        $home = $this->home();

        $this->addJournal( $home )
            ->addDestinations( $home )
            ->addAbout( $home )
            ->addNewsletter( $home )
            ->addImprint( $home )
            ->addPrivacy( $home );
    }


    /**
     * Creates a travel story below the journal page.
     *
     * @param PageView $parent Journal page
     * @param array<string, string> $data Page name, title and path
     * @param string $title Article headline
     * @param string $text Article text
     * @param string $cover PHOTOS key of the cover image
     * @param array<string, string> $trip Trip facts
     * @param array<int, string> $media PHOTOS keys or "video:<VIDEOS key>" of the gallery items
     * @param string $layout Gallery layout
     * @param array<int, array<string, string>> $days Itinerary stops
     * @param array<int, array<string, string>> $questions Frequently asked questions
     * @return PageView Created page
     */
    protected function post( PageView $parent, array $data, string $title, string $text, string $cover,
        array $trip, array $media, string $layout, array $days, array $questions ) : PageView
    {
        $files = array_map( fn( $key ) => [
            'id' => str_starts_with( $key, 'video:' ) ? $this->video( substr( $key, 6 ) ) : $this->img( $key ),
            'type' => 'file',
        ], $media );

        return $this->page( $data + [
            'lang' => 'en',
            'type' => 'blog',
            'status' => 2,
        ], [
            $this->article( $title, $text, $this->img( $cover ) ),
            ['id' => Utils::uid(), 'type' => 'wander::trip', 'group' => 'main', 'data' => ['title' => 'The trip at a glance'] + $trip],
            ['id' => Utils::uid(), 'type' => 'wander::gallery', 'group' => 'main', 'data' => [
                'title' => 'Photos & films',
                'layout' => $layout,
                'files' => $files,
            ]],
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'Our route',
                'layout' => 'vertical',
                'items' => $days,
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Good to know',
                'items' => $questions,
            ]],
            $this->newsletter(),
        ], $parent );
    }


    /**
     * Returns the reader testimonials.
     *
     * @return array<int, array<string, string>> Testimonial items
     */
    protected function reviews() : array
    {
        return [
            ['name' => 'Marta', 'role' => 'Followed the Japan route', 'text' => 'We printed your Japan itinerary and ticked off every stop. The tip about Fushimi Inari at dawn alone was worth it.'],
            ['name' => 'Tom & Priya', 'role' => 'Drove the Ring Road', 'text' => 'Your Iceland budget was spot on, to the last hot dog. Thank you for being honest about the costs.'],
            ['name' => 'Elif', 'role' => 'Newsletter reader since 2021', 'text' => 'The only newsletter I open the moment it arrives. It feels like a postcard from friends.'],
        ];
    }


    /**
     * Creates (once) a Mixkit demo video and its thumbnail as poster and returns its file ID.
     *
     * @param string $key VIDEOS key
     * @return string File ID
     */
    protected function video( string $key ) : string
    {
        if( !isset( $this->videos[$key] ) )
        {
            [$id, $name, $desc] = static::VIDEOS[$key];
            $url = 'https://assets.mixkit.co/videos/' . $id . '/' . $id;

            $this->videos[$key] = $this->saveFile( [
                'mime' => 'video/mp4',
                'lang' => 'en',
                'name' => $name,
                'path' => $url . '-720.mp4',
                'previews' => ['1280' => $url . '-thumb-720-0.jpg'],
                'description' => ['en' => $desc],
            ] );
        }

        return $this->videos[$key];
    }


    /**
     * Creates (once) a 16:9 full width image and returns its file ID.
     *
     * @param string $key PHOTOS key
     * @return string File ID
     */
    protected function wide( string $key ) : string
    {
        return $this->cropped( $key, 1920, 1080, [960, 1920] );
    }
}
