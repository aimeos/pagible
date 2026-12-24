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
 * Burrow theme demo for the fictional Hazel & Hound pet lodge in Munich.
 */
class BurrowDemo extends AbstractDemo
{
    /** @var array<string, string> Meta descriptions keyed by page path */
    protected const DESCRIPTIONS = [
        'boarding' => 'Dog and cat boarding in Munich: cosy rooms, garden suites and a quiet cat hotel at Hazel & Hound, with daily photo updates and carers on site day and night.',
        'day-care' => 'Doggy day care in Munich-Trudering: small play groups, a 4,000 m² meadow, rest times and a trial day at Hazel & Hound before your dog joins.',
        'visit' => 'Visit Hazel & Hound in Munich-Trudering: our story, the team, opening hours, directions and what to bring for the first stay.',
    ];

    /** Curated Unsplash photos used by the pet lodge demo */
    protected const PHOTOS = [
        'aussie' => ['photo-1587300003388-59208cc962cb', 'Australian shepherd', [
            'en' => 'Happy Australian shepherd with a white and brown coat at the beach',
            'de' => 'Fröhlicher Australian Shepherd mit weiß-braunem Fell am Strand',
        ], 'height' => 1000],
        'beagle' => ['photo-1543466835-00a7907e9de1', 'Beagle', [
            'en' => 'Smiling beagle with a black collar looking into the camera',
            'de' => 'Lächelnder Beagle mit schwarzem Halsband blickt in die Kamera',
        ], 'height' => 1125],
        'cat' => ['photo-1514888286974-6c03e2ca1dba', 'Curious cat', [
            'en' => 'Black and white cat resting its paws on a wooden ledge',
            'de' => 'Schwarz-weiße Katze stützt ihre Pfoten auf eine Holzkante',
        ], 'height' => 1032],
        'cat-lap' => ['photo-1596272875729-ed2ff7d6d9c5', 'Cat on a lap', [
            'en' => 'Relaxed cat lying on the lap of a person stroking it',
            'de' => 'Entspannte Katze liegt auf dem Schoß einer Person, die sie streichelt',
        ], 'height' => 1000],
        'friends' => ['photo-1450778869180-41d0601e046e', 'Dog and cat', [
            'en' => 'Ginger cat and a light-coloured dog cuddling on the grass',
            'de' => 'Rote Katze und heller Hund kuscheln im Gras',
        ], 'height' => 883],
        'golden' => ['photo-1558788353-f76d92427f16', 'Golden retriever', [
            'en' => 'Golden retriever with its tongue out in front of a blue background',
            'de' => 'Golden Retriever mit herausgestreckter Zunge vor blauem Hintergrund',
        ], 'height' => 1988],
        'hug' => ['photo-1522276498395-f4f68f7f8454', 'Hugging a dog', [
            'en' => 'Person hugging a happy dog outdoors',
            'de' => 'Person umarmt draußen einen fröhlichen Hund',
        ], 'height' => 1002],
        'kitten' => ['photo-1592194996308-7b43878e84a6', 'Playful kitten', [
            'en' => 'Tabby kitten reaching up with one paw',
            'de' => 'Getigertes Kätzchen streckt eine Pfote nach oben',
        ], 'height' => 2249],
        'meadow' => ['photo-1588943211346-0908a1fb0b01', 'Dog in the grass', [
            'en' => 'Long-haired dog rolling on its back in the grass with ears spread out',
            'de' => 'Langhaariger Hund wälzt sich mit ausgebreiteten Ohren auf dem Rücken im Gras',
        ], 'height' => 2000],
        'pair' => ['photo-1504595403659-9088ce801e29', 'Two dogs indoors', [
            'en' => 'White doodle and black labrador sitting side by side on a rug',
            'de' => 'Weißer Doodle und schwarzer Labrador sitzen nebeneinander auf einem Teppich',
        ], 'height' => 2250],
        'play' => ['photo-1548199973-03cce0bbc87b', 'Dogs playing', [
            'en' => 'Corgi and terrier running side by side along a sunny path',
            'de' => 'Corgi und Terrier laufen nebeneinander einen sonnigen Weg entlang',
        ], 'height' => 1001],
        'puppies' => ['photo-1525253086316-d0c936c814f8', 'Puppies', [
            'en' => 'Group of fluffy Australian shepherd puppies resting on steps',
            'de' => 'Gruppe flauschiger Australian-Shepherd-Welpen ruht auf Stufen',
        ], 'height' => 1000],
        'puppy' => ['photo-1576201836106-db1758fd1c97', 'Running puppy', [
            'en' => 'Golden retriever puppy running across a meadow in warm evening light',
            'de' => 'Golden-Retriever-Welpe läuft im warmen Abendlicht über eine Wiese',
        ], 'height' => 1000],
        'puppy-hands' => ['photo-1577175889968-f551f5944abd', 'Puppy in caring hands', [
            'en' => 'Small puppy held gently in two hands',
            'de' => 'Kleiner Welpe wird sanft in zwei Händen gehalten',
        ], 'height' => 1000],
        'run' => ['photo-1534361960057-19889db9621e', 'Dog running on grass', [
            'en' => 'Fluffy white dog running happily across a green lawn',
            'de' => 'Flauschiger weißer Hund rennt fröhlich über einen grünen Rasen',
        ], 'height' => 1000],
        'tabby' => ['photo-1574158622682-e40e69881006', 'Tabby cat', [
            'en' => 'Tabby cat with green eyes looking up in front of a blue background',
            'de' => 'Getigerte Katze mit grünen Augen blickt vor blauem Hintergrund nach oben',
        ], 'height' => 1500],
        'trail' => ['photo-1544568100-847a948585b9', 'Dog on a forest path', [
            'en' => 'Brown dog with its tongue out on a forest trail',
            'de' => 'Brauner Hund mit herausgestreckter Zunge auf einem Waldweg',
        ], 'height' => 1125],
    ];

    private string $element;
    private string $logoFile;


    /**
     * Creates the boarding page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addBoarding( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Boarding',
            'title' => 'Dog & Cat Boarding in Munich | Suites & Cat Hotel | Hazel & Hound',
            'path' => 'boarding',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Your holiday, *their* holiday',
                'subtitle' => 'Boarding for dogs & cats',
                'text' => 'Long walks, soft beds and people who know your pet by name. While you are away, we send a photo every evening so you can relax too.',
                'buttons' => [
                    ['label' => 'See our suites', 'url' => '#suites'],
                    ['label' => 'Cat hotel', 'url' => '#cats'],
                ],
                'files' => [
                    ['id' => $this->img( 'golden' ), 'type' => 'file'],
                    ['id' => $this->img( 'cat-lap' ), 'type' => 'file'],
                    ['id' => $this->img( 'puppy-hands' ), 'type' => 'file'],
                ],
            ]],
            ['id' => 'suites', 'type' => 'burrow::suites', 'group' => 'main', 'data' => [
                'subtitle' => 'For dogs',
                'title' => 'Suites for *sweet dreams*',
                'text' => 'Every room has underfloor heating, a raised bed and a door to its own covered run. Prices include three walks or play sessions a day, food and the evening photo.',
                'currency' => 'EUR',
                'items' => $this->suites(),
            ]],
            ['id' => 'cats', 'type' => 'burrow::suites', 'group' => 'main', 'data' => [
                'subtitle' => 'For cats',
                'title' => 'A quiet house just for *cats*',
                'text' => 'Our cat house is a separate building out of sight and smell of the dogs, with climbing walls, sunny windows and a carer who loves to sit and stroke.',
                'currency' => 'EUR',
                'items' => [
                    ['file' => ['id' => $this->img( 'tabby' ), 'type' => 'file'], 'name' => 'Cat apartment', 'size' => '3 m² on two levels', 'suitable' => '1–2 cats', 'text' => 'Cosy apartment with a hammock, hiding cave and window to the garden.', 'features' => "- Daily cuddle and play time\n- Your cat's usual food\n- Clean litter twice a day", 'price' => 22, 'unit' => 'per night', 'url' => '#booking', 'button' => 'Check availability'],
                    ['file' => ['id' => $this->img( 'cat' ), 'type' => 'file'], 'name' => 'Window loft', 'size' => '5 m² with climbing wall', 'suitable' => 'Up to 3 cats', 'text' => 'Bright loft with a sunny window seat for siblings who like to stay together.', 'features' => "- Climbing wall and scratching posts\n- Bird watching window\n- Evening photo update", 'price' => 32, 'unit' => 'per night', 'badge' => 'Only 4 lofts', 'url' => '#booking', 'button' => 'Check availability'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'A day at the lodge',
                'layout' => 'vertical',
                'items' => [
                    ['label' => '7:00', 'title' => 'Morning walk', 'text' => 'A relaxed round through the fields along the Hachinger Bach, followed by breakfast.'],
                    ['label' => '9:30', 'title' => 'Play time', 'text' => 'Small groups matched by size and temperament play on our fenced 4,000 m² meadow.'],
                    ['label' => '12:30', 'title' => 'Nap', 'text' => 'Quiet time in the suites with soft music. Most guests are asleep within minutes.'],
                    ['label' => '15:00', 'title' => 'Enrichment', 'text' => 'Sniffing games, puzzle toys or a training session, depending on what your dog enjoys.'],
                    ['label' => '18:00', 'title' => 'Dinner & photo', 'text' => 'Dinner as you know it from home, then we send you the photo of the day.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'table', 'group' => 'main', 'data' => [
                'title' => 'Extras',
                'header' => 'row',
                'table' => [
                    ['Service', 'Details', 'Price'],
                    ['Bath & brush', 'Before pick-up, with gentle shampoo', '€25'],
                    ['Extra walk', '45 minutes one-to-one in the woods', '€15'],
                    ['Medication', 'Tablets, drops or injections as prescribed', 'Free'],
                    ['Pet taxi', 'Pick-up and drop-off in Munich', 'from €19'],
                    ['Late check-out', 'Pick-up until 21:00', '€10'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Questions about boarding',
                'items' => [
                    ['title' => 'Which vaccinations does my pet need?', 'text' => 'Dogs need valid vaccinations against distemper, parvovirus, hepatitis, leptospirosis and rabies plus kennel cough. Cats need cat flu and cat disease. Please bring the vaccination certificate on the first day.'],
                    ['title' => 'Can I bring my own food and bed?', 'text' => 'Please do. Familiar food and a blanket that smells like home help your pet settle in quickly. We store food in labelled boxes and feed as you tell us.'],
                    ['title' => 'Can my dog try a night first?', 'text' => 'Yes, we recommend a trial night for €35 before longer stays. Your dog gets to know the team and the room, and you go on holiday with a good feeling.'],
                    ['title' => 'What happens if my pet gets sick?', 'text' => 'Our vet practice is five minutes away and knows the lodge well. We call you straight away and only decide together with you, unless it is an emergency.'],
                ],
            ]],
            ['id' => 'booking', 'type' => 'contact', 'group' => 'main', 'data' => [
                'title' => 'Request a stay',
                'description' => 'Tell us about your pet and your dates. We reply within one working day and reserve the room for you.',
                'inputs' => [
                    ['field' => 'name', 'required' => true, 'input' => 'text'],
                    ['field' => 'email', 'required' => true, 'input' => 'text'],
                    ['field' => 'telephone', 'required' => false, 'input' => 'text'],
                    ['field' => 'Pet', 'required' => true, 'input' => 'select', 'options' => "Dog\nCat\nDog and cat"],
                    ['field' => 'Name, breed and age', 'required' => true, 'input' => 'text'],
                    ['field' => 'Arrival and departure', 'required' => true, 'input' => 'text'],
                    ['field' => 'Anything we should know?', 'required' => false, 'input' => 'textarea'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the day care page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addDayCare( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Day care',
            'title' => 'Doggy Day Care in Munich | Play Groups & Meadow | Hazel & Hound',
            'path' => 'day-care',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Play, *rest* and come home happy',
                'subtitle' => 'Doggy day care',
                'text' => 'Drop your dog off on the way to work and pick up a tired, happy friend in the evening. Small groups, a big meadow and enough rest in between.',
                'buttons' => [
                    ['label' => 'Book a trial day', 'url' => '#trial'],
                    ['label' => 'Prices', 'url' => '#prices'],
                ],
                'files' => [['id' => $this->img( 'run' ), 'type' => 'file']],
            ]],
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'Three steps to your first day',
                'layout' => 'horizontal',
                'items' => [
                    ['label' => 'Meet & greet', 'title' => 'Getting to know you', 'text' => 'Visit us with your dog for 30 minutes. We talk about routines, food and favourite games.'],
                    ['label' => 'Trial day', 'title' => 'Finding the right group', 'text' => 'Your dog spends a half day with us. We watch who it plays with and send you a short report.'],
                    ['label' => 'Regular days', 'title' => 'Part of the pack', 'text' => 'Choose single days, a ten-day card or a monthly plan. Change days whenever you need.'],
                ],
            ]],
            ['id' => 'prices', 'type' => 'pricing', 'group' => 'main', 'data' => [
                'title' => 'Day care prices',
                'text' => 'All prices include play groups, rest times, treats and a short report on the app every day.',
                'items' => [
                    [
                        'name' => 'Single day',
                        'prices' => [['id' => 'day', 'amount' => 39, 'label' => '€39']],
                        'text' => 'For occasional days and busy weeks.',
                        'features' => "- 7:00 to 19:00\n- Play groups and rest times\n- Daily app report",
                        'file' => ['id' => $this->img( 'beagle' ), 'type' => 'file'],
                        'url' => '#trial',
                        'button' => 'Book a trial day',
                    ],
                    [
                        'name' => '10-day card',
                        'prices' => [['id' => 'card', 'amount' => 350, 'label' => '€350']],
                        'text' => 'Use the days flexibly within three months.',
                        'features' => "- Everything in Single day\n- Save €40\n- Valid for three months\n- Book days in the app",
                        'file' => ['id' => $this->img( 'aussie' ), 'type' => 'file'],
                        'url' => '#trial',
                        'button' => 'Book a trial day',
                        'highlight' => true,
                        'badge' => 'Most popular',
                    ],
                    [
                        'name' => 'Full-time',
                        'prices' => [['id' => 'month', 'amount' => 590, 'label' => '€590']],
                        'text' => 'Monday to Friday for working owners.',
                        'features' => "- Five days a week\n- Fixed place in your group\n- One bath per month\n- Cancel monthly",
                        'file' => ['id' => $this->img( 'pair' ), 'type' => 'file'],
                        'url' => '#trial',
                        'button' => 'Book a trial day',
                    ],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'puppies' ), 'type' => 'file'],
                'position' => 'grid-start',
                'ratio' => '1-1',
                'text' => "## Puppy club on Wednesdays\n\nPuppies between 12 and 24 weeks meet in their own small group every Wednesday morning. They learn to play gently, rest on cue and get used to new sounds and surfaces.\n\n- Groups of up to six puppies\n- Led by our certified trainer\n- Short naps between the sessions",
            ]],
            ['id' => Utils::uid(), 'type' => 'testimonial', 'group' => 'main', 'data' => [
                'title' => 'Day care families',
                'items' => [
                    ['name' => 'Lukas M.', 'role' => 'With Frida, beagle', 'text' => 'Frida pulls me to the gate every morning. In the evening she sleeps on the sofa and I have a dog who is calm at home.'],
                    ['name' => 'Aylin S.', 'role' => 'With Oskar, doodle', 'text' => 'The daily report with photos is the highlight of my lunch break. You can tell the team really knows every dog.'],
                ],
            ]],
            ['id' => 'trial', 'type' => 'contact', 'group' => 'main', 'data' => [
                'title' => 'Book a trial day',
                'description' => 'Tell us about your dog and we suggest a date for the meet & greet within one working day.',
                'inputs' => [
                    ['field' => 'name', 'required' => true, 'input' => 'text'],
                    ['field' => 'email', 'required' => true, 'input' => 'text'],
                    ['field' => 'telephone', 'required' => false, 'input' => 'text'],
                    ['field' => 'Dog\'s name, breed and age', 'required' => true, 'input' => 'text'],
                    ['field' => 'Preferred days', 'required' => false, 'input' => 'text'],
                    ['field' => 'Anything we should know?', 'required' => false, 'input' => 'textarea'],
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
            'title' => 'Visit Hazel & Hound | Pet Lodge in Munich-Trudering',
            'path' => 'visit',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'A farm full of *wagging tails*',
                'subtitle' => 'Our story',
                'text' => 'Marie and Jonas Huber turned her grandparents\' farm on the edge of Munich into Hazel & Hound in 2015. Today, twelve carers, two trainers and the farm cat Hazel look after our guests.',
                'buttons' => [
                    ['label' => 'Find us', 'url' => '#map'],
                ],
                'files' => [['id' => $this->img( 'hug' ), 'type' => 'file']],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Hazel & Hound in numbers',
                'layout' => 'figures',
                'cards' => [
                    ['title' => '4,000 m²', 'text' => 'Fenced meadow for play groups'],
                    ['title' => '1 : 5', 'text' => 'Carers to dogs in every group'],
                    ['title' => '24/7', 'text' => 'Someone on site day and night'],
                    ['title' => '4.9 ★', 'text' => 'Average from 640 reviews'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'trail' ), 'type' => 'file'],
                'position' => 'grid-start',
                'ratio' => '1-1',
                'text' => "## Fields and woods next door\n\nThe lodge sits between fields and the Truderinger Wald, so our walks start right at the gate. No traffic, no city noise, just a lot of interesting smells.\n\n- Walks in small groups or one-to-one\n- Splash pool in the summer\n- Heated indoor play hall for rainy days",
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'kitten' ), 'type' => 'file'],
                'position' => 'grid-end',
                'ratio' => '1-1',
                'text' => "## Trained people who love animals\n\nEvery carer has a professional qualification for animal care and takes part in first aid training for pets twice a year. Our trainers work with positive reinforcement only.\n\nYou are welcome to look around before the first stay. Just call us and we show you the suites, the meadow and the cat house.",
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Before the first stay',
                'items' => [
                    ['title' => 'What should I bring?', 'text' => 'The vaccination certificate, enough food for the stay, any medication with instructions and, if you like, a favourite toy or blanket.'],
                    ['title' => 'Do you take dogs that are not neutered?', 'text' => 'Yes. Males and females who are not neutered join groups that suit them. Females in heat stay in a quiet suite with one-to-one walks.'],
                    ['title' => 'Can I visit my pet during the stay?', 'text' => 'Visits often make goodbyes harder, so we send photos instead. If you are worried, call us any time, we are always happy to tell you how things are going.'],
                ],
            ]],
            ['id' => 'map', 'type' => 'map', 'group' => 'main', 'data' => [
                'title' => 'Find the lodge',
                'text' => "**Hazel & Hound Pet Lodge**\nWasserburger Landstraße 210 · 81827 Munich-Trudering\nTen minutes from the A99 exit Haar, free parking in the courtyard.\n\n**Call**\n[+49 89 555 72 40](tel:+49895557240)",
                'location' => [
                    'latitude' => 48.123300,
                    'longitude' => 11.676000,
                    'zoom' => 15,
                ],
                'button' => 'Open in OpenStreetMap',
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the shared Hazel & Hound footer and returns its ID.
     *
     * @return string Element ID
     */
    protected function element() : string
    {
        return $this->element ??= $this->saveElement( 'cards', 'Hazel & Hound footer', ['title' => 'Happy pets, relaxed owners', 'cards' => [
            ['title' => 'Hazel & Hound', 'text' => 'Boarding, day care and a cat hotel on a family farm at the edge of Munich since 2015.'],
            ['title' => 'Boarding', 'text' => "- [Dog suites](/boarding#suites)\n- [Cat hotel](/boarding#cats)\n- [Request a stay](/boarding#booking)"],
            ['title' => 'Day care', 'text' => "- [Prices](/day-care#prices)\n- [Book a trial day](/day-care#trial)\n- [+49 89 555 72 40](tel:+49895557240)"],
            ['title' => 'The lodge', 'text' => "Wasserburger Landstraße 210\n81827 Munich · Trudering\n\nhello@hazel-hound.example"],
        ]] );
    }


    /**
     * Returns the ID of the primary pet lodge image.
     *
     * @return string File ID
     */
    protected function file() : string
    {
        return $this->img( 'play' );
    }


    /**
     * Creates the Hazel & Hound home page and returns it.
     *
     * @return PageView Home page
     */
    protected function home() : PageView
    {
        $elementId = $this->element();
        $fileId = $this->file();
        $logoId = $this->logoFile();

        $config = [
            'website' => Validation::entry( 'website', ['title' => 'Hazel & Hound'], 'config' ),
        ] + $this->logos( $logoId ) + [
            'burrow::boarding' => [
                'type' => 'burrow::boarding',
                'files' => [],
                'data' => [
                    'name' => 'Hazel & Hound Pet Lodge',
                    'street-address' => 'Wasserburger Landstraße 210',
                    'postal-code' => '81827',
                    'locality' => 'Munich',
                    'country' => 'DE',
                    'telephone' => '+49 89 555 72 40',
                    'email' => 'hello@hazel-hound.example',
                    'announcement' => 'Christmas holidays are filling up, reserve your pet\'s suite now',
                    'booking' => '/boarding#booking',
                    'webcam' => 'https://cam.hazel-hound.example',
                    'drop-off' => 'Mon–Sat 7:00–10:00',
                    'pick-up' => 'Mon–Sat 16:00–19:00',
                    'price-range' => '€€',
                    'notice' => 'A valid vaccination certificate is required for every stay.',
                    'action-bar' => true,
                    'hours' => [
                        ['id' => 'mon', 'day' => 'Monday', 'opens' => '07:00', 'closes' => '19:00'],
                        ['id' => 'tue', 'day' => 'Tuesday', 'opens' => '07:00', 'closes' => '19:00'],
                        ['id' => 'wed', 'day' => 'Wednesday', 'opens' => '07:00', 'closes' => '19:00'],
                        ['id' => 'thu', 'day' => 'Thursday', 'opens' => '07:00', 'closes' => '19:00'],
                        ['id' => 'fri', 'day' => 'Friday', 'opens' => '07:00', 'closes' => '19:00'],
                        ['id' => 'sat', 'day' => 'Saturday', 'opens' => '08:00', 'closes' => '14:00'],
                        ['id' => 'sun', 'day' => 'Sunday', 'opens' => '17:00', 'closes' => '19:00'],
                    ],
                ],
            ],
        ];

        $content = [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'A second home for your *best friend*',
                'subtitle' => 'Dog & cat hotel in Munich',
                'text' => 'Boarding, doggy day care and a quiet cat hotel on a family farm at the edge of the city. Small groups, a big meadow and carers who are there day and night.',
                'buttons' => [
                    ['label' => 'Book a stay', 'url' => '/boarding'],
                    ['label' => 'Doggy day care', 'url' => '/day-care'],
                ],
                'background' => ['id' => $this->img( 'play' ), 'type' => 'file'],
                'background-animation' => 'zoom',
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Why owners trust us',
                'layout' => 'figures',
                'cards' => [
                    ['title' => '24/7', 'text' => 'Carers on site day and night'],
                    ['title' => '1 : 5', 'text' => 'Carers to dogs in every group'],
                    ['title' => '4,000 m²', 'text' => 'Fenced meadow to run and play'],
                    ['title' => '📷 Daily', 'text' => 'Photo update every evening'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'burrow::suites', 'group' => 'main', 'data' => [
                'subtitle' => 'Boarding',
                'title' => 'Suites for *sweet dreams*',
                'text' => 'Heated rooms with raised beds and their own covered run. Three walks or play sessions a day are always included.',
                'currency' => 'EUR',
                'items' => array_slice( $this->suites(), 0, 3 ),
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'friends' ), 'type' => 'file'],
                'position' => 'grid-end',
                'ratio' => '1-1',
                'text' => "## Small groups, lots of love\n\nWe get to know every guest before the first stay and put together play groups that really fit. Shy dogs get quiet company, energetic ones get a carer who loves to run.\n\n- Meet & greet and trial day before every first stay\n- Separate cat house, far from the dogs\n- Vet practice five minutes away",
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Everything your pet needs',
                'cards' => [
                    ['title' => 'Boarding', 'text' => 'Holidays, business trips or a stay in hospital: your dog sleeps in a cosy suite and has a great time.', 'url' => '/boarding', 'file' => ['id' => $this->img( 'pair' ), 'type' => 'file']],
                    ['title' => 'Day care', 'text' => 'Play groups, walks and naps from 7 to 19 o\'clock, so your dog never waits alone at home.', 'url' => '/day-care', 'file' => ['id' => $this->img( 'run' ), 'type' => 'file']],
                    ['title' => 'Cat hotel', 'text' => 'Quiet apartments with climbing walls and sunny windows, far away from barking.', 'url' => '/boarding#cats', 'file' => ['id' => $this->img( 'cat' ), 'type' => 'file']],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'testimonial', 'group' => 'main', 'data' => [
                'title' => 'Happy tails',
                'items' => [
                    ['name' => 'Katrin W.', 'role' => 'Bruno, labrador, two weeks boarding', 'text' => 'The evening photos made our holiday. Bruno came home happy, tired and didn\'t want to get out of the car at home.'],
                    ['name' => 'Tobias & Lea', 'role' => 'Mia and Momo, cat hotel', 'text' => 'Our two cats are very shy, but the team gave them all the time they needed. Next time we won\'t worry at all.'],
                    ['name' => 'Sandra H.', 'role' => 'Lotte, doodle, day care', 'text' => 'Three days a week at the farm and Lotte is a different dog: calm, balanced and full of friends.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Frequently asked questions',
                'items' => [
                    ['title' => 'How far in advance should I book?', 'text' => 'For school holidays, Easter and Christmas, please book two to three months ahead. At other times, a week is usually enough.'],
                    ['title' => 'Will my dog stay alone in a kennel?', 'text' => 'No. Our guests spend most of the day outside with their group and only sleep in their suite at night and during the midday nap.'],
                    ['title' => 'Do you take care of older or sick pets?', 'text' => 'Yes. Seniors get a quiet suite on the ground floor, shorter walks and extra cuddles. We give medication as prescribed at no extra cost.'],
                    ['title' => 'Can you pick up my pet?', 'text' => 'Our pet taxi picks up and brings back pets anywhere in Munich from €19 per trip.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'Ready for the *first visit*?',
                'text' => 'Come by for a meet & greet. We show you the suites, the meadow and the cat house and answer all your questions.',
                'buttons' => [
                    ['label' => 'Request a stay', 'url' => '/boarding#booking'],
                    ['label' => 'Call +49 89 555 72 40', 'url' => 'tel:+49895557240'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'reference', 'refid' => $elementId, 'group' => 'footer'],
        ];

        $meta = [
            'meta-tags' => Validation::entry( 'meta-tags', [
                'description' => 'Hazel & Hound is a pet lodge in Munich with dog boarding, doggy day care and a quiet cat hotel on a family farm, with carers on site day and night.',
                'keywords' => 'Hazel & Hound, dog hotel Munich, pet boarding Munich, doggy day care, cat hotel, Hundepension München',
            ], 'meta' ),
            'social-media' => Validation::entry( 'social-media', [
                'title' => 'Hazel & Hound | Pet Lodge in Munich',
                'description' => 'Boarding, doggy day care and a cat hotel on a family farm at the edge of Munich.',
                'file' => ['id' => $fileId, 'type' => 'file'],
            ], 'meta' ),
        ];

        $node = new Page( ['source' => 'en'] );
        $node->save();

        $page = $node->variants()->create( [
            'lang' => 'en',
            'name' => 'Home',
            'title' => 'Hazel & Hound | Dog Hotel, Day Care & Cat Hotel in Munich',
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
            'title' => 'Hazel & Hound | Dog Hotel, Day Care & Cat Hotel in Munich',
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
     * Creates the Hazel & Hound SVG logo and returns its file ID.
     *
     * @return string File ID
     */
    protected function logoFile() : string
    {
        if( !isset( $this->logoFile ) )
        {
            $svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 360 92" role="img" aria-labelledby="title desc">
  <title id="title">Hazel &amp; Hound logo</title>
  <desc id="desc">Hazel &amp; Hound rounded wordmark beside a paw print on a honey circle</desc>
  <style>@media (prefers-color-scheme: dark) { .ink { fill: #F6F1E7 } .accent { fill: #6CCFBF } }</style>
  <circle cx="44" cy="46" r="34" fill="#F4B942"/>
  <g class="paw" fill="#17323A">
    <ellipse cx="27" cy="31" rx="5" ry="6.5" transform="rotate(-20 27 31)"/>
    <ellipse cx="38" cy="25" rx="5" ry="6.5" transform="rotate(-6 38 25)"/>
    <ellipse cx="50" cy="25" rx="5" ry="6.5" transform="rotate(6 50 25)"/>
    <ellipse cx="61" cy="31" rx="5" ry="6.5" transform="rotate(20 61 31)"/>
    <path d="M44 40c6 0 9 6 13 10s4 12-3 13c-4 .5-6-2-10-2s-6 2.5-10 2c-7-1-7-9-3-13s7-10 13-10z"/>
  </g>
  <text x="92" y="54" font-size="36" font-weight="800" letter-spacing="-0.5" font-family="ui-rounded, SF Pro Rounded, Nunito, Arial Rounded MT Bold, system-ui, sans-serif"><tspan class="ink" fill="#17323A">Hazel</tspan><tspan class="accent" fill="#1F6B63" dx="10">&amp; Hound</tspan></text>
  <text class="ink" x="94" y="76" fill="#17323A" font-family="system-ui, Segoe UI, sans-serif" font-size="11" font-weight="700" letter-spacing="4">PET LODGE · MUNICH</text>
</svg>
SVG;

            $this->logoFile = $this->svgFile(
                $svg,
                'hazel-hound-logo.svg',
                'Hazel & Hound logo',
                'Hazel & Hound rounded wordmark beside a paw print on a honey circle',
            );
        }

        return $this->logoFile;
    }


    /**
     * Creates a Hazel & Hound demo page below the given parent and returns it.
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

        return $this->savePage( $data, $content, $parent, $elementId, $fileId, $footer, 'Hazel & Hound, dog hotel Munich, pet boarding, doggy day care, cat hotel, Hundepension München' );
    }


    /**
     * Builds the Hazel & Hound demo page tree.
     */
    protected function pages() : void
    {
        $home = $this->home();

        $this->addBoarding( $home )
            ->addDayCare( $home )
            ->addVisit( $home );
    }


    /**
     * Returns the dog suites offered for boarding.
     *
     * @return array<int, array<string, mixed>> Suite items
     */
    protected function suites() : array
    {
        return [
            ['file' => ['id' => $this->img( 'beagle' ), 'type' => 'file'], 'name' => 'Cosy room', 'size' => '4 m² with covered run', 'suitable' => 'Small & medium dogs', 'text' => 'Snug room with a raised bed and a view of the meadow, ideal for dogs up to 15 kg.', 'features' => "- Three walks or play sessions a day\n- Underfloor heating\n- Evening photo update", 'price' => 38, 'unit' => 'per night', 'url' => '/boarding#booking', 'button' => 'Check availability'],
            ['file' => ['id' => $this->img( 'meadow' ), 'type' => 'file'], 'name' => 'Garden suite', 'size' => '7 m² with garden run', 'suitable' => 'All sizes', 'text' => 'Bright suite with a door to its own little garden, our guests\' favourite in summer.', 'features' => "- Everything in the cosy room\n- Private garden run\n- Extra cuddle time before bed", 'price' => 49, 'unit' => 'per night', 'badge' => 'Most booked', 'url' => '/boarding#booking', 'button' => 'Check availability'],
            ['file' => ['id' => $this->img( 'pair' ), 'type' => 'file'], 'name' => 'Family suite', 'size' => '10 m² with sofa', 'suitable' => '2–3 dogs together', 'text' => 'Plenty of space for siblings who share a home and never want to be apart.', 'features' => "- Two beds and a dog sofa\n- Walks together\n- Second dog half price", 'price' => 69, 'unit' => 'per night', 'url' => '/boarding#booking', 'button' => 'Check availability'],
            ['file' => ['id' => $this->img( 'golden' ), 'type' => 'file'], 'name' => 'Senior suite', 'size' => '6 m² on the ground floor', 'suitable' => 'Older dogs', 'text' => 'Quiet suite without steps, with an orthopaedic bed and shorter, gentler walks.', 'features' => "- Orthopaedic bed\n- Medication at no extra cost\n- Short walks at their own pace", 'price' => 45, 'unit' => 'per night', 'url' => '/boarding#booking', 'button' => 'Check availability'],
        ];
    }
}
