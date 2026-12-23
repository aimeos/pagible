<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

class HelpersTest extends CoreTestAbstract
{
    public function testCms()
    {
        $page = new \Aimeos\Cms\Models\PageView( ['path' => 'blog'] );

        $this->assertEquals( 'blog', cms( $page, 'path' ) );
    }


    public function testCmsRaw()
    {
        $page = new \Aimeos\Cms\Models\PageView();
        $page->setRawAttributes( ['name' => 123, 'cache' => '5', 'meta' => '{"a":{"b":"c"}}'] );

        $this->assertSame( '123', cms( $page, 'name' ) );
        $this->assertSame( 'def', cms( $page, 'title', 'def' ) );
        $this->assertSame( 5, cms( $page, 'cache' ) );
        $this->assertSame( 'c', cms( $page, 'meta.a.b' ) );
    }


    public function testCmsPreview()
    {
        $page = new \Aimeos\Cms\Models\PageView();
        $page->setRawAttributes( ['name' => 'stored'] );
        $page->setRelation( 'latest', (object) ['data' => (object) ['name' => 'latest'], 'aux' => (object) []] );

        $this->assertSame( 'stored', cms( $page, 'name' ) );

        $this->actingAs( new \App\Models\User( ['cmsperms' => ['page:view']] ) );

        $this->assertSame( 'latest', cms( $page, 'name' ) );
    }


    public function testCmsNested()
    {
        $item = (object) ['obj' => (object) ['arr' => ['key' => 'value']], 'str' => 'text'];

        $this->assertEquals( 'value', cms( $item, 'obj.arr.key' ) );
        $this->assertEquals( 'def', cms( $item, 'obj.arr.none', 'def' ) );
        $this->assertEquals( 'def', cms( $item, 'str.none', 'def' ) );
    }


    public function testCmsAssetKeepsPublicAndRemoteFileUrls()
    {
        $page = ( new \Aimeos\Cms\Models\PageView() )->forceFill( ['id' => 'page-id'] );
        $public = ( new \Aimeos\Cms\Models\File() )->forceFill( [
            'id' => 'file-id', 'disk' => 'public', 'path' => 'cms/test/public.pdf',
            'previews' => [500 => 'cms/test/public.webp'],
        ] );
        $remote = ( new \Aimeos\Cms\Models\File() )->forceFill( [
            'id' => 'remote-id', 'disk' => 'public', 'path' => 'https://example.com/file.pdf',
        ] );

        $this->assertEquals( '/storage/cms/test/public.pdf', cmsasset( $page, $public ) );
        $this->assertEquals( '/storage/cms/test/public.webp', cmsasset( $page, $public, 500 ) );
        $this->assertEquals( '/storage/cms/test/public.webp', cmsasset( $page, $public, 'cms/test/public.webp' ) );
        $this->assertEquals( 'https://example.com/file.pdf', cmsasset( $page, $remote ) );
    }


    public function testCmsconfig()
    {
        $root = new \Aimeos\Cms\Models\PageView();
        $root->setRawAttributes( ['config' => json_encode( [
            'website' => ['data' => ['title' => 'Root website']],
            'restaurant' => ['data' => ['name' => 'Root restaurant']],
        ] )] );

        $parent = new \Aimeos\Cms\Models\PageView();
        $parent->setRawAttributes( ['config' => json_encode( [
            'website' => ['data' => ['title' => 'Parent website']],
        ] )] );

        $page = new \Aimeos\Cms\Models\PageView();
        $page->setRawAttributes( ['config' => json_encode( [
            'website' => ['data' => ['title' => '   ']],
        ] )] );
        $page->setRelation( 'ancestors', collect( [$root, $parent] ) );

        $this->assertSame( 'Parent website', cmsconfig( $page, 'website.data.title' ) );
        $this->assertSame( 'Root restaurant', cmsconfig( $page, 'restaurant.data.name' ) );
        $this->assertSame( 'fallback', cmsconfig( $page, 'missing.data.value', 'fallback' ) );
    }


    public function testCmsAssetSignsPrivateFileForRestrictedRender()
    {
        $page = ( new \Aimeos\Cms\Models\PageView() )->forceFill( ['id' => 'page-id', 'access_exists' => true] )
            ->setRelation( 'files', new \Illuminate\Database\Eloquent\Collection() )
            ->setRelation( 'elements', new \Illuminate\Database\Eloquent\Collection() );
        $file = ( new \Aimeos\Cms\Models\File() )->forceFill( [
            'id' => 'file-id', 'disk' => 'private', 'path' => 'cms/test/private.pdf',
        ] );
        $grant = \Aimeos\Cms\FileResponse::bind( $page, null );

        $url = cmsasset( $page, $file );
        $query = [];
        parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );

        $this->assertArrayNotHasKey( 'expires', $query );
        $this->assertArrayHasKey( 'signature', $query );
        $this->assertArrayNotHasKey( 'tenant', $query );
        $this->assertSame( $grant[1] ?? null, $query['r'] ?? null );
        $this->assertSame( hash( 'crc32b', 'cms/test/private.pdf' ), $query['v'] ?? null );
        // the URLs stay the same, so the pages containing them can be cached
        $this->travel( 1 )->days();
        $this->assertSame( $url, cmsasset( $page, $file ) );
    }


    public function testCmsAssetDoesNotSignPrivateFileOutsideRestrictedRender()
    {
        $page = ( new \Aimeos\Cms\Models\PageView() )->forceFill( ['id' => 'page-id'] );
        $file = ( new \Aimeos\Cms\Models\File() )->forceFill( [
            'id' => 'file-id', 'disk' => 'private', 'path' => 'cms/test/private.pdf',
        ] );

        $this->assertStringNotContainsString( 'signature=', cmsasset( $page, $file ) );

        $other = ( new \Aimeos\Cms\Models\PageView() )->forceFill( ['id' => 'other-page', 'access_exists' => true] )
            ->setRelation( 'files', new \Illuminate\Database\Eloquent\Collection() )
            ->setRelation( 'elements', new \Illuminate\Database\Eloquent\Collection() );
        \Aimeos\Cms\FileResponse::bind( $other, null );

        $this->assertStringNotContainsString( 'signature=', cmsasset( $page, $file ) );
    }


    public function testCmstheme()
    {
        $page = new \Aimeos\Cms\Models\PageView();

        $this->assertStringStartsWith( 'http://localhost/vendor/cms/theme/hero.css', cmstheme( $page, 'hero.css' ) );
    }


    public function testCmsthemeWithTheme()
    {
        $page = new \Aimeos\Cms\Models\PageView( ['theme' => 'notexist'] );

        $this->assertStringStartsWith( 'http://localhost/vendor/cms/theme/hero.css', cmstheme( $page, 'hero.css' ) );
    }


    public function testCmsattr()
    {
        $this->assertEquals( 'Hello-World', cmsattr( 'Hello World' ) );
        $this->assertEquals( 'foo-bar', cmsattr( 'foo@bar' ) );
        $this->assertEquals( 'test123', cmsattr( 'test123' ) );
        $this->assertEquals( 'my-attr', cmsattr( 'my-attr' ) );
        $this->assertEquals( '', cmsattr( null ) );
    }


    public function testCmsjson()
    {
        $this->assertEquals( '"page title"', cmsjson( 'page title' ) );
        $this->assertEquals( '"O\'Brien & Co."', cmsjson( 'O\'Brien & Co.' ) );
        $this->assertEquals( '"\u003C/script\u003E"', cmsjson( '</script>' ) );
        $this->assertEquals( '"http://example.com/a/b"', cmsjson( 'http://example.com/a/b' ) );
        $this->assertEquals( '"Grüße"', cmsjson( 'Grüße' ) );
        $this->assertEquals( '{"name":"Tÿpe"}', cmsjson( ['name' => 'Tÿpe'] ) );
        $this->assertEquals( 'null', cmsjson( null ) );
    }


    public function testCmsroutePage()
    {
        $page = new \Aimeos\Cms\Models\PageView();
        $page->setRawAttributes( ['path' => 'blog/article', 'domain' => null, 'to' => ''] );

        $redirect = new \Aimeos\Cms\Models\PageView();
        $redirect->setRawAttributes( ['path' => 'old', 'to' => 'https://example.com/new'] );

        $root = new \Aimeos\Cms\Models\PageView();
        $root->setRawAttributes( ['path' => 'x', 'to' => '0'] );

        $this->assertSame( route( 'cms.page', ['path' => 'blog/article'] ), cmsroute( $page ) );
        $this->assertSame( 'https://example.com/new', cmsroute( $redirect ) );
        $this->assertSame( route( 'cms.page', ['path' => 'x'] ), cmsroute( $root ) );
    }


    public function testCmsroutePreview()
    {
        $page = new \Aimeos\Cms\Models\PageView();
        $page->setRawAttributes( ['path' => 'stored', 'to' => ''] );
        $page->setRelation( 'latest', (object) ['data' => (object) ['path' => 'latest']] );

        $redirect = new \Aimeos\Cms\Models\PageView();
        $redirect->setRawAttributes( ['path' => 'stored', 'to' => 'https://example.com/stored'] );
        $redirect->setRelation( 'latest', (object) ['data' => (object) ['to' => 'https://example.com/latest']] );

        $this->assertSame( route( 'cms.page', ['path' => 'stored'] ), cmsroute( $page ) );
        $this->assertSame( 'https://example.com/stored', cmsroute( $redirect ) );

        $this->actingAs( new \App\Models\User( ['cmsperms' => ['page:view']] ) );

        $this->assertSame( route( 'cms.page', ['path' => 'latest'] ), cmsroute( $page ) );
        $this->assertSame( 'https://example.com/latest', cmsroute( $redirect ) );
    }


    public function testCmsrouteRendering()
    {
        $paths = ['blog', 'blog/article', 'a b/ä', 'a?x=1&y#z', 'r%20d', 'x:y;z,1=2+3!*|@&', '"<\'>', 'trailing/', '/leading', 'brace{x}', ''];
        $expected = array_map( fn( $path ) => $this->route( $path ), $paths );

        $actual = \Aimeos\Cms\Rendering::scope( fn() => array_map( fn( $path ) => $this->route( $path ), $paths ) );

        $this->assertSame( $expected, $actual );
    }


    private function route( string $path ) : string
    {
        try {
            return cmsroute( 'cms.page', ['path' => $path] );
        } catch( \Throwable $e ) {
            return get_class( $e );
        }
    }
}
