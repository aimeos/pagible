@pushOnce('head')
<link href="{{ cmstheme($page, 'cover.css') }}" rel="stylesheet">
@endPushOnce

@if($photo = cms($files, $data->file?->id ?? null))
	<x-cms::image :page="$page" :file="$photo" main class="cover-photo" sizes="100vw" />
@endif

<div class="cover-body">
	@if(($data->place ?? null) || ($data->date ?? null))
		<p class="cover-meta">
			@if($data->place ?? null)
				<span class="place">
					<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 16s6-5.69 6-10A6 6 0 0 0 2 6c0 4.31 6 10 6 10m0-7a3 3 0 1 1 0-6 3 3 0 0 1 0 6"/></svg>
					{{ $data->place }}
				</span>
			@endif
			@if($data->date ?? null)
				<time class="date" datetime="{{ $data->date }}">@localDate($data->date, 'MMMM YYYY')</time>
			@endif
		</p>
	@endif

	@if($data->title ?? null)
		<h1 class="title">@text($data->title)</h1>
	@else
		<h1 class="title">{{ cms($page, 'title') ?: cms($page, 'name') }}</h1>
	@endif

	@if($data->text ?? null)
		<div class="cms-text">@markdown($data->text)</div>
	@endif
</div>

<a href="#{{ cmsattr($id ?? '') }}-end" class="cover-next" aria-label="{{ __('Scroll to the photos') }}">
	<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true"><path fill-rule="evenodd" d="M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708"/></svg>
</a>
<span id="{{ cmsattr($id ?? '') }}-end" class="cover-end"></span>
