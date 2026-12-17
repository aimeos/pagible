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
     * don't leak by the browser history or referrers.
     */
    public function show( Request $request ) : RedirectResponse
    {
        $page = Nav::query()
            ->select( 'id', 'domain', 'path' )
            ->variant( (string) $request->query( 'variant' ) )
            ->whereNull( 'variant_deleted_at' ) // the variant lookup includes trashed variants
            ->active()
            ->first() ?? abort( 404 );

        $url = Utils::pageUrl( (string) $page->path, (string) $page->domain ) ?? abort( 404 );

        if( !Links::grant( (string) $page->id, $request->boolean( 'sub' ),
            $request->integer( 'expires' ), $request->integer( 'iat' ) )
        ) {
            abort( 410 );
        }

        // the grant elevates the session like a login, so a planted session ID must not keep it
        $request->session()->regenerate();

        return redirect()->to( $url )->withHeaders( [
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
        ] );
    }
}
