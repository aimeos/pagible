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

@if(($items = $action->items ?? null) && ($filters = $action->filters ?? null) && ($options = $action->options ?? null))
	@if($data->filters ?? false)
		<form class="vehicle-filters" method="get" action="{{ cmsroute($page) }}#{{ cmsattr($id ?? '') }}" aria-label="{{ __('Vehicle filters') }}">
			<label>
				<span>{{ __('Brand') }}</span>
				<select name="make">
					<option value="">{{ __('All brands') }}</option>
					@foreach($options->make as $value)
						<option value="{{ $value }}" @selected($filters->make === $value)>{{ $value }}</option>
					@endforeach
				</select>
			</label>
			<label>
				<span>{{ __('Vehicle type') }}</span>
				<select name="body">
					<option value="">{{ __('All vehicle types') }}</option>
					@foreach($options->body as $value)
						<option value="{{ $value }}" @selected($filters->body === $value)>{{ \Aimeos\Cms\Actions\Vehicles::labels()['body'][$value] ?? $value }}</option>
					@endforeach
				</select>
			</label>
			<label>
				<span>{{ __('Fuel') }}</span>
				<select name="fuel">
					<option value="">{{ __('All fuel types') }}</option>
					@foreach($options->fuel as $value)
						<option value="{{ $value }}" @selected($filters->fuel === $value)>{{ \Aimeos\Cms\Actions\Vehicles::labels()['fuel'][$value] ?? $value }}</option>
					@endforeach
				</select>
			</label>
			<label>
				<span>{{ __('Max. price') }}</span>
				<select name="price">
					<option value="">{{ __('Any price') }}</option>
					@foreach([20000, 30000, 50000, 75000, 100000, 150000] as $value)
						<option value="{{ $value }}" @selected($filters->price === $value)>{{ \Illuminate\Support\Number::currency( $value, in: $action->currency, locale: app()->getLocale(), precision: 0 ) }}</option>
					@endforeach
				</select>
			</label>
			<label>
				<span>{{ __('Sort by') }}</span>
				<select name="sort">
					<option value="">{{ __('Recommended') }}</option>
					<option value="-created_at" @selected($filters->sort === '-created_at')>{{ __('Newest') }}</option>
					<option value="price" @selected($filters->sort === 'price')>{{ __('Lowest price') }}</option>
					<option value="-price" @selected($filters->sort === '-price')>{{ __('Highest price') }}</option>
					<option value="mileage" @selected($filters->sort === 'mileage')>{{ __('Lowest mileage') }}</option>
				</select>
			</label>
			<button type="submit">{{ __('Show matching vehicles') }}</button>
		</form>

		<p class="vehicle-count" role="status">
			<span>{{ __('Vehicles found') }}: <strong>{{ $items->total() }}</strong></span>
			@if($filters->make !== '' || $filters->body !== '' || $filters->fuel !== '' || $filters->price !== null)
				<a href="{{ cmsroute($page) }}#{{ cmsattr($id ?? '') }}">{{ __('Clear filters') }}</a>
			@endif
		</p>
	@endif

	@if($items->isNotEmpty())
		<ul class="vehicle-list layout-{{ in_array( $data->layout ?? null, ['feature', 'list'], true ) ? $data->layout : 'grid' }}">
			@foreach($items as $vehicle)
				@include('drive::vehicle-item', ['vehicle' => $vehicle, 'layout' => $data->layout ?? 'grid', 'first' => $loop->first])
			@endforeach
		</ul>

		{{ $items->links() }}

		<script type="application/ld+json">{!! cmsjson(array_filter([
			'@@context' => 'https://schema.org',
			'@@type' => 'ItemList',
			'name' => $data->title ?? null,
			'itemListElement' => $items->getCollection()->map( fn( $vehicle, $idx ) => [
				'@@type' => 'ListItem',
				'position' => $items->firstItem() + $idx,
				'url' => cmsroute('cms.page', ['path' => $vehicle->page->path], $vehicle->page->domain ?? null),
				'name' => trim( $vehicle->data->make . ' ' . ($vehicle->data->model ?? '') ),
			] )->all(),
		], fn( $value ) => $value !== null && $value !== '' )) !!}</script>
	@else
		<p class="vehicle-empty" role="status">{{ __('No vehicles match your search') }}</p>
	@endif
@endif
