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
 * Shutter theme demo for the portfolio of the fictional Copenhagen photographer Noor Halden.
 */
class ShutterDemo extends AbstractDemo
{
    /** @var array<string, string> Meta descriptions keyed by page path */
    protected const DESCRIPTIONS = [
        'about' => 'Meet Noor Halden, portrait, wedding and landscape photographer in Copenhagen: how I work, what I carry and why I prefer natural light.',
        'blue-hour-at-moraine-lake' => 'Ten minutes of blue hour at Moraine Lake: how I planned the shot, which settings I used and why I almost packed up too early.',
        'concrete-poems' => 'Concrete Poems: a black, white and blue city series about glass towers, quiet streets and the geometry of Chicago and New York.',
        'contact' => 'Book a portrait session, your wedding or a commercial shoot with Noor Halden. Tell me about your plans and I reply within two working days.',
        'imprint' => 'Legal notice of Noor Halden Photography.',
        'journal' => 'The journal of Noor Halden: stories behind the pictures, field notes and honest advice on portraits, weddings and landscape photography.',
        'northern-quiet' => 'Northern Quiet: a landscape series of mountain lakes, fog and first light from Canada, the Dolomites and New Zealand.',
        'portfolio' => 'The portfolio of Noor Halden: portrait, wedding, fashion, city and landscape series photographed in natural light.',
        'privacy' => 'Privacy policy of Noor Halden Photography.',
        'services' => 'Photography packages and prices for portrait sessions, weddings and commercial shoots in Copenhagen and across Europe.',
        'two-by-the-sea' => 'Two by the Sea: relaxed wedding photography on beaches, in hills and by lakes, told as one honest story of the day.',
        'what-140-weddings-taught-me' => 'What 140 weddings taught me: practical advice for couples on timelines, light, family photos and choosing a photographer.',
        'window-light' => 'Window Light: portraits made with a single window, a reflector and enough time for people to forget the camera.',
    ];

    /** Curated Unsplash photos used by the photographer portfolio demo */
    protected const PHOTOS = [
        'alps' => ['photo-1506905925346-21bda4d32df4', 'Above the clouds', 'Alpine peaks rising above a sea of clouds at sunset', 'height' => 1000],
        'autumn-lake' => ['photo-1591604466107-ec97de577aff', 'Autumn vows', 'Bride and groom standing by a lake framed by autumn trees', 'entropy', 'height' => 1000],
        'avenue' => ['photo-1449824913935-59a10b8d2000', 'Fifth Avenue', 'Long New York avenue between high-rise buildings', 'height' => 1000],
        'beach-veil' => ['photo-1537633552985-df8429e8048b', 'Veil in the wind', 'Wedding couple on a beach with the long veil blowing in the wind', 'entropy', 'height' => 2250],
        'beanie' => ['photo-1521119989659-a83eee488004', 'Above the city', 'Young man in a beanie and turtleneck with the city behind him', 'faces', 'height' => 2061],
        'blue-light' => ['photo-1534528741775-53994a69daeb', 'Blue studio light', 'Portrait of a woman lit by cool blue studio light', 'faces', 'height' => 1875],
        'bouquet' => ['photo-1550005809-91ad75fb315f', 'The bouquet', 'Close-up of a bride holding a bouquet of soft pink flowers', 'height' => 1001],
        'camera-sun' => ['photo-1554048612-b6a482bc67e5', 'Against the sun', 'Camera held up against the low evening sun', 'height' => 1000],
        'camera-toss' => ['photo-1542038784456-1ea8e935640e', 'Noor Halden', 'Photographer tossing a camera into the air in an autumn forest', 'faces', 'height' => 1000],
        'chairs' => ['photo-1522673607200-164d1b6ce486', 'Before the ceremony', 'Rows of white chairs on a lawn waiting for the wedding guests', 'height' => 1000],
        'chicago' => ['photo-1477959858617-67f85cf4f1df', 'City from above', 'Aerial view of Chicago skyscrapers and streets', 'height' => 923],
        'chicago-dusk' => ['photo-1519501025264-65ba15a82390', 'Street at dusk', 'Chicago street with car lights and towers at dusk', 'height' => 1876],
        'cine-lens' => ['photo-1512790182412-b19e6d62bc39', 'The lens', 'Close-up of a cine lens with its focus ring', 'height' => 844],
        'cliffs' => ['photo-1470071459604-3b5ec3a7fe05', 'Misty cliffs', 'Green cliffs and hills in morning mist at sunrise', 'height' => 894],
        'curly-hat' => ['photo-1539571696357-5a69c17a67c6', 'Easy afternoon', 'Portrait of a curly-haired young man wearing a hat', 'faces', 'height' => 2250],
        'fog-forest' => ['photo-1482192596544-9eb780fc7f66', 'Forest in fog', 'Fog drifting through a dense forest seen from above', 'height' => 1001],
        'forest-road' => ['photo-1503104834685-7205e8607eb9', 'On the forest road', 'Woman standing on a road through a tall forest', 'faces', 'height' => 2250],
        'galaxy' => ['photo-1444703686981-a3abbc4d4fe3', 'Under the galaxy', 'Silhouette of a person under a starry night sky', 'height' => 1000],
        'glass-towers' => ['photo-1511818966892-d7d671e672a2', 'Glass towers', 'Glass towers reaching into a soft grey sky', 'height' => 1000],
        'golden' => ['photo-1544005313-94ddf0286df2', 'Golden hour', 'Woman in a striped shirt in warm golden evening light', 'faces', 'height' => 2248],
        'groom' => ['photo-1519741497674-611481863552', 'Waiting for her', 'Groom holding a bouquet in dark backlit light', 'height' => 1000],
        'hair-motion' => ['photo-1496440737103-cd596325d314', 'Movement', 'Woman in a denim jacket with her hair moving in the wind', 'faces', 'height' => 2250],
        'hands' => ['photo-1520854221256-17451cc331bf', 'Holding hands', 'Couple holding hands with long shadows on the ground', 'height' => 1000],
        'hands-canon' => ['photo-1520390138845-fd2d229dd553', 'Ready to shoot', 'Hands holding a camera ready to take a picture', 'height' => 844],
        'hills' => ['photo-1532712938310-34cb3982ef74', 'Into the hills', 'Wedding couple walking hand in hand through green hills', 'entropy', 'height' => 1000],
        'himalaya' => ['photo-1454496522488-7a8e488e8606', 'Snow peak', 'Snow-covered Himalayan peak against a deep blue sky', 'height' => 994],
        'hoodie' => ['photo-1517841905240-472988babdf9', 'Blue wall', 'Woman in a hoodie leaning against a bright blue wall', 'faces', 'height' => 2250],
        'jetty' => ['photo-1439066615861-d1af74d74000', 'The jetty', 'Wooden jetty leading into a calm lake surrounded by mountains', 'height' => 1126],
        'laughing' => ['photo-1494790108377-be9c29b29330', 'Laughter', 'Laughing woman with curly hair in a red sweater', 'faces', 'height' => 2250],
        'lone-figure' => ['photo-1469474968028-56623f02e42e', 'Lone figure', 'Person standing on a rock above a moody green valley at sunrise', 'height' => 996],
        'looking-up' => ['photo-1486406146926-c627a92ad1ab', 'Looking up', 'Skyscrapers seen from below converging into the sky', 'height' => 1000],
        'low-key' => ['photo-1506794778202-cad84cf45f1d', 'Low key', 'Low-key portrait of a man in a knit sweater', 'faces', 'height' => 2250],
        'magenta' => ['photo-1502823403499-6ccfcf4fb453', 'Magenta', 'Profile of a woman in magenta toned light', 'faces', 'height' => 2249],
        'man-marble' => ['photo-1507003211169-0a1dd7228f2d', 'Marble wall', 'Smiling man in a white t-shirt in front of a marble wall', 'faces', 'height' => 2250],
        'mcway' => ['photo-1510414842594-a61c69b5ae57', 'McWay Falls', 'Waterfall dropping onto a sandy cove at Big Sur', 'height' => 1000],
        'milky-way' => ['photo-1519681393784-d120267933ba', 'Milky Way', 'The Milky Way above snowy mountains at night', 'height' => 1001],
        'moraine' => ['photo-1493246507139-91e8fad9978e', 'Moraine Lake', 'Mountains reflected in the still water of Moraine Lake', 'height' => 1000],
        'pastel-mountains' => ['photo-1500964757637-c85e8a162699', 'Pastel ridges', 'Layered mountain ridges in soft pastel sunset colours', 'height' => 965],
        'peonies' => ['photo-1515934751635-c81c6bc9a2d8', 'The rings', 'Two wedding rings resting on pink peonies', 'height' => 1000],
        'petals' => ['photo-1583939003579-730e3918a45a', 'Petals', 'Wedding couple kissing while guests throw petals', 'entropy', 'height' => 2250],
        'pink-backdrop' => ['photo-1531746020798-e6953c6e8e04', 'Studio colour', 'Portrait of a woman in front of a pink studio backdrop', 'faces', 'height' => 1875],
        'red-lake' => ['photo-1438761681033-6461ffad8d80', 'By the lake', 'Red-haired woman smiling outdoors by a lake', 'faces', 'height' => 1000],
        'rialto' => ['photo-1523906834658-6e24ef2386f9', 'Venice at dawn', 'Rialto bridge over the Grand Canal in Venice', 'height' => 2275],
        'rings-bouquet' => ['photo-1465495976277-4387d4b0b4c6', 'Rings and flowers', 'Hands with wedding rings holding a bouquet', 'height' => 1000],
        'seashore' => ['photo-1475924156734-496f6cac6ec1', 'Violet dusk', 'Long exposure of the sea washing over rocks at violet dusk', 'height' => 1000],
        'skyline' => ['photo-1514565131-fce0801e5785', 'Skyline at dusk', 'New York skyline with lit windows at dusk', 'height' => 911],
        'sony' => ['photo-1516035069371-29a1b244cc32', 'Camera and lenses', 'Mirrorless camera with lenses on a dark surface', 'height' => 1875],
        'studio' => ['photo-1471341971476-ae15ff5dd4ea', 'The studio', 'Photo studio with softboxes and a backdrop', 'height' => 844],
        'studio-blonde' => ['photo-1524504388940-b1c1722653e1', 'Window light', 'Studio portrait of a blonde woman on a dark grey background', 'faces', 'height' => 2250],
        'teal-frame' => ['photo-1529626455594-4ff0802cfb7e', 'Teal', 'Red-haired woman framed by a teal wall', 'faces', 'height' => 2250],
        'teal-wall' => ['photo-1509631179647-0177331693ae', 'Editorial', 'Fashion model posing in front of a teal wall', 'faces', 'height' => 2246],
        'tracksuit' => ['photo-1515886657613-9f3515b0c78f', 'Court', 'Fashion model in a yellow tracksuit on a sports court', 'faces', 'height' => 2076],
        'vintage-prints' => ['photo-1452587925148-ce544e77e70d', 'Prints and notes', 'Vintage camera with printed photos lying on an old map', 'height' => 1125],
        'wanaka' => ['photo-1494500764479-0c8f2919a3d8', 'The Wanaka tree', 'Lone willow tree standing in Lake Wanaka at dusk', 'height' => 1000],
        'wave' => ['photo-1500375592092-40eb2168fd21', 'Breaking wave', 'Close-up of a wave breaking at dusk', 'height' => 2247],
        'wave-aerial' => ['photo-1505142468610-359e7d316be0', 'Shoreline', 'Aerial view of a wave rolling onto a sandy shore', 'height' => 2670],
        'white-building' => ['photo-1487958449943-2429e8be8625', 'White angles', 'White angular building against a pale sky', 'height' => 1000],
        'yellow-glasses' => ['photo-1469334031218-e382a71b716b', 'Yellow', 'Woman with round glasses in front of a yellow wall', 'faces', 'height' => 1000],
        'yosemite' => ['photo-1426604966848-d7adac402bff', 'Granite and meadow', 'Granite wall rising above a green meadow in Yosemite', 'height' => 1000],
    ];

    private string $element;
    private string $journalId;
    private string $logoFile;
    private string $portfolioId;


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
            'name' => 'About',
            'title' => 'About Noor Halden | Photographer in Copenhagen',
            'path' => 'about',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'I take pictures *slowly*',
                'subtitle' => 'About',
                'text' => 'I am Noor, a photographer in Copenhagen. For twelve years I have photographed people, weddings and wild places, always in available light and always without hurry.',
                'buttons' => [
                    ['label' => 'Book a shoot', 'url' => '/contact'],
                    ['label' => 'Portfolio', 'url' => '/portfolio'],
                ],
                'files' => [
                    ['id' => $this->img( 'camera-toss' ), 'type' => 'file'],
                    ['id' => $this->img( 'vintage-prints' ), 'type' => 'file'],
                    ['id' => $this->img( 'camera-sun' ), 'type' => 'file'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'studio' ), 'type' => 'file'],
                'position' => 'grid-start',
                'ratio' => '1-1',
                'text' => "## Patience is my *best lens*\n\nMost good pictures happen in the minutes after people stop posing. That is why I plan generous time for every session, talk more than I shoot at first and wait for the light to do its work.\n\nI grew up on the west coast of Jutland, where the weather changes every ten minutes. It taught me to love fog, rain and the short moment when the sun breaks through.",
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'layout' => 'figures',
                'cards' => [
                    ['title' => '12', 'text' => 'Years behind the camera'],
                    ['title' => '140+', 'text' => 'Weddings photographed'],
                    ['title' => '31', 'text' => 'Countries with a camera'],
                    ['title' => '4', 'text' => 'Solo exhibitions'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'How I got here',
                'layout' => 'vertical',
                'items' => [
                    ['label' => '2014', 'title' => 'A borrowed film camera', 'text' => 'My first roll of film was shot on a beach in Hvide Sande. Three frames were sharp, one of them is still on my wall.'],
                    ['label' => '2017', 'title' => 'Assistant in Berlin', 'text' => 'Two years assisting fashion and portrait photographers taught me how to shape light and how to make people feel at ease.'],
                    ['label' => '2019', 'title' => 'My own studio', 'text' => 'Back in Copenhagen, I opened a small daylight studio in Kødbyen and photographed my first wedding.'],
                    ['label' => '2025', 'title' => 'Northern Quiet', 'text' => 'My landscape series was shown at Fotografisk Center and published as a small book.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'What is in my bag',
                'columns' => '3',
                'cards' => [
                    ['title' => 'Two quiet bodies', 'text' => 'Two mirrorless cameras with silent shutters, so ceremonies and portraits stay calm.', 'file' => ['id' => $this->img( 'sony' ), 'type' => 'file']],
                    ['title' => 'Fast primes', 'text' => 'A 35mm, a 50mm and an 85mm. Fixed lenses make me move and think about every frame.', 'file' => ['id' => $this->img( 'cine-lens' ), 'type' => 'file']],
                    ['title' => 'One reflector', 'text' => 'No flash at weddings. A simple reflector shapes the window light for portraits.', 'file' => ['id' => $this->img( 'hands-canon' ), 'type' => 'file']],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'People often ask me',
                'items' => [
                    ['title' => 'Do you travel for shoots?', 'text' => 'Yes, gladly. Anywhere in Denmark is included in the price, and I travel across Europe for weddings and editorial work.'],
                    ['title' => 'Do you edit every photo?', 'text' => 'Every photo you receive is colour graded by hand. I don\'t use presets or retouch skin beyond small blemishes unless you ask.'],
                    ['title' => 'Can I buy prints of your landscapes?', 'text' => 'Yes. Prints from the Northern Quiet series are available as signed archival prints in three sizes. Write me for the price list.'],
                ],
            ]],
            $this->booking(),
        ], $home );

        return $this;
    }


    /**
     * Creates the contact page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addContact( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Contact',
            'title' => 'Book a Shoot | Noor Halden Photography',
            'path' => 'contact',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Let\'s make *something honest*',
                'subtitle' => 'Contact',
                'text' => 'Tell me about your plans, your date and what matters to you. I reply within two working days, usually with a few questions and a first idea.',
                'files' => [
                    ['id' => $this->img( 'hands-canon' ), 'type' => 'file'],
                ],
            ]],
            ['id' => 'booking', 'type' => 'contact', 'group' => 'main', 'data' => [
                'title' => 'Book a shoot',
                'description' => 'The more you tell me, the better I can prepare. Your details are only used to answer your request.',
                'inputs' => [
                    ['field' => 'name', 'required' => true, 'input' => 'text'],
                    ['field' => 'email', 'required' => true, 'input' => 'text'],
                    ['field' => 'Type of shoot', 'required' => true, 'input' => 'select', 'options' => "Portrait session\nWedding\nCommercial or editorial\nSomething else"],
                    ['field' => 'Date and place', 'required' => false, 'input' => 'text'],
                    ['field' => 'Tell me about your plans', 'required' => true, 'input' => 'textarea'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Before you write',
                'items' => [
                    ['title' => 'How far ahead should I book?', 'text' => 'Portrait sessions two to four weeks ahead. Weddings in summer are often booked a year in advance, so write as early as you can.'],
                    ['title' => 'Can we meet first?', 'text' => 'Of course. Come by the studio in Kødbyen for a coffee or we talk on a video call, whatever suits you.'],
                    ['title' => 'How do I reserve my date?', 'text' => 'With a signed agreement and a deposit of 30 percent. The rest is due two weeks before the shoot.'],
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
            'title' => 'Imprint | Noor Halden Photography',
            'path' => 'imprint',
            'type' => 'page',
            'status' => 2,
        ], [
            ['id' => Utils::uid(), 'type' => 'text', 'group' => 'main', 'data' => [
                'text' => "# Imprint\n\n**Noor Halden Photography**\nNoor Halden\nHalmtorvet 12\n1700 Copenhagen V\nDenmark\n\nEmail: studio@noorhalden.example\nTelephone: +45 31 22 48 90\nCVR: 12 34 56 78\n\n## Copyright\n\nAll photos on this website are protected by copyright. Using them without written permission is not allowed.\n\nThis is a demo website for the Shutter theme. Noor Halden is a fictional photographer, the people named are not real and the photos are from Unsplash.",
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
            'name' => 'Blue hour at Moraine Lake',
            'title' => 'Ten Minutes of Blue Hour at Moraine Lake',
            'path' => 'blue-hour-at-moraine-lake',
        ], 'Ten minutes of *blue hour* at Moraine Lake',
            "I almost packed up. The sunrise I had waited for never came, the clouds were flat and grey and my fingers had stopped working an hour ago. Then, just before seven, the clouds lifted for ten minutes and the whole valley turned blue.\n\nThis is the story of that morning, what I had planned, what I changed on the spot and the settings behind the photo that opened my Northern Quiet series.",
            'moraine',
            [
                'file' => ['id' => $this->img( 'jetty' ), 'type' => 'file'],
                'title' => 'The *second* frame',
                'text' => 'The famous view is from the rock pile. I liked the quieter angle from the shore, where the water was still enough to hold the whole reflection.',
                'camera' => 'Fujifilm GFX 100S',
                'lens' => 'GF 32–64mm f/4',
                'settings' => '4s · f/11 · ISO 100',
                'location' => 'Moraine Lake, Canada',
                'year' => '2025',
                'layout' => 'full',
            ],
            "## How I planned it\n\nI checked the cloud cover forecast every evening for a week and picked the morning with high clouds and no wind. I arrived at five, an hour before the first light, set up the tripod and composed in the dark.\n\n## What I would tell you\n\n- Stay twenty minutes longer than you think you should\n- Look behind you, the best light is often in the other direction\n- Bring a thermos and gloves you can operate the camera with",
            ['moraine', 'jetty', 'alps', 'himalaya', 'pastel-mountains'],
            'filmstrip',
        );

        $this->post( $journal, [
            'name' => 'What 140 weddings taught me',
            'title' => 'What 140 Weddings Taught Me',
            'path' => 'what-140-weddings-taught-me',
        ], 'What *140 weddings* taught me',
            "After twelve seasons of weddings I have seen ceremonies in barns, on beaches and in the rain. The best days had nothing to do with budget. They had time, good light and couples who trusted that the important moments would happen anyway.\n\nHere are the things I tell every couple at our first coffee.",
            'rings-bouquet',
            [
                'file' => ['id' => $this->img( 'hands' ), 'type' => 'file'],
                'title' => 'The quiet *in between*',
                'text' => 'My favourite photos of most weddings are the ones nobody planned: a hand on a back, a look across the table, the walk between two places.',
                'camera' => 'Sony A7 IV',
                'lens' => 'FE 35mm f/1.4 GM',
                'settings' => '1/1000s · f/2 · ISO 200',
                'location' => 'Tisvildeleje, Denmark',
                'year' => '2024',
                'layout' => 'split',
            ],
            "## Plan for light, not for the clock\n\nAsk your photographer when the sun sets on your date and plan the couple portraits for the hour before. Twenty minutes in golden light beat an hour at noon.\n\n## Keep family photos short\n\n- Write a list of eight to ten groups, no more\n- Name one person who knows everyone and gathers them\n- Do them right after the ceremony, while everyone is still there\n\n## Let the day be yours\n\nThe photos are better when you forget them. Hire someone you trust, then stop thinking about the camera.",
            ['petals', 'groom', 'chairs', 'bouquet', 'beach-veil', 'peonies', 'hills'],
            'masonry',
        );

        return $this;
    }


    /**
     * Creates the portfolio page and its series below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addPortfolio( PageView $home ) : static
    {
        $portfolio = $this->page( [
            'id' => $this->portfolioId,
            'lang' => 'en',
            'name' => 'Portfolio',
            'title' => 'Portfolio: Portraits, Weddings and Landscapes | Noor Halden',
            'path' => 'portfolio',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Twelve years in *frames*',
                'subtitle' => 'Portfolio',
                'text' => 'Portraits, weddings, fashion stories, cities and landscapes. Pick a category or open a series to see the whole story.',
            ]],
            ['id' => Utils::uid(), 'type' => 'shutter::series', 'group' => 'main', 'data' => [
                'layout' => 'grid',
                'filter' => true,
                'items' => [
                    $this->series( 'moraine', 'Northern Quiet', 'Landscape', '2025', '/northern-quiet' ),
                    $this->series( 'studio-blonde', 'Window Light', 'Portrait', '2026', '/window-light' ),
                    $this->series( 'beach-veil', 'Two by the Sea', 'Wedding', '2025', '/two-by-the-sea' ),
                    $this->series( 'glass-towers', 'Concrete Poems', 'City', '2024', '/concrete-poems' ),
                    $this->series( 'golden', 'Golden Hour', 'Portrait', '2025' ),
                    $this->series( 'pink-backdrop', 'Studio Colour', 'Fashion', '2025' ),
                    $this->series( 'autumn-lake', 'Autumn Vows', 'Wedding', '2024' ),
                    $this->series( 'milky-way', 'After Midnight', 'Landscape', '2023' ),
                    $this->series( 'yellow-glasses', 'Yellow', 'Fashion', '2024' ),
                    $this->series( 'rialto', 'Venice Before Breakfast', 'City', '2023' ),
                    $this->series( 'beanie', 'Rooftops', 'Portrait', '2024' ),
                    $this->series( 'mcway', 'Big Sur', 'Landscape', '2024' ),
                ],
            ]],
            $this->booking(),
        ], $home );

        $this->page( [
            'lang' => 'en',
            'name' => 'Northern Quiet',
            'title' => 'Northern Quiet: Landscape Series | Noor Halden',
            'path' => 'northern-quiet',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Northern *Quiet*',
                'subtitle' => 'Landscape · 2025',
                'text' => 'Three winters of early mornings at mountain lakes, in fog and above the clouds. A series about waiting, and about the light that rewards it.',
                'background' => ['id' => $this->wide( 'moraine' ), 'type' => 'file'],
                'background-animation' => 'zoom',
            ]],
            ['id' => Utils::uid(), 'type' => 'shutter::frame', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'alps' ), 'type' => 'file'],
                'title' => 'A sea of *clouds*',
                'text' => 'The valley disappeared under the clouds an hour before sunset. I climbed another two hundred metres to get above them and had twenty minutes before the light was gone.',
                'camera' => 'Fujifilm GFX 100S',
                'lens' => 'GF 100–200mm f/5.6',
                'settings' => '1/250s · f/8 · ISO 200',
                'location' => 'Dolomites, Italy',
                'year' => '2024',
                'layout' => 'full',
            ]],
            ['id' => Utils::uid(), 'type' => 'shutter::gallery', 'group' => 'main', 'data' => [
                'title' => 'The *series*',
                'text' => 'Twelve frames from the exhibition at Fotografisk Center. Click a photo to see it full size.',
                'layout' => 'masonry',
                'files' => $this->files( ['cliffs', 'fog-forest', 'jetty', 'himalaya', 'lone-figure', 'pastel-mountains', 'yosemite', 'seashore', 'wave-aerial', 'milky-way', 'wave', 'galaxy'] ),
            ]],
            ['id' => Utils::uid(), 'type' => 'shutter::frame', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'lone-figure' ), 'type' => 'file'],
                'title' => 'Scale',
                'text' => 'A friend walked out onto the rock while I was changing lenses. Without a person, the valley looked small. With one, it finally felt as big as it was.',
                'camera' => 'Fujifilm GFX 100S',
                'lens' => 'GF 32–64mm f/4',
                'settings' => '1/125s · f/9 · ISO 400',
                'location' => 'Faroe Islands',
                'year' => '2025',
                'layout' => 'split',
            ]],
            $this->booking(),
        ], $portfolio );

        $this->page( [
            'lang' => 'en',
            'name' => 'Window Light',
            'title' => 'Window Light: Portrait Series | Noor Halden',
            'path' => 'window-light',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Window *Light*',
                'subtitle' => 'Portrait · 2026',
                'text' => 'One north-facing window, one reflector and as much time as people needed to forget the camera. Portraits of friends, neighbours and strangers who said yes.',
                'buttons' => [
                    ['label' => 'Book a portrait session', 'url' => '/contact'],
                ],
                'files' => [
                    ['id' => $this->img( 'studio-blonde' ), 'type' => 'file'],
                    ['id' => $this->img( 'low-key' ), 'type' => 'file'],
                    ['id' => $this->img( 'blue-light' ), 'type' => 'file'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'shutter::gallery', 'group' => 'main', 'data' => [
                'title' => 'Faces',
                'layout' => 'justified',
                'files' => $this->files( ['laughing', 'man-marble', 'red-lake', 'teal-frame', 'curly-hat', 'magenta', 'hoodie', 'forest-road', 'golden', 'beanie'] ),
            ]],
            ['id' => Utils::uid(), 'type' => 'shutter::frame', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'teal-frame' ), 'type' => 'file'],
                'title' => 'The *second* laugh',
                'text' => 'The first laugh is always for the camera. I keep talking and wait for the second one, the one that is for the person in front of you.',
                'camera' => 'Sony A7 IV',
                'lens' => 'FE 85mm f/1.8',
                'settings' => '1/320s · f/2.2 · ISO 400',
                'location' => 'Studio Kødbyen, Copenhagen',
                'year' => '2026',
                'layout' => 'split',
            ]],
            $this->booking(),
        ], $portfolio );

        $this->page( [
            'lang' => 'en',
            'name' => 'Two by the Sea',
            'title' => 'Two by the Sea: Wedding Photography | Noor Halden',
            'path' => 'two-by-the-sea',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Two by *the Sea*',
                'subtitle' => 'Wedding · 2025',
                'text' => 'Weddings on beaches, in hills and by lakes. I photograph the whole day as one story, from the nervous morning to the last dance.',
                'background' => ['id' => $this->wide( 'hills' ), 'type' => 'file'],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'groom' ), 'type' => 'file'],
                'position' => 'grid-end',
                'ratio' => '1-1',
                'text' => "## Honest, not *staged*\n\nI don't direct your day. I stay close, quiet and in the background, and only step in for the portraits and the family photos you asked for.\n\nYou get every good photo of the day, usually between 600 and 900, colour graded by hand and delivered in a private online gallery within four weeks.",
            ]],
            ['id' => Utils::uid(), 'type' => 'shutter::gallery', 'group' => 'main', 'data' => [
                'title' => 'From the *day*',
                'layout' => 'masonry',
                'files' => $this->files( ['petals', 'rings-bouquet', 'chairs', 'beach-veil', 'hands', 'bouquet', 'autumn-lake', 'peonies', 'hills'] ),
            ]],
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'A wedding day with me',
                'layout' => 'vertical',
                'items' => [
                    ['label' => 'Morning', 'title' => 'Getting ready', 'text' => 'Details, nerves and the first look in the mirror. I arrive two hours before the ceremony.'],
                    ['label' => 'Noon', 'title' => 'The ceremony', 'text' => 'Silent shutter, no flash and no running around. You won\'t notice me.'],
                    ['label' => 'Golden hour', 'title' => 'Just the two of you', 'text' => 'Twenty minutes away from the party, in the best light of the day.'],
                    ['label' => 'Evening', 'title' => 'Speeches and the first dance', 'text' => 'I stay until the dance floor is full and the party has its own life.'],
                ],
            ]],
            $this->booking(),
        ], $portfolio );

        $this->page( [
            'lang' => 'en',
            'name' => 'Concrete Poems',
            'title' => 'Concrete Poems: City Series | Noor Halden',
            'path' => 'concrete-poems',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Concrete *Poems*',
                'subtitle' => 'City · 2024',
                'text' => 'Two weeks in Chicago and New York, looking up. Lines, reflections and the short moment when a city of millions feels completely still.',
                'background' => ['id' => $this->wide( 'looking-up' ), 'type' => 'file'],
            ]],
            ['id' => Utils::uid(), 'type' => 'shutter::gallery', 'group' => 'main', 'data' => [
                'title' => 'The *contact strip*',
                'text' => 'Scroll sideways through the series like through a strip of negatives.',
                'layout' => 'filmstrip',
                'files' => $this->files( ['glass-towers', 'skyline', 'white-building', 'avenue', 'chicago-dusk', 'chicago', 'rialto'] ),
            ]],
            ['id' => Utils::uid(), 'type' => 'shutter::frame', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'chicago' ), 'type' => 'file'],
                'title' => 'The *grid*',
                'text' => 'From thirty floors up, the streets turn into a pattern and the people disappear. I came back three evenings in a row until the light hit only the tops of the towers.',
                'camera' => 'Leica Q2',
                'lens' => 'Summilux 28mm f/1.7',
                'settings' => '1/500s · f/5.6 · ISO 100',
                'location' => 'Chicago, USA',
                'year' => '2024',
                'layout' => 'full',
            ]],
            $this->booking(),
        ], $portfolio );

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
            'title' => 'Privacy Policy | Noor Halden Photography',
            'path' => 'privacy',
            'type' => 'page',
            'status' => 2,
        ], [
            ['id' => Utils::uid(), 'type' => 'text', 'group' => 'main', 'data' => [
                'text' => "# Privacy policy\n\nI take the protection of your personal data seriously and process it only in accordance with the General Data Protection Regulation (GDPR).\n\n## Who is responsible\n\nNoor Halden, Halmtorvet 12, 1700 Copenhagen V, Denmark, studio@noorhalden.example\n\n## Booking requests\n\nIf you send a request through the contact form, I store your name, email address and the details you give me to answer your request and prepare the shoot. Requests that don't lead to a booking are deleted after six months.\n\n## Photos of you\n\nPhotos from your shoot are only published in my portfolio or on social media with your written consent. You can withdraw your consent at any time.\n\n## Server log files\n\nMy hosting provider stores technical access data such as IP address, date and time of access and browser type for up to seven days to keep the website secure.\n\n## Your rights\n\nYou have the right to information, correction, deletion and restriction of processing of your data, as well as the right to object and to data portability. You can also complain to the Danish Data Protection Agency (Datatilsynet).",
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the services page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addServices( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Services',
            'title' => 'Services and Prices: Portraits, Weddings, Commercial | Noor Halden',
            'path' => 'services',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Photography with *time to breathe*',
                'subtitle' => 'Services',
                'text' => 'Clear packages, no hidden costs and always enough time to get it right. Every package includes hand-graded photos in a private online gallery.',
                'background' => ['id' => $this->wide( 'studio' ), 'type' => 'file'],
            ]],
            ['id' => 'packages', 'type' => 'pricing', 'group' => 'main', 'data' => [
                'title' => 'Packages',
                'text' => 'Prices include VAT and travel within Denmark. For weddings abroad I charge travel and one night of accommodation at cost.',
                'items' => [
                    [
                        'name' => 'Portrait session',
                        'prices' => [['id' => 'portrait', 'amount' => 450, 'label' => '€450']],
                        'text' => 'For individuals, couples, families and new headshots.',
                        'features' => "- Two hours in the studio or outdoors\n- Help with outfits and location\n- 25 graded photos of your choice\n- Online gallery within ten days",
                        'file' => ['id' => $this->img( 'golden' ), 'type' => 'file'],
                        'url' => '/contact',
                        'button' => 'Book a session',
                    ],
                    [
                        'name' => 'Wedding day',
                        'prices' => [['id' => 'wedding', 'amount' => 3200, 'label' => '€3,200']],
                        'text' => 'The whole story of your day, from getting ready to the first dance.',
                        'features' => "- Up to ten hours of coverage\n- Meeting and timeline planning\n- 600 to 900 graded photos\n- Online gallery within four weeks\n- Fine art album option",
                        'file' => ['id' => $this->img( 'petals' ), 'type' => 'file'],
                        'url' => '/contact',
                        'button' => 'Check my date',
                        'highlight' => true,
                        'badge' => 'Most booked',
                    ],
                    [
                        'name' => 'Commercial & editorial',
                        'prices' => [['id' => 'commercial', 'amount' => 1400, 'label' => 'from €1,400', 'unit' => 'per day']],
                        'text' => 'Fashion stories, campaigns, portraits for magazines and brands.',
                        'features' => "- Concept and moodboard\n- Studio or location\n- Retouching of selected images\n- Usage rights by agreement",
                        'file' => ['id' => $this->img( 'teal-wall' ), 'type' => 'file'],
                        'url' => '/contact',
                        'button' => 'Request a quote',
                    ],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'From first message to final gallery',
                'layout' => 'horizontal',
                'items' => [
                    ['label' => 'Step 1', 'title' => 'Your message', 'text' => 'Tell me about your plans. I reply within two working days.'],
                    ['label' => 'Step 2', 'title' => 'Coffee or call', 'text' => 'We get to know each other and plan the shoot together.'],
                    ['label' => 'Step 3', 'title' => 'The shoot', 'text' => 'Relaxed, unhurried and in the best light we can find.'],
                    ['label' => 'Step 4', 'title' => 'Your gallery', 'text' => 'Hand-graded photos to download, share and print.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'table', 'group' => 'main', 'data' => [
                'title' => 'Extras',
                'header' => 'row',
                'table' => [
                    ['Extra', 'Details', 'Price'],
                    ['Second photographer', 'For weddings with more than 100 guests', '€800'],
                    ['Engagement session', 'One hour, a month or two before the wedding', '€300'],
                    ['Fine art album', '30 × 30 cm, linen cover, 40 pages', 'from €650'],
                    ['Archival prints', 'Signed, on cotton paper, three sizes', 'from €120'],
                    ['Express delivery', 'Gallery within five working days', '€250'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Questions about prices',
                'items' => [
                    ['title' => 'Can I get the raw files?', 'text' => 'No. The way I grade the photos is part of my work. You get every good photo in full resolution as JPEG.'],
                    ['title' => 'Can we pay in instalments?', 'text' => 'Yes. After the deposit you can split the rest into monthly payments until two weeks before the wedding.'],
                    ['title' => 'What if it rains?', 'text' => 'Then we use it. Rain, fog and grey skies make some of the most beautiful pictures. For portraits we can also move the date.'],
                ],
            ]],
            $this->booking(),
        ], $home );

        return $this;
    }


    /**
     * Returns the booking call to action element.
     *
     * @return array<string, mixed> CTA content element
     */
    protected function booking() : array
    {
        return ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
            'title' => 'Have a story *worth keeping*?',
            'text' => 'I take on a limited number of weddings and portrait sessions every year, so each one gets the time it deserves. Tell me about yours.',
            'buttons' => [
                ['label' => 'Book a shoot', 'url' => '/contact'],
                ['label' => 'Services & prices', 'url' => '/services'],
            ],
        ]];
    }


    /**
     * Creates the shared footer element and returns its ID.
     *
     * @return string Element ID
     */
    protected function element() : string
    {
        return $this->element ??= $this->saveElement( 'cards', 'Noor Halden footer', ['columns' => '4', 'cards' => [
            ['title' => 'Series', 'text' => "- [Northern Quiet](/northern-quiet)\n- [Window Light](/window-light)\n- [Two by the Sea](/two-by-the-sea)\n- [Concrete Poems](/concrete-poems)"],
            ['title' => 'Studio', 'text' => "- [About](/about)\n- [Journal](/journal)\n- [Services & prices](/services)"],
            ['title' => 'Legal', 'text' => "- [Imprint](/imprint)\n- [Privacy](/privacy)"],
            ['title' => 'Prints', 'text' => "Signed archival prints from the Northern Quiet series.\n\n[Ask for the price list](/contact)"],
        ]] );
    }


    /**
     * Returns the ID of the primary image.
     *
     * @return string File ID
     */
    protected function file() : string
    {
        return $this->img( 'wanaka' );
    }


    /**
     * Returns the gallery file references for the given PHOTOS keys.
     *
     * @param array<int, string> $keys PHOTOS keys
     * @return array<int, array<string, string>> File references
     */
    protected function files( array $keys ) : array
    {
        return array_map( fn( $key ) => ['id' => $this->img( $key ), 'type' => 'file'], $keys );
    }


    /**
     * Returns the Noor Halden home page.
     *
     * @return PageView Home page
     */
    protected function home() : PageView
    {
        $elementId = $this->element();
        $fileId = $this->file();
        $photoId = $this->cropped( 'camera-toss', 600, 600 );

        $config = [
            'website' => Validation::entry( 'website', ['title' => 'Noor Halden Photography'], 'config' ),
        ] + $this->logos( $this->logoFile() ) + [
            'shutter::studio' => [
                'type' => 'shutter::studio',
                'files' => [$photoId],
                'data' => [
                    'name' => 'Noor Halden',
                    'specialty' => 'Portraits, weddings & landscapes',
                    'photo' => ['id' => $photoId, 'type' => 'file'],
                    'bio' => 'Photographer in Copenhagen. Quiet, honest pictures in natural light since 2014.',
                    'locality' => 'Copenhagen',
                    'country' => 'Denmark',
                    'email' => 'studio@noorhalden.example',
                    'telephone' => '+45 31 22 48 90',
                    'booking' => '/contact',
                    'availability' => 'Booking weddings for 2027',
                    'profiles' => [
                        ['label' => 'Instagram', 'url' => 'https://www.instagram.com/'],
                        ['label' => 'Behance', 'url' => 'https://www.behance.net/'],
                        ['label' => 'Vimeo', 'url' => 'https://vimeo.com/'],
                    ],
                ],
            ],
        ];

        $content = [
            ['id' => Utils::uid(), 'type' => 'shutter::showcase', 'group' => 'main', 'data' => [
                'subtitle' => 'Photographer · Copenhagen',
                'title' => 'Light, *held still*',
                'text' => 'Portraits, weddings and landscapes by Noor Halden. Quiet, honest pictures made in natural light and without hurry.',
                'buttons' => [
                    ['label' => 'View portfolio', 'url' => '/portfolio'],
                    ['label' => 'Book a shoot', 'url' => '/contact'],
                ],
                'files' => [
                    ['id' => $this->wide( 'alps' ), 'type' => 'file'],
                    ['id' => $this->wide( 'lone-figure' ), 'type' => 'file'],
                    ['id' => $this->wide( 'wanaka' ), 'type' => 'file'],
                    ['id' => $this->wide( 'hills' ), 'type' => 'file'],
                    ['id' => $this->wide( 'mcway' ), 'type' => 'file'],
                    ['id' => $this->wide( 'milky-way' ), 'type' => 'file'],
                ],
                'interval' => '6',
            ]],
            ['id' => Utils::uid(), 'type' => 'shutter::series', 'group' => 'main', 'data' => [
                'title' => 'Selected *series*',
                'text' => 'Four stories from the last two years. Each series is shown in full on its own page.',
                'layout' => 'editorial',
                'filter' => false,
                'items' => [
                    $this->series( 'moraine', 'Northern Quiet', 'Landscape', '2025', '/northern-quiet' ),
                    $this->series( 'studio-blonde', 'Window Light', 'Portrait', '2026', '/window-light' ),
                    $this->series( 'beach-veil', 'Two by the Sea', 'Wedding', '2025', '/two-by-the-sea' ),
                    $this->series( 'glass-towers', 'Concrete Poems', 'City', '2024', '/concrete-poems' ),
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'shutter::frame', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'wanaka' ), 'type' => 'file'],
                'title' => 'The tree that *waits*',
                'text' => 'Everyone photographs the Wanaka tree. I went back on four evenings until the wind dropped, the water turned to glass and the last light stayed on the mountains behind it.',
                'camera' => 'Fujifilm GFX 100S',
                'lens' => 'GF 32–64mm f/4',
                'settings' => '30s · f/11 · ISO 100',
                'location' => 'Lake Wanaka, New Zealand',
                'year' => '2025',
                'layout' => 'split',
            ]],
            ['id' => Utils::uid(), 'type' => 'shutter::gallery', 'group' => 'main', 'data' => [
                'title' => 'Recent *frames*',
                'text' => 'A few favourites from the last months. Click a photo to see it full size.',
                'layout' => 'justified',
                'files' => $this->files( ['laughing', 'cliffs', 'petals', 'tracksuit', 'skyline', 'red-lake', 'jetty', 'hair-motion', 'peonies', 'pastel-mountains'] ),
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'layout' => 'figures',
                'cards' => [
                    ['title' => '12', 'text' => 'Years behind the camera'],
                    ['title' => '140+', 'text' => 'Weddings photographed'],
                    ['title' => '31', 'text' => 'Countries with a camera'],
                    ['title' => '4', 'text' => 'Solo exhibitions'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'testimonial', 'group' => 'main', 'data' => [
                'title' => 'Kind words',
                'items' => $this->reviews(),
            ]],
            $this->booking(),
            ['id' => Utils::uid(), 'type' => 'reference', 'refid' => $elementId, 'group' => 'footer'],
        ];

        $meta = [
            'meta-tags' => Validation::entry( 'meta-tags', [
                'description' => 'Noor Halden is a portrait, wedding and landscape photographer in Copenhagen making quiet, honest pictures in natural light.',
                'keywords' => 'photographer Copenhagen, wedding photographer, portrait photographer, landscape photography, photography portfolio',
            ], 'meta' ),
            'social-media' => Validation::entry( 'social-media', [
                'title' => 'Noor Halden Photography',
                'description' => 'Light, held still. Portraits, weddings and landscapes from Copenhagen.',
                'file' => ['id' => $fileId, 'type' => 'file'],
            ], 'meta' ),
        ];

        return $this->saveRoot( 'Noor Halden | Portrait, Wedding & Landscape Photographer in Copenhagen', $config, $meta, $content, $elementId, $fileId );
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
            'title' => 'Journal: Stories Behind the Pictures | Noor Halden',
            'path' => 'journal',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Notes from *the field*',
                'subtitle' => 'Journal',
                'text' => 'The stories behind the pictures, the settings I used and the honest advice I give to friends.',
                'background' => ['id' => $this->wide( 'vintage-prints' ), 'type' => 'file'],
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
     * Creates the Noor Halden SVG logo and returns its file ID.
     *
     * @return string File ID
     */
    protected function logoFile() : string
    {
        if( !isset( $this->logoFile ) )
        {
            $svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 280 64" role="img" aria-labelledby="title desc">
  <title id="title">Noor Halden Photography logo</title>
  <desc id="desc">Red recording dot beside the Noor Halden wordmark with a thin rule and the word photography</desc>
  <style>@media (prefers-color-scheme: dark) { .ink { fill: #EDEAE4 } .rule { stroke: #EDEAE4 } .dot { fill: #E0553F } }</style>
  <circle class="dot" cx="7" cy="24" r="5" fill="#B3261E"/>
  <text class="ink" x="22" y="34" fill="#141414" font-family="'Helvetica Neue', Helvetica, Arial, sans-serif" font-size="28" font-weight="500" letter-spacing="5">NOOR HALDEN</text>
  <path class="rule" d="M22 44.5h40" stroke="#141414" stroke-width="1"/>
  <text class="ink" x="70" y="48" fill="#141414" font-family="ui-monospace, Menlo, Consolas, monospace" font-size="10" letter-spacing="4.2">PHOTOGRAPHY</text>
</svg>
SVG;

            $this->logoFile = $this->svgFile(
                $svg,
                'noor-halden-logo.svg',
                'Noor Halden Photography logo',
                'Red recording dot beside the Noor Halden wordmark with a thin rule and the word photography',
            );
        }

        return $this->logoFile;
    }


    /**
     * Creates a Shutter demo page below the given parent and returns it.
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

        return $this->savePage( $data, $content, $parent, $elementId, $fileId, $footer, 'Noor Halden, photographer, Copenhagen, portrait photography, wedding photography, landscape photography' );
    }


    /**
     * Builds the Shutter demo page tree.
     */
    protected function pages() : void
    {
        $this->journalId = (string) Str::uuid7();
        $this->portfolioId = (string) Str::uuid7();
        $home = $this->home();

        $this->addPortfolio( $home )
            ->addAbout( $home )
            ->addServices( $home )
            ->addJournal( $home )
            ->addContact( $home )
            ->addImprint( $home )
            ->addPrivacy( $home );
    }


    /**
     * Creates a journal post below the journal page.
     *
     * @param PageView $parent Journal page
     * @param array<string, string> $data Page name, title and path
     * @param string $title Article headline
     * @param string $text Article introduction
     * @param string $cover PHOTOS key of the cover image
     * @param array<string, mixed> $frame Data of the featured frame
     * @param string $body Markdown text below the frame
     * @param array<int, string> $photos PHOTOS keys of the gallery items
     * @param string $layout Gallery layout
     * @return PageView Created page
     */
    protected function post( PageView $parent, array $data, string $title, string $text, string $cover,
        array $frame, string $body, array $photos, string $layout ) : PageView
    {
        return $this->page( $data + [
            'lang' => 'en',
            'type' => 'blog',
            'status' => 2,
        ], [
            $this->article( $title, $text, $this->img( $cover ) ),
            ['id' => Utils::uid(), 'type' => 'shutter::frame', 'group' => 'main', 'data' => $frame],
            ['id' => Utils::uid(), 'type' => 'text', 'group' => 'main', 'data' => ['text' => $body]],
            ['id' => Utils::uid(), 'type' => 'shutter::gallery', 'group' => 'main', 'data' => [
                'title' => 'More from *the shoot*',
                'layout' => $layout,
                'files' => $this->files( $photos ),
            ]],
            $this->booking(),
        ], $parent );
    }


    /**
     * Returns the client testimonials.
     *
     * @return array<int, array<string, string>> Testimonial items
     */
    protected function reviews() : array
    {
        return [
            ['name' => 'Ida & Mikkel', 'role' => 'Wedding in Tisvildeleje', 'text' => 'We forgot Noor was there, and then we saw the photos and cried. Every look and every laugh of the day is in that gallery.'],
            ['name' => 'Sofie Lund', 'role' => 'Portrait session', 'text' => 'I hate being photographed. After ten minutes of talking I didn\'t care anymore, and these are the first portraits of me I actually like.'],
            ['name' => 'Jonas Bach', 'role' => 'Art director, Nordform Magazine', 'text' => 'Calm on set, fast in delivery and a very sure eye for light. Noor is the first name on our list for every portrait story.'],
        ];
    }


    /**
     * Returns a portfolio series item.
     *
     * @param string $key PHOTOS key of the cover photo
     * @param string $title Series title
     * @param string $category Series category
     * @param string $year Year of the series
     * @param string|null $url Page of the series
     * @return array<string, mixed> Series item
     */
    protected function series( string $key, string $title, string $category, string $year, ?string $url = null ) : array
    {
        return array_filter( [
            'file' => ['id' => $this->img( $key ), 'type' => 'file'],
            'title' => $title,
            'category' => $category,
            'year' => $year,
            'url' => $url,
        ] );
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
