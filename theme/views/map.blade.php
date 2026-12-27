@if($map = \Aimeos\Cms\Theme::map($data->location ?? null))
	@pushOnce('foot')
	<link href="{{ cmstheme($page, 'map.css') }}" rel="preload" as="style">
	@endPushOnce

	<div class="map-layout {{ !empty($data->title) || !empty($data->text) ? 'with-copy' : '' }}">
		@if(!empty($data->title) || !empty($data->text))
			<div class="map-copy">
				@if($data->title ?? null)
					<h2>{{ $data->title }}</h2>
				@endif
				@if($data->text ?? null)
					<div class="cms-text">@markdown($data->text)</div>
				@endif
				@if($data->button ?? null)
					<a href="{{ $map['open'] }}" role="button" target="_blank" rel="noopener noreferrer">{{ $data->button }}</a>
				@endif
			</div>
		@endif

		<div class="map-frame">
			<iframe
				src="{{ $map['embed'] }}"
				title="{{ $data->title ?? 'OpenStreetMap' }}"
				loading="lazy"
				referrerpolicy="strict-origin-when-cross-origin"
				sandbox="allow-scripts allow-same-origin"
			></iframe>
			<a class="map-attribution" href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">© OpenStreetMap contributors</a>
		</div>
	</div>
@endif
