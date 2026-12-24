@pushOnce('foot')
<link href="{{ cmstheme($page, 'offers.css') }}" rel="preload" as="style">
@endPushOnce

@if(($data->subtitle ?? null) || ($data->title ?? null) || ($data->text ?? null))
	<div class="offers-head">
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

@if(($offers = collect((array) ($data->items ?? []))
	->filter( fn( $item ) => trim( (string) ($item->name ?? '') ) !== '' && is_numeric( $item->price ?? null ) )
	->map( fn( $item ) => (object) [
		'item' => $item,
		'file' => cms( $files, $item->file?->id ?? null ),
		'url' => cmslink( $item->url ?? null ),
		'until' => ($item->until ?? null) ? rescue( fn() => \Illuminate\Support\Carbon::parse( (string) $item->until )->endOfDay(), null, false ) : null,
	] )
	->filter( fn( $offer ) => !$offer->until || $offer->until->isFuture() )
	->values())->isNotEmpty())
	<ul class="offer-list layout-{{ ($data->layout ?? 'grid') === 'feature' ? 'feature' : 'grid' }}">
		@foreach($offers as $offer)
			<li class="offer-item">
				<div class="offer-media">
					@if($offer->file)
						<x-cms::image :page="$page" :file="$offer->file" class="offer-image"
							:sizes="$loop->first && ($data->layout ?? 'grid') === 'feature' ? '(max-width: 767px) 100vw, 50vw' : '(max-width: 576px) 100vw, (max-width: 1024px) 50vw, 25vw'"
						/>
					@endif
					@if($offer->item->badge ?? null)
						<span class="badge">{{ $offer->item->badge }}</span>
					@endif
				</div>

				<div class="offer-body">
					<h3 class="name">
						@if($offer->url)
							<a href="{{ $offer->url }}" rel="{{ $offer->item->{'url-rel'} ?? '' }}">{{ $offer->item->name }}</a>
						@else
							{{ $offer->item->name }}
						@endif
					</h3>

					@if($offer->item->text ?? null)
						<p class="text">{{ $offer->item->text }}</p>
					@endif

					<p class="price">
						<span class="amount">{{ \Illuminate\Support\Number::currency( (float) $offer->item->price, in: $data->currency ?? 'EUR', locale: app()->getLocale() ) }}</span>
						@if(is_numeric( $offer->item->regular ?? null ) && (float) $offer->item->regular > (float) $offer->item->price)
							<s class="regular"><span class="label">{{ __('Regular price') }}</span> {{ \Illuminate\Support\Number::currency( (float) $offer->item->regular, in: $data->currency ?? 'EUR', locale: app()->getLocale() ) }}</s>
						@endif
						@if($offer->item->unit ?? null)
							<span class="unit">{{ $offer->item->unit }}</span>
						@endif
					</p>

					@if($offer->until)
						<p class="until">{{ __('Offer ends :date', ['date' => $offer->until->locale( app()->getLocale() )->isoFormat( 'LL' )]) }}</p>
					@endif

					@if($offer->url)
						<a class="btn" href="{{ $offer->url }}" rel="{{ $offer->item->{'url-rel'} ?? '' }}" tabindex="-1" aria-hidden="true">{{ ($offer->item->button ?? null) ?: __('Order now') }}</a>
					@endif
				</div>
			</li>
		@endforeach
	</ul>

	<script type="application/ld+json">{!! cmsjson(array_filter([
		'@@context' => 'https://schema.org',
		'@type' => 'ItemList',
		'name' => $data->title ?? null,
		'itemListElement' => $offers->map( fn( $offer, $idx ) => [
			'@type' => 'ListItem',
			'position' => $idx + 1,
			'item' => array_filter([
				'@type' => 'Product',
				'name' => $offer->item->name,
				'description' => $offer->item->text ?? null,
				'image' => $offer->file ? cmsasset( $page, $offer->file ) : null,
				'offers' => array_filter([
					'@type' => 'Offer',
					'price' => (float) $offer->item->price,
					'priceCurrency' => $data->currency ?? 'EUR',
					'priceValidUntil' => $offer->until?->toDateString(),
					'availability' => 'https://schema.org/InStock',
					'url' => $offer->url ? url( $offer->url ) : null,
				], fn( $value ) => $value !== null && $value !== '' ),
			], fn( $value ) => $value !== null && $value !== '' ),
		] )->all(),
	], fn( $value ) => $value !== null && $value !== '' )) !!}</script>
@endif
