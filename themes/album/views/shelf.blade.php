@pushOnce('head')
<link href="{{ cmstheme($page, 'shelf.css') }}" rel="stylesheet">
@endPushOnce

@if(($data->title ?? null) || ($data->text ?? null))
	<div class="shelf-head">
		@if($data->title ?? null)
			<h2>@text($data->title)</h2>
		@endif

		@if($data->text ?? null)
			<div class="cms-text">@markdown($data->text)</div>
		@endif
	</div>
@endif

@if(($books = $action?->getCollection()->filter(fn($book) => $book->file)->values()) && $books->isNotEmpty())
	<ul class="shelf-list layout-{{ ($data->layout ?? '') === 'grid' ? 'grid' : 'shelf' }}">
		@foreach($books as $book)
			<li class="shelf-book cloth-{{ $book->color }}">
				<article class="cover">
					<figure class="window">
						<x-cms::image :page="$book->page" :file="$book->file" sizes="(max-width: 576px) 60vw, (max-width: 1024px) 30vw, 16rem" />
					</figure>
					<h3 class="title">
						<a href="{{ cmsroute('cms.page', ['path' => $book->page->path], $book->page->domain ?? null) }}">{{ cms($book->page, 'name') }}</a>
					</h3>
					@if($book->subtitle)
						<p class="subtitle">{{ $book->subtitle }}</p>
					@endif
					@if($book->private)
						<span class="lock">
							<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 1a3 3 0 0 0-3 3v3H4a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1V8a1 1 0 0 0-1-1h-1V4a3 3 0 0 0-3-3m2 6H6V4a2 2 0 1 1 4 0z"/></svg>
							{{ __('Invite only') }}
						</span>
					@endif
					@if($book->pages > 0)
						<span class="pages">{{ trans_choice(':count page|:count pages', $book->pages, ['count' => $book->pages]) }}</span>
					@endif
				</article>
			</li>
		@endforeach
	</ul>
	{{ $action->appends(request()->query())->links() }}
@endif

@if(\Aimeos\Cms\Permission::previews())
	<div class="shelf-notes">
		@if(!$action?->total())
			<p>{{ __('No photo books below :page yet, add subpages with a photo book to fill the shelf', ['page' => $data->{'parent-page'}->label ?? cms($page, 'name')]) }}</p>
		@endif
		@foreach($action?->getCollection()->reject(fn($book) => $book->file) ?? [] as $book)
			<p>{{ __(':name is not on the shelf because its photo book has no photos', ['name' => cms($book->page, 'name')]) }}</p>
		@endforeach
	</div>
@endif
