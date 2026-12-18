<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Orchestra\Testbench\Attributes\DefineEnvironment;


class AdminPathTest extends AdminTestAbstract
{
    protected function definePath( $app )
    {
        $app['config']->set( 'cms.admin.path', '/adm/' );
    }


    protected function defineEmptyPath( $app )
    {
        $app['config']->set( 'cms.admin.path', '/' );
    }


    #[DefineEnvironment( 'definePath' )]
    public function testPath()
    {
        $this->assertEquals( '/adm', route( 'cms.admin', [], false ) );
        $this->assertEquals( '/adm/pages', route( 'cms.admin', ['path' => 'pages'], false ) );
    }


    #[DefineEnvironment( 'defineEmptyPath' )]
    public function testEmptyPath()
    {
        $this->assertEquals( '/cmsadmin', route( 'cms.admin', [], false ) );
    }
}
