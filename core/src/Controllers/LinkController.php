<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms\Controllers;

use Aimeos\Cms\Links;
use Aimeos\Cms\Models\Nav;
use Aimeos\Cms\Utils;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;


class LinkController extends Controller
{
    /**
     * Grants access to the page of a signed access link and redirects to the page.
     *
     * The signature is already validated by the route middleware and the variant is only found
     * in the tenant of the link. The link parameters are removed by the redirect, so they
     * don't leak by the browser history or referrers. The grant is stored in a signed cookie,
     * so no session is started.
     */
    public function show( Request $request ) : RedirectResponse
    {
        $expires = $request->integer( 'expires' );
        $issued = $request->integer( 'iat' );

        // expired and revoked links are rejected before the page is looked up
        if( !Links::valid( $expires, $issued ) ) {
            abort( 410 );
        }

        $page = Nav::query()
            ->select( 'id', 'domain', 'path' )
            ->variant( (string) $request->query( 'variant' ), trashed: false )
            ->active()
            ->first() ?? abort( 404 );

        $url = Utils::pageUrl( (string) $page->path, (string) $page->domain ) ?? abort( 404 );

        $cookie = Links::grant( (string) $page->id, $request->boolean( 'sub' ), $expires, $issued );

        return redirect()->to( $url )->withCookie( $cookie )->withHeaders( [
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
        ] );
    }
}
