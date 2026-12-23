<?php

/**
 * @license MIT, https://opensource.org/license/mit
 */


namespace Aimeos\Cms\Actions;

use Aimeos\Cms\Models\File;
use Aimeos\Cms\Models\PageAccess;
use Aimeos\Cms\Models\PageView;
use Aimeos\Cms\Models\Version;
use Aimeos\Cms\Tenancy;
use Illuminate\Http\Request;


class Blog
{
    protected string $type = 'blog';
    protected string $element = 'article';


    /**
     * Returns the blog articles
     *
     * @param \Illuminate\Http\Request $request
     * @param \Aimeos\Cms\Models\PageView $page
     * @param object $item
     * @return \Illuminate\Pagination\LengthAwarePaginator<int, \Aimeos\Cms\Models\PageView>
     */
    public function __invoke( Request $request, PageView $page, object $item ): \Illuminate\Pagination\LengthAwarePaginator
    {
        // newest first by default, sorting by the creation date of the variants uses their index
        $sort = $item->data->order ?? '-created_at';
        $order = $sort[0] === '-' ? substr( $sort, 1 ) : $sort;
        $dir = $sort[0] === '-' ? 'desc' : 'asc';

        $user = $request->user();
        $editor = \Aimeos\Cms\Permission::previews( $user );

        $with = $editor ? ['latest' => fn( $q ) => $q->select( Version::AUX_COLUMNS )] : [];

        $attr = ['id', 'lang', 'path', 'name', 'title', 'to', 'domain', 'content', 'created_at', 'latest_id'];

        // list the articles in the language of the current page, see "cms.locales-mode"
        $page->localize( $builder = PageView::query() );
        $builder->active()->access( $user );

        if( $pid = $item->data->{'parent-page'}->value ?? null ) {
            $builder->where( 'parent_id', $pid );
        } else {
            $builder->where( 'domain', (string) $page->domain );
        }

        $editor ? $builder->whereLatest( ['type' => $this->type] ) : $builder->where( 'type', $this->type );

        $builder->with( $with )->orderBy( $order, $dir );

        $pages = $builder->paginate( $item->data->limit ?? 10, $attr, 'p' );
        $request->attributes->set( 'cms.pagination', $pages->currentPage() );

        // The list shows the first element's image per page, taken from the draft content
        // for editors and the published content otherwise. The file IDs come from that element's
        // "files" list (populated for every writer in Validation), and only those files are loaded
        // in one query, so a blog page with many images doesn't pull its whole file set.
        $fileIds = function( $page ) use ( $editor ) {
            $latest = $editor ? $page->getRelation( 'latest' ) : null;
            $content = $latest instanceof Version ? ( $latest->aux->content ?? $page->content ) : $page->content;
            $article = collect( (array) $content )->first( fn( $el ) => ( $el->type ?? null ) === $this->element );
            return $article ? (array) ( $article->files ?? [] ) : [];
        };

        $ids = $pages->getCollection()->flatMap( $fileIds )->filter()->unique()->values()->all();

        $files = $ids
            ? File::whereIn( 'cms_files.id', $ids )->get( ['cms_files.id', 'cms_files.tenant_id', 'disk', 'name', 'mime', 'path', 'previews', 'description', 'focus'] )->keyBy( 'id' )
            : collect();

        // private files in public pages are only for logged in users, restricted pages are only listed for visitors with access
        $restricted = $files->contains( 'disk', 'private' ) && !Tenancy::allows( $user, Tenancy::value() )
            ? PageAccess::whereIn( 'page_id', $pages->getCollection()->modelKeys() )->pluck( 'page_id' )
            : null;

        $pages->getCollection()->each( function( $page ) use ( $files, $fileIds, $editor, $restricted ) {
            $used = collect( $fileIds( $page ) )->mapWithKeys( fn( $id ) => [$id => $files->get( $id )] )
                ->filter( fn( $file ) => $file && ( !$restricted || $file->disk !== 'private' || $restricted->contains( $page->getKey() ) ) );

            $page->setRelation( 'files', $used );
            $latest = $editor ? $page->getRelation( 'latest' ) : null;
            $latest instanceof Version ? $latest->setRelation( 'files', $used ) : null;
        } );

        return $pages;
    }
}
