<li class="project-item">
	@if($project->file)
		<div class="project-media">
			<x-cms::image :page="$page" :file="$project->file" class="project-image"
				:sizes="$layout === 'index' ? '20rem' : ($first && $layout === 'feature' ? '(max-width: 767px) 100vw, 1320px' : '(max-width: 576px) 100vw, (max-width: 1024px) 50vw, 33vw')"
			/>
			@if($project->data->award ?? null)
				<span class="award">{{ $project->data->award }}</span>
			@endif
		</div>
	@endif

	<span class="no" aria-hidden="true">{{ str_pad( (string) $no, 2, '0', STR_PAD_LEFT ) }}</span>

	<h3 class="name">
		<a href="{{ cmsroute('cms.page', ['path' => $project->page->path], $project->page->domain ?? null) }}">{{ $project->data->name }}</a>
	</h3>

	@if($layout === 'index')
		<span class="location">{{ $project->data->location ?? '' }}</span>
		<span class="typology">{{ \Aimeos\Cms\Actions\Projects::labels()['typology'][$project->data->typology ?? ''] ?? '' }}</span>
		<span class="year">{{ is_numeric( $project->data->year ?? null ) ? (int) $project->data->year : '' }}</span>
	@else
		<p class="meta">
			@foreach(array_filter([
				$project->data->location ?? null,
				is_numeric( $project->data->year ?? null ) ? (string) (int) $project->data->year : null,
				\Aimeos\Cms\Actions\Projects::labels()['status'][($project->data->status ?? null) === 'completed' ? '' : ($project->data->status ?? '')] ?? null,
			]) as $value)
				<span>{{ $value }}</span>
			@endforeach
		</p>

		@if($first && $layout === 'feature' && ($project->data->lead ?? null))
			<p class="lead">{{ $project->data->lead }}</p>
		@endif
	@endif
</li>
