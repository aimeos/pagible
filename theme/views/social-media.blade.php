{{-- a view composer can add a "suffix" to the name of the website --}}
<meta property="og:title" content="{{ $data->title ?? '' }}" />
<meta property="og:site_name" content="{{ cmsconfig($page, 'website.data.title', cms($page->ancestorsAndSelf->first() ?? $page, 'name')) }}{{ $suffix ?? '' }}" />
<meta property="og:url" content="{{ cmsroute($page) }}" />
<meta property="og:type" content="website" />
@if($territory = \Aimeos\Cms\Theme::territory((string) cms($page, 'lang')))
    <meta property="og:locale" content="{{ $territory }}" />
@endif
<meta name="twitter:title" content="{{ $data->title ?? '' }}" />
@if($data->description ?? null)
    <meta property="og:description" content="{{ $data->description }}" />
    <meta name="twitter:description" content="{{ $data->description }}" />
@endif

@if(($file = cms($files, $data->file?->id ?? null)) && ($image = \Aimeos\Cms\Theme::social($page, $file)))
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:image" content="{{ $image['url'] }}" />
    <meta property="og:image" content="{{ $image['url'] }}" />
    <meta property="og:image:url" content="{{ $image['url'] }}" />
    @if($image['width'])
        <meta property="og:image:width" content="{{ $image['width'] }}" />
    @endif
    @if($imageAlt = cms($file, 'description.'.cms($page, 'lang')) ?: cms($file, 'name'))
        <meta name="twitter:image:alt" content="{{ $imageAlt }}" />
        <meta property="og:image:alt" content="{{ $imageAlt }}" />
    @endif
@else
    <meta name="twitter:card" content="summary" />
@endif
