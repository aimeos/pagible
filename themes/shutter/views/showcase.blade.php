@pushOnce('head')
<link href="{{ cmstheme($page, 'showcase.css') }}" rel="stylesheet">
@endPushOnce
@pushOnce('foot')
<script defer src="{{ cmstheme($page, 'showcase.js') }}"></script>
@endPushOnce

@if(($slides = collect((array) ($data->files ?? []))
	->map(fn($item) => cms($files, data_get($item, 'id')))
	->filter()
	->values())->isNotEmpty())
	<div class="showcase-slides" data-interval="{{ in_array($data->interval ?? '6', ['4', '6', '9']) ? ($data->interval ?? '6') : '6' }}">
		@foreach($slides as $idx => $file)
			<figure @class(['showcase-slide', 'active' => $idx === 0]) @if($idx > 0) aria-hidden="true" @endif>
				<x-cms::image :page="$page" :file="$file" :main="$idx === 0" sizes="100vw" />
				@if($caption = cmstext($page, $file, 'description'))
					<figcaption>{{ $caption }}</figcaption>
				@endif
			</figure>
		@endforeach
	</div>
@endif

<div class="showcase-body">
	@if($data->subtitle ?? null)
		<div class="subtitle">{{ $data->subtitle }}</div>
	@endif

	<h1 class="title">@text($data->title ?? '')</h1>

	@if($data->text ?? null)
		<div class="cms-text">@markdown($data->text)</div>
	@endif

	<x-cms::buttons :buttons="$data->buttons ?? []" />
</div>

@if($slides->count() > 1)
	<div class="showcase-bar">
		<p class="showcase-count" aria-hidden="true"><span class="current">01</span> / {{ str_pad((string) $slides->count(), 2, '0', STR_PAD_LEFT) }}</p>
		<button type="button" class="showcase-toggle" aria-label="{{ __('Pause slideshow') }}" data-pause="{{ __('Pause slideshow') }}" data-play="{{ __('Play slideshow') }}">
			<svg class="icon-pause" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M5.5 3.5A1.5 1.5 0 0 1 7 5v6a1.5 1.5 0 0 1-3 0V5a1.5 1.5 0 0 1 1.5-1.5m5 0A1.5 1.5 0 0 1 12 5v6a1.5 1.5 0 0 1-3 0V5a1.5 1.5 0 0 1 1.5-1.5"/></svg>
			<svg class="icon-play" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="m11.596 8.697-6.363 3.692c-.54.313-1.233-.066-1.233-.697V4.308c0-.63.692-1.01 1.233-.696l6.363 3.692a.802.802 0 0 1 0 1.393"/></svg>
		</button>
		<span class="showcase-progress" aria-hidden="true"></span>
	</div>
@endif
