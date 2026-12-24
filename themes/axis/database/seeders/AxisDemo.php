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
 * Axis theme demo for the fictional Lenz Halvorsen architecture studio in Hamburg.
 */
class AxisDemo extends AbstractDemo
{
    /** @var array<string, string> Meta descriptions keyed by page path */
    protected const DESCRIPTIONS = [
        'projects' => 'Houses, apartment buildings, offices, schools and cultural buildings by Lenz Halvorsen Architects in Hamburg, from first sketch to completion.',
        'studio' => 'Lenz Halvorsen Architects is a studio of 22 architects and interior designers in Hamburg, founded in 2006 by Clara Lenz and Jonas Halvorsen.',
        'services' => 'Architecture, interior design, renovation and feasibility studies by Lenz Halvorsen Architects: how we work, what it costs and how long it takes.',
        'contact' => 'Visit Lenz Halvorsen Architects on Sandtorkai in Hamburg or tell us about your project: we reply within two working days.',
    ];

    /** Curated Unsplash photos used by the architecture studio demo */
    protected const PHOTOS = [
        'brick' => ['photo-1448630360428-65456885c650', 'Brick facade', [
            'en' => 'Corner of a dark brick building with white window frames against a deep blue sky',
            'de' => 'Ecke eines dunklen Klinkergebäudes mit weißen Fensterrahmen vor tiefblauem Himmel',
        ], 'height' => 1004],
        'cubes' => ['photo-1479839672679-a46483c0e7c8', 'Stacked white volumes', [
            'en' => 'White building of stacked cubic volumes with deep window reveals',
            'de' => 'Weißes Gebäude aus gestapelten Kuben mit tiefen Fensterlaibungen',
        ], 'height' => 2123],
        'dusk' => ['photo-1600585154340-be6161a56a0c', 'House at dusk', [
            'en' => 'Modern house with large glazing and warm light at dusk beneath an old tree',
            'de' => 'Modernes Haus mit großen Glasflächen und warmem Licht in der Dämmerung unter einem alten Baum',
        ], 'height' => 1000],
        'drawing' => ['photo-1503387762-592deb58ef4e', 'Drawing by hand', [
            'en' => 'Architect sketching a floor plan by hand on rolled-out tracing paper',
            'de' => 'Architekt skizziert einen Grundriss von Hand auf ausgerolltem Transparentpapier',
        ], 'height' => 844],
        'faceted' => ['photo-1487958449943-2429e8be8625', 'Faceted building', [
            'en' => 'Angular white building with faceted panels above a glazed base',
            'de' => 'Kantiges weißes Gebäude mit facettierter Fassade über einem verglasten Sockel',
        ], 'height' => 1000],
        'glass' => ['photo-1600573472550-8090b5e0745e', 'Glazed living space', [
            'en' => 'Open living space with floor-to-ceiling glazing, a steel staircase and a view of the pool',
            'de' => 'Offener Wohnraum mit raumhoher Verglasung, Stahltreppe und Blick auf den Pool',
        ], 'height' => 1000],
        'lounge' => ['photo-1524758631624-e2822e304c36', 'Lounge', [
            'en' => 'Bright lounge with white shell chairs, a reading lamp and timber shelves',
            'de' => 'Heller Aufenthaltsbereich mit weißen Schalensesseln, Leselampe und Holzregalen',
        ], 'height' => 1000],
        'loggias' => ['photo-1545324418-cc1a3fa10c00', 'Loggias', [
            'en' => 'Dark apartment building with stacked balconies against a clear sky',
            'de' => 'Dunkles Wohngebäude mit übereinanderliegenden Balkonen vor klarem Himmel',
        ], 'height' => 2000],
        'office' => ['photo-1497366811353-6870744d04b2', 'Open office', [
            'en' => 'Open office with a concrete ceiling, glass walls and a long meeting table',
            'de' => 'Offenes Büro mit Betondecke, Glaswänden und langem Besprechungstisch',
        ], 'height' => 1001],
        'oak' => ['photo-1600607687939-ce8a6c25118c', 'Oak-panelled living room', [
            'en' => 'Living room with an oak-panelled wall, a white sofa and an open kitchen behind',
            'de' => 'Wohnzimmer mit Eichenwand, weißem Sofa und offener Küche im Hintergrund',
        ], 'height' => 1020],
        'quiet' => ['photo-1519710164239-da123dc03ef4', 'Quiet interior', [
            'en' => 'White room with a round table, a wooden chair and a plant in soft daylight',
            'de' => 'Weißer Raum mit rundem Tisch, Holzstuhl und Pflanze in weichem Tageslicht',
        ], 'height' => 2250],
        'renovation' => ['photo-1517581177682-a085bb7ffb15', 'Renovation', [
            'en' => 'Old building during renovation with an opened wall and exposed brickwork',
            'de' => 'Altbau während der Sanierung mit geöffneter Wand und freigelegtem Mauerwerk',
        ], 'height' => 998],
        'site' => ['photo-1504307651254-35680f356dfd', 'Construction site', [
            'en' => 'Construction workers placing reinforcement on a concrete slab, seen from above',
            'de' => 'Bauarbeiter verlegen Bewehrung auf einer Betondecke, von oben gesehen',
        ], 'height' => 994],
        'stair' => ['photo-1502005229762-cf1b2da7c5d6', 'Staircase', [
            'en' => 'Oak staircase with a black steel railing and pendant lights in a white hall',
            'de' => 'Eichentreppe mit schwarzem Stahlgeländer und Pendelleuchten in einer weißen Halle',
        ], 'height' => 2250],
        'team' => ['photo-1522071820081-009f0129c71c', 'Team at work', [
            'en' => 'Team discussing a project around a table with laptops',
            'de' => 'Team bespricht ein Projekt an einem Tisch mit Laptops',
        ], 'height' => 1001],
        'terraces' => ['photo-1574362848149-11496d93a7c7', 'Terraced apartments', [
            'en' => 'Apartment building with brick facade and projecting balconies in evening sun',
            'de' => 'Wohnhaus mit Klinkerfassade und auskragenden Balkonen in der Abendsonne',
        ], 'height' => 1110],
        'timber' => ['photo-1600566753190-17f0baa2a6c3', 'Timber house', [
            'en' => 'House clad in larch and black timber with a cantilevered upper floor',
            'de' => 'Haus mit Lärchen- und schwarzer Holzverkleidung und auskragendem Obergeschoss',
        ], 'height' => 1000],
        'villa' => ['photo-1613490493576-7fde63acd811', 'White villa', [
            'en' => 'White villa with a timber soffit under the roof overhang and a long pool',
            'de' => 'Weiße Villa mit Holzuntersicht unter dem Dachüberstand und langem Pool',
        ], 'height' => 1000],
        'workspace' => ['photo-1497366216548-37526070297c', 'Workspace', [
            'en' => 'Long open workspace with a light floor, glass partitions and built-in kitchen',
            'de' => 'Langer offener Arbeitsbereich mit hellem Boden, Glastrennwänden und Einbauküche',
        ], 'height' => 1001],
        'wood' => ['photo-1600047509807-ba8f99d2cdde', 'House with timber volume', [
            'en' => 'Modern house with a timber-clad volume, white render and a lawn with stepping stones',
            'de' => 'Modernes Haus mit holzverkleidetem Baukörper, weißem Putz und Rasen mit Trittsteinen',
        ], 'height' => 1258],
    ];

    private string $element;
    private string $logoFile;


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
            'title' => 'Contact Lenz Halvorsen Architects in Hamburg',
            'path' => 'contact',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Tell us about the *site*',
                'subtitle' => 'Contact',
                'text' => 'A plot, an old building or just an idea: send us a few lines and photos. Clara or Jonas reply within two working days and suggest a first meeting on site.',
                'buttons' => [
                    ['label' => 'Start a project', 'url' => '#enquiry'],
                    ['label' => 'Call +49 40 555 18 60', 'url' => 'tel:+49405551860'],
                ],
                'files' => [['id' => $this->img( 'office' ), 'type' => 'file']],
            ]],
            ['id' => 'map', 'type' => 'map', 'group' => 'main', 'data' => [
                'title' => 'Visit the studio',
                'text' => "**Lenz Halvorsen Architects**\nSandtorkai 41 · 20457 Hamburg\nThird floor of the former warehouse, five minutes from U3 Baumwall.\n\n**Call**\n[+49 40 555 18 60](tel:+49405551860)",
                'location' => [
                    'latitude' => 53.543640,
                    'longitude' => 9.987850,
                    'zoom' => 16,
                ],
                'button' => 'Open in OpenStreetMap',
            ]],
            ['id' => 'enquiry', 'type' => 'contact', 'group' => 'main', 'data' => [
                'title' => 'Start a project',
                'description' => 'The more we know about the site, the brief and your timeline, the better our first meeting gets. All details are optional except your name and email.',
                'inputs' => [
                    ['field' => 'name', 'required' => true, 'input' => 'text'],
                    ['field' => 'email', 'required' => true, 'input' => 'text'],
                    ['field' => 'telephone', 'required' => false, 'input' => 'text'],
                    ['field' => 'Location of the site', 'required' => false, 'input' => 'text'],
                    ['field' => 'Project type', 'required' => false, 'input' => 'select', 'options' => "New building\nRenovation or extension\nInterior\nFeasibility study\nCompetition"],
                    ['field' => 'Budget', 'required' => false, 'input' => 'select', 'options' => "Under €500,000\n€500,000 to €2 million\nOver €2 million\nNot sure yet"],
                    ['field' => 'Your project', 'required' => false, 'input' => 'textarea'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the projects page with the project detail pages below the home page.
     *
     * @param PageView $home Home page
     * @param string $projectsId Pre-assigned ID of the projects page
     * @return static Same object for fluent calls
     */
    protected function addProjects( PageView $home, string $projectsId ) : static
    {
        $projects = $this->page( [
            'id' => $projectsId,
            'lang' => 'en',
            'name' => 'Projects',
            'title' => 'Projects | Lenz Halvorsen Architects Hamburg',
            'path' => 'projects',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => 'work', 'type' => 'axis::projects', 'group' => 'main', 'data' => [
                'subtitle' => 'Projects 2008–2026',
                'title' => 'Selected work',
                'text' => 'Houses, apartment buildings, workplaces and public buildings in Hamburg, northern Germany and beyond. Each one started with a walk across the site.',
                'layout' => 'index',
                'filters' => true,
                'parent-page' => ['value' => $projectsId, 'label' => 'Projects'],
                'order' => '-year',
                'limit' => 8,
            ]],
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'A site, a brief, *a question*?',
                'text' => 'Every project starts with a conversation. Tell us what you have in mind and we suggest a first meeting on site.',
                'buttons' => [
                    ['label' => 'Start a project', 'url' => '/contact#enquiry'],
                    ['label' => 'How we work', 'url' => '/services'],
                ],
            ]],
        ], $home );

        foreach( $this->projects() as $slug => $project ) {
            $this->project( $slug, $project, $projects );
        }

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
            'title' => 'Architecture, Interiors & Renovation | Lenz Halvorsen Architects',
            'path' => 'services',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'From the first line to the *last detail*',
                'subtitle' => 'Services',
                'text' => 'We plan new buildings, renovations and interiors through all nine work stages of the German fee scale HOAI, or take on single stages when you already have a team.',
                'buttons' => [
                    ['label' => 'Start a project', 'url' => '/contact#enquiry'],
                    ['label' => 'Fees', 'url' => '#fees'],
                ],
                'files' => [['id' => $this->img( 'drawing' ), 'type' => 'file']],
            ]],
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'How a project unfolds',
                'layout' => 'horizontal',
                'items' => [
                    ['label' => 'Stages 1–2', 'title' => 'Brief and concept', 'text' => 'We walk the site with you, clarify needs and budget and draw two or three different ideas.'],
                    ['label' => 'Stages 3–4', 'title' => 'Design and permit', 'text' => 'One idea becomes a design with costs, models and materials, then the planning application.'],
                    ['label' => 'Stages 5–7', 'title' => 'Details and tender', 'text' => 'Construction drawings down to 1:1, specifications and the selection of contractors with you.'],
                    ['label' => 'Stages 8–9', 'title' => 'Site and handover', 'text' => 'We manage the site, control costs and quality and hand over a building with complete documentation.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'What we do',
                'cards' => [
                    ['title' => 'New buildings', 'text' => 'Houses, apartment buildings, offices and schools, designed for their place and built to last.', 'file' => ['id' => $this->img( 'wood' ), 'type' => 'file']],
                    ['title' => 'Renovation and extension', 'text' => 'We read old buildings carefully, keep what is good and add what is missing.', 'file' => ['id' => $this->img( 'renovation' ), 'type' => 'file']],
                    ['title' => 'Interiors', 'text' => 'Floor plans, built-in furniture, lighting and materials from one hand.', 'file' => ['id' => $this->img( 'quiet' ), 'type' => 'file']],
                    ['title' => 'Studies and competitions', 'text' => 'Feasibility studies for plots and buildings, competition entries for public clients.', 'file' => ['id' => $this->img( 'drawing' ), 'type' => 'file']],
                ],
            ]],
            ['id' => 'fees', 'type' => 'pricing', 'group' => 'main', 'data' => [
                'title' => 'Fees',
                'text' => 'Our fees follow the German fee scale HOAI. Smaller assignments are charged at a fixed price agreed before we start.',
                'items' => [
                    [
                        'name' => 'Feasibility study',
                        'prices' => [['id' => 'study', 'amount' => 2900, 'label' => '€2,900', 'unit' => 'fixed price']],
                        'text' => 'Find out what your plot or building allows before you buy or plan.',
                        'features' => "- Site visit and planning law check\n- Two massing options\n- Cost estimate\n- Ready in four weeks",
                        'url' => '/contact#enquiry',
                        'button' => 'Request a study',
                    ],
                    [
                        'name' => 'Full service',
                        'prices' => [['id' => 'full', 'amount' => 14, 'label' => '12–16%', 'unit' => 'of construction costs']],
                        'text' => 'One studio from the first sketch to the handover of the keys.',
                        'features' => "- All nine HOAI work stages\n- Site management and cost control\n- Interior and lighting design\n- Engineers coordinated by us",
                        'url' => '/contact#enquiry',
                        'button' => 'Talk about your project',
                        'highlight' => true,
                        'badge' => 'Most requested',
                    ],
                    [
                        'name' => 'Interior design',
                        'prices' => [['id' => 'interior', 'amount' => 95, 'label' => '€95', 'unit' => 'per m²']],
                        'text' => 'For apartments, practices and offices without changes to the structure.',
                        'features' => "- Floor plan and furniture layout\n- Built-in joinery drawings\n- Lighting and material concept\n- Site visits with the contractors",
                        'url' => '/contact#enquiry',
                        'button' => 'Request an offer',
                    ],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Questions about working with us',
                'items' => [
                    ['title' => 'How long does it take to build a house?', 'text' => 'Plan around 9 months for design and permit and 12 to 15 months on site. A feasibility study before buying a plot takes four weeks.'],
                    ['title' => 'Do you work outside Hamburg?', 'text' => 'Yes, mostly in northern Germany and Denmark. For projects further away we work with a local partner for site management.'],
                    ['title' => 'Can we hire you for single stages only?', 'text' => 'Of course. Many clients start with a concept or a feasibility study and decide on the next stages afterwards.'],
                    ['title' => 'How do you keep costs under control?', 'text' => 'We estimate costs at every stage, compare them with your budget and only move on when you approve them.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'Let\'s walk *the site* together',
                'text' => 'The first meeting on site is free of charge and without obligation.',
                'buttons' => [
                    ['label' => 'Start a project', 'url' => '/contact#enquiry'],
                    ['label' => 'Call +49 40 555 18 60', 'url' => 'tel:+49405551860'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the studio page below the home page.
     *
     * @param PageView $home Home page
     * @return static Same object for fluent calls
     */
    protected function addStudio( PageView $home ) : static
    {
        $this->page( [
            'lang' => 'en',
            'name' => 'Studio',
            'title' => 'About the Studio | Lenz Halvorsen Architects Hamburg',
            'path' => 'studio',
            'type' => 'page',
            'status' => 1,
        ], [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Twenty-two people, one *long table*',
                'subtitle' => 'Studio',
                'text' => 'Clara Lenz and Jonas Halvorsen founded the studio in 2006 in a former coffee warehouse on Sandtorkai. Today architects, interior designers and model builders work here side by side.',
                'buttons' => [
                    ['label' => 'See our projects', 'url' => '/projects'],
                    ['label' => 'Join the studio', 'url' => 'mailto:jobs@lenz-halvorsen.example'],
                ],
                'files' => [['id' => $this->img( 'workspace' ), 'type' => 'file']],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'team' ), 'type' => 'file'],
                'position' => 'grid-start',
                'ratio' => '1-1',
                'text' => "## Three things we believe in\n\nGood buildings come from listening, not from a signature style. That is why our houses look different from each other but share the same care.\n\n- Build less, but better\n- Use materials that age with dignity\n- Design for the people who use a building, not for photos",
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'The studio in numbers',
                'layout' => 'figures',
                'cards' => [
                    ['title' => '2006', 'text' => 'Founded on Sandtorkai in Hamburg'],
                    ['title' => '22', 'text' => 'Architects, interior designers and model builders'],
                    ['title' => '140', 'text' => 'Projects built in twenty years'],
                    ['title' => '14', 'text' => 'Architecture awards and recognitions'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'timeline', 'group' => 'main', 'data' => [
                'title' => 'Milestones',
                'items' => [
                    ['label' => '2006', 'title' => 'Two desks on Sandtorkai', 'text' => 'Clara Lenz and Jonas Halvorsen open the studio after ten years in Copenhagen and Basel.'],
                    ['label' => '2011', 'title' => 'First competition win', 'text' => 'The fire station in Hamburg-Nord becomes our first public building.'],
                    ['label' => '2017', 'title' => 'Interior department', 'text' => 'Furniture, lighting and materials join the studio under the lead of Mira Okafor.'],
                    ['label' => '2023', 'title' => 'German Architecture Prize', 'text' => 'Recognition for the Elbhang house and its timber construction.'],
                    ['label' => '2026', 'title' => 'Twenty years', 'text' => 'With the Altona library under construction, the studio celebrates its anniversary.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'testimonial', 'group' => 'main', 'data' => [
                'title' => 'Clients about working with us',
                'items' => [
                    ['name' => 'Henrike Sauer', 'role' => 'Head of the Altona public library', 'text' => 'They asked readers, librarians and the cleaning staff what a library needs. You can feel that in every corner of the design.'],
                    ['name' => 'Malte & Sanna Brodersen', 'role' => 'Haus am Elbhang', 'text' => 'Three years from the first walk across the plot to moving in, and the house still surprises us with how the light changes.'],
                ],
            ]],
        ], $home );

        return $this;
    }


    /**
     * Creates the shared Lenz Halvorsen footer and returns its ID.
     *
     * @return string Element ID
     */
    protected function element() : string
    {
        return $this->element ??= $this->saveElement( 'cards', 'Lenz Halvorsen footer', ['title' => 'Lenz Halvorsen Architects', 'cards' => [
            ['title' => 'Studio', 'text' => 'Architecture, interiors and renovation from Hamburg since 2006. Member of the Hamburg Chamber of Architects.'],
            ['title' => 'Projects', 'text' => "- [Residential](/projects?typology=residential#work)\n- [Culture & education](/projects?typology=cultural#work)\n- [Office & commercial](/projects?typology=commercial#work)"],
            ['title' => 'Services', 'text' => "- [New buildings](/services)\n- [Fees](/services#fees)\n- [Start a project](/contact#enquiry)"],
            ['title' => 'Follow', 'text' => "- [Instagram](https://www.instagram.com/)\n- [LinkedIn](https://www.linkedin.com/)\n- [Jobs](mailto:jobs@lenz-halvorsen.example)"],
        ]] );
    }


    /**
     * Returns the ID of the primary architecture image.
     *
     * @return string File ID
     */
    protected function file() : string
    {
        return $this->img( 'dusk' );
    }


    /**
     * Creates the Lenz Halvorsen home page and returns it.
     *
     * @param string $projectsId Pre-assigned ID of the projects page
     * @return PageView Home page
     */
    protected function home( string $projectsId ) : PageView
    {
        $elementId = $this->element();
        $fileId = $this->file();
        $logoId = $this->logoFile();

        $config = [
            'website' => Validation::entry( 'website', ['title' => 'Lenz Halvorsen Architects'], 'config' ),
        ] + $this->logos( $logoId ) + [
            'axis::studio' => [
                'type' => 'axis::studio',
                'files' => [],
                'data' => [
                    'name' => 'Lenz Halvorsen Architects',
                    'street-address' => 'Sandtorkai 41',
                    'postal-code' => '20457',
                    'locality' => 'Hamburg',
                    'country' => 'DE',
                    'telephone' => '+49 40 555 18 60',
                    'email' => 'studio@lenz-halvorsen.example',
                    'enquiry' => '/contact#enquiry',
                    'founded' => 2006,
                    'notice' => 'Visits by appointment. Models and material samples can be viewed in the studio.',
                    'hours' => [
                        ['id' => 'mon', 'day' => 'Monday', 'opens' => '09:00', 'closes' => '18:00'],
                        ['id' => 'tue', 'day' => 'Tuesday', 'opens' => '09:00', 'closes' => '18:00'],
                        ['id' => 'wed', 'day' => 'Wednesday', 'opens' => '09:00', 'closes' => '18:00'],
                        ['id' => 'thu', 'day' => 'Thursday', 'opens' => '09:00', 'closes' => '18:00'],
                        ['id' => 'fri', 'day' => 'Friday', 'opens' => '09:00', 'closes' => '16:00'],
                    ],
                ],
            ],
        ];

        $content = [
            ['id' => Utils::uid(), 'type' => 'hero', 'group' => 'main', 'data' => [
                'title' => 'Buildings that *grow better* with age',
                'subtitle' => 'Architecture & interiors, Hamburg',
                'text' => 'We design houses, apartment buildings, workplaces and public buildings from timber, brick and concrete: calm, precise and made for the people who use them every day.',
                'buttons' => [
                    ['label' => 'See our projects', 'url' => '/projects'],
                    ['label' => 'Start a project', 'url' => '/contact#enquiry'],
                ],
                'files' => [['id' => $this->img( 'dusk' ), 'type' => 'file']],
            ]],
            ['id' => Utils::uid(), 'type' => 'axis::projects', 'group' => 'main', 'data' => [
                'subtitle' => 'Recent work',
                'title' => 'Selected projects',
                'text' => 'A house above the Elbe, a library for Altona and an office that turns a 1960s block inside out.',
                'layout' => 'feature',
                'parent-page' => ['value' => $projectsId, 'label' => 'Projects'],
                'order' => '_lft',
                'limit' => 4,
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'What we do',
                'cards' => [
                    ['title' => 'Architecture', 'text' => 'New buildings from the first sketch to the handover of the keys.', 'url' => '/services', 'file' => ['id' => $this->img( 'wood' ), 'type' => 'file']],
                    ['title' => 'Renovation', 'text' => 'Old buildings read carefully, repaired and extended for the next century.', 'url' => '/services', 'file' => ['id' => $this->img( 'renovation' ), 'type' => 'file']],
                    ['title' => 'Interiors', 'text' => 'Floor plans, joinery, light and materials designed as one.', 'url' => '/services', 'file' => ['id' => $this->img( 'quiet' ), 'type' => 'file']],
                    ['title' => 'Studies', 'text' => 'Find out what a plot or building allows before you commit.', 'url' => '/services#fees', 'file' => ['id' => $this->img( 'drawing' ), 'type' => 'file']],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'image-text', 'group' => 'main', 'data' => [
                'file' => ['id' => $this->img( 'drawing' ), 'type' => 'file'],
                'position' => 'grid-end',
                'ratio' => '1-1',
                'text' => "## Every project starts on the site\n\nBefore we draw a single line, we walk the plot with you at different times of day. Where does the light come from, where does the wind blow, what do the neighbours see? The answers shape the building.\n\n- First meeting on site free of charge\n- Hand sketches and models instead of renderings only\n- Costs checked at every stage",
            ]],
            ['id' => Utils::uid(), 'type' => 'cards', 'group' => 'main', 'data' => [
                'title' => 'Twenty years of building',
                'layout' => 'figures',
                'cards' => [
                    ['title' => '140', 'text' => 'Projects built since 2006'],
                    ['title' => '22', 'text' => 'Architects and interior designers'],
                    ['title' => '14', 'text' => 'Awards and recognitions'],
                    ['title' => '68%', 'text' => 'Of our buildings in timber or hybrid construction'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'testimonial', 'group' => 'main', 'data' => [
                'title' => 'What clients say',
                'items' => [
                    ['name' => 'Malte & Sanna Brodersen', 'role' => 'Haus am Elbhang', 'text' => 'They spent a whole Sunday on our plot before drawing anything. The house now frames exactly the views we loved that day.'],
                    ['name' => 'Dr. Katrin Moll', 'role' => 'Managing director, Elbkontor', 'text' => 'Our office was a dark 1960s block. Now people come in early because they like being there.'],
                    ['name' => 'Henrike Sauer', 'role' => 'Head of the Altona public library', 'text' => 'Clear processes, honest cost forecasts and a design that our readers already love on paper.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'questions', 'group' => 'main', 'data' => [
                'title' => 'Frequently asked questions',
                'items' => [
                    ['title' => 'What does a first meeting cost?', 'text' => 'Nothing. We visit your site or building, listen to your ideas and tell you honestly how we would approach the project.'],
                    ['title' => 'Do you also take on small projects?', 'text' => 'Yes. A careful extension or a new kitchen gets the same attention as an apartment building.'],
                    ['title' => 'How are your fees calculated?', 'text' => 'Following the German fee scale HOAI, based on construction costs and work stages. Studies and interiors have fixed prices.'],
                    ['title' => 'Do you build sustainably?', 'text' => 'Two thirds of our buildings use timber or hybrid structures, and every design includes an energy and life cycle assessment.'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'cta', 'group' => 'main', 'data' => [
                'title' => 'Have a site *in mind*?',
                'text' => 'Tell us about your plot, building or idea. We reply within two working days and suggest a first meeting on site.',
                'buttons' => [
                    ['label' => 'Start a project', 'url' => '/contact#enquiry'],
                    ['label' => 'Call +49 40 555 18 60', 'url' => 'tel:+49405551860'],
                ],
            ]],
            ['id' => Utils::uid(), 'type' => 'reference', 'refid' => $elementId, 'group' => 'footer'],
        ];

        $meta = [
            'meta-tags' => Validation::entry( 'meta-tags', [
                'description' => 'Lenz Halvorsen Architects designs houses, apartment buildings, offices and public buildings in Hamburg, from the first sketch to the handover.',
                'keywords' => 'Lenz Halvorsen, architects Hamburg, Architekten Hamburg, architecture studio, interior design, renovation, timber construction',
            ], 'meta' ),
            'social-media' => Validation::entry( 'social-media', [
                'title' => 'Lenz Halvorsen Architects | Hamburg',
                'description' => 'Calm, precise buildings from timber, brick and concrete, designed for the people who use them every day.',
                'file' => ['id' => $fileId, 'type' => 'file'],
            ], 'meta' ),
        ];

        $node = new Page( ['source' => 'en'] );
        $node->save();

        $page = $node->variants()->create( [
            'lang' => 'en',
            'name' => 'Home',
            'title' => 'Lenz Halvorsen Architects | Architecture & Interiors in Hamburg',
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
            'title' => 'Lenz Halvorsen Architects | Architecture & Interiors in Hamburg',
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
     * Creates the Lenz Halvorsen SVG logo and returns its file ID.
     *
     * @return string File ID
     */
    protected function logoFile() : string
    {
        if( !isset( $this->logoFile ) )
        {
            $svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 360 80" role="img" aria-labelledby="title desc">
  <title id="title">Lenz Halvorsen Architects logo</title>
  <desc id="desc">LENZ HALVORSEN wordmark above a thin rule with a short rust-coloured segment and the word ARCHITECTS</desc>
  <style>@media (prefers-color-scheme: dark) { .ink { fill: #F3F1EC } .rule { stroke: #F3F1EC } .accent { stroke: #E58A62 } }</style>
  <text class="ink" x="0" y="38" fill="#161616" font-family="Helvetica Neue, Helvetica, Arial, sans-serif" font-size="30" font-weight="300" letter-spacing="3">LENZ HALVORSEN</text>
  <path class="rule" d="M0 50.5h300" stroke="#161616" stroke-width="1"/>
  <path class="accent" d="M0 50.5h28" stroke="#A13F1D" stroke-width="3"/>
  <text class="ink" x="0" y="70" fill="#161616" font-family="ui-monospace, SFMono-Regular, Menlo, Consolas, monospace" font-size="11" letter-spacing="5">ARCHITECTS · HAMBURG</text>
</svg>
SVG;

            $this->logoFile = $this->svgFile(
                $svg,
                'lenz-halvorsen-logo.svg',
                'Lenz Halvorsen Architects logo',
                'LENZ HALVORSEN wordmark above a thin rule with a short rust-coloured segment and the word ARCHITECTS',
            );
        }

        return $this->logoFile;
    }


    /**
     * Creates an Axis demo page below the given parent and returns it.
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

        return $this->savePage( $data, $content, $parent, $elementId, $fileId, $footer, 'Lenz Halvorsen, architects Hamburg, architecture, interior design, renovation' );
    }


    /**
     * Builds the Axis architecture studio demo page tree.
     */
    protected function pages() : void
    {
        $projectsId = ( new PageView() )->newUniqueId();
        $home = $this->home( $projectsId );

        $this->addProjects( $home, $projectsId )
            ->addStudio( $home )
            ->addServices( $home )
            ->addContact( $home );
    }


    /**
     * Creates a hidden project detail page below the projects page.
     *
     * @param string $slug URL segment of the project below the projects path
     * @param array<string, mixed> $project Project data incl. the photo keys in "photos"
     * @param PageView $parent Projects page
     * @return PageView Created project page
     */
    protected function project( string $slug, array $project, PageView $parent ) : PageView
    {
        $fileIds = array_map( fn( $key ) => $this->img( $key ), $project['photos'] );
        $title = $project['name'] . ', ' . $project['location'] . ' | Lenz Halvorsen Architects';
        $description = mb_strimwidth( $project['lead'], 0, 160, '…' );

        $data = array_diff_key( $project, ['photos' => 1] ) + [
            'files' => array_map( fn( $id ) => ['id' => $id, 'type' => 'file'], $fileIds ),
            'photographer' => 'Studio Lenz Halvorsen',
        ];

        return $this->page( [
            'lang' => 'en',
            'name' => $project['name'],
            'title' => $title,
            'path' => 'projects/' . $slug,
            'type' => 'project',
            'status' => 2,
            'meta' => [
                'meta-tags' => Validation::entry( 'meta-tags', [
                    'description' => $description,
                    'keywords' => $project['name'] . ', ' . $project['location'] . ', architecture, Lenz Halvorsen',
                ], 'meta' ),
                'social-media' => Validation::entry( 'social-media', [
                    'title' => $title,
                    'description' => $description,
                    'file' => ['id' => $fileIds[0], 'type' => 'file'],
                ], 'meta' ),
            ],
        ], [
            ['id' => Utils::uid(), 'type' => 'axis::project', 'group' => 'main', 'data' => $data],
        ], $parent );
    }


    /**
     * Returns the projects of the studio keyed by their URL segment.
     *
     * @return array<string, array<string, mixed>> Project data incl. the photo keys in "photos"
     */
    protected function projects() : array
    {
        return [
            'haus-am-elbhang' => [
                'photos' => ['dusk', 'oak', 'stair'], 'name' => 'Haus am Elbhang', 'location' => 'Hamburg-Blankenese',
                'year' => 2023, 'typology' => 'residential', 'status' => 'completed', 'area' => 286, 'client' => 'Private',
                'award' => 'German Architecture Prize 2023',
                'lead' => 'A timber house on a steep plot above the Elbe, built around a 120-year-old oak tree.',
                'text' => "The plot falls twelve metres towards the river and an old oak stands right in its middle. Instead of felling it, we split the house into two volumes that step down the slope on either side of the tree.\n\nThe structure is cross-laminated timber on a concrete base. Inside, oak floors and panelling continue the warmth of the facade, and every room has a window towards the tree or the river.\n\n- Timber construction with a concrete plinth\n- Ground source heat pump and photovoltaics\n- Rainwater collected for the garden",
                'values' => [['Structural engineer', 'Ferrari Gerber Ingenieure'], ['Energy standard', 'KfW Efficiency House 40']],
                'team' => 'Clara Lenz, Jonas Halvorsen, Mira Okafor, Leon Brandt',
            ],
            'mediathek-altona' => [
                'photos' => ['faceted', 'site', 'lounge'], 'name' => 'Mediathek Altona', 'location' => 'Hamburg-Altona',
                'year' => 2026, 'typology' => 'cultural', 'status' => 'construction', 'area' => 4850, 'client' => 'Bücherhallen Hamburg',
                'lead' => 'A public library with a folded roof that opens towards the square and brings daylight deep into the reading rooms.',
                'text' => "The library replaces a 1970s building on a busy square. Its faceted roof rises where the reading rooms need height and drops where it meets the neighbouring houses.\n\nOn the ground floor, a café, the children's library and a makerspace stay open until late. Upstairs, quiet reading rooms look out over the rooftops of Altona.",
                'values' => [['Competition', '1st prize, 2021'], ['Completion', 'Autumn 2026']],
                'team' => 'Jonas Halvorsen, Paula Wendt, Ilias Demir',
            ],
            'elbkontor' => [
                'photos' => ['office', 'workspace'], 'name' => 'Elbkontor', 'location' => 'Hamburg-Hammerbrook',
                'year' => 2024, 'typology' => 'commercial', 'status' => 'completed', 'area' => 6200, 'client' => 'Elbkontor GmbH',
                'lead' => 'A dark 1960s office block turned inside out: a new atrium, exposed concrete and workplaces full of daylight.',
                'text' => "Instead of demolishing the building, we cut a four-storey atrium into its core and removed the suspended ceilings. The exposed concrete now stores heat and cool air, and glass walls let daylight reach the middle of each floor.\n\nKeeping the structure saved around 3,400 tonnes of CO₂ compared to a new building.",
                'values' => [['Certification', 'DGNB Gold'], ['CO₂ saved', 'approx. 3,400 t']],
                'team' => 'Clara Lenz, Leon Brandt, Sophie Albers',
            ],
            'feuerwache-nord' => [
                'photos' => ['brick'], 'name' => 'Feuerwache Nord', 'location' => 'Hamburg-Barmbek',
                'year' => 2013, 'typology' => 'public', 'status' => 'completed', 'area' => 3100, 'client' => 'Free and Hanseatic City of Hamburg',
                'award' => 'BDA Hamburg Architecture Prize',
                'lead' => 'A fire station in dark brick whose large gates and deep window reveals give it the calm presence of a warehouse.',
                'text' => 'Our first public building, won in an open competition in 2011. The dark clinker brick ties the station to the industrial buildings of the neighbourhood, while the white window frames mark the rooms where the crews live and train.',
                'team' => 'Clara Lenz, Jonas Halvorsen',
            ],
            'villa-sa-punta' => [
                'photos' => ['villa', 'glass'], 'name' => 'Villa Sa Punta', 'location' => 'Port d\'Andratx, Mallorca',
                'year' => 2022, 'typology' => 'residential', 'status' => 'completed', 'area' => 410, 'client' => 'Private',
                'lead' => 'A white holiday house with a deep timber roof overhang that shades the terraces and frames the view of the sea.',
                'text' => 'Thick walls and the deep roof keep the rooms cool without air conditioning for most of the summer. Large sliding windows open the living room completely to the terrace and the pool.',
                'values' => [['Local architect', 'Estudi Ferrer, Palma']],
                'team' => 'Jonas Halvorsen, Mira Okafor',
            ],
            'wohnhof-winterhude' => [
                'photos' => ['loggias', 'terraces'], 'name' => 'Wohnhof Winterhude', 'location' => 'Hamburg-Winterhude',
                'year' => 2021, 'typology' => 'residential', 'status' => 'completed', 'area' => 7800, 'client' => 'Baugenossenschaft Hamburger Wohnen eG',
                'lead' => 'Sixty-four cooperative apartments around a shared garden, each with a deep loggia facing the courtyard.',
                'text' => 'The apartments range from one to five rooms, so families, students and older residents live side by side. Laundry, workshop and a guest apartment are shared on the ground floor around the garden.',
                'values' => [['Apartments', '64'], ['Subsidised', '22 apartments']],
                'team' => 'Clara Lenz, Paula Wendt, Ilias Demir',
            ],
            'haus-in-den-kiefern' => [
                'photos' => ['timber', 'wood'], 'name' => 'Haus in den Kiefern', 'location' => 'Sylt',
                'year' => 2019, 'typology' => 'residential', 'status' => 'completed', 'area' => 180, 'client' => 'Private',
                'lead' => 'A holiday house clad in larch and charred timber, its upper floor cantilevered towards the pine forest.',
                'text' => 'The larch facade will turn silver-grey within a few years and blend into the pine trunks around it. The ground floor is sheltered from the wind, while the bedrooms float above it with views across the treetops.',
                'team' => 'Jonas Halvorsen, Leon Brandt',
            ],
            'praxis-am-hafen' => [
                'photos' => ['quiet', 'lounge'], 'name' => 'Praxis am Hafen', 'location' => 'Hamburg-HafenCity',
                'year' => 2020, 'typology' => 'interior', 'status' => 'completed', 'area' => 340, 'client' => 'Dr. Feld & Partner',
                'lead' => 'A dental practice that feels more like a quiet apartment, with soft daylight, oak joinery and no waiting-room clutter.',
                'text' => 'Treatment rooms line the windows, while the reception and waiting area sit in the middle under a light ceiling. Built-in oak furniture hides all technical equipment.',
                'team' => 'Mira Okafor, Sophie Albers',
            ],
            'grundschule-am-park' => [
                'photos' => ['cubes'], 'name' => 'Grundschule am Park', 'location' => 'Lüneburg',
                'year' => 2025, 'typology' => 'cultural', 'status' => 'competition', 'area' => 5400, 'client' => 'City of Lüneburg',
                'award' => '2nd prize',
                'lead' => 'Stacked classroom clusters around shared learning halls, with roof terraces as outdoor classrooms.',
                'text' => 'Our competition entry groups four classrooms with a shared learning hall into one cluster. Stacked and shifted against each other, the clusters create covered outdoor spaces and roof terraces for teaching outside.',
                'team' => 'Paula Wendt, Ilias Demir',
            ],
            'speicher-umbau' => [
                'photos' => ['renovation', 'stair'], 'name' => 'Speicher Umbau', 'location' => 'Lübeck',
                'year' => 2027, 'typology' => 'residential', 'status' => 'concept', 'area' => 1250, 'client' => 'Private',
                'lead' => 'Converting a listed salt warehouse into twelve lofts while keeping its brick walls and timber beams visible.',
                'text' => 'The heavy timber structure of the warehouse stays exposed in every loft. New elements in oak and blackened steel are clearly set apart from the historic fabric, in close dialogue with the monument authority.',
                'team' => 'Clara Lenz, Leon Brandt',
            ],
        ];
    }
}
