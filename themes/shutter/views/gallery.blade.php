@pushOnce('foot')
<link href="{{ cmstheme($page, 'gallery.css') }}" rel="preload" as="style">
<script defer src="{{ cmstheme($page, 'gallery.js') }}"></script>
@endPushOnce

@if(($data->title ?? null) || ($data->text ?? null))
	<div class="gallery-head">
		@if($data->title ?? null)
			<h2>@text($data->title)</h2>
		@endif

		@if($data->text ?? null)
			<div class="cms-text">@markdown($data->text)</div>
		@endif
	</div>
@endif

@if(($media = collect((array) ($data->files ?? []))
	->map(fn($item) => cms($files, data_get($item, 'id')))
	->filter()
	->values())->isNotEmpty())
	<ul class="gallery-list layout-{{ in_array($data->layout ?? '', ['justified', 'filmstrip']) ? $data->layout : 'masonry' }}" @if(($data->layout ?? '') === 'filmstrip') tabindex="0" aria-label="{{ $data->title ?? __('Gallery') }}" @endif>
		@foreach($media as $file)
			<li @class(['gallery-item', 'is-video' => $isVideo = str_starts_with((string) cms($file, 'mime'), 'video/')])>
				<figure>
					<a href="{{ cmsasset($page, $file) }}" class="gallery-open" data-type="{{ $isVideo ? 'video' : 'image' }}"
						aria-label="{{ $isVideo ? __('Play video') : __('Enlarge photo') }}: {{ cmstext($page, $file, 'description') ?? cms($file, 'name') }}">
						@if(cms($file, 'previews'))
							<x-cms::image :page="$page" :file="$file" sizes="(max-width: 576px) 100vw, (max-width: 1024px) 50vw, 33vw" />
						@elseif($isVideo)
							<video src="{{ cmsasset($page, $file) }}" preload="metadata" muted playsinline aria-hidden="true"></video>
						@endif
						@if($isVideo)
							<span class="play" aria-hidden="true">
								<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 16 16"><path d="m11.596 8.697-6.363 3.692c-.54.313-1.233-.066-1.233-.697V4.308c0-.63.692-1.01 1.233-.696l6.363 3.692a.802.802 0 0 1 0 1.393"/></svg>
							</span>
						@endif
						<span class="frame-no" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
					</a>
					@if($caption = cmstext($page, $file, 'description'))
						<figcaption>{{ $caption }}</figcaption>
					@endif
				</figure>
			</li>
		@endforeach
	</ul>

	<dialog class="gallery-dialog" aria-label="{{ $data->title ?? __('Gallery') }}">
		<button type="button" class="gallery-close" aria-label="{{ __('Close') }}">
			<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M2.146 2.854a.5.5 0 1 1 .708-.708L8 7.293l5.146-5.147a.5.5 0 0 1 .708.708L8.707 8l5.147 5.146a.5.5 0 0 1-.708.708L8 8.707l-5.146 5.147a.5.5 0 0 1-.708-.708L7.293 8z"/></svg>
		</button>
		<button type="button" class="gallery-prev" aria-label="{{ __('Previous') }}">
			<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path fill-rule="evenodd" d="M11.354 1.646a.5.5 0 0 1 0 .708L5.707 8l5.647 5.646a.5.5 0 0 1-.708.708l-6-6a.5.5 0 0 1 0-.708l6-6a.5.5 0 0 1 .708 0"/></svg>
		</button>
		<figure class="gallery-stage">
			<div class="gallery-media"></div>
			<figcaption class="gallery-caption"></figcaption>
		</figure>
		<button type="button" class="gallery-next" aria-label="{{ __('Next') }}">
			<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path fill-rule="evenodd" d="M4.646 1.646a.5.5 0 0 1 .708 0l6 6a.5.5 0 0 1 0 .708l-6 6a.5.5 0 0 1-.708-.708L10.293 8 4.646 2.354a.5.5 0 0 1 0-.708"/></svg>
		</button>
		<p class="gallery-count" aria-live="polite"></p>
	</dialog>
@endif
