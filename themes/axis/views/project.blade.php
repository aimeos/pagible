@pushOnce('head')
<link href="{{ cmstheme($page, 'project.css') }}" rel="stylesheet">
@endPushOnce

<article class="project" aria-labelledby="project-title-{{ cmsattr($id ?? '') }}">
	<header class="project-head">
		@if(($kicker = array_filter([
			\Aimeos\Cms\Actions\Projects::labels()['typology'][$data->typology ?? ''] ?? null,
			is_numeric( $data->year ?? null ) ? (string) (int) $data->year : null,
		])) !== [])
			<p class="kicker">
				@foreach($kicker as $value)
					<span>{{ $value }}</span>
				@endforeach
			</p>
		@endif

		<h1 id="project-title-{{ cmsattr($id ?? '') }}" class="title">{{ $data->name ?? '' }}</h1>

		@if($data->lead ?? null)
			<p class="lead">{{ $data->lead }}</p>
		@endif
	</header>

	@if($photos = collect((array) ($data->files ?? []))
		->map( fn( $item ) => cms($files, is_scalar( $item ) ? (string) $item : data_get( $item, 'id' )) )
		->filter()->values()->all())
		<figure class="project-plate">
			<x-cms::image :page="$page" :file="$photos[0]" main sizes="(max-width: 1352px) 100vw, 1320px" />
			@if($data->award ?? null)
				<span class="award">{{ $data->award }}</span>
			@endif
			@if($caption = cmstext($page, $photos[0], 'description'))
				<figcaption>{{ $caption }}</figcaption>
			@endif
		</figure>
	@endif

	<div class="project-body">
		@if(($facts = collect([
			'location' => [__('Location'), $data->location ?? null],
			'year' => [__('Year'), is_numeric( $data->year ?? null ) ? (string) (int) $data->year : null],
			'typology' => [__('Typology'), \Aimeos\Cms\Actions\Projects::labels()['typology'][$data->typology ?? ''] ?? null],
			'area' => [__('Floor area'), is_numeric( $data->area ?? null ) && (float) $data->area > 0 ? \Illuminate\Support\Number::format( (float) $data->area, locale: app()->getLocale() ) . ' m²' : null],
			'client' => [__('Client'), $data->client ?? null],
			'status' => [__('Status'), \Aimeos\Cms\Actions\Projects::labels()['status'][$data->status ?? ''] ?? null],
		])
			->merge( collect((array) ($data->values ?? []))
				->filter( fn( $row ) => trim( (string) data_get( $row, 0 ) ) !== '' && trim( (string) data_get( $row, 1 ) ) !== '' )
				->map( fn( $row ) => [(string) data_get( $row, 0 ), (string) data_get( $row, 1 )] )
				->values()
			)
			->filter( fn( $fact ) => $fact[1] !== null && $fact[1] !== '' ))->isNotEmpty())
			<aside class="project-facts" aria-label="{{ __('Project facts') }}">
				<dl>
					@foreach($facts as $key => $fact)
						<div @if(is_string( $key )) class="{{ $key }}" @endif><dt>{{ $fact[0] }}</dt><dd>{{ $fact[1] }}</dd></div>
					@endforeach
				</dl>
			</aside>
		@endif

		@if($data->text ?? null)
			<div class="project-text cms-text">@markdown($data->text)</div>
		@endif
	</div>

	@if(count($photos) > 1)
		<div class="project-images">
			@foreach(array_slice($photos, 1) as $photo)
				<figure>
					<x-cms::image :page="$page" :file="$photo" sizes="(max-width: 767px) 100vw, (max-width: 1352px) 50vw, 660px" />
					@if($caption = cmstext($page, $photo, 'description'))
						<figcaption>{{ $caption }}</figcaption>
					@endif
				</figure>
			@endforeach
		</div>
	@endif

	@if(($data->team ?? null) || ($data->photographer ?? null))
		<dl class="project-credits">
			@if($data->team ?? null)
				<div><dt>{{ __('Team') }}</dt><dd>{{ $data->team }}</dd></div>
			@endif
			@if($data->photographer ?? null)
				<div><dt>{{ __('Photography') }}</dt><dd>{{ $data->photographer }}</dd></div>
			@endif
		</dl>
	@endif

	@if(($studio = cmsconfig($page, 'axis::studio.data')) && (($enquiry = cmslink($studio->enquiry ?? null)) || ($studio->email ?? null)))
		<aside class="project-enquiry">
			<p>{{ __('Planning a similar project?') }}</p>
			<a class="btn" href="{{ $enquiry ?: 'mailto:' . $studio->email }}">{{ __('Start a project') }}</a>
		</aside>
	@endif

	<script type="application/ld+json">{!! cmsjson(array_filter([
		'@@context' => 'https://schema.org',
		'@@type' => 'CreativeWork',
		'name' => $data->name ?? null,
		'description' => $data->lead ?? null,
		'url' => cmsroute($page),
		'image' => collect($photos)->map( fn( $file ) => cmsasset($page, $file) )->all() ?: null,
		'dateCreated' => is_numeric( $data->year ?? null ) ? (string) (int) $data->year : null,
		'genre' => \Aimeos\Cms\Actions\Projects::labels()['typology'][$data->typology ?? ''] ?? null,
		'locationCreated' => ($data->location ?? null) ? ['@@type' => 'Place', 'name' => $data->location] : null,
		'creator' => ($studio->name ?? null) ? ['@@type' => 'Organization', 'name' => $studio->name, 'url' => url('/')] : null,
		'contributor' => collect(explode(',', (string) ($data->team ?? '')))->map( fn( $name ) => trim( $name ) )->filter()
			->map( fn( $name ) => ['@@type' => 'Person', 'name' => $name] )->values()->all() ?: null,
		'award' => $data->award ?? null,
		'creativeWorkStatus' => ['completed' => 'Completed', 'construction' => 'Under construction', 'competition' => 'Competition', 'concept' => 'Concept'][$data->status ?? ''] ?? null,
	], fn( $value ) => $value !== null && $value !== '' )) !!}</script>
</article>
