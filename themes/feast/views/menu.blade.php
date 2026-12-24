@pushOnce('foot')
<link href="{{ cmstheme($page, 'menu.css') }}" rel="preload" as="style">
@endPushOnce

<article class="menu-card">
	@if($data->subtitle ?? null)
		<p class="subtitle">{{ $data->subtitle }}</p>
	@endif

	@if($data->title ?? null)
		<h2 class="title">{{ $data->title }}</h2>
	@endif

	@if($data->text ?? null)
		<div class="cms-text intro">@markdown($data->text)</div>
	@endif

	@if(($courses = collect((array) ($data->courses ?? []))
		->map( fn( $course ) => (object) [
			'name' => trim( (string) ($course->name ?? '') ),
			'dishes' => collect((array) ($course->dishes ?? []))->filter( fn( $dish ) => trim( (string) ($dish->name ?? '') ) !== '' )->values(),
		] )
		->filter( fn( $course ) => $course->dishes->isNotEmpty() )
		->values())->isNotEmpty())
		<div class="courses">
			@foreach($courses as $course)
				<section class="course">
					@if($course->name)
						<h3 class="course-name">{{ $course->name }}</h3>
					@endif

					<ul class="dishes">
						@foreach($course->dishes as $dish)
							<li class="dish">
								<p class="dish-name">
									<span>{{ $dish->name }}</span>
									@if(($dish->vegan ?? false) || ($dish->vegetarian ?? false) || ($dish->glutenfree ?? false))
										<span class="diets">
											@if($dish->vegan ?? false)
												<abbr class="diet" title="{{ __('Vegan') }}">{{ __('VG') }}</abbr>
											@elseif($dish->vegetarian ?? false)
												<abbr class="diet" title="{{ __('Vegetarian') }}">{{ __('V') }}</abbr>
											@endif
											@if($dish->glutenfree ?? false)
												<abbr class="diet" title="{{ __('Gluten-free') }}">{{ __('GF') }}</abbr>
											@endif
										</span>
									@endif
								</p>
								@if($dish->text ?? null)
									<p class="dish-text">{{ $dish->text }}</p>
								@endif
							</li>
							@if(!$loop->last)
								<li class="choice" aria-hidden="true">{{ __('or') }}</li>
							@endif
						@endforeach
					</ul>
				</section>
			@endforeach
		</div>

		@if(($diets = $courses->flatMap( fn( $course ) => $course->dishes )->reduce( fn( $carry, $dish ) => [
			'vegetarian' => $carry['vegetarian'] || (($dish->vegetarian ?? false) && !($dish->vegan ?? false)),
			'vegan' => $carry['vegan'] || ($dish->vegan ?? false),
			'glutenfree' => $carry['glutenfree'] || ($dish->glutenfree ?? false),
		], ['vegetarian' => false, 'vegan' => false, 'glutenfree' => false] )) && in_array( true, $diets, true ))
			<p class="legend">
				@if($diets['vegetarian'])
					<span><abbr class="diet" aria-hidden="true">{{ __('V') }}</abbr> {{ __('Vegetarian') }}</span>
				@endif
				@if($diets['vegan'])
					<span><abbr class="diet" aria-hidden="true">{{ __('VG') }}</abbr> {{ __('Vegan') }}</span>
				@endif
				@if($diets['glutenfree'])
					<span><abbr class="diet" aria-hidden="true">{{ __('GF') }}</abbr> {{ __('Gluten-free') }}</span>
				@endif
			</p>
		@endif

		<script type="application/ld+json">{!! cmsjson(array_filter([
			'@@context' => 'https://schema.org',
			'@type' => 'Menu',
			'name' => $data->title ?? null,
			'description' => $data->subtitle ?? null,
			'hasMenuSection' => $courses->map( fn( $course ) => array_filter([
				'@type' => 'MenuSection',
				'name' => $course->name ?: null,
				'hasMenuItem' => $course->dishes->map( fn( $dish ) => array_filter([
					'@type' => 'MenuItem',
					'name' => $dish->name,
					'description' => $dish->text ?? null,
					'suitableForDiet' => array_values( array_filter([
						($dish->vegan ?? false) ? 'https://schema.org/VeganDiet' : null,
						($dish->vegetarian ?? false) || ($dish->vegan ?? false) ? 'https://schema.org/VegetarianDiet' : null,
						($dish->glutenfree ?? false) ? 'https://schema.org/GlutenFreeDiet' : null,
					]) ) ?: null,
				]) )->all(),
			]) )->all(),
		], fn( $value ) => $value !== null && $value !== '' )) !!}</script>
	@endif

	@if(($data->price ?? null) || ($data->guests ?? null))
		<div class="menu-price">
			@if($data->price ?? null)
				<p class="price">
					<span class="amount">{{ $data->price }}</span>
					@if($data->unit ?? null)
						<span class="unit">{{ $data->unit }}</span>
					@endif
				</p>
			@endif
			@if((int) ($data->guests ?? 0) > 0)
				<p class="guests">{{ __('Minimum :count guests', ['count' => (int) $data->guests]) }}</p>
			@endif
		</div>
	@endif

	@if($data->note ?? null)
		<p class="note">{{ $data->note }}</p>
	@endif

	<x-cms::buttons :buttons="$data->buttons ?? []" />
</article>
