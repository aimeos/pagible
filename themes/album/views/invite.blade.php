@pushOnce('head')
<link href="{{ cmstheme($page, 'invite.css') }}" rel="stylesheet">
@endPushOnce

<aside class="invite-card" aria-labelledby="{{ cmsattr(($id ?? 'invite') . '-title') }}">
	<span class="seal" aria-hidden="true">
		@if($monogram = cmsconfig($page, 'album::owner.data.monogram'))
			{{ $monogram }}
		@else
			<svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" fill="currentColor" viewBox="0 0 16 16"><path d="M8 1a3 3 0 0 0-3 3v3H4a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1V8a1 1 0 0 0-1-1h-1V4a3 3 0 0 0-3-3m2 6H6V4a2 2 0 1 1 4 0z"/></svg>
		@endif
	</span>

	<h2 id="{{ cmsattr(($id ?? 'invite') . '-title') }}" class="title">@text($data->title ?? '')</h2>

	@if($data->text ?? null)
		<div class="cms-text">@markdown($data->text)</div>
	@endif

	@if(($buttons = (array) ($data->buttons ?? []) ?: array_filter([(object) ['label' => __('Request access'), 'url' => \Aimeos\Cms\Album::request($page)]], fn($button) => $button->url)) || (($data->login ?? true) && Route::has('login')))
		<div class="actions">
			@foreach($buttons as $button)
				@if(($button->label ?? null) && ($url = cmslink($button->url ?? null)))
					<a href="{{ $url }}" class="btn" rel="{{ $button->{'url-rel'} ?? '' }}">{{ $button->label }}</a>
				@endif
			@endforeach
			@if(($data->login ?? true) && Route::has('login'))
				<a href="{{ route('login') }}" class="btn btn-login">{{ __('Login') }}</a>
			@endif
		</div>
	@endif
</aside>
