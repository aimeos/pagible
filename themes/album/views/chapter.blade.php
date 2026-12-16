@pushOnce('head')
<link href="{{ cmstheme($page, 'chapter.css') }}" rel="stylesheet">
@endPushOnce

<header @class(['chapter-opener', 'with-photo' => $photo = cms($files, $data->file?->id ?? \Aimeos\Cms\Album::photos($page, $files)->first()?->id)])>
	<div class="chapter-text">
		@if($action)
			<p class="label">{{ __('Book :number', ['number' => $action]) }}</p>
		@endif

		@if($data->title ?? null)
			<h2 class="title">@text($data->title)</h2>
		@else
			<h2 class="title">{{ cms($page, 'name') }}</h2>
		@endif

		@if(($data->date ?? null) || ($data->place ?? null))
			<p class="meta">
				@if($data->date ?? null)
					<span class="date">{{ $data->date }}</span>
				@endif
				@if($data->place ?? null)
					<span class="place">{{ $data->place }}</span>
				@endif
			</p>
		@endif

		<span class="fleuron" aria-hidden="true">❦</span>

		@if($data->text ?? null)
			<div class="cms-text">@markdown($data->text)</div>
		@endif

		@if(\Aimeos\Cms\Permission::previews() && !\Aimeos\Cms\Album::private($page))
			<p class="public-note">{{ __('Public: everyone can see this book. Restrict the page in its access settings to show it to invited guests only') }}</p>
		@endif
	</div>

	@if($photo)
		<figure class="chapter-photo">
			<x-cms::image :page="$page" :file="$photo" sizes="(max-width: 767px) 90vw, 40vw" />
		</figure>
	@endif
</header>
