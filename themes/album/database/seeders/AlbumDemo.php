<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Database\Seeders;

use Aimeos\Cms\Models\PageAccess;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Permission;
use Aimeos\Cms\Utils;
use Aimeos\Cms\Validation;
use Illuminate\Support\Str;


/**
 * Album theme demo for the private photo books of the fictional Albers family.
 */
class AlbumDemo extends AbstractDemo
{
    /** @var array<string, string> Meta descriptions keyed by page path */
    protected const DESCRIPTIONS = [
        'a-summer-in-brittany' => 'A Summer in Brittany: three weeks of tide pools, crêpes and a borrowed sailing boat, bound as a family photo book.',
        'access' => 'How to get access to the private photo books of the Albers family: sign in with your invitation or ask us for one.',
        'imprint' => 'Legal notice of the Albers family photo books.',
        'letters-from-the-attic' => 'Letters from the attic: why we started to scan grandma\'s slides and what we learned about binding our first book.',
        'notes' => 'Notes from the bindery table: how we choose photos, write captions and turn a year of family pictures into a book.',
        'privacy' => 'Privacy policy of the Albers family photo books.',
        'the-wedding' => 'The wedding of Mara and Tom by the lake, a private photo book for family and friends.',
        'winter-in-the-north' => 'Winter in the North: northern lights, a wooden cabin and too many layers of wool, as a family photo book.',
        'year-one' => 'Year one: the first twelve months of Ida, a private photo book for grandparents, godparents and friends.',
    ];

    /** Curated Unsplash photos used by the family photo book demo */
    protected const PHOTOS = [
        'alps' => ['photo-1506905925346-21bda4d32df4', 'Above the clouds', 'Alpine peaks rising above a sea of clouds at sunset', 'height' => 1000],
        'aurora' => ['photo-1531366936337-7c912a4589a7', 'Northern lights', 'Green and violet northern lights over a snowy landscape', 'height' => 1000],
        'autumn-lake' => ['photo-1591604466107-ec97de577aff', 'Autumn vows', 'Bride and groom standing by a lake framed by autumn trees', 'entropy', 'height' => 1000],
        'beach' => ['photo-1507525428034-b723cf961d3e', 'Beach at sunrise', 'Turquoise waves rolling onto a sandy beach at sunrise', 'height' => 997],
        'beach-veil' => ['photo-1537633552985-df8429e8048b', 'Veil in the wind', 'Wedding couple on a beach with the long veil blowing in the wind', 'entropy', 'height' => 2250],
        'bouquet' => ['photo-1550005809-91ad75fb315f', 'The bouquet', 'Close-up of a bride holding a bouquet of soft pink flowers', 'height' => 1001],
        'camera-sun' => ['photo-1554048612-b6a482bc67e5', 'Against the sun', 'Camera held up against the low evening sun', 'height' => 1000],
        'chairs' => ['photo-1522673607200-164d1b6ce486', 'Before the ceremony', 'Rows of white chairs on a lawn waiting for the wedding guests', 'height' => 1000],
        'cliffs' => ['photo-1470071459604-3b5ec3a7fe05', 'Misty cliffs', 'Green cliffs and hills in morning mist at sunrise', 'height' => 894],
        'dog-hug' => ['photo-1522276498395-f4f68f7f8454', 'Best friends', 'Man hugging his happy golden dog outdoors', 'height' => 1002],
        'family' => ['photo-1542037104857-ffbb0b9155fb', 'Family', 'Parents and three young children walking hand in hand through a green meadow', 'height' => 1155],
        'father' => ['photo-1609220136736-443140cffec6', 'Father with children', 'Smiling father with glasses carrying two young children outdoors', 'faces', 'height' => 1000],
        'fog-forest' => ['photo-1482192596544-9eb780fc7f66', 'Forest in fog', 'Fog drifting through a dense forest seen from above', 'height' => 1001],
        'hands' => ['photo-1520854221256-17451cc331bf', 'Holding hands', 'Couple holding hands with long shadows on the ground', 'height' => 1000],
        'hills' => ['photo-1532712938310-34cb3982ef74', 'Into the hills', 'Wedding couple walking hand in hand through green hills', 'entropy', 'height' => 1000],
        'jetty' => ['photo-1439066615861-d1af74d74000', 'The jetty', 'Wooden jetty leading into a calm lake surrounded by mountains', 'height' => 1126],
        'lake-boat' => ['photo-1476514525535-07fb3b4ae5f1', 'Mountain lake', 'Bow of a wooden boat on a turquoise lake surrounded by mountains', 'height' => 1000],
        'milky-way' => ['photo-1519681393784-d120267933ba', 'Milky Way', 'The Milky Way above snowy mountains at night', 'height' => 1001],
        'peonies' => ['photo-1515934751635-c81c6bc9a2d8', 'The rings', 'Two wedding rings resting on pink peonies', 'height' => 1000],
        'petals' => ['photo-1583939003579-730e3918a45a', 'Petals', 'Wedding couple kissing while guests throw petals', 'entropy', 'height' => 2250],
        'porto' => ['photo-1555881400-74d7acaacd8b', 'Porto', 'Colourful houses and boats along the Douro river in Porto', 'height' => 1000],
        'rings-bouquet' => ['photo-1465495976277-4387d4b0b4c6', 'Rings and flowers', 'Hands with wedding rings holding a bouquet', 'height' => 1000],
        'seashore' => ['photo-1475924156734-496f6cac6ec1', 'Violet dusk', 'Long exposure of the sea washing over rocks at violet dusk', 'height' => 1000],
        'vintage-prints' => ['photo-1452587925148-ce544e77e70d', 'Prints and notes', 'Vintage camera with printed photos lying on an old map', 'height' => 1125],
        'wanaka' => ['photo-1494500764479-0c8f2919a3d8', 'The lonely tree', 'Lone willow tree standing in a lake at dusk', 'height' => 1000],
        'wave' => ['photo-1500375592092-40eb2168fd21', 'Breaking wave', 'Close-up of a wave breaking at dusk', 'height' => 2247],
    ];

    private string $element;
    private string $logoFile;
    private string $notesId;


    /**
     * Creates the access page explaining invitations.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addAccess( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Access',
            'title' => 'Access to Our Private Photo Books | Albers Family',
            'path' => 'access',
            'type' => 'page',
            'status' => 2,
        ], [
            $this->invite( 'Some books are *only for family*', 'Most of our books show our children, our friends and moments we only want to share with the people in them. You see those books after you signed in with the invitation we sent you.' ),
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Good to know',
                'items' => [
                    ['title' => 'I lost my invitation', 'text' => 'No problem. Write us a short message and we send you a new link to set your password.'],
                    ['title' => 'Can I share a book with others?', 'text' => 'Please don\'t forward photos of the private books. Ask us instead and we gladly invite the people you have in mind.'],
                    ['title' => 'Can I order a printed copy?', 'text' => 'Yes. We print every book in a small run on matte paper with a linen cover. Tell us how many copies you would like.'],
                    ['title' => 'Are the photos indexed by search engines?', 'text' => 'No. Private books are hidden from search engines and only delivered to signed in guests.'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the photo book pages and restricts the private ones to invited guests.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addBooks( PageView $home ) : static
    {
        $this->book( $home, 'A Summer in Brittany', 'a-summer-in-brittany', 'navy', [
            'title' => 'A Summer in *Brittany*',
            'date' => 'July 2025',
            'place' => 'Côte de Granit Rose, France',
            'text' => 'Three weeks in a stone cottage, a borrowed sailing boat and more crêpes than we dare to count. The children still talk about the tide that took their sand castle.',
            'file' => ['id' => $this->img( 'beach' ), 'type' => 'file'],
        ], [
            $this->leaf( 'full', 'beach', 'The first morning, before anyone else was awake' ),
            $this->text( "We arrived late, tired and hungry. By the next morning the sea had already decided how the summer would go.\n\nNo plans, no alarm clocks, only the tide table pinned to the kitchen door." ),
            $this->leaf( 'framed', 'family', 'Our walk to the bakery, every single day' ),
            $this->leaf( 'framed', 'cliffs', 'Fog on the cliffs at Ploumanac\'h' ),
            $this->leaf( 'full', 'wave', 'The wave that took the sand castle' ),
            $this->leaf( 'framed', 'seashore', 'Last evening on the rocks' ),
        ], ['beach', 'family', 'cliffs', 'wave', 'seashore', 'father', 'lake-boat', 'porto'] );

        $wedding = $this->book( $home, 'The Wedding', 'the-wedding', 'oxblood', [
            'title' => 'The *Wedding*',
            'date' => '14 September 2024',
            'place' => 'Lake Hallstatt, Austria',
            'text' => 'Sixty guests, one long table by the water and a thunderstorm that politely waited until the last dance. This book is for everyone who was there.',
            'file' => ['id' => $this->img( 'autumn-lake' ), 'type' => 'file'],
        ], [
            $this->leaf( 'framed', 'chairs', 'Before anyone arrived' ),
            $this->leaf( 'full', 'autumn-lake', 'By the lake, after the vows' ),
            $this->text( "*Dear family, dear friends,*\n\nthank you for travelling so far, for the speeches that made us cry and for dancing until the band gave up. We made this book so that none of it gets lost." ),
            $this->leaf( 'framed', 'rings-bouquet', 'The rings, finally' ),
            $this->leaf( 'framed', 'petals', 'Petals everywhere' ),
            $this->leaf( 'full', 'hills', 'Walking back up the hill' ),
            $this->leaf( 'framed', 'hands', 'Late afternoon light' ),
            $this->leaf( 'framed', 'bouquet', 'Grandma\'s peonies in the bouquet' ),
        ], ['peonies', 'bouquet', 'petals', 'beach-veil', 'hands', 'jetty', 'chairs', 'hills'] );

        $year = $this->book( $home, 'Year One', 'year-one', 'linen', [
            'title' => 'Ida, *year one*',
            'date' => '2025 to 2026',
            'place' => 'Hamburg',
            'text' => 'Twelve months, a thousand photos on two phones and one very patient dog. We picked the moments we never want to forget.',
            'file' => ['id' => $this->img( 'father' ), 'type' => 'file'],
        ], [
            $this->leaf( 'full', 'father', 'Our first walk as four' ),
            $this->text( "Month by month we kept a note on the fridge with the small things: the first laugh, the first tooth, the first time she pulled the dog's ear and the dog didn't mind." ),
            $this->leaf( 'framed', 'dog-hug', 'Bruno, the patient one' ),
            $this->leaf( 'framed', 'family', 'Sunday in the park with everybody' ),
            $this->leaf( 'framed', 'jetty', 'Her first trip to the lake' ),
        ], ['dog-hug', 'family', 'father', 'jetty', 'lake-boat', 'fog-forest'] );

        $this->book( $home, 'Winter in the North', 'winter-in-the-north', 'forest', [
            'date' => 'February 2024',
            'place' => 'Tromsø, Norway',
            'text' => 'Minus eighteen degrees, a wooden cabin with a wood stove and four nights of waiting for the sky to light up. On the fifth night it did.',
        ], [], ['aurora', 'milky-way', 'alps', 'fog-forest', 'wanaka'], ['aurora', 'milky-way', 'alps', 'fog-forest'] );

        $this->template( $home );

        // requires a configured access integration, otherwise the books stay public
        if( Permission::has( 'access:view' ) ) {
            Permission::system( fn() => PageAccess::set( array_filter( [$wedding->id, $year->id] ), [] ) );
        }

        return $this;
    }


    /**
     * Creates the imprint page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addImprint( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Imprint',
            'title' => 'Imprint | Albers Family',
            'path' => 'imprint',
            'type' => 'page',
            'status' => 2,
        ], [
            ['id' => Utils::uid(), 'type' => 'text', 'group' => 'main', 'data' => [
                'text' => "# Imprint\n\nMara and Tom Albers\nElbchaussee 12\n22763 Hamburg\nGermany\n\nE-mail: hello@albers-family.example\n\nThis is a demo website of a fictional family. All names and addresses are invented.",
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the notes overview page and its posts.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addNotes( PageView $home ) : static
    {
        $notes = $this->page( [
            'id' => $this->notesId,
            'lang' => 'en',
            'name' => 'Notes',
            'title' => 'Notes from the Bindery Table | Albers Family',
            'path' => 'notes',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Notes from the *bindery table*',
                'subtitle' => 'Notes',
                'text' => 'How we choose photos, write captions and turn a year of family pictures into a book you want to hold.',
                'background' => ['id' => $this->wide( 'vintage-prints' ), 'type' => 'file'],
            ]],
            ['id' => 'notes-list', 'type' => 'blog', 'group' => 'main', 'data' => [
                'layout' => 'cards',
                'parent-page' => ['value' => $this->notesId, 'label' => 'Notes'],
                'order' => '_lft',
                'limit' => 12,
            ]],
        ], $home );

        $this->post( $notes, 'Letters from the Attic', 'letters-from-the-attic', 'Letters from the *attic*',
            'Grandma kept three boxes of slides and a stack of letters. Scanning them took a winter, binding them into a book took one weekend.',
            'camera-sun', "## Scanning old slides\n\nA cheap slide scanner and a soft brush were all we needed. The hard part was deciding what to leave out.\n\n## Asking the people in the photos\n\nWe sent the first draft to everyone in the family. Their stories turned the photos into a book.",
            ['camera-sun', 'porto', 'lake-boat', 'wanaka'] );

        return $this;
    }


    /**
     * Creates the privacy page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addPrivacy( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Privacy',
            'title' => 'Privacy Policy | Albers Family',
            'path' => 'privacy',
            'type' => 'page',
            'status' => 2,
        ], [
            ['id' => Utils::uid(), 'type' => 'text', 'group' => 'main', 'data' => [
                'text' => "# Privacy policy\n\n## What we store\n\nWe only store the name and e-mail address of invited guests to let them sign in. We don't use tracking or advertising cookies.\n\n## Private books\n\nPhotos of private books are only delivered to signed in guests and hidden from search engines.\n\n## Your rights\n\nWrite us at hello@albers-family.example and we delete your account and all data about you.",
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates a photo book page with a chapter opener, the book and a gallery of loose prints.
     *
     * @param PageView $home Home page
     * @param string $name Page name
     * @param string $path Page path
     * @param string $color Book cloth on the shelf
     * @param array<string, mixed> $chapter Data of the chapter opener
     * @param array<int, array<string, mixed>> $leaves Book pages
     * @param array<int, string> $prints PHOTOS keys of the loose prints
     * @param array<int, string> $photos PHOTOS keys added at once as photo pages
     * @return PageView Created page
     */
    protected function book( PageView $home, string $name, string $path, string $color, array $chapter, array $leaves, array $prints, array $photos = [] ) : PageView
    {
        return $this->page( [
            'lang' => 'en',
            'name' => $name,
            'title' => $name . ' | Albers Family Photo Books',
            'path' => $path,
            'type' => 'page',
            'status' => 2,
        ], [
            ['id' => Utils::uid(), 'type' => 'album::chapter', 'group' => 'main', 'data' => $chapter],
            ['id' => Utils::uid(), 'type' => 'album::book', 'group' => 'main', 'data' => [
                'title' => 'Turn *the pages*',
                'color' => $color,
                'spreads' => true,
                'pages' => $leaves,
                'files' => $this->files( $photos ),
            ]],
            ['id' => Utils::uid(), 'type' => 'album::gallery', 'group' => 'main', 'data' => [
                'title' => 'Loose *prints*',
                'text' => 'The photos that didn\'t make it into the book, but into our hearts anyway.',
                'layout' => 'album',
                'files' => $this->files( $prints ),
            ]],
        ], $home );
    }


    /**
     * Creates the shared footer element and returns its ID.
     *
     * @return string Element ID
     */
    protected function element() : string
    {
        return $this->element ??= $this->saveElement( 'cards', 'Albers family footer', ['columns' => '3', 'cards' => [
            ['title' => 'Books', 'text' => "- [A Summer in Brittany](/a-summer-in-brittany)\n- [The Wedding](/the-wedding)\n- [Year One](/year-one)\n- [Winter in the North](/winter-in-the-north)"],
            ['title' => 'Family', 'text' => "- [Notes](/notes)\n- [Access](/access)"],
            ['title' => 'Legal', 'text' => "- [Imprint](/imprint)\n- [Privacy](/privacy)"],
        ]] );
    }


    /**
     * Returns the ID of the primary image.
     *
     * @return string File ID
     */
    protected function file() : string
    {
        return $this->img( 'family' );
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
     * Returns the Albers family home page.
     *
     * @return PageView Home page
     */
    protected function home() : PageView
    {
        $elementId = $this->element();
        $fileId = $this->file();

        $config = [
            'website' => Validation::entry( 'website', ['title' => 'Albers Family Photo Books'], 'config' ),
        ] + $this->logos( $this->logoFile() ) + [
            'album::owner' => Validation::entry( 'album::owner', [
                'name' => 'The Albers Family',
                'tagline' => 'Our photo books, bound for the people in them',
                'monogram' => 'A',
                'note' => 'Most books are private. You see them after you signed in with your invitation.',
                'email' => 'hello@albers-family.example',
                'request' => '/access',
            ], 'config' ),
        ];

        $content = [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'subtitle' => 'Family photo books',
                'title' => 'Moments worth *binding*',
                'text' => 'Holidays, a wedding by the lake and the first year of our daughter. Every summer we choose the best photos and bind them into a book for the people who were there.',
                'buttons' => [
                    ['label' => 'Open the shelf', 'url' => '#shelf'],
                    ['label' => 'Ask for an invitation', 'url' => '/access'],
                ],
                'files' => [
                    ['id' => $this->img( 'beach' ), 'type' => 'file'],
                    ['id' => $this->img( 'autumn-lake' ), 'type' => 'file'],
                    ['id' => $this->img( 'aurora' ), 'type' => 'file'],
                ],
            ]],
            ['id' => 'shelf', 'type' => 'album::shelf', 'group' => 'main', 'data' => [
                'title' => 'On *the shelf*',
                'text' => 'Books with a gold ribbon are invite only. Sign in with your invitation to open them.',
                'layout' => 'shelf',
            ]],
            ['id' => Utils::uid(), 'type' => 'album::book', 'group' => 'main', 'data' => [
                'title' => 'A look *inside*',
                'text' => 'A few pages from our Brittany book. Use the arrows or swipe to turn the pages.',
                'spreads' => true,
                'pages' => [
                    $this->leaf( 'full', 'beach', 'The first morning' ),
                    $this->text( 'No plans, no alarm clocks, only the tide table pinned to the kitchen door.' ),
                    $this->leaf( 'framed', 'cliffs', 'Fog on the cliffs' ),
                    $this->leaf( 'framed', 'seashore', 'Last evening on the rocks' ),
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'album::gallery', 'group' => 'main', 'data' => [
                'title' => 'From *the album*',
                'text' => 'The pages above and loose prints from the last years. Click a photo to see it full size.',
                'layout' => 'album',
                'book' => true,
                'files' => $this->files( ['family', 'lake-boat', 'porto', 'milky-way', 'jetty', 'wanaka'] ),
            ]],
            $this->invite( 'Some books are *only for family*', 'Our wedding and the first year of our daughter are private. If you were there, you got an invitation from us. If not, just ask.', false ),
            ['id' => Utils::uid(), 'type' => 'reference', 'refid' => $elementId, 'group' => 'footer'],
        ];

        $meta = [
            'meta-tags' => Validation::entry( 'meta-tags', [
                'description' => 'The photo books of the Albers family: holidays, a wedding by the lake and the first year of our daughter, some public and some only for invited guests.',
                'keywords' => 'family photo books, photo album, private photo book, holiday photos, wedding album',
            ], 'meta' ),
            'social-media' => Validation::entry( 'social-media', [
                'title' => 'Albers Family Photo Books',
                'description' => 'Moments worth binding. Our photo books, bound for the people in them.',
                'file' => ['id' => $fileId, 'type' => 'file'],
            ], 'meta' ),
        ];

        return $this->saveRoot( 'Albers Family Photo Books | Moments Worth Binding', $config, $meta, $content, $elementId, $fileId );
    }


    /**
     * Returns the private notice content element.
     *
     * @param string $title Notice title
     * @param string $text Notice text
     * @param bool $mail TRUE for an email button, FALSE to use the request link of the owner settings
     * @return array<string, mixed> Invite content element
     */
    protected function invite( string $title, string $text, bool $mail = true ) : array
    {
        // without buttons, the invite card links to the request page of the owner settings
        return ['id' => Utils::uid(), 'type' => 'album::invite', 'group' => 'main', 'data' => [
            'title' => $title,
            'text' => $text,
            'login' => true,
            'buttons' => $mail ? [['label' => 'Ask for an invitation', 'url' => 'mailto:hello@albers-family.example']] : [],
        ]];
    }


    /**
     * Returns a photo page of a book.
     *
     * @param string $layout Page layout ("full" or "framed")
     * @param string $key PHOTOS key
     * @param string $caption Photo caption
     * @return array<string, mixed> Book page
     */
    protected function leaf( string $layout, string $key, string $caption ) : array
    {
        return ['layout' => $layout, 'file' => ['id' => $this->img( $key ), 'type' => 'file'], 'caption' => $caption];
    }


    /**
     * Creates the Albers family SVG logo and returns its file ID.
     *
     * @return string File ID
     */
    protected function logoFile() : string
    {
        if( !isset( $this->logoFile ) )
        {
            $svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 260 64" role="img" aria-labelledby="title desc">
  <title id="title">Albers Family logo</title>
  <desc id="desc">Closed clothbound book with a gold monogram beside the Albers wordmark in italic serif letters</desc>
  <style>@media (prefers-color-scheme: dark) { .ink { fill: #F2EAD9 } .book { fill: #D4A35F } .gilt { fill: #14110F } }</style>
  <rect class="book" x="4" y="10" width="34" height="44" rx="2" fill="#7B2D26"/>
  <rect x="4" y="10" width="5" height="44" fill="#00000033"/>
  <text class="gilt" x="23.5" y="40" fill="#E8CE9C" font-family="'Iowan Old Style', Palatino, Georgia, serif" font-size="22" font-style="italic" text-anchor="middle">A</text>
  <text class="ink" x="52" y="38" fill="#2B2520" font-family="'Iowan Old Style', Palatino, Georgia, serif" font-size="28" font-style="italic">Albers</text>
  <text class="ink" x="153" y="38" fill="#2B2520" font-family="'Iowan Old Style', Palatino, Georgia, serif" font-size="13" letter-spacing="2">FAMILY</text>
</svg>
SVG;

            $this->logoFile = $this->svgFile(
                $svg,
                'albers-family-logo.svg',
                'Albers Family logo',
                'Closed clothbound book with a gold monogram beside the Albers wordmark in italic serif letters',
            );
        }

        return $this->logoFile;
    }


    /**
     * Creates a Album demo page below the given parent and returns it.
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

        return $this->savePage( $data, $content, $parent, $elementId, $fileId, $footer, 'family photo books, photo album, private photo book, Albers family' );
    }


    /**
     * Builds the Album demo page tree.
     */
    protected function pages() : void
    {
        $this->notesId = (string) Str::uuid7();
        $home = $this->home();

        $this->addBooks( $home )
            ->addNotes( $home )
            ->addAccess( $home )
            ->addImprint( $home )
            ->addPrivacy( $home );
    }


    /**
     * Creates a note below the notes page.
     *
     * @param PageView $parent Notes page
     * @param string $name Page name
     * @param string $path Page path
     * @param string $title Article headline
     * @param string $text Article introduction
     * @param string $cover PHOTOS key of the cover image
     * @param string $body Markdown text of the note
     * @param array<int, string> $photos PHOTOS keys of the gallery items
     * @return PageView Created page
     */
    protected function post( PageView $parent, string $name, string $path, string $title, string $text, string $cover,
        string $body, array $photos ) : PageView
    {
        return $this->page( [
            'lang' => 'en',
            'name' => $name,
            'title' => $name . ' | Albers Family',
            'path' => $path,
            'type' => 'blog',
            'status' => 2,
        ], [
            $this->article( $title, $text, $this->img( $cover ) ),
            ['id' => Utils::uid(), 'type' => 'text', 'group' => 'main', 'data' => ['text' => $body]],
            ['id' => Utils::uid(), 'type' => 'album::gallery', 'group' => 'main', 'data' => [
                'layout' => 'justified',
                'files' => $this->files( $photos ),
            ]],
        ], $parent );
    }


    /**
     * Creates the disabled template page editors copy for a new photo book.
     *
     * @param PageView $home Home page
     */
    protected function template( PageView $home ) : void
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'New photo book',
            'title' => 'New photo book | Albers Family Photo Books',
            'path' => 'new-photo-book',
            'type' => 'page',
            'status' => 0,
        ], [
            ['id' => Utils::uid(), 'type' => 'album::chapter', 'group' => 'main', 'data' => [
                'date' => 'Month and year',
                'place' => 'Place, country',
                'text' => 'Copy this page into the shelf, rename it, upload your photos into the book and enable it. The page name is the title and the first book photo is shown here. New pages are public, restrict them in the access settings for invited guests only.',
            ]],
            ['id' => Utils::uid(), 'type' => 'album::book', 'group' => 'main', 'data' => [
                'title' => 'Turn *the pages*',
                'spreads' => true,
                'pages' => [$this->text( 'Start and end with a full bleed photo, use framed photos for most pages and text pages for letters or the story of a day.' )],
            ]],
            ['id' => Utils::uid(), 'type' => 'album::gallery', 'group' => 'main', 'data' => [
                'title' => 'All *photos*',
                'layout' => 'album',
                'book' => true,
            ]],
        ], $home );
    }


    /**
     * Returns a text page of a book.
     *
     * @param string $text Markdown text
     * @return array<string, string> Book page
     */
    protected function text( string $text ) : array
    {
        return ['layout' => 'text', 'text' => $text];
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
