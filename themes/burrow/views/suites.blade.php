@pushOnce('foot')
<link href="{{ cmstheme($page, 'suites.css') }}" rel="preload" as="style">
@endPushOnce

@if(($data->subtitle ?? null) || ($data->title ?? null) || ($data->text ?? null))
	<div class="suites-head">
		@if($data->subtitle ?? null)
			<p class="subtitle">{{ $data->subtitle }}</p>
		@endif

		@if($data->title ?? null)
			<h2 class="title">@text($data->title)</h2>
		@endif

		@if($data->text ?? null)
			<div class="cms-text">@markdown($data->text)</div>
		@endif
	</div>
@endif

@if(($suites = collect((array) ($data->items ?? []))
	->filter( fn( $item ) => trim( (string) ($item->name ?? '') ) !== '' )
	->map( fn( $item ) => (object) [
		'item' => $item,
		'file' => cms( $files, $item->file?->id ?? null ),
		'url' => cmslink( $item->url ?? null ),
		'price' => is_numeric( $item->price ?? null ) ? (float) $item->price : null,
	] )
	->values())->isNotEmpty())
	<ul class="suite-list">
		@foreach($suites as $suite)
			<li @class(['suite-item', 'has-badge' => $suite->item->badge ?? null])>
				<div class="suite-media">
					@if($suite->file)
						<x-cms::image :page="$page" :file="$suite->file" class="suite-image"
							sizes="(max-width: 576px) 100vw, (max-width: 1024px) 50vw, 33vw"
						/>
					@endif
					@if($suite->item->badge ?? null)
						<span class="badge">{{ $suite->item->badge }}</span>
					@endif
				</div>

				<div class="suite-body">
					<h3 class="name">
						@if($suite->url)
							<a href="{{ $suite->url }}" rel="{{ $suite->item->{'url-rel'} ?? '' }}">{{ $suite->item->name }}</a>
						@else
							{{ $suite->item->name }}
						@endif
					</h3>

					@if(($suite->item->size ?? null) || ($suite->item->suitable ?? null))
						<dl class="facts">
							@if($suite->item->size ?? null)
								<div class="size">
									<dt>{{ __('Space') }}</dt>
									<dd>{{ $suite->item->size }}</dd>
								</div>
							@endif
							@if($suite->item->suitable ?? null)
								<div class="suitable">
									<dt>{{ __('Suitable for') }}</dt>
									<dd>{{ $suite->item->suitable }}</dd>
								</div>
							@endif
						</dl>
					@endif

					@if($suite->item->text ?? null)
						<p class="text">{{ $suite->item->text }}</p>
					@endif

					@if($suite->item->features ?? null)
						<div class="features cms-text">@markdown($suite->item->features)</div>
					@endif

					@if($suite->price !== null || $suite->url)
						<div class="suite-foot">
							@if($suite->price !== null)
								<p class="price">
									<span class="from">{{ __('from') }}</span>
									<span class="amount">{{ \Illuminate\Support\Number::currency( $suite->price, in: $data->currency ?? 'EUR', locale: app()->getLocale() ) }}</span>
									@if($suite->item->unit ?? null)
										<span class="unit">{{ $suite->item->unit }}</span>
									@endif
								</p>
							@endif

							@if($suite->url)
								<a class="btn" href="{{ $suite->url }}" rel="{{ $suite->item->{'url-rel'} ?? '' }}" tabindex="-1" aria-hidden="true">{{ ($suite->item->button ?? null) ?: __('Book a stay') }}</a>
							@endif
						</div>
					@endif
				</div>
			</li>
		@endforeach
	</ul>

	<script type="application/ld+json">{!! cmsjson(array_filter([
		'@@context' => 'https://schema.org',
		'@type' => 'ItemList',
		'name' => $data->title ?? null,
		'itemListElement' => $suites->map( fn( $suite, $idx ) => [
			'@type' => 'ListItem',
			'position' => $idx + 1,
			'item' => array_filter([
				'@type' => 'Service',
				'name' => $suite->item->name,
				'description' => $suite->item->text ?? null,
				'image' => $suite->file ? cmsasset( $page, $suite->file ) : null,
				'offers' => $suite->price !== null ? array_filter([
					'@type' => 'Offer',
					'price' => $suite->price,
					'priceCurrency' => $data->currency ?? 'EUR',
					'url' => $suite->url ? url( $suite->url ) : null,
				], fn( $value ) => $value !== null && $value !== '' ) : null,
			], fn( $value ) => $value !== null && $value !== '' ),
		] )->all(),
	], fn( $value ) => $value !== null && $value !== '' )) !!}</script>
@endif
