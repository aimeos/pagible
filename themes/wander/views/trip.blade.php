@pushOnce('foot')
<link href="{{ cmstheme($page, 'trip.css') }}" rel="preload" as="style">
@endPushOnce

@if($data->title ?? null)
	<h2>{{ $data->title }}</h2>
@endif

<div class="ticket">
	<div class="ticket-head">
		<span class="label">{{ __('Destination') }}</span>
		<p class="destination">{{ $data->destination ?? '' }}</p>
		@if($data->country ?? null)
			<p class="country">{{ $data->country }}</p>
		@endif
	</div>

	<div class="ticket-body">
		@if(($data->duration ?? null) || ($data->season ?? null) || ($data->budget ?? null) || ($data->transport ?? null))
			<dl class="facts">
				@if($data->duration ?? null)
					<div class="fact duration">
						<dt>
							<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3.5 2"/></svg>
							{{ __('Duration') }}
						</dt>
						<dd>{{ $data->duration }}</dd>
					</div>
				@endif
				@if($data->season ?? null)
					<div class="fact season">
						<dt>
							<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4"/></svg>
							{{ __('Best time') }}
						</dt>
						<dd>{{ $data->season }}</dd>
					</div>
				@endif
				@if($data->budget ?? null)
					<div class="fact budget">
						<dt>
							<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h3"/></svg>
							{{ __('Budget') }}
						</dt>
						<dd>{{ $data->budget }}</dd>
					</div>
				@endif
				@if($data->transport ?? null)
					<div class="fact transport">
						<dt>
							<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12h18M14 5l7 7-7 7"/></svg>
							{{ __('Getting around') }}
						</dt>
						<dd>{{ $data->transport }}</dd>
					</div>
				@endif
			</dl>
		@endif

		@if($data->text ?? null)
			<div class="tips">
				<span class="label">{{ __('Travel tips') }}</span>
				<div class="cms-text">@markdown($data->text)</div>
			</div>
		@endif
	</div>
</div>

@if($data->destination ?? null)
	<script type="application/ld+json">{!! cmsjson(array_filter([
		'@@context' => 'https://schema.org',
		'@type' => 'TouristTrip',
		'name' => cms($page, 'title') ?: $data->destination,
		'description' => ($data->text ?? null) ? (string) str($data->text)->markdown()->stripTags()->squish()->limit(500) : null,
		'url' => cmsroute($page),
		'itinerary' => array_filter([
			'@type' => 'Place',
			'name' => $data->destination,
			'address' => ($data->country ?? null) ? ['@type' => 'PostalAddress', 'addressCountry' => $data->country] : null,
		]),
	], fn($value) => $value !== null && $value !== '')) !!}</script>
@endif
