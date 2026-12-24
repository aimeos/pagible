<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Vite;


class ViteTest extends AdminTestAbstract
{
    private string $dir;


    protected function setUp() : void
    {
        parent::setUp();

        // unique path per test because manifests are memoized per path
        $this->dir = 'vitetest-' . bin2hex( random_bytes( 4 ) );
        mkdir( public_path( $this->dir . '/.vite' ), 0777, true );
    }


    protected function tearDown() : void
    {
        @unlink( public_path( $this->dir . '/.vite/manifest.json' ) );
        @rmdir( public_path( $this->dir . '/.vite' ) );
        @rmdir( public_path( $this->dir ) );

        parent::tearDown();
    }


    public function testImports()
    {
        $path = $this->manifest( [
            'js/shims/vue.js' => ['file' => 'assets/vue-a.js'],
            'js/shims/vue-router.js' => ['file' => 'assets/router-b.js'],
            'js/shims/vuetify.js' => ['file' => 'assets/vuetify-c.js'],
            'js/shims/graphql-tag.js' => ['file' => 'assets/gql-d.js'],
            'js/shims/vue-draggable-plus.js' => ['file' => 'assets/draggable-e.js'],
        ] );

        $this->assertEquals( [
            'vue' => asset( $this->dir . '/assets/vue-a.js' ),
            'vue-router' => asset( $this->dir . '/assets/router-b.js' ),
            'vuetify' => asset( $this->dir . '/assets/vuetify-c.js' ),
            'graphql-tag' => asset( $this->dir . '/assets/gql-d.js' ),
            'vue-draggable-plus' => asset( $this->dir . '/assets/draggable-e.js' ),
        ], Vite::imports( $path ) );
    }


    public function testImportsIncomplete()
    {
        $path = $this->manifest( ['js/shims/vue.js' => ['file' => 'assets/vue-a.js']] );

        $this->assertEquals( [], Vite::imports( $path ) );
    }


    public function testManifest()
    {
        $path = $this->manifest( ['index.html' => ['file' => 'assets/index.js']] );

        $this->assertEquals( ['index.html' => ['file' => 'assets/index.js']], Vite::manifest( $path ) );

        // memoized for the process lifetime
        unlink( public_path( $path ) );
        $this->assertEquals( ['index.html' => ['file' => 'assets/index.js']], Vite::manifest( $path ) );
    }


    public function testManifestMissing()
    {
        $this->assertEquals( [], Vite::manifest( $this->dir . '/.vite/manifest.json' ) );
    }


    public function testStyles()
    {
        $path = $this->manifest( [
            'index.html' => ['file' => 'assets/index.js', 'imports' => ['_a.js', '_b.js'], 'css' => ['assets/index.css']],
            '_a.js' => ['file' => 'assets/a.js', 'imports' => ['_b.js'], 'css' => ['assets/a.css']],
            '_b.js' => ['file' => 'assets/b.js', 'imports' => ['_a.js'], 'css' => ['assets/b.css', 'assets/index.css']],
            'lazy.js' => ['file' => 'assets/lazy.js', 'css' => ['assets/lazy.css']],
        ] );

        $this->assertEquals( ['assets/b.css', 'assets/index.css', 'assets/a.css'], Vite::styles( $path ) );
        $this->assertEquals( ['assets/lazy.css'], Vite::styles( $path, 'lazy.js' ) );
        $this->assertEquals( [], Vite::styles( $path, 'missing.js' ) );
        $this->assertEquals( 0, Vite::total( $path, 'missing.js' ) );
    }


    /**
     * @param array<string, mixed> $manifest
     */
    protected function manifest( array $manifest ) : string
    {
        $path = $this->dir . '/.vite/manifest.json';
        file_put_contents( public_path( $path ), json_encode( $manifest ) );

        return $path;
    }
}
