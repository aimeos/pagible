<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Http\Middleware;

use Closure;
use Aimeos\Cms\FileResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;


/**
 * Delivers private files of restricted pages before the session is started.
 *
 * The signed URL proves that the file belongs to the page and the cookie set by the page response
 * proves that the visitor has access to the page, so neither the page access nor the user must be
 * checked again. The cookie only grants the pages of the current tenant, so the URLs are bound to
 * it without a tenant parameter. The signed revision of the files must match the one in the cookie,
 * so files removed from the page are no longer delivered to visitors who have viewed the page since.
 * Other requests are authorized by the asset controller.
 *
 * The delivered files are rate limited by IP here, because the middleware priority would start
 * the session before a "throttle" route middleware. They don't require database queries, so the
 * limit is higher than the one of the asset route.
 */
class ServeSignedAsset
{
    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure $next
     * @return mixed
     */
    public function handle( Request $request, Closure $next )
    {
        if( ( $expires = FileResponse::accepts( $request ) ) === null ) {
            return $next( $request );
        }

        return app( ThrottleRequests::class )->handle( $request,
            fn( Request $request ) => FileResponse::signed( $request, $expires ),
            'cms-asset-signed'
        );
    }
}
