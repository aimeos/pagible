@pushOnce('head')
<link href="{{ cmstheme($page, 'photos.css') }}" rel="stylesheet">
@endPushOnce
@pushOnce('foot')
<script defer src="{{ cmstheme($page, 'photos.js') }}"></script>
@endPushOnce

@if(($data->title ?? null) || ($data->text ?? null))
	<div class="photos-head">
		@if($data->title ?? null)
			<h2>@text($data->title)</h2>
		@endif

		@if($data->text ?? null)
			<div class="cms-text">@markdown($data->text)</div>
		@endif
	</div>
@endif

@if(($photos = collect((array) ($data->files ?? []))
	->map(fn($item) => cms($files, data_get($item, 'id')))
	->filter()
	->values())->isNotEmpty())
	<ul class="photos-list layout-{{ in_array($data->layout ?? '', ['squares', 'large']) ? $data->layout : 'rows' }}">
		@foreach($photos as $file)
			<li class="photos-item">
				<figure>
					<a href="{{ cmsasset($page, $file) }}" class="photos-open" @if($video = str_starts_with((string) cms($file, 'mime'), 'video/')) data-video @endif
						aria-label="{{ $video ? __('Play video') : __('Enlarge photo') }}: {{ cmstext($page, $file, 'description') ?? cms($file, 'name') }}">
						@if($video && empty((array) cms($file, 'previews', [])))
							<video src="{{ cmsasset($page, $file) }}#t=0.1" preload="metadata" muted playsinline aria-hidden="true"></video>
						@else
							<x-cms::image :page="$page" :file="$file" :sizes="($data->layout ?? '') === 'large' ? '(max-width: 1320px) 100vw, 1320px' : '(max-width: 576px) 100vw, (max-width: 1024px) 50vw, 33vw'" />
						@endif
						@if($video)
							<span class="photos-badge" aria-hidden="true">
								<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 16 16"><path d="m11.596 8.697-6.363 3.692c-.54.313-1.233-.066-1.233-.697V4.308c0-.63.692-1.01 1.233-.696l6.363 3.692a.802.802 0 0 1 0 1.393"/></svg>
							</span>
						@endif
					</a>
					@if($caption = cmstext($page, $file, 'description'))
						<figcaption>{{ $caption }}</figcaption>
					@endif
				</figure>
			</li>
		@endforeach
	</ul>

	<dialog class="photos-dialog" aria-label="{{ $data->title ?? __('Photos') }}">
		<div class="photos-view">
			<figure class="photos-stage">
				<div class="photos-media"></div>
				<figcaption class="photos-caption"></figcaption>
			</figure>
			<p class="photos-count" aria-live="polite"></p>
			<div class="photos-tools">
				<button type="button" class="photos-play" aria-label="{{ __('Play slideshow') }}" data-play="{{ __('Play slideshow') }}" data-pause="{{ __('Pause slideshow') }}">
					<svg class="icon-play" xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="m11.596 8.697-6.363 3.692c-.54.313-1.233-.066-1.233-.697V4.308c0-.63.692-1.01 1.233-.696l6.363 3.692a.802.802 0 0 1 0 1.393"/></svg>
					<svg class="icon-pause" xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M5.5 3.5A1.5 1.5 0 0 1 7 5v6a1.5 1.5 0 0 1-3 0V5a1.5 1.5 0 0 1 1.5-1.5m5 0A1.5 1.5 0 0 1 12 5v6a1.5 1.5 0 0 1-3 0V5a1.5 1.5 0 0 1 1.5-1.5"/></svg>
				</button>
				<button type="button" class="photos-full" aria-label="{{ __('Full screen') }}">
					<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M1.5 1a.5.5 0 0 0-.5.5v4a.5.5 0 0 1-1 0v-4A1.5 1.5 0 0 1 1.5 0h4a.5.5 0 0 1 0 1zM10 .5a.5.5 0 0 1 .5-.5h4A1.5 1.5 0 0 1 16 1.5v4a.5.5 0 0 1-1 0v-4a.5.5 0 0 0-.5-.5h-4a.5.5 0 0 1-.5-.5M.5 10a.5.5 0 0 1 .5.5v4a.5.5 0 0 0 .5.5h4a.5.5 0 0 1 0 1h-4A1.5 1.5 0 0 1 0 14.5v-4a.5.5 0 0 1 .5-.5m15 0a.5.5 0 0 1 .5.5v4a1.5 1.5 0 0 1-1.5 1.5h-4a.5.5 0 0 1 0-1h4a.5.5 0 0 0 .5-.5v-4a.5.5 0 0 1 .5-.5"/></svg>
				</button>
				<button type="button" class="photos-close" aria-label="{{ __('Close') }}">
					<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M2.146 2.854a.5.5 0 1 1 .708-.708L8 7.293l5.146-5.147a.5.5 0 0 1 .708.708L8.707 8l5.147 5.146a.5.5 0 0 1-.708.708L8 8.707l-5.146 5.147a.5.5 0 0 1-.708-.708L7.293 8z"/></svg>
				</button>
			</div>
			<button type="button" class="photos-prev" aria-label="{{ __('Previous') }}">
				<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path fill-rule="evenodd" d="M11.354 1.646a.5.5 0 0 1 0 .708L5.707 8l5.647 5.646a.5.5 0 0 1-.708.708l-6-6a.5.5 0 0 1 0-.708l6-6a.5.5 0 0 1 .708 0"/></svg>
			</button>
			<button type="button" class="photos-next" aria-label="{{ __('Next') }}">
				<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path fill-rule="evenodd" d="M4.646 1.646a.5.5 0 0 1 .708 0l6 6a.5.5 0 0 1 0 .708l-6 6a.5.5 0 0 1-.708-.708L10.293 8 4.646 2.354a.5.5 0 0 1 0-.708"/></svg>
			</button>
		</div>
	</dialog>
@endif
