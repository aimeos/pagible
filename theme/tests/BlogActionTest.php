<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Access;
use Aimeos\Cms\Actions\Blog;
use Aimeos\Cms\Actions\News;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageAccess;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Facades\Pages;
use Aimeos\Cms\Links;
use Aimeos\Cms\Permission;
use Aimeos\Cms\Tenancy;
use Database\Seeders\TestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;


class BlogActionTest extends ThemeTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;

    protected $seeder = TestSeeder::class;


    protected function setUp(): void
    {
        parent::setUp();

        $this->user = new \App\Models\User();
        $this->user->name = 'Test';
        $this->user->email = 'test@example.com';
        $this->user->cmsperms = ['admin'];
    }


    public function testEditorPreviewLoadsImageFromDraft()
    {
        $blog = PageView::where( 'tag', 'blog' )->firstOrFail();
        $article = PageView::where( 'tag', 'article' )->firstOrFail();

        $fileId = $article->files()->pluck( 'cms_files.id' )->first();
        File::whereKey( $fileId )->update( ['disk' => 'private'] );

        // The article is an already-published blog page (page columns reflect the published
        // state; a draft save only writes a new version, not the page row).
        $article->variant->update( ['type' => 'blog'] );

        // Re-save the article as an unpublished draft. Validation::page populates the
        // per-element "files" list, which lands in the new latest version's aux.content.
        $content = [
            ['type' => 'article', 'data' => [
                'title' => 'Welcome to Laravel CMS',
                'text' => 'A new light-weight Laravel CMS is here!',
                'file' => ['id' => $fileId, 'type' => 'file'],
            ]],
        ];
        Pages::save( $article->id, ['type' => 'blog', 'content' => $content], $this->user );

        $request = Request::create( '/blog' );
        $request->setUserResolver( fn() => $this->user );

        $result = ( new Blog() )( $request, $blog, $this->item( $blog ) );
        $page = $result->getCollection()->firstWhere( 'id', $article->id );

        // Without latest_id in the action's select the latest relation can't eager-load,
        // so the draft content (with its image) is never read and the image is lost.
        $this->assertNotNull( $page );
        $this->assertNotNull( $page->latest );
        $this->assertTrue( $page->files->isNotEmpty() );
        $this->assertSame( 'private', $page->files->first()->disk );
    }


    public function testHidesRestrictedPagesFromVisitors()
    {
        $blog = PageView::where( 'tag', 'blog' )->firstOrFail();
        $article = PageView::where( 'tag', 'article' )->firstOrFail();
        $article->variant->update( ['type' => 'blog'] );

        Access::using( fn() => ['frontend.member'] );
        Permission::system( fn() => PageAccess::set( [$article->id], [] ) );

        $request = Request::create( '/blog' );
        $request->setUserResolver( fn() => null );

        $result = ( new Blog() )( $request, $blog, $this->item( $blog ) );
        $this->assertNull( $result->getCollection()->firstWhere( 'id', $article->id ) );

        $visitor = new \App\Models\User();
        $visitor->tenant_id = Tenancy::value();
        $request->setUserResolver( fn() => $visitor );

        $result = ( new Blog() )( $request, $blog, $this->item( $blog ) );
        $this->assertNotNull( $result->getCollection()->firstWhere( 'id', $article->id ) );
    }


    public function testHidesPrivateImagesOfPublicPagesFromGuests()
    {
        [$blog, $article] = $this->privateImage();

        $this->assertTrue( $this->files( $blog, $article, null )->isEmpty() );
        $this->assertTrue( $this->files( $blog, $article, $this->viewer() )->isNotEmpty() );
    }


    public function testShowsPrivateImagesOfRestrictedPagesToAccessLinks()
    {
        [$blog, $article] = $this->privateImage();
        Access::using( fn() => ['frontend.member'] );
        Permission::system( fn() => PageAccess::set( [$article->id], [] ) );
        $link = Links::grant( $article->id, false, now()->getTimestamp() + 300, now()->getTimestampMs() );
        request()->cookies->set( Links::COOKIE, (string) $link->getValue() );

        try {
            $this->assertTrue( $this->files( $blog, $article, null )->isNotEmpty() );
        } finally {
            request()->cookies->remove( Links::COOKIE );
        }
    }


    public function testNewsLoadsDraftPagesByTypeWithoutArticleTag()
    {
        $blog = PageView::where( 'tag', 'blog' )->firstOrFail();
        $article = PageView::where( 'tag', 'article' )->firstOrFail();
        $article->variant->update( ['tag' => '', 'type' => 'blog'] );

        Pages::save( $article->id, ['type' => 'news'], $this->user );

        $request = Request::create( '/news' );
        $request->setUserResolver( fn() => $this->user );

        $item = $this->item( $blog );
        $result = ( new News() )( $request, $blog, $item );

        $this->assertSame( 'blog', $article->fresh()->type );
        $this->assertSame( [$article->id], $result->getCollection()->pluck( 'id' )->all() );
        $this->assertArrayNotHasKey( 'type', $result->getCollection()->first()->getAttributes() );

        $html = view( 'cms::news', ['action' => $result, 'data' => $item->data, 'page' => $blog] )->render();

        $this->assertStringContainsString( $article->title, $html );
        $this->assertStringNotContainsString( 'application/ld+json', $html );
    }


    public function testStoresCurrentPaginationPageOnRequest()
    {
        $blog = PageView::where( 'tag', 'blog' )->firstOrFail();
        $request = Request::create( '/blog', 'GET', ['p' => 2] );
        $request->setUserResolver( fn() => null );
        $this->app->instance( 'request', $request );

        $result = ( new Blog() )( $request, $blog, $this->item( $blog ) );

        $this->assertSame( 2, $result->currentPage() );
        $this->assertSame( 2, $request->attributes->get( 'cms.pagination' ) );
    }


    /**
     * Lists the blog articles for the visitor and returns the files of the article.
     *
     * @return \Illuminate\Support\Collection<int|string, File>
     */
    protected function files( PageView $blog, PageView $article, ?\App\Models\User $user ) : \Illuminate\Support\Collection
    {
        $request = Request::create( '/blog' );
        $request->setUserResolver( fn() => $user );

        $page = ( new Blog() )( $request, $blog, $this->item( $blog ) )->getCollection()->firstWhere( 'id', $article->id );
        $this->assertNotNull( $page );

        return $page->files;
    }


    /**
     * Moves the image of the published article to the private disk.
     *
     * @return array{0: PageView, 1: PageView} Blog and article page
     */
    protected function privateImage() : array
    {
        $blog = PageView::where( 'tag', 'blog' )->firstOrFail();
        $article = PageView::where( 'tag', 'article' )->firstOrFail();
        $fileId = $article->files()->pluck( 'cms_files.id' )->firstOrFail();

        // the file list of the article element is added by the validation when saving the page
        $content = json_decode( (string) json_encode( $article->variant->content ), true );
        $content[0]['files'] = [$fileId];

        $article->variant->update( ['type' => 'blog', 'content' => $content] );
        File::whereKey( $fileId )->update( ['disk' => 'private'] );

        return [$blog, $article];
    }


    protected function item( PageView $page ) : object
    {
        return (object) ['data' => (object) [
            'order' => '-id',
            'limit' => 10,
            'parent-page' => (object) ['value' => $page->id],
        ]];
    }
}
