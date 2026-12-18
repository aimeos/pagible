@props(['page', 'nav', 'home' => false])
@if($nav->ancestors()->count() > ($home ? 0 : 1))
	<nav class="breadcrumb" aria-label="{{ __('Breadcrumb navigation') }}">
		<ul>
			@foreach($nav->ancestors()->skip($home ? 0 : 1) as $item)
				<li>
					<a role="button" href="{{ cmsroute($item) }}">{{ cms($item, 'name') }}</a>
				</li>
			@endforeach
			<li>{{ cms($page, 'name') }}</li>
		</ul>
	</nav>
@endif
