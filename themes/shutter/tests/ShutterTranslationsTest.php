<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;


class ShutterTranslationsTest extends ThemeTestAbstract
{
    use ChecksTranslations;


    public function testTranslations() : void
    {
        $dir = dirname( __DIR__ );
        $shared = $this->sharedKeys( dirname( $dir, 2 ) . '/theme/lang', dirname( $dir, 2 ) . '/core/lang' );

        $this->assertTranslations( $dir . '/lang', [$dir . '/views', $dir . '/src'], $shared );
    }
}
