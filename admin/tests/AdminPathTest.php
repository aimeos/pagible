<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;


class AdminPathTest extends AdminTestAbstract
{
    protected function defineEnvironment( $app )
    {
        parent::defineEnvironment( $app );

        $app['config']->set( 'cms.admin.path', '/adm/' );
    }


    public function testPath()
    {
        $this->assertEquals( '/adm', route( 'cms.admin', [], false ) );
        $this->assertEquals( '/adm/pages', route( 'cms.admin', ['path' => 'pages'], false ) );
    }
}
