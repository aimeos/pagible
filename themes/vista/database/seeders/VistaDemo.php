<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Database\Seeders;

use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Utils;
use Aimeos\Cms\Validation;


/**
 * Vista theme demo for the holiday photo album of the fictional travellers Mara and Theo.
 */
class VistaDemo extends AbstractDemo
{
    /** @var array<string, string> Meta descriptions keyed by page path */
    protected const DESCRIPTIONS = [
        'iceland' => 'Iceland in October: waterfalls, black beaches, misty cliffs and the northern lights in our holiday photos.',
        'italy' => 'Italy by train: Venice at dawn, the Cinque Terre and quiet village alleys in our holiday photos.',
        'japan' => 'Japan in spring: Kyoto, Fushimi Inari, Zen gardens and Mount Fuji in cherry blossom season.',
        'southeast-asia' => 'Five weeks in Southeast Asia: Ha Long Bay, the Andaman Sea and the sea temples of Bali.',
        'west-coast' => 'A road trip along the American West Coast: desert roads, Big Sur and the granite walls of Yosemite.',
    ];

    /**
     * Curated Unsplash photos used by the holiday album demo.
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3?: string}>
     */
    protected const PHOTOS = [
        'alley' => ['photo-1515859005217-8a1f08870f59', 'Village alley', 'Narrow alley with colourful houses and a parked scooter in an Italian village'],
        'aurora' => ['photo-1531366936337-7c912a4589a7', 'Northern lights', 'Green and violet northern lights over a snowy landscape'],
        'backpacker-lake' => ['photo-1503220317375-aaad61436b1b', 'Glacial lake', 'Backpacker with a red rucksack looking over a calm lake between mountains'],
        'beach' => ['photo-1507525428034-b723cf961d3e', 'Beach at sunrise', 'Turquoise waves rolling onto a sandy beach at sunrise'],
        'cappadocia' => ['photo-1530789253388-582c481c54b0', 'Balloons at sunrise', 'Two travellers watching hot air balloons rise over the valleys of Cappadocia'],
        'cliffs' => ['photo-1470071459604-3b5ec3a7fe05', 'Misty cliffs', 'Green cliffs and hills in morning mist at sunrise'],
        'desert-road' => ['photo-1500530855697-b586d89ba3ee', 'Desert road', 'Empty road winding through red rock canyons'],
        'fuji' => ['photo-1490806843957-31f4c9a91c65', 'Mount Fuji', 'Snow-capped Mount Fuji framed by pink cherry blossoms'],
        'fushimi' => ['photo-1478436127897-769e1b3f0f36', 'Fushimi Inari', 'Path through rows of vermilion torii gates at Fushimi Inari in Kyoto'],
        'gravel' => ['photo-1762876244984-f9d493cf4aa1', 'Zen garden', 'A raked white gravel garden with a large rock on a mossy island in front of a low earthen wall and trees'],
        'halong' => ['photo-1528127269322-539801943592', 'Ha Long Bay', 'Boats between limestone karsts in Ha Long Bay, Vietnam'],
        'hiker' => ['photo-1501555088652-021faa106b9b', 'Hiking the valley', 'Hiker with a yellow backpack walking through a green mountain valley'],
        'kyoto' => ['photo-1493976040374-85c8e12f0c0e', 'Kyoto old town', 'Yasaka pagoda above a lane of wooden houses in Kyoto at dusk'],
        'lake-boat' => ['photo-1476514525535-07fb3b4ae5f1', 'Mountain lake', 'Bow of a wooden boat on a turquoise lake surrounded by mountains'],
        'manarola' => ['photo-1516483638261-f4dbaf036963', 'Manarola', 'Colourful houses of Manarola on the cliffs of the Cinque Terre'],
        'marrakech' => ['photo-1597212618440-806262de4f6b', 'Marrakech', 'Koutoubia minaret in Marrakech with the snowy Atlas mountains behind'],
        'mcway' => ['photo-1510414842594-a61c69b5ae57', 'McWay Falls', 'Waterfall dropping onto a sandy cove at Big Sur'],
        'milky-way' => ['photo-1519681393784-d120267933ba', 'Milky Way', 'The Milky Way above snowy mountains at night'],
        'rialto' => ['photo-1523906834658-6e24ef2386f9', 'Venice at dawn', 'Rialto bridge over the Grand Canal in Venice'],
        'safari' => ['photo-1516426122078-c23e76319801', 'Safari sunset', 'Safari jeep in the savanna under acacia trees at sunset'],
        'santorini' => ['photo-1570077188670-e3a8d69ac5ff', 'Santorini', 'White houses of Oia on the cliffs of Santorini at golden hour'],
        'santorini-sea' => ['photo-1533105079780-92b9be482077', 'Aegean view', 'Whitewashed stairs leading down to the deep blue Aegean Sea'],
        'seashore' => ['photo-1475924156734-496f6cac6ec1', 'Violet dusk', 'Long exposure of the sea washing over rocks at violet dusk'],
        'seljalandsfoss' => ['photo-1476610182048-b716b8518aae', 'Seljalandsfoss', 'Seljalandsfoss waterfall falling over green cliffs at sunset'],
        'tanah-lot' => ['photo-1518548419970-58e3b4079ab2', 'Tanah Lot', 'Tanah Lot sea temple on a rock in Bali at sunset'],
        'thai-bay' => ['photo-1534008897995-27a23e859048', 'Andaman bay', 'Long-tail boats in a turquoise bay between limestone cliffs in Thailand'],
        'van' => ['photo-1469854523086-cc02fe5d8800', 'Our campervan', 'Yellow campervan on a desert road between red rock formations'],
        'venice' => ['photo-1514890547357-a9ee288728e0', 'Grand Canal', 'Grand Canal and the dome of Santa Maria della Salute in Venice'],
        'yosemite' => ['photo-1426604966848-d7adac402bff', 'Yosemite Valley', 'Granite wall rising above a green meadow in Yosemite'],
    ];



    /**
     * Creates the trip pages below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addTrips( PageView $home ) : static
    {
        $this->trip( $home, 'Japan', 'japan', 'fuji', 'Spring in *Japan*', 'Kyoto & Mount Fuji', '2026-04-06',
            'Two weeks in cherry blossom season: temple gardens in Kyoto, ten thousand torii gates and a clear morning with Mount Fuji.', [
            ['title' => 'Kyoto', 'layout' => 'rows', 'photos' => ['kyoto', 'fushimi', 'gravel']],
            ['title' => 'Fuji', 'text' => 'Cloudy for nine days, then one clear morning at Lake Kawaguchi.', 'layout' => 'large', 'photos' => ['fuji']],
        ] );

        $this->trip( $home, 'Iceland', 'iceland', 'seljalandsfoss', 'Fire, ice and *falling water*', 'Ring Road, Iceland', '2025-10-14',
            'Twelve days on the Ring Road with rain, sun and snow on the same afternoon. And on the last night, the sky finally turned green.', [
            ['title' => 'Along the Ring Road', 'layout' => 'rows', 'photos' => ['cliffs', 'seashore', 'lake-boat']],
            ['title' => 'The last night', 'text' => 'Minus eight degrees, two thermos flasks and the northern lights for almost an hour.', 'layout' => 'large', 'photos' => ['aurora', 'milky-way']],
        ] );

        $this->trip( $home, 'Italy by train', 'italy', 'manarola', 'La dolce *lentezza*', 'Venice & Cinque Terre', '2025-06-02',
            'No car, no plan for the evenings and a rail pass in the pocket. Ten days between Venice at dawn and the colourful villages above the Ligurian Sea.', [
            ['title' => 'Venice', 'text' => 'We got up at five every morning, the only time the canals belong to the boatmen.', 'layout' => 'large', 'photos' => ['rialto', 'venice']],
            ['title' => 'Cinque Terre', 'layout' => 'squares', 'photos' => ['manarola', 'alley']],
        ] );

        $this->trip( $home, 'Southeast Asia', 'southeast-asia', 'halong', 'Islands of *stone*', 'Vietnam, Thailand & Bali', '2025-02-10',
            'Five weeks of warm water, night markets and long-tail boats, from the limestone bays of Vietnam to the sea temples of Bali.', [
            ['title' => 'Bays and beaches', 'layout' => 'rows', 'photos' => ['thai-bay', 'beach', 'tanah-lot', 'halong']],
        ] );

        $this->trip( $home, 'West Coast', 'west-coast', 'desert-road', 'Coast to *canyon*', 'California & Utah', '2024-09-15',
            'Three weeks, one yellow campervan and 4,300 kilometres between red rock canyons, the cliffs of Big Sur and the granite walls of Yosemite.', [
            ['title' => 'On the road', 'layout' => 'rows', 'photos' => ['van', 'mcway', 'yosemite']],
        ] );

        return $this;
    }


    /**
     * Returns the trip cover content element.
     *
     * @param string $key PHOTOS key of the cover photo
     * @param string $title Trip title
     * @param string $place Place of the trip
     * @param string $date First day of the trip as YYYY-MM-DD
     * @param string $text Introduction
     * @return array<string, mixed> Cover content element
     */
    protected function cover( string $key, string $title, string $place, string $date, string $text ) : array
    {
        return ['id' => Utils::uid(), 'type' => 'vista::cover', 'group' => 'main', 'data' => [
            'file' => ['id' => $this->wide( $key ), 'type' => 'file'],
            'title' => $title,
            'place' => $place,
            'date' => $date ?: null,
            'text' => $text,
        ]];
    }


    /**
     * Returns the Far & Light home page.
     *
     * @return PageView Home page
     */
    protected function home() : PageView
    {
        $fileId = $this->wide( 'cappadocia' );

        $config = [
            'website' => Validation::entry( 'website', ['title' => 'Far & Light'], 'config' ),
        ];

        $content = [
            $this->cover( 'cappadocia', 'Far & *Light*', 'Our holiday album', '',
                'Photos from our travels for family and friends. Pick a trip and enjoy the view.' ),
            ['id' => 'trips', 'type' => 'vista::trips', 'group' => 'main', 'data' => [
                'title' => 'Our *trips*',
                'action' => '\Aimeos\Cms\Actions\Trips',
            ]],
            ['id' => Utils::uid(), 'type' => 'vista::photos', 'group' => 'main', 'data' => [
                'title' => 'Favourite *moments*',
                'text' => 'A few photos from trips that didn\'t get their own page.',
                'layout' => 'squares',
                'files' => $this->files( ['santorini', 'marrakech', 'safari', 'hiker', 'santorini-sea', 'backpacker-lake'] ),
            ]],
        ];

        $meta = [
            'meta-tags' => Validation::entry( 'meta-tags', [
                'description' => 'Far & Light is the holiday photo album of Mara and Theo with photos from Japan, Iceland, Italy, Southeast Asia and the American West Coast.',
                'keywords' => 'holiday photos, travel photography, photo album, travel blog, Japan, Iceland, Italy',
            ], 'meta' ),
            'social-media' => Validation::entry( 'social-media', [
                'title' => 'Far & Light',
                'description' => 'Our holiday album with photos from Japan, Iceland, Italy, Southeast Asia and the American West Coast.',
                'file' => ['id' => $fileId, 'type' => 'file'],
            ], 'meta' ),
        ];

        return $this->saveRoot( 'Far & Light | Our Holiday Photo Album', $config, $meta, $content, '', $fileId );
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
     * Creates a Vista demo page below the given parent and returns it.
     *
     * @param array<string, mixed> $data Page attributes
     * @param array<int, array<string, mixed>> $content Content elements
     * @param PageView $parent Parent page
     * @return PageView Created page
     */
    protected function page( array $data, array $content, PageView $parent ) : PageView
    {
        $fileId = $this->ids( $content )[0] ?? $this->wide( 'cappadocia' );

        return $this->savePage( $data, $content, $parent, '', $fileId, [], 'holiday photos, travel photography, photo album, Far & Light' );
    }


    /**
     * Builds the Vista demo page tree.
     */
    protected function pages() : void
    {
        $home = $this->home();

        $this->addTrips( $home );
    }


    /**
     * Creates a trip page with a cover and photo sections below the home page.
     *
     * @param PageView $home Home page
     * @param string $name Page name
     * @param string $path Page URL path
     * @param string $cover PHOTOS key of the cover photo
     * @param string $title Cover headline
     * @param string $place Place of the trip
     * @param string $date First day of the trip as YYYY-MM-DD
     * @param string $text Introduction
     * @param array<int, array<string, mixed>> $sections Photo sections with title, text, layout and PHOTOS keys
     * @return PageView Created page
     */
    protected function trip( PageView $home, string $name, string $path, string $cover, string $title,
        string $place, string $date, string $text, array $sections ) : PageView
    {
        $content = [$this->cover( $cover, $title, $place, $date, $text )];

        foreach( $sections as $section )
        {
            $content[] = ['id' => Utils::uid(), 'type' => 'vista::photos', 'group' => 'main', 'data' => array_filter( [
                'title' => $section['title'] ?? null,
                'text' => $section['text'] ?? null,
                'layout' => $section['layout'] ?? 'rows',
                'files' => $this->files( $section['photos'] ),
            ] )];
        }

        return $this->page( [
            'lang' => 'en',
            'name' => $name,
            'title' => $name . ' | ' . $place . ' | Far & Light',
            'path' => $path,
            'type' => 'page',
            'status' => 1,
        ], $content, $home );
    }


    /**
     * Creates (once) a 16:9 full width image and returns its file ID.
     *
     * @param string $key PHOTOS key
     * @return string File ID
     */
    protected function wide( string $key ) : string
    {
        return $this->cropped( $key, 1920, 1080, true, [960, 1920] );
    }
}
