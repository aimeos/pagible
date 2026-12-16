@pushOnce('head')
<link href="{{ cmstheme($page, 'series.css') }}" rel="stylesheet">
@endPushOnce

@if(($data->title ?? null) || ($data->text ?? null))
	<div class="series-head">
		@if($data->title ?? null)
			<h2>@text($data->title)</h2>
		@endif

		@if($data->text ?? null)
			<div class="cms-text">@markdown($data->text)</div>
		@endif
	</div>
@endif

@if(($items = collect((array) ($data->items ?? []))
	->filter(fn($item) => ($item->title ?? null) && cms($files, $item->file?->id ?? null))
	->values())->isNotEmpty())
	@if(($data->filter ?? true) && ($categories = $items->pluck('category')->filter()->unique()->values())->count() > 1)
		@pushOnce('foot')
		<script defer src="{{ cmstheme($page, 'series.js') }}"></script>
		@endPushOnce
		<div class="series-filter" role="group" aria-label="{{ __('Filter by category') }}" hidden>
			<button type="button" class="active" aria-pressed="true" data-category="">{{ __('All') }}</button>
			@foreach($categories as $category)
				<button type="button" aria-pressed="false" data-category="{{ $category }}">{{ $category }}</button>
			@endforeach
		</div>
	@endif

	<ul class="series-list layout-{{ ($data->layout ?? 'grid') === 'editorial' ? 'editorial' : 'grid' }}">
		@foreach($items as $item)
			<li class="series-item" data-category="{{ $item->category ?? '' }}">
				@if($url = cmslink($item->url ?? null))
					<a href="{{ $url }}" @if($item->{'url-rel'} ?? null) rel="{{ $item->{'url-rel'} }}" @endif>
				@endif
					<figure>
						<x-cms::image :page="$page" :file="cms($files, $item->file->id)" sizes="(max-width: 576px) 100vw, (max-width: 1024px) 50vw, 40vw" />
						<span class="frame-no" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
					</figure>
					<span class="series-meta">
						<span class="series-title">{{ $item->title }}</span>
						@if(($item->category ?? null) || ($item->year ?? null))
							<span class="series-info">{{ implode(' · ', array_filter([$item->category ?? null, $item->year ?? null])) }}</span>
						@endif
					</span>
				@if($url)
					</a>
				@endif
			</li>
		@endforeach
	</ul>
@endif
