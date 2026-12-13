@pushOnce('foot')
<link href="{{ cmstheme($page, 'projects.css') }}" rel="preload" as="style">
@endPushOnce

@if(($data->subtitle ?? null) || ($data->title ?? null) || ($data->text ?? null))
	<div class="projects-head">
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

@if(($items = $action->items ?? null) && ($options = $action->options ?? null) !== null)
	@if(($data->filters ?? false) && count($options) > 1)
		<nav class="project-filters" aria-label="{{ __('Filter projects by typology') }}">
			<ul>
				<li>
					<a href="{{ cmsroute($page) }}#{{ cmsattr($id ?? '') }}" @if($action->typology === '') aria-current="true" @endif>
						{{ __('All projects') }} <span class="count">{{ $action->total }}</span>
					</a>
				</li>
				@foreach($options as $value)
					<li>
						<a href="{{ cmsroute($page) }}?typology={{ $value }}#{{ cmsattr($id ?? '') }}" @if($action->typology === $value) aria-current="true" @endif>
							{{ \Aimeos\Cms\Actions\Projects::labels()['typology'][$value] }}
						</a>
					</li>
				@endforeach
			</ul>
		</nav>
	@endif

	@if($items->isNotEmpty())
		@if(($layout = in_array( $data->layout ?? null, ['feature', 'index'], true ) ? $data->layout : 'grid') === 'index')
			<div class="project-index-head" aria-hidden="true">
				<span class="no">#</span>
				<span class="name">{{ __('Project') }}</span>
				<span class="location">{{ __('Location') }}</span>
				<span class="typology">{{ __('Typology') }}</span>
				<span class="year">{{ __('Year') }}</span>
			</div>
		@endif

		<ul class="project-list layout-{{ $layout }}">
			@foreach($items as $project)
				@include('axis::project-item', ['project' => $project, 'layout' => $layout, 'first' => $loop->first, 'no' => $items->firstItem() + $loop->index])
			@endforeach
		</ul>

		{{ $items->links() }}

		<script type="application/ld+json">{!! cmsjson(array_filter([
			'@@context' => 'https://schema.org',
			'@@type' => 'ItemList',
			'name' => $data->title ?? null,
			'itemListElement' => $items->getCollection()->map( fn( $project, $idx ) => [
				'@@type' => 'ListItem',
				'position' => $items->firstItem() + $idx,
				'url' => cmsroute('cms.page', ['path' => $project->page->path], $project->page->domain ?? null),
				'name' => $project->data->name,
			] )->all(),
		], fn( $value ) => $value !== null && $value !== '' )) !!}</script>
	@else
		<p class="project-empty" role="status">{{ __('No projects found') }}</p>
	@endif
@endif
