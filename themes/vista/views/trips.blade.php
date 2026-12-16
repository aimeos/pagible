@pushOnce('head')
<link href="{{ cmstheme($page, 'trips.css') }}" rel="stylesheet">
@endPushOnce

@if(($data->title ?? null) || ($data->text ?? null))
	<div class="trips-head">
		@if($data->title ?? null)
			<h2>@text($data->title)</h2>
		@endif

		@if($data->text ?? null)
			<div class="cms-text">@markdown($data->text)</div>
		@endif
	</div>
@endif

@if(($trips = $action?->getCollection()->filter(fn($trip) => $trip->file)->values()) && $trips->isNotEmpty())
	<ul class="trips-list">
		@foreach($trips as $trip)
			<li class="trip">
				<article>
					<x-cms::image :page="$trip->page" :file="$trip->file" sizes="(max-width: 576px) 100vw, (max-width: 1024px) 50vw, 33vw" />
					<div class="trip-body">
						@if($trip->place || $trip->date)
							<p class="trip-meta">
								{{ $trip->place }}{{ $trip->place && $trip->date ? ' · ' : '' }}@if($trip->date)<time datetime="{{ $trip->date }}">@localDate($trip->date, 'MMMM YYYY')</time>@endif
							</p>
						@endif
						<h3 class="trip-title">
							<a href="{{ cmsroute('cms.page', ['path' => $trip->page->path], $trip->page->domain ?? null) }}">{{ cms($trip->page, 'name') }}</a>
						</h3>
						@if($trip->photos > 0 || $trip->videos > 0)
							<span class="trip-count">{{ collect([
								$trip->photos > 0 ? trans_choice(':count photo|:count photos', $trip->photos, ['count' => $trip->photos]) : null,
								$trip->videos > 0 ? trans_choice(':count video|:count videos', $trip->videos, ['count' => $trip->videos]) : null,
							])->filter()->implode(' · ') }}</span>
						@endif
					</div>
				</article>
			</li>
		@endforeach
	</ul>
	{{ $action->appends(request()->query())->links() }}
@endif

@if(\Aimeos\Cms\Permission::previews())
	<div class="trips-notes">
		@if(!$action?->total())
			<p>{{ __('No trips below :page yet, add a subpage with a trip cover and photos for each trip', ['page' => cms($page, 'name')]) }}</p>
		@endif
		@foreach($action?->getCollection()->reject(fn($trip) => $trip->file) ?? [] as $trip)
			<p>{{ __(':name is hidden because it has no photos yet', ['name' => cms($trip->page, 'name')]) }}</p>
		@endforeach
	</div>
@endif
