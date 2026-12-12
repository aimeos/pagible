@pushOnce('foot')
<link href="{{ cmstheme($page, 'stops.css') }}" rel="preload" as="style">
@endPushOnce

@if($data->title ?? null)
	<h2 class="title">{{ $data->title }}</h2>
@endif

@if($data->text ?? null)
	<div class="cms-text intro">@markdown($data->text)</div>
@endif

@if(($stops = collect((array) ($data->items ?? []))
	->filter( fn( $item ) => trim( (string) ($item->place ?? '') ) !== '' )
	->map( fn( $item ) => (object) [
		'item' => $item,
		'date' => ($item->date ?? null) ? rescue( fn() => \Illuminate\Support\Carbon::parse( (string) $item->date )->locale( app()->getLocale() ), null, false ) : null,
		'day' => in_array( $item->day ?? null, ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'], true )
			? \Illuminate\Support\Carbon::parse( $item->day )->locale( app()->getLocale() )
			: null,
	] )
	->filter( fn( $stop ) => !$stop->date || !$stop->date->copy()->endOfDay()->isPast() )
	->sortBy( fn( $stop ) => ($stop->date ?? $stop->day)?->toDateString() ?? '9999' )
	->values())->isNotEmpty())
	<ol class="stop-list">
		@foreach($stops as $stop)
			<li @class([
				'stop',
				'is-today' => $stop->date ? $stop->date->isToday() : ($stop->day && $stop->day->dayOfWeek === now()->dayOfWeek),
				'is-weekly' => !$stop->date && $stop->day,
				'is-cancelled' => $stop->item->cancelled ?? false,
			])>
				@if($stop->date || $stop->day)
					<div class="stop-day" aria-hidden="true">
						<span class="weekday">{{ ($stop->date ?? $stop->day)->isoFormat('ddd') }}</span>
						<span class="date">{{ $stop->date ? $stop->date->isoFormat('D MMM') : __('Weekly') }}</span>
					</div>
				@endif

				<div class="stop-info">
					@if($stop->item->cancelled ?? false)
						<span class="stop-badge cancelled">{{ __('Cancelled') }}</span>
					@elseif($stop->date ? $stop->date->isToday() : ($stop->day && $stop->day->dayOfWeek === now()->dayOfWeek))
						<span class="stop-badge today">{{ __('Today') }}</span>
					@endif

					<h3 class="place">{{ $stop->item->place }}</h3>

					<p class="when">
						@if($stop->date)
							<time datetime="{{ $stop->date->toDateString() }}">{{ $stop->date->isoFormat('dddd, LL') }}</time>
						@elseif($stop->day)
							<span>{{ $stop->day->isoFormat('dddd') }}</span>
						@endif
						@if(($stop->item->opens ?? null) || ($stop->item->closes ?? null))
							<span class="hours">
								@if($stop->item->opens ?? null)<time datetime="{{ $stop->item->opens }}">{{ $stop->item->opens }}</time>@endif
								@if(($stop->item->opens ?? null) && ($stop->item->closes ?? null))<span aria-hidden="true">–</span>@endif
								@if($stop->item->closes ?? null)<time datetime="{{ $stop->item->closes }}">{{ $stop->item->closes }}</time>@endif
							</span>
						@endif
					</p>

					@if($stop->item->address ?? null)
						<p class="address">{{ $stop->item->address }}</p>
					@endif

					@if($stop->item->note ?? null)
						<p class="note">{{ $stop->item->note }}</p>
					@endif

					@if(cmslink($stop->item->url ?? null))
						<a class="directions" href="{{ cmslink($stop->item->url) }}" rel="{{ $stop->item->{'url-rel'} ?? '' }}">{{ __('Directions') }}</a>
					@endif
				</div>
			</li>
		@endforeach
	</ol>

	@if(($events = $stops->filter( fn( $stop ) => $stop->date )->map( fn( $stop ) => array_filter([
		'@context' => 'https://schema.org',
		'@type' => 'FoodEvent',
		'name' => $stop->item->place,
		'description' => $stop->item->note ?? null,
		'startDate' => $stop->date->toDateString() . (($stop->item->opens ?? null) ? 'T' . $stop->item->opens : ''),
		'endDate' => ($stop->item->closes ?? null) ? $stop->date->toDateString() . 'T' . $stop->item->closes : null,
		'eventStatus' => 'https://schema.org/' . (($stop->item->cancelled ?? false) ? 'EventCancelled' : 'EventScheduled'),
		'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
		'location' => array_filter([
			'@type' => 'Place',
			'name' => $stop->item->place,
			'address' => $stop->item->address ?? null,
		]),
		'organizer' => [
			'@type' => 'Organization',
			'name' => cmsconfig($page, 'website.data.title', cms($page->ancestorsAndSelf->first() ?? $page, 'name')),
			'url' => url('/'),
		],
	], fn( $value ) => $value !== null && $value !== '' ) )->values())->isNotEmpty())
		<script type="application/ld+json">{!! cmsjson($events->all()) !!}</script>
	@endif
@endif
