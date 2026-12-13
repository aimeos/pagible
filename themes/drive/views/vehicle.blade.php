@pushOnce('head')
<link href="{{ cmstheme($page, 'vehicle.css') }}" rel="stylesheet">
@endPushOnce

<article class="vehicle" aria-labelledby="vehicle-title-{{ cmsattr($id ?? '') }}">
	<div class="vehicle-gallery">
		@if(count($photos = collect((array) ($data->files ?? []))
			->map( fn( $item ) => (object) ['id' => is_scalar( $item ) ? (string) $item : data_get( $item, 'id' )] )
			->filter( fn( $item ) => is_string( $item->id ) && cms($files, $item->id) )
			->values()->all()) > 1)
			@include('cms::slideshow', [
				'data' => (object) [
					'title' => null,
					'files' => $photos,
					'main' => true,
					'autoplay' => false,
					'captions' => false,
				],
				'sizes' => '(max-width: 1023px) 100vw, 800px',
			])
		@elseif($photo = cms($files, $photos[0]->id ?? null))
			<x-cms::image :page="$page" :file="$photo" main sizes="(max-width: 1023px) 100vw, 800px" />
		@endif
	</div>

	<aside class="vehicle-summary">
		@if(in_array( $status = $data->status ?? null, ['reserved', 'sold'], true ))
			<p class="vehicle-status status-{{ $status }}">{{ $status === 'sold' ? __('Sold') : __('Reserved') }}</p>
		@elseif($data->badge ?? null)
			<p class="vehicle-status">{{ $data->badge }}</p>
		@endif

		<p class="make">{{ $data->make ?? '' }}</p>
		<h1 id="vehicle-title-{{ cmsattr($id ?? '') }}" class="title">{{ $data->model ?? '' }}</h1>

		@if($data->trim ?? null)
			<p class="trim">{{ $data->trim }}</p>
		@endif

		@if(is_numeric( $data->price ?? null ))
			<p class="price">
				@if(is_numeric( $data->regular ?? null ) && (float) $data->regular > (float) $data->price)
					<s class="regular"><span class="label">{{ __('Previous price') }}</span> {{ \Illuminate\Support\Number::currency( (float) $data->regular, in: $currency = $data->currency ?? 'EUR', locale: app()->getLocale(), precision: 0 ) }}</s>
				@endif
				<span class="amount">{{ \Illuminate\Support\Number::currency( (float) $data->price, in: $currency = $data->currency ?? 'EUR', locale: app()->getLocale(), precision: 0 ) }}</span>
				@if(is_numeric( $data->rate ?? null ) && (float) $data->rate > 0)
					<span class="rate">{{ __('or :rate per month', ['rate' => \Illuminate\Support\Number::currency( (float) $data->rate, in: $currency, locale: app()->getLocale(), precision: 0 )]) }}</span>
				@endif
			</p>
		@endif

		@if(($facts = collect([
			'year' => [__('Year'), is_numeric( $data->year ?? null ) ? (string) (int) $data->year : null],
			'mileage' => [__('Mileage'), is_numeric( $data->mileage ?? null ) ? \Illuminate\Support\Number::format( (float) $data->mileage, locale: app()->getLocale() ) . ' ' . (($data->distance ?? 'km') === 'mi' ? 'mi' : 'km') : null],
			'fuel' => [__('Fuel'), \Aimeos\Cms\Actions\Vehicles::labels()['fuel'][$data->fuel ?? ''] ?? null],
			'transmission' => [__('Transmission'), \Aimeos\Cms\Actions\Vehicles::labels()['transmission'][$data->transmission ?? ''] ?? null],
			'power' => [__('Power'), $data->power ?? null],
			'body' => [__('Vehicle type'), \Aimeos\Cms\Actions\Vehicles::labels()['body'][$data->body ?? ''] ?? null],
			'color' => [__('Color'), $data->color ?? null],
			'owners' => [__('Previous owners'), is_numeric( $data->owners ?? null ) ? (string) (int) $data->owners : null],
		])->filter( fn( $fact ) => $fact[1] !== null && $fact[1] !== '' ))->isNotEmpty())
			<dl class="facts">
				@foreach($facts as $key => $fact)
					<div class="{{ $key }}"><dt>{{ $fact[0] }}</dt><dd>{{ $fact[1] }}</dd></div>
				@endforeach
			</dl>
		@endif

		<div class="actions">
			<a class="btn" href="#vehicle-contact-{{ cmsattr($id ?? '') }}">{{ __('Enquire') }}</a>
			@if($phone = preg_replace( '/[^+0-9]/', '', (string) cmsconfig($page, 'drive::dealer.data.telephone', '') ))
				<a class="btn outline" href="tel:{{ $phone }}">{{ __('Call us') }}</a>
			@endif
		</div>

		@if($data->reference ?? null)
			<p class="reference">{{ __('Vehicle number') }}: {{ $data->reference }}</p>
		@endif
	</aside>

	<div class="vehicle-details">
		@if($data->text ?? null)
			<section class="description">
				<h2>{{ __('Description') }}</h2>
				<div class="cms-text">@markdown($data->text)</div>
			</section>
		@endif

		@if($data->features ?? null)
			<section class="equipment">
				<h2>{{ __('Equipment') }}</h2>
				<div class="cms-text">@markdown($data->features)</div>
			</section>
		@endif

		@if(($values = collect((array) ($data->values ?? []))
			->filter( fn( $row ) => trim( (string) data_get( $row, 0 ) ) !== '' && trim( (string) data_get( $row, 1 ) ) !== '' )
			->map( fn( $row ) => [(string) data_get( $row, 0 ), (string) data_get( $row, 1 )] )
			->when( $data->consumption ?? null, fn( $rows ) => $rows->push( [__('Consumption'), $data->consumption] ) )
			->when( $data->emissions ?? null, fn( $rows ) => $rows->push( [__('CO₂ emissions'), $data->emissions] ) ))->isNotEmpty())
			<section class="technical">
				<h2>{{ __('Technical data') }}</h2>
				<dl>
					@foreach($values as $row)
						<div><dt>{{ $row[0] }}</dt><dd>{{ $row[1] }}</dd></div>
					@endforeach
				</dl>
			</section>
		@endif
	</div>

	<section id="vehicle-contact-{{ cmsattr($id ?? '') }}" class="vehicle-contact contact">
		@include('cms::contact', [
			'data' => (object) [
				'id' => 'vehicle-' . ($id ?? ''),
				'title' => $status === 'sold' ? __('Ask about similar vehicles') : __('Ask about this vehicle'),
			],
			'jsonld' => false,
			'source' => cmsroute($page),
		])
	</section>

	<script type="application/ld+json">{!! cmsjson(array_filter([
		'@@context' => 'https://schema.org',
		'@@type' => 'Car',
		'name' => trim( ($data->make ?? '') . ' ' . ($data->model ?? '') ),
		'brand' => ($data->make ?? null) ? ['@@type' => 'Brand', 'name' => $data->make] : null,
		'model' => $data->model ?? null,
		'description' => ($data->trim ?? null) ?: null,
		'image' => collect($photos)->map( fn( $item ) => cmsasset($page, cms($files, $item->id)) )->all() ?: null,
		'bodyType' => \Aimeos\Cms\Actions\Vehicles::labels()['body'][$data->body ?? ''] ?? null,
		'color' => $data->color ?? null,
		'vehicleModelDate' => is_numeric( $data->year ?? null ) ? (string) (int) $data->year : null,
		'mileageFromOdometer' => is_numeric( $data->mileage ?? null ) ? [
			'@@type' => 'QuantitativeValue',
			'value' => (float) $data->mileage,
			'unitCode' => ($data->distance ?? 'km') === 'mi' ? 'SMI' : 'KMT',
		] : null,
		'fuelType' => ['petrol' => 'Gasoline', 'diesel' => 'Diesel', 'hybrid' => 'Hybrid', 'plugin' => 'Plug-in hybrid', 'electric' => 'Electric'][$data->fuel ?? ''] ?? null,
		'vehicleTransmission' => ['automatic' => 'Automatic', 'manual' => 'Manual'][$data->transmission ?? ''] ?? null,
		'numberOfPreviousOwners' => is_numeric( $data->owners ?? null ) ? (int) $data->owners : null,
		'sku' => $data->reference ?? null,
		'offers' => is_numeric( $data->price ?? null ) ? [
			'@@type' => 'Offer',
			'price' => (float) $data->price,
			'priceCurrency' => $data->currency ?? 'EUR',
			'itemCondition' => is_numeric( $data->mileage ?? null ) && (float) $data->mileage > 0 ? 'https://schema.org/UsedCondition' : 'https://schema.org/NewCondition',
			'availability' => ['reserved' => 'https://schema.org/LimitedAvailability', 'sold' => 'https://schema.org/SoldOut'][$status] ?? 'https://schema.org/InStock',
			'url' => cmsroute($page),
		] : null,
	], fn( $value ) => $value !== null && $value !== '' )) !!}</script>
</article>
