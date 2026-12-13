<li class="vehicle-item status-{{ $status = in_array( $vehicle->data->status ?? null, ['reserved', 'sold'], true ) ? $vehicle->data->status : 'available' }}">
	<div class="vehicle-media">
		@if($vehicle->file)
			<x-cms::image :page="$page" :file="$vehicle->file" class="vehicle-image"
				:sizes="$first && $layout === 'feature' ? '(max-width: 767px) 100vw, 66vw' : ($layout === 'list' ? '(max-width: 767px) 100vw, 40vw' : '(max-width: 576px) 100vw, (max-width: 1024px) 50vw, 33vw')"
			/>
		@endif
		@if($status === 'sold')
			<span class="status">{{ __('Sold') }}</span>
		@elseif($status === 'reserved')
			<span class="status">{{ __('Reserved') }}</span>
		@elseif($vehicle->data->badge ?? null)
			<span class="badge">{{ $vehicle->data->badge }}</span>
		@endif
	</div>

	<div class="vehicle-body">
		<h3 class="name">
			<a href="{{ $url = cmsroute('cms.page', ['path' => $vehicle->page->path], $vehicle->page->domain ?? null) }}">{{ trim( $vehicle->data->make . ' ' . ($vehicle->data->model ?? '') ) }}</a>
		</h3>

		@if($vehicle->data->trim ?? null)
			<p class="trim">{{ $vehicle->data->trim }}</p>
		@endif

		<dl class="specs">
			@if(is_numeric( $vehicle->data->year ?? null ))
				<div class="year"><dt>{{ __('Year') }}</dt><dd>{{ (int) $vehicle->data->year }}</dd></div>
			@endif
			@if(is_numeric( $vehicle->data->mileage ?? null ))
				<div class="mileage"><dt>{{ __('Mileage') }}</dt><dd>{{ \Illuminate\Support\Number::format( (float) $vehicle->data->mileage, locale: app()->getLocale() ) }} {{ ($vehicle->data->distance ?? 'km') === 'mi' ? 'mi' : 'km' }}</dd></div>
			@endif
			@if($fuel = \Aimeos\Cms\Actions\Vehicles::labels()['fuel'][$vehicle->data->fuel ?? ''] ?? null)
				<div class="fuel"><dt>{{ __('Fuel') }}</dt><dd>{{ $fuel }}</dd></div>
			@endif
			@if($transmission = \Aimeos\Cms\Actions\Vehicles::labels()['transmission'][$vehicle->data->transmission ?? ''] ?? null)
				<div class="transmission"><dt>{{ __('Transmission') }}</dt><dd>{{ $transmission }}</dd></div>
			@endif
			@if($vehicle->data->power ?? null)
				<div class="power"><dt>{{ __('Power') }}</dt><dd>{{ $vehicle->data->power }}</dd></div>
			@endif
		</dl>

		<div class="vehicle-foot">
			<p class="price">
				<span class="amount">{{ \Illuminate\Support\Number::currency( (float) $vehicle->data->price, in: $currency = $vehicle->data->currency ?? 'EUR', locale: app()->getLocale(), precision: 0 ) }}</span>
				@if(is_numeric( $vehicle->data->regular ?? null ) && (float) $vehicle->data->regular > (float) $vehicle->data->price)
					<s class="regular"><span class="label">{{ __('Previous price') }}</span> {{ \Illuminate\Support\Number::currency( (float) $vehicle->data->regular, in: $currency, locale: app()->getLocale(), precision: 0 ) }}</s>
				@endif
				@if(is_numeric( $vehicle->data->rate ?? null ) && (float) $vehicle->data->rate > 0)
					<span class="rate">{{ __('or :rate per month', ['rate' => \Illuminate\Support\Number::currency( (float) $vehicle->data->rate, in: $currency, locale: app()->getLocale(), precision: 0 )]) }}</span>
				@endif
			</p>

			<a class="btn" href="{{ $url }}" tabindex="-1" aria-hidden="true">{{ __('View vehicle') }}</a>
		</div>
	</div>
</li>
