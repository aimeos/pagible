<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Utils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;


class UtilsTest extends CoreTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    public function testTextDir()
    {
        $this->assertEquals( 'rtl', Utils::textDir( 'ar' ) );
        $this->assertEquals( 'rtl', Utils::textDir( 'ar-EG' ) );
        $this->assertEquals( 'rtl', Utils::textDir( 'fa_IR' ) );
        $this->assertEquals( 'ltr', Utils::textDir( 'en' ) );
        $this->assertEquals( 'ltr', Utils::textDir( null ) );
    }


    public function testEditor()
    {
        $this->assertSame( 'editor@example.com', Utils::editor( (object) ['email' => 'editor@example.com'] ) );
        $this->assertSame( '127.0.0.1', Utils::editor() );
        $this->assertSame( 'system', \Aimeos\Cms\Permission::system( fn() => Utils::editor() ) );
    }


    public function testEditorAttribute()
    {
        request()->attributes->set( Utils::EDITOR, 'AI draft' );

        try {
            $this->assertSame( 'AI draft', Utils::editor( (object) ['email' => 'editor@example.com'] ) );
        } finally {
            request()->attributes->remove( Utils::EDITOR );
        }

        $this->assertSame( 'editor@example.com', Utils::editor( (object) ['email' => 'editor@example.com'] ) );
    }


    public function testIsValidUrlNull()
    {
        $this->assertTrue( Utils::isValidUrl( null ) );
        $this->assertTrue( Utils::isValidUrl( '' ) );
    }


    public function testIsValidUrlLength()
    {
        $this->assertTrue( Utils::isValidUrl( 'https://example.com/' . str_repeat( 'a', 2028 ), false ) );
        $this->assertFalse( Utils::isValidUrl( 'https://example.com/' . str_repeat( 'a', 2029 ) ) );
    }


    public function testIsValidUrlControlChars()
    {
        $this->assertFalse( Utils::isValidUrl( "/file\x00name" ) );
        $this->assertFalse( Utils::isValidUrl( "/path\x1fname" ) );
        $this->assertFalse( Utils::isValidUrl( "/path\x7fname" ) );
    }


    public function testIsValidUrlProtocolRelative()
    {
        $this->assertFalse( Utils::isValidUrl( '//evil.com' ) );
        $this->assertFalse( Utils::isValidUrl( '//evil.com/path' ) );
    }


    public function testIsValidUrlRejectsBackslashes(): void
    {
        foreach( ['/\\evil.com', '\\/evil.com', '\\\\evil.com', 'https://good.com\\@evil.com', 'https://example.com/a\\b', '/a\\b'] as $url ) {
            $this->assertFalse( Utils::isValidUrl( $url, false ), $url );
        }

        $this->assertTrue( Utils::isValidUrl( '/search?q=\\d+', false ) );
        $this->assertTrue( Utils::isValidUrl( 'https://example.com/#a\\b', false ) );
    }


    public function testIsValidUrlPathTraversal()
    {
        $this->assertFalse( Utils::isValidUrl( '/path/../etc/passwd' ) );
        $this->assertFalse( Utils::isValidUrl( '../secret' ) );
        $this->assertFalse( Utils::isValidUrl( 'https://example.com/a/../b' ) );
        $this->assertFalse( Utils::isValidUrl( 'https://example.com/a/%2e%2e/b', false ) );
        $this->assertFalse( Utils::isValidUrl( 'https://example.com/a%2f..%2fb', false ) );
        $this->assertFalse( Utils::isValidUrl( 'https://example.com/a%252f..%252fb', false ) );

        $this->assertTrue( Utils::isValidUrl(
            'https://aimeos.org/fileadmin/user_upload/slaapwereldonline.nl..jpg', false
        ) );
    }


    public function testIsValidUrlScheme()
    {
        $this->assertFalse( Utils::isValidUrl( 'javascript:alert(1)' ) );
        $this->assertFalse( Utils::isValidUrl( 'javascript:void(0)' ) );

        $this->assertFalse( Utils::isValidUrl( 'data:text/html,<h1>hi</h1>' ) );
        $this->assertFalse( Utils::isValidUrl( 'data:image/png;base64,abc' ) );

        $this->assertFalse( Utils::isValidUrl( 'ftp://example.com' ) );
        $this->assertFalse( Utils::isValidUrl( 'file:///etc/passwd' ) );
        $this->assertFalse( Utils::isValidUrl( 'mailto:user@example.com' ) );
    }


    public function testIsValidUrlRelativePath()
    {
        $this->assertFalse( Utils::isValidUrl( 'relative/path' ) );
        $this->assertTrue( Utils::isValidUrl( 'relative/path', false ) );

        $this->assertFalse( Utils::isValidUrl( './images/photo.jpg' ) );
        $this->assertTrue( Utils::isValidUrl( './images/photo.jpg', false ) );

        $this->assertFalse( Utils::isValidUrl( 'page?q=search#section' ) );
        $this->assertTrue( Utils::isValidUrl( 'page?q=search#section', false ) );
    }


    public function testIsValidUrlAbsolutePath()
    {
        $this->assertFalse( Utils::isValidUrl( '/absolute/path' ) );
        $this->assertTrue( Utils::isValidUrl( '/absolute/path', false ) );

        $this->assertFalse( Utils::isValidUrl( '/path/to/page?foo=bar&baz=1#top' ) );
        $this->assertTrue( Utils::isValidUrl( '/path/to/page?foo=bar&baz=1#top', false ) );
    }


    public function testIsValidUrlInvalidHost()
    {
        $this->assertFalse( Utils::isValidUrl( 'http://', false ) );
        $this->assertFalse( Utils::isValidUrl( 'https://', false ) );

        $this->assertFalse( Utils::isValidUrl( 'http://invalid host with spaces', false ) );
        $this->assertFalse( Utils::isValidUrl( 'https://exam ple.com', false ) );
    }


    public function testIsValidUrlHttpNonStrict()
    {
        $this->assertTrue( Utils::isValidUrl( 'http://example.com', false ) );
        $this->assertTrue( Utils::isValidUrl( 'http://example.com/path', false ) );

        $this->assertTrue( Utils::isValidUrl( 'https://example.com', false ) );
        $this->assertTrue( Utils::isValidUrl( 'https://example.com/path?q=1#section', false ) );
    }


    public function testIsValidUrlStrict()
    {
        $this->assertFalse( Utils::isValidUrl( '/absolute/path', true ) );
        $this->assertFalse( Utils::isValidUrl( 'relative/path', true ) );

        $this->assertFalse( Utils::isValidUrl( 'javascript:alert(1)', true ) );
        $this->assertFalse( Utils::isValidUrl( '//evil.com', true ) );
        $this->assertFalse( Utils::isValidUrl( 'ftp://example.com', true ) );

        $this->assertFalse( Utils::isValidUrl( 'http://', true ) );
        $this->assertFalse( Utils::isValidUrl( 'https://', true ) );
        $this->assertFalse( Utils::isValidUrl( 'http://invalid host!', true ) );
    }


    #[Group('network')]
    public function testIsValidUrlStrictPublicDomain()
    {
        // example.com is maintained by IANA and always resolves to a public IP
        $this->assertTrue( Utils::isValidUrl( 'https://example.com', true ) );
        $this->assertTrue( Utils::isValidUrl( 'https://example.com/path?q=1', true ) );

        // .invalid TLD is guaranteed by RFC 2606 to never resolve
        $this->assertFalse( Utils::isValidUrl( 'https://nonexistent.invalid', true ) );
    }


    public function testHtmlStripsScript()
    {
        $result = Utils::html( '<p>Hello</p><script>alert(1)</script>' );

        $this->assertStringContainsString( '<p>Hello</p>', $result );
        $this->assertStringNotContainsString( '<script>', $result );
    }


    public function testHtmlStripsJavascriptHref()
    {
        $result = Utils::html( '<a href="javascript:void(0)">Link</a>' );

        $this->assertStringNotContainsString( 'javascript:', $result );
    }


    public function testHtmlPreservesAllowedTags()
    {
        $result = Utils::html( '<strong>Bold</strong> and <em>italic</em>' );

        $this->assertStringContainsString( '<strong>Bold</strong>', $result );
        $this->assertStringContainsString( '<em>italic</em>', $result );
    }


    public function testHtmlKeepsLinkTypes()
    {
        $result = Utils::html( '<a href="https://example.com" rel="nofollow sponsored me">Link</a>' );

        $this->assertStringContainsString( 'rel="nofollow sponsored"', $result );
    }


    public function testHtmlAllowsTargetBlank()
    {
        $result = Utils::html( '<a href="https://example.com" target="_blank">Link</a>' );

        $this->assertStringContainsString( 'target="_blank"', $result );
    }


    public function testHtmlNull()
    {
        $this->assertSame( '', Utils::html( null ) );
    }


    public function testChain()
    {
        config( ['cms.locales' => 'de,de-CH,zh,zh-Hant,zh-Hant-TW', 'app.locale' => 'en'] );

        // the first language is the default one, not the application locale
        $this->assertEquals( 'de', Utils::defaultLocale() );
        $this->assertEquals( ['de'], Utils::chain( 'de' ) );
        $this->assertEquals( ['de-CH', 'de'], Utils::chain( 'de-CH' ) );
        $this->assertEquals( ['zh-Hant-TW', 'zh-Hant', 'zh'], Utils::chain( 'zh-Hant-TW' ) );
        $this->assertEquals( [], Utils::chain( '' ) );

        // the application locale is used without valid languages
        config( ['cms.locales' => 'X Y', 'app.locale' => 'fr'] );

        try {
            $this->assertEquals( ['fr'], Utils::locales() );
            $this->assertEquals( 'fr', Utils::defaultLocale() );
            $this->assertEquals( ['de-CH'], Utils::chain( 'de-CH' ) );
        } finally {
            config( ['app.locale' => 'en'] );
        }

        // entries with fallback languages replace the derived ones, others keep them
        config( ['cms.locales' => "de,fr,lb:de|fr|x'y,de-CH:"] );

        $this->assertEquals( ['lb', 'de', 'fr'], Utils::chain( 'lb' ) );
        $this->assertEquals( ['de-CH', 'de'], Utils::chain( 'de-CH' ) );

        // invalid, duplicate and self references are skipped
        config( ['cms.locales' => ' de , fr,lb: fr|lb|fr|de,lb:it,X Y,de-CH:it'] );
        $this->assertEquals( ['de', 'fr', 'lb', 'de-CH'], Utils::locales() );
        $this->assertEquals( ['lb', 'fr', 'de'], Utils::chain( 'lb' ) );

        // listed fallback languages replace the derived ones even if they are skipped
        $this->assertEquals( ['de-CH'], Utils::chain( 'de-CH' ) );
    }


    public function testText()
    {
        config( ['cms.locales' => 'de,de-CH'] );

        $this->assertEquals( 'Hallo', Utils::text( (object) ['de' => 'Hallo'], 'de-CH' ) );
        $this->assertEquals( 'Hallo', Utils::text( ['de' => 'Hallo'], 'de' ) );
        $this->assertNull( Utils::text( (object) ['en' => 'Hello'], 'de' ) );
        $this->assertNull( Utils::text( [], 'de' ) );
        $this->assertNull( Utils::text( null, 'de' ) );
    }


    public function testChainLocales()
    {
        // fallback languages which aren't configured are skipped, the language itself is kept
        config( ['cms.locales' => 'en,de,zh-Hant-TW,zh'] );

        $this->assertEquals( ['de-CH', 'de'], Utils::chain( 'de-CH' ) );
        $this->assertEquals( ['zh-Hant-TW', 'zh'], Utils::chain( 'zh-Hant-TW' ) );

        config( ['cms.locales' => 'en,de,lb:fr|de'] );
        $this->assertEquals( ['lb', 'de'], Utils::chain( 'lb' ) );
    }


    public function testIsValidLang()
    {
        $this->assertTrue( Utils::isValidLang( 'de' ) );
        $this->assertTrue( Utils::isValidLang( 'zh-Hant' ) );
        $this->assertTrue( Utils::isValidLang( 'pt-BR' ) );
        $this->assertFalse( Utils::isValidLang( 'DE' ) );
        $this->assertFalse( Utils::isValidLang( 'de_DE' ) );
        $this->assertFalse( Utils::isValidLang( 'zh-Hant-TW-x' ) );
        $this->assertFalse( Utils::isValidLang( '' ) );
    }


    public function testSlugify()
    {
        $this->assertEquals( 'hello-world', Utils::slugify( 'Hello World' ) );
        $this->assertEquals( 'hello-world', Utils::slugify( 'HELLO WORLD' ) );
    }


    public function testSlugifySpecialChars()
    {
        $this->assertEquals( 'foo-bar', Utils::slugify( 'foo?bar' ) );
        $this->assertEquals( 'foo-bar', Utils::slugify( 'foo_bar' ) );
        $this->assertEquals( 'foo-bar', Utils::slugify( 'foo..bar' ) );
    }


    public function testSlugifyTrimsHyphens()
    {
        $this->assertEquals( 'test', Utils::slugify( '-test-' ) );
        $this->assertEquals( 'hello-world', Utils::slugify( '--Hello World--' ) );
    }


    public function testSlugifyUnicode()
    {
        $this->assertEquals( 'ällö', Utils::slugify( 'Ällö' ) );
    }


    public function testUidFormat()
    {
        $id = Utils::uid();

        $this->assertEquals( 6, strlen( $id ) );
        $this->assertMatchesRegularExpression( '/^[A-Za-z][A-Za-z0-9\-_]{5}$/', $id );
    }


    public function testUidUnique()
    {
        // more than the 128 IDs the old time based IDs could generate within 4 seconds
        $ids = array_map( fn() => Utils::uid(), range( 1, 300 ) );

        $this->assertCount( 300, array_unique( $ids ) );
    }


    public function testVersion()
    {
        $dir = public_path( 'vendor/cms/utilstest' );
        @mkdir( $dir . '/i18n', 0777, true );
        file_put_contents( $dir . '/index.js', '' );
        file_put_contents( $dir . '/i18n/de.json', '{}' );
        file_put_contents( $dir . '/i18n/fr.json', '{}' );
        touch( $dir . '/index.js', 1700000000 );
        touch( $dir . '/i18n/de.json', 1700000100 );
        touch( $dir . '/i18n/fr.json', 1700000200 );

        try
        {
            $this->assertSame( asset( 'vendor/cms/utilstest/index.js' ) . '?v=1700000000', Utils::version( 'vendor/cms/utilstest/index.js' ) );
            $this->assertSame( '/vendor/cms/utilstest/index.js?a=1&v=1700000000', Utils::version( '/vendor/cms/utilstest/index.js', '/vendor/cms/utilstest/index.js?a=1' ) );
            $this->assertSame( '/i18n/{locale}.json?v=1700000200', Utils::version( 'vendor/cms/utilstest/i18n/{locale}.json', '/i18n/{locale}.json' ) );
            $this->assertSame( asset( 'vendor/cms/utilstest/missing.js' ), Utils::version( 'vendor/cms/utilstest/missing.js' ) );
            $this->assertSame( '/none/{locale}.json', Utils::version( 'vendor/cms/none/{locale}.json', '/none/{locale}.json' ) );
        }
        finally
        {
            array_map( 'unlink', [$dir . '/index.js', $dir . '/i18n/de.json', $dir . '/i18n/fr.json'] );
            rmdir( $dir . '/i18n' );
            rmdir( $dir );
        }
    }
}
