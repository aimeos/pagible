<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;


class TranslationsTest extends ThemeTestAbstract
{
    use ChecksTranslations;


    public function testTranslations() : void
    {
        $dir = dirname( __DIR__ );

        $shared = $this->sharedKeys( dirname( $dir ) . '/core/lang' );

        $this->assertTranslations( $dir . '/lang', [$dir . '/views', $dir . '/src'], $shared );
    }
}
