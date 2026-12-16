@pushOnce('head')
<link href="{{ cmstheme($page, 'frame.css') }}" rel="stylesheet">
@endPushOnce

@if($file = cms($files, $data->file?->id ?? null))
	<figure class="frame-{{ ($data->layout ?? 'full') === 'split' ? 'split' : 'full' }}">
		<div class="frame-photo">
			<x-cms::image :page="$page" :file="$file" :sizes="($data->layout ?? 'full') === 'split' ? '(max-width: 991px) 100vw, 60vw' : '100vw'" />
		</div>
		<figcaption class="frame-story">
			@if($data->title ?? null)
				<h2>@text($data->title)</h2>
			@endif

			@if($data->text ?? null)
				<div class="cms-text">@markdown($data->text)</div>
			@endif

			@if(collect(['camera', 'lens', 'settings', 'location', 'year'])->contains(fn($key) => $data->{$key} ?? null))
				<dl class="exif">
					@if($data->camera ?? null)
						<div><dt>{{ __('Camera') }}</dt><dd>{{ $data->camera }}</dd></div>
					@endif
					@if($data->lens ?? null)
						<div><dt>{{ __('Lens') }}</dt><dd>{{ $data->lens }}</dd></div>
					@endif
					@if($data->settings ?? null)
						<div><dt>{{ __('Settings') }}</dt><dd>{{ $data->settings }}</dd></div>
					@endif
					@if($data->location ?? null)
						<div><dt>{{ __('Location') }}</dt><dd>{{ $data->location }}</dd></div>
					@endif
					@if($data->year ?? null)
						<div><dt>{{ __('Year') }}</dt><dd>{{ $data->year }}</dd></div>
					@endif
				</dl>
			@endif
		</figcaption>
	</figure>
@endif
