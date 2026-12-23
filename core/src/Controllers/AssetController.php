<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */

namespace Aimeos\Cms\Controllers;

use Aimeos\Cms\FileResponse;
use Aimeos\Cms\Links;
use Aimeos\Cms\Models\PageAccess;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Permission;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Aimeos\Cms\DB;
use Symfony\Component\HttpFoundation\Response;


class AssetController extends Controller
{
    /**
     * Delivers a private File after checking access to the page using it.
     *
     * Files of pages the visitor has just viewed are already delivered by the ServeSignedAsset middleware.
     */
    public function show( Request $request, string $page, string $file,
        int|string|null $variant = null ) : Response
    {
        $user = $request->user();
        $editor = Permission::can( 'page:view', $user ) && Permission::can( 'file:view', $user );
        $query = PageView::select( 'id', 'tenant_id' );

        // the status of the variants referencing the file is checked in attached()
        if( !$editor ) {
            $query->withAccess( $user );
        }

        $owner = $query->findOrFail( $page );

        if( !$editor )
        {
            PageAccess::check( $owner, $user );

            // private files in public pages are only for logged in users
            if( !FileResponse::allowed( $owner, $user ) ) {
                abort( 404 );
            }
        }

        if( !$this->attached( $owner, $file, $editor ) ) {
            abort( 404 );
        }

        // browsers of visitors with access links must not keep the files longer than the links are valid
        $expires = $user ? null : Links::expiry();

        return FileResponse::make( $file, $variant, $editor, $expires, $request->query->has( 'v' ) );
    }


    /**
     * Checks the published references of the page variants and their current drafts for editors.
     *
     * Visitors only get files of variants which are enabled and not in the trash.
     */
    protected function attached( PageView $page, string $file, bool $editor ) : bool
    {
        $db = DB::connection();

        $variants = $db->table( 'cms_page_variants' )->select( 'id' )
            ->where( 'page_id', $page->id )->where( 'tenant_id', $page->tenant_id )
            ->when( !$editor, fn( $q ) => $q->whereNull( 'deleted_at' )->whereIn( 'status', [1, 2] ) );

        $refs = $db->table( 'cms_page_file' )->select( 'file_id' )
            ->whereIn( 'variant_id', $variants )->where( 'file_id', $file );
        $elements = $db->table( 'cms_element_file as ef' )->select( 'ef.file_id' )
            ->join( 'cms_page_element as pe', 'pe.element_id', '=', 'ef.element_id' )
            ->whereIn( 'pe.variant_id', $variants )->where( 'ef.file_id', $file );

        $refs->unionAll( $elements );

        if( $editor )
        {
            $latest = ( clone $variants )->select( 'latest_id' )->whereNotNull( 'latest_id' );

            $direct = $db->table( 'cms_version_file' )->select( 'file_id' )
                ->whereIn( 'version_id', $latest )->where( 'file_id', $file );
            $elements = $db->table( 'cms_version_element as ve' )->select( 'ef.file_id' )
                ->join( 'cms_element_file as ef', 'ef.element_id', '=', 've.element_id' )
                ->whereIn( 've.version_id', $latest )->where( 'ef.file_id', $file );
            $versions = $db->table( 'cms_version_element as ve' )->select( 'vf.file_id' )
                ->join( 'cms_elements as e', 'e.id', '=', 've.element_id' )
                ->join( 'cms_version_file as vf', 'vf.version_id', '=', 'e.latest_id' )
                ->whereIn( 've.version_id', $latest )
                ->where( 'e.tenant_id', $page->tenant_id )
                ->where( 'vf.file_id', $file );

            $refs->unionAll( $direct )->unionAll( $elements )->unionAll( $versions );
        }

        return $db->query()->fromSub( $refs, 'refs' )->exists();
    }
}
