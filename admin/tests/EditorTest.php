<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;


class EditorTest extends AdminTestAbstract
{
    public function testViewRegistered()
    {
        $this->assertTrue( view()->exists( 'cms::editor' ) );
    }


    public function testVersionedFiles()
    {
        $dir = public_path( 'vendor/cms/admin' );
        $created = !is_dir( $dir ) && mkdir( $dir, 0777, true );
        $existing = file_exists( $dir . '/editor.js' );

        if( !$existing ) {
            file_put_contents( $dir . '/editor.js', '' );
        }

        try
        {
            $html = view( 'cms::editor' )->render();

            $this->assertStringContainsString( 'editor.js?v=' . filemtime( $dir . '/editor.js' ), $html );
            $this->assertMatchesRegularExpression( '#editor\.css(\?v=\d+)?"#', $html );
        }
        finally
        {
            !$existing && unlink( $dir . '/editor.js' );
            $created && rmdir( $dir );
        }
    }
}
