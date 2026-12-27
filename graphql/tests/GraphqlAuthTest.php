<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Tests;

use Aimeos\Cms\Tenancy;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;


class GraphqlAuthTest extends GraphqlTestAbstract
{
    use CmsWithMigrations;
    use RefreshDatabase;


    protected function setUp(): void
    {
        parent::setUp();
        $this->bootRefreshesSchemaCache();

        RateLimiter::clear( 'cms-login:127.0.0.1|editor@testbench' );

        $this->user = \App\Models\User::create([
            'name' => 'Test',
            'email' => 'editor@testbench',
            'password' => \Illuminate\Support\Facades\Hash::make('secret'),
            'cmsperms' => ['page:view']
        ]);
    }


    public function testLogin()
    {
        $user = \App\Models\User::where('email', 'editor@testbench')->firstOrFail();

        $expected = collect($user->getAttributes())->only(['id', 'email', 'name'])->all();

        $this->expectsDatabaseQueryCount( 1 );

        $response = $this->graphQL( "
            mutation {
                cmsLogin(email: \"editor@testbench\", password: \"secret\") {
                    id
                    email
                    name
                }
            }
        " )->assertJson( [
            'data' => [
                'cmsLogin' => $expected,
            ]
        ] );
    }


    public function testLoginUserData()
    {
        $this->expectsDatabaseQueryCount( 1 );

        $data = $this->graphQL( '
            mutation {
                cmsLogin(email: "editor@testbench", password: "secret") {
                    permission
                    langs
                    settings
                }
            }
        ' )->assertGraphQLErrorFree()->json( 'data.cmsLogin' );

        $this->assertTrue( json_decode( $data['permission'], true )['page:view'] );
        $this->assertNull( $data['langs'] );
        $this->assertNull( $data['settings'] );
    }


    public function testRateLimiters()
    {
        $this->assertNotNull( RateLimiter::limiter( 'cms-graphql' ) );
        $this->assertNotNull( RateLimiter::limiter( 'cms-login' ) );
    }


    public function testLogout()
    {
        $user = \App\Models\User::where('email', 'editor@testbench')->firstOrFail();

        $expected = collect($user->getAttributes())->only(['id', 'email', 'name'])->all();

        $this->expectsDatabaseQueryCount( 0 );

        $response = $this->actingAs( $this->user )->graphQL( "
            mutation {
                cmsLogout {
                    id
                    email
                    name
                }
            }
        " )->assertJson( [
            'data' => [
                'cmsLogout' => $expected,
            ]
        ] );
    }


    public function testMe()
    {
        $user = \App\Models\User::where('email', 'editor@testbench')->firstOrFail();

        $expected = collect($user->getAttributes())->only(['id', 'email', 'name'])->all();

        $this->expectsDatabaseQueryCount( 0 );

        $response = $this->actingAs( $this->user )->graphQL( "{
            me {
                id
                email
                name
            }
        }" )->assertJson( [
            'data' => [
                'me' => $expected,
            ]
        ] );
    }


    public function testMeCmsdata()
    {
        $settings = ['page' => ['filter' => ['view' => 'list']]];

        $this->user->update( ['cmsdata' => json_encode( $settings )] );

        $response = $this->actingAs( $this->user )->graphQL( "{
            me {
                settings
            }
        }" );

        $this->assertEquals( $settings, json_decode( $response->json( 'data.me.settings' ), true ) );
    }


    public function testMeCmsdataNull()
    {
        $this->actingAs( $this->user )->graphQL( "{
            me {
                settings
            }
        }" )->assertJson( [
            'data' => [
                'me' => [
                    'settings' => null,
                ],
            ]
        ] );
    }


    public function testMePermissionsWithoutTenancyConfiguration(): void
    {
        Tenancy::valueUsing( null );
        Tenancy::set( '' );

        $response = $this->actingAs( $this->user )->graphQL( "{
            me {
                permission
            }
        }" );

        $permissions = json_decode( $response->json( 'data.me.permission' ), true );

        $this->assertTrue( $permissions['page:view'] );
    }


    public function testCmsUserFieldsAreOnlyAvailableOnMe()
    {
        $this->actingAs( $this->user )->graphQL( '{
            user(id: "' . $this->user->id . '") {
                permission
            }
        }' )->assertGraphQLErrorMessage( 'Cannot query field "permission" on type "User".' );
    }


    public function testSetUser()
    {
        $settings = ['page' => ['filter' => ['view' => 'list'], 'sort' => ['column' => 'ID', 'order' => 'DESC']]];

        $response = $this->actingAs( $this->user )->graphQL( '
            mutation ($settings: JSON!) {
                setUser(settings: $settings) {
                    id
                }
            }
        ', ['settings' => json_encode( $settings )] );

        $response->assertJsonPath( 'data.setUser.id', (string) $this->user->id );
        $this->assertEquals( $settings, json_decode( $this->user->fresh()->cmsdata, true ) );
    }


    public function testSetUserOverwrite()
    {
        $first = ['page' => ['filter' => ['view' => 'list']]];
        $second = ['file' => ['sort' => ['column' => 'NAME', 'order' => 'ASC']]];

        $this->actingAs( $this->user )->graphQL( '
            mutation ($settings: JSON!) {
                setUser(settings: $settings) {
                    id
                }
            }
        ', ['settings' => json_encode( $first )] )
            ->assertJsonPath( 'data.setUser.id', (string) $this->user->id );

        $this->actingAs( $this->user )->graphQL( '
            mutation ($settings: JSON!) {
                setUser(settings: $settings) {
                    id
                }
            }
        ', ['settings' => json_encode( $second )] )
            ->assertJsonPath( 'data.setUser.id', (string) $this->user->id );

        $this->assertEquals( $second, json_decode( $this->user->fresh()->cmsdata, true ) );
    }


    public function testSetUserGuest()
    {
        $this->graphQL( '
            mutation ($settings: JSON!) {
                setUser(settings: $settings) {
                    id
                }
            }
        ', ['settings' => json_encode( ['page' => []] )] )->assertGraphQLErrorMessage( 'Unauthenticated.' );
    }


    public function testSetUserTooLarge()
    {
        $settings = ['data' => str_repeat( 'x', 65536 )];

        $this->actingAs( $this->user )->graphQL( '
            mutation ($settings: JSON!) {
                setUser(settings: $settings) {
                    id
                }
            }
        ', ['settings' => json_encode( $settings )] )->assertGraphQLErrorMessage( 'User data too large (64 KB), maximum is 64 KB' );
    }


    public function testLoginThrottle()
    {
        for( $i = 0; $i < 3; $i++ )
        {
            $this->graphQL( '
                mutation {
                    cmsLogin(email: "editor@testbench", password: "wrong") {
                        id
                    }
                }
            ' )->assertGraphQLErrorMessage( 'Invalid credentials' );
        }

        $this->graphQL( '
            mutation {
                cmsLogin(email: "editor@testbench", password: "secret") {
                    id
                }
            }
        ' )->assertGraphQLErrorMessage( 'Too many login attempts' );
    }


    public function testLoginThrottleClear()
    {
        $this->graphQL( '
            mutation {
                cmsLogin(email: "editor@testbench", password: "wrong") {
                    id email
                }
            }
        ' )->assertGraphQLErrorMessage( 'Invalid credentials' );

        $this->graphQL( '
            mutation {
                cmsLogin(email: "editor@testbench", password: "secret") {
                    id email
                }
            }
        ' )->assertJsonPath( 'data.cmsLogin.email', 'editor@testbench' );

        // After successful login, limiter is cleared — can fail again without being throttled
        $this->graphQL( '
            mutation {
                cmsLogin(email: "editor@testbench", password: "wrong") {
                    id email
                }
            }
        ' )->assertGraphQLErrorMessage( 'Invalid credentials' );
    }
}
