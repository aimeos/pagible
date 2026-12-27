<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Hooks;
use Aimeos\Cms\Requests\ContactRequest;
use Aimeos\Cms\Schema;
use Aimeos\Cms\Theme;
use Aimeos\Cms\Validation;
use Aimeos\Cms\Models\Element;
use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageView;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;


class ThemeTest extends ThemeTestAbstract
{
	use CmsWithMigrations;
	use RefreshDatabase;


	public function testAudioAndVideoUseLazyLoading() : void
	{
		$page = ( new PageView() )->forceFill( [
			'created_at' => Carbon::parse( '2026-08-01T09:00:00+02:00' ),
			'lang' => 'en',
			'title' => 'Page title',
		] );
		$file = ( new File() )->forceFill( [
			'created_at' => Carbon::parse( '2026-07-15T12:30:00+00:00' ),
			'disk' => 'public',
			'id' => 'media',
			'name' => 'Media file',
			'path' => 'https://example.com/media.mp4',
			'previews' => ['1280' => 'https://example.com/media.webp'],
		] );
		$data = (object) ['file' => (object) ['id' => 'media']];
		$files = collect( ['media' => $file] );

		foreach( ['audio', 'video'] as $type )
		{
			$html = view( 'cms::' . $type, compact( 'data', 'files', 'page' ) )->render();

			$this->assertStringContainsString( '<' . $type . ' preload="none"', $html );
		}
	}


	public function testBeforeAfter() : void
	{
		$page = ( new PageView() )->forceFill( ['lang' => 'en', 'title' => 'Page title'] );
		$files = collect( ['before' => (object) [
			'id' => 'before',
			'name' => 'Old roof',
			'path' => 'https://example.com/before.webp',
			'previews' => [],
		], 'after' => (object) [
			'id' => 'after',
			'name' => 'New roof',
			'path' => 'https://example.com/after.webp',
			'previews' => [],
		]] );

		$data = (object) ['title' => 'Roof repair', 'before' => (object) ['id' => 'before'], 'after' => (object) ['id' => 'after']];
		$html = view( 'cms::before-after', compact( 'data', 'files', 'page' ) )->render();

		$this->assertStringContainsString( 'Roof repair', $html );
		$this->assertSame( 2, substr_count( $html, '<picture' ) );
		$this->assertStringContainsString( 'Old roof', $html );
		$this->assertStringContainsString( 'New roof', $html );
		$this->assertStringContainsString( 'type="range"', $html );
		$this->assertStringContainsString( 'Before and after comparison', $html );
		$this->assertStringNotContainsString( 'loading="eager"', $html );

		$data->main = true;
		$html = view( 'cms::before-after', compact( 'data', 'files', 'page' ) )->render();
		$this->assertSame( 2, substr_count( $html, 'loading="eager"' ) );

		$data = (object) ['before' => (object) ['id' => 'before']];
		$html = view( 'cms::before-after', compact( 'data', 'files', 'page' ) )->render();
		$this->assertStringNotContainsString( '<picture', $html );

		try {
			Theme::locale( 'de' );
			$data = (object) ['before' => (object) ['id' => 'before'], 'after' => (object) ['id' => 'after']];
			$html = view( 'cms::before-after', compact( 'data', 'files', 'page' ) )->render();
		} finally {
			Theme::locale( 'en' );
		}

		$this->assertStringContainsString( 'Vorher-Nachher-Vergleich', $html );
	}


	public function testLocaleUsesBaseLanguageForRegionalTranslations() : void
	{
		try {
			Theme::locale( 'de-CH' );
			$this->assertEquals( 'de-CH', app()->getLocale() );
			$this->assertEquals( 'de', app( 'translator' )->getLocale() );
			$this->assertEquals( 'Schließen', __( 'Close' ) );

			Theme::locale( 'pt-BR' );
			$this->assertEquals( 'pt-BR', app( 'translator' )->getLocale() );

			Theme::locale( 'xx-YY' );
			$this->assertEquals( 'xx-YY', app( 'translator' )->getLocale() );
			$this->assertEquals( 'Close', __( 'Close' ) );
		} finally {
			Theme::locale( 'en' );
		}
	}


	public function testLocalDateUsesLocaleDateStyles() : void
	{
		// delete the compiled template after rendering, otherwise directive changes are hidden by the cache
		$render = fn( string $format ) => trim( Blade::render( "@localDate('2026-10-05'" . ( $format ? ", '$format'" : '' ) . ")", [], true ) );

		try {
			Theme::locale( 'de' );
			$this->assertEquals( '5. Oktober 2026', $render( 'long' ) );
			$this->assertEquals( 'Montag, 5. Oktober 2026', $render( 'full' ) );
			$this->assertEquals( '5. Oktober', $render( '' ) );
			$this->assertEquals( '5', $render( 'D' ) );
			$this->assertEquals( 'Okt', $render( 'MMM' ) );

			Theme::locale( 'en' );
			$this->assertEquals( 'October 5, 2026', $render( 'long' ) );
			$this->assertEquals( 'October 5', $render( '' ) );
		} finally {
			Theme::locale( 'en' );
		}
	}


	public function testLocalDateShowsInvalidDatesAsTheyAre() : void
	{
		$html = trim( Blade::render( "@localDate(\$date, 'long')", ['date' => 'ab <b>sofort</b>'], true ) );

		$this->assertEquals( 'ab &lt;b&gt;sofort&lt;/b&gt;', $html );
	}


	public function testLocalDateBadgeParts() : void
	{
		$render = fn( string $format ) => trim( Blade::render( "@localDate('2026-10-05', '$format')", [], true ) );
		$expected = [
			'bg' => 'окт',
			'cs' => 'říj',
			'ja' => '10月',
			'lt' => 'spa',
			'sr' => 'окт.',
			'sr-Latn' => 'okt.',
		];

		try {
			foreach( $expected as $locale => $month )
			{
				Theme::locale( $locale );
				$this->assertEquals( '5', $render( 'D' ), $locale );
				$this->assertEquals( $month, $render( 'MMM' ), $locale );
			}
		} finally {
			Theme::locale( 'en' );
		}
	}


	public function testPaginationUsesTranslatedLabels() : void
	{
		$paginator = new \Illuminate\Pagination\LengthAwarePaginator( range( 1, 10 ), 30, 10, 2, ['path' => '/blog'] );
		$simple = new \Illuminate\Pagination\Paginator( range( 1, 10 ), 10, 2, ['path' => '/blog'] );
		$simple->hasMorePagesWhen( true );

		try {
			Theme::locale( 'de' );
			$html = (string) $paginator->links( 'cms::pagination' );
			$simpleHtml = (string) $simple->links( 'cms::pagination-simple' );
		} finally {
			Theme::locale( 'en' );
		}

		$this->assertStringContainsString( 'aria-label="Seitennavigation"', $html );
		$this->assertStringContainsString( 'aria-label="Vorherige Seite"', $html );
		$this->assertStringContainsString( 'aria-label="Nächste Seite"', $html );
		$this->assertStringContainsString( '>Vorherige Seite</a>', $simpleHtml );
		$this->assertStringContainsString( '>Nächste Seite</a>', $simpleHtml );
	}


	public function testImageSizes() : void
	{
		$page = ( new PageView() )->forceFill( ['lang' => 'en', 'title' => 'Page title'] );
		$files = collect( ['image' => (object) [
			'id' => 'image',
			'name' => 'Image',
			'path' => 'https://example.com/image.webp',
			'previews' => [],
		]] );
		$default = 'sizes="(max-width: 640px) 90vw, (max-width: 1200px) calc(100vw - 4rem), 1136px"';

		$data = (object) ['file' => (object) ['id' => 'image']];
		$this->assertStringContainsString( $default, view( 'cms::image', compact( 'data', 'files', 'page' ) )->render() );

		$sizes = '50vw';
		$this->assertStringContainsString( 'sizes="50vw"', view( 'cms::image', compact( 'data', 'files', 'page', 'sizes' ) )->render() );

		$data = (object) ['files' => [(object) ['id' => 'image']]];
		$this->assertStringContainsString( $default, view( 'cms::slideshow', compact( 'data', 'files', 'page' ) )->render() );
	}


	public function testRegister()
	{
		$theme = Schema::get( 'cms' );

		$this->assertIsArray( $theme );
		$this->assertEquals( 'Default', $theme['label'] );
		$this->assertEquals( 'Default Pagible CMS theme', $theme['description'] );
	}


	public function testRegisterTypes()
	{
		$theme = Schema::get( 'cms' );

		$this->assertArrayHasKey( 'types', $theme );
		$this->assertArrayHasKey( 'page', $theme['types'] );
		$this->assertArrayHasKey( 'docs', $theme['types'] );
		$this->assertArrayHasKey( 'blog', $theme['types'] );
	}


	public function testEditorialThemesRegisterNewsType()
	{
		foreach( ['journal', 'news'] as $name )
		{
			Schema::register( dirname( __DIR__, 2 ) . '/themes/' . $name, $name );

			$this->assertArrayHasKey( 'news', Schema::get( $name )['types'] );
		}
	}


	public function testRegisterSchemas()
	{
		$schemas = Schema::schemas( section: 'content' );

		$this->assertArrayHasKey( 'heading', $schemas );
		$this->assertArrayHasKey( 'text', $schemas );
		$this->assertArrayHasKey( 'news', $schemas );
		$this->assertArrayHasKey( 'fields', $schemas['heading'] );
		$this->assertSame( '\\' . \Aimeos\Cms\Actions\News::class, $schemas['news']['fields']['action']['value'] );
	}


	public function testRegisterWebsiteConfig() : void
	{
		$website = Schema::schemas( section: 'config' )['website'];

		$this->assertSame( 'basic', $website['group'] );
		$this->assertSame( 'string', $website['fields']['title']['type'] );
		$this->assertSame( 255, $website['fields']['title']['max'] );
		$this->assertTrue( $website['fields']['title']['required'] );
	}


	public function testRegisterSecurityConfig() : void
	{
		$security = Schema::schemas( section: 'config' )['security'];

		$this->assertSame( 'expert', $security['group'] );
		$this->assertSame( 'url', $security['fields']['contact']['type'] );
		$this->assertSame( ['https'], $security['fields']['contact']['allowed'] );
		$this->assertTrue( $security['fields']['contact']['absolute'] );
		$this->assertTrue( $security['fields']['contact']['required'] );
		$this->assertSame( 'string', $security['fields']['email']['type'] );
		$this->assertArrayNotHasKey( 'required', $security['fields']['email'] );
		$this->assertSame( 'date', $security['fields']['expires']['type'] );
		$this->assertTrue( $security['fields']['expires']['required'] );

		foreach( ['encryption', 'acknowledgments', 'canonical', 'policy', 'hiring', 'csaf'] as $name )
		{
			$this->assertSame( 'url', $security['fields'][$name]['type'] );
			$this->assertSame( ['https'], $security['fields'][$name]['allowed'] );
			$this->assertTrue( $security['fields'][$name]['absolute'] );
		}

		$this->assertArrayHasKey( 'preferred-languages', $security['fields'] );
		$this->assertArrayHasKey( 'csaf', $security['fields'] );
	}


	public function testRegisterRobotsTxtConfig() : void
	{
		$robots = Schema::schemas( section: 'config' )['robots-txt'];

		$this->assertSame( 'robots.txt', $robots['label'] );
		$this->assertSame( 'expert', $robots['group'] );
		$this->assertSame( 'plaintext', $robots['fields']['text']['type'] );
		$this->assertTrue( $robots['fields']['text']['required'] );
		$this->assertSame( 500000, $robots['fields']['text']['max'] );
	}


	public function testRegisterCardsUrl()
	{
		$url = Schema::get( 'cms' )['content']['cards']['fields']['cards']['item']['url'];
		$content = Validation::page( ['content' => [[
			'type' => 'cards',
			'data' => ['cards' => [['title' => 'Linked', 'url' => '/target']]],
		]]] )['content'];

		$this->assertSame( 'url', $url['type'] );
		$this->assertTrue( $url['rel'] );
		$this->assertArrayNotHasKey( 'required', $url );
		$this->assertSame( '/target', $content[0]->data->cards[0]->url );
	}


	public function testRegisterCtaFields()
	{
		$schema = Schema::get( 'cms' )['content']['cta'];
		$fields = $schema['fields'];
		$buttons = $fields['buttons'];

		$this->assertSame( 'CTA', $schema['label'] );
		$this->assertTrue( $fields['title']['required'] );
		$this->assertSame( 'markdown', $fields['text']['type'] );
		$this->assertArrayNotHasKey( 'required', $fields['text'] );
		$this->assertSame( 'items', $buttons['type'] );
		$this->assertTrue( $buttons['required'] );
		$this->assertSame( 3, $buttons['max'] );
		$this->assertTrue( $buttons['item']['label']['required'] );
		$this->assertSame( 'url', $buttons['item']['url']['type'] );
		$this->assertTrue( $buttons['item']['url']['rel'] );
		$this->assertTrue( $buttons['item']['url']['required'] );
	}


	public function testRegisterHeroButtons()
	{
		$fields = Schema::get( 'cms' )['content']['hero']['fields'];
		$buttons = $fields['buttons'];

		$this->assertArrayNotHasKey( 'url', $fields );
		$this->assertArrayNotHasKey( 'button', $fields );
		$this->assertArrayNotHasKey( 'url-alternative', $fields );
		$this->assertArrayNotHasKey( 'button-alternative', $fields );
		$this->assertSame( 'items', $buttons['type'] );
		$this->assertArrayNotHasKey( 'required', $buttons );
		$this->assertSame( 3, $buttons['max'] );
		$this->assertTrue( $buttons['item']['label']['required'] );
		$this->assertSame( 'url', $buttons['item']['url']['type'] );
		$this->assertTrue( $buttons['item']['url']['required'] );
	}


	public function testRegisterUrlRelationships()
	{
		$schema = Schema::get( 'cms' );

		$this->assertTrue( $schema['content']['hero']['fields']['buttons']['item']['url']['rel'] );
		$this->assertTrue( $schema['content']['cta']['fields']['buttons']['item']['url']['rel'] );
		$this->assertTrue( $schema['content']['pricing']['fields']['items']['item']['url']['rel'] );
		$this->assertArrayNotHasKey( 'rel', $schema['meta']['canonical']['fields']['url'] );
		$this->assertArrayNotHasKey( 'rel', $schema['config']['security']['fields']['contact'] );
	}


	public function testRegisterContactFields()
	{
		$fields = Schema::get( 'cms' )['content']['contact']['fields'];
		$inputs = $fields['inputs'];

		$this->assertSame( 'items', $inputs['type'] );
		$this->assertSame( 'Form fields', $inputs['label'] );
		$this->assertSame( 20, $inputs['max'] );
		$this->assertSame( [['field' => 'name', 'required' => true], ['field' => 'email', 'required' => true]], $inputs['default'] );
		$this->assertSame( 'combobox', $inputs['item']['field']['type'] );
		$this->assertTrue( $inputs['item']['field']['required'] );
		$this->assertSame( 'switch', $inputs['item']['required']['type'] );
		$this->assertSame(
			['name', 'company', 'telephone', 'email', 'subject'],
			array_column( $inputs['item']['field']['options'], 'value' )
		);
		$this->assertSame( ['text', 'textarea', 'select'], array_column( $inputs['item']['input']['options'], 'value' ) );
		$this->assertSame( 'plaintext', $inputs['item']['options']['type'] );
		$this->assertSame( ['type' => 'number', 'min' => 0, 'max' => 5, 'default' => 0], array_intersect_key( $fields['attachments'], array_flip( ['type', 'min', 'max', 'default'] ) ) );
		$this->assertArrayNotHasKey( 'mandatory', $fields );
		$this->assertArrayNotHasKey( 'optional', $fields );
	}


	public function testRegisterMapField()
	{
		$fields = Schema::get( 'cms' )['content']['map']['fields'];

		$this->assertSame( 'map', $fields['location']['type'] );
		$this->assertTrue( $fields['location']['required'] );
		$this->assertSame( 15, $fields['location']['zoom'] );
	}


	public function testRegisterArticleAuthorFields() : void
	{
		$fields = Schema::get( 'cms' )['content']['article']['fields'];

		$this->assertSame( 'string', $fields['author-name']['type'] );
		$this->assertSame( 'name', $fields['author-name']['label'] );
		$this->assertArrayNotHasKey( 'required', $fields['author-name'] );
		$this->assertSame( 'url', $fields['author-url']['type'] );
		$this->assertSame( 'url', $fields['author-url']['label'] );
		$this->assertArrayNotHasKey( 'required', $fields['author-url'] );
	}


	public function testVideoJsonLdContainsGoogleProperties() : void
	{
		$page = ( new PageView() )->forceFill( [
			'created_at' => Carbon::parse( '2026-08-01T09:00:00+02:00' ),
			'lang' => 'en',
			'meta' => ['meta-tags' => [
				'type' => 'meta-tags',
				'data' => ['description' => 'Page description'],
				'files' => [],
			]],
			'title' => 'Page title',
		] );
		$file = ( new File() )->forceFill( [
			'created_at' => Carbon::parse( '2026-07-15T12:30:00+00:00' ),
			'description' => ['en' => 'A concise description of the video'],
			'disk' => 'public',
			'id' => 'video',
			'name' => 'Product tour',
			'path' => 'https://example.com/product-tour.mp4',
			'previews' => ['1280' => 'https://example.com/product-tour.webp'],
			'transcription' => ['en' => 'Video transcript'],
		] );
		$data = (object) ['file' => (object) ['id' => 'video']];
		$files = collect( ['video' => $file] );

		$html = view( 'cms::video', compact( 'data', 'files', 'page' ) )->render();

		$this->assertSame( 1, preg_match( '/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches ) );
		$json = json_decode( $matches[1], true, flags: JSON_THROW_ON_ERROR );

		$this->assertSame( 'https://schema.org', $json['@context'] );
		$this->assertSame( 'VideoObject', $json['@type'] );
		$this->assertSame( 'Product tour', $json['name'] );
		$this->assertSame( 'A concise description of the video', $json['description'] );
		$this->assertSame( 'https://example.com/product-tour.mp4', $json['contentUrl'] );
		$this->assertSame( '2026-07-15T12:30:00+00:00', $json['uploadDate'] );
		$this->assertSame( 'https://example.com/product-tour.webp', $json['thumbnailUrl'] );
		$this->assertSame( 'Video transcript', $json['transcript'] );
	}


	public function testVideoJsonLdRequiresThumbnail() : void
	{
		$page = ( new PageView() )->forceFill( [
			'created_at' => Carbon::parse( '2026-08-01T09:00:00+02:00' ),
			'lang' => 'en',
			'title' => 'Page title',
		] );
		$file = ( new File() )->forceFill( [
			'created_at' => Carbon::parse( '2026-07-15T12:30:00+00:00' ),
			'disk' => 'public',
			'id' => 'video',
			'name' => 'Product tour',
			'path' => 'https://example.com/product-tour.mp4',
			'previews' => [],
		] );
		$data = (object) ['file' => (object) ['id' => 'video']];
		$files = collect( ['video' => $file] );

		$html = view( 'cms::video', compact( 'data', 'files', 'page' ) )->render();

		$this->assertStringContainsString( '<video ', $html );
		$this->assertStringContainsString( 'application/ld+json', $html );
	}


	public function testMapRendersOpenStreetMap()
	{
		$page = ( new PageView() )->forceFill( ['lang' => 'en'] );
		$data = (object) [
			'title' => 'Find us',
			'text' => 'Kastanienallee 48',
			'location' => (object) [
				'latitude' => 52.538456,
				'longitude' => 13.409564,
				'zoom' => 16,
			],
			'button' => 'Open in OpenStreetMap',
		];

		$html = Blade::render(
			"@include('cms::map', ['data' => \$data, 'page' => \$page])\n@stack('foot')",
			compact( 'data', 'page' ),
			true,
		);

		$this->assertStringContainsString( '<h2>Find us</h2>', $html );
		$this->assertStringContainsString( 'Kastanienallee 48', $html );
		$this->assertStringContainsString( 'https://www.openstreetmap.org/export/embed.html?', $html );
		$this->assertStringContainsString( 'marker=52.538456%2C13.409564', $html );
		$this->assertStringContainsString( '#map=16/52.538456/13.409564', $html );
		$this->assertStringContainsString( '© OpenStreetMap contributors', $html );
		$this->assertStringContainsString( 'vendor/cms/theme/map.css', $html );
	}


	public function testMapRejectsInvalidCoordinates()
	{
		$page = ( new PageView() )->forceFill( ['lang' => 'en'] );
		$data = (object) [
			'location' => (object) ['latitude' => 91, 'longitude' => 13.409564, 'zoom' => 16],
		];

		$html = view( 'cms::map', compact( 'data', 'page' ) )->render();

		$this->assertStringNotContainsString( '<iframe', $html );
		$this->assertStringNotContainsString( 'openstreetmap.org', $html );
	}


	public function testContactRendersConfiguredFields()
	{
		$page = ( new \Aimeos\Cms\Models\PageView() )->forceFill( ['id' => 'page-id', 'lang' => 'en'] );
		$data = (object) [
			'id' => 'contact-id',
			'title' => 'Contact us',
			'mandatory' => ['company', 'telephone'],
			'optional' => ['email', 'Account reference'],
		];

		$html = Blade::render(
			"@include('cms::contact', ['data' => \$data, 'page' => \$page])\n@stack('foot')",
			compact( 'data', 'page' ),
			true,
		);

		$this->assertStringContainsString( 'action="http://localhost/cmsapi/contact"', $html );
		$this->assertStringContainsString( 'pico.grid.min.css', $html );
		$this->assertMatchesRegularExpression( '/<input[^>]+name="company"[^>]+required[^>]*>/', $html );
		$this->assertMatchesRegularExpression( '/type="tel"\s+name="telephone"/', $html );
		$this->assertMatchesRegularExpression( '/type="email"\s+name="email"/', $html );
		$this->assertStringContainsString( 'name="' . ContactRequest::key( 'Account reference' ) . '"', $html );
		$this->assertStringContainsString( '>Account Reference</label>', $html );
		$this->assertSame( 1, preg_match( '/<input[^>]+name="email"[^>]*>/', $html, $email ) );
		$this->assertStringNotContainsString( 'required', $email[0] );
		$this->assertStringNotContainsString( 'name="name"', $html );
		$this->assertMatchesRegularExpression( '/name="signature" value="[a-f0-9]{64}"/', $html );
	}


	public function testContactRendersInputsInOrder()
	{
		$page = ( new \Aimeos\Cms\Models\PageView() )->forceFill( ['id' => 'page-id', 'lang' => 'en'] );
		$data = (object) ['id' => 'contact-id', 'inputs' => [
			(object) ['field' => 'name', 'required' => true],
			(object) ['field' => (object) ['value' => 'company', 'label' => 'Company'], 'required' => false],
			(object) ['field' => 'email', 'required' => true],
			(object) ['field' => 'Account reference'],
			(object) ['field' => 'name'],
		]];

		$html = view( 'cms::contact', compact( 'data', 'page' ) )->render();

		preg_match_all( '/<input id="[^"]+" type="[^"]+"\s+name="([^"]+)"[^>]*>/', $html, $matches );

		$this->assertSame( ['name', 'company', 'email', ContactRequest::key( 'Account reference' )], $matches[1] );
		$this->assertMatchesRegularExpression( '/<input[^>]+name="name"[^>]+required[^>]*>/', $html );
		$this->assertMatchesRegularExpression( '/<input[^>]+name="email"[^>]+required[^>]*>/', $html );
		$this->assertSame( 1, preg_match( '/<input[^>]+name="company"[^>]*>/', $html, $company ) );
		$this->assertStringNotContainsString( 'required', $company[0] );
		$this->assertStringContainsString(
			'value="' . e( ContactRequest::schema( ['name', 'email'], ['company', 'Account reference'] ) ) . '"', $html
		);
	}


	public function testContactRendersInputTypesAndAttachments()
	{
		$page = ( new \Aimeos\Cms\Models\PageView() )->forceFill( ['id' => 'page-id', 'lang' => 'en'] );
		$data = (object) ['id' => 'contact-id', 'attachments' => 3, 'inputs' => [
			(object) ['field' => 'Service', 'required' => true, 'input' => 'select', 'options' => " Repair \n\nInstallation\r\n"],
			(object) ['field' => 'Details', 'input' => 'textarea'],
			(object) ['field' => 'email', 'input' => 'textarea'],
		]];

		$html = view( 'cms::contact', compact( 'data', 'page' ) )->render();
		$key = ContactRequest::key( 'Service' );

		$this->assertStringContainsString( 'enctype="multipart/form-data"', $html );
		$this->assertMatchesRegularExpression( '/<select id="' . $key . '-contact-id" name="' . $key . '"\s+required/', $html );
		$this->assertMatchesRegularExpression( '/<option value="">Please select<\/option>\s*<option value="Repair">Repair<\/option>\s*<option value="Installation">Installation<\/option>\s*<\/select>/', $html );
		$this->assertMatchesRegularExpression( '/<textarea id="' . ContactRequest::key( 'Details' ) . '-contact-id"/', $html );
		$this->assertMatchesRegularExpression( '/<input id="email-contact-id" type="email"/', $html );
		$this->assertMatchesRegularExpression( '/<input id="files-contact-id" type="file" name="files\[\]"\s+multiple\s+accept="\.jpg,\.jpeg,\.png,\.webp,\.heic,\.pdf"/', $html );
		$this->assertStringContainsString( 'Images or PDF files, max. 10 MB each', $html );
		$this->assertStringContainsString( 'data-toolarge="Attachments: The files are too large."', $html );
		$this->assertStringContainsString( 'value="' . e( ContactRequest::schema(
			['Service'], ['Service', 'Details', 'email'], ['Service' => ['Repair', 'Installation'], 'Details' => 'textarea'], 3
		) ) . '"', $html );
	}


	public function testContactRendersDefaultFields()
	{
		$page = ( new \Aimeos\Cms\Models\PageView() )->forceFill( ['id' => 'page-id', 'lang' => 'en'] );
		$data = (object) ['id' => 'contact-id'];

		$html = view( 'cms::contact', compact( 'data', 'page' ) )->render();

		$this->assertMatchesRegularExpression( '/<input[^>]+name="name"[^>]+required[^>]*>/', $html );
		$this->assertMatchesRegularExpression( '/<input[^>]+name="email"[^>]+required[^>]*>/', $html );
		$this->assertStringNotContainsString( 'type="file"', $html );
		$this->assertStringNotContainsString( 'data-toolarge', $html );
	}


	public function testContactRendersLegacyFieldsAsMandatory()
	{
		$page = ( new \Aimeos\Cms\Models\PageView() )->forceFill( ['id' => 'page-id', 'lang' => 'en'] );
		$data = (object) ['id' => 'contact-id', 'fields' => ['subject']];

		$html = view( 'cms::contact', compact( 'data', 'page' ) )->render();

		$this->assertMatchesRegularExpression( '/<input[^>]+name="subject"[^>]+required[^>]*>/', $html );
	}


	public function testContactRendersDescription()
	{
		$page = ( new \Aimeos\Cms\Models\PageView() )->forceFill( ['id' => 'page-id', 'lang' => 'en'] );
		$data = (object) ['id' => 'contact-id', 'title' => 'Contact', 'description' => 'Reach **us**'];

		$html = view( 'cms::contact', compact( 'data', 'page' ) )->render();

		$this->assertStringContainsString( '<div class="cms-text"><p>Reach <strong>us</strong></p>', $html );
	}


	public function testCardsImagesLinkToOptionalUrl()
	{
		$page = ( new \Aimeos\Cms\Models\PageView() )->forceFill( ['lang' => 'en'] );
		$file = (object) [
			'id' => 'image',
			'name' => 'Card image',
			'path' => 'https://example.com/card.jpg',
			'previews' => [],
		];
		$data = (object) ['cards' => [
			(object) ['title' => 'Linked', 'file' => (object) ['id' => 'image'], 'url' => '/target'],
			(object) ['title' => 'Unlinked', 'file' => (object) ['id' => 'image']],
			(object) ['title' => 'Unsafe', 'file' => (object) ['id' => 'image'], 'url' => 'javascript:alert(1)'],
		]];

		$html = view( 'cms::cards', ['data' => $data, 'files' => collect( ['image' => $file] ), 'page' => $page] )->render();

		$this->assertSame( 3, substr_count( $html, '<picture class="image"' ) );
		$this->assertSame( 1, substr_count( $html, '<a class="card-image"' ) );
		$this->assertMatchesRegularExpression( '#<a class="card-image" href="/target" rel="">\s*<picture class="image".*?</picture>\s*</a>#s', $html );
	}


	public function testCardsLayout()
	{
		$page = ( new \Aimeos\Cms\Models\PageView() )->forceFill( ['lang' => 'en'] );
		$cards = [(object) ['title' => '25', 'text' => 'Years in business']];

		$html = view( 'cms::cards', ['data' => (object) ['cards' => $cards], 'files' => collect(), 'page' => $page] )->render();
		$this->assertStringContainsString( 'layout-cards', $html );

		$data = (object) ['layout' => 'figures', 'cards' => $cards];
		$html = view( 'cms::cards', ['data' => $data, 'files' => collect(), 'page' => $page] )->render();

		$this->assertStringContainsString( 'layout-figures', $html );
		$this->assertStringContainsString( '25', $html );
		$this->assertStringContainsString( 'Years in business', $html );
	}


	public function testTimeline()
	{
		$page = ( new \Aimeos\Cms\Models\PageView() )->forceFill( ['lang' => 'en'] );
		$items = [
			(object) ['label' => 'Week 1', 'title' => 'Planning', 'text' => 'Site visit and **quote**'],
			(object) ['title' => 'Handover'],
		];

		$html = view( 'cms::timeline', ['data' => (object) ['title' => 'How we work', 'items' => $items], 'files' => collect(), 'page' => $page] )->render();

		$this->assertStringContainsString( 'How we work', $html );
		$this->assertStringContainsString( 'layout-vertical', $html );
		$this->assertSame( 2, substr_count( $html, 'class="step"' ) );
		$this->assertSame( 1, substr_count( $html, 'class="label"' ) );
		$this->assertStringContainsString( 'Week 1', $html );
		$this->assertStringContainsString( '<strong>quote</strong>', $html );
		$this->assertStringContainsString( 'Handover', $html );

		$data = (object) ['layout' => 'horizontal', 'items' => $items];
		$html = view( 'cms::timeline', ['data' => $data, 'files' => collect(), 'page' => $page] )->render();

		$this->assertStringContainsString( 'layout-horizontal', $html );
		$this->assertStringNotContainsString( '<h2', $html );
	}


	public function testCtaRendersOptionalTextAndThreeButtons()
	{
		$page = ( new PageView() )->forceFill( ['lang' => 'en'] );
		$data = (object) [
			'title' => 'Ready to start?',
			'text' => 'Choose the path that **fits you**.',
			'buttons' => [
				(object) ['label' => 'Get started', 'url' => '/start', 'url-rel' => 'nofollow'],
				(object) ['label' => 'Contact us', 'url' => 'https://example.com/contact', 'url-rel' => 'nofollow'],
				(object) ['label' => 'Call us', 'url' => 'tel:+49123456789', 'url-rel' => 'sponsored'],
			],
		];

		$html = Blade::render(
			"@include('cms::cta', ['data' => \$data, 'page' => \$page])\n@stack('foot')",
			compact( 'data', 'page' ),
			true,
		);

		$this->assertStringContainsString( '<h2 class="title">Ready to start?</h2>', $html );
		$this->assertStringContainsString( '<p>Choose the path that <strong>fits you</strong>.</p>', $html );
		$this->assertStringContainsString( '<a class="btn" href="/start" rel="nofollow">Get started</a>', $html );
		$this->assertStringContainsString( '<a class="btn" href="https://example.com/contact" rel="nofollow">Contact us</a>', $html );
		$this->assertStringContainsString( '<a class="btn" href="tel:+49123456789" rel="sponsored">Call us</a>', $html );
		$this->assertStringContainsString( 'vendor/cms/theme/cta.css', $html );
		$this->assertSame( 3, substr_count( $html, '<a class="btn"' ) );
	}


	public function testCtaRendersOneButtonWithoutOptionalText()
	{
		$page = ( new PageView() )->forceFill( ['lang' => 'en'] );
		$data = (object) [
			'title' => 'Continue',
			'buttons' => [
				(object) ['label' => 'Safe link', 'url' => '/safe'],
				(object) ['label' => 'Unsafe link', 'url' => 'javascript:alert(1)'],
			],
		];

		$html = view( 'cms::cta', compact( 'data', 'page' ) )->render();

		$this->assertStringNotContainsString( 'class="cms-text"', $html );
		$this->assertStringContainsString( '<a class="btn" href="/safe" rel="">Safe link</a>', $html );
		$this->assertStringNotContainsString( 'Unsafe link', $html );
		$this->assertSame( 1, substr_count( $html, '<a class="btn"' ) );
	}


	public function testCtaStylesAllThemes()
	{
		$paths = array_map(
			fn( $path ) => dirname( $path ) . '/cta.css',
			glob( dirname( __DIR__, 2 ) . '/themes/*/public/cms.css' ) ?: [],
		);
		$paths[] = dirname( __DIR__ ) . '/public/cta.css';

		foreach( $paths as $path )
		{
			$this->assertFileExists( $path );

			$css = file_get_contents( $path );

			$this->assertIsString( $css );
			$this->assertStringContainsString( '.cta .container', $css, $path );
			$this->assertStringContainsString( '.cta .actions', $css, $path );
			$this->assertStringContainsString( '.cta .btn', $css, $path );
		}
	}


	public function testElementIncludesSharedElementFiles() : void
	{
		$dir = sys_get_temp_dir() . '/cms-theme-test';
		@mkdir( $dir );
		file_put_contents( $dir . '/files.blade.php', "{{ \$files->keys()->implode(',') }}|{{ \$type }}|{{ \$name }}" );
		\Illuminate\Support\Facades\View::addNamespace( 'test', $dir );

		$page = ( new PageView() )->forceFill( ['id' => 'page'] );
		$pageFile = ( new File() )->forceFill( ['id' => 'PAGE-FILE'] );
		$elementFile = ( new File() )->forceFill( ['id' => 'ELEMENT-FILE'] );
		$element = ( new Element() )->forceFill( ['id' => 'ELEMENT', 'type' => 'test::files', 'name' => 'Shared footer', 'data' => []] );

		$page->setRelation( 'files', collect( [$pageFile->id => $pageFile] ) );
		$page->setRelation( 'elements', collect( ['ELEMENT' => $element] ) );
		$element->setRelation( 'files', collect( [$elementFile->id => $elementFile] ) );

		$html = Theme::element( [], $page, (object) ['type' => 'reference', 'refid' => 'ELEMENT'] );

		$this->assertSame( 'PAGE-FILE,ELEMENT-FILE|test::files|Shared footer', trim( $html ) );
	}


	public function testCardsWithoutTitleDoNotRenderEmptyHeading()
	{
		$page = ( new \Aimeos\Cms\Models\PageView() )->forceFill( ['lang' => 'en'] );
		$data = (object) ['cards' => [(object) ['text' => '- [Contact](/contact)']]];

		$html = view( 'cms::cards', ['data' => $data, 'files' => collect(), 'page' => $page] )->render();

		$this->assertStringNotContainsString( '<h3', $html );
		$this->assertStringContainsString( '<a href="/contact">Contact</a>', $html );
	}


	public function testListItemUsesIndexedArticleImage() : void
	{
		$page = ( new PageView() )->forceFill( [
			'content' => [[
				'type' => 'article',
				'files' => ['image'],
				'data' => ['text' => 'Article introduction'],
			]],
			'created_at' => Carbon::parse( '2026-08-23 12:00:00' ),
			'domain' => 'localhost',
			'lang' => 'en',
			'path' => 'article',
			'title' => 'Article',
		] );
		$file = (object) [
			'id' => 'image',
			'name' => 'Article image',
			'path' => 'https://example.com/article.jpg',
			'previews' => [],
		];
		$page->setRelation( 'files', collect( ['image' => $file] ) );

		$html = view( 'cms::list-item', ['item' => $page, 'layout' => 'list', 'page' => $page] )->render();

		$this->assertStringContainsString( '<picture', $html );
		$this->assertStringContainsString( 'https://example.com/article.jpg', $html );
	}


	public function testArticleRendersGalleryAndLegacyImageFields() : void
	{
		$page = ( new PageView() )->forceFill( [
			'created_at' => Carbon::parse( '2026-08-23 12:00:00' ),
			'updated_at' => Carbon::parse( '2026-08-24 12:00:00' ),
			'id' => 'page',
			'lang' => 'en',
			'title' => 'Article',
			'type' => 'blog',
		] );
		$files = collect( [
			'image-1x1' => (object) [
				'id' => 'image-1x1',
				'name' => 'Article image 1:1',
				'path' => 'https://example.com/article-1x1.jpg',
				'previews' => [],
			],
			'image-4x3' => (object) [
				'id' => 'image-4x3',
				'name' => 'Article image 4:3',
				'path' => 'https://example.com/article-4x3.jpg',
				'previews' => [],
			],
			'image-16x9' => (object) [
				'id' => 'image-16x9',
				'name' => 'Article image 16:9',
				'path' => 'https://example.com/article-16x9.jpg',
				'previews' => [],
			],
		] );
		$fields = [
			'gallery' => ['files' => [
				(object) ['id' => 'image-1x1', 'type' => 'file'],
				(object) ['id' => 'image-4x3', 'type' => 'file'],
				(object) ['id' => 'image-16x9', 'type' => 'file'],
			]],
			'legacy' => ['file' => (object) ['id' => 'image-16x9', 'type' => 'file']],
		];

		foreach( $fields as $name => $field )
		{
			$data = (object) ( $field + [
				'author-name' => 'Jane Doe',
				'author-url' => 'https://example.com/authors/jane-doe',
				'text' => 'Article introduction',
			] );
			$html = view( 'cms::article', compact( 'data', 'files', 'page' ) )->render();

			$this->assertStringContainsString( '<picture class="cover"', $html, $name );
			$this->assertStringContainsString( 'https://example.com/article-', $html, $name );
			$this->assertStringContainsString( '"datePublished": "2026-08-23T12:00:00+00:00"', $html, $name );
			$this->assertStringContainsString( '"image":', $html, $name );
			$this->assertSame( 1, preg_match( '/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches ), $name );
			$json = json_decode( $matches[1], true, flags: JSON_THROW_ON_ERROR );
			$this->assertSame( 'BlogPosting', $json['@type'], $name );
			$this->assertSame( $name === 'gallery' ? [
				'https://example.com/article-1x1.jpg',
				'https://example.com/article-4x3.jpg',
				'https://example.com/article-16x9.jpg',
			] : [
				'https://example.com/article-16x9.jpg',
			], $json['image'], $name );
			$this->assertSame( [
				'@type' => 'Person',
				'name' => 'Jane Doe',
				'url' => 'https://example.com/authors/jane-doe',
			], $json['author'], $name );
		}

		foreach( ['page' => 'Article', 'blog' => 'BlogPosting', 'news' => 'NewsArticle'] as $type => $schemaType )
		{
			$page->forceFill( ['type' => $type] );
			$html = view( 'cms::article', compact( 'data', 'files', 'page' ) )->render();

			$this->assertStringContainsString( '"@type": "' . $schemaType . '"', $html, $type );
		}
	}


	public function testArticleRendersOptionalAuthorJsonLdFields() : void
	{
		$page = ( new PageView() )->forceFill( [
			'created_at' => Carbon::parse( '2026-08-23 12:00:00' ),
			'lang' => 'en',
			'title' => 'Article',
			'updated_at' => Carbon::parse( '2026-08-24 12:00:00' ),
		] );
		$files = collect();
		$authors = [
			'name' => [
				['author-name' => 'Jane Doe'],
				['@type' => 'Person', 'name' => 'Jane Doe'],
			],
			'url' => [
				['author-url' => 'https://example.com/authors/jane-doe'],
				['@type' => 'Person', 'url' => 'https://example.com/authors/jane-doe'],
			],
		];

		foreach( $authors as $name => [$fields, $expected] )
		{
			$data = (object) ( $fields + ['text' => 'Article introduction'] );
			$html = view( 'cms::article', compact( 'data', 'files', 'page' ) )->render();

			$this->assertSame( 1, preg_match( '/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches ), $name );
			$json = json_decode( $matches[1], true, flags: JSON_THROW_ON_ERROR );
			$this->assertSame( 'Article', $json['@type'], $name );
			$this->assertSame( $expected, $json['author'], $name );
		}

		$data = (object) ['text' => 'Article introduction'];
		$html = view( 'cms::article', compact( 'data', 'files', 'page' ) )->render();

		$this->assertSame( 1, preg_match( '/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches ) );
		$json = json_decode( $matches[1], true, flags: JSON_THROW_ON_ERROR );
		$this->assertSame( 'Article', $json['@type'] );
		$this->assertArrayNotHasKey( 'author', $json );
	}


	public function testSocialMediaUsesLocalizedImageDescriptionForAltText() : void
	{
		$page = ( new PageView() )->forceFill( [
			'domain' => '',
			'id' => 'page',
			'lang' => 'de',
			'name' => 'Website',
			'path' => 'artikel',
		] );
		$page->setRelation( 'ancestors', collect() );
		$file = (object) [
			'description' => (object) [
				'de' => 'Großes Bild & Motiv',
				'en' => 'Large image',
			],
			'id' => 'image',
			'name' => 'article.jpg',
			'path' => 'https://example.com/article.jpg',
			'previews' => [],
		];
		$data = (object) [
			'description' => 'Artikelbeschreibung',
			'file' => (object) ['id' => 'image'],
			'title' => 'Artikel',
		];
		$files = collect( ['image' => $file] );

		$html = view( 'cms::social-media', compact( 'data', 'files', 'page' ) )->render();

		$this->assertStringContainsString( '<meta property="og:site_name" content="Website" />', $html );
		$this->assertStringContainsString( '<meta property="og:locale" content="de_DE" />', $html );
		$this->assertStringContainsString( '<meta name="twitter:image:alt" content="Großes Bild &amp; Motiv" />', $html );
		$this->assertStringContainsString( '<meta property="og:image:alt" content="Großes Bild &amp; Motiv" />', $html );
		$this->assertStringNotContainsString( 'Large image', $html );
	}


	public function testSocialMediaLocaleUsesLanguageAndRegion() : void
	{
		$data = (object) ['title' => 'Title'];
		$files = collect();
		$expected = ['pt' => 'pt_PT', 'pt-BR' => 'pt_BR', 'zh-TW' => 'zh_TW', 'zh' => 'zh_CN', 'ar' => 'ar_EG', 'de-CH' => 'de_CH'];

		foreach( $expected as $lang => $locale )
		{
			$page = ( new PageView() )->forceFill( ['domain' => '', 'id' => 'page', 'lang' => $lang, 'name' => 'Website', 'path' => 'page'] );
			$page->setRelation( 'ancestors', collect() );

			$html = view( 'cms::social-media', compact( 'data', 'files', 'page' ) )->render();

			$this->assertStringContainsString( '<meta property="og:locale" content="' . $locale . '" />', $html, $lang );
		}
	}


	public function testSocialMediaImage() : void
	{
		$page = ( new PageView() )->forceFill( ['domain' => '', 'id' => 'page', 'lang' => 'en', 'name' => 'Website', 'path' => 'page'] );
		$page->setRelation( 'ancestors', collect() );

		$data = (object) ['title' => 'Title', 'file' => (object) ['id' => 'image']];
		$url = 'https://example.com/';
		$render = fn( array $file, array $vars = [] ) => view( 'cms::social-media', $vars + ['data' => $data, 'page' => $page,
			'files' => collect( ['image' => (object) ( $file + ['id' => 'image', 'name' => 'image.jpg', 'path' => $url . 'full.jpg'] )] )
		] )->render();

		// largest preview up to 1200 pixels, otherwise the smallest one or the file itself
		$html = $render( ['previews' => [480 => $url . '480.webp', 960 => $url . '960.webp', 1920 => $url . '1920.webp']] );
		$this->assertStringContainsString( '<meta property="og:image" content="https://example.com/960.webp" />', $html );
		$this->assertStringContainsString( '<meta property="og:image:width" content="960" />', $html );
		$this->assertStringContainsString( '<meta name="twitter:card" content="summary_large_image" />', $html );
		$this->assertStringNotContainsString( 'og:description', $html );

		$html = $render( ['previews' => [1920 => $url . '1920.webp', 2560 => $url . '2560.webp']] );
		$this->assertStringContainsString( '<meta property="og:image" content="https://example.com/1920.webp" />', $html );

		$html = $render( ['previews' => []] );
		$this->assertStringContainsString( '<meta property="og:image" content="https://example.com/full.jpg" />', $html );
		$this->assertStringNotContainsString( 'og:image:width', $html );

		// private files aren't available to others
		$html = $render( ['previews' => [], 'disk' => 'private'] );
		$this->assertStringNotContainsString( 'og:image', $html );
		$this->assertStringNotContainsString( 'twitter:image', $html );
		$this->assertStringContainsString( '<meta name="twitter:card" content="summary" />', $html );

		$this->assertStringContainsString( '<meta property="og:site_name" content="Website · Brand" />', $render( ['previews' => []], ['suffix' => ' · Brand'] ) );
	}


	public function testSocialMediaUsesImageNameWhenLocalizedDescriptionIsMissing() : void
	{
		$page = ( new PageView() )->forceFill( [
			'domain' => '',
			'id' => 'page',
			'lang' => 'en',
			'name' => 'Website',
			'path' => 'article',
		] );
		$page->setRelation( 'ancestors', collect() );
		$file = (object) [
			'description' => (object) [],
			'id' => 'image',
			'name' => 'article.jpg',
			'path' => 'https://example.com/article.jpg',
			'previews' => [],
		];
		$data = (object) [
			'description' => 'Article description',
			'file' => (object) ['id' => 'image'],
			'title' => 'Article',
		];
		$files = collect( ['image' => $file] );

		$html = view( 'cms::social-media', compact( 'data', 'files', 'page' ) )->render();

		$this->assertStringContainsString( '<meta name="twitter:image:alt" content="article.jpg" />', $html );
		$this->assertStringContainsString( '<meta property="og:image:alt" content="article.jpg" />', $html );
	}


	public function testRegisterPricingIdentities()
	{
		$fields = Schema::get( 'cms' )['content']['pricing']['fields'];
		$items = $fields['items'];
		$prices = $items['item']['prices'];
		$price = $prices['item'];

		$this->assertSame( 'id', $items['identity'] );
		$this->assertSame( 'id', $prices['identity'] );
		$this->assertSame( 5, $prices['max'] );
		$this->assertSame( 'autocomplete', $items['item']['access']['type'] );
		$this->assertSame( 'query{access(term:_term_,first:50)}', $items['item']['access']['query'] );
		$this->assertArrayNotHasKey( 'required', $items['item']['access'] );
		$this->assertArrayNotHasKey( 'min', $price['reference'] );
		$this->assertSame( 'string', $price['label']['type'] );
		$this->assertSame( 'number', $price['amount']['type'] );
		$this->assertSame( 2, $price['amount']['precision'] );
		$this->assertSame( 0.01, $price['amount']['step'] );
		$this->assertSame( '^[A-Z]{3}$', $price['currency']['pattern'] );
		$this->assertTrue( $price['currency']['uppercase'] );
		$this->assertSame( 'Price unit', $price['unit']['label'] );
		$this->assertSame( 'Target page or link', $items['item']['url']['label'] );
		$this->assertArrayNotHasKey( 'success', $items['item'] );
		$this->assertArrayNotHasKey( 'id', $items['item'] );
		$this->assertArrayNotHasKey( 'id', $prices['item'] );
	}


	public function testRegisterPricingIdentitiesAreGenerated()
	{
		$content = Validation::page( ['content' => [[
			'type' => 'pricing',
			'data' => ['items' => [[
				'name' => 'Professional',
				'prices' => [['reference' => 'price-1']],
			]]],
		]]] )['content'];

		$this->assertMatchesRegularExpression( '/^[A-Za-z][A-Za-z0-9_-]{5}$/', $content[0]->data->items[0]->id );
		$this->assertMatchesRegularExpression( '/^[A-Za-z][A-Za-z0-9_-]{5}$/', $content[0]->data->items[0]->prices[0]->id );
	}


	public function testRegisterSchemaNamespacing()
	{
		$path = $this->createTestTheme( 'corporate', [
			'label' => 'Corporate',
			'content' => [
				'xylotron' => ['group' => 'content', 'fields' => ['price' => ['type' => 'string']]],
			],
		] );

		Schema::register( $path, 'corporate' );

		$schemas = Schema::schemas( section: 'content' );

		$this->assertArrayHasKey( 'corporate::xylotron', $schemas );
		$this->assertArrayNotHasKey( 'xylotron', $schemas );
	}


	public function testRegisterNoOverride()
	{
		$path = $this->createTestTheme( 'other', [
			'label' => 'Other',
			'content' => [
				'heading' => ['group' => 'custom', 'fields' => ['title' => ['type' => 'number']]],
			],
		] );

		Schema::register( $path, 'other' );

		$schemas = Schema::schemas( section: 'content' );

		// Core 'heading' should win, not be overridden
		$this->assertEquals( 'basic', $schemas['heading']['group'] );
	}


	public function testRegisterWithoutPrefix()
	{
		$path = $this->createTestTheme( 'shared', [
			'content' => [
				'xylophone' => ['group' => 'shared', 'fields' => ['title' => ['type' => 'string']]],
				'heading' => ['group' => 'shared', 'fields' => ['title' => ['type' => 'number']]],
			],
		] );

		$core = Schema::get( 'cms' );
		unset( Hooks::get()->themes['cms'] );

		Schema::register( $path, 'shared', prefix: false );
		Schema::register( $core['path'], 'cms', prefix: false );

		$schemas = Schema::schemas( section: 'content' );

		$this->assertEquals( 'cms', array_key_first( Schema::all() ) );
		$this->assertArrayHasKey( 'xylophone', $schemas );
		$this->assertEquals( 'basic', $schemas['heading']['group'] );
	}


	public function testRegisterProviderWithoutPrefix()
	{
		$path = $this->createTestTheme( 'shared-provider', [
			'content' => ['xylophone' => ['group' => 'shared', 'fields' => []]],
		] );

		@mkdir( $path . '/src' );
		file_put_contents( $path . '/views/xylophone.blade.php', 'shared view' );
		file_put_contents( $path . '/src/SharedProvider.php', '<?php class SharedProvider extends \\Aimeos\\Cms\\ThemeProvider {
			protected string $name = "shared";
			protected bool $prefix = false;
		}' );

		require_once $path . '/src/SharedProvider.php';
		$this->app->register( \SharedProvider::class );

		$this->assertArrayHasKey( 'xylophone', Schema::schemas( section: 'content' ) );
		$this->assertEquals( 'shared view', view( 'cms::xylophone' )->render() );
	}


	public function testAll()
	{
		$all = Schema::all();

		$this->assertArrayHasKey( 'cms', $all );
		$this->assertIsArray( $all['cms'] );
	}


    public function testDiscoverRefreshesUploadedSchemas()
    {
        Storage::fake( 'themes' );
        config( ['cms.theme.disk' => 'themes', 'cms.theme.ttl' => 60] );

        $disk = Storage::disk( 'themes' );
        $disk->put( 'custom/schema.json', json_encode( [
            'label' => 'Custom',
            'content' => ['first' => ['fields' => []]],
        ] ) );
        $disk->put( 'custom/preview.webp', 'preview' );

        $theme = Schema::get( 'custom' );

        $this->assertSame( 'Custom', $theme['label'] ?? null );
        $this->assertNotNull( $theme['preview'] ?? null );
        $this->assertArrayHasKey( 'custom::first', $theme['content'] ?? [] );

        $this->assertArrayHasKey( 'custom::first', Schema::schemas( 'content' ) );

        $disk->put( 'custom/schema.json', json_encode( [
            'label' => 'Changed',
            'content' => ['second' => ['fields' => []]],
        ] ) );
        Cache::memo()->forget( 'cms-themes_test' );

        $schemas = Schema::schemas( 'content' );

        $this->assertArrayHasKey( 'custom::second', $schemas );
        $this->assertArrayNotHasKey( 'custom::first', $schemas );
    }


    public function testRateLimiters()
    {
        $this->assertNotNull( RateLimiter::limiter( 'cms-contact' ) );
        $this->assertNotNull( RateLimiter::limiter( 'cms-search' ) );
        $this->assertNotNull( RateLimiter::limiter( 'cms-sitemap' ) );
    }


	public function testBladeTextDirectiveDoesNotInsertBreakTags()
	{
		$template = '@text($text){{-- no-break-tags --}}@text($suffix)';

		$this->assertEquals( "one\ntwo!", Blade::render( $template, ['text' => "one\ntwo", 'suffix' => '!'], true ) );
		$this->assertEquals( "one &amp; two\n<strong>three</strong>!", Blade::render( $template, ['text' => "one & two\n**three**", 'suffix' => '!'], true ) );
	}


	public function testLayoutTypeDefaultsToPage(): void
	{
		$html = Blade::render(
			"<body class=\"type-{{ cms(\$page, 'type') ?: 'page' }}\"></body>",
			['page' => (object) ['type' => '']],
			true
		);

		$this->assertSame( '<body class="type-page"></body>', $html );
	}


	public function testLayoutsUseSharedContracts(): void
	{
		$paths = glob( dirname( __DIR__, 2 ) . '/themes/*/views/layouts/main.blade.php' ) ?: [];
		$paths[] = dirname( __DIR__ ) . '/views/layouts/main.blade.php';

		foreach( $paths as $path )
		{
			$view = (string) file_get_contents( $path );

			// layouts without header have no login link
			if( str_contains( $view, '<header' ) )
			{
				$start = strpos( $view, "@if(Route::has('login'))" );

				$this->assertIsInt( $start, $path );

				$end = strpos( $view, '@endif', $start );

				$this->assertIsInt( $end, $path );

				$block = substr( $view, $start, $end - $start );

				$this->assertStringContainsString( '<li class="login">', $block, $path );
				$this->assertStringContainsString( 'href="{{ route(\'login\') }}"', $block, $path );
				$this->assertStringContainsString( 'aria-label="{{ __(\'Login\') }}"', $block, $path );
				$this->assertStringContainsString( '<svg', $block, $path );
				$this->assertSame( 1, substr_count( $view, "Route::has('login')" ), $path );
				$this->assertSame( 1, substr_count( $view, "route('login')" ), $path );
			}

			$this->assertStringContainsString( "type-{{ cms(\$page, 'type') ?: 'page' }}", $view, $path );
			$this->assertStringNotContainsString( '$icon', $view, $path );
			$this->assertStringNotContainsString( '$logo', $view, $path );
			$this->assertStringNotContainsString( '$website', $view, $path );
			$this->assertStringContainsString( '<x-cms::head :page="$page" :nav="$nav"', $view, $path );
			$this->assertStringContainsString( "@include('cms::layouts.foot')", $view, $path );
			$this->assertStringNotContainsString( '<meta name="theme-color"', $view, $path );
			$this->assertStringContainsString( "cmsconfig(\$page, 'website.data.title'", $view, $path );
			$this->assertStringNotContainsString( 'cmswebsite(', $view, $path );
			$this->assertStringNotContainsString( 'function_exists(', $view, $path );
			$this->assertStringNotContainsString( "config('app.name')", $view, $path );
		}
	}


	public function testMarkdownDirectiveTrimsListBreaks(): void
	{
		$template = '<div class="text">@markdown($text)</div>';

		$this->assertEquals( '<div class="text"><ul><li>one</li><li>two</li></ul></div>', Blade::render( $template, ['text' => "- one\n- two"], true ) );
	}


	public function testMarkdownDirectiveTrimsOuterBreaks()
	{
		$template = '<div class="text">@markdown($text)</div><div class="text">@markdown($text)</div>';

		$this->assertEquals( '<div class="text"><p>one</p></div><div class="text"><p>one</p></div>', Blade::render( $template, ['text' => 'one'], true ) );
	}


	public function testTextClassNodesAreInline()
	{
		foreach( glob( dirname( __DIR__ ) . '/views/*.blade.php' ) ?: [] as $path ) {
			$view = file_get_contents( $path );

			preg_match_all( '/<(?<tag>[a-z][a-z0-9-]*)\b[^>]*class="(?:[^"]*\s)?cms-text(?:\s[^"]*)?"[^>]*>.*?<\/\k<tag>>/s', $view, $matches );

			foreach( $matches[0] ?? [] as $node ) {
				if( !str_contains( $node, '@markdown(' ) ) {
					continue;
				}

				$this->assertStringNotContainsString( "\n", $node, $path );
				$this->assertStringNotContainsString( "\r", $node, $path );
			}
		}
	}


	public function testGet()
	{
		$this->assertIsArray( Schema::get( 'cms' ) );
		$this->assertNull( Schema::get( 'nonexistent' ) );
	}


	public function testViewsGlobal()
	{
		$this->assertEquals( 'cms', Theme::views( 'cms' ) );
	}


	public function testViewsSwitchesTenantThemes()
	{
		config( ['cms.theme.disk' => 'themes'] );
		$disk = Storage::fake( 'themes' );
		$disk->put( 'tenanttheme/schema.json', '{}' );
		$disk->put( 'tenanttheme/views/hello.blade.php', 'tenant one' );

		try
		{
			\Aimeos\Cms\Tenancy::run( 'one', fn() => $this->assertEquals( 'tenant one', view( Theme::views( 'tenanttheme' ) . '::hello' )->render() ) );

			$disk->put( 'tenanttheme/views/hello.blade.php', 'tenant two' );
			\Aimeos\Cms\Tenancy::run( 'two', fn() => $this->assertEquals( 'tenant two', view( Theme::views( 'tenanttheme' ) . '::hello' )->render() ) );

			$disk->deleteDirectory( 'tenanttheme' );
			\Aimeos\Cms\Tenancy::run( 'three', function() {
				Theme::views( 'tenanttheme' );
				$this->assertFalse( view()->exists( 'tenanttheme::hello' ) );
			} );
		}
		finally
		{
			\Illuminate\Support\Facades\File::deleteDirectory( storage_path( 'app/cms-themes' ) );
		}
	}


	public function testViewsRejectsPathTraversal()
	{
		// A page theme is user-controlled and flows into a storage path that is
		// recursively cleaned up. Names outside the [a-zA-Z0-9-] whitelist must be
		// returned verbatim without ever touching the filesystem (no traversal).
		config( ['cms.theme.disk' => 'local'] );

		foreach( ['../../../..', '../etc', 'foo/bar', 'foo\\bar', "foo\0bar", '.', '..', ''] as $name ) {
			$this->assertEquals( $name, Theme::views( $name ) );
		}

		$this->assertDirectoryDoesNotExist( storage_path( 'app/cms-themes' ) );
	}


	public function testMetadata()
	{
		$theme = Schema::get( 'cms' );

		$this->assertEquals( 'Aimeos GmbH', $theme['maintainer'] );
		$this->assertEquals( 'info@aimeos.com', $theme['email'] );
		$this->assertEquals( 'https://aimeos.com', $theme['website'] );
	}


	public function testSchemasSections()
	{
		$content = Schema::schemas( 'content' );
		$meta = Schema::schemas( 'meta' );

		$this->assertArrayHasKey( 'heading', $content );
		$this->assertArrayHasKey( 'text', $content );
		$this->assertArrayHasKey( 'meta-tags', $meta );
		$this->assertArrayHasKey( 'description', $meta['meta-tags']['fields'] );
		$this->assertArrayHasKey( 'description', $meta['social-media']['fields'] );
	}


	/**
	 * Creates a temporary test theme directory with a schema.json file.
	 *
	 * @param string $name Theme name
	 * @param array<string, mixed> $data Theme JSON data
	 * @return string Path to the temporary theme directory
	 */
	protected function createTestTheme( string $name, array $data ) : string
	{
		$path = sys_get_temp_dir() . '/cms-test-theme-' . $name;

		if( !is_dir( $path ) ) {
			mkdir( $path, 0755, true );
		}

		if( !is_dir( $path . '/views' ) ) {
			mkdir( $path . '/views', 0755, true );
		}

		file_put_contents( $path . '/schema.json', json_encode( $data ) );

		return $path;
	}


	public function testHeadings() : void
	{
		$page = ( new PageView() )->forceFill( ['id' => 'page'] );
		$element = ( new Element() )->forceFill( ['id' => 'ELEMENT', 'type' => 'heading', 'data' => (object) ['level' => 2, 'title' => 'Shared']] );
		$page->setRelation( 'elements', collect( ['ELEMENT' => $element] ) );

		$items = [
			(object) ['id' => 'h1', 'type' => 'heading', 'data' => (object) ['level' => 1, 'title' => 'Top']],
			(object) ['id' => 'ref', 'type' => 'reference', 'refid' => 'ELEMENT'],
			(object) ['id' => 'text', 'type' => 'text', 'data' => (object) ['text' => 'Text']],
			(object) ['id' => 'h3', 'type' => 'heading', 'data' => (object) ['level' => 3, 'title' => 'Sub']],
			(object) ['id' => 'empty', 'type' => 'heading', 'data' => (object) ['level' => 2, 'title' => '']],
		];

		$this->assertSame( [
			['id' => 'ref', 'level' => 2, 'title' => 'Shared'],
			['id' => 'h3', 'level' => 3, 'title' => 'Sub'],
		], \Aimeos\Cms\Theme::headings( $page, $items, [2, 3] ) );
		$this->assertCount( 3, \Aimeos\Cms\Theme::headings( $page, $items ) );
	}


	public function testStyle() : void
	{
		$root = ( new PageView() )->forceFill( ['config' => (object) ['theme' => (object) ['type' => 'theme', 'files' => [], 'data' => (object) ['--pico-primary' => '#111111', '--pico-color' => '#222222']]]] );
		$page = ( new PageView() )->forceFill( ['config' => (object) ['theme' => (object) ['type' => 'theme', 'files' => [], 'data' => (object) [
			'--pico-primary' => '#333333',
			'--pico-secondary' => 'red',
			'--pico-font-family-sans-serif' => 'x}body{color:red',
			'--pico-border-radius' => ' 0 ',
			'--pico-nav-breadcrumb-divider' => '›',
			'--evil' => '#444444',
		]]]] );
		$page->setRelation( 'ancestors', collect( [$root] ) );

		$this->assertSame( ':root:root{--pico-primary:#333333;--pico-color:#222222;--pico-border-radius:0;--pico-nav-breadcrumb-divider:"›"}', Theme::style( $page ) );
		$this->assertSame( '#333333', Theme::vars( $page )['--pico-primary'] );
	}


	public function testStyleDarkMode() : void
	{
		Schema::register( dirname( __DIR__, 2 ) . '/themes/aura', 'aura' );

		$page = ( new PageView() )->forceFill( ['theme' => 'aura', 'config' => (object) [
			'aura::theme' => (object) ['type' => 'aura::theme', 'files' => [], 'data' => (object) ['--pico-primary' => '#111111', '--pico-border-radius' => '0']],
			'aura::theme-dark' => (object) ['type' => 'aura::theme-dark', 'files' => [], 'data' => (object) ['--pico-primary' => '#222222', '--pico-border-radius' => '1rem']],
		]] );
		$page->setRelation( 'ancestors', collect() );

		$this->assertSame( ':root:root{--pico-border-radius:0}'
			. '@media (prefers-color-scheme: light){:root:not([data-theme=dark]){--pico-primary:#111111}}:root[data-theme=light]{--pico-primary:#111111}'
			. '@media (prefers-color-scheme: dark){:root:not([data-theme=light]){--pico-primary:#222222}}:root[data-theme=dark]{--pico-primary:#222222}',
			Theme::style( $page ) );
		$this->assertSame( '#F7F6FB', Theme::vars( $page, 'theme', defaults: true )['--pico-background-color'] );
		$this->assertSame( '#222222', Theme::vars( $page, 'theme-dark', defaults: true )['--pico-primary'] );

		$html = Blade::render( '<x-cms::head :page="$page" />', ['page' => $page] );

		$this->assertStringContainsString( '<meta name="theme-color" media="(prefers-color-scheme: light)" content="#F7F6FB">', $html );
		$this->assertStringContainsString( '<meta name="theme-color" media="(prefers-color-scheme: dark)" content="#08080D">', $html );
	}


	public function testStyleEmpty() : void
	{
		$page = ( new PageView() )->setRelation( 'ancestors', collect() );

		$this->assertSame( '', Theme::style( $page ) );
	}


	public function testToc() : void
	{
		$page = ( new PageView() )->forceFill( ['id' => 'page', 'content' => [
			['id' => 'before', 'type' => 'heading', 'data' => ['level' => 2, 'title' => 'Before']],
			['id' => 'toc', 'type' => 'toc', 'data' => []],
			['id' => 'ref', 'type' => 'reference', 'refid' => 'ELEMENT'],
			['id' => 'sub', 'type' => 'heading', 'data' => ['level' => 3, 'title' => 'Sub']],
		]] );
		$element = ( new Element() )->forceFill( ['id' => 'ELEMENT', 'type' => 'heading', 'data' => (object) ['level' => 2, 'title' => 'Shared']] );
		$page->setRelation( 'elements', collect( ['ELEMENT' => $element] ) );

		$tree = ( new \Aimeos\Cms\Actions\Toc() )( request(), $page, (object) ['id' => 'toc'] );

		$this->assertSame( [['id' => 'ref', 'title' => 'Shared', 'children' => [['id' => 'sub', 'title' => 'Sub', 'children' => []]]]], $tree );
	}


	public function testTocGroup() : void
	{
		$page = ( new PageView() )->forceFill( ['id' => 'page', 'content' => [
			['id' => 'toc', 'type' => 'toc', 'group' => 'main', 'data' => []],
			['id' => 'main', 'type' => 'heading', 'group' => 'main', 'data' => ['level' => 2, 'title' => 'Main']],
			['id' => 'footer', 'type' => 'heading', 'group' => 'footer', 'data' => ['level' => 2, 'title' => 'Footer']],
			['id' => 'none', 'type' => 'heading', 'data' => ['level' => 2, 'title' => 'None']],
			['id' => 'last', 'type' => 'heading', 'group' => 'main', 'data' => ['level' => 3, 'title' => 'Last']],
		]] );
		$page->setRelation( 'elements', collect() );

		$tree = ( new \Aimeos\Cms\Actions\Toc() )( request(), $page, (object) ['id' => 'toc'] );

		$this->assertSame( [['id' => 'main', 'title' => 'Main', 'children' => [['id' => 'last', 'title' => 'Last', 'children' => []]]]], $tree );
	}


	public function testNames()
	{
		$page = new \Aimeos\Cms\Models\PageView();
		$item = (object) ['type' => 'heading'];

		$views = \Aimeos\Cms\Theme::names( $page, $item );

		$this->assertEquals( ['cms::heading'], $views );
	}


	public function testNamesWithTheme()
	{
		$page = new \Aimeos\Cms\Models\PageView();
		$page->theme = 'mytheme';
		$item = (object) ['type' => 'mytheme::card'];

		$views = \Aimeos\Cms\Theme::names( $page, $item );

		$this->assertEquals( ['mytheme::card', 'cms::card'], $views );
	}


	public function testNamesIgnoresPageThemeForNamespacedType()
	{
		$page = new \Aimeos\Cms\Models\PageView();
		$page->theme = 'cms';
		$item = (object) ['type' => 'style::hero'];

		$views = \Aimeos\Cms\Theme::names( $page, $item );

		$this->assertEquals( ['style::hero', 'cms::hero'], $views );
	}


	public function testNamesWithPageThemeOverride()
	{
		$page = new \Aimeos\Cms\Models\PageView();
		$page->theme = 'mytheme';
		$item = (object) ['type' => 'hero'];

		$views = \Aimeos\Cms\Theme::names( $page, $item );

		$this->assertEquals( ['mytheme::hero', 'cms::hero'], $views );
	}


	public function testNamesIncludesMissingPageThemeFallback()
	{
		$page = new \Aimeos\Cms\Models\PageView();
		$page->theme = 'missingtheme';
		$item = (object) ['type' => 'hero'];

		$views = \Aimeos\Cms\Theme::names( $page, $item );

		$this->assertEquals( ['missingtheme::hero', 'cms::hero'], $views );
	}


	public function testNamesNoType()
	{
		$page = new \Aimeos\Cms\Models\PageView();

		$this->assertEquals( [], \Aimeos\Cms\Theme::names( $page, (object) [] ) );
	}
}
