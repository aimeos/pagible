<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests\WordPress;

use Aimeos\Cms\Import\WordPress;
use Tests\ImportTestAbstract;


/**
 * Tests for the WordPress media handling.
 */
class MediaTest extends ImportTestAbstract
{
    public function testWpMediaFindsFirstAttachmentInUrl(): void
    {
        $create = fn( string $mime, string $name, string $path, bool $download ) => "{$name}|{$path}";
        $attachment = fn( string $name, string $title ) => ['guid' => "https://wp.org/wp-content/uploads/{$name}", 'title' => $title, 'mime' => 'image/png'];
        $attachments = [1 => $attachment( 'b.png', 'B' ), 2 => $attachment( 'ab.png', 'AB' ), 3 => $attachment( '2024', 'Year' )];
        $fetch = fn( array $ids ) => array_intersect_key( $attachments, array_flip( $ids ) );
        $media = new WordPress\Media( [], $create, ['b.png' => 1, 'ab.png' => 2, '2024' => 3], $fetch );

        // the basenames must start after a slash and the longest one in the URL is used
        $this->assertSame( 'AB|https://wp.org/wp-content/uploads/ab.png', $media->image( '<img src="https://x.org/ab.png">' ) );
        $this->assertSame( 'B|https://wp.org/wp-content/uploads/b.png', $media->image( '<img src="https://x.org/b.png?w=300">' ) );
        $this->assertSame( 'AB|https://wp.org/wp-content/uploads/ab.png', $media->image( '<img src="https://cdn.x.org/b.png/ab.png">' ) );
        $this->assertSame( 'Year|https://wp.org/wp-content/uploads/2024', $media->image( '<img src="https://x.org/2024/c.png">' ) );
        $this->assertSame( 'cab.png|https://x.org/cab.png', $media->image( '<img src="https://x.org/cab.png">' ) );
        $this->assertSame( 'c-300x200.png|https://x.org/c-300x200.png', $media->image( '<img src="https://x.org/c-300x200.png">' ) );

        $media = new WordPress\Media( [], $create, ['ab.png' => 2, 'b.png' => 1], $fetch );
        $this->assertSame( 'AB|https://wp.org/wp-content/uploads/ab.png', $media->image( '<img src="https://x.org/ab.png">' ) );
        $this->assertSame( 'B|https://wp.org/wp-content/uploads/b.png', $media->image( '<img src="https://x.org/b.png">' ) );

        // attachments which weren't prefetched are fetched once, also if they don't exist any more
        $fetched = [];
        $media = new WordPress\Media( [], $create, ['b.png' => 1, 'gone.png' => 4], function( array $ids ) use ( $fetch, &$fetched ) {
            $fetched[] = $ids;
            return $fetch( $ids );
        } );
        $media->prefetch( [5 => 2], ['<img src="https://x.org/b.png">'] );

        $this->assertSame( 'B|https://wp.org/wp-content/uploads/b.png', $media->image( '<img src="https://x.org/b.png">' ) );
        $this->assertSame( 'AB|https://wp.org/wp-content/uploads/ab.png', $media->featured( 5 ) );
        $this->assertSame( 'gone.png|https://x.org/gone.png', $media->image( '<img src="https://x.org/gone.png">' ) );
        $this->assertSame( 'gone.png|https://x.org/gone.png', $media->image( '<img src="https://x.org/gone.png">' ) );
        $this->assertSame( [[2, 1], [4]], $fetched );
    }



    public function testWpMediaFindsOriginalOfResizedCopy(): void
    {
        $attachments = [1 => ['guid' => 'https://wp.org/wp-content/uploads/photo.jpg', 'title' => 'Photo', 'mime' => 'image/jpeg'],
            2 => ['guid' => 'https://wp.org/wp-content/uploads/200.jpg', 'title' => '200', 'mime' => 'image/jpeg']];
        $media = new WordPress\Media( [], fn( string $mime, string $name, string $path ) => "{$name}|{$path}", ['200.jpg' => 2, 'photo.jpg' => 1],
            fn( array $ids ) => array_intersect_key( $attachments, array_flip( $ids ) ) );

        // basenames ending the name of the resized copy don't prevent finding the original image
        $this->assertSame( 'Photo|https://wp.org/wp-content/uploads/photo.jpg', $media->image( '<img src="https://wp.org/wp-content/uploads/photo-300x200.jpg">' ) );
        $this->assertSame( '200|https://wp.org/wp-content/uploads/200.jpg', $media->image( '<img src="https://wp.org/wp-content/uploads/200.jpg">' ) );
    }



    public function testWpMediaReturnsPathsOfPrefetchedFiles(): void
    {
        $attachments = [1 => ['guid' => 'https://wp.org/wp-content/uploads/b.png', 'title' => 'B', 'mime' => 'image/png']];
        $basenames = ( function() {
            yield 'b.png' => 3;
            yield 'c.png' => 2;
            yield 'b.png' => 1;
        } )();
        $media = new WordPress\Media( ['https://cdn.org'], fn( string $mime, string $name, string $path ) => "{$name}|{$path}", $basenames, fn( array $ids ) => array_intersect_key( $attachments, array_flip( $ids ) ) );

        $media->prefetch( [5 => 1, 6 => 9], ['<img src="https://wp.org/wp-content/uploads/x.png"><img src="https://x.org/y.png">', '<img src="https://x.org/y.png">'] );

        // the attachments and the images without attachment are rewritten like by url()
        $this->assertSame( ['https://cdn.org/x.png', 'https://x.org/y.png', 'https://cdn.org/b.png'], $media->paths() );

        // later attachments with the same basename replace the ID but keep the position of the first one
        $this->assertSame( 'B|https://cdn.org/b.png', $media->image( '<img src="https://x.org/c.png/b.png">' ) );
        $this->assertSame( [], $media->prefetch( [] )->paths() );
    }



    public function testWpMediaKeepsFetchedMimeTypesWhenCacheIsFull(): void
    {
        $media = new class( [], fn() => null ) extends WordPress\Media {
            protected const CACHE_SIZE = 4;

            /** @return array<int, string> */
            public function cached(): array
            {
                return array_keys( $this->mimes );
            }
        };

        foreach( ['a', 'b', 'c', 'd'] as $id ) {
            $media->remember( $id, 'image/png' );
        }

        // the MIME types of the files of the post are kept instead of the ones remembered before
        $this->assertNull( $media->preview( ['x', 'y'] ) );
        $this->assertSame( ['x', 'y'], $media->cached() );
    }


    public function testWpMediaRemembersAttachmentsOfImageUrls(): void
    {
        $media = new class( [], fn() => null, ['b.png' => 1] ) extends WordPress\Media {
            protected const CACHE_SIZE = 4;

            /** @return array<string, int|string|null> */
            public function found(): array
            {
                return $this->found;
            }

            public function lookup( string $src ): int|string|null
            {
                // without the basenames, only remembered attachments are found
                $this->basenames = [];
                return $this->find( $src );
            }
        };
        $img = fn( string $name ) => '<img src="https://x.org/' . $name . '">';

        // the attachments of the image URLs of the current posts are remembered up to the cache size
        $media->prefetch( [], [$img( 'a.png' ) . $img( 'c.png' ), $img( 'd.png' ), $img( 'b.png' ) . $img( 'e.png' )] );
        $this->assertSame( ['https://x.org/b.png' => 1, 'https://x.org/e.png' => null], $media->found() );

        $media->prefetch( [], [$img( 'b.png' ) . $img( 'c.png' )] );
        $this->assertSame( ['https://x.org/b.png' => 1, 'https://x.org/c.png' => null], $media->found() );
        $this->assertSame( 1, $media->lookup( 'https://x.org/b.png' ) );
    }



    public function testWpMediaRewritesAndCreatesFiles(): void
    {
        $calls = [];
        $create = function( string $mime, string $name, string $path, bool $download ) use ( &$calls ) {
            $calls[] = [$mime, $name, $path, $download];
            return 'file-' . count( $calls );
        };
        $bases = [' https://cdn.org/media/ ', '', 'https://cdn.org/media', 'http://other.org:8080/up', 1];
        $media = new WordPress\Media( $bases, $create );

        $this->assertSame( 'https://cdn.org/media/2020/a.jpg', $media->rewrite( 'https://wp.org/wp-content/uploads/2020/a.jpg' ) );
        $this->assertSame( 'https://wp.org/x.jpg', $media->rewrite( 'https://wp.org/x.jpg' ) );
        // the URLs are already decoded, so literal texts like "&amp;" aren't decoded twice whether they are rewritten or not
        $this->assertSame( 'https://cdn.org/media/2020/a&b.jpg', $media->rewrite( 'https://wp.org/wp-content/uploads/2020/a&b.jpg' ) );
        $this->assertSame( 'https://cdn.org/media/2020/a&amp;b.jpg', $media->rewrite( 'https://wp.org/wp-content/uploads/2020/a&amp;b.jpg' ) );
        $this->assertSame( 'https://wp.org/x.jpg?a=1&amp;b=2', $media->rewrite( 'https://wp.org/x.jpg?a=1&amp;b=2' ) );
        $this->assertSame( 'https://wp.org/x.jpg?a=1&amp;b=2', ( new WordPress\Media( [], $create ) )->rewrite( 'https://wp.org/x.jpg?a=1&amp;b=2' ) );

        $this->assertTrue( $media->managed( 'https://wp.org/wp-content/uploads/a.png' ) );
        $this->assertTrue( $media->managed( 'https://CDN.org:443/media/a.png' ) );
        $this->assertTrue( $media->managed( 'http://other.org:8080/up' ) );
        $this->assertFalse( $media->managed( 'https://cdn.org/mediax/a.png' ) );
        $this->assertFalse( $media->managed( 'http://other.org/up/a.png' ) );
        // HTTP and HTTPS URLs are at the same host, the default port of each scheme is the same as no port
        $this->assertTrue( $media->managed( 'http://cdn.org/media/a.png' ) );
        $this->assertTrue( $media->managed( 'http://cdn.org:80/media/a.png' ) );
        $this->assertTrue( $media->managed( 'https://other.org:8080/up/a.png' ) );
        $this->assertFalse( $media->managed( 'http://cdn.org:443/media/a.png' ) );

        $this->assertSame( 'file-1', $media->url( 'https://wp.org/wp-content/uploads/a.png' ) );
        $this->assertSame( 'file-2', $media->url( 'https://x.org/b.jpg', 'Name', 'image/webp' ) );
        $this->assertSame( 'file-3', $media->image( '<img src="https://x.org/c.gif" alt="Alt">' ) );
        $this->assertNull( $media->image( '<p>text</p>' ) );
        $this->assertNull( $media->featured( 5 ) );

        $this->assertSame( [
            ['image/png', 'a.png', 'https://cdn.org/media/a.png', true],
            ['image/webp', 'Name', 'https://x.org/b.jpg', false],
            ['image/gif', 'Alt', 'https://x.org/c.gif', false],
        ], $calls );

        $attachments = [7 => ['guid' => 'https://wp.org/wp-content/uploads/d.png', 'title' => 'D', 'mime' => 'image/webp']];
        $media = new WordPress\Media( $bases, $create, ['d.png' => 7], fn( array $ids ) => array_intersect_key( $attachments, array_flip( $ids ) ) );
        $media->prefetch( [5 => 7, 6 => 0, 8 => 9] );

        $this->assertSame( 'file-4', $media->featured( 5 ) );
        $this->assertNull( $media->featured( 6 ) );
        $this->assertNull( $media->featured( 8 ) );
        $this->assertSame( 'file-5', $media->image( '<img src="https://x.org/wp-content/uploads/d.png">' ) );
        $this->assertSame( 'file-6', $media->image( '<img src="https://x.org/d.png" alt="Own">' ) );

        $this->assertSame( [
            ['image/webp', 'D', 'https://cdn.org/media/d.png', true],
            ['image/webp', 'D', 'https://cdn.org/media/d.png', true],
            ['image/webp', 'Own', 'https://cdn.org/media/d.png', true],
        ], array_slice( $calls, 3 ) );
    }


    public function testWpMediaDoesntDecodeSourceUrlsTwice(): void
    {
        $media = new WordPress\Media( ['https://cdn.org/media'], fn( string $mime, string $name, string $path, bool $download ) => "{$path}|" . (int) $download );

        // the decoded URL of '<img src="https://wp.org/wp-content/uploads/a&amp;amp;b.jpg">' is the name of the file
        $this->assertSame( 'https://cdn.org/media/a&amp;b.jpg|1', $media->url( 'https://wp.org/wp-content/uploads/a&amp;b.jpg' ) );
        $this->assertSame( 'https://cdn.org/media/a&amp;b.jpg|1', $media->image( '<img src="https://wp.org/wp-content/uploads/a&amp;amp;b.jpg">' ) );
        $this->assertSame( 'https://wp.org/x/&lt;b.jpg|0', $media->url( 'https://wp.org/x/&lt;b.jpg' ) );

        $media->prefetch( [], [5 => '<img src="https://wp.org/wp-content/uploads/c&amp;amp;d.jpg">'] );
        $this->assertSame( ['https://cdn.org/media/c&amp;d.jpg'], $media->paths() );

        // the file name of the attachment in the class of the image must be the decoded one of the source
        $attachments = [3 => ['guid' => 'https://wp.org/wp-content/uploads/a&b.jpg', 'title' => 'Other', 'mime' => 'image/jpeg']];
        $media = new WordPress\Media( ['https://cdn.org/media'], fn( string $mime, string $name, string $path, bool $download ) => "{$path}|" . (int) $download, [],
            fn( array $ids ) => array_intersect_key( $attachments, array_flip( $ids ) ) );
        $this->assertSame( 'https://cdn.org/media/a&amp;b.jpg|1', $media->image( '<img class="wp-image-3" src="https://wp.org/wp-content/uploads/a&amp;amp;b.jpg">' ) );
    }


    public function testWpMediaPrefetchesBackgroundImagesOfCovers(): void
    {
        $media = new WordPress\Media( ['https://cdn.org'], fn() => null );

        // the URLs in the style attributes are encoded for the attribute and quoted by encoded, plain or no quotes
        $media->prefetch( [], [5 => '<div class="wp-block-cover" style="background-image:url(https://wp.org/wp-content/uploads/a.jpg)"></div>'
            . '<div style="color:red;background: url(&quot;https://wp.org/wp-content/uploads/b&amp;c.jpg&quot;) center"></div>'
            . "<div style='background-image:url(\"https://x.org/d.jpg\")'></div><div style=\"--background:url(https://x.org/e.jpg)\"></div>"] );
        $this->assertSame( ['https://cdn.org/a.jpg', 'https://cdn.org/b&c.jpg', 'https://x.org/d.jpg'], $media->paths() );
    }


    public function testWpMediaKeepsUploadsOfOtherSites(): void
    {
        $media = ( new WordPress\Media( ['https://cdn.org/media'], fn( string $mime, string $name, string $path, bool $download ) => "{$path}|" . (int) $download ) )
            ->uploads( 'https://static.wp.org/files' )->sites( ['https://wp.org/', ' http://www.wp.org ', 1] );

        // only the uploads at the hosts of the site, the uploads and the media base URLs are WordPress-managed uploads
        foreach( ['https://wp.org', 'http://www.wp.org', 'https://static.wp.org', 'https://cdn.org', '//wp.org', ''] as $host )
        {
            $this->assertTrue( $media->managed( $host . '/wp-content/uploads/2020/a.jpg' ), $host );
            $this->assertSame( 'https://cdn.org/media/2020/a.jpg', $media->rewrite( $host . '/wp-content/uploads/2020/a.jpg' ), $host );
        }

        // images hotlinked from other WordPress sites are kept
        $this->assertFalse( $media->managed( 'https://other.blog/wp-content/uploads/2020/a.jpg' ) );
        $this->assertFalse( $media->managed( 'https://wp.org:8443/wp-content/uploads/2020/a.jpg' ) );
        $this->assertSame( 'https://other.blog/wp-content/uploads/2020/a.jpg', $media->rewrite( 'https://other.blog/wp-content/uploads/2020/a.jpg' ) );
        // the uploads at other locations are rewritten too
        $this->assertSame( 'https://cdn.org/media/2020/a.jpg', $media->rewrite( 'https://static.wp.org/files/2020/a.jpg' ) );
        $this->assertSame( 'https://other.blog/wp-content/uploads/a.jpg|0', $media->url( 'https://other.blog/wp-content/uploads/a.jpg' ) );
        $this->assertSame( 'https://cdn.org/media/a.jpg|1', $media->url( 'https://WP.org/wp-content/uploads/a.jpg' ) );

        // without the URLs of the site, the uploads at all hosts belong to the site
        $media = new WordPress\Media( ['https://cdn.org/media'], fn() => null );
        $this->assertTrue( $media->managed( 'https://other.blog/wp-content/uploads/2020/a.jpg' ) );
    }


    public function testWpMediaManagesUploadsWithAndWithoutWww(): void
    {
        $warnings = [];
        $media = ( new WordPress\Media( [], fn( string $mime, string $name, string $path, bool $download ) => "{$path}|" . (int) $download,
            [], null, function( string $msg ) use ( &$warnings ) { $warnings[] = $msg; } ) )->sites( ['https://example.com'] );

        // hosts with and without "www." are the same site
        $this->assertTrue( $media->managed( 'https://www.example.com/wp-content/uploads/2020/a.jpg' ) );
        $this->assertTrue( $media->managed( 'https://WWW.Example.com/wp-content/uploads/2020/a.jpg' ) );
        $this->assertSame( 'https://www.example.com/wp-content/uploads/a.jpg|1', $media->url( 'https://www.example.com/wp-content/uploads/a.jpg' ) );
        $this->assertSame( [], $warnings );

        // uploads at other hosts are hotlinked and reported once per host
        $this->assertFalse( $media->managed( 'https://cdn.example.net/wp-content/uploads/2020/a.jpg' ) );
        $this->assertFalse( $media->managed( 'https://cdn.example.net/wp-content/uploads/2020/b.jpg' ) );
        $this->assertFalse( $media->managed( 'https://other.blog/wp-content/uploads/a.jpg' ) );
        $this->assertFalse( $media->managed( 'https://other.blog/images/a.jpg' ) );
        $this->assertCount( 2, $warnings );
        $this->assertStringContainsString( 'cdn.example.net/wp-content/uploads', $warnings[0] );
        $this->assertStringContainsString( '--media-url', $warnings[0] );
        $this->assertStringContainsString( 'other.blog/wp-content/uploads', $warnings[1] );

        $media = ( new WordPress\Media( [], fn() => null ) )->sites( ['https://www.example.com'] );
        $this->assertTrue( $media->managed( 'https://example.com/wp-content/uploads/2020/a.jpg' ) );
    }
}
