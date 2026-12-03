<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Commands;

use Aimeos\Cms\Commands;
use Aimeos\Cms\Concerns\Joomla\Categories;
use Aimeos\Cms\Concerns\Joomla\Changes;
use Aimeos\Cms\Concerns\Joomla\Home;
use Aimeos\Cms\Concerns\Joomla\Menu;
use Aimeos\Cms\Concerns\Joomla\Reports;
use Aimeos\Cms\Concerns\Joomla\Translations;
use Aimeos\Cms\Concerns\Vanished;
use Aimeos\Cms\Import\Files;
use Aimeos\Cms\Import\Joomla;
use Aimeos\Cms\Import\Status;
use Aimeos\Cms\Import\Tally;
use Aimeos\Cms\Models\PageView;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;


class JoomlaImport extends Commands
{
    use Categories;
    use Changes;
    use Home;
    use Menu;
    use Reports;
    use Translations;
    use Vanished;


    /**
     * Command name
     */
    protected $signature = 'cms:joomla-import
        {--connection=joomla : Database connection name for the Joomla database}
        {--domain= : Domain name for the imported pages}
        {--lang=en : Language code for the imported pages}
        {--tenant= : Tenant ID for multi-tenant setups}
        {--editor=joomla-import : Editor name for imported records}
        {--file-base= : Base URL for Joomla files (e.g. https://example.com)}
        {--prefix=#__ : Joomla database table prefix}
        {--menu=mainmenu : Menu type to use for page hierarchy}
        {--language=* : Joomla language tag imported as page translation with its code and optional URL of a separate domain (e.g. --language=de-DE:de or --language=fr-FR:fr:https://example.fr/)}
        {--suffix : Joomla adds ".html" to the URLs (the "sef_suffix" setting), the suffix is removed from the URLs of the redirects}
        {--timezone= : Time zone of the Joomla site (the "offset" setting) the dates of calendar fields are shown in (e.g. Europe/Berlin), UTC by default}
        {--since= : Only import the articles changed since the date (e.g. 2026-01-31) including their translations, the pages of the others are kept as imported before. The date is in the --timezone of the Joomla site. Articles published or expired since count as changed, also by the publishing dates of the menu items linking to them or their categories (not of URL or alias menu items) and articles and translations whose category or one of its parents was saved since (e.g. changed access, state, name or alias), renamed menu items rename the pages of their articles and translations and the root page is compared with the home menu item in every run, but other changes of menu item options or modules, state changes Joomla does not record as modification (publishing, unpublishing, archiving or featuring articles from the article list) and articles whose import failed in a previous run need an import without --since}
        {--sql-fields : Run the queries of custom SQL fields on the Joomla database to show the option texts of their values instead of the stored values, use a database user without write and FILE privileges}
        {--dry-run : Show what would be imported without making changes}';

    /**
     * Command description
     */
    protected $description = 'Imports Joomla articles into Pagible CMS pages';

    /** Maximum number of article and translation texts fetched at once, the texts can contain large HTML and embedded images */
    protected const TEXT_SIZE = 250;

    /** Why the pages of previous imports are disabled, see Vanished */
    protected const VANISHED_REASON = "its Joomla article, category or menu item isn't imported any more, e.g. it was deleted, trashed or unpublished";

    /** Source records whose pages are disabled in plural, see Vanished */
    protected const VANISHED_SOURCE = 'Joomla articles, categories or menu items';

    /** Only the IDs of the imported articles are kept, the menu parents are kept separately */
    protected bool $slimPages = false;


    /**
     * Execute command
     *
     * Each run creates new reader, wiring and run objects, so nothing of a previous run in the same process is reused.
     */
    public function handle(): int
    {
        // the --since date is in the time zone of the Joomla site like the dates Joomla shows
        if( !$this->init( 'Joomla' ) || !( $timezone = $this->timezoneOption() ) || !$this->sinceOption( $timezone ) ) {
            return self::FAILURE;
        }

        // base URLs without scheme would be relative paths of the files and couldn't recognize the URLs of the site
        if( ( $fileBase = Joomla\Origin::baseUrl( $this->fileBase ) ) !== $this->fileBase )
        {
            $this->warn( "Using {$fileBase} for --file-base without scheme." );
            $this->fileBase = $fileBase;
        }

        $host = new Joomla\Host(
            warn: $this->warn( ... ),
            warnOnce: fn( string $msg ) => $this->warnOnce( $msg, $msg ),
            // texts, tags and field values of articles which weren't prefetched are only reported in the debug output
            debug: fn( string $msg ) => $this->line( $msg, null, 'vvv' ),
            image: $this->imageFile( ... ),
            pageData: $this->pageData( ... ),
            timezone: $timezone
        );
        $reader = new Joomla\Reader( DB::connection( $this->connection ), $this->stringOption( 'prefix' ), $host->warn, !empty( $this->option( 'sql-fields' ) ) );
        $origin = new Joomla\Origin( $this->domain, $this->fileBase, !empty( $this->option( 'suffix' ) ) );
        Joomla\MenuItem::reset();
        $this->wiring = Joomla\Wiring::read( $reader, $host, $origin, $this->stringOption( 'menu' ), (array) $this->option( 'language' ), $this->lang );

        $articles = $this->wiring->index->articles( $this->since !== null );

        // without articles, the menu items and redirects are still imported and the pages of previous imports are disabled
        if( $articles->categoryIds === [] ) {
            $this->warn( 'No Joomla articles found.' );
        } else {
            $this->info( 'Found ' . count( $articles->categoryIds ) . ' Joomla articles.' );
        }

        if( $articles->translations !== [] ) {
            $this->info( 'Found ' . array_sum( array_map( 'count', $articles->translations ) ) . ' Joomla article translations.' );
        }

        if( $this->option( 'dry-run' ) ) {
            $this->printDryRun( $reader, $articles );
            return self::SUCCESS;
        }

        $root = $this->getOrCreateRoot( $this->domain );
        $this->startRun( $reader, $articles, $root );
        $this->importContent( $root );

        return $this->summary();
    }


    /**
     * Creates the objects of the run and the modification times of the articles, the same for the import and the dry run.
     *
     * @param Joomla\Reader $reader Reader for the Joomla database
     * @param Joomla\Articles $articles Imported articles and translations
     * @param PageView|null $root Root page or NULL if the dry run finds none, an import would create it
     */
    protected function startRun( Joomla\Reader $reader, Joomla\Articles $articles, ?PageView $root ): void
    {
        $this->run = $this->wiring->run( $articles, $this->updatesRoot( $root ) );
        // the modification times are needed by prefetch() and unchangedSince() before anything is imported
        $this->changed = $this->since !== null
            ? ( new Joomla\Tracker( $reader, $this->wiring->site ) )->changed( $articles, $this->since )
            : [];
    }


    /**
     * Tests if the import may update the root page, i.e. if it's created by the import or was imported before and wasn't changed since.
     *
     * @param PageView|null $root Root page or NULL if the dry run finds none, an import would create it
     */
    protected function updatesRoot( ?PageView $root ): bool
    {
        return !$root || $this->isImported( $root );
    }


    /**
     * Returns the time zone of the Joomla site from the --timezone option.
     *
     * @return \DateTimeZone|null Time zone, UTC without option or NULL if the option is invalid
     */
    protected function timezoneOption(): ?\DateTimeZone
    {
        try {
            return new \DateTimeZone( $this->stringOption( 'timezone' ) ?: Joomla\Date::TIMEZONE );
        } catch( \Exception ) {
            $this->error( 'Invalid time zone for --timezone: ' . $this->stringOption( 'timezone' ) );
            return null;
        }
    }


    /**
     * Imports an image of an article, a category or an HTML tag.
     *
     * @param string $path Path or URL of the image, the suffix of the Joomla 4+ media field is removed
     * @param string $alt Alternative text used as file name, the file name of the path if empty
     * @return string|null ID of the file or NULL if there's no image
     */
    protected function imageFile( string $path, string $alt ): ?string
    {
        // the article, category, field and HTML images are all imported here, so the suffix is removed in one place
        if( ( $path = Joomla\Texts::imagePath( $path ) ) === '' ) {
            return null;
        }

        $name = basename( parse_url( $path, PHP_URL_PATH ) ?: 'image' );

        return $this->createFile( Files::mime( $path ), $alt ?: $name, Files::url( $path, $this->fileBase ) );
    }


    /**
     * Imports the home pages, the menu items with their categories and articles and the remaining articles below their categories.
     *
     * The home article is imported into the root page and reported as imported if the root page was created by this import.
     *
     * @param PageView $root Root page
     */
    protected function importContent( PageView $root ): void
    {
        $articles = $this->run->articles;

        // the home menu item, also one of another menu, is imported first, so menu items showing the same article or category use the root page
        $homeImported = false;

        if( $home = $this->run->home->item )
        {
            // the articles of the home menu items of the other languages are shown by the variants of the root page
            $this->prefetch( array_filter( [$this->run->home->linkedArticleId()] ), $root );
            $homeImported = $this->importHome( $home, $root, $this->newRoot );
        }

        // the articles and menu items are split into chunks whose texts are fetched at once
        $chunks = $this->chunks( $articles );
        $this->importMenu( $root, $chunks, $homeImported );

        foreach( $this->articleChunks( $chunks, $articles ) as $chunk )
        {
            // the articles, the texts of the articles and their translations and the pages of the articles are fetched per chunk
            $this->prefetch( $chunk->keys()->all() );
            // the folders of the categories are created while the articles are imported below them
            $this->prefetchCategories( array_values( array_intersect_key( $articles->categoryIds, $chunk->all() ) ) );

            foreach( $chunk->keys() as $id )
            {
                if( $article = $this->pendingArticle( $id ) ) {
                    $this->tryImportArticle( $article, $this->parentForCategory( $articles->categoryIds[$id], $root ) );
                }
            }
        }

        $this->totals( count( $articles->categoryIds ), 'articles' );
        $this->importRedirects( $root );
        // the pages of the records which aren't imported any more are only known after all pages were saved
        $this->disableVanished();
    }


    /**
     * Returns the object splitting the articles and menu items into chunks whose texts are fetched at once.
     *
     * @param Joomla\Articles $articles Imported articles and translations
     */
    protected function chunks( Joomla\Articles $articles ): Joomla\Chunks
    {
        return new Joomla\Chunks( $articles->translations, static::TEXT_SIZE );
    }


    /**
     * Returns the chunks of the articles in import order, the same for the import and the dry run.
     *
     * Articles are imported by category in tree order, so new pages are added at the end of the page tree.
     *
     * @param Joomla\Chunks $chunks Splits the articles into chunks, see chunks()
     * @param Joomla\Articles $articles Imported articles and translations
     * @return \Generator<int, Collection<int|string, int>> Positions of the categories by article ID per chunk
     */
    protected function articleChunks( Joomla\Chunks $chunks, Joomla\Articles $articles ): \Generator
    {
        $positions = array_flip( $this->wiring->site->categories->keys()->all() );
        $order = array_map( fn( $catId ) => $positions[$catId] ?? PHP_INT_MAX, $articles->categoryIds );
        asort( $order );

        return $chunks->articles( $order );
    }


    /**
     * Imports a single article as a Pagible page or updates the page of a previous import and logs the result.
     *
     * @return PageView Created, updated or unchanged page
     */
    protected function importArticle( \stdClass $article, PageView $parent ): PageView
    {
        $run = $this->run;
        $slug = $run->urls->articlePath( $article );
        $title = Joomla\Row::title( $article );
        $label = "{$title} (/{$slug})";

        // articles whose translations and menu item names also weren't changed since the given date aren't rendered again,
        // which was decided once by prefetch() because their texts weren't fetched then
        if( $run->kept( $article->id ) && ( $page = $this->previousPage( $slug ) ) )
        {
            $this->moveBelow( $page, $parent );
            // the translations and variants were fetched for the whole chunk by prefetchKept(), pages without translations have no variants
            $this->formerTranslations( $page, $run->translations( $article ), $this->prefetchedVariants( $page ) ?? [], $label );
            return $this->imported( $article->id, $page, $title, $slug, Status::Unchanged );
        }

        $rendered = $run->pages->articlePage( $article, $slug, $this->wiring->router->contentRoutes( Joomla\Row::language( $article ) ) );
        $created = Joomla\Date::first( $article->created ?? null );
        ['page' => $page, 'status' => $status] = $this->savePage( $slug, $rendered->data, $rendered->content, $parent, $created );
        $this->notice( $rendered->notice(), $label, $rendered->reason );

        // teasers are published, so their translations are published too
        $translations = $run->translations( $article );
        $variants = $this->savedVariants( $page, $status, $translations );
        $this->saveTranslations( $page, $translations, Joomla\Kind::Article, $variants, !$rendered->teaser && $rendered->reason !== null );
        $this->formerTranslations( $page, $translations, $variants, $label );

        return $this->imported( $article->id, $page, $title, $slug, $status );
    }


    /**
     * Imports an article within a transaction and logs the result.
     *
     * Articles whose import failed are handled, so other menu items and the category loop don't try and report them again.
     *
     * @return PageView|null Created, updated or unchanged page or NULL on failure
     */
    protected function tryImportArticle( \stdClass $article, PageView $parent ): ?PageView
    {
        $page = $this->transaction( Joomla\Row::label( $article ), fn() => $this->importArticle( $article, $parent ) );

        if( $page === null ) {
            $this->run->markHandled( $article->id );
        }

        return $page;
    }


    /**
     * Imports the redirects of the Joomla "Redirect" component as hidden link pages below the root page.
     *
     * Redirects whose URL paths are used by imported pages or whose targets aren't supported were skipped by
     * Joomla\UrlAssignment already, which checks the targets the same way, see Joomla\Links::redirectTarget().
     */
    protected function importRedirects( PageView $root ): void
    {
        $tally = new Tally();
        $run = $this->run;

        $this->skippedRedirects();

        foreach( array_chunk( $run->urls->redirects(), static::PREFETCH_SIZE ) as $chunk )
        {
            // the pages using the URL paths are fetched at once instead of one query per redirect
            $this->prefetchPages( array_map( fn( Joomla\KeptRedirect $redirect ) => $redirect->path, $chunk ) );

            foreach( $chunk as $redirect ) {
                $this->importRedirectPage( $redirect->path, $run->pages->redirectData( $redirect->path, $this->redirectTarget( $redirect ) ), $root, $tally );
            }
        }

        $this->subtotals( $tally, 'redirects' );
    }


    /**
     * Warns about the Joomla redirects skipped because their targets aren't supported, see Joomla\Urls::unsupportedRedirects().
     */
    protected function skippedRedirects(): void
    {
        foreach( $this->run->urls->unsupportedRedirects() as $redirect ) {
            $this->notice( 'Skipped redirect', "/{$redirect->path}", "its target {$redirect->url} isn't supported" );
        }
    }


    /**
     * Returns the URL the kept Joomla redirect is imported with, see Joomla\Links::redirectTarget().
     *
     * Joomla\UrlAssignment keeps only the redirects whose targets resolve by the same check, see Joomla\Urls::redirects().
     *
     * @return string Target URL
     * @throws \LogicException If the target of the kept redirect doesn't resolve
     */
    protected function redirectTarget( Joomla\KeptRedirect $redirect ): string
    {
        return $this->run->links->redirectTarget( $redirect )
            ?? throw new \LogicException( "Target {$redirect->url} of the kept redirect /{$redirect->path} doesn't resolve" );
    }


    /**
     * Returns the URL paths of the pages of the imported articles, the visible categories and the menu items of the imported menu.
     *
     * Contains the paths of all articles selected for the import, also of the ones kept by the --since option whose rows
     * aren't fetched. The paths of categories without imported articles and of restricted menu items are included too, so
     * pages of Joomla categories and menu items which still exist aren't disabled.
     *
     * @return array<string, bool> URL paths without slashes as keys
     */
    protected function importedPaths(): array
    {
        $urls = $this->run->urls;
        $categoryItems = $this->wiring->categoryItems;
        $paths = [];

        foreach( array_keys( $this->run->articles->categoryIds ) as $id ) {
            $paths[] = $urls->articleUrl( $id );
        }

        foreach( $this->wiring->site->categories->keys() as $catId )
        {
            if( $category = $categoryItems->category( (int) $catId ) ) {
                $paths[] = $urls->categoryPath( $category );
            }

            $paths[] = $urls->categoryUrl( (int) $catId );
        }

        foreach( $this->wiring->menu->tree() as [$item] ) {
            $paths[] = $urls->menuPath( $item );
        }

        $known = [];

        foreach( $paths as $path )
        {
            // absolute URLs are the ones of variants in languages with own domains
            if( $path !== null && !str_contains( $path, '://' ) ) {
                $known[trim( $path, '/' )] = true;
            }
        }

        return $known;
    }
}
