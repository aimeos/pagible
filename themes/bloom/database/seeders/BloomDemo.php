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
 * Bloom theme demo for the fictional Fern & Peony florist in Hamburg.
 */
class BloomDemo extends AbstractDemo
{
    /** @var array<string, string> Meta descriptions keyed by page path */
    protected const DESCRIPTIONS = [
        'shop' => 'Order seasonal bouquets, roses, dried flowers and house plants from Fern & Peony in Hamburg-Ottensen. Same-day delivery across Hamburg for orders before 1 pm.',
        'weddings' => 'Wedding and event flowers in Hamburg: bridal bouquets, table arrangements and ceremony decoration from Fern & Peony, planned with you from the first sketch.',
        'visit' => 'Visit Fern & Peony on Bahrenfelder Straße in Hamburg-Ottensen: opening hours, directions and the story behind our flower shop.',
    ];

    /** Curated Unsplash photos used by the florist demo */
    protected const PHOTOS = [
        'anthurium' => ['photo-1567748157439-651aca2ff064', 'Anthurium', [
            'en' => 'Red anthurium house plant with glossy leaves in a pot',
            'de' => 'Rote Anthurie mit glänzenden Blättern im Topf',
        ], 'height' => 2250],
        'bridal' => ['photo-1525258946800-98cfd641d0de', 'Bridal bouquet', [
            'en' => 'Bride holding a loose bouquet of white and blush flowers',
            'de' => 'Braut hält einen lockeren Strauß aus weißen und zartrosa Blumen',
        ], 'height' => 2250],
        'buckets' => ['photo-1589244159943-460088ed5c92', 'Flower buckets', [
            'en' => 'Buckets full of fresh cut flowers in front of a flower shop',
            'de' => 'Eimer voller frischer Schnittblumen vor einem Blumenladen',
        ], 'height' => 978],
        'cake' => ['photo-1522057384400-681b421cfebc', 'Flowers on a wedding cake', [
            'en' => 'White wedding cake decorated with fresh flowers',
            'de' => 'Weiße Hochzeitstorte mit frischen Blumen dekoriert',
        ], 'height' => 2250],
        'calla' => ['photo-1469259943454-aa100abba749', 'Calla lilies', [
            'en' => 'Bouquet of white calla lilies on a light background',
            'de' => 'Strauß aus weißen Calla-Lilien vor hellem Hintergrund',
        ], 'height' => 2250],
        'chairs' => ['photo-1522673607200-164d1b6ce486', 'Ceremony decoration', [
            'en' => 'Wedding ceremony chairs lined with flower arrangements',
            'de' => 'Stuhlreihen einer Trauung, geschmückt mit Blumenarrangements',
        ], 'height' => 1000],
        'couple' => ['photo-1550005809-91ad75fb315f', 'Wedding couple', [
            'en' => 'Wedding couple holding hands with a bridal bouquet',
            'de' => 'Brautpaar hält sich an den Händen, mit Brautstrauß',
        ], 'height' => 1001],
        'garden' => ['photo-1487530811176-3780de880c2d', 'Garden roses', [
            'en' => 'Lush pink garden roses and greenery in a large arrangement',
            'de' => 'Üppige rosa Gartenrosen und Grün in einem großen Arrangement',
        ], 'height' => 1500],
        'heart' => ['photo-1526047932273-341f2a7631f9', 'Red rose', [
            'en' => 'Single red rose on a soft background',
            'de' => 'Einzelne rote Rose vor weichem Hintergrund',
        ], 'height' => 1500],
        'hydrangea' => ['photo-1471696035578-3d8c78d99684', 'Hydrangeas', [
            'en' => 'Bouquet of blue and violet hydrangeas',
            'de' => 'Strauß aus blauen und violetten Hortensien',
        ], 'height' => 1000],
        'jar' => ['photo-1533616688419-b7a585564566', 'Flowers in a glass', [
            'en' => 'Small bunch of fresh flowers in a glass jar',
            'de' => 'Kleiner Strauß frischer Blumen in einem Glas',
        ], 'height' => 2250],
        'kraft' => ['photo-1567696153798-9111f9cd3d0d', 'Wrapped bouquet', [
            'en' => 'Bouquet wrapped in kraft paper and tied with string',
            'de' => 'In Packpapier gewickelter und mit Schnur gebundener Strauß',
        ], 'height' => 2250],
        'market' => ['photo-1488928741225-2aaf732c96cc', 'Flower market', [
            'en' => 'Colourful bouquets of fresh flowers at a market stall',
            'de' => 'Bunte Sträuße frischer Blumen an einem Marktstand',
        ], 'height' => 1000],
        'moody' => ['photo-1457089328109-e5d9bd499191', 'Dark bouquet', [
            'en' => 'Bouquet of roses and dark foliage against a dark backdrop',
            'de' => 'Strauß aus Rosen und dunklem Blattwerk vor dunklem Hintergrund',
        ], 'height' => 2400],
        'peach' => ['photo-1572454591674-2739f30d8c40', 'Peach bouquet', [
            'en' => 'Bouquet of peach and cream roses with eucalyptus',
            'de' => 'Strauß aus pfirsichfarbenen und cremeweißen Rosen mit Eukalyptus',
        ], 'height' => 2250],
        'peonies' => ['photo-1582794543139-8ac9cb0f7b11', 'Peonies', [
            'en' => 'Full pink peonies in soft daylight',
            'de' => 'Volle rosa Pfingstrosen in weichem Tageslicht',
        ], 'height' => 2667],
        'plant' => ['photo-1453904300235-0f2f60b15b5d', 'House plants', [
            'en' => 'Green house plants in pots on a windowsill',
            'de' => 'Grüne Zimmerpflanzen in Töpfen auf einer Fensterbank',
        ], 'height' => 2256],
        'redrose' => ['photo-1559563362-c667ba5f5480', 'Red roses', [
            'en' => 'Bouquet of deep red roses',
            'de' => 'Strauß aus tiefroten Rosen',
        ], 'height' => 2174],
        'roses' => ['photo-1591886960571-74d43a9d4166', 'Pink roses', [
            'en' => 'Bunch of pastel pink roses',
            'de' => 'Bund pastellrosa Rosen',
        ], 'height' => 2247],
        'shop' => ['photo-1487070183336-b863922373d4', 'Florist at work', [
            'en' => 'Florist arranging a bouquet at the workbench of a flower shop',
            'de' => 'Floristin bindet einen Strauß an der Werkbank eines Blumenladens',
        ], 'height' => 1001],
        'soil' => ['photo-1416879595882-3373a0480b5b', 'Potting plants', [
            'en' => 'Hands repotting a young plant in fresh soil',
            'de' => 'Hände topfen eine junge Pflanze in frische Erde um',
        ], 'height' => 1000],
        'storefront' => ['photo-1763026402142-698d26ffe06d', 'Flower shop storefront', [
            'en' => 'Flower shop with buckets of fresh flowers, potted plants and wrapped bouquets on wooden crates along a cobbled street',
            'de' => 'Blumenladen mit Eimern voller frischer Blumen, Topfpflanzen und gebundenen Sträußen auf Holzkisten an einer gepflasterten Straße',
        ], 'height' => 1000],
        'succulent' => ['photo-1485955900006-10f4d324d411', 'Succulents', [
            'en' => 'Succulents and cacti in small terracotta pots',
            'de' => 'Sukkulenten und Kakteen in kleinen Terrakottatöpfen',
        ], 'height' => 999],
        'sunflowers' => ['photo-1455659817273-f96807779a8a', 'Sunflowers', [
            'en' => 'Bright sunflowers with green leaves',
            'de' => 'Leuchtende Sonnenblumen mit grünen Blättern',
        ], 'height' => 1000],
        'table' => ['photo-1563241527-3004b7be0ffd', 'Table flowers', [
            'en' => 'Festive table with low flower arrangements and candles',
            'de' => 'Festlich gedeckter Tisch mit flachen Blumengestecken und Kerzen',
        ], 'height' => 2250],
        'tulip' => ['photo-1520763185298-1b434c919102', 'Pink tulip', [
            'en' => 'Close-up of a single pink tulip',
            'de' => 'Nahaufnahme einer einzelnen rosa Tulpe',
        ], 'height' => 844],
        'tulips' => ['photo-1561181286-d3fee7d55364', 'Tulips', [
            'en' => 'Bunch of colourful spring tulips',
            'de' => 'Bund bunter Frühlingstulpen',
        ], 'height' => 2250],
    ];

    private string $element;
    private string $logoFile;


    /**
     * Creates the shop page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addShop( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Shop',
            'title' => 'Order Flowers Online in Hamburg | Bouquets & Plants | Fern & Peony',
            'path' => 'shop',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Fresh from the *workbench* to your door',
                'subtitle' => 'Order flowers',
                'text' => 'Every bouquet is tied by hand on the day it leaves our shop. Order before 1 pm and we deliver anywhere in Hamburg the same afternoon.',
                'buttons' => [
                    ['label' => 'See this week\'s offers', 'url' => '#offers'],
                    ['label' => 'Call +49 40 555 38 20', 'url' => 'tel:+49405553820'],
                ],
                'files' => [['id' => $this->img( 'kraft' ), 'type' => 'file']],
            ]],
            ['id' => 'offers', 'type' => 'bloom::offers', 'group' => 'main', 'data' => [
                'subtitle' => 'This week',
                'title' => 'Seasonal *bouquets*',
                'text' => 'Our florists choose the freshest stems from the Hamburg flower market every Tuesday and Friday. Prices include a vase-ready wrap and a handwritten card.',
                'layout' => 'grid',
                'currency' => 'EUR',
                'items' => $this->bouquets(),
            ]],
            ['id' => 'plants', 'type' => 'bloom::offers', 'group' => 'main', 'data' => [
                'subtitle' => 'Plants & gifts',
                'title' => 'Green that *stays*',
                'layout' => 'grid',
                'currency' => 'EUR',
                'items' => [
                    ['file' => ['id' => $this->img( 'anthurium' ), 'type' => 'file'], 'name' => 'Anthurium in ceramic pot', 'text' => 'Glossy leaves and red blooms for months, in a hand-glazed pot.', 'price' => 39, 'regular' => 49, 'badge' => '−20%', 'until' => $this->until( 10 ), 'url' => 'mailto:order@fern-peony.example?subject=Anthurium'],
                    ['file' => ['id' => $this->img( 'succulent' ), 'type' => 'file'], 'name' => 'Succulent trio', 'text' => 'Three easy succulents in terracotta, perfect for a sunny desk.', 'price' => 24, 'url' => 'mailto:order@fern-peony.example?subject=Succulent%20trio'],
                    ['file' => ['id' => $this->img( 'plant' ), 'type' => 'file'], 'name' => 'Windowsill jungle', 'text' => 'Pothos, calathea and fern, chosen for bright rooms without direct sun.', 'price' => 54, 'unit' => 'set of three', 'url' => 'mailto:order@fern-peony.example?subject=Windowsill%20jungle'],
                    ['file' => ['id' => $this->img( 'soil' ), 'type' => 'file'], 'name' => 'Repotting service', 'text' => 'Bring your plant, we repot it in fresh soil while you shop.', 'price' => 8, 'unit' => 'per plant, pot extra', 'button' => 'Ask us'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'table', 'group' => 'main', 'data' => [
                'title' => 'Delivery in Hamburg',
                'header' => 'row',
                'table' => [
                    ['Area', 'Delivery time', 'Price'],
                    ['Altona, Ottensen, Bahrenfeld', 'Same day, order by 1 pm', '€6.90'],
                    ['Eimsbüttel, St. Pauli, Sternschanze', 'Same day, order by 1 pm', '€8.90'],
                    ['City centre, Eppendorf, Winterhude', 'Same day, order by 12 noon', '€9.90'],
                    ['All other Hamburg districts', 'Next morning', '€12.90'],
                    ['Pick-up in our shop', 'From 2 hours after ordering', 'Free'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Ordering and delivery',
                'items' => [
                    ['title' => 'Can I choose the flowers myself?', 'text' => 'Of course. Call us or write which colours and flowers you like and your budget, and we tie a bouquet just for you from €35.'],
                    ['title' => 'What if the recipient isn\'t at home?', 'text' => 'Our courier leaves the flowers with a neighbour and puts a note in the letterbox. If that\'s not possible, we bring them back and call you.'],
                    ['title' => 'How long do your flowers last?', 'text' => 'At least seven days with fresh water every second day. If a bouquet wilts earlier, tell us and we replace it.'],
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
            'title' => 'Visit Fern & Peony | Flower Shop in Hamburg-Ottensen',
            'path' => 'visit',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'A small shop *full* of flowers',
                'subtitle' => 'Our story',
                'text' => 'Lena Hartmann opened Fern & Peony in a former bicycle shop in Ottensen in 2016. Today, five florists tie bouquets at the big oak workbench in the middle of the room, and the coffee is always on.',
                'buttons' => [
                    ['label' => 'Find us', 'url' => '#map'],
                ],
                'files' => [['id' => $this->img( 'shop' ), 'type' => 'file']],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Fern & Peony in numbers',
                'layout' => 'figures',
                'cards' => [
                    ['title' => '120', 'text' => 'Kinds of flowers each season'],
                    ['title' => '70 %', 'text' => 'Grown in Germany and the Netherlands'],
                    ['title' => '2 h', 'text' => 'From order to the door in Altona'],
                    ['title' => '0', 'text' => 'Plastic wrap or floral foam'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'buckets' ), 'type' => 'file'],
                'position' => 'grid-start',
                'ratio' => '1-1',
                'text' => "## Seasonal, local, without foam\n\nWe buy at the Hamburg flower market twice a week and from three growers in the Vierlande, so most of our stems travel less than 40 kilometres.\n\n- Tulips and ranunculus from February\n- Peonies and garden roses from May\n- Dahlias and sunflowers until October\n- Dried flowers and amaryllis in winter",
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'jar' ), 'type' => 'file'],
                'position' => 'grid-end',
                'ratio' => '1-1',
                'text' => "## Workshops at our oak table\n\nOnce a month, we invite you to tie your own seasonal bouquet or wreath with us. Two hours, all flowers and a glass of crémant included, for €65 per person.\n\nAsk in the shop or call us for the next dates.",
            ]],
            ['id' => 'map', 'type' => 'map', 'group' => 'main', 'data' => [
                'title' => 'Find our shop',
                'text' => "**Fern & Peony**\nBahrenfelder Straße 142 · 22765 Hamburg-Ottensen\nTwo minutes from Altona station, bicycle racks in front of the shop.\n\n**Call**\n[+49 40 555 38 20](tel:+49405553820)",
                'location' => [
                    'latitude' => 53.555390,
                    'longitude' => 9.925860,
                    'zoom' => 16,
                ],
                'button' => 'Open in OpenStreetMap',
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the weddings page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addWeddings( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Weddings & events',
            'title' => 'Wedding Flowers in Hamburg | Bridal Bouquets & Decoration | Fern & Peony',
            'path' => 'weddings',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Flowers for your *most beautiful* day',
                'subtitle' => 'Weddings & events',
                'text' => 'From the bridal bouquet to the last table arrangement: we plan your flowers with you, deliver and decorate on the day and collect everything afterwards.',
                'buttons' => [
                    ['label' => 'Request a consultation', 'url' => '#inquiry'],
                    ['label' => 'Compare packages', 'url' => '#packages'],
                ],
                'files' => [['id' => $this->img( 'bridal' ), 'type' => 'file']],
            ]],
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'From first sketch to last petal',
                'layout' => 'horizontal',
                'items' => [
                    ['label' => 'Consultation', 'title' => 'Getting to know you', 'text' => 'Bring photos, fabric samples and ideas. We talk about colours, season and budget over coffee in the shop.'],
                    ['label' => 'Proposal', 'title' => 'Mood board', 'text' => 'Within a week, you receive a mood board with flowers, vases and a clear quote.'],
                    ['label' => 'Test bouquet', 'title' => 'Hold it in your hands', 'text' => 'Four weeks before the wedding, we tie your bridal bouquet once as a test.'],
                    ['label' => 'The day', 'title' => 'Fresh at the venue', 'text' => 'We deliver, decorate the ceremony and tables and collect the vases the next day.'],
                ],
            ]],
            ['id' => 'packages', 'type' => 'pricing', 'group' => 'main', 'data' => [
                'title' => 'Wedding flower packages',
                'text' => 'Starting prices including consultation, delivery and decoration in Hamburg. Every package is adapted to your colours and season.',
                'items' => [
                    [
                        'name' => 'Civil ceremony',
                        'prices' => [['id' => 'civil', 'amount' => 290, 'label' => '€290']],
                        'text' => 'For the registry office and a small dinner.',
                        'features' => "- Bridal bouquet\n- Buttonhole for the groom\n- Two table arrangements\n- Pick-up in our shop",
                        'file' => ['id' => $this->img( 'couple' ), 'type' => 'file'],
                        'url' => '#inquiry',
                        'button' => 'Ask for this package',
                    ],
                    [
                        'name' => 'Garden wedding',
                        'prices' => [['id' => 'garden', 'amount' => 1490, 'label' => '€1,490']],
                        'text' => 'Ceremony and dinner for up to 80 guests.',
                        'features' => "- Bridal bouquet and test bouquet\n- Four buttonholes\n- Ceremony arch or aisle flowers\n- Ten table arrangements",
                        'file' => ['id' => $this->img( 'chairs' ), 'type' => 'file'],
                        'url' => '#inquiry',
                        'button' => 'Ask for this package',
                        'highlight' => true,
                        'badge' => 'Most loved',
                    ],
                    [
                        'name' => 'Celebration',
                        'prices' => [['id' => 'celebration', 'amount' => 2900, 'label' => '€2,900']],
                        'text' => 'Complete decoration for large weddings and events.',
                        'features' => "- Everything in Garden wedding\n- Cake and candy bar flowers\n- Hanging installation\n- Setup and collection team",
                        'file' => ['id' => $this->img( 'table' ), 'type' => 'file'],
                        'url' => '#inquiry',
                        'button' => 'Ask for this package',
                    ],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'testimonial', 'group' => 'main', 'data' => [
                'title' => 'From our couples',
                'items' => [
                    ['name' => 'Jana & Ole', 'role' => 'Wedding at Gut Kaden', 'text' => 'Lena understood exactly what we meant by "wild but not messy". The peonies were still beautiful three days later.'],
                    ['name' => 'Merve & Tim', 'role' => 'Civil ceremony in Altona', 'text' => 'Small budget, big effect. The bouquet looked like it had been picked in a summer garden that morning.'],
                ],
            ]],
            ['id' => 'inquiry', 'type' => 'contact', 'group' => 'main', 'data' => [
                'title' => 'Request a consultation',
                'description' => 'Tell us about your day. We reply within two working days with a few dates for a first meeting.',
                'inputs' => [
                    ['field' => 'name', 'required' => true, 'input' => 'text'],
                    ['field' => 'email', 'required' => true, 'input' => 'text'],
                    ['field' => 'telephone', 'required' => false, 'input' => 'text'],
                    ['field' => 'Occasion', 'required' => true, 'input' => 'select', 'options' => "Wedding\nCivil ceremony\nCorporate event\nFuneral\nOther"],
                    ['field' => 'Date', 'required' => true, 'input' => 'text'],
                    ['field' => 'Venue', 'required' => false, 'input' => 'text'],
                    ['field' => 'Colours and ideas', 'required' => false, 'input' => 'textarea'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'Still collecting *ideas*?',
                'text' => 'Visit us in the shop. We show you what is in season and which flowers will last through a long summer day.',
                'buttons' => [
                    ['label' => 'Call +49 40 555 38 20', 'url' => 'tel:+49405553820'],
                    ['label' => 'Opening hours', 'url' => '/visit'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Returns the seasonal bouquet offers.
     *
     * @return array<int, array<string, mixed>> Offer items
     */
    protected function bouquets() : array
    {
        return [
            ['file' => ['id' => $this->img( 'peonies' ), 'type' => 'file'], 'name' => 'Peony cloud', 'text' => 'Ten full pink peonies with eucalyptus, our most loved bouquet.', 'price' => 49, 'regular' => 59, 'badge' => 'Offer', 'until' => $this->until( 14 ), 'url' => 'mailto:order@fern-peony.example?subject=Peony%20cloud'],
            ['file' => ['id' => $this->img( 'peach' ), 'type' => 'file'], 'name' => 'Apricot morning', 'text' => 'Peach roses, ranunculus and silver eucalyptus.', 'price' => 42, 'url' => 'mailto:order@fern-peony.example?subject=Apricot%20morning'],
            ['file' => ['id' => $this->img( 'tulips' ), 'type' => 'file'], 'name' => 'Tulip mix', 'text' => 'Twenty tulips in the colours of the week, straight from the Vierlande.', 'price' => 22, 'regular' => 28, 'badge' => '−20%', 'until' => $this->until( 7 ), 'unit' => '20 stems', 'url' => 'mailto:order@fern-peony.example?subject=Tulip%20mix'],
            ['file' => ['id' => $this->img( 'redrose' ), 'type' => 'file'], 'name' => 'Red roses', 'text' => 'Long-stemmed red roses, tied with a silk ribbon.', 'price' => 6.5, 'unit' => 'per stem', 'url' => 'mailto:order@fern-peony.example?subject=Red%20roses'],
            ['file' => ['id' => $this->img( 'hydrangea' ), 'type' => 'file'], 'name' => 'Hydrangea blues', 'text' => 'Three large hydrangea heads in blue and violet.', 'price' => 36, 'url' => 'mailto:order@fern-peony.example?subject=Hydrangea%20blues'],
            ['file' => ['id' => $this->img( 'sunflowers' ), 'type' => 'file'], 'name' => 'Sunflower greeting', 'text' => 'Seven sunflowers with wild grasses, for every kind of thank you.', 'price' => 29, 'regular' => 34, 'badge' => 'New', 'until' => $this->until( 21 ), 'url' => 'mailto:order@fern-peony.example?subject=Sunflower%20greeting'],
            ['file' => ['id' => $this->img( 'calla' ), 'type' => 'file'], 'name' => 'White calla', 'text' => 'Elegant white calla lilies, ten stems.', 'price' => 45, 'url' => 'mailto:order@fern-peony.example?subject=White%20calla'],
            ['file' => ['id' => $this->img( 'moody' ), 'type' => 'file'], 'name' => 'Velvet evening', 'text' => 'Dark roses, scabiosa and copper beech for dramatic tables.', 'price' => 58, 'url' => 'mailto:order@fern-peony.example?subject=Velvet%20evening'],
        ];
    }


    /**
     * Creates the shared Fern & Peony footer and returns its ID.
     *
     * @return string Element ID
     */
    protected function element() : string
    {
        return $this->element ??= $this->saveElement( 'cards', 'Fern & Peony footer', ['title' => 'Say it with flowers', 'cards' => [
            ['title' => 'Fern & Peony', 'text' => 'Hand-tied bouquets, plants and wedding flowers from our shop in Hamburg-Ottensen since 2016.'],
            ['title' => 'Shop', 'text' => "- [Seasonal bouquets](/shop#offers)\n- [Plants & gifts](/shop#plants)\n- [Delivery in Hamburg](/shop)"],
            ['title' => 'Weddings', 'text' => "- [Flower packages](/weddings#packages)\n- [Request a consultation](/weddings#inquiry)\n- [+49 40 555 38 20](tel:+49405553820)"],
            ['title' => 'Shop & workshop', 'text' => "Bahrenfelder Straße 142\n22765 Hamburg · Ottensen\n\nhello@fern-peony.example"],
        ]] );
    }


    /**
     * Returns the ID of the primary florist image.
     *
     * @return string File ID
     */
    protected function file() : string
    {
        return $this->img( 'garden' );
    }


    /**
     * Creates the Fern & Peony home page and returns it.
     *
     * @return PageView Home page
     */
    protected function home() : PageView
    {
        $elementId = $this->element();
        $fileId = $this->file();
        $logoId = $this->logoFile();

        $config = [
            'website' => Validation::entry( 'website', ['title' => 'Fern & Peony'], 'config' ),
        ] + $this->logos( $logoId ) + [
            'bloom::florist' => [
                'type' => 'bloom::florist',
                'files' => [],
                'data' => [
                    'name' => 'Fern & Peony',
                    'street-address' => 'Bahrenfelder Straße 142',
                    'postal-code' => '22765',
                    'locality' => 'Hamburg',
                    'country' => 'DE',
                    'telephone' => '+49 40 555 38 20',
                    'email' => 'hello@fern-peony.example',
                    'announcement' => 'Same-day delivery in Hamburg for orders before 1 pm',
                    'order' => '/shop',
                    'area' => 'Hamburg, Altona, Ottensen, Eimsbüttel, Blankenese',
                    'price-range' => '€€',
                    'notice' => 'Fresh flowers from the Hamburg flower market every Tuesday and Friday.',
                    'action-bar' => true,
                    'hours' => [
                        ['id' => 'mon', 'day' => 'Monday', 'opens' => '09:00', 'closes' => '19:00'],
                        ['id' => 'tue', 'day' => 'Tuesday', 'opens' => '09:00', 'closes' => '19:00'],
                        ['id' => 'wed', 'day' => 'Wednesday', 'opens' => '09:00', 'closes' => '19:00'],
                        ['id' => 'thu', 'day' => 'Thursday', 'opens' => '09:00', 'closes' => '19:00'],
                        ['id' => 'fri', 'day' => 'Friday', 'opens' => '09:00', 'closes' => '19:00'],
                        ['id' => 'sat', 'day' => 'Saturday', 'opens' => '08:00', 'closes' => '16:00'],
                    ],
                ],
            ],
        ];

        $content = [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Flowers that tell your *story*',
                'subtitle' => 'Florist in Hamburg-Ottensen',
                'text' => 'Hand-tied bouquets from seasonal stems, plants for every windowsill and wedding flowers planned with love. Delivered across Hamburg the same day.',
                'buttons' => [
                    ['label' => 'Order flowers', 'url' => '/shop'],
                    ['label' => 'Wedding flowers', 'url' => '/weddings'],
                ],
                'background' => ['id' => $this->img( 'storefront' ), 'type' => 'file'],
                'background-animation' => 'zoom',
            ]],
            ['id' => Utils::uid(), 'type' => 'bloom::offers', 'group' => 'main', 'data' => [
                'subtitle' => 'Offers of the week',
                'title' => 'Fresh from the *market*',
                'text' => 'Hand-picked by our florists, while stocks last.',
                'layout' => 'feature',
                'currency' => 'EUR',
                'items' => array_slice( $this->bouquets(), 0, 5 ),
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Flowers for every moment',
                'cards' => [
                    ['title' => 'Bouquets', 'text' => 'Tied by hand every morning from the freshest seasonal stems.', 'url' => '/shop#offers', 'file' => ['id' => $this->img( 'market' ), 'type' => 'file']],
                    ['title' => 'Weddings', 'text' => 'Bridal bouquets, ceremony flowers and table decoration from one hand.', 'url' => '/weddings', 'file' => ['id' => $this->img( 'cake' ), 'type' => 'file']],
                    ['title' => 'Plants', 'text' => 'Easy-care house plants and the advice to keep them happy for years.', 'url' => '/shop#plants', 'file' => ['id' => $this->img( 'plant' ), 'type' => 'file']],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'shop' ), 'type' => 'file'],
                'position' => 'grid-end',
                'ratio' => '1-1',
                'text' => "## Tied by hand, wrapped without plastic\n\nEvery bouquet is made to order at the oak workbench in our shop. We wrap in recycled paper, never use floral foam and compost every leftover stem.\n\n- Seasonal flowers from Hamburg and the Vierlande\n- Handwritten card with every order\n- Seven-day freshness promise",
            ]],
            ['id' => Utils::uid(), 'type' => 'testimonial', 'group' => 'main', 'data' => [
                'title' => 'Kind words',
                'items' => [
                    ['name' => 'Sophie K.', 'role' => 'Birthday bouquet for her mother', 'text' => 'Ordered at eleven, delivered at three, and my mother sent me a photo of the peonies every day for a week.'],
                    ['name' => 'Jana & Ole', 'role' => 'Wedding at Gut Kaden', 'text' => 'Our flowers looked like a summer garden. Guests took the table bouquets home and still talk about them.'],
                    ['name' => 'Malte R.', 'role' => 'Weekly flowers for his café', 'text' => 'Every Friday a new arrangement for the counter. Our guests ask about the flowers more than about the cake.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Frequently asked questions',
                'items' => [
                    ['title' => 'Do you deliver on the same day?', 'text' => 'Yes. Orders placed by 1 pm Monday to Friday and by 11 am on Saturday are delivered across Hamburg the same day.'],
                    ['title' => 'Can I add a personal message?', 'text' => 'Every order comes with a handwritten card. Tell us your message when you order, we write it for you.'],
                    ['title' => 'Do you make funeral flowers?', 'text' => 'Yes, wreaths, sprays and condolence bouquets. Call us and we take care of the delivery to the funeral home.'],
                    ['title' => 'Can I subscribe to weekly flowers?', 'text' => 'Homes and offices receive a fresh bouquet every week or every second week from €29 per delivery, cancellable at any time.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'Make someone *smile* today',
                'text' => 'Order before 1 pm and your bouquet arrives in Hamburg this afternoon, tied by hand and with a handwritten card.',
                'buttons' => [
                    ['label' => 'Order flowers', 'url' => '/shop'],
                    ['label' => 'Call +49 40 555 38 20', 'url' => 'tel:+49405553820'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'reference', 'refid' => $elementId, 'group' => 'footer'],
        ];

        $meta = [
            'meta-tags' => Validation::entry( 'meta-tags', [
                'description' => 'Fern & Peony is a florist in Hamburg-Ottensen with hand-tied seasonal bouquets, house plants, wedding flowers and same-day delivery across Hamburg.',
                'keywords' => 'Fern & Peony, florist Hamburg, flower delivery Hamburg, bouquets, wedding flowers, Blumenladen Ottensen',
            ], 'meta' ),
            'social-media' => Validation::entry( 'social-media', [
                'title' => 'Fern & Peony | Florist in Hamburg',
                'description' => 'Hand-tied seasonal bouquets, plants and wedding flowers, delivered across Hamburg the same day.',
                'file' => ['id' => $fileId, 'type' => 'file'],
            ], 'meta' ),
        ];

        $node = new Page( ['source' => 'en'] );
        $node->save();

        $page = $node->variants()->create( [
            'lang' => 'en',
            'name' => 'Home',
            'title' => 'Fern & Peony | Florist & Flower Delivery in Hamburg',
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
            'title' => 'Fern & Peony | Florist & Flower Delivery in Hamburg',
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
     * Creates the Fern & Peony SVG logo and returns its file ID.
     *
     * @return string File ID
     */
    protected function logoFile() : string
    {
        if( !isset( $this->logoFile ) )
        {
            $svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 360 92" role="img" aria-labelledby="title desc">
  <title id="title">Fern &amp; Peony logo</title>
  <desc id="desc">Fern &amp; Peony serif wordmark beside a round peony bloom with a fern frond</desc>
  <style>@media (prefers-color-scheme: dark) { .ink { fill: #F5EEE6 } .rose { fill: #EFA3AE } .leaf { fill: #8FB89C } .stem { stroke: #8FB89C } }</style>
  <g fill-rule="evenodd">
    <path class="stem" d="M38 84C36 70 36 60 38 48" fill="none" stroke="#3E6B4F" stroke-width="2" stroke-linecap="round"/>
    <path class="leaf" d="M37 74c-6-1-11-5-13-10 6 0 11 4 13 10zm0-8c-5-2-8-6-9-10 5 1 8 5 9 10zm1 4c6-1 11-5 13-10-6 0-11 4-13 10zm0-8c5-2 8-6 9-10-5 1-8 5-9 10z" fill="#3E6B4F"/>
    <circle class="rose" cx="38" cy="30" r="20" fill="#A63D52" opacity="0.25"/>
    <path class="rose" d="M38 12c6 0 10 5 10 10 5-1 10 3 10 9 0 5-4 9-9 10 1 5-4 9-11 9s-12-4-11-9c-5-1-9-5-9-10 0-6 5-10 10-9 0-5 4-10 10-10z" fill="#A63D52" opacity="0.55"/>
    <path class="rose" d="M38 20c4 0 7 3 7 6 3 0 6 2 6 5 0 4-3 6-6 6 0 3-3 6-7 6s-7-3-7-6c-3 0-6-2-6-6 0-3 3-5 6-5 0-3 3-6 7-6z" fill="#A63D52"/>
    <circle cx="38" cy="31" r="3.5" fill="#F2C9C4"/>
    <text x="78" y="54" font-size="38" font-family="Iowan Old Style, Palatino Linotype, Palatino, Georgia, serif"><tspan class="ink" fill="#1F3B2D">Fern</tspan><tspan class="rose" fill="#A63D52" font-style="italic"> &amp; Peony</tspan></text>
    <text class="ink" x="80" y="76" fill="#1F3B2D" font-family="Avenir Next, Avenir, Segoe UI, sans-serif" font-size="11" font-weight="600" letter-spacing="4.2">FLORIST · HAMBURG</text>
  </g>
</svg>
SVG;

            $this->logoFile = $this->svgFile(
                $svg,
                'fern-peony-logo.svg',
                'Fern & Peony logo',
                'Fern & Peony serif wordmark beside a round peony bloom with a fern frond',
            );
        }

        return $this->logoFile;
    }


    /**
     * Creates a Bloom demo page below the given parent and returns it.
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

        return $this->savePage( $data, $content, $parent, $elementId, $fileId, $footer, 'Fern & Peony, florist Hamburg, flower delivery, bouquets, wedding flowers, house plants' );
    }


    /**
     * Builds the Bloom florist demo page tree.
     */
    protected function pages() : void
    {
        $home = $this->home();

        $this->addShop( $home )
            ->addWeddings( $home )
            ->addVisit( $home );
    }


    /**
     * Returns the end date of an offer the given number of days from now.
     *
     * @param int $days Number of days from today
     * @return string Date in YYYY-MM-DD format
     */
    protected function until( int $days ) : string
    {
        return now()->addDays( $days )->toDateString();
    }
}
