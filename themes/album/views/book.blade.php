@pushOnce('head')
<link href="{{ cmstheme($page, 'book.css') }}" rel="stylesheet">
@endPushOnce

@pushOnce('foot')
<script defer src="{{ cmstheme($page, 'book.js') }}"></script>
@endPushOnce

@if(($data->title ?? null) || ($data->text ?? null))
	<div class="book-head">
		@if($data->title ?? null)
			<h2>@text($data->title)</h2>
		@endif

		@if($data->text ?? null)
			<div class="cms-text">@markdown($data->text)</div>
		@endif
	</div>
@endif

@if(($leaves = \Aimeos\Cms\Album::leaves($data, $files)
	->filter(fn($item) => ($item->layout ?? '') === 'text' ? ($item->text ?? null) : cms($files, $item->file?->id ?? null))
	->values())->isNotEmpty())
	<div @class(['book-viewer', 'spreads' => $data->spreads ?? true])
		data-page="{{ __('Page :page of :total') }}"
		data-pages="{{ __('Pages :from–:to of :total') }}">
		<div class="book-track" tabindex="0" role="region" aria-label="{{ $data->title ?? __('Photo book') }}">
			@foreach($leaves as $leaf)
				<section @class(['book-page', 'layout-' . (in_array($leaf->layout ?? '', ['full', 'text']) ? $leaf->layout : 'framed')])
					aria-label="{{ __('Page :page of :total', ['page' => $loop->iteration, 'total' => $loop->count]) }}">
					@if(($leaf->layout ?? '') === 'text')
						<div class="cms-text">@markdown($leaf->text)</div>
					@else
						<figure>
							<x-cms::image :page="$page" :file="$file = cms($files, $leaf->file->id)" sizes="(max-width: 767px) 100vw, 50vw" />
							@if($caption = ($leaf->caption ?? null) ?: cmstext($page, $file, 'description'))
								<figcaption>{{ $caption }}</figcaption>
							@endif
						</figure>
					@endif
					<span class="folio" aria-hidden="true">{{ $loop->iteration }}</span>
				</section>
			@endforeach
		</div>
		<div class="book-controls" hidden>
			<button type="button" class="book-prev" aria-label="{{ __('Previous page') }}">
				<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path fill-rule="evenodd" d="M11.354 1.646a.5.5 0 0 1 0 .708L5.707 8l5.647 5.646a.5.5 0 0 1-.708.708l-6-6a.5.5 0 0 1 0-.708l6-6a.5.5 0 0 1 .708 0"/></svg>
			</button>
			<div class="book-status">
				<p class="book-count" aria-live="polite"></p>
				<div class="book-progress" aria-hidden="true"><span></span></div>
			</div>
			<button type="button" class="book-next" aria-label="{{ __('Next page') }}">
				<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path fill-rule="evenodd" d="M4.646 1.646a.5.5 0 0 1 .708 0l6 6a.5.5 0 0 1 0 .708l-6 6a.5.5 0 0 1-.708-.708L10.293 8 4.646 2.354a.5.5 0 0 1 0-.708"/></svg>
			</button>
			<button type="button" class="book-full" aria-label="{{ __('Full screen') }}" aria-pressed="false">
				<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M1.5 1a.5.5 0 0 0-.5.5v4a.5.5 0 0 0 1 0V2h3.5a.5.5 0 0 0 0-1zm9 0a.5.5 0 0 0 0 1H14v3.5a.5.5 0 0 0 1 0v-4a.5.5 0 0 0-.5-.5zM2 10.5a.5.5 0 0 0-1 0v4a.5.5 0 0 0 .5.5h4a.5.5 0 0 0 0-1H2zm13 0a.5.5 0 0 0-1 0V14h-3.5a.5.5 0 0 0 0 1h4a.5.5 0 0 0 .5-.5z"/></svg>
			</button>
		</div>
	</div>
@endif
