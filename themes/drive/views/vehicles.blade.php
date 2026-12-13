@pushOnce('foot')
<link href="{{ cmstheme($page, 'vehicles.css') }}" rel="preload" as="style">
@endPushOnce

@if(($data->subtitle ?? null) || ($data->title ?? null) || ($data->text ?? null))
	<div class="vehicles-head">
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

@if(($vehicles = collect((array) ($data->items ?? []))
	->filter( fn( $item ) => trim( (string) ($item->name ?? '') ) !== '' && is_numeric( $item->price ?? null ) )
	->map( fn( $item ) => (object) [
		'item' => $item,
		'file' => cms( $files, $item->file?->id ?? null ),
		'url' => cmslink( $item->url ?? null ),
		'status' => in_array( $item->status ?? null, ['reserved', 'sold'], true ) ? $item->status : 'available',
	] )
	->values())->isNotEmpty())
	<ul class="vehicle-list layout-{{ in_array( $data->layout ?? null, ['feature', 'list'], true ) ? $data->layout : 'grid' }}">
		@foreach($vehicles as $vehicle)
			<li class="vehicle-item status-{{ $vehicle->status }}">
				<div class="vehicle-media">
					@if($vehicle->file)
						<x-cms::image :page="$page" :file="$vehicle->file" class="vehicle-image"
							:sizes="$loop->first && ($data->layout ?? 'grid') === 'feature' ? '(max-width: 767px) 100vw, 66vw' : (($data->layout ?? 'grid') === 'list' ? '(max-width: 767px) 100vw, 40vw' : '(max-width: 576px) 100vw, (max-width: 1024px) 50vw, 33vw')"
						/>
					@endif
					@if($vehicle->status === 'sold')
						<span class="status">{{ __('Sold') }}</span>
					@elseif($vehicle->status === 'reserved')
						<span class="status">{{ __('Reserved') }}</span>
					@elseif($vehicle->item->badge ?? null)
						<span class="badge">{{ $vehicle->item->badge }}</span>
					@endif
				</div>

				<div class="vehicle-body">
					<h3 class="name">
						@if($vehicle->url)
							<a href="{{ $vehicle->url }}" rel="{{ $vehicle->item->{'url-rel'} ?? '' }}">{{ $vehicle->item->name }}</a>
						@else
							{{ $vehicle->item->name }}
						@endif
					</h3>

					@if($vehicle->item->trim ?? null)
						<p class="trim">{{ $vehicle->item->trim }}</p>
					@endif

					<dl class="specs">
						@if(is_numeric( $vehicle->item->year ?? null ))
							<div class="year"><dt>{{ __('Year') }}</dt><dd>{{ (int) $vehicle->item->year }}</dd></div>
						@endif
						@if(is_numeric( $vehicle->item->mileage ?? null ))
							<div class="mileage"><dt>{{ __('Mileage') }}</dt><dd>{{ \Illuminate\Support\Number::format( (float) $vehicle->item->mileage, locale: app()->getLocale() ) }} {{ ($data->distance ?? 'km') === 'mi' ? 'mi' : 'km' }}</dd></div>
						@endif
						@if($fuel = ['petrol' => __('Petrol'), 'diesel' => __('Diesel'), 'hybrid' => __('Hybrid'), 'plugin' => __('Plug-in hybrid'), 'electric' => __('Electric')][$vehicle->item->fuel ?? ''] ?? null)
							<div class="fuel"><dt>{{ __('Fuel') }}</dt><dd>{{ $fuel }}</dd></div>
						@endif
						@if($transmission = ['automatic' => __('Automatic'), 'manual' => __('Manual')][$vehicle->item->transmission ?? ''] ?? null)
							<div class="transmission"><dt>{{ __('Transmission') }}</dt><dd>{{ $transmission }}</dd></div>
						@endif
						@if($vehicle->item->power ?? null)
							<div class="power"><dt>{{ __('Power') }}</dt><dd>{{ $vehicle->item->power }}</dd></div>
						@endif
					</dl>

					<div class="vehicle-foot">
						<p class="price">
							<span class="amount">{{ \Illuminate\Support\Number::currency( (float) $vehicle->item->price, in: $data->currency ?? 'EUR', locale: app()->getLocale(), precision: 0 ) }}</span>
							@if(is_numeric( $vehicle->item->regular ?? null ) && (float) $vehicle->item->regular > (float) $vehicle->item->price)
								<s class="regular"><span class="label">{{ __('Previous price') }}</span> {{ \Illuminate\Support\Number::currency( (float) $vehicle->item->regular, in: $data->currency ?? 'EUR', locale: app()->getLocale(), precision: 0 ) }}</s>
							@endif
							@if(is_numeric( $vehicle->item->rate ?? null ) && (float) $vehicle->item->rate > 0)
								<span class="rate">{{ __('or :rate per month', ['rate' => \Illuminate\Support\Number::currency( (float) $vehicle->item->rate, in: $data->currency ?? 'EUR', locale: app()->getLocale(), precision: 0 )]) }}</span>
							@endif
						</p>

						@if($vehicle->url)
							<a class="btn" href="{{ $vehicle->url }}" rel="{{ $vehicle->item->{'url-rel'} ?? '' }}" tabindex="-1" aria-hidden="true">{{ ($vehicle->item->button ?? null) ?: __('View vehicle') }}</a>
						@endif
					</div>
				</div>
			</li>
		@endforeach
	</ul>

	<script type="application/ld+json">{!! cmsjson(array_filter([
		'@context' => 'https://schema.org',
		'@type' => 'ItemList',
		'name' => $data->title ?? null,
		'itemListElement' => $vehicles->map( fn( $vehicle, $idx ) => [
			'@type' => 'ListItem',
			'position' => $idx + 1,
			'item' => array_filter([
				'@type' => 'Car',
				'name' => $vehicle->item->name,
				'description' => $vehicle->item->trim ?? null,
				'image' => $vehicle->file ? cmsasset( $page, $vehicle->file ) : null,
				'vehicleModelDate' => is_numeric( $vehicle->item->year ?? null ) ? (string) (int) $vehicle->item->year : null,
				'mileageFromOdometer' => is_numeric( $vehicle->item->mileage ?? null ) ? [
					'@type' => 'QuantitativeValue',
					'value' => (float) $vehicle->item->mileage,
					'unitCode' => ($data->distance ?? 'km') === 'mi' ? 'SMI' : 'KMT',
				] : null,
				'fuelType' => ['petrol' => 'Gasoline', 'diesel' => 'Diesel', 'hybrid' => 'Hybrid', 'plugin' => 'Plug-in hybrid', 'electric' => 'Electric'][$vehicle->item->fuel ?? ''] ?? null,
				'vehicleTransmission' => ['automatic' => 'Automatic', 'manual' => 'Manual'][$vehicle->item->transmission ?? ''] ?? null,
				'offers' => array_filter([
					'@type' => 'Offer',
					'price' => (float) $vehicle->item->price,
					'priceCurrency' => $data->currency ?? 'EUR',
					'itemCondition' => is_numeric( $vehicle->item->mileage ?? null ) && (float) $vehicle->item->mileage > 0 ? 'https://schema.org/UsedCondition' : 'https://schema.org/NewCondition',
					'availability' => ['available' => 'https://schema.org/InStock', 'reserved' => 'https://schema.org/LimitedAvailability', 'sold' => 'https://schema.org/SoldOut'][$vehicle->status],
					'url' => $vehicle->url ? url( $vehicle->url ) : null,
				], fn( $value ) => $value !== null && $value !== '' ),
			], fn( $value ) => $value !== null && $value !== '' ),
		] )->all(),
	], fn( $value ) => $value !== null && $value !== '' )) !!}</script>
@endif
